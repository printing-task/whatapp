<?php
// ============================================================================
// printingtask Shared Database Layer (MySQL / MariaDB + SQLite Fallback)
// Supports Hostinger MySQL (u862239114_whatsapp_bot) and local/fallback SQLite.
// ============================================================================

if (realpath(__FILE__) === realpath($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Direct access forbidden']);
    exit;
}

if (!defined('PT_DB_INITIALIZED')) {
    define('PT_DB_INITIALIZED', true);
}

$GLOBALS['ACTIVE_DB_DRIVER'] = $GLOBALS['ACTIVE_DB_DRIVER'] ?? 'sqlite';
$GLOBALS['DB_LAST_ERROR'] = $GLOBALS['DB_LAST_ERROR'] ?? '';

function loadAppEnv($path) {
    $env = [];
    if (file_exists($path)) {
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || strpos($line, '#') === 0) continue;
            if (strpos($line, '=') !== false) {
                list($key, $val) = explode('=', $line, 2);
                $env[trim($key)] = trim($val, " \t\n\r\0\x0B\"'");
            }
        }
    }
    return $env;
}

function saveAppEnv($path, array $env) {
    $content = "# printingtask WhatsApp CRM Environment Variables\n";
    foreach ($env as $k => $v) {
        $cleanKey = preg_replace('/[^A-Za-z0-9_]/', '', (string)$k);
        if ($cleanKey === '') continue;
        $cleanVal = str_replace(["\r", "\n"], '', (string)$v);
        $content .= "{$cleanKey}={$cleanVal}\n";
    }
    return @file_put_contents($path, $content) !== false;
}

