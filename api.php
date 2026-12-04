<?php
// ====================================================================
// printingtask • WhatsApp Business CRM API Backend (PHP Engine)
// Handles Dashboard APIs, Real-time Chat, Bulk Broadcasts, AI Bot, Settings
// ====================================================================

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate');

$storageDir = __DIR__ . '/storage';
if (!is_dir($storageDir)) @mkdir($storageDir, 0755, true);
if (!file_exists($storageDir . '/.htaccess')) {
    @file_put_contents($storageDir . '/.htaccess', "Order allow,deny\nDeny from all\n");
}
$dbPath = $storageDir . '/whatsapp_crm.db';
if (!file_exists($dbPath) && file_exists(__DIR__ . '/whatsapp_messages.db')) {
    @copy(__DIR__ . '/whatsapp_messages.db', $dbPath);
}
$envPath = __DIR__ . '/.env';

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/workflow.php';

// 2. Helper to read JSON request input safely
function getJsonInput() {
    $raw = file_get_contents('php://input');
    if ($raw !== false) {
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', trim($raw));
    }
    $data = !empty($raw) ? json_decode($raw, true) : null;
    if (!is_array($data) || empty($data)) {
        $data = !empty($_POST) ? $_POST : $_REQUEST;
    }
    return is_array($data) ? $data : [];
}

$env = loadAppEnv($envPath);

// 3. AI Reply Generation (Groq Cloud API + Live Order Context + Multilingual Fallback)
function generateAiReply($userPrompt, $apiKey, $model = 'llama-3.3-70b-versatile', $latestOrder = null, $orderContextText = '') {
    $t0 = microtime(true);
    $ctxBlock = trim((string)$orderContextText);
    if ($ctxBlock === '' && is_array($latestOrder) && !empty($latestOrder['order_code'])) {
        $ctxBlock = wfBuildAiOrderContext(null, '', $latestOrder);
    }

    if (!empty($apiKey)) {
        $ch = curl_init("https://api.groq.com/openai/v1/chat/completions");
        $systemPrompt = wfBuildAiSystemPrompt($ctxBlock, 'support');

        $payload = json_encode([
            "model" => $model ?: 'llama-3.3-70b-versatile',
            "messages" => [
                ["role" => "system", "content" => $systemPrompt],
                ["role" => "user", "content" => $userPrompt]
            ],
            "max_tokens" => 450,
            "temperature" => 0.5
        ]);

        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            "Authorization: Bearer {$apiKey}",
            "Content-Type: application/json"
        ]);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 8);
        $res = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($code === 200) {
            $data = json_decode($res, true);
            $reply = $data['choices'][0]['message']['content'] ?? '';
            if (!empty($reply)) {
                $latency = round((microtime(true) - $t0) * 1000, 1);
                return [$reply, "Groq (" . ($model ?: 'llama-3.3-70b') . ")", $latency];
            }
        }
    }

    $reply = wfBuildRuleBasedAiReply($userPrompt, $latestOrder);
    $latency = round((microtime(true) - $t0) * 1000, 1);
    return [$reply, "Smart Rule Engine", $latency];
}

// 4. Send Message via Meta WhatsApp Cloud API
function sendMetaWhatsAppMessage($recipient, $text, $token, $phoneId) {
    if (empty($token) || empty($phoneId)) return [false, "Missing Token or Phone ID"];

    $cleanTo = preg_replace('/[^0-9]/', '', $recipient);
    if (strlen($cleanTo) === 10) $cleanTo = '91' . $cleanTo;
    $url = "https://graph.facebook.com/v21.0/{$phoneId}/messages";
    $payload = json_encode([
        "messaging_product" => "whatsapp",
        "recipient_type" => "individual",
        "to" => $cleanTo,
        "type" => "text",
        "text" => ["preview_url" => false, "body" => $text]
    ]);

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: Bearer {$token}",
        "Content-Type: application/json"
    ]);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 12);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return [($httpCode >= 200 && $httpCode < 300), $response];
}

// 4B. Send Official Meta Approved Template Message (Required for Upfront / Outside 24h Window)
function sendMetaWhatsAppTemplate($recipient, $templateName, $languageCode, $bodyParams, $token, $phoneId) {
    if (empty($token) || empty($phoneId) || empty($templateName)) {
        return [false, "Missing Token, Phone ID, or Template Name"];
    }

    $cleanTo = preg_replace('/[^0-9]/', '', $recipient);
    if (strlen($cleanTo) === 10) $cleanTo = '91' . $cleanTo;
    $url = "https://graph.facebook.com/v21.0/{$phoneId}/messages";
    $templateObj = [
        "name" => $templateName,
        "language" => ["code" => $languageCode ?: "en_US"]
    ];
    if (!empty($bodyParams) && is_array($bodyParams)) {
        $params = [];
        foreach ($bodyParams as $val) {
            $params[] = ["type" => "text", "text" => (string)$val];
        }
        $templateObj["components"] = [[
            "type" => "body",
            "parameters" => $params
        ]];
    }

    $payload = json_encode([
        "messaging_product" => "whatsapp",
        "recipient_type" => "individual",
        "to" => $cleanTo,
        "type" => "template",
        "template" => $templateObj
    ]);

    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Authorization: Bearer {$token}",
        "Content-Type: application/json"
    ]);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 12);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return [($httpCode >= 200 && $httpCode < 300), $response];
}

function getMetaSupportedDocMime($ext) {
    $map = [
        'pdf' => 'application/pdf',
        'txt' => 'text/plain',
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls' => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'ppt' => 'application/vnd.ms-powerpoint',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    ];
    $k = strtolower(trim((string)$ext));
    return $map[$k] ?? null;
}

function wrapImageAsLosslessPdf($srcImagePath, $destPdfPath, $ext = '') {
    if (empty($srcImagePath) || !file_exists($srcImagePath)) {
        return [false, 'Source image not found.'];
    }
    $info = @getimagesize($srcImagePath);
    if (!$info || empty($info[0]) || empty($info[1])) {
        return [false, 'Invalid or unreadable image file.'];
    }

    $extLower = strtolower(trim((string)$ext ?: pathinfo($srcImagePath, PATHINFO_EXTENSION)));
    $imgType = (int)($info[2] ?? 0);
    $isJpeg = ($imgType === IMAGETYPE_JPEG || in_array($extLower, ['jpg', 'jpeg'], true));
    $jpegSourcePath = $srcImagePath;
    $tempJpeg = '';
    $pdfRotate = 0;

    if ($isJpeg) {
        if (function_exists('exif_read_data')) {
            $exif = @exif_read_data($srcImagePath);
            $orient = is_array($exif) ? (int)($exif['Orientation'] ?? 1) : 1;
            if ($orient === 3) $pdfRotate = 180;
            elseif ($orient === 6) $pdfRotate = 90;
            elseif ($orient === 8) $pdfRotate = 270;
        }
    } else {
        if (!function_exists('imagecreatetruecolor') || !function_exists('imagejpeg')) {
            return [false, 'Server GD extension unavailable for non-JPEG HD PDF wrapping.'];
        }
        $im = null;
        if (($imgType === IMAGETYPE_PNG || $extLower === 'png') && function_exists('imagecreatefrompng')) {
            $im = @imagecreatefrompng($srcImagePath);
        } elseif (($imgType === IMAGETYPE_WEBP || $extLower === 'webp') && function_exists('imagecreatefromwebp')) {
            $im = @imagecreatefromwebp($srcImagePath);
        } elseif (($imgType === IMAGETYPE_GIF || $extLower === 'gif') && function_exists('imagecreatefromgif')) {
            $im = @imagecreatefromgif($srcImagePath);
        } elseif (function_exists('imagecreatefromstring')) {
            $rawImg = @file_get_contents($srcImagePath);
            if ($rawImg !== false) $im = @imagecreatefromstring($rawImg);
        }
        if (!$im) {
            return [false, 'Could not decode image for HD PDF wrapping.'];
        }
        $w = imagesx($im);
        $h = imagesy($im);
        $canvas = imagecreatetruecolor($w, $h);
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefill($canvas, 0, 0, $white);
        imagecopy($canvas, $im, 0, 0, 0, 0, $w, $h);
        imagedestroy($im);

        $tempJpeg = $destPdfPath . '.tmp.jpg';
        if (!@imagejpeg($canvas, $tempJpeg, 95)) {
            imagedestroy($canvas);
            return [false, 'Failed to encode temporary high-res image stream.'];
        }
        imagedestroy($canvas);
        $jpegSourcePath = $tempJpeg;
        $info = @getimagesize($jpegSourcePath) ?: $info;
    }

    $imgW = (int)$info[0];
    $imgH = (int)$info[1];
    $channels = (int)($info['channels'] ?? 3);
    $bpc = (int)($info['bits'] ?? 8);
    if ($bpc <= 0) $bpc = 8;

    $colorSpace = '/DeviceRGB';
    $decodeStr = '';
    if ($channels === 1) {
        $colorSpace = '/DeviceGray';
    } elseif ($channels === 4) {
        $colorSpace = '/DeviceCMYK';
        $decodeStr = ' /Decode [1 0 1 0 1 0 1 0]';
    }

    $jpegLen = @filesize($jpegSourcePath);
    if (!$jpegLen || $jpegLen <= 0) {
        if ($tempJpeg && file_exists($tempJpeg)) @unlink($tempJpeg);
        return [false, 'Image stream size is invalid.'];
    }

    // Scale page geometry to <= 1440 pt max side while embedding 100% full-res pixel XObject
    $maxPt = 1440.0;
    $scale = min(1.0, $maxPt / max($imgW, $imgH));
    $wStr = sprintf('%.2F', max(1.0, $imgW * $scale));
    $hStr = sprintf('%.2F', max(1.0, $imgH * $scale));
    $rotStr = $pdfRotate > 0 ? " /Rotate {$pdfRotate}" : '';
    $contentStream = "q\n{$wStr} 0 0 {$hStr} 0 0 cm\n/Im0 Do\nQ\n";
    $streamLen = strlen($contentStream);

    $fp = @fopen($destPdfPath, 'wb');
    if (!$fp) {
        if ($tempJpeg && file_exists($tempJpeg)) @unlink($tempJpeg);
        return [false, 'Cannot write HD PDF output file.'];
    }

    $written = 0;
    $offsets = [];
    $written += fwrite($fp, "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n");

    $offsets[1] = $written;
    $written += fwrite($fp, "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n");

    $offsets[2] = $written;
    $written += fwrite($fp, "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n");

    $offsets[3] = $written;
    $written += fwrite($fp, "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 {$wStr} {$hStr}]{$rotStr} /Resources << /XObject << /Im0 4 0 R >> >> /Contents 5 0 R >>\nendobj\n");

    $offsets[4] = $written;
    $written += fwrite($fp, "4 0 obj\n<< /Type /XObject /Subtype /Image /Width {$imgW} /Height {$imgH} /ColorSpace {$colorSpace}{$decodeStr} /BitsPerComponent {$bpc} /Filter /DCTDecode /Length {$jpegLen} >>\nstream\n");
    $inFp = @fopen($jpegSourcePath, 'rb');
    if (!$inFp) {
        fclose($fp);
        @unlink($destPdfPath);
        if ($tempJpeg && file_exists($tempJpeg)) @unlink($tempJpeg);
        return [false, 'Cannot read JPEG stream for HD PDF.'];
    }
    while (!feof($inFp)) {
        $chunk = fread($inFp, 65536);
        if ($chunk === false) break;
        if ($chunk !== '') $written += fwrite($fp, $chunk);
    }
    fclose($inFp);
    $written += fwrite($fp, "\nendstream\nendobj\n");

    $offsets[5] = $written;
    $written += fwrite($fp, "5 0 obj\n<< /Length {$streamLen} >>\nstream\n{$contentStream}endstream\nendobj\n");

    $xrefPos = $written;
    fwrite($fp, "xref\n0 6\n0000000000 65535 f \n");
    for ($i = 1; $i <= 5; $i++) {
        fwrite($fp, sprintf("%010d 00000 n \n", $offsets[$i]));
    }
    fwrite($fp, "trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n{$xrefPos}\n%%EOF\n");
    fclose($fp);

    if ($tempJpeg && file_exists($tempJpeg)) @unlink($tempJpeg);
    return [true, $destPdfPath];
}

// 4C. Upload & Send Actual Document / Image File via Meta WhatsApp Cloud API
function sendMetaWhatsAppMedia($recipient, $filePath, $filename, $mediaType, $caption, $mimeType, $token, $phoneId) {
    if (empty($token) || empty($phoneId) || empty($filePath) || !file_exists($filePath)) {
        return [false, "Missing Token, Phone ID, or uploaded file"];
    }
    @set_time_limit(300);

    $uploadMime = trim((string)$mimeType) ?: 'application/octet-stream';
    if ($mediaType === 'document' && strtolower(pathinfo($filename, PATHINFO_EXTENSION)) === 'pdf') {
        $uploadMime = 'application/pdf';
    }

    // 1. Upload binary file to Meta /{phone_id}/media
    $uploadUrl = "https://graph.facebook.com/v21.0/{$phoneId}/media";
    $cfile = new CURLFile($filePath, $uploadMime, $filename);
    $ch = curl_init($uploadUrl);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Bearer {$token}"]);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, [
        "messaging_product" => "whatsapp",
        "type" => $uploadMime,
        "file" => $cfile
    ]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 240);
    $upRes = curl_exec($ch);
    $upCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $upErr = curl_error($ch);
    curl_close($ch);

    $upDecoded = json_decode($upRes, true);
    $mediaId = $upDecoded['id'] ?? '';
    if ($upCode < 200 || $upCode >= 300 || empty($mediaId)) {
        return [false, "Media upload failed ({$upCode}): " . ($upRes ?: $upErr)];
    }

    // 2. Send the uploaded Media ID as document, image, audio, or video
    $cleanTo = preg_replace('/[^0-9]/', '', $recipient);
    if (strlen($cleanTo) === 10) $cleanTo = '91' . $cleanTo;
    $msgUrl = "https://graph.facebook.com/v21.0/{$phoneId}/messages";
    $typeKey = in_array($mediaType, ['image', 'document', 'audio', 'video']) ? $mediaType : 'document';

    $mediaPayload = ["id" => $mediaId];
    if ($typeKey === 'document') {
        $mediaPayload["filename"] = $filename ?: "document.pdf";
    }
    if (!empty($caption) && in_array($typeKey, ['image', 'document', 'video'])) {
        $mediaPayload["caption"] = $caption;
    }

    $payload = json_encode([
        "messaging_product" => "whatsapp",
        "recipient_type" => "individual",
        "to" => $cleanTo,
        "type" => $typeKey,
        $typeKey => $mediaPayload
    ]);

    $ch2 = curl_init($msgUrl);
    curl_setopt($ch2, CURLOPT_HTTPHEADER, [
        "Authorization: Bearer {$token}",
        "Content-Type: application/json"
    ]);
    curl_setopt($ch2, CURLOPT_POST, 1);
    curl_setopt($ch2, CURLOPT_POSTFIELDS, $payload);
    curl_setopt($ch2, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch2, CURLOPT_TIMEOUT, 30);
    $msgRes = curl_exec($ch2);
    $msgCode = curl_getinfo($ch2, CURLINFO_HTTP_CODE);
    $msgErr = curl_error($ch2);
    curl_close($ch2);

    return [($msgCode >= 200 && $msgCode < 300), $msgRes ?: $msgErr];
}

$db = getAppDb($env, $dbPath);
$uri = $_SERVER['REQUEST_URI'] ?? '';
$routePath = rtrim(parse_url($uri, PHP_URL_PATH) ?: '', '/');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// ====================================================================
// AUTHENTICATION ROUTES (Public Login / Session Check / Logout)
// ====================================================================
if ($routePath === '/api/dashboard/auth/login' && $method === 'POST') {
    if (!$db) {
        http_response_code(500);
        echo json_encode(["success" => false, "error" => "Database unavailable: " . ($GLOBALS['DB_LAST_ERROR'] ?? '')]);
        exit;
    }
    $body = getJsonInput();
    $email = strtolower(trim($body['email'] ?? ''));
    $password = (string)($body['password'] ?? '');

    if ($email === '' || $password === '') {
        http_response_code(400);
        echo json_encode(["success" => false, "error" => "Email and password are required."]);
        exit;
    }

    $stmt = $db->prepare("SELECT * FROM users WHERE LOWER(email) = ? LIMIT 1");
    $stmt->execute([$email]);
    $userRow = $stmt->fetch();

    if (!$userRow || !verifyAndUpgradePassword($db, $userRow, $password)) {
        http_response_code(401);
        echo json_encode(["success" => false, "error" => "Invalid email or password."]);
        exit;
    }
    if (empty($userRow['is_active'])) {
        http_response_code(403);
        echo json_encode(["success" => false, "error" => "Account disabled. Contact Superadmin."]);
        exit;
    }

    $token = bin2hex(random_bytes(32));
    $expTs = time() + (7 * 86400);
    $expSql = gmdate('Y-m-d H:i:s', $expTs);
    $nowSql = dbUtcNow();

    @$db->prepare("DELETE FROM user_sessions WHERE expires_at < ?")->execute([$nowSql]);
    $sStmt = $db->prepare("INSERT INTO user_sessions (user_id, token, expires_at) VALUES (?, ?, ?)");
    $sStmt->execute([(int)$userRow['id'], $token, $expSql]);
    $db->prepare("UPDATE users SET last_login_at = ? WHERE id = ?")->execute([$nowSql, (int)$userRow['id']]);

    setAuthCookie($token, $expTs);

    unset($userRow['password_hash']);
    $userRow['id'] = (int)$userRow['id'];
    $userRow['is_available'] = (bool)$userRow['is_available'];
    $userRow['is_active'] = (bool)$userRow['is_active'];
    $userRow['max_concurrent_orders'] = (int)$userRow['max_concurrent_orders'];

    echo json_encode([
        "success" => true,
        "token" => $token,
        "user" => $userRow,
        "db_driver" => $GLOBALS['ACTIVE_DB_DRIVER']
    ]);
    exit;
}

