# 💎 Credit-System — Vollständige Dokumentation

## Grundprinzip

Credits decken die echten API-Kosten aller KI-intensiven Aktionen.
Das System gilt auf zwei Ebenen:

```
EBENE 1 — WebApp-Credits (Kunden-Admin):
  Plattform-Nutzung, Content-Erstellung, alle Generierungen

EBENE 2 — Member-Credits (End-User innerhalb einer WebApp):
  Optional — Admin kann eigenes Credit-System für seine Members aktivieren
```

**Was KEINE Credits kostet (läuft über Abo):**
- Community Feed (Posts, Likes, Kommentare)
- Kurse & Webinare ansehen
- KI-Coaching-Chat (Basis-Nutzung, bis 20 Nachrichten/Tag)
- Dashboard, Profil, Einstellungen
- SmartBooking Buchungen verwalten
- SmartCRM Pipeline-Verwaltung (manuell)
- Buddy System Matching
- Support-Tickets lesen/schreiben

**Alles was generiert, rendert oder externe APIs nutzt → kostet Credits.**

---

## 1-Credit-Wert

```
1 Credit = €0,09 — API-Kosten immer gedeckt + Marge
```

---

## 💰 Pricing-Strategie (Stand: März 2026)

```
MARGE-ZIELE nach Feature-Typ:

  Engagement-Features (Chat, Quiz, Content-Ideen):  ~75-89%  — niedrigschwellig halten
  Text-Generierung (Blog, Email, Landing Pages):     ~78-82%  — hoher wahrgenommener Wert
  Bild-/Media-Generierung:                           ~77-85%  — Mittelfeld
  Voice-Over (ElevenLabs):                           ~75-80%  — teuerste API, aber Premium-Wert
  KOMPLETT-Pakete (Webinar, Kurs, VSL):              ~80-82%  — höchste Marge, höchster Wert
  Telefonie (Retell + Gemini):                       ~75-80%  — Pro-Feature

GRUNDSÄTZE:
  ✅ Vor Launch: Preise richtig setzen, danach stabil halten
  ✅ Kein "Nickel-and-Diming" bei Einzelschritten
  ✅ KOMPLETT-Pakete = Revenue-Hebel (höchste Marge, höchster Kundennutzen)
  ✅ Engagement-Features günstig → treibt Nutzung der Premium-Features
  ✅ Selbst bei 80% Marge: 50-175x günstiger als Agenturen/Freelancer

VERGLEICH ZUR KONKURRENZ:
  Webinar 60 Min KOMPLETT:  glulando €28.53 vs. Agentur €5.000-15.000
  Kurs 10 Kapitel KOMPLETT: glulando €50.04 vs. Kursersteller €3.000-10.000
  Voice-Over 60 Min:        glulando €25.02 vs. Studio €500+
  → Selbst beim Maximum: konkurrenzlos günstig
```

---

## 📋 Vollständige Credit-Tabelle nach Feature

### 💬 Chat

| Feature | APIs genutzt | API-Kosten ca. | Credits | Marge |
|---|---|---|---|---|
| Chat-Nachricht (Standard) | Gemini / OpenAI / Claude | ~€0,01 | 1 | 89% |
| Chat-Nachricht (Claude/GPT-4) | Claude / OpenAI | ~€0,05 | 2 | 72% |

### 🌐 Web-Generierung

| Feature | APIs genutzt | API-Kosten ca. | Credits | Marge |
|---|---|---|---|---|
| Salespage generieren | Claude / Gemini | ~€0,10 | 6 | 81% |
| Opt-in Seite generieren | Claude / Gemini | ~€0,05 | 3 | 81% |
| Danke-Seite generieren | Claude / Gemini | ~€0,05 | 3 | 81% |
| VSL-Seite generieren (HTML) | Claude / Gemini | ~€0,08 | 5 | 82% |
| Komplette Funnel-Seite | Claude / Gemini | ~€0,15 | 8 | 79% |

---

### 🎥 Webinar-Generierung

