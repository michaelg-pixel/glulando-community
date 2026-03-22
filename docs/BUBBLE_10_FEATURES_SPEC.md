# KI-Bubble — 10 Neue Features Spezifikation

> Erweitert AUTONOME_KI_BUBBLE_PLAN_v3.md um 10 fehlende Kernfeatures.
> Bestehende Tabellen werden wiederverwendet wo moeglich.

---

## FEATURE 1 — Conversation Memory (Chat-Gedaechtnis)

### Problem
Bubble hat kein Gedaechtnis zwischen Sessions. Member fragt gestern nach Intervallfasten, heute "Wie mache ich das konkret?" — Bubble weiss nichts davon.

### Loesung
Letzte 20 Messages pro User als Kontext im System-Prompt mitgeben. `coaching_messages` existiert bereits — wird fuer Bubble-Chats mitgenutzt.

### DB-Aenderungen

```sql
-- Neue Spalte in coaching_sessions: Bubble-Session-Typ
ALTER TABLE coaching_sessions
  ADD COLUMN session_type ENUM('human','bubble') DEFAULT 'human' AFTER status;

-- Neue Spalte in coaching_messages: Zusammenfassung fuer Langzeit-Memory
ALTER TABLE coaching_messages
  ADD COLUMN summary TEXT NULL AFTER content,
  ADD COLUMN sentiment ENUM('positive','neutral','frustrated','overwhelmed','excited') DEFAULT 'neutral' AFTER summary;
```

### Logik (AgentMemoryService.php)

```
getConversationContext(user_id, webapp_id):
  1. Letzte 20 Messages aus coaching_messages WHERE session.session_type = 'bubble'
  2. Aeltere Messages: nur summarys laden (nicht voller Text)
  3. coach_memory Eintraege laden (Langzeit-Fakten)
  4. Alles als System-Prompt-Block zusammenfuegen

Nach jeder 10. Nachricht:
  -> KI fasst die letzten 10 Messages in 2-3 Saetze zusammen
  -> Gespeichert in coaching_messages.summary
  -> Wichtige Fakten extrahiert -> coach_memory
```

### API

```
POST /api/v1/agent/chat          -> Nutzt automatisch Memory-Kontext
GET  /api/v1/agent/chat/history  -> Letzte 50 Messages (paginiert)
DELETE /api/v1/agent/chat/history -> Member kann Verlauf loeschen (DSGVO)
```

### Credit-Kosten
- Memory-Kontext laden: 0 Credits (passiert automatisch)
- Zusammenfassung generieren (alle 10 Msgs): 1 Credit (Admin-Pool)

### Dateien
- `src/Services/AgentMemoryService.php` (~120 Zeilen)
- Erweitert `src/Controllers/AgentController.php`

---

## FEATURE 2 — Sentiment-Erkennung

### Problem
Bubble reagiert gleich auf "Ich schaff das nicht mehr" und auf "Wie funktioniert Modul 3?". Kein emotionales Bewusstsein.

### Loesung
Sentiment-Label vor jeder Antwort erkennen. System-Prompt dynamisch anpassen.

### DB-Aenderungen
Bereits in Feature 1 enthalten: `coaching_messages.sentiment`

### Logik (AgentSentimentService.php)

```
detectSentiment(message_text):
  -> Schnelle Keyword-Heuristik zuerst (0 Credits):
     "nicht mehr", "aufgeben", "zu viel", "frustriert" -> frustrated
     "geschafft", "geil", "endlich" -> excited
     "danke", "super", "top" -> positive
  
  -> Falls unklar: Mini-KI-Call (0.5 Credits):
     "Klassifiziere: positive/neutral/frustrated/overwhelmed/excited"

adjustSystemPrompt(sentiment):
  frustrated -> "Antworte ermutigend. Schlage den einfachsten naechsten Schritt vor. Kein Druck."
  overwhelmed -> "Reduziere Komplexitaet. Maximal 1 Aufgabe vorschlagen. Validiere Gefuehle."
  excited -> "Feiere den Erfolg mit! Schlage naechsten Meilenstein vor."
  positive -> Standard-Ton
  neutral -> Standard-Ton
```

