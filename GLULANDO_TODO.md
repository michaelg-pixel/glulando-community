# 🔧 GLULANDO — Vollständige TODO-Liste
## Stand: 28. Februar 2026 — Update #4

> Dieses Dokument listet ALLE offenen Punkte auf, die vor und nach dem Launch noch umgesetzt werden müssen.
> Ergebnis aus dem Abgleich: Dokumentation (MDs) ↔ Backend (PHP Controllers) ↔ Frontend (JS SPA) ↔ Datenbank

---

## ✅ HEUTE ERLEDIGT — 28.02.2026

| # | Was | Dateien | Commit |
|---|-----|---------|--------|
| ✅ | SuperAdmin Dashboard KPI-Mapping gefixt | `superadmin-pages.js` | #2 |
| ✅ | SuperAdmin Sidebar-Navigation implementiert | `app.js` | #2 |
| ✅ | SuperAdmin Route-Absicherung (`superadmin: true`) | `app.js` | #2 |
| ✅ | SuperAdmin Seite: Kunden-Verwaltung `/superadmin/tenants` | `superadmin-pages.js` | #3 |
| ✅ | SuperAdmin Seite: WebApp-Verwaltung `/superadmin/webapps` | `superadmin-pages.js` | #3 |
| ✅ | SuperAdmin Seite: Verträge `/superadmin/contracts` | `superadmin-pages.js` | #3 |
| ✅ | SuperAdmin Seite: Credits `/superadmin/credits` | `superadmin-pages.js` | #3 |
| ✅ | SuperAdmin Seite: Revenue `/superadmin/revenue` | `superadmin-pages.js` | #3 |
| ✅ | SuperAdmin Seite: System-Settings `/superadmin/settings` | `superadmin-pages.js` | #3 |
| ✅ | SuperAdmin Seite: Audit-Log `/superadmin/audit` | `superadmin-pages.js` | #3 |
| ✅ | Backend `tenants()` erweitert: `webapp_count`, `last_login_at` | `SuperAdminController.php` | #4 |
| ✅ | **NEU: `createTenant()` — Kunden manuell anlegen** | `SuperAdminController.php` | #4 |
| ✅ | **NEU: Route `POST /superadmin/tenants` registriert** | `src/routes/api.php` | #4 |
| ✅ | **Tenants-Tabelle: Spalten WebApps, Vertrag, Letzter Login** | `superadmin-pages.js` | #4 |
| ✅ | **Tenants-Tabelle: Upgrade-Grenze 500 Kunden (⚠️ ab 400, 🔴 ab 500)** | `superadmin-pages.js` | #4 |
| ✅ | **Tenants-Tabelle: Subdomain als klickbarer Link** | `superadmin-pages.js` | #4 |
| ✅ | **CSS: Sidebar-Icons normiert (16px Nav, 12px Section-Headers)** | `app.css` | #4 |
| ✅ | **CSS: Upgrade-Warn-Zeilen-Styles** | `app.css` | #4 |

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

### 2. DB-Schema — first_name/last_name vs name

**Problem:** `AuthController::register()` speichert `first_name`/`last_name`, aber die `users`-Tabelle hat möglicherweise nur eine `name`-Spalte.

**Prüfen:**
```sql
DESCRIBE users;
```
Falls nur `name`: Entweder Migration (`ADD COLUMN first_name`, `ADD COLUMN last_name`) oder Backend umstellen.

**Dateien:**
- `src/migrations/` → neue Migration falls nötig
- `src/controllers/AuthController.php` → `register()`

---

### 3. Admin Dashboard — Falsches KPI-Mapping

**Problem:** `PageAdmin` in `app.js` erwartet andere Feldnamen als `CustomerAdminController::dashboard()` liefert.

**Datei:** `public/assets/js/app.js` → `PageAdmin()`

---

### 4. Register — Sendet first_name/last_name, DB möglicherweise nur name

Hängt von Issue #2 ab.

---

### 5. Dark Mode — Weißer Flash beim Laden

**Lösung:** Inline-Script im `<head>` von `index.html`:
```html
<script>if(localStorage.getItem('gl_dark')==='1'){document.documentElement.classList.add('dark')}</script>
```

---

## 🟠 FEHLENDE FRONTEND-SEITEN — SuperAdmin (Phase 7A)

> **Status:** Die Hauptseiten sind implementiert (✅). Folgende Detail-Features fehlen noch:

### 6. SuperAdmin Affiliates-Seite (`/superadmin/affiliates`) — noch nicht implementiert

**API-Endpunkte vorhanden:**
- `GET /superadmin/affiliates`, `PATCH affiliates/{id}`, `POST assets`, `GET top`

**Frontend benötigt:**
- Affiliate-Tabelle (Name, Code, Clicks, Conversions, Earnings, Status)
- Top-10 Ranking
- Werbematerial-Upload
- Aktivieren/Deaktivieren

**Neue Route:** `Router.add('/superadmin/affiliates', PageSAAffiliates, { auth: true, superadmin: true })`

---

### 7. SuperAdmin Custom Domains-Seite (`/superadmin/domains`) — noch nicht implementiert

**API:** `GET domains`, `POST domains/{id}/retry-ssl`

**Frontend:** Domain-Tabelle (Domain, WebApp, SSL-Status), Retry-Button, Status-Badges

---

### 8. SuperAdmin DSGVO-Verwaltung (`/superadmin/compliance`) — noch nicht implementiert

**API:** `GET/PATCH deletions`, `POST data-export`, `GET consent-stats`

**Frontend:** Löschanfragen, Consent-Statistiken, Datenexport

---

### 9. SuperAdmin Launch-Check (`/superadmin/launch`) — noch nicht implementiert

**API:** `GET launch/checklist`, `GET launch/readiness`