| Feature | APIs genutzt | API-Kosten ca. | Credits | Marge |
|---|---|---|---|---|
| Webinar-Struktur (Text) | Claude / Gemini | ~€0,05 | 3 | 81% |
| Webinar-Skript komplett | Claude / Gemini | ~€0,15 | 8 | 79% |
| Slides (Google Slides API) | Google Slides + Claude | ~€0,20 | 10 | 78% |
| Voice-Over 30 Min (ElevenLabs) | ElevenLabs | ~€2,50 | 139 | 80% |
| Voice-Over 60 Min (ElevenLabs) | ElevenLabs | ~€5,00 | 278 | 80% |
| Video rendern (FFmpeg) | FFmpeg / Server | ~€0,20 | 10 | 78% |
| KI-Beschreibung generieren | Claude / Gemini | ~€0,05 | 2 | 72% |
| CTA-Text generieren | Claude / Gemini | ~€0,03 | 2 | 83% |
| Fake-Chat-Nachrichten | Claude / Gemini | ~€0,05 | 3 | 81% |
| Scarcity-Texte generieren | Claude / Gemini | ~€0,03 | 2 | 83% |
| Webinar-Landingpage | Claude / Gemini | ~€0,08 | 5 | 82% |
| KI-Aufhübschen komplett | Claude + Gemini + fal.ai | ~€0,25 | 12 | 77% |
| Webinar klonen + KI-Optimierung | Claude / Gemini | ~€0,08 | 3 | 70% |
| Auto-Untertitel (Whisper) | Whisper | ~€0,10 | 5 | 78% |
| Webinar-Thumbnail | fal.ai | ~€0,04 | 4 | 89% |
| **🎯 Webinar KOMPLETT (30 Min)** | alle oben | **~€3,20** | **178** | **80%** |
| **🎯 Webinar KOMPLETT (60 Min)** | alle oben | **~€5,70** | **317** | **80%** |

---

### 📚 Videokurs-Generierung

| Feature | APIs genutzt | API-Kosten ca. | Credits | Marge |
|---|---|---|---|---|
| Kursstruktur + Outline | Claude / Gemini | ~€0,05 | 2 | 72% |
| Skript pro Kapitel | Claude / Gemini | ~€0,05 | 3 | 81% |
| Slides pro Kapitel | Google Slides + Claude | ~€0,15 | 8 | 79% |
| Voice-Over 10 Min / Kapitel | ElevenLabs | ~€0,50 | 23 | 76% |
| Video rendern pro Kapitel | FFmpeg / Server | ~€0,15 | 8 | 79% |
| Auto-Untertitel (Whisper) | Whisper | ~€0,10 | 5 | 78% |
| KI-Kursbeschreibung | Claude / Gemini | ~€0,05 | 2 | 72% |
| Quiz-Fragen per KI (pro Kapitel) | Gemini / Claude | ~€0,00 | 1 | 100% |
| SEO-Tags & Kategorie | Claude / Gemini | ~€0,03 | 2 | 83% |
| Kurs-Thumbnail | fal.ai | ~€0,04 | 4 | 89% |
| Gemini Video-Analyse | Gemini | ~€0,20 | 10 | 78% |
| **🎯 Kapitel KOMPLETT (10 Min)** | alle oben | **~€1,00** | **56** | **80%** |
| **🎯 Kurs KOMPLETT 5 Kapitel** | alle oben ×5 | **~€5,00** | **278** | **82%** |
| **🎯 Kurs KOMPLETT 10 Kapitel** | alle oben ×10 | **~€10,00** | **556** | **82%** |

---

### 🎬 VSL-Generierung (Video Sales Letter)

| Feature | APIs genutzt | API-Kosten ca. | Credits | Marge |
|---|---|---|---|---|
| VSL-Skript schreiben | Claude / Gemini | ~€0,10 | 6 | 81% |
| Voice-Over 5 Min (ElevenLabs) | ElevenLabs | ~€0,25 | 12 | 77% |
| Voice-Over 15 Min (ElevenLabs) | ElevenLabs | ~€0,75 | 42 | 80% |
| VSL Video rendern | FFmpeg | ~€0,20 | 10 | 78% |
| **🎯 VSL KOMPLETT (5 Min)** | alle oben | **~€0,70** | **39** | **80%** |
| **🎯 VSL KOMPLETT (15 Min)** | alle oben | **~€1,20** | **67** | **80%** |

---

### 📝 Content-Generierung

| Feature | APIs genutzt | API-Kosten ca. | Credits | Marge |
|---|---|---|---|---|
| 5 Content-Ideen | Gemini | ~€0,05 | 2 | 72% |
| Blog-Artikel (1500 Wörter) | Claude / Gemini | ~€0,08 | 5 | 82% |
| Email-Sequenz (5 Mails) | Claude / Gemini | ~€0,10 | 6 | 81% |
| Lead Magnet PDF | Claude / Gemini | ~€0,12 | 7 | 81% |
| Social Media 30 Posts | Claude / Gemini | ~€0,15 | 9 | 81% |
| KI-generiertes HTML/CSS/JS Tool | Anthropic | ~€0,00 | 5 | 100% |

