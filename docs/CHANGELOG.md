# 📋 CHANGELOG — Glulando Platform

---

## 19. März 2026

### ✅ Behavioral AI Engine — Proaktive KI-Reaktionen (5 Kategorien, 12 Trigger)

**Dateien:** `BehavioralEngineService.php` (NEU), `BehavioralController.php` (NEU), `admin-behavioral.js` (NEU), `routes-admin-engagement.php` v2.5, `run.php` v1.9, `sidebar-patches.js` v31, `scripts.json` v305

**DB-Tabellen:** `ai_reaction_rules`, `behavioral_notifications_sent`

- **Engine:** Läuft stündlich via Cron, prüft 12 Trigger-Typen in 5 Kategorien
- **Kategorien:** Inaktivität (3/7/14 Tage), Kurs-Verhalten (Pause, Quiz, Abschluss), Community (erster Post, aktive Woche), Credits (niedrig, nie gekauft), Positive Verstärkung (Streak, erster Kurs)
- **Kanäle:** Push-Notification, Chat-Nachricht (KI-Coach), E-Mail — pro Regel konfigurierbar
- **Cooldown-System:** Jede Regel hat individuellen Cooldown (z.B. 72h, 168h, 336h) — kein Spam
- **Personalisierung:** Variablen in Templates: `{name}`, `{course_title}`, `{progress}`, `{score}`, `{balance}`, `{streak}`
- **Admin-UI `/admin/behavioral`:** KPI-Dashboard (aktive Regeln, 7-Tage-Stats, Gesamt), Kategorien-Cards mit Toggle-Switches, Inline-Editing (Nachricht, Cooldown, Bild-URL)
- **One-Click Seeding:** "12 Standard-Regeln aktivieren" Button für neue Admins
- **API-Routen:** GET rules, POST seed, PATCH rules/{id}, DELETE rules/{id}, GET stats
- **Cron:** Engine im Hourly-Cron, Cleanup (90 Tage) im Daily-Cron
- **Sidebar:** "KI-Verhalten" Link für Admin + SuperAdmin

### ✅ Push Notifications — Bild-Upload statt URL

**Dateien:** `admin-push.js` v3, `scripts.json` v304

- **Vorher:** Bild-URL manuell eingeben
- **Jetzt:** Upload-Button mit Datei-Auswahl (JPG, PNG, WebP, max 2 MB)
- Live-Vorschau nach Upload mit ×-Button zum Entfernen
- Nutzt bestehenden `/api/v1/upload/image` Endpoint
- Empfohlene Größe auf 720×480px korrigiert (reicht für Push, kompakte Datei)
- Action-Button-Felder jetzt `flex-wrap` für Mobile

### ✅ Push Notifications — Rich Notifications (Bild + Action-Buttons)

**Dateien:** `sw.js`, `PushController.php`, `push-notifications.js` v2.2, `admin-push.js` v2, `scripts.json` v303

- **Service Worker:** Unterstützt jetzt `image` (großes Bild), `actions` (bis zu 2 Buttons), `actionUrls` (eigene URL pro Button), `renotify`
- **PushController:** Neue `buildPayload()`-Methode — akzeptiert `image`, `actions`, `actionUrls`, `tag` zentral für `testPush()` und `broadcast()`
- **Admin-UI `/admin/push`:** Bild-Upload, aufklappbare Action-Buttons (je Titel + URL), aktualisierte Tipps
- **GlPush API:** `testPush()` und `broadcast()` akzeptieren jetzt volles Payload-Objekt (rückwärtskompatibel)
- **Kompatibilität:** Image + Actions auf Chrome, Edge, Android. Firefox/Safari ignorieren die Felder graceful

### 🔧 Nächste offene Punkte

- **Stripe Setup:** `STRIPE_SECRET_KEY` + `STRIPE_WEBHOOK_SECRET` in `.env`, Webhook-URL registrieren
- **Cron-Jobs:** In CloudPanel anlegen (Behavioral Engine braucht Hourly-Cron!)
- **Deploy:** `git pull && restart php-fpm`, dann `/admin/behavioral` → "12 Standard-Regeln aktivieren"

---

## 18. März 2026

### ✅ GitHub Actions Deploy-Pipeline gefixt

**Dateien:** Sudoers-Config, `.github/workflows/deploy.yml`

