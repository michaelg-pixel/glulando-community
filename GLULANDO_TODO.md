# 🔧 GLULANDO — TODO-Liste
## Stand: 28. Februar 2026 — Update #5 (FINAL)

> Alle Frontend-Seiten sind implementiert (30+ Seiten).
> Plattform-Version: **v1.5.0** | Cache-Bust: **1800**

---

## ✅ KOMPLETT ERLEDIGT

### Frontend — SuperAdmin (11 Seiten) → `superadmin-pages.js`
| # | Seite | Route | Status |
|---|-------|-------|--------|
| ✅ | Dashboard | `/superadmin` | KPI-Mapping, Charts |
| ✅ | Kunden (Tenants) | `/superadmin/tenants` | Tabelle, Erstellen, Upgrade-Warnung |
| ✅ | WebApps | `/superadmin/webapps` | Übersicht, Status-Filter |
| ✅ | Verträge | `/superadmin/contracts` | Tabelle, Detail |
| ✅ | Credits | `/superadmin/credits` | Pakete, Transaktionen |
| ✅ | Revenue | `/superadmin/revenue` | MRR, Umsatz-Charts |
| ✅ | Affiliates | `/superadmin/affiliates` | Tabelle, Top-10, Status |
| ✅ | Domains | `/superadmin/domains` | Domain-Tabelle, SSL-Status |
| ✅ | Compliance | `/superadmin/compliance` | Löschanfragen, Consent, Export |
| ✅ | Settings | `/superadmin/settings` | System-Konfiguration |
| ✅ | Audit-Log | `/superadmin/audit` | Log-Tabelle, Filter |
| ✅ | Launch-Check | `/superadmin/launch` | Checkliste, Readiness-Score |

### Frontend — Kunden-Admin (9 Seiten) → `admin-pages.js` + `pages.js`
| # | Seite | Route | Status |
|---|-------|-------|--------|
| ✅ | Dashboard | `/admin` | KPI-Karten, Quick-Actions |
| ✅ | Kurse | `/admin/courses` | CRUD, Publish-Toggle |
| ✅ | Webinare | `/admin/webinars` | CRUD, EverWebinar-Config |
| ✅ | VSLs | `/admin/vsls` | CRUD, Video+CTA+Countdown |
| ✅ | Analytics | `/admin/analytics` | Charts, Credit-Verbrauch |
| ✅ | Support | `/admin/support` | Tickets, Antworten, Eskalation |
| ✅ | Domains | `/admin/domains` | Domain-Liste, DNS, SSL |
| ✅ | Legal | `/admin/legal` | Impressum, AGB, Datenschutz |
| ✅ | Settings | `/admin/settings` | 6 Tabs: General, API, KI, E-Mail, Booking, **Digistore24** |
| ✅ | Booking | `/admin/booking` | Termine verwalten, Status-Updates |

### Frontend — Member (10+ Seiten) → `member-pages.js` + `pages.js` + `app.js`
| # | Seite | Route | Status |
|---|-------|-------|--------|
| ✅ | Dashboard | `/dashboard` | Willkommen, Quick-Links |
| ✅ | KI-Coach Chat | `/chat` | Nachrichten, Streaming |
| ✅ | Community Feed | `/feed` | Posts, Likes, Kommentare |
| ✅ | Kurse (Liste) | `/courses` | Kurs-Karten, Fortschritt |
| ✅ | Kurs-Detail | `/courses/:id` | Video-Player, Module, Progress |
| ✅ | Credits | `/credits` | Guthaben, Pakete kaufen |
| ✅ | Support (Liste) | `/support` | Ticket-Übersicht |
| ✅ | Support Detail | `/support/:id` | Nachrichten-Thread |
| ✅ | Content | `/content` | Content-Erstellung |
| ✅ | CRM | `/crm` | SmartCRM |
| ✅ | Webinar-Raum | `/webinars/:id` | EverWebinar-Player, Chat, CTA |
| ✅ | VSL-Viewer | `/vsl/:id` | Fullscreen, Countdown, Exit-Popup |
| ✅ | Webinare (Liste) | `/webinars` | Live/Replay/Upcoming |
| ✅ | Onboarding | `/onboarding` | 3-Fragen-Flow |
| ✅ | Affiliate | `/affiliate` | Clicks, Conversions, Links |
| ✅ | Booking (Member) | `/booking` | Eigene Termine, Absagen |
| ✅ | Profil | `/profile` | Profil bearbeiten |

### Frontend — Öffentlich
| ✅ | Login | `/login` | E-Mail + Passwort |
| ✅ | Register | `/register` | Registrierung |
| ✅ | Booking (Public) | `/booking/:slug` | Öffentliche Terminbuchung |
| ✅ | 404 | Fallback | Not-Found-Seite |

### Backend-Fixes
| ✅ | Auth Token-Refresh | Mismatch Cookie/Body geprüft |
| ✅ | DB-Schema | `first_name` + `last_name` + `name` alle vorhanden (56 Tabellen) |
| ✅ | Admin Dashboard KPI | Mapping korrigiert |
| ✅ | Digistore24 Integration | Tab in Admin Settings, IPN-Webhook, Produkt-Mapping |