---

### 🖼️ Bild & Media

| Feature | APIs genutzt | API-Kosten ca. | Credits | Marge |
|---|---|---|---|---|
| Bild generieren | DALL-E / fal.ai | ~€0,04 | 3 | 85% |
| Banner generieren | Gemini Image / DALL-E | ~€0,04 | 3 | 85% |
| Bilderset (5 Bilder) | Gemini Image / DALL-E | ~€0,20 | 10 | 78% |
| Thumbnail generieren | Gemini Image | ~€0,04 | 3 | 85% |
| Transkription | Whisper | ~€0,10 | 5 | 78% |
| Video-Analyse | Gemini | ~€0,20 | 10 | 78% |
| Voice TTS | ElevenLabs / OpenAI | ~€0,25 | 12 | 77% |

---

### 🎬 Streaming

| Feature | API-Kosten ca. | Credits | Marge |
|---|---|---|---|
| Video-Wiedergabe (einmalig pro Video/User) | ~€0,00 | 1 | 100% |
| Member-Video-Wiedergabe (0=Admin zahlt) | ~€0,00 | 0 | — |

---

### 📞 Telefonie

| Feature | APIs genutzt | API-Kosten ca. | Credits | Marge |
|---|---|---|---|---|
| Telefon-Anruf pro Minute | Retell + Gemini | ~€0,09 | 4 | 75% |
| Inbound-Call (pro Minute) | Retell + Gemini | ~€0,07 | 4 | 81% |
| Outbound-Call initiieren (pro Minute) | Retell + Gemini | ~€0,09 | 4 | 75% |
| Telefon-Anruf 3 Min (∅ Lead-Gespräch) | Retell + Gemini | ~€0,26 | 13 | 78% |
| Termin-Buchung via KI-Anruf | Retell + Gemini | ~€0,35 | 16 | 76% |
| Batch-Anrufe 10 Leads (je ∅ 3 Min) | Retell + Gemini | ~€0,80 | 37 | 76% |
| Follow-up Call nach VSL/Webinar | Retell + Gemini | ~€0,21 | 10 | 77% |
| Lead-Qualifizierung komplett | Retell + Gemini | ~€0,29 | 14 | 77% |

---

### 🎧 Voice & Audio

| Feature | APIs genutzt | API-Kosten ca. | Credits | Marge |
|---|---|---|---|---|
| Voice-Over 5 Min (ElevenLabs) | ElevenLabs | ~€0,25 | 12 | 77% |
| Voice-Over 10 Min (ElevenLabs) | ElevenLabs | ~€0,50 | 23 | 76% |
| Voice-Over 30 Min (ElevenLabs) | ElevenLabs | ~€2,50 | 139 | 80% |
| Voice-Over 60 Min (ElevenLabs) | ElevenLabs | ~€5,00 | 278 | 80% |
| Voice-Over 10 Min (OpenAI TTS) | OpenAI TTS | ~€0,15 | 7 | 76% |
| Untertitel 10 Min (Whisper) | Whisper | ~€0,10 | 5 | 78% |

---

### 📊 Analyse & Intelligence

| Feature | APIs genutzt | API-Kosten ca. | Credits | Marge |
|---|---|---|---|---|
| Nischen-Analyse | Claude / Gemini | ~€0,15 | 7 | 76% |
| Keyword-Recherche SEO | Claude / Gemini | ~€0,08 | 5 | 82% |
| Wettbewerbs-Analyse | Claude / Gemini | ~€0,20 | 10 | 78% |
| Success Pattern Report | Claude / Gemini | ~€0,15 | 7 | 76% |

---

### 🤝 Affiliate — Werbematerial

| Feature | APIs genutzt | API-Kosten ca. | Credits | Marge |
|---|---|---|---|---|
| Banner Text + Bild (1) | Gemini Image + Claude | ~€0,12 | 5 | 78% |
| Banner-Set (5 Formate) | Gemini Image + Claude | ~€0,40 | 18 | 75% |
| Promo-Video 30s | Remotion + Claude | ~€0,35 | 16 | 76% |

---

### 🤖 Business Navigator — Weitere

