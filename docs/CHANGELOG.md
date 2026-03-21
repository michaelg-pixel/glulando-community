# 📋 CHANGELOG — Glulando Platform

---

## 21. März 2026 (Abend) — DSGVO-Pseudonymisierung + Chat-Aktionen + Memory-Fix

> KI-Bubble v3.4: DSGVO-konformer API-Verkehr, Emoji-Reactions, Chat loeschen, Memory-Bug behoben.
> 3 PHP-Dateien neu, 3 PHP-Dateien aktualisiert, 1 JS-Datei neu, 1 DB-Tabelle, 5 neue API-Endpoints.

---

### ✅ DSGVO: PromptAnonymizerService (Pseudonymisierung)

**Dateien:** `PromptAnonymizerService.php` (NEU)

- Personenbezogene Daten werden VOR jedem KI-API-Call pseudonymisiert
- Geschuetzt: Vor-/Nachname → `[NUTZER]`, E-Mails → `[EMAIL_N]`, Telefonnummern → `[TELEFON]`, Member-Namen → `[PERSON_N]`
- Nach der KI-Antwort: `restore()` setzt echte Daten wieder ein
- Lokal gespeicherte Chat-Nachrichten bleiben unveraendert (nur API-Traffic anonymisiert)
- Regex-basierte Erkennung fuer unbekannte E-Mails und DE-Telefonnummern
- Wortgrenzen-Matching bei kurzen Namen (≤3 Zeichen) verhindert false positives
- Response enthaelt `pii_protected: N` (Anzahl ersetzter PII-Felder)

### ✅ Bug-Fix: KI lernt jetzt wirklich aus dem Chat

**Dateien:** `BubbleChatController.php` (v3.3 → v3.4)

- VORHER: `[MEMORY:]`-Tag-Extraction existierte im CoachMemoryService, aber der System-Prompt enthielt KEINE Anweisung dafuer → KI hat nie Tags gesetzt → Memory leer
- NACHHER: Prompt enthaelt explizite Anweisung: "Merke dir wichtige Fakten mit `[MEMORY:Schluessel:Wert]`"
- Gilt fuer Member-Chat UND Admin-Chat (unterschiedliche Formulierung)
- Beispiele im Prompt: `[MEMORY:Beruf:Softwareentwickler]`

### ✅ Stimmungs-Adaption im Prompt

**Dateien:** `BubbleChatController.php` (v3.3 → v3.4)

- KI passt Ton automatisch an erkannte Stimmung an
- Frustriert → ruhig + loesungsorientiert
- Motiviert → Energie mitgehen
- Unsicher → ermutigend + kleine Schritte
- Admin: Bei Stress ruhig, bei Erfolg mitfeiern

### ✅ Emoji-Reactions auf Chat-Nachrichten

**Dateien:** `BubbleChatManageController.php` (NEU), `bubble-chat-actions.js` (NEU)

- 4 Quick-Reactions: 👍 ❤️ 🔥 👏 (auf KI-Antworten)
- Tap auf Nachricht → schwebende Aktions-Bar (4s Auto-Close)
- Max 3 Emojis pro Nachricht pro User
- Alias-Support: `thumbs_up`, `heart`, `fire`, `clap` oder direkt Unicode
- Reactions als Pills unter der Nachricht sichtbar
- Toggle: erneut tippen entfernt Reaction
- Mobil-optimiert: groessere Touch-Targets (20px)
- DB: `chat_message_reactions` (message_id, user_id, webapp_id, emoji, UNIQUE)

### ✅ Chat loeschen (Einzelnachricht + Komplett)

**Dateien:** `BubbleChatManageController.php` (NEU), `bubble-chat-actions.js` (NEU)

- Einzelne Nachricht: Tap → 🗑️ Icon → fade-out Animation → geloescht (inkl. Reactions)
- Kompletter Chat: 🗑️ Button oben links in Home-Topbar
  - Stufe 1: "Gesamten Chat-Verlauf loeschen?"
  - Stufe 2: "Auch das Gedaechtnis (was die KI ueber dich weiss) loeschen?"
  - Loescht optional: chat_messages + chat_message_reactions + coach_memory

### ✅ Chat-History gibt jetzt IDs + Reactions zurueck

**Dateien:** `BubbleConfigController.php` (v2.5 → v2.6)

