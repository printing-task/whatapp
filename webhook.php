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

// 3. Smart Printingtask Requirement-Gathering AI / Fallback Logic
function getAiResponse($userPrompt, $apiKey, $model = 'llama-3.3-70b-versatile', $latestOrder = null, $orderContextText = '') {
    $ctxBlock = trim((string)$orderContextText);
    if ($ctxBlock === '' && is_array($latestOrder) && !empty($latestOrder['order_code'])) {
        $stLabel = $latestOrder['stage_meta']['label'] ?? ($latestOrder['stage'] ?? '');
        $ctxBlock = "LIVE CUSTOMER ORDER STATUS:\n- Order Code: {$latestOrder['order_code']}\n- Title: {$latestOrder['title']}\n- Current Stage: {$stLabel}\n- Assigned To: " . ($latestOrder['current_assignee_name'] ?: 'Sales Team');
    }

    // If Groq API key is configured, call Groq
    if (!empty($apiKey) && strpos($apiKey, 'gsk_your') === false) {
        $ch = curl_init("https://api.groq.com/openai/v1/chat/completions");
        $systemPrompt = "You are the friendly WhatsApp Customer Support & Order Status Assistant for *printingtask* (a commercial printing press & custom design studio in India).\n\nCRITICAL WORKFLOW RULE:\n- For new inquiries: collect complete printing requirements so our **Sales Executive** can review pricing and approve the order for our Designer. NEVER approve or confirm final orders or billing discounts yourself.\n- For existing/completed orders: you HAVE REAL-TIME ACCESS to the live order status block below. When a customer asks about their order status, stage, progress, designer, bill, invoice, or delivery, ALWAYS quote the exact Order Code, Job Title, Current Stage, Assigned Team Member, and Bill/Tracking info from the live data below — NEVER say you don't have access to their order status!\n- If the customer asks to modify specs/qty or request changes on an active order, note the exact requested changes politely and assure them our team is reviewing and updating the order.\n- If their latest order is 'completed', thank them and offer to start a fresh/repeat order if needed.\n\nCRITICAL LANGUAGE RULE:\n- ALWAYS detect the customer's language and reply in the EXACT SAME language & script:\n  1. If the customer writes in Hindi (Devanagari, e.g. 'मुझे फ्लेक्स बनवाना है'), reply in natural, polite Hindi (Devanagari).\n  2. If the customer writes in Hinglish / Roman Hindi (e.g. 'muje flex bana hai', 'mera order kahan tak pahuncha', 'order status kya hai'), reply in natural, friendly Hinglish (Roman Hindi).\n  3. If the customer writes in English, reply in English.\n- Never reply in English when the customer is speaking Hindi or Hinglish.\n\nREQUIREMENTS TO COLLECT FOR NEW ORDERS:\n- Product / Service (Flex & Banners, Poster, Visiting Cards, Wedding/Shadi Cards, Pamphlets/Flyers, Bill Books, Letterheads, Rubber Stamps, ID Cards, Document Printing)\n- Exact Size (e.g. 10x4 ft, A4, A3) & Material/Quality (Normal Flex, Star Flex, Vinyl, Matte/Glossy/Velvet)\n- Quantity & Deadline / Due Date\n- Text content, logo, or reference image/PDF (invite them to upload here)";

        if ($ctxBlock !== '') {
            $systemPrompt .= "\n\n" . $ctxBlock;
        }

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

    // Smart Multilingual Fallback (Hindi / Hinglish / English)
    $p = mb_strtolower(trim($userPrompt), 'UTF-8');
    $isDevanagari = preg_match('/[\x{0900}-\x{097F}]/u', $userPrompt);
    $isHinglish = preg_match('/\b(muje|mujhe|bana|banwana|banao|karwana|chahiye|kitna|kya|kaise|hai|hain|paisa|rupay|bhai|sir|ji|shadi|karna|dena|bhejo|dikhao|mera|meri|kahan|kab|hua|gaya)\b/i', $p);
    $lang = $isDevanagari ? 'hi' : ($isHinglish ? 'hinglish' : 'en');

    if (preg_match('/(status|track|order|update|progress|ready|kab|kahan|kitna time|complete|dispatch|deliver|bill|invoice|kya hua|ban gaya|print hua|pahuncha|स्टेटस|ऑर्डर|कहाँ|कब|रेडी|बिल|डिलीवरी)/iu', $p)) {
        if (is_array($latestOrder) && !empty($latestOrder['order_code'])) {
            return wfBuildOrderStatusSummary($latestOrder, $lang);
        }
        if ($isDevanagari) {
            return "📦 अभी तक आपका कोई कन्फर्म ऑर्डर हमारे सिस्टम में नहीं बना है (आपकी चैट अभी *Lead Inquiry* स्टेज में है)।\n\nकृपया अपना प्रिंटिंग काम, साइज और क्वांटिटी बताएं ताकि हमारी सेल्स टीम आपका ऑर्डर बना सके!";
        }
        if ($isHinglish) {
            return "📦 Abhi aapka koi confirmed order system me create nahi hua hai (aap abhi *Lead Inquiry* stage me hain).\n\nKripya apna printing ka kaam, size aur quantity batayein taaki hamari Sales team aapka order create kar sake!";
        }
        return "📦 You don't have a confirmed printing order created in our system yet (your inquiry is currently in *Lead Inquiry* stage).\n\nPlease share your printing item, size, quantity, and deadline so our Sales Executive can create and confirm your order!";
    }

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
        $activeNote = '';
        if (is_array($latestOrder) && !empty($latestOrder['order_code'])) {
            $stLbl = $latestOrder['stage_meta']['label'] ?? ($latestOrder['stage'] ?? '');
            $activeNote = ($isDevanagari || $isHinglish)
                ? "\n\n📦 *आपका ऑर्डर {$latestOrder['order_code']}* ({$latestOrder['title']}) अभी *{$stLbl}* स्टेज पर है।"
                : "\n\n📦 *Your Order {$latestOrder['order_code']}* ({$latestOrder['title']}) is currently at: *{$stLbl}*.";
        }
        if ($isDevanagari || $isHinglish) {
            return "👋 *नमस्ते! printingtask में आपका स्वागत है*\n\nबताइए आज हम आपकी क्या मदद कर सकते हैं?\n• 🖨️ फ्लेक्स बैनर, विजिटिंग कार्ड, शादी कार्ड, पम्फलेट\n• 📄 डॉक्यूमेंट प्रिंटिंग और बाइंडिंग\n• 📦 ऑर्डर स्टेटस और डिलीवरी\n\nअपनी जरूरत या फाइल यहीं भेजें!" . $activeNote;
        }
        return "👋 *Hello! Welcome to printingtask Support*\n\nHow can we assist you today?\n• 🖨️ Flex Banners, Visiting Cards & Document Printing\n• 📦 Order Status & Delivery\n• 📅 Book an Appointment / Consultation\n\nSend us a message or upload your file anytime!" . $activeNote;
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
