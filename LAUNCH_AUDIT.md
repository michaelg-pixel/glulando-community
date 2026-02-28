# 🔍 LAUNCH AUDIT — glulando Platform
> Erstellt: 28.02.2026 | Status: PRE-LAUNCH

---

## 🔴 KRITISCH (Launch-Blocker)

### 1. subscription-check.php referenziert nicht-existente `billing` Tabelle
**Datei:** `scripts/subscription-check.php`
**Problem:** Script macht JOINs auf `billing` Tabelle (`b.plan_type`, `b.billing_end`, `b.stripe_subscription_id`) — diese Tabelle existiert nicht.
**Korrekt:** Billing-Daten liegen auf der `tenants` Tabelle (`plan`, `plan_billing`, `next_billing_date`).
**Fix:** SQL-Queries in subscription-check.php auf `tenants` umschreiben.
**Priorität:** 🔴 Wöchentlicher Cronjob schlägt fehl

### 2. BillingController.createCustomerFromPurchase() — falsche Spaltennamen
**Datei:** `src/controllers/BillingController.php`, Zeile ~290
**Problem:** INSERT in `users` nutzt `password_hash`, `first_name`, `last_name` — Tabelle hat aber `password`, `name`.
```sql
-- FALSCH (im Code):
INSERT INTO users (..., password_hash, first_name, last_name, ...)
-- KORREKT (laut Schema):
INSERT INTO users (..., password, name, ...)
```
**Fix:** Spalten-Mapping korrigieren. `name = "{$firstName} {$lastName}"`.
**Priorität:** 🔴 Neue Kunden-Registrierung via Digistore24 schlägt fehl

### 3. Keine API-Keys konfiguriert (.env)
**Fehlende Keys:**
- `GEMINI_API_KEY` — Default-KI-Provider, ohne funktioniert kein Chat/Onboarding
- `MAILJET_API_KEY` + `MAILJET_API_SECRET` — ohne funktioniert kein E-Mail-Versand
- `STRIPE_SECRET_KEY` + `STRIPE_WEBHOOK_SECRET` — ohne funktioniert kein Credit-Kauf
- `DIGISTORE_IPN_PASSWORD` — ohne keine Signatur-Verifizierung (aktuell: akzeptiert alles!)
**Fix:** Keys beschaffen und in `.env` eintragen.
**Priorität:** 🔴 Plattform-Kernfunktionen nicht nutzbar

### 4. stripe_price_id leer bei allen Credit-Paketen
**Tabelle:** `credit_packages` — alle 4 Pakete haben `stripe_price_id = NULL`
**Fix:** `php scripts/stripe-setup.php` nach Eintragen des STRIPE_SECRET_KEY.
**Priorität:** 🔴 Credit-Kauf unmöglich

### 5. Deploy-Workflow: Pfad-Mismatch
**Datei:** `.github/workflows/deploy.yml`
**Problem:** Nutzt `/home/glulando-deploy/htdocs/glulando.de` — korrekt ist `/home/glulando/htdocs/glulando.de`
**Fix:** Pfad in deploy.yml korrigieren.
**Priorität:** 🔴 Auto-Deploy schlägt fehl

---

## 🟡 WICHTIG (Vor Launch fixen)

### 6. webapp_ai_settings für WebApp 1 fehlt
**Tabelle:** `webapp_ai_settings` — 0 Einträge
**Problem:** CustomerAdminController.getAiSettings() und ChatController könnten NULL-Referenzen werfen.
**Fix:** Default-Eintrag für webapp_id=1 seeden.
**Priorität:** 🟡 Admin-Settings-Seite zeigt leere Werte

### 7. Feature-Flag Naming-Inkonsistenz
**BillingController.planFeatures:** `content_flow`, `smart_booking`, `auto_pilot`
**feature_flags Tabelle:** `contentflow`, (kein `smart_booking`), (kein `auto_pilot`)
**Problem:** Wenn Digistore24-Kauf eintrifft und syncFeatureFlags() läuft, werden falsche Flag-Namen geschrieben.
**Fix:** Naming in BillingController oder DB vereinheitlichen.
**Priorität:** 🟡 Plan-Upgrade setzt falsche Features

### 8. Feature-Flags: Zu viele Features deaktiviert
**Aktuell aktiviert (webapp_id=1):** community_feed, ki_coach, onboarding_flow (3 von 10)
**Deaktiviert:** video_courses, webinars, contentflow, smart_crm, voice_clone, gamification, buddy_system
**Frage:** Sollen für die Haupt-Plattform (Enterprise-Level) nicht alle Features aktiv sein?
**Priorität:** 🟡 Ganze Bereiche der SPA sind unsichtbar

### 9. APP_DEBUG Status unklar
**Problem:** Nicht geprüft ob `.env` auf dem Server `APP_DEBUG=true` hat.
**Risiko:** Stack-Traces mit DB-Credentials in API-Responses.
**Fix:** Auf Server prüfen: `grep APP_DEBUG .env`
**Priorität:** 🟡 Sicherheitsrisiko

