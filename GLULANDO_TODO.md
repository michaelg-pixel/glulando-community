# 🔧 GLULANDO — TODO-Liste
## Stand: 01. März 2026 — Update #6

> Plattform-Version: **v2.5.0** | API: **v1.7.0** | Cache-Bust: **v25**
> Alle Frontend-Seiten implementiert (30+ Seiten)
> Content-Editors, Upload-System, Settings komplett erweitert

---

## ✅ KOMPLETT ERLEDIGT (Session 01.03.2026)

### Kritische Integration — Phase D.1

| # | Was | Commits | Dateien |
|---|-----|---------|---------|
| ✅ | AiService v2: Per-WebApp API-Keys, OpenAI, resolveModel() | 2245a05 | AiService.php |
| ✅ | ChatController v2: Admin-Prompt, Provider-Routing, Daily Limit | b31a50c | ChatController.php |
| ✅ | Admin Settings: Korrekte Endpoints (/settings/ai, /api-keys, /general) | 5eaea87 | admin-pages.js |
| ✅ | Route /chat/models + API v1.6.0 | 1ef9f91 | api.php |

### Content-Editors + Upload — Phase D.2

| # | Was | Commits | Dateien |
|---|-----|---------|---------|
| ✅ | UploadController: Bild + Video, Lokal + Bunny CDN | 1945550 | UploadController.php |
| ✅ | Upload Routes: POST /admin/upload/image + /media | ca94b3b | api.php (v1.7.0) |
| ✅ | Kurs-Editor Modal: Videos sortieren, Thumbnail Upload | b797e31 | admin-editors.js |
| ✅ | Webinar-Editor Modal: Video-URL, CTA, Typ, Dauer | b797e31 | admin-editors.js |
| ✅ | VSL-Editor Modal: Headline, Video, CTA, Countdown, Farben | b797e31 | admin-editors.js |
| ✅ | Button-Patches: Modals statt prompt(), /admin/ Prefix | b5dfc44 | admin-patches.js |
| ✅ | Logo Upload: Button + Vorschau im Branding-Tab | 5b767d9 | settings-patches.js |
| ✅ | ElevenLabs Voice-ID Feld | 5b767d9 | settings-patches.js |
| ✅ | Bunny Library-ID + CDN-URL Felder | 5b767d9 | settings-patches.js |
| ✅ | Stripe: Publishable Key + Webhook Secret | 5b767d9 | settings-patches.js |
| ✅ | Digistore24: Vendor-ID + API-Key + IPN-Password | 5b767d9 | settings-patches.js |
| ✅ | Mailjet: API-Key + Secret | 5b767d9 | settings-patches.js |
| ✅ | Code-Regeln dokumentiert (JS <300, PHP <400 Zeilen) | cea8635 | CODE_RULES.md |
| ✅ | ADMIN_SYSTEM_STATUS.md v3 — Vollständiger Status | d7f2a54 | ADMIN_SYSTEM_STATUS.md |

---

## ✅ ERLEDIGT — Vorherige Sessions

### Frontend — 30+ Seiten alle implementiert

**SuperAdmin (12):** Dashboard v2, Tenants, WebApps, Contracts, Credits, Revenue, Settings, Audit, Affiliates, Domains, Compliance, Launch

**Admin (11):** Dashboard, Members, Courses, Webinars, VSLs, Analytics, Support, Domains, Legal, Settings (5 Tabs), Booking (2 Tabs)

**Member (17):** Dashboard, Chat, Feed, Courses, Course-Detail, Credits, Support, Support-Detail, Content, CRM, Webinar-Raum, VSL-Viewer, Webinare, Onboarding, Affiliate, Booking, Profil

**Öffentlich (4):** Login, Register, Booking Public, 404

### Backend — 18 Controller, 207+ Endpoints, 54 DB-Tabellen

### Infrastruktur — MCP Bridge, Deploy-Script, Route-Guards, Auth

---

## 🟡 OFFEN — Nächste Umsetzung

### Prio 1: Launch-Blocker (kleine Tasks)

| # | Task | Aufwand | Was fehlt |
|---|------|---------|-----------|
| 50 | Credit-Preise Backend | 1h | Endpoint für /admin/settings#credits Tab → webapp_credit_pricing Tabelle |
| 51 | Benachrichtigungen Backend | 1h | Endpoint für /admin/settings#notif Tab → webapp_notification_settings |
| 52 | Upload-Ordner auf Server | 5min | mkdir + Nginx-Config für /uploads/ |
| 53 | Stripe Webhook registrieren | 15min | .env Keys + Dashboard URL |

### Prio 2: Kernfeatures für Differenzierung

| # | Feature | Aufwand | Beschrieben in | Status |
|---|---------|---------|----------------|--------|
| 54 | **ContentFlow Admin-UI** | 4h | CONTENTFLOW.md | Backend ✅, Frontend ❌ |
| 55 | **Custom Skill Builder** | 8h | CUSTOM_SKILL_BUILDER.md | Konzept ✅, Code ❌ |
| 56 | **ElevenLabs Voice Clone** | 4h | — | Key speicherbar ✅, Flow ❌ |
| 57 | **1:1 Coaching-Räume** | 8h | — | Booking ✅, Video-Room ❌ |

### Prio 3: Erweiterte Features (Post-Launch)

| # | Feature | Aufwand | Beschrieben in |
|---|---------|---------|----------------|
| 58 | Auto-Pilot Mode | Groß | AUTO_PILOT_MODE.md |
| 59 | Smart CRM Admin-UI | Mittel | SMARTCRM.md |
| 60 | Success Pattern Recognition | Mittel | SUCCESS_PATTERN_RECOGNITION.md |
| 61 | Buddy System | Mittel | BUDDY_SYSTEM.md |
| 62 | Remotion Video | Groß | REMOTION.md |
| 63 | Competitive Domination | Groß | COMPETITIVE_DOMINATION.md |

---

## 🟢 Server-Setup (SSH nötig)

| # | Task | Status |
|---|------|--------|
| 33 | Stripe Setup (.env + Dashboard Webhook) | ⬜ |
| 34 | Digistore24 Setup (Produkte + IPN) | ⬜ |
| 35 | Cronjobs (stündlich/täglich/wöchentlich) | ⬜ |
| 36 | SSL für Custom Domains (acme.sh) | ⬜ |
| 37 | Production Mode (APP_DEBUG=false) | ⬜ |
| 38 | Go-Live Checkliste (User-Flow Test) | ⬜ |

---

## 📊 ZUSAMMENFASSUNG

| Kategorie | Erledigt | Offen |
|-----------|----------|-------|
| Frontend Seiten | 30/30 | 0 |
| Backend Controller | 18/18 | 0 |
| DB-Tabellen | 54 | 0 |
| Integration Fixes | 4/4 | 0 |
| Content Editors | 3/3 | 0 |
| Upload System | 1/1 | 0 |
| Settings komplett | 16/16 Keys | 0 |
| Launch-Blocker | 0/4 | 4 |
| Kernfeatures | 0/4 | 4 |
| Server-Setup | 0/6 | 6 |
| Post-Launch | 0/6 | 6 |
| **GESAMT** | **~130 Tasks** | **~20 offen** |

### 🚀 Nächster Schritt
→ git pull → Launch-Blocker (#50-53) → ContentFlow Admin-UI (#54) → Custom Skill Builder (#55)
