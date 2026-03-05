# 🔧 GLULANDO — TODO-Liste (aktualisiert)
## Stand: 05. März 2026

> Abgleich aus Code-Review aller JS-Dateien, Controller und DB-Schema.
> Viele Punkte der alten TODO waren bereits erledigt.

---

## ✅ ERLEDIGT (aus alter TODO — bereits im Code)

| # | Thema | Status |
|---|-------|--------|
| 1 | Auth Token-Refresh (Cookie + Body Dual) | ✅ app.js v2.8 |
| 2 | SuperAdmin Dashboard KPI-Mapping | ✅ superadmin-dashboard-v2.js v3.0 |
| 3 | SuperAdmin Sidebar-Navigation | ✅ app.js + sidebar-patches.js |
| 4 | Admin Dashboard KPI-Mapping | ✅ app.js PageAdmin() |
| 5 | DB-Schema: first_name + last_name Spalten | ✅ users-Tabelle hat beides |
| 6 | Admin Members Feld-Mapping | ✅ admin-members-v2.js |
| 7 | SuperAdmin Tenants-Seite | ✅ superadmin-tenants.js |
| 8 | SuperAdmin Audit-Log | ✅ missing-routes-patch.js |
| 9 | SuperAdmin Settings | ✅ superadmin-settings.js |
| 10 | SuperAdmin Support-Center | ✅ superadmin-support.js |
| 11 | SuperAdmin Revenue/Credits | ✅ superadmin-finance.js |
| 12 | SuperAdmin Provider-Katalog | ✅ superadmin-providers.js |
| 13 | SuperAdmin Tutorial-Videos | ✅ superadmin-tutorial-videos.js |
| 14 | Admin Settings (General, API, AI, Email, Booking, Digistore) | ✅ pages.js |
| 15 | Admin Kurse (CRUD) | ✅ admin-editors.js + admin-course-editor-v2.js |
| 16 | Admin Webinare (CRUD) | ✅ admin-editors.js |
| 17 | Admin VSLs (CRUD) | ✅ admin-editors.js |
| 18 | Admin Landing Pages | ✅ admin-feature-pages.js |
| 19 | Admin Booking/Termine | ✅ pages.js PageAdminBooking |
| 20 | Admin Credits & Marge | ✅ admin-credits.js |
| 21 | Admin Integrations | ✅ admin-integrations.js |
| 22 | Admin Members v2 (Detail, Signup-Tracking) | ✅ admin-members-v2.js |
| 23 | Admin Support | ✅ admin-support.js |
| 24 | Admin RAG/Wissensdatenbank | ✅ admin-rag.js |
| 25 | Admin Skills | ✅ admin-skills.js |
| 26 | Admin Agent-Tools | ✅ admin-agent-tools.js |
| 27 | Admin Gamification | ✅ admin-gamification.js |
| 28 | Admin ContentFlow | ✅ admin-contentflow.js |
| 29 | Admin Group-Coaching | ✅ admin-group-coaching.js |
| 30 | Admin Plan & Upgrade | ✅ admin-plan.js |
| 31 | Admin Quizzes | ✅ admin-quizzes.js |
| 32 | Admin Stripe Products | ✅ admin-stripe-products.js |
| 33 | Member: Dashboard | ✅ app.js |
| 34 | Member: KI-Chat | ✅ chat-v2.js |
| 35 | Member: Community Feed | ✅ community-v2.js |
| 36 | Member: Kurse (Übersicht + Detail) | ✅ missing-routes-patch.js + member-pages.js |
| 37 | Member: Webinare (Liste + Raum) | ✅ member-pages.js |
| 38 | Member: VSL-Viewer | ✅ member-pages.js |
| 39 | Member: Credits | ✅ app.js |
| 40 | Member: Support (Liste + Detail) | ✅ app.js + member-pages.js |
| 41 | Member: Onboarding-Flow | ✅ member-pages.js |
| 42 | Member: Affiliate | ✅ member-pages.js |
| 43 | Member: Profil | ✅ missing-routes-patch.js |
| 44 | Member: ContentFlow | ✅ app.js |
| 45 | Member: SmartCRM | ✅ app.js |
| 46 | Member: Booking | ✅ pages.js |
| 47 | Member: Assets | ✅ member-assets.js |
| 48 | Member: Rewards | ✅ admin-gamification.js (Member-View) |
| 49 | Member: Quiz | ✅ member-quiz.js |
| 50 | Member: Coaching (1:1 + Group) | ✅ coaching-room.js + group-coaching-room.js |
| 51 | Public: Booking-Seite | ✅ pages.js |
| 52 | Public: Registration | ✅ registration-pages.js |
| 53 | Public: Landing Pages | ✅ public-landing.js |

---

## 🔴 OFFEN — Server-Konfiguration (vor Launch)

### S1. Stripe Setup
- [ ] `STRIPE_SECRET_KEY` in `.env` eintragen
- [ ] `STRIPE_WEBHOOK_SECRET` in `.env` eintragen
- [ ] Webhook registrieren: `https://glulando.de/api/webhooks/stripe`
- [ ] Events: `checkout.session.completed`, `customer.subscription.*`, `invoice.payment_failed`
- **Geschätzt:** 30 Min