| Feature | APIs genutzt | API-Kosten ca. | Credits |
|---|---|---|---|
| Landingpage generieren | Gemini / Claude | ~€0,10 | 6 |
| Landing Page KI-Wizard | Gemini / Claude | ~€0,15 | 8 |
| 3D Produktbox-Bild | fal.ai | ~€0,04 | 3 |
| Dankeseite (Wizard Addon) | Gemini / Claude | ~€0,08 | 4 |
| Salespage generieren | Gemini / Claude | ~€0,10 | 6 |
| E-Mail-Sequenz generieren | Gemini | ~€0,10 | 6 |
| Nischen-Analyse | Gemini | ~€0,15 | 7 |

---

## 📦 Monatliche Kontingente (Abo-inklusive)

| Plan | Preis/Monat | Credits/Monat | Rollover |
|---|---|---|---|
| Starter | €49/M | 100 Credits | ✅ ja, kumulieren |
| Professional | €99/M | 300 Credits | ✅ ja, kumulieren |
| Enterprise | €199/M | 1.000 Credits | ✅ ja, kumulieren |

Credits verfallen nie.

---

## 🚀 Launch-Bonus (Lifetime Deals — einmalig)

| Plan | Lifetime-Preis | Credits/Monat | Launch-Bonus | Bonus-Wert |
|---|---|---|---|---|
| Starter | €499 | 100/M | **+500 einmalig** | ~€45 |
| Professional | €999 | 300/M | **+1.500 einmalig** | ~€135 |
| Enterprise | €1.999 | 1.000/M | **+5.000 einmalig** | ~€450 |

### Warum der Launch-Bonus funktioniert

```
✅ Sofort-Wow-Effekt: "Du hast €450 in Credits — jetzt verfügbar"
✅ Activation-Boost: Wer 5.000 Credits hat, fängt sofort an
✅ Wahrgenommener Mehrwert höher als reiner Preisnachlass
✅ Günstig für dich: Verbrauch verteilt sich über viele Monate
✅ Differenziert Lifetime-Deal klar vom Monatsabo
```

---

## 💳 Zusatz-Credits kaufen (jederzeit, alle Pläne)

| Paket | Credits | Preis | Pro Credit | Ersparnis |
|---|---|---|---|---|
| Small | 100 | €9 | €0,09 | — |
| Medium | 300 | €24 | €0,08 | −11% |
| Large | 1.000 | €69 | €0,069 | −23% |
| XL | 3.000 | €179 | €0,060 | −33% |

Zahlung via Digistore24 → Credits sofort gutgeschrieben.

---

## 🔁 Zwei-Ebenen-Modell

### Ebene 1 — Plattform → Kunden-Admin

```
glulando verkauft Credits an WebApp-Besitzer
(= der Kunden-Admin verbraucht Credits für seine Generierungen)
```

### Ebene 2 — Kunden-Admin → Members (optional aktivierbar)

```
Admin aktiviert Member-Credits in den Einstellungen:
├── Legt Credit-Kosten pro Feature fest (eigene Kalkulation)
├── Definiert monatliches Freikontingent pro Member-Level
├── Verkauft Credit-Pakete an seine Members via Digistore24
└── Verdient Marge auf die Differenz
```

**Beispiel-Kalkulation für Admin:**
```
Admin kauft 1.000 Credits von glulando für €69 (= €0,069/Credit)
Admin verkauft an Members:
  ├── 100 Credits für €12 (= €0,12/Credit → +74% Marge)
  └── 300 Credits für €29 (= €0,097/Credit → +41% Marge)
```

---

## 🗄️ Datenbank-Schema

