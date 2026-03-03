# 🔧 GLULANDO — TODO-Liste (aktualisiert)
## Stand: 03. März 2026

> Abgleich: Commits, JS-Dateien, app.js, admin-pages.js
> ✅ = implementiert und verifiziert | ❌ = offen | ⚠️ = unklar / zu prüfen

---

## ✅ ERLEDIGT — Auth & Core

| # | Punkt | Nachweis |
|---|-------|----------|
| 1 | Auth Token-Refresh (Cookie + localStorage Dual-Auth) | app.js v2.8 — `scheduleRefresh()`, `credentials:'include'` |
| 3 | SuperAdmin Sidebar — vollständige Navigation | app.js `Layout.shell()` — alle 7A-Menüpunkte vorhanden |
| 4 | SuperAdmin Route-Absicherung (`superadmin`-Flag) | app.js `Router.resolve()` — `matched.superadmin` check |
| 29 | Admin Dashboard KPI-Mapping | app.js `PageAdmin` — nutzt `data?.members?.total` etc. |
| 31 | Register `first_name`/`last_name` → `name` | app.js `Auth.register()` — joined zu `payload.name` |
| 32 | Dark Mode Flash beim Start | app.js Boot — `body.classList.add('dark')` vor SPA-Init |

---

## ✅ ERLEDIGT — SuperAdmin-Seiten (Phase 7A)

| # | Seite | Datei |
|---|-------|-------|
| 2 | Dashboard KPI | `superadmin-dashboard-v2.js` |
| 5 | Kunden-Verwaltung `/superadmin/tenants` | `superadmin-tenants.js` |
| 9 | Revenue Dashboard `/superadmin/revenue` | `superadmin-finance.js` |
| 10 | System-Einstellungen `/superadmin/settings` | `superadmin-settings.js` |
| 13 | Provider-Katalog `/superadmin/providers` | `superadmin-providers.js` |
| 14 | Support-Center `/superadmin/support` | `superadmin-support.js` |
| — | Tutorial Videos `/superadmin/tutorial-videos` | `superadmin-tutorial-videos.js` |

---

## ✅ ERLEDIGT — Admin-Seiten (Phase 7B)

| # | Seite | Datei |
|---|-------|-------|
| 15 | Kurse `/admin/courses` | `admin-pages.js` → `PageAdminCourses` |
| 16 | Webinare `/admin/webinars` | `admin-pages.js` → `PageAdminWebinars` |
| 17 | VSLs `/admin/vsls` | `admin-pages.js` → `PageAdminVSLs` |
| 18 | Analytics `/admin/analytics` | `admin-pages.js` → `PageAdminAnalytics` |
| 19 | Custom Domains `/admin/domains` | `admin-pages.js` → `PageAdminDomains` |
| 20 | Support-Verwaltung `/admin/support` | `admin-pages.js` + `admin-support.js` |
| 21 | Legal/DSGVO `/admin/legal` | `admin-pages.js` → `PageAdminLegal` |
| 30 | Members v2 `/admin/members` | `admin-members-v2.js` |
| — | AI-Integration `/admin/ai` | `admin-ai-integration.js` |
| — | RAG-Wissensbasis `/admin/rag` | `admin-rag.js` |
| — | Gamification `/admin/gamification` | `admin-gamification.js` |
| — | Group Coaching `/admin/group-coaching` | `admin-group-coaching.js` |
| — | Credits `/admin/credits` | `admin-credits.js` + `admin-credit-packages.js` |
| — | Integrations `/admin/integrations` | `admin-integrations.js` |
| — | Landing Pages `/admin/landing-pages` | `admin-pages.js` → `PageAdminLandingPages` |

---

## ✅ ERLEDIGT — Member-Seiten

| # | Seite | Datei |
|---|-------|-------|
| 28 | Support Ticket Detail `/support/:id` | `member-support.js` |
| — | Chat v2 (erweitert) | `chat-v2.js` |
| — | Community v2 (erweitert) | `community-v2.js` |
| — | Quiz | `member-quiz.js` |
| — | Coaching Room | `coaching-room.js` + `group-coaching-room.js` |
| — | Admin-Signup + Member-Register | `registration-pages.js` |

---

## ❌ NOCH OFFEN — SuperAdmin-Seiten

### 6. SuperAdmin → WebApp-Verwaltung (`/superadmin/webapps`)
Kein `superadmin-webapps.js` vorhanden.

**Benötigt:**
- Tabelle: Alle WebApps (Name, Subdomain, Tenant, Plan, Status, Members, Credits)
- Feature-Flag Panel: Toggle-Switches pro WebApp
- Filter nach Status, Plan + Pagination

**Route:** `Router.add('/superadmin/webapps', PageSuperAdminWebApps, { auth: true, superadmin: true })`

---

### 7. SuperAdmin → Verträge (`/superadmin/contracts`)
Kein `superadmin-contracts.js` vorhanden.

**Benötigt:**
- Tabelle: Alle Verträge (Tenant, Typ, Version, Signiert am)
- Warnung: Tenants ohne Vertrag
- Button: Erinnerung senden

**Route:** `Router.add('/superadmin/contracts', PageSuperAdminContracts, { auth: true, superadmin: true })`

---

### 8. SuperAdmin → Credit-Übersicht (`/superadmin/credits`)
Kein `superadmin-credits.js` vorhanden. (Nicht zu verwechseln mit `admin-credits.js`)

