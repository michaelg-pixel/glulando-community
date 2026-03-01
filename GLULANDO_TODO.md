# 🔧 GLULANDO — Vollständige TODO-Liste
## Stand: 01. März 2026 (aktualisiert)

> Dieses Dokument listet ALLE Punkte auf, mit aktuellem Status.
> Letztes Update: 01.03.2026 — Auth-Fix, ChatController v3.2, Vollständiger Frontend-Audit

---

## ✅ ERLEDIGT — Kritische Fixes

---

### ~~1. Auth & Token-System — Refresh-Mismatch~~ ✅ ERLEDIGT (01.03.2026)

**Lösung implementiert in app.js v2.4 (Commit `0312018`):**
- Auto-Refresh Timer (14 Min, 1 Min vor 15-Min-Ablauf)
- Mutex-Pattern (`API._refreshing`) gegen Race Conditions
- Dual-Auth: Cookie (primary, `credentials: 'include'`) + localStorage (fallback)
- Graceful Session-Expiry mit Toast-Warnung + Redirect
- Visibility-Refresh: Token erneuern wenn Tab wieder aktiv wird
- Proper Cleanup: `clearTimer()` + `clearState()` bei Logout

**Dateien:** `public/assets/js/app.js`

---

### ~~2. SuperAdmin Dashboard — KPI-Mapping~~ ✅ ERLEDIGT (28.02.2026)

**Lösung:** `superadmin-dashboard-v2.js` — Komplett neues Dashboard mit korrektem API-Mapping.
KPI-Grid, Revenue, Engagement, Quick-Actions, System-Status.

**Dateien:** `public/assets/js/superadmin-dashboard-v2.js`

---

### ~~3. SuperAdmin — Sidebar-Navigation~~ ✅ ERLEDIGT (28.02.2026)

**Lösung:** `superadmin-core.js` — Eigene Sidebar-Sektion mit allen 10+ SuperAdmin-Links.
Rolle-basierte Anzeige (nur `role=superadmin`).

**Dateien:** `public/assets/js/superadmin-core.js`, `public/assets/js/sidebar-patches.js`

---

### ~~4. SuperAdmin Route-Absicherung~~ ✅ ERLEDIGT (01.03.2026)

**Lösung:** `Router.resolve()` prüft jetzt `matched.superadmin` separat.
Toast-Feedback bei unauthorisiertem Zugriff + Redirect zu rollenspezifischer Home.

**Dateien:** `public/assets/js/app.js` → `Router.resolve()`

---

## ✅ ERLEDIGT — SuperAdmin-Seiten (Phase 7A)

---

### ~~5. SuperAdmin → Kunden-Verwaltung~~ ✅ ERLEDIGT
Route: `/superadmin/tenants` | Datei: `superadmin-tenants.js`
Tabelle, Filter, Suche, Detail-Modal, Sperren/Reaktivieren/Impersonieren

### ~~6. SuperAdmin → WebApp-Verwaltung~~ ✅ ERLEDIGT
Route: `/superadmin/webapps` | Datei: `superadmin-tenants.js`
Tabelle, Feature-Flag-Toggles, Filter, Pagination

### ~~7. SuperAdmin → Verträge & Compliance~~ ✅ ERLEDIGT
Route: `/superadmin/contracts` | Datei: `superadmin-finance.js`
Vertrags-Tabelle, Tenants ohne Vertrag, Erinnerung senden

### ~~8. SuperAdmin → Credit-Übersicht~~ ✅ ERLEDIGT
Route: `/superadmin/credits` | Datei: `superadmin-finance.js`
KPI-Kacheln, Farbcodierung, Manuelles Anpassen mit Modal

### ~~9. SuperAdmin → Revenue Dashboard~~ ✅ ERLEDIGT
Route: `/superadmin/revenue` | Datei: `superadmin-finance.js`
MRR/ARR/Lifetime KPIs, Transaktions-Tabelle, Manuelle Aktivierung

