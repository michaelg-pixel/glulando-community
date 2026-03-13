# 🔧 GLULANDO — TODO-Liste
## Stand: 13. März 2026 (aktualisiert nach Webinar-Pipeline Session)

> Ergebnis aus vollständigem Code-Review + Session-Protokolle 11.–13. März 2026

---

## ✅ ALLE FRONTEND-SEITEN IMPLEMENTIERT (58 Seiten)

### SuperAdmin (13), Admin (26), Member (17), Public (2)
→ Details siehe Git-Blame oder Session-Transcript vom 11. März

---

## ✅ ALLE BACKEND-CONTROLLER VORHANDEN (50+ Controller)

Inkl. WebinarWizardController v3.2, WebinarChatController, WebinarFunnelController,
WebinarLandingController v3.0, WebinarEnhanceController, WebinarEmailService,
WebinarIndexService, WebinarVideoPipeline, TtsService v3.1, BunnyService v1.1,
VideoRenderService v1.0, AutoresponderService (7 Provider)

---

## ✅ WEBINAR-SYSTEM — KOMPLETT (13. März 2026)

### Wizard v3.2 (WebinarWizardController.php)
- [x] KI-Chat-basierter Wizard: Topic → Audience → Offer → Outline → Conversion → Video-Frage → Confirm → Create
- [x] Universeller KI-Freitext-Interpreter in JEDER Phase (`aiInterpret()`)
- [x] User kann per Freitext: Elemente deaktivieren, Werte ändern, Phasen wechseln, Fragen stellen
- [x] `no_fake_chat`, `no_scarcity` Flags werden bei Regeneration respektiert
- [x] Video-Frage: Admin wählt "Video + Untertitel" / "Video ohne Untertitel" / "Eigenes Video später"
- [x] TTS-Provider-Check: Zeigt welcher Provider verfügbar ist (OpenAI/Google/ElevenLabs)
- [x] Status nach Wizard: `draft` (ohne Video) oder `rendering` (mit Video-Pipeline)

### E-Mail-Serie (WebinarEmailService.php v1.1)
- [x] `onRegister()` — DOI-Mail mit Bestätigungslink
- [x] `onConfirm()` — Bestätigungsmail mit Webinar-Link
- [x] `sendReminders()` — 24h + 1h vor Start
- [x] `sendReplayEmails()` — Replay nach 2h
- [x] `sendNoShowFollowUp()` — No-Show nach 24h
- [x] DB: `webinar_email_log` (Deduplizierung)
- [x] Cron: `cli/webinar-cron.php` (alle 5 Min)

### 4-Seiten-Funnel (WebinarFunnelController.php v1.0)
- [x] `/w/{slug}` — Anmeldeseite (DOI)
- [x] `/w/{slug}/live` — Webinar-Raum (Evergreen, Fake-Chat + KI-Chat)
- [x] `/w/{slug}/replay` — Aufzeichnung
- [x] `/w/{slug}/danke` — Danke + CTA
- [x] Routen in `routes-public.php` registriert

### KI-Chat im Webinar-Raum (WebinarChatController.php v1.0)
- [x] Öffentlicher Endpoint: `POST /api/v1/webinar-chat/{id}`
- [x] System-Prompt: Webinar-Titel, Beschreibung, Offer, RAG-Transkript
- [x] Rate-Limiting: 30 Nachrichten/IP/Stunde via `webinar_chat_log`
- [x] Konversations-History (letzte 8 Nachrichten)
- [x] GPT-4o-mini mit Admin-API-Key oder Plattform-Fallback

### CTA-Ablauf-Countdown
- [x] DB: `cta_expires_after` (Sekunden), `cta_urgency_text`
- [x] Frontend: Countdown im Webinar-Raum, Button deaktiviert nach Ablauf

### Skript → Qdrant Pipeline (WebinarIndexService.php v1.0)
- [x] `generateAndIndex()` — Outline → KI-Skript → Chunking → Qdrant
- [x] `indexExistingText()` — Manuelles Transkript indexieren
- [x] `transcribeAndIndex()` — Video → ffmpeg → Whisper → Qdrant
- [x] DB: `webinar_scripts` (script_outline, script_text, pipeline_log)

