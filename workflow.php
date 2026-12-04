<?php
// ============================================================================
// printingtask Multi-Role Printing Order Workflow & Stage Visibility Engine
// Flow: Lead (AI gathers reqs) -> Pending Approval -> Waiting/Designing ->
//       Design Approval Sent -> Production -> Accounts -> Dispatch -> Completed
// ============================================================================

if (realpath(__FILE__) === realpath($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    http_response_code(403);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['error' => 'Direct access forbidden']);
    exit;
}

require_once __DIR__ . '/db.php';

function getOrderStageMeta($stage) {
    $map = [
        'lead' => [
            'key' => 'lead',
            'label' => 'Lead (New Inquiry)',
            'short_label' => 'Lead',
            'badge_class' => 'bg-slate-100 text-slate-700 border-slate-300',
            'icon' => 'fa-user-plus',
            'owner_role' => 'sales'
        ],
        'pending_approval' => [
            'key' => 'pending_approval',
            'label' => 'Pending Approval',
            'short_label' => 'Approval',
            'badge_class' => 'bg-amber-100 text-amber-800 border-amber-300',
            'icon' => 'fa-clock',
            'owner_role' => 'sales'
        ],
        'waiting_designer' => [
            'key' => 'waiting_designer',
            'label' => 'Waiting Free Designer',
            'short_label' => 'Wait Designer',
            'badge_class' => 'bg-orange-100 text-orange-800 border-orange-300',
            'icon' => 'fa-hourglass-half',
            'owner_role' => 'sales'
        ],
        'designing' => [
            'key' => 'designing',
            'label' => 'Designing In Progress',
            'short_label' => 'Designing',
            'badge_class' => 'bg-purple-100 text-purple-800 border-purple-300',
            'icon' => 'fa-pen-nib',
            'owner_role' => 'designer'
        ],
        'design_approval_sent' => [
            'key' => 'design_approval_sent',
            'label' => 'Design Sent For Approval',
            'short_label' => 'Design Approval',
            'badge_class' => 'bg-indigo-100 text-indigo-800 border-indigo-300',
            'icon' => 'fa-check-double',
            'owner_role' => 'designer'
        ],
        'production' => [
            'key' => 'production',
            'label' => 'Printing & Production',
            'short_label' => 'Production',
            'badge_class' => 'bg-blue-100 text-blue-800 border-blue-300',
            'icon' => 'fa-print',
            'owner_role' => 'production'
        ],
        'accounts' => [
            'key' => 'accounts',
            'label' => 'Accounts & Billing',
            'short_label' => 'Accounts',
            'badge_class' => 'bg-cyan-100 text-cyan-800 border-cyan-300',
            'icon' => 'fa-file-invoice-dollar',
            'owner_role' => 'accounts'
        ],
        'dispatch' => [
            'key' => 'dispatch',
            'label' => 'Dispatch & Delivery',
            'short_label' => 'Dispatch',
            'badge_class' => 'bg-teal-100 text-teal-800 border-teal-300',
            'icon' => 'fa-truck-fast',
            'owner_role' => 'dispatch'
        ],
        'completed' => [
            'key' => 'completed',
            'label' => 'Order Completed',
            'short_label' => 'Completed',
            'badge_class' => 'bg-emerald-100 text-emerald-800 border-emerald-300',
            'icon' => 'fa-circle-check',
            'owner_role' => 'sales'
        ],
        'rejected' => [
            'key' => 'rejected',
            'label' => 'Order Rejected',
            'short_label' => 'Rejected',
            'badge_class' => 'bg-rose-100 text-rose-800 border-rose-300',
            'icon' => 'fa-ban',
            'owner_role' => 'sales'
        ],
    ];

    $k = strtolower(trim((string)$stage));
    return $map[$k] ?? $map['lead'];
}

function getOrderAssignedNameForStage(array $order) {
    $st = $order['stage'] ?? '';
    if (in_array($st, ['designing', 'design_approval_sent'], true)) {
        return $order['designer_name'] ?? '';
    }
    if ($st === 'production') return $order['production_name'] ?? '';
    if ($st === 'accounts') return $order['accounts_name'] ?? '';
    if ($st === 'dispatch') return $order['dispatch_name'] ?? '';
    return $order['sales_name'] ?? '';
}

function enrichOrderRow($order) {
    if (!$order || !is_array($order)) return null;
    $order['id'] = (int)$order['id'];
    foreach ([
        'approved_by_user_id', 'assigned_sales_id', 'assigned_designer_id',
        'assigned_production_id', 'assigned_accounts_id', 'assigned_dispatch_id',
        'created_by_user_id'
    ] as $idKey) {
        $order[$idKey] = isset($order[$idKey]) && $order[$idKey] !== null && $order[$idKey] !== '' ? (int)$order[$idKey] : null;
    }
    $order['design_approved_by_customer'] = !empty($order['design_approved_by_customer']);
    $order['estimated_amount'] = (float)($order['estimated_amount'] ?? 0);
    $order['final_bill_amount'] = (float)($order['final_bill_amount'] ?? 0);
    $order['advance_paid'] = (float)($order['advance_paid'] ?? 0);
    $order['balance_due'] = (float)($order['balance_due'] ?? 0);
    $order['stage_meta'] = getOrderStageMeta($order['stage'] ?? 'pending_approval');
    $order['current_assignee_name'] = getOrderAssignedNameForStage($order);
    return $order;
}

