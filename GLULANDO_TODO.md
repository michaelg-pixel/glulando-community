# 🔧 GLULANDO — Vollstaendige TODO-Liste
## Stand: 01. Maerz 2026 (aktualisiert)

> Dieses Dokument listet ALLE Punkte auf, mit aktuellem Status.
> Letztes Update: 01.03.2026 — Gruppen-Coaching Live-Sessions komplett integriert

---

## ✅ ERLEDIGT — Kritische Fixes

---

### ~~1. Auth & Token-System — Refresh-Mismatch~~ ✅ ERLEDIGT (01.03.2026)

**Loesung implementiert in app.js v2.4:**
- Auto-Refresh Timer (14 Min, 1 Min vor 15-Min-Ablauf)
- Mutex-Pattern gegen Race Conditions
- Dual-Auth: Cookie (primary) + localStorage (fallback)
- Graceful Session-Expiry mit Toast + Redirect

---

### ~~2. SuperAdmin Dashboard — KPI-Mapping~~ ✅ ERLEDIGT (28.02.2026)

### ~~3. SuperAdmin — Sidebar-Navigation~~ ✅ ERLEDIGT (28.02.2026)

### ~~4. SuperAdmin Route-Absicherung~~ ✅ ERLEDIGT (01.03.2026)

---

## ✅ ERLEDIGT — SuperAdmin-Seiten (Phase 7A)

---

### ~~5-14. SuperAdmin Seiten~~ ✅ ALLE ERLEDIGT
Kunden, WebApps, Vertraege, Credits, Revenue, Settings, Audit, Affiliates, Domains, DSGVO

---

## ✅ ERLEDIGT — KundenAdmin-Seiten (Phase 7B)

---

### ~~15-22. Admin Seiten~~ ✅ ALLE ERLEDIGT
Kurse, Webinare, VSLs, Analytics, Domains, Support, Legal, Digistore24

---

## ✅ ERLEDIGT — Member-Seiten

---

### ~~23-28. Member Seiten~~ ✅ ALLE ERLEDIGT
Webinar-Raum, VSL-Viewer, Kurs-Detail, Onboarding, Affiliate, Support-Tickets

---

## ✅ ERLEDIGT — Frontend-Bugs & Verbesserungen

---

### ~~29-32~~ ✅ ALLE ERLEDIGT
Admin Dashboard Mapping, Members Mapping, Register Fields, Dark Mode Flash

---

## ✅ ERLEDIGT — Zusaetzliche Features

---

### ★ ChatController v3.2 ✅
Multi-Provider, Smart-Pricing, Agent-Tool-Awareness

### ★ Admin ContentFlow ✅
### ★ Admin Skill Builder ✅
### ★ Admin Credits & Marge ✅
### ★ Admin API-Integrationen ✅
### ★ Admin Agent-Tools ✅
### ★ Admin KI-Generator ✅
### ★ Admin Booking ✅
### ★ Admin Settings (6 Tabs) ✅
### ★ SmartCRM ✅
### ★ SuperAdmin Providers ✅
### ★ Member Booking ✅
### ★ Profil ✅

### ★ 1:1 Coaching System ✅ (01.03.2026)
- Admin: `/admin/coaching` — Sessions erstellen, Chat, Notizen, Session beenden
- Member: `/coaching` — Sessions sehen, Chat mit Coach
- Datei: `coaching-room.js`

### ★ Gruppen-Coaching Live-Sessions ✅ (01.03.2026)
- **KI-Agent Multi-Provider** — Gemini/Claude/OpenAI pro Raum konfigurierbar
- **Voice Clone** — ElevenLabs, OpenAI TTS, Google TTS mit Voice Queue
- **User-Kontext Loading** — coach_memory pro Teilnehmer im System-Prompt
- **Admin-Moderation** — 3 Modi (Open, Hand-Raise, Moderated), Mute/Kick, Message Approval
- **Auto-Summary** — KI-Zusammenfassung bei Session-Ende
- **Hand-Raise Queue** — Position + Frage-Vorschau
- 6 neue DB-Tabellen, 15 neue API-Endpoints, 28 Controller gesamt
- Admin: `/admin/group-coaching` — Raeume erstellen, starten, live moderieren
- Member: `/group-coaching` — Raumliste + Live-Raum beitreten
- Dateien: `group-coaching-room.js`, `admin-group-coaching.js`, `GroupCoachingController.php`
- Migration: `008_group_coaching.sql`

---

## 🟢 OFFEN — Server & Deployment

---

### 33. Stripe Setup 🔴 OFFEN

- [ ] `STRIPE_SECRET_KEY` in `.env` eintragen
- [ ] `STRIPE_WEBHOOK_SECRET` in `.env` eintragen
- [ ] `php scripts/stripe-setup.php` ausfuehren
- [ ] Webhook in Stripe Dashboard: `https://glulando.de/api/webhooks/stripe`

---

### 34. Digistore24 Setup 🔴 OFFEN

- [ ] 3 Produkte anlegen (Starter €499, Pro €999, Enterprise €1.999)
- [ ] IPN-URL: `https://glulando.de/api/webhooks/digistore24`
- [ ] IPN-Passwort in `.env`

---

### 35. Cronjobs einrichten 🟡 OFFEN