### ~~10. SuperAdmin → System-Einstellungen~~ ✅ ERLEDIGT
Route: `/superadmin/settings` | Datei: `superadmin-settings.js`
Platform-Settings, Maintenance-Mode, TOS-Verwaltung

### ~~11. SuperAdmin → Audit-Log~~ ✅ ERLEDIGT
Route: `/superadmin/audit` | Datei: `superadmin-settings.js`
Tabelle mit Pagination, Filter nach Action/Entity

### ~~12. SuperAdmin → Affiliates~~ ✅ ERLEDIGT
Route: `/superadmin/affiliates` | Datei: `superadmin-settings.js`
Tabelle, Top-10, Werbematerial-Upload, Aktivieren/Deaktivieren

### ~~13. SuperAdmin → Custom Domains~~ ✅ ERLEDIGT
Route: `/superadmin/domains` | Datei: `superadmin-settings.js`
Alle Domains, SSL-Status, Retry-Button

### ~~14. SuperAdmin → DSGVO-Verwaltung~~ ✅ ERLEDIGT
Route: `/superadmin/compliance` | Datei: `superadmin-settings.js`
Löschanfragen, Consent-Stats, Datenexport-Trigger

---

## ✅ ERLEDIGT — KundenAdmin-Seiten (Phase 7B)

---

### ~~15. Admin → Kurse verwalten~~ ✅ ERLEDIGT
Route: `/admin/courses` | Datei: `admin-pages.js` + `admin-patches.js`
CRUD, Publish-Toggle, Modal-Editoren via `admin-editors.js`

### ~~16. Admin → Webinare verwalten~~ ✅ ERLEDIGT
Route: `/admin/webinars` | Datei: `admin-pages.js` + `admin-patches.js`
CRUD, Status (upcoming/live/ended), EverWebinar-Optionen

### ~~17. Admin → VSL verwalten~~ ✅ ERLEDIGT
Route: `/admin/vsls` | Datei: `admin-pages.js` + `admin-patches.js`
CRUD, CTA-Config, Design, Publish-Toggle

### ~~18. Admin → Analytics~~ ✅ ERLEDIGT
Route: `/admin/analytics` | Datei: `admin-pages.js`
Sparkline-Charts, Credit-Verbrauch pro Feature

### ~~19. Admin → Custom Domains~~ ✅ ERLEDIGT
Route: `/admin/domains` | Datei: `admin-pages.js`
Domain-Liste, DNS-Verify, CNAME-Anleitung, SSL-Status

### ~~20. Admin → Support-Verwaltung~~ ✅ ERLEDIGT
Route: `/admin/support` | Datei: `admin-pages.js`
Ticket-Tabelle, KPI-Kacheln, Status-Dropdown

### ~~21. Admin → Legal/Compliance~~ ✅ ERLEDIGT
Route: `/admin/legal` | Datei: `admin-pages.js`
Legal-Pages Editor, Consent-Übersicht (Tabs)

### ~~22. Admin → Digistore24-Einstellungen~~ ✅ ERLEDIGT
Route: `/admin/settings#digistore` | Datei: `pages.js`
Vollständiger Tab: Vendor-ID, API-Key, IPN-Passwort, Produkt-Mappings, IPN-Log

---

## ✅ ERLEDIGT — Member-Seiten

---

### ~~23. Webinar-Raum~~ ✅ ERLEDIGT
Route: `/webinars/:id` | Datei: `member-pages.js`
Video-Player, Fake-Viewer-Counter, Live-Chat, CTA-Timer, Angebots-Box

### ~~24. VSL-Viewer~~ ✅ ERLEDIGT
Route: `/vsl/:id` | Datei: `member-pages.js`
Fullscreen-Layout, CTA-Delay, Countdown, Exit-Popup, Custom-Design

### ~~25. Kurs-Detail~~ ✅ ERLEDIGT
Route: `/courses/:id` | Datei: `member-pages.js`
Video-Liste, Player, Fortschrittsbalken, Mark-Complete