```sql
-- Credit-Guthaben pro WebApp
CREATE TABLE webapp_credits (
    webapp_id BIGINT PRIMARY KEY,
    balance INT DEFAULT 0,
    total_purchased INT DEFAULT 0,
    total_used INT DEFAULT 0,
    launch_bonus_granted BOOLEAN DEFAULT FALSE,
    updated_at TIMESTAMP DEFAULT NOW() ON UPDATE NOW()
);

-- Credit-Guthaben pro End-User (innerhalb WebApp)
CREATE TABLE user_credits (
    user_id BIGINT NOT NULL,
    webapp_id BIGINT NOT NULL,
    balance INT DEFAULT 0,
    total_purchased INT DEFAULT 0,
    total_used INT DEFAULT 0,
    PRIMARY KEY (user_id, webapp_id)
);

-- Vollständiger Transaktions-Audit
CREATE TABLE credit_transactions (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    webapp_id BIGINT NOT NULL,
    user_id BIGINT NULL,
    type ENUM(
        'monthly_grant',
        'launch_bonus',
        'purchase',
        'usage',
        'refund',
        'admin_adjustment'
    ) NOT NULL,
    amount INT NOT NULL,
    feature_key VARCHAR(100) NULL,
    description VARCHAR(255),
    digistore_order_id VARCHAR(100) NULL,
    balance_after INT,
    created_at TIMESTAMP DEFAULT NOW(),
    INDEX idx_webapp (webapp_id),
    INDEX idx_user (user_id),
    INDEX idx_created (created_at)
);

-- Credit-Kosten pro Feature (im SuperAdmin konfigurierbar)
CREATE TABLE credit_costs (
    feature_key VARCHAR(100) PRIMARY KEY,
    category VARCHAR(50),
    credits_required INT NOT NULL,
    description VARCHAR(255),
    api_providers VARCHAR(255),
    active BOOLEAN DEFAULT TRUE,
    updated_at TIMESTAMP DEFAULT NOW() ON UPDATE NOW()
);

INSERT INTO credit_costs (feature_key, category, credits_required, description, api_providers) VALUES
-- Chat
('chat_message',            'chat',      1,   'Chat-Nachricht (Standard)',        'gemini,openai,claude'),
('chat_message_pro',        'chat',      2,   'Chat-Nachricht (Claude/GPT-4)',    'claude,openai'),
-- Web-Generierung
('web_salespage',           'web',       6,   'Salespage generieren',             'claude,gemini'),
('web_optin',               'web',       3,   'Opt-in Seite generieren',          'claude,gemini'),
('web_thankyou',            'web',       3,   'Danke-Seite generieren',           'claude,gemini'),
('web_vsl_page',            'web',       5,   'VSL-Seite (HTML) generieren',      'claude,gemini'),
('web_funnel_complete',     'web',       8,   'Komplette Funnel-Seite',           'claude,gemini'),
-- Webinar
('webinar_structure',       'webinar',   3,   'Webinar-Struktur (Text)',          'claude,gemini'),
('webinar_script',          'webinar',   8,   'Webinar-Skript komplett',          'claude,gemini'),
('webinar_slides',          'webinar',   10,  'Slides (Google Slides API)',       'google_slides'),
('webinar_voice_30',        'webinar',   139, 'Voice-Over 30 Min (ElevenLabs)',   'elevenlabs'),
('webinar_voice_60',        'webinar',   278, 'Voice-Over 60 Min (ElevenLabs)',   'elevenlabs'),
('webinar_render',          'webinar',   10,  'Video rendern (FFmpeg)',            'ffmpeg'),
('webinar_complete_30',     'webinar',   178, 'Webinar KOMPLETT 30 Min',          'all'),
('webinar_complete_60',     'webinar',   317, 'Webinar KOMPLETT 60 Min',          'all'),
('webinar_description_generate','webinar',2,  'KI-Beschreibung für Webinar',      'claude,gemini'),
('webinar_cta_generate',    'webinar',   2,   'CTA-Text und Offer-Text',          'claude,gemini'),
('webinar_fakechats_generate','webinar',  3,  'Fake-Chat-Nachrichten',            'claude,gemini'),
('webinar_scarcity_generate','webinar',   2,  'Scarcity-Texte generieren',        'claude,gemini'),
('webinar_landing_generate','webinar',   5,   'Webinar-Landingpage',              'claude,gemini'),
('webinar_enhance_all',     'webinar',   12,  'KI-Aufhübschen komplett',          'claude,gemini,fal_ai'),
('webinar_clone_enhance',   'webinar',   3,   'Webinar klonen + KI-Optimierung',  'claude,gemini'),
('webinar_subtitles',       'webinar',   5,   'Auto-Untertitel (Whisper)',         'whisper'),
('webinar_thumbnail_generate','webinar',  4,  'Webinar-Thumbnail',                'fal_ai'),
-- Videokurs
('course_structure',        'course',    2,   'Kursstruktur + Outline',           'claude,gemini'),
('course_script_chapter',   'course',    3,   'Skript pro Kapitel',               'claude,gemini'),
('course_slides_chapter',   'course',    8,   'Slides pro Kapitel',               'google_slides'),
('course_voice_chapter',    'course',    23,  'Voice-Over 10 Min (ElevenLabs)',   'elevenlabs'),
('course_render_chapter',   'course',    8,   'Video rendern pro Kapitel',        'ffmpeg'),
('course_subtitles',        'course',    5,   'Auto-Untertitel (Whisper)',         'whisper'),
('course_chapter_complete', 'course',    56,  'Kapitel KOMPLETT (10 Min)',         'all'),
('course_complete_5ch',     'course',    278, 'Kurs KOMPLETT 5 Kapitel',          'all'),
('course_complete_10ch',    'course',    556, 'Kurs KOMPLETT 10 Kapitel',         'all'),
('course_description_generate','course', 2,   'KI-Kursbeschreibung',              'claude,gemini'),
('course_quiz_generate',    'course',    1,   'Quiz-Fragen per KI (pro Kapitel)', 'gemini,claude'),
('course_seo_tags',         'course',    2,   'SEO-Tags & Kategorie',             'claude,gemini'),
('course_thumbnail_generate','course',   4,   'Kurs-Thumbnail',                   'fal_ai'),
('course_video_analysis',   'course',    10,  'Gemini Video-Analyse',             'gemini'),
-- VSL
('vsl_script',              'vsl',       6,   'VSL-Skript schreiben',             'claude,gemini'),
('vsl_voice_5',             'vsl',       12,  'VSL Voice-Over 5 Min',             'elevenlabs'),
('vsl_voice_15',            'vsl',       42,  'VSL Voice-Over 15 Min',            'elevenlabs'),
('vsl_render',              'vsl',       10,  'VSL Video rendern',                'ffmpeg'),
('vsl_complete_5',          'vsl',       39,  'VSL KOMPLETT 5 Min',               'all'),
('vsl_complete_15',         'vsl',       67,  'VSL KOMPLETT 15 Min',              'all'),
-- Content
('content_ideas',           'business',  2,   '5 Content-Ideen',                  'gemini'),
('content_blog',            'content',   5,   'Blog-Artikel (1500 Wörter)',       'claude,gemini'),
('content_email_sequence',  'content',   6,   'Email-Sequenz (5 Mails)',          'claude,gemini'),
('content_lead_magnet',     'content',   7,   'Lead Magnet PDF',                  'claude,gemini'),
('content_social_30',       'content',   9,   'Social Media 30 Posts',            'claude,gemini'),
('tool_generate',           'content',   5,   'KI-generiertes HTML/CSS/JS Tool',  'anthropic'),
-- Business
('landing_page',            'business',  6,   'Landingpage generieren',           'gemini,claude'),
('landing_wizard',          'business',  8,   'Landing Page KI-Wizard',           'gemini,claude'),
('landing_wizard_3d_mockup','business',  3,   '3D Produktbox-Bild',               'fal.ai'),
('landing_wizard_thankyou', 'business',  4,   'Dankeseite (Wizard Addon)',        'gemini,claude'),
('salespage',               'business',  6,   'Salespage generieren',             'gemini,claude'),
('email_sequence',          'business',  6,   'E-Mail-Sequenz generieren',        'gemini'),
('niche_analysis',          'business',  7,   'Nischen-Analyse',                  'gemini'),
-- Bild & Media
('image_generate',          'media',     3,   'Bild generieren',                  'dalle,fal'),
('image_banner',            'image',     3,   'Banner generieren',                'gemini_image,dalle'),
('image_set_5',             'image',     10,  'Bilderset (5 Bilder)',             'gemini_image,dalle'),
('image_thumbnail',         'image',     3,   'Thumbnail generieren',             'gemini_image,dalle'),
('transcription',           'media',     5,   'Transkription',                    'whisper'),
('video_analyze',           'media',     10,  'Video-Analyse',                    'gemini'),
('voice_tts',               'media',     12,  'Voice TTS',                        'elevenlabs,openai_tts'),
-- Streaming
('video_watch',             'streaming', 1,   'Video-Wiedergabe (einmalig)',       NULL),
('video_watch_member',      'streaming', 0,   'Member-Video-Wiedergabe (Admin)',   NULL),
-- Telefonie
('phone_call_min',          'telephony', 4,   'Telefon-Anruf pro Minute',         'retell,gemini'),
('phone_call_inbound',      'telephony', 4,   'Inbound-Call (pro Minute)',         'retell,gemini'),
('phone_call_outbound',     'telephony', 4,   'Outbound-Call (pro Minute)',        'retell,gemini'),
('phone_call_3min',         'telephony', 13,  'Telefon-Anruf 3 Min',             'retell,gemini'),
('phone_appointment',       'telephony', 16,  'Termin-Buchung via KI-Anruf',      'retell,gemini'),
('phone_batch_10',          'telephony', 37,  'Batch-Anrufe 10 Leads',            'retell,gemini'),
('phone_followup',          'telephony', 10,  'Follow-up Call nach VSL/Webinar',   'retell,gemini'),
('phone_lead_qualify',      'telephony', 14,  'Lead-Qualifizierung komplett',      'retell,gemini'),
-- Voice & Audio
('voice_5min',              'voice',     12,  'Voice-Over 5 Min (ElevenLabs)',    'elevenlabs'),
('voice_10min',             'voice',     23,  'Voice-Over 10 Min (ElevenLabs)',   'elevenlabs'),
('voice_30min',             'voice',     139, 'Voice-Over 30 Min (ElevenLabs)',   'elevenlabs'),
('voice_60min',             'voice',     278, 'Voice-Over 60 Min (ElevenLabs)',   'elevenlabs'),
('voice_openai_10min',      'voice',     7,   'Voice-Over 10 Min (OpenAI TTS)',   'openai_tts'),
('subtitles_10min',         'voice',     5,   'Untertitel 10 Min (Whisper)',      'whisper'),
-- Analyse
('analysis_niche',          'analysis',  7,   'Nischen-Analyse',                  'claude,gemini'),
('analysis_keywords',       'analysis',  5,   'Keyword-Recherche SEO',            'claude,gemini'),
('analysis_competitors',    'analysis',  10,  'Wettbewerbs-Analyse',              'claude,gemini'),
('analysis_success_report', 'analysis',  7,   'Success Pattern Report',           'claude,gemini'),
-- Affiliate
('aff_banner_single',       'affiliate', 5,   'Banner Text + Bild (1)',           'gemini_image,claude'),
('aff_banner_set',          'affiliate', 18,  'Banner-Set (5 Formate)',           'gemini_image,claude'),
('aff_promo_video',         'affiliate', 16,  'Promo-Video 30s',                  'remotion,claude');

-- Credit-Kaufpakete
CREATE TABLE credit_packages (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100),
    credits INT NOT NULL,
    price_eur DECIMAL(10,2) NOT NULL,
    digistore_product_id VARCHAR(100),
    active BOOLEAN DEFAULT TRUE,
    sort_order INT DEFAULT 0
);

INSERT INTO credit_packages (name, credits, price_eur, sort_order) VALUES
('Small',   100,    9.00, 1),
('Medium',  300,   24.00, 2),
('Large',  1000,   69.00, 3),
('XL',     3000,  179.00, 4);
```