### Credit-Kosten
- Keyword-Heuristik: 0 Credits
- KI-Sentiment (Fallback): 0 Credits (winziger Call, intern verrechnet)

### Dateien
- `src/Services/AgentSentimentService.php` (~80 Zeilen)

---

## FEATURE 3 — Multi-Modal Input (Bilder/Screenshots)

### Problem
Members koennen nur Text/Sprache senden. "Schau mal hier..." + Screenshot ist im Coaching natuerlich.

### Loesung
Bild-Upload in Bubble-Chat. Vision-API analysiert Bild im Coach-Kontext.

### DB-Aenderungen
`coaching_messages.message_type` hat bereits 'image' — `media_url` Spalte existiert.

### Logik (AgentVisionService.php)

```
analyzeImage(image_path, user_message, rag_context):
  1. Bild auf Server speichern (max 5MB, JPG/PNG)
  2. Vision-API Call (Claude/OpenAI):
     System: "Du bist Coach [Name]. Analysiere das Bild im Kontext: [RAG]"
     User: [Bild + Nachricht]
  3. Antwort im Coach-Stil zurueckgeben
  4. Media-URL in coaching_messages speichern
```

### Frontend (member-agent-vision.js)

```
Bubble Input-Bar erhaelt:
  [Kamera-Icon] -> Foto aufnehmen (Mobile) / Datei waehlen (Desktop)
  -> Preview im Chat (Thumbnail)
  -> "Analysiere..." Loading-State
  -> Antwort der Bubble darunter

Drag & Drop auf Bubble = Bild senden (Desktop)
```

### API

```
POST /api/v1/agent/chat/image  -> multipart/form-data (image + message)
```

### Credit-Kosten
- Bild-Analyse: 2 Credits (Admin-Pool)

### Dateien
- `src/Services/AgentVisionService.php` (~100 Zeilen)
- `public/assets/js/member-agent-vision.js` (~80 Zeilen)

---

## FEATURE 4 — Quick-Action Chips (Follow-Up Vorschlaege)

### Problem
Nach jeder Bubble-Antwort muss der User selbst ueberlegen was er als naechstes tut. Hohe Hemmschwelle.

### Loesung
KI generiert 2-3 kontextbasierte Follow-Up-Buttons nach jeder Antwort.

### DB-Aenderungen

```sql
ALTER TABLE coaching_messages
  ADD COLUMN suggested_actions JSON NULL AFTER sentiment;
-- Format: [{"label":"Naechste Lektion","action":"navigate","target":"/courses/42/lesson/5"},
--          {"label":"Nochmal erklaeren","action":"followup","prompt":"Erklaer das nochmal einfacher"},
--          {"label":"Uebung dazu","action":"followup","prompt":"Gibt es eine Uebung dazu?"}]
```

### Logik

```
Im Agent-System-Prompt ergaenzen:
"Liefere am Ende deiner Antwort IMMER einen JSON-Block:
 ##ACTIONS##[{"label":"...", "action":"navigate|followup|habit|external", "target":"..."}]##ACTIONS##
 Maximal 3 Vorschlaege. Kurze Labels (max 20 Zeichen)."

Parser extrahiert ##ACTIONS##-Block, speichert in suggested_actions.
Frontend rendert als Chips unter der Nachricht.
```

### Frontend (member-agent-chips.js)

```
Chip-Typen:
  navigate  -> Router.navigate(target)
  followup  -> Sendet prompt als neue Nachricht an Agent
  habit     -> Oeffnet Habit-Checkin Modal
  external  -> window.open(target)

Styling: Pill-Buttons, Bubble-Farbe, horizontal scrollbar auf Mobile
Animation: fadeIn nacheinander (50ms delay pro Chip)
```

### Credit-Kosten
- 0 Credits extra (Teil der normalen Antwort-Generierung)

### Dateien
- `public/assets/js/member-agent-chips.js` (~60 Zeilen)
- Erweitert Agent-System-Prompt in `AgentController.php`

