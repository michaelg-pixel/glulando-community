# 🔧 GLULANDO — Vollständige TODO-Liste
## Stand: 01. März 2026

> Dieses Dokument listet ALLE offenen Punkte auf, die vor und nach dem Launch noch umgesetzt werden müssen.
> Ergebnis aus dem Abgleich: Dokumentation (MDs) ↔ Backend (PHP Controllers) ↔ Frontend (JS SPA) ↔ Datenbank

---

## ✅ ERLEDIGT — Session 01.03.2026

### Voice-Support im Support-System
- ✅ **Voice-Upload Endpoint**: `POST /api/v1/upload/voice` — Base64 Audio → Server-Dateisystem (`/uploads/voice/`)
- ✅ **UploadController v2.1**: `uploadVoice()` mit MIME-Erkennung, Größenvalidierung (max 10MB), sicherer Dateiname
- ✅ **Route registriert**: In Auth-Group (alle eingeloggten User können Voice hochladen)
- ✅ **Frontend Voice-Flow gefixt**: Blob → `uploadVoiceBlob()` → Server-URL statt Base64 in DB
- ✅ **Root Cause behoben**: `media_url VARCHAR(500)` wurde nicht mehr mit 50.000+ Zeichen Base64 überflutet

### SuperAdmin JS-Modularisierung (300-Zeilen-Regel)
- ✅ **superadmin-pages.js gelöscht** (500+ Zeilen, Regelverstoß)
- ✅ **6 neue modulare Dateien erstellt:**
  - `superadmin-core.js` (~60 Zeilen) — PLANS-Config, planBadge(), planPrice(), memberBadge(), uploadVoiceBlob()
  - `superadmin-dashboard-v2.js` (~130 Zeilen) — Dashboard v3.0 mit Tabs (Admins/Members/Activity)
  - `superadmin-tenants.js` (~140 Zeilen) — Kunden-Verwaltung + WebApps mit Filter, Impersonierung, Kunden-anlegen-Modal
  - `superadmin-finance.js` (~130 Zeilen) — Verträge, Credits, Revenue Dashboard
  - `superadmin-support.js` (~200 Zeilen) — Support-Center mit Voice-Aufnahme/Upload/Playback
  - `superadmin-settings.js` (~230 Zeilen) — Settings, Audit-Log, Affiliates, Domains, DSGVO, Launch-Check
- ✅ **app.php v2.14.0** aktualisiert: Neue Scripts eingebunden, Cache-Bust v34
- ✅ **Routes v2.7**: Voice-Upload Route hinzugefügt

### SuperAdmin Seiten — Alle 10 implementiert
- ✅ #5 Kunden-Verwaltung (`/superadmin/tenants`) — Tabelle, Filter (Plan/Status/Suche), Impersonierung, Sperren/Aktivieren, Kunden-anlegen-Modal
- ✅ #6 WebApp-Verwaltung (`/superadmin/webapps`) — Tabelle mit Status, Credits, Members
- ✅ #7 Verträge (`/superadmin/contracts`) — Vertragsliste, Warnung für fehlende Verträge
- ✅ #8 Credit-Übersicht (`/superadmin/credits`) — KPIs, Farbcodierung, manuelle Anpassung
- ✅ #9 Revenue Dashboard (`/superadmin/revenue`) — MRR/ARR/Gesamtumsatz, Transaktionsliste
- ✅ #10 System-Einstellungen (`/superadmin/settings`) — Plattform-Config, Credit-Preise, Abo-Plan-Übersicht
- ✅ #11 Audit-Log (`/superadmin/audit`) — Paginierte Tabelle mit Aktionen/Entities
- ✅ #12 Affiliates (`/superadmin/affiliates`) — KPIs, Affiliate-Tabelle mit Clicks/Conversions/Earnings
- ✅ #13 Custom Domains (`/superadmin/domains`) — Domain-Tabelle, SSL-Status, Retry-Button
- ✅ #14 DSGVO/Compliance (`/superadmin/compliance`) — Löschanfragen, Consent-Stats, Approve-Button

### SuperAdmin Dashboard KPI-Fix
- ✅ #2 Dashboard v3.0 mit korrektem API-Mapping (`data.revenue.mrr`, `data.tenants.total` etc.)
- ✅ Tabs: Kunden-Admins / Abo-Members / Aktivität klar getrennt
- ✅ Schnellzugriff-Kacheln zu Tenants, KI, Credits, Launch

