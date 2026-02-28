# 🔧 GLULANDO — Vollständige TODO-Liste
## Stand: 28. Februar 2026

> Dieses Dokument listet ALLE offenen Punkte auf, die vor und nach dem Launch noch umgesetzt werden müssen.
> Ergebnis aus dem Abgleich: Dokumentation (MDs) ↔ Backend (PHP Controllers) ↔ Frontend (JS SPA) ↔ Datenbank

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

### 2. SuperAdmin Dashboard — Falsches KPI-Mapping

**Problem:** Das Frontend (`PageSuperAdmin` in pages.js) erwartet andere Keys als die API liefert.

**API-Response (SuperAdminController::dashboard):**
```json
{
  "tenants": { "total": 1, "active": 1, ... },
  "webapps": 1,
  "users": { "total": 1, "active_7d": 1 },
  "revenue": { "mrr": 0, "arr": 0 },
  "engagement": { ... },
  "credits": { ... },
  "pending_contracts": 0,
  "open_tickets": 0
}
```

**Frontend erwartet:**
```javascript
data?.total_webapps     // ← existiert nicht, heißt data?.webapps
data?.total_tenants     // ← existiert nicht, heißt data?.tenants?.total
data?.mrr               // ← existiert nicht, heißt data?.revenue?.mrr
data?.active_7d         // ← existiert nicht, heißt data?.users?.active_7d
data?.tables_count      // ← existiert nicht in API
data?.pending_deletions // ← existiert nicht, heißt pending_contracts
```

**Lösung:** Frontend-Mapping in `PageSuperAdmin()` anpassen an tatsächliche API-Struktur.

**Datei:** `public/assets/js/pages.js` → Funktion `PageSuperAdmin`

---

### 3. SuperAdmin — Fehlende Sidebar-Navigation

