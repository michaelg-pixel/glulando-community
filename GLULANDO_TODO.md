# 🔧 GLULANDO — TODO-Liste
## Stand: 01. März 2026 — Update #7

> Plattform-Version: **v2.5.0** | API: **v1.7.0** | Cache-Bust: **v25**
> Alle Frontend-Seiten implementiert (30+ Seiten)
> Content-Editors, Upload-System, Settings komplett erweitert
> Admin-CRUD Bugfix: Alle Endpoints nutzen /admin/ Prefix

---

## ✅ KOMPLETT ERLEDIGT

### Phase D.1 — Kritische Integration

| # | Was | Commits | Dateien |
|---|-----|---------|---------|
| ✅ | AiService v2: Per-WebApp API-Keys, OpenAI, resolveModel() | 2245a05 | AiService.php |
| ✅ | ChatController v2: Admin-Prompt, Provider-Routing, Daily Limit | b31a50c | ChatController.php |
| ✅ | Admin Settings: Korrekte Endpoints (/settings/ai, /api-keys, /general) | 5eaea87 | admin-pages.js |
| ✅ | Route /chat/models + API v1.6.0 | 1ef9f91 | api.php |

### Phase D.2 — Content-Editors + Upload

| # | Was | Commits | Dateien |
|---|-----|---------|---------|
| ✅ | UploadController: Bild + Video, Lokal + Bunny CDN | 1945550 | UploadController.php |
| ✅ | Upload Routes: POST /admin/upload/image + /media | ca94b3b | api.php (v1.7.0) |
| ✅ | Kurs-Editor Modal: Videos sortieren, Thumbnail Upload | 3507d84 | admin-editors.js v2 |
| ✅ | Webinar-Editor Modal: Video-URL, CTA, Typ, Dauer | 3507d84 | admin-editors.js v2 |
| ✅ | VSL-Editor Modal: Headline, Video, CTA, Countdown, Farben | 3507d84 | admin-editors.js v2 |
| ✅ | **Bugfix:** Alle CRUD-Calls mit /admin/ Prefix | 3507d84 | admin-editors.js v2 |
| ✅ | **Bugfix:** Toggle/Delete Buttons /admin/ Prefix | b5dfc44 | admin-patches.js v2 |
| ✅ | Edit-Buttons für Kurs-Tabelle | b5dfc44 | admin-patches.js v2 |

### Phase D.3 — Settings komplett

| # | Was | Commits | Dateien |
|---|-----|---------|---------|
| ✅ | Logo Upload: Button + Vorschau im Branding-Tab | 5b767d9 | settings-patches.js v2 |
| ✅ | ElevenLabs Voice-ID Feld | 5b767d9 | settings-patches.js v2 |
| ✅ | Bunny Library-ID + CDN-URL Felder | 5b767d9 | settings-patches.js v2 |
| ✅ | Stripe: Publishable Key + Webhook Secret | 5b767d9 | settings-patches.js v2 |
| ✅ | Digistore24: Vendor-ID, API-Key, IPN-Password | 5b767d9 | settings-patches.js v2 |
| ✅ | Mailjet: API-Key + Secret | 5b767d9 | settings-patches.js v2 |
| ✅ | Save-Handler: Sammelt ALLE key-* Felder automatisch | 5b767d9 | settings-patches.js v2 |
| ✅ | Section Breaks: Digistore24 + E-Mail visuell getrennt | 5b767d9 | settings-patches.js v2 |

### Frontend — 30+ Seiten (alle Sessions)

**SuperAdmin (12):** Dashboard v2, Tenants, WebApps, Contracts, Credits, Revenue, Settings, Audit, Affiliates, Domains, Compliance, Launch

**Admin (11):** Dashboard, Members, Courses, Webinars, VSLs, Analytics, Support, Domains, Legal, Settings (5 Tabs), Booking (2 Tabs)

**Member (17):** Dashboard, Chat, Feed, Courses, Course-Detail, Credits, Support, Support-Detail, Content, CRM, Webinar-Raum, VSL-Viewer, Webinare, Onboarding, Affiliate, Booking, Profil

**Öffentlich (4):** Login, Register, Booking Public, 404

### Backend — 18 Controller, 207+ Endpoints, 54 DB-Tabellen

---

## 🟡 OFFEN — Nächste Umsetzung

### Prio 1: Launch-Blocker

| # | Task | Aufwand | Status |
|---|------|---------|--------|
| 50 | Credit-Preise Settings Tab Backend | 1h | ⬜ |
| 51 | Benachrichtigungs-Settings Tab Backend | 1h | ⬜ |
| 52 | Upload-Ordner auf Server erstellen | 5min | ⬜ SSH |
| 53 | Stripe Webhook registrieren | 15min | ⬜ SSH |

### Prio 2: Kernfeatures

| # | Feature | Aufwand | Beschrieben in | Status |
|---|---------|---------|----------------|--------|
| 54 | **ContentFlow Admin-UI** | 4h | CONTENTFLOW.md | Backend ✅, Frontend ❌ |
| 55 | **Custom Skill Builder** | 8h | CUSTOM_SKILL_BUILDER.md | Konzept ✅, Code ❌ |
| 56 | **ElevenLabs Voice Clone Flow** | 4h | — | Key speicherbar ✅, Flow ❌ |
| 57 | **1:1 Coaching Video-Räume** | 8h | — | Booking ✅, Video-Room ❌ |

### Prio 3: Post-Launch

| # | Feature | Beschrieben in |
|---|---------|----------------|
| 58 | Auto-Pilot Mode | AUTO_PILOT_MODE.md |
| 59 | Smart CRM Admin-UI | SMARTCRM.md |
| 60 | Success Pattern Recognition | SUCCESS_PATTERN_RECOGNITION.md |
| 61 | Buddy System | BUDDY_SYSTEM.md |
| 62 | Remotion Video | REMOTION.md |
| 63 | Competitive Domination | COMPETITIVE_DOMINATION.md |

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
| Content Editors + Bugfix | 8/8 | 0 |
| Upload System | 1/1 | 0 |
| Settings komplett | 16/16 Keys | 0 |
| Launch-Blocker | 0/4 | 4 |
| Kernfeatures | 0/4 | 4 |
| Server-Setup | 0/6 | 6 |
| Post-Launch | 0/6 | 6 |
| **GESAMT** | **~135 Tasks** | **~20 offen** |

---

## 📁 Datei-Architektur

```
public/assets/js/
├── app.js              (~300)  Core: Router, API, Auth, Layout
├── pages.js            (~250)  Public + Member pages
├── member-pages.js     (~300)  Member-spezifisch (Chat, Feed, Kurse)
├── admin-editors.js    (~200)  Modals: Kurs/Webinar/VSL Editor + Upload-Helper
├── admin-pages.js      (~300)  Admin Tabellen + Dashboards + Settings
├── admin-patches.js    (~110)  Button-Overrides, Edit-Buttons, /admin/ Fix
├── settings-patches.js (~160)  Erweiterte Settings: Logo, Bunny, Stripe, Digistore
├── superadmin-pages.js (~250)  SuperAdmin 12 Seiten
└── superadmin-extras.js(~200)  SuperAdmin Contracts, Compliance, Launch
```

### Lade-Reihenfolge (app.php)
1. app.js → 2. pages.js → 3. member-pages.js → 4. admin-editors.js → 5. admin-pages.js → 6. admin-patches.js → 7. settings-patches.js → 8. superadmin-pages.js → 9. superadmin-extras.js