### Infrastruktur
| ✅ | Deploy-Checklist Script | `scripts/deploy-checklist.sh` — interaktives Server-Setup |
| ✅ | MCP Bridge | `bridge.glulando.de` — GitHub + DB-Zugriff für Claude |
| ✅ | Sidebar Navigation | Alle 3 Rollen (SA/Admin/Member) komplett |
| ✅ | Route-Guards | `auth`, `admin`, `superadmin` Flags |
| ✅ | Cache-Busting | Version 1800 |

---

## 🟢 OFFEN — Server-Setup (vor Launch)

> Diese Tasks erfordern SSH-Zugang zum Server.
> Alternativ: `sudo bash scripts/deploy-checklist.sh` ausführen!

### #33 Stripe Setup
- [ ] `STRIPE_SECRET_KEY` in `.env` eintragen
- [ ] `STRIPE_WEBHOOK_SECRET` in `.env` eintragen
- [ ] Webhook in Stripe Dashboard: `https://glulando.de/api/v1/webhooks/stripe`
- [ ] Events: `checkout.session.completed`, `customer.subscription.updated`, `customer.subscription.deleted`, `invoice.payment_succeeded`
- [ ] `php scripts/stripe-setup.php` ausführen

### #34 Digistore24 Setup
- [ ] 3 Produkte in Digistore24 anlegen (Starter €499, Pro €999, Enterprise €1.999)
- [ ] IPN-URL: `https://glulando.de/api/v1/webhooks/digistore24`
- [ ] `DIGISTORE_IPN_PASSWORD` in `.env` eintragen
- [ ] Produkt-Mappings im Admin-Panel konfigurieren (Einstellungen → Digistore24)

### #35 Cronjobs
- [ ] `sudo bash scripts/setup-crons.sh` ausführen
- [ ] Prüfen: `crontab -l` (3 Jobs: stündlich, täglich, wöchentlich)
- [ ] Backup-Verzeichnis: `storage/backups/` (Rechte prüfen)

### #36 SSL für Custom Domains
- [ ] `acme.sh` installieren (falls noch nicht vorhanden)
- [ ] Wildcard-Zertifikat für `*.glulando.de`
- [ ] Auto-SSL Script testen: `bash scripts/ssl-custom-domain.sh testdomain.de`

### #37 Monitoring & Production
- [ ] `APP_DEBUG=false` in `.env`
- [ ] `APP_ENV=production` in `.env`
- [ ] UptimeRobot Monitor: `https://glulando.de/api/v1/health`
- [ ] UptimeRobot Monitor: `https://bridge.glulando.de/health`
- [ ] Log-Rotation prüfen (`/etc/logrotate.d/glulando`)
- [ ] PHP error_log konfiguriert

### #38 Go-Live Checkliste
- [ ] SuperAdmin-Account anlegen: `UPDATE users SET role='superadmin' WHERE email='...'`
- [ ] Test-Login auf https://glulando.de
- [ ] Kompletter User-Flow: Register → Login → Chat → Credits → Support
- [ ] Admin-Flow: Settings → API-Keys → Digistore24 → Kurs erstellen
- [ ] Payment-Flow: Credit-Kauf (Stripe) + Lifetime-Deal (Digistore24)

---

## 🔮 NACH LAUNCH (Q3 2026)

| # | Feature | Beschreibung |
|---|---------|-------------|
| 39 | Remotion Video | Automatische Video-Generierung |
| 40 | AutoPilot Mode | KI führt Business-Aktionen selbständig aus |
| 41 | Buddy System | Peer-Matching, gemeinsame Fortschritte |
| 42 | Success Pattern Recognition | Lernt aus Community-Erfolgen |
| 43 | Custom Skill Builder | Visuelle Skill-Erstellung |
| 44 | Voice-Clone Integration | ElevenLabs Voice-Klone |
| 45 | Google TTS | 3. Voice-Provider |

---

## 📊 ZUSAMMENFASSUNG

| Kategorie | Erledigt | Offen | Status |
|-----------|----------|-------|--------|
| SuperAdmin Frontend | 11/11 | 0 | ✅ Komplett |
| Admin Frontend | 10/10 | 0 | ✅ Komplett |
| Member Frontend | 17/17 | 0 | ✅ Komplett |
| Öffentliche Seiten | 4/4 | 0 | ✅ Komplett |
| Backend/DB-Fixes | 4/4 | 0 | ✅ Komplett |
| Infrastruktur | 5/5 | 0 | ✅ Komplett |
| Server-Setup | 0/6 | 6 | 🟢 SSH nötig |
| Post-Launch | 0/7 | 7 | 🔮 Q3 2026 |
| **GESAMT** | **51/58** | **13** | **88% fertig** |

### 🚀 Nächster Schritt
SSH auf den Server → `sudo bash scripts/deploy-checklist.sh` → Stripe + Digistore24 + Cronjobs einrichten → Go Live!