**Benötigt:**
- KPI: Gesamt-Balance, Low-Credit-WebApps, Zero-Credit-WebApps
- Tabelle mit Farbcodierung (<50 gelb, =0 rot)
- Modal: Credits manuell anpassen (Amount + Begründung)

**Route:** `Router.add('/superadmin/credits', PageSuperAdminCredits, { auth: true, superadmin: true })`

---

### 11. SuperAdmin → Audit-Log (`/superadmin/audit`)
Kein `superadmin-audit.js` vorhanden.

**Benötigt:**
- Tabelle: Datum, Admin, Aktion, Entity, Details
- Filter + Pagination

**Route:** `Router.add('/superadmin/audit', PageSuperAdminAudit, { auth: true, superadmin: true })`

---

### 12. SuperAdmin → Affiliates (`/superadmin/affiliates`)
Kein `superadmin-affiliates.js` vorhanden.

**Benötigt:**
- Tabelle: Affiliates (Name, Code, Clicks, Conversions, Earnings, Status)
- Top-10 Ranking + Werbematerial-Upload

**Route:** `Router.add('/superadmin/affiliates', PageSuperAdminAffiliates, { auth: true, superadmin: true })`

---

## ⚠️ ZU PRÜFEN — Member-Seiten

Die folgenden Seiten könnten in `member-pages.js` oder `pages.js` bereits implementiert sein — nicht verifiziert:

| # | Seite | Status |
|---|-------|--------|
| 23 | Webinar-Raum `/webinars/:id` | ⚠️ Prüfen in `member-pages.js` |
| 24 | VSL-Viewer `/vsl/:id` | ⚠️ Prüfen in `member-pages.js` |
| 25 | Kurs-Detail `/courses/:id` | ⚠️ Prüfen in `member-pages.js` |
| 26 | Onboarding-Flow `/onboarding` | ⚠️ Prüfen in `member-pages.js` |
| 27 | Affiliate-Dashboard `/affiliate` | ⚠️ Prüfen in `member-pages.js` |

---

## ⚠️ ZU PRÜFEN — Admin

| # | Punkt | Status |
|---|-------|--------|
| 22 | Digistore24-Tab in Admin-Einstellungen | ⚠️ Prüfen in `pages.js` PageAdminSettings |

---

## 🔴 SERVER & DEPLOYMENT — Noch offen

### 33. Stripe Setup
- [ ] `STRIPE_SECRET_KEY` + `STRIPE_WEBHOOK_SECRET` in `.env`
- [ ] `php scripts/stripe-setup.php` ausführen
- [ ] Webhook in Stripe Dashboard: `https://glulando.de/api/webhooks/stripe`

### 34. Digistore24 Setup
- [ ] 3 Produkte anlegen (Starter €499, Pro €999, Enterprise €1.999)
- [ ] IPN-URL: `https://glulando.de/api/webhooks/digistore24`
- [ ] IPN-Passwort in `.env` als `DIGISTORE_IPN_PASSWORD`

### 35. Cronjobs
- [ ] `sudo bash scripts/setup-crons.sh`
- [ ] Prüfen: `crontab -l` → 3 Jobs (stündlich, täglich, wöchentlich)

### 37. Monitoring
- [ ] UptimeRobot: `https://glulando.de/api/health`
- [ ] UptimeRobot: `https://bridge.glulando.de/health`
- [ ] `APP_DEBUG=false` in Produktion

### 38. DB-Schema Anpassungen
- [ ] `users` Tabelle: `first_name` + `last_name` Spalten prüfen/hinzufügen
- [ ] `users` Tabelle: `status` Spalte prüfen

---

## 🔮 NACH LAUNCH (Phase 10+)

| # | Feature |
|---|---------|
| 39 | Remotion Video-Generierung |
| 40 | AutoPilot Mode |
| 41 | Buddy System |
| 42 | Success Pattern Recognition |
| 43 | Custom Skill Builder |
| 44 | Voice-Clone & Voice-Input (ElevenLabs) |
| 45 | Google TTS als 3. Voice-Provider |

---

## 📊 ZUSAMMENFASSUNG

| Kategorie | Gesamt | Erledigt | Offen |
|-----------|--------|----------|-------|
| Auth & Core | 6 | ✅ 6 | 0 |
| SuperAdmin-Seiten | 11 | ✅ 6 | ❌ 5 |
| Admin-Seiten | 15+ | ✅ 15 | 0 |
| Member-Seiten | 8+ | ✅ 4 | ⚠️ 5 prüfen |
| Server/Deployment | 6 | ✅ 1 (SSL) | ❌ 5 |
| DB-Anpassungen | 2 | — | ❌ 2 |
| **GESAMT** | ~45 | **~32 erledigt** | **~13 offen** |

---

## 🏗️ EMPFOHLENE REIHENFOLGE (verbleibend)

```
1. Member-Seiten prüfen (member-pages.js lesen)         → 15 Min
2. SuperAdmin WebApps-Seite                              → 45 Min
3. SuperAdmin Contracts-Seite                            → 30 Min
4. SuperAdmin Credits-Seite (superadmin)                 → 30 Min
5. SuperAdmin Audit-Log                                  → 30 Min
6. SuperAdmin Affiliates                                 → 45 Min
7. Stripe Setup                                          → 60 Min
8. Digistore24 Setup                                     → 30 Min
9. Cronjobs + Monitoring                                 → 30 Min
10. DB-Schema Prüfung + ggf. Migration                   → 20 Min

Geschätzte Restzeit bis Launch-ready: ~6 Stunden
```