if ($routePath === '/api/dashboard/auth/me') {
    $user = getAuthenticatedUser($db);
    if (!$user) {
        echo json_encode([
            "authenticated" => false,
            "user" => null,
            "db_driver" => $GLOBALS['ACTIVE_DB_DRIVER'],
            "db_error" => $GLOBALS['DB_LAST_ERROR'] ?? ''
        ]);
        exit;
    }
    $withLoad = getUsersWithWorkload($db, $user['role']);
    foreach ($withLoad as $wl) {
        if ((int)$wl['id'] === (int)$user['id']) {
            $user = $wl;
            break;
        }
    }
    echo json_encode([
        "authenticated" => true,
        "user" => $user,
        "db_driver" => $GLOBALS['ACTIVE_DB_DRIVER'],
        "db_error" => $GLOBALS['DB_LAST_ERROR'] ?? ''
    ]);
    exit;
}

if ($routePath === '/api/dashboard/auth/logout') {
    $tok = extractRequestAuthToken();
    if ($db && $tok !== '') {
        @$db->prepare("DELETE FROM user_sessions WHERE token = ?")->execute([$tok]);
    }
    setAuthCookie('', time() - 3600);
    echo json_encode(["success" => true]);
    exit;
}

// Require authenticated user for all routes below
$currentUser = getAuthenticatedUser($db);
if (!$currentUser) {
    http_response_code(401);
    echo json_encode(["error" => "Authentication required", "auth_required" => true]);
    exit;
}

if ($routePath === '/api/dashboard/auth/availability' && $method === 'POST') {
    $body = getJsonInput();
    $newAvail = isset($body['is_available']) ? ((bool)$body['is_available'] ? 1 : 0) : ($currentUser['is_available'] ? 0 : 1);
    $db->prepare("UPDATE users SET is_available = ?, updated_at = ? WHERE id = ?")->execute([$newAvail, dbUtcNow(), (int)$currentUser['id']]);
    $autoAssigned = [];
    if ($newAvail === 1 && $currentUser['role'] === 'designer') {
        $autoAssigned = wfTryAutoAssignWaitingDesignOrders($db, $env);
    }
    echo json_encode([
        "success" => true,
        "is_available" => (bool)$newAvail,
        "auto_assigned" => $autoAssigned
    ]);
    exit;
}

// Route 1: Stats Overview
if ($routePath === '/api/dashboard/stats') {
    if (!$db) {
        echo json_encode(["total_messages" => 0, "inbound_messages" => 0, "outbound_messages" => 0, "active_chats" => 0, "active_24h_windows" => 0]);
        exit;
    }

    $total = (int)$db->query("SELECT COUNT(*) FROM messages")->fetchColumn();
    $inbound = (int)$db->query("SELECT COUNT(*) FROM messages WHERE direction = 'inbound'")->fetchColumn();
    $outbound = (int)$db->query("SELECT COUNT(*) FROM messages WHERE direction = 'outbound'")->fetchColumn();
    $activeChats = (int)$db->query("SELECT COUNT(DISTINCT phone_number) FROM messages")->fetchColumn();
    $totalBookings = (int)$db->query("SELECT COUNT(*) FROM bookings")->fetchColumn();

    $nowTs = time();
    $activeWindows = (int)$db->query("SELECT COUNT(DISTINCT REPLACE(phone_number, '+', '')) FROM meta_conversations WHERE expiration_timestamp > {$nowTs}")->fetchColumn();

    $orderCounts = [
        'pending_approval' => 0,
        'waiting_designer' => 0,
        'designing' => 0,
        'design_approval_sent' => 0,
        'production' => 0,
        'accounts' => 0,
        'dispatch' => 0,
        'completed' => 0,
        'rejected' => 0
    ];
    try {
        $oRows = $db->query("SELECT stage, COUNT(*) AS cnt FROM orders GROUP BY stage")->fetchAll();
        foreach ($oRows as $or) {
            if (isset($orderCounts[$or['stage']])) {
                $orderCounts[$or['stage']] = (int)$or['cnt'];
            }
        }
    } catch (Exception $e) {}

    echo json_encode([
        "total_messages" => $total,
        "inbound_messages" => $inbound,
        "outbound_messages" => $outbound,
        "active_chats" => $activeChats,
        "total_contacts" => $activeChats,
        "total_bookings" => $totalBookings,
        "active_24h_windows" => $activeWindows,
        "groq_active" => !empty($env['GROQ_API_KEY']),
        "groq_configured" => !empty($env['GROQ_API_KEY']),
        "groq_model" => $env['GROQ_MODEL'] ?? 'llama-3.3-70b-versatile',
        "meta_active" => !empty($env['WHATSAPP_TOKEN']) && !empty($env['WHATSAPP_PHONE_NUMBER_ID']),
        "active_db_driver" => $GLOBALS['ACTIVE_DB_DRIVER'],
        "role" => $currentUser['role'],
        "order_counts" => $orderCounts
    ]);
    exit;
}

// Route 2: Conversations List (Strictly Filtered by Role & Current Order Stage)
if ($routePath === '/api/dashboard/conversations') {
    if (!$db) {
        echo json_encode(["conversations" => []]);
        exit;
    }

    $sql = "
        SELECT 
            m.phone_number,
            COALESCE(
                (SELECT l.business_name FROM leads l WHERE (l.phone_number = m.phone_number OR REPLACE(l.phone_number, '+', '') = REPLACE(m.phone_number, '+', '')) AND l.business_name != '' LIMIT 1),
                (SELECT l.customer_name FROM leads l WHERE (l.phone_number = m.phone_number OR REPLACE(l.phone_number, '+', '') = REPLACE(m.phone_number, '+', '')) AND l.customer_name NOT IN ('Lead', '', 'User', 'Customer') LIMIT 1),
                (SELECT m_in.sender_name FROM messages m_in WHERE (m_in.phone_number = m.phone_number OR REPLACE(m_in.phone_number, '+', '') = REPLACE(m.phone_number, '+', '')) AND m_in.direction = 'inbound' AND m_in.sender_name NOT IN ('User', 'Customer', 'Campaign Outreach', 'Support Agent', 'Support Broadcast', 'Support Agent (AI)', 'printingtask Support') ORDER BY m_in.id DESC LIMIT 1),
                (SELECT b.customer_name FROM bookings b WHERE (b.phone_number = m.phone_number OR REPLACE(b.phone_number, '+', '') = REPLACE(m.phone_number, '+', '')) AND b.customer_name NOT IN ('Customer', '') ORDER BY b.id DESC LIMIT 1),
                CASE WHEN m.direction = 'inbound' AND m.sender_name NOT IN ('User', 'Customer', 'Campaign Outreach', 'Support Agent', 'Support Broadcast', 'Support Agent (AI)', 'printingtask Support') THEN m.sender_name ELSE NULL END,
                m.phone_number
            ) as sender_name,
            m.message as raw_message,
            m.media_type,
            m.media_filename,
            m.direction as last_direction,
            m.direction as last_message_direction,
            COALESCE(m.channel, 'whatsapp') as last_channel,
            COALESCE(m.channel, 'whatsapp') as channel,
            m.created_at as last_time,
            m.created_at as last_message_time,
            m.status as last_status,
            m.status as last_message_status,
            (SELECT COUNT(*) FROM messages m2 WHERE REPLACE(m2.phone_number, '+', '') = REPLACE(m.phone_number, '+', '')) as total_messages,
            COALESCE(c.bot_enabled, 1) as bot_enabled,
            c.tags as contact_tags,
            mc.expiration_timestamp,
            mc.origin_type,
            mc.pricing_category,
            mc.is_billable
        FROM messages m
        INNER JOIN (
            SELECT MAX(id) as max_id
            FROM messages
            GROUP BY REPLACE(phone_number, '+', '')
        ) latest ON m.id = latest.max_id
        LEFT JOIN contact_settings c ON REPLACE(m.phone_number, '+', '') = REPLACE(c.phone_number, '+', '')
        LEFT JOIN meta_conversations mc ON REPLACE(m.phone_number, '+', '') = REPLACE(mc.phone_number, '+', '')
        ORDER BY m.id DESC
    ";

    $rows = $db->query($sql)->fetchAll();
    $convs = [];
    $nowTs = time();
    $seenPhones = [];
    $invalidNames = ['campaign outreach', 'support agent', 'support broadcast', 'support agent (ai)', 'printingtask support', 'user', 'customer', 'undefined', 'null'];

    foreach ($rows as $r) {
        $normPhone = preg_replace('/[^0-9]/', '', $r['phone_number']);
        if (isset($seenPhones[$normPhone])) continue;
        $seenPhones[$normPhone] = true;

        $activeOrder = getLatestOrderForPhone($db, $r['phone_number']);
        if (!canUserAccessOrder($currentUser, $activeOrder)) {
            continue;
        }

        $expTs = (int)($r['expiration_timestamp'] ?? 0);
        $secondsLeft = max(0, $expTs - $nowTs);
        $isFreeActive = $secondsLeft > 0;

        $sName = trim($r['sender_name'] ?? '');
        if (empty($sName) || in_array(strtolower($sName), $invalidNames)) {
            $sName = $r['phone_number'];
        }

        $lastMsg = trim((string)($r['raw_message'] ?? ''));
        if ($lastMsg === '') {
            if (($r['media_type'] ?? '') === 'image') {
                $lastMsg = '📷 Photo';
            } elseif (($r['media_type'] ?? '') === 'document') {
                $lastMsg = '📄 ' . ($r['media_filename'] ?: 'Document');
            } elseif (($r['media_type'] ?? '') === 'video') {
                $lastMsg = '🎬 Video';
            } elseif (!empty($r['media_type'])) {
                $lastMsg = 'Attachment';
            }
        }

        if ($activeOrder && in_array($activeOrder['stage'] ?? '', ['completed', 'rejected'], true)) {
            $processTag = [
                'stage' => $activeOrder['stage'],
                'stage_label' => 'Ready for New Order',
                'short_label' => 'Sales • New Order',
                'badge_class' => 'bg-slate-100 text-slate-600 border-slate-200',
                'icon' => 'fa-user-tie',
                'order_id' => null,
                'order_code' => null,
                'assigned_to_name' => 'Sales Team',
            ];
        } else {
            $stageMeta = $activeOrder ? ($activeOrder['stage_meta'] ?? getOrderStageMeta($activeOrder['stage'])) : getOrderStageMeta('lead');
            $processTag = [
                'stage' => $stageMeta['key'],
                'stage_label' => $stageMeta['label'],
                'short_label' => $stageMeta['short_label'],
                'badge_class' => $stageMeta['badge_class'],
                'icon' => $stageMeta['icon'],
                'order_id' => $activeOrder ? (int)$activeOrder['id'] : null,
                'order_code' => $activeOrder ? $activeOrder['order_code'] : null,
                'assigned_to_name' => $activeOrder ? ($activeOrder['current_assignee_name'] ?: 'Sales / Admin') : 'Sales Team',
            ];
        }

        $convs[] = [
            "phone_number" => $r['phone_number'],
            "sender_name" => $sName,
            "last_message" => $lastMsg,
            "last_direction" => $r['last_direction'],
            "last_message_direction" => $r['last_message_direction'],
            "last_channel" => $r['last_channel'] ?: 'whatsapp',
            "channel" => $r['channel'] ?: 'whatsapp',
            "last_time" => $r['last_time'],
            "last_message_time" => $r['last_message_time'],
            "last_status" => $r['last_status'] ?: 'received',
            "last_message_status" => $r['last_message_status'] ?: 'received',
            "total_messages" => (int)($r['total_messages'] ?? 1),
            "bot_enabled" => (bool)$r['bot_enabled'],
            "contact_tags" => $r['contact_tags'] ?: '',
            "is_free_window_active" => $isFreeActive,
            "free_window_active" => $isFreeActive,
            "free_window_seconds_left" => $secondsLeft,
            "free_window_remaining_seconds" => $secondsLeft,
            "pricing_category" => $r['pricing_category'] ?: 'service',
            "origin_type" => $r['origin_type'] ?: 'service',
            "is_billable" => (bool)$r['is_billable'],
            "active_order" => $activeOrder,
            "process_tag" => $processTag
        ];
    }

    echo json_encode(["conversations" => $convs]);
    exit;
}

// Route 3: Messages for a Phone (GET) or Delete Messages (DELETE)
if ($routePath === '/api/dashboard/messages') {
    if ($method === 'DELETE') {
        if (($currentUser['role'] ?? '') !== 'superadmin') {
            http_response_code(403);
            echo json_encode(["error" => "Only Superadmin can delete messages."]);
            exit;
        }
        $body = getJsonInput();
        $ids = $body['ids'] ?? [];
        if ($db && is_array($ids) && count($ids) > 0) {
            $inClause = implode(',', array_map('intval', $ids));
            $db->exec("DELETE FROM messages WHERE id IN ({$inClause})");
        }
        echo json_encode(["status" => "success", "deleted_ids" => $ids]);
        exit;
    }

    $phone = trim($_GET['phone'] ?? '');
    if (!$db || empty($phone)) {
        echo json_encode(["messages" => [], "phone" => $phone, "bot_enabled" => true, "active_order" => null, "order_history" => []]);
        exit;
    }

    if (!canUserAccessPhone($db, $currentUser, $phone)) {
        http_response_code(403);
        echo json_encode(["error" => "Access denied: this chat is not currently assigned to your stage.", "stage_restricted" => true]);
        exit;
    }

    $clean = preg_replace('/[^0-9]/', '', $phone);
    $stmt = $db->prepare("SELECT * FROM messages WHERE phone_number = ? OR phone_number = ? OR REPLACE(phone_number, '+', '') = ? ORDER BY id ASC LIMIT 250");
    $stmt->execute([$phone, '+' . $clean, $clean]);
    $msgs = $stmt->fetchAll();

    // Auto-recover media_url via streaming media-proxy for any inbound attachments saved before download support
    foreach ($msgs as &$m) {
        if (empty($m['media_url']) && !empty($m['raw_payload'])) {
            $raw = json_decode($m['raw_payload'], true);
            if (is_array($raw)) {
                $mTypeFound = '';
                $mIdFound = '';
                $mNameFound = '';
                foreach (['document', 'image', 'video', 'audio'] as $tKey) {
                    if (!empty($raw[$tKey]['id'])) {
                        $mTypeFound = $tKey;
                        $mIdFound = $raw[$tKey]['id'];
                        $mNameFound = $raw[$tKey]['filename'] ?? ($tKey . ($tKey === 'document' ? '.pdf' : ($tKey === 'image' ? '.jpg' : ($tKey === 'video' ? '.mp4' : '.ogg'))));
                        break;
                    }
                }
                if ($mIdFound) {
                    if (empty($m['media_type'])) $m['media_type'] = $mTypeFound;
                    if (empty($m['media_filename'])) $m['media_filename'] = $mNameFound;
                    $m['media_url'] = '/api/dashboard/media-proxy?id=' . urlencode($mIdFound) . '&name=' . urlencode($m['media_filename']);
                }
            }
        }
    }
    unset($m);

    $bStmt = $db->prepare("SELECT bot_enabled FROM contact_settings WHERE phone_number = ? OR phone_number = ? OR REPLACE(phone_number, '+', '') = ? LIMIT 1");
    $bStmt->execute([$phone, '+' . $clean, $clean]);
    $botRow = $bStmt->fetch();
    $botEnabled = $botRow ? (bool)$botRow['bot_enabled'] : true;

    $activeOrder = getLatestOrderForPhone($db, $phone);
    $orderHistory = [];
    if ($activeOrder) {
        $hStmt = $db->prepare("SELECT * FROM order_stage_history WHERE order_id = ? ORDER BY id DESC LIMIT 30");
        $hStmt->execute([(int)$activeOrder['id']]);
        $orderHistory = $hStmt->fetchAll();
    }

    echo json_encode([
        "messages" => $msgs,
        "phone" => $phone,
        "bot_enabled" => $botEnabled,
        "active_order" => $activeOrder,
        "order_history" => $orderHistory
    ]);
    exit;
}

// Route 4: Clear All Data (DELETE - Superadmin Only)
if (strpos($uri, '/api/dashboard/clear') !== false) {
    if ($method === 'DELETE' && ($currentUser['role'] ?? '') !== 'superadmin') {
        http_response_code(403);
        echo json_encode(["error" => "Only Superadmin can clear all messages."]);
        exit;
    }
    if ($method === 'DELETE' && $db) {
        $db->exec("DELETE FROM messages");
        $db->exec("DELETE FROM meta_conversations");
        $db->exec("DELETE FROM webhook_logs");
    }
    echo json_encode(["status" => "success", "message" => "All messages and conversations cleared"]);
    exit;
}