function getOrderById($db, $orderId) {
    if (!$db || !$orderId) return null;
    $stmt = $db->prepare("
        SELECT o.*,
               us.name AS sales_name,
               ud.name AS designer_name,
               up.name AS production_name,
               ua.name AS accounts_name,
               udsp.name AS dispatch_name,
               uap.name AS approved_by_name,
               uc.name AS created_by_name
        FROM orders o
        LEFT JOIN users us ON o.assigned_sales_id = us.id
        LEFT JOIN users ud ON o.assigned_designer_id = ud.id
        LEFT JOIN users up ON o.assigned_production_id = up.id
        LEFT JOIN users ua ON o.assigned_accounts_id = ua.id
        LEFT JOIN users udsp ON o.assigned_dispatch_id = udsp.id
        LEFT JOIN users uap ON o.approved_by_user_id = uap.id
        LEFT JOIN users uc ON o.created_by_user_id = uc.id
        WHERE o.id = ?
        LIMIT 1
    ");
    $stmt->execute([(int)$orderId]);
    $row = $stmt->fetch();
    return $row ? enrichOrderRow($row) : null;
}

function getLatestOrderForPhone($db, $phone) {
    if (!$db || empty($phone)) return null;
    $clean = dbNormalizePhone($phone);
    if ($clean === '') $clean = trim((string)$phone);
    $stmt = $db->prepare("
        SELECT o.*,
               us.name AS sales_name,
               ud.name AS designer_name,
               up.name AS production_name,
               ua.name AS accounts_name,
               udsp.name AS dispatch_name,
               uap.name AS approved_by_name,
               uc.name AS created_by_name
        FROM orders o
        LEFT JOIN users us ON o.assigned_sales_id = us.id
        LEFT JOIN users ud ON o.assigned_designer_id = ud.id
        LEFT JOIN users up ON o.assigned_production_id = up.id
        LEFT JOIN users ua ON o.assigned_accounts_id = ua.id
        LEFT JOIN users udsp ON o.assigned_dispatch_id = udsp.id
        LEFT JOIN users uap ON o.approved_by_user_id = uap.id
        LEFT JOIN users uc ON o.created_by_user_id = uc.id
        WHERE REPLACE(o.phone_number, '+', '') = ? OR o.phone_number = ?
        ORDER BY o.id DESC
        LIMIT 1
    ");
    $stmt->execute([$clean, $phone]);
    $row = $stmt->fetch();
    return $row ? enrichOrderRow($row) : null;
}

function canUserAccessOrder($user, $order) {
    if (!$user || !is_array($user)) return false;
    $role = $user['role'] ?? '';
    if ($role === 'superadmin' || $role === 'sales') return true;
    if (!$order || !is_array($order)) return false;

    $stage = $order['stage'] ?? '';
    $uid = (int)($user['id'] ?? 0);

    if ($role === 'designer') {
        return in_array($stage, ['designing', 'design_approval_sent'], true)
            && !empty($order['assigned_designer_id'])
            && (int)$order['assigned_designer_id'] === $uid;
    }
    if ($role === 'production') {
        return $stage === 'production'
            && (empty($order['assigned_production_id']) || (int)$order['assigned_production_id'] === $uid);
    }
    if ($role === 'accounts') {
        return $stage === 'accounts'
            && (empty($order['assigned_accounts_id']) || (int)$order['assigned_accounts_id'] === $uid);
    }
    if ($role === 'dispatch') {
        return $stage === 'dispatch'
            && (empty($order['assigned_dispatch_id']) || (int)$order['assigned_dispatch_id'] === $uid);
    }
    return false;
}

function canUserAccessPhone($db, $user, $phone) {
    if (!$user || !is_array($user)) return false;
    $role = $user['role'] ?? '';
    if ($role === 'superadmin' || $role === 'sales') return true;
    $order = getLatestOrderForPhone($db, $phone);
    return canUserAccessOrder($user, $order);
}

function getUsersWithWorkload($db, $role = null) {
    if (!$db) return [];
    $sql = "SELECT id, name, email, phone, role, is_available, max_concurrent_orders, is_active, last_login_at, created_at FROM users";
    $params = [];
    if (!empty($role)) {
        $sql .= " WHERE role = ?";
        $params[] = $role;
    }
    $sql .= " ORDER BY id ASC";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $users = $stmt->fetchAll();

    // Fetch active workload counts grouped by assignee per role
    $counts = [
        'designer' => [],
        'production' => [],
        'accounts' => [],
        'dispatch' => [],
        'sales' => [],
    ];

    $qMap = [
        'designer' => "SELECT assigned_designer_id AS uid, COUNT(*) AS cnt FROM orders WHERE stage IN ('designing', 'design_approval_sent') AND assigned_designer_id IS NOT NULL GROUP BY assigned_designer_id",
        'production' => "SELECT assigned_production_id AS uid, COUNT(*) AS cnt FROM orders WHERE stage = 'production' AND assigned_production_id IS NOT NULL GROUP BY assigned_production_id",
        'accounts' => "SELECT assigned_accounts_id AS uid, COUNT(*) AS cnt FROM orders WHERE stage = 'accounts' AND assigned_accounts_id IS NOT NULL GROUP BY assigned_accounts_id",
        'dispatch' => "SELECT assigned_dispatch_id AS uid, COUNT(*) AS cnt FROM orders WHERE stage = 'dispatch' AND assigned_dispatch_id IS NOT NULL GROUP BY assigned_dispatch_id",
        'sales' => "SELECT assigned_sales_id AS uid, COUNT(*) AS cnt FROM orders WHERE stage IN ('pending_approval', 'waiting_designer') AND assigned_sales_id IS NOT NULL GROUP BY assigned_sales_id",
    ];

    foreach ($qMap as $rKey => $qSql) {
        try {
            $rRows = $db->query($qSql)->fetchAll();
            foreach ($rRows as $rr) {
                if (!empty($rr['uid'])) {
                    $counts[$rKey][(int)$rr['uid']] = (int)$rr['cnt'];
                }
            }
        } catch (Exception $e) {}
    }

    foreach ($users as &$u) {
        $uid = (int)$u['id'];
        $uRole = $u['role'];
        $u['id'] = $uid;
        $u['is_available'] = (bool)$u['is_available'];
        $u['is_active'] = (bool)$u['is_active'];
        $u['max_concurrent_orders'] = max(1, (int)$u['max_concurrent_orders']);
        $activeCount = $counts[$uRole][$uid] ?? 0;
        $u['active_order_count'] = $activeCount;
        $u['is_free'] = $u['is_active'] && $u['is_available'] && ($activeCount < $u['max_concurrent_orders']);
    }
    unset($u);

    return $users;
}

function findFreeUserForRole($db, $role) {
    $users = getUsersWithWorkload($db, $role);
    $free = array_values(array_filter($users, function ($u) {
        return !empty($u['is_free']);
    }));
    if (empty($free)) return null;
    usort($free, function ($a, $b) {
        if ($a['active_order_count'] === $b['active_order_count']) {
            return $a['id'] <=> $b['id'];
        }
        return $a['active_order_count'] <=> $b['active_order_count'];
    });
    return $free[0];
}

function wfSendWhatsAppText($phone, $text, array $env) {
    $token = $env['WHATSAPP_TOKEN'] ?? '';
    $phoneId = $env['WHATSAPP_PHONE_NUMBER_ID'] ?? '';
    if (empty($token) || empty($phoneId)) return [false, 'Missing WhatsApp credentials'];

    $to = dbNormalizePhone($phone);
    $url = "https://graph.facebook.com/v21.0/{$phoneId}/messages";
    $payload = json_encode([
        'messaging_product' => 'whatsapp',
        'recipient_type' => 'individual',
        'to' => $to,
        'type' => 'text',
        'text' => ['preview_url' => false, 'body' => $text]
    ]);

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Bearer {$token}", "Content-Type: application/json"]);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return [$code >= 200 && $code < 300, $res ?: "HTTP {$code}"];
}

function wfSendWhatsAppInteractiveButtons($phone, $bodyText, array $buttons, array $env) {
    $token = $env['WHATSAPP_TOKEN'] ?? '';
    $phoneId = $env['WHATSAPP_PHONE_NUMBER_ID'] ?? '';
    if (empty($token) || empty($phoneId)) {
        return [false, 'Missing WhatsApp credentials'];
    }

    $to = dbNormalizePhone($phone);
    $formattedButtons = [];
    foreach (array_slice($buttons, 0, 3) as $btn) {
        $formattedButtons[] = [
            'type' => 'reply',
            'reply' => [
                'id' => substr((string)($btn['id'] ?? 'BTN'), 0, 256),
                'title' => mb_substr((string)($btn['title'] ?? 'Confirm'), 0, 20, 'UTF-8')
            ]
        ];
    }

    $url = "https://graph.facebook.com/v21.0/{$phoneId}/messages";
    $payload = json_encode([
        'messaging_product' => 'whatsapp',
        'recipient_type' => 'individual',
        'to' => $to,
        'type' => 'interactive',
        'interactive' => [
            'type' => 'button',
            'body' => ['text' => $bodyText],
            'action' => ['buttons' => $formattedButtons]
        ]
    ]);

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Bearer {$token}", "Content-Type: application/json"]);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($code >= 200 && $code < 300) {
        return [true, $res];
    }

    // Automatic fallback to plain text with reply keywords
    return wfSendWhatsAppText($phone, $bodyText . "\n\n(Reply APPROVE to confirm or CHANGES to revise)", $env);
}

function wfRecordOutboundMessage($db, $phone, $senderName, $text, $sendOk, $apiRes, $userId = null, $userRole = 'system', $orderId = null, $mediaType = null, $mediaUrl = null, $mediaFilename = null) {
    if (!$db || empty($phone)) return null;
    try {
        $stmt = $db->prepare("
            INSERT INTO messages (phone_number, sender_name, message, direction, channel, status, raw_payload, media_type, media_url, media_filename, sent_by_user_id, sent_by_role, order_id)
            VALUES (?, ?, ?, 'outbound', 'workflow_template', ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $phone,
            $senderName,
            $text,
            $sendOk ? 'sent' : 'failed',
            is_string($apiRes) ? $apiRes : json_encode($apiRes),
            $mediaType,
            $mediaUrl,
            $mediaFilename,
            $userId,
            $userRole,
            $orderId
        ]);
        return (int)$db->lastInsertId();
    } catch (Exception $e) {
        return null;
    }
}

function wfGetCustomerDisplayName($db, $phone) {
    if (!$db || empty($phone)) return 'Customer';
    $clean = dbNormalizePhone($phone);
    try {
        $stmt = $db->prepare("SELECT customer_name FROM leads WHERE REPLACE(phone_number, '+', '') = ? AND customer_name NOT IN ('', 'Lead', 'User', 'Customer') ORDER BY id DESC LIMIT 1");
        $stmt->execute([$clean]);
        $n = $stmt->fetchColumn();
        if (!empty($n)) return $n;

        $stmt2 = $db->prepare("SELECT sender_name FROM messages WHERE REPLACE(phone_number, '+', '') = ? AND direction = 'inbound' AND sender_name NOT IN ('', 'User', 'Customer') ORDER BY id DESC LIMIT 1");
        $stmt2->execute([$clean]);
        $n2 = $stmt2->fetchColumn();
        if (!empty($n2)) return $n2;
    } catch (Exception $e) {}
    return 'Customer';
}

function wfResolveMessagePlaceholders($db, $phone, $text, $explicitName = '', $explicitOrder = null, $actorUser = null) {
    $raw = (string)$text;
    if ($raw === '' || strpos($raw, '{{') === false) {
        return $raw;
    }

    $cleanPhone = dbNormalizePhone($phone);
    $order = $explicitOrder ?: (($db && $phone) ? getLatestOrderForPhone($db, $phone) : null);

    // Determine best customer display name from explicit -> order -> DB lead/inbound
    $custName = trim((string)$explicitName);
    $genericNames = ['', 'customer', 'lead', 'user', 'unknown', 'there', 'support agent', 'printingtask support'];
    if (in_array(strtolower($custName), $genericNames, true) || ($cleanPhone !== '' && dbNormalizePhone($custName) === $cleanPhone)) {
        $custName = '';
    }
    if ($custName === '' && $order && !empty($order['customer_name'])) {
        $cand = trim((string)$order['customer_name']);
        if (!in_array(strtolower($cand), $genericNames, true) && dbNormalizePhone($cand) !== $cleanPhone) {
            $custName = $cand;
        }
    }
    if ($custName === '' && $db && $phone) {
        $cand = wfGetCustomerDisplayName($db, $phone);
        if (!in_array(strtolower($cand), $genericNames, true) && dbNormalizePhone($cand) !== $cleanPhone) {
            $custName = $cand;
        }
    }
    if ($custName === '') {
        $custName = 'there';
    }

    // Fetch optional lead details (business_name, area, category) from DB
    $leadBiz = '';
    $leadArea = '';
    $leadCat = '';
    if ($db && $cleanPhone !== '') {
        try {
            $lStmt = $db->prepare("SELECT business_name, area, category FROM leads WHERE REPLACE(phone_number, '+', '') = ? OR phone_number = ? ORDER BY id DESC LIMIT 1");
            $lStmt->execute([$cleanPhone, $phone]);
            $lRow = $lStmt->fetch();
            if ($lRow) {
                $leadBiz = trim((string)($lRow['business_name'] ?? ''));
                $leadArea = trim((string)($lRow['area'] ?? ''));
                $leadCat = trim((string)($lRow['category'] ?? ''));
            }
        } catch (Exception $e) {}
    }

    // Clean phrase handling if customer currently has NO printing order in DB yet
    if (!$order) {
        $raw = preg_replace('/order\s+\*?\{\{\s*order_code\s*\}\}\*?\s*\(\{\{\s*(?:title|order_title)\s*\}\}\)/iu', 'your printing order', $raw);
        $raw = preg_replace('/along\s+with\s+Invoice\s+\*?\{\{\s*invoice_number\s*\}\}\*?/iu', 'along with your bill', $raw);
    }

    $estAmt = $order ? (float)($order['estimated_amount'] ?? 0) : 0;
    $finalAmt = $order ? (float)(($order['final_bill_amount'] ?? 0) > 0 ? $order['final_bill_amount'] : $estAmt) : 0;
    $advAmt = $order ? (float)($order['advance_paid'] ?? 0) : 0;
    $balAmt = $order ? (float)($order['balance_due'] ?? max(0, $finalAmt - $advAmt)) : 0;

    $designerFallback = ($actorUser && ($actorUser['role'] ?? '') === 'designer' && !empty($actorUser['name']))
        ? $actorUser['name']
        : 'our design team';

    $vars = [
        'name' => $custName,
        'customer_name' => $custName,
        'user_name' => $custName,
        'phone' => $cleanPhone ?: (string)$phone,
        'business' => $leadBiz ?: ($custName !== 'there' ? $custName : 'your business'),
        'business_name' => $leadBiz ?: ($custName !== 'there' ? $custName : 'your business'),
        'company' => $leadBiz ?: ($custName !== 'there' ? $custName : 'your business'),
        'company_name' => $leadBiz ?: ($custName !== 'there' ? $custName : 'your business'),
        'area' => $leadArea ?: 'your area',
        'city' => $leadArea ?: 'your area',
        'locality' => $leadArea ?: 'your area',
        'location' => $leadArea ?: 'your area',
        'category' => $leadCat ?: 'Printing',
        'business_category' => $leadCat ?: 'Printing',
        'industry' => $leadCat ?: 'Printing',
        'order_code' => ($order && !empty($order['order_code'])) ? $order['order_code'] : 'New Order',
        'title' => ($order && !empty($order['title'])) ? $order['title'] : 'Printing Order',
        'order_title' => ($order && !empty($order['title'])) ? $order['title'] : 'Printing Order',
        'service' => ($order && !empty($order['service_type'])) ? $order['service_type'] : 'Printing Services',
        'service_type' => ($order && !empty($order['service_type'])) ? $order['service_type'] : 'Printing Services',
        'quantity' => ($order && !empty($order['quantity'])) ? $order['quantity'] : '1',
        'qty' => ($order && !empty($order['quantity'])) ? $order['quantity'] : '1',
        'size' => ($order && !empty($order['size_specs'])) ? $order['size_specs'] : 'Standard',
        'size_specs' => ($order && !empty($order['size_specs'])) ? $order['size_specs'] : 'Standard',
        'requirements' => ($order && !empty($order['requirements'])) ? $order['requirements'] : '',
        'designer_name' => ($order && !empty($order['designer_name'])) ? $order['designer_name'] : $designerFallback,
        'production_name' => ($order && !empty($order['production_name'])) ? $order['production_name'] : 'our production team',
        'accounts_name' => ($order && !empty($order['accounts_name'])) ? $order['accounts_name'] : 'our accounts team',
        'dispatch_name' => ($order && !empty($order['dispatch_name'])) ? $order['dispatch_name'] : 'our dispatch team',
        'sales_name' => ($order && !empty($order['sales_name'])) ? $order['sales_name'] : 'our sales team',
        'invoice_number' => ($order && !empty($order['invoice_number'])) ? $order['invoice_number'] : 'Pending',
        'estimated_amount' => number_format($estAmt, 2, '.', ''),
        'final_bill_amount' => number_format($finalAmt, 2, '.', ''),
        'advance_paid' => number_format($advAmt, 2, '.', ''),
        'balance_due' => number_format($balAmt, 2, '.', ''),
        'dispatch_tracking' => ($order && !empty($order['dispatch_tracking'])) ? $order['dispatch_tracking'] : 'Out for delivery / Ready at counter',
        'delivery_address' => ($order && !empty($order['delivery_address'])) ? $order['delivery_address'] : '',
        'due_date' => ($order && !empty($order['due_date'])) ? $order['due_date'] : 'Scheduled soon',
        'date_time' => ($order && !empty($order['due_date'])) ? $order['due_date'] : 'Scheduled soon',
        'datetime' => ($order && !empty($order['due_date'])) ? $order['due_date'] : 'Scheduled soon',
        'date' => ($order && !empty($order['due_date'])) ? $order['due_date'] : 'Scheduled soon',
        'stage' => ($order && !empty($order['stage_meta']['label'])) ? $order['stage_meta']['label'] : 'In Progress',
    ];

    foreach ($vars as $key => $val) {
        $raw = preg_replace('/\{\{\s*' . preg_quote($key, '/') . '\s*\}\}/i', str_replace(['\\', '$'], ['\\\\', '\\$'], (string)$val), $raw);
    }
    return $raw;
}

function wfRenderTemplate($db, $stageKey, array $vars, $fallbackText) {
    $tplText = $fallbackText;
    if ($db && !empty($stageKey)) {
        try {
            $stmt = $db->prepare("SELECT content FROM templates WHERE stage_key = ? ORDER BY id ASC LIMIT 1");
            $stmt->execute([$stageKey]);
            $found = $stmt->fetchColumn();
            if (!empty($found)) {
                $tplText = $found;
            }
        } catch (Exception $e) {}
    }

    foreach ($vars as $k => $v) {
        $tplText = str_replace('{{' . $k . '}}', (string)$v, $tplText);
    }
    return $tplText;
}

function wfLogStageHistory($db, $orderId, $fromStage, $toStage, $actionType, $actorUser = null, $assignedToId = null, $notes = '') {
    if (!$db || !$orderId) return;
    $actorId = isset($actorUser['id']) && $actorUser['id'] !== null ? (int)$actorUser['id'] : null;
    $actorName = $actorUser['name'] ?? 'System';
    $actorRole = $actorUser['role'] ?? 'system';
    try {
        $stmt = $db->prepare("INSERT INTO order_stage_history (order_id, from_stage, to_stage, action_type, actor_user_id, actor_name, actor_role, assigned_to_user_id, notes) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$orderId, (string)$fromStage, (string)$toStage, (string)$actionType, $actorId, $actorName, $actorRole, $assignedToId, (string)$notes]);
    } catch (Exception $e) {}
}

function wfSyncContactStageTag($db, $phone, $stageLabel, $assignedName = '', $pauseBot = true) {
    if (!$db || empty($phone)) return;
    $tag = $assignedName ? "{$stageLabel} • {$assignedName}" : $stageLabel;
    $tag = substr($tag, 0, 240);
    $fields = ['tags' => $tag];
    if ($assignedName !== '') $fields['assigned_agent'] = $assignedName;
    if ($pauseBot !== null) $fields['bot_enabled'] = $pauseBot ? 0 : 1;

    // Update exact matching contact_settings row or clean phone
    $clean = dbNormalizePhone($phone);
    try {
        $stmt = $db->prepare("SELECT phone_number FROM contact_settings WHERE REPLACE(phone_number, '+', '') = ? LIMIT 1");
        $stmt->execute([$clean]);
        $existingKey = $stmt->fetchColumn();
        dbUpsertContactSettings($db, $existingKey ?: $phone, $fields);
    } catch (Exception $e) {
        dbUpsertContactSettings($db, $phone, $fields);
    }
}

function wfGenerateOrderCode($db) {
    $year = gmdate('Y');
    $next = 1;
    if ($db) {
        try {
            $maxId = (int)$db->query("SELECT COALESCE(MAX(id), 0) FROM orders")->fetchColumn();
            $next = $maxId + 1;
        } catch (Exception $e) {}
    }
    for ($i = 0; $i < 20; $i++) {
        $code = 'PT-' . $year . '-' . str_pad((string)($next + $i), 4, '0', STR_PAD_LEFT);
        $chk = $db->prepare("SELECT COUNT(*) FROM orders WHERE order_code = ?");
        $chk->execute([$code]);
        if ((int)$chk->fetchColumn() === 0) return $code;
    }
    return 'PT-' . $year . '-' . substr((string)time(), -5);
}

function wfCreateOrder($db, array $data, array $actorUser, array $env) {
    if (!in_array($actorUser['role'] ?? '', ['superadmin', 'sales'], true)) {
        return [false, 'Only Sales Executive or Superadmin can create orders.', null];
    }

    $rawPhone = trim($data['phone_number'] ?? ($data['phone'] ?? ''));
    $phone = dbNormalizePhone($rawPhone) ?: $rawPhone;
    $title = trim($data['title'] ?? '');
    if ($phone === '' || $title === '') {
        return [false, 'Customer phone number and Order title are required.', null];
    }

    $custName = trim($data['customer_name'] ?? '');
    if ($custName === '' || strtolower($custName) === 'customer') {
        $custName = wfGetCustomerDisplayName($db, $phone);
    }

    $salesId = !empty($data['assigned_sales_id'])
        ? (int)$data['assigned_sales_id']
        : ((int)$actorUser['id']);

    $orderCode = wfGenerateOrderCode($db);
    $stmt = $db->prepare("
        INSERT INTO orders (
            order_code, phone_number, customer_name, title, service_type,
            requirements, quantity, size_specs, estimated_amount, priority,
            due_date, stage, assigned_sales_id, created_by_user_id
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending_approval', ?, ?)
    ");
    $stmt->execute([
        $orderCode,
        $rawPhone ?: $phone,
        $custName,
        $title,
        trim($data['service_type'] ?? 'General Printing') ?: 'General Printing',
        trim($data['requirements'] ?? ''),
        trim($data['quantity'] ?? ''),
        trim($data['size_specs'] ?? ''),
        (float)($data['estimated_amount'] ?? 0),
        trim($data['priority'] ?? 'normal') ?: 'normal',
        trim($data['due_date'] ?? ''),
        $salesId,
        (int)$actorUser['id']
    ]);

    $orderId = (int)$db->lastInsertId();
    wfLogStageHistory($db, $orderId, 'lead', 'pending_approval', 'order_created', $actorUser, $salesId, trim($data['notes'] ?? 'Order created from customer inquiry'));
    wfSyncContactStageTag($db, $rawPhone ?: $phone, 'Pending Approval', $actorUser['name'], null);

    if (!empty($data['approve_immediately'])) {
        $explicitDesigner = !empty($data['assigned_designer_id']) ? (int)$data['assigned_designer_id'] : null;
        $notify = !isset($data['notify_customer']) || (bool)$data['notify_customer'];
        return wfApproveOrder($db, $orderId, $actorUser, $env, $explicitDesigner, $notify);
    }

    return [true, 'Order created and awaiting approval.', getOrderById($db, $orderId)];
}

function wfApproveOrder($db, $orderId, array $actorUser, array $env, $explicitDesignerId = null, $notifyCustomer = true) {
    if (!in_array($actorUser['role'] ?? '', ['superadmin', 'sales'], true)) {
        return [false, 'Only Sales Executive or Superadmin can approve orders.', null];
    }

    $order = getOrderById($db, $orderId);
    if (!$order) return [false, 'Order not found.', null];

    $fromStage = $order['stage'];
    $now = dbUtcNow();
    $designer = null;

    if (!empty($explicitDesignerId)) {
        $dStmt = $db->prepare("SELECT id, name, email, role, is_available, max_concurrent_orders, is_active FROM users WHERE id = ? AND role = 'designer' AND is_active = 1 LIMIT 1");
        $dStmt->execute([(int)$explicitDesignerId]);
        $designer = $dStmt->fetch() ?: null;
        if (!$designer) return [false, 'Selected designer is not active.', null];
    } else {
        $designer = findFreeUserForRole($db, 'designer');
    }

    if ($designer) {
        $designerId = (int)$designer['id'];
        $uStmt = $db->prepare("UPDATE orders SET stage = 'designing', assigned_designer_id = ?, approved_by_user_id = ?, approved_at = COALESCE(approved_at, ?), updated_at = ? WHERE id = ?");
        $uStmt->execute([$designerId, (int)$actorUser['id'], $now, $now, $orderId]);

        wfLogStageHistory($db, $orderId, $fromStage, 'designing', 'order_approved_assigned', $actorUser, $designerId, "Approved and assigned to Designer: {$designer['name']}");
        wfSyncContactStageTag($db, $order['phone_number'], 'Designing', $designer['name'], true);

        if ($notifyCustomer) {
            $fallback = "✅ Hi {{name}}, great news! Your printing order *{{order_code}}* ({{title}}) has been approved. Our designer *{{designer_name}}* has started working on your design and will connect with you shortly!";
            $msgText = wfRenderTemplate($db, 'designing', [
                'name' => $order['customer_name'],
                'order_code' => $order['order_code'],
                'title' => $order['title'],
                'designer_name' => $designer['name'],
            ], $fallback);
            list($ok, $apiRes) = wfSendWhatsAppText($order['phone_number'], $msgText, $env);
            wfRecordOutboundMessage($db, $order['phone_number'], "{$actorUser['name']} (Approved)", $msgText, $ok, $apiRes, (int)$actorUser['id'], $actorUser['role'], $orderId);
        }

        return [true, "Order approved and assigned to {$designer['name']}.", getOrderById($db, $orderId)];
    }

    // No designer is currently free -> move to waiting_designer queue
    $uStmt = $db->prepare("UPDATE orders SET stage = 'waiting_designer', assigned_designer_id = NULL, approved_by_user_id = ?, approved_at = COALESCE(approved_at, ?), updated_at = ? WHERE id = ?");
    $uStmt->execute([(int)$actorUser['id'], $now, $now, $orderId]);

    wfLogStageHistory($db, $orderId, $fromStage, 'waiting_designer', 'order_approved_queued', $actorUser, null, 'Approved, all designers currently busy — queued for next free designer.');
    wfSyncContactStageTag($db, $order['phone_number'], 'Waiting Designer', '', true);

    if ($notifyCustomer) {
        $msgText = "✅ Hi {$order['customer_name']}, your printing order *{$order['order_code']}* ({$order['title']}) is approved! All our designers are currently finishing active jobs — your project is queued and our next free designer will begin shortly.";
        list($ok, $apiRes) = wfSendWhatsAppText($order['phone_number'], $msgText, $env);
        wfRecordOutboundMessage($db, $order['phone_number'], "{$actorUser['name']} (Approved Queue)", $msgText, $ok, $apiRes, (int)$actorUser['id'], $actorUser['role'], $orderId);
    }

    return [true, 'Order approved! All designers are busy right now, so order is queued in Waiting Designer and will auto-assign as soon as a designer becomes free.', getOrderById($db, $orderId)];
}

function wfTryAutoAssignWaitingDesignOrders($db, array $env) {
    if (!$db) return [];
    $assigned = [];
    $stmt = $db->query("SELECT id, order_code, phone_number, customer_name, title FROM orders WHERE stage = 'waiting_designer' ORDER BY id ASC LIMIT 25");
    $waiting = $stmt ? $stmt->fetchAll() : [];
    $now = dbUtcNow();
    $sysActor = ['id' => null, 'name' => 'Auto-Assign Engine', 'role' => 'system'];

    foreach ($waiting as $wo) {
        $freeDesigner = findFreeUserForRole($db, 'designer');
        if (!$freeDesigner) break;

        $designerId = (int)$freeDesigner['id'];
        $orderId = (int)$wo['id'];
        $uStmt = $db->prepare("UPDATE orders SET stage = 'designing', assigned_designer_id = ?, updated_at = ? WHERE id = ? AND stage = 'waiting_designer'");
        $uStmt->execute([$designerId, $now, $orderId]);

        if ($uStmt->rowCount() > 0) {
            wfLogStageHistory($db, $orderId, 'waiting_designer', 'designing', 'auto_assigned_free_designer', $sysActor, $designerId, "Auto-assigned to free designer: {$freeDesigner['name']}");
            wfSyncContactStageTag($db, $wo['phone_number'], 'Designing', $freeDesigner['name'], true);

            $fallback = "✅ Hi {{name}}, great news! Your printing order *{{order_code}}* ({{title}}) has been assigned to our designer *{{designer_name}}* who has started working on your design!";
            $msgText = wfRenderTemplate($db, 'designing', [
                'name' => $wo['customer_name'],
                'order_code' => $wo['order_code'],
                'title' => $wo['title'],
                'designer_name' => $freeDesigner['name'],
            ], $fallback);
            list($ok, $apiRes) = wfSendWhatsAppText($wo['phone_number'], $msgText, $env);
            wfRecordOutboundMessage($db, $wo['phone_number'], "printingtask Workflow", $msgText, $ok, $apiRes, null, 'system', $orderId);
            $assigned[] = ['order_id' => $orderId, 'order_code' => $wo['order_code'], 'designer_name' => $freeDesigner['name']];
        }
    }
    return $assigned;
}

function wfSendDesignApproval($db, $orderId, array $actorUser, array $env, $customMessage = '', $designFileUrl = '') {
    $order = getOrderById($db, $orderId);
    if (!$order) return [false, 'Order not found.', null];

    $role = $actorUser['role'] ?? '';
    $isOwnerDesigner = ($role === 'designer' && (int)$order['assigned_designer_id'] === (int)$actorUser['id']);
    if (!in_array($role, ['superadmin', 'sales'], true) && !$isOwnerDesigner) {
        return [false, 'Only the assigned Designer, Sales Executive, or Superadmin can send design approval.', null];
    }
    if (!in_array($order['stage'], ['designing', 'design_approval_sent'], true)) {
        return [false, 'Order must be in Designing stage to send design approval.', null];
    }

    if ($designFileUrl === '' && empty($order['design_file_url'])) {
        // Check latest outbound media uploaded in chat for this customer
        $clean = dbNormalizePhone($order['phone_number']);
        $mStmt = $db->prepare("SELECT media_url FROM messages WHERE (REPLACE(phone_number, '+', '') = ? OR phone_number = ?) AND direction = 'outbound' AND media_url IS NOT NULL AND media_url != '' ORDER BY id DESC LIMIT 1");
        $mStmt->execute([$clean, $order['phone_number']]);
        $latestMedia = $mStmt->fetchColumn();
        if ($latestMedia) $designFileUrl = $latestMedia;
    } elseif ($designFileUrl === '') {
        $designFileUrl = $order['design_file_url'] ?? '';
    }

    $now = dbUtcNow();
    $uStmt = $db->prepare("UPDATE orders SET stage = 'design_approval_sent', design_file_url = ?, updated_at = ? WHERE id = ?");
    $uStmt->execute([$designFileUrl, $now, $orderId]);

    $fallback = "🎨 Hi {{name}}, your design for order *{{order_code}}* ({{title}}) is ready for final review!\n\nPlease inspect the design carefully and tap *Approve Design* below (or reply *APPROVE*) to move your order into printing & production.";
    $bodyText = trim($customMessage) !== ''
        ? strtr($customMessage, [
            '{{name}}' => $order['customer_name'],
            '{{order_code}}' => $order['order_code'],
            '{{title}}' => $order['title'],
            '{{designer_name}}' => $order['designer_name'] ?: ($actorUser['name'] ?? 'Designer'),
        ])
        : wfRenderTemplate($db, 'design_approval_sent', [
            'name' => $order['customer_name'],
            'order_code' => $order['order_code'],
            'title' => $order['title'],
            'designer_name' => $order['designer_name'] ?: ($actorUser['name'] ?? 'Designer'),
        ], $fallback);

    list($ok, $apiRes) = wfSendWhatsAppInteractiveButtons($order['phone_number'], $bodyText, [
        ['id' => 'APPROVE_DESIGN', 'title' => '✅ Approve Design'],
        ['id' => 'REQUEST_CHANGES', 'title' => '✏️ Need Changes']
    ], $env);

    wfRecordOutboundMessage($db, $order['phone_number'], "{$actorUser['name']} (" . ucfirst($role) . ")", $bodyText, $ok, $apiRes, (int)$actorUser['id'], $role, $orderId);
    wfLogStageHistory($db, $orderId, $order['stage'], 'design_approval_sent', 'design_approval_sent', $actorUser, $order['assigned_designer_id'], 'Sent Final Design Approval template to customer');
    wfSyncContactStageTag($db, $order['phone_number'], 'Design Approval Sent', $order['designer_name'] ?: $actorUser['name'], true);

    return [true, 'Final design approval request sent to customer!', getOrderById($db, $orderId)];
}

function wfApproveDesignToProduction($db, $orderId, array $actorUser, array $env, $notes = '') {
    $order = getOrderById($db, $orderId);
    if (!$order) return [false, 'Order not found.', null];

    $role = $actorUser['role'] ?? '';
    $isOwnerDesigner = ($role === 'designer' && (int)$order['assigned_designer_id'] === (int)$actorUser['id']);
    if (!in_array($role, ['superadmin', 'sales', 'customer'], true) && !$isOwnerDesigner) {
        return [false, 'Not authorized to move design to production.', null];
    }
    if (!in_array($order['stage'], ['designing', 'design_approval_sent'], true)) {
        return [false, 'Order must be in Designing or Design Approval Sent stage.', null];
    }

    $prodUser = findFreeUserForRole($db, 'production');
    $prodId = $prodUser ? (int)$prodUser['id'] : null;
    $prodName = $prodUser ? $prodUser['name'] : 'Production Team';
    $now = dbUtcNow();

    $uStmt = $db->prepare("UPDATE orders SET stage = 'production', design_approved_by_customer = 1, design_approved_at = ?, assigned_production_id = ?, updated_at = ? WHERE id = ?");
    $uStmt->execute([$now, $prodId, $now, $orderId]);

    $actorId = isset($actorUser['id']) && $actorUser['id'] !== null ? (int)$actorUser['id'] : null;
    wfLogStageHistory($db, $orderId, $order['stage'], 'production', 'design_approved_to_production', $actorUser, $prodId, $notes ?: 'Final design approved — moved to Production.');
    wfSyncContactStageTag($db, $order['phone_number'], 'In Production', $prodName, true);

    $fallback = "🖨️ Hi {{name}}, thank you for approving the final design! Your order *{{order_code}}* ({{title}}) has now moved to our Production team for printing.";
    $msgText = wfRenderTemplate($db, 'production', [
        'name' => $order['customer_name'],
        'order_code' => $order['order_code'],
        'title' => $order['title'],
    ], $fallback);
    list($ok, $apiRes) = wfSendWhatsAppText($order['phone_number'], $msgText, $env);
    wfRecordOutboundMessage($db, $order['phone_number'], 'printingtask Workflow', $msgText, $ok, $apiRes, $actorId, $role, $orderId);

    // Designer slot is now free -> auto-assign next waiting design order!
    $autoAssigned = wfTryAutoAssignWaitingDesignOrders($db, $env);

    $updatedOrder = getOrderById($db, $orderId);
    if ($updatedOrder) $updatedOrder['auto_assigned_next'] = $autoAssigned;

    return [true, 'Design approved and moved to Printing & Production!', $updatedOrder];
}

function wfCompleteProductionToAccounts($db, $orderId, array $actorUser, array $env, $notes = '', $notifyCustomer = true) {
    $order = getOrderById($db, $orderId);
    if (!$order) return [false, 'Order not found.', null];

    $role = $actorUser['role'] ?? '';
    if (!in_array($role, ['superadmin', 'sales', 'production'], true)) {
        return [false, 'Only Production, Sales, or Superadmin can mark printing complete.', null];
    }
    if ($order['stage'] !== 'production') {
        return [false, 'Order is not in Production stage.', null];
    }

    $accUser = findFreeUserForRole($db, 'accounts');
    $accId = $accUser ? (int)$accUser['id'] : null;
    $accName = $accUser ? $accUser['name'] : 'Accounts Team';
    $now = dbUtcNow();
    $prodUserId = $order['assigned_production_id'] ?: (($role === 'production') ? (int)$actorUser['id'] : null);

    $uStmt = $db->prepare("UPDATE orders SET stage = 'accounts', assigned_production_id = COALESCE(assigned_production_id, ?), production_completed_at = ?, assigned_accounts_id = ?, updated_at = ? WHERE id = ?");
    $uStmt->execute([$prodUserId, $now, $accId, $now, $orderId]);

    wfLogStageHistory($db, $orderId, 'production', 'accounts', 'production_completed', $actorUser, $accId, $notes ?: 'Printing finished — sent to Accounts for billing.');
    wfSyncContactStageTag($db, $order['phone_number'], 'Accounts & Billing', $accName, true);

    if ($notifyCustomer) {
        $msgText = "🖨️ Hi {$order['customer_name']}, printing for your order *{$order['order_code']}* ({$order['title']}) is now complete! Our Accounts team is preparing your final bill.";
        list($ok, $apiRes) = wfSendWhatsAppText($order['phone_number'], $msgText, $env);
        wfRecordOutboundMessage($db, $order['phone_number'], "{$actorUser['name']} (Production)", $msgText, $ok, $apiRes, (int)$actorUser['id'], $role, $orderId);
    }

    return [true, 'Printing marked complete and moved to Accounts & Billing!', getOrderById($db, $orderId)];
}

function wfSendBillToDispatch($db, $orderId, array $actorUser, array $env, array $billData) {
    $order = getOrderById($db, $orderId);
    if (!$order) return [false, 'Order not found.', null];

    $role = $actorUser['role'] ?? '';
    if (!in_array($role, ['superadmin', 'sales', 'accounts'], true)) {
        return [false, 'Only Accounts, Sales, or Superadmin can generate bills.', null];
    }
    if ($order['stage'] !== 'accounts') {
        return [false, 'Order must be in Accounts stage to send bill to Dispatch.', null];
    }

    $finalAmt = round((float)($billData['final_bill_amount'] ?? ($order['estimated_amount'] ?: 0)), 2);
    $advancePaid = round((float)($billData['advance_paid'] ?? 0), 2);
    $balanceDue = isset($billData['balance_due']) && $billData['balance_due'] !== ''
        ? round((float)$billData['balance_due'], 2)
        : round(max(0, $finalAmt - $advancePaid), 2);
    $invoiceNumber = trim($billData['invoice_number'] ?? '');
    if ($invoiceNumber === '') {
        $invoiceNumber = 'INV-' . gmdate('Ymd') . '-' . $orderId;
    }
    $billStatus = trim($billData['bill_status'] ?? ($balanceDue <= 0 ? 'paid' : ($advancePaid > 0 ? 'partial' : 'unpaid')));
    $invoiceUrl = trim($billData['invoice_url'] ?? ($order['invoice_url'] ?? ''));

    $dispUser = findFreeUserForRole($db, 'dispatch');
    $dispId = $dispUser ? (int)$dispUser['id'] : null;
    $dispName = $dispUser ? $dispUser['name'] : 'Dispatch Team';
    $accUserId = $order['assigned_accounts_id'] ?: (($role === 'accounts') ? (int)$actorUser['id'] : null);
    $now = dbUtcNow();

    $uStmt = $db->prepare("
        UPDATE orders
        SET final_bill_amount = ?, advance_paid = ?, balance_due = ?, invoice_number = ?, invoice_url = ?, bill_status = ?,
            assigned_accounts_id = COALESCE(assigned_accounts_id, ?), billed_at = ?, stage = 'dispatch', assigned_dispatch_id = ?, updated_at = ?
        WHERE id = ?
    ");
    $uStmt->execute([$finalAmt, $advancePaid, $balanceDue, $invoiceNumber, $invoiceUrl, $billStatus, $accUserId, $now, $dispId, $now, $orderId]);

    $fallback = "🧾 Hi {{name}}, printing for your order *{{order_code}}* ({{title}}) is complete!\n\n• *Invoice No:* {{invoice_number}}\n• *Total Bill:* ₹{{final_bill_amount}}\n• *Advance Paid:* ₹{{advance_paid}}\n• *Balance Due:* ₹{{balance_due}}\n\nYour order is moving to Dispatch with your bill.";
    $msgText = wfRenderTemplate($db, 'accounts', [
        'name' => $order['customer_name'],
        'order_code' => $order['order_code'],
        'title' => $order['title'],
        'invoice_number' => $invoiceNumber,
        'final_bill_amount' => number_format($finalAmt, 2, '.', ''),
        'advance_paid' => number_format($advancePaid, 2, '.', ''),
        'balance_due' => number_format($balanceDue, 2, '.', ''),
    ], $fallback);

    if (!empty($invoiceUrl)) {
        $fullLink = (strpos($invoiceUrl, 'http') === 0)
            ? $invoiceUrl
            : (('https://' . ($_SERVER['HTTP_HOST'] ?? 'windy-slateblue-lapwing-44.hostingersite.com')) . $invoiceUrl);
        $msgText .= "\n\n📄 Invoice File: {$fullLink}";
    }

    $sendToCust = !isset($billData['notify_customer']) || (bool)$billData['notify_customer'];
    if ($sendToCust) {
        list($ok, $apiRes) = wfSendWhatsAppText($order['phone_number'], $msgText, $env);
        wfRecordOutboundMessage($db, $order['phone_number'], "{$actorUser['name']} (Accounts)", $msgText, $ok, $apiRes, (int)$actorUser['id'], $role, $orderId);
    }

    wfLogStageHistory($db, $orderId, 'accounts', 'dispatch', 'bill_sent_to_dispatch', $actorUser, $dispId, trim($billData['notes'] ?? "Invoice {$invoiceNumber} (₹{$finalAmt}) created — moved to Dispatch"));
    wfSyncContactStageTag($db, $order['phone_number'], 'Dispatch & Delivery', $dispName, true);

    return [true, "Invoice {$invoiceNumber} saved and order moved to Dispatch!", getOrderById($db, $orderId)];
}

function wfDispatchAndComplete($db, $orderId, array $actorUser, array $env, array $dispData) {
    $order = getOrderById($db, $orderId);
    if (!$order) return [false, 'Order not found.', null];

    $role = $actorUser['role'] ?? '';
    if (!in_array($role, ['superadmin', 'sales', 'dispatch'], true)) {
        return [false, 'Only Dispatch, Sales, or Superadmin can dispatch or complete orders.', null];
    }
    if ($order['stage'] !== 'dispatch') {
        return [false, 'Order must be in Dispatch stage.', null];
    }

    $tracking = trim($dispData['dispatch_tracking'] ?? ($order['dispatch_tracking'] ?? ''));
    $address = trim($dispData['delivery_address'] ?? ($order['delivery_address'] ?? ''));
    $markComplete = !empty($dispData['mark_complete']);
    $dispUserId = $order['assigned_dispatch_id'] ?: (($role === 'dispatch') ? (int)$actorUser['id'] : null);
    $now = dbUtcNow();

    if ($markComplete) {
        $uStmt = $db->prepare("
            UPDATE orders
            SET dispatch_tracking = ?, delivery_address = ?, assigned_dispatch_id = COALESCE(assigned_dispatch_id, ?),
                dispatched_at = COALESCE(dispatched_at, ?), completed_at = ?, bill_status = 'paid', balance_due = 0,
                stage = 'completed', updated_at = ?
            WHERE id = ?
        ");
        $uStmt->execute([$tracking, $address, $dispUserId, $now, $now, $now, $orderId]);

        wfLogStageHistory($db, $orderId, 'dispatch', 'completed', 'order_completed', $actorUser, $dispUserId, trim($dispData['notes'] ?? 'Bill & order delivered — Order completed.'));
        wfSyncContactStageTag($db, $order['phone_number'], 'Completed', $order['sales_name'] ?: $actorUser['name'], false);

        $fallback = "🎉 Thank you {{name}}! Your printing order *{{order_code}}* ({{title}}) is now completed and delivered. Thank you for choosing *printingtask*!";
        $msgText = wfRenderTemplate($db, 'completed', [
            'name' => $order['customer_name'],
            'order_code' => $order['order_code'],
            'title' => $order['title'],
            'invoice_number' => $order['invoice_number'] ?: '-',
            'dispatch_tracking' => $tracking ?: 'Hand Delivered',
        ], $fallback);

        if (!isset($dispData['notify_customer']) || (bool)$dispData['notify_customer']) {
            list($ok, $apiRes) = wfSendWhatsAppText($order['phone_number'], $msgText, $env);
            wfRecordOutboundMessage($db, $order['phone_number'], "{$actorUser['name']} (Dispatch)", $msgText, $ok, $apiRes, (int)$actorUser['id'], $role, $orderId);
        }

        return [true, 'Order marked Delivered & Completed!', getOrderById($db, $orderId)];
    }

    // Dispatched & Bill handed over, staying in 'dispatch' stage
    $uStmt = $db->prepare("
        UPDATE orders
        SET dispatch_tracking = ?, delivery_address = ?, assigned_dispatch_id = COALESCE(assigned_dispatch_id, ?),
            dispatched_at = ?, updated_at = ?
        WHERE id = ?
    ");
    $uStmt->execute([$tracking, $address, $dispUserId, $now, $now, $orderId]);

    $fallback = "🚚 Hi {{name}}, your order *{{order_code}}* ({{title}}) along with Invoice *{{invoice_number}}* has been dispatched!\n\n• *Tracking / Handover:* {{dispatch_tracking}}\n• *Balance Due:* ₹{{balance_due}}\n\nPlease confirm once you receive your order and bill!";
    $msgText = wfRenderTemplate($db, 'dispatch', [
        'name' => $order['customer_name'],
        'order_code' => $order['order_code'],
        'title' => $order['title'],
        'invoice_number' => $order['invoice_number'] ?: '-',
        'dispatch_tracking' => $tracking ?: 'Out for delivery / Ready at counter',
        'balance_due' => number_format((float)$order['balance_due'], 2, '.', ''),
    ], $fallback);

    list($ok, $apiRes) = wfSendWhatsAppText($order['phone_number'], $msgText, $env);
    wfRecordOutboundMessage($db, $order['phone_number'], "{$actorUser['name']} (Dispatch)", $msgText, $ok, $apiRes, (int)$actorUser['id'], $role, $orderId);

    wfLogStageHistory($db, $orderId, 'dispatch', 'dispatch', 'dispatch_bill_handover', $actorUser, $dispUserId, trim($dispData['notes'] ?? "Dispatched with bill ({$tracking})"));
    wfSyncContactStageTag($db, $order['phone_number'], 'Dispatched (Bill Sent)', $actorUser['name'], true);

    return [true, 'Dispatch & Bill handover notification sent to customer!', getOrderById($db, $orderId)];
}

function wfBuildOrderStatusSummary(array $order, $lang = 'en') {
    $stage = $order['stage'] ?? 'pending_approval';
    $meta = $order['stage_meta'] ?? getOrderStageMeta($stage);
    $custName = trim((string)($order['customer_name'] ?? 'Customer')) ?: 'Customer';
    $code = trim((string)($order['order_code'] ?? ''));
    $title = trim((string)($order['title'] ?? 'Printing Order'));
    $service = trim((string)($order['service_type'] ?? 'General Printing'));
    $qty = trim((string)($order['quantity'] ?? ''));
    $size = trim((string)($order['size_specs'] ?? ''));
    $assignee = trim((string)($order['current_assignee_name'] ?? ''));
    $dueDate = trim((string)($order['due_date'] ?? ''));
    $inv = trim((string)($order['invoice_number'] ?? ''));
    $tracking = trim((string)($order['dispatch_tracking'] ?? ''));
    $estAmt = (float)($order['estimated_amount'] ?? 0);
    $finalAmt = (float)($order['final_bill_amount'] ?? 0);
    $advAmt = (float)($order['advance_paid'] ?? 0);
    $balAmt = (float)($order['balance_due'] ?? 0);

    $stageDescMap = [
        'en' => [
            'lead' => 'Inquiry received and logged with our Sales team.',
            'pending_approval' => 'Pending final review & approval from our Sales team.',
            'waiting_designer' => 'Order approved and in queue — next available Designer will start shortly.',
            'designing' => 'Currently in Designing. Our designer is preparing your artwork.',
            'design_approval_sent' => 'Design draft has been sent to you for final approval before printing.',
            'production' => 'In Printing & Production on our press machines.',
            'accounts' => 'Printing is complete! Our Accounts team is finalizing your bill/invoice.',
            'dispatch' => 'Your order & bill are with Dispatch / out for delivery.',
            'completed' => 'Order delivered & completed! Thank you for printing with us.',
            'rejected' => 'This order was marked closed/declined by Sales.',
        ],
        'hinglish' => [
            'lead' => 'Aapki inquiry Sales team ke paas log ho chuki hai.',
            'pending_approval' => 'Aapka order abhi Sales review & approval ke liye pending hai.',
            'waiting_designer' => 'Order approve ho chuka hai aur queue me hai — agle free Designer ko assign hone wala hai.',
            'designing' => 'Aapka order abhi *Designing* me hai. Hamare designer artwork par kaam kar rahe hain.',
            'design_approval_sent' => 'Aapke design ka draft final approval ke liye bheja ja chuka hai (reply APPROVE karke printing start karwayein).',
            'production' => 'Aapka order abhi *Printing & Production* me chhap raha hai.',
            'accounts' => 'Printing complete ho chuki hai! Accounts team aapka final bill bana rahi hai.',
            'dispatch' => 'Aapka order aur bill *Dispatch* ke paas hai (delivery/handover ke liye ready).',
            'completed' => 'Aapka order deliver aur *Complete* ho chuka hai! Hamare saath kaam karne ke liye dhanyavaad.',
            'rejected' => 'Yeh order Sales review me cancel/close kiya gaya hai.',
        ],
        'hi' => [
            'lead' => 'आपकी पूछताछ सेल्स टीम के पास दर्ज हो चुकी है।',
            'pending_approval' => 'आपका ऑर्डर अभी सेल्स अप्रूवल के लिए पेंडिंग है।',
            'waiting_designer' => 'ऑर्डर अप्रूव हो गया है और अगले फ्री डिजाइनर के लिए कतार में है।',
            'designing' => 'आपका ऑर्डर अभी *डिजाइनिंग* चरण में है। हमारे डिजाइनर आपके डिजाइन पर काम कर रहे हैं।',
            'design_approval_sent' => 'फाइनल डिजाइन अप्रूवल के लिए आपको भेजा जा चुका है। प्रिंटिंग शुरू करने के लिए कृपया *APPROVE* लिखकर भेजें।',
            'production' => 'आपका ऑर्डर अभी *प्रिंटिंग और प्रोडक्शन* में है।',
            'accounts' => 'प्रिंटिंग पूरी हो चुकी है! अकाउंट्स टीम आपका फाइनल बिल तैयार कर रही है।',
            'dispatch' => 'आपका ऑर्डर और बिल *डिस्पैच* विभाग में डिलीवरी के लिए तैयार है।',
            'completed' => 'आपका ऑर्डर डिलीवर और *पूरा (Completed)* हो चुका है! printingtask को चुनने के लिए धन्यवाद।',
            'rejected' => 'यह ऑर्डर सेल्स समीक्षा के बाद बंद/अस्वीकार किया गया था।',
        ],
    ];
    $langKey = isset($stageDescMap[$lang]) ? $lang : 'en';
    $stageNote = $stageDescMap[$langKey][$stage] ?? $meta['label'];

    $specBits = [$service];
    if ($size !== '') $specBits[] = $size;
    if ($qty !== '') $specBits[] = "Qty: {$qty}";
    $specsLine = implode(' • ', $specBits);

    if ($langKey === 'hi') {
        $lines = [
            "📦 *printingtask लाइव ऑर्डर स्टेटस*",
            "",
            "नमस्ते *{$custName}*! आपके ऑर्डर की ताज़ा जानकारी नीचे दी गई है:",
            "• *ऑर्डर कोड:* {$code}",
            "• *काम (Job):* {$title} ({$specsLine})",
            "• *वर्तमान स्टेज:* *{$meta['label']}*",
            "• *विवरण:* {$stageNote}",
        ];
        if ($assignee !== '') $lines[] = "• *जिम्मेदार टीम मेंबर:* {$assignee}";
        if ($dueDate !== '') $lines[] = "• *डिलीवरी/ड्यू डेट:* {$dueDate}";
        if ($inv !== '' || $finalAmt > 0) {
            $lines[] = "• *बिल विवरण:* " . ($inv !== '' ? "Invoice {$inv} | " : '') . "कुल ₹" . number_format($finalAmt, 2, '.', '') . ($balAmt > 0 ? " | बकाया ₹" . number_format($balAmt, 2, '.', '') : ($advAmt > 0 ? " | एडवांस ₹" . number_format($advAmt, 2, '.', '') : " | Paid"));
        } elseif ($estAmt > 0) {
            $lines[] = "• *अनुमानित राशि:* ₹" . number_format($estAmt, 2, '.', '');
        }
        if ($tracking !== '') $lines[] = "• *डिस्पैच / ट्रैकिंग:* {$tracking}";
        $lines[] = "";
        $lines[] = "अगर आप इस ऑर्डर में कोई बदलाव चाहते हैं या नया ऑर्डर देना चाहते हैं, तो यहीं मैसेज करें!";
        return implode("\n", $lines);
    }

    if ($langKey === 'hinglish') {
        $lines = [
            "📦 *printingtask Live Order Status*",
            "",
            "Namaste *{$custName}*! Aapke order ki live update yahan hai:",
            "• *Order Code:* {$code}",
            "• *Job:* {$title} ({$specsLine})",
            "• *Current Stage:* *{$meta['label']}*",
            "• *Status:* {$stageNote}",
        ];
        if ($assignee !== '') $lines[] = "• *Assigned To:* {$assignee}";
        if ($dueDate !== '') $lines[] = "• *Due Date:* {$dueDate}";
        if ($inv !== '' || $finalAmt > 0) {
            $lines[] = "• *Billing:* " . ($inv !== '' ? "Invoice {$inv} | " : '') . "Total ₹" . number_format($finalAmt, 2, '.', '') . ($balAmt > 0 ? " | Balance ₹" . number_format($balAmt, 2, '.', '') : " | Paid");
        } elseif ($estAmt > 0) {
            $lines[] = "• *Est. Amount:* ₹" . number_format($estAmt, 2, '.', '');
        }
        if ($tracking !== '') $lines[] = "• *Dispatch / Tracking:* {$tracking}";
        $lines[] = "";
        $lines[] = "Agar aapko order me koi changes karwane hain ya naya print chahiye, toh yahin reply karein!";
        return implode("\n", $lines);
    }

    $lines = [
        "📦 *printingtask Live Order Status*",
        "",
        "Hi *{$custName}*, here is the real-time update on your order:",
        "• *Order Code:* {$code}",
        "• *Job:* {$title} ({$specsLine})",
        "• *Current Stage:* *{$meta['label']}*",
        "• *Status Detail:* {$stageNote}",
    ];
    if ($assignee !== '') $lines[] = "• *Assigned To:* {$assignee}";
    if ($dueDate !== '') $lines[] = "• *Due Date:* {$dueDate}";
    if ($inv !== '' || $finalAmt > 0) {
        $lines[] = "• *Billing:* " . ($inv !== '' ? "Invoice {$inv} | " : '') . "Total ₹" . number_format($finalAmt, 2, '.', '') . ($balAmt > 0 ? " | Balance Due ₹" . number_format($balAmt, 2, '.', '') : " | Paid");
    } elseif ($estAmt > 0) {
        $lines[] = "• *Estimated Amount:* ₹" . number_format($estAmt, 2, '.', '');
    }
    if ($tracking !== '') $lines[] = "• *Dispatch / Tracking:* {$tracking}";
    $lines[] = "";
    $lines[] = "Reply here anytime if you need any changes or would like to place another printing order!";
    return implode("\n", $lines);
}

function wfBuildAiOrderContext($db, $phone, $latestOrder = null) {
    $order = $latestOrder ?: (($db && $phone) ? getLatestOrderForPhone($db, $phone) : null);
    if (!$order) {
        return "LIVE CUSTOMER ORDER DATABASE STATUS:\n- No printing order has been created yet for this customer (currently a new Lead Inquiry). Collect complete specs (product, size, material, quantity, deadline, artwork/text).";
    }

    $meta = $order['stage_meta'] ?? getOrderStageMeta($order['stage'] ?? '');
    $lines = [
        "LIVE CUSTOMER ORDER DATABASE STATUS (REAL-TIME FROM CRM DB):",
        "- Latest Order Code: " . ($order['order_code'] ?: 'N/A'),
        "- Customer Name: " . ($order['customer_name'] ?: 'Customer'),
        "- Title / Job: " . ($order['title'] ?: ''),
        "- Service Type: " . ($order['service_type'] ?: ''),
        "- Quantity: " . ($order['quantity'] !== '' ? $order['quantity'] : 'Not specified'),
        "- Size / Material: " . ($order['size_specs'] !== '' ? $order['size_specs'] : 'Not specified'),
        "- Requirements / Notes: " . ($order['requirements'] !== '' ? $order['requirements'] : 'None'),
        "- Priority: " . ($order['priority'] ?: 'normal'),
        "- Due Date: " . ($order['due_date'] !== '' ? $order['due_date'] : 'Not set'),
        "- CURRENT STAGE: " . ($meta['label'] ?? $order['stage']) . " (stage key: " . ($order['stage'] ?? '') . ")",
        "- Currently Assigned To: " . ($order['current_assignee_name'] ?: 'Sales Executive / Unassigned'),
        "- Estimated Amount: ₹" . number_format((float)($order['estimated_amount'] ?? 0), 2, '.', ''),
    ];
    if (!empty($order['invoice_number']) || (float)($order['final_bill_amount'] ?? 0) > 0) {
        $lines[] = "- Invoice No: " . ($order['invoice_number'] ?: 'Pending')
            . " | Final Bill: ₹" . number_format((float)$order['final_bill_amount'], 2, '.', '')
            . " | Advance Paid: ₹" . number_format((float)$order['advance_paid'], 2, '.', '')
            . " | Balance Due: ₹" . number_format((float)$order['balance_due'], 2, '.', '')
            . " | Bill Status: " . ($order['bill_status'] ?: 'unbilled');
    }
    if (!empty($order['dispatch_tracking'])) {
        $lines[] = "- Dispatch / Tracking: " . $order['dispatch_tracking'];
    }
    if (!empty($order['delivery_address'])) {
        $lines[] = "- Delivery Address: " . $order['delivery_address'];
    }

    if ($db && !empty($phone)) {
        try {
            $clean = dbNormalizePhone($phone);
            $hStmt = $db->prepare("SELECT order_code, title, stage, updated_at FROM orders WHERE (REPLACE(phone_number, '+', '') = ? OR phone_number = ?) AND id != ? ORDER BY id DESC LIMIT 3");
            $hStmt->execute([$clean, $phone, (int)$order['id']]);
            $prevOrders = $hStmt->fetchAll();
            if (!empty($prevOrders)) {
                $prevBits = [];
                foreach ($prevOrders as $po) {
                    $poMeta = getOrderStageMeta($po['stage'] ?? '');
                    $prevBits[] = "{$po['order_code']} ({$po['title']} -> {$poMeta['short_label']})";
                }
                $lines[] = "- Previous Orders for this customer: " . implode('; ', $prevBits);
            }
        } catch (Exception $e) {}
    }

    return implode("\n", $lines);
}

function wfUpdateOrder($db, $orderId, array $data, array $actorUser, array $env) {
    $order = getOrderById($db, $orderId);
    if (!$order) return [false, 'Order not found.', null];

    if (!canUserAccessOrder($actorUser, $order)) {
        return [false, 'You do not have permission to edit this order.', null];
    }

    $role = $actorUser['role'] ?? '';
    $roleEditable = [
        'superadmin' => ['customer_name', 'title', 'service_type', 'quantity', 'size_specs', 'requirements', 'estimated_amount', 'priority', 'due_date', 'final_bill_amount', 'advance_paid', 'balance_due', 'invoice_number', 'bill_status', 'dispatch_tracking', 'delivery_address'],
        'sales' => ['customer_name', 'title', 'service_type', 'quantity', 'size_specs', 'requirements', 'estimated_amount', 'priority', 'due_date', 'final_bill_amount', 'advance_paid', 'balance_due', 'invoice_number', 'bill_status', 'dispatch_tracking', 'delivery_address'],
        'designer' => ['title', 'quantity', 'size_specs', 'requirements', 'due_date'],
        'production' => ['title', 'quantity', 'size_specs', 'requirements', 'due_date'],
        'accounts' => ['title', 'quantity', 'size_specs', 'requirements', 'estimated_amount', 'final_bill_amount', 'advance_paid', 'balance_due', 'invoice_number', 'bill_status'],
        'dispatch' => ['requirements', 'dispatch_tracking', 'delivery_address', 'due_date'],
    ];
    $allowedCols = $roleEditable[$role] ?? [];
    if (empty($allowedCols)) {
        return [false, 'Your role cannot edit orders.', null];
    }

    if (array_key_exists('title', $data) && trim((string)$data['title']) === '') {
        return [false, 'Order title cannot be empty.', null];
    }

    $numericCols = ['estimated_amount', 'final_bill_amount', 'advance_paid', 'balance_due'];
    $sets = [];
    $vals = [];
    $changes = [];
    $newValues = [];

    foreach ($allowedCols as $col) {
        if (!array_key_exists($col, $data)) continue;
        $rawVal = $data[$col];
        if (in_array($col, $numericCols, true)) {
            $val = ($rawVal === '' || $rawVal === null) ? 0.0 : round((float)$rawVal, 2);
            $oldVal = round((float)($order[$col] ?? 0), 2);
            if ($val !== $oldVal) {
                $sets[] = "{$col} = ?";
                $vals[] = $val;
                $changes[] = "{$col}: {$oldVal} -> {$val}";
            }
            $newValues[$col] = $val;
        } else {
            $val = trim((string)$rawVal);
            if ($col === 'priority' && !in_array($val, ['normal', 'urgent'], true)) {
                $val = 'normal';
            }
            $oldVal = trim((string)($order[$col] ?? ''));
            if ($val !== $oldVal) {
                $sets[] = "{$col} = ?";
                $vals[] = $val;
                $changes[] = "{$col} updated";
            }
            $newValues[$col] = $val;
        }
    }

    // Recompute balance_due automatically if final_bill_amount or advance_paid changed and balance_due wasn't manually supplied
    if ((array_key_exists('final_bill_amount', $newValues) || array_key_exists('advance_paid', $newValues))
        && !array_key_exists('balance_due', $data)
        && in_array('balance_due', $allowedCols, true)) {
        $calcFinal = $newValues['final_bill_amount'] ?? (float)$order['final_bill_amount'];
        $calcAdv = $newValues['advance_paid'] ?? (float)$order['advance_paid'];
        $calcBal = round(max(0, $calcFinal - $calcAdv), 2);
        if ($calcBal !== round((float)$order['balance_due'], 2)) {
            $sets[] = "balance_due = ?";
            $vals[] = $calcBal;
            $changes[] = "balance_due: {$calcBal}";
        }
    }

    $editNotes = trim((string)($data['edit_notes'] ?? ($data['notes'] ?? '')));
    if (empty($sets) && $editNotes === '') {
        return [true, "No changes detected on order {$order['order_code']}.", $order];
    }

    $now = dbUtcNow();
    if (!empty($sets)) {
        $sets[] = "updated_at = ?";
        $vals[] = $now;
        $vals[] = (int)$orderId;
        $sql = "UPDATE orders SET " . implode(', ', $sets) . " WHERE id = ?";
        $uStmt = $db->prepare($sql);
        $uStmt->execute($vals);
    }

    $historyNote = implode(', ', $changes);
    if ($editNotes !== '') {
        $historyNote = $historyNote !== '' ? "{$historyNote} | Note: {$editNotes}" : $editNotes;
    }
    wfLogStageHistory($db, $orderId, $order['stage'], $order['stage'], 'order_edited', $actorUser, null, $historyNote ?: 'Order details updated');

    $updated = getOrderById($db, $orderId);
    if (!empty($data['notify_customer']) && $updated) {
        $summary = wfBuildOrderStatusSummary($updated, 'en');
        $prefix = "✏️ *Order Updated by printingtask*\n";
        if ($editNotes !== '') {
            $prefix .= "Note: {$editNotes}\n";
        }
        $msgText = $prefix . "\n" . $summary;
        list($ok, $apiRes) = wfSendWhatsAppText($updated['phone_number'], $msgText, $env);
        wfRecordOutboundMessage($db, $updated['phone_number'], "{$actorUser['name']} (Order Update)", $msgText, $ok, $apiRes, (int)($actorUser['id'] ?? 0) ?: null, $role, $orderId);
    }

    return [true, "Order {$updated['order_code']} updated successfully!", $updated];
}