---

## FEATURE 5 — Accountability / Habit-Tracker

### Problem
Kein Tracking von Commitments. "Ich will 3x trainieren" geht verloren. Coaching ohne Accountability ist kein Coaching.

### DB

```sql
CREATE TABLE member_habits (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    webapp_id BIGINT NOT NULL,
    user_id BIGINT NOT NULL,
    title VARCHAR(200) NOT NULL,
    frequency ENUM('daily','weekly_2','weekly_3','weekly_5','custom') NOT NULL,
    custom_days JSON NULL,
    reminder_time TIME NULL,
    streak_current INT DEFAULT 0,
    streak_best INT DEFAULT 0,
    total_checkins INT DEFAULT 0,
    status ENUM('active','paused','completed','abandoned') DEFAULT 'active',
    source ENUM('user_created','ai_suggested','onboarding') DEFAULT 'user_created',
    created_at TIMESTAMP DEFAULT NOW(),
    updated_at TIMESTAMP DEFAULT NOW() ON UPDATE NOW(),
    INDEX idx_user_active (user_id, webapp_id, status)
);

CREATE TABLE habit_checkins (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    habit_id BIGINT NOT NULL,
    user_id BIGINT NOT NULL,
    checked_at DATE NOT NULL,
    note VARCHAR(500) NULL,
    mood ENUM('great','good','okay','tough') NULL,
    created_at TIMESTAMP DEFAULT NOW(),
    UNIQUE KEY unique_checkin (habit_id, checked_at),
    INDEX idx_habit (habit_id)
);
```

### Logik (HabitTrackerService.php)

```
createHabit(user_id, webapp_id, title, frequency):
  -> INSERT member_habits
  -> Cron: reminder_time -> Push-Notification + Bubble-Nachricht

checkIn(habit_id, date, mood, note):
  -> INSERT habit_checkins
  -> streak_current aktualisieren
  -> Bei neuem Streak-Record: Micro-Celebration (Konfetti + Bubble-Nachricht)
  -> Gamification: +5 Punkte pro Checkin, +20 bei Streak > 7

missedCheckin(habit_id, date):
  -> Bubble fragt proaktiv: "Hey, hast du heute [title] gemacht?"
  -> Quick-Action Chips: [Ja, erledigt] [Nein, morgen] [Pause]

getStats(user_id):
  -> Streak, Completion-Rate, Mood-Trend, Best Streak
```

### Bubble-Integration

```
Member sagt: "Ich will 3x pro Woche meditieren"
Bubble:
  1. Erkennt Habit-Intent
  2. "Super Vorsatz! Ich tracke das fuer dich. An welchen Tagen?"
  3. Chips: [Mo/Mi/Fr] [Di/Do/Sa] [Ich waehle selbst]
  4. Habit erstellt
  5. Ab jetzt: Proaktive Erinnerungen + Streak-Tracking

Proaktive Nachrichten:
  - "Tag 7! Dein Streak laeuft! Weiter so!" (0 Credits)
  - "Du hast gestern nicht eingecheckt. Alles ok?" (0 Credits)
  - "21 Tage am Stueck — du hast eine Gewohnheit aufgebaut!" (0 Credits)
```

### API

```
GET    /api/v1/member/habits                -> Alle aktiven Habits
POST   /api/v1/member/habits                -> Habit erstellen
PATCH  /api/v1/member/habits/{id}           -> Bearbeiten/Pausieren
POST   /api/v1/member/habits/{id}/checkin   -> Check-in
GET    /api/v1/member/habits/{id}/stats     -> Streak + Statistiken
DELETE /api/v1/member/habits/{id}           -> Loeschen
```

### Credit-Kosten
- Habit erstellen: 0 Credits
- Check-in: 0 Credits
- Proaktive Erinnerung: 0 Credits (Template-Text, kein KI-Call)
- KI-Analyse Habit-Muster: 1 Credit

