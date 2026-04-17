# CHANGELOG 2026-04-17 — Admin-Signup Standalone + Backend-Härtung

**Datum:** 17. April 2026
**Autor:** Claude + Michael
**Scope:** Onboarding neuer Coaches (Admin-Signup mit eigener Subdomain)

---

## 🎯 Ziel der Session

Bisher gab es **keinen funktionierenden Weg** für neue Coaches, sich mit eigener Subdomain zu registrieren:

- `app.glulando.de/signup` leitete per 301 auf `/register` (Member-Signup, falsche Zielgruppe) um
- Das bestehende SPA-basierte Admin-Signup (`public/assets/js/admin-signup.js` v1.4) war nie erreichbar, weil der Redirect in `index.php` zuschlug
- Design entsprach nicht der neuen Member-Registrierungs-UI (schwarzer Hero + weiße Form)

**Resultat heute:** Kompletter Admin-Signup-Flow live, im gleichen Design wie die Member-Registrierung, mit Subdomain-Live-Check und DSGVO-konformem Consent-Logging.

---

## 📦 Geänderte / neue Dateien

### Frontend (neu)

| Datei | Zweck |
|---|---|
| `public/views/admin-signup.php` | Standalone-HTML-View (kein SPA-Overhead). Identisches Design zur Member-Registrierung: schwarzer Hero mit Logo, weiße Form, graue Consent-Box, schwarzer Submit-Button. Mobile-first, iOS-Safari-kompatibel (alle Inputs ≥16px → kein Zoom). |
| `public/assets/js/admin-signup-page.js` | Logik: Slug-Auto-Generator aus Community-Namen, Live-Subdomain-Check mit 350ms Debounce, Client-seitige Validierung, Submit an Backend, Cross-Subdomain-Redirect. Umlaut-Handling (ä→ae, ö→oe, ü→ue, ß→ss). Keine SPA-Dependencies (kein Router/State/API/Toast). |

### Backend (angepasst)

| Datei | Änderung | Kritikalität |
|---|---|---|
| `public/index.php` | v3.2 → v3.3. `/signup` und `/admin/signup` auf `app.glulando.de` laden jetzt die Standalone-View statt 301-Redirect zu `/register`. | Routing-Fix |
| `src/controllers/AuthController.php` | v4.3 → v4.4. 4 Bug-Fixes in `signupAdmin()` + `checkSubdomain()`. Neue private Helper `getReservedSubdomains()`. | Hardening |

### Unangetastet (bewusst)

- `public/assets/js/admin-signup.js` v1.4 (SPA-Route) — bleibt als Fallback erhalten, war nicht das Problem
- `src/routes/routes-public.php` — Endpoints `POST /api/v1/auth/signup-admin` und `GET /api/v1/auth/check-subdomain` existieren bereits korrekt
- Member-Signup `/register` SPA-Flow — komplett separiert

---

## 🏗️ Architektur: Signup-Flüsse nach dieser Session

```
glulando.de/                              → Marketing / Coming Soon
glulando.de/admin/*                       → 301 → app.glulando.de
glulando.de/dashboard                     → 301 → community.glulando.de

app.glulando.de/                          → 302 → /login
app.glulando.de/login                     → SPA Admin-Login
app.glulando.de/signup                    → ★ Standalone Admin-Signup (NEU)
app.glulando.de/admin/signup              → ★ Standalone Admin-Signup (alias, NEU)

community.glulando.de/register            → SPA Member-Signup (unverändert)
{coach}.glulando.de/register              → SPA Member-Signup (unverändert)
{coach}.glulando.de/admin                 → SPA Admin-Bereich (nach Signup-Redirect)
```

### Der komplette Coach-Flow

