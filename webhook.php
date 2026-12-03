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

// 1. Read .env file
function loadEnv($path) {
    $env = [];
    if (file_exists($path)) {
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line) || strpos($line, '#') === 0) continue;
            if (strpos($line, '=') !== false) {
                list($key, $val) = explode('=', $line, 2);
                $env[trim($key)] = trim($val, " \t\n\r\0\x0B\"'");
            }
        }
    }
    return $env;
}

$env = loadEnv($envFile);
$verifyToken = $env['WHATSAPP_VERIFY_TOKEN'] ?? ($env['VERIFY_TOKEN'] ?? 'whatsapp_groq_bot_secret_123');

// 2. Initialize Database
function getDbConnection($dbPath) {
    try {
        $db = new PDO("sqlite:" . $dbPath);
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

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
            tags TEXT DEFAULT 'Customer',
            notes TEXT DEFAULT ''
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

        return $db;
    } catch (Exception $e) {
        return null;
    }
}

// 3. Smart Printingtask Customer Support AI / Fallback Logic
function getAiResponse($userPrompt, $apiKey, $model = 'llama-3.3-70b-versatile') {
    // If Groq API key is configured, call Groq
    if (!empty($apiKey) && strpos($apiKey, 'gsk_your') === false) {
        $ch = curl_init("https://api.groq.com/openai/v1/chat/completions");
        $systemPrompt = "You are the friendly, helpful WhatsApp Customer Support & Sales Representative for *printingtask* (a commercial printing press & custom design studio in India).\n\nCRITICAL LANGUAGE RULE:\n- ALWAYS detect the customer's language and reply in the EXACT SAME language & script:\n  1. If the customer writes in Hindi (Devanagari, e.g. 'मुझे फ्लेक्स बनवाना है'), reply in natural, polite Hindi (Devanagari).\n  2. If the customer writes in Hinglish / Roman Hindi (e.g. 'muje flex bana hai', 'visiting card ka rate kya hai', 'kitna paisa lagega', 'shadi card chahiye'), reply in natural, friendly Hinglish (Roman Hindi).\n  3. If the customer writes in English, reply in English.\n- Never reply in English when the customer is speaking Hindi or Hinglish.\n\nPRINTING SERVICES & GUIDANCE:\n- Flex & Banners (Normal Flex, Star Flex, Backlit, Vinyl, Glow Sign): Ask for *size in feet* (e.g., 10x4 ft), quantity, and whether design is ready.\n- Visiting Cards (Matte, Glossy, Velvet, Gold Foil), Wedding/Shadi Cards, Pamphlets/Flyers, Bill Books, Letterheads, Rubber Stamps, ID Cards.\n- Document Printing: B/W ₹2/page, Color ₹10/page, Spiral Binding ₹35+.\n- Keep replies concise, warm, and formatted with WhatsApp *bold* and bullet points. Invite them to share their design file or text details right here.";

        $payload = json_encode([
            "model" => $model,
            "messages" => [
                ["role" => "system", "content" => $systemPrompt],
                ["role" => "user", "content" => $userPrompt]
            ],
            "max_tokens" => 400,
            "temperature" => 0.6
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

    // Smart Multilingual Fallback (Hindi / Hinglish / English)
    $p = mb_strtolower(trim($userPrompt), 'UTF-8');
    $isDevanagari = preg_match('/[\x{0900}-\x{097F}]/u', $userPrompt);
    $isHinglish = preg_match('/\b(muje|mujhe|bana|banwana|banao|karwana|chahiye|kitna|kya|kaise|hai|hain|paisa|rupay|bhai|sir|ji|shadi|karna|dena|bhejo|dikhao|mera|meri)\b/i', $p);

    if (preg_match('/(flex|banner|vinyl|board|hoarding|poster|फ्लेक्स|बैनर)/iu', $p)) {
        if ($isDevanagari) {
            return "🖨️ *printingtask फ्लेक्स और बैनर प्रिंटिंग*\n\nनमस्ते! जी बिल्कुल, हम सभी प्रकार के *Flex Banner, Star Flex, Vinyl और Glow Sign Board* बनाते हैं।\n\nकृपया ये 3 जानकारी भेजें ताकि हम आपको सही रेट बता सकें:\n• *साइज (Size):* जैसे 10x4 फीट या 6x3 फीट\n• *क्वालिटी:* Normal Flex या Star Flex\n• *डिजाइन:* क्या आपके पास डिजाइन तैयार है या हम बनाएं?\n\n👉 आप यहीं WhatsApp पर मैटर या फोटो भेज सकते हैं!";
        }
        if ($isHinglish) {
            return "🖨️ *printingtask Flex & Banner Printing*\n\nNamaste! Ji bilkul, hum har tarah ke *Flex Banner, Star Flex, Vinyl aur Glow Sign Board* print karte hain.\n\nExact rate batane ke liye bas yeh 3 details bhej dijiye:\n• *Size (Feet me):* jaise 10x4 ft ya 6x3 ft\n• *Quality:* Normal Flex ya Star Flex\n• *Design:* Aapke paas design ready hai ya hum design banayein?\n\n👉 Aap apna matter ya sample photo yahin WhatsApp par bhej sakte hain!";
        }
        return "🖨️ *printingtask Flex & Banner Printing*\n\nYes! We print *Normal Flex, Star Flex, Vinyl, and Glow Sign Boards*.\n\nPlease share:\n• *Size in feet* (e.g., 10x4 ft)\n• *Quantity & Quality* (Normal / Star Flex)\n• *Design:* Ready file or custom design needed?\n\n👉 Send your details or file right here for an instant quote!";
    }

    if (preg_match('/(human|agent|person|representative|specialist|talk to someone|call me|baat karni|baat karo|बात)/iu', $p)) {
        if ($isDevanagari || $isHinglish) {
            return "👤 *printingtask सपोर्ट टीम से जुड़ रहे हैं*\n\nहमने आपका मैसेज हमारी टीम को भेज दिया है। हमारे डिजाइनर/एजेंट जल्द ही आपसे यहीं बात करेंगे!\n\nआप तब तक अपनी प्रिंटिंग डिटेल्स या फाइल यहाँ भेज सकते हैं।";
        }
        return "👤 *Connecting to printingtask Support Team*\n\nI've flagged this conversation for our team. A human specialist is reviewing your message and will respond here shortly.\n\nFeel free to share any files or order details in the meantime!";
    }

    if (preg_match('/(book|appointment|schedule|reserve|slot|meeting)/i', $p)) {
        return "📅 *printingtask Booking Request*\n\nThank you for contacting printingtask! I've logged your request.\n\n• Please reply with your preferred date and time\n• Specify if you need printing, consultation, or custom tasks\n\nOur team will confirm your slot right away!";
    }

    if (preg_match('/(price|cost|rate|quote|how much|charges|estimate|kitna|paisa|रेट्स|रेट|कितना)/iu', $p)) {
        if ($isDevanagari || $isHinglish) {
            return "💰 *printingtask प्रिंटिंग रेट गाइड*\n\nहमारे शुरुआती रेट्स:\n• *B/W प्रिंटिंग:* ₹2 / पेज\n• *कलर प्रिंटिंग:* ₹10 / पेज\n• *स्पाइरल बाइंडिंग:* ₹35 से शुरू\n• *विजिटिंग कार्ड, फ्लेक्स बैनर, शादी कार्ड, बिल बुक:* साइज और क्वांटिटी के हिसाब से बेस्ट रेट\n\n👉 आपको क्या प्रिंट करवाना है और कितनी क्वांटिटी चाहिए? बताइए, हम तुरंत कोटेशन भेजते हैं!";
        }
        return "💰 *printingtask Pricing Guide*\n\nHere is our standard rate breakdown:\n• *B/W Printing:* ₹2 / page\n• *Color Printing:* ₹10 / page\n• *Spiral Binding:* Starting at ₹35\n• *Flex Banners, Visiting Cards & Wedding Cards:* Custom sizing available\n\n👉 Send us your file or specs for an exact quote!";
    }

    if (preg_match('/(hi|hello|hey|namaste|good morning|good evening|नमस्ते|हेलो)/iu', $p)) {
        if ($isDevanagari || $isHinglish) {
            return "👋 *नमस्ते! printingtask में आपका स्वागत है*\n\nबताइए आज हम आपकी क्या मदद कर सकते हैं?\n• 🖨️ फ्लेक्स बैनर, विजिटिंग कार्ड, शादी कार्ड, पम्फलेट\n• 📄 डॉक्यूमेंट प्रिंटिंग और बाइंडिंग\n• 📦 ऑर्डर स्टेटस और डिलीवरी\n\nअपनी जरूरत या फाइल यहीं भेजें!";
        }
        return "👋 *Hello! Welcome to printingtask Support*\n\nHow can we assist you today?\n• 🖨️ Flex Banners, Visiting Cards & Document Printing\n• 📦 Order Status & Delivery\n• 📅 Book an Appointment / Consultation\n\nSend us a message or upload your file anytime!";
    }

    if ($isDevanagari || $isHinglish) {
        return "🙏 *printingtask* में संपर्क करने के लिए धन्यवाद!\n\nहमें आपका मैसेज मिल गया है। कृपया बताएं आपको क्या प्रिंट करवाना है (जैसे *फ्लेक्स बैनर, विजिटिंग कार्ड, शादी कार्ड, बिल बुक*) और साइज/क्वांटिटी क्या रहेगी — हमारी टीम तुरंत रिप्लाई करेगी!";
    }

    return "Thank you for contacting *printingtask*! 📄\n\nWe have received your message. A customer support representative will assist you with your printing order or inquiry right away. If you have a document or photo to print, feel free to send it here!";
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

    $db = getDbConnection($dbPath);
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
                            $cStmt = $db->prepare("INSERT INTO call_logs (call_id, phone_number, caller_name, direction, status, sdp_offer, raw_payload, started_at, updated_at) VALUES (?, ?, ?, ?, 'ringing', ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP) ON CONFLICT(call_id) DO UPDATE SET status='ringing', sdp_offer=excluded.sdp_offer, raw_payload=excluded.raw_payload, updated_at=CURRENT_TIMESTAMP");
                            $cStmt->execute([$callId, $callPhone, $senderName, $direction, $sdpOffer, json_encode($call)]);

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

                            $uStmt = $db->prepare("INSERT INTO call_logs (call_id, phone_number, caller_name, direction, status, duration_seconds, raw_payload, ended_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP) ON CONFLICT(call_id) DO UPDATE SET status=excluded.status, duration_seconds=MAX(duration_seconds, excluded.duration_seconds), raw_payload=excluded.raw_payload, ended_at=CURRENT_TIMESTAMP, updated_at=CURRENT_TIMESTAMP");
                            $uStmt->execute([$callId, $callPhone, $senderName, $direction, $finalStatus, $durationSec, json_encode($call)]);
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
                            $sStmt = $db->prepare("UPDATE call_logs SET status = ?, updated_at = CURRENT_TIMESTAMP WHERE call_id = ?");
                            $sStmt->execute([$mapped, $cId]);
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
                            $expStmt = $db->prepare("
                                INSERT INTO meta_conversations (phone_number, origin_type, pricing_category, is_billable, expiration_timestamp, updated_at)
                                VALUES (?, 'expired', 'service', 1, 0, CURRENT_TIMESTAMP)
                                ON CONFLICT(phone_number) DO UPDATE SET
                                    origin_type = 'expired',
                                    expiration_timestamp = 0,
                                    updated_at = CURRENT_TIMESTAMP
                            ");
                            $expStmt->execute([$recipientId]);
                        } else {
                            $metaConvId = $conv['id'] ?? '';
                            $expTs = isset($conv['expiration_timestamp']) ? (int)$conv['expiration_timestamp'] : 0;
                            $pricingType = strtolower($pricing['type'] ?? '');
                            $originType = $conv['origin']['type'] ?? ($pricingType ?: ($pricing['category'] ?? 'service'));
                            $pricingCat = $pricing['category'] ?? 'service';
                            $isBillable = !empty($pricing['billable']) ? 1 : 0;

                            if ($expTs > 0) {
                                $mcStmt = $db->prepare("
                                    INSERT INTO meta_conversations (phone_number, meta_conversation_id, origin_type, pricing_category, is_billable, expiration_timestamp, updated_at)
                                    VALUES (?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP)
                                    ON CONFLICT(phone_number) DO UPDATE SET
                                        meta_conversation_id = COALESCE(NULLIF(excluded.meta_conversation_id, ''), meta_conversations.meta_conversation_id),
                                        origin_type = excluded.origin_type,
                                        pricing_category = excluded.pricing_category,
                                        is_billable = excluded.is_billable,
                                        expiration_timestamp = MAX(COALESCE(meta_conversations.expiration_timestamp, 0), excluded.expiration_timestamp),
                                        updated_at = CURRENT_TIMESTAMP
                                ");
                                $mcStmt->execute([$recipientId, $metaConvId, $originType, $pricingCat, $isBillable, $expTs]);
                            } elseif ($pricingType === 'free_customer_service' || ($pricingCat === 'service' && $isBillable === 0 && in_array($stVal, ['sent', 'delivered', 'read']))) {
                                // Meta PMP confirmed free 24-hour customer service window is ACTIVE
                                $stTs = !empty($stObj['timestamp']) ? (int)$stObj['timestamp'] : time();
                                $fallbackExp = $stTs + 86400;
                                $mcStmt = $db->prepare("
                                    INSERT INTO meta_conversations (phone_number, origin_type, pricing_category, is_billable, expiration_timestamp, updated_at)
                                    VALUES (?, 'free_customer_service', 'service', 0, ?, CURRENT_TIMESTAMP)
                                    ON CONFLICT(phone_number) DO UPDATE SET
                                        origin_type = 'free_customer_service',
                                        pricing_category = 'service',
                                        is_billable = 0,
                                        expiration_timestamp = CASE WHEN COALESCE(meta_conversations.expiration_timestamp, 0) > ? THEN meta_conversations.expiration_timestamp ELSE ? END,
                                        updated_at = CURRENT_TIMESTAMP
                                ");
                                $mcStmt->execute([$recipientId, $fallbackExp, time(), $fallbackExp]);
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
                    $mediaType = null;
                    $mediaUrl = null;
                    $mediaFilename = null;

                    if ($msgType === 'text') {
                        $userText = trim($msg['text']['body'] ?? '');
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

                    // 1. Save Inbound Message to SQLite
                    if ($db) {
                        $stmt = $db->prepare("INSERT INTO messages (phone_number, sender_name, message, direction, channel, status, raw_payload, media_type, media_url, media_filename) VALUES (?, ?, ?, 'inbound', 'meta_whatsapp', 'received', ?, ?, ?, ?)");
                        $stmt->execute([$senderId, $senderName, $userText, json_encode($msg), $mediaType, $mediaUrl, $mediaFilename]);

                        // Open / extend 24-hour Meta service window from Meta's exact message timestamp
                        $cleanSender = preg_replace('/[^0-9]/', '', $senderId);
                        $msgTs = !empty($msg['timestamp']) ? (int)$msg['timestamp'] : time();
                        $expTs = $msgTs + 86400; // 24 hours from Meta inbound message timestamp
                        $wStmt = $db->prepare("INSERT INTO meta_conversations (phone_number, origin_type, pricing_category, is_billable, expiration_timestamp, last_inbound_time, updated_at) VALUES (?, 'free_customer_service', 'service', 0, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP) ON CONFLICT(phone_number) DO UPDATE SET origin_type = 'free_customer_service', is_billable = 0, expiration_timestamp = excluded.expiration_timestamp, last_inbound_time = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP");
                        $wStmt->execute([$cleanSender, $expTs]);
                    }

                    // 2. Check if Bot is enabled for this customer
                    $botActive = true;
                    if ($db) {
                        $cStmt = $db->prepare("SELECT bot_enabled FROM contact_settings WHERE phone_number = ?");
                        $cStmt->execute([$senderId]);
                        $cRow = $cStmt->fetch();
                        if ($cRow && isset($cRow['bot_enabled'])) {
                            $botActive = (bool)$cRow['bot_enabled'];
                        }
                    }

                    // 3. Generate AI Reply and Send Back to WhatsApp!
                    if ($botActive) {
                        $replyText = getAiResponse($aiInputText, $groqKey, $groqModel);

                        // Send back via Meta WhatsApp Cloud API
                        list($sentSuccess, $sendResult) = sendMetaWhatsAppMessage($senderId, $replyText, $metaToken, $phoneId);

                        // Save Outbound Reply to SQLite
                        if ($db) {
                            $oStmt = $db->prepare("INSERT INTO messages (phone_number, sender_name, message, direction, channel, status, raw_payload, ai_model) VALUES (?, 'Support Agent (AI)', ?, 'outbound', 'meta_whatsapp', ?, ?, 'printingtask AI')");
                            $oStmt->execute([$senderId, $replyText, $sentSuccess ? 'sent' : 'failed', $sendResult]);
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