### Dateien
- `src/Services/HabitTrackerService.php` (~150 Zeilen)
- `src/Controllers/HabitController.php` (~120 Zeilen)
- `public/assets/js/member-habits.js` (~200 Zeilen)
- `public/assets/css/member-habits.css` (~80 Zeilen)
- Cron: `cron/habit-reminders.php` (minuetlich)

---

## FEATURE 6 — Admin Preview / Testmodus

### Problem
Admin sieht nicht wie die Bubble fuer Members aussieht. Fliegt blind bei RAG, Stil, Ton.

### Loesung
"Als Member testen"-Button im Admin-Dashboard. Oeffnet Member-Ansicht mit eigener Bubble.

### Logik

```
Admin klickt "KI-Bubble testen" in Admin-Einstellungen:
  1. URL: /member/preview?admin_test=1
  2. Session-Flag: is_admin_preview = true
  3. Bubble laedt mit:
     - RAG des eigenen Webapps
     - Coach-Stil + Voice (falls aktiv)
     - Aber: KEIN Credit-Verbrauch (Test-Mode)
  4. Banner oben: "VORSCHAU-MODUS — Credits werden nicht berechnet"
  5. Alle Nachrichten mit Flag test_mode = true gespeichert
  6. Werden nach 24h automatisch geloescht

Admin kann testen:
  - "Wie erklaerst du Intervallfasten?" -> Prueft RAG + Stil
  - Bild senden -> Prueft Vision
  - Voice -> Prueft TTS
  - Navigation -> Prueft Intent-Routing
```

### DB-Aenderungen

```sql
ALTER TABLE coaching_messages
  ADD COLUMN is_test_mode TINYINT(1) DEFAULT 0 AFTER is_ai_generated;
```

### API

```
POST /api/v1/admin/bubble/preview-session  -> Erstellt Test-Session
DELETE /api/v1/admin/bubble/preview-data    -> Loescht alle Test-Daten
```

### Credit-Kosten
- 0 Credits im Preview-Modus (API-Kosten traegt Michael als Platform-Cost)
- Limit: 20 Test-Nachrichten pro Tag pro Admin

### Dateien
- `public/assets/js/admin-bubble-preview.js` (~80 Zeilen)
- Erweitert `AgentController.php` (test_mode Flag)

---

## FEATURE 7 — Kontext-Uebergabe zwischen Features

### Problem
Bubble verliert Kontext beim Feature-Wechsel. Member war bei Minute 14:30 in Lektion 4, wechselt zum Feed, kommt zurueck — Bubble weiss nichts mehr.

### Loesung
`agent_context` Tabelle existiert bereits. Leichtgewichtiger Context-Stack: letzte 5 Feature-Kontexte pro Session.

### Logik (AgentContextService.php)

```
pushContext(user_id, webapp_id, context):
  -> Speichert aktuellen Feature-Kontext
  -> Beispiel-Keys:
     "current_page"     -> {"route":"/courses/42/lesson/5","title":"Makros"}
     "video_position"   -> {"video_id":123,"second":870,"lesson":"Makros"}
     "editor_state"     -> {"page_id":45,"section_count":8}
     "last_search"      -> {"query":"Protein","results":5}
  -> expires_at = NOW() + 2 HOURS
  -> Max 5 Kontexte pro User (FIFO — aeltester wird ueberschrieben)

getContextForPrompt(user_id, webapp_id):
  -> Alle nicht-abgelaufenen Kontexte laden
  -> Als Block in System-Prompt:
     "Der User war zuletzt auf: Lektion 'Makros' (Min 14:30).
      Davor im Community-Feed. Er arbeitet gerade an Kurs 42."
```

### Frontend-Integration

```
Jeder SPA-Router-Wechsel:
  -> API.post('/agent/context', { 
       context_key: 'current_page',
       context_value: { route, title, meta }
     })

Video-Player:
  -> Alle 30 Sek: context update mit aktueller Position

Editor:
  -> Bei Aenderungen: context update mit aktuellem State
```

### Credit-Kosten
- 0 Credits (reine DB-Operationen, kein KI-Call)