- Self-hosted Runner: Sudoers-Regel korrigiert — `/usr/local/bin/composer` statt `/usr/bin/composer`, `/bin/bash` hinzugefügt
- Deploy-Run #1996 erfolgreich, `git reset --hard origin/main` holt alle Commits nach
- Deploy-Sequenz: `sudo -u glulando bash -c 'cd ... && git fetch && git reset --hard origin/main && composer install'` + `sudo systemctl restart php8.5-fpm`

### ✅ Push Notifications — Komplett funktionsfähig

**Dateien:** `routes-push.php`, `PushController.php`, `push-notifications.js`, `admin-push.js`

- **Bug:** Subscribe/Unsubscribe-Routen hatten keine AuthMiddleware → `$GLOBALS['auth_user']` war leer, Subscriptions wurden nie gespeichert
- **Fix:** Auth-Middleware auf alle Push-Routen angewandt
- Handy + Desktop Subscriptions werden korrekt in `push_subscriptions` gespeichert
- Test-Push erfolgreich an Mobile (Chrome Android) zugestellt
- Desktop-Zustellung hängt von Windows "Nicht stören" + Chrome Notification-Settings ab

### ✅ Login-Hintergrundbild sichtbar gemacht

**Dateien:** `admin-branding.js` v3.4

- **Bug:** `updateLoginPreview()` verschachtelte `.br-login-preview` doppelt, HG-Bild unsichtbar
- **Fix:** Flat-Structure, Bild als `background-size: cover` mit halbtransparentem Overlay
- Admin sieht jetzt eine echte Login-Preview im Branding-Bereich

### ✅ Signup — Passwort-Bestätigung

**Dateien:** `admin-signup.js` v1.4

- "Passwort wiederholen" Feld zwischen Passwort und Submit eingebaut
- Validierung: Match-Check beim Submit, Fehlermeldung bei Mismatch

### ✅ SuperAdmin Credit Costs — Neuer Controller + Margen-Dashboard

**Dateien:** `SuperAdminCreditCostController.php` (NEU), `superadmin-credit-costs.js` v2, `routes-superadmin.php`, `scripts.json` v292

- **Problem:** `/superadmin/credit-costs` hatte keine API-Routen — 404
- **Neuer Controller:** GET (alle Features), PATCH (Credits ändern), POST (neues Feature)
- **Frontend komplett neu:** KPI-Leiste (Features, Ø Revenue, Ø Marge, Warnungen), Kategorie-Header mit Summen, Farbcodierte Margen (Rot <15%, Gelb 15-40%, Blau 40-70%, Grün 70%+)
- **15 Features nachkalkuliert:** Negative Margen eliminiert (z.B. `coaching_moderation_live` von -11% auf 72%), niedrigste Marge jetzt 63%, Durchschnitt ~80%

### ✅ SuperAdmin Compliance — API-Endpunkte gefixt

**Dateien:** `superadmin-compliance.js` v2, `scripts.json` v295

- **Bug:** JS rief falsche Endpoints (`/delete-requests` statt `/deletions`, `/export-logs` statt `/data-export/{uid}`)
- **Fix:** Löschanträge, Export, Consent-Stats — alle 3 Tabs an tatsächliche Controller-Methoden angepasst
- Response-Keys korrigiert (`requests` → `deletion_requests`, `created_at` → `requested_at`)

### ✅ SuperAdmin Tenants — Tarife + Push-Benachrichtigung

**Dateien:** `SuperAdminController.php` v4.6, `superadmin-core.js`

- **Bug:** Backend-Preise waren komplett falsch (Starter €199 statt €49, Business €399 existierte gar nicht)
- **Fix:** Tarife korrigiert — Starter €49 (100 Members), Pro €99 (500 Members), Enterprise €199 (unbegrenzt)
- Starter-Credits: 100/300/1000 (statt 500/1500/3000)
- `credit_transactions.type` von `admin_grant`/`admin_deduct` → `admin_adjustment` (ENUM-kompatibel)
- Push-Benachrichtigung an neuen Admin bei manueller Erstellung

### ✅ Admin E-Mail-Versand gefixt

**Dateien:** `SuperAdminController.php`

- **Bug:** `createTenant()` referenzierte `\Glulando\Core\EmailService()` — Klasse existiert nicht
- **Fix:** Korrigiert auf `\Glulando\Services\MailService()` (Mailjet-Integration, voll funktional)
- Neue Admins (manuell + Signup) bekommen jetzt Zugangsdaten per E-Mail

### ✅ SuperAdmin Launch-Check entfernt