---

## ⚙️ PHP — CreditService

```php
class CreditService {

    public function hasEnough(int $webappId, string $featureKey): bool {
        return $this->getBalance($webappId) >= $this->getCost($featureKey);
    }

    public function deduct(int $webappId, string $featureKey, ?int $userId = null): bool {
        $cost = $this->getCost($featureKey);
        DB::beginTransaction();
        try {
            $updated = DB::update("
                UPDATE webapp_credits
                SET balance = balance - ?, total_used = total_used + ?
                WHERE webapp_id = ? AND balance >= ?
            ", [$cost, $cost, $webappId, $cost]);

            if (!$updated) { DB::rollBack(); return false; }

            DB::insert("
                INSERT INTO credit_transactions
                (webapp_id, user_id, type, amount, feature_key, balance_after)
                VALUES (?, ?, 'usage', ?, ?, ?)
            ", [$webappId, $userId, -$cost, $featureKey, $this->getBalance($webappId)]);

            DB::commit();
            return true;
        } catch (Exception $e) { DB::rollBack(); throw $e; }
    }

    public function grantLaunchBonus(int $webappId, string $plan): void {
        $map = ['starter' => 500, 'professional' => 1500, 'enterprise' => 5000];
        $bonus = $map[$plan] ?? 0;
        if (!$bonus) return;

        $row = DB::selectOne("SELECT launch_bonus_granted FROM webapp_credits WHERE webapp_id = ?", [$webappId]);
        if ($row?->launch_bonus_granted) return;

        DB::update("UPDATE webapp_credits SET balance = balance + ?, total_purchased = total_purchased + ?, launch_bonus_granted = TRUE WHERE webapp_id = ?", [$bonus, $bonus, $webappId]);
        DB::insert("INSERT INTO credit_transactions (webapp_id, type, amount, description, balance_after) VALUES (?, 'launch_bonus', ?, ?, ?)", [$webappId, $bonus, "Launch-Bonus ({$plan})", $this->getBalance($webappId)]);
    }

    public function grantMonthly(int $webappId, string $plan): void {
        $map = ['starter' => 100, 'professional' => 300, 'enterprise' => 1000];
        $credits = $map[$plan] ?? 0;
        if (!$credits) return;

        DB::update("UPDATE webapp_credits SET balance = balance + ?, total_purchased = total_purchased + ? WHERE webapp_id = ?", [$credits, $credits, $webappId]);
        DB::insert("INSERT INTO credit_transactions (webapp_id, type, amount, description, balance_after) VALUES (?, 'monthly_grant', ?, ?, ?)", [$webappId, $credits, "Monatliche Credits ({$plan})", $this->getBalance($webappId)]);
    }

    public function addPurchase(int $webappId, int $credits, string $orderId): void {
        DB::update("UPDATE webapp_credits SET balance = balance + ?, total_purchased = total_purchased + ? WHERE webapp_id = ?", [$credits, $credits, $webappId]);
        DB::insert("INSERT INTO credit_transactions (webapp_id, type, amount, description, digistore_order_id, balance_after) VALUES (?, 'purchase', ?, 'Credit-Zukauf', ?, ?)", [$webappId, $credits, $orderId, $this->getBalance($webappId)]);
    }

    private function getCost(string $key): int {
        $r = DB::selectOne("SELECT credits_required FROM credit_costs WHERE feature_key = ? AND active = 1", [$key]);
        if (!$r) throw new Exception("Unbekanntes Feature: {$key}");
        return $r->credits_required;
    }

    private function getBalance(int $webappId): int {
        return DB::selectOne("SELECT balance FROM webapp_credits WHERE webapp_id = ?", [$webappId])?->balance ?? 0;
    }
}
```