### Dateien
- `src/Services/AgentContextService.php` (~80 Zeilen)
- `public/assets/js/member-agent-context.js` (~50 Zeilen)

---

## FEATURE 8 — Woechentlicher Admin-Report

### Problem
Community-Muster werden erkannt, aber nur reaktiv. Admin muss selbst fragen. Kein automatischer Ueberblick.

### DB

```sql
CREATE TABLE admin_weekly_reports (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    webapp_id BIGINT NOT NULL,
    admin_user_id BIGINT NOT NULL,
    report_week DATE NOT NULL,
    report_data JSON NOT NULL,
    summary_text TEXT NOT NULL,
    is_read TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT NOW(),
    UNIQUE KEY unique_week (webapp_id, report_week)
);
```

### report_data JSON-Struktur

```json
{
  "period": "2026-03-16 bis 2026-03-22",
  "members": {
    "new": 12,
    "active": 87,
    "inactive_7d": 5,
    "churn_risk": ["user_33","user_41","user_52"]
  },
  "engagement": {
    "total_logins": 342,
    "avg_session_min": 18,
    "vs_last_week": "+15%",
    "peak_day": "Dienstag",
    "peak_hour": "19:00"
  },
  "courses": {
    "completions": 8,
    "drop_off_hotspot": {"course":"Fitness Basics","chapter":3,"drop_rate":"60%"},
    "most_watched": "Lektion 7 - Ernaehrungsplan"
  },
  "community": {
    "new_posts": 34,
    "comments": 89,
    "top_post": {"title":"Mein 30-Tage-Ergebnis","likes":23},
    "top_question": "Wie berechne ich Makros?"
  },
  "revenue": {
    "new_sales": 3,
    "revenue_eur": 297,
    "credits_used": 145,
    "credits_remaining": 855
  },
  "ai_suggestions": [
    "Kapitel 3 hat 60% Drop-off — aufteilen?",
    "5 Members 7+ Tage inaktiv — Reaktivierungskampagne?",
    "Makros ist Top-Frage — eigenen Kurs erstellen?"
  ]
}
```

### Logik (WeeklyReportService.php)

```
generateWeeklyReport(webapp_id):
  1. Daten aggregieren aus:
     - users (new, last_login)
     - coaching_messages (activity)
     - course_progress + course_enrollments (completions, drop-off)
     - posts + comments + likes (engagement)
     - credit_transactions (revenue, usage)
     - agent_learnings (patterns)
  
  2. KI-Zusammenfassung generieren:
     "Fasse diese Daten in 5-8 Saetze zusammen. 
      Wichtigste Erkenntnis zuerst. Konkreter Handlungsvorschlag."
  
  3. Speichern in admin_weekly_reports
  4. Push-Notification an Admin: "Dein Wochen-Report ist da!"
  5. Bubble zeigt Gold-Shimmer + Report-Card beim naechsten Login
```

### API

```
GET /api/v1/admin/reports/weekly           -> Aktueller + letzte 12 Reports
GET /api/v1/admin/reports/weekly/{week}    -> Einzelner Report
PATCH /api/v1/admin/reports/weekly/{id}    -> Als gelesen markieren
```

### Cron
- `cron/weekly-report.php` — Jeden Montag 06:00 Uhr

### Credit-Kosten
- Report generieren: 2 Credits (Admin) — 1x pro Woche
- Push-Notification: 0 Credits

### Dateien
- `src/Services/WeeklyReportService.php` (~200 Zeilen)
- `public/assets/js/admin-weekly-report.js` (~120 Zeilen)
- `public/assets/css/admin-weekly-report.css` (~60 Zeilen)
- `cron/weekly-report.php` (~30 Zeilen)

---

## FEATURE 9 — Eskalation zu echtem Coach

### Problem
Wenn die KI nicht weiterhelfen kann, passiert nichts. Kein Uebergang zu menschlichem Coaching.

### DB

