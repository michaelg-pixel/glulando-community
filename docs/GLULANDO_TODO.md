# GLULANDO — Vollstaendige TODO-Liste
## Stand: 27. Maerz 2026

> Letztes Update: **Mobile Admin UX Fix + AutoPost KI-Autopilot** (27.03.2026)

---

## SEIT LETZTEM UPDATE ERLEDIGT (27.03.2026)

### Mobile Admin: Sidebar-Backdrop Bug-Fix
- `.sidebar-backdrop` blockierte alle Klicks + Touch auf Mobile (unsichtbares Overlay z-index:45)
- Fix: `pointer-events:none` default, nur bei `.visible` aktiv
- `admin-layout-rail.js` v1.2 → v1.3

### Mobile Admin: Neue Sidebar-Navigation
- Altes Menue (Quizze, Webinare etc.) durch neue Rail-Navigation ersetzt
- 18 Eintraege identisch zum Desktop-Rail + SmartCRM
- Eigenes `#ams-nav` Element, originale `.sidebar-nav` per CSS versteckt
- Weisses Light-Theme, gruener Active-State, Polling-Persistenz
- `admin-mobile-sidebar-sync.js` v2.1 (NEU)

### Mobile Admin Home: AutoPost-Box optimiert
- Obere AutoPost-Box (`#ap-home-widget`) auf Mobile versteckt
- Untere AutoPost-Box (`#ask-autopost`) bleibt sichtbar
- Chat-Bereich 420px statt 280-320px Hoehe
- `admin-home-mobile-autopost-hide.js` v1.1 (NEU)

### AutoPost KI-Autopilot (NEUES FEATURE)
- KI analysiert Community-Daten woechentlich und waehlt besten Kampagnen-Modus
- Score-basierte Entscheidungslogik (7 Signale → 7 Kampagnen-Typen)
- Toggle + KI-Reasoning-Display im Frontend
- Kampagnen-Karten ausgegraut bei Autopilot
- Backend: `AutoPostAutopilotController.php`, 2 neue API-Endpoints
- Frontend: `admin-autopost-autopilot.js`
- DB: 3 neue Spalten (`autopost_autopilot`, `autopost_autopilot_reason`, `autopost_autopilot_updated_at`)
- Cron: `cronWeekly()` fuer automatische woechentliche Neuanalyse

### Dateien (27.03.2026)
- PHP Neu (1): `AutoPostAutopilotController.php`
- PHP Aktualisiert (1): `routes-admin-content.php` v1.6
- JS Neu (3): `admin-mobile-sidebar-sync.js` v2.1, `admin-home-mobile-autopost-hide.js` v1.1, `admin-autopost-autopilot.js` v1.0
- JS Aktualisiert (1): `admin-layout-rail.js` v1.3
- scripts.json: v733 → v740

---

## VORHER ERLEDIGT (22.–23.03.2026)

### Vision Dual-Provider + RAG-Speicherung (23.03)
- Gemini + OpenAI Fallback, BubbleConfigController restored
- Bild-Analysen automatisch in RAG indexiert

### Bubble UX Overhaul + Streaming + Security (22.03)
- SSE Streaming, Security Layer, WOW Effects, Widget Reorder
- Actions Parser Fix, Chat-History Fix, Nacht-Aufgaben

### DSGVO + Chat-Aktionen + Memory-Fix (21.03)
- PromptAnonymizerService, Emoji-Reactions, Chat loeschen

### KI-Bubble v3.2 — 15 Phasen KOMPLETT (21.03)
- ~30 PHP, ~14 JS, 8 DB-Tabellen, 18 API-Endpoints

### Funnel Builder 3.0 (20.03)
- 19 Node-Typen, Canvas, KI-Wizard, 9 Templates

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
| 7 | AutoPost Autopilot Cron (woechentlich) | TODO |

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

## ZUSAMMENFASSUNG (Stand 27.03.2026)

| Kategorie | Gesamt | Erledigt | Offen |
|-----------|--------|----------|-------|
| Kritische Fixes | 4 | 0 | 4 |
| DSGVO-Massnahmen | 7 | 1 | 6 |
| Fehlende Seiten | 6 | 0 | 6 |
| Server/Deployment | 7 | 1 | 6 |
| Nach Launch | 7 | 0 | 7 |
| **GESAMT** | **31** | **2** | **29** |

---

## NAECHSTE SCHRITTE (Prioritaet)

```
1. Deploy + composer dump-autoload                → 5 Min
2. scripts.json: admin-autopost-autopilot.js reg. → 2 Min
3. Stripe Setup (.env + Webhook)                  → 30 Min
4. Auth-Fix (Token-Refresh Cookie)                → 30 Min
5. SuperAdmin Route-Absicherung                   → 15 Min
6. Cronjobs einrichten (inkl. Autopilot weekly)   → 15 Min
7. DPAs abschliessen (Google/OpenAI/Anthropic)    → 1 Std
8. Consent-Banner beim ersten Chat                → 30 Min
9. Monitoring (UptimeRobot)                       → 15 Min
10. Finaler Mobile-Test (alle Admin-Seiten)       → 1 Std
```