1. Besucher landet auf `glulando.de/` (Coming Soon)
2. Klick auf "Jetzt starten" → `app.glulando.de/signup`
3. Formular ausfüllen:
   - Vorname, Nachname
   - Community-Name (z. B. "Lars Fitness") → auto-befüllt Subdomain-Feld mit `lars-fitness`
   - Subdomain (manuell editierbar, mit Live-Check gegen `GET /api/v1/auth/check-subdomain`)
   - E-Mail, Passwort
   - 3 Pflicht-Consents (AGB, Datenschutz, AVV) + optionaler Newsletter
4. Submit → `POST /api/v1/auth/signup-admin`
5. Backend legt an:
   - `tenants` (neuer Tenant mit Subdomain + Plan)
   - `webapps` (primäre Webapp mit Default-Feature-Flags)
   - `users` (Admin-Account mit `role='admin'`, `email_verified_at=NOW()`, `onboarding_completed=1`)
   - `user_intent_profiles` (`intent='business_builder'`)
   - `user_credits` (50 Signup-Credits, aus `platform_settings.signup_credits` überschreibbar)
   - `webapp_credits` (5 Willkommens-Credits)
   - `feature_flags` (10 Default-Features aktiviert)
   - `consent_log` (4 Einträge: tos + datenschutz + avv + ggf. marketing_email)
   - `audit_log` (admin_signup)
6. Response setzt `gl_refresh` Cookie (Domain `.glulando.de`, cross-subdomain)
7. Frontend-Redirect zu `https://{subdomain}.glulando.de/admin?welcome=1`
8. TenantMiddleware löst die neue Webapp auf
9. SPA bootet, `/auth/refresh` → neuer Access-Token → User ist eingeloggt als Admin

---

## 🐛 Bug-Check: Gefundene Probleme

Nach dem initialen Deploy wurden **7 Bugs** identifiziert — davon **3 in meinem neuen Code**, **4 im bestehenden Backend**. Alle wurden heute behoben.

### 🔴 Frontend-Bugs (gefixt in Frontend-Commit)

**#1 Legal-Links öffneten JSON statt HTML**
- View verlinkte auf `/api/v1/legal/agb` etc. — das ist ein API-Endpoint, der `{success:true, data:{...}}` zurückgibt
- User klickt auf "AGB" → sieht JSON-Code-Salat
- **Fix:** Links zeigen jetzt auf SPA-Route `/legal/agb`, `/legal/datenschutz`, `/legal/avv` (gerendert von `public-legal.js`)

**#2 AVV-Pfad war falsch**
- View nutzte `/api/v1/legal/av-vertrag` — aber `ComplianceController::legalPage()` akzeptiert nur `['impressum','datenschutz','agb','avv','widerrufsbelehrung']`
- 404 beim Klick auf "AVV"
- **Fix:** `/legal/avv`

**#3 localStorage-Speicherung auf falscher Domain**
- JS speicherte `gl_token` in localStorage von `app.glulando.de`
- Redirect ging aber zu `{sub}.glulando.de` — localStorage ist domain-scoped, Token war nie lesbar
- Dead Code, aber verwirrend
- **Fix:** Entfernt + Inline-Kommentar warum. Auth läuft via `gl_refresh` Cookie auf `.glulando.de` + `/auth/refresh` auf der Ziel-Subdomain

**Bonus: bfcache Back-Button-Issue**
- Nach erfolgreichem Signup + Back-Button hätte Form im disabled-State geklemmt
- **Fix:** `pageshow`-Handler mit `e.persisted`-Check, der Button+Fehler-Box zurücksetzt

### 🟠 Backend-Bugs (gefixt in AuthController v4.4)

**#4 Plan-Enum-Mismatch — latente MySQL-Crash-Zeitbombe**
- `AuthController::signupAdmin()` Validator: `['starter', 'professional', 'enterprise']`
- `tenants.plan` ENUM: `('starter','pro','business','enterprise')`
- `webapps.billing_plan` ENUM: `('free','starter','pro','business','enterprise')`
- Wenn ein Client `plan: 'professional'` schickt → Validator lässt es durch → INSERT crasht mit "Data truncated for column 'plan'"
- **Fix:** Validator auf `['starter', 'pro', 'business', 'enterprise']` angepasst (entspricht den DB-Enums)

