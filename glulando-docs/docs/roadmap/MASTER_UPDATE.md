# 🔄 MASTER UPDATE — glulando.de
*Stand: 06. Maerz 2026 — Ergaenzungen & Korrekturen*

---

## 📌 WIE DIESES DOKUMENT FUNKTIONIERT

Bei Konflikten gilt: **MASTER_UPDATE.md hat Vorrang.**
Detaillierte Changelogs: `docs/CHANGELOG_2026-03-06.md`

---

# 🔴 TEIL 1 — KORREKTUREN

---

## KORREKTUR 1 — E-Mail Provider
**Falsch ueberall:** Mailgun → **Korrekt:** Mailjet

## KORREKTUR 2 — Credit-Preise (korrigiert)

| Paket  | Credits | Preis  | Pro Credit |
|--------|---------|--------|------------|
| Small  | 100     | €12    | €0,12      |
| Medium | 300     | €27    | €0,09      |
| Large  | 1000    | €75    | €0,075     |
| XL     | 3000    | €189   | €0,063     |

## KORREKTUR 3 — tenant_id vs. webapp_id

```
tenant_id  = der KUNDE (Person)
webapp_id  = die WEBAPP (das Produkt/Community)
```

## KORREKTUR 4 — Custom Domain SSL
```
acme.sh → Let's Encrypt → Nginx-Config dynamisch → Cronjob Renewal
```

## KORREKTUR 5 — Webinar-Modi (Rechtssicherheit DACH)
```
MODUS 1: Aufzeichnung (ehrlich)
MODUS 2: Just-in-Time Session (Standard)
MODUS 3: Live-aehnliches Erlebnis (Pflicht-Disclaimer)
```

## KORREKTUR 6 — API-Key-Resolution (06.03.2026)

**Falsch:** Keys werden aus `webapp_api_configs` gelesen.
**Korrekt:** Keys liegen verschluesselt in `webapp_api_integrations.api_key_enc`.

Neue 3-Tier Resolution via `AiKeyResolver` + `IntegrationKeyHelper`:
1. `webapp_api_configs` (Legacy, Plaintext)
2. `webapp_api_integrations` (verschluesselt via EncryptionService)
3. `.env` Fallback

Auto-Fallback bei Provider-Fehler: `gemini-2.0-flash` → `claude-haiku` → `gpt-4o-mini`

---

# 🟡 TEIL 2 — ERGAENZUNGEN

---

## ERGAENZUNG 1 — Kernphilosophie
Glulando ist KEIN Kurs-Tool — universeller Online-Business-Builder.

## ERGAENZUNG 2 — Google TTS (dritte Voice-Option)

| Feature       | ElevenLabs | OpenAI TTS | Google TTS |
|---------------|------------|------------|------------|
| 10 Min Voice  | 6 Credits  | 3 Credits  | 1 Credit   |
| 30 Min Voice  | 28 Credits | 8 Credits  | 4 Credits  |

## ERGAENZUNG 3 — Behavioral AI Engine
Benoetigt kritische Datenmasse → Phase 3b nach Launch.

## ERGAENZUNG 4 — Coach Memory
Persistentes Gedaechtnis via `coach_memory` Tabelle.

## ERGAENZUNG 5 — Web Push (eigener VAPID-Key)

## ERGAENZUNG 6 — Onboarding-Flow

## ERGAENZUNG 8 — Gamification (Post-Launch)

## ERGAENZUNG 9 — Nachbar-Erfolge (Post-Launch)

## ERGAENZUNG 10 — Free Credits (10 bei Registrierung)

## ERGAENZUNG 11 — Eigene Video-Uploads

---

# 🟢 TEIL 3 — NEUE FEATURES (Implementiert)

---

## FEATURE: Gruppen-Coaching Live-Sessions (01.03.2026)
**Status:** ✅ Vollstaendig implementiert. 6 DB-Tabellen, 15 API-Endpoints, 3 Moderations-Modi.

## FEATURE: Immersive Video Player (06.03.2026)
**Status:** ✅ Implementiert.
- Vimeo/YouTube iframe-Support
- `body.gl-immersive` Fullscreen-Modus
- Spracheingabe (Web Speech API, de-DE)
- KI-Agent-Chat auf Kursseiten funktionsfaehig
- Dark/Light Mode mit CSS Custom Properties
- Auto-Transkription via Whisper → Agent kennt Videoinhalte

## FEATURE: Webinar KI-Wizard + RAG (06.03.2026)
**Status:** ✅ Implementiert.
- Konversationeller Wizard wie Course Wizard
- RAG-Integration an 7 Stellen (Themen, Zielgruppen, Gliederung, CTA, Bearbeitung)
- Course Wizard ebenfalls mit RAG nachgeruestet

## FEATURE: Webinar Voll-Automatisierung (06.03.2026)
**Status:** ✅ Implementiert.
- KI generiert ALLE Felder: Fake Viewer, Growth, Scarcity, Seats, CTA-Timestamp, 10-15 zeitgesteuerte Fake-Chats
- Batch-Endpoint `POST /webinars/{id}/fake-chats`

## FEATURE: Webinar Landing Pages (06.03.2026)
**Status:** ✅ Implementiert.
- 3 Templates: Classic, Bold, Authority
- Registrierungs-Popup mit Evergreen-Schedule (14 Tage)
- Double Opt-In, Autoresponder-Webhooks (5 Provider)
- KI-generierte Inhalte (Headlines, Benefits, Testimonials, Trust, Host-Bio)
- Thank-You-Page Konfiguration

## FEATURE: Action Cards auf Admin-Seiten (06.03.2026)
**Status:** ✅ Implementiert.
- Einheitliche "Mit KI" / "Ohne KI" Cards auf Kurse, Webinare, VSLs, Quizze

---

# 🎯 TEIL 4 — PRIORITAETEN

```
✅ ERLEDIGT:
- 1:1 Coaching (Chat, Sessions, Admin)
- Gruppen-Coaching (Live, KI-Agent, Voice Clone, Moderation)
- Skill Builder + Agent-Tools
- Credit-System + Kalkulator
- API-Integrationen + 3-Tier Key-Resolution
- Support-Tickets
- DSGVO-Compliance (alle Provider ausser fal.ai Enterprise)
- Immersive Video UX + Spracheingabe
- Webinar KI-Wizard + RAG
- Webinar Voll-Automatisierung
- Webinar Landing Pages (3 Templates)
- Course Wizard RAG-Integration
- Auto-Transkription
- Admin Action Cards

🔴 BLOCKER (vor Launch):
1. Stripe Setup (STRIPE_SECRET_KEY + Webhook)
2. Digistore24 Setup
3. Cronjobs einrichten
4. DB-Schema finale Pruefung
5. Monitoring (UptimeRobot)
6. Finaler Deployment-Test

🟡 NAECHSTE FEATURES:
- Web Push VAPID (TODO #46)
- Admin Autoresponder UI (TODO #47)
- Phase 2 Agent Action Layer (Media-Generierung)

🟢 POST-LAUNCH:
- Behavioral AI Engine
- Gamification XP + Streaks
- Remotion Video Studio
- Retell AI Voice Agent (optional, ~€49/Monat Add-On)
```

---

# 📊 TEIL 5 — PLATTFORM-STATUS

```
Entwicklungsstand:     ~92% (Stand 06.03.2026)
Verbleibende Arbeit:   ~3 Stunden (Server-Konfiguration)
JS-Dateien:            19 + Feature-Module
PHP-Controller:        30+
DB-Tabellen:           60+
API-Endpoints:         230+
Cache-Bust Version:    v73
```
