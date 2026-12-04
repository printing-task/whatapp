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

    $dueDate = trim((string)($data['due_date'] ?? ''));
    if ($dueDate === '') {
        try {
            $dueDate = (new DateTimeImmutable('now', new DateTimeZone('Asia/Kolkata')))->format('Y-m-d');
        } catch (Exception $e) {
            $dueDate = gmdate('Y-m-d');
        }
    }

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
        $dueDate,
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

function wfFormatOrderItemLabel(array $order) {
    $title = trim((string)($order['title'] ?? ''));
    $service = trim((string)($order['service_type'] ?? 'General Printing'));
    $qty = trim((string)($order['quantity'] ?? ''));

    if ($title === '' || preg_match('/^\d+(\s*(pcs|pieces|nos|copies|cards|sheets|ft))?$/i', $title) || ($qty !== '' && strcasecmp($title, $qty) === 0)) {
        if ($title !== '') {
            return $service !== '' ? "{$title} {$service}" : $title;
        }
        if ($qty !== '') {
            return $service !== '' ? "{$qty} {$service}" : $qty;
        }
        return $service !== '' ? $service : 'Printing Order';
    }

    if ($service !== '' && stripos($title, $service) === false && strcasecmp($service, 'General Printing') !== 0) {
        return "{$title} ({$service})";
    }
    return $title;
}

function wfSuggestComplementaryServices(array $order, $lang = 'en') {
    $itemLabel = wfFormatOrderItemLabel($order);
    $hay = strtolower(trim((string)($order['service_type'] ?? '') . ' ' . ($order['title'] ?? '')));

    if (strpos($hay, 'visiting') !== false || strpos($hay, 'business card') !== false) {
        if ($lang === 'hi') return ['विजिटिंग कार्ड्स', 'फ्लेक्स बैनर, पोस्टर, पम्फलेट, बिल बुक या लेटरहेड'];
        if ($lang === 'hinglish') return ['Visiting Cards', 'Flex Banners, Posters, Flyers, Bill Books ya Letterheads'];
        return ['Visiting Cards', 'Flex Banners, Posters, Flyers, Bill Books, or Letterheads'];
    }
    if (preg_match('/(flex|banner|vinyl|hoarding|board)/i', $hay)) {
        if ($lang === 'hi') return ['फ्लेक्स / बैनर', 'विजिटिंग कार्ड्स, पोस्टर, पम्फलेट या ग्लो साइन बोर्ड'];
        if ($lang === 'hinglish') return ['Flex / Banner', 'Visiting Cards, Posters, Pamphlets ya Glow Sign Boards'];
        return ['Flex / Banner', 'Visiting Cards, Posters, Pamphlets, Flyers, or Glow Sign Boards'];
    }
    if (preg_match('/(poster|flyer|pamphlet|brochure)/i', $hay)) {
        if ($lang === 'hi') return ['पोस्टर / पम्फलेट', 'फ्लेक्स बैनर, विजिटिंग कार्ड्स, स्टिकर या बिल बुक'];
        if ($lang === 'hinglish') return ['Posters / Flyers', 'Flex Banners, Visiting Cards, Stickers ya Bill Books'];
        return ['Posters / Flyers', 'Flex Banners, Visiting Cards, Stickers, or Bill Books'];
    }
    if (preg_match('/(wedding|shadi|invitation)/i', $hay)) {
        if ($lang === 'hi') return ['शादी / इन्विटेशन कार्ड्स', 'वेलकम फ्लेक्स बैनर, इवेंट पोस्टर, स्टिकर या थैंक-यू कार्ड्स'];
        if ($lang === 'hinglish') return ['Wedding / Shadi Cards', 'Welcome Flex Banners, Event Posters, Stickers ya Thank-You Cards'];
        return ['Wedding / Shadi Cards', 'Welcome Flex Banners, Event Posters, Stickers, or Thank-You Cards'];
    }
    if (preg_match('/(bill|letterhead|invoice|book|stamp)/i', $hay)) {
        if ($lang === 'hi') return ['बिल बुक / लेटरहेड', 'विजिटिंग कार्ड्स, रबर स्टैम्प या शॉप फ्लेक्स बैनर'];
        if ($lang === 'hinglish') return ['Bill Books / Letterheads', 'Visiting Cards, Rubber Stamps ya Shop Flex Banners'];
        return ['Bill Books / Letterheads', 'Visiting Cards, Rubber Stamps, or Shop Flex Banners'];
    }
    if (preg_match('/(document|binding|printout)/i', $hay)) {
        if ($lang === 'hi') return ['डॉक्यूमेंट प्रिंटिंग', 'विजिटिंग कार्ड्स, पोस्टर, फ्लायर्स या फ्लेक्स बैनर'];
        if ($lang === 'hinglish') return ['Document Printing / Binding', 'Visiting Cards, Posters, Flyers ya Flex Banners'];
        return ['Document Printing / Binding', 'Visiting Cards, Posters, Flyers, or Flex Banners'];
    }

    if ($lang === 'hi') return [$itemLabel, 'फ्लेक्स बैनर, पोस्टर, विजिटिंग कार्ड्स, पम्फलेट या बिल बुक'];
    if ($lang === 'hinglish') return [$itemLabel, 'Flex Banners, Posters, Visiting Cards, Pamphlets ya Bill Books'];
    return [$itemLabel, 'Flex Banners, Posters, Visiting Cards, Pamphlets, or Bill Books'];
}

function wfGetPostCompletionWindow(array $order) {
    $rawTs = trim((string)($order['completed_at'] ?? '')) ?: trim((string)($order['updated_at'] ?? ''));
    if ($rawTs === '') {
        return ['within_1h' => false, 'elapsed_seconds' => 0, 'remaining_minutes' => 0];
    }
    $clean = str_replace('T', ' ', rtrim($rawTs, 'Z'));
    $ts = strtotime($clean . ' UTC');
    if ($ts === false || $ts <= 0) {
        $ts = strtotime($rawTs);
    }
    if ($ts === false || $ts <= 0) {
        return ['within_1h' => false, 'elapsed_seconds' => 0, 'remaining_minutes' => 0];
    }
    $elapsed = max(0, time() - $ts);
    $within = ($elapsed <= 3600);
    return [
        'within_1h' => $within,
        'elapsed_seconds' => $elapsed,
        'remaining_minutes' => $within ? max(1, (int)ceil((3600 - $elapsed) / 60)) : 0,
    ];
}