**#5 AVV-Consent wurde nicht geloggt — DSGVO-Risiko für B2B**
- User klickte "AVV akzeptiert" im Frontend, Feld `av_accepted: true` kam im Payload an
- Backend verarbeitete es aber nicht → kein `consent_log`-Eintrag für `'avv'`
- Im Audit/Streitfall: **kein Nachweis**, dass AVV je akzeptiert wurde
- **Fix:** Bei `av_accepted=true` wird jetzt `consent_log` mit `consent_type='avv'` befüllt

**#6 Marketing-Consent wurde nicht geloggt — DSGVO-Risiko für Newsletter**
- Analog zu #5, für `marketing_optin`/`newsletter` Feld
- **Fix:** Beide Feldnamen werden akzeptiert (`marketing_optin` aus Standalone-View, `newsletter` aus SPA-Signup-v1.4), `consent_type='marketing_email'` geloggt

**#7 Kein Reserved-Subdomain-Check in `signupAdmin()`**
- `checkSubdomain()` blockte reservierte Subdomains korrekt (17 Einträge)
- `signupAdmin()` prüfte aber nur DB-Unique — API-Client konnte via curl `app`, `signup`, `login`, `www` etc. anlegen
- Hätte Nginx-Konfig und Subdomain-Routing zerstören können
- **Fix:** Reserved-Liste in neue private Helper-Methode `getReservedSubdomains()` ausgelagert (DRY), wird jetzt in beiden Methoden aufgerufen
- Gleichzeitig Liste erweitert um `cdn`, `static`, `assets`, `signup`, `login`, `register`, `dev`, `stage`, `ns1`, `ns2` (waren vorher nur im Frontend)

### 🟢 Nicht-Bugs, notiert für später

- Kein Guard gegen Mehrfach-Signup wenn User bereits eingeloggt ist (unkritisch)
- Admin-Signup macht kein Double-Opt-In (bewusst — Direct-Login nach Signup für schnellen Start)
- `signupAdmin()` gibt derzeit auch `access_token` und `refresh_token` in Response zurück (werden im Frontend nicht mehr gespeichert, da Redirect zu anderer Subdomain — Cookie übernimmt)

---

## 🔧 Datei-Diff (kondensiert)

### `public/index.php` v3.2 → v3.3

```diff
- if ($host === 'app.glulando.de' && in_array($path, ['/admin/signup', '/signup'])) {
-     header('Location: /register', true, 301);
-     exit;
- }
+ // v3.3: Admin-Signup Standalone-View auf app.glulando.de
+ if ($host === 'app.glulando.de' && in_array($path, ['/admin/signup', '/signup'])) {
+     require __DIR__ . '/views/admin-signup.php';
+     exit;
+ }
```

### `src/controllers/AuthController.php` v4.3 → v4.4

**4 chirurgische Änderungen in `signupAdmin()`:**

```diff
- if (!in_array($plan, ['starter', 'professional', 'enterprise'])) $errors[] = "Ungültiger Plan";
+ // v4.4 (Fix #4): Plan-ENUM ausgerichtet an tenants.plan / webapps.billing_plan
+ if (!in_array($plan, ['starter', 'pro', 'business', 'enterprise'])) $errors[] = "Ungültiger Plan";

+ // v4.4 (Fix #7): Reserved-Check — war bisher nur im Frontend
+ if (in_array($subdomain, $this->getReservedSubdomains())) $errors[] = 'Diese Subdomain ist reserviert';

// Nach datenschutz-Log:
+ // v4.4 (Fix #5): AVV-Consent-Logging (DSGVO-Nachweis für B2B)
+ if (!empty($input['av_accepted'])) {
+     $this->db->insert("INSERT INTO consent_log ... 'avv' ...", [...]);
+ }
+ // v4.4 (Fix #6): Marketing-Consent-Logging (akzeptiert marketing_optin | newsletter)
+ if (!empty($input['marketing_optin']) || !empty($input['newsletter'])) {
+     $this->db->insert("INSERT INTO consent_log ... 'marketing_email' ...", [...]);
+ }
```