// Route 5: Send Manual Reply or Simulate Customer Message (/api/dashboard/send)
if ((strpos($uri, '/api/dashboard/send') !== false || strpos($uri, '/api/dashboard/send-reply') !== false) && strpos($uri, '/api/dashboard/send-media') === false) {
    $body = getJsonInput();

    // Accept phone, recipient, phone_number, or to
    $recipient = trim($body['phone'] ?? ($body['recipient'] ?? ($body['phone_number'] ?? ($body['to'] ?? ''))));
    $msgText = trim($body['message'] ?? ($body['msg'] ?? ($body['text'] ?? ($body['caption'] ?? ''))));
    $senderName = trim($body['name'] ?? ($body['sender_name'] ?? 'Support Agent'));
    $role = trim($body['role'] ?? 'agent');
    $sendViaMeta = isset($body['send_via_meta']) ? (bool)$body['send_via_meta'] : true;

    if (empty($recipient) || empty($msgText)) {
        http_response_code(400);
        echo json_encode([
            "error" => "Phone number and message text are required.",
            "received_phone" => $recipient,
            "received_message" => $msgText
        ]);
        exit;
    }

    if ($role !== 'customer' && !canUserAccessPhone($db, $currentUser, $recipient)) {
        http_response_code(403);
        echo json_encode(["error" => "Access denied: this customer chat is not assigned to your stage.", "stage_restricted" => true]);
        exit;
    }

    $metaToken = $env['WHATSAPP_TOKEN'] ?? '';
    $phoneId = $env['WHATSAPP_PHONE_NUMBER_ID'] ?? '';
    $groqKey = $env['GROQ_API_KEY'] ?? '';
    $groqModel = $env['GROQ_MODEL'] ?? 'llama-3.3-70b-versatile';
    $activeOrder = $db ? getLatestOrderForPhone($db, $recipient) : null;
    $activeOrderId = $activeOrder ? (int)$activeOrder['id'] : null;

    // Case 1: Role is 'customer' -> Simulate inbound customer message + trigger AI auto-reply!
    if ($role === 'customer') {
        $inboundId = null;
        if ($db) {
            $inStmt = $db->prepare("INSERT INTO messages (phone_number, sender_name, message, direction, channel, status, order_id) VALUES (?, ?, ?, 'inbound', 'simulator', 'received', ?)");
            $inStmt->execute([$recipient, $senderName ?: 'Customer', $msgText, $activeOrderId]);
            $inboundId = $db->lastInsertId();
        }

        // Check if bot enabled for this contact (respect explicit bot_enabled toggle)
        $botActive = true;
        if ($db) {
            $bStmt = $db->prepare("SELECT bot_enabled FROM contact_settings WHERE REPLACE(phone_number, '+', '') = ? OR phone_number = ? LIMIT 1");
            $bStmt->execute([dbNormalizePhone($recipient), $recipient]);
            $bRow = $bStmt->fetch();
            if ($bRow !== false && isset($bRow['bot_enabled']) && (int)$bRow['bot_enabled'] === 0) {
                $botActive = false;
            }
        }

        $aiReply = "";
        $engineUsed = "";
        $latencyMs = 0;
        $outboundId = null;

        if ($botActive) {
            $orderCtx = $db ? wfBuildAiOrderContext($db, $recipient, $activeOrder) : '';
            list($aiReply, $engineUsed, $latencyMs) = generateAiReply($msgText, $groqKey, $groqModel, $activeOrder, $orderCtx);
            if ($db) {
                $outStmt = $db->prepare("INSERT INTO messages (phone_number, sender_name, message, direction, channel, status, ai_model, latency_ms, sent_by_role, order_id) VALUES (?, 'Support Agent (AI)', ?, 'outbound', 'simulator', 'sent', ?, ?, 'ai', ?)");
                $outStmt->execute([$recipient, $aiReply, $engineUsed, $latencyMs, $activeOrderId]);
                $outboundId = $db->lastInsertId();
            }
        }

        echo json_encode([
            "success" => true,
            "inbound_id" => $inboundId,
            "outbound_id" => $outboundId,
            "customer_message" => $msgText,
            "ai_reply" => $aiReply,
            "engine" => $engineUsed,
            "latency_ms" => $latencyMs
        ]);
        exit;
    }

    // Case 2: Role is 'ai' -> AI generates agent response; otherwise logged-in human role
    $customerNameHint = trim($body['customer_name'] ?? ($body['name'] ?? ($body['sender_name'] ?? '')));
    $replyBody = $msgText;
    $engineUsed = null;
    $latencyMs = 0;
    $sentByUserId = null;
    $sentByRole = 'ai';
    if ($role === 'ai') {
        $orderCtx = $db ? wfBuildAiOrderContext($db, $recipient, $activeOrder) : '';
        list($replyBody, $engineUsed, $latencyMs) = generateAiReply($msgText, $groqKey, $groqModel, $activeOrder, $orderCtx);
        $senderName = "Support Agent (AI)";
    } else {
        $replyBody = wfResolveMessagePlaceholders($db, $recipient, $replyBody, $customerNameHint, $activeOrder, $currentUser);
        $sentByUserId = (int)$currentUser['id'];
        $sentByRole = $currentUser['role'];
        $senderName = "{$currentUser['name']} (" . ucfirst($currentUser['role']) . ")";
        // When human staff replies directly, pause AI bot for this contact so AI does not interrupt!
        if ($db) {
            dbUpsertContactSettings($db, $recipient, ['bot_enabled' => 0]);
        }
    }

    // Send via Meta WhatsApp Cloud API if enabled and credentials configured
    $metaSuccess = false;
    $apiResponse = '';
    if ($sendViaMeta && $metaToken && $phoneId) {
        list($metaSuccess, $apiResponse) = sendMetaWhatsAppMessage($recipient, $replyBody, $metaToken, $phoneId);
    } elseif (!$sendViaMeta) {
        $metaSuccess = true;
        $apiResponse = 'Sent in dashboard (Meta forwarding disabled)';
    } else {
        $apiResponse = 'Notice: WHATSAPP_TOKEN or WHATSAPP_PHONE_NUMBER_ID not set in .env. Message recorded locally.';
    }

    $msgStatus = $metaSuccess ? 'sent' : ($sendViaMeta ? 'failed' : 'sent');
    $msgId = null;

    if ($db) {
        $stmt = $db->prepare("INSERT INTO messages (phone_number, sender_name, message, direction, channel, status, raw_payload, ai_model, latency_ms, sent_by_user_id, sent_by_role, order_id) VALUES (?, ?, ?, 'outbound', ?, ?, ?, ?, ?, ?, ?, ?)");
        $channel = ($role === 'ai') ? 'meta_whatsapp' : 'manual_admin';
        $stmt->execute([
            $recipient,
            $senderName,
            $replyBody,
            $channel,
            $msgStatus,
            is_string($apiResponse) ? $apiResponse : json_encode($apiResponse),
            $engineUsed,
            $latencyMs,
            $sentByUserId,
            $sentByRole,
            $activeOrderId
        ]);
        $msgId = $db->lastInsertId();
    }

    echo json_encode([
        "success" => true,
        "message_id" => $msgId,
        "phone" => $recipient,
        "message" => $replyBody,
        "status" => $msgStatus,
        "meta_sent" => $metaSuccess,
        "api_response" => $apiResponse
    ]);
    exit;
}

// Route 6: Send Media Attachment (/api/dashboard/send-media)
if (strpos($uri, '/api/dashboard/send-media') !== false) {
    @set_time_limit(300);

    // Detect PHP post_max_size overflow when large files (> limit) empty $_POST & $_FILES
    $contentLen = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    if (empty($_POST) && empty($_FILES) && $contentLen > 0) {
        $mb = round($contentLen / (1024 * 1024), 1);
        http_response_code(413);
        echo json_encode([
            "success" => false,
            "error" => "File ({$mb} MB) exceeds server upload limit (upload_max_filesize=" . ini_get('upload_max_filesize') . ", post_max_size=" . ini_get('post_max_size') . ")."
        ]);
        exit;
    }

    $phone = trim($_POST['phone'] ?? '');
    $caption = trim($_POST['caption'] ?? '');
    $requestedType = trim($_POST['media_type'] ?? 'image');
    $mediaType = $requestedType;
    $sendViaMeta = isset($_POST['send_via_meta']) ? filter_var($_POST['send_via_meta'], FILTER_VALIDATE_BOOLEAN) : true;
    $sendAsHdPdf = isset($_POST['send_as_hd_pdf']) ? filter_var($_POST['send_as_hd_pdf'], FILTER_VALIDATE_BOOLEAN) : false;

    if (empty($phone)) {
        http_response_code(400);
        echo json_encode(["error" => "Phone number is required."]);
        exit;
    }

    if (!canUserAccessPhone($db, $currentUser, $phone)) {
        http_response_code(403);
        echo json_encode(["error" => "Access denied: this customer chat is not assigned to your stage.", "stage_restricted" => true]);
        exit;
    }

    $savedFilename = '';
    $savedUrl = '';
    $savedFilePath = '';
    $savedMime = '';
    $fileSize = 0;
    $autoConvertedDoc = false;
    $autoWrappedPdf = false;
    $hdPdfUrl = '';
    $fallbackLinkSent = false;

    $metaUploadPath = '';
    $metaUploadName = '';
    $metaUploadMime = '';
    $metaSendType = $mediaType;
    $isUnsupportedRawPrint = false;

    if (isset($_FILES['file']) && $_FILES['file']['error'] === UPLOAD_ERR_OK) {
        $uploadDir = __DIR__ . '/uploads';
        if (!is_dir($uploadDir)) @mkdir($uploadDir, 0755, true);

        $origName = basename($_FILES['file']['name']);
        $safeBase = preg_replace('/[^a-zA-Z0-9._-]/', '', $origName);
        if ($safeBase === '') $safeBase = 'file.bin';
        $stamp = time();
        $target = $uploadDir . '/' . $stamp . '_' . $safeBase;
        $savedMime = $_FILES['file']['type'] ?? '';

        if (move_uploaded_file($_FILES['file']['tmp_name'], $target)) {
            $savedFilename = $origName;
            $savedUrl = '/uploads/' . $stamp . '_' . $safeBase;
            $savedFilePath = $target;
            $fileSize = @filesize($target) ?: 0;

            $metaUploadPath = $savedFilePath;
            $metaUploadName = $savedFilename;
            $metaUploadMime = $savedMime;

            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
            $docMime = getMetaSupportedDocMime($ext);

            if ($docMime !== null) {
                $mediaType = 'document';
                $metaSendType = 'document';
                $metaUploadMime = $docMime;
            } elseif (in_array($ext, ['cdr', 'ai', 'psd', 'zip', 'rar', 'tif', 'tiff', 'svg'], true)) {
                $mediaType = 'document';
                $metaSendType = 'document';
                $isUnsupportedRawPrint = true;
            } elseif (in_array($ext, ['mp4', '3gp', 'mov'], true)) {
                if ($fileSize > 15.5 * 1024 * 1024) {
                    $mediaType = 'document';
                    $metaSendType = 'document';
                    $isUnsupportedRawPrint = true;
                    $autoConvertedDoc = true;
                } else {
                    $mediaType = 'video';
                    $metaSendType = 'video';
                }
            } elseif (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) {
                // Keep CRM DB display as 'image' so chat thumbnail renders cleanly
                $mediaType = 'image';
                $needsHdPdf = $sendAsHdPdf || ($fileSize > 4800000) || ($requestedType === 'document');
                if ($needsHdPdf) {
                    $pdfBase = preg_replace('/[^a-zA-Z0-9._-]/', '', pathinfo($origName, PATHINFO_FILENAME)) ?: 'design_proof';
                    $pdfDisplayName = pathinfo($origName, PATHINFO_FILENAME) . '_HD.pdf';
                    $pdfDiskName = $stamp . '_hd_' . $pdfBase . '.pdf';
                    $pdfPath = $uploadDir . '/' . $pdfDiskName;
                    list($wrapOk, $wrapOut) = wrapImageAsLosslessPdf($savedFilePath, $pdfPath, $ext);
                    if ($wrapOk && file_exists($pdfPath)) {
                        $metaUploadPath = $pdfPath;
                        $metaUploadName = $pdfDisplayName;
                        $metaUploadMime = 'application/pdf';
                        $metaSendType = 'document';
                        $hdPdfUrl = '/uploads/' . $pdfDiskName;
                        $autoConvertedDoc = true;
                        $autoWrappedPdf = true;
                    } else {
                        // Graceful link fallback if image > 5MB and GD wasn't available for PNG/WEBP
                        $isUnsupportedRawPrint = ($fileSize > 4800000);
                    }
                } else {
                    $metaSendType = 'image';
                }
            }
        }
    } elseif (isset($_FILES['file']) && $_FILES['file']['error'] !== UPLOAD_ERR_NO_FILE) {
        $errCode = (int)$_FILES['file']['error'];
        $errMsg = "File upload failed (PHP error code {$errCode})";
        if ($errCode === UPLOAD_ERR_INI_SIZE || $errCode === UPLOAD_ERR_FORM_SIZE) {
            $errMsg = "File exceeds PHP limit (upload_max_filesize=" . ini_get('upload_max_filesize') . ", post_max_size=" . ini_get('post_max_size') . ").";
        }
        http_response_code(413);
        echo json_encode(["success" => false, "error" => $errMsg]);
        exit;
    }

    $metaToken = $env['WHATSAPP_TOKEN'] ?? '';
    $phoneId = $env['WHATSAPP_PHONE_NUMBER_ID'] ?? '';
    $metaSuccess = false;
    $apiResponse = '';

    if ($sendViaMeta && $metaToken && $phoneId) {
        if (!empty($metaUploadPath) && file_exists($metaUploadPath)) {
            if ($isUnsupportedRawPrint) {
                $host = $_SERVER['HTTP_HOST'] ?? 'windy-slateblue-lapwing-44.hostingersite.com';
                $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'https';
                $directUrl = "{$scheme}://{$host}{$savedUrl}";
                $linkMsg = ($caption !== '' ? "{$caption}\n\n" : '')
                    . "📎 *High-Resolution File:* {$savedFilename} (" . round($fileSize / (1024 * 1024), 2) . " MB)\n🔗 Download full quality: {$directUrl}";
                list($metaSuccess, $apiResponse) = sendMetaWhatsAppMessage($phone, $linkMsg, $metaToken, $phoneId);
                $fallbackLinkSent = $metaSuccess;
            } else {
                list($metaSuccess, $apiResponse) = sendMetaWhatsAppMedia($phone, $metaUploadPath, $metaUploadName, $metaSendType, $caption, $metaUploadMime, $metaToken, $phoneId);
            }
        } else {
            $sendText = $caption ?: "Sent attachment";
            list($metaSuccess, $apiResponse) = sendMetaWhatsAppMessage($phone, $sendText, $metaToken, $phoneId);
        }
    } elseif (!$sendViaMeta) {
        $metaSuccess = true;
        $apiResponse = 'Saved locally (Meta forwarding disabled)';
    }

    $activeOrder = $db ? getLatestOrderForPhone($db, $phone) : null;
    $activeOrderId = $activeOrder ? (int)$activeOrder['id'] : null;

    $msgId = null;
    if ($db) {
        dbUpsertContactSettings($db, $phone, ['bot_enabled' => 0]);

        $staffName = "{$currentUser['name']} (" . ucfirst($currentUser['role']) . ")";
        $msgLabel = $caption ?: ($autoWrappedPdf ? "HD Print Proof ({$metaUploadName})" : "Attachment: {$savedFilename}");
        $stmt = $db->prepare("INSERT INTO messages (phone_number, sender_name, message, direction, channel, status, media_type, media_url, media_filename, raw_payload, sent_by_user_id, sent_by_role, order_id) VALUES (?, ?, ?, 'outbound', 'manual_admin', ?, ?, ?, ?, ?, ?, ?, ?)");
        $status = $metaSuccess ? 'sent' : ($sendViaMeta ? 'failed' : 'sent');
        $stmt->execute([$phone, $staffName, $msgLabel, $status, $mediaType, $savedUrl, $savedFilename, $apiResponse, (int)$currentUser['id'], $currentUser['role'], $activeOrderId]);
        $msgId = (int)$db->lastInsertId();

        // Auto-attach design proof or invoice file to active order
        if (!empty($savedUrl) && $activeOrder) {
            if (in_array($currentUser['role'], ['designer', 'superadmin', 'sales'], true) && in_array($activeOrder['stage'], ['designing', 'design_approval_sent'], true)) {
                $db->prepare("UPDATE orders SET design_file_url = ?, updated_at = ? WHERE id = ?")->execute([$savedUrl, dbUtcNow(), $activeOrderId]);
            } elseif (in_array($currentUser['role'], ['accounts', 'superadmin'], true) && $activeOrder['stage'] === 'accounts') {
                $db->prepare("UPDATE orders SET invoice_url = ?, updated_at = ? WHERE id = ?")->execute([$savedUrl, dbUtcNow(), $activeOrderId]);
            }
        }
    }

    echo json_encode([
        "success" => true,
        "message_id" => $msgId,
        "meta_sent" => $metaSuccess,
        "media_type" => $mediaType,
        "meta_delivery_type" => $metaSendType,
        "media_url" => $savedUrl,
        "hd_pdf_url" => $hdPdfUrl,
        "filename" => $savedFilename,
        "file_size" => $fileSize,
        "auto_sent_as_document" => $autoConvertedDoc,
        "auto_wrapped_pdf" => $autoWrappedPdf,
        "fallback_link_sent" => $fallbackLinkSent,
        "api_response" => $apiResponse
    ]);
    exit;
}

