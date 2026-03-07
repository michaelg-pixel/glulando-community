# 📋 CHANGELOG — 06. Maerz 2026

> Umfangreichster Entwicklungstag seit Projektstart. Schwerpunkt: Immersive Video UX, KI-Wizard-System, API-Key-Resolution, Webinar-Automatisierung.

---

## 🎬 Immersive Video Player (Member)

**Dateien:** `member-pages.js`, `member.css`, `member-video-player.js`, `sidebar-patches.js`

- Vimeo/YouTube iframe-Erkennung statt `<video>`-Tag (Vimeo-URLs funktionieren jetzt)
- `body.gl-immersive` Klasse: Sidebar + Shell versteckt, Vollbild-Player
- Layout-Fix: `position: fixed; inset: 0; height: 100dvh` in `hideShell()` — Input-Row und Progress-Footer nicht mehr abgeschnitten
- Dark/Light Mode: Alle hardcoded Hex-Farben durch CSS Custom Properties ersetzt
- Video-Hoehe optimiert auf 65vh
- Flex-Overflow-Bug gefixt (`min-height: 0` auf `.gl-agent-box` und `.gl-messages`)

---

## 🎤 Spracheingabe (Member)

**Datei:** `member-video-player.js`

- Web Speech API mit `lang: 'de-DE'`
- Neues `SpeechRecognition`-Objekt pro Klick (behebt `InvalidStateError` beim zweiten Start)
- Visuelles Feedback: Mic-Button pulsiert bei Aufnahme
- Auto-Send nach Erkennung
- Fehlerbehandlung: `not-allowed`, `no-speech`, `network`
- Fallback-Meldung fuer nicht-unterstuetzte Browser

---

## 🤖 KI-Agent Chat auf Kursseite

**Dateien:** `member-pages.js`, `chat-v2.js`

- Event-Listener fuer `#glAgentInput`, `#glSendBtn`, `#glMicBtn` hinzugefuegt (waren vorher tot)
- Agent-Chat sendet Nachrichten an Coaching-API
- Kontext des aktuellen Videos wird mitgesendet

---

## 📝 Auto-Transkription

**Dateien:** `CourseController.php`, `scripts/auto-transcribe.php`

- CLI-basierte Transkription statt `fastcgi_finish_request` (zuverlaessiger)
- Whisper API transkribiert Video-Audio automatisch
- Transkript in DB gespeichert → KI-Agent kennt Video-Inhalte
- `.env`-Parsing mit nativem PHP `file()` (kein vlucas/phpdotenv noetig)

---

## 🔑 API-Key-Resolution (Kritischer Bugfix)

**Dateien:** `AiKeyResolver.php` (NEU), `AiService.php`, `TtsService.php`, `BunnyService.php`, `CourseGeneratorPipeline.php`, `ContentGeneratorController.php`, `WebinarLandingGeneratorController.php`

**Problem:** Alle KI-Features schlugen fehl, weil Keys nur in `webapp_api_configs` (leer) gesucht wurden. Die echten Keys liegen verschluesselt in `webapp_api_integrations.api_key_enc`.

**Loesung:**
- `AiKeyResolver::resolve($webappId)` — 3-Tier Key-Resolution: `webapp_api_configs` → `webapp_api_integrations` (EncryptionService-Entschluesselung) → `.env`
- `IntegrationKeyHelper` um `bunny`, `google_tts` Fallbacks und `getKeySafe()` erweitert
- TtsService, BunnyService, CourseGeneratorPipeline auf `IntegrationKeyHelper` umgestellt
- Auto-Fallback-Chain bei Provider-Fehler: `gemini-2.0-flash` → `claude-haiku` → `gpt-4o-mini`

---

## 🎓 Webinar KI-Wizard

**Dateien:** `WebinarWizardController.php` (NEU), `admin-webinar-wizard.js` (NEU)

- Konversationeller KI-Wizard (wie Course Wizard): Agent fragt Thema, Zielgruppe, Angebot ab
- Generiert komplette Webinar-Gliederung mit Conversion-Fokus
- RAG-Integration: Wissensdatenbank des Admins fliesst in Gliederung, CTA-Texte und Themenvorschlaege ein
- 7 RAG-Injektionspunkte: `aiRespond`, `aiSuggest` (Themen), `aiSuggest` (Zielgruppen), `generateOutline`, `generateConversion`, `applyOutlineEdit`, `getRagContext`

---

## 🎯 Webinar Voll-Automatisierung

**Dateien:** `ContentGeneratorController.php`, `WebinarController.php`, `admin-webinar-ai-btn.js`, `routes-admin.php`

KI-Webinare sind jetzt komplett fertig statt nur Grunddaten:
- `fake_viewer_count` + `fake_viewer_growth` (intelligent je nach Nische)
- `scarcity_text` + `scarcity_at_second` (erscheint nach CTA)
- `seats_total` + `seats_display`
- 10-15 `chat_messages` mit `show_at_second` (zeitgesteuert ueber Laufzeit)
- CTA-Timestamp automatisch bei ~70% der Laufzeit
- Neuer Endpoint: `POST /webinars/{id}/fake-chats` fuer Batch-Insert
- Frontend mappt ALLE KI-Felder + speichert Fake-Chats automatisch

---

## 🎓 Course Wizard RAG-Integration

**Datei:** `CourseWizardController.php`