function wfBuildOrderStatusSummary(array $order, $lang = 'en') {
    $stage = $order['stage'] ?? 'pending_approval';
    $meta = $order['stage_meta'] ?? getOrderStageMeta($stage);
    $custName = trim((string)($order['customer_name'] ?? 'Customer')) ?: 'Customer';
    $code = trim((string)($order['order_code'] ?? ''));
    $itemLabel = wfFormatOrderItemLabel($order);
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

    $specBits = [];
    if ($size !== '') $specBits[] = $size;
    if ($qty !== '' && stripos($itemLabel, $qty) === false) $specBits[] = "Qty: {$qty}";
    $specsSuffix = !empty($specBits) ? ' (' . implode(' • ', $specBits) . ')' : '';
    $langKey = in_array($lang, ['en', 'hinglish', 'hi'], true) ? $lang : 'en';

    // Completed order -> 1-hour correction window check + warm next-order focus
    if ($stage === 'completed') {
        list($repeatItem, $crossSell) = wfSuggestComplementaryServices($order, $langKey);
        $win = wfGetPostCompletionWindow($order);
        $billNote = '';
        if ($inv !== '' || $finalAmt > 0) {
            $billNote = ($inv !== '' ? "Invoice *{$inv}*" : 'Final Bill') . ($finalAmt > 0 ? " (₹" . number_format($finalAmt, 2, '.', '') . ")" : '');
        }
        $trackNote = $tracking !== '' ? " | Tracking: *{$tracking}*" : '';

        if ($win['within_1h']) {
            $rem = $win['remaining_minutes'];
            if ($langKey === 'hi') {
                $lines = [
                    "✅ नमस्ते *{$custName}*! आपका ऑर्डर *{$code}* (*{$itemLabel}*{$specsSuffix}) अभी हाल ही में कम्प्लीट और डिलीवर हो चुका है।",
                ];
                if ($billNote !== '' || $trackNote !== '') $lines[] = "🧾 {$billNote}{$trackNote}";
                $lines[] = "";
                $lines[] = "कृपया बताएं आज हम आपकी क्या मदद करें?";
                $lines[] = "• ✏️ *कोई सुधार (Correction)?* अगर ऑर्डर में कोई त्रुटि हो तो हमारे *1-घंटे के करेक्शन विंडो* (~{$rem} मिनट शेष) में यहीं बताएं — हमारी सेल्स टीम तुरंत मदद करेगी।";
                $lines[] = "• 🆕 *नया ऑर्डर?* क्या *{$repeatItem}* का रिप्रिंट या कोई नया प्रिंट जैसे *{$crossSell}* बनवाना है?";
                return implode("\n", $lines);
            }
            if ($langKey === 'hinglish') {
                $lines = [
                    "✅ Namaste *{$custName}*! Aapka order *{$code}* (*{$itemLabel}*{$specsSuffix}) abhi haal hi me complete aur deliver hua hai.",
                ];
                if ($billNote !== '' || $trackNote !== '') $lines[] = "🧾 {$billNote}{$trackNote}";
                $lines[] = "";
                $lines[] = "Bataiye aapko kya madad chahiye?";
                $lines[] = "• ✏️ *Koi Correction?* Agar is order me koi correction ya galti hai toh hamare *1-hour correction window* (~{$rem} min left) ke andar yahin batayein.";
                $lines[] = "• 🆕 *Naya Order?* Ya naya kuch print karwana hai jaise *{$crossSell}* (ya *{$repeatItem}* repeat)?";
                return implode("\n", $lines);
            }
            $lines = [
                "✅ Hi *{$custName}*! Your order *{$code}* (*{$itemLabel}*{$specsSuffix}) was just completed and delivered.",
            ];
            if ($billNote !== '' || $trackNote !== '') $lines[] = "🧾 {$billNote}{$trackNote}";
            $lines[] = "";
            $lines[] = "How can we help you right now?";
            $lines[] = "• ✏️ *Need a correction?* If you notice any issue, let us know within our *1-hour post-completion window* (~{$rem} min left) so our Sales Executive can assist immediately.";
            $lines[] = "• 🆕 *Place a new order:* Start a *{$crossSell}* or repeat your *{$repeatItem}*.";
            return implode("\n", $lines);
        }

        if ($langKey === 'hi') {
            $lines = [
                "नमस्ते *{$custName}* जी! आपका पिछला *{$itemLabel}* (*{$code}*) पहले ही डिलीवर हो चुका है।",
            ];
            if ($billNote !== '' || $trackNote !== '') $lines[] = "🧾 {$billNote}{$trackNote}";
            $lines[] = "";
            $lines[] = "बताइए आज आप कौन-सा *नया प्रिंटिंग ऑर्डर* बनवाना चाहते हैं (जैसे *{$crossSell}* या *{$repeatItem}* रिपीट)? हमारी सेल्स टीम नया ऑर्डर शुरू करने के लिए तैयार है!";
            return implode("\n", $lines);
        }
        if ($langKey === 'hinglish') {
            $lines = [
                "Namaste *{$custName}* ji! Aapka pichhla *{$itemLabel}* (*{$code}*) pehle hi deliver ho chuka hai.",
            ];
            if ($billNote !== '' || $trackNote !== '') $lines[] = "🧾 {$billNote}{$trackNote}";
            $lines[] = "";
            $lines[] = "Bataiye aaj aap kaun-sa *naya printing order* start karna chahte hain (jaise *{$crossSell}* ya *{$repeatItem}* repeat)?";
            return implode("\n", $lines);
        }
        $lines = [
            "Hi *{$custName}*! Your previous *{$itemLabel}* order (*{$code}*) has been delivered.",
        ];
        if ($billNote !== '' || $trackNote !== '') $lines[] = "🧾 {$billNote}{$trackNote}";
        $lines[] = "";
        $lines[] = "What new printing order can we start for you today? (For example *{$crossSell}* or a repeat of *{$repeatItem}*!)";
        return implode("\n", $lines);
    }

    if ($stage === 'rejected') {
        if ($langKey === 'hi') {
            return "ℹ️ नमस्ते *{$custName}*, आपका पिछला ऑर्डर *{$code}* (*{$itemLabel}*) बंद/रद्द किया गया था।\n\nअगर आप कोई नया प्रिंटिंग ऑर्डर शुरू करना चाहते हैं (जैसे *फ्लेक्स बैनर, विजिटिंग कार्ड्स, पोस्टर या शादी कार्ड*), तो कृपया विवरण भेजें!";
        }
        if ($langKey === 'hinglish') {
            return "ℹ️ Namaste *{$custName}*, aapka pichhla order *{$code}* (*{$itemLabel}*) close kar diya gaya tha.\n\nAgar aapko naya printing order start karna hai (jaise *Flex Banner, Visiting Cards, Poster ya Bill Book*), toh apni details yahin share karein!";
        }
        return "ℹ️ Hi *{$custName}*, your previous order *{$code}* (*{$itemLabel}*) was closed.\n\nWhenever you'd like to start a new print job (Flex Banners, Visiting Cards, Posters, or Flyers), just share your details here!";
    }

    $stageDescMap = [
        'en' => [
            'lead' => 'Your inquiry has been logged with our Sales team.',
            'pending_approval' => 'Our Sales Executive is reviewing your details and preparing final approval.',
            'waiting_designer' => 'Order approved! You are in queue for our next available Designer.',
            'designing' => 'Our designer is actively creating your artwork right now.',
            'design_approval_sent' => 'Your design preview has been sent for final review.',
            'production' => 'Your approved design is currently being printed in Production.',
            'accounts' => 'Printing is finished! Our Accounts team is preparing your invoice/bill.',
            'dispatch' => 'Your order and bill are ready with Dispatch for delivery/handover.',
        ],
        'hinglish' => [
            'lead' => 'Aapki inquiry Sales team ke paas log ho chuki hai.',
            'pending_approval' => 'Sales team aapki details review karke approval final kar rahi hai.',
            'waiting_designer' => 'Order approve ho gaya hai aur agle free Designer ke liye queue me hai.',
            'designing' => 'Hamare designer abhi aapka design taiyaar kar rahe hain.',
            'design_approval_sent' => 'Aapke design ka draft final approval ke liye bheja gaya hai.',
            'production' => 'Aapka approved design abhi Printing & Production me chhap raha hai.',
            'accounts' => 'Printing complete ho chuki hai! Accounts team aapka final bill bana rahi hai.',
            'dispatch' => 'Aapka order aur bill Dispatch ke paas delivery/handover ke liye ready hai.',
        ],
        'hi' => [
            'lead' => 'आपकी पूछताछ सेल्स टीम के पास दर्ज हो चुकी है।',
            'pending_approval' => 'हमारी सेल्स टीम आपके विवरण की समीक्षा कर रही है।',
            'waiting_designer' => 'ऑर्डर अप्रूव हो चुका है और अगले फ्री डिजाइनर के पास जाने वाला है।',
            'designing' => 'हमारे डिजाइनर अभी आपका डिजाइन तैयार कर रहे हैं।',
            'design_approval_sent' => 'आपका डिजाइन फाइनल अप्रूवल के लिए भेजा जा चुका है।',
            'production' => 'आपका अप्रूव्ड डिजाइन अभी प्रिंटिंग मशीन पर छप रहा है।',
            'accounts' => 'प्रिंटिंग पूरी हो गई है! अकाउंट्स टीम आपका फाइनल बिल बना रही है।',
            'dispatch' => 'आपका ऑर्डर और बिल डिलीवरी/हैंडओवर के लिए डिस्पैच के पास है।',
        ],
    ];

    $nextPromptMap = [
        'en' => [
            'pending_approval' => 'Would you like to add any extra details or update quantity before we start designing?',
            'waiting_designer' => 'Do you have any logo, text, or reference changes to share before designing starts?',
            'designing' => 'Let us know if you want to share any logo/text tweaks, or ask for a new print job!',
            'design_approval_sent' => 'Reply *APPROVE* to start printing immediately, or tell us what changes you need in the design!',
            'production' => 'Do you have any delivery instructions, or would you like to order another print item?',
            'accounts' => 'Let us know if you need any GST/billing details updated, or want to add another print job!',
            'dispatch' => 'Please share any delivery/pickup timing preference, or let us know if you need more prints!',
        ],
        'hinglish' => [
            'pending_approval' => 'Design start hone se pehle kya aapko quantity ya details me koi change karwana hai?',
            'waiting_designer' => 'Kya aap design ke liye koi extra text, logo ya reference bhejna chahte hain?',
            'designing' => 'Agar design me koi matter ya badlav batana hai toh yahin share karein!',
            'design_approval_sent' => 'Printing shuru karne ke liye *APPROVE* likh kar bhejein, ya koi changes chahiye toh batayein!',
            'production' => 'Delivery se judi koi instruction deni hai ya koi aur print karwana hai toh batayein!',
            'accounts' => 'Billing ya GST details check karni hai ya naya print chahiye toh yahin message karein!',
            'dispatch' => 'Pickup ya delivery time confirm karna ho toh batayein!',
        ],
        'hi' => [
            'pending_approval' => 'डिजाइन शुरू होने से पहले क्या आपको साइज या क्वांटिटी में कोई बदलाव करना है?',
            'waiting_designer' => 'क्या आप डिजाइन के लिए कोई लोगो, टेक्स्ट या सैंपल भेजना चाहते हैं?',
            'designing' => 'अगर डिजाइन में कोई बदलाव या टेक्स्ट जोड़ना हो तो कृपया यहीं बताएं!',
            'design_approval_sent' => 'प्रिंटिंग शुरू करने के लिए *APPROVE* लिखकर भेजें, या कोई बदलाव चाहिए तो बताएं!',
            'production' => 'क्या आपको डिलीवरी के लिए कोई विशेष निर्देश देना है या कोई और प्रिंट करवाना है?',
            'accounts' => 'बिलिंग/GST में कोई जानकारी देनी हो तो यहीं बताएं!',
            'dispatch' => 'डिलीवरी या पिकअप का समय तय करने के लिए कृपया बताएं!',
        ],
    ];

    $stageNote = $stageDescMap[$langKey][$stage] ?? $meta['label'];
    $nextPrompt = $nextPromptMap[$langKey][$stage] ?? ($langKey === 'en' ? 'How can we help you with this order today?' : ($langKey === 'hinglish' ? 'Bataiye is order ke baare me kya madad chahiye?' : 'बताइए इस ऑर्डर के बारे में क्या मदद चाहिए?'));

    if ($langKey === 'hi') {
        $lines = [
            "📦 *printingtask ऑर्डर अपडेट*",
            "",
            "नमस्ते *{$custName}*! आपका ऑर्डर *{$code}* (*{$itemLabel}*{$specsSuffix}) अभी *{$meta['label']}* स्टेज पर है।",
            "• *अपडेट:* {$stageNote}",
        ];
        if ($assignee !== '') $lines[] = "• *जिम्मेदार टीम मेंबर:* {$assignee}";
        if ($dueDate !== '') $lines[] = "• *ड्यू डेट:* {$dueDate}";
        if ($inv !== '' || $finalAmt > 0) {
            $lines[] = "• *बिल विवरण:* " . ($inv !== '' ? "Invoice {$inv} | " : '') . "कुल ₹" . number_format($finalAmt, 2, '.', '') . ($balAmt > 0 ? " | बकाया ₹" . number_format($balAmt, 2, '.', '') : " | Paid");
        } elseif ($estAmt > 0) {
            $lines[] = "• *अनुमानित राशि:* ₹" . number_format($estAmt, 2, '.', '');
        }
        if ($tracking !== '') $lines[] = "• *डिस्पैच / ट्रैकिंग:* {$tracking}";
        $lines[] = "";
        $lines[] = "👉 {$nextPrompt}";
        return implode("\n", $lines);
    }

    if ($langKey === 'hinglish') {
        $lines = [
            "📦 *printingtask Live Order Update*",
            "",
            "Namaste *{$custName}*! Aapka order *{$code}* (*{$itemLabel}*{$specsSuffix}) abhi *{$meta['label']}* stage par hai.",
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
        $lines[] = "👉 {$nextPrompt}";
        return implode("\n", $lines);
    }

    $lines = [
        "📦 *printingtask Live Order Update*",
        "",
        "Hi *{$custName}*, your order *{$code}* (*{$itemLabel}*{$specsSuffix}) is currently in *{$meta['label']}*.",
        "• *Status:* {$stageNote}",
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
    $lines[] = "👉 {$nextPrompt}";
    return implode("\n", $lines);
}

function wfBuildContextualGreeting($latestOrder = null, $lang = 'en') {
    $langKey = in_array($lang, ['en', 'hinglish', 'hi'], true) ? $lang : 'en';
    if (is_array($latestOrder) && !empty($latestOrder['order_code'])) {
        $custName = trim((string)($latestOrder['customer_name'] ?? 'Customer')) ?: 'Customer';
        $code = trim((string)($latestOrder['order_code'] ?? ''));
        $stage = $latestOrder['stage'] ?? '';
        $itemLabel = wfFormatOrderItemLabel($latestOrder);
        list($repeatItem, $crossSell) = wfSuggestComplementaryServices($latestOrder, $langKey);

        if ($stage === 'completed') {
            $win = wfGetPostCompletionWindow($latestOrder);
            if ($win['within_1h']) {
                $rem = $win['remaining_minutes'];
                if ($langKey === 'hi') {
                    return "👋 *नमस्ते {$custName} जी! printingtask में आपका स्वागत है*\n\nआपका *{$itemLabel}* (*{$code}*) ऑर्डर अभी हाल ही में कम्प्लीट हुआ है।\n\nबताइए आज हम आपकी क्या मदद करें?\n• ✏️ *क्या उस ऑर्डर में कोई सुधार (Correction) चाहिए?* (हमारे *1-घंटे के करेक्शन विंडो* में ~{$rem} मिनट शेष हैं)\n• 🆕 या कोई *नया प्रिंटिंग ऑर्डर* चाहिए जैसे *{$crossSell}* (या *{$repeatItem}* रिपीट)?";
                }
                if ($langKey === 'hinglish') {
                    return "👋 *Namaste {$custName} ji! printingtask me swagat hai*\n\nAapka *{$itemLabel}* (*{$code}*) order abhi haal hi me complete hua hai.\n\nBataiye aapko kya madad chahiye?\n• ✏️ *Kya is order me koi correction chahiye?* (*1-hour correction window* me ~{$rem} min left hain)\n• 🆕 Ya naya order banana hai jaise *{$crossSell}* (ya *{$repeatItem}* repeat)?";
                }
                return "👋 *Hi {$custName}! Welcome back to printingtask*\n\nYour *{$itemLabel}* order (*{$code}*) was completed recently.\n\nHow can we help you right now?\n• ✏️ *Any correction needed* on that order? (Available within our *1-hour window* — ~{$rem} min remaining)\n• 🆕 Or would you like to place a *new printing order* (*{$crossSell}*, or repeat *{$repeatItem}*)?";
            }

            if ($langKey === 'hi') {
                return "👋 *नमस्ते {$custName} जी! printingtask में फिर से स्वागत है*\n\nबताइए आज आप कौन-सा *नया प्रिंटिंग ऑर्डर* बनवाना चाहते हैं?\n• 🖨️ *{$crossSell}*\n• 🔄 या अपने पिछले *{$repeatItem}* का नया रिप्रिंट ऑर्डर?\n\nबस अपना साइज, क्वांटिटी या विवरण भेजें!";
            }
            if ($langKey === 'hinglish') {
                return "👋 *Namaste {$custName} ji! printingtask me dobara swagat hai*\n\nBataiye aaj aap kaun-sa *naya printing order* banwana chahte hain?\n• 🖨️ *{$crossSell}*\n• 🔄 Ya apne pichhle *{$repeatItem}* ka naya reprint order?\n\nApni details, size aur quantity yahin bhejein!";
            }
            return "👋 *Welcome back, {$custName}!*\n\nWhat *new printing order* would you like to start today?\n• 🖨️ *New Print:* *{$crossSell}*\n• 🔄 *New Reprint:* Order *{$repeatItem}* again\n\nJust share your item, size & quantity so our Sales team can create your new order!";
        }

        if ($stage !== 'rejected') {
            $meta = $latestOrder['stage_meta'] ?? getOrderStageMeta($stage);
            $stageShort = $meta['short_label'] ?? ($meta['label'] ?? $stage);
            $stageVerbEn = [
                'pending_approval' => 'is under Sales review right now',
                'waiting_designer' => 'is approved and queued for our next free Designer',
                'designing' => 'is currently with our Designer',
                'design_approval_sent' => 'has a design draft waiting for your approval (reply APPROVE or share tweaks)',
                'production' => 'is currently being printed in Production',
                'accounts' => 'has finished printing and is with Accounts for billing',
                'dispatch' => 'is ready with Dispatch for delivery/handover',
            ][$stage] ?? "is currently in {$stageShort}";

            if ($langKey === 'hi') {
                return "👋 *नमस्ते {$custName} जी! printingtask में आपका स्वागत है*\n\nआपका *{$itemLabel}* ऑर्डर (*{$code}*) अभी *{$meta['label']}* चरण में चल रहा है।\n\nबताइए आज हम आपकी क्या मदद करें?\n• ऑर्डर में कोई *बदलाव / अपडेट* देना है\n• ऑर्डर का पूरा *स्टेटस* जानना है\n• या कोई *नया प्रिंटिंग ऑर्डर* (फ्लेक्स, बैनर, विजिटिंग कार्ड आदि) शुरू करना है?";
            }
            if ($langKey === 'hinglish') {
                return "👋 *Namaste {$custName} ji! printingtask me swagat hai*\n\nAapka *{$itemLabel}* order (*{$code}*) abhi *{$meta['label']}* stage me chal raha hai.\n\nBataiye is waqt aapko kya madad chahiye?\n• Order me koi *changes / details* add karni hain\n• Live *order status* check karna hai\n• Ya koi *naya kaam* (Flex, Banner, Poster, Card) print karwana hai?";
            }
            return "👋 *Hello {$custName}! Welcome to printingtask*\n\nQuick note: your *{$itemLabel}* order (*{$code}*) {$stageVerbEn}.\n\nHow can we help you right now?\n• Need to *share changes/artwork* or ask for a full *status update*?\n• Or would you like to start a *new printing order* (Flex Banner, Poster, Visiting Cards, etc.)?";
        }
    }

    if ($langKey === 'hi' || $langKey === 'hinglish') {
        return "👋 *नमस्ते! printingtask में आपका स्वागत है*\n\nबताइए आज हम आपके लिए क्या प्रिंट करें?\n• 🖨️ *फ्लेक्स बैनर, पोस्टर, विजिटिंग कार्ड, शादी कार्ड, पम्फलेट*\n• 🧾 *बिल बुक, लेटरहेड, रबर स्टैम्प, स्टिकर*\n• 📦 *ऑर्डर स्टेटस और डिलीवरी*\n\nअपनी जरूरत या फाइल यहीं भेजें!";
    }
    return "👋 *Hello! Welcome to printingtask Support*\n\nWhat would you like to print today?\n• 🖨️ *Flex Banners, Posters, Flyers & Visiting Cards*\n• 🧾 *Wedding Cards, Bill Books & Document Printing*\n• 📦 *Order Status & Repeat Orders*\n\nShare your printing requirements or files anytime!";
}

function wfBuildAiOrderContext($db, $phone, $latestOrder = null) {
    $order = $latestOrder ?: (($db && $phone) ? getLatestOrderForPhone($db, $phone) : null);
    if (!$order) {
        return "LIVE CUSTOMER ORDER DATABASE STATUS:\n- No printing order has been created yet for this customer (currently a new Lead Inquiry). Collect complete specs (product, size, material, quantity, deadline, artwork/text).";
    }

    $stage = $order['stage'] ?? 'pending_approval';
    $meta = $order['stage_meta'] ?? getOrderStageMeta($stage);
    $itemLabel = wfFormatOrderItemLabel($order);
    list($repeatItem, $crossSell) = wfSuggestComplementaryServices($order, 'en');
    $win = wfGetPostCompletionWindow($order);
    $winNote = ($stage === 'completed')
        ? ($win['within_1h']
            ? "1-Hour Post-Completion Correction Window: ACTIVE (~{$win['remaining_minutes']} mins remaining)"
            : "1-Hour Post-Completion Correction Window: EXPIRED (> 1 hour ago — completed order is LOCKED)")
        : '';
    $statusType = ($stage === 'completed')
        ? ($win['within_1h']
            ? "RECENTLY COMPLETED (< 1h — ask if they need a correction under the 1-hour window OR want a new printing order such as {$crossSell} or repeat {$repeatItem})"
            : "COMPLETED PAST ORDER (> 1h — DO NOT highlight 'Order Completed'; focus cleanly on creating a NEW printing order like {$crossSell} or repeat {$repeatItem})")
        : (($stage === 'rejected') ? 'CLOSED / REJECTED PAST ORDER' : 'ACTIVE ORDER IN PROGRESS');

    $lines = [
        "LIVE CUSTOMER ORDER DATABASE STATUS (REAL-TIME FROM CRM DB):",
        "- Order Lifecycle State: {$statusType}",
        "- Latest Order Code: " . ($order['order_code'] ?: 'N/A'),
        "- Clean Product / Job Name: {$itemLabel}",
        "- Customer Name: " . ($order['customer_name'] ?: 'Customer'),
        "- Service Type: " . ($order['service_type'] ?: ''),
        "- Quantity: " . ($order['quantity'] !== '' ? $order['quantity'] : 'Not specified'),
        "- Size / Material: " . ($order['size_specs'] !== '' ? $order['size_specs'] : 'Not specified'),
        "- Requirements / Notes: " . ($order['requirements'] !== '' ? $order['requirements'] : 'None'),
        "- Priority: " . ($order['priority'] ?: 'normal'),
        "- Due Date: " . ($order['due_date'] !== '' ? $order['due_date'] : 'Not set'),
        "- Stage: " . ($meta['label'] ?? $stage) . " (stage key: {$stage})",
        "- Currently Assigned To: " . ($order['current_assignee_name'] ?: 'Sales Executive / Unassigned'),
        "- Estimated Amount: ₹" . number_format((float)($order['estimated_amount'] ?? 0), 2, '.', ''),
        "- Suggested Next-Print Ideas for This Customer: Repeat {$repeatItem} OR new {$crossSell}",
    ];
    if ($winNote !== '') {
        $lines[] = "- {$winNote}";
    }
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
            $hStmt = $db->prepare("SELECT order_code, title, service_type, quantity, stage, updated_at FROM orders WHERE (REPLACE(phone_number, '+', '') = ? OR phone_number = ?) AND id != ? ORDER BY id DESC LIMIT 3");
            $hStmt->execute([$clean, $phone, (int)$order['id']]);
            $prevOrders = $hStmt->fetchAll();
            if (!empty($prevOrders)) {
                $prevBits = [];
                foreach ($prevOrders as $po) {
                    $poMeta = getOrderStageMeta($po['stage'] ?? '');
                    $poLabel = wfFormatOrderItemLabel($po);
                    $prevBits[] = "{$po['order_code']} ({$poLabel} -> {$poMeta['short_label']})";
                }
                $lines[] = "- Previous Orders for this customer: " . implode('; ', $prevBits);
            }
        } catch (Exception $e) {}
    }

    return implode("\n", $lines);
}

