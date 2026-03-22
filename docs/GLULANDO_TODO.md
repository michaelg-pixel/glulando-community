# GLULANDO — Vollstaendige TODO-Liste
## Stand: 22. Maerz 2026

> Letztes Update: **Bubble UX Overhaul + Streaming + Security + Actions-Fix** (22.03.2026)

---

## SEIT LETZTEM UPDATE ERLEDIGT (22.03.2026)

### Bubble Streaming (SSE)
- Wort-fuer-Wort Antworten via Server-Sent Events
- Fallback auf POST wenn SSE fehlschlaegt
- `##ACTIONS##` werden nach Stream-Ende als Chips gerendert
- `##ACTIONS##` Extraction VOR renderMarkdown (## = MD H2 Bug gefixt)

### Bubble Security Layer
- XSS-Schutz auf Eingaben
- Client-seitiges Rate-Limiting
- Delete-Confirm Dialog
- Char-Counter mit visueller Warnung

### Bubble WOW Effects
- Mood-Glow (Bubble leuchtet je nach Stimmung)
- Konfetti bei Erfolgs-Events
- Sound-Feedback Toggle

### Admin Home Widgets v3.0
- Neue Widgets: Umsatz, Online, Funnels, Leads (statt Kurse+KI-Chats)
- Click-Routes fuer alle Widgets

### Bubble UI Polish v1.1
- Auto-Expand Textarea (Shift+Enter Zeilenumbruch)
- Scroll-to-Bottom Indicator
- Widgets bleiben immer sichtbar
- Theme-Toggle links neben Sound
- Dark-Mode-Zwang entfernt

### Bubble Chat Enhance
- KI-Avatar + Name bei jeder Antwort
- Zeitmarkierungen (Heute/Gestern/Datum)
- Fade-In Animation

### Widget Reorder + Mobile Scroll
- Drag-and-Drop Reihenfolge (Desktop + Mobile Long-Press)
- Mobile Scroll Fix (draggable + touch-action)

### Actions Parser Fix
- `parseAndRenderActions()` global exponiert
- History-Messages werden jetzt korrekt geparst
- Streaming-Actions Fix (## als H2 interpretiert)

### Chat-History Reihenfolge Fix
- ORDER BY id DESC statt created_at DESC

### Nacht-Aufgaben + Proaktive Hints
- "Ueber Nacht"-Tasks in Queue
- Morgen-Briefing nach Cron-Verarbeitung
- Proaktive Abend-Hints (18-23h)

### Chat-Persist + Navigation Fix
- Chat ueberlebt Navigation + Browser-Neustarts
- Keyword-Learn API silent (kein Toast-Spam)
- Konversationelle Fragen → direkt an KI

### Dateien (22.03)
- JS Neu (8): `bubble-streaming.js`, `bubble-security.js`, `bubble-wow-effects.js`, `bubble-ui-polish.js`, `bubble-chat-enhance.js`, `bw-reorder.js`, `bw-mobile-scroll-fix.js`, `bubble-nav-fix.js`
- JS Aktualisiert (5): `core-send-pipeline.js` v1.1, `bubble-chat-persist.js` v4.3, `bubble-chat-actions.js` v1.2, `admin-home-widgets.js` v3.0, `scripts.json` v463
- PHP Aktualisiert (1): `BubbleConfigController.php` v2.7
- PHP Neu (4): `AgentTaskService.php`, `AgentTaskController.php`, `NightTaskDetector.php`, `night-task-cron.php`

---

## VORHER ERLEDIGT (21.03.2026)

### DSGVO-Pseudonymisierung + Chat-Aktionen + Memory-Fix
- PromptAnonymizerService (PII vor KI-Calls pseudonymisiert)
- Memory-Bug behoben (Prompt-Anweisung fehlte)
- Stimmungs-Adaption im Prompt
- Emoji-Reactions (4 Quick-Emojis)
- Chat loeschen (Einzel + Komplett)
- 5 neue API-Endpoints, DB: `chat_message_reactions`

### KI-Bubble v3.2 — 15 Phasen KOMPLETT
- ~30 PHP, ~14 JS, 8 DB-Tabellen, 18 API-Endpoints

### Funnel Builder 3.0 (20.03.2026)
- 19 Node-Typen, Canvas, KI-Wizard, 9 Templates, Split-Test

---

## KRITISCH — Muss vor Launch gefixt werden

### 1. Auth und Token-System — Refresh-Mismatch
**Problem:** Backend liest Refresh-Token aus HttpOnly-Cookie, Frontend sendet per POST-Body aus localStorage.
**Loesung:** Frontend auf Cookie umstellen — fetch mit `credentials: 'include'`.
**Dateien:** `app.js` → `API.refreshToken()`, `AuthController.php` → `refresh()`

### 2. SuperAdmin Route-Absicherung
**Problem:** Kein separates `superadmin`-Flag im Router — jeder Admin kann auf `/superadmin/*` zugreifen.
**Loesung:** `{ superadmin: true }` Flag + Pruefung in `Router.resolve()`.

### 3. Stripe Setup (Launch-Blocker!)
**Aufwand:** `STRIPE_SECRET_KEY` + `STRIPE_WEBHOOK_SECRET` in `.env`, Webhook registrieren

### 4. DSGVO: DPAs mit KI-Providern
**Problem:** Keine Auftragsverarbeitungsvertraege mit Google (Gemini), OpenAI, Anthropic.
**Loesung:** DPAs abschliessen + Datenschutzerklaerung erweitern.
**Status:** Pseudonymisierung technisch umgesetzt, rechtliche Vertraege offen

---

## DSGVO-MASSNAHMEN

| # | Massnahme | Status |
|---|-----------|--------|
| 1 | PromptAnonymizerService (PII-Pseudonymisierung) | Erledigt |
| 2 | DPA mit Google (Gemini API) abschliessen | TODO |
| 3 | DPA mit OpenAI abschliessen | TODO |
| 4 | DPA mit Anthropic (Claude API) abschliessen | TODO |
| 5 | Datenschutzerklaerung: KI-Hinweis-Textbaustein | TODO |
| 6 | Consent-Banner beim ersten Chat-Oeffnen | TODO |
| 7 | EU-gehostete Modelle als Option (Mistral EU) | Spaeter |

---

## FEHLENDE SEITEN

| # | Seite | Status |
|---|-------|--------|
| 1 | /superadmin/webapps | TODO |
| 2 | /superadmin/audit | TODO |
| 3 | /superadmin/domains | TODO |
| 4 | /admin/analytics | TODO |
| 5 | /admin/domains | TODO |
| 6 | /member/affiliate | TODO |

---

## SERVER und DEPLOYMENT

| # | Aufgabe | Status |
|---|---------|--------|
| 1 | Stripe Setup (.env + Webhook) | Launch-Blocker |
| 2 | Digistore24 Setup (Produkte + IPN) | TODO |
| 3 | Cronjobs einrichten (CloudPanel) | TODO |
| 4 | composer dump-autoload (neue Services) | Nach Deploy |
| 5 | SSL Wildcard | ERLEDIGT |
| 6 | Monitoring (UptimeRobot) | TODO |

---

## NACH LAUNCH

| # | Feature | Prioritaet |
|---|---------|-----------|
| 1 | Avatar-Videos (MuseTalk + RunPod) | Q3 |
| 2 | Live Avatar 1:1 (Tavus CVI) | Q4 |
| 3 | Remotion Video-Generierung | Q2 |
| 4 | Funnel-Marktplatz | Q2 |
| 5 | Custom Domains (White-Label) | Q3 |
| 6 | API fuer Entwickler | Q4 |
| 7 | EU-Modelle (Mistral/Aleph Alpha) | Q2 |

---

## ZUSAMMENFASSUNG (Stand 22.03.2026)

| Kategorie | Gesamt | Erledigt | Offen |
|-----------|--------|----------|-------|
| Kritische Fixes | 4 | 0 | 4 |
| DSGVO-Massnahmen | 7 | 1 | 6 |
| Fehlende Seiten | 6 | 0 | 6 |
| Server/Deployment | 6 | 1 | 5 |
| Nach Launch | 7 | 0 | 7 |
| **GESAMT** | **30** | **2** | **28** |

---

## NAECHSTE SCHRITTE (Prioritaet)

```
1. Deploy + composer dump-autoload                → 5 Min
2. Stripe Setup (.env + Webhook)                  → 30 Min
3. Auth-Fix (Token-Refresh Cookie)                → 30 Min
4. SuperAdmin Route-Absicherung                   → 15 Min
5. DPAs abschliessen (Google/OpenAI/Anthropic)    → 1 Std
6. DSGVO-Textbaustein fuer Admin-Datenschutz      → 15 Min
7. Consent-Banner beim ersten Chat                → 30 Min
8. Cronjobs einrichten (CloudPanel)               → 15 Min
9. Monitoring (UptimeRobot)                       → 15 Min
10. Finaler Test (Bubble, Chat, Streaming)        → 2 Std
```