```sql
CREATE TABLE agent_escalations (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    webapp_id BIGINT NOT NULL,
    user_id BIGINT NOT NULL,
    session_id BIGINT NOT NULL,
    reason ENUM('low_confidence','user_requested','sentiment_critical','repeated_failure') NOT NULL,
    context_summary TEXT NOT NULL,
    last_messages JSON NOT NULL,
    admin_notified_at TIMESTAMP NULL,
    admin_responded_at TIMESTAMP NULL,
    status ENUM('pending','notified','in_progress','resolved','dismissed') DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT NOW(),
    INDEX idx_webapp_status (webapp_id, status)
);
```

### Logik (AgentEscalationService.php)

```
Automatische Eskalation wenn:
  1. KI antwortet 2x mit niedrigem Confidence (< 0.4)
  2. Sentiment = overwhelmed + negative Keywords
  3. User sagt explizit: "echten Coach", "mit Mensch reden", "Hilfe"
  4. 3x hintereinander "Das hilft mir nicht" / "Falsch"

Eskalations-Flow:
  1. Bubble: "Ich merke, hier braucht es persoenliche Betreuung.
     Ich leite das an [Coach-Name] weiter. Er/sie meldet sich bald!"
  2. INSERT agent_escalations mit Kontext + letzte 5 Messages
  3. Push an Admin: "Member [Name] braucht deine Hilfe — [Grund]"
  4. Admin-Dashboard: Eskalations-Widget mit Priority-Badge
  5. Admin klickt: Sieht Chat-Verlauf + Kontext
  6. Admin antwortet direkt im Chat (wird als human-Nachricht gespeichert)
  7. Bubble bemerkt Admin-Uebernahme, zieht sich zurueck
  8. Wenn Admin fertig: Bubble uebernimmt wieder
```

### Admin-Ansicht (Eskalations-Widget)

```
Offene Eskalationen:
  [!] Lisa M. — "Ich schaff das nicht" — vor 12 Min
  [!] Tom K. — KI konnte nicht helfen — vor 45 Min
  [✓] Sarah T. — Beantwortet — vor 2h

Klick -> Oeffnet Chat-Fenster mit:
  - Letzte 10 Messages Member <-> Bubble
  - Kontext: "War in Lektion 4, Minute 14:30"
  - [Direkt antworten] [An Bubble zurueckgeben] [Abweisen]
```

### API

```
GET    /api/v1/admin/escalations              -> Alle offenen
GET    /api/v1/admin/escalations/{id}         -> Detail + Chat
POST   /api/v1/admin/escalations/{id}/respond -> Admin antwortet
PATCH  /api/v1/admin/escalations/{id}/status  -> Status aendern
```

### Credit-Kosten
- Eskalation erstellen: 0 Credits
- Admin-Antwort: 0 Credits (menschlich)

### Dateien
- `src/Services/AgentEscalationService.php` (~120 Zeilen)
- `src/Controllers/EscalationController.php` (~100 Zeilen)
- `public/assets/js/admin-escalations.js` (~150 Zeilen)
- `public/assets/css/admin-escalations.css` (~50 Zeilen)

---

## FEATURE 10 — Offline-Faehigkeit / PWA-Cache

### Problem
Kein Internet = tote Bubble. Gerade im Coaching (Gym, unterwegs) problematisch.

### Loesung
Service Worker cached kritische Daten. Offline-UI zeigt gecachte Inhalte.

### Service Worker Erweiterung (sw.js)

```
Cache-Strategie:
  
  IMMER cachen (Cache-First):
    - Letzte 10 Bubble-Nachrichten (IndexedDB)
    - Aktive Habits + heutiger Check-in Status
    - Aktueller Kurs-Fortschritt
    - Coach-Avatar + Name
    - App-Shell (HTML, CSS, JS)
  
  NICHT cachen:
    - KI-Antworten (brauchen Server)
    - Bilder aus Chat (zu gross)
    - Video-Content

  Offline-Verhalten:
    - Habit Check-in: Lokal speichern, bei Reconnect syncen
    - Chat-Input: In Queue speichern, bei Reconnect senden
    - Navigation: Cached Routes funktionieren
    - Bubble zeigt: "Offline — eingeschraenkter Modus"
```

### Frontend (member-offline.js)