### Launch-Readiness Check
- ✅ `/superadmin/launch` — Score-Berechnung, Kategorie-Checkliste, Go-Live Button

---

## 🔴 KRITISCH — Muss vor Launch gefixt werden

---

### 1. Auth & Token-System — Refresh-Mismatch

**Problem:** Das Backend (`AuthController.php`) liest den Refresh-Token aus einem HttpOnly-Cookie (`$_COOKIE['gl_refresh']`), aber das Frontend (`app.js`) sendet den Token per POST-Body aus dem localStorage. Das führt dazu, dass Token-Refresh nach 15 Minuten fehlschlagen kann.

**Cookie-Config (auth.php):**
```
path: '/api/v1/auth'   ← Cookie ist NUR auf diesem Pfad verfügbar
httponly: true
secure: true
samesite: 'Lax'
```

**Frontend (app.js Z.20-30):**
```javascript
// Sendet refresh_token aus localStorage im Body — Backend ignoriert das
body: JSON.stringify({ refresh_token: localStorage.getItem('gl_refresh') }),
```

**Lösung — 2 Optionen:**

Option A (empfohlen): Frontend auf Cookie umstellen
- `Auth.login()`: Refresh-Token NICHT im localStorage speichern
- `API.refreshToken()`: fetch mit `credentials: 'include'` (damit Cookie mitgesendet wird)
- Cookie-Path auf `/api/v1/auth` belassen (reicht für Refresh-Endpoint)

Option B: Backend auf POST-Body umstellen
- `AuthController::refresh()`: `$_COOKIE['gl_refresh']` → `$input['refresh_token']`
- Weniger sicher (Token im JS-Zugriff), aber funktioniert sofort

**Dateien:**
- `public/assets/js/app.js` → `API.refreshToken()`, `Auth.login()`, `Auth.register()`
- `src/controllers/AuthController.php` → `refresh()`, `login()`, `register()`

---

### ~~2. SuperAdmin Dashboard — Falsches KPI-Mapping~~
**✅ ERLEDIGT 01.03.2026** — Dashboard v3.0 mit korrektem API-Mapping implementiert in `superadmin-dashboard-v2.js`

---

### 3. SuperAdmin — Fehlende Sidebar-Navigation

**Problem:** Die Sidebar (`Layout.shell()` in app.js) zeigt für SuperAdmin nur die normalen Admin-Links, aber KEINE eigene SuperAdmin-Sektion mit den 7A-Menüpunkten.

**IST:**
```
Admin-Sektion:
├── Admin-Panel (/admin)
├── Mitglieder (/admin/members)
└── Einstellungen (/admin/settings)
```

**SOLL (laut Doku 7A.7):**
```
Admin-Sektion (für role=admin):
├── Admin-Panel (/admin)
├── Mitglieder (/admin/members)
├── Kurse (/admin/courses)
├── Webinare (/admin/webinars)
├── VSLs (/admin/vsls)
├── Einstellungen (/admin/settings)
└── Analytics (/admin/analytics)

SuperAdmin-Sektion (NUR für role=superadmin):
├── Dashboard (/superadmin)
├── Kunden (/superadmin/tenants)
├── WebApps (/superadmin/webapps)
├── Verträge (/superadmin/contracts)
├── Credits (/superadmin/credits)
├── Revenue (/superadmin/revenue)
├── Support (/superadmin/support)
├── Einstellungen (/superadmin/settings)
├── Audit-Log (/superadmin/audit)
└── Launch (/superadmin/launch)
```

**Datei:** `public/assets/js/app.js` → `Layout.shell()` (Sidebar-Bereich)

---

### 4. SuperAdmin Route-Absicherung

**Problem:** In `app.js` prüft der Router nur `admin` als Rolle:
```javascript
if (matched.admin && State.user?.role !== 'admin' && State.user?.role !== 'superadmin') {
    return Router.navigate('/dashboard', true);
}
```

Es gibt keine separate `superadmin`-Prüfung. Jeder Admin kann auf `/superadmin/*` Routen zugreifen.

