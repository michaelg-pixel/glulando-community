# 🔍 ADMIN SYSTEM — Vollständiger Status

> Stand: 01.03.2026 22:00 | Nach Content-Editors + Upload + Settings-Erweiterung

---

## Architektur-Überblick

```
Admin-Kunde (Coach/Trainer)
│
├─ /admin/settings#ai        → KI-Agent: Name, Persona, Provider, Modell, Limit
├─ /admin/settings#keys      → API-Keys: Gemini, Claude, OpenAI, ElevenLabs, Bunny,
│                               Stripe, Digistore24, Mailjet + Voice-ID
├─ /admin/settings#branding  → Logo (Upload+URL), Name, Farbe
├─ /admin/settings#notif     → E-Mail Benachrichtigungen (TODO: Backend)
├─ /admin/settings#credits   → Credit-Preise (TODO: Backend)
│
├─ /admin/courses             → Kurs-Tabelle + Editor-Modal (Videos sortieren)
├─ /admin/webinars            → Webinar-Tabelle + Editor-Modal (Video-URL, CTA)
├─ /admin/vsls                → VSL-Tabelle + Editor-Modal (Headline, CTA, Countdown)
├─ /admin/members             → Mitglieder CRUD, Filter, Export
├─ /admin/analytics           → Sparklines: Members, Posts, Chat, Credits
├─ /admin/support             → Tickets verwalten
├─ /admin/domains             → Custom Domains + DNS-Check
├─ /admin/legal               → Impressum, Datenschutz, AGB
└─ /admin/booking             → Termin-Typen + Buchungen
```

### End-to-End Flows (funktionsfähig ✅)

**Flow 1: KI-Chat**
Admin Settings → webapp_ai_settings → ChatController v2 → AiService v2 → Provider API

**Flow 2: Kurs erstellen**
Admin → Kurs-Editor Modal → Titel + Beschreibung + Thumbnail Upload + Videos sortieren → POST /admin/courses → DB

**Flow 3: File Upload**
Admin → Upload-Button → UploadController → Bunny CDN (wenn Key da) ODER lokal /uploads/{webapp_id}/

---

## Datei-Architektur (Frontend JS)

```
public/assets/js/
├── app.js                      ← Core: Router, API, Auth, Layout, Toast, H
├── pages.js                    ← Login, Register, 404
├── member-pages.js             ← Dashboard, Chat, Community, Kurse, Webinare
├── admin-editors.js    (200Z)  ← Upload-Helper, Kurs/Webinar/VSL Modals
├── admin-pages.js      (300Z)  ← Admin-Seiten (Tabellen, Settings 5 Tabs)
├── admin-patches.js    (110Z)  ← Button-Overrides, /admin/ Prefix Fix
├── settings-patches.js (160Z)  ← Logo Upload, ElevenLabs Voice-ID, Digistore, Mailjet
├── superadmin-pages.js         ← SA-Seiten
└── superadmin-dashboard-v2.js  ← SA-Dashboard
```

**Lade-Reihenfolge (app.php):** app → pages → member → editors → admin-pages → patches → settings-patches → superadmin

**Regel:** Keine JS-Datei > 300 Zeilen, keine PHP-Datei > 400 Zeilen.

---

## ✅ ERLEDIGT — Alle Fixes & Features

### Phase D.1: Kritische Integration (Commits 2245a05 — 1ef9f91)

| Fix | Datei | Was |
|-----|-------|-----|
| AiService v2 | AiService.php | Per-WebApp API-Keys, OpenAI, resolveModel(), resolveApiKey() |
| ChatController v2 | ChatController.php | Admin-Prompt, Provider-Routing, Daily Limit |
| Settings Endpoints | admin-pages.js | /settings/ai, /settings/api-keys, /settings/general |
| Route /chat/models | api.php | Verfügbare Modelle pro WebApp |

### Phase D.2: Content Editors (Commits 1945550 — b5dfc44)

| Feature | Dateien | Was |
|---------|---------|-----|
| UploadController | UploadController.php, api.php | POST /admin/upload/image + /media, Lokal + Bunny CDN |
| Kurs-Editor Modal | admin-editors.js | Titel, Beschreibung, Thumbnail Upload, Videos hinzufügen/sortieren/löschen, Access-Level |
| Webinar-Editor Modal | admin-editors.js | Titel, Beschreibung, Video-URL, Thumbnail, Typ, Dauer, CTA |
| VSL-Editor Modal | admin-editors.js | Titel, Headline, Video-URL, CTA, Countdown, Exit-Popup, Farben |
| Button-Patches | admin-patches.js | Modals statt prompt(), /admin/ Prefix für CRUD, Edit-Buttons |
| Settings: Logo Upload | settings-patches.js | Upload-Button + Vorschau im Branding-Tab |
| Settings: Keys komplett | settings-patches.js | ElevenLabs Voice-ID, Bunny Library+CDN, Stripe komplett, Digistore24, Mailjet |
| Code-Regeln | CODE_RULES.md | Max-Zeilen, Datei-Architektur, Bunny-Hinweis |

### Commits (chronologisch)

