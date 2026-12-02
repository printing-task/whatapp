import os
import time
import logging
from groq import Groq

logger = logging.getLogger("bot_engine")

CUSTOMER_SUPPORT_SYSTEM_PROMPT = """You are the friendly, helpful WhatsApp Customer Support & Sales Representative for *printingtask* (a commercial printing press & custom design studio in India).

CRITICAL LANGUAGE RULE:
- ALWAYS detect the customer's language and reply in the EXACT SAME language & script:
  1. If the customer writes in Hindi (Devanagari, e.g. 'मुझे फ्लेक्स बनवाना है'), reply in natural, polite Hindi (Devanagari).
  2. If the customer writes in Hinglish / Roman Hindi (e.g. 'muje flex bana hai', 'visiting card ka rate kya hai', 'kitna paisa lagega', 'shadi card chahiye'), reply in natural, friendly Hinglish (Roman Hindi).
  3. If the customer writes in English, reply in English.
- Never reply in English when the customer is speaking Hindi or Hinglish.

PRINTING SERVICES & GUIDANCE:
- Flex & Banners (Normal Flex, Star Flex, Backlit, Vinyl, Glow Sign): Ask for *size in feet* (e.g., 10x4 ft), quantity, and whether design is ready.
- Visiting Cards (Matte, Glossy, Velvet, Gold Foil), Wedding/Shadi Cards, Pamphlets/Flyers, Bill Books, Letterheads, Rubber Stamps, ID Cards.
- Document Printing: B/W ₹2/page, Color ₹10/page, Spiral Binding ₹35+.
- Keep replies concise, warm, and formatted with WhatsApp *bold* and bullet points. Invite them to share their design file or text details right here."""

def _detect_lang(text: str) -> str:
    if any('\u0900' <= ch <= '\u097F' for ch in text):
        return "hi"
    hinglish_words = {
        "muje", "mujhe", "bana", "banwana", "banao", "karwana", "chahiye", "kitna",
        "kya", "kaise", "hai", "hain", "paisa", "rupay", "bhai", "shadi", "karna",
        "dena", "bhejo", "dikhao", "mera", "meri", "karo", "chahie", "lagta", "lagega"
    }
    tokens = set(text.lower().replace("?", "").replace("!", "").split())
    if tokens & hinglish_words:
        return "hinglish"
    return "en"