- `RagService` Import + `getRagContext()` Helper
- RAG-Kontext in `generateOutline()`, `aiSuggest()`, `handleTopic()`, `applyOutlineEdit()`
- Gleiche Logik wie Webinar Wizard

---

## 🌐 Webinar Landing Pages

**Dateien:** `WebinarLandingController.php` (NEU), `webinar-landing.php` (NEU), `webinar-landing.css` (NEU), `admin-webinar-landing.js` (NEU), `WebinarLandingGeneratorController.php` (NEU)

- 3 Layout-Templates: Classic, Bold, Authority
- Registrierungs-Popup: Datums-Chips (naechste 14 Tage aus Evergreen-Schedule), Zeitraster, Name/Email-Formular
- Double Opt-In mit Bestaetigungs-Email
- Autoresponder-Webhook (Mailchimp, KlickTipp, ActiveCampaign, Brevo, GetResponse)
- Thank-You-Page Konfiguration im Admin-Editor
- KI-generierte Landing Page Inhalte: Headlines, 6 Benefits, 3 Testimonials, Trust-Elemente, Host-Bio
- DB: `slug`, `landing_template`, `landing_config`, `autoresponder_config` auf `webinars`; `email`, `name`, `optin_token`, `confirmed` auf `webinar_registrations`

---

## 🃏 Action Cards (Admin)

**Dateien:** `admin-pages.js`, `admin-webinars.js`, `admin-vsls.js`, `admin-quizzes.js`

Einheitliche quadratische Action-Cards auf allen Content-Seiten:
- **Kurse:** 🤖 "Mit KI" (Wizard) | ✏️ "Ohne KI" (Editor)
- **Webinare:** 🤖 "Mit KI" (Coming soon) | ✏️ "Ohne KI" (Editor)
- **VSLs:** 🤖 "Mit KI" (Coming soon) | ✏️ "Ohne KI" (Editor)
- **Quizze:** 🤖 "Mit KI" (erstellt + oeffnet KI-Tab) | ✏️ "Ohne KI" (Editor)

---

## 🐛 Bugfixes

| Bug | Ursache | Fix |
|-----|---------|-----|
| "Auth::getUser() undefined" Toast | `TutorialVideoController` rief nicht-existente Methode auf | Ersetzt durch `$GLOBALS['auth_user']` |
| "Kein TTS-Provider konfiguriert" | TtsService las Keys aus falscher Tabelle | Umstellung auf `IntegrationKeyHelper` |
| CSS nur in Dark Mode sichtbar | `--bg-secondary` Variable existiert nicht | Ersetzt durch `--bg-input` |
| Evergreen Schedule JS fehlte | Script-Tag aus `app.php` gefallen | Wieder hinzugefuegt |
| DB Status-Enum | `processing` fehlte in `content_generation_jobs` | ALTER TABLE ausgefuehrt |
| CertificateController Crash | `display_name` statt `name` in users-Query | Auf `name` + `first_name`/`last_name` Fallback gefixt |

---

## 📊 Neue DB-Eintraege

- `api_providers` id=18: `google_tts` (Google Text-to-Speech)
- `api_providers` id=19: `bunny` (Bunny.net CDN)
- `content_generation_jobs.status`: ENUM um `processing` erweitert

---

## 📁 Neue Dateien

```
src/services/AiKeyResolver.php
src/controllers/WebinarWizardController.php
src/controllers/WebinarLandingController.php
src/controllers/WebinarLandingGeneratorController.php
public/views/webinar-landing.php
public/assets/css/webinar-landing.css
public/assets/js/admin-webinar-wizard.js
public/assets/js/admin-webinar-landing.js
scripts/auto-transcribe.php
```

## 📁 Geaenderte Dateien (wesentlich)

```
src/services/TtsService.php
src/services/BunnyService.php
src/services/IntegrationKeyHelper.php
src/services/CourseGeneratorPipeline.php
src/controllers/ContentGeneratorController.php
src/controllers/CourseWizardController.php
src/controllers/CourseController.php
src/controllers/WebinarController.php
src/controllers/TutorialVideoController.php
src/controllers/CertificateController.php
src/routes/routes-admin.php
public/assets/js/member-pages.js
public/assets/js/member.css
public/assets/js/member-video-player.js
public/assets/js/sidebar-patches.js
public/assets/js/admin-pages.js
public/assets/js/admin-webinars.js
public/assets/js/admin-vsls.js
public/assets/js/admin-quizzes.js
public/assets/js/admin-webinar-ai-btn.js
public/views/app.php (Cache-Bust v73)
```

---

## ✅ TODOs die gestern erledigt wurden

- [x] Immersive Video UX (aus VIDEO_PLAYER_IMPLEMENTATION.md)
- [x] Spracheingabe im Member-Bereich
- [x] KI-Agent Chat auf Kursseiten funktionsfaehig
- [x] API-Key-Resolution 3-Tier (kritischer Blocker geloest)
- [x] Auto-Fallback bei Provider-Fehler
- [x] Webinar KI-Wizard mit RAG
- [x] Course Wizard RAG-Integration
- [x] Webinar Landing Pages mit 3 Templates
- [x] Webinar Voll-Automatisierung (Fake Viewer, CTA, Scarcity, Fake Chat)
- [x] Action Cards auf allen Admin-Content-Seiten
- [x] Auto-Transkription fuer Videos
- [x] 6 Bugfixes (Auth, TTS, CSS, Schedule, DB-Enum, Certificate)