// Route 7: Trigger AI Reply (/api/dashboard/trigger-ai-reply)
if (strpos($uri, '/api/dashboard/trigger-ai-reply') !== false) {
    $body = getJsonInput();
    $phone = trim($body['phone'] ?? '');
    $customPrompt = trim($body['prompt'] ?? '');

    if (empty($phone)) {
        http_response_code(400);
        echo json_encode(["error" => "Phone is required"]);
        exit;
    }
    if (!canUserAccessPhone($db, $currentUser, $phone)) {
        http_response_code(403);
        echo json_encode(["error" => "Access denied to this chat."]);
        exit;
    }

    $groqKey = $env['GROQ_API_KEY'] ?? '';
    $groqModel = $env['GROQ_MODEL'] ?? 'llama-3.3-70b-versatile';
    $metaToken = $env['WHATSAPP_TOKEN'] ?? '';
    $phoneId = $env['WHATSAPP_PHONE_NUMBER_ID'] ?? '';

    // Find last customer message
    $promptToUse = $customPrompt;
    if (empty($promptToUse) && $db) {
        $st = $db->prepare("SELECT message FROM messages WHERE (REPLACE(phone_number, '+', '') = ? OR phone_number = ?) AND direction = 'inbound' ORDER BY id DESC LIMIT 1");
        $st->execute([dbNormalizePhone($phone), $phone]);
        $promptToUse = $st->fetchColumn() ?: "Hello, what is my order status?";
    }

    $activeOrder = $db ? getLatestOrderForPhone($db, $phone) : null;
    $orderCtx = $db ? wfBuildAiOrderContext($db, $phone, $activeOrder) : '';
    list($aiReply, $engineUsed, $latencyMs) = generateAiReply($promptToUse, $groqKey, $groqModel, $activeOrder, $orderCtx);

    $metaSuccess = false;
    $apiResponse = '';
    if ($metaToken && $phoneId) {
        list($metaSuccess, $apiResponse) = sendMetaWhatsAppMessage($phone, $aiReply, $metaToken, $phoneId);
    }

    if ($db) {
        $stmt = $db->prepare("INSERT INTO messages (phone_number, sender_name, message, direction, channel, status, ai_model, latency_ms, raw_payload, sent_by_role, order_id) VALUES (?, 'Support Agent (AI)', ?, 'outbound', 'meta_whatsapp', ?, ?, ?, ?, 'ai', ?)");
        $stmt->execute([$phone, $aiReply, $metaSuccess ? 'sent' : 'failed', $engineUsed, $latencyMs, $apiResponse, $activeOrder ? (int)$activeOrder['id'] : null]);
    }

    echo json_encode(["success" => true, "reply" => $aiReply, "engine" => $engineUsed, "latency_ms" => $latencyMs]);
    exit;
}

// Route 8: Test AI (/api/dashboard/test-ai)
if (strpos($uri, '/api/dashboard/test-ai') !== false) {
    $body = getJsonInput();
    $prompt = trim($body['prompt'] ?? 'Hi, what are your printing rates?');
    $testPhone = trim($body['phone'] ?? '');

    $groqKey = $env['GROQ_API_KEY'] ?? '';
    $groqModel = $env['GROQ_MODEL'] ?? 'llama-3.3-70b-versatile';
    $activeOrder = ($db && $testPhone !== '') ? getLatestOrderForPhone($db, $testPhone) : null;
    $orderCtx = ($db && $testPhone !== '') ? wfBuildAiOrderContext($db, $testPhone, $activeOrder) : '';

    list($reply, $engine, $latency) = generateAiReply($prompt, $groqKey, $groqModel, $activeOrder, $orderCtx);
    echo json_encode(["reply" => $reply, "engine" => $engine, "latency_ms" => $latency, "order_code" => $activeOrder['order_code'] ?? null]);
    exit;
}

// Route 9: Simulate Inbound Customer Message (/api/dashboard/simulate-inbound)
if (strpos($uri, '/api/dashboard/simulate-inbound') !== false) {
    $body = getJsonInput();
    $phone = trim($body['phone'] ?? '+918815081605');
    $name = trim($body['name'] ?? 'Customer');
    $msg = trim($body['message'] ?? 'Hi, I need quotation for bulk color printouts');
    $autoReply = isset($body['auto_reply']) ? (bool)$body['auto_reply'] : true;

    if ($db) {
        $activeOrder = getLatestOrderForPhone($db, $phone);
        $activeOrderId = $activeOrder ? (int)$activeOrder['id'] : null;
        $inStmt = $db->prepare("INSERT INTO messages (phone_number, sender_name, message, direction, channel, status, order_id) VALUES (?, ?, ?, 'inbound', 'simulator', 'received', ?)");
        $inStmt->execute([$phone, $name, $msg, $activeOrderId]);

        if ($autoReply) {
            $groqKey = $env['GROQ_API_KEY'] ?? '';
            $groqModel = $env['GROQ_MODEL'] ?? 'llama-3.3-70b-versatile';
            $orderCtx = wfBuildAiOrderContext($db, $phone, $activeOrder);
            list($aiReply, $engine, $lat) = generateAiReply($msg, $groqKey, $groqModel, $activeOrder, $orderCtx);

            $outStmt = $db->prepare("INSERT INTO messages (phone_number, sender_name, message, direction, channel, status, ai_model, latency_ms, sent_by_role, order_id) VALUES (?, 'Support Agent (AI)', ?, 'outbound', 'simulator', 'sent', ?, ?, 'ai', ?)");
            $outStmt->execute([$phone, $aiReply, $engine, $lat, $activeOrderId]);
        }
    }

    echo json_encode(["success" => true, "status" => "simulated"]);
    exit;
}

// Route 10: Bulk Send (/api/dashboard/bulk-send)
if (strpos($uri, '/api/dashboard/bulk-send') !== false) {
    if (!in_array($currentUser['role'] ?? '', ['superadmin', 'sales'], true)) {
        http_response_code(403);
        echo json_encode(["error" => "Only Superadmin or Sales can run bulk sends."]);
        exit;
    }
    $body = getJsonInput();
    $msgTemplate = trim($body['message'] ?? '');
    $recipients = $body['recipients'] ?? ($body['targets'] ?? ($body['phones'] ?? []));
    $sendViaMeta = isset($body['send_via_meta']) ? (bool)$body['send_via_meta'] : true;

    $metaToken = $env['WHATSAPP_TOKEN'] ?? '';
    $phoneId = $env['WHATSAPP_PHONE_NUMBER_ID'] ?? '';

    $sentCount = 0;
    $failedCount = 0;

    foreach ($recipients as $r) {
        $phone = preg_replace('/[^0-9]/', '', is_array($r) ? ($r['phone'] ?? '') : $r);
        if (strlen($phone) === 10) $phone = '91' . $phone;
        $name = is_array($r) ? ($r['name'] ?? 'Customer') : 'Customer';
        if (empty($phone)) continue;

        $personalized = wfResolveMessagePlaceholders($db, $phone, $msgTemplate, $name, null, $currentUser);

        $success = false;
        $apiResponse = '';

        if ($sendViaMeta && $metaToken && $phoneId) {
            list($success, $apiResponse) = sendMetaWhatsAppMessage($phone, $personalized, $metaToken, $phoneId);
        } else {
            $success = true;
            $apiResponse = 'Local broadcast preview';
        }

        if ($success) $sentCount++; else $failedCount++;

        if ($db) {
            $stmt = $db->prepare("INSERT INTO messages (phone_number, sender_name, message, direction, channel, status, raw_payload, sent_by_user_id, sent_by_role) VALUES (?, ?, ?, 'outbound', 'broadcast', ?, ?, ?, ?)");
            $stmt->execute([$phone, 'Support Broadcast', $personalized, $success ? 'sent' : 'failed', $apiResponse, (int)$currentUser['id'], $currentUser['role']]);
        }
    }

    echo json_encode(["status" => "complete", "total_targeted" => count($recipients), "sent" => $sentCount, "failed" => $failedCount]);
    exit;
}

// Route 11: Broadcast Promo (/api/dashboard/broadcast-promo)
if (strpos($uri, '/api/dashboard/broadcast-promo') !== false) {
    if (!in_array($currentUser['role'] ?? '', ['superadmin', 'sales'], true)) {
        http_response_code(403);
        echo json_encode(["error" => "Only Superadmin or Sales can broadcast promos."]);
        exit;
    }
    $body = getJsonInput();
    $messageText = trim($body['message'] ?? '');
    $targetPhones = $body['phones'] ?? ($body['phone_numbers'] ?? []);
    $sendViaMeta = isset($body['send_via_meta']) ? (bool)$body['send_via_meta'] : true;

    if (empty($messageText)) {
        http_response_code(400);
        echo json_encode(["error" => "Message content cannot be empty"]);
        exit;
    }

    $metaToken = $env['WHATSAPP_TOKEN'] ?? '';
    $phoneId = $env['WHATSAPP_PHONE_NUMBER_ID'] ?? '';
    $nowTs = time();

    // Default to all active free 24-hr window contacts
    if (empty($targetPhones) || $targetPhones === 'all_active') {
        $targetPhones = [];
        if ($db) {
            $activeRows = $db->query("SELECT phone_number FROM meta_conversations WHERE expiration_timestamp > {$nowTs}")->fetchAll();
            foreach ($activeRows as $ar) $targetPhones[] = $ar['phone_number'];
        }
    }

    $sent = 0;
    $failed = 0;
    $results = [];
    foreach ($targetPhones as $tp) {
        $cleanPhone = preg_replace('/[^0-9]/', '', $tp);
        if (strlen($cleanPhone) === 10) $cleanPhone = '91' . $cleanPhone;
        if (empty($cleanPhone)) continue;

        $resolvedText = wfResolveMessagePlaceholders($db, $cleanPhone, $messageText, '', null, $currentUser);
        $success = false;
        $res = '';
        if ($sendViaMeta && $metaToken && $phoneId) {
            list($success, $res) = sendMetaWhatsAppMessage($cleanPhone, $resolvedText, $metaToken, $phoneId);
        } elseif (!$sendViaMeta) {
            $success = true;
            $res = 'Simulated / local send';
        } else {
            $res = 'Missing Meta Token or Phone Number ID';
        }

        if ($success) $sent++; else $failed++;
        if ($db) {
            $db->prepare("INSERT INTO messages (phone_number, sender_name, message, direction, channel, status, raw_payload, sent_by_user_id, sent_by_role) VALUES (?, 'Promotional Offer', ?, 'outbound', 'broadcast', ?, ?, ?, ?)")
               ->execute([$cleanPhone, $resolvedText, $success ? 'sent' : 'failed', $res, (int)$currentUser['id'], $currentUser['role']]);
        }
        $results[] = [
            "phone" => $cleanPhone,
            "status" => $sendViaMeta ? ($success ? 'sent' : 'failed') : 'simulated',
            "api_response" => $res
        ];
    }

    echo json_encode(["success" => true, "sent_count" => $sent, "failed_count" => $failed, "results" => $results]);
    exit;
}

// Route 12: Templates (GET, POST, DELETE)
if (strpos($uri, '/api/dashboard/templates') !== false) {
    if ($method === 'POST') {
        if (!in_array($currentUser['role'] ?? '', ['superadmin', 'sales'], true)) {
            http_response_code(403);
            echo json_encode(["error" => "Only Superadmin or Sales can create templates."]);
            exit;
        }
        $body = getJsonInput();
        $title = trim($body['title'] ?? '');
        $cat = trim($body['category'] ?? 'General');
        $content = trim($body['content'] ?? '');
        $stageKey = trim($body['stage_key'] ?? '');
        $isApproval = !empty($body['is_approval_template']) ? 1 : 0;
        if ($title && $content && $db) {
            $stmt = $db->prepare("INSERT INTO templates (title, category, content, stage_key, is_approval_template) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$title, $cat, $content, $stageKey, $isApproval]);
        }
        echo json_encode(["status" => "success"]);
        exit;
    }

    if ($method === 'DELETE') {
        if (!in_array($currentUser['role'] ?? '', ['superadmin', 'sales'], true)) {
            http_response_code(403);
            echo json_encode(["error" => "Only Superadmin or Sales can delete templates."]);
            exit;
        }
        $id = (int)($_GET['id'] ?? 0);
        if ($id && $db) {
            $db->prepare("DELETE FROM templates WHERE id = ?")->execute([$id]);
        }
        echo json_encode(["status" => "success"]);
        exit;
    }

    $templates = $db ? $db->query("SELECT * FROM templates ORDER BY id DESC")->fetchAll() : [];
    $targetPhone = trim($_GET['phone'] ?? '');
    $targetName = trim($_GET['name'] ?? '');
    $activeOrder = null;

    if ($db && $targetPhone !== '' && canUserAccessPhone($db, $currentUser, $targetPhone)) {
        $activeOrder = getLatestOrderForPhone($db, $targetPhone);
    }

    foreach ($templates as &$tplRow) {
        $rawContent = (string)($tplRow['content'] ?? '');
        $tplRow['requires_order'] = (strpos($rawContent, '{{order_code}}') !== false || strpos($rawContent, '{{invoice_number}}') !== false || !empty($tplRow['stage_key']));
        if ($targetPhone !== '' && canUserAccessPhone($db, $currentUser, $targetPhone)) {
            $tplRow['resolved_content'] = wfResolveMessagePlaceholders($db, $targetPhone, $rawContent, $targetName, $activeOrder, $currentUser);
        } else {
            $tplRow['resolved_content'] = $rawContent;
        }
    }
    unset($tplRow);

    echo json_encode([
        "templates" => $templates,
        "active_order" => $activeOrder,
        "resolved_for_phone" => $targetPhone ?: null
    ]);
    exit;
}

// Route 13: Bookings (/api/dashboard/bookings, /update, /add)
if (strpos($uri, '/api/dashboard/bookings') !== false) {
    if (strpos($uri, '/add') !== false && $method === 'POST') {
        $body = getJsonInput();
        if ($db) {
            $stmt = $db->prepare("INSERT INTO bookings (phone_number, customer_name, service, date_time, status, notes) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                trim($body['phone'] ?? ''),
                trim($body['name'] ?? 'Customer'),
                trim($body['service'] ?? 'General Printing'),
                trim($body['date_time'] ?? date('Y-m-d H:i')),
                trim($body['status'] ?? 'confirmed'),
                trim($body['notes'] ?? '')
            ]);
        }
        echo json_encode(["success" => true]);
        exit;
    }

    if (strpos($uri, '/update') !== false && $method === 'POST') {
        $body = getJsonInput();
        if ($db && isset($body['id'])) {
            $stmt = $db->prepare("UPDATE bookings SET status = ? WHERE id = ?");
            $stmt->execute([trim($body['status'] ?? 'confirmed'), (int)$body['id']]);
        }
        echo json_encode(["success" => true]);
        exit;
    }

    $bookings = $db ? $db->query("SELECT * FROM bookings ORDER BY id DESC LIMIT 50")->fetchAll() : [];
    echo json_encode(["bookings" => $bookings]);
    exit;
}

// Route 14: Webhooks Log (/api/dashboard/webhooks - Superadmin Only)
if (strpos($uri, '/api/dashboard/webhooks') !== false) {
    if (($currentUser['role'] ?? '') !== 'superadmin') {
        http_response_code(403);
        echo json_encode(["error" => "Only Superadmin can view raw webhook logs."]);
        exit;
    }
    $logs = $db ? $db->query("SELECT * FROM webhook_logs ORDER BY id DESC LIMIT 50")->fetchAll() : [];
    echo json_encode(["logs" => $logs]);
    exit;
}

// Route 15: Contact Profile (/api/dashboard/contact/profile)
if (strpos($uri, '/api/dashboard/contact/profile') !== false) {
    if ($method === 'POST') {
        $body = getJsonInput();
        $phone = trim($body['phone'] ?? '');
        if (!canUserAccessPhone($db, $currentUser, $phone)) {
            http_response_code(403);
            echo json_encode(["error" => "Access denied to contact profile."]);
            exit;
        }
        $tags = trim($body['tags'] ?? 'Customer');
        $notes = trim($body['notes'] ?? '');
        $agent = trim($body['assigned_agent'] ?? 'Support Team');

        if ($db && $phone) {
            dbUpsertContactSettings($db, $phone, [
                'tags' => $tags,
                'notes' => $notes,
                'assigned_agent' => $agent
            ]);
        }
        echo json_encode(["success" => true]);
        exit;
    }

    $phone = $_GET['phone'] ?? '';
    if (!empty($phone) && !canUserAccessPhone($db, $currentUser, $phone)) {
        http_response_code(403);
        echo json_encode(["error" => "Access denied to contact profile."]);
        exit;
    }
    $settings = null;
    if ($db && $phone) {
        $st = $db->prepare("SELECT * FROM contact_settings WHERE REPLACE(phone_number, '+', '') = ? OR phone_number = ? LIMIT 1");
        $st->execute([dbNormalizePhone($phone), $phone]);
        $settings = $st->fetch();
    }
    echo json_encode(["profile" => $settings ?: ["phone_number" => $phone, "bot_enabled" => 1, "tags" => "Lead", "notes" => ""]]);
    exit;
}

// Route 16A: Test MySQL Connection (/api/dashboard/settings/test-db - Superadmin Only)
if ($routePath === '/api/dashboard/settings/test-db' && $method === 'POST') {
    if (($currentUser['role'] ?? '') !== 'superadmin') {
        http_response_code(403);
        echo json_encode(["success" => false, "error" => "Only Superadmin can test database connections."]);
        exit;
    }
    $body = getJsonInput();
    $host = trim($body['db_host'] ?? ($env['DB_HOST'] ?? '127.0.0.1'));
    $port = trim($body['db_port'] ?? ($env['DB_PORT'] ?? '3306'));
    $name = trim($body['db_name'] ?? ($env['DB_NAME'] ?? ''));
    $user = trim($body['db_user'] ?? ($env['DB_USER'] ?? ''));
    $pass = (string)($body['db_pass'] ?? '');
    if ($pass === '') $pass = (string)($env['DB_PASS'] ?? '');

    if ($name === '' || $user === '') {
        http_response_code(400);
        echo json_encode(["success" => false, "error" => "Database Name and MySQL Username are required."]);
        exit;
    }

    try {
        $dsn = "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4";
        $testPdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 6
        ]);
        $ver = $testPdo->query("SELECT VERSION()")->fetchColumn();
        $tables = $testPdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
        echo json_encode([
            "success" => true,
            "version" => $ver,
            "tables_count" => count($tables),
            "tables" => $tables
        ]);
    } catch (Exception $e) {
        http_response_code(400);
        echo json_encode([
            "success" => false,
            "error" => $e->getMessage()
        ]);
    }
    exit;
}