### Video-Pipeline (WebinarVideoPipeline.php v1.0) — NEU 13. März
- [x] Vollautomatisch: Skript → Abschnitte → TTS → Slide-Bilder → FFmpeg-Segmente → Concat → SRT → Bunny Upload
- [x] TTS-Stack: OpenAI → Google → ElevenLabs (Fallback-Kette)
- [x] Untertitel: SRT auto-generiert aus Skript-Text (Satz-Splitting, 2.5 Wörter/Sek)
- [x] Untertitel einbrennen (hardcoded) + Soft-Captions via Bunny.net
- [x] Background-Execution: `cli/webinar-video.php` via exec() mit Lock-File
- [x] Nach Erfolg: `video_url` + `status=upcoming` + `duration_minutes` automatisch gesetzt
- [x] Pipeline-Log in `webinar_scripts.pipeline_log`
- [x] API: `POST /api/v1/admin/webinars/{id}/generate-video` (nachträglich)
- [x] API: `GET /api/v1/admin/webinars/{id}/video-status`

### TTS-Stack (TtsService.php v3.1)
- [x] Cartesia entfernt (nicht mehr verfügbar)
- [x] Provider: OpenAI TTS → Google TTS → ElevenLabs
- [x] `createBestAvailable()`, `availableProviders()`, `getProviderName()`
- [x] Chunking bei langen Texten, FFmpeg-Concat

### Webinar-Raum View (webinar-funnel.php v3.0)
- [x] Evergreen-Only: Badge "Wird gestreamt", Replay: "📼 Aufzeichnung"
- [x] Zwei Chat-Tabs: 💬 Community (Fake) + 🤖 Fragen (KI via API)
- [x] Fake-Viewer-Count mit dynamischem Wachstum
- [x] CTA erscheint bei `cta_timestamp`, Countdown bei `cta_expires_after`

### Autoresponder-Integration
- [x] 7 Provider: Klick-Tipp, ActiveCampaign, GetResponse, Mailchimp, Brevo, Mailjet, Custom
- [x] Konfiguration in Admin-Einstellungen (NICHT im Wizard)
- [x] Automatisch bei Webinar-Registrierung via `AutoresponderService::subscribe()`
- [x] Test-Connection Endpoint vorhanden

### DB-Tabellen (Webinar-Bereich)
```
webinars                  — Haupttabelle (alle Felder inkl. Video-Pipeline)
webinar_registrations     — DOI, confirmed, attended, selected_date
webinar_fake_chats        — name, message, show_at_second
webinar_email_log         — trigger_type, sent_at (Deduplizierung)
webinar_chat_log          — ip, question, answer, rate-limiting
webinar_scripts           — script_outline, script_text, pipeline_log
```

---

## ✅ RAG-INTEGRATION — ÜBERALL AKTIV

- Webinar-Wizard: Themen, Zielgruppen, Outline, Conversion, Freitext
- KI-Chat im Webinar-Raum: Transkript als Kontext
- Kurs-Wizard, VSL-Wizard, Landing-Page-Wizard: gleiche Architektur

---

## ✅ AUTH & DB-SCHEMA KORREKT

- Dual-Auth (Cookie + Body Fallback), Auto-Refresh 14 Min
- Multi-Tenant via `$GLOBALS['webapp_id']` (TenantMiddleware)
- Wildcard SSL + DNS via Cloudflare + acme.sh

---

## 🔴 OFFEN — Server-Konfiguration (vor Launch)

### S1. Stripe Setup (~30 Min)
- [ ] `STRIPE_SECRET_KEY` + `STRIPE_PUBLISHABLE_KEY` + `STRIPE_WEBHOOK_SECRET` in `.env`
- [ ] Webhook: `https://glulando.de/api/webhooks/stripe`
- [ ] Events: `checkout.session.completed`, `customer.subscription.*`, `invoice.payment_failed`

### S2. Digistore24 IPN (~15 Min)
- [ ] IPN-URL: `https://glulando.de/api/webhooks/digistore24`
- [ ] Test-IPN senden

### S3. Cronjobs einrichten (~15 Min)
- [ ] `*/5 * * * * /usr/bin/php /home/glulando/htdocs/glulando.de/cli/webinar-cron.php`
- [ ] Tägliche Nurture-E-Mails, Credit-Warnungen, Booking-Reminder
- [ ] MySQL-Backups (`mysqldump`)

### S4. Monitoring (~15 Min)
- [ ] UptimeRobot: `https://glulando.de/api/health` + `https://bridge.glulando.de/health`
- [ ] `APP_DEBUG=false` in Produktion