### ~~26. Onboarding-Flow~~ ✅ ERLEDIGT
Route: `/onboarding` | Datei: `member-pages.js`
3-Step-Flow (Business, Level, Quick-Win), Progress-Dots, Auto-Complete

### ~~27. Affiliate-Dashboard~~ ✅ ERLEDIGT
Route: `/affiliate` | Datei: `member-pages.js`
KPIs, Link-Generator, Registrierung, Werbematerial, 30-Tage Stats

### ~~28. Support-Ticket Detail~~ ✅ ERLEDIGT
Route: `/support/:id` | Datei: `member-pages.js`
Nachrichten-Thread, Reply, Close, Rating (⭐1-5)

---

## ✅ ERLEDIGT — Frontend-Bugs & Verbesserungen

---

### ~~29. Admin Dashboard — API-Mapping~~ ✅ ERLEDIGT
Korrektes Mapping an `CustomerAdminController::dashboard()` in `admin-pages.js`

### ~~30. Admin Members — Feld-Mapping~~ ✅ ERLEDIGT
`CustomerAdminController` liefert korrekte Felder, Frontend passt

### ~~31. Register — first_name/last_name~~ ✅ ERLEDIGT
Auth-System akzeptiert `name` oder `first_name`+`last_name`

### ~~32. Dark Mode — Kein Flash~~ ✅ ERLEDIGT
Inline-Script im `<head>` von `app.php` verhindert weißen Flash:
```html
<script>if(localStorage.getItem('gl_dark')==='1'){document.documentElement.classList.add('dark');...}</script>
```

---

## ✅ ERLEDIGT — Zusätzliche Features (über Original-TODO hinaus)

---

### ★ ChatController v3.2 — Systemoffene API-Integration ✅ (01.03.2026)
- Multi-Provider: 15 Katalog-APIs + unbegrenzt Custom-APIs pro Admin
- Smart-Pricing: Automatische Credit-Berechnung mit Margen-Schutz
- Agent-Tool-Awareness: Integration mit `agent_tools` Tabelle
- Datei: `src/controllers/ChatController.php`

### ★ Admin ContentFlow ✅
Route: `/admin/content` | Datei: `admin-contentflow.js`
Content-Kalender, KI-Ideen, AI-Caption, Scheduling, Publishing

### ★ Admin Skill Builder ✅
Route: `/admin/skills` | Datei: `admin-skills.js`
Skill CRUD, Templates, Interview-Flow, Analytics, Gap-Analysis

### ★ Admin Credits & Marge ✅
Route: `/admin/credits` | Datei: `admin-credits.js`
Credit-Pakete, Kostenübersicht, Margen-Kalkulator, Provider-Übersicht

### ★ Admin API-Integrationen ✅
Route: `/admin/integrations` | Datei: `admin-integrations.js`
Katalog (15 Provider), Custom-APIs, Test-Buttons, Funktions-Explorer

### ★ Admin Agent-Tools ✅
Route: `/admin/agent-tools` | Datei: `admin-agent-tools.js`
KI-Analyse von APIs, Tool-CRUD, Prompt-Preview pro Agent

### ★ Admin KI-Generator ✅
Route: Modals via Admin-Seiten | Datei: `admin-ai-generator.js`
Webinar/Kurs/VSL/Landing-Page/Email per KI generieren

### ★ Admin Booking ✅
Route: `/admin/booking` | Datei: `pages.js`
Termin-Verwaltung, Status-Aktionen (bestätigen/absagen)

### ★ Admin Settings (6 Tabs) ✅
Route: `/admin/settings` | Datei: `pages.js` + `settings-patches.js`
Allgemein, API-Keys (verschlüsselt), KI-Agent, E-Mail, Booking, Digistore24

### ★ SmartCRM ✅
Route: `/crm` | Datei: `admin-contentflow.js` (o.ä.)
Lead-Management, Pipeline, Activities, AI-Score, AI-Email

### ★ SuperAdmin Providers ✅
Route: `/superadmin/providers` | Datei: `superadmin-providers.js`
Provider-Status, Kosten-Übersicht, Performance-Tracking