**Dateien:** `sidebar-patches.js`, `superadmin-dashboard-v2.js`, `superadmin-settings.js`, `scripts.json` v297

- Launch-Check Link aus SuperAdmin-Sidebar entfernt
- Schnellzugriff-Card vom Dashboard entfernt
- `PageSALaunch` Funktion + Route `/superadmin/launch` komplett entfernt

### ✅ SuperAdmin Contracts — Neue Seite

**Dateien:** `ContractHelper.php` (NEU), `AuthController.php` v2.3, `superadmin-contracts.js` (NEU), `scripts.json` v298

- **Problem:** `contracts`-Tabelle war leer — Signup erstellte keine Einträge
- **Neuer Helper:** `ContractHelper::createSignupContracts()` erstellt TOS + AVV-Einträge
- **Frontend:** KPI-Stats, Vertrags-Tabelle, Warnung für Kunden ohne Vertrag, "Alle erinnern"-Button
- Neue Signups über `/signup` erstellen automatisch 2 Contract-Records

### 📋 Affiliate-System — Anti-Fraud geplant

- DB-Tabellen existieren: `affiliates`, `affiliate_clicks`, `affiliate_conversions`, `affiliate_assets`
- Backend + Frontend Basis vorhanden, Feldmapping-Probleme identifiziert
- Credit-Belohnungssystem für Referrals fehlt noch (aktuell nur DS24-Provision)
- 6 Anti-Fraud-Maßnahmen definiert: E-Mail-Verifizierung, IP-Check, Rate-Limit, Mindest-Aktivität, Payment-Validierung, Fraud-Dashboard

### 📋 Revenue Model — Überarbeitet

- Keine monatlichen Subscription-Pläne für Admins — rein Credit-basiert
- Admins registrieren kostenlos, kaufen Credit-Pakete (€9, €24, €69, €179)
- Community-Größen-Gebühr ab 20 Members (gestaffelt bis €149/Mo)

---

## 17. März 2026

### ✅ Community Spaces — Neues Feature

**Dateien:** `SpacesController.php` v1.6, `PostController.php`, `member-spaces.js`, `member-spaces-enhance.js`, `member-sidebar-minimal.js` v2.2, `member-agent-bubble.js` v1.9, `routes-member.php`, `scripts.json` v278

- Admin kann eigene Spaces (Kategorien) anlegen mit Name, Icon, Farbe, Beschreibung
- Space-Feed ist vollständig isoliert — nur Posts mit `space_id = X`, kein Merge mit Community-Feed
- `PostController::create()` speichert jetzt `space_id` aus dem Request-Body (vorher ignoriert)
- `PostController::feed()` zeigt nur Posts mit `space_id IS NULL` (kein Overlap in Community)
- Upload-Routen `POST /upload/image` + `POST /upload/media` für Members hinzugefügt (vorher 403)
- Textarea `autoGrow()` — wächst dynamisch mit dem Text, kein Max-Limit, kein Scrollbalken
- `/spaces` in Member-Sidebar `alwaysShow`-Liste aufgenommen
- KI-Agent-Bubble auf `/spaces/*` ausgeblendet (Community-Fokus, nicht KI-Fokus)

### ✅ KI-Auto-Reply in Spaces

**Dateien:** `CommunityAiController.php`, `CommentController.php`, `cli/cron-minutely.php` (NEU), `cli/cron-hourly.php` (NEU), `cli/cron-daily.php` (NEU), `cli/cron-weekly.php` (NEU), `scripts.json` v281

- Nach Member-Post → KI antwortet automatisch als Kommentar wenn `ai_auto_reply = 1` im Space
- KI kennt: Post-Inhalt, Space-Kontext, Coach-Persona, RAG-Wissensbasis, Member-Name + Profil
- Typing-Indikator (animierte Punkte) erscheint sofort, Polling alle 15s bis Antwort da
- Queue-basiert: `community_ai_reply_queue` Tabelle, Status `pending → processing → done`
- 4 Cron-Dateien mit Lock-Files gegen Überlappung

### ✅ Sidebar-Labels editierbar + Branding-Fixes + Chat-Room Bugfixes

(Details siehe vollständiges Changelog v17. März)

---

## 16. März 2026

### ✅ Admin Branding, Members v2.1, Chat Rooms, KI-Agent Bubble, Community Feed

(Details siehe vollständiges Changelog v16. März)

---

## 13. März 2026

### ✅ Course Wizard v3.1, Digistore24 B2C Webhook

(Details siehe vollständiges Changelog v13. März)