### S5. Finaler Deployment-Test (~2 Std)
- [ ] Auth-Flows, Admin-Signup, Wildcard-SSL, Credit-Kauf, E-Mail-Versand, Mobile

---

## 🟡 OFFEN — Webinar Credit-Abzug

> Konzept fertig, Implementation ausstehend

| Dauer | Folien | TTS | Bilder | Skript | Publish | Gesamt |
|-------|--------|-----|--------|--------|---------|--------|
| 30 Min | ~20 | ~30 Cr | ~20 Cr | 5 Cr | 7 Cr | **~62 Credits** |
| 45 Min | ~30 | ~45 Cr | ~30 Cr | 5 Cr | 7 Cr | **~87 Credits** |
| 60 Min | ~40 | ~60 Cr | ~40 Cr | 5 Cr | 7 Cr | **~112 Credits** |
| 90 Min | ~60 | ~90 Cr | ~60 Cr | 5 Cr | 7 Cr | **~162 Credits** |

- [ ] Credit-Abzug in `WebinarWizardController::create()` für Skript-Generierung
- [ ] Credit-Abzug in `WebinarVideoPipeline::run()` für TTS + Rendering
- [ ] Credit-Vorschau im Wizard ("Dieses Webinar kostet ca. X Credits")

---

## 🟡 OFFEN — Webinar Folien-Editor (Q2 2026, ~10h)

- [ ] DB: `webinar_slides` (slide_type, title, body_text, image_url, audio_url, duration_seconds)
- [ ] Folien-Galerie im Admin-Editor (Grid + Drag & Drop)
- [ ] Eigene Folien einfügen (Bild, Video, Textfolie)
- [ ] Einzelne Folie neu generieren (TTS + Bild, spart Credits vs. Komplett-Render)
- [ ] 7 neue API-Endpunkte (CRUD + Reorder + Regen + Render)
- [ ] 90-Min-Support (Prompt-Anpassung, ~60 Folien)

---

## 🟡 OFFEN — Video-Aktivierungs-Flow im Admin

- [ ] Admin-UI: Button "Video generieren" im Webinar-Editor (ruft `POST /generate-video`)
- [ ] Status-Polling: Fortschrittsanzeige während Rendering
- [ ] Wenn Video fertig: Status automatisch `upcoming`, Admin wird benachrichtigt

---

## 🟡 OFFEN — Whisper-Limit für große Videos

- [ ] Videos >25MB müssen vor Whisper aufgeteilt werden (ffmpeg -ss / -t)
- [ ] Betrifft `WebinarIndexService::transcribeAndIndex()`

---

## 🟢 NACH LAUNCH (Q2-Q3 2026)

| Feature | Quelle |
|---------|--------|
| Webinar Folien-Editor | TODO oben |
| Webinar Credit-Integration | TODO oben |
| Admin Onboarding Tour | ADMIN_QUICKSTART.md |
| Push Notifications | Backlog |
| Remotion Video Studio | REMOTION.md |
| AutoPilot Mode | AUTO_PILOT_MODE.md |
| Buddy System | BUDDY_SYSTEM.md |
| Success Pattern Recognition | SUCCESS_PATTERN_RECOGNITION.md |
| Custom Skill Builder | CUSTOM_SKILL_BUILDER.md |
| English Market Expansion | Backlog |
| Asset Delivery Center (DB preserved) | Backlog |

---

## 📊 ZUSAMMENFASSUNG

| Kategorie | Status |
|-----------|--------|
| Frontend-Seiten (58) | ✅ Fertig |
| Backend-Controller (50+) | ✅ Fertig |
| Auth, DB, Multi-Tenant, SSL | ✅ Fertig |
| Webinar-System komplett | ✅ Fertig (Wizard, E-Mail, Funnel, KI-Chat, Video-Pipeline, TTS, Untertitel, Bunny) |
| RAG/Qdrant überall aktiv | ✅ Fertig |
| Autoresponder (7 Provider) | ✅ Fertig (Admin-Einstellungen) |
| Server-Config (Stripe, Cron, Monitoring) | 🔴 ~3 Std offen |
| Credit-Abzug Webinar | 🟡 Konzept fertig |
| Folien-Editor | 🟡 Q2 2026 |
| Video-Aktivierungs-UI im Admin | 🟡 ~2 Std |

**Plattform-Completion: ~96%**
**Verbleibende Arbeit bis Launch: ~5 Stunden (Server-Config + Credit-Abzug)**