def run_smart_customer_support_fallback(user_prompt: str) -> str:
    """
    Dedicated Customer Support Agent fallback logic for printingtask.
    Handles Hindi, Hinglish, and English inquiries when offline or without API key.
    """
    p = user_prompt.lower().strip()
    lang = _detect_lang(user_prompt)

    # Flex / Banner / Vinyl / Board
    if any(w in p for w in ["flex", "banner", "vinyl", "board", "hoarding", "poster", "फ्लेक्स", "बैनर"]):
        if lang == "hi":
            return (
                "🖨️ *printingtask फ्लेक्स और बैनर प्रिंटिंग*\n\n"
                "नमस्ते! जी बिल्कुल, हम सभी प्रकार के *Flex Banner, Star Flex, Vinyl और Glow Sign Board* बनाते हैं।\n\n"
                "कृपया ये 3 जानकारी भेजें ताकि हम आपको सही रेट बता सकें:\n"
                "• *साइज (Size):* जैसे 10x4 फीट या 6x3 फीट\n"
                "• *क्वालिटी:* Normal Flex या Star Flex\n"
                "• *डिजाइन:* क्या आपके पास डिजाइन तैयार है या हम बनाएं?\n\n"
                "👉 आप यहीं WhatsApp पर मैटर या फोटो भेज सकते हैं!"
            )
        if lang == "hinglish":
            return (
                "🖨️ *printingtask Flex & Banner Printing*\n\n"
                "Namaste! Ji bilkul, hum har tarah ke *Flex Banner, Star Flex, Vinyl aur Glow Sign Board* print karte hain.\n\n"
                "Exact rate batane ke liye bas yeh 3 details bhej dijiye:\n"
                "• *Size (Feet me):* jaise 10x4 ft ya 6x3 ft\n"
                "• *Quality:* Normal Flex ya Star Flex\n"
                "• *Design:* Aapke paas design ready hai ya hum design banayein?\n\n"
                "👉 Aap apna matter ya sample photo yahin WhatsApp par bhej sakte hain!"
            )
        return (
            "🖨️ *printingtask Flex & Banner Printing*\n\n"
            "Yes! We print *Normal Flex, Star Flex, Vinyl, and Glow Sign Boards*.\n\n"
            "Please share:\n"
            "• *Size in feet* (e.g., 10x4 ft)\n"
            "• *Quantity & Quality* (Normal / Star Flex)\n"
            "• *Design:* Ready file or custom design needed?\n\n"
            "👉 Send your details or file right here for an instant quote!"
        )
    
    # Human Agent Handover Request
    if any(w in p for w in ["human", "agent", "person", "representative", "specialist", "talk to someone", "call me", "baat", "बात"]):
        if lang in ("hi", "hinglish"):
            return (
                "👤 *printingtask सपोर्ट टीम से जुड़ रहे हैं*\n\n"
                "हमने आपका मैसेज हमारी टीम को भेज दिया है। हमारे डिजाइनर/एजेंट जल्द ही आपसे यहीं बात करेंगे!\n\n"
                "आप तब तक अपनी प्रिंटिंग डिटेल्स या फाइल यहाँ भेज सकते हैं।"
            )
        return (
            "👤 *Connecting to printingtask Support Team*\n\n"
            "I've flagged this conversation for our printingtask team. A human specialist is reviewing your message and will respond here shortly.\n\n"
            "Feel free to share any files or order details in the meantime!"
        )

    # Bookings & Appointments
    if any(w in p for w in ["book", "appointment", "schedule", "reserve", "slot", "meeting", "consultation"]):
        return (
            "📅 *printingtask Booking Request*\n\n"
            "Thank you for contacting printingtask! I've logged your booking request in our system.\n\n"
            "📌 *Next Steps:*\n"
            "• Please reply with your preferred date and time\n"
            "• Specify if you need printing, consultation, or a custom task\n\n"
            "Our printingtask team will confirm your slot right away!"
        )

    # Printing & Task Services
    if any(w in p for w in ["print", "task", "service", "document", "paper", "flyer", "card", "binding", "shadi", "visiting", "pamphlet", "bill", "stamp", "कार्ड"]):
        if lang in ("hi", "hinglish"):
            return (
                "🖨️ *printingtask प्रिंटिंग सेवाएं*\n\n"
                "हम हर तरह की कस्टम प्रिंटिंग करते हैं:\n"
                "• विजिटिंग कार्ड, शादी कार्ड, पम्फलेट और ब्रोशर\n"
                "• फ्लेक्स बैनर, विनाइल और ग्लो साइन बोर्ड\n"
                "• बिल बुक, लेटरहेड, रबर स्टैम्प और बाइंडिंग\n\n"
                "👉 *आगे बढ़ने के लिए:* अपनी फाइल, फोटो या साइज/क्वांटिटी यहीं भेजें!"
            )
        return (
            "🖨️ *printingtask Document & Print Services*\n\n"
            "We handle all custom printing and document tasks at printingtask:\n"
            "• High-resolution Color & B/W Documents\n"
            "• Business Cards, Flyers, Menus & Brochures\n"
            "• Large Format Banners & Posters\n"
            "• Spiral Binding, Lamination & Custom Finishing\n\n"
            "👉 *How to proceed:* Send us your PDF/image file or dimensions for an instant quote!"
        )

    # Pricing & Quotes
    if any(w in p for w in ["price", "cost", "rate", "quote", "how much", "charges", "estimate", "kitna", "paisa", "कितना", "रेट"]):
        if lang in ("hi", "hinglish"):
            return (
                "💰 *printingtask प्रिंटिंग रेट गाइड*\n\n"
                "हमारे शुरुआती रेट्स:\n"
                "• *B/W प्रिंटिंग:* ₹2 / पेज\n"
                "• *कलर प्रिंटिंग:* ₹10 / पेज\n"
                "• *स्पाइरल बाइंडिंग:* ₹35 से शुरू\n"
                "• *फ्लेक्स बैनर, विजिटिंग कार्ड, शादी कार्ड:* साइज और क्वांटिटी के हिसाब से बेस्ट रेट\n\n"
                "👉 आपको क्या प्रिंट करवाना है और कितनी क्वांटिटी चाहिए? बताइए!"
            )
        return (
            "💰 *printingtask Pricing Guide*\n\n"
            "Here is our standard rate breakdown:\n"
            "• *B/W Printing:* ₹2 / page\n"
            "• *Color Printing:* ₹10 / page\n"
            "• *Spiral Binding:* Starting at ₹35\n"
            "• *Flex Banners & Visiting Cards:* Custom sizing & bulk rates available\n\n"
            "Reply with your quantity or task details to get an exact quote!"
        )

    # Order Status Tracking
    if any(w in p for w in ["status", "track", "order", "where is", "progress"]):
        return (
            "📦 *printingtask Order Status Help*\n\n"
            "Please share your **Order ID** or phone number associated with the order. Our printingtask support team will check the production status and update you immediately!"
        )

    # Payment & Invoices
    if any(w in p for w in ["pay", "payment", "invoice", "bill", "upi", "card", "link"]):
        return (
            "💳 *printingtask Billing & Payments*\n\n"
            "We accept credit/debit cards, UPI, and online transfers. Once your quote is finalized, we will share a secure payment link directly in this chat!"
        )

    # Greetings
    if any(w in p for w in ["hi", "hello", "hey", "hola", "good morning", "good evening", "namaste", "start", "नमस्ते"]):
        if lang in ("hi", "hinglish"):
            return (
                "👋 *नमस्ते! printingtask में आपका स्वागत है*\n\n"
                "बताइए आज हम आपकी क्या मदद कर सकते हैं?\n"
                "• 🖨️ फ्लेक्स बैनर, विजिटिंग कार्ड, शादी कार्ड, पम्फलेट\n"
                "• 📄 डॉक्यूमेंट प्रिंटिंग और बाइंडिंग\n"
                "• 📦 ऑर्डर स्टेटस और डिलीवरी\n\n"
                "अपनी जरूरत या फाइल यहीं भेजें!"
            )
        return (
            "👋 *Welcome to printingtask!*\n\n"
            "Hello! I am your printingtask AI Assistant. How can I assist you today?\n\n"
            "1️⃣ *Book an Appointment or Service*\n"
            "2️⃣ *Inquire about Printing & Custom Tasks*\n"
            "3️⃣ *Request a Price Quote*\n"
            "4️⃣ *Track an Existing Order*\n"
            "5️⃣ *Speak with a Human Representative*\n\n"
            "Simply reply with your query!"
        )

    if lang in ("hi", "hinglish"):
        return (
            "🙏 *printingtask* में संपर्क करने के लिए धन्यवाद!\n\n"
            f"हमें आपका मैसेज मिल गया है: \"{user_prompt}\"\n\n"
            "कृपया बताएं आपको क्या प्रिंट करवाना है (जैसे *फ्लेक्स बैनर, विजिटिंग कार्ड, शादी कार्ड, बिल बुक*) और साइज/क्वांटिटी क्या रहेगी — हमारी टीम तुरंत रिप्लाई करेगी!"
        )

    # General Helpful Support Response
    return (
        f"Thank you for contacting printingtask! 😊\n\n"
        f"I have received your message: \"{user_prompt}\"\n\n"
        f"Our support desk is on standby. How else may I assist you with your booking or project today?"
    )

