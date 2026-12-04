-- ============================================================================
-- printingtask WhatsApp Business CRM & Multi-Role Printing Order Workflow
-- Complete MySQL / MariaDB Schema for phpMyAdmin (Database: u862239114_whatsapp_bot)
-- Safe to run multiple times (idempotent CREATE TABLE IF NOT EXISTS & seeded defaults)
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+00:00';
SET FOREIGN_KEY_CHECKS = 0;

-- ----------------------------------------------------------------------------
-- 1. Team Users & Department Roles
-- Roles: superadmin, sales, designer, production, accounts, dispatch
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Persistent Login Sessions
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS user_sessions (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    token VARCHAR(128) NOT NULL UNIQUE,
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_user_sessions_user (user_id),
    INDEX idx_user_sessions_expires (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Printing Orders Pipeline
-- Stages: pending_approval -> waiting_designer -> designing -> design_approval_sent
--         -> production -> accounts -> dispatch -> completed | rejected
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS orders (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Order Stage Audit History
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS order_stage_history (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. WhatsApp Chat Messages
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS messages (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Meta 24-Hour Free Service Window Tracker
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS meta_conversations (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. Contact Settings, Bot Toggle & Stage Tagging
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS contact_settings (
    phone_number VARCHAR(32) PRIMARY KEY,
    bot_enabled TINYINT(1) DEFAULT 1,
    assigned_agent VARCHAR(120) DEFAULT 'Support Team',
    assigned_sales_id INT UNSIGNED NULL,
    tags VARCHAR(255) DEFAULT 'Lead',
    notes TEXT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. Message & Stage Approval Templates
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS templates (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. Bookings & Consultations
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS bookings (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    phone_number VARCHAR(32) NOT NULL,
    customer_name VARCHAR(150) DEFAULT 'Customer',
    service VARCHAR(150) NOT NULL,
    date_time VARCHAR(64) NOT NULL,
    status VARCHAR(32) DEFAULT 'confirmed',
    notes TEXT,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_bookings_phone (phone_number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 10. Webhook Debug Logs
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS webhook_logs (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    source VARCHAR(50) DEFAULT 'meta',
    payload LONGTEXT,
    status VARCHAR(40) DEFAULT 'received',
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 11. CRM Leads & Broadcast Targets
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS leads (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 12. Security Audit Events
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS security_events (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    phone_number VARCHAR(32) DEFAULT '',
    event_type VARCHAR(64) DEFAULT 'scan',
    description TEXT,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 13. WhatsApp Cloud Calling Logs
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS call_logs (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- SEED 1: Default Department Role Accounts
-- Note: SHA-256 hashes are automatically upgraded to bcrypt on first login.
-- ----------------------------------------------------------------------------
INSERT IGNORE INTO users (name, email, phone, password_hash, role, is_available, max_concurrent_orders, is_active) VALUES
('Hitesh Thakre', 'admin@printingtask.com', '', CONCAT('sha256:', SHA2('Printingtask@634', 256)), 'superadmin', 1, 99, 1),
('Sales Executive', 'sales@printingtask.com', '', CONCAT('sha256:', SHA2('Sales@123', 256)), 'sales', 1, 20, 1),
('Lead Designer', 'designer@printingtask.com', '', CONCAT('sha256:', SHA2('Designer@123', 256)), 'designer', 1, 1, 1),
('Production Manager', 'production@printingtask.com', '', CONCAT('sha256:', SHA2('Prod@123', 256)), 'production', 1, 5, 1),
('Accounts Team', 'accounts@printingtask.com', '', CONCAT('sha256:', SHA2('Accounts@123', 256)), 'accounts', 1, 10, 1),
('Dispatch Team', 'dispatch@printingtask.com', '', CONCAT('sha256:', SHA2('Dispatch@123', 256)), 'dispatch', 1, 10, 1);

-- ----------------------------------------------------------------------------
-- SEED 2: Default Workflow & Customer Approval Templates
-- ----------------------------------------------------------------------------
INSERT INTO templates (title, category, content, shortcut, stage_key, is_approval_template)
SELECT 'Order Approved & Designer Assigned', 'Workflow',
       '✅ Hi {{name}}, great news! Your printing order *{{order_code}}* ({{title}}) has been approved. Our designer *{{designer_name}}* has started working on your design and will connect with you shortly!',
       '/order-approved', 'designing', 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM templates WHERE stage_key = 'designing');

INSERT INTO templates (title, category, content, shortcut, stage_key, is_approval_template)
SELECT 'Final Design Approval Request', 'Approvals',
       '🎨 Hi {{name}}, your design for order *{{order_code}}* ({{title}}) is ready for final review!\n\nPlease inspect the design carefully and tap *Approve Design* below (or reply *APPROVE*) to move your order into printing & production.',
       '/approve-design', 'design_approval_sent', 1
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM templates WHERE stage_key = 'design_approval_sent');

INSERT INTO templates (title, category, content, shortcut, stage_key, is_approval_template)
SELECT 'Moved to Printing & Production', 'Workflow',
       '🖨️ Hi {{name}}, thank you for approving the final design! Your order *{{order_code}}* ({{title}}) has now moved to our Production team for printing.',
       '/production-started', 'production', 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM templates WHERE stage_key = 'production');

INSERT INTO templates (title, category, content, shortcut, stage_key, is_approval_template)
SELECT 'Final Bill & Invoice Ready', 'Billing',
       '🧾 Hi {{name}}, printing for your order *{{order_code}}* ({{title}}) is complete!\n\n• *Invoice No:* {{invoice_number}}\n• *Total Bill:* ₹{{final_bill_amount}}\n• *Advance Paid:* ₹{{advance_paid}}\n• *Balance Due:* ₹{{balance_due}}\n\nYour order is moving to Dispatch with your bill.',
       '/send-bill', 'accounts', 1
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM templates WHERE stage_key = 'accounts');

INSERT INTO templates (title, category, content, shortcut, stage_key, is_approval_template)
SELECT 'Order Dispatched & Bill Handover', 'Dispatch',
       '🚚 Hi {{name}}, your order *{{order_code}}* ({{title}}) along with Invoice *{{invoice_number}}* has been dispatched!\n\n• *Tracking / Handover:* {{dispatch_tracking}}\n• *Balance Due:* ₹{{balance_due}}\n\nPlease confirm once you receive your order and bill!',
       '/dispatch', 'dispatch', 1
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM templates WHERE stage_key = 'dispatch');

INSERT INTO templates (title, category, content, shortcut, stage_key, is_approval_template)
SELECT 'Order Completed & Delivered', 'Workflow',
       '🎉 Thank you {{name}}! Your printing order *{{order_code}}* ({{title}}) is now completed and delivered. Thank you for choosing *printingtask*!',
       '/completed', 'completed', 0
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM templates WHERE stage_key = 'completed');

SET FOREIGN_KEY_CHECKS = 1;
