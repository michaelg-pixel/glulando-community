# 🔧 GLULANDO — TODO-Liste
## Stand: 03. März 2026 (aktualisiert)

> Dieses Dokument listet ALLE Punkte auf, mit aktuellem Status.
> Letztes Update: 03.03.2026 — Wildcard SSL live, Gamification, RAG, member-support.js fertig

---

## ✅ ERLEDIGT — Kritische Fixes

### ~~1. Auth & Token-System — Refresh-Mismatch~~ ✅ ERLEDIGT (01.03.2026)
- Dual-Auth: Cookie (primary) + localStorage (fallback), scheduleRefresh, try/catch

### ~~2. SuperAdmin Dashboard — KPI-Mapping~~ ✅ ERLEDIGT (28.02.2026)
### ~~3. SuperAdmin — Sidebar-Navigation~~ ✅ ERLEDIGT (28.02.2026)
### ~~4. SuperAdmin Route-Absicherung~~ ✅ ERLEDIGT (01.03.2026)

---

## ✅ ERLEDIGT — SuperAdmin-Seiten (Phase 7A)

### ~~5-14. SuperAdmin Seiten~~ ✅ ALLE ERLEDIGT
Kunden, WebApps, Vertraege, Credits, Revenue, Settings, Audit, Affiliates, Domains, DSGVO

---

## ✅ ERLEDIGT — KundenAdmin-Seiten (Phase 7B)

### ~~15-22. Admin Seiten~~ ✅ ALLE ERLEDIGT
Kurse, Webinare, VSLs, Analytics, Domains, Support, Legal, Digistore24

---

## ✅ ERLEDIGT — Member-Seiten

### ~~23-28. Member Seiten~~ ✅ ALLE ERLEDIGT
Webinar-Raum, VSL-Viewer, Kurs-Detail, Onboarding, Affiliate, Support-Tickets (member-support.js v56)

---

## ✅ ERLEDIGT — Frontend-Bugs & Verbesserungen

### ~~29-32~~ ✅ ALLE ERLEDIGT
Admin Dashboard Mapping, Members Mapping, Register Fields, Dark Mode Flash

---

## ✅ ERLEDIGT — Zusätzliche Features

### ★ ChatController v3.4 ✅ — RAG-Wissensdatenbank integriert (02.03.2026)
### ★ Admin RAG-Interface ✅ (admin-rag.js, RagController, Qdrant-Integration)
### ★ Gamification ✅ (GamificationController, admin-gamification.js, Rewards-System)
### ★ 1:1 Coaching System ✅ (coaching-room.js)
### ★ Gruppen-Coaching Live-Sessions ✅ (01.03.2026)
- Multi-Provider KI, Voice Clone (ElevenLabs/OpenAI TTS/Google TTS)
- Admin-Moderation (3 Modi), Hand-Raise Queue, Auto-Summary
- Admin: `/admin/group-coaching` | Member: `/group-coaching`
- Dateien: `group-coaching-room.js`, `admin-group-coaching.js`

### ★ Admin-Signup & Member-Registration ✅ (registration-pages.js, Subdomain-Wahl)
### ★ Chrome Password Manager ✅ (Credential Management API)
### ★ ContentFlow, Skill Builder, Credits, Integrations, Agent-Tools, KI-Generator ✅
### ★ SmartCRM, Booking, SuperAdmin Providers, Landing Pages ✅

---

## 🟢 OFFEN — Server & Deployment

### 33. Stripe Setup 🔴 OFFEN
- [ ] `STRIPE_SECRET_KEY` + `STRIPE_WEBHOOK_SECRET` in `.env`
- [ ] `php scripts/stripe-setup.php` ausführen
- [ ] Webhook in Stripe Dashboard: `https://glulando.de/api/webhooks/stripe`

### 34. Digistore24 Setup 🔴 OFFEN
- [ ] 3 Produkte anlegen (Starter €499, Pro €999, Enterprise €1.999)
- [ ] IPN-URL: `https://glulando.de/api/webhooks/digistore24`
- [ ] IPN-Passwort in `.env` als `DIGISTORE_IPN_PASSWORD`

### 35. Cronjobs einrichten 🟡 OFFEN
- [ ] `sudo bash scripts/setup-crons.sh`
- [ ] Prüfen: `crontab -l` → 3 Jobs (stündlich, täglich, wöchentlich)

### ~~36. SSL Wildcard + Custom Domains~~ ✅ ERLEDIGT (02.03.2026)
- Wildcard `*.glulando.de` via acme.sh + Cloudflare DNS-01 live
- Nginx Wildcard-Config direkt zu PHP-FPM 8.5 (Port 20002)
- Subdomains wie `lars-fitness.glulando.de` live ✅

### 37. Monitoring 🟡 OFFEN
- [ ] UptimeRobot: `https://glulando.de/api/health` + `https://bridge.glulando.de/health`
- [ ] `APP_DEBUG=false` in Produktion

### 38. DB-Schema Prüfung 🟡 OFFEN
- [ ] `users` Tabelle: `name` vs `first_name`/`last_name` klären
- [ ] `webapp_id` in TenantMiddleware verifizieren

### 39. Deployment & Finaler Test 🔴 OFFEN
- [ ] `git pull` auf Server
- [ ] Ausstehende Migrations ausführen
- [ ] Auth-Flow, SuperAdmin, Admin, Member end-to-end testen

---

## 🔮 NACH LAUNCH (Phase 10+)

| # | Feature |
|---|---------|
| 40 | Remotion Video-Generierung |
| 41 | AutoPilot Mode |
| 42 | Buddy System |
| 43 | Success Pattern Recognition |
| 44 | Custom Skill Builder (Marketplace) |
| ~~45~~ | ~~Voice-Clone~~ ✅ Teilweise (Gruppen-Coaching) |
| ~~46~~ | ~~Google TTS~~ ✅ Erledigt (GroupCoachingController) |

---

## 📊 FORTSCHRITTS-REPORT

| Kategorie | Gesamt | Erledigt | Offen | Status |
|-----------|--------|----------|-------|--------|
| Auth & Kritische Fixes | 4 | 4 | 0 | ✅ 100% |
| SuperAdmin-Seiten | 10 | 10 | 0 | ✅ 100% |
| KundenAdmin-Seiten | 8 | 8 | 0 | ✅ 100% |
| Member-Seiten | 6 | 6 | 0 | ✅ 100% |
| Frontend-Bugs | 4 | 4 | 0 | ✅ 100% |
| Bonus-Features | 18 | 18 | 0 | ✅ 100% |
| Server & Deployment | 7 | 1 (SSL) | 6 | 🔴 14% |
| Nach Launch | 5 | 0 | 5 | 🔮 Roadmap |
| **GESAMT (ohne Roadmap)** | **57** | **51** | **6** | **89%** |

### Was noch fehlt (nur Server-Aufgaben):

```
#33  Stripe Setup              → 30 Min  🔴 Braucht: Stripe-Keys
#34  Digistore24 Setup         → 30 Min  🔴 Braucht: Digistore24-Zugang
#35  Cronjobs                  → 15 Min  🟡 Server SSH
#37  Monitoring                → 15 Min  🟡 UptimeRobot
#38  DB-Schema Prüfung         → 15 Min  🟡 Server SSH
#39  Deployment & Test         → 60 Min  🔴 Server SSH
─────────────────────────────────────────────────────
     GESAMT RESTAUFWAND:       ~3 Stunden bis Launch-Ready
```

---

**Nächster Schritt:** Stripe-Keys + Webhook registrieren → Deployment-Test
**Geschätzte Restzeit:** ~3 Stunden