**Problem:** Die Sidebar (`Layout.shell()` in app.js) zeigt für SuperAdmin nur die normalen Admin-Links, aber KEINE eigene SuperAdmin-Sektion.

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
├── Einstellungen (/superadmin/settings)
├── Audit-Log (/superadmin/audit)
└── Launch (/superadmin/launch)
```

**Datei:** `public/assets/js/app.js` → `Layout.shell()` (Sidebar-Bereich)

---

### 4. SuperAdmin Route-Absicherung

**Problem:** In `app.js` prüft der Router nur `admin` als Rolle. Jeder Admin kann auf `/superadmin/*` zugreifen.

**Lösung:** Neues Route-Flag `{ superadmin: true }` einführen:
```javascript
if (matched.superadmin && State.user?.role !== 'superadmin') {
    return Router.navigate('/dashboard', true);
}
```

**Datei:** `public/assets/js/app.js` → `Router.resolve()`

---

## 🟠 FEHLENDE FRONTEND-SEITEN — SuperAdmin (Phase 7A)

Backend-APIs existieren alle in `SuperAdminController.php`. Frontend fehlt komplett.

---

### 5. Seite: SuperAdmin → Kunden-Verwaltung (`/superadmin/tenants`)

**API:** `GET tenants/{id}/detail`, `POST suspend`, `POST reactivate`, `POST impersonate`

**Frontend:** Tabelle (Name, Email, Plan, Status, WebApps, Vertrag), Filter, Suche, Detail-Ansicht, Aktions-Buttons

---

### 6. Seite: SuperAdmin → WebApp-Verwaltung (`/superadmin/webapps`)

**API:** `GET webapps`, `GET webapps/{id}/features`, `PATCH webapps/{id}/features`

**Frontend:** Tabelle (Name, Subdomain, Tenant, Plan, Status, Members, Credits), Feature-Flag Toggle-Panel

---

### 7. Seite: SuperAdmin → Verträge & Compliance (`/superadmin/contracts`)

**API:** `GET contracts`, `POST contracts/remind`

**Frontend:** Vertragstabelle, Tenants ohne Vertrag (Warnung), Erinnerungs-Button

---

### 8. Seite: SuperAdmin → Credit-Übersicht (`/superadmin/credits`)

**API:** `GET credits`, `POST credits/adjust`

**Frontend:** KPIs, Credit-Tabelle pro WebApp (Balance, Verbrauch, Farbcodierung), Manuell-Anpassungs-Modal

---

### 9. Seite: SuperAdmin → Revenue Dashboard (`/superadmin/revenue`)

**API:** `GET billing/revenue`, `POST billing/activate`

**Frontend:** MRR/ARR KPIs, Revenue-Chart, Transaktionen, Manuelle Aktivierung

---

### 10. Seite: SuperAdmin → System-Einstellungen (`/superadmin/settings`)

**API:** `GET/PATCH settings`, `POST maintenance`

**Frontend:** Formular (Preise, Credits, Version), TOS-Verwaltung, Maintenance-Toggle

---

### 11. Seite: SuperAdmin → Audit-Log (`/superadmin/audit`)

**API:** `GET audit-log`

**Frontend:** Tabelle (Datum, Admin, Aktion, Entity, Details), Filter, Pagination

---

### 12. Seite: SuperAdmin → Affiliates (`/superadmin/affiliates`)

**API:** `GET/PATCH affiliates`, `POST assets`, `GET top`

**Frontend:** Affiliate-Tabelle, Top-Ranking, Werbematerial-Upload

---

### 13. Seite: SuperAdmin → Custom Domains (`/superadmin/domains`)

**API:** `GET domains`, `POST domains/{id}/retry-ssl`

**Frontend:** Domain-Tabelle, SSL-Status, Retry-Button

---

### 14. Seite: SuperAdmin → DSGVO-Verwaltung (`/superadmin/compliance`)

**API:** `GET/PATCH deletions`, `POST data-export`, `GET consent-stats`

**Frontend:** Löschanfragen, Consent-Statistiken, Datenexport-Trigger

---

## 🟡 FEHLENDE FRONTEND-SEITEN — Kunden-Admin (Phase 7B)

---

### 15. Seite: Admin → Kurse verwalten (`/admin/courses`)

**API:** `POST/PATCH/DELETE admin/courses`, `PATCH publish`

**Frontend:** Kurs-Tabelle, Erstellen/Bearbeiten-Formular, Publish-Toggle

---

### 16. Seite: Admin → Webinare verwalten (`/admin/webinars`)

**API:** `POST/PATCH/DELETE admin/webinars`, `PATCH status`

**Frontend:** Webinar-Tabelle, EverWebinar-Formular (Chat, CTA, Angebot, Fake-Viewer)

---

### 17. Seite: Admin → VSL verwalten (`/admin/vsls`)

**API:** `GET/POST/PATCH/DELETE admin/vsls`, `PATCH publish`

**Frontend:** VSL-Tabelle, Erstellen-Formular (Video, CTA, Countdown, Exit-Popup, Design)

---

### 18. Seite: Admin → Analytics (`/admin/analytics`)

**API:** `GET admin/analytics`

**Frontend:** Charts (Member-Growth, Posts, Chat-Nutzung), Credit-Verbrauch, Kurs-Fortschritt

---

### 19. Seite: Admin → Custom Domains (`/admin/domains`)

**API:** `POST/PATCH/DELETE admin/domains`, `POST verify`, `GET status`

**Frontend:** Domain-Liste (max 2), CNAME-Anzeige, DNS-Prüfung, SSL-Status

---

### 20. Seite: Admin → Support-Verwaltung (`/admin/support`)

**API:** `GET/PATCH admin/support/tickets`, `POST messages/escalate`, Stats, Canned Responses

**Frontend:** Ticket-Tabelle, Detail, Antwort, Eskalation, Stats, Einstellungen

---

### 21. Seite: Admin → Legal/Compliance (`/admin/legal`)

**API:** `GET/POST admin/legal`, `PATCH publish`, Consents, Opt-Ins

**Frontend:** Legal-Page Editor, Consent-Übersicht, Opt-In Status

---

### 22. Admin Settings → Digistore24-Tab (erweitern)

**Frontend fehlt:** Neuer Tab in PageAdminSettings mit Vendor-ID, API-Key, Produkt-Mappings, IPN-Log

---

## 🟡 FEHLENDE MEMBER-FRONTEND-SEITEN

---

### 23. Webinar-Raum (`/webinars/{id}`) — EverWebinar-Style Player

### 24. VSL-Viewer (`/vsl/{id}`) — Fullscreen Video + CTA

### 25. Kurs-Detail (`/courses/{id}`) — Video-Player + Fortschritt

### 26. Onboarding-Flow (`/onboarding`) — 3-Fragen-Chat nach Registrierung

### 27. Affiliate-Dashboard (`/affiliate`) — Clicks, Conversions, Links, Material

### 28. Support-Ticket Detail (`/support/{id}`) — Nachrichten-Thread

---

## 🔵 FRONTEND-BUGS & VERBESSERUNGEN

---

### 29. Admin Dashboard — Falsches API-Mapping (data.members.total statt data.total_members)

### 30. Admin Members — Feldnamen-Mismatch (first_name/last_name vs name)

### 31. Register — Sendet first_name/last_name, DB hat nur name-Spalte

### 32. Dark Mode — Weißer Flash beim Laden (Inline-Script im Head nötig)

---

## 🟢 SERVER & DEPLOYMENT

---

### 33. Stripe Setup (Keys, Webhook, Products)

### 34. Digistore24 Setup (Produkte, IPN, Mappings)

### 35. Cronjobs einrichten (setup-crons.sh)

### 36. SSL für Custom Domains (acme.sh)

### 37. Monitoring (UptimeRobot, Error-Logging, APP_DEBUG=false)

### 38. DB-Schema: first_name/last_name Spalten oder name-Umstellung

---

## 🔮 NACH LAUNCH (Phase 10+)

### 39. Remotion Video-Generierung
### 40. AutoPilot Mode
### 41. Buddy System
### 42. Success Pattern Recognition
### 43. Custom Skill Builder
### 44. Voice-Clone & Voice-Input
### 45. Google TTS als 3. Voice-Provider

---

## 📊 ZUSAMMENFASSUNG

| Kategorie | Anzahl | Priorität |
|-----------|--------|-----------|
| Auth-Fix (kritisch) | 1 | 🔴 Sofort |
| Frontend-Bugs (kritisch) | 4 | 🔴 Sofort |
| SuperAdmin-Seiten (fehlen) | 10 | 🟠 Vor Launch |
| KundenAdmin-Seiten (fehlen) | 8 | 🟠 Vor Launch |
| Member-Seiten (fehlen) | 6 | 🟡 Vor Launch |
| Server/Deployment | 6 | 🟢 Vor Launch |
| DB-Anpassungen | 3 | 🟠 Vor Launch |
| Nach Launch | 7 | 🔮 Q3 2026 |
| **GESAMT** | **45** | |

---

## 🏗️ EMPFOHLENE REIHENFOLGE

```
Schritt 1: Auth-Fix (Token-Refresh)                     → 30 Min
Schritt 2: DB-Schema Prüfung (name vs first_name)       → 15 Min
Schritt 3: SuperAdmin Sidebar + Route-Absicherung       → 30 Min
Schritt 4: SuperAdmin Dashboard KPI-Fix                  → 15 Min
Schritt 5: Admin Dashboard KPI-Fix                       → 15 Min
Schritt 6: SuperAdmin-Seiten (5-8, 10-14)               → je 30-45 Min = ~5 Std
Schritt 7: KundenAdmin-Seiten (15-22)                   → je 30-45 Min = ~5 Std
Schritt 8: Member-Seiten (23-28)                         → je 30-45 Min = ~3 Std
Schritt 9: Stripe + Digistore24 Setup                   → 1 Std
Schritt 10: Cronjobs + Monitoring                        → 30 Min
Schritt 11: Finaler Test aller Flows                     → 2 Std

Geschätzte Gesamtzeit: ~18-20 Stunden Entwicklungsarbeit
```