- `GET /bubble/history` liefert jetzt pro Nachricht: `id`, `role`, `content`, `time`, `reactions[]`
- Reactions werden per JOIN geladen und nach message_id gruppiert
- Frontend speichert `data-msg-id` am DOM fuer Loeschen/Reagieren

### ✅ Neue API-Endpoints

**Dateien:** `routes-bubble.php` (v12 → v13)

| Methode | Endpoint | Beschreibung |
|---------|----------|-------------|
| DELETE | `/bubble/chat` | Kompletten Chat loeschen (+ optional Memory) |
| DELETE | `/bubble/chat/message/{id}` | Einzelne Nachricht loeschen |
| POST | `/bubble/chat/message/{id}/react` | Emoji-Reaction setzen |
| DELETE | `/bubble/chat/message/{id}/react` | Emoji-Reaction entfernen |
| GET | `/bubble/chat/reactions` | Alle Reactions laden |

### 📦 Dateien-Uebersicht (21.03 Abend)

**PHP Neu (2):** `PromptAnonymizerService.php`, `BubbleChatManageController.php`

**PHP Aktualisiert (3):** `BubbleChatController.php` (v3.4), `BubbleConfigController.php` (v2.6), `routes-bubble.php` (v13)

**JS Neu (1):** `bubble-chat-actions.js` (v1.1)

**DB Neu (1):** `chat_message_reactions`

**scripts.json:** v437 → v438

---

## 21. März 2026 — KI-Bubble v3.2 (Autonome Coach-Bubble — 15 Phasen KOMPLETT)

> Komplette Implementierung des Autonomen KI-Bubble Plans v3.2.
> 11 Kernfähigkeiten, 15 Phasen, ~30 PHP-Dateien, ~14 JS-Dateien, 8 DB-Tabellen, 18 API-Endpoints.

---

### ✅ Phase 1: Bubble UI + Avatar + States

**Dateien:** `bubble-agent.css`, `member-agent-bubble-v2.js` (v2.2), `member-agent-bubble-voice.js`, `member-agent-bubble-mood.js`, `BubbleConfigController.php` (v2.2), `routes-bubble.php`, `admin-bubble-settings.js`, `sidebar-bubble-patch.js` (v3)

- 8 visuelle Zustände: idle, listening, thinking, planning, speaking, acting, success, proactive
- 3 UI-Modi: mode-home (130px), mode-feature (52px), mode-mini
- Coach-Avatar/Initials-Fallback, Panel mit Chat
- Admin Settings: Coach-Name, Avatar-Upload, 8 Farbpresets + Color-Picker, Live-Vorschau
- DB: `webapps.bubble_coach_name`, `webapps.bubble_voice_enabled/provider/id`

### ✅ Phase 2: RAG-Anbindung

**Dateien:** `BubbleChatController.php` (v2.7)

- Dedizierter Chat-Controller (getrennt vom allgemeinen ChatController)
- System-Prompt-Schichten: Coach-Identität → Intent → Language → Mood → Buddy → Onboarding → Learnings → Session → Member → Produkt → User → Regeln → RAG → Seite
- RagService::retrieve() + buildContextBlock() Integration

### ✅ Phase 3: EditorBridge + Co-Editor

**Dateien:** `BubbleEditorBridge.php`, `BubbleEditorController.php`, `member-agent-bubble-editor.js`

- 6 Editor-Tools: improve_post, intro_text, comment_draft, summarize_notes, formulate_question, expand_idea
- Bubble erkennt Editor-Kontext (Feed, Course-Editor, Chat-Room)
- `/editor` Command in der Bubble öffnet Toolbar
- Copy-to-Clipboard Button auf Ergebnissen
- 1 Credit pro Generierung

### ✅ Phase 4: Mood-Detection + Lernverhalten

**Dateien:** `MoodDetectorService.php`, `AgentLearningService.php`

- 6 Moods: frustration, excitement, uncertainty, boredom, churn, neutral
- DSGVO-safe: Mood wird NICHT persistent gespeichert
- Churn-Alert an Admins bei Score >= 1.2 (Push + Notification)
- Lernverhalten mit Confidence-System (0.50 → 0.95 asymptotisch)
- Learning-Types: admin_style, admin_preference, community_pattern, member_behavior, product_affinity
- DB: `agent_learnings`

### ✅ Phase 5: Voice Clone (TTS)

**Dateien:** `BubbleVoiceController.php`, `member-agent-bubble-tts.js`, `admin-bubble-voice-patch.js`