```
Offline-UI:
  - Bubble-Ring wird grau (statt blau)
  - Input-Bar: "Offline — Nachricht wird gesendet sobald online"
  - Habits: Check-in Buttons funktionieren (lokal gespeichert)
  - Kurs-Fortschritt: Sichtbar aber nicht aktualisierbar
  - Banner: "Du bist offline. Deine Aenderungen werden synchronisiert."

Sync bei Reconnect:
  1. navigator.onLine Event
  2. Queued Messages senden
  3. Queued Check-ins syncen
  4. Fresh Data laden
  5. Banner: "Wieder online! Alles synchronisiert."
```

### Credit-Kosten
- 0 Credits (rein clientseitig)

### Dateien
- `public/sw-bubble-cache.js` (~100 Zeilen)
- `public/assets/js/member-offline.js` (~80 Zeilen)
- IndexedDB Schema in `member-offline.js`

---

## ZUSAMMENFASSUNG — Alle 10 Features

| # | Feature | Neue DB-Tabellen | Neue Dateien | Credits |
|---|---------|-----------------|--------------|---------|
| 1 | Conversation Memory | ALTER coaching_messages/sessions | 1 PHP | 1/10 Msgs |
| 2 | Sentiment | (in #1 enthalten) | 1 PHP | 0 |
| 3 | Multi-Modal Input | — | 1 PHP + 1 JS | 2/Bild |
| 4 | Quick-Action Chips | ALTER coaching_messages | 1 JS | 0 |
| 5 | Habit Tracker | member_habits + habit_checkins | 2 PHP + 1 JS + 1 CSS + 1 Cron | 0-1 |
| 6 | Admin Preview | ALTER coaching_messages | 1 JS | 0 (Test) |
| 7 | Kontext-Uebergabe | (agent_context existiert) | 1 PHP + 1 JS | 0 |
| 8 | Weekly Report | admin_weekly_reports | 1 PHP + 1 JS + 1 CSS + 1 Cron | 2/Woche |
| 9 | Eskalation | agent_escalations | 2 PHP + 1 JS + 1 CSS | 0 |
| 10 | Offline/PWA | — | 1 SW + 1 JS | 0 |

### Neue Tabellen (3)
- `member_habits`
- `habit_checkins`
- `admin_weekly_reports`
- `agent_escalations`

### ALTER Statements (2 Tabellen)
- `coaching_sessions` + session_type
- `coaching_messages` + summary, sentiment, suggested_actions, is_test_mode

### Neue Dateien (20)
- **PHP Services (7):** AgentMemoryService, AgentSentimentService, AgentVisionService, AgentContextService, HabitTrackerService, WeeklyReportService, AgentEscalationService
- **PHP Controllers (2):** HabitController, EscalationController
- **JS (7):** member-agent-chips, member-agent-vision, member-agent-context, member-habits, member-offline, admin-weekly-report, admin-escalations, admin-bubble-preview
- **CSS (3):** member-habits, admin-weekly-report, admin-escalations
- **Cron (2):** habit-reminders.php, weekly-report.php
- **SW (1):** sw-bubble-cache.js

### Umsetzungsreihenfolge

```
Woche 1: Feature 1 (Memory) + 2 (Sentiment) + 4 (Chips) + 7 (Kontext)
         -> Kernverbesserung der Chat-Qualitaet
         -> Aufwand: 3-4 Tage

Woche 2: Feature 5 (Habits) + 3 (Vision)
         -> Killer-Features fuer Member-Engagement
         -> Aufwand: 4-5 Tage

Woche 3: Feature 8 (Report) + 9 (Eskalation) + 6 (Preview)
         -> Admin-Tools und Qualitaetssicherung
         -> Aufwand: 4-5 Tage

Woche 4: Feature 10 (Offline)
         -> Polish und PWA-Optimierung
         -> Aufwand: 2-3 Tage

Gesamt: 13-17 Tage (parallel zur Bubble-Kernentwicklung)
```

---

## SQL-Migrations-Script (komplett)

```sql
-- ============================================
-- BUBBLE 10 FEATURES — MIGRATION
-- ============================================

-- 1. coaching_sessions erweitern
ALTER TABLE coaching_sessions
  ADD COLUMN session_type ENUM('human','bubble') DEFAULT 'human' AFTER status;

-- 2. coaching_messages erweitern
ALTER TABLE coaching_messages
  ADD COLUMN summary TEXT NULL AFTER content,
  ADD COLUMN sentiment ENUM('positive','neutral','frustrated','overwhelmed','excited') DEFAULT 'neutral' AFTER summary,
  ADD COLUMN suggested_actions JSON NULL AFTER sentiment,
  ADD COLUMN is_test_mode TINYINT(1) DEFAULT 0 AFTER is_ai_generated;

-- 3. member_habits
CREATE TABLE member_habits (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    webapp_id BIGINT NOT NULL,
    user_id BIGINT NOT NULL,
    title VARCHAR(200) NOT NULL,
    frequency ENUM('daily','weekly_2','weekly_3','weekly_5','custom') NOT NULL,
    custom_days JSON NULL,
    reminder_time TIME NULL,
    streak_current INT DEFAULT 0,
    streak_best INT DEFAULT 0,
    total_checkins INT DEFAULT 0,
    status ENUM('active','paused','completed','abandoned') DEFAULT 'active',
    source ENUM('user_created','ai_suggested','onboarding') DEFAULT 'user_created',
    created_at TIMESTAMP DEFAULT NOW(),
    updated_at TIMESTAMP DEFAULT NOW() ON UPDATE NOW(),
    INDEX idx_user_active (user_id, webapp_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 4. habit_checkins
CREATE TABLE habit_checkins (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    habit_id BIGINT NOT NULL,
    user_id BIGINT NOT NULL,
    checked_at DATE NOT NULL,
    note VARCHAR(500) NULL,
    mood ENUM('great','good','okay','tough') NULL,
    created_at TIMESTAMP DEFAULT NOW(),
    UNIQUE KEY unique_checkin (habit_id, checked_at),
    INDEX idx_habit (habit_id),
    INDEX idx_user_date (user_id, checked_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 5. admin_weekly_reports
CREATE TABLE admin_weekly_reports (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    webapp_id BIGINT NOT NULL,
    admin_user_id BIGINT NOT NULL,
    report_week DATE NOT NULL,
    report_data JSON NOT NULL,
    summary_text TEXT NOT NULL,
    is_read TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT NOW(),
    UNIQUE KEY unique_week (webapp_id, report_week),
    INDEX idx_admin (admin_user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 6. agent_escalations
CREATE TABLE agent_escalations (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    webapp_id BIGINT NOT NULL,
    user_id BIGINT NOT NULL,
    session_id BIGINT NOT NULL,
    reason ENUM('low_confidence','user_requested','sentiment_critical','repeated_failure') NOT NULL,
    context_summary TEXT NOT NULL,
    last_messages JSON NOT NULL,
    admin_notified_at TIMESTAMP NULL,
    admin_responded_at TIMESTAMP NULL,
    status ENUM('pending','notified','in_progress','resolved','dismissed') DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT NOW(),
    INDEX idx_webapp_status (webapp_id, status),
    INDEX idx_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 7. Credit-Costs eintragen
INSERT INTO credit_costs (feature_key, feature_name, credits_required, category, description, active) VALUES
('bubble_vision_analyze', 'Bild-Analyse in Bubble', 2, 'ai_agent', 'Member sendet Bild, KI analysiert', 1),
('bubble_memory_summary', 'Chat-Zusammenfassung', 1, 'ai_agent', 'Alle 10 Nachrichten automatisch', 1),
('bubble_weekly_report', 'Woechentlicher Report', 2, 'ai_agent', 'Automatischer Community-Report', 1),
('bubble_habit_analysis', 'Habit-Muster Analyse', 1, 'ai_agent', 'KI analysiert Habit-Daten', 1)
ON DUPLICATE KEY UPDATE feature_name = VALUES(feature_name);
```
