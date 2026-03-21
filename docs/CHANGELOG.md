# 📋 CHANGELOG — Glulando Platform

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

### 📦 Alle neuen Dateien (21.03.2026)

**PHP Services (12):** `ProductRecommendationService.php`, `MicroContentService.php`, `OnboardingSequenceService.php`, `OnboardingAutoStart.php`, `OnboardingPromptHelper.php`, `FeedReactionService.php`, `BuddyMatchService.php`, `BubbleEnhancements.php`, `BubbleEditorBridge.php`, `AutopilotService.php`, `BubbleIntentRouter.php`, `MultiLanguageService.php`

**PHP Controllers (8):** `BubbleChatController.php` (v2.7), `BubbleConfigController.php` (v2.2), `BubbleRevenueController.php`, `BubbleOnboardingController.php`, `BubbleVoiceController.php`, `BubbleEditorController.php`, `BuddyController.php`, `AutopilotController.php`, `MicroContentController.php`, `SuperAdminBubbleController.php`

**PHP Cron (5):** `MicroContentCron.php`, `micro-content-runner.php`, `run-micro-content.php`, `onboarding-runner.php`, `feed-reactions-runner.php`, `autopilot-runner.php`

**JS Member (7):** `member-agent-bubble-v2.js`, `member-agent-bubble-voice.js`, `member-agent-bubble-mood.js`, `member-agent-bubble-widgets.js`, `member-agent-bubble-micro.js`, `member-agent-bubble-buddy.js`, `member-agent-bubble-editor.js`, `member-agent-bubble-tts.js`

**JS Admin (5):** `admin-bubble-settings.js`, `admin-bubble-revenue.js`, `admin-bubble-voice-patch.js`, `admin-autopilot.js`, `sidebar-bubble-patch.js` (v3)

**CSS (1):** `bubble-agent.css`

**DB-Tabellen (8):** `agent_learnings`, `agent_context`, `agent_push_queue`, `agent_revenue_events`, `micro_content_log`, `agent_onboarding`, `agent_feed_reactions`, `buddy_matches`, `autopilot_config`, `autopilot_log`

**Routes:** `routes-bubble.php` v9 (18 Endpoints), `cron-hourly.php` v1.4

**scripts.json:** v386 → v392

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
