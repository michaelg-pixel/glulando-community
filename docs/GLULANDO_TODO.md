# 🔧 GLULANDO — Vollständige TODO-Liste
## Stand: 21. März 2026

> Letztes Update: **KI-Bubble v3.2 — alle 15 Phasen komplett** (21.03.2026)

---

## ✅ SEIT LETZTEM UPDATE ERLEDIGT (21.03.2026)

### 🤖 KI-Bubble v3.2 — KOMPLETT (15 Phasen)

- ✅ Phase 1: Bubble UI + Avatar + 8 States + 3 Modi + Admin-Settings
- ✅ Phase 2: RAG-Anbindung (dedizierter BubbleChatController, 15-Schichten System-Prompt)
- ✅ Phase 3: EditorBridge + Co-Editor (6 Tools: verbessern, erweitern, formulieren, zusammenfassen)
- ✅ Phase 4: Mood-Detection (6 Moods) + Lernverhalten (Confidence-System)
- ✅ Phase 5: Voice Clone TTS (ElevenLabs/OpenAI/Google, Play-Button an Antworten)
- ✅ Phase 6: Push-Intelligence + Session-Memory (Streak-Warn, Inaktivität, Deferred Tasks)
- ✅ Phase 7: Intent-Router (8 Intents: navigate, quiz, summarize, recommend etc.)
- ✅ Phase 8: Widget-System (3x2 Grid, 6 Default-Widgets, 3 Aktionstypen)
- ✅ Phase 9: Produkt-Empfehlungen + Revenue Dashboard (Relevanz-Scoring, ROI)
- ✅ Phase 10: Micro-Content-Engine (Daily Nuggets, Quiz, Wochen-Report aus RAG)
- ✅ Phase 11: 7-Tage Onboarding-Sequenz (Auto-Start, 5 Credits/Member)
- ✅ Phase 12: Feed-Reactions (Coach-Kommentare) + Buddy-Match (Keyword-Scoring, DM-Erstellung)
- ✅ Phase 13: Autopilot-Modus (Budget-Limits, Daily Report, Feed-Posts aus RAG)
- ✅ Phase 14: SuperAdmin Revenue Dashboard (Plattform-weite Analytics, Margin)
- ✅ Phase 15: Multi-Language (Auto-Detect DE/EN/ES/FR/TR/PT, on-the-fly Translation)

**Neue DB-Tabellen:** agent_learnings, agent_context, agent_push_queue, agent_revenue_events, micro_content_log, agent_onboarding, agent_feed_reactions, buddy_matches, autopilot_config, autopilot_log

**Neue Dateien:** ~30 PHP, ~14 JS, 1 CSS, 18 API-Endpoints, 5 Cron-Jobs

**Admin-Seiten:** /admin/bubble-settings, /admin/bubble-revenue, /admin/autopilot

**scripts.json:** v386 → v392

---

## ✅ VORHER ERLEDIGT (20.03.2026)

### 🚀 Funnel Builder 3.0 — KOMPLETT
- ✅ 19 Node-Typen, Canvas, KI-Wizard, 9 Templates, Split-Test, Traffic-Billing
- ✅ scripts.json v305 → v356

### Behavioral AI Engine (19.03.2026)
- ✅ 12 Trigger-Typen, Admin-UI, Cron, Cooldown-System

### Push Notifications (19.03.2026)
- ✅ Bild-Upload, Live-Vorschau

---

## 🔴 KRITISCH — Muss vor Launch gefixt werden

### 1. Auth & Token-System — Refresh-Mismatch
**Problem:** Backend liest Refresh-Token aus HttpOnly-Cookie, Frontend sendet per POST-Body aus localStorage.
**Lösung:** Frontend auf Cookie umstellen — fetch mit `credentials: 'include'`.
**Dateien:** `app.js` → `API.refreshToken()`, `AuthController.php` → `refresh()`

### 2. SuperAdmin Route-Absicherung
**Problem:** Kein separates `superadmin`-Flag im Router — jeder Admin kann auf `/superadmin/*` zugreifen.
**Lösung:** `{ superadmin: true }` Flag + Prüfung in `Router.resolve()`.

### 3. Stripe Setup (Launch-Blocker!)
**Aufwand:** `STRIPE_SECRET_KEY` + `STRIPE_WEBHOOK_SECRET` in `.env`, Webhook registrieren

---

## 🟠 FEHLENDE SEITEN

| # | Seite | Status |
|---|-------|--------|
| 1 | /superadmin/webapps | ❌ TODO |
| 2 | /superadmin/audit | ❌ TODO |
| 3 | /superadmin/domains | ❌ TODO |
| 4 | /admin/analytics | ❌ TODO |
| 5 | /admin/domains | ❌ TODO |
| 6 | /member/affiliate | ❌ TODO |

---

## 🟢 SERVER & DEPLOYMENT

| # | Aufgabe | Status |
|---|---------|--------|
| 1 | Stripe Setup (.env + Webhook) | ❌ Launch-Blocker |
| 2 | Digistore24 Setup (Produkte + IPN) | ❌ TODO |
| 3 | Cronjobs einrichten (CloudPanel) | ❌ TODO |
| 4 | composer dump-autoload (Glulando\Cron Namespace) | ❌ Nach Deploy |
| 5 | SSL Wildcard | ✅ ERLEDIGT |
| 6 | Monitoring (UptimeRobot) | ❌ TODO |

---

## 🔮 NACH LAUNCH

| # | Feature | Status | Priorität |
|---|---------|--------|-----------|
| 1 | Avatar-Videos (MuseTalk + RunPod) | Geplant Q3 | 🔥 |
| 2 | Live Avatar 1:1 (Tavus CVI) | Geplant Q4 | 🔥 |
| 3 | Remotion Video-Generierung | Geplant Q2 | 🔮 |
| 4 | Funnel-Marktplatz | Geplant Q2 | 🔮 |
| 5 | Custom Domains (White-Label) | Geplant Q3 | 🔮 |
| 6 | API für Entwickler | Geplant Q4 | 🔮 |

---

## 📊 ZUSAMMENFASSUNG (Stand 21.03.2026)

| Kategorie | Gesamt | Erledigt | Offen |
|-----------|--------|----------|-------|
| Kritische Fixes | 3 | 0 | 3 |
| Fehlende Seiten | 6 | 0 | 6 |
| Server/Deployment | 6 | 1 | 5 |
| Nach Launch | 6 | 0 | 6 |
| **GESAMT** | **21** | **1** | **20** |

**Geschätzte Restzeit bis Launch: ~6–8 Stunden** (Stripe + Auth-Fix + Cron + Test)

---

## 🏗️ NÄCHSTE SCHRITTE (Priorität)

```
1. Deploy + composer dump-autoload                → 5 Min
2. Stripe Setup (.env + Webhook)                  → 30 Min
3. Auth-Fix (Token-Refresh Cookie)                → 30 Min
4. SuperAdmin Route-Absicherung                   → 15 Min
5. Cronjobs einrichten (CloudPanel)               → 15 Min
   - minutely: /usr/bin/php .../cli/cron-minutely.php
   - hourly:   /usr/bin/php .../cli/cron-hourly.php
   - daily:    /usr/bin/php .../cli/cron-daily.php
   - weekly:   /usr/bin/php .../cli/cron-weekly.php
6. Monitoring (UptimeRobot)                       → 15 Min
7. Finaler Test (Bubble, Autopilot, Onboarding)   → 2 Std
```