- TTS für Bubble-Antworten (On-Demand per Play-Button)
- 3 Provider: ElevenLabs (Voice Clone), OpenAI TTS, Google TTS
- Auto-Fallback wenn primärer Provider nicht verfügbar
- Markdown/HTML-Stripping vor Synthese
- Admin-Settings: Provider-Wahl, Custom Voice-ID (ElevenLabs)
- DB: `webapps.bubble_voice_enabled`, `bubble_voice_provider`, `bubble_voice_id`
- 1-2 Credits pro Vorlesen

### ✅ Phase 6: Push-Intelligence + Session-Memory

**Dateien:** `SessionContextService.php`, `SmartPushService.php`

- Session-Gedächtnis mit TTL (aufgeschobene Tasks, letzte Seite, Kontext)
- Intelligente Push-Orchestrierung: Ruhezeiten 22-08h, Max 2/Tag/User, Duplikat-Check 24h
- Streak-Warnungen (17-18h), Inaktivitäts-Nudges (3/7/14 Tage), Deferred-Task-Reminders
- Cron: minutely (Queue), hourly (Retention), daily (Cleanup)
- DB: `agent_context`, `agent_push_queue`

### ✅ Phase 7: Intent-Router

**Dateien:** `BubbleIntentRouter.php`, `BubbleEnhancements.php` (v1.2)

- 8 Intent-Typen: navigate, quiz, summarize, help, create, recommend, streak, credits
- Keyword-basierte Erkennung mit Pattern-Matching
- Navigation: automatische Route-Extraktion (Kurse, Feed, Dashboard, Credits etc.)
- Prompt-Hints statt hartem Routing (KI entscheidet final)

### ✅ Phase 8: Widget-System

**Dateien:** `member-agent-bubble-widgets.js`

- 3x2 Grid um die Bubble im Home-Modus
- 6 Default-Widgets: Kurse, Community, Quiz, Tipp, Credits, Coach-Chat
- 3 Aktionstypen: route (Navigation), message (Bubble-Nachricht), open_chat
- Mobil-responsive (240px Grid auf Mobile)

### ✅ Phase 9: Produkt-Empfehlungen + Revenue Dashboard

**Dateien:** `ProductRecommendationService.php`, `BubbleRevenueController.php`, `admin-bubble-revenue.js`

- Relevanz-Scoring: Keywords, Kontext, Mood, Credit-Balance, Duplikat-Filter (7 Tage)
- Rate-Limiting: max 1 Empfehlung/Tag/Member, Min-Relevanz 0.5
- Revenue-Event-Tracking: shown, clicked, sold, affiliate, reactivated, question_answered, content_generated, streak_saved
- Admin Revenue Dashboard: ROI (Credits vs. Revenue), Sales, CTR, KPI-Grid, Period-Filter
- DB: `agent_revenue_events`

### ✅ Phase 10: Micro-Content-Engine

**Dateien:** `MicroContentService.php`, `MicroContentCron.php`, `MicroContentController.php`, `member-agent-bubble-micro.js`

- Daily Nuggets (08-09h): Kurzer Tipp aus RAG im Coach-Stil
- Quiz des Tages (12-13h): MC-Frage aus Kurs-Content, interaktiv in der Bubble
- Wochen-Report (Sonntag 18-19h): Fortschritts-Zusammenfassung mit Stats
- Quiz-Gamification: +5 Punkte bei richtiger Antwort
- 1 Credit pro generiertem Stück
- DB: `micro_content_log`

### ✅ Phase 11: 7-Tage Onboarding-Sequenz

**Dateien:** `OnboardingSequenceService.php`, `OnboardingAutoStart.php`, `OnboardingPromptHelper.php`, `BubbleOnboardingController.php`

| Tag | Was | Credits |
|-----|-----|---------|
| 1 | Begrüßung + "Was ist dein Ziel?" | 1 |
| 2 | Personalisierte Lektion-Empfehlung | 1 |
| 3 | KI-generierter Community-Vorstellungstext | 1 |
| 4 | Quiz aus Kurs-Content | 1 |
| 5 | Streak-Feier (kein KI-Call) | 0 |
| 6 | Buddy-Match Vorschlag | 0 |
| 7 | KI-Wochen-Report + Produkt-Empfehlung | 1 |

- Auto-Start bei erstem Bubble-Load (< 24h nach Registrierung)
- Onboarding-Kontext im System-Prompt (welcher Tag, welcher Fokus)
- Admin-Stats: Completion-Rate, Drop-offs pro Tag
- DB: `agent_onboarding`

