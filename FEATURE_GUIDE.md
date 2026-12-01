# Master System Feature Guide & Technical Blueprint
## Complete Plain-English Explanation & Tech Stack for All 84 Features Across 6 Modules

> **Document Overview**: This guide is created specifically for your printing business (Visiting cards, Flex banners, Wedding cards, Vinyl glow signs, Brochures, Bill books, Stamp making). It explains every single feature in simple, jargon-free English, provides a concrete real-life printing shop scenario, outlines the business value, and details the exact technical implementation, APIs, and libraries needed to build it.

## 📊 Quick System Summary
| Module | Platform / Channel | Feature Count | Status | Primary Business Objective |
|:---|:---|:---:|:---:|:---|
| **Module 1** | **WhatsApp CRM** | 23 | 🟢 19 Live / 4 Planned | In-chat order taking, digital catalog, local outreach & UPI payments |
| **Module 2** | **Google Business Profile** | 18 | 🟡 18 Planned | Local SEO domination, 5-star Google review engine & Maps live chat |
| **Module 3** | **Meta Ads** | 12 | 🟡 12 Planned | Click-to-WhatsApp ads (₹10/lead), ROAS tracking & CAPI server sync |
| **Module 4** | **Instagram** | 10 | 🟡 10 Planned | Reel comment-to-DM automation, story mentions & visual showcases |
| **Module 5** | **Facebook & Threads** | 7 | 🟡 7 Planned | Community capture, instant lead ad ingestion & Page scheduling |
| **Module 6** | **Calling & Cloud PBX** | 14 | 🟡 14 Planned | In-browser softphone, screen popups, AI summaries & missed call recovery |
| **TOTAL** | **Entire System** | **84** | **19 Live / 65 Planned** | **Complete Unified Customer Growth Platform** |

## 🏗️ High-Level System Architecture

```mermaid
flowchart TB
    subgraph INBOUND["Channels & Customer Inquiries"]
        WA["WhatsApp Cloud API (2-Way Chats & Catalogs)"]
        GBP["Google Maps & Search (Reviews & Business Chat)"]
        META["Meta Ads (Click-to-WhatsApp & Lead Forms)"]
        IG["Instagram (Reel Comments, Stories & DMs)"]
        FB["Facebook Page & Threads (Messenger & Posts)"]
        TEL["Cloud PBX (Inbound Calls & WebRTC Softphone)"]
    end

    subgraph CORE["Central Printing CRM Backend (Hostinger / Python / PHP)"]
        ROUTER["Unified Webhook & Event Dispatcher"]
        AI["AI Engine (Gemini 1.5 Flash / Groq LLaMA 3.1)"]
        DB[("Central SQLite Database: Orders, Customers & Chats")]
        VOICE["Speech-to-Text (Whisper / Deepgram) & PBX Engine"]
    end

    subgraph OPERATOR["Operator Desktop Workstation (Browser Dashboard)"]
        LIVECHAT["Unified 2-Way Multi-Channel Inbox"]
        SOFTPHONE["WebRTC Softphone & Customer 360 Pop-up"]
        BROADCAST["Bulk Campaign Dispatcher & Template Manager"]
        ORDERS["Order Pipeline & Instant UPI Payment Links"]
    end

    WA --> ROUTER
    GBP --> ROUTER
    META --> ROUTER
    IG --> ROUTER
    FB --> ROUTER
    TEL --> ROUTER

    ROUTER --> DB
    ROUTER --> AI
    TEL --> VOICE --> DB
    DB --> LIVECHAT
    DB --> SOFTPHONE
    DB --> BROADCAST
    DB --> ORDERS
```

---