**Frontend:** Checkliste mit Status-Badges, Readiness-Score

---

## 🟡 FEHLENDE FRONTEND-SEITEN — Kunden-Admin (Phase 7B)

---

### 10. Seite: Admin → Kurse verwalten (`/admin/courses`)

**API:** `POST/PATCH/DELETE admin/courses`, `PATCH publish`

**Frontend:** Kurs-Tabelle, Erstellen/Bearbeiten-Formular, Publish-Toggle

---

### 11. Seite: Admin → Webinare verwalten (`/admin/webinars`)

**API:** `POST/PATCH/DELETE admin/webinars`, `PATCH status`

**Frontend:** Webinar-Tabelle, EverWebinar-Formular (Chat, CTA, Angebot, Fake-Viewer)

---

### 12. Seite: Admin → VSL verwalten (`/admin/vsls`)

**API:** `GET/POST/PATCH/DELETE admin/vsls`, `PATCH publish`

**Frontend:** VSL-Tabelle, Erstellen-Formular (Video, CTA, Countdown, Exit-Popup)

---

### 13. Seite: Admin → Analytics (`/admin/analytics`)

**API:** `GET admin/analytics`

**Frontend:** Charts (Member-Growth, Posts, Chat-Nutzung), Credit-Verbrauch

---

### 14. Seite: Admin → Custom Domains (`/admin/domains`)

**API:** `POST/PATCH/DELETE admin/domains`, `POST verify`, `GET status`

**Frontend:** Domain-Liste (max 2), CNAME-Anzeige, DNS-Prüfung, SSL-Status

---

### 15. Seite: Admin → Support-Verwaltung (`/admin/support`)

**API:** `GET/PATCH admin/support/tickets`, `POST messages/escalate`, Stats

**Frontend:** Ticket-Tabelle, Detail, Antwort, Eskalation, Canned Responses

---

### 16. Seite: Admin → Legal/Compliance (`/admin/legal`)

**API:** `GET/POST admin/legal`, `PATCH publish`, Consents, Opt-Ins

**Frontend:** Legal-Page Editor, Consent-Übersicht

---

### 17. Admin Settings → Digistore24-Tab

**Frontend:** Neuer Tab mit Vendor-ID, API-Key, Produkt-Mappings, IPN-Log

---

## 🟡 FEHLENDE MEMBER-FRONTEND-SEITEN

---

### 18. Webinar-Raum (`/webinars/{id}`) — EverWebinar-Style Player

### 19. VSL-Viewer (`/vsl/{id}`) — Fullscreen Video + CTA

### 20. Kurs-Detail (`/courses/{id}`) — Video-Player + Fortschritt

### 21. Onboarding-Flow (`/onboarding`) — 3-Fragen-Chat nach Registrierung

### 22. Affiliate-Dashboard (`/affiliate`) — Clicks, Conversions, Links

### 23. Support-Ticket Detail (`/support/{id}`) — Nachrichten-Thread

---

## 🟢 SERVER & DEPLOYMENT

---

### 24. Stripe Setup
- STRIPE_SECRET_KEY + STRIPE_WEBHOOK_SECRET in `.env` eintragen
- Webhook URL in Stripe-Dashboard: `https://glulando.de/api/webhooks/stripe`
- Produkte + Preise in Stripe anlegen

### 25. Digistore24 Setup (Produkte, IPN, Mappings)

### 26. Cronjobs einrichten (`setup-crons.sh`)

### 27. SSL für Custom Domains (`acme.sh`)

### 28. Monitoring (UptimeRobot, Error-Logging, APP_DEBUG=false)

---

## 🔮 NACH LAUNCH (Phase 10+)

### 29. Remotion Video-Generierung
### 30. AutoPilot Mode
### 31. Buddy System
### 32. Success Pattern Recognition
### 33. Custom Skill Builder
### 34. Voice-Clone & Voice-Input
### 35. Google TTS als 3. Voice-Provider

---

## 📊 ZUSAMMENFASSUNG — AKTUELLER STAND

| Kategorie | Offen | Erledigt | Status |
|-----------|-------|----------|--------|
| Auth-Fixes (kritisch) | 2 | 0 | 🔴 |
| SuperAdmin-Seiten | 4 | 7 | 🟡 fast fertig |
| KundenAdmin-Seiten | 8 | 0 | 🟠 |
| Member-Seiten | 6 | 0 | 🟠 |
| Server/Deployment | 5 | 0 | 🟢 |
| Nach Launch | 7 | 0 | 🔮 |
| **GESAMT** | **32** | **18** | |

---

## 🏗️ EMPFOHLENE REIHENFOLGE (Rest)

```
Schritt 1:  Auth-Fix Token-Refresh                              → 30 Min  🔴
Schritt 2:  DB-Schema first_name/last_name prüfen + Migration   → 15 Min  🔴
Schritt 3:  Admin Dashboard KPI-Fix                             → 15 Min  🔴
Schritt 4:  Dark Mode Flash-Fix (1 Zeile in index.html)         → 5 Min   🔴
Schritt 5:  SA Affiliates-Seite                                 → 30 Min  🟠
Schritt 6:  SA Domains + Compliance + Launch-Check              → 60 Min  🟠
Schritt 7:  Admin Kurse + Webinare + VSL                        → 90 Min  🟠
Schritt 8:  Admin Analytics + Domains + Support                 → 90 Min  🟠
Schritt 9:  Member Onboarding + Webinar/VSL/Kurs-Viewer         → 90 Min  🟡
Schritt 10: Stripe + Digistore24 Setup + Cronjobs               → 90 Min  🟢
Schritt 11: Finaler Durchlauf aller User-Flows                  → 2 Std   🟢

Geschätzte Rest-Entwicklungszeit: ~11-12 Stunden
```
