# 🔧 GLULANDO — TODO-Liste
## Stand: 01. März 2026 — Update #8

> Plattform: **v2.8.0** | API: **v1.9.0** | Cache-Bust: **v28**
> Alle 5 Settings-Tabs funktional | 19 Controller | 215+ Endpoints | 54 DB-Tabellen

---

## ✅ KOMPLETT ERLEDIGT

### Phase D.1 — Kritische Integration
| ✅ | AiService v2, ChatController v2, Admin Settings Endpoints, /chat/models |

### Phase D.2 — Content-Editors + Upload
| ✅ | UploadController (Lokal+Bunny), Kurs/Webinar/VSL Modals, /admin/ Prefix Fix |

### Phase D.3 — Settings komplett (alle 5 Tabs)
| ✅ | KI-Agent Tab: Provider, Modell, Persona, Prompt, Limit |
| ✅ | API-Keys Tab: 16 Felder inkl. Bunny, Stripe, Digistore, Mailjet, ElevenLabs |
| ✅ | Branding Tab: Name, Farbe, Logo-Upload |
| ✅ | Notifications Tab: 4 Toggle-Schalter → /admin/settings/notifications |
| ✅ | Credits Tab: Preis/Credit + Gratis-Credits → /admin/settings/credits |

### Phase D.4 — Launch-Blocker Backend
| ✅ | #50 Credit-Preise Backend: AdminSettingsExtraController → webapps Tabelle |
| ✅ | #51 Notifications Backend: AdminSettingsExtraController → webapps Tabelle |
| ⬜ | #52 Upload-Ordner auf Server (SSH) |
| ⬜ | #53 Stripe Webhook registrieren (SSH) |

### DB-Migration (01.03.2026)
```sql
ALTER TABLE webapps ADD COLUMN credit_price_per_unit DECIMAL(10,4) DEFAULT 0.1500;
ALTER TABLE webapps ADD COLUMN free_credits_on_signup INT DEFAULT 10;
ALTER TABLE webapps ADD COLUMN notify_new_member TINYINT(1) DEFAULT 1;
ALTER TABLE webapps ADD COLUMN notify_new_ticket TINYINT(1) DEFAULT 1;
ALTER TABLE webapps ADD COLUMN notify_low_credits TINYINT(1) DEFAULT 1;
ALTER TABLE webapps ADD COLUMN notify_weekly_report TINYINT(1) DEFAULT 0;
```

### Frontend — 30+ Seiten | Backend — 19 Controller, 215+ Endpoints

---

## 🟡 OFFEN — Nächste Umsetzung

### Prio 2: Kernfeatures

| # | Feature | Aufwand | Status |
|---|---------|---------|--------|
| 54 | **ContentFlow Admin-UI** | 4h | Backend ✅, Frontend → JETZT |
| 55 | **Custom Skill Builder** | 8h | Konzept ✅, SkillController ✅, Frontend ❌ |
| 56 | **ElevenLabs Voice Clone Flow** | 4h | Key speicherbar ✅, Flow ❌ |
| 57 | **1:1 Coaching Video-Räume** | 8h | Booking ✅, Video-Room ❌ |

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
| 52 | Upload-Ordner (mkdir + Nginx) | ⬜ |
| 53 | Stripe Webhook URL eintragen | ⬜ |

---

## 📁 Datei-Architektur

```
src/controllers/ (19 Dateien)
├── AdminSettingsExtraController.php  (NEU — Credits + Notifications)
├── ChatController.php, AiService.php (KI-Chat)
├── CustomerAdminController.php       (Settings: General, AI, API-Keys)
├── UploadController.php              (Bild + Video Upload)
├── SkillController.php               (Custom Skills CRUD)
├── CreditSettingsController.php      (Credit Packages CRUD)
└── ... 13 weitere Controller

public/assets/js/ (11 Dateien)
├── app.js              (~300)  Core: Router, API, Auth, Layout
├── pages.js            (~250)  Public + Member pages
├── member-pages.js     (~300)  Member-spezifisch
├── admin-editors.js    (~200)  Modals: Kurs/Webinar/VSL
├── admin-pages.js      (~480)  Admin Tabellen + Settings
├── admin-contentflow.js(~250)  ContentFlow Admin
├── admin-patches.js    (~110)  Button-Overrides
├── settings-patches.js (~250)  Erweiterte Settings (5 Tabs)
├── sidebar-patches.js  (~150)  Sidebar-Navigation
├── superadmin-pages.js (~250)  SuperAdmin
└── superadmin-dashboard-v2.js (~200)
```

## 📊 ZUSAMMENFASSUNG

| Kategorie | Status |
|-----------|--------|
| Frontend Seiten | 30/30 ✅ |
| Backend Controller | 19/19 ✅ |
| DB-Tabellen | 54 ✅ |
| Settings Tabs | 5/5 ✅ |
| Content Editors | 3/3 ✅ |
| Launch-Blocker (Code) | 2/2 ✅ |
| Server-Setup (SSH) | 0/8 ⬜ |
| Kernfeatures | 0/4 🟡 |
| Post-Launch | 0/6 🔮 |