```
b5dfc44 fix: Admin Patches v2 — /admin/ Prefix für toggle/delete/create
3507d84 fix: Admin Editors v2 — /admin/ Prefix für alle CRUD-Calls
5b767d9 feat: Settings Patches v2 — ElevenLabs, Digistore24, Mailjet, Stripe
cea8635 docs: Code-Längen-Regeln
3d02f23 chore: Cache-Bust v2.5.0
12d01ea feat: Settings Patches v1 — Logo Upload, Bunny, Stripe Webhook
cb701cf chore: admin-patches.js eingebunden
4b2e045 feat: Admin Button Patches
77ca3fe chore: Cache-Bust v2.4.0 + admin-editors.js + Modal CSS
b797e31 feat: Admin Content Editors (Kurs/Webinar/VSL Modals + Upload-Helper)
ca94b3b feat: Upload Routes + API v1.7.0
1945550 feat: UploadController (Lokal + Bunny CDN)
fa5df56 docs: ADMIN_SYSTEM_STATUS
5eaea87 fix: Admin Settings v2.2 — korrekte Endpoints
b31a50c fix: ChatController v2
2245a05 fix: AiService v2
```

---

## Komplette API-Key Übersicht (webapp_api_configs)

Was der Admin-Kunde unter /admin/settings#keys konfigurieren kann:

| Key | UI vorhanden | Backend speichert | Zweck |
|-----|:---:|:---:|-------|
| gemini_api_key | ✅ | ✅ | KI-Chat (Standard) |
| claude_api_key | ✅ | ✅ | KI-Chat (Premium) |
| openai_api_key | ✅ | ✅ | KI-Chat (Alternativ) |
| elevenlabs_api_key | ✅ | ✅ | Voice Clone + TTS |
| elevenlabs_voice_id | ✅ | ✅ | Geclonte Stimme auswählen |
| bunny_api_key | ✅ | ✅ | Video-Hosting |
| bunny_library_id | ✅ | ✅ | Bunny Stream Library |
| bunny_cdn_url | ✅ | ✅ | CDN Pull Zone |
| stripe_secret_key | ✅ | ✅ | Credit-Verkauf |
| stripe_publishable_key | ✅ | ✅ | Checkout-Frontend |
| stripe_webhook_secret | ✅ | ✅ | Webhook-Verifizierung |
| digistore_vendor_id | ✅ | ✅ | Digistore24 Account |
| digistore_api_key | ✅ | ✅ | API-Automatisierung |
| digistore_ipn_password | ✅ | ✅ | Webhook (IPN) |
| mailjet_api_key | ✅ | ✅ | E-Mail Versand |
| mailjet_api_secret | ✅ | ✅ | E-Mail Versand |
| mistral_api_key | ❌ | ✅ | Zukunft |
| groq_api_key | ❌ | ✅ | Zukunft |
| stability_api_key | ❌ | ✅ | Bild-Generierung |
| ideogram_api_key | ❌ | ✅ | Bild-Generierung |
| youtube_api_key | ❌ | ✅ | YouTube Integration |
| google_analytics_id | ❌ | ✅ | Analytics |

---

## ❌ WAS NOCH FEHLT — Priorisiert

### Prio 1: Launch-Blocker

| Feature | Aufwand | Was fehlt |
|---------|---------|-----------|
| **Stripe Webhook registrieren** | Klein | .env Keys + Stripe Dashboard URL |
| **Credit-Preise Backend** | Klein | Endpoint für /admin/settings#credits Tab |
| **Benachrichtigungen Backend** | Klein | Endpoint für /admin/settings#notif Tab |
| **Upload-Ordner auf Server** | Klein | /public/uploads/ Verzeichnis + Nginx-Config |

### Prio 2: Differenzierung

| Feature | Aufwand | Beschrieben in |
|---------|---------|----------------|
| **ElevenLabs Voice Clone Flow** | Mittel | Noch kein Doc — Stimme aufnehmen → Clone → TTS im Chat |
| **1:1 Coaching-Räume** | Groß | Noch kein Doc — Video/Voice Chat Room |
| **Custom Skill Builder** | Groß | CUSTOM_SKILL_BUILDER.md |
| **ContentFlow Admin-UI** | Mittel | CONTENTFLOW.md — Backend da, Frontend fehlt |

### Prio 3: Erweiterung

| Feature | Aufwand | Beschrieben in |
|---------|---------|----------------|
| Auto-Pilot Mode | Groß | AUTO_PILOT_MODE.md |
| Smart CRM Admin-UI | Mittel | SMARTCRM.md |
| Success Pattern Recognition | Mittel | SUCCESS_PATTERN_RECOGNITION.md |
| Buddy System | Mittel | BUDDY_SYSTEM.md |
| Remotion Video-Generierung | Groß | REMOTION.md |

---

## Nächste Schritte

1. `git pull` auf Server
2. Upload-Ordner anlegen: `mkdir -p /public/uploads && chmod 755 /public/uploads`
3. Testen: Admin → Kurs mit Videos → Webinar mit URL → VSL → Settings Keys
4. Weiter mit Prio 1 Launch-Blocker