**Lösung:** Neues Route-Flag `{ superadmin: true }` einführen:
```javascript
if (matched.superadmin && State.user?.role !== 'superadmin') {
    return Router.navigate('/dashboard', true);
}
```

**Datei:** `public/assets/js/app.js` → `Router.resolve()`

---

## ~~🟠 FEHLENDE FRONTEND-SEITEN — SuperAdmin (Phase 7A)~~

### ✅ KOMPLETT ERLEDIGT 01.03.2026

Alle 10 SuperAdmin-Seiten (#5-#14) sind implementiert in modularen JS-Dateien:
- ~~#5 Kunden-Verwaltung~~ → `superadmin-tenants.js`
- ~~#6 WebApp-Verwaltung~~ → `superadmin-tenants.js`
- ~~#7 Verträge~~ → `superadmin-finance.js`
- ~~#8 Credit-Übersicht~~ → `superadmin-finance.js`
- ~~#9 Revenue Dashboard~~ → `superadmin-finance.js`
- ~~#10 System-Einstellungen~~ → `superadmin-settings.js`
- ~~#11 Audit-Log~~ → `superadmin-settings.js`
- ~~#12 Affiliates~~ → `superadmin-settings.js`
- ~~#13 Custom Domains~~ → `superadmin-settings.js`
- ~~#14 DSGVO/Compliance~~ → `superadmin-settings.js`

---

## 🟡 FEHLENDE FRONTEND-SEITEN — Kunden-Admin (Phase 7B)

Backend-APIs existieren in `CourseController.php`, `WebinarController.php`, `VslController.php`, `CustomerAdminController.php`.

---

### 15. Seite: Admin → Kurse verwalten (`/admin/courses`)

**API-Endpunkte vorhanden:**
- `POST /admin/courses` → Kurs erstellen
- `PATCH /admin/courses/{id}` → Bearbeiten
- `DELETE /admin/courses/{id}` → Löschen
- `PATCH /admin/courses/{id}/publish` → Veröffentlichen/Entwurf

**Frontend benötigt:**
- Tabelle: Alle Kurse (Titel, Videos, Status, Access-Level, Erstellt am)
- Formular: Kurs erstellen/bearbeiten (Titel, Beschreibung, Thumbnail, Video-IDs, Access-Level)
- Toggle: Veröffentlichen/Entwurf
- Löschen mit Bestätigung

**Neue Route:** `Router.add('/admin/courses', PageAdminCourses, { auth: true, admin: true })`

---

### 16. Seite: Admin → Webinare verwalten (`/admin/webinars`)

**API-Endpunkte vorhanden:**
- `POST /admin/webinars` → Erstellen
- `PATCH /admin/webinars/{id}` → Bearbeiten
- `DELETE /admin/webinars/{id}` → Löschen
- `PATCH /admin/webinars/{id}/status` → Status setzen (upcoming/live/ended)

**Frontend benötigt:**
- Tabelle: Alle Webinare (Titel, Status, Geplant für, Chat, CTA)
- Formular: Webinar erstellen/bearbeiten mit allen EverWebinar-Optionen:
  - Titel, Beschreibung, Video-URL, Geplant für, Dauer
  - Chat aktivieren, Fake-Viewer-Anzahl
  - CTA: Timestamp, Text, URL
  - Angebot: Timestamp, Titel, Preis, URL
- Status-Buttons: Upcoming → Live → Ended

**Neue Route:** `Router.add('/admin/webinars', PageAdminWebinars, { auth: true, admin: true })`

---

### 17. Seite: Admin → VSL verwalten (`/admin/vsls`)

**API-Endpunkte vorhanden:**
- `GET /admin/vsls` → Liste
- `POST /admin/vsls` → Erstellen
- `PATCH /admin/vsls/{id}` → Bearbeiten
- `DELETE /admin/vsls/{id}` → Löschen
- `PATCH /admin/vsls/{id}/publish` → Veröffentlichen

**Frontend benötigt:**
- Tabelle: Alle VSLs (Titel, Headline, Status, CTA)
- Formular: VSL erstellen/bearbeiten:
  - Titel, Video-URL, Headline, Subheadline
  - CTA: Timestamp, Text, URL, aktiviert
  - Countdown: aktiviert, Minuten
  - Exit-Popup: aktiviert, Text
  - Design: Hintergrund-Farbe, Text-Farbe
- Toggle: Veröffentlichen

**Neue Route:** `Router.add('/admin/vsls', PageAdminVsls, { auth: true, admin: true })`

---

### 18. Seite: Admin → Analytics (`/admin/analytics`)

**API-Endpunkte vorhanden:**
- `GET /admin/analytics` → Member-Growth, Post-Activity, Chat-Activity, Credits-by-Feature, Course-Progress (30 Tage)

**Frontend benötigt:**
- Charts (recharts oder Chart.js):
  - Member-Wachstum (Line Chart, 30d)
  - Post-Aktivität (Bar Chart, 30d)
  - KI-Chat-Nutzung (Line Chart, 30d)
- Tabelle: Credit-Verbrauch pro Feature
- Tabelle: Kurs-Fortschritt (Eingeschrieben vs. Abgeschlossen)

**Neue Route:** `Router.add('/admin/analytics', PageAdminAnalytics, { auth: true, admin: true })`

---

### 19. Seite: Admin → Custom Domains (`/admin/domains`)

**API-Endpunkte vorhanden:**
- `GET /domains` → Eigene Domains
- `POST /admin/domains` → Domain hinzufügen
- `PATCH /admin/domains/{id}` → Bearbeiten
- `DELETE /admin/domains/{id}` → Löschen
- `POST /admin/domains/{id}/verify` → DNS prüfen
- `GET /admin/domains/{id}/status` → SSL-Status

**Frontend benötigt:**
- Liste: Eigene Domains (max 2) mit Status
- Formular: Domain hinzufügen (Domain, Slot, Use-Case)
- CNAME-Anzeige: "Trage diesen CNAME ein: cname.glulando.de"
- Button: DNS prüfen
- SSL-Status Badge

**Neue Route:** `Router.add('/admin/domains', PageAdminDomains, { auth: true, admin: true })`

---

### 20. Seite: Admin → Support-Verwaltung (`/admin/support`)

**API-Endpunkte vorhanden:**
- `GET /admin/support/tickets` → Alle Tickets
- `GET /admin/support/tickets/{id}` → Detail
- `PATCH /admin/support/tickets/{id}` → Status/Priorität ändern
- `POST /admin/support/tickets/{id}/messages` → Antworten
- `POST /admin/support/tickets/{id}/escalate` → Eskalieren
- `GET /admin/support/stats` → Support-Statistiken
- Canned Responses CRUD
- Eskalationsregeln CRUD

**Frontend benötigt:**
- Ticket-Tabelle mit Filter (Status, Priorität)
- Ticket-Detail mit Nachrichten-Thread
- Antwort-Feld mit Canned-Response-Auswahl
- Eskalations-Button
- Support-Stats Dashboard
- Einstellungen: Canned Responses verwalten, Eskalationsregeln

**Neue Route:** `Router.add('/admin/support', PageAdminSupport, { auth: true, admin: true })`

---

### 21. Seite: Admin → Legal/Compliance (`/admin/legal`)

**API-Endpunkte vorhanden:**
- `GET /admin/legal` → Alle Legal-Pages
- `POST /admin/legal` → Neue Legal-Page speichern
- `PATCH /admin/legal/{id}/publish` → Veröffentlichen
- `GET /admin/compliance/consents` → Consent-Übersicht
- `GET /admin/compliance/opt-ins` → Opt-In Status

**Frontend benötigt:**
- Liste: Impressum, Datenschutz, AGB etc. mit Edit-Button
- Editor: Legal-Text bearbeiten (Textarea mit Vorschau)
- Consent-Übersicht: Wer hat was akzeptiert
- Opt-In Status der Members

**Neue Route:** `Router.add('/admin/legal', PageAdminLegal, { auth: true, admin: true })`

---

### 22. Seite: Admin → Digistore24-Einstellungen (Tab erweitern)

**Vorhanden:** Allgemein, API-Keys, KI, Email, Booking Tabs in PageAdminSettings

**Fehlt als neuer Tab "Digistore24":**
- API-Endpunkte: `GET/POST /admin/settings/digistore/*`
- Formular: Vendor-ID, API-Key, IPN-Passwort
- Produkt-Mappings: Digistore-Produkt-ID → Access-Level
- IPN-Log: Letzte Webhook-Events
- Webhook-URL Anzeige

**Datei:** `public/assets/js/pages.js` → `PageAdminSettings` → neuer Tab `digistore`

---

## 🟡 FEHLENDE MEMBER-FRONTEND-SEITEN

---

### 23. Seite: Webinar-Raum (`/webinars/{id}`)

**Problem:** Die Route `/webinars` (Liste) existiert, aber der eigentliche Webinar-Raum fehlt.

**API-Endpunkt vorhanden:**
- `GET /webinars/{id}` → Webinar-Details mit Video, Chat, CTA

**Frontend benötigt:**
- EverWebinar-Style Raum:
  - Video-Player (volle Breite)
  - Fake-Viewer-Counter
  - Live-Chat Sidebar
  - CTA-Button (erscheint nach X Sekunden)
  - Angebots-Box (erscheint nach X Sekunden)
  - Countdown-Timer

**Neue Route:** `Router.add('/webinars/:id', PageWebinarRoom, { auth: true })`

---

### 24. Seite: VSL-Viewer (`/vsl/{id}`)

**API-Endpunkt vorhanden:**
- `GET /vsls/{id}` → VSL-Details

**Frontend benötigt:**
- Fullscreen-Video-Layout
- Headline/Subheadline über dem Video
- CTA-Button (erscheint nach Delay)
- Countdown (optional)
- Exit-Popup (optional)
- Design: Custom Hintergrund-/Text-Farbe

**Neue Route:** `Router.add('/vsl/:id', PageVslViewer, { auth: true })`

---

### 25. Seite: Kurs-Detail (`/courses/{id}`)

**Problem:** Route ist in app.js NICHT registriert (nur `/courses`), aber die API existiert.

**API-Endpunkte vorhanden:**
- `GET /courses/{id}` → Kurs mit Videos
- `POST /courses/{id}/progress` → Fortschritt speichern
- `POST /courses/{id}/complete` → Video als abgeschlossen markieren

**Frontend benötigt:**
- Kurs-Übersicht: Titel, Beschreibung, Video-Liste
- Video-Player mit Fortschritts-Tracking
- Fortschrittsbalken pro Video und gesamt
- "Abgeschlossen"-Markierung

**Neue Route:** `Router.add('/courses/:id', PageCourseDetail, { auth: true })`

---

### 26. Seite: Onboarding-Flow

**API-Endpunkte vorhanden:**
- `GET /onboarding/status`
- `POST /onboarding/start`
- `POST /onboarding/message`
- `POST /onboarding/complete`
- `POST /onboarding/quick-win`

**Frontend benötigt:**
- 3-Fragen-Chat-Flow nach erster Registrierung
- Quick-Win Auswahl
- Redirect zu Dashboard nach Abschluss
- Automatischer Start wenn `onboarding_completed = false`

**Neue Route:** `Router.add('/onboarding', PageOnboarding, { auth: true })`

---

### 27. Seite: Affiliate-Dashboard (`/affiliate`)

**API-Endpunkte vorhanden:**
- `GET /affiliate/dashboard` → Statistiken
- `POST /affiliate/register` → Als Affiliate registrieren
- `PATCH /affiliate/settings` → Einstellungen
- `GET /affiliate/links` → Links generieren
- `GET /affiliate/assets` → Werbematerial

**Frontend benötigt:**
- Dashboard: Clicks, Conversions, Earnings
- Affiliate-Links Generator
- Werbematerial Download
- Registrierung als Affiliate

**Neue Route:** `Router.add('/affiliate', PageAffiliate, { auth: true })`

---

### 28. Seite: Support-Ticket Detail (`/support/{id}`)

**Problem:** `/support` Liste existiert, aber Klick auf Ticket führt zu `/support/{id}` — Route nicht registriert.

**Frontend benötigt:**
- Nachrichten-Thread (Chat-Stil)
- Antwort-Feld
- Status + Priorität anzeigen
- Rating nach Lösung
- Schließen-Button

**Neue Route:** `Router.add('/support/:id', PageSupportDetail, { auth: true })`

---

## 🔵 FRONTEND-BUGS & VERBESSERUNGEN

---

### 29. Admin Dashboard — Falsches API-Mapping

**Problem:** `PageAdmin()` ruft `API.get('/admin/dashboard')` auf, aber das Mapping ist vereinfacht:
```javascript
data?.total_members  // ← API liefert data?.members?.total
data?.active_7d      // ← API liefert data?.members?.active_7d
data?.total_posts    // ← nicht in API, nur engagement.posts_24h
data?.open_tickets   // ← nicht in API Response
```

**Lösung:** Frontend an CustomerAdminController::dashboard() Response anpassen.

---

### 30. Admin Members — Falsches Feld-Mapping

**Problem:** `PageAdminMembers()` zeigt `m.first_name`, `m.last_name`, `m.status` — aber die API Response hat eventuell andere Feldnamen je nach DB-Schema.

**Prüfen:** Ob `users`-Tabelle `first_name`/`last_name` oder `name` hat.

**DB-Schema:** `users` hat `name` (nicht first_name/last_name). Aber CustomerAdminController queries `u.first_name, u.last_name`. Tabelle hat nur `name`.

**Lösung:** Entweder DB-Schema erweitern (first_name, last_name Spalten hinzufügen) ODER Controller/Frontend auf `name` umstellen.

---

### 31. Register — Sendet `first_name`/`last_name`, aber DB hat nur `name`

**Problem:** Register-Formular sendet `first_name`, `last_name`. AuthController erwartet `name`. Frontend-Felder werden nie gespeichert.

**Lösung:**
- Register-Formular: `first_name` + `last_name` → als `name` zusammenfügen senden
- ODER: DB um `first_name`/`last_name` Spalten erweitern + alle Controller anpassen

---

### 32. Dark Mode — Kein Persistenz-Check beim Start

**Problem:** Dark Mode wird per `localStorage.getItem('gl_dark')` initialisiert, aber `body.classList.add('dark')` passiert erst NACH dem SPA-Boot. Das führt zu einem kurzen weißen Flash.

**Lösung:** Inline-Script im `<head>` von `app.php`:
```html
<script>if(localStorage.getItem('gl_dark')==='1')document.body.classList.add('dark')</script>
```
**Hinweis:** Das Inline-Script existiert bereits in app.php — Bug möglicherweise schon behoben. Verifizieren.

---

## 🟢 SERVER & DEPLOYMENT

---

### 33. Stripe Setup

- [ ] `STRIPE_SECRET_KEY` in `.env` eintragen
- [ ] `STRIPE_WEBHOOK_SECRET` in `.env` eintragen
- [ ] `php scripts/stripe-setup.php` ausführen → Produkte + Preise anlegen
- [ ] Webhook in Stripe Dashboard registrieren: `https://glulando.de/api/webhooks/stripe`
- [ ] Event: `checkout.session.completed`

---

### 34. Digistore24 Setup

- [ ] 3 Produkte anlegen (Starter €499, Pro €999, Enterprise €1.999)
- [ ] IPN-URL: `https://glulando.de/api/webhooks/digistore24`
- [ ] IPN-Passwort in `.env` als `DIGISTORE_IPN_PASSWORD`
- [ ] Produkt-Mappings in DB eintragen

---

### 35. Cronjobs einrichten

- [ ] `sudo bash scripts/setup-crons.sh` ausführen
- [ ] Prüfen: `crontab -l` → 3 Jobs (stündlich, täglich, wöchentlich)
- [ ] Backup-Verzeichnis prüfen

---

### 36. SSL für Custom Domains

- [ ] `acme.sh` installieren
- [ ] Wildcard-Zertifikat für `*.glulando.de`
- [ ] Auto-SSL Script für Custom Domains testen

---

### 37. Monitoring

- [ ] UptimeRobot: `https://glulando.de/api/health`
- [ ] UptimeRobot: `https://bridge.glulando.de/health`
- [ ] Error-Logging: PHP error_log Pfad prüfen
- [ ] `APP_DEBUG=false` in Produktion

---

### 38. DB-Schema Anpassungen

- [ ] `users` Tabelle: `first_name` + `last_name` Spalten hinzufügen (oder Controllers auf `name` umstellen)
- [ ] `users` Tabelle: `status` Spalte prüfen (wird im Code referenziert, existiert die?)
- [ ] Prüfen: `webapp_id` in `$GLOBALS` — wird das im TenantMiddleware gesetzt?

---

### 38b. Deployment nach Session 01.03.2026

- [ ] `cd /var/www/glulando && git pull`
- [ ] `mkdir -p public/uploads/voice && chmod 755 public/uploads/voice`
- [ ] Browser-Cache leeren / Hard-Refresh (v34)
- [ ] Test: Voice-Aufnahme im SuperAdmin Support senden
- [ ] Test: Alle 10 SuperAdmin-Seiten durchklicken

---

## 🔮 NACH LAUNCH (Phase 10+)

---

### 39. Remotion Video-Generierung
- Remotion.dev Integration für automatische Video-Erstellung
- Webinar-Slides + Voice → Video

### 40. AutoPilot Mode
- KI führt Business-Tasks autonom aus
- Automatische Content-Erstellung + Posting

### 41. Buddy System
- Matching von Members basierend auf Nische/Level
- Peer-Support Features

### 42. Success Pattern Recognition
- KI erkennt Erfolgsmuster in Member-Daten
- Automatische Empfehlungen basierend auf erfolgreichen Members

### 43. Custom Skill Builder
- Admin erstellt eigene KI-Skills per Chat-Interview
- 10-Minuten-Flow für komplettes Skill-Set
- Skill-Vorlagen pro Nische

### 44. Voice-Clone & Voice-Input
- ElevenLabs Voice-Clone Integration
- Spracheingabe im Chat
- ~~Voice-Nachrichten im Support~~ ✅ Erledigt 01.03.2026 (Upload-Endpoint + Frontend-Fix)

### 45. Google TTS als 3. Voice-Provider
- Günstigere Alternative zu ElevenLabs
- Eigene Credit-Preise

---

## 📊 ZUSAMMENFASSUNG

| Kategorie | Gesamt | Erledigt | Offen | Priorität |
|-----------|--------|----------|-------|-----------|
| Auth-Fix (kritisch) | 1 | 0 | 1 | 🔴 Sofort |
| SuperAdmin Dashboard | 1 | ✅ 1 | 0 | ✅ Erledigt |
| Frontend-Bugs (kritisch) | 4 | 0 | 4 | 🔴 Sofort |
| SuperAdmin-Seiten | 10 | ✅ 10 | 0 | ✅ Erledigt |
| KundenAdmin-Seiten | 8 | 0 | 8 | 🟠 Vor Launch |
| Member-Seiten | 6 | 0 | 6 | 🟡 Vor Launch |
| Server/Deployment | 7 | 0 | 7 | 🟢 Vor Launch |
| DB-Anpassungen | 3 | 0 | 3 | 🟠 Vor Launch |
| Voice-Support Fix | 1 | ✅ 1 | 0 | ✅ Erledigt |
| JS-Modularisierung | 1 | ✅ 1 | 0 | ✅ Erledigt |
| Nach Launch | 7 | 0 | 7 | 🔮 Q3 2026 |
| **GESAMT** | **49** | **13** | **36** | |

**Fortschritt: 13/49 (27%) erledigt** — SuperAdmin-Bereich ist komplett ✅

---

## 🏗️ EMPFOHLENE NÄCHSTE SCHRITTE

```
Schritt 1: Deployment auf Server (git pull + voice dir)           → 5 Min
Schritt 2: Auth-Fix (Token-Refresh) #1                            → 30 Min
Schritt 3: SuperAdmin Sidebar + Route-Absicherung #3 + #4         → 30 Min
Schritt 4: DB-Schema Prüfung (name vs first_name) #38             → 15 Min
Schritt 5: Admin Dashboard KPI-Fix #29                             → 15 Min
Schritt 6: KundenAdmin-Seiten (#15-#22)                            → je 30-45 Min = ~5 Std
Schritt 7: Member-Seiten (#23-#28)                                 → je 30-45 Min = ~3 Std
Schritt 8: Stripe + Digistore24 Setup #33 + #34                   → 1 Std
Schritt 9: Cronjobs + Monitoring #35-#37                           → 30 Min
Schritt 10: Finaler Test aller Flows                               → 2 Std

Geschätzte verbleibende Zeit: ~13-15 Stunden Entwicklungsarbeit
```
