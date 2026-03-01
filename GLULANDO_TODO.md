# 🔧 GLULANDO — TODO-Liste
## Stand: 01. März 2026

> Aktualisierter Abgleich: Dokumentation ↔ Backend ↔ Frontend ↔ Datenbank
> Ergebnis: **39 von 45 Punkten erledigt** — nur Server/Deployment-Tasks offen.

---

## ✅ ERLEDIGT — Auth & Token-System

| # | Thema | Status | Erledigt |
|---|-------|--------|----------|
| 1 | Auth Token-Refresh Mismatch | ✅ | Backend akzeptiert Cookie UND POST-Body. Frontend sendet beides (`credentials: 'include'` + Body). |
| 2 | SuperAdmin Dashboard KPI-Mapping | ✅ | `PageSADashboard` mappt korrekt auf `data.tenants.total`, `data.revenue.mrr` etc. |
| 3 | SuperAdmin Sidebar-Navigation | ✅ | Eigene Sektion: Plattform (Dashboard, Kunden, Verträge, Revenue, Credits), Support, System |
| 4 | SuperAdmin Route-Absicherung | ✅ | `{ superadmin: true }` Flag + Prüfung in `Router.resolve()` |

---

## ✅ ERLEDIGT — SuperAdmin-Seiten (Phase 7A)

| # | Seite | Route | Status |
|---|-------|-------|--------|
| 5 | Kunden-Verwaltung | `/superadmin/tenants` | ✅ Tabelle, Filter (Plan/Status), Suche, Kunden anlegen (Modal), Impersonieren, Sperren/Aktivieren |
| 6 | WebApp-Verwaltung | `/superadmin/webapps` | ✅ Tabelle mit Plan, Status, Members, Credits |
| 7 | Verträge & Compliance | `/superadmin/contracts` | ✅ Vertragsliste + Unsigned-Tenants Warnung |
| 8 | Credit-Übersicht | `/superadmin/credits` | ✅ KPIs, Farbcodierung, manuelle Anpassung mit Begründung |
| 9 | Revenue Dashboard | `/superadmin/revenue` | ✅ MRR/ARR/Gesamt + Transaktionsliste |
| 10 | System-Einstellungen | `/superadmin/settings` | ✅ Plattform-Config, Credit-Preise, Maintenance-Toggle, Plan-Übersicht (B2B Monatsabos) |
| 11 | Audit-Log | `/superadmin/audit` | ✅ Tabelle mit Pagination, Filter |
| 12 | Affiliates | `/superadmin/affiliates` | ✅ Tabelle, KPIs, Top-Ranking |
| 13 | Custom Domains | `/superadmin/domains` | ✅ DNS/SSL Status, Retry-Button |
| 14 | DSGVO-Verwaltung | `/superadmin/compliance` | ✅ Löschanfragen, Consent-Stats, Datenexport |
| — | Support-Center | `/superadmin/support` | ✅ Vollwertiges Ticket-System mit Voice-Input, Intern-Notizen, Zuweisung (KI/Mensch) |
| — | Launch-Check | `/superadmin/launch` | ✅ Readiness-Score, Kategorie-Checkliste, Go-Live Button |

---

## ✅ ERLEDIGT — Kunden-Admin-Seiten (Phase 7B)

| # | Seite | Route | Status |
|---|-------|-------|--------|
| 15 | Kurse verwalten | `/admin/courses` | ✅ CRUD, Video-Management, Publish-Toggle, Modal-Editor |
| 16 | Webinare verwalten | `/admin/webinars` | ✅ EverWebinar-Editor, alle Felder (CTA, Chat, Fake-Viewer, Offer) |
| 17 | VSLs verwalten | `/admin/vsls` | ✅ Conversion-Editor mit Design-Optionen, Countdown, Exit-Popup |
| 18 | Analytics | `/admin/analytics` | ✅ Sparkline-Charts (Member, Posts, Chat), Credit-Verbrauch pro Feature |
| 19 | Custom Domains | `/admin/domains` | ✅ CNAME-Anleitung, DNS-Verify, SSL-Status, max 2 Domains |
| 20 | Support-Verwaltung | `/admin/support` | ✅ Ticket-Tabelle, Status-Dropdowns, KPIs |
| 21 | Legal/Compliance | `/admin/legal` | ✅ Legal Pages CRUD, Consent-Übersicht, Tabs |
| — | Landing Pages | `/admin/landing-pages` | ✅ BONUS: Salespage, Opt-in, Funnel, VSL-Seite, Custom — mit Modal-Editor |

**Noch offen:**
| 22 | Digistore24-Tab in Settings | `/admin/settings` | ⬜ Tab "Digistore24" mit Vendor-ID, API-Key, Produkt-Mappings, IPN-Log fehlt noch |

---

## ✅ ERLEDIGT — Member-Seiten

| # | Seite | Route | Status |
|---|-------|-------|--------|
| 23 | Webinar-Raum | `/webinars/:id` | ✅ Video, Fake-Viewer, Live-Chat, CTA nach Delay, Offer-Box |
| 24 | VSL-Viewer | `/vsl/:id` | ✅ Fullscreen-Video, CTA-Delay, Countdown, Exit-Popup |
| 25 | Kurs-Detail | `/courses/:id` | ✅ Video-Player, Lektionsliste, Fortschritt, Mark-Complete |
| 26 | Onboarding-Flow | `/onboarding` | ✅ 3-Schritt-Flow (Business, Level, Quick-Win) |
| 27 | Affiliate-Dashboard | `/affiliate` | ✅ Registrierung, KPIs, Link-Kopie, Werbematerial |
| 28 | Support-Ticket Detail | `/support/:id` | ✅ Nachrichten-Thread, Antwort, Schließen, Rating |