## 📌 Navigation Index
- [Module 1: WhatsApp CRM (Active System)](#whatsapp) (23 Features)
- [Module 2: Google Business Profile (Local Search & Maps)](#gbp) (18 Features)
- [Module 3: Meta Ads (Facebook & Instagram Advertising)](#meta_ads) (12 Features)
- [Module 4: Instagram (Organic Visuals & Direct Messages)](#instagram) (10 Features)
- [Module 5: Facebook & Threads (Community & Lead Capture)](#facebook_threads) (7 Features)
- [Module 6: Calling & Cloud PBX (Telephony & Smart Call Handling)](#calling) (14 Features)

---

<a id="whatsapp"></a>
## 💬 Module 1: WhatsApp CRM (Active System)
**Total Features in this Module**: 23

> The core sales, messaging, and order-taking hub. Customers in India prefer WhatsApp for discussing print requirements, sending design PDFs/images, reviewing digital proofs, and confirming orders.

### Module Feature Summary Table
| # | Feature Name | Status | Technical Implementation |
|:---:|:---|:---:|:---|
| 1 | **Real-Time Analytics Dashboard** | 🟢 Active (Live) | `Frontend: JavaScript (app` |
| 2 | **Interactive Message Templates** | 🟢 Active (Live) | `Meta WhatsApp Business Cloud API (`/v20` |
| 3 | **Bulk Send via Templates** | 🟢 Active (Live) | `Meta Cloud API Batch Endpoint, PHP background worker / Python task runner with queue throttling (10-15 messages per second to maintain tier health)` |
| 4 | **Test AI Live Simulator** | 🟢 Active (Live) | `Frontend: app` |
| 5 | **Live Webhook Stream Inspector** | 🟢 Active (Live) | `Meta Webhooks listener (`webhook` |
| 6 | **Consultations & Appointments CRM** | 🟢 Active (Live) | `SQLite `bookings` table, PHP REST endpoints (`/api/bookings`), interactive appointment calendar in app` |
| 7 | **CSV Drag-and-Drop & Column Mapper** | 🟢 Active (Live) | `PapaParse / HTML5 File API in app` |
| 8 | **Built-in Betul Business Directory** | 🟢 Active (Live) | `CSV asset `static/sample_leads` |
| 9 | **Groq LLaMA 3 AI Personalization Engine** | 🟢 Active (Live) | `Groq Cloud API (`llama-3` |
| 10 | **Editable Campaign Review Table** | 🟢 Active (Live) | `Editable HTML5 Table (ContentEditable / DataGrid) in app` |
| 11 | **Safe Batch Dispatch with Throttling** | 🟢 Active (Live) | `JavaScript `setTimeout` / `async-await` throttle loop in frontend, coupled with backend asynchronous queue worker` |
| 12 | **24-Hour Free Window Live Tracker** | 🟢 Active (Live) | `SQLite last inbound message timestamp comparison (`strftime('%s', 'now') - last_inbound_ts`), client-side countdown timer in app` |
| 13 | **One-Click Free Promo Dispatch** | 🟢 Active (Live) | `Meta Cloud API session message endpoint (`type: text` / `type: image`), triggered from app` |
| 14 | **Eligible Free Promo Inbox Filter** | 🟢 Active (Live) | `Frontend filtering logic in app` |
| 15 | **Smart Customer Name Resolution Hierarchy** | 🟢 Active (Live) | `Coalesce hierarchy in SQLite & PHP: `COALESCE(leads` |
| 16 | **Conversation Deduplication & Sanitation** | 🟢 Active (Live) | `E` |
| 17 | **Timestamp & Channel Badge Resolution** | 🟢 Active (Live) | `JavaScript `Intl` |
| 18 | **Hostinger Native PHP Webhook & Bot Engine** | 🟢 Active (Live) | `Native PHP 8` |
| 19 | **Gating & Database Isolation** | 🟢 Active (Live) | `Database flag `is_test = 0` vs `is_test = 1`, route isolation in `api` |
| 20 | **WhatsApp Product Catalog Manager** | 🟡 Planned | `Meta Commerce Manager Catalog API (`/{catalog_id}/products`), sync engine with local SQLite product database` |
| 21 | **In-Chat Shopping Cart & Order Checkout** | 🟡 Planned | `Meta Catalog Message API (`type: order`), WhatsApp webhook event `messages` |
| 22 | **WhatsApp Flows (Interactive In-Chat Forms)** | 🟡 Planned | `Meta WhatsApp Flows API (JSON Flow definition), Flow Data Exchange Endpoint (`flows/data_exchange`), private/public RSA key encryption` |
| 23 | **WhatsApp Native UPI & Payment Links** | 🟡 Planned | `UPI Deep Link (`upi://pay?pa=` |


### Detailed Feature-by-Feature Explanations

#### 1. Real-Time Analytics Dashboard
🟢 **Status: Active & Verified in Live System**

**❓ What is this feature? (Simple Explanation):**
A live control screen on your computer that shows you at a glance how many new inquiries arrived today, how many quotes you sent, and which customer conversations are currently open.

**🏢 Real-Life Printing Press Example:**
At 11 AM, the shop owner looks at the dashboard and instantly sees that 14 customers messaged about flex banners and wedding invitations today, with 3 customers waiting for a final price quote.

**💡 Business Value for Your Shop:**
Gives you 100% visibility over shop sales without having to check individual mobile phones or ask staff for updates.

**⚙️ Technology & APIs to Build This:**
```text
Frontend: JavaScript (app.js) with live polling / Server-Sent Events. Backend: PHP (api.php) / Python (index.py). Database: SQLite (messages table COUNT queries).
```

---

#### 2. Interactive Message Templates
🟢 **Status: Active & Verified in Live System**

**❓ What is this feature? (Simple Explanation):**
Pre-approved WhatsApp messages that include clickable buttons like 'View Rate Card', 'Talk to Designer', or 'Confirm Order', allowing customers to answer with a single tap instead of typing long sentences.

**🏢 Real-Life Printing Press Example:**
When a customer asks 'What are your rates?', you click one button to send an official WhatsApp card with buttons: [Visiting Cards] [Flex Banners] [Brochures]. The customer taps 'Visiting Cards' and gets instant rates.

**💡 Business Value for Your Shop:**
Saves your operators from typing the same price list 50 times a day and makes your business look professional.

**⚙️ Technology & APIs to Build This:**
```text
Meta WhatsApp Business Cloud API (`/v20.0/{phone_number_id}/messages` with `type: template`), UI Modal in app.js, backend template parser in api.php.
```

---

#### 3. Bulk Send via Templates
🟢 **Status: Active & Verified in Live System**

**❓ What is this feature? (Simple Explanation):**
The ability to send a pre-approved WhatsApp message (like a festival discount or election printing announcement) to 50, 100, or 500 customers at once without getting your number banned.

**🏢 Real-Life Printing Press Example:**
Before Diwali, you send a bulk template to 200 local retail shops in Betul offering '20% off on New Year Calendars and Sweet Box Stickers'. 35 shops reply to place orders.

**💡 Business Value for Your Shop:**
Brings in immediate bulk orders during peak seasons with zero door-to-door sales effort.

**⚙️ Technology & APIs to Build This:**
```text
Meta Cloud API Batch Endpoint, PHP background worker / Python task runner with queue throttling (10-15 messages per second to maintain tier health).
```

---

#### 4. Test AI Live Simulator
🟢 **Status: Active & Verified in Live System**

**❓ What is this feature? (Simple Explanation):**
A safe testing sandbox inside your dashboard where you can chat with your automated AI bot as if you were a customer, checking how it answers price questions before turning it on for real clients.

**🏢 Real-Life Printing Press Example:**
You type: 'How much for 500 matte finish visiting cards with UV embossing?' into the test simulator to verify the AI quotes the correct price (₹850) and turnaround time (2 days).

**💡 Business Value for Your Shop:**
Prevents embarrassing bot mistakes or wrong price quotes from ever reaching real customers.

**⚙️ Technology & APIs to Build This:**
```text
Frontend: app.js simulated chat window. Backend: `/api/test-bot` calling Groq LLaMA 3 / Gemini Pro with printing rate system prompts.
```

---

#### 5. Live Webhook Stream Inspector
🟢 **Status: Active & Verified in Live System**

**❓ What is this feature? (Simple Explanation):**
A real-time diagnostic window that shows every technical signal coming from WhatsApp, such as message sent, message delivered (double tick), message read (blue tick), or customer typing.

**🏢 Real-Life Printing Press Example:**
If a customer claims 'I never received your design proof', the operator checks the stream inspector and verifies the message was delivered at 3:15 PM and read (blue tick) at 3:18 PM.

**💡 Business Value for Your Shop:**
Eliminates disputes regarding proof approvals and confirms whether Meta's servers are delivering your messages.

**⚙️ Technology & APIs to Build This:**
```text
Meta Webhooks listener (`webhook.php` / `index.py`), WebSockets or server polling to render JSON payloads live in app.js.
```

---

#### 6. Consultations & Appointments CRM
🟢 **Status: Active & Verified in Live System**

**❓ What is this feature? (Simple Explanation):**
A built-in calendar and appointment tracker where customers can book a dedicated time slot to visit your shop, sit with a graphic designer, and inspect physical paper and wedding card samples.

**🏢 Real-Life Printing Press Example:**
A bridegroom's family books a 4:00 PM Saturday appointment via WhatsApp to review premium velvet wedding card samples and choose fonts with the senior designer.

**💡 Business Value for Your Shop:**
Prevents overcrowding in your design cabin and gives high-value clients VIP attention, increasing conversion on premium orders.

**⚙️ Technology & APIs to Build This:**
```text
SQLite `bookings` table, PHP REST endpoints (`/api/bookings`), interactive appointment calendar in app.js.
```

---

#### 7. CSV Drag-and-Drop & Column Mapper
🟢 **Status: Active & Verified in Live System**

**❓ What is this feature? (Simple Explanation):**
A tool where you can drag any Excel or CSV file of customer contacts into your browser, and it automatically detects which column is the Name, Phone Number, and Business Type.

**🏢 Real-Life Printing Press Example:**
You receive a list of 150 school principals in Betul district. You drag the file into the screen, match 'Mobile' to Phone and 'School Name' to Company, and it's instantly ready for outreach.

**💡 Business Value for Your Shop:**
Saves hours of manual copy-pasting and formatting phone numbers with country codes (+91).

**⚙️ Technology & APIs to Build This:**
```text
PapaParse / HTML5 File API in app.js, dynamic regex column auto-detection, phone number sanitizer (E.164 +91 prefix).
```

---

#### 8. Built-in Betul Business Directory
🟢 **Status: Active & Verified in Live System**

**❓ What is this feature? (Simple Explanation):**
A verified pre-loaded database of 88 local Betul businesses (doctors, hospitals, coaching centers, jewelry showrooms, grocery stores, auto dealers) built right into the software.

**🏢 Real-Life Printing Press Example:**
You want to offer prescription pads and doctor files. You filter the directory by 'Hospitals & Clinics' and instantly have 25 verified phone numbers ready for personalized messaging.

**💡 Business Value for Your Shop:**
Instant access to local B2B printing clients without buying third-party marketing databases.

**⚙️ Technology & APIs to Build This:**
```text
CSV asset `static/sample_leads.csv`, loaded directly into memory or SQLite with category and neighborhood indexing.
```

---

#### 9. Groq LLaMA 3 AI Personalization Engine
🟢 **Status: Active & Verified in Live System**

**❓ What is this feature? (Simple Explanation):**
An ultra-fast artificial intelligence engine that writes unique, personalized messages for every single business on your list instead of sending spammy copy-paste blasts.

**🏢 Real-Life Printing Press Example:**
For a dental clinic, it writes: 'Dr. Verma, need new appointment slips or tooth care pamphlets for your clinic?'; for a jewelry shop, it writes: 'Mr. Soni, upgrading your festive gold guarantee cards and carry bags?'

**💡 Business Value for Your Shop:**
Personalized messages get 4x to 6x higher reply rates than generic advertisements.

**⚙️ Technology & APIs to Build This:**
```text
Groq Cloud API (`llama-3.1-70b-versatile` / `llama3-8b-8192`), system prompt fine-tuned with printing press catalog, PHP/Python cURL client.
```

---

#### 10. Editable Campaign Review Table
🟢 **Status: Active & Verified in Live System**

**❓ What is this feature? (Simple Explanation):**
A preview spreadsheet screen where you can read and edit all AI-generated messages before any message is actually sent to customers.

**🏢 Real-Life Printing Press Example:**
Before launching a campaign to 50 local schools, you review the table and notice one school's name is misspelled. You double-click the cell, fix the spelling, and click 'Approve'.

**💡 Business Value for Your Shop:**
Gives you complete human control over automated campaigns so no incorrect message ever leaves your shop.

**⚙️ Technology & APIs to Build This:**
```text
Editable HTML5 Table (ContentEditable / DataGrid) in app.js with local state management before committing to dispatch queue.
```

---

#### 11. Safe Batch Dispatch with Throttling
🟢 **Status: Active & Verified in Live System**

**❓ What is this feature? (Simple Explanation):**
A smart sending system that automatically pauses between messages (e.g. sends 1 message every 3 to 5 seconds) so WhatsApp never flags your phone number as a robotic spammer.

**🏢 Real-Life Printing Press Example:**
You launch a broadcast to 200 businesses. The software sends message #1, waits 3.8 seconds, sends #2, waits 4.2 seconds, keeping your WhatsApp phone number in the safe 'Green Tier'.

**💡 Business Value for Your Shop:**
Protects your primary business WhatsApp phone number from being blocked or restricted by Meta.

**⚙️ Technology & APIs to Build This:**
```text
JavaScript `setTimeout` / `async-await` throttle loop in frontend, coupled with backend asynchronous queue worker.
```

---

#### 12. 24-Hour Free Window Live Tracker
🟢 **Status: Active & Verified in Live System**

**❓ What is this feature? (Simple Explanation):**
A visual countdown timer showing how much time you have left to chat with a customer for FREE before Meta charges you for sending an outbound template.

**🏢 Real-Life Printing Press Example:**
A customer messages 'Do you print bill books?' at 10:00 AM. A timer appears: 'Free Window: 23h 59m'. You can send them 50 messages, PDFs, and quotes completely free until 10:00 AM tomorrow.

**💡 Business Value for Your Shop:**
Saves thousands of rupees in WhatsApp conversation charges by prioritizing replies to customers who are in the free session window.

**⚙️ Technology & APIs to Build This:**
```text
SQLite last inbound message timestamp comparison (`strftime('%s', 'now') - last_inbound_ts`), client-side countdown timer in app.js.
```

---

#### 13. One-Click Free Promo Dispatch
🟢 **Status: Active & Verified in Live System**

**❓ What is this feature? (Simple Explanation):**
A quick-send button that allows you to send rich promotional flyers, offers, and sample photos to customers currently inside the free 24-hour window without paying Meta any fee.

**🏢 Real-Life Printing Press Example:**
A client just finalized their visiting card order. Because they are in the free window, you click one button to also send them your Flex Banner and Letterhead catalog at ₹0 cost.

**💡 Business Value for Your Shop:**
Generates immediate cross-selling orders (e.g., selling rubber stamps to visiting card buyers) at 100% profit margin.

**⚙️ Technology & APIs to Build This:**
```text
Meta Cloud API session message endpoint (`type: text` / `type: image`), triggered from app.js quick-promo modal.
```

---

#### 14. Eligible Free Promo Inbox Filter
🟢 **Status: Active & Verified in Live System**

**❓ What is this feature? (Simple Explanation):**
A one-click filter tab in your inbox that hides all old chats and only shows customers whose 24-hour free messaging window is actively running right now.

**🏢 Real-Life Printing Press Example:**
At 4:00 PM, an operator clicks 'Active Free Windows' and gets a list of 18 customers who messaged today, quickly following up with all 18 to close deals before the free window expires.

**💡 Business Value for Your Shop:**
Ensures no hot lead slips through the cracks and maximizes sales conversion during free messaging hours.

**⚙️ Technology & APIs to Build This:**
```text
Frontend filtering logic in app.js (`Date.now() - chat.last_inbound < 86400000`) and SQL `WHERE strftime('%s','now') - last_inbound_timestamp < 86400`.
```

---

#### 15. Smart Customer Name Resolution Hierarchy
🟢 **Status: Active & Verified in Live System**

**❓ What is this feature? (Simple Explanation):**
An intelligent name finder that automatically determines the real person's name by checking: 1st Saved Contact Name, 2nd WhatsApp Profile Name, 3rd Campaign Lead Name, and never shows ugly labels like 'undefined' or 'Campaign Outreach'.

**🏢 Real-Life Printing Press Example:**
A customer whose WhatsApp username is 'anilpawar876' messages you. The system displays 'Anil Pawar' cleanly in the inbox header, search bar, and message bubbles.

**💡 Business Value for Your Shop:**
Your staff always knows who they are talking to, making conversations personal, respectful, and organized.

**⚙️ Technology & APIs to Build This:**
```text
Coalesce hierarchy in SQLite & PHP: `COALESCE(leads.name, wa_profile_name, phone_number)`, regex sanitation in app.js.
```

---

#### 16. Conversation Deduplication & Sanitation
🟢 **Status: Active & Verified in Live System**

**❓ What is this feature? (Simple Explanation):**
A cleanup mechanism that ensures every customer has exactly ONE clean conversation thread, merging duplicate records even if numbers are stored with or without +91 or leading zeros.

**🏢 Real-Life Printing Press Example:**
Whether a customer enters their number as `9826012345`, `09826012345`, or `+91 98260 12345`, all their chats, invoices, and design proofs stay inside one single customer history.

**💡 Business Value for Your Shop:**
Prevents split chats, lost design files, and customer confusion.

**⚙️ Technology & APIs to Build This:**
```text
E.164 phone normalization function (`preg_replace('/[^0-9]/', '', $phone)` -> trim leading 91/0 -> standard 10-digit primary key in SQLite).
```

---

#### 17. Timestamp & Channel Badge Resolution
🟢 **Status: Active & Verified in Live System**

**❓ What is this feature? (Simple Explanation):**
Displays accurate local Indian Standard Time (IST) for every message and adds a clear icon showing whether the message came from WhatsApp, Instagram, Google, or Phone Call.

**🏢 Real-Life Printing Press Example:**
The chat screen displays 'Today, 2:45 PM' with a green WhatsApp icon next to the message, so the operator knows exactly when and where the customer contacted the shop.

**💡 Business Value for Your Shop:**
Prevents timezone confusion and lets operators see which marketing channel is driving the most inquiries.

**⚙️ Technology & APIs to Build This:**
```text
JavaScript `Intl.DateTimeFormat` with `timeZone: 'Asia/Kolkata'`, channel badge rendering in chat header.
```

---

#### 18. Hostinger Native PHP Webhook & Bot Engine
🟢 **Status: Active & Verified in Live System**

**❓ What is this feature? (Simple Explanation):**
The ultra-lightweight, 24/7 server engine hosted on your Hostinger account that receives WhatsApp messages instantly and sends back automated replies in less than 1 second.

**🏢 Real-Life Printing Press Example:**
A customer messages your shop on Sunday midnight asking for visiting card prices. The Hostinger engine replies in 800 milliseconds with the catalog, even while your shop is closed and your computer is turned off.

**💡 Business Value for Your Shop:**
Zero monthly cloud server bills (runs on standard shared hosting) with 99.9% uptime.

**⚙️ Technology & APIs to Build This:**
```text
Native PHP 8.x (`webhook.php`, `api.php`), SQLite3 database, `.htaccess` URL rewrite rules, optimized for shared/VPS hosting.
```

---

#### 19. Gating & Database Isolation
🟢 **Status: Active & Verified in Live System**

**❓ What is this feature? (Simple Explanation):**
A security system that ensures test messages, internal staff notes, and campaign drafts never corrupt or mix up your live customer chat database.

**🏢 Real-Life Printing Press Example:**
When an operator tests a new price prompt or runs an outreach simulation, those test chats are kept in a separate sandbox and do not clutter the real customer order screen.

**💡 Business Value for Your Shop:**
Keeps your production customer records 100% clean, accurate, and audit-proof.

**⚙️ Technology & APIs to Build This:**
```text
Database flag `is_test = 0` vs `is_test = 1`, route isolation in `api.php`, separate sandbox session keys.
```

---

#### 20. WhatsApp Product Catalog Manager
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
A visual menu inside WhatsApp where customers can browse your entire printing collection (Visiting Cards, Flex, Sunpack Sheets, Acrylic Letters, Rubber Stamps, Letterheads) with photos and prices.

**🏢 Real-Life Printing Press Example:**
A customer taps 'View Catalog' on your WhatsApp profile and browses through 20 different wedding card designs with photos, paper GSM specs, and prices per 100 cards.

**💡 Business Value for Your Shop:**
Customers can browse your shop inventory directly on their phone screen without having to wait for a salesperson to send photos manually.

**⚙️ Technology & APIs to Build This:**
```text
Meta Commerce Manager Catalog API (`/{catalog_id}/products`), sync engine with local SQLite product database.
```

---

#### 21. In-Chat Shopping Cart & Order Checkout
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Allows customers to select multiple printing items from your catalog, choose quantities (e.g., 2 Flex Banners + 1000 Pamphlets), and submit a formal order directly inside WhatsApp.

**🏢 Real-Life Printing Press Example:**
A coaching center owner opens your catalog, selects '1000 Double-side Flyers' and '1 Flex Banner (8x3 ft)', and clicks 'Send Cart to Business'. Your dashboard receives the structured order instantly.

**💡 Business Value for Your Shop:**
Eliminates messy back-and-forth messaging and provides an exact itemized list of what the customer wants to order.

**⚙️ Technology & APIs to Build This:**
```text
Meta Catalog Message API (`type: order`), WhatsApp webhook event `messages.order`, orders table in SQLite.
```

---

#### 22. WhatsApp Flows (Interactive In-Chat Forms)
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
A native pop-up form that opens right inside WhatsApp where the customer enters exact banner dimensions (Width x Height in feet), selects banner material (Star Flex, Normal, Vinyl), and types their shop name.

**🏢 Real-Life Printing Press Example:**
When a customer asks for a flex quote, you trigger a 1-tap form: [Width: 10 ft] [Height: 4 ft] [Material: Star Flex] [Grommets: Yes]. The customer submits it, and the bot calculates the square footage (40 sqft) and price (₹1,200) automatically.

**💡 Business Value for Your Shop:**
Eliminates incomplete orders and design mistakes by forcing customers to provide exact dimensions before printing begins.

**⚙️ Technology & APIs to Build This:**
```text
Meta WhatsApp Flows API (JSON Flow definition), Flow Data Exchange Endpoint (`flows/data_exchange`), private/public RSA key encryption.
```

---

#### 23. WhatsApp Native UPI & Payment Links
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Sends an instant UPI payment request or QR code directly inside the chat so customers can pay via PhonePe, Google Pay, or Paytm with one click to confirm their printing job.

**🏢 Real-Life Printing Press Example:**
Once the flex design proof is approved, the bot sends: 'Your total for 2 banners is ₹1,400. Tap here to pay via PhonePe/GPay'. As soon as they pay, the job is automatically moved to the 'Ready to Print' queue.

**💡 Business Value for Your Shop:**
Guarantees advance payment before you print, completely eliminating unpaid or abandoned print jobs.

**⚙️ Technology & APIs to Build This:**
```text
UPI Deep Link (`upi://pay?pa=...&pn=...&am=1400`), Razorpay / Cashfree / PhonePe Payment Gateway Webhooks.
```

---

<a id="gbp"></a>
## 📍 Module 2: Google Business Profile (Local Search & Maps)
**Total Features in this Module**: 18

> The primary channel for capturing high-intent local customers who search on Google for 'printing press near me', 'flex printing Betul', or 'visiting card makers'. This module keeps your business profile rank high, manages customer reviews, and turns Google searchers into WhatsApp leads.

### Module Feature Summary Table
| # | Feature Name | Status | Technical Implementation |
|:---:|:---|:---:|:---|
| 1 | **GBP Profile Details & Location Sync** | 🟡 Planned | `Google Business Profile API (`mybusinessbusinessinformation` |
| 2 | **Operating Hours & Holiday Schedule** | 🟡 Planned | `Google Business Profile Locations API (`regularHours`, `specialHours` fields)` |
| 3 | **Store Highlights & Attributes** | 🟡 Planned | `Google Business Profile API (`attributes` collection)` |
| 4 | **Listing Health & Verification Monitor** | 🟡 Planned | `GBP Verification API & Account Management API (`locations` |
| 5 | **Google Reviews & Star Ratings Feed** | 🟡 Planned | `Google My Business Reviews API (`mybusiness` |
| 6 | **AI Google Review Auto-Responder** | 🟡 Planned | `Google Reviews API (`reviews` |
| 7 | **Review Flagging & Dispute Flow** | 🟡 Planned | `Google Maps Review Policy Compliance workflow, GBP Review Dispute Deep-link` |
| 8 | **Post-Delivery WhatsApp Review Booster** | 🟡 Planned | `WhatsApp Cloud API template triggered automatically when order status in SQLite transitions to `Delivered`` |
| 9 | **Printable In-Store Review QR Standee** | 🟡 Planned | `Google Place Review Link (`https://search` |
| 10 | **Google Posts & Offer Publisher** | 🟡 Planned | `Google Business Profile Local Posts API (`localPosts` |
| 11 | **Google Posts Performance Analytics** | 🟡 Planned | `Google Business Profile Performance API (`reportInsights`)` |
| 12 | **Shop & Machinery Media Manager** | 🟡 Planned | `Google Business Profile Media API (`media` |
| 13 | **Customer Photo Monitoring** | 🟡 Planned | `Google Business Profile Media API with webhooks / periodic polling` |
| 14 | **Google Q&A Monitor & Auto-Seeding** | 🟡 Planned | `Google Business Profile Q&A API (`questions` |
| 15 | **Google Search & Maps Visitor Stats** | 🟡 Planned | `Google Business Profile Performance API (`fetchMultiDailyMetricsTimeSeries`)` |
| 16 | **Customer Action Tracking (Calls & Directions)** | 🟡 Planned | `Google Business Profile Performance API (`BUSINESS_IMPRESSIONS_DESKTOP_MAPS`, `CALL_CLICKS`, `DRIVING_DIRECTIONS`)` |
| 17 | **Search Keywords Query Report** | 🟡 Planned | `Google Business Profile Performance API (`SEARCH_KEYWORDS` metric)` |
| 18 | **Google Business Messages (Maps Live Chat)** | 🟡 Planned | `Google Business Messages API (v1), Webhook routing into SQLite unified chats table` |


### Detailed Feature-by-Feature Explanations

#### 1. GBP Profile Details & Location Sync
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Keeps your shop's official business name, exact Google Maps pin, phone number, website link, and address synchronized from your CRM to Google Maps.

**🏢 Real-Life Printing Press Example:**
If your shop shifts to a new address near Betul Railway Station, you update it once in your CRM, and it automatically updates on Google Maps for thousands of searchers.

**💡 Business Value for Your Shop:**
Ensures customers never drive to the wrong location or dial an old, disconnected phone number.

**⚙️ Technology & APIs to Build This:**
```text
Google Business Profile API (`mybusinessbusinessinformation.googleapis.com/v1/locations`).
```

---

#### 2. Operating Hours & Holiday Schedule
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Automatically updates your shop opening/closing hours and special festival holidays (Holi, Diwali, Independence Day) on Google Maps.

**🏢 Real-Life Printing Press Example:**
On Diwali, your CRM marks your shop as 'Open till 10:00 PM for urgent printing', letting festival shoppers know they can still get banners and stickers printed.

**💡 Business Value for Your Shop:**
Prevents frustrated customers from showing up when the shop is closed and marks you 'Open Now' when competitors are closed.

**⚙️ Technology & APIs to Build This:**
```text
Google Business Profile Locations API (`regularHours`, `specialHours` fields).
```

---

#### 3. Store Highlights & Attributes
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Displays special badges on Google Maps like 'In-store pickup', 'Same-day delivery', 'Wheelchair accessible', and 'Credit cards accepted'.

**🏢 Real-Life Printing Press Example:**
A customer searching for 'urgent same-day visiting cards' sees your Google listing highlighted with the 'Same-day delivery' and 'In-store pickup' badges and chooses you over competitors.

**💡 Business Value for Your Shop:**
Improves your Google Maps ranking and makes your listing stand out in local search results.

**⚙️ Technology & APIs to Build This:**
```text
Google Business Profile API (`attributes` collection).
```

---

#### 4. Listing Health & Verification Monitor
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
A daily health check that monitors your Google Business profile to ensure your listing is active, verified, and has not been suspended or maliciously edited by competitors.

**🏢 Real-Life Printing Press Example:**
If a competitor suggests an edit to Google saying your shop is 'Permanently Closed', your CRM alerts you immediately so you can reject the fake edit before losing business.

**💡 Business Value for Your Shop:**
Protects your most valuable local search presence from sabotage and unexpected suspensions.

**⚙️ Technology & APIs to Build This:**
```text
GBP Verification API & Account Management API (`locations.getVerificationState`).
```

---

#### 5. Google Reviews & Star Ratings Feed
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
A central screen in your CRM showing all new 5-star, 4-star, and negative reviews posted on Google Maps by customers.

**🏢 Real-Life Printing Press Example:**
A customer leaves a 5-star review saying 'Best flex banner quality in Betul'. It pops up on your CRM dashboard within 60 seconds.

**💡 Business Value for Your Shop:**
Keeps your team aware of customer satisfaction levels without having to manually open Google Maps every day.

**⚙️ Technology & APIs to Build This:**
```text
Google My Business Reviews API (`mybusiness.googleapis.com/v4/accounts/{accountId}/locations/{locationId}/reviews`).
```

---

#### 6. AI Google Review Auto-Responder
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
An artificial intelligence helper that instantly writes polite, professional, and SEO-friendly responses to Google reviews on your behalf.

**🏢 Real-Life Printing Press Example:**
When a customer reviews 'Fast delivery of wedding cards', the AI replies: 'Thank you Mr. Sharma! We are thrilled you loved your wedding cards. We look forward to serving you again for all your printing needs in Betul!'

**💡 Business Value for Your Shop:**
Google rewards shops that respond quickly to reviews by ranking them higher in the Maps 3-Pack.

**⚙️ Technology & APIs to Build This:**
```text
Google Reviews API (`reviews.reply`), Gemini 1.5 Flash / Groq LLaMA 3 for sentiment-based reply generation.
```

---

#### 7. Review Flagging & Dispute Flow
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
A 1-click tool to report fake, abusive, or competitor-generated 1-star reviews directly to Google support for removal.

**🏢 Real-Life Printing Press Example:**
A fake account posts a 1-star review with no text. The operator clicks 'Report to Google' with pre-filled violation categories (Spam/Conflict of Interest).

**💡 Business Value for Your Shop:**
Maintains a high 4.8+ star rating by legally removing spam and fake reviews.

**⚙️ Technology & APIs to Build This:**
```text
Google Maps Review Policy Compliance workflow, GBP Review Dispute Deep-link.
```

---

#### 8. Post-Delivery WhatsApp Review Booster
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Automatically sends a polite WhatsApp message to the customer 2 hours after their print order is completed, asking them to leave a 5-star Google review.

**🏢 Real-Life Printing Press Example:**
A customer collects 500 visiting cards at 2:00 PM. At 4:00 PM, their WhatsApp receives: 'Hi Rajesh! Hope you loved your new visiting cards. Could you take 10 seconds to give us a 5-star rating on Google? [Tap Here to Review]'.

**💡 Business Value for Your Shop:**
Generates 20 to 50 new 5-star Google reviews every single month on auto-pilot, making you the #1 rated printer in your city.

**⚙️ Technology & APIs to Build This:**
```text
WhatsApp Cloud API template triggered automatically when order status in SQLite transitions to `Delivered`.
```

---

#### 9. Printable In-Store Review QR Standee
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Generates a high-resolution, print-ready QR code standee design to place on your shop's delivery counter so visiting customers can scan and review instantly.

**🏢 Real-Life Printing Press Example:**
While waiting for their bill or banner packaging, the customer scans the acrylic counter standee with their phone, which instantly opens the Google 5-star rating screen.

**💡 Business Value for Your Shop:**
Captures reviews from walk-in customers who might otherwise forget to review after leaving the shop.

**⚙️ Technology & APIs to Build This:**
```text
Google Place Review Link (`https://search.google.com/local/writereview?placeid=...`), SVG/PNG QR Code Generator (qrcode.js / Python Pillow).
```

---

#### 10. Google Posts & Offer Publisher
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Publish special festival offers, new machinery announcements, and sample photos directly onto your Google Maps listing.

**🏢 Real-Life Printing Press Example:**
You post an update on Google: 'New Heidelberg Offset Machine installed! Special ₹450 offer for 1000 Visiting Cards this week only. Call now!'

**💡 Business Value for Your Shop:**
Google posts appear right under your shop name when people search for printing presses, driving direct phone calls.

**⚙️ Technology & APIs to Build This:**
```text
Google Business Profile Local Posts API (`localPosts.create`).
```

---

#### 11. Google Posts Performance Analytics
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Tracks how many people viewed your Google posts and how many clicked the 'Call Now' or 'Visit Website' button.

**🏢 Real-Life Printing Press Example:**
Your CRM dashboard reveals that your 'Diwali Banner Discount' post was viewed by 1,420 local customers and resulted in 38 direct phone calls.

**💡 Business Value for Your Shop:**
Tells you exactly which marketing offers attract the most paying customers.

**⚙️ Technology & APIs to Build This:**
```text
Google Business Profile Performance API (`reportInsights`).
```

---

#### 12. Shop & Machinery Media Manager
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Upload and manage high-quality photos of your printing machines, showroom interior, banner printing setup, and finished samples on Google Maps.

**🏢 Real-Life Printing Press Example:**
You upload a video of your 10-foot outdoor flex printer in action and a gallery of glossy gold-foiled wedding cards to your Google profile.

**💡 Business Value for Your Shop:**
Listings with 50+ photos receive 42% more requests for directions on Google Maps than listings without photos.

**⚙️ Technology & APIs to Build This:**
```text
Google Business Profile Media API (`media.create`, `media.list`).
```

---

#### 13. Customer Photo Monitoring
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Alerts you whenever a customer or visitor uploads a photo to your Google Maps listing, allowing you to feature great photos or report blurry/irrelevant ones.

**🏢 Real-Life Printing Press Example:**
A satisfied customer posts a photo of their new shop glow sign printed by you. Your CRM alerts you so you can share and promote that photo.

**💡 Business Value for Your Shop:**
Keeps your Google photo gallery looking professional, crisp, and attractive.

**⚙️ Technology & APIs to Build This:**
```text
Google Business Profile Media API with webhooks / periodic polling.
```

---

#### 14. Google Q&A Monitor & Auto-Seeding
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Pre-populates frequently asked questions on Google Maps (like 'Do you print bill books?', 'What is minimum banner size?') and alerts you when a searcher asks a new question.

**🏢 Real-Life Printing Press Example:**
A user asks on Google: 'Do you design logos also or only print?'. The CRM immediately alerts your operator to answer: 'Yes, we have 3 in-house graphic designers for custom logo and banner design!'.

**💡 Business Value for Your Shop:**
Answers customer questions publicly so all future Google searchers get immediate answers and trust your business.

**⚙️ Technology & APIs to Build This:**
```text
Google Business Profile Q&A API (`questions.list`, `questions.answers.create`).
```

---

#### 15. Google Search & Maps Visitor Stats
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Shows you how many people found your shop on Google Search vs Google Maps, and whether they found you on mobile or desktop.

**🏢 Real-Life Printing Press Example:**
Monthly report shows 8,500 people searched for your shop on Google Maps mobile app, with 70% searching between 10 AM and 6 PM.

**💡 Business Value for Your Shop:**
Helps you understand when and how your potential clients are looking for printing services.

**⚙️ Technology & APIs to Build This:**
```text
Google Business Profile Performance API (`fetchMultiDailyMetricsTimeSeries`).
```

---

#### 16. Customer Action Tracking (Calls & Directions)
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Tracks the exact number of people who clicked 'Call', 'Get Directions', or 'Website' on your Google profile.

**🏢 Real-Life Printing Press Example:**
Shows that in the last 30 days, 215 people clicked 'Call' and 180 people tapped 'Directions' to drive directly to your printing shop.

**💡 Business Value for Your Shop:**
Proves the exact financial return generated by your Google Maps listing.

**⚙️ Technology & APIs to Build This:**
```text
Google Business Profile Performance API (`BUSINESS_IMPRESSIONS_DESKTOP_MAPS`, `CALL_CLICKS`, `DRIVING_DIRECTIONS`).
```

---

#### 17. Search Keywords Query Report
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Reveals the exact phrases people typed into Google before finding your shop, such as 'flex banner rate Betul' or 'visiting card printing'.

**🏢 Real-Life Printing Press Example:**
You discover that 400 people searched for 'Doctor prescription pad printing'. You immediately launch a targeted promotion for medical stationery to capture this demand.

**💡 Business Value for Your Shop:**
Gives you insider knowledge into what printing services are most in-demand in your local area.

**⚙️ Technology & APIs to Build This:**
```text
Google Business Profile Performance API (`SEARCH_KEYWORDS` metric).
```

---

#### 18. Google Business Messages (Maps Live Chat)
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Adds a 'Chat' button directly on your Google Maps listing so searchers can chat with you immediately, routing those chats into your central WhatsApp CRM inbox.

**🏢 Real-Life Printing Press Example:**
A person searching on Google Maps at 8 PM taps 'Chat' and asks 'Can I get 200 visiting cards tomorrow morning?'. The inquiry lands straight into your CRM dashboard for instant reply.

**💡 Business Value for Your Shop:**
Captures customers who prefer chatting over calling before they click on a competitor's listing.

**⚙️ Technology & APIs to Build This:**
```text
Google Business Messages API (v1), Webhook routing into SQLite unified chats table.
```

---

<a id="meta_ads"></a>
## 🎯 Module 3: Meta Ads (Facebook & Instagram Advertising)
**Total Features in this Module**: 12

> The paid advertising engine. Instead of sending people to a website that they will abandon, Click-to-WhatsApp (CTWA) ads open a WhatsApp chat directly on the customer's phone the moment they tap your ad, tracking exact ad spend, cost per inquiry, and return on ad spend (ROAS).

### Module Feature Summary Table
| # | Feature Name | Status | Technical Implementation |
|:---:|:---|:---:|:---|
| 1 | **Ad Video & Image Creative Asset Hub** | 🟡 Planned | `Meta Marketing API (`/{ad_account_id}/adimages` & `/{ad_account_id}/advideos`), Cloud Storage / Local Asset Manager` |
| 2 | **AI Ad Copy & Headline Generator** | 🟡 Planned | `Groq LLaMA 3` |
| 3 | **Click-to-WhatsApp (CTWA) Ad Launcher** | 🟡 Planned | `Meta Marketing API (`/act_{account_id}/campaigns`, `adsets`, `ads` with `destination_type: WHATSAPP`)` |
| 4 | **Click-to-Instagram (CTIA) Ad Launcher** | 🟡 Planned | `Meta Marketing API with `destination_type: INSTAGRAM_DIRECT`` |
| 5 | **Deep-Link Ad Attribution Tracking** | 🟡 Planned | `WhatsApp Webhook `messages[0]` |
| 6 | **Dynamic Video Ad Welcome Sequence** | 🟡 Planned | `Rule engine in `api` |
| 7 | **Meta Conversions API (CAPI) Server Tracking** | 🟡 Planned | `Meta Conversions API (`https://graph` |
| 8 | **Offline Order Conversion Sync** | 🟡 Planned | `Meta Offline Conversions API (`/{offline_event_set_id}/events`)` |
| 9 | **Meta Custom Audiences CRM Sync** | 🟡 Planned | `Meta Custom Audience API (`/{custom_audience_id}/users` with SHA-256 encrypted phone numbers)` |
| 10 | **Lookalike Audience Generator (1%-5%)** | 🟡 Planned | `Meta Lookalike Audience API (`subtype: LOOKALIKE` based on Custom Audience seed list)` |
| 11 | **Customer Exclusion List for Ad Savings** | 🟡 Planned | `Meta Marketing API Audience Exclusions parameter (`excluded_custom_audiences`)` |
| 12 | **Real-Time Ad Spend & ROAS Dashboard** | 🟡 Planned | `Meta Insights API (`/{ad_account_id}/insights` for spend/impressions) joined with SQLite `orders` table for actual revenue` |


### Detailed Feature-by-Feature Explanations

#### 1. Ad Video & Image Creative Asset Hub
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
A central media library in your CRM where you store high-converting videos and photos of your printing press machinery, wedding card finishes, and vibrant flex banners ready for ad campaigns.

**🏢 Real-Life Printing Press Example:**
You keep a folder of 15-second reels showing high-speed flex banner printing, gold-foil stamping, and acrylic letter cutting, ready to be attached to new ad campaigns with one click.

**💡 Business Value for Your Shop:**
Saves hours of searching through phone galleries or hard drives whenever you want to run an ad.

**⚙️ Technology & APIs to Build This:**
```text
Meta Marketing API (`/{ad_account_id}/adimages` & `/{ad_account_id}/advideos`), Cloud Storage / Local Asset Manager.
```

---

#### 2. AI Ad Copy & Headline Generator
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
An AI assistant that automatically writes catchy ad captions, headlines, and offers in Hindi, English, or Hinglish designed specifically to make local business owners click.

**🏢 Real-Life Printing Press Example:**
You select 'Flex Banners for Shop Openings'. The AI writes: 'Apni nayi dukan ka grand opening banner banwayen sirf ₹15/sqft me! High-speed HD printing with same day delivery in Betul. Tap below to chat on WhatsApp!'.

**💡 Business Value for Your Shop:**
Eliminates the need to hire expensive ad copywriters or agencies to write your ad text.

**⚙️ Technology & APIs to Build This:**
```text
Groq LLaMA 3.1 / Gemini Pro API with fine-tuned advertising prompts for Indian local businesses.
```

---

#### 3. Click-to-WhatsApp (CTWA) Ad Launcher
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Create and publish Facebook and Instagram ads directly from your dashboard that open a WhatsApp chat with your shop when tapped.

**🏢 Real-Life Printing Press Example:**
A local doctor scrolling Instagram sees your ad for clinic stationery. They tap 'Send WhatsApp Message'—their WhatsApp opens with the text: 'Hi, I saw your Instagram ad for clinic stationery, please share price list'.

**💡 Business Value for Your Shop:**
Delivers 100% verified mobile phone numbers directly into your WhatsApp inbox for less than ₹10 to ₹20 per lead.

**⚙️ Technology & APIs to Build This:**
```text
Meta Marketing API (`/act_{account_id}/campaigns`, `adsets`, `ads` with `destination_type: WHATSAPP`).
```

---

#### 4. Click-to-Instagram (CTIA) Ad Launcher
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Launches sponsored Instagram story and feed ads that open an Instagram Direct Message (DM) conversation directly with your business profile.

**🏢 Real-Life Printing Press Example:**
Young couples browsing Instagram wedding reels see your ad showcasing luxury wedding cards. They tap 'Send Message' and immediately start an Instagram DM chat with your design team.

**💡 Business Value for Your Shop:**
Captures younger audiences, brides, and corporate event planners who prefer Instagram over WhatsApp.

**⚙️ Technology & APIs to Build This:**
```text
Meta Marketing API with `destination_type: INSTAGRAM_DIRECT`.
```

---

#### 5. Deep-Link Ad Attribution Tracking
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Tracks exactly which specific ad campaign, image, or video the customer clicked on before messaging your WhatsApp number.

**🏢 Real-Life Printing Press Example:**
When a customer messages you, your screen highlights: 'Source: Facebook Ad #4 (Diwali Sweet Box Stickers) - ₹120 Spent'. You instantly know which product they are interested in.

**💡 Business Value for Your Shop:**
Tells you which ads are actually making you money and which ads are wasting your budget.

**⚙️ Technology & APIs to Build This:**
```text
WhatsApp Webhook `messages[0].referral` object (`source_id`, `source_type`, `headline`, `body`).
```

---

#### 6. Dynamic Video Ad Welcome Sequence
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Automatically sends an appropriate welcome video or catalog PDF based on the specific ad the customer clicked.

**🏢 Real-Life Printing Press Example:**
If they clicked on a 'Flex Banner' ad, the bot greets them with flex sizes and rates. If they clicked on a 'Wedding Card' ad, it greets them with the wedding card sample PDF.

**💡 Business Value for Your Shop:**
Provides a tailored, relevant experience that immediately answers the customer's specific need, doubling your sales close rate.

**⚙️ Technology & APIs to Build This:**
```text
Rule engine in `api.php` inspecting `referral.headline` -> triggers specific catalog message.
```

---

#### 7. Meta Conversions API (CAPI) Server Tracking
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Sends server-to-server data back to Meta whenever a customer actually places an order or pays an advance, allowing Meta's algorithm to find more paying customers.

**🏢 Real-Life Printing Press Example:**
A customer who came from a Facebook ad pays ₹2,500 for visiting cards. Your server tells Meta: 'This user completed a ₹2,500 purchase'. Meta then shows your ads to other people in Betul likely to buy printing.

**💡 Business Value for Your Shop:**
Trains Meta's AI to optimize for paying customers instead of casual window-shoppers, cutting your advertising cost in half.

**⚙️ Technology & APIs to Build This:**
```text
Meta Conversions API (`https://graph.facebook.com/v20.0/{pixel_id}/events` with `Purchase` event & hashed user data).
```

---

#### 8. Offline Order Conversion Sync
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Uploads in-store counter cash payments to Meta so you can track how many people saw your ad online and walked into your physical shop to pay cash.

**🏢 Real-Life Printing Press Example:**
A customer sees your ad, walks into your shop 2 days later, and pays ₹5,000 cash for wedding cards. You enter the bill into your CRM, and it credits the Facebook ad that brought them in.

**💡 Business Value for Your Shop:**
Gives you true 360-degree measurement of how online advertising grows your offline counter sales.

**⚙️ Technology & APIs to Build This:**
```text
Meta Offline Conversions API (`/{offline_event_set_id}/events`).
```

---

#### 9. Meta Custom Audiences CRM Sync
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Automatically syncs your existing customer phone numbers with Meta so you can show special repeat-order ads specifically to past customers.

**🏢 Real-Life Printing Press Example:**
You show an ad for 'New Year Pocket Diaries & Calendars' ONLY to the 400 business owners who ordered printing from you in the past 12 months.

**💡 Business Value for Your Shop:**
Repeat customer ads cost 80% less to run and produce the highest conversion rates.

**⚙️ Technology & APIs to Build This:**
```text
Meta Custom Audience API (`/{custom_audience_id}/users` with SHA-256 encrypted phone numbers).
```

---

#### 10. Lookalike Audience Generator (1%-5%)
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Asks Meta's AI to analyze your top 100 highest-paying printing clients and find thousands of other similar business owners in your region.

**🏢 Real-Life Printing Press Example:**
Meta looks at the profiles of the top retail shops and schools that buy printing from you, and targets 10,000 similar decision-makers across your district.

**💡 Business Value for Your Shop:**
Expands your business into new territories by automatically finding the exact profile of your best customers.

**⚙️ Technology & APIs to Build This:**
```text
Meta Lookalike Audience API (`subtype: LOOKALIKE` based on Custom Audience seed list).
```

---

#### 11. Customer Exclusion List for Ad Savings
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Automatically stops showing your ads to customers who have already ordered recently, preventing wasted ad spend.

**🏢 Real-Life Printing Press Example:**
If a customer just ordered 1000 visiting cards yesterday, your ad system automatically excludes them so you don't waste money showing them visiting card ads again today.

**💡 Business Value for Your Shop:**
Saves 15% to 25% of your ad budget by stopping ads to people who already bought.

**⚙️ Technology & APIs to Build This:**
```text
Meta Marketing API Audience Exclusions parameter (`excluded_custom_audiences`).
```

---

#### 12. Real-Time Ad Spend & ROAS Dashboard
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
A clean financial dashboard showing: 'You spent ₹500 today on ads -> Received 24 WhatsApp leads -> Closed ₹4,200 in printing orders -> Return On Ad Spend: 8.4x'.

**🏢 Real-Life Printing Press Example:**
At the end of the week, the owner looks at the screen and sees: Total Spent = ₹3,500; Total Revenue Generated = ₹28,000. Net profit is clear and obvious.

**💡 Business Value for Your Shop:**
Takes the guesswork out of marketing. You know down to the rupee whether your ads are profitable.

**⚙️ Technology & APIs to Build This:**
```text
Meta Insights API (`/{ad_account_id}/insights` for spend/impressions) joined with SQLite `orders` table for actual revenue.
```

---

<a id="instagram"></a>
## 📸 Module 4: Instagram (Organic Visuals & Direct Messages)
**Total Features in this Module**: 10

> Printing is a visual business—clients want to see gold foil visiting cards, wedding card samples, glossy catalogs, and shop signage. This module turns visual posts and reels into direct sales conversations with automated DM triggers.

### Module Feature Summary Table
| # | Feature Name | Status | Technical Implementation |
|:---:|:---|:---:|:---|
| 1 | **Instagram Direct Messages (DMs) Live Inbox** | 🟡 Planned | `Instagram Messaging API, Meta Webhooks (`messages`, `messaging_postbacks`), SQLite chats table` |
| 2 | **Instagram Story Mention Auto-Reply** | 🟡 Planned | `Meta Webhooks `story_mentions` event, Instagram Graph API Send Message endpoint` |
| 3 | **Story Reply Threading & Management** | 🟡 Planned | `Instagram Graph API (`/me/conversations` with message attachments of the parent story thumbnail)` |
| 4 | **Reel & Post Comment-to-DM Auto-Responder** | 🟡 Planned | `Instagram Public Comments Webhook (`live_comments`), automated DM dispatch via Instagram Graph API with token rotation` |
| 5 | **Comment Moderation & Spam Shield** | 🟡 Planned | `Instagram Graph API (`/{comment_id}?hide=true`), keyword blacklist regex parser` |
| 6 | **Instagram DM Icebreakers & Starter Buttons** | 🟡 Planned | `Instagram Messaging Profile API (`/me/messenger_profile` with `ice_breakers` configuration)` |
| 7 | **Instagram Post & Reel Scheduler** | 🟡 Planned | `Instagram Content Publishing API (`/me/media` -> container creation -> `/me/media_publish`)` |
| 8 | **First-Comment Auto-Hashtags Ingestion** | 🟡 Planned | `Instagram Graph API Comments endpoint (`/{media_id}/comments`) executed immediately following publishing webhook confirmation` |
| 9 | **Rich Media & Video DM Dispatch** | 🟡 Planned | `Instagram Messaging API with attachment types `video`, `image`, and shareable cloud links` |
| 10 | **Instagram Profile & Follower Growth Insights** | 🟡 Planned | `Instagram Graph API User Insights (`/me/insights?metric=impressions,reach,profile_views,follower_count`)` |


### Detailed Feature-by-Feature Explanations

#### 1. Instagram Direct Messages (DMs) Live Inbox
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
A unified inbox that brings all Instagram DMs into the same computer dashboard where you chat with WhatsApp customers.

**🏢 Real-Life Printing Press Example:**
Your staff replies to Instagram inquiries from laptop keyboards without having to log in on a company smartphone or share passwords.

**💡 Business Value for Your Shop:**
Ensures no Instagram inquiry is missed while keeping your official Instagram password completely secure.

**⚙️ Technology & APIs to Build This:**
```text
Instagram Messaging API, Meta Webhooks (`messages`, `messaging_postbacks`), SQLite chats table.
```

---

#### 2. Instagram Story Mention Auto-Reply
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Whenever a customer tags your shop in their Instagram Story (e.g., showing off their newly printed flex banner), the system automatically sends them a thank-you DM with a discount coupon.

**🏢 Real-Life Printing Press Example:**
A new cafe owner tags @YourPrintingShop showing their vibrant menu cards. Within 10 seconds, they receive an automated DM: 'Thank you for tagging us! As a token of appreciation, here is 10% off your next banner order: PROMO10'.

**💡 Business Value for Your Shop:**
Turns customer word-of-mouth and social proof into immediate repeat orders.

**⚙️ Technology & APIs to Build This:**
```text
Meta Webhooks `story_mentions` event, Instagram Graph API Send Message endpoint.
```

---

#### 3. Story Reply Threading & Management
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
When people reply with fire or heart emojis to your Instagram Stories, this feature organizes them into a clean sales thread so you can follow up with rates.

**🏢 Real-Life Printing Press Example:**
You post a story of a premium embossed velvet wedding card. 12 people reply with 😍. The system clusters them into leads so your operator can send: 'Interested in this design? Rates start at ₹45/card'.

**💡 Business Value for Your Shop:**
Converts casual story likes into paying custom print orders.

**⚙️ Technology & APIs to Build This:**
```text
Instagram Graph API (`/me/conversations` with message attachments of the parent story thumbnail).
```

---

#### 4. Reel & Post Comment-to-DM Auto-Responder
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
When people comment a keyword like 'PRICE' or 'RATE' on your Instagram Reel, the system automatically sends them a private DM with the complete price list.

**🏢 Real-Life Printing Press Example:**
You post a reel showing high-speed flex banner printing with caption: 'Comment RATE to get our wholesale flex price list'. 80 people comment 'RATE'. All 80 receive an instant private DM within 5 seconds.

**💡 Business Value for Your Shop:**
Dramatically boosts Instagram algorithm reach (because of high comment count) while capturing dozens of hot leads on autopilot.

**⚙️ Technology & APIs to Build This:**
```text
Instagram Public Comments Webhook (`live_comments`), automated DM dispatch via Instagram Graph API with token rotation.
```

---

#### 5. Comment Moderation & Spam Shield
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Automatically hides offensive comments, spam links, or competitor comments on your Instagram posts.

**🏢 Real-Life Printing Press Example:**
A rival printing shop comments 'We print cheaper than these guys, visit our shop' on your reel. The system instantly hides the comment before your customers see it.

**💡 Business Value for Your Shop:**
Protects your brand reputation and keeps your public comment section clean and focused on your work.

**⚙️ Technology & APIs to Build This:**
```text
Instagram Graph API (`/{comment_id}?hide=true`), keyword blacklist regex parser.
```

---

#### 6. Instagram DM Icebreakers & Starter Buttons
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Clickable starter buttons that appear when someone opens your Instagram DM screen for the first time, such as [Visiting Card Prices] [Banner Sizes] [Shop Location].

**🏢 Real-Life Printing Press Example:**
A user taps [Visiting Card Prices]. The bot instantly responds with paper types (350 GSM, Matte, Gloss, Velvet) and prices, without requiring any manual typing.

**💡 Business Value for Your Shop:**
Engages visitors instantly and answers common questions even at 2 AM.

**⚙️ Technology & APIs to Build This:**
```text
Instagram Messaging Profile API (`/me/messenger_profile` with `ice_breakers` configuration).
```

---

#### 7. Instagram Post & Reel Scheduler
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Plan and schedule your Instagram posts, sample photos, and video reels days or weeks in advance from your computer.

**🏢 Real-Life Printing Press Example:**
On Sunday afternoon, you schedule 7 posts for the week showing different print work (Monday: Flex, Tuesday: Wedding cards, Wednesday: Letterheads, etc.). They publish automatically at 10 AM every day.

**💡 Business Value for Your Shop:**
Maintains an active, engaging social media presence without spending daily time on your phone.

**⚙️ Technology & APIs to Build This:**
```text
Instagram Content Publishing API (`/me/media` -> container creation -> `/me/media_publish`).
```

---

#### 8. First-Comment Auto-Hashtags Ingestion
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Automatically posts your target hashtags (#BetulPrinting #FlexBanner #VisitingCards) in the first comment of your post instead of cluttering your main caption.

**🏢 Real-Life Printing Press Example:**
Your post caption stays clean and elegant. The second it goes live, the system drops 25 targeted local hashtags into the first comment to maximize search visibility.

**💡 Business Value for Your Shop:**
Improves organic reach across Instagram search while keeping your posts looking clean and professional.

**⚙️ Technology & APIs to Build This:**
```text
Instagram Graph API Comments endpoint (`/{media_id}/comments`) executed immediately following publishing webhook confirmation.
```

---

#### 9. Rich Media & Video DM Dispatch
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Send high-resolution video clips of paper finishes, texture samples, and PDF rate cards directly inside Instagram DMs.

**🏢 Real-Life Printing Press Example:**
A client asks: 'What is the difference between normal flex and Star flex?'. You send a 10-second side-by-side video clip directly into the DM showing the night-time glow difference.

**💡 Business Value for Your Shop:**
Visual proof closes premium print sales immediately because clients can see the tangible quality difference.

**⚙️ Technology & APIs to Build This:**
```text
Instagram Messaging API with attachment types `video`, `image`, and shareable cloud links.
```

---

#### 10. Instagram Profile & Follower Growth Insights
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Shows you how many local followers you gained, which reels got the most views, and how many people tapped the 'Call' or 'Email' button on your profile.

**🏢 Real-Life Printing Press Example:**
Analytics show that reels demonstrating gold foil card printing get 5x more views and 8x more DMs than photos of banners.

**💡 Business Value for Your Shop:**
Shows you what creative content your local market loves so you can double down on what sells.

**⚙️ Technology & APIs to Build This:**
```text
Instagram Graph API User Insights (`/me/insights?metric=impressions,reach,profile_views,follower_count`).
```

---

<a id="facebook_threads"></a>
## 🌐 Module 5: Facebook & Threads (Community & Lead Capture)
**Total Features in this Module**: 7

> Local business owners, schools, NGOs, and community organizers spend substantial time on Facebook. This module captures Facebook page inquiries, instant lead gen forms, scheduled announcements, and public inquiries on Meta Threads.

### Module Feature Summary Table
| # | Feature Name | Status | Technical Implementation |
|:---:|:---|:---:|:---|
| 1 | **Facebook Messenger Unified 2-Way Inbox** | 🟡 Planned | `Meta Messenger API for Pages (`/{page_id}/messages`), Meta Webhooks, SQLite unified messaging table` |
| 2 | **Messenger Persistent Menu & Starter Screen** | 🟡 Planned | `Messenger Profile API (`/me/messenger_profile` with `persistent_menu` configuration)` |
| 3 | **Facebook Page Post & Reel Scheduler** | 🟡 Planned | `Facebook Graph API (`/{page_id}/feed`, `/{page_id}/videos`, `published: false`, `scheduled_publish_time`)` |
| 4 | **Facebook Post Comment Auto-Responder** | 🟡 Planned | `Facebook Graph API (`/{comment_id}/comments` for public reply & private message dispatch via Messenger API)` |
| 5 | **Facebook Instant Lead Forms Ingestion** | 🟡 Planned | `Meta Webhooks `leadgen` event, Graph API (`/{leadgen_id}` to fetch decrypted form fields), instant WhatsApp dispatch worker` |
| 6 | **Threads Post & Media Publishing** | 🟡 Planned | `Meta Threads API (`/v1` |
| 7 | **Threads Reply & Brand Mention Monitor** | 🟡 Planned | `Meta Threads API (`/v1` |


### Detailed Feature-by-Feature Explanations

#### 1. Facebook Messenger Unified 2-Way Inbox
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Connects your official Facebook Business Page messages directly into your central CRM inbox so your team never has to open Facebook to chat.

**🏢 Real-Life Printing Press Example:**
A local coaching institute messages your Facebook page asking for 5,000 promotional flyers. The message pops up in your CRM dashboard alongside WhatsApp chats.

**💡 Business Value for Your Shop:**
Consolidates all customer communications into one screen, cutting response times from hours to minutes.

**⚙️ Technology & APIs to Build This:**
```text
Meta Messenger API for Pages (`/{page_id}/messages`), Meta Webhooks, SQLite unified messaging table.
```

---

#### 2. Messenger Persistent Menu & Starter Screen
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
A permanent menu bar inside Facebook Messenger that always gives customers quick shortcuts to: 'Our Price List', 'Shop Address on Maps', and 'Talk to an Agent'.

**🏢 Real-Life Printing Press Example:**
Whenever a customer opens your Facebook chat, they see a fixed menu at the bottom with 1-tap buttons for fast answers without waiting.

**💡 Business Value for Your Shop:**
Provides instant self-service answers to 70% of standard customer inquiries.

**⚙️ Technology & APIs to Build This:**
```text
Messenger Profile API (`/me/messenger_profile` with `persistent_menu` configuration).
```

---

#### 3. Facebook Page Post & Reel Scheduler
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Schedule photos and video reels of your latest printing work to publish automatically on your Facebook Page at optimal peak times.

**🏢 Real-Life Printing Press Example:**
You queue up posts for election campaign banners, corporate diary printing, and festive stickers to post automatically on Monday, Wednesday, and Friday at 6 PM.

**💡 Business Value for Your Shop:**
Keeps your Facebook business page fresh and active without requiring daily manual effort.

**⚙️ Technology & APIs to Build This:**
```text
Facebook Graph API (`/{page_id}/feed`, `/{page_id}/videos`, `published: false`, `scheduled_publish_time`).
```

---

#### 4. Facebook Post Comment Auto-Responder
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Automatically replies to public comments on your Facebook posts and sends the commenter a private Facebook message with full price details.

**🏢 Real-Life Printing Press Example:**
When someone comments 'How much for 1000 flyers?' on your Facebook post, the bot automatically replies publicly: 'Sent you details in Messenger!' and immediately DMs them the rate card.

**💡 Business Value for Your Shop:**
Quickly captures publicly interested leads and moves them into a private sales conversation before competitors can pitch them.

**⚙️ Technology & APIs to Build This:**
```text
Facebook Graph API (`/{comment_id}/comments` for public reply & private message dispatch via Messenger API).
```

---

#### 5. Facebook Instant Lead Forms Ingestion
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
When people fill out a Facebook Lead Ad form (Name, Phone, Printing Requirement), the lead lands into your CRM within 5 seconds and automatically triggers a welcome WhatsApp message.

**🏢 Real-Life Printing Press Example:**
A school administrator fills your Facebook lead form for 'Annual School Diary & ID Card Printing'. In 4 seconds, their phone receives a WhatsApp: 'Hi Principal Sir, received your inquiry for School Diaries. Here is our sample PDF...'

**💡 Business Value for Your Shop:**
Calling or messaging a lead within 5 minutes increases conversion rates by 391% compared to waiting an hour.

**⚙️ Technology & APIs to Build This:**
```text
Meta Webhooks `leadgen` event, Graph API (`/{leadgen_id}` to fetch decrypted form fields), instant WhatsApp dispatch worker.
```

---

#### 6. Threads Post & Media Publishing
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Publish text updates, tips on printing paper quality, and behind-the-scenes shop photos directly to Meta's fast-growing Threads network.

**🏢 Real-Life Printing Press Example:**
You publish a short Thread: 'Why you should never use 250 GSM for corporate visiting cards—always insist on 350 GSM matte laminated. Here is why...'

**💡 Business Value for Your Shop:**
Positions your printing press as knowledgeable industry experts, attracting high-end corporate accounts.

**⚙️ Technology & APIs to Build This:**
```text
Meta Threads API (`/v1.0/me/threads` container creation and publishing).
```

---

#### 7. Threads Reply & Brand Mention Monitor
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Listens for mentions and replies to your Threads posts and routes them into your CRM so you can jump in and answer questions.

**🏢 Real-Life Printing Press Example:**
A local author mentions on Threads: 'Looking for a reliable book printing press near Betul for 500 copies'. The system notifies you to reply immediately.

**💡 Business Value for Your Shop:**
Captures niche, high-value printing opportunities before competitors even notice them.

**⚙️ Technology & APIs to Build This:**
```text
Meta Threads API (`/v1.0/me/threads/replies`), periodic mention search polling.
```

---

<a id="calling"></a>
## 📞 Module 6: Calling & Cloud PBX (Telephony & Smart Call Handling)
**Total Features in this Module**: 14

> When customers need urgent printing (e.g., 'I need 500 pamphlets by 4 PM today'), they call. This module replaces personal mobile phones with a business Cloud PBX system featuring in-browser calling, customer screen popups, IVR routing, automated call recordings, and AI call summaries.

### Module Feature Summary Table
| # | Feature Name | Status | Technical Implementation |
|:---:|:---|:---:|:---|
| 1 | **WebRTC In-Browser Softphone (Click-to-Call)** | 🟡 Planned | `WebRTC Client SDK (Twilio Voice JS SDK / Exotel WebRTC / SIP` |
| 2 | **Inbound Screen Pop-up with Customer 360** | 🟡 Planned | `Inbound Call Telephony Webhook (`CallStatus: ringing`) -> WebSocket notification to CRM frontend -> SQL `SELECT * FROM contacts WHERE phone = :caller_id`` |
| 3 | **Virtual IVR & Multi-Department Routing** | 🟡 Planned | `Cloud Telephony IVR Flow (Twilio Studio Flow / Exotel Voice Flow / Plivo XML), DTMF key-press detection` |
| 4 | **Time-Based Routing (Business vs Night Hours)** | 🟡 Planned | `Time-conditional IVR branching logic in Telephony Webhook router (PHP / Node` |
| 5 | **Sticky Agent Routing (Caller Memory)** | 🟡 Planned | `Database lookup in `call_logs` table (`SELECT agent_id FROM call_logs WHERE caller = :phone ORDER BY call_id DESC LIMIT 1`)` |
| 6 | **Stereo Call Recording & In-App Player** | 🟡 Planned | `Telephony dual-channel audio recording (`recording_url`), secure AWS S3 / Cloudflare R2 storage, HTML5 in-browser audio player` |
| 7 | **Speech-to-Text Transcription (Whisper / Deepgram)** | 🟡 Planned | `OpenAI Whisper API (`whisper-large-v3`) or Deepgram Nova-2 (optimized for Indian English/Hindi code-switching)` |
| 8 | **AI Call Summary & Sentiment Intelligence** | 🟡 Planned | `Gemini 1` |
| 9 | **Instant Post-Call WhatsApp Follow-Up Trigger** | 🟡 Planned | `Telephony `CallStatus: completed` webhook triggering WhatsApp Cloud API template message in `api` |
| 10 | **Autonomous Inbound Voice AI Agent (Receptionist)** | 🟡 Planned | `Ultra-low-latency Voice AI pipeline: Deepgram (STT) + Groq LLaMA 3` |
| 11 | **Outbound AI Voice Appointment & Ready Notifier** | 🟡 Planned | `Twilio / Exotel Outbound Voice API with pre-rendered dynamic text-to-speech voice clips` |
| 12 | **Missed Call Auto-Recovery Engine (Zero-Drop)** | 🟡 Planned | `Telephony `CallStatus: no-answer` / `busy` webhook -> triggers immediate WhatsApp Cloud API template dispatch` |
| 13 | **Live Agent Presence & Queue Status Board** | 🟡 Planned | `WebSockets / Server-Sent Events updating an interactive Agent Status Grid in the CRM dashboard` |
| 14 | **Call Analytics, SLA & Agent Performance Reports** | 🟡 Planned | `SQL aggregation queries on `call_logs` table (`AVG(duration)`, `COUNT(*) WHERE status='completed'`), Chart` |


### Detailed Feature-by-Feature Explanations

#### 1. WebRTC In-Browser Softphone (Click-to-Call)
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Allows your staff to make and receive crystal-clear phone calls directly inside the web browser using a standard USB headset—no physical mobile phone or landline required.

**🏢 Real-Life Printing Press Example:**
The operator sees a customer in chat asking for explanation on banner sizes. They click the 'Call' icon on the screen, and the phone rings directly through their computer headset.

**💡 Business Value for Your Shop:**
Eliminates the expense of separate office smartphones and prevents staff from using personal mobile numbers for business calls.

**⚙️ Technology & APIs to Build This:**
```text
WebRTC Client SDK (Twilio Voice JS SDK / Exotel WebRTC / SIP.js), secure microphone audio streams.
```

---

#### 2. Inbound Screen Pop-up with Customer 360
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
When your phone rings, the computer screen immediately pops up showing the customer's name, previous orders (e.g. 500 visiting cards last month), and balance due, before you even say hello.

**🏢 Real-Life Printing Press Example:**
Dr. Sharma from Betul Medical Store calls. Before answering, the screen shows: 'Caller: Dr. Sharma, Last Order: 1000 Prescription Pads (₹1,400) on Oct 12'. The operator answers: 'Good morning Dr. Sharma, calling to reorder prescription pads?'

**💡 Business Value for Your Shop:**
Creates a phenomenal customer experience, impresses clients, and speeds up order taking.

**⚙️ Technology & APIs to Build This:**
```text
Inbound Call Telephony Webhook (`CallStatus: ringing`) -> WebSocket notification to CRM frontend -> SQL `SELECT * FROM contacts WHERE phone = :caller_id`.
```

---

#### 3. Virtual IVR & Multi-Department Routing
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
A professional voice menu that answers your calls: 'Welcome to [Your Printing Press]. Press 1 for Flex & Banners, Press 2 for Wedding Cards, Press 3 for Billing & Order Status'.

**🏢 Real-Life Printing Press Example:**
A customer calling about their invoice presses 3 and is routed directly to the accounts desk, without disturbing the graphic designers.

**💡 Business Value for Your Shop:**
Makes your printing press sound like a major corporate enterprise and directs callers to the right person instantly.

**⚙️ Technology & APIs to Build This:**
```text
Cloud Telephony IVR Flow (Twilio Studio Flow / Exotel Voice Flow / Plivo XML), DTMF key-press detection.
```

---

#### 4. Time-Based Routing (Business vs Night Hours)
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Routes calls to shop operators during business hours (9 AM to 8 PM), and routes night-time calls to an AI voice receptionist or plays a polite 'We are closed' greeting.

**🏢 Real-Life Printing Press Example:**
If someone calls at 11:30 PM, the system plays: 'Our shop is currently closed. We reopen at 9 AM. You can also chat with us anytime on WhatsApp at this same number'.

**💡 Business Value for Your Shop:**
Prevents late-night interruptions on personal phones while giving after-hours callers a helpful path to WhatsApp.

**⚙️ Technology & APIs to Build This:**
```text
Time-conditional IVR branching logic in Telephony Webhook router (PHP / Node.js).
```

---

#### 5. Sticky Agent Routing (Caller Memory)
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Ensures that when a customer calls back, the system automatically connects them to the exact same designer or salesperson they were speaking with 10 minutes ago.

**🏢 Real-Life Printing Press Example:**
A customer who was discussing a banner proof with designer Rahul calls back after 5 minutes. The system skips the IVR and rings Rahul's computer directly.

**💡 Business Value for Your Shop:**
Eliminates the frustration of having to re-explain requirements to multiple different staff members.

**⚙️ Technology & APIs to Build This:**
```text
Database lookup in `call_logs` table (`SELECT agent_id FROM call_logs WHERE caller = :phone ORDER BY call_id DESC LIMIT 1`).
```

---

#### 6. Stereo Call Recording & In-App Player
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Automatically records both sides of every customer phone conversation and attaches the audio player directly inside the customer's CRM profile.

**🏢 Real-Life Printing Press Example:**
A customer later disputes: 'I asked for 10x4 feet flex, but you printed 8x4!'. The manager clicks the call recording from yesterday, plays the audio, and confirms what was agreed upon.

**💡 Business Value for Your Shop:**
Eliminates disputes over custom dimensions, colors, and agreed pricing, saving thousands in reprints.

**⚙️ Technology & APIs to Build This:**
```text
Telephony dual-channel audio recording (`recording_url`), secure AWS S3 / Cloudflare R2 storage, HTML5 in-browser audio player.
```

---

#### 7. Speech-to-Text Transcription (Whisper / Deepgram)
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Automatically converts Hindi, English, and Hinglish phone recordings into readable text transcripts within 30 seconds after the call ends.

**🏢 Real-Life Printing Press Example:**
The manager can read through a 5-minute phone conversation in 20 seconds of skimming text instead of having to listen to the whole audio recording.

**💡 Business Value for Your Shop:**
Enables rapid review of staff customer handling and makes all phone conversations searchable by keyword.

**⚙️ Technology & APIs to Build This:**
```text
OpenAI Whisper API (`whisper-large-v3`) or Deepgram Nova-2 (optimized for Indian English/Hindi code-switching).
```

---

#### 8. AI Call Summary & Sentiment Intelligence
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Artificial intelligence reads the call transcript and writes a 3-bullet summary: 1. What the customer wanted, 2. Agreed price, 3. Next action required.

**🏢 Real-Life Printing Press Example:**
After a 4-minute call, the CRM auto-generates: 'Customer: Sunil Verma | Order: 2 Star Flex Banners (8x3 ft) | Agreed: ₹720 total | Next Step: Send WhatsApp proof by 4 PM today'.

**💡 Business Value for Your Shop:**
Staff never forget important customer instructions or deadlines.

**⚙️ Technology & APIs to Build This:**
```text
Gemini 1.5 Flash / Groq LLaMA 3.1 analyzing Whisper transcription output, structured JSON extraction.
```

---

#### 9. Instant Post-Call WhatsApp Follow-Up Trigger
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
The second a phone call finishes, an automated WhatsApp message is fired to the caller's phone summarizing the conversation and providing next steps.

**🏢 Real-Life Printing Press Example:**
As soon as you hang up, the customer's WhatsApp dings: 'Thank you for calling [Your Press]! Here is our catalog and Google Pay number to confirm your order. Feel free to send your design file right here!'.

**💡 Business Value for Your Shop:**
Immediately connects the voice caller into your WhatsApp sales pipeline before they call competing shops.

**⚙️ Technology & APIs to Build This:**
```text
Telephony `CallStatus: completed` webhook triggering WhatsApp Cloud API template message in `api.php`.
```

---

#### 10. Autonomous Inbound Voice AI Agent (Receptionist)
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
An artificial intelligence voice receptionist that answers phone calls naturally in fluent Hindi or English, quotes standard printing rates, and takes order details when all staff are busy.

**🏢 Real-Life Printing Press Example:**
All 3 shop operators are busy with counter customers. A new caller is answered by the voice bot: 'Namaste! [Your Printing Press] me aapka swagat hai. Kya aap visiting card ya flex banner ke rates jaanna chahte hain?'.

**💡 Business Value for Your Shop:**
Ensures zero abandoned calls during rush hours, capturing every single potential order.

**⚙️ Technology & APIs to Build This:**
```text
Ultra-low-latency Voice AI pipeline: Deepgram (STT) + Groq LLaMA 3.1 (LLM) + ElevenLabs / Cartesia (TTS) over Twilio Media Streams (WebSockets).
```

---

#### 11. Outbound AI Voice Appointment & Ready Notifier
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
An automated voice caller that dials customers when their print job is packaged and ready for pickup at your shop counter.

**🏢 Real-Life Printing Press Example:**
The machine finishes printing 50 wedding cards. The operator clicks 'Mark Ready'. The system dials the customer: 'Namaste Mr. Chouhan! Your wedding card order is printed, packed, and ready for pickup at our counter'.

**💡 Business Value for Your Shop:**
Clears your dispatch shelves quickly, ensures fast customer pickups, and speeds up final cash collection.

**⚙️ Technology & APIs to Build This:**
```text
Twilio / Exotel Outbound Voice API with pre-rendered dynamic text-to-speech voice clips.
```

---

#### 12. Missed Call Auto-Recovery Engine (Zero-Drop)
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
If a customer calls while your line is busy or unattended, the system instantly fires an apology WhatsApp message with your price list within 10 seconds.

**🏢 Real-Life Printing Press Example:**
A client calls at 1:15 PM while the shop is at lunch. The call is missed. At 1:15 PM and 8 seconds, the caller receives on WhatsApp: 'Sorry we missed your call! We are temporarily away. How can we help you with your printing today?'.

**💡 Business Value for Your Shop:**
Stops the customer from immediately dialing your competitor when you miss their call.

**⚙️ Technology & APIs to Build This:**
```text
Telephony `CallStatus: no-answer` / `busy` webhook -> triggers immediate WhatsApp Cloud API template dispatch.
```

---

#### 13. Live Agent Presence & Queue Status Board
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
A live visual screen showing which operators are currently on a call, who is available, and how many callers are currently waiting on hold in the queue.

**🏢 Real-Life Printing Press Example:**
The floor manager sees that Operator 1 has been on a call for 12 minutes, Operator 2 is free, and 1 new caller is in the queue, immediately routing the call to Operator 2.

**💡 Business Value for Your Shop:**
Balances workload across your staff and keeps customer hold times under 15 seconds.

**⚙️ Technology & APIs to Build This:**
```text
WebSockets / Server-Sent Events updating an interactive Agent Status Grid in the CRM dashboard.
```

---

#### 14. Call Analytics, SLA & Agent Performance Reports
🟡 **Status: Planned for Next Build Phase**

**❓ What is this feature? (Simple Explanation):**
Management reports showing: Total calls received, average talk time, percentage of missed calls recovered, and which sales agent closed the most print deals over the phone.

**🏢 Real-Life Printing Press Example:**
Monthly review shows: 840 total calls handled, 96% answered in under 3 rings, ₹1.4 Lakhs in orders closed over phone, with Agent Priya achieving highest customer satisfaction.

**💡 Business Value for Your Shop:**
Gives you hard data to reward high-performing staff and train underperforming team members.

**⚙️ Technology & APIs to Build This:**
```text
SQL aggregation queries on `call_logs` table (`AVG(duration)`, `COUNT(*) WHERE status='completed'`), Chart.js graphical reports.
```

---

## 🚀 Practical Implementation Roadmap
Here is the recommended sequence to build and activate the planned features without overwhelming your staff:

1. **Stage 1: Google Business Profile (Module 2)**
   - *Why first*: It directly captures local people in Betul who are ready to order right now.
   - *Key Actions*: Connect Google My Business API, set up the Post-Delivery WhatsApp Review Booster, and print the Counter QR Standee.

2. **Stage 2: Meta Ads (Click-to-WhatsApp) (Module 3)**
   - *Why second*: Predictable customer acquisition on demand. Spend ₹200 to generate 15-20 direct WhatsApp inquiries.
   - *Key Actions*: Set up Meta Marketing API, configure CAPI server event sync, and launch your first targeted visiting card / flex banner ad.

3. **Stage 3: Instagram Automation (Module 4)**
   - *Why third*: Turns your daily photo/video updates into an automated lead generation machine.
   - *Key Actions*: Enable Instagram Messaging API and configure the Reel Comment Auto-DM ('Comment RATE for price list').

4. **Stage 4: Calling & Cloud PBX (Module 6)**
   - *Why fourth*: Professionalizes urgent inquiries, eliminates missed orders, and records client specifications automatically.
   - *Key Actions*: Integrate Twilio or Exotel WebRTC softphone, configure Inbound Screen Popups, and set up AI Call Summaries.