### 10. composer install — Status unklar
**Problem:** Nicht verifiziert ob `vendor/autoload.php` auf dem Server existiert.
**Risiko:** Alle PHP-Scripts (inkl. Cronjobs) scheitern beim Autoloading.
**Fix:** Auf Server prüfen: `ls -la vendor/autoload.php` oder `composer install --no-dev`.
**Priorität:** 🟡 Alles scheitert ohne Autoloader

### 11. Kein SmartBooking Feature-Flag vorhanden
**Tabelle:** `feature_flags` hat keinen Eintrag für `smart_booking`
**Problem:** AddOnController.bookingAvailable() prüft möglicherweise Feature-Flag — ohne Eintrag wird Booking blockiert.
**Priorität:** 🟡 Buchungsfunktion könnte nicht erreichbar sein

---

## 🟢 NICE-TO-HAVE (Nach Launch)

### 12. UptimeRobot einrichten
**URLs:** `https://glulando.de/api/health` + `https://bridge.glulando.de/mcp`
**Priorität:** 🟢 Monitoring

### 13. acme.sh für Custom Domains
**Problem:** Custom Domain SSL-Zertifikate können nicht automatisch erstellt werden.
**Fix:** `acme.sh` installieren, CustomDomainController nutzt es für SSL.
**Priorität:** 🟢 Nur nötig wenn Kunden Custom Domains nutzen

### 14. Gemini-Model veraltet in ai_agents
**Tabelle:** `ai_agents` — alle nutzen `gemini-2.0-flash`
**AiService:** Provider-Mapping hat `gemini-2.0-flash` und `gemini-1.5-flash`
**Hinweis:** Prüfen ob Model-String bei Google API tatsächlich so heißt.
**Priorität:** 🟢 Erst relevant wenn GEMINI_API_KEY eingetragen

### 15. E-Mail Opt-In: Double Opt-In Flow testen
**Tabelle:** `email_opt_ins` — 0 Einträge
**Problem:** DSGVO erfordert Double-Opt-In für Marketing-Mails (Nurture-Sequenz).
**Fix:** Sicherstellen dass Registration → Opt-In-Mail → Bestätigung → Nurture-Start korrekt verkettet ist.
**Priorität:** 🟢 Rechtlich wichtig, aber nicht technisch blockierend

---

## 📊 DATENBANK-AUDIT

### Tabellen mit Seed-Daten (OK ✅)
| Tabelle | Einträge | Status |
|---------|----------|--------|
| users | 1 (SuperAdmin) | ✅ |
| tenants | 1 (glulando Platform) | ✅ |
| webapps | 1 (glulando Community) | ✅ |
| ai_agents | 4 (coach, onboarding, support, sales) | ✅ |
| credit_packages | 4 (100/300/1000/3000 Credits) | ✅ |
| credit_costs | 60 Feature-Preise | ✅ |
| platform_settings | 7 Einträge | ✅ |
| feature_flags | 10 Flags (3 aktiv) | ⚠️ |
| legal_pages | 5 (Impressum, Datenschutz, AGB, Widerruf, AVV) | ✅ |
| email_templates | 16 Templates | ✅ |
| user_credits | 1 (SuperAdmin: 1000 Credits) | ✅ |

### Tabellen die leer sein dürfen (werden zur Laufzeit befüllt)
`chat_messages`, `posts`, `comments`, `likes`, `notifications`, `bookings`, `booking_slots`, `content_calendar`, `crm_leads`, `crm_activities`, `courses`, `webinars`, `vsls`, `support_tickets`, `support_messages`, `audit_log`, `credit_transactions`, `affiliate_clicks`, `affiliate_conversions`, `affiliates`, `contracts`, `consent_log`, `cookie_consents`, `data_deletion_requests`, `email_opt_ins`, `push_subscriptions`, `refresh_tokens`, `sessions`, `custom_domains`, `coach_memory`, `course_progress`, `user_intent_profiles`

### Tabellen die Seed-Daten brauchen (fehlend ⚠️)
| Tabelle | Erwartet | Status |
|---------|----------|--------|
| webapp_ai_settings | 1 Eintrag für webapp_id=1 | ⚠️ LEER |
| webapp_api_configs | 1 Eintrag für webapp_id=1 | ⚠️ LEER |
| support_escalation_rules | Mindestens 1 Default-Regel | ⚠️ LEER |
| support_canned_responses | Einige Vorlagen | ⚠️ OPTIONAL |
| digistore_product_mappings | Nach Digistore24-Setup | ⚠️ OPTIONAL |

---

## ✅ FIX-REIHENFOLGE (Empfehlung)

1. **BillingController Spaltennamen fixen** (Bug #2) — 5 Min
2. **subscription-check.php auf tenants-Tabelle umschreiben** (Bug #1) — 10 Min
3. **Deploy-Workflow Pfad fixen** (Bug #5) — 2 Min
4. **Feature-Flag Naming vereinheitlichen** (Bug #7) — 10 Min
5. **webapp_ai_settings + webapp_api_configs seeden** (Bug #6) — 5 Min
6. **Feature-Flags für Haupt-WebApp aktivieren** (Bug #8) — 2 Min
7. **Auf Server: composer install, APP_DEBUG prüfen** (Bug #9, #10)
8. **API-Keys beschaffen und eintragen** (Bug #3) — extern
9. **Stripe-Setup ausführen** (Bug #4) — nach #8