### S2. Digistore24 IPN
- [ ] IPN-URL in Digistore24 Dashboard eintragen: `https://glulando.de/api/webhooks/digistore24`
- [ ] Test-IPN senden und verifizieren
- **Geschätzt:** 15 Min

### S3. Cronjobs einrichten
- [ ] Tägliche Nurture-E-Mails (Engagement-Check)
- [ ] Credit-Warnungen (Balance < Threshold)
- [ ] Stündliche Booking-Reminder
- [ ] Wöchentliche Subscription-Checks
- [ ] Automatisierte MySQL-Backups (`mysqldump`)
- **Geschätzt:** 45 Min

### S4. Monitoring
- [ ] UptimeRobot: `https://glulando.de/api/health`
- [ ] UptimeRobot: `https://bridge.glulando.de/health`
- [ ] PHP Error-Log Pfad verifizieren (`/var/log/php8.5-fpm.log`)
- [ ] `APP_DEBUG=false` in Produktion setzen
- **Geschätzt:** 15 Min

### S5. Finaler Deployment-Test
- [ ] Alle Auth-Flows testen (Register, Login, Refresh, Forgot, Reset)
- [ ] Admin-Signup mit Subdomain testen
- [ ] Wildcard-SSL auf neuer Subdomain verifizieren
- [ ] Credit-Kauf-Flow (Stripe Checkout → Webhook → Balance)
- [ ] Kurs-Zugang nach Kauf
- [ ] E-Mail-Versand (Welcome, Reset, Reminder)
- **Geschätzt:** 2 Std

---

## 🟡 OFFEN — Kleinere Code-Verbesserungen

### C1. SuperAdmin: Contracts/Verträge Seite
- Backend: `ComplianceController` existiert
- Frontend: Route `/superadmin/contracts` in Sidebar, aber **keine Page-Funktion** gefunden
- **Geschätzt:** 45 Min

### C2. SuperAdmin: Custom Domains Seite
- Backend: `CustomDomainController` existiert
- Frontend: Route `/superadmin/domains` fehlt vermutlich
- **Geschätzt:** 30 Min

### C3. SuperAdmin: DSGVO/Compliance Seite
- Backend: `ComplianceController` mit Löschanfragen + Consent-Stats
- Frontend: Route `/superadmin/compliance` fehlt vermutlich
- **Geschätzt:** 30 Min

### C4. Admin: Analytics Seite
- Route `/admin/analytics` in Sidebar, aber Page-Funktion unklar
- **Geschätzt:** 45 Min

### C5. Admin: Domains Seite
- Route `/admin/domains` in Sidebar
- Backend: `CustomDomainController` existiert
- Frontend: Page-Funktion prüfen
- **Geschätzt:** 30 Min

### C6. Admin: Legal/DSGVO Seite
- Route `/admin/legal` in Sidebar
- Frontend: Page-Funktion prüfen
- **Geschätzt:** 30 Min

---

## 🟢 OPTIONAL — Nice-to-have (nach Launch)

### N1. Admin Onboarding (Plattform-Tour + Quick-Start)
- Spec: `ADMIN_QUICKSTART.md` (Flying Box, 11 Tour-Steps, 8 QS-Steps)
- Noch nicht implementiert
- **Geschätzt:** 4-6 Std

### N2. Push Notifications
- Backend: `minishlink/web-push`, VAPID Keys
- Service Worker pro Subdomain
- **Geschätzt:** 3-4 Std

### N3. Remotion Video-Generierung
### N4. AutoPilot Mode
### N5. Buddy System
### N6. Success Pattern Recognition
### N7. Custom Skill Builder (Chat-Interview)
### N8. Voice-Clone & Voice-Input (ElevenLabs)
### N9. Google TTS als 3. Voice-Provider

---

## 📊 ZUSAMMENFASSUNG

| Kategorie | Anzahl | Status |
|-----------|--------|--------|
| Feature-Seiten (Frontend + Backend) | 53 | ✅ Alle erledigt |
| Server-Konfiguration | 5 | 🔴 Offen (~4 Std) |
| Kleinere Code-Verbesserungen | 6 | 🟡 Offen (~3.5 Std) |
| Nice-to-have (Post-Launch) | 9 | 🟢 Q2-Q3 2026 |

**Plattform-Completion: ~94%**
**Verbleibende Arbeit bis Launch: ~7.5 Stunden**

---

## 🏗️ EMPFOHLENE LAUNCH-REIHENFOLGE

```
1. Stripe Setup (.env + Webhook)              → 30 Min
2. Digistore24 IPN                             → 15 Min
3. Cronjobs einrichten                         → 45 Min
4. Monitoring (UptimeRobot)                    → 15 Min
5. Fehlende SA-Seiten (C1-C3)                  → 1.5 Std
6. Admin-Seiten prüfen (C4-C6)                → 1.5 Std
7. Finaler Test aller Flows                    → 2 Std
```