---

## 🎨 UX — Credit-Anzeige im Dashboard

**Navigation (permanent sichtbar):**
```
💎 347 Credits  [+ Kaufen]
```

**Vor jeder Aktion — Bestätigungs-Dialog:**
```
┌───────────────────────────────────────────┐
│ ⚡ Diese Aktion kostet 178 Credits        │
│                                           │
│ Webinar KOMPLETT (30 Min) generieren      │
│ Dein Guthaben: 347 Credits                │
│                                           │
│ [Jetzt generieren]   [Abbrechen]          │
└───────────────────────────────────────────┘
```

**Bei zu wenig Credits:**
```
┌───────────────────────────────────────────┐
│ ⚠️  Nicht genug Credits                  │
│                                           │
│ Benötigt: 178 · Verfügbar: 12            │
│                                           │
│ [100 Credits für €9 kaufen]               │
│ [300 Credits für €24 kaufen]              │
└───────────────────────────────────────────┘
```

**Dashboard-Widget:**
```
┌───────────────────────────────────────────┐
│ 💎 Credits                                │
│                                           │
│ Verfügbar:    347 Credits                 │
│ Diesen Monat: +300 (Professional)         │
│ Verbraucht:   53 diesen Monat             │
│                                           │
│ [+ Credits kaufen]  [Verlauf ansehen]     │
└───────────────────────────────────────────┘
```