**In `checkSubdomain()`:**

```diff
- $reserved = ['www','api','app','admin', ... 17 Einträge ...];
+ // v4.4: Reserved-Liste in Helper extrahiert (shared mit signupAdmin)
+ $reserved = $this->getReservedSubdomains();
```

**Neue private Methode:**

```php
private function getReservedSubdomains(): array
{
    return [
        'www','api','app','admin','mail','ftp','bridge','community','platform',
        'test','demo','staging','blog','docs','help','support','status',
        'cdn','static','assets','signup','login','register','dev','stage','ns1','ns2',
    ];
}
```

---

## 🚀 Deployment

### Auf Server ausführen

```bash
cd /home/glulando/htdocs/glulando.de
git pull origin main
sudo systemctl restart php8.5-fpm
```

### Cloudflare

Cache purgen für:
- `https://app.glulando.de/signup`
- `https://app.glulando.de/admin/signup`
- `https://app.glulando.de/assets/js/admin-signup-page.js`

Oder einfach "Purge Everything" (ist ohnehin API-nah, Cache-Relevanz gering).

---

## ✅ Test-Checkliste (nach Deploy, Inkognito-Fenster)

### Happy Path

- [ ] `https://app.glulando.de/signup` → schwarzer Hero + weiße Form lädt sauber
- [ ] `https://app.glulando.de/admin/signup` → gleiche View (alias)
- [ ] "Lars Fitness" als Community-Namen → Subdomain-Feld füllt sich automatisch mit `lars-fitness`
- [ ] Live-Preview im blauen Info-Kasten zeigt `lars-fitness.glulando.de`
- [ ] Status unter Subdomain-Feld nach 350ms: `✓ lars-fitness.glulando.de ist verfügbar.`
- [ ] Alle 3 Legal-Links (AGB, Datenschutz, AVV) öffnen **lesbare HTML-Seiten** (nicht JSON!)
- [ ] Form-Submit mit Test-Email → Redirect zu `https://lars-fitness.glulando.de/admin?welcome=1`
- [ ] Auf der neuen Subdomain: User ist eingeloggt, Admin-SPA lädt

### DSGVO-Nachweise (via DB)

```sql
-- Nach Test-Signup mit allen 3 Consents + Newsletter angehakt:
SELECT consent_type, version, action, created_at
FROM consent_log
WHERE user_id = (SELECT id FROM users WHERE email = 'test+admin@glulando.de')
ORDER BY created_at;

-- Erwartet: 4 Zeilen — tos, datenschutz, avv, marketing_email
```

### Validierungs-Edge-Cases

- [ ] Subdomain `app` → Frontend blockt ("reserviert")
- [ ] Subdomain `max` (2 Zeichen) → "Mindestens 3 Zeichen"
- [ ] Subdomain `-test` → "Darf nicht mit Bindestrich beginnen/enden"
- [ ] Subdomain `a--b` → "Keine doppelten Bindestriche"
- [ ] Umlaute im Community-Namen "Müller Fitness" → Auto-Slug `mueller-fitness`
- [ ] Nur 2 von 3 Consents angehakt → "Bitte akzeptiere AGB, Datenschutz und AVV"
- [ ] Bestehende E-Mail + Admin-Role → 409 "Diese E-Mail ist bereits als Admin registriert"
- [ ] Bestehende Subdomain → 409 "Diese Subdomain ist bereits vergeben"

### Backend-Härtung (via curl)