- [ ] `sudo bash scripts/setup-crons.sh`
- [ ] `crontab -l` pruefen

---

### 36. SSL fuer Custom Domains 🟡 OFFEN

- [ ] `acme.sh` + Wildcard-Zertifikat
- [ ] Auto-SSL Script testen

---

### 37. Monitoring 🟡 OFFEN

- [ ] UptimeRobot fuer `/api/health` + `bridge.glulando.de/health`
- [ ] `APP_DEBUG=false`

---

### 38. DB-Schema Pruefung 🟡 OFFEN

- [ ] `users` Tabelle: `name` vs `first_name`/`last_name`
- [ ] `webapp_id` in TenantMiddleware

---

### 39. Deployment & Finaler Test 🔴 OFFEN

- [ ] `git pull` auf Server
- [ ] `mysql -u root glulando < migrations/008_group_coaching.sql`
- [ ] Cache-Bust v41 pruefen
- [ ] Auth-Flow, SuperAdmin, Admin, Member testen
- [ ] Gruppen-Coaching: Raum erstellen, live starten, beitreten, KI-Antwort testen

---

## 🔮 NACH LAUNCH (Phase 10+)

---

### 40. Remotion Video-Generierung
### 41. AutoPilot Mode
### 42. Buddy System
### 43. Success Pattern Recognition
### 44. Custom Skill Builder (Marketplace)
### ~~45. Voice-Clone & Voice-Input~~ ✅ Teilweise erledigt (Gruppen-Coaching Voice Clone)
### ~~46. Google TTS als 3. Voice-Provider~~ ✅ Erledigt (in GroupCoachingController)

---

## 📊 FORTSCHRITTS-REPORT

### Status-Uebersicht

| Kategorie | Gesamt | Erledigt | Offen | Status |
|-----------|--------|----------|-------|--------|
| Auth & Kritische Fixes | 4 | **4** | 0 | ✅ 100% |
| SuperAdmin-Seiten | 10 | **10** | 0 | ✅ 100% |
| KundenAdmin-Seiten | 8 | **8** | 0 | ✅ 100% |
| Member-Seiten | 6 | **6** | 0 | ✅ 100% |
| Frontend-Bugs | 4 | **4** | 0 | ✅ 100% |
| Bonus-Features | 16 | **16** | 0 | ✅ 100% |
| Server & Deployment | 7 | 0 | **7** | 🔴 0% |
| Nach Launch | 5 | 0 | **5** | 🔮 Roadmap |
| **GESAMT (ohne Roadmap)** | **55** | **48** | **7** | **87%** |

### Was noch fehlt (nur Server-Aufgaben):

```
#33  Stripe Setup              → 30 Min  🔴 BRAUCHT: Stripe-Keys
#34  Digistore24 Setup         → 30 Min  🔴 BRAUCHT: Digistore24-Zugang
#35  Cronjobs                  → 15 Min  🟡 Server SSH
#36  SSL Custom Domains        → 30 Min  🟡 Server SSH
#37  Monitoring                → 15 Min  🟡 UptimeRobot
#38  DB-Schema Pruefung        → 15 Min  🟡 Server SSH
#39  Deployment & Test         → 60 Min  🔴 Server SSH
─────────────────────────────────────────────
     GESAMT RESTAUFWAND:       ~3 Stunden
```

### Code-Architektur (aktuell v3.1.0)

```
Frontend JS-Dateien (21):
├── app.js (v2.4)              — Core SPA, Router, Auth, API
├── pages.js                   — Booking, Settings, Profile
├── member-pages.js            — Webinar, VSL, Kurs, Onboarding, Affiliate, Support
├── community-v2.js            — Community Feed v2
├── chat-v2.js                 — KI-Coach Chat v2
├── coaching-room.js           — 1:1 Coaching (Admin + Member)
├── group-coaching-room.js     — Gruppen-Coaching Raumliste + Live-Raum (Member) ← NEU
├── admin-editors.js           — Modal-Editoren
├── admin-ai-generator.js      — KI Content-Generator
├── admin-ai-integration.js    — AI Provider Config
├── admin-pages.js             — Admin-Seiten
├── admin-contentflow.js       — ContentFlow
├── admin-skills.js            — Skill Builder
├── admin-credits.js           — Credits & Marge
├── admin-integrations.js      — API-Integrationen
├── admin-agent-tools.js       — Agent-Tools + Prompt-Preview
├── admin-group-coaching.js    — Gruppen-Coaching Verwaltung + Moderation ← NEU
├── admin-patches.js           — UI Patches
├── settings-patches.js        — Settings-Patches
├── sidebar-patches.js (v9)    — Sidebar mit Coaching-Links ← UPDATED
├── superadmin-*.js (7)        — SA Module

Backend (67 Tabellen, 245+ Endpoints, 28 Controller):
├── GroupCoachingController.php ← NEU (15 Endpoints)
├── JWT Auth mit Cookie + localStorage
├── Multi-Tenant mit Subdomain-Resolution
├── Credit-System mit Margin-Protection
└── Multi-Provider AI (Gemini/Claude/OpenAI + Custom)
```

---

**Naechster Schritt:** Server-Deployment (`git pull` + Migration 008) + Stripe/Digistore24 Setup
**Geschaetzte Restzeit bis Launch-Ready:** ~3 Stunden