---

## 🔗 REST API

```http
GET  /api/v1/credits                   → Kontostand + Monatsstatus
GET  /api/v1/credits/transactions      → Transaktions-Historie (paginiert)
GET  /api/v1/credits/costs             → Kosten aller Features nach Kategorie
GET  /api/v1/credits/costs/{feature}   → Kosten eines Features
POST /api/v1/credits/purchase          → Zukauf initiieren → Digistore24 Link
```

---

## 📍 Einordnung in die Umsetzungs-Abfolge

```
Phase 6 — Monetarisierung (Woche 6–7):
  ├── 6.1 WebApp-Billing + Digistore24 Webhook
  └── 6.2 Credit-System
       ├── DB-Tabellen anlegen + Standard-Daten einspielen
       ├── CreditService implementieren
       ├── Digistore24 Webhook: Launch-Bonus + Zukauf
       ├── Monatlicher Cron-Job: monthly_grant
       ├── Frontend: Credit-Badge in Navigation
       ├── Frontend: Bestätigungs-Dialog vor jeder Aktion
       ├── Frontend: "Nicht genug Credits" Dialog + Kauf-Link
       ├── SuperAdmin: Credit-Kosten konfigurieren
       └── Feature-Guards einbauen in:
           ├── Webinar-Generator
           ├── Kurs-Generator (pro Kapitel + Komplett)
           ├── VSL-Generator
           ├── Web-/Salespage-Generator
           ├── Business Navigator Tasks
           ├── Remotion Video Studio
           ├── Auto-Pilot Mode
           ├── ContentFlow KI-Features
           ├── Affiliate Werbematerial-Generator
           ├── SmartCRM KI-Analyse
           └── alle weiteren KI-Generierungen
```