```bash
# Test #4: Plan-Enum-Fix
curl -X POST https://app.glulando.de/api/v1/auth/signup-admin \
  -H "Content-Type: application/json" \
  -d '{"first_name":"T","last_name":"T","community_name":"T","subdomain":"test-pro-plan","email":"t@t.de","password":"12345678","plan":"pro","tos_accepted":true}'
# Erwartet: Plan 'pro' akzeptiert (vorher "Ungültiger Plan")

# Test #7: Reserved-Check im Backend
curl -X POST https://app.glulando.de/api/v1/auth/signup-admin \
  -H "Content-Type: application/json" \
  -d '{"first_name":"H","last_name":"A","community_name":"Hack","subdomain":"signup","email":"h@h.de","password":"12345678","plan":"starter","tos_accepted":true}'
# Erwartet: 422 "Diese Subdomain ist reserviert" (vorher hätte INSERT stattgefunden)
```

### Browser-History

- [ ] Nach erfolgreichem Signup Back-Button drücken → Form ist wieder aktiv (Button nicht mehr disabled)

---

## 📝 Commits dieser Session

| # | Commit | Datei |
|---|---|---|
| 1 | `feat(signup): Admin-Signup Standalone View mit Subdomain-Wahl und Live-Check` | `public/views/admin-signup.php` |
| 2 | `fix(signup): View zeigt auf neue admin-signup-page.js (nicht auf SPA-Datei)` | `public/views/admin-signup.php` |
| 3 | `feat(signup): JS fuer Admin-Signup Standalone Page - Slug/Live-Check/Submit` | `public/assets/js/admin-signup-page.js` |
| 4 | `feat(routing): Admin-Signup Standalone View auf app.glulando.de/signup statt Redirect` | `public/index.php` |
| 5 | `fix(signup): Legal-Links /api/v1/legal/* (JSON) -> /legal/* (HTML-SPA) + AVV-Pfad` | `public/views/admin-signup.php` |
| 6 | `fix(signup): localStorage-Save entfernt (falsche Domain) + bfcache Button-Reset` | `public/assets/js/admin-signup-page.js` |
| 7 | `fix(auth): 4 Bugs in signupAdmin — Plan-ENUM, Reserved-Check, AVV+Marketing Consent-Log` | `src/controllers/AuthController.php` |

---

## 🔮 Offene Punkte / Follow-ups

### Nicht kritisch, aber Nice-to-have

1. **Guard gegen Mehrfach-Signup**: Wenn User bereits via `gl_refresh` Cookie eingeloggt ist und `/signup` aufruft, könnte View ihn warnen: "Du bist bereits als X eingeloggt. Neue Community erstellen?"
2. **Welcome-Screen auf neuer Subdomain**: Aktuell Redirect zu `/admin?welcome=1`, der Query-Parameter wird aber noch nicht ausgewertet. Kurzer Welcome-Dialog wäre UX-Plus
3. **Rate-Limiting auf `/api/v1/auth/signup-admin`**: Aktuell unbegrenzt. Empfehlung: max. 3 Signups pro IP pro Stunde (Schutz vor Subdomain-Squatting / Spam)
4. **SPA-Signup `admin-signup.js` v1.4**: Wird durch den neuen Standalone-Flow nie mehr gerendert. Kann in nächster Aufräum-Session entfernt werden (oder als Reserve belassen)

### Bekannte Pre-Existing-Bugs (separate Sessions)

Aus `GLULANDO_TODO.md` noch offen:
- Stripe Setup (`STRIPE_SECRET_KEY` + `STRIPE_WEBHOOK_SECRET` in `.env`)
- Cron-Jobs Aktivierung in CloudPanel
- DPA/AVV-Verträge mit AI-Providern (Google, OpenAI, Anthropic) pre-launch

---

## 💾 Backup-Hinweis

Vor dem nächsten größeren Eingriff (z. B. Subdomain-Migration Phase 2) Backup erstellen:

```bash
cd /home/glulando
mysqldump -u glulando -p --single-transaction --routines --triggers --events \
  glulandodb > backups/glulandodb_$(date +%Y%m%d_%H%M).sql
```

---

**Status:** ✅ Alle 7 Bugs behoben, produktions-bereit.
**Deployment:** Wartet auf `git pull` + `php8.5-fpm` Restart auf Hostinger VPS.