### ★ Member Booking ✅
Route: `/booking` + `/booking/:slug` | Datei: `pages.js`
Eigene Termine sehen, Öffentliche Buchungsseite

### ★ Profil ✅
Route: `/profile` | Datei: `pages.js`
Profil-Edit, Passwort ändern, DSGVO-Export, Löschanfrage

---

## 🟢 OFFEN — Server & Deployment

---

### 33. Stripe Setup 🔴 OFFEN

- [ ] `STRIPE_SECRET_KEY` in `.env` eintragen
- [ ] `STRIPE_WEBHOOK_SECRET` in `.env` eintragen
- [ ] `php scripts/stripe-setup.php` ausführen → Produkte + Preise anlegen
- [ ] Webhook in Stripe Dashboard: `https://glulando.de/api/webhooks/stripe`
- [ ] Events: `checkout.session.completed`, `customer.subscription.updated`

**Geschätzt:** 30 Min (Server-Zugang nötig)

---

### 34. Digistore24 Setup 🔴 OFFEN

- [ ] 3 Produkte in Digistore24 anlegen (Starter €499, Pro €999, Enterprise €1.999)
- [ ] IPN-URL: `https://glulando.de/api/webhooks/digistore24`
- [ ] IPN-Passwort in `.env` als `DIGISTORE_IPN_PASSWORD`
- [ ] Produkt-Mappings über Admin-UI eintragen

**Geschätzt:** 30 Min (Digistore24-Zugang nötig)

---

### 35. Cronjobs einrichten 🟡 OFFEN

- [ ] `sudo bash scripts/setup-crons.sh` ausführen
- [ ] Prüfen: `crontab -l` → 3 Jobs (stündlich, täglich, wöchentlich)
- [ ] Backup-Verzeichnis prüfen

**Geschätzt:** 15 Min

---

### 36. SSL für Custom Domains 🟡 OFFEN

- [ ] `acme.sh` installieren (falls nicht vorhanden)
- [ ] Wildcard-Zertifikat für `*.glulando.de`
- [ ] Auto-SSL Script für Custom Domains testen

**Geschätzt:** 30 Min

---

### 37. Monitoring 🟡 OFFEN

- [ ] UptimeRobot: `https://glulando.de/api/health`
- [ ] UptimeRobot: `https://bridge.glulando.de/health`
- [ ] Error-Logging: PHP error_log Pfad prüfen
- [ ] `APP_DEBUG=false` in Produktion sicherstellen

**Geschätzt:** 15 Min

---

### 38. DB-Schema Prüfung 🟡 OFFEN

- [ ] `users` Tabelle: Prüfen ob `first_name`/`last_name` oder `name` — Controller ggf. anpassen
- [ ] `users` Tabelle: `status` Spalte prüfen (wird referenziert)
- [ ] `webapp_id` in `$GLOBALS` — TenantMiddleware Verifikation

**Geschätzt:** 15 Min

---

### 39. Deployment & Finaler Test 🔴 OFFEN

- [ ] `git pull` auf Produktionsserver
- [ ] Cache-Bust prüfen (v38 laden)
- [ ] Auth-Flow testen (Login → 15 Min → Auto-Refresh)
- [ ] SuperAdmin-Dashboard aufrufen
- [ ] Admin-Settings alle Tabs prüfen
- [ ] Member-Seiten stichprobenartig testen
- [ ] API Health-Check: `curl https://glulando.de/api/health`

**Geschätzt:** 1 Std

---

## 🔮 NACH LAUNCH (Phase 10+)

---

### 40. Remotion Video-Generierung
- Remotion.dev Integration für automatische Video-Erstellung

### 41. AutoPilot Mode
- KI führt Business-Tasks autonom aus

### 42. Buddy System
- Matching von Members basierend auf Nische/Level

### 43. Success Pattern Recognition
- KI erkennt Erfolgsmuster in Member-Daten

### 44. Custom Skill Builder (erweitert)
- Marketplace für Skill-Templates

### 45. Voice-Clone & Voice-Input
- ElevenLabs Voice-Clone, Spracheingabe im Chat