// Route 16: Settings (Save to .env - Superadmin Only for POST)
if (strpos($uri, '/api/dashboard/settings') !== false) {
    if ($method === 'POST') {
        if (($currentUser['role'] ?? '') !== 'superadmin') {
            http_response_code(403);
            echo json_encode(["error" => "Only Superadmin can modify CRM settings."]);
            exit;
        }
        $body = getJsonInput();
        $newBiz = trim($body['business_name'] ?? '');
        $newCustomPrompt = trim($body['custom_system_prompt'] ?? '');
        $newDeepSeek = trim($body['deepseek_api_key'] ?? '');
        $newDeepSeekModel = trim($body['deepseek_model'] ?? '');
        $newGroq = trim($body['groq_api_key'] ?? '');
        $newSarvam = trim($body['sarvam_api_key'] ?? '');
        $newModel = trim($body['groq_model'] ?? 'llama-3.3-70b-versatile');
        $newMetaToken = trim($body['whatsapp_token'] ?? '');
        $newPhoneId = trim($body['whatsapp_phone_number_id'] ?? '');
        $newWabaId = trim($body['whatsapp_waba_id'] ?? '');
        $newVerifyToken = trim($body['whatsapp_verify_token'] ?? '');
        $newAppSecret = trim($body['meta_app_secret'] ?? '');

        $newDbDriver = strtolower(trim($body['db_driver'] ?? ''));
        $newDbHost = trim($body['db_host'] ?? '');
        $newDbPort = trim($body['db_port'] ?? '');
        $newDbName = trim($body['db_name'] ?? '');
        $newDbUser = trim($body['db_user'] ?? '');
        $newDbPass = (string)($body['db_pass'] ?? '');

        if ($newBiz !== '') $env['BUSINESS_NAME'] = $newBiz;
        if ($newCustomPrompt !== '') $env['CUSTOM_SYSTEM_PROMPT'] = $newCustomPrompt;
        if ($newDeepSeek !== '') $env['DEEPSEEK_API_KEY'] = $newDeepSeek;
        if ($newDeepSeekModel !== '') $env['DEEPSEEK_MODEL'] = $newDeepSeekModel;
        if ($newGroq) $env['GROQ_API_KEY'] = $newGroq;
        if ($newSarvam) $env['SARVAM_API_KEY'] = $newSarvam;
        if ($newModel) $env['GROQ_MODEL'] = $newModel;
        if ($newMetaToken) $env['WHATSAPP_TOKEN'] = $newMetaToken;
        if ($newPhoneId) $env['WHATSAPP_PHONE_NUMBER_ID'] = $newPhoneId;
        if ($newWabaId) $env['WHATSAPP_WABA_ID'] = $newWabaId;
        if ($newVerifyToken) $env['WHATSAPP_VERIFY_TOKEN'] = $newVerifyToken;
        if ($newAppSecret) $env['META_APP_SECRET'] = $newAppSecret;

        if (in_array($newDbDriver, ['mysql', 'sqlite'], true)) $env['DB_DRIVER'] = $newDbDriver;
        if ($newDbHost !== '') $env['DB_HOST'] = $newDbHost;
        if ($newDbPort !== '') $env['DB_PORT'] = $newDbPort;
        if ($newDbName !== '') $env['DB_NAME'] = $newDbName;
        if ($newDbUser !== '') $env['DB_USER'] = $newDbUser;
        if ($newDbPass !== '') $env['DB_PASS'] = $newDbPass;

        saveAppEnv($envPath, $env);

        // Immediately verify DB initialization if switched to MySQL
        $testDb = getAppDb($env, $dbPath);
        echo json_encode([
            "status" => "success",
            "message" => "Settings saved.",
            "active_db_driver" => $GLOBALS['ACTIVE_DB_DRIVER'],
            "db_error" => $GLOBALS['DB_LAST_ERROR'] ?? ''
        ]);
        exit;
    }

    $maskSecret = function ($val) {
        if (empty($val)) return '';
        return strlen($val) > 8 ? (substr($val, 0, 5) . '...' . substr($val, -4)) : 'Configured';
    };
    $groqKey = $env['GROQ_API_KEY'] ?? '';
    $sarvamKey = $env['SARVAM_API_KEY'] ?? '';
    $waToken = $env['WHATSAPP_TOKEN'] ?? '';
    $deepKey = $env['DEEPSEEK_API_KEY'] ?? '';
    $appSec = $env['META_APP_SECRET'] ?? '';
    $host = $_SERVER['HTTP_HOST'] ?? 'windy-slateblue-lapwing-44.hostingersite.com';

    echo json_encode([
        "is_admin" => ($currentUser['role'] === 'superadmin'),
        "business_name" => $env['BUSINESS_NAME'] ?? 'printingtask',
        "custom_system_prompt" => $env['CUSTOM_SYSTEM_PROMPT'] ?? '',
        "webhook_url" => "https://{$host}/api/webhook",
        "deepseek_api_key_set" => !empty($deepKey),
        "deepseek_api_key_masked" => $maskSecret($deepKey),
        "deepseek_model" => $env['DEEPSEEK_MODEL'] ?? 'deepseek-chat',
        "groq_configured" => !empty($groqKey),
        "groq_api_key_set" => !empty($groqKey),
        "groq_api_key_masked" => $maskSecret($groqKey),
        "groq_model" => $env['GROQ_MODEL'] ?? 'llama-3.3-70b-versatile',
        "sarvam_api_key_set" => !empty($sarvamKey),
        "sarvam_api_key_masked" => $maskSecret($sarvamKey),
        "meta_configured" => !empty($waToken) && !empty($env['WHATSAPP_PHONE_NUMBER_ID']),
        "whatsapp_token_set" => !empty($waToken),
        "whatsapp_token_masked" => $maskSecret($waToken),
        "whatsapp_phone_number_id" => $env['WHATSAPP_PHONE_NUMBER_ID'] ?? '',
        "whatsapp_waba_id" => $env['WHATSAPP_WABA_ID'] ?? '',
        "whatsapp_verify_token" => $env['WHATSAPP_VERIFY_TOKEN'] ?? '',
        "meta_app_secret_set" => !empty($appSec),
        "meta_app_secret_masked" => $maskSecret($appSec),
        "db_driver" => $env['DB_DRIVER'] ?? 'sqlite',
        "active_db_driver" => $GLOBALS['ACTIVE_DB_DRIVER'],
        "db_host" => $env['DB_HOST'] ?? '127.0.0.1',
        "db_port" => $env['DB_PORT'] ?? '3306',
        "db_name" => $env['DB_NAME'] ?? 'u862239114_whatsapp_bot',
        "db_user" => $env['DB_USER'] ?? '',
        "db_pass_set" => !empty($env['DB_PASS']),
        "db_last_error" => $GLOBALS['DB_LAST_ERROR'] ?? ''
    ]);
    exit;
}