function wfBuildAiSystemPrompt($orderContextText = '', $mode = 'support') {
    $intro = "You are the warm, intelligent WhatsApp Customer Support, Sales & Order Assistant for *printingtask* (a commercial printing press & custom design studio in India).";
    $rules = "
CRITICAL CONVERSATIONAL & ORDER-AWARENESS RULES:
1. ALWAYS answer the customer's actual message/intent FIRST — never force robotic order status dumps onto unrelated questions.
2. NEVER say robotic phrases like \"is currently at: Order Completed\" and do NOT highlight past completed orders unless the customer explicitly asks about them or is inside the 1-hour correction window.
3. Look carefully at the customer's LIVE ORDER LIFECYCLE STATE below:
   - If the customer's last order is COMPLETED:
     * Check the 1-Hour Post-Completion Correction Window state below:
       - If ACTIVE (< 1 hour): on greetings or general messages, ask whether they need any *correction* on their just-completed order (under the 1-hour window) OR want to place *another printing order* (such as Posters, Flex Banners, Visiting Cards, or a repeat). If they report a correction/issue, acknowledge warmly and escalate immediately to our Sales Executive.
       - If EXPIRED (> 1 hour — Completed Order LOCKED): do NOT highlight the old order completion; welcome them back and focus cleanly on collecting requirements for a *new printing order* (e.g., Poster, Flex Banner, Visiting Cards, Flyers) so our Sales Executive can create a fresh order! If they ask to edit/modify the locked completed order after 1 hour, politely explain completed orders are locked after 1 hour and offer to start a fresh print order.
     * If they ask for a NEW item (e.g., \"I want a flex banner\", \"another poster\", \"poster banana hai\"): jump straight into collecting size, material/quality, quantity, and design status for that NEW order.
     * If they ask to *repeat/reorder*: confirm their previous item's specs/quantity from the DB and ask if they want the same design & quantity for a new order.
   - If the customer has an ACTIVE IN-PROGRESS order (Pending Approval, Designing, Design Approval Sent, Production, Accounts, Dispatch):
     * If they say Hi/Hello/Namaste: greet them warmly, briefly mention in natural language where their ongoing job stands (no stiff labels), and ask what they need right now (updates/artwork/edits, status, or a new print order).
     * If they ask for order status/progress/bill/delivery: share exact Order Code, clean Product Name, Stage, Assigned team member, and Invoice/Tracking details from the live data below, then ask a helpful stage-relevant question.
     * If they ask for changes/edits: acknowledge their active Order Code, note the exact changes requested, and assure them our team will update the order.
   - If no order exists yet: collect complete printing requirements (product, size, material/quality, quantity, deadline, artwork/text) so our Sales Executive can review and approve the order.
4. CRITICAL LANGUAGE RULE:
   - ALWAYS detect the customer's language and reply in the EXACT SAME language & script:
     * Hindi (Devanagari) -> natural, polite Hindi (Devanagari).
     * Hinglish (Roman Hindi) -> natural, friendly Hinglish (Roman Hindi).
     * English -> clear, friendly English.
5. Keep replies concise, warm, formatted with WhatsApp *bold* and bullets, and NEVER approve final discounts/orders autonomously.";

    $prompt = $intro . "\n" . trim($rules);
    $ctx = trim((string)$orderContextText);
    if ($ctx !== '') {
        $prompt .= "\n\n" . $ctx;
    }
    return $prompt;
}

function wfBuildRuleBasedAiReply($userPrompt, $latestOrder = null) {
    $raw = trim((string)$userPrompt);
    $p = mb_strtolower($raw, 'UTF-8');
    $isDevanagari = (bool)preg_match('/[\x{0900}-\x{097F}]/u', $raw);
    $isHinglish = (bool)preg_match('/\b(namaste|namaskar|shukriya|dhanyavaad|muje|mujhe|bana|banwana|banao|karwana|chahiye|chahie|kitna|kya|kaise|hai|hain|paisa|rupay|bhai|sir|ji|shadi|karna|dena|lena|bhejo|dikhao|mera|meri|kahan|kab|hua|gaya|dobara|phir|naya|nayi)\b/iu', $p);
    $lang = $isDevanagari ? 'hi' : ($isHinglish ? 'hinglish' : 'en');

    $hasOrder = is_array($latestOrder) && !empty($latestOrder['order_code']);
    $stage = $hasOrder ? ($latestOrder['stage'] ?? '') : '';
    $isActiveOrder = $hasOrder && !in_array($stage, ['completed', 'rejected'], true);
    $isAskingStatus = (bool)preg_match('/(status|track|where is|kahan|kab tak|kab milega|ready hua|ban gaya|print hua|pahuncha|progress|kya hua|dispatched|delivered|bill|invoice|mera order|my order|last order|current order|स्टेटस|कहाँ|कब|रेडी|बिल|डिलीवरी)/iu', $p);

    // 1. Repeat / Reorder intent
    if ($hasOrder && preg_match('/\b(repeat|reprint|reorder|same order|same again|again|dobara|phir se|aur chahiye|more cards|more posters|more banners)\b/iu', $p)) {
        $custName = trim((string)($latestOrder['customer_name'] ?? 'Customer')) ?: 'Customer';
        $code = $latestOrder['order_code'];
        $itemLabel = wfFormatOrderItemLabel($latestOrder);
        $size = trim((string)($latestOrder['size_specs'] ?? ''));
        $qty = trim((string)($latestOrder['quantity'] ?? ''));
        $specTxt = implode(' • ', array_filter([$size, $qty !== '' ? "Qty: {$qty}" : '']));
        $specLine = $specTxt !== '' ? " ({$specTxt})" : '';

        if ($lang === 'hi') {
            return "🔄 *बिल्कुल {$custName} जी!* हम आपका पिछला ऑर्डर *{$itemLabel}*{$specLine} (Ref: *{$code}*) तुरंत रिपीट कर सकते हैं।\n\nकृपया बताएं:\n• क्या *वही पुराना डिजाइन और क्वांटिटी* रखना है?\n• या साइज/क्वांटिटी/मैटर में कोई बदलाव करना है?\n\nबस कन्फर्म करें, हमारी सेल्स टीम तुरंत ऑर्डर प्रोसेस कर देगी!";
        }
        if ($lang === 'hinglish') {
            return "🔄 *Bilkul {$custName} ji!* Hum aapka pichhla order *{$itemLabel}*{$specLine} (Ref: *{$code}*) turant repeat kar sakte hain.\n\nBas yeh confirm kar dijiye:\n• Kya *same purana design aur quantity* rakhni hai?\n• Ya quantity/size/text me koi update chahiye?\n\nBatate hi hamari Sales team naya order start kar degi!";
        }
        return "🔄 *Sure, {$custName}!* We can quickly repeat your previous order for *{$itemLabel}*{$specLine} (Ref: *{$code}*).\n\nPlease confirm:\n• Keep the *same design & quantity*?\n• Or would you like any updates to quantity, size, or text?\n\nReply with your confirmation and our Sales team will get it started right away!";
    }

    // 2. Explicit New Product / Printing Requirement Inquiry (evaluated BEFORE status unless explicitly asking status!)
    if (!$isAskingStatus) {
        if (preg_match('/(flex|banner|vinyl|board|hoarding|फ्लेक्स|बैनर)/iu', $p)) {
            if ($lang === 'hi') {
                return "🖨️ *printingtask फ्लेक्स और बैनर प्रिंटिंग*\n\nनमस्ते! जी बिल्कुल, हम सभी प्रकार के *Flex Banner, Star Flex, Vinyl और Glow Sign Board* बनाते हैं।\n\nसही रेट और समय बताने के लिए कृपया ये 3 जानकारी भेजें:\n• *साइज (Size):* जैसे 10x4 फीट या 6x3 फीट\n• *क्वालिटी और क्वांटिटी:* Normal Flex, Star Flex या Vinyl (कितने पीस?)\n• *डिजाइन:* क्या आपके पास डिजाइन तैयार है या हम बनाएं?\n\n👉 आप यहीं मैटर या सैंपल फोटो भेज सकते हैं!";
            }
            if ($lang === 'hinglish') {
                return "🖨️ *printingtask Flex & Banner Printing*\n\nNamaste! Ji bilkul, hum har tarah ke *Flex Banner, Star Flex, Vinyl aur Glow Sign Board* print karte hain.\n\nExact rate batane ke liye bas yeh details bhej dijiye:\n• *Size (Feet me):* jaise 10x4 ft ya 6x3 ft\n• *Quality & Qty:* Normal Flex, Star Flex ya Vinyl (kitne pcs?)\n• *Design:* Aapke paas design ready hai ya hum banayein?\n\n👉 Aap apna matter ya sample photo yahin bhej sakte hain!";
            }
            return "🖨️ *printingtask Flex & Banner Printing*\n\nWe'd love to print your *Flex / Banner*! We offer *Normal Flex, Star Flex, Vinyl, and Glow Sign Boards*.\n\nPlease share these details for an accurate quote:\n• *Size in feet* (e.g., 10x4 ft or 6x3 ft)\n• *Quantity & Quality* (Normal Flex / Star Flex / Vinyl)\n• *Design:* Do you have print-ready artwork or should our designer create it?\n\n👉 Share your text, logo, or sample image right here!";
        }

        if (preg_match('/(visiting card|business card|poster|flyer|pamphlet|brochure|wedding|shadi|bill book|letterhead|stamp|sticker|document|binding|विजिटिंग|पोस्टर|पम्फलेट|शादी|बिल बुक|डॉक्यूमेंट)/iu', $p)) {
            if ($lang === 'hi') {
                return "🖨️ *printingtask प्रिंटिंग और डिजाइन सेवा*\n\nजी बिल्कुल! हम सभी प्रकार की कमर्शियल प्रिंटिंग और कस्टम डिजाइन करते हैं।\n\nसटीक कोटेशन के लिए कृपया बताएं:\n• *प्रोडक्ट और पेपर/क्वालिटी:* (जैसे Matte/Glossy/Velvet कार्ड, A3/A4 पोस्टर आदि)\n• *साइज और क्वांटिटी:* कितने पीस चाहिए?\n• *डिजाइन:* तैयार फाइल भेजेंगे या नया डिजाइन बनवाना है?\n\n👉 अपनी डिटेल्स यहीं शेयर करें!";
            }
            if ($lang === 'hinglish') {
                return "🖨️ *printingtask Printing & Custom Design*\n\nJi bilkul! Hum best quality me print aur design karte hain.\n\nExact rate ke liye bas yeh details batayein:\n• *Item & Quality/Paper:* jaise Matte/Glossy/Velvet, A3/A4 size\n• *Quantity:* kitne pieces chahiye?\n• *Design:* Ready file hai ya hum design banayein?\n\n👉 Apna matter ya photo yahin share kar dijiye!";
            }
            return "🖨️ *printingtask Printing & Custom Design*\n\nWe'd be happy to help with this print job!\n\nPlease share a few details so our Sales team can quote right away:\n• *Exact Item, Size & Finish/Paper* (e.g., Matte/Glossy 300gsm, A3, etc.)\n• *Quantity* & *Target Due Date*\n• *Artwork:* Print-ready file or custom design needed?\n\n👉 Send your text, logo, or reference right here!";
        }
    }

    // 3. Edit / Change request on an active order (evaluated BEFORE status check so phrases like 'mistake in my order' match here!)
    if ($isActiveOrder && preg_match('/\b(change|changes|edit|modify|correction|mistake|wrong|issue|problem|damage|defect|badalna|add more|increase|reduce|update specs|update qty|galat|galti|sahi nahi|fix|spelling)\b/iu', $p)) {
        $itemLabel = wfFormatOrderItemLabel($latestOrder);
        $code = $latestOrder['order_code'];
        if ($lang === 'hi') {
            return "✏️ *बिल्कुल!* हमें आपका बदलाव का अनुरोध मिल गया है (ऑर्डर *{$code}* — *{$itemLabel}*)।\n\nकृपया सही-सही बदलाव लिखकर भेजें (जैसे नया साइज, क्वांटिटी, टेक्स्ट या फोटो), हमारी टीम तुरंत आपका ऑर्डर अपडेट कर देगी!";
        }
        if ($lang === 'hinglish') {
            return "✏️ *Bilkul!* Aapke order *{$code}* (*{$itemLabel}*) me changes note karne ke liye hum ready hain.\n\nKripya exact details bhej dijiye (kya size, quantity, text ya design change karna hai) — hamari team turant order update kar degi!";
        }
        return "✏️ *Got it!* We can help update your ongoing order *{$code}* (*{$itemLabel}*).\n\nPlease reply with the exact changes needed (updated quantity, size, text, colors, or billing details), and our team will update it right away!";
    }

    // 3B. Post-completion correction request (1-hour correction window vs locked)
    if ($hasOrder && $stage === 'completed' && preg_match('/\b(change|changes|edit|modify|correction|mistake|wrong|issue|problem|damage|defect|galat|galti|sahi nahi|badalna|fix|spelling)\b/iu', $p)) {
        $custName = trim((string)($latestOrder['customer_name'] ?? 'Customer')) ?: 'Customer';
        $itemLabel = wfFormatOrderItemLabel($latestOrder);
        $code = $latestOrder['order_code'];
        $win = wfGetPostCompletionWindow($latestOrder);
        if ($win['within_1h']) {
            $rem = $win['remaining_minutes'];
            if ($lang === 'hi') {
                return "✏️ *{$custName}* जी, आपका अनुरोध हमारे *1-घंटे के पोस्ट-कम्प्लीशन करेक्शन विंडो* (~{$rem} मिनट शेष) में प्राप्त हुआ है (*{$code}* — *{$itemLabel}*)।\n\nकृपया सही जानकारी या फोटो यहीं भेजें — हमारे *Sales Executive* तुरंत इस सुधार की जांच कर आपसे संपर्क करेंगे!";
            }
            if ($lang === 'hinglish') {
                return "✏️ *{$custName}* ji, aapki correction request hamare *1-hour correction window* (~{$rem} min left) ke andar mili hai (*{$code}* — *{$itemLabel}*).\n\nKripya exact correction details ya photo yahin bhejein — hamare *Sales Executive* turant is par action lenge!";
            }
            return "✏️ *Got it, {$custName}!* Your correction request for *{$itemLabel}* (*{$code}*) falls within our *1-hour post-completion window* (~{$rem} min remaining).\n\nPlease share the exact correction details or photo here and our *Sales Executive* will review and assist immediately!";
        }
        if ($lang === 'hi') {
            return "ℹ️ *{$custName}* जी, ऑर्डर *{$code}* (*{$itemLabel}*) 1 घंटे पहले कम्प्लीट हो चुका है और अब लॉक हो गया है (उसमें सीधे एडिट नहीं किया जा सकता)।\n\nअगर आपको *नया या अपडेटेड प्रिंट* बनवाना है, तो कृपया बताएं — हमारे Sales Executive तुरंत आपके लिए नया ऑर्डर बना देंगे!";
        }
        if ($lang === 'hinglish') {
            return "ℹ️ *{$custName}* ji, order *{$code}* (*{$itemLabel}*) ko 1 ghante se zyada ho gaya hai, isliye yeh completed order lock ho chuka hai aur edit nahi ho sakta.\n\nAgar aapko updated ya *naya print order* chahiye, toh details batayein — hamare Sales Executive turant naya order create kar denge!";
        }
        return "ℹ️ *Hi {$custName},* completed order *{$code}* (*{$itemLabel}*) has passed our *1-hour correction window* and is now locked.\n\nIf you need an updated print or a *new printing order*, just share your specs and our *Sales Executive* will create a fresh order for you right away!";
    }

    // 4. Explicit Order Status / Tracking / Bill / Delivery Inquiry
    if ($isAskingStatus || ($hasOrder && preg_match('/\b(order update|order progress|order track)\b/i', $p))) {
        if ($hasOrder) {
            return wfBuildOrderStatusSummary($latestOrder, $lang);
        }
        if ($lang === 'hi') {
            return "📦 अभी तक आपका कोई कन्फर्म ऑर्डर हमारे सिस्टम में नहीं बना है।\n\nकृपया बताएं आपको क्या प्रिंट करवाना है (साइज और क्वांटिटी के साथ) ताकि हमारी सेल्स टीम आपका ऑर्डर शुरू कर सके!";
        }
        if ($lang === 'hinglish') {
            return "📦 Abhi aapka koi confirmed order system me create nahi hua hai.\n\nKripya apna printing ka kaam, size aur quantity batayein taaki hamari Sales team aapka order start kar sake!";
        }
        return "📦 You don't have a confirmed printing order in our system yet.\n\nPlease share what you'd like to print (item, size, quantity, and deadline) so our Sales Executive can create your order!";
    }

    // 5. Human agent escalation
    if (preg_match('/(human|agent|person|representative|specialist|talk to someone|call me|baat karni|baat karo|बात)/iu', $p)) {
        if ($lang === 'hi' || $lang === 'hinglish') {
            return "👤 *printingtask सपोर्ट टीम से जुड़ रहे हैं*\n\nहमने आपका मैसेज हमारी टीम को भेज दिया है। हमारे एजेंट/डिजाइनर जल्द ही आपसे यहीं बात करेंगे!\n\nआप तब तक अपनी डिटेल्स या फाइल यहाँ भेज सकते हैं।";
        }
        return "👤 *Connecting to printingtask Support Team*\n\nI've flagged this conversation for our team. A human specialist is reviewing your message and will respond here shortly.\n\nFeel free to share any files or order details in the meantime!";
    }

    // 6. Appointment / Booking
    if (preg_match('/(book|appointment|schedule|reserve|slot|meeting)/i', $p)) {
        return "📅 *printingtask Booking Request*\n\nThank you for contacting printingtask! Please reply with your preferred date & time and let us know whether you need a design consultation, print pickup, or custom bulk order discussion.";
    }

    // 7. Pricing / Rates
    if (preg_match('/(price|cost|rate|quote|how much|charges|estimate|kitna|paisa|रेट्स|रेट|कितना)/iu', $p)) {
        if ($lang === 'hi' || $lang === 'hinglish') {
            return "💰 *printingtask प्रिंटिंग रेट गाइड*\n\nहमारे शुरुआती रेट्स:\n• *B/W प्रिंटिंग:* ₹2 / पेज\n• *कलर प्रिंटिंग:* ₹10 / पेज\n• *स्पाइरल बाइंडिंग:* ₹35 से शुरू\n• *फ्लेक्स बैनर, विजिटिंग कार्ड्स, पोस्टर, शादी कार्ड, बिल बुक:* साइज और क्वांटिटी के हिसाब से बेस्ट रेट\n\n👉 आपको क्या प्रिंट करवाना है, साइज और क्वांटिटी क्या रहेगी? बताइए, हम तुरंत कोटेशन भेजते हैं!";
        }
        return "💰 *printingtask Pricing Guide*\n\nHere is our standard rate breakdown:\n• *B/W Printing:* ₹2 / page\n• *Color Printing:* ₹10 / page\n• *Spiral Binding:* Starting at ₹35\n• *Flex Banners, Visiting Cards, Posters & Wedding Cards:* Custom sizing & bulk rates available\n\n👉 Tell us what you'd like to print (size & quantity) for an exact quote!";
    }

    // 8. Greeting (Hi / Hello / Namaste)
    if (preg_match('/^(hi|hii+|hello|hey|namaste|namaskar|good morning|good afternoon|good evening|नमस्ते|हेलो)[\s!.,?]*$/iu', $p) || preg_match('/\b(hi|hello|hey|namaste|good morning|good evening|नमस्ते|हेलो)\b/iu', $p)) {
        return wfBuildContextualGreeting($latestOrder, $lang);
    }

    // 9. Context-aware General Fallback
    if ($hasOrder && $stage === 'completed') {
        $custName = trim((string)($latestOrder['customer_name'] ?? 'Customer')) ?: 'Customer';
        $itemLabel = wfFormatOrderItemLabel($latestOrder);
        list($repeatItem, $crossSell) = wfSuggestComplementaryServices($latestOrder, $lang);
        $win = wfGetPostCompletionWindow($latestOrder);
        if ($win['within_1h']) {
            $rem = $win['remaining_minutes'];
            if ($lang === 'hi' || $lang === 'hinglish') {
                return "🙏 धन्यवाद *{$custName}* जी! आपका *{$itemLabel}* अभी हाल ही में कम्प्लीट हुआ है।\n\nकृपया बताएं:\n• ✏️ क्या उस ऑर्डर में कोई *सुधार (Correction)* चाहिए (~{$rem} min शेष, 1-hour window)?\n• 🆕 या कोई *नया प्रिंटिंग ऑर्डर* (जैसे *{$crossSell}*) शुरू करना है?";
            }
            return "Thank you for messaging *printingtask*, *{$custName}*! 📄\n\nPlease let us know if this is:\n• ✏️ A *correction* for your just-completed *{$itemLabel}* (within our *1-hour window* — ~{$rem} min left), OR\n• 🆕 A *new printing order* (such as *{$crossSell}* or a repeat *{$repeatItem}*).";
        }
        if ($lang === 'hi' || $lang === 'hinglish') {
            return "🙏 धन्यवाद *{$custName}* जी! हमें आपका मैसेज मिल गया है और हमारे Sales Executive देख रहे हैं।\n\nबताइए आज आप कौन-सा *नया प्रिंटिंग ऑर्डर* बनवाना चाहते हैं (जैसे *{$crossSell}* या *{$repeatItem}* का नया ऑर्डर)? साइज और क्वांटिटी यहीं भेजें!";
        }
        return "Thank you for messaging *printingtask*, *{$custName}*! 📄\n\nOur Sales Executive has received your message. Let us know what *new printing order* you'd like to place today (for example *{$crossSell}*, or a repeat *{$repeatItem}*) along with size and quantity!";
    }

    if ($isActiveOrder) {
        $code = $latestOrder['order_code'];
        $itemLabel = wfFormatOrderItemLabel($latestOrder);
        if ($lang === 'hi' || $lang === 'hinglish') {
            return "🙏 धन्यवाद! हमें आपका मैसेज मिल गया है। यह आपकी मौजूदा ऑर्डर *{$code}* (*{$itemLabel}*) के रिकॉर्ड में जुड़ गया है।\n\nअगर आप इस ऑर्डर में कोई बदलाव करवाना चाहते हैं या कोई नया प्रिंट (फ्लेक्स/पोस्टर/कार्ड) चाहते हैं तो कृपया डिटेल्स बताएं — हमारी टीम तुरंत रिप्लाई करेगी!";
        }
        return "Thank you for contacting *printingtask*! 📄\n\nWe've received your message alongside your active order *{$code}* (*{$itemLabel}*). If this is an update/change for your order or a new printing request, just share the details and our team will assist right away!";
    }

    if ($lang === 'hi' || $lang === 'hinglish') {
        return "🙏 *printingtask* में संपर्क करने के लिए धन्यवाद!\n\nहमें आपका मैसेज मिल गया है। कृपया बताएं आपको क्या प्रिंट करवाना है (जैसे *फ्लेक्स बैनर, विजिटिंग कार्ड, पोस्टर, शादी कार्ड, बिल बुक*) और साइज/क्वांटिटी क्या रहेगी — हमारी टीम तुरंत रिप्लाई करेगी!";
    }

    return "Thank you for contacting *printingtask*! 📄\n\nWe have received your message. Please let us know what you'd like to print (Flex Banners, Visiting Cards, Posters, Bill Books, or Documents) along with size & quantity, and our team will help right away!";
}

function wfUpdateOrder($db, $orderId, array $data, array $actorUser, array $env) {
    $order = getOrderById($db, $orderId);
    if (!$order) return [false, 'Order not found.', null];

    if (!canUserAccessOrder($actorUser, $order)) {
        return [false, 'You do not have permission to edit this order.', null];
    }

    if (($order['stage'] ?? '') === 'completed') {
        return [false, 'Completed orders are locked and cannot be edited. Please create a new printing order instead.', null];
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