### 46. Google TTS als 3. Voice-Provider
- Günstigere Alternative zu ElevenLabs

---

## 📊 FORTSCHRITTS-REPORT

### Status-Übersicht

| Kategorie | Gesamt | Erledigt | Offen | Status |
|-----------|--------|----------|-------|--------|
| Auth & Kritische Fixes | 4 | **4** | 0 | ✅ 100% |
| SuperAdmin-Seiten | 10 | **10** | 0 | ✅ 100% |
| KundenAdmin-Seiten | 8 | **8** | 0 | ✅ 100% |
| Member-Seiten | 6 | **6** | 0 | ✅ 100% |
| Frontend-Bugs | 4 | **4** | 0 | ✅ 100% |
| Bonus-Features | 14 | **14** | 0 | ✅ 100% |
| Server & Deployment | 7 | 0 | **7** | 🔴 0% |
| Nach Launch | 7 | 0 | **7** | 🔮 Roadmap |
| **GESAMT (ohne Roadmap)** | **53** | **46** | **7** | **87%** |

### Was noch fehlt (nur Server-Aufgaben):

```
#33  Stripe Setup              → 30 Min  🔴 BRAUCHT: Stripe-Keys
#34  Digistore24 Setup         → 30 Min  🔴 BRAUCHT: Digistore24-Zugang
#35  Cronjobs                  → 15 Min  🟡 Server SSH
#36  SSL Custom Domains        → 30 Min  🟡 Server SSH
#37  Monitoring                → 15 Min  🟡 UptimeRobot Account
#38  DB-Schema Prüfung         → 15 Min  🟡 Server SSH
#39  Deployment & Test         → 60 Min  🔴 Server SSH
─────────────────────────────────────────────
     GESAMT RESTAUFWAND:       ~3 Stunden
```

### Code-Architektur (aktuell)

```
Frontend JS-Dateien (19):
├── app.js (v2.4)              — Core SPA, Router, Auth, API
├── pages.js                   — Booking, Settings, Profile, Webinare
├── member-pages.js            — Webinar-Raum, VSL, Kurs, Onboarding, Affiliate, Support
├── admin-editors.js           — Modal-Editoren (Kurs/Webinar/VSL/Landing)
├── admin-ai-generator.js      — KI Content-Generator
├── admin-ai-integration.js    — AI Provider Config
├── admin-pages.js             — Alle Admin-Seiten (Kurse, Webinare, VSL, Analytics, etc.)
├── admin-contentflow.js       — ContentFlow Kalender
├── admin-skills.js            — Skill Builder
├── admin-credits.js           — Credits & Marge
├── admin-integrations.js      — API-Integrationen (Katalog + Custom)
├── admin-agent-tools.js       — Agent-Tools + Prompt-Preview
├── admin-patches.js           — CRUD-Button-Fixes
├── settings-patches.js        — Settings-Tab-Erweiterungen
├── sidebar-patches.js         — Sidebar-Link-Injektionen
├── superadmin-core.js         — SA Shell, Sidebar, Launch-Checklist
├── superadmin-dashboard-v2.js — SA Dashboard KPIs
├── superadmin-tenants.js      — SA Tenants + WebApps
├── superadmin-finance.js      — SA Contracts, Credits, Revenue
├── superadmin-support.js      — SA Support-Tickets
├── superadmin-settings.js     — SA Settings, Audit, Affiliates, Domains, Compliance
└── superadmin-providers.js    — SA Provider-Verwaltung

Backend (52 Tabellen, 207+ Endpoints):
├── 31 Controller
├── JWT Auth mit Cookie + localStorage
├── Multi-Tenant mit Subdomain-Resolution
├── Credit-System mit Margin-Protection
└── Multi-Provider AI (Gemini/Claude/OpenAI + Custom)
```

---

**Nächster Schritt:** Server-Deployment (`git pull`) + Stripe/Digistore24 Setup + Finaler Test
**Geschätzte Restzeit bis Launch-Ready:** ~3 Stunden