// Route 17: Bot Toggle
if (strpos($uri, '/api/dashboard/contact/bot-toggle') !== false) {
    $body = getJsonInput();
    $phone = trim($body['phone'] ?? ($_POST['phone'] ?? ($_GET['phone'] ?? '')));
    if ($phone === '') {
        http_response_code(400);
        echo json_encode(["success" => false, "error" => "Phone number is required."]);
        exit;
    }
    if (!canUserAccessPhone($db, $currentUser, $phone)) {
        http_response_code(403);
        echo json_encode(["success" => false, "error" => "Access denied to toggle bot for this customer."]);
        exit;
    }
    $rawEnabled = array_key_exists('enabled', $body) ? $body['enabled'] : ($_POST['enabled'] ?? ($_GET['enabled'] ?? 1));
    $enabled = filter_var($rawEnabled, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
    if ($db) {
        dbUpsertContactSettings($db, $phone, ['bot_enabled' => $enabled]);
    }
    echo json_encode(["success" => true, "status" => "success", "phone" => $phone, "bot_enabled" => (bool)$enabled]);
    exit;
}

// Route 18: AI Personalize Campaign (/api/dashboard/ai-personalize-campaign)
if (strpos($uri, '/api/dashboard/ai-personalize-campaign') !== false) {
    $body = getJsonInput();
    $leads = $body['leads'] ?? [];
    $goal = trim($body['campaign_goal'] ?? 'Offering professional services and automated WhatsApp support');
    $tone = trim($body['tone'] ?? 'friendly_warm');
    $groqKey = $env['GROQ_API_KEY'] ?? '';
    $groqModel = $env['GROQ_MODEL'] ?? 'llama-3.3-70b-versatile';

    $results = [];
    $engineUsed = !empty($groqKey) ? "Groq (" . ($groqModel ?: 'llama-3.3-70b') . ")" : "Smart Template Engine";

    foreach ($leads as $l) {
        $bName = trim($l['business_name'] ?? ($l['name'] ?? ''));
        $bCat = trim($l['category'] ?? '');
        $bArea = trim($l['area'] ?? '');
        $bPhone = trim($l['phone'] ?? '');

        $pitch = "";
        if (!empty($groqKey) && !empty($bName)) {
            $prompt = "Write a concise, friendly, high-converting WhatsApp message (under 35 words) to business owner '{$bName}' in '{$bArea}' who does '{$bCat}'. Offer: '{$goal}'. Tone: {$tone}. Don't use spammy links or hashtags. Include greeting and polite question.";
            list($aiReply, $eng, $lat) = generateAiReply($prompt, $groqKey, $groqModel);
            $pitch = $aiReply;
        }

        if (empty($pitch)) {
            $areaText = $bArea ? " in {$bArea}" : "";
            $catText = $bCat ? "{$bCat}" : "business";
            if ($bName) {
                $pitch = "Hello {$bName} team! 👋 We love what you're doing with {$catText}{$areaText}. {$goal}. Would you like a quick example or pricing details?";
            } else {
                $pitch = "Hello! 👋 We help local businesses{$areaText} with {$goal}. Would you like more details?";
            }
        }

        $l['personalized_message'] = $pitch;
        $l['status'] = 'ready';
        $results[] = $l;
    }

    echo json_encode([
        "success" => true,
        "total" => count($results),
        "engine_used" => $engineUsed,
        "leads" => $results
    ]);
    exit;
}

function isPhoneInFree24hWindow($db, $phone) {
    if (!$db || empty($phone)) return false;
    $clean = dbNormalizePhone($phone);
    if ($clean === '') return false;
    try {
        $st = $db->prepare("SELECT expiration_timestamp FROM meta_conversations WHERE REPLACE(phone_number, '+', '') = ? OR phone_number = ? ORDER BY expiration_timestamp DESC LIMIT 1");
        $st->execute([$clean, $phone]);
        $exp = (int)$st->fetchColumn();
        return $exp > time();
    } catch (Exception $e) {
        return false;
    }
}

function parseMetaBroadcastError($rawResponse, $inFreeWindow = false) {
    if (!is_string($rawResponse) || trim($rawResponse) === '') {
        return 'Unknown delivery error';
    }
    $decoded = json_decode($rawResponse, true);
    if (!is_array($decoded) || empty($decoded['error'])) {
        return substr(trim($rawResponse), 0, 180);
    }
    $err = $decoded['error'];
    $code = (int)($err['code'] ?? 0);
    $msg = trim((string)($err['error_user_msg'] ?? ($err['message'] ?? 'Meta API Error')));
    if ($code === 131047) {
        return '24h window expired — select an approved Meta Template to message this contact.';
    }
    if ($code === 131042) {
        return 'Meta billing/payment issue — paid template requires payment method on Meta (contacts inside 24h free window send free via text).';
    }
    if ($code === 132000 || $code === 132001) {
        return "Meta template parameter/name mismatch: {$msg}";
    }
    return ($code > 0 ? "Meta #{$code}: " : '') . $msg;
}

// Route 19: Broadcast & Campaign Execution (/api/dashboard/broadcast)
if (strpos($uri, '/api/dashboard/broadcast') !== false) {
    if (!in_array($currentUser['role'] ?? '', ['superadmin', 'sales'], true)) {
        http_response_code(403);
        echo json_encode(["error" => "Only Superadmin or Sales can send broadcasts."]);
        exit;
    }
    $body = getJsonInput();
    $personalized = is_array($body['personalized_messages'] ?? null) ? $body['personalized_messages'] : [];
    $numbers = $body['numbers'] ?? ($body['phone_numbers'] ?? ($body['phones'] ?? ($body['recipients'] ?? [])));
    if (!is_array($numbers)) $numbers = [];

    $genericMsg = trim((string)($body['message'] ?? ''));
    $sendViaMeta = isset($body['send_via_meta']) ? (bool)$body['send_via_meta'] : true;
    $addAsLeads = !empty($body['add_as_leads']) || !empty($body['save_leads']);
    $forceTemplate = !empty($body['force_template']);
    $leadSource = trim((string)($body['lead_source'] ?? 'Bulk Broadcast'));

    $metaToken = $env['WHATSAPP_TOKEN'] ?? '';
    $phoneId = $env['WHATSAPP_PHONE_NUMBER_ID'] ?? '';
    $templateName = trim((string)($body['template_name'] ?? ''));
    $templateLang = trim((string)($body['template_language'] ?? 'en_US'));
    $templateParams = is_array($body['template_params'] ?? null) ? $body['template_params'] : [];
    $recipNames = is_array($body['recipient_names'] ?? null) ? $body['recipient_names'] : [];
    $hasVar = !empty($body['template_has_var']);

    // Build unified targets list from either personalized_messages or numbers/phone_numbers
    $targets = [];
    if (!empty($personalized)) {
        foreach ($personalized as $item) {
            if (!is_array($item)) continue;
            $phone = preg_replace('/[^0-9]/', '', (string)($item['phone'] ?? ''));
            if (strlen($phone) === 10) $phone = '91' . $phone;
            if (empty($phone)) continue;

            $rawMsg = trim((string)($item['message'] ?? $genericMsg));
            $itemTpl = trim((string)($item['template_name'] ?? $templateName));
            if ($rawMsg === '' && $itemTpl === '') continue;

            $targets[] = [
                'phone' => $phone,
                'name' => trim((string)($item['name'] ?? 'Customer')) ?: 'Customer',
                'raw_msg' => $rawMsg,
                'template_name' => $itemTpl,
                'template_language' => trim((string)($item['template_language'] ?? $templateLang)) ?: 'en_US',
                'template_params' => is_array($item['template_params'] ?? null) ? $item['template_params'] : $templateParams,
                'category' => trim((string)($item['category'] ?? '')),
                'area' => trim((string)($item['area'] ?? '')),
                'sender_label' => 'Campaign Outreach',
            ];
        }
    } elseif (!empty($numbers) && ($genericMsg !== '' || $templateName !== '')) {
        $seen = [];
        foreach ($numbers as $rawEntry) {
            $rawPhone = is_array($rawEntry) ? ($rawEntry['phone'] ?? '') : (string)$rawEntry;
            $phone = preg_replace('/[^0-9]/', '', $rawPhone);
            if (strlen($phone) === 10) $phone = '91' . $phone;
            if (empty($phone) || isset($seen[$phone])) continue;
            $seen[$phone] = true;

            $recipName = is_array($rawEntry) && !empty($rawEntry['name'])
                ? trim((string)$rawEntry['name'])
                : trim((string)($recipNames[$phone] ?? ($recipNames[$rawPhone] ?? ($recipNames['+' . $phone] ?? 'Customer'))));
            if ($recipName === '') $recipName = 'Customer';
            $itemParams = !empty($templateParams) ? $templateParams : ($hasVar ? [$recipName] : []);

            $targets[] = [
                'phone' => $phone,
                'name' => $recipName,
                'raw_msg' => $genericMsg,
                'template_name' => $templateName,
                'template_language' => $templateLang ?: 'en_US',
                'template_params' => $itemParams,
                'category' => '',
                'area' => '',
                'sender_label' => 'Support Broadcast',
            ];
        }
    }

    if (empty($targets)) {
        http_response_code(400);
        echo json_encode([
            "success" => false,
            "error" => "No valid recipients or message content provided."
        ]);
        exit;
    }

    $sent = 0;
    $failed = 0;
    $results = [];

    foreach ($targets as $t) {
        $phone = $t['phone'];
        $recipName = $t['name'];
        $resolvedMsg = $t['raw_msg'] !== ''
            ? wfResolveMessagePlaceholders($db, $phone, $t['raw_msg'], $recipName, null, $currentUser)
            : '';
        $itemTpl = $t['template_name'];
        $inFreeWindow = isPhoneInFree24hWindow($db, $phone);

        $success = false;
        $res = '';
        $errMsg = '';
        $deliveryMode = 'simulated';

        if (!$sendViaMeta) {
            $success = true;
            $deliveryMode = 'simulated';
            $res = 'Simulated / local send';
        } elseif (empty($metaToken) || empty($phoneId)) {
            $success = false;
            $deliveryMode = 'unconfigured';
            $errMsg = 'Meta WhatsApp Token or Phone Number ID not configured in Settings.';
            $res = $errMsg;
        } elseif ($inFreeWindow && $resolvedMsg !== '' && !$forceTemplate) {
            // Prioritize 100% ₹0 free-text whenever recipient has an active 24h free window
            $deliveryMode = 'free_window_text';
            list($success, $res) = sendMetaWhatsAppMessage($phone, $resolvedMsg, $metaToken, $phoneId);
            if (!$success) $errMsg = parseMetaBroadcastError($res, true);
        } elseif ($itemTpl !== '') {
            $deliveryMode = 'meta_template';
            list($success, $res) = sendMetaWhatsAppTemplate($phone, $itemTpl, $t['template_language'], $t['template_params'], $metaToken, $phoneId);
            if (!$success) $errMsg = parseMetaBroadcastError($res, $inFreeWindow);
        } elseif ($resolvedMsg !== '') {
            $deliveryMode = 'free_text';
            list($success, $res) = sendMetaWhatsAppMessage($phone, $resolvedMsg, $metaToken, $phoneId);
            if (!$success) $errMsg = parseMetaBroadcastError($res, $inFreeWindow);
        } else {
            $success = false;
            $deliveryMode = 'empty';
            $errMsg = 'Message text or Meta template is required.';
        }

        if ($success) $sent++; else $failed++;

        $loggedMsg = ($deliveryMode === 'meta_template' && $itemTpl !== '')
            ? ("📋 [Template: {$itemTpl}]" . ($resolvedMsg !== '' ? " - {$resolvedMsg}" : ''))
            : $resolvedMsg;

        $msgId = null;
        if ($db) {
            $mStmt = $db->prepare("INSERT INTO messages (phone_number, sender_name, message, direction, channel, status, raw_payload, sent_by_user_id, sent_by_role) VALUES (?, ?, ?, 'outbound', 'broadcast', ?, ?, ?, ?)");
            $mStmt->execute([
                $phone,
                $t['sender_label'],
                $loggedMsg,
                $success ? 'sent' : 'failed',
                is_string($res) ? $res : json_encode($res),
                (int)$currentUser['id'],
                $currentUser['role']
            ]);
            $msgId = (int)$db->lastInsertId();

            if ($addAsLeads) {
                $db->prepare("INSERT INTO leads (phone_number, customer_name, business_name, category, area, source, status, last_messaged_at) VALUES (?, ?, ?, ?, ?, ?, 'Contacted', CURRENT_TIMESTAMP)")
                   ->execute([$phone, $recipName, $recipName, $t['category'], $t['area'], $leadSource]);
            }
        }

        $results[] = [
            "phone" => $phone,
            "name" => $recipName,
            "message_id" => $msgId,
            "status" => $sendViaMeta ? ($success ? "sent" : "failed") : "simulated",
            "free_window" => $inFreeWindow,
            "delivery_mode" => $deliveryMode,
            "error" => $success ? "" : $errMsg,
            "api_response" => $res
        ];
    }

    echo json_encode([
        "success" => true,
        "sent" => $sent,
        "failed" => $failed,
        "total" => $sent + $failed,
        "results" => $results
    ]);
    exit;
}

// Route 20: CRM Leads (/api/dashboard/leads)
if (strpos($uri, '/api/dashboard/leads') !== false) {
    if (!in_array($currentUser['role'] ?? '', ['superadmin', 'sales'], true)) {
        http_response_code(403);
        echo json_encode(["error" => "Only Superadmin or Sales can manage CRM leads."]);
        exit;
    }
    if ($method === 'POST') {
        $body = getJsonInput();
        $phone = preg_replace('/[^0-9]/', '', $body['phone'] ?? '');
        $name = trim($body['name'] ?? 'Lead');
        $bName = trim($body['business_name'] ?? '');
        $cat = trim($body['category'] ?? '');
        $area = trim($body['area'] ?? '');
        $status = trim($body['status'] ?? 'New');
        $source = trim($body['source'] ?? 'Manual Import');

        if ($db && $phone) {
            $stmt = $db->prepare("INSERT INTO leads (phone_number, customer_name, business_name, category, area, status, source) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$phone, $name, $bName, $cat, $area, $status, $source]);
        }
        echo json_encode(["success" => true]);
        exit;
    }

    if ($method === 'DELETE') {
        $parts = explode('/', trim($uri, '/'));
        $id = end($parts);
        if (!is_numeric($id)) $id = $_GET['id'] ?? 0;
        if ($db && $id) {
            $db->prepare("DELETE FROM leads WHERE id = ?")->execute([(int)$id]);
        }
        echo json_encode(["success" => true]);
        exit;
    }

    if ($method === 'PUT') {
        $body = getJsonInput();
        $id = $body['id'] ?? 0;
        $status = trim($body['status'] ?? 'Contacted');
        if ($db && $id) {
            $db->prepare("UPDATE leads SET status = ? WHERE id = ?")->execute([$status, (int)$id]);
        }
        echo json_encode(["success" => true]);
        exit;
    }

    $leads = $db ? $db->query("SELECT * FROM leads ORDER BY id DESC LIMIT 200")->fetchAll() : [];
    echo json_encode(["leads" => $leads]);
    exit;
}

// Route 21: Delete Single Conversation (/api/dashboard/conversation - Superadmin Only)
if (strpos($uri, '/api/dashboard/conversation') !== false && $method === 'DELETE') {
    if (($currentUser['role'] ?? '') !== 'superadmin') {
        http_response_code(403);
        echo json_encode(["error" => "Only Superadmin can delete conversations."]);
        exit;
    }
    $phone = trim($_GET['phone'] ?? '');
    if ($db && $phone) {
        $clean = preg_replace('/[^0-9]/', '', $phone);
        $db->prepare("DELETE FROM messages WHERE phone_number = ? OR phone_number = ? OR REPLACE(phone_number, '+', '') = ?")->execute([$phone, '+' . $clean, $clean]);
        $db->prepare("DELETE FROM meta_conversations WHERE phone_number = ? OR REPLACE(phone_number, '+', '') = ?")->execute([$phone, $clean]);
    }
    echo json_encode(["success" => true]);
    exit;
}

// Route 22: Graph & Security Mock Endpoints for UI
if (strpos($uri, '/api/dashboard/graph/status') !== false) {
    echo json_encode(["status" => "online", "nodes" => 88, "edges" => 240]);
    exit;
}

if (strpos($uri, '/api/dashboard/security-events') !== false) {
    echo json_encode(["events" => []]);
    exit;
}

if (strpos($uri, '/api/dashboard/test-guard') !== false) {
    echo json_encode(["passed" => true, "reason" => "Input validated safely"]);
    exit;
}

if (strpos($uri, '/api/dashboard/behavior-segments') !== false) {
    echo json_encode(["segments" => [
        ["id" => "active", "title" => "Active Customers (24h Window)", "count" => 3],
        ["id" => "leads", "title" => "New CRM Prospects", "count" => 88]
    ]]);
    exit;
}

// Helper for Meta Graph API Calls (Calling API & Settings)
function callMetaGraphApi($url, $token, $httpMethod = 'GET', $payload = null) {
    $ch = curl_init($url);
    $headers = ["Authorization: Bearer {$token}"];
    if ($httpMethod === 'POST') {
        $headers[] = "Content-Type: application/json";
        curl_setopt($ch, CURLOPT_POST, 1);
        if ($payload !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, is_string($payload) ? $payload : json_encode($payload));
        }
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 12);
    $res = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    return [$code, $res, $err];
}

// Route 23: Calling Status & Enable (/api/dashboard/calling/status, /api/dashboard/calling/enable)
if (strpos($uri, '/api/dashboard/calling/status') !== false) {
    $metaToken = $env['WHATSAPP_TOKEN'] ?? '';
    $phoneId = $env['WHATSAPP_PHONE_NUMBER_ID'] ?? '';
    if (empty($metaToken) || empty($phoneId)) {
        echo json_encode(["success" => false, "configured" => false, "error" => "WHATSAPP_TOKEN or WHATSAPP_PHONE_NUMBER_ID missing in .env"]);
        exit;
    }
    list($code, $res, $err) = callMetaGraphApi("https://graph.facebook.com/v21.0/{$phoneId}/settings", $metaToken, 'GET');
    $decoded = json_decode($res, true);
    echo json_encode([
        "success" => ($code >= 200 && $code < 300),
        "configured" => true,
        "phone_number_id" => $phoneId,
        "http_code" => $code,
        "settings" => $decoded,
        "calling_status" => $decoded['calling']['status'] ?? 'UNKNOWN',
        "error" => $decoded['error']['message'] ?? $err
    ]);
    exit;
}

if (strpos($uri, '/api/dashboard/calling/enable') !== false && $method === 'POST') {
    $metaToken = $env['WHATSAPP_TOKEN'] ?? '';
    $phoneId = $env['WHATSAPP_PHONE_NUMBER_ID'] ?? '';
    if (empty($metaToken) || empty($phoneId)) {
        echo json_encode(["success" => false, "error" => "WHATSAPP_TOKEN or WHATSAPP_PHONE_NUMBER_ID missing"]);
        exit;
    }
    list($code, $res, $err) = callMetaGraphApi(
        "https://graph.facebook.com/v21.0/{$phoneId}/settings",
        $metaToken,
        'POST',
        ["calling" => ["status" => "ENABLED"]]
    );
    $decoded = json_decode($res, true);
    echo json_encode([
        "success" => ($code >= 200 && $code < 300),
        "http_code" => $code,
        "response" => $decoded,
        "error" => $decoded['error']['message'] ?? $err
    ]);
    exit;
}

// Route 24: Call Actions (pre_accept, accept, reject, terminate) (/api/dashboard/calls/action)
if (strpos($uri, '/api/dashboard/calls/action') !== false && $method === 'POST') {
    $body = getJsonInput();
    $callId = trim($body['call_id'] ?? '');
    $action = strtolower(trim($body['action'] ?? ''));
    $sdp = $body['sdp'] ?? '';

    $metaToken = $env['WHATSAPP_TOKEN'] ?? '';
    $phoneId = $env['WHATSAPP_PHONE_NUMBER_ID'] ?? '';

    if (empty($callId) || !in_array($action, ['pre_accept', 'accept', 'reject', 'terminate'])) {
        echo json_encode(["success" => false, "error" => "Valid call_id and action (pre_accept/accept/reject/terminate) required"]);
        exit;
    }

    $payload = [
        "messaging_product" => "whatsapp",
        "call_id" => $callId,
        "action" => $action
    ];
    if (in_array($action, ['pre_accept', 'accept']) && !empty($sdp)) {
        $payload["session"] = ["sdp_type" => "answer", "sdp" => $sdp];
    }

    $code = 0; $res = ''; $err = '';
    if (!empty($metaToken) && !empty($phoneId)) {
        list($code, $res, $err) = callMetaGraphApi("https://graph.facebook.com/v21.0/{$phoneId}/calls", $metaToken, 'POST', $payload);
    }

    if ($db) {
        $newStatus = $action === 'accept' ? 'answered' : ($action === 'pre_accept' ? 'pre_accepted' : ($action === 'reject' ? 'rejected' : 'completed'));
        if (in_array($newStatus, ['rejected', 'completed'])) {
            $db->prepare("UPDATE call_logs SET status = ?, ended_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE call_id = ?")->execute([$newStatus, $callId]);
        } else {
            $db->prepare("UPDATE call_logs SET status = ?, sdp_answer = CASE WHEN ? != '' THEN ? ELSE sdp_answer END, updated_at = CURRENT_TIMESTAMP WHERE call_id = ?")->execute([$newStatus, $sdp, $sdp, $callId]);
        }
    }

    $decoded = json_decode($res, true);
    echo json_encode([
        "success" => ($code >= 200 && $code < 300) || empty($metaToken),
        "http_code" => $code,
        "action" => $action,
        "response" => $decoded,
        "error" => $decoded['error']['message'] ?? $err
    ]);
    exit;
}

// Route 25: Outbound WhatsApp Call (/api/dashboard/calls/outbound)
if (strpos($uri, '/api/dashboard/calls/outbound') !== false && $method === 'POST') {
    $body = getJsonInput();
    $to = preg_replace('/[^0-9]/', '', $body['to'] ?? '');
    $sdp = $body['sdp'] ?? '';
    $callerName = trim($body['caller_name'] ?? 'Customer');

    $metaToken = $env['WHATSAPP_TOKEN'] ?? '';
    $phoneId = $env['WHATSAPP_PHONE_NUMBER_ID'] ?? '';

    if (empty($to) || empty($sdp)) {
        echo json_encode(["success" => false, "error" => "Recipient phone (to) and WebRTC SDP offer (sdp) are required"]);
        exit;
    }

    $payload = [
        "messaging_product" => "whatsapp",
        "to" => $to,
        "action" => "connect",
        "session" => ["sdp_type" => "offer", "sdp" => $sdp]
    ];

    list($code, $res, $err) = callMetaGraphApi("https://graph.facebook.com/v21.0/{$phoneId}/calls", $metaToken, 'POST', $payload);
    $decoded = json_decode($res, true);
    $callId = $decoded['calls'][0]['id'] ?? ('out_' . time() . '_' . rand(100, 999));

    if ($db && $code >= 200 && $code < 300) {
        $db->prepare("INSERT INTO call_logs (call_id, phone_number, caller_name, direction, status, sdp_offer, raw_payload) VALUES (?, ?, ?, 'outbound', 'ringing', ?, ?)")
           ->execute([$callId, $to, $callerName, $sdp, $res]);
        $db->prepare("INSERT INTO messages (phone_number, sender_name, message, direction, channel, status, raw_payload) VALUES (?, 'Support Agent', '📞 [Outbound WhatsApp Call]', 'outbound', 'meta_whatsapp_call', 'sent', ?)")
           ->execute([$to, $res]);
    }

    echo json_encode([
        "success" => ($code >= 200 && $code < 300),
        "call_id" => $callId,
        "http_code" => $code,
        "response" => $decoded,
        "error" => $decoded['error']['message'] ?? $err
    ]);
    exit;
}

// Route 26: Request Call Permission (/api/dashboard/calls/permission)
if (strpos($uri, '/api/dashboard/calls/permission') !== false && $method === 'POST') {
    $body = getJsonInput();
    $to = preg_replace('/[^0-9]/', '', $body['to'] ?? '');
    $promptText = trim($body['text'] ?? 'May we call you on WhatsApp to discuss your printingtask order?');

    $metaToken = $env['WHATSAPP_TOKEN'] ?? '';
    $phoneId = $env['WHATSAPP_PHONE_NUMBER_ID'] ?? '';

    if (empty($to) || empty($metaToken) || empty($phoneId)) {
        echo json_encode(["success" => false, "error" => "Missing recipient or Meta credentials"]);
        exit;
    }

    $payload = [
        "messaging_product" => "whatsapp",
        "recipient_type" => "individual",
        "to" => $to,
        "type" => "interactive",
        "interactive" => [
            "type" => "call_permission_request",
            "action" => ["name" => "call_permission_request"],
            "body" => ["text" => $promptText]
        ]
    ];

    list($code, $res, $err) = callMetaGraphApi("https://graph.facebook.com/v21.0/{$phoneId}/messages", $metaToken, 'POST', $payload);
    $decoded = json_decode($res, true);

    if ($db && $code >= 200 && $code < 300) {
        $db->prepare("INSERT INTO messages (phone_number, sender_name, message, direction, channel, status, raw_payload) VALUES (?, 'Support Agent', '📞 [Sent WhatsApp Call Permission Request]', 'outbound', 'meta_whatsapp', 'sent', ?)")
           ->execute([$to, $res]);
    }

    echo json_encode([
        "success" => ($code >= 200 && $code < 300),
        "http_code" => $code,
        "response" => $decoded,
        "error" => $decoded['error']['message'] ?? $err
    ]);
    exit;
}

// Route 27: List Call Logs & Active Ringing Call (/api/dashboard/calls)
if (strpos($uri, '/api/dashboard/calls') !== false && $method === 'GET') {
    $calls = [];
    $activeRinging = null;
    if ($db) {
        $calls = $db->query("SELECT * FROM call_logs ORDER BY id DESC LIMIT 50")->fetchAll();
        $twoMinAgo = gmdate('Y-m-d H:i:s', time() - 120);
        $rStmt = $db->prepare("SELECT * FROM call_logs WHERE status = 'ringing' AND direction = 'inbound' AND started_at >= ? ORDER BY id DESC LIMIT 1");
        $rStmt->execute([$twoMinAgo]);
        $activeRinging = $rStmt->fetch() ?: null;
    }
    echo json_encode([
        "calls" => $calls,
        "active_ringing" => $activeRinging ?: null
    ]);
    exit;
}

// Route 28: Official Meta WhatsApp Templates (GET list with status, POST create on Meta, DELETE) (/api/dashboard/meta-templates)
if (strpos($uri, '/api/dashboard/meta-templates') !== false) {
    $metaToken = $env['WHATSAPP_TOKEN'] ?? '';
    $wabaId = $env['WHATSAPP_WABA_ID'] ?? '1554115966471758';
    if (empty($metaToken)) {
        echo json_encode(["success" => false, "templates" => [], "error" => "WHATSAPP_TOKEN not set"]);
        exit;
    }

    if ($method === 'POST') {
        $body = getJsonInput();
        $rawName = strtolower(trim($body['name'] ?? ($body['title'] ?? '')));
        $tplName = preg_replace('/[^a-z0-9_]+/', '_', $rawName);
        $tplName = trim($tplName, '_');
        if (empty($tplName)) $tplName = 'custom_template_' . time();

        $category = strtoupper(trim($body['category'] ?? 'UTILITY'));
        if (!in_array($category, ['MARKETING', 'UTILITY', 'AUTHENTICATION'])) {
            $category = 'UTILITY';
        }
        $language = trim($body['language'] ?? 'en_US');
        $bodyText = trim($body['body_text'] ?? ($body['content'] ?? ''));

        if (empty($bodyText)) {
            echo json_encode(["success" => false, "error" => "Template message text is required"]);
            exit;
        }

        // Convert {{name}} / {{phone}} style placeholders into {{1}}, {{2}} for Meta
        $varIdx = 0;
        $examples = [];
        $metaBodyText = preg_replace_callback('/\{\{([^}]+)\}\}/', function($m) use (&$varIdx, &$examples) {
            $varIdx++;
            $key = strtolower(trim($m[1]));
            if (is_numeric($key)) {
                $examples[] = "Sample";
                return "{{" . $key . "}}";
            }
            $examples[] = ($key === 'phone') ? '919826012345' : (($key === 'service') ? 'Flex Banner' : 'Customer');
            return "{{" . $varIdx . "}}";
        }, $bodyText);

        $bodyComponent = [
            "type" => "BODY",
            "text" => $metaBodyText
        ];
        if (!empty($examples)) {
            $bodyComponent["example"] = ["body_text" => [$examples]];
        }

        $payload = [
            "name" => $tplName,
            "language" => $language,
            "category" => $category,
            "components" => [$bodyComponent]
        ];

        list($code, $res, $err) = callMetaGraphApi(
            "https://graph.facebook.com/v21.0/{$wabaId}/message_templates",
            $metaToken,
            'POST',
            $payload
        );
        $decoded = json_decode($res, true);
        echo json_encode([
            "success" => ($code >= 200 && $code < 300),
            "http_code" => $code,
            "name" => $tplName,
            "status" => $decoded['status'] ?? ($code >= 200 && $code < 300 ? 'PENDING' : 'FAILED'),
            "id" => $decoded['id'] ?? null,
            "response" => $decoded,
            "error" => $decoded['error']['error_user_msg'] ?? ($decoded['error']['message'] ?? $err)
        ]);
        exit;
    }

    if ($method === 'DELETE') {
        $tplName = trim($_GET['name'] ?? '');
        if (empty($tplName)) {
            echo json_encode(["success" => false, "error" => "Template name required"]);
            exit;
        }
        $ch = curl_init("https://graph.facebook.com/v21.0/{$wabaId}/message_templates?name=" . urlencode($tplName));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Bearer {$metaToken}"]);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "DELETE");
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        $res = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $decoded = json_decode($res, true);
        echo json_encode(["success" => ($code >= 200 && $code < 300), "response" => $decoded, "error" => $decoded['error']['message'] ?? '']);
        exit;
    }

    // GET: Return all Meta templates (including APPROVED, PENDING, REJECTED) + approved-only list
    list($code, $res, $err) = callMetaGraphApi(
        "https://graph.facebook.com/v21.0/{$wabaId}/message_templates?fields=id,name,status,language,category,components&limit=50",
        $metaToken,
        'GET'
    );
    $decoded = json_decode($res, true);
    $allTpls = $decoded['data'] ?? [];
    foreach ($allTpls as &$t) {
        $bText = '';
        foreach ($t['components'] ?? [] as $comp) {
            if (strtoupper($comp['type'] ?? '') === 'BODY') {
                $bText = $comp['text'] ?? '';
                break;
            }
        }
        $t['body_text'] = $bText;
    }
    $approved = array_values(array_filter($allTpls, function($t) {
        return strtoupper($t['status'] ?? '') === 'APPROVED';
    }));
    echo json_encode([
        "success" => ($code >= 200 && $code < 300),
        "waba_id" => $wabaId,
        "templates" => $approved,
        "all_templates" => $allTpls,
        "all_count" => count($allTpls),
        "error" => $decoded['error']['message'] ?? $err
    ]);
    exit;
}

// Route 29: Meta WhatsApp Product Catalog Manager (/api/dashboard/catalog*)
if (strpos($uri, '/api/dashboard/catalog/create') !== false && $method === 'POST') {
    $body = getJsonInput();
    $metaToken = $env['WHATSAPP_TOKEN'] ?? '';
    $bizId = $env['WHATSAPP_BUSINESS_ID'] ?? '441968921932721';
    $catName = trim($body['name'] ?? 'printingtask Print Catalog');
    if (empty($metaToken)) {
        echo json_encode(["success" => false, "error" => "WHATSAPP_TOKEN not set"]);
        exit;
    }
    list($code, $res, $err) = callMetaGraphApi(
        "https://graph.facebook.com/v21.0/{$bizId}/owned_product_catalogs",
        $metaToken,
        'POST',
        ["name" => $catName]
    );
    $decoded = json_decode($res, true);
    $newCatId = $decoded['id'] ?? '';
    if (!empty($newCatId)) {
        $env['WHATSAPP_CATALOG_ID'] = $newCatId;
        $content = "# WhatsApp CRM Environment Variables\n";
        foreach ($env as $k => $v) $content .= "{$k}={$v}\n";
        @file_put_contents($envPath, $content);
    }
    echo json_encode([
        "success" => ($code >= 200 && $code < 300),
        "catalog_id" => $newCatId,
        "response" => $decoded,
        "error" => $decoded['error']['error_user_msg'] ?? ($decoded['error']['message'] ?? $err)
    ]);
    exit;
}

if (strpos($uri, '/api/dashboard/catalog/product') !== false && $method === 'POST') {
    $body = getJsonInput();
    $metaToken = $env['WHATSAPP_TOKEN'] ?? '';
    $catalogId = trim($body['catalog_id'] ?? ($env['WHATSAPP_CATALOG_ID'] ?? ''));
    if (empty($metaToken) || empty($catalogId)) {
        echo json_encode(["success" => false, "error" => "Missing WHATSAPP_TOKEN or Catalog ID"]);
        exit;
    }
    $name = trim($body['name'] ?? '');
    $priceInr = (float)($body['price'] ?? 0);
    $pricePaise = (int)round($priceInr * 100);
    $desc = trim($body['description'] ?? 'Custom printing service by printingtask');
    $imageUrl = trim($body['image_url'] ?? 'https://windy-slateblue-lapwing-44.hostingersite.com/favicon.ico');
    $retailerId = trim($body['retailer_id'] ?? ('pt_' . time()));

    if (empty($name) || $pricePaise <= 0) {
        echo json_encode(["success" => false, "error" => "Product name and price (> 0) are required"]);
        exit;
    }

    $payload = [
        "retailer_id" => $retailerId,
        "name" => $name,
        "description" => $desc,
        "availability" => "in stock",
        "condition" => "new",
        "price" => $pricePaise,
        "currency" => "INR",
        "image_url" => $imageUrl,
        "url" => "https://windy-slateblue-lapwing-44.hostingersite.com/"
    ];

    list($code, $res, $err) = callMetaGraphApi(
        "https://graph.facebook.com/v21.0/{$catalogId}/products",
        $metaToken,
        'POST',
        $payload
    );
    $decoded = json_decode($res, true);
    echo json_encode([
        "success" => ($code >= 200 && $code < 300),
        "product_id" => $decoded['id'] ?? null,
        "response" => $decoded,
        "error" => $decoded['error']['error_user_msg'] ?? ($decoded['error']['message'] ?? $err)
    ]);
    exit;
}

if (strpos($uri, '/api/dashboard/catalog/send') !== false && $method === 'POST') {
    $body = getJsonInput();
    $to = preg_replace('/[^0-9]/', '', $body['to'] ?? '');
    $bodyText = trim($body['body_text'] ?? 'Check out our printingtask Catalog! Browse Visiting Cards, Flex Banners, Wedding Cards & more.');
    $metaToken = $env['WHATSAPP_TOKEN'] ?? '';
    $phoneId = $env['WHATSAPP_PHONE_NUMBER_ID'] ?? '';
    if (empty($to) || empty($metaToken) || empty($phoneId)) {
        echo json_encode(["success" => false, "error" => "Missing recipient or Meta credentials"]);
        exit;
    }
    $payload = [
        "messaging_product" => "whatsapp",
        "recipient_type" => "individual",
        "to" => $to,
        "type" => "interactive",
        "interactive" => [
            "type" => "catalog_message",
            "body" => ["text" => $bodyText],
            "footer" => ["text" => "printingtask Print Studio"]
        ]
    ];
    list($code, $res, $err) = callMetaGraphApi("https://graph.facebook.com/v21.0/{$phoneId}/messages", $metaToken, 'POST', $payload);
    $decoded = json_decode($res, true);
    if ($db && $code >= 200 && $code < 300) {
        $db->prepare("INSERT INTO messages (phone_number, sender_name, message, direction, channel, status, raw_payload) VALUES (?, 'Support Agent', '🛍️ [Sent WhatsApp Product Catalog]', 'outbound', 'meta_whatsapp', 'sent', ?)")
           ->execute([$to, $res]);
    }
    echo json_encode([
        "success" => ($code >= 200 && $code < 300),
        "response" => $decoded,
        "error" => $decoded['error']['error_user_msg'] ?? ($decoded['error']['message'] ?? $err)
    ]);
    exit;
}

if (strpos($uri, '/api/dashboard/catalog') !== false && $method === 'GET') {
    $metaToken = $env['WHATSAPP_TOKEN'] ?? '';
    $bizId = $env['WHATSAPP_BUSINESS_ID'] ?? '441968921932721';
    $savedCatId = $env['WHATSAPP_CATALOG_ID'] ?? '';
    if (empty($metaToken)) {
        echo json_encode(["success" => false, "catalogs" => [], "products" => [], "error" => "WHATSAPP_TOKEN not set"]);
        exit;
    }
    list($code, $res, $err) = callMetaGraphApi(
        "https://graph.facebook.com/v21.0/{$bizId}/owned_product_catalogs?fields=id,name,product_count",
        $metaToken,
        'GET'
    );
    $decoded = json_decode($res, true);
    $catalogs = $decoded['data'] ?? [];
    $activeCatId = $savedCatId ?: ($catalogs[0]['id'] ?? '');
    $products = [];
    $prodErr = '';
    if (!empty($activeCatId)) {
        list($pCode, $pRes, $pErr) = callMetaGraphApi(
            "https://graph.facebook.com/v21.0/{$activeCatId}/products?fields=id,retailer_id,name,price,currency,availability,image_url,description&limit=50",
            $metaToken,
            'GET'
        );
        $pDec = json_decode($pRes, true);
        $products = $pDec['data'] ?? [];
        $prodErr = $pDec['error']['message'] ?? $pErr;
    }
    echo json_encode([
        "success" => ($code >= 200 && $code < 300),
        "business_id" => $bizId,
        "active_catalog_id" => $activeCatId,
        "catalogs" => $catalogs,
        "products" => $products,
        "error" => $decoded['error']['message'] ?? ($prodErr ?: $err)
    ]);
    exit;
}

// ====================================================================
// Route 31: Team Users & Roles Management (/api/dashboard/users*)
// ====================================================================
if ($routePath === '/api/dashboard/users/update' && $method === 'POST') {
    if (($currentUser['role'] ?? '') !== 'superadmin') {
        http_response_code(403);
        echo json_encode(["success" => false, "error" => "Only Superadmin can update team accounts."]);
        exit;
    }
    $body = getJsonInput();
    $uid = (int)($body['id'] ?? 0);
    if (!$uid || !$db) {
        http_response_code(400);
        echo json_encode(["success" => false, "error" => "User ID required."]);
        exit;
    }

    $uStmt = $db->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
    $uStmt->execute([$uid]);
    $existing = $uStmt->fetch();
    if (!$existing) {
        http_response_code(404);
        echo json_encode(["success" => false, "error" => "User not found."]);
        exit;
    }

    $name = trim($body['name'] ?? $existing['name']);
    $email = strtolower(trim($body['email'] ?? $existing['email']));
    $phone = trim($body['phone'] ?? ($existing['phone'] ?? ''));
    $role = trim($body['role'] ?? $existing['role']);
    if (!in_array($role, ['superadmin', 'sales', 'designer', 'production', 'accounts', 'dispatch'], true)) {
        $role = $existing['role'];
    }
    $isAvail = isset($body['is_available']) ? ((bool)$body['is_available'] ? 1 : 0) : (int)$existing['is_available'];
    $maxOrders = isset($body['max_concurrent_orders']) ? max(1, (int)$body['max_concurrent_orders']) : (int)$existing['max_concurrent_orders'];
    $isActive = isset($body['is_active']) ? ((bool)$body['is_active'] ? 1 : 0) : (int)$existing['is_active'];
    $newPass = (string)($body['password'] ?? '');
    $now = dbUtcNow();

    if ($newPass !== '') {
        $hash = password_hash($newPass, PASSWORD_BCRYPT);
        $upd = $db->prepare("UPDATE users SET name = ?, email = ?, phone = ?, role = ?, is_available = ?, max_concurrent_orders = ?, is_active = ?, password_hash = ?, updated_at = ? WHERE id = ?");
        $upd->execute([$name, $email, $phone, $role, $isAvail, $maxOrders, $isActive, $hash, $now, $uid]);
    } else {
        $upd = $db->prepare("UPDATE users SET name = ?, email = ?, phone = ?, role = ?, is_available = ?, max_concurrent_orders = ?, is_active = ?, updated_at = ? WHERE id = ?");
        $upd->execute([$name, $email, $phone, $role, $isAvail, $maxOrders, $isActive, $now, $uid]);
    }

    $autoAssigned = [];
    if ($role === 'designer' && $isAvail === 1 && $isActive === 1) {
        $autoAssigned = wfTryAutoAssignWaitingDesignOrders($db, $env);
    }

    echo json_encode(["success" => true, "auto_assigned" => $autoAssigned]);
    exit;
}

if ($routePath === '/api/dashboard/users') {
    if ($method === 'POST') {
        if (($currentUser['role'] ?? '') !== 'superadmin') {
            http_response_code(403);
            echo json_encode(["success" => false, "error" => "Only Superadmin can create team accounts."]);
            exit;
        }
        $body = getJsonInput();
        $name = trim($body['name'] ?? '');
        $email = strtolower(trim($body['email'] ?? ''));
        $phone = trim($body['phone'] ?? '');
        $password = (string)($body['password'] ?? '');
        $role = trim($body['role'] ?? 'sales');
        $isAvail = isset($body['is_available']) ? ((bool)$body['is_available'] ? 1 : 0) : 1;
        $maxOrders = max(1, (int)($body['max_concurrent_orders'] ?? ($role === 'designer' ? 1 : 10)));

        if ($name === '' || $email === '' || strlen($password) < 4) {
            http_response_code(400);
            echo json_encode(["success" => false, "error" => "Name, Email, and Password (min 4 chars) are required."]);
            exit;
        }
        if (!in_array($role, ['superadmin', 'sales', 'designer', 'production', 'accounts', 'dispatch'], true)) {
            http_response_code(400);
            echo json_encode(["success" => false, "error" => "Invalid role."]);
            exit;
        }

        $dup = $db->prepare("SELECT COUNT(*) FROM users WHERE LOWER(email) = ?");
        $dup->execute([$email]);
        if ((int)$dup->fetchColumn() > 0) {
            http_response_code(409);
            echo json_encode(["success" => false, "error" => "Email already registered."]);
            exit;
        }

        $hash = password_hash($password, PASSWORD_BCRYPT);
        $ins = $db->prepare("INSERT INTO users (name, email, phone, password_hash, role, is_available, max_concurrent_orders, is_active) VALUES (?, ?, ?, ?, ?, ?, ?, 1)");
        $ins->execute([$name, $email, $phone, $hash, $role, $isAvail, $maxOrders]);
        $newId = (int)$db->lastInsertId();

        $autoAssigned = [];
        if ($role === 'designer' && $isAvail === 1) {
            $autoAssigned = wfTryAutoAssignWaitingDesignOrders($db, $env);
        }

        echo json_encode(["success" => true, "id" => $newId, "auto_assigned" => $autoAssigned]);
        exit;
    }

    if ($method === 'DELETE') {
        if (($currentUser['role'] ?? '') !== 'superadmin') {
            http_response_code(403);
            echo json_encode(["success" => false, "error" => "Only Superadmin can delete users."]);
            exit;
        }
        $uid = (int)($_GET['id'] ?? 0);
        if ($uid === (int)$currentUser['id']) {
            http_response_code(400);
            echo json_encode(["success" => false, "error" => "You cannot delete your own logged-in account."]);
            exit;
        }
        if ($uid && $db) {
            @$db->prepare("DELETE FROM user_sessions WHERE user_id = ?")->execute([$uid]);
            $db->prepare("DELETE FROM users WHERE id = ?")->execute([$uid]);
        }
        echo json_encode(["success" => true]);
        exit;
    }

    $roleFilter = trim($_GET['role'] ?? '');
    $users = getUsersWithWorkload($db, $roleFilter ?: null);
    echo json_encode(["users" => $users]);
    exit;
}

// ====================================================================
// Route 32: Printing Order Workflow Pipeline (/api/dashboard/orders*)
// ====================================================================
if ($routePath === '/api/dashboard/orders/history' && $method === 'GET') {
    $orderId = (int)($_GET['order_id'] ?? 0);
    $order = getOrderById($db, $orderId);
    if (!$order) {
        http_response_code(404);
        echo json_encode(["success" => false, "error" => "Order not found."]);
        exit;
    }
    if (!canUserAccessOrder($currentUser, $order)) {
        http_response_code(403);
        echo json_encode(["success" => false, "error" => "Access denied to this order history."]);
        exit;
    }
    $hStmt = $db->prepare("SELECT * FROM order_stage_history WHERE order_id = ? ORDER BY id ASC");
    $hStmt->execute([$orderId]);
    echo json_encode([
        "success" => true,
        "order" => $order,
        "history" => $hStmt->fetchAll()
    ]);
    exit;
}

if ($routePath === '/api/dashboard/orders/create' && $method === 'POST') {
    $body = getJsonInput();
    list($ok, $msg, $order) = wfCreateOrder($db, $body, $currentUser, $env);
    if (!$ok) http_response_code(400);
    echo json_encode(["success" => $ok, "message" => $msg, "error" => $ok ? '' : $msg, "order" => $order]);
    exit;
}

if ($routePath === '/api/dashboard/orders/approve' && $method === 'POST') {
    $body = getJsonInput();
    $orderId = (int)($body['order_id'] ?? 0);
    $designerId = !empty($body['designer_id']) ? (int)$body['designer_id'] : null;
    $notify = !isset($body['notify_customer']) || (bool)$body['notify_customer'];
    list($ok, $msg, $order) = wfApproveOrder($db, $orderId, $currentUser, $env, $designerId, $notify);
    if (!$ok) http_response_code(400);
    echo json_encode(["success" => $ok, "message" => $msg, "error" => $ok ? '' : $msg, "order" => $order]);
    exit;
}

if ($routePath === '/api/dashboard/orders/reject' && $method === 'POST') {
    if (!in_array($currentUser['role'] ?? '', ['superadmin', 'sales'], true)) {
        http_response_code(403);
        echo json_encode(["success" => false, "error" => "Only Sales Executive or Superadmin can reject orders."]);
        exit;
    }
    $body = getJsonInput();
    $orderId = (int)($body['order_id'] ?? 0);
    $reason = trim($body['reason'] ?? 'Order declined by Sales/Admin');
    $order = getOrderById($db, $orderId);
    if (!$order) {
        http_response_code(404);
        echo json_encode(["success" => false, "error" => "Order not found."]);
        exit;
    }
    $now = dbUtcNow();
    $db->prepare("UPDATE orders SET stage = 'rejected', updated_at = ? WHERE id = ?")->execute([$now, $orderId]);
    wfLogStageHistory($db, $orderId, $order['stage'], 'rejected', 'order_rejected', $currentUser, null, $reason);
    wfSyncContactStageTag($db, $order['phone_number'], 'Rejected', $currentUser['name'], null);

    if (!empty($body['notify_customer'])) {
        $msgText = "❌ Hi {$order['customer_name']}, update on order *{$order['order_code']}* ({$order['title']}): {$reason}";
        list($sentOk, $apiRes) = wfSendWhatsAppText($order['phone_number'], $msgText, $env);
        wfRecordOutboundMessage($db, $order['phone_number'], "{$currentUser['name']} (Sales)", $msgText, $sentOk, $apiRes, (int)$currentUser['id'], $currentUser['role'], $orderId);
    }

    echo json_encode(["success" => true, "message" => "Order marked rejected.", "order" => getOrderById($db, $orderId)]);
    exit;
}

if ($routePath === '/api/dashboard/orders/assign' && $method === 'POST') {
    if (!in_array($currentUser['role'] ?? '', ['superadmin', 'sales'], true)) {
        http_response_code(403);
        echo json_encode(["success" => false, "error" => "Only Sales Executive or Superadmin can assign or reassign staff."]);
        exit;
    }
    $body = getJsonInput();
    $orderId = (int)($body['order_id'] ?? 0);
    $assignRole = trim($body['role'] ?? 'designer');
    $targetUserId = (int)($body['user_id'] ?? 0);
    $notes = trim($body['notes'] ?? '');
    $order = getOrderById($db, $orderId);

    $colMap = [
        'sales' => 'assigned_sales_id',
        'designer' => 'assigned_designer_id',
        'production' => 'assigned_production_id',
        'accounts' => 'assigned_accounts_id',
        'dispatch' => 'assigned_dispatch_id'
    ];
    if (!$order || !$targetUserId || !isset($colMap[$assignRole])) {
        http_response_code(400);
        echo json_encode(["success" => false, "error" => "Valid Order ID, Department Role, and User ID are required."]);
        exit;
    }
    if (($order['stage'] ?? '') === 'completed') {
        http_response_code(400);
        echo json_encode(["success" => false, "error" => "Completed orders are locked and cannot be reassigned. Please create a new printing order instead."]);
        exit;
    }
    $tStmt = $db->prepare("SELECT * FROM users WHERE id = ? AND is_active = 1 LIMIT 1");
    $tStmt->execute([$targetUserId]);
    $targetUser = $tStmt->fetch();
    if (!$targetUser) {
        http_response_code(404);
        echo json_encode(["success" => false, "error" => "Selected staff user not found or inactive."]);
        exit;
    }

    $stageMap = [
        'sales' => 'pending_approval',
        'designer' => 'designing',
        'production' => 'production',
        'accounts' => 'accounts',
        'dispatch' => 'dispatch'
    ];

    $col = $colMap[$assignRole];
    $oldStage = $order['stage'];
    $oldDesignerId = $order['assigned_designer_id'] ?? null;
    $newStage = $oldStage;
    if (!empty($body['move_stage']) || ($assignRole === 'designer' && in_array($oldStage, ['pending_approval', 'waiting_designer', 'rejected'], true))) {
        $newStage = $stageMap[$assignRole] ?? $oldStage;
    }

    $now = dbUtcNow();
    if ($oldStage === 'completed' && $newStage !== 'completed') {
        $db->prepare("UPDATE orders SET {$col} = ?, stage = ?, completed_at = NULL, updated_at = ? WHERE id = ?")->execute([$targetUserId, $newStage, $now, $orderId]);
    } else {
        $db->prepare("UPDATE orders SET {$col} = ?, stage = ?, updated_at = ? WHERE id = ?")->execute([$targetUserId, $newStage, $now, $orderId]);
    }

    $histNote = "Assigned {$assignRole} -> {$targetUser['name']}" . ($notes !== '' ? " | {$notes}" : '');
    wfLogStageHistory($db, $orderId, $oldStage, $newStage, 'manual_reassigned', $currentUser, $targetUserId, $histNote);
    $stMeta = getOrderStageMeta($newStage);
    wfSyncContactStageTag($db, $order['phone_number'], $stMeta['short_label'], $targetUser['name'], $newStage === 'completed' ? false : true);

    if (!empty($body['notify_customer'])) {
        $msgText = '';
        if ($newStage === 'designing') {
            $fallback = "✅ Hi {{name}}, your printing order *{{order_code}}* ({{title}}) has been assigned to our designer *{{designer_name}}*!";
            $msgText = wfRenderTemplate($db, 'designing', [
                'name' => $order['customer_name'],
                'order_code' => $order['order_code'],
                'title' => $order['title'],
                'designer_name' => $targetUser['name']
            ], $fallback);
        } elseif ($newStage === 'production') {
            $fallback = "🖨️ Hi {{name}}, your order *{{order_code}}* ({{title}}) has been assigned to our Printing & Production specialist *{$targetUser['name']}*.";
            $msgText = wfRenderTemplate($db, 'production', [
                'name' => $order['customer_name'],
                'order_code' => $order['order_code'],
                'title' => $order['title']
            ], $fallback);
        } elseif ($newStage === 'accounts') {
            $msgText = "🧾 Hi {$order['customer_name']}, your order *{$order['order_code']}* ({$order['title']}) is with our Accounts specialist *{$targetUser['name']}* for billing.";
        } elseif ($newStage === 'dispatch') {
            $msgText = "🚚 Hi {$order['customer_name']}, your order *{$order['order_code']}* ({$order['title']}) has been assigned to *{$targetUser['name']}* (Dispatch Team) for delivery/handover.";
        } else {
            $msgText = "👤 Hi {$order['customer_name']}, your printing order *{$order['order_code']}* ({$order['title']}) is being handled by *{$targetUser['name']}* (" . ucfirst($assignRole) . ").";
        }
        if ($notes !== '') {
            $msgText .= "\n\n📝 Note: {$notes}";
        }
        list($sentOk, $apiRes) = wfSendWhatsAppText($order['phone_number'], $msgText, $env);
        wfRecordOutboundMessage($db, $order['phone_number'], "{$currentUser['name']} (Reassigned)", $msgText, $sentOk, $apiRes, (int)$currentUser['id'], $currentUser['role'], $orderId);
    }

    $autoAssigned = [];
    if (in_array($oldStage, ['designing', 'design_approval_sent'], true) && (!in_array($newStage, ['designing', 'design_approval_sent'], true) || (int)$oldDesignerId !== $targetUserId)) {
        $autoAssigned = wfTryAutoAssignWaitingDesignOrders($db, $env);
    }

    echo json_encode([
        "success" => true,
        "message" => "Assigned to {$targetUser['name']} ({$stMeta['short_label']}).",
        "order" => getOrderById($db, $orderId),
        "auto_assigned_next" => $autoAssigned
    ]);
    exit;
}

if ($routePath === '/api/dashboard/orders/update' && $method === 'POST') {
    if (!in_array($currentUser['role'] ?? '', ['superadmin', 'sales'], true)) {
        http_response_code(403);
        echo json_encode(["success" => false, "error" => "Only Sales Executive or Superadmin can edit orders."]);
        exit;
    }
    $body = getJsonInput();
    list($ok, $msg, $order) = wfUpdateOrder($db, (int)($body['order_id'] ?? 0), $body, $currentUser, $env);
    if (!$ok) http_response_code(400);
    echo json_encode(["success" => $ok, "message" => $msg, "error" => $ok ? '' : $msg, "order" => $order]);
    exit;
}

if ($routePath === '/api/dashboard/orders/send-status' && $method === 'POST') {
    $body = getJsonInput();
    $orderId = (int)($body['order_id'] ?? 0);
    $phone = trim($body['phone'] ?? '');
    $lang = trim($body['lang'] ?? 'en');
    $order = $orderId ? getOrderById($db, $orderId) : ($phone !== '' ? getLatestOrderForPhone($db, $phone) : null);
    if (!$order) {
        http_response_code(404);
        echo json_encode(["success" => false, "error" => "No active or past order found for this customer."]);
        exit;
    }
    if (!canUserAccessOrder($currentUser, $order)) {
        http_response_code(403);
        echo json_encode(["success" => false, "error" => "Access denied to send status for this order."]);
        exit;
    }
    $statusText = wfBuildOrderStatusSummary($order, $lang);
    $sendViaMeta = !isset($body['send_via_meta']) || (bool)$body['send_via_meta'];
    $sentOk = true;
    $apiRes = 'Sent locally';
    if ($sendViaMeta) {
        list($sentOk, $apiRes) = wfSendWhatsAppText($order['phone_number'], $statusText, $env);
    }
    wfRecordOutboundMessage($db, $order['phone_number'], "{$currentUser['name']} (Order Status)", $statusText, $sentOk, $apiRes, (int)($currentUser['id'] ?? 0) ?: null, $currentUser['role'] ?? 'system', (int)$order['id']);
    echo json_encode(["success" => true, "message" => $statusText, "meta_sent" => $sentOk, "api_response" => $apiRes, "order" => $order]);
    exit;
}

if ($routePath === '/api/dashboard/orders/send-design-approval' && $method === 'POST') {
    $body = getJsonInput();
    list($ok, $msg, $order) = wfSendDesignApproval($db, (int)($body['order_id'] ?? 0), $currentUser, $env, trim($body['message'] ?? ''), trim($body['design_file_url'] ?? ''));
    if (!$ok) http_response_code(400);
    echo json_encode(["success" => $ok, "message" => $msg, "error" => $ok ? '' : $msg, "order" => $order]);
    exit;
}

if ($routePath === '/api/dashboard/orders/approve-design' && $method === 'POST') {
    $body = getJsonInput();
    list($ok, $msg, $order) = wfApproveDesignToProduction($db, (int)($body['order_id'] ?? 0), $currentUser, $env, trim($body['notes'] ?? ''));
    if (!$ok) http_response_code(400);
    echo json_encode(["success" => $ok, "message" => $msg, "error" => $ok ? '' : $msg, "order" => $order]);
    exit;
}

if ($routePath === '/api/dashboard/orders/production-complete' && $method === 'POST') {
    $body = getJsonInput();
    $notify = !isset($body['notify_customer']) || (bool)$body['notify_customer'];
    list($ok, $msg, $order) = wfCompleteProductionToAccounts($db, (int)($body['order_id'] ?? 0), $currentUser, $env, trim($body['notes'] ?? ''), $notify);
    if (!$ok) http_response_code(400);
    echo json_encode(["success" => $ok, "message" => $msg, "error" => $ok ? '' : $msg, "order" => $order]);
    exit;
}

if ($routePath === '/api/dashboard/orders/send-bill' && $method === 'POST') {
    $body = getJsonInput();
    list($ok, $msg, $order) = wfSendBillToDispatch($db, (int)($body['order_id'] ?? 0), $currentUser, $env, $body);
    if (!$ok) http_response_code(400);
    echo json_encode(["success" => $ok, "message" => $msg, "error" => $ok ? '' : $msg, "order" => $order]);
    exit;
}

if ($routePath === '/api/dashboard/orders/dispatch-handover' && $method === 'POST') {
    $body = getJsonInput();
    list($ok, $msg, $order) = wfDispatchAndComplete($db, (int)($body['order_id'] ?? 0), $currentUser, $env, $body);
    if (!$ok) http_response_code(400);
    echo json_encode(["success" => $ok, "message" => $msg, "error" => $ok ? '' : $msg, "order" => $order]);
    exit;
}

if ($routePath === '/api/dashboard/orders' && $method === 'GET') {
    if (!$db) {
        echo json_encode(["orders" => [], "stage_counts" => [], "free_designers" => []]);
        exit;
    }
    $stmt = $db->query("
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
        ORDER BY o.id DESC
        LIMIT 250
    ");
    $rows = $stmt ? $stmt->fetchAll() : [];
    $visible = [];
    $stageCounts = [
        'pending_approval' => 0,
        'waiting_designer' => 0,
        'designing' => 0,
        'design_approval_sent' => 0,
        'production' => 0,
        'accounts' => 0,
        'dispatch' => 0,
        'completed' => 0,
        'rejected' => 0
    ];

    foreach ($rows as $row) {
        $ord = enrichOrderRow($row);
        if (!canUserAccessOrder($currentUser, $ord)) continue;
        $visible[] = $ord;
        $st = $ord['stage'];
        if (isset($stageCounts[$st])) $stageCounts[$st]++;
    }

    $designers = in_array($currentUser['role'], ['superadmin', 'sales'], true) ? getUsersWithWorkload($db, 'designer') : [];

    echo json_encode([
        "orders" => $visible,
        "stage_counts" => $stageCounts,
        "free_designers" => $designers
    ]);
    exit;
}

// Route 30: Streaming Media Proxy for Customer >10MB Attachments (/api/dashboard/media-proxy)
if (strpos($uri, '/api/dashboard/media-proxy') !== false) {
    $mediaId = preg_replace('/[^a-zA-Z0-9_-]/', '', $_GET['id'] ?? '');
    $origName = basename($_GET['name'] ?? 'file');
    $forceDownload = !empty($_GET['download']);
    $metaToken = $env['WHATSAPP_TOKEN'] ?? '';

    if (empty($mediaId)) {
        http_response_code(400);
        echo json_encode(["success" => false, "error" => "Media ID is required"]);
        exit;
    }

    $cacheDir = __DIR__ . '/uploads';
    if (!is_dir($cacheDir)) @mkdir($cacheDir, 0755, true);
    $safeName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $origName ?: 'file');
    $cacheFile = $cacheDir . '/proxy_' . $mediaId . '_' . $safeName;

    if (!file_exists($cacheFile) || filesize($cacheFile) === 0) {
        if (empty($metaToken)) {
            http_response_code(500);
            echo json_encode(["success" => false, "error" => "WHATSAPP_TOKEN not configured"]);
            exit;
        }
        @set_time_limit(0);

        $ch = curl_init("https://graph.facebook.com/v21.0/{$mediaId}");
        curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Bearer {$metaToken}"]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        $metaRes = curl_exec($ch);
        $metaCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        $metaData = json_decode($metaRes, true);
        $downloadUrl = $metaData['url'] ?? '';
        if ($metaCode !== 200 || empty($downloadUrl)) {
            http_response_code(502);
            echo json_encode(["success" => false, "error" => "Failed to resolve Meta media URL ({$metaCode})"]);
            exit;
        }

        $fp = @fopen($cacheFile, 'wb');
        if (!$fp) {
            http_response_code(500);
            echo json_encode(["success" => false, "error" => "Cannot open cache file for writing"]);
            exit;
        }

        $ch2 = curl_init($downloadUrl);
        curl_setopt($ch2, CURLOPT_HTTPHEADER, ["Authorization: Bearer {$metaToken}", "User-Agent: printingtask-proxy/1.0"]);
        curl_setopt($ch2, CURLOPT_FILE, $fp);
        curl_setopt($ch2, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch2, CURLOPT_TIMEOUT, 300);
        curl_exec($ch2);
        $dlCode = curl_getinfo($ch2, CURLINFO_HTTP_CODE);
        curl_close($ch2);
        @fclose($fp);

        if ($dlCode !== 200 || !file_exists($cacheFile) || filesize($cacheFile) === 0) {
            @unlink($cacheFile);
            http_response_code(502);
            echo json_encode(["success" => false, "error" => "Failed to download media bytes from Meta ({$dlCode})"]);
            exit;
        }
    }

    $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
    $mimeMap = [
        'pdf' => 'application/pdf',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
        'mp4' => 'video/mp4',
        'ogg' => 'audio/ogg',
        'mp3' => 'audio/mpeg',
        'txt' => 'text/plain',
        'csv' => 'text/csv',
        'zip' => 'application/zip'
    ];
    $mime = $mimeMap[$ext] ?? (@mime_content_type($cacheFile) ?: 'application/octet-stream');

    while (ob_get_level()) ob_end_clean();
    header('Content-Type: ' . $mime);
    header('Content-Disposition: ' . ($forceDownload ? 'attachment' : 'inline') . '; filename="' . addslashes($origName) . '"');
    header('Content-Length: ' . filesize($cacheFile));
    header('Accept-Ranges: bytes');
    header('Cache-Control: private, max-age=86400');
    readfile($cacheFile);
    exit;
}

// Fallback
echo json_encode(["status" => "ok", "engine" => "Hostinger CRM Engine"]);
exit;