function dbIsMysql($db) {
    return ($db instanceof PDO) && ($db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql');
}

function dbNormalizePhone($phone) {
    return preg_replace('/[^0-9]/', '', (string)$phone);
}

function dbUtcNow() {
    return gmdate('Y-m-d H:i:s');
}

function dbColumnExists($db, $table, $col) {
    $safeTable = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    try {
        if (dbIsMysql($db)) {
            $stmt = $db->prepare("SHOW COLUMNS FROM `{$safeTable}` LIKE ?");
            $stmt->execute([$col]);
            return (bool)$stmt->fetch();
        } else {
            $stmt = $db->query("PRAGMA table_info(\"{$safeTable}\")");
            $cols = $stmt ? $stmt->fetchAll() : [];
            foreach ($cols as $c) {
                if (($c['name'] ?? '') === $col) return true;
            }
            return false;
        }
    } catch (Exception $e) {
        return false;
    }
}

function dbAddColumnIfMissing($db, $table, $col, $mysqlDef, $sqliteDef) {
    if (dbColumnExists($db, $table, $col)) return;
    $safeTable = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
    $safeCol = preg_replace('/[^a-zA-Z0-9_]/', '', $col);
    try {
        if (dbIsMysql($db)) {
            $db->exec("ALTER TABLE `{$safeTable}` ADD COLUMN `{$safeCol}` {$mysqlDef}");
        } else {
            $db->exec("ALTER TABLE \"{$safeTable}\" ADD COLUMN \"{$safeCol}\" {$sqliteDef}");
        }
    } catch (Exception $e) {
        // Ignore duplicate/already-exists edge cases
    }
}

function ensureAppSchema($db) {
    if (!$db) return;
    $isMysql = dbIsMysql($db);

    if ($isMysql) {
        $db->exec("CREATE TABLE IF NOT EXISTS users (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(120) NOT NULL,
            email VARCHAR(160) NOT NULL UNIQUE,
            phone VARCHAR(32) DEFAULT '',
            password_hash VARCHAR(255) NOT NULL,
            role ENUM('superadmin','sales','designer','production','accounts','dispatch') NOT NULL DEFAULT 'sales',
            is_available TINYINT(1) NOT NULL DEFAULT 1,
            max_concurrent_orders INT NOT NULL DEFAULT 1,
            is_active TINYINT(1) NOT NULL DEFAULT 1,
            last_login_at TIMESTAMP NULL DEFAULT NULL,
            created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_users_role_active (role, is_active, is_available)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $db->exec("CREATE TABLE IF NOT EXISTS user_sessions (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id INT UNSIGNED NOT NULL,
            token VARCHAR(128) NOT NULL UNIQUE,
            expires_at DATETIME NOT NULL,
            created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_user_sessions_user (user_id),
            INDEX idx_user_sessions_expires (expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $db->exec("CREATE TABLE IF NOT EXISTS orders (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            order_code VARCHAR(32) NOT NULL UNIQUE,
            phone_number VARCHAR(32) NOT NULL,
            customer_name VARCHAR(150) NOT NULL DEFAULT 'Customer',
            title VARCHAR(200) NOT NULL,
            service_type VARCHAR(100) NOT NULL DEFAULT 'General Printing',
            requirements TEXT,
            quantity VARCHAR(64) DEFAULT '',
            size_specs VARCHAR(120) DEFAULT '',
            estimated_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            final_bill_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            advance_paid DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            balance_due DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            invoice_number VARCHAR(64) DEFAULT '',
            invoice_url TEXT,
            bill_status VARCHAR(32) NOT NULL DEFAULT 'unbilled',
            dispatch_tracking VARCHAR(255) DEFAULT '',
            delivery_address TEXT,
            priority VARCHAR(20) NOT NULL DEFAULT 'normal',
            due_date VARCHAR(32) DEFAULT '',
            stage VARCHAR(40) NOT NULL DEFAULT 'pending_approval',
            approved_by_user_id INT UNSIGNED NULL,
            approved_at DATETIME NULL,
            assigned_sales_id INT UNSIGNED NULL,
            assigned_designer_id INT UNSIGNED NULL,
            assigned_production_id INT UNSIGNED NULL,
            assigned_accounts_id INT UNSIGNED NULL,
            assigned_dispatch_id INT UNSIGNED NULL,
            design_file_url TEXT,
            design_approved_by_customer TINYINT(1) NOT NULL DEFAULT 0,
            design_approved_at DATETIME NULL,
            production_completed_at DATETIME NULL,
            billed_at DATETIME NULL,
            dispatched_at DATETIME NULL,
            completed_at DATETIME NULL,
            created_by_user_id INT UNSIGNED NULL,
            created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_orders_phone (phone_number),
            INDEX idx_orders_stage (stage),
            INDEX idx_orders_designer (assigned_designer_id),
            INDEX idx_orders_production (assigned_production_id),
            INDEX idx_orders_accounts (assigned_accounts_id),
            INDEX idx_orders_dispatch (assigned_dispatch_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $db->exec("CREATE TABLE IF NOT EXISTS order_stage_history (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            order_id INT UNSIGNED NOT NULL,
            from_stage VARCHAR(40) DEFAULT '',
            to_stage VARCHAR(40) NOT NULL,
            action_type VARCHAR(50) NOT NULL,
            actor_user_id INT UNSIGNED NULL,
            actor_name VARCHAR(120) DEFAULT 'System',
            actor_role VARCHAR(32) DEFAULT 'system',
            assigned_to_user_id INT UNSIGNED NULL,
            notes TEXT,
            created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_history_order (order_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $db->exec("CREATE TABLE IF NOT EXISTS messages (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            phone_number VARCHAR(32) NOT NULL,
            sender_name VARCHAR(150) DEFAULT 'User',
            message MEDIUMTEXT NOT NULL,
            direction VARCHAR(16) NOT NULL,
            channel VARCHAR(40) NOT NULL DEFAULT 'meta_whatsapp',
            status VARCHAR(40) DEFAULT 'received',
            raw_payload LONGTEXT,
            ai_model VARCHAR(100) DEFAULT NULL,
            latency_ms DOUBLE DEFAULT 0,
            media_type VARCHAR(32) DEFAULT NULL,
            media_url TEXT,
            media_filename VARCHAR(255) DEFAULT NULL,
            sent_by_user_id INT UNSIGNED NULL,
            sent_by_role VARCHAR(32) DEFAULT '',
            order_id INT UNSIGNED NULL,
            created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_messages_phone (phone_number),
            INDEX idx_messages_created (created_at),
            INDEX idx_messages_order (order_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $db->exec("CREATE TABLE IF NOT EXISTS meta_conversations (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            phone_number VARCHAR(32) NOT NULL UNIQUE,
            meta_conversation_id VARCHAR(128) DEFAULT '',
            origin_type VARCHAR(40) DEFAULT 'service',
            pricing_category VARCHAR(40) DEFAULT 'service',
            is_billable TINYINT(1) DEFAULT 0,
            expiration_timestamp BIGINT DEFAULT 0,
            last_inbound_time TIMESTAMP NULL DEFAULT NULL,
            window_opened_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $db->exec("CREATE TABLE IF NOT EXISTS contact_settings (
            phone_number VARCHAR(32) PRIMARY KEY,
            bot_enabled TINYINT(1) DEFAULT 1,
            assigned_agent VARCHAR(120) DEFAULT 'Support Team',
            assigned_sales_id INT UNSIGNED NULL,
            tags VARCHAR(255) DEFAULT 'Lead',
            notes TEXT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $db->exec("CREATE TABLE IF NOT EXISTS templates (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(180) NOT NULL,
            category VARCHAR(80) DEFAULT 'General',
            content TEXT NOT NULL,
            shortcut VARCHAR(80) DEFAULT '',
            stage_key VARCHAR(40) DEFAULT '',
            is_approval_template TINYINT(1) DEFAULT 0,
            meta_template_name VARCHAR(120) DEFAULT '',
            created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_templates_stage_key (stage_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $db->exec("CREATE TABLE IF NOT EXISTS bookings (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            phone_number VARCHAR(32) NOT NULL,
            customer_name VARCHAR(150) DEFAULT 'Customer',
            service VARCHAR(150) NOT NULL,
            date_time VARCHAR(64) NOT NULL,
            status VARCHAR(32) DEFAULT 'confirmed',
            notes TEXT,
            created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_bookings_phone (phone_number)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $db->exec("CREATE TABLE IF NOT EXISTS webhook_logs (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            source VARCHAR(50) DEFAULT 'meta',
            payload LONGTEXT,
            status VARCHAR(40) DEFAULT 'received',
            created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $db->exec("CREATE TABLE IF NOT EXISTS leads (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            phone_number VARCHAR(32) NOT NULL,
            customer_name VARCHAR(150) DEFAULT 'Lead',
            business_name VARCHAR(180) DEFAULT '',
            category VARCHAR(120) DEFAULT '',
            area VARCHAR(120) DEFAULT '',
            website VARCHAR(255) DEFAULT '',
            source VARCHAR(120) DEFAULT 'Broadcast / Manual',
            status VARCHAR(40) DEFAULT 'New',
            last_messaged_at TIMESTAMP NULL DEFAULT NULL,
            notes TEXT,
            created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_leads_phone (phone_number)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $db->exec("CREATE TABLE IF NOT EXISTS security_events (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            phone_number VARCHAR(32) DEFAULT '',
            event_type VARCHAR(64) DEFAULT 'scan',
            description TEXT,
            created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $db->exec("CREATE TABLE IF NOT EXISTS call_logs (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            call_id VARCHAR(128) NOT NULL UNIQUE,
            phone_number VARCHAR(32) NOT NULL,
            caller_name VARCHAR(150) DEFAULT 'Customer',
            direction VARCHAR(20) NOT NULL DEFAULT 'inbound',
            status VARCHAR(32) NOT NULL DEFAULT 'ringing',
            sdp_offer MEDIUMTEXT,
            sdp_answer MEDIUMTEXT,
            duration_seconds INT DEFAULT 0,
            raw_payload LONGTEXT,
            started_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
            ended_at TIMESTAMP NULL DEFAULT NULL,
            updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_call_logs_phone (phone_number)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } else {
        // SQLite tables
        $db->exec("CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            email TEXT NOT NULL UNIQUE,
            phone TEXT DEFAULT '',
            password_hash TEXT NOT NULL,
            role TEXT NOT NULL DEFAULT 'sales',
            is_available INTEGER NOT NULL DEFAULT 1,
            max_concurrent_orders INTEGER NOT NULL DEFAULT 1,
            is_active INTEGER NOT NULL DEFAULT 1,
            last_login_at TIMESTAMP,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");

        $db->exec("CREATE TABLE IF NOT EXISTS user_sessions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            token TEXT NOT NULL UNIQUE,
            expires_at DATETIME NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");

        $db->exec("CREATE TABLE IF NOT EXISTS orders (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            order_code TEXT NOT NULL UNIQUE,
            phone_number TEXT NOT NULL,
            customer_name TEXT NOT NULL DEFAULT 'Customer',
            title TEXT NOT NULL,
            service_type TEXT NOT NULL DEFAULT 'General Printing',
            requirements TEXT DEFAULT '',
            quantity TEXT DEFAULT '',
            size_specs TEXT DEFAULT '',
            estimated_amount REAL NOT NULL DEFAULT 0,
            final_bill_amount REAL NOT NULL DEFAULT 0,
            advance_paid REAL NOT NULL DEFAULT 0,
            balance_due REAL NOT NULL DEFAULT 0,
            invoice_number TEXT DEFAULT '',
            invoice_url TEXT DEFAULT '',
            bill_status TEXT NOT NULL DEFAULT 'unbilled',
            dispatch_tracking TEXT DEFAULT '',
            delivery_address TEXT DEFAULT '',
            priority TEXT NOT NULL DEFAULT 'normal',
            due_date TEXT DEFAULT '',
            stage TEXT NOT NULL DEFAULT 'pending_approval',
            approved_by_user_id INTEGER,
            approved_at DATETIME,
            assigned_sales_id INTEGER,
            assigned_designer_id INTEGER,
            assigned_production_id INTEGER,
            assigned_accounts_id INTEGER,
            assigned_dispatch_id INTEGER,
            design_file_url TEXT DEFAULT '',
            design_approved_by_customer INTEGER NOT NULL DEFAULT 0,
            design_approved_at DATETIME,
            production_completed_at DATETIME,
            billed_at DATETIME,
            dispatched_at DATETIME,
            completed_at DATETIME,
            created_by_user_id INTEGER,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");

        $db->exec("CREATE TABLE IF NOT EXISTS order_stage_history (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            order_id INTEGER NOT NULL,
            from_stage TEXT DEFAULT '',
            to_stage TEXT NOT NULL,
            action_type TEXT NOT NULL,
            actor_user_id INTEGER,
            actor_name TEXT DEFAULT 'System',
            actor_role TEXT DEFAULT 'system',
            assigned_to_user_id INTEGER,
            notes TEXT DEFAULT '',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");

        $db->exec("CREATE TABLE IF NOT EXISTS messages (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            phone_number TEXT NOT NULL,
            sender_name TEXT DEFAULT 'User',
            message TEXT NOT NULL,
            direction TEXT NOT NULL,
            channel TEXT NOT NULL DEFAULT 'meta_whatsapp',
            status TEXT DEFAULT 'received',
            raw_payload TEXT,
            ai_model TEXT,
            latency_ms REAL DEFAULT 0,
            media_type TEXT,
            media_url TEXT,
            media_filename TEXT,
            sent_by_user_id INTEGER,
            sent_by_role TEXT DEFAULT '',
            order_id INTEGER,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");

        $db->exec("CREATE TABLE IF NOT EXISTS meta_conversations (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            phone_number TEXT NOT NULL UNIQUE,
            meta_conversation_id TEXT,
            origin_type TEXT DEFAULT 'service',
            pricing_category TEXT DEFAULT 'service',
            is_billable INTEGER DEFAULT 0,
            expiration_timestamp INTEGER,
            last_inbound_time TIMESTAMP,
            window_opened_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");

        $db->exec("CREATE TABLE IF NOT EXISTS contact_settings (
            phone_number TEXT PRIMARY KEY,
            bot_enabled INTEGER DEFAULT 1,
            assigned_agent TEXT DEFAULT 'Support Team',
            assigned_sales_id INTEGER,
            tags TEXT DEFAULT 'Lead',
            notes TEXT DEFAULT ''
        )");

        $db->exec("CREATE TABLE IF NOT EXISTS templates (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            title TEXT NOT NULL,
            category TEXT DEFAULT 'General',
            content TEXT NOT NULL,
            shortcut TEXT DEFAULT '',
            stage_key TEXT DEFAULT '',
            is_approval_template INTEGER DEFAULT 0,
            meta_template_name TEXT DEFAULT '',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");

        $db->exec("CREATE TABLE IF NOT EXISTS bookings (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            phone_number TEXT NOT NULL,
            customer_name TEXT DEFAULT 'Customer',
            service TEXT NOT NULL,
            date_time TEXT NOT NULL,
            status TEXT DEFAULT 'confirmed',
            notes TEXT DEFAULT '',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");

        $db->exec("CREATE TABLE IF NOT EXISTS webhook_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            source TEXT DEFAULT 'meta',
            payload TEXT,
            status TEXT DEFAULT 'received',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");

        $db->exec("CREATE TABLE IF NOT EXISTS leads (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            phone_number TEXT NOT NULL,
            customer_name TEXT DEFAULT 'Lead',
            business_name TEXT DEFAULT '',
            category TEXT DEFAULT '',
            area TEXT DEFAULT '',
            website TEXT DEFAULT '',
            source TEXT DEFAULT 'Broadcast / Manual',
            status TEXT DEFAULT 'New',
            last_messaged_at TIMESTAMP,
            notes TEXT DEFAULT '',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");

        $db->exec("CREATE TABLE IF NOT EXISTS security_events (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            phone_number TEXT,
            event_type TEXT DEFAULT 'scan',
            description TEXT DEFAULT '',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");

        $db->exec("CREATE TABLE IF NOT EXISTS call_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            call_id TEXT NOT NULL UNIQUE,
            phone_number TEXT NOT NULL,
            caller_name TEXT DEFAULT 'Customer',
            direction TEXT NOT NULL DEFAULT 'inbound',
            status TEXT NOT NULL DEFAULT 'ringing',
            sdp_offer TEXT,
            sdp_answer TEXT,
            duration_seconds INTEGER DEFAULT 0,
            raw_payload TEXT,
            started_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            ended_at TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )");
    }

    // Migrate missing columns safely for pre-existing tables
    dbAddColumnIfMissing($db, 'messages', 'sent_by_user_id', 'INT UNSIGNED NULL', 'INTEGER');
    dbAddColumnIfMissing($db, 'messages', 'sent_by_role', "VARCHAR(32) DEFAULT ''", "TEXT DEFAULT ''");
    dbAddColumnIfMissing($db, 'messages', 'order_id', 'INT UNSIGNED NULL', 'INTEGER');

    dbAddColumnIfMissing($db, 'contact_settings', 'assigned_sales_id', 'INT UNSIGNED NULL', 'INTEGER');

    dbAddColumnIfMissing($db, 'templates', 'stage_key', "VARCHAR(40) DEFAULT ''", "TEXT DEFAULT ''");
    dbAddColumnIfMissing($db, 'templates', 'is_approval_template', 'TINYINT(1) DEFAULT 0', 'INTEGER DEFAULT 0');
    dbAddColumnIfMissing($db, 'templates', 'meta_template_name', "VARCHAR(120) DEFAULT ''", "TEXT DEFAULT ''");

    // Seed default team role accounts if empty
    try {
        $uCnt = (int)$db->query("SELECT COUNT(*) FROM users")->fetchColumn();
        if ($uCnt === 0) {
            $defaults = [
                ['Hitesh Thakre', 'admin@printingtask.com', 'Printingtask@634', 'superadmin', 99],
                ['Sales Executive', 'sales@printingtask.com', 'Sales@123', 'sales', 20],
                ['Lead Designer', 'designer@printingtask.com', 'Designer@123', 'designer', 1],
                ['Production Manager', 'production@printingtask.com', 'Prod@123', 'production', 5],
                ['Accounts Team', 'accounts@printingtask.com', 'Accounts@123', 'accounts', 10],
                ['Dispatch Team', 'dispatch@printingtask.com', 'Dispatch@123', 'dispatch', 10],
            ];
            $uStmt = $db->prepare("INSERT INTO users (name, email, phone, password_hash, role, is_available, max_concurrent_orders, is_active) VALUES (?, ?, '', ?, ?, 1, ?, 1)");
            foreach ($defaults as $u) {
                $hash = password_hash($u[2], PASSWORD_BCRYPT);
                $uStmt->execute([$u[0], $u[1], $hash, $u[3], $u[4]]);
            }
        }
    } catch (Exception $e) {
        // Ignore race condition on simultaneous first boot
    }

    // Seed default approval/workflow templates if their stage_key is not present yet
    try {
        $tCnt = (int)$db->query("SELECT COUNT(*) FROM templates")->fetchColumn();
        if ($tCnt === 0) {
            $stmtOld = $db->prepare("INSERT INTO templates (title, category, content) VALUES (?, ?, ?)");
            $stmtOld->execute(["Order Ready for Pickup", "Orders", "Hi {{name}}! Your printing order is ready for pickup. Feel free to collect it during our store hours!"]);
            $stmtOld->execute(["Design Proof Approval", "Proofs", "Hello {{name}}, your requested design sample is ready for review. Please reply to approve or request revisions."]);
            $stmtOld->execute(["Special 20% Discount", "Promotions", "Exciting news {{name}}! Enjoy 20% off all color printing and spiral binding this week. Place your order now!"]);
        }

        $workflowTemplates = [
            ['Order Approved & Designer Assigned', 'Workflow', "✅ Hi {{name}}, great news! Your printing order *{{order_code}}* ({{title}}) has been approved. Our designer *{{designer_name}}* has started working on your design and will connect with you shortly!", '/order-approved', 'designing', 0],
            ['Final Design Approval Request', 'Approvals', "🎨 Hi {{name}}, your design for order *{{order_code}}* ({{title}}) is ready for final review!\n\nPlease inspect the design carefully and tap *Approve Design* below (or reply *APPROVE*) to move your order into printing & production.", '/approve-design', 'design_approval_sent', 1],
            ['Moved to Printing & Production', 'Workflow', "🖨️ Hi {{name}}, thank you for approving the final design! Your order *{{order_code}}* ({{title}}) has now moved to our Production team for printing.", '/production-started', 'production', 0],
            ['Final Bill & Invoice Ready', 'Billing', "🧾 Hi {{name}}, printing for your order *{{order_code}}* ({{title}}) is complete!\n\n• *Invoice No:* {{invoice_number}}\n• *Total Bill:* ₹{{final_bill_amount}}\n• *Advance Paid:* ₹{{advance_paid}}\n• *Balance Due:* ₹{{balance_due}}\n\nYour order is moving to Dispatch with your bill.", '/send-bill', 'accounts', 1],
            ['Order Dispatched & Bill Handover', 'Dispatch', "🚚 Hi {{name}}, your order *{{order_code}}* ({{title}}) along with Invoice *{{invoice_number}}* has been dispatched!\n\n• *Tracking / Handover:* {{dispatch_tracking}}\n• *Balance Due:* ₹{{balance_due}}\n\nPlease confirm once you receive your order and bill!", '/dispatch', 'dispatch', 1],
            ['Order Completed & Delivered', 'Workflow', "🎉 Thank you {{name}}! Your printing order *{{order_code}}* ({{title}}) is now completed and delivered. Thank you for choosing *printingtask*!", '/completed', 'completed', 0],
        ];
        $chkStmt = $db->prepare("SELECT COUNT(*) FROM templates WHERE stage_key = ?");
        $insStmt = $db->prepare("INSERT INTO templates (title, category, content, shortcut, stage_key, is_approval_template) VALUES (?, ?, ?, ?, ?, ?)");
        foreach ($workflowTemplates as $wt) {
            $chkStmt->execute([$wt[4]]);
            if ((int)$chkStmt->fetchColumn() === 0) {
                $insStmt->execute($wt);
            }
        }
    } catch (Exception $e) {
        // Ignore seed errors
    }
}

function getAppDb($env, $sqlitePath) {
    $driver = strtolower(trim($env['DB_DRIVER'] ?? ''));
    $dbHost = trim($env['DB_HOST'] ?? '127.0.0.1');
    $dbPort = trim($env['DB_PORT'] ?? '3306');
    $dbName = trim($env['DB_NAME'] ?? '');
    $dbUser = trim($env['DB_USER'] ?? '');
    $dbPass = $env['DB_PASS'] ?? '';

    $shouldTryMysql = ($driver === 'mysql') || ($driver !== 'sqlite' && $dbName !== '' && $dbUser !== '');

    if ($shouldTryMysql && $dbName !== '' && $dbUser !== '') {
        try {
            $dsn = "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset=utf8mb4";
            $db = new PDO($dsn, $dbUser, $dbPass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            @$db->exec("SET NAMES utf8mb4");
            @$db->exec("SET time_zone = '+00:00'");
            $GLOBALS['ACTIVE_DB_DRIVER'] = 'mysql';
            $GLOBALS['DB_LAST_ERROR'] = '';
            ensureAppSchema($db);
            return $db;
        } catch (Exception $e) {
            $GLOBALS['DB_LAST_ERROR'] = 'MySQL error: ' . $e->getMessage();
        }
    }

    try {
        $dir = dirname($sqlitePath);
        if (!is_dir($dir)) @mkdir($dir, 0755, true);
        $db = new PDO("sqlite:" . $sqlitePath);
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        @$db->exec("PRAGMA journal_mode = WAL");
        @$db->exec("PRAGMA busy_timeout = 5000");
        $GLOBALS['ACTIVE_DB_DRIVER'] = 'sqlite';
        ensureAppSchema($db);
        return $db;
    } catch (Exception $e) {
        $GLOBALS['DB_LAST_ERROR'] .= ($GLOBALS['DB_LAST_ERROR'] ? ' | ' : '') . 'SQLite error: ' . $e->getMessage();
        return null;
    }
}

function dbUpsertContactSettings($db, $phone, array $fields) {
    if (!$db || empty($phone) || empty($fields)) return false;
    $allowed = ['bot_enabled', 'assigned_agent', 'assigned_sales_id', 'tags', 'notes'];

    $norm = dbNormalizePhone($phone);
    $targetPhone = $phone;
    try {
        $exStmt = $db->prepare("SELECT phone_number FROM contact_settings WHERE REPLACE(phone_number, '+', '') = ? OR phone_number = ? LIMIT 1");
        $exStmt->execute([$norm, $phone]);
        $existing = $exStmt->fetchColumn();
        if ($existing !== false && $existing !== '') {
            $targetPhone = $existing;
        }
    } catch (Exception $e) {}

    $cols = ['phone_number'];
    $vals = [$targetPhone];
    $updates = [];

    foreach ($fields as $k => $v) {
        if (!in_array($k, $allowed, true)) continue;
        $cols[] = $k;
        $vals[] = $v;
        if (dbIsMysql($db)) {
            $updates[] = "`{$k}` = VALUES(`{$k}`)";
        } else {
            $updates[] = "\"{$k}\" = excluded.\"{$k}\"";
        }
    }
    if (count($cols) === 1) return false;

    $placeholders = implode(', ', array_fill(0, count($cols), '?'));
    $colList = implode(', ', $cols);
    $updateSql = implode(', ', $updates);

    if (dbIsMysql($db)) {
        $sql = "INSERT INTO contact_settings ({$colList}) VALUES ({$placeholders}) ON DUPLICATE KEY UPDATE {$updateSql}";
    } else {
        $sql = "INSERT INTO contact_settings ({$colList}) VALUES ({$placeholders}) ON CONFLICT(phone_number) DO UPDATE SET {$updateSql}";
    }
    $stmt = $db->prepare($sql);
    $ok = $stmt->execute($vals);
    if ($ok && $norm !== '') {
        try {
            $delStmt = $db->prepare("DELETE FROM contact_settings WHERE REPLACE(phone_number, '+', '') = ? AND phone_number != ?");
            $delStmt->execute([$norm, $targetPhone]);
        } catch (Exception $e) {}
    }
    return $ok;
}

function dbUpsertMetaConversation($db, $phone, array $data, $mode = 'expiration') {
    if (!$db || empty($phone)) return false;
    $cleanPhone = dbNormalizePhone($phone) ?: $phone;
    $now = dbUtcNow();
    $isMysql = dbIsMysql($db);

    if ($mode === 'expired') {
        if ($isMysql) {
            $stmt = $db->prepare("INSERT INTO meta_conversations (phone_number, origin_type, pricing_category, is_billable, expiration_timestamp, updated_at) VALUES (?, 'expired', 'service', 1, 0, ?) ON DUPLICATE KEY UPDATE origin_type = 'expired', expiration_timestamp = 0, updated_at = VALUES(updated_at)");
            return $stmt->execute([$cleanPhone, $now]);
        } else {
            $stmt = $db->prepare("INSERT INTO meta_conversations (phone_number, origin_type, pricing_category, is_billable, expiration_timestamp, updated_at) VALUES (?, 'expired', 'service', 1, 0, ?) ON CONFLICT(phone_number) DO UPDATE SET origin_type = 'expired', expiration_timestamp = 0, updated_at = excluded.updated_at");
            return $stmt->execute([$cleanPhone, $now]);
        }
    }

    if ($mode === 'inbound_open') {
        $expTs = (int)($data['expiration_timestamp'] ?? (time() + 86400));
        if ($isMysql) {
            $stmt = $db->prepare("INSERT INTO meta_conversations (phone_number, origin_type, pricing_category, is_billable, expiration_timestamp, last_inbound_time, updated_at) VALUES (?, 'free_customer_service', 'service', 0, ?, ?, ?) ON DUPLICATE KEY UPDATE origin_type = 'free_customer_service', is_billable = 0, expiration_timestamp = VALUES(expiration_timestamp), last_inbound_time = VALUES(last_inbound_time), updated_at = VALUES(updated_at)");
            return $stmt->execute([$cleanPhone, $expTs, $now, $now]);
        } else {
            $stmt = $db->prepare("INSERT INTO meta_conversations (phone_number, origin_type, pricing_category, is_billable, expiration_timestamp, last_inbound_time, updated_at) VALUES (?, 'free_customer_service', 'service', 0, ?, ?, ?) ON CONFLICT(phone_number) DO UPDATE SET origin_type = 'free_customer_service', is_billable = 0, expiration_timestamp = excluded.expiration_timestamp, last_inbound_time = excluded.last_inbound_time, updated_at = excluded.updated_at");
            return $stmt->execute([$cleanPhone, $expTs, $now, $now]);
        }
    }

    if ($mode === 'free_service') {
        $fallbackExp = (int)($data['expiration_timestamp'] ?? (time() + 86400));
        $nowTs = time();
        if ($isMysql) {
            $stmt = $db->prepare("INSERT INTO meta_conversations (phone_number, origin_type, pricing_category, is_billable, expiration_timestamp, updated_at) VALUES (?, 'free_customer_service', 'service', 0, ?, ?) ON DUPLICATE KEY UPDATE origin_type = 'free_customer_service', pricing_category = 'service', is_billable = 0, expiration_timestamp = CASE WHEN COALESCE(expiration_timestamp, 0) > ? THEN expiration_timestamp ELSE VALUES(expiration_timestamp) END, updated_at = VALUES(updated_at)");
            return $stmt->execute([$cleanPhone, $fallbackExp, $now, $nowTs]);
        } else {
            $stmt = $db->prepare("INSERT INTO meta_conversations (phone_number, origin_type, pricing_category, is_billable, expiration_timestamp, updated_at) VALUES (?, 'free_customer_service', 'service', 0, ?, ?) ON CONFLICT(phone_number) DO UPDATE SET origin_type = 'free_customer_service', pricing_category = 'service', is_billable = 0, expiration_timestamp = CASE WHEN COALESCE(meta_conversations.expiration_timestamp, 0) > ? THEN meta_conversations.expiration_timestamp ELSE excluded.expiration_timestamp END, updated_at = excluded.updated_at");
            return $stmt->execute([$cleanPhone, $fallbackExp, $now, $nowTs]);
        }
    }

    // Default: 'expiration'
    $metaConvId = (string)($data['meta_conversation_id'] ?? '');
    $originType = (string)($data['origin_type'] ?? 'service');
    $pricingCat = (string)($data['pricing_category'] ?? 'service');
    $isBillable = (int)($data['is_billable'] ?? 0);
    $expTs = (int)($data['expiration_timestamp'] ?? 0);

    if ($isMysql) {
        $stmt = $db->prepare("INSERT INTO meta_conversations (phone_number, meta_conversation_id, origin_type, pricing_category, is_billable, expiration_timestamp, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE meta_conversation_id = COALESCE(NULLIF(VALUES(meta_conversation_id), ''), meta_conversation_id), origin_type = VALUES(origin_type), pricing_category = VALUES(pricing_category), is_billable = VALUES(is_billable), expiration_timestamp = GREATEST(COALESCE(expiration_timestamp, 0), VALUES(expiration_timestamp)), updated_at = VALUES(updated_at)");
        return $stmt->execute([$cleanPhone, $metaConvId, $originType, $pricingCat, $isBillable, $expTs, $now]);
    } else {
        $stmt = $db->prepare("INSERT INTO meta_conversations (phone_number, meta_conversation_id, origin_type, pricing_category, is_billable, expiration_timestamp, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?) ON CONFLICT(phone_number) DO UPDATE SET meta_conversation_id = COALESCE(NULLIF(excluded.meta_conversation_id, ''), meta_conversations.meta_conversation_id), origin_type = excluded.origin_type, pricing_category = excluded.pricing_category, is_billable = excluded.is_billable, expiration_timestamp = MAX(COALESCE(meta_conversations.expiration_timestamp, 0), excluded.expiration_timestamp), updated_at = excluded.updated_at");
        return $stmt->execute([$cleanPhone, $metaConvId, $originType, $pricingCat, $isBillable, $expTs, $now]);
    }
}

function dbUpsertCallLog($db, $callId, array $data, $isEnd = false) {
    if (!$db || empty($callId)) return false;
    $now = dbUtcNow();
    $isMysql = dbIsMysql($db);
    $phone = $data['phone_number'] ?? '';
    $callerName = $data['caller_name'] ?? 'Customer';
    $direction = $data['direction'] ?? 'inbound';
    $status = $data['status'] ?? 'ringing';
    $rawPayload = $data['raw_payload'] ?? '';

    if (!$isEnd) {
        $sdpOffer = $data['sdp_offer'] ?? '';
        if ($isMysql) {
            $stmt = $db->prepare("INSERT INTO call_logs (call_id, phone_number, caller_name, direction, status, sdp_offer, raw_payload, started_at, updated_at) VALUES (?, ?, ?, ?, 'ringing', ?, ?, ?, ?) ON DUPLICATE KEY UPDATE status='ringing', sdp_offer=VALUES(sdp_offer), raw_payload=VALUES(raw_payload), updated_at=VALUES(updated_at)");
            return $stmt->execute([$callId, $phone, $callerName, $direction, $sdpOffer, $rawPayload, $now, $now]);
        } else {
            $stmt = $db->prepare("INSERT INTO call_logs (call_id, phone_number, caller_name, direction, status, sdp_offer, raw_payload, started_at, updated_at) VALUES (?, ?, ?, ?, 'ringing', ?, ?, ?, ?) ON CONFLICT(call_id) DO UPDATE SET status='ringing', sdp_offer=excluded.sdp_offer, raw_payload=excluded.raw_payload, updated_at=excluded.updated_at");
            return $stmt->execute([$callId, $phone, $callerName, $direction, $sdpOffer, $rawPayload, $now, $now]);
        }
    }

    $duration = (int)($data['duration_seconds'] ?? 0);
    if ($isMysql) {
        $stmt = $db->prepare("INSERT INTO call_logs (call_id, phone_number, caller_name, direction, status, duration_seconds, raw_payload, ended_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE status=VALUES(status), duration_seconds=GREATEST(COALESCE(duration_seconds,0), VALUES(duration_seconds)), raw_payload=VALUES(raw_payload), ended_at=VALUES(ended_at), updated_at=VALUES(updated_at)");
        return $stmt->execute([$callId, $phone, $callerName, $direction, $status, $duration, $rawPayload, $now, $now]);
    } else {
        $stmt = $db->prepare("INSERT INTO call_logs (call_id, phone_number, caller_name, direction, status, duration_seconds, raw_payload, ended_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?) ON CONFLICT(call_id) DO UPDATE SET status=excluded.status, duration_seconds=MAX(COALESCE(duration_seconds,0), excluded.duration_seconds), raw_payload=excluded.raw_payload, ended_at=excluded.ended_at, updated_at=excluded.updated_at");
        return $stmt->execute([$callId, $phone, $callerName, $direction, $status, $duration, $rawPayload, $now, $now]);
    }
}

function verifyAndUpgradePassword($db, array $userRow, $plainPassword) {
    $stored = (string)($userRow['password_hash'] ?? '');
    if ($stored === '' || $plainPassword === '') return false;

    if (strpos($stored, 'sha256:') === 0) {
        $expectedHex = substr($stored, 7);
        $actualHex = hash('sha256', $plainPassword);
        if (hash_equals(strtolower($expectedHex), strtolower($actualHex))) {
            // Auto-upgrade to bcrypt
            $newHash = password_hash($plainPassword, PASSWORD_BCRYPT);
            if ($newHash && $db) {
                try {
                    $uStmt = $db->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
                    $uStmt->execute([$newHash, (int)$userRow['id']]);
                } catch (Exception $e) {}
            }
            return true;
        }
        return false;
    }

    return password_verify($plainPassword, $stored);
}

function extractRequestAuthToken() {
    $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? ($_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
    if (empty($authHeader) && function_exists('getallheaders')) {
        $headers = @getallheaders();
        if (is_array($headers)) {
            foreach ($headers as $k => $v) {
                if (strtolower($k) === 'authorization') {
                    $authHeader = $v;
                    break;
                }
            }
        }
    }
    if (!empty($authHeader) && preg_match('/Bearer\s+([A-Za-z0-9_\-\.]+)/i', $authHeader, $m)) {
        return trim($m[1]);
    }
    if (!empty($_SERVER['HTTP_X_AUTH_TOKEN'])) {
        return trim($_SERVER['HTTP_X_AUTH_TOKEN']);
    }
    if (!empty($_COOKIE['pt_auth_token'])) {
        return trim($_COOKIE['pt_auth_token']);
    }
    if (!empty($_GET['auth_token'])) {
        return trim($_GET['auth_token']);
    }
    return '';
}

function getAuthenticatedUser($db) {
    if (!$db) return null;
    $token = extractRequestAuthToken();
    if ($token === '') return null;

    $now = dbUtcNow();
    try {
        $stmt = $db->prepare("
            SELECT u.id, u.name, u.email, u.phone, u.role, u.is_available, u.max_concurrent_orders, u.is_active, u.last_login_at
            FROM user_sessions s
            INNER JOIN users u ON s.user_id = u.id
            WHERE s.token = ? AND s.expires_at > ? AND u.is_active = 1
            LIMIT 1
        ");
        $stmt->execute([$token, $now]);
        $user = $stmt->fetch();
        if (!$user) return null;
        $user['id'] = (int)$user['id'];
        $user['is_available'] = (bool)$user['is_available'];
        $user['max_concurrent_orders'] = (int)$user['max_concurrent_orders'];
        $user['is_active'] = (bool)$user['is_active'];
        return $user;
    } catch (Exception $e) {
        return null;
    }
}

function setAuthCookie($token, $expiresTs) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['SERVER_PORT'] ?? '') == 443);
    if (PHP_VERSION_ID >= 70300) {
        @setcookie('pt_auth_token', $token, [
            'expires' => $expiresTs,
            'path' => '/',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax'
        ]);
    } else {
        @setcookie('pt_auth_token', $token, $expiresTs, '/; samesite=Lax', '', $isHttps, true);
    }
}