### ✅ Phase 12: Feed-Reactions + Buddy-Match

**Dateien:** `FeedReactionService.php`, `BuddyMatchService.php`, `BuddyController.php`, `BubbleEnhancements.php`, `member-agent-bubble-buddy.js`

**Feed-Reactions:**
- Coach-Persona kommentiert im Feed (max 5/Tag, 1 Credit/Reaktion)
- Priorisierung: neue Members > Meilensteine > Fragen > Normal
- Nie auf Admin-Posts, nie 2x gleicher Post, nie Produktwerbung
- Cron: 10:00 + 16:00

**Buddy-Match:**
- Keyword-Matching aus Chat-History, Score aus: gleiches Kurs-Kapitel, gleiches Ziel, Keyword-Overlap
- Min-Score 0.5, 7-Tage Cooldown, auto-expire nach 14 Tagen
- Inline Buddy-Cards in der Bubble: Verbinden/Ablehnen
- Bei Accept → DM-Chat wird automatisch erstellt

- DB: `agent_feed_reactions`, `buddy_matches`

### ✅ Phase 13: Autopilot-Modus

**Dateien:** `AutopilotService.php`, `AutopilotController.php`, `admin-autopilot.js`, `autopilot-runner.php`

- Admin-Seite `/admin/autopilot`: Master-Toggle, 4 Toggle-Gruppen, Budget-Balken, Live-Aktionen
- Budget-Limits: max Credits/Tag (default 25) + max Credits/Woche (default 120)
- Feed-Posts aus RAG (3x/Tag: 9h, 13h, 17h)
- Daily Report an Admin (21h per Push)
- Budget-Warnung bei >80% Tagesbudget
- Grenzen: NIE Preise ändern, Kurse löschen, Broadcasts, Members sperren, Geld-Transaktionen

- DB: `autopilot_config`, `autopilot_log`

### ✅ Phase 14: Revenue Dashboard (SuperAdmin)

**Dateien:** `SuperAdminBubbleController.php`

- Plattform-weite Bubble-Analytics: Gesamt-Revenue, Top WebApps, Credit-Breakdown
- Margin-Berechnung: Credit-Revenue (€0.09/Credit) vs. API-Kosten (€0.03/Credit)
- Autopilot-Stats, Onboarding Completion Rate, Buddy-Match Accept Rate

### ✅ Phase 15: Multi-Language

**Dateien:** `MultiLanguageService.php`

- Auto-Detect per Nachricht: DE, EN, ES, FR, TR, PT (Keyword-basiert, min 15% Match)
- Prompt-Hint wenn Member nicht in Primärsprache schreibt
- RAG-Content wird on-the-fly übersetzt, Coach-Stil bleibt erhalten
- Topic-Extraktion jetzt auch mit englischen Keywords

---

## 20. März 2026 — Funnel Builder 3.0 (Vollständige Umsetzung)

### ✅ Phase 1: Datenbank + Backend-Grundstruktur

**DB-Tabellen angelegt:** `funnels`, `funnel_steps`, `funnel_connections`, `funnel_email_sequences`, `push_funnel_triggers`, `funnel_analysis_results`, `funnel_phone_logs`

**ALTER auf bestehende Tabellen:** `landing_pages` (+`funnel_id`, `funnel_step_id`), `webinars` (+`funnel_id`), `vsls` (+`funnel_id`), `courses` (+`funnel_id`)

**Neue Controller:** `FunnelController.php`, `FunnelStepController.php` (v1.7), `FunnelSplitTestController.php`, `FunnelPageTemplates.php` (v1.1), `BookingCheckoutController.php`

---

### ✅ Phase 2–9: Canvas, KI-Wizard, Templates, Split-Test, Traffic-Billing

(Details siehe Changelog-Eintrag vom 20.03.2026)

---

## 19. März 2026

### Behavioral AI Engine + Push Notifications + Pricing-Modell + AI-First Shell

---

## 18. März 2026

### GitHub Actions, Push Notifications, SuperAdmin Credit Costs, Compliance

---

## 17. März 2026

### Community Spaces + KI-Auto-Reply, Sidebar-Labels

---

## 16. März 2026

### Admin Branding, Members v2.1, Chat Rooms, KI-Agent Bubble

---

## 13. März 2026

### Course Wizard v3.1, Digistore24 B2C Webhook
