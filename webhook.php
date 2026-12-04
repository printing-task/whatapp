<?php
// ====================================================================
// Meta WhatsApp Cloud API Webhook Handler & Bot Engine (Hostinger)
// ====================================================================

$envFile = __DIR__ . '/.env';
$storageDir = __DIR__ . '/storage';
if (!is_dir($storageDir)) @mkdir($storageDir, 0755, true);
if (!file_exists($storageDir . '/.htaccess')) {
    @file_put_contents($storageDir . '/.htaccess', "Order allow,deny\nDeny from all\n");
}
$dbPath = $storageDir . '/whatsapp_crm.db';
if (!file_exists($dbPath) && file_exists(__DIR__ . '/whatsapp_messages.db')) {
    @copy(__DIR__ . '/whatsapp_messages.db', $dbPath);
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/workflow.php';

$env = loadAppEnv($envFile);
$verifyToken = $env['WHATSAPP_VERIFY_TOKEN'] ?? ($env['VERIFY_TOKEN'] ?? 'whatsapp_groq_bot_secret_123');

// 3. Smart Printingtask Order-Aware AI / Fallback Logic
function getAiResponse($userPrompt, $apiKey, $model = 'llama-3.3-70b-versatile', $latestOrder = null, $orderContextText = '') {
    $ctxBlock = trim((string)$orderContextText);
    if ($ctxBlock === '' && is_array($latestOrder) && !empty($latestOrder['order_code'])) {
        $ctxBlock = wfBuildAiOrderContext(null, '', $latestOrder);
    }

    // If Groq API key is configured, call Groq
    if (!empty($apiKey) && strpos($apiKey, 'gsk_your') === false) {
        $ch = curl_init("https://api.groq.com/openai/v1/chat/completions");
        $systemPrompt = wfBuildAiSystemPrompt($ctxBlock, 'webhook');

        $payload = json_encode([
            "model" => $model,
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
            if (!empty($reply)) return $reply;
        }
    }

    return wfBuildRuleBasedAiReply($userPrompt, $latestOrder);
}

// 4. Send Message via Meta WhatsApp Cloud API
function sendMetaWhatsAppMessage($recipient, $text, $token, $phoneId) {
    if (empty($token) || empty($phoneId)) return [false, "Missing Token or Phone ID"];

    $url = "https://graph.facebook.com/v21.0/{$phoneId}/messages";
    $payload = json_encode([
        "messaging_product" => "whatsapp",
        "recipient_type" => "individual",
        "to" => preg_replace('/[^0-9]/', '', $recipient),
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
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    return [$httpCode === 200, $response];
}

// 4B. Download WhatsApp Voice Note & Transcribe via Sarvam AI (Priority) or Groq Whisper
function downloadAndTranscribeWhatsAppAudio($audioId, $mimeType, $metaToken, $groqKey, $sarvamKey = '') {
    if (empty($audioId) || empty($metaToken)) return [null, null, ''];

    // 1. Get temporary media download URL from Meta Graph API
    $ch = curl_init("https://graph.facebook.com/v21.0/{$audioId}");
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Bearer {$metaToken}"]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    $metaRes = curl_exec($ch);
    $metaCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($metaCode !== 200) return [null, null, ''];
    $metaData = json_decode($metaRes, true);
    $mediaDownloadUrl = $metaData['url'] ?? '';
    if (empty($mediaDownloadUrl)) return [null, null, ''];

    // 2. Download raw audio bytes
    $ch2 = curl_init($mediaDownloadUrl);
    curl_setopt($ch2, CURLOPT_HTTPHEADER, ["Authorization: Bearer {$metaToken}", "User-Agent: printingtask-webhook/1.0"]);
    curl_setopt($ch2, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch2, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch2, CURLOPT_TIMEOUT, 20);
    $audioBytes = curl_exec($ch2);
    $dlCode = curl_getinfo($ch2, CURLINFO_HTTP_CODE);
    curl_close($ch2);

    if ($dlCode !== 200 || empty($audioBytes)) return [null, null, ''];

    $ext = 'ogg';
    if (stripos($mimeType, 'mpeg') !== false || stripos($mimeType, 'mp3') !== false) $ext = 'mp3';
    elseif (stripos($mimeType, 'mp4') !== false || stripos($mimeType, 'm4a') !== false) $ext = 'm4a';
    elseif (stripos($mimeType, 'wav') !== false) $ext = 'wav';

    $uploadDir = __DIR__ . '/uploads';
    if (!is_dir($uploadDir)) @mkdir($uploadDir, 0755, true);
    $safeName = 'voice_' . preg_replace('/[^a-zA-Z0-9_-]/', '', $audioId) . '.' . $ext;
    $localFile = $uploadDir . '/' . $safeName;
    @file_put_contents($localFile, $audioBytes);
    $publicUrl = '/uploads/' . $safeName;

    $transcript = '';

    // 3A. Priority 1: Sarvam AI Speech-to-Text (Best for Hindi / Hinglish / Indian Voices)
    if (!empty($sarvamKey) && strpos($sarvamKey, 'your_sarvam') === false && file_exists($localFile)) {
        $chS = curl_init("https://api.sarvam.ai/speech-to-text");
        $cfileS = new CURLFile($localFile, $mimeType ?: 'audio/ogg', $safeName);
        curl_setopt($chS, CURLOPT_HTTPHEADER, ["api-subscription-key: {$sarvamKey}"]);
        curl_setopt($chS, CURLOPT_POST, 1);
        curl_setopt($chS, CURLOPT_POSTFIELDS, [
            "file" => $cfileS,
            "model" => "saaras:v3",
            "mode" => "transcribe",
            "language_code" => "unknown"
        ]);
        curl_setopt($chS, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($chS, CURLOPT_TIMEOUT, 20);
        $sRes = curl_exec($chS);
        $sCode = curl_getinfo($chS, CURLINFO_HTTP_CODE);
        curl_close($chS);

        if ($sCode === 200) {
            $sData = json_decode($sRes, true);
            $transcript = trim($sData['transcript'] ?? ($sData['text'] ?? ''));
        }
    }

    // 3B. Priority 2 Fallback: Groq Whisper (if Sarvam not set or failed)
    if (empty($transcript) && !empty($groqKey) && strpos($groqKey, 'gsk_your') === false && file_exists($localFile)) {
        $ch3 = curl_init("https://api.groq.com/openai/v1/audio/transcriptions");
        $cfile = new CURLFile($localFile, $mimeType ?: 'audio/ogg', $safeName);
        curl_setopt($ch3, CURLOPT_HTTPHEADER, ["Authorization: Bearer {$groqKey}"]);
        curl_setopt($ch3, CURLOPT_POST, 1);
        curl_setopt($ch3, CURLOPT_POSTFIELDS, [
            "file" => $cfile,
            "model" => "whisper-large-v3-turbo",
            "response_format" => "json"
        ]);
        curl_setopt($ch3, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch3, CURLOPT_TIMEOUT, 20);
        $wRes = curl_exec($ch3);
        $wCode = curl_getinfo($ch3, CURLINFO_HTTP_CODE);
        curl_close($ch3);

        if ($wCode === 200) {
            $wData = json_decode($wRes, true);
            $transcript = trim($wData['text'] ?? '');
        }
    }

    return [$publicUrl, $safeName, $transcript];
}

// 4C. Download Inbound WhatsApp Image/Document/Video (Streams <=15MB to disk; >15MB via media-proxy)
function downloadWhatsAppMediaFile($mediaId, $origFilename, $mimeType, $metaToken) {
    if (empty($mediaId)) return [null, $origFilename ?: 'file'];

    $extMap = [
        'application/pdf' => 'pdf',
        'image/jpeg' => 'jpg',
        'image/jpg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'video/mp4' => 'mp4',
        'video/3gpp' => '3gp',
        'application/msword' => 'doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'docx',
        'application/vnd.ms-excel' => 'xls',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'xlsx',
        'application/zip' => 'zip',
        'text/plain' => 'txt',
        'text/csv' => 'csv'
    ];

    $cleanId = preg_replace('/[^a-zA-Z0-9_-]/', '', $mediaId);
    $extFromName = $origFilename ? strtolower(pathinfo($origFilename, PATHINFO_EXTENSION)) : '';
    $ext = $extFromName ?: ($extMap[strtolower(explode(';', $mimeType)[0])] ?? 'bin');
    $displayFilename = !empty($origFilename) ? basename($origFilename) : ('media_' . substr($cleanId, 0, 10) . '.' . $ext);
    $proxyUrl = '/api/dashboard/media-proxy?id=' . urlencode($mediaId) . '&name=' . urlencode($displayFilename);

    if (empty($metaToken)) return [$proxyUrl, $displayFilename];

    // 1. Lookup temporary URL & file_size from Meta Graph API
    $ch = curl_init("https://graph.facebook.com/v21.0/{$mediaId}");
    curl_setopt($ch, CURLOPT_HTTPHEADER, ["Authorization: Bearer {$metaToken}"]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    $metaRes = curl_exec($ch);
    $metaCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($metaCode !== 200) return [$proxyUrl, $displayFilename];
    $metaData = json_decode($metaRes, true);
    $mediaDownloadUrl = $metaData['url'] ?? '';
    $fileSize = (int)($metaData['file_size'] ?? 0);
    if (!empty($metaData['mime_type']) && empty($origFilename)) {
        $detectedExt = $extMap[strtolower(explode(';', $metaData['mime_type'])[0])] ?? $ext;
        if ($detectedExt !== $ext) {
            $ext = $detectedExt;
            $displayFilename = 'media_' . substr($cleanId, 0, 10) . '.' . $ext;
            $proxyUrl = '/api/dashboard/media-proxy?id=' . urlencode($mediaId) . '&name=' . urlencode($displayFilename);
        }
    }

    // >15 MB files defer download to streaming media-proxy so Meta webhook never times out
    if ($fileSize > 15 * 1024 * 1024 || empty($mediaDownloadUrl)) {
        return [$proxyUrl, $displayFilename];
    }

    // 2. Stream <=15 MB directly to disk without RAM buffering
    $uploadDir = __DIR__ . '/uploads';
    if (!is_dir($uploadDir)) @mkdir($uploadDir, 0755, true);
    $safeName = 'in_' . $cleanId . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $displayFilename);
    $localFile = $uploadDir . '/' . $safeName;

    $fp = @fopen($localFile, 'wb');
    if (!$fp) return [$proxyUrl, $displayFilename];

    $ch2 = curl_init($mediaDownloadUrl);
    curl_setopt($ch2, CURLOPT_HTTPHEADER, ["Authorization: Bearer {$metaToken}", "User-Agent: printingtask-webhook/1.0"]);
    curl_setopt($ch2, CURLOPT_FILE, $fp);
    curl_setopt($ch2, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch2, CURLOPT_TIMEOUT, 20);
    curl_exec($ch2);
    $dlCode = curl_getinfo($ch2, CURLINFO_HTTP_CODE);
    curl_close($ch2);
    @fclose($fp);

    if ($dlCode === 200 && file_exists($localFile) && filesize($localFile) > 0) {
        return ['/uploads/' . $safeName, $displayFilename];
    }

    @unlink($localFile);
    return [$proxyUrl, $displayFilename];
}

// ====================================================================
// 5. ROUTING & REQUEST HANDLING
// ====================================================================

// A. Handle Meta Webhook Verification (GET Request)
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $mode = $_GET['hub_mode'] ?? ($_GET['hub.mode'] ?? '');
    $token = $_GET['hub_verify_token'] ?? ($_GET['hub.verify_token'] ?? '');
    $challenge = $_GET['hub_challenge'] ?? ($_GET['hub.challenge'] ?? '');

    if ($mode === 'subscribe' && $token === $verifyToken) {
        http_response_code(200);
        header('Content-Type: text/plain; charset=utf-8');
        echo $challenge;
        exit;
    } else {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo "Verification failed: token mismatch.";
        exit;
    }
}

// B. Handle Inbound WhatsApp Messages (POST Request)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $rawInput = file_get_contents('php://input');
    $data = json_decode($rawInput, true);

    // Save debug log
    $logDir = __DIR__ . '/uploads';
    if (!is_dir($logDir)) @mkdir($logDir, 0755, true);
    @file_put_contents($logDir . '/last_webhook.json', $rawInput);

    $db = getAppDb($env, $dbPath);
    $metaToken = $env['WHATSAPP_TOKEN'] ?? '';
    $phoneId = $env['WHATSAPP_PHONE_NUMBER_ID'] ?? '';
    $groqKey = $env['GROQ_API_KEY'] ?? '';
    $groqModel = $env['GROQ_MODEL'] ?? 'llama-3.3-70b-versatile';
    $sarvamKey = $env['SARVAM_API_KEY'] ?? '';

    if (isset($data['entry'])) {
        foreach ($data['entry'] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $val = $change['value'] ?? [];
                $contacts = $val['contacts'] ?? [];
                $senderName = $contacts[0]['profile']['name'] ?? 'Customer';
                $phoneMetadata = $val['metadata'] ?? [];

                // Update phoneId dynamically if not configured
                if (empty($phoneId) && !empty($phoneMetadata['phone_number_id'])) {
                    $phoneId = $phoneMetadata['phone_number_id'];
                }

                // Process Incoming & Ongoing WhatsApp Cloud Calls
                foreach ($val['calls'] ?? [] as $call) {
                    $callId = $call['id'] ?? '';
                    if (empty($callId)) continue;

                    $event = strtolower($call['event'] ?? '');
                    $rawDir = strtoupper($call['direction'] ?? 'USER_INITIATED');
                    $direction = ($rawDir === 'BUSINESS_INITIATED') ? 'outbound' : 'inbound';
                    $callPhone = ($direction === 'inbound') ? ($call['from'] ?? '') : ($call['to'] ?? '');
                    $callPhone = preg_replace('/[^0-9]/', '', $callPhone);
                    $sdpOffer = $call['session']['sdp'] ?? '';
                    $rawCallStatus = strtoupper($call['status'] ?? '');
                    $durationSec = (int)($call['duration'] ?? 0);

                    if ($db && !empty($callPhone)) {
                        if ($event === 'connect') {
                            dbUpsertCallLog($db, $callId, [
                                'phone_number' => $callPhone,
                                'caller_name' => $senderName,
                                'direction' => $direction,
                                'status' => 'ringing',
                                'sdp_offer' => $sdpOffer,
                                'raw_payload' => json_encode($call)
                            ], false);

                            // Log call event into chat timeline
                            $mStmt = $db->prepare("INSERT INTO messages (phone_number, sender_name, message, direction, channel, status, raw_payload) VALUES (?, ?, ?, ?, 'meta_whatsapp_call', 'received', ?)");
                            $mStmt->execute([$callPhone, $senderName, "📞 [Incoming WhatsApp Call]", $direction, json_encode($call)]);
                        } elseif ($event === 'terminate' || in_array($rawCallStatus, ['COMPLETED', 'REJECTED', 'FAILED', 'MISSED', 'TERMINATED'])) {
                            $existing = $db->prepare("SELECT status FROM call_logs WHERE call_id = ?");
                            $existing->execute([$callId]);
                            $prevStatus = $existing->fetchColumn();

                            $finalStatus = 'completed';
                            if ($rawCallStatus === 'REJECTED') {
                                $finalStatus = 'rejected';
                            } elseif ($rawCallStatus === 'FAILED') {
                                $finalStatus = 'failed';
                            } elseif ($prevStatus === 'ringing' && $durationSec === 0) {
                                $finalStatus = 'missed';
                            }

                            dbUpsertCallLog($db, $callId, [
                                'phone_number' => $callPhone,
                                'caller_name' => $senderName,
                                'direction' => $direction,
                                'status' => $finalStatus,
                                'duration_seconds' => $durationSec,
                                'raw_payload' => json_encode($call)
                            ], true);
                        }
                    }
                }

                // Process Call Statuses (if delivered via statuses array in calls webhook)
                if (($change['field'] ?? '') === 'calls') {
                    foreach ($val['statuses'] ?? [] as $cStatus) {
                        $cId = $cStatus['id'] ?? '';
                        $st = strtolower($cStatus['status'] ?? '');
                        if ($db && !empty($cId) && !empty($st)) {
                            $mapped = $st;
                            if ($st === 'accepted') $mapped = 'answered';
                            if ($st === 'terminated') $mapped = 'completed';
                            $sStmt = $db->prepare("UPDATE call_logs SET status = ?, updated_at = ? WHERE call_id = ?");
                            $sStmt->execute([$mapped, dbUtcNow(), $cId]);
                        }
                    }
                }

                // Process Message Delivery / Failure Statuses (sent, delivered, read, failed) & Meta 24h Conversation Metadata
                foreach ($val['statuses'] ?? [] as $stObj) {
                    $wamid = $stObj['id'] ?? '';
                    $stVal = strtolower($stObj['status'] ?? '');
                    if ($db && !empty($wamid) && !empty($stVal)) {
                        $errCode = $stObj['errors'][0]['code'] ?? '';
                        $finalSt = ($stVal === 'failed' && $errCode) ? "failed ({$errCode})" : $stVal;
                        $uStmt = $db->prepare("UPDATE messages SET status = ?, raw_payload = ? WHERE raw_payload LIKE ?");
                        $uStmt->execute([$finalSt, json_encode($stObj), '%' . $wamid . '%']);
                    }

                    // Store Meta's exact 24h conversation expiration_timestamp & PMP pricing metadata
                    $recipientId = preg_replace('/[^0-9]/', '', $stObj['recipient_id'] ?? '');
                    $conv = $stObj['conversation'] ?? [];
                    $pricing = $stObj['pricing'] ?? [];
                    $errCodeNum = (int)($stObj['errors'][0]['code'] ?? 0);

                    if ($db && !empty($recipientId)) {
                        if ($errCodeNum === 131047) {
                            // Meta officially confirmed 24-hour customer service window is EXPIRED
                            dbUpsertMetaConversation($db, $recipientId, [], 'expired');
                        } else {
                            $metaConvId = $conv['id'] ?? '';
                            $expTs = isset($conv['expiration_timestamp']) ? (int)$conv['expiration_timestamp'] : 0;
                            $pricingType = strtolower($pricing['type'] ?? '');
                            $originType = $conv['origin']['type'] ?? ($pricingType ?: ($pricing['category'] ?? 'service'));
                            $pricingCat = $pricing['category'] ?? 'service';
                            $isBillable = !empty($pricing['billable']) ? 1 : 0;

                            if ($expTs > 0) {
                                dbUpsertMetaConversation($db, $recipientId, [
                                    'meta_conversation_id' => $metaConvId,
                                    'origin_type' => $originType,
                                    'pricing_category' => $pricingCat,
                                    'is_billable' => $isBillable,
                                    'expiration_timestamp' => $expTs
                                ], 'expiration');
                            } elseif ($pricingType === 'free_customer_service' || ($pricingCat === 'service' && $isBillable === 0 && in_array($stVal, ['sent', 'delivered', 'read']))) {
                                // Meta PMP confirmed free 24-hour customer service window is ACTIVE
                                $stTs = !empty($stObj['timestamp']) ? (int)$stObj['timestamp'] : time();
                                $fallbackExp = $stTs + 86400;
                                dbUpsertMetaConversation($db, $recipientId, [
                                    'expiration_timestamp' => $fallbackExp
                                ], 'free_service');
                            }
                        }
                    }
                }

                // Process Incoming Messages
                foreach ($val['messages'] ?? [] as $msg) {
                    $senderId = $msg['from'] ?? '';
                    $msgType = $msg['type'] ?? 'text';
                    $userText = '';
                    $aiInputText = '';
                    $interactiveBtnId = '';
                    $mediaType = null;
                    $mediaUrl = null;
                    $mediaFilename = null;

                    if ($msgType === 'text') {
                        $userText = trim($msg['text']['body'] ?? '');
                        $aiInputText = $userText;
                    } elseif ($msgType === 'interactive') {
                        $interactive = $msg['interactive'] ?? [];
                        $interactiveBtnId = trim($interactive['button_reply']['id'] ?? ($interactive['list_reply']['id'] ?? ''));
                        $userText = trim($interactive['button_reply']['title'] ?? ($interactive['list_reply']['title'] ?? $interactiveBtnId));
                        $aiInputText = $userText;
                    } elseif ($msgType === 'button') {
                        $interactiveBtnId = trim($msg['button']['payload'] ?? '');
                        $userText = trim($msg['button']['text'] ?? $interactiveBtnId);
                        $aiInputText = $userText;
                    } elseif ($msgType === 'image') {
                        $mediaType = 'image';
                        $imgObj = $msg['image'] ?? [];
                        list($mediaUrl, $mediaFilename) = downloadWhatsAppMediaFile($imgObj['id'] ?? '', '', $imgObj['mime_type'] ?? 'image/jpeg', $metaToken);
                        $userText = trim($imgObj['caption'] ?? '📷 [Photo Received]');
                        $aiInputText = $userText;
                    } elseif ($msgType === 'document') {
                        $mediaType = 'document';
                        $docObj = $msg['document'] ?? [];
                        $docName = $docObj['filename'] ?? 'Document.pdf';
                        list($mediaUrl, $mediaFilename) = downloadWhatsAppMediaFile($docObj['id'] ?? '', $docName, $docObj['mime_type'] ?? 'application/pdf', $metaToken);
                        $userText = trim($docObj['caption'] ?? "📄 [Document: {$mediaFilename}]");
                        $aiInputText = $userText;
                    } elseif ($msgType === 'video') {
                        $mediaType = 'video';
                        $vidObj = $msg['video'] ?? [];
                        list($mediaUrl, $mediaFilename) = downloadWhatsAppMediaFile($vidObj['id'] ?? '', '', $vidObj['mime_type'] ?? 'video/mp4', $metaToken);
                        $userText = trim($vidObj['caption'] ?? '🎬 [Video Received]');
                        $aiInputText = $userText;
                    } elseif ($msgType === 'audio' || $msgType === 'voice') {
                        $mediaType = 'audio';
                        $audioObj = $msg[$msgType] ?? [];
                        $audioId = $audioObj['id'] ?? '';
                        $audioMime = $audioObj['mime_type'] ?? 'audio/ogg';
                        list($mediaUrl, $mediaFilename, $transcript) = downloadAndTranscribeWhatsAppAudio($audioId, $audioMime, $metaToken, $groqKey, $sarvamKey);
                        if (!empty($transcript)) {
                            $userText = "🎤 [Voice Note]: " . $transcript;
                            $aiInputText = $transcript;
                        } else {
                            $userText = "🎤 [Voice Note Received]";
                            $aiInputText = "Customer sent a voice note.";
                        }
                    }

                    if (empty($senderId) || empty($userText)) continue;

                    $latestOrder = $db ? getLatestOrderForPhone($db, $senderId) : null;
                    $latestOrderId = $latestOrder ? (int)$latestOrder['id'] : null;

                    // 1. Save Inbound Message & Ensure Lead Settings + Open 24h Window
                    if ($db) {
                        $stmt = $db->prepare("INSERT INTO messages (phone_number, sender_name, message, direction, channel, status, raw_payload, media_type, media_url, media_filename, order_id) VALUES (?, ?, ?, 'inbound', 'meta_whatsapp', 'received', ?, ?, ?, ?, ?)");
                        $stmt->execute([$senderId, $senderName, $userText, json_encode($msg), $mediaType, $mediaUrl, $mediaFilename, $latestOrderId]);

                        // Initialize lead routing if contact_settings does not exist yet
                        $cleanSender = dbNormalizePhone($senderId) ?: $senderId;
                        $csChk = $db->prepare("SELECT phone_number FROM contact_settings WHERE REPLACE(phone_number, '+', '') = ? OR phone_number = ? LIMIT 1");
                        $csChk->execute([$cleanSender, $senderId]);
                        if (!$csChk->fetchColumn()) {
                            $freeSales = findFreeUserForRole($db, 'sales');
                            dbUpsertContactSettings($db, $senderId, [
                                'bot_enabled' => 1,
                                'assigned_agent' => $freeSales ? $freeSales['name'] : 'Sales Team',
                                'assigned_sales_id' => $freeSales ? (int)$freeSales['id'] : null,
                                'tags' => 'Lead'
                            ]);
                        }

                        // Open / extend 24-hour Meta service window from Meta's exact message timestamp
                        $msgTs = !empty($msg['timestamp']) ? (int)$msg['timestamp'] : time();
                        $expTs = $msgTs + 86400; // 24 hours from Meta inbound message timestamp
                        dbUpsertMetaConversation($db, $cleanSender, ['expiration_timestamp' => $expTs], 'inbound_open');
                    }

                    // 1B. Check Automatic Customer Design Approval when order is in 'design_approval_sent'
                    if ($db && $latestOrder && ($latestOrder['stage'] ?? '') === 'design_approval_sent') {
                        $cleanReplyText = trim($userText);
                        if ($interactiveBtnId === 'APPROVE_DESIGN' || preg_match('/^(approve|approved|approve design|design approved|✅ approve design|ok proceed|final ok|final approve|yes approve)$/iu', $cleanReplyText)) {
                            wfApproveDesignToProduction(
                                $db,
                                (int)$latestOrder['id'],
                                ['id' => null, 'name' => $senderName ?: 'Customer', 'role' => 'customer'],
                                $env,
                                'Customer approved final design via WhatsApp'
                            );
                            continue;
                        }
                        if ($interactiveBtnId === 'REQUEST_CHANGES' || preg_match('/^(request changes|need changes|✏️ need changes|change design)$/iu', $cleanReplyText)) {
                            $db->prepare("UPDATE orders SET stage = 'designing', updated_at = ? WHERE id = ?")->execute([dbUtcNow(), (int)$latestOrder['id']]);
                            wfLogStageHistory(
                                $db,
                                (int)$latestOrder['id'],
                                'design_approval_sent',
                                'designing',
                                'customer_requested_changes',
                                ['id' => null, 'name' => $senderName ?: 'Customer', 'role' => 'customer'],
                                $latestOrder['assigned_designer_id'],
                                "Customer requested design changes: {$cleanReplyText}"
                            );
                            wfSyncContactStageTag($db, $senderId, 'Designing • Revisions', $latestOrder['designer_name'] ?: '', true);
                            $revAck = "✏️ Got it! Please share the exact changes you'd like for order *{$latestOrder['order_code']}* — our designer has been notified and will update your design.";
                            list($revOk, $revRes) = wfSendWhatsAppText($senderId, $revAck, $env);
                            wfRecordOutboundMessage($db, $senderId, 'printingtask Workflow', $revAck, $revOk, $revRes, null, 'system', (int)$latestOrder['id']);
                            continue;
                        }
                    }

                    // 2. Check if Bot is enabled for this customer (strictly respect contact_settings.bot_enabled toggle)
                    $botActive = true;
                    if ($db) {
                        $cStmt = $db->prepare("SELECT bot_enabled FROM contact_settings WHERE REPLACE(phone_number, '+', '') = ? OR phone_number = ? LIMIT 1");
                        $cStmt->execute([dbNormalizePhone($senderId), $senderId]);
                        $cRow = $cStmt->fetch();
                        if ($cRow !== false && isset($cRow['bot_enabled']) && (int)$cRow['bot_enabled'] === 0) {
                            $botActive = false;
                        }
                    }

                    // 3. Generate AI Requirement-Gathering / Live Order Status Reply and Send Back to WhatsApp!
                    if ($botActive) {
                        $orderCtx = $db ? wfBuildAiOrderContext($db, $senderId, $latestOrder) : '';
                        $replyText = getAiResponse($aiInputText, $groqKey, $groqModel, $latestOrder, $orderCtx);

                        // Send back via Meta WhatsApp Cloud API
                        list($sentSuccess, $sendResult) = sendMetaWhatsAppMessage($senderId, $replyText, $metaToken, $phoneId);

                        // Save Outbound Reply to DB
                        if ($db) {
                            $oStmt = $db->prepare("INSERT INTO messages (phone_number, sender_name, message, direction, channel, status, raw_payload, ai_model, sent_by_role, order_id) VALUES (?, 'Support Agent (AI)', ?, 'outbound', 'meta_whatsapp', ?, ?, 'printingtask AI', 'ai', ?)");
                            $oStmt->execute([$senderId, $replyText, $sentSuccess ? 'sent' : 'failed', $sendResult, $latestOrderId]);
                        }
                    }
                }
            }
        }
    }

    // Acknowledge receipt to Meta
    http_response_code(200);
    header('Content-Type: text/plain; charset=utf-8');
    echo "EVENT_RECEIVED";
    exit;
}

http_response_code(200);
echo "Webhook endpoint active.";