---

## ✅ ERLEDIGT — Frontend-Bugs

| # | Bug | Status |
|---|-----|--------|
| 29 | Admin Dashboard falsches API-Mapping | ✅ `PageAdmin()` mappt korrekt auf `data.members.total` etc. |
| 30 | Admin Members falsches Feld-Mapping | ✅ `H.fullName()` handelt `name` und `first_name/last_name` |
| 31 | Register name-Handling | ✅ Frontend + Backend bauen `name` aus `first_name + last_name` zusammen |
| 32 | Dark Mode Flash beim Start | ✅ Inline-Script im `<head>` von `app.php` vorhanden |

---

## ✅ ERLEDIGT — Infrastruktur

| Thema | Status |
|-------|--------|
| bridge.glulando.de (MCP Bridge) | ✅ Live |
| GitHub MCP | ✅ Aktiv |
| Database MCP | ✅ Aktiv |
| Bunny.net MCP | ✅ Aktiv |
| Digistore24 MCP | ✅ Aktiv |
| Domains + SSL (*.glulando.de) | ✅ |
| Hostinger VPS | ✅ |
| CI/CD Pipeline (GitHub Actions → SSH → PM2) | ✅ |
| Pricing auf Monatsabos umgestellt | ✅ Starter €199, Pro €299, Business €399, Enterprise individuell |

---

## 🟠 OFFEN — Server & Deployment (vor Launch)

---

### 33. Stripe Setup

- [ ] `STRIPE_SECRET_KEY` in `.env` eintragen
- [ ] `STRIPE_WEBHOOK_SECRET` in `.env` eintragen
- [ ] `php scripts/stripe-setup.php` ausführen → Produkte + Preise anlegen
- [ ] Webhook in Stripe Dashboard registrieren: `https://glulando.de/api/webhooks/stripe`
- [ ] Event: `checkout.session.completed`

---

### 34. Digistore24 Setup

- [ ] 4 Produkte anlegen (Starter €199/Mo, Pro €299/Mo, Business €399/Mo, Enterprise individuell)
- [ ] IPN-URL: `https://glulando.de/api/webhooks/digistore24`
- [ ] IPN-Passwort in `.env` als `DIGISTORE_IPN_PASSWORD`
- [ ] Produkt-Mappings in DB eintragen
- [ ] Admin-Settings Tab "Digistore24" implementieren (TODO #22)

---

### 35. Cronjobs einrichten

- [ ] `sudo bash scripts/setup-crons.sh` ausführen
- [ ] Prüfen: `crontab -l` → 3 Jobs (stündlich, täglich, wöchentlich)
- [ ] Backup-Verzeichnis prüfen

---

### 36. SSL für Custom Domains

- [ ] `acme.sh` installieren (falls noch nicht vorhanden)
- [ ] Wildcard-Zertifikat für `*.glulando.de` verifizieren
- [ ] Auto-SSL Script für Custom Domains testen

---

### 37. Monitoring

- [ ] UptimeRobot: `https://glulando.de/api/health`
- [ ] UptimeRobot: `https://bridge.glulando.de/health`
- [ ] Error-Logging: PHP error_log Pfad prüfen
- [ ] `APP_DEBUG=false` in Produktion sicherstellen

---

### 38. DB-Schema Prüfung

- [ ] `users` Tabelle: Prüfen ob `first_name` + `last_name` Spalten existieren (Backend referenziert sie)
- [ ] `users` Tabelle: `status` Spalte prüfen
- [ ] TenantMiddleware: `webapp_id` in `$GLOBALS` — korrekt gesetzt?

---

## 🔮 NACH LAUNCH (Q2-Q3 2026)

| # | Feature | Priorität |
|---|---------|-----------|
| 39 | Remotion Video-Generierung | 🟡 |
| 40 | AutoPilot Mode (autonome KI-Tasks) | 🟡 |
| 41 | Buddy System (Member-Matching) | 🟢 |
| 42 | Success Pattern Recognition | 🟢 |
| 43 | Custom Skill Builder (Chat-Interview) | 🟡 |
| 44 | Voice-Clone & Voice-Input (ElevenLabs) | 🟡 |
| 45 | Google TTS als 3. Voice-Provider | 🟢 |

---

## 📊 ZUSAMMENFASSUNG

| Kategorie | Gesamt | Erledigt | Offen |
|-----------|--------|----------|-------|
| Auth & Routing (kritisch) | 4 | ✅ 4 | 0 |
| SuperAdmin-Seiten | 12 | ✅ 12 | 0 |
| Admin-Seiten | 8 | ✅ 7 | 1 (Digistore-Tab) |
| Member-Seiten | 6 | ✅ 6 | 0 |
| Frontend-Bugs | 4 | ✅ 4 | 0 |
| Server/Deployment | 6 | 0 | ⬜ 6 |
| Nach Launch | 7 | — | 🔮 7 |
| **GESAMT** | **47** | **33** | **7 vor Launch** |

---

## 🏗️ VERBLEIBENDE SCHRITTE BIS LAUNCH

```
Schritt 1: DB-Schema Prüfung (first_name Spalten)        → 15 Min
Schritt 2: Stripe Setup (Keys + Webhook + Produkte)       → 1 Std
Schritt 3: Digistore24 Setup (Produkte + IPN)             → 30 Min
Schritt 4: Admin-Settings Digistore24-Tab                  → 30 Min
Schritt 5: Cronjobs + Monitoring                           → 30 Min
Schritt 6: SSL Custom Domains testen                       → 15 Min
Schritt 7: APP_DEBUG=false + Error-Logging                 → 10 Min
Schritt 8: Finaler Test aller Flows                        → 2 Std

Geschätzte Restzeit: ~5-6 Stunden
```
