# CHANGELOG — Glulando Platform

---

## 23. Maerz 2026 — Vision Dual-Provider + BubbleConfigController Restore + RAG-Speicherung

> Bild-Upload im KI-Chat komplett repariert und erweitert: Dual-Provider (Gemini + OpenAI Fallback),
> automatische RAG-Speicherung mit Schutzmechanismen, Client-Side Resize.
> BubbleConfigController war zerstoert — komplett wiederhergestellt.
> 3 PHP-Dateien neu, 2 PHP-Dateien wiederhergestellt/aktualisiert, 1 JS-Datei gefixt, scripts.json v558 → v560.

---

### Vision Dual-Provider (Gemini + OpenAI Fallback)

**Dateien:** `VisionAnalysisService.php` (NEU), `BubbleVisionController.php` (NEU)

- Neuer Service: versucht erst Gemini, bei Fehler/Quota automatisch OpenAI GPT-4o-mini
- Keys werden ueber `webapp_api_integrations` + `EncryptionService` geladen
- Fallback auf `.env` wenn DB-Keys fehlen
- Detailliertes Error-Logging welcher Provider warum fehlschlug
- Eigener schlanker Controller statt riesigem BubbleChatController

### Vision → RAG: Bild-Analysen dauerhaft in Wissensdatenbank

**Dateien:** `BubbleVisionController.php` (v1.0 → v1.2)

- Jede Bild-Analyse wird automatisch in Qdrant/RAG indexiert
- KI kann bei zukuenftigen Chats auf alle bisherigen Analysen zugreifen
- **3 Schutzmechanismen gegen Datenmuell:**
  - Nur Admin-Analysen (Member-Uploads = persoenlich, kein Wissen)
  - Qualitaetsfilter: min 200 Zeichen, keine Fehler/Entschuldigungen
  - Max 50 Vision-Eintraege pro Webapp (aelteste werden rotiert)
- RAG-Limit: 100 Quellen gesamt pro Webapp (manuell + Vision zusammen)

### BubbleConfigController RESTORED

**Dateien:** `BubbleConfigController.php` (ZERSTOERT → v2.8 wiederhergestellt)

- **Root Cause:** Datei war nur 542 Bytes — nur ein Code-Fragment ohne <?php, ohne class
- Komplett aus Chat-History rekonstruiert (getConfig, getHistory, getSettings, updateSettings, uploadAvatar, removeAvatar, trackProductClick, getKeywords, learnKeyword)
- Alle `/bubble/config`, `/bubble/history`, `/bubble/keywords` Endpoints wieder funktional

### Frontend Vision Fix (member-agent-vision.js)

**Dateien:** `member-agent-vision.js` (v1.0 → v1.2)

- **Bug 1:** Falsche URL `/api/v1/agent/chat/image` → richtig: `/api/v1/bubble/message-with-image`
- **Bug 2:** FormData gesendet, Backend erwartet JSON mit `image_base64` + `media_type`
- **Bug 3:** Response-Feld `data.response` → richtig: `data.data.message`
- v1.2: Client-Side Resize (max 1200px, JPEG 0.75 Qualitaet) gegen 502 Payload-Limit
- Bessere Fehlerbehandlung — zeigt Server-Fehlermeldung statt "verschwindet einfach"

### Bubble Routes v18

**Dateien:** `routes-bubble.php` (v17 → v18)

- Vision-Route von `BubbleChatController::messageWithImage` auf neuen `BubbleVisionController::messageWithImage` umgeleitet
- Import fuer `BubbleVisionController` hinzugefuegt

### Gemini Quota Problem identifiziert

- Gemini Free Tier komplett aufgebraucht (Quota exceeded)
- Durch Dual-Provider geloest: OpenAI uebernimmt automatisch
- Bild-Analyse laeuft jetzt zuverlaessig ueber GPT-4o-mini

### Dateien-Uebersicht (23.03.2026)

**PHP Neu (2):** `VisionAnalysisService.php`, `BubbleVisionController.php`

**PHP Wiederhergestellt (1):** `BubbleConfigController.php` (v2.8 — war zerstoert)

**PHP Aktualisiert (1):** `routes-bubble.php` (v18)