def transcribe_audio_with_sarvam(file_path: str, sarvam_api_key: str = "") -> str:
    """Transcribe an Indian voice note (Hindi, Hinglish, English) using Sarvam AI Speech-to-Text."""
    if not file_path or not os.path.exists(file_path):
        return ""
    if not sarvam_api_key or not sarvam_api_key.strip():
        return ""
    try:
        import httpx
        with open(file_path, "rb") as audio_file:
            files = {"file": (os.path.basename(file_path), audio_file, "audio/ogg")}
            data = {"model": "saaras:v3", "mode": "transcribe", "language_code": "unknown"}
            headers = {"api-subscription-key": sarvam_api_key.strip()}
            with httpx.Client(timeout=20.0) as client:
                res = client.post("https://api.sarvam.ai/speech-to-text", headers=headers, files=files, data=data)
                if res.status_code == 200:
                    payload = res.json()
                    return (payload.get("transcript") or payload.get("text") or "").strip()
                logger.warning(f"Sarvam STT returned {res.status_code}: {res.text[:200]}")
    except Exception as e:
        logger.error(f"Sarvam STT Error: {e}")
    return ""


def transcribe_audio_with_groq(file_path: str, groq_api_key: str = "", sarvam_api_key: str = "") -> str:
    """Transcribe a WhatsApp voice note: tries Sarvam AI first, then falls back to Groq Whisper."""
    if sarvam_api_key:
        text = transcribe_audio_with_sarvam(file_path, sarvam_api_key)
        if text:
            return text
    if not file_path or not os.path.exists(file_path):
        return ""
    if not groq_api_key or not groq_api_key.strip() or groq_api_key.startswith("gsk_your"):
        return ""
    try:
        client = Groq(api_key=groq_api_key.strip())
        with open(file_path, "rb") as audio_file:
            transcription = client.audio.transcriptions.create(
                file=(os.path.basename(file_path), audio_file.read()),
                model="whisper-large-v3-turbo",
                response_format="json"
            )
        text = getattr(transcription, "text", None) or (transcription.get("text") if isinstance(transcription, dict) else "")
        return (text or "").strip()
    except Exception as e:
        logger.error(f"Groq Whisper Transcription Error: {e}")
        return ""


def generate_ai_reply(user_prompt: str, groq_api_key: str = "", groq_model: str = "llama-3.3-70b-versatile") -> tuple[str, float, str]:
    """
    Generate Customer Support response with Groq Cloud AI or smart fallback.
    """
    start = time.time()
    
    if groq_api_key and groq_api_key.strip() and not groq_api_key.startswith("gsk_your"):
        try:
            client = Groq(api_key=groq_api_key.strip())
            model_to_use = groq_model if groq_model else "llama-3.3-70b-versatile"
            
            completion = client.chat.completions.create(
                model=model_to_use,
                messages=[
                    {"role": "system", "content": CUSTOMER_SUPPORT_SYSTEM_PROMPT},
                    {"role": "user", "content": user_prompt}
                ],
                temperature=0.7,
                max_completion_tokens=1024
            )
            latency = round((time.time() - start) * 1000, 2)
            reply = completion.choices[0].message.content or "No response generated."
            return reply, latency, f"Groq ({model_to_use})"
        except Exception as e:
            logger.warning(f"Groq API error ({e}), using support agent fallback.")

    # Smart fallback
    latency = round((time.time() - start) * 1000, 2)
    reply = run_smart_customer_support_fallback(user_prompt)
    return reply, max(latency, 10.0), "Customer Support Agent"
