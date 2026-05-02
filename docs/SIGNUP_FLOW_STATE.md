# Signup-Flow — Aktueller Stand (Lite)

**Stand:** 30.04.2026  
**Branch:** `glulando-lite`

---

## ✅ Was funktioniert

### Single-Source-of-Truth: `app.glulando.de/signup`
- View: `public/views/admin-signup.php` (Mobile-optimiert, Nischen-Dropdown, DS24-Affiliate-ID-Feld)
- Backend: `POST /api/v1/auth/signup-admin` → `AuthController::signupAdmin()`
- Alle anderen Hosts → 301 → `app.glulando.de/signup`  
  (siehe `public/index.php` v3.13, geprüft via `$host !== 'app.glulando.de'`)

### DS24-Kauf-Schutz
1. Kunde kauft auf DS24
2. DS24-IPN-Webhook → `BillingController::digistore24Webhook()`
3. `BillingController::handleDigistorePayment()` routed Plan-Käufe an  
   `PendingPlanPurchaseHelper::logPending()`
4. **Eintrag in `feature_purchases`:**
   ```sql
   INSERT INTO feature_purchases
     (webapp_id=0, tenant_id=0, feature_key='plan_<plan>_<billing>',
      digistore_order_id, digistore_product_id, amount_eur,
      status='pending_signup', pending_email=<email>,
      raw_ipn_payload=<json>, purchased_at=NOW())
   ```
5. §356 BGB-konforme Setup-Mail an Käufer (über `PlatformPurchaseMailService::sendPendingActivation`)
6. Käufer klickt Link → `/signup` mit vorausgefüllter Email
7. `signupAdmin()` prüft:
   ```php
   SELECT id FROM feature_purchases
   WHERE pending_email = ? AND status = 'pending_signup' LIMIT 1
   ```
   Ohne Treffer → **HTTP 403** mit Hinweis auf DS24-Kauf

---

## ❌ Was nicht funktioniert / fehlt

### Tote Code-Pfade
- **`src/services/ProvisioningService.php`** prüft `pending_purchases` (mit `setup_token`).  
  Diese Tabelle wird vom DS24-IPN **nicht befüllt**. Service ist unbenutzt seit `setup.php` entfernt wurde.  
  → Kandidat zum Löschen.

### Backlog (laut `GLULANDO_LITE_PLAN.md` §5)
Fehlt komplett in `signupAdmin()`:
- **AI-Branding:** Logo (fal.ai Flux) + Slogan (Claude)
- **10 KI-Experten + 1 KI-Coach:** Avatare + Bios + Persönlichkeiten  
  (Tabelle `fake_community_members` existiert)
- **Affiliate-Pool:** DS24-Marketplace-API → Top-30 nischenrelevant in `partner_referral_map`
- **30 Tage Auto-Posts:** Vorgeplante Einträge in `scheduled_posts`
- **Welcome-Post vom KI-Coach** beim ersten Member-Beitritt

### Nützliche Logik aus `ProvisioningService` (sollte migriert werden, falls man ihn löscht)
- **Email-Match-Check:** Form-Email muss = DS24-Buyer-Email sein  
  (Schutz vor Account-Hijack — DS24-Buyer-Email steht in `feature_purchases.raw_ipn_payload`)
- **Wave-Seat-Limit:** `lite_max_active_tenants` aus `platform_settings` (Default 100)
- **Auto-Post-Config:** `community_ai_config` (Mo/Mi/Fr, 09:00–20:00, 3 Posts/Woche)

---

## 📁 Code-Pfade (Stand `glulando-lite`)

| Pfad | Zweck |
|---|---|
| `public/views/admin-signup.php` | Signup-Form (Frontend) |
| `public/assets/js/admin-signup-page.js` | Form-Logik |
| `public/index.php` | Routing + 301-Redirects |
| `src/controllers/AuthController.php` → `signupAdmin()` | Backend-Endpoint |
| `src/controllers/BillingController.php` → `digistore24Webhook()` | DS24-IPN |
| `src/services/PendingPlanPurchaseHelper.php` | Schreibt `feature_purchases` |
| `src/services/PlatformPurchaseMailService.php` | §356 BGB Setup-Mail |
| `src/services/PendingFeaturePurchaseResolver.php` | Aktiviert Pending nach Signup |
| `src/services/ProvisioningService.php` | **TOT** — kann weg |

---

## 🧪 Test-Befehle

```bash
# 301-Redirect testen
curl -I https://community.glulando.de/signup
# Erwartet: 301 Location: https://app.glulando.de/signup

# Pending-Käufe in DB ansehen
SELECT id, pending_email, feature_key, digistore_order_id, status, purchased_at
FROM feature_purchases
WHERE status = 'pending_signup'
ORDER BY purchased_at DESC
LIMIT 10;
```

---

## 🚨 Risiken

1. **Form ist öffentlich erreichbar.** Backend schützt zwar via Pending-Check, aber jeder kann Form ausfüllen und 403 bekommen. UX-Risiko: keine sichtbare Hürde, viele 403-Versuche möglich. Mitigation: aktuell akzeptabel, später Token-Link aus DS24-Mail erzwingen.
2. **Kein Email-Match-Check.** Person A kauft, Person B kennt die Email → kann sich registrieren. Mitigation: aus `raw_ipn_payload` auslesen (siehe Backlog).
3. **Kein Wave-Seat-Limit.** Bei viralem Erfolg unbegrenzte Tenants. Mitigation: `lite_max_active_tenants` aus `ProvisioningService` migrieren.
4. **Kein Auto-Provisioning.** Nach Signup hat der Admin eine **leere Community**. Erst `community_ai_config` + KI-Experten + Posts müssen separat angelegt werden, bevor das Lite-Versprechen ("60 Sekunden bis zur fertigen Community") eingelöst ist.