**JS Aktualisiert (1):** `member-agent-vision.js` (v1.2 — URL + Format + Resize Fix)

**scripts.json:** v558 → v560

---

## 22. Maerz 2026 — KI-Bubble UX Overhaul + Streaming + Security

> Bubble Fullscreen UX komplett ueberarbeitet: Streaming-Antworten, Security-Layer,
> WOW-Effekte, neue Widgets, Chat-Enhance, ##ACTIONS## Parser Fix, History-Reihenfolge-Fix.
> 8 JS-Dateien neu, 5 JS-Dateien aktualisiert, 1 PHP-Datei aktualisiert.
> scripts.json v438 → v463.

---

### Bubble Streaming v1.0–v1.2

**Dateien:** `bubble-streaming.js` (NEU)

- SSE Wort-fuer-Wort Antworten (Server-Sent Events)
- Fallback auf normalen POST wenn SSE fehlschlaegt
- v1.1: `##ACTIONS##` werden nach Stream-Ende als Chips gerendert
- v1.2: `##ACTIONS##` wird VOR `renderMarkdown()` extrahiert (## = Markdown H2 Bug gefixt)
- Typing-Indicator waehrend des Streams
- Smooth Scroll waehrend Wort-fuer-Wort Ausgabe

### Bubble Security Layer v1.0

**Dateien:** `bubble-security.js` (NEU)

- XSS-Schutz: Eingaben werden sanitized bevor sie an API gehen
- Rate-Limiting: Max Nachrichten pro Zeitfenster (Client-seitig)
- Delete-Confirm: Bestaetigung vor Chat-Loeschung
- Char-Counter: Zeichenzaehler im Input-Feld mit visueller Warnung

### Bubble WOW Effects v1.0

**Dateien:** `bubble-wow-effects.js` (NEU)

- Mood-Glow: Bubble-Circle leuchtet je nach KI-Stimmung in passender Farbe
- Konfetti-Animation bei Erfolgs-Events (Quiz bestanden, Streak-Meilenstein)
- Sound-Feedback: dezente Audio-Signale bei Aktionen (Toggle in Topbar)

### Admin Home Widgets v3.0

**Dateien:** `admin-home-widgets.js` (AKTUALISIERT)

- ENTFERNT: "Kurse" + "KI-Chats" Widgets (wenig aussagekraeftig)
- NEU: Umsatz-Widget (Credit-Revenue heute/Woche)
- NEU: Online-Widget (aktive Members jetzt)
- NEU: Funnels-Widget (aktive Funnels + Conversion)
- NEU: Leads-Widget (neue Registrierungen)
- Click-Routes fuer alle neuen Widgets

### Bubble UI Polish v1.0–v1.1

**Dateien:** `bubble-ui-polish.js` (NEU)

- Auto-Expand Textarea: Input waechst mit (bis 120px), Shift+Enter fuer Zeilenumbruch
- Scroll-to-Bottom Indicator: Pfeil-Button bei langen Chats
- Close-Button Dark-Mode Fix: Sichtbarkeit verbessert
- v1.1: Widgets bleiben IMMER sichtbar (Auto-Collapse entfernt)
- v1.1: Theme-Toggle nach links neben Sound-Button verschoben
- Dark-Mode-Zwang entfernt: User-Praeferenz wird respektiert

### Bubble Chat Enhance v1.0

**Dateien:** `bubble-chat-enhance.js` (NEU)

- KI-Avatar + Coach-Name bei jeder KI-Antwort (Inline-Header)
- Zeitmarkierungen im Chat ("Heute", "Gestern", "15. Maerz")
- Sanfte Einblend-Animation fuer neue Nachrichten (fade-in + translateY)
- MutationObserver: nachtraeglich geladene Messages werden enhanced

### Widget Drag-and-Drop Reorder

**Dateien:** `bw-reorder.js` (NEU)

- Desktop: Widget greifen → auf anderes ziehen → Positionen tauschen
- Mobile: 0.5s Long-Press → Ghost-Element → ueber Ziel ziehen → Drop
- Reihenfolge in localStorage persistiert
- Vibrations-Feedback auf Mobile

### Mobile Widget Scroll Fix

**Dateien:** `bw-mobile-scroll-fix.js` (NEU)

- `draggable="true"` auf Touch-Geraeten deaktiviert (verhinderte Scroll)
- `touch-action: pan-x` auf Widget-Grid gesetzt
- Normales Tippen/Wischen weiterhin funktional

### ##ACTIONS## Parser Fix (History + Streaming)

**Dateien:** `core-send-pipeline.js` (v1.0 → v1.1), `bubble-chat-persist.js` (v4.2 → v4.3)

- **Root Cause:** `parseAndRenderActions()` war lokal in IIFE — History-Messages durchliefen Parser nie
- **Fix 1:** Funktion als `window.parseAndRenderActions` global exponiert
- **Fix 2:** `bubble-chat-persist.js` nutzt jetzt globale Funktion beim History-Laden
- **Fix 3:** `bubble-streaming.js` v1.2 extrahiert `##ACTIONS##` VOR `renderMarkdown()` (## wurde als H2 interpretiert)

### Chat-History Reihenfolge Fix

**Dateien:** `BubbleConfigController.php` (v2.6 → v2.7)

- **Root Cause:** `ORDER BY created_at DESC` — bei gleicher Sekunde war Reihenfolge undefiniert
- **Fix:** `ORDER BY id DESC` — Auto-Increment-ID garantiert korrekte chronologische Reihenfolge

### Chat-Loeschen Dark-Mode Fix

**Dateien:** `bubble-chat-actions.js` (v1.1 → v1.2)

- Roter Button jetzt sichtbar auf dunklem Hintergrund
- Kraeftigerer Background, helleres Rot, deutlicher Rahmen
- Boot-Stubs fuer `initAdminTutorialBanner()` (Race Condition Fix)

### Chat-Persist + Navigation Fix

**Dateien:** `bubble-chat-persist.js` (v4.0 → v4.3), `bubble-nav-fix.js` (NEU), `boot-stubs.js` (NEU)

- Chat-History ueberlebt Navigation und Browser-Neustarts
- MutationObserver statt Timeout-basierte Wiederherstellung
- Keyword-Learn API-Calls werden silent (kein Toast-Spam)
- Konversationelle Fragen werden direkt an KI geroutet statt als Navigation interpretiert

### Nacht-Aufgaben + Proaktive Hints

**Dateien:** `agent-bubble-briefing.js` (NEU), `agent-bubble-night-hints.js` (v1.1, NEU), `AgentTaskService.php` (NEU), `AgentTaskController.php` (NEU), `NightTaskDetector.php` (NEU), `night-task-cron.php` (NEU)

- "Ueber Nacht"-Aufgaben werden erkannt und in Queue gestellt
- Cron verarbeitet Tasks nachts (0-6 Uhr)
- Morgen-Briefing: Ergebnisse als zusammengefasste Bubble-Nachricht
- Proaktive Abend-Hints (18-23h): Quick-Action Chips + Random Opening
- DB: `agent_tasks` Tabelle

### Dateien-Uebersicht (22.03.2026)

**JS Neu (8):** `bubble-streaming.js`, `bubble-security.js`, `bubble-wow-effects.js`, `bubble-ui-polish.js`, `bubble-chat-enhance.js`, `bw-reorder.js`, `bw-mobile-scroll-fix.js`, `bubble-nav-fix.js`

**JS Aktualisiert (5):** `core-send-pipeline.js` (v1.1), `bubble-chat-persist.js` (v4.3), `bubble-chat-actions.js` (v1.2), `admin-home-widgets.js` (v3.0), `scripts.json` (v463)

**PHP Aktualisiert (1):** `BubbleConfigController.php` (v2.7 — ORDER BY Fix)

**scripts.json:** v438 → v463

---

## 21. Maerz 2026 (Abend) — DSGVO-Pseudonymisierung + Chat-Aktionen + Memory-Fix

> KI-Bubble v3.4: DSGVO-konformer API-Verkehr, Emoji-Reactions, Chat loeschen, Memory-Bug behoben.
> 3 PHP-Dateien neu, 3 PHP-Dateien aktualisiert, 1 JS-Datei neu, 1 DB-Tabelle, 5 neue API-Endpoints.

---

### DSGVO: PromptAnonymizerService (Pseudonymisierung)

**Dateien:** `PromptAnonymizerService.php` (NEU)

- Personenbezogene Daten werden VOR jedem KI-API-Call pseudonymisiert
- Geschuetzt: Vor-/Nachname → `[NUTZER]`, E-Mails → `[EMAIL_N]`, Telefonnummern → `[TELEFON]`, Member-Namen → `[PERSON_N]`
- Nach der KI-Antwort: `restore()` setzt echte Daten wieder ein
- Wortgrenzen-Matching bei kurzen Namen verhindert false positives
- Response enthaelt `pii_protected: N` (Anzahl ersetzter PII-Felder)

### Bug-Fix: KI lernt jetzt wirklich aus dem Chat

**Dateien:** `BubbleChatController.php` (v3.3 → v3.4)

- VORHER: `[MEMORY:]`-Tag-Extraction existierte, aber System-Prompt enthielt KEINE Anweisung
- NACHHER: Prompt enthaelt explizite Anweisung + Beispiel fuer Member UND Admin
- Stimmungs-Adaption: KI passt Ton automatisch an erkannte Stimmung an

### Emoji-Reactions + Chat-Loeschen

**Dateien:** `BubbleChatManageController.php` (NEU), `bubble-chat-actions.js` (NEU)

- 4 Quick-Reactions: Thumbs Up, Heart, Fire, Clap (auf KI-Antworten)
- Einzelne Nachricht loeschen (fade-out Animation)
- Kompletter Chat leeren (2-stufig: Chat + optional Memory)
- DB: `chat_message_reactions`
- 5 neue API-Endpoints (routes-bubble.php v13)

---

## 21. Maerz 2026 — KI-Bubble v3.2 (Autonome Coach-Bubble — 15 Phasen KOMPLETT)

> Komplette Implementierung des Autonomen KI-Bubble Plans v3.2.
> 11 Kernfaehigkeiten, 15 Phasen, ~30 PHP-Dateien, ~14 JS-Dateien, 8 DB-Tabellen, 18 API-Endpoints.

---

### Phase 1–15 Zusammenfassung

- Phase 1: Bubble UI + Avatar + 8 States
- Phase 2: RAG-Anbindung + System-Prompt-Schichten
- Phase 3: EditorBridge + Co-Editor (6 Tools)
- Phase 4: Mood-Detection + Lernverhalten
- Phase 5: Voice Clone (ElevenLabs/OpenAI/Google TTS)
- Phase 6: Push-Intelligence + Session-Memory
- Phase 7: Intent-Router (8 Intent-Typen)
- Phase 8: Widget-System (3x2 Grid)
- Phase 9: Produkt-Empfehlungen + Revenue Dashboard
- Phase 10: Micro-Content-Engine (Daily Nuggets, Quiz, Wochen-Report)
- Phase 11: 7-Tage Onboarding-Sequenz
- Phase 12: Feed-Reactions + Buddy-Match
- Phase 13: Autopilot-Modus
- Phase 14: Revenue Dashboard (SuperAdmin)
- Phase 15: Multi-Language (DE, EN, ES, FR, TR, PT)

---

## 20. Maerz 2026 — Funnel Builder 3.0 (Vollstaendige Umsetzung)

- 19 Node-Typen, Canvas, KI-Wizard, 9 Templates, Split-Test, Traffic-Billing
- 7 DB-Tabellen, ~15 JS-Dateien, ~5 PHP-Controller

---

## 19. Maerz 2026

- Behavioral AI Engine + Push Notifications + Pricing-Modell + AI-First Shell

## 18. Maerz 2026

- GitHub Actions, Push Notifications, SuperAdmin Credit Costs, Compliance

## 17. Maerz 2026

- Community Spaces + KI-Auto-Reply, Sidebar-Labels

## 16. Maerz 2026

- Admin Branding, Members v2.1, Chat Rooms, KI-Agent Bubble

## 13. Maerz 2026

- Course Wizard v3.1, Digistore24 B2C Webhook
