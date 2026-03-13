# 🔔 Webhooks — Stand: 13. März 2026

---

## Digistore24 — B2B (Plattform-Abos für Admins)

### IPN Endpoints
```
POST https://glulando.de/api/v1/webhooks/digistore24
POST https://glulando.de/api/webhooks/digistore24
```

### Controller
`BillingController::digistore24Webhook()`

### Events
- `payment` / `subscription_payment` — Neue Zahlung → Plan aktivieren, Credits gutschreiben
- `subscription_created` / `subscription.created` — Abo gestartet → Status active
- `subscription_cancelled` / `subscription.cancelled` — Abo gekündigt
- `refund` — Erstattung → Tenant suspendieren

### Flow
1. IPN kommt rein → Signatur prüfen (sha_sign + IPN-Passwort aus `.env`)
2. `product_id` → `digistore_product_mappings` oder `platform_settings` matchen → Plan ermitteln
3. User existiert? → Plan aktivieren. Nicht? → User + Tenant + WebApp automatisch anlegen
4. Feature-Flags + Credits synchronisieren
5. Affiliate-Tracking (wenn `affiliate` Parameter vorhanden)

---

## Digistore24 — B2C (Member kauft Kurs eines Admins)

### IPN Endpoints
```
POST https://{subdomain}.glulando.de/webhooks/digistore24
POST https://{subdomain}.glulando.de/api/v1/webhooks/digistore24/member
```

### Controller
`MemberDigistoreController::memberWebhook()`

### Events
- `payment` / `subscription_payment` — Kurs-Kauf → Zugang gewähren + Zugangsdaten-Mail
- `refund` — Erstattung → Kurs-Zugang entziehen, ggf. access_level zurücksetzen

### Flow
1. IPN an Subdomain des Admins → `TenantMiddleware` setzt `webapp_id`
2. IPN-Passwort prüfen (Admin-spezifisch aus `webapp_api_integrations` Slug `digistore24_ipn`)
3. `product_id` matchen: erst `courses.digistore_product_id`, dann `digistore_product_mappings`
4. User finden (email + tenant_id) oder neu anlegen (Argon2, Temp-Passwort)
5. `access_level` upgraden (free → member → premium)
6. Kauf in `product_user_purchases` speichern
7. Zugangsdaten-Mail senden (Login-URL, E-Mail, Temp-Passwort bei neuem User)
8. Audit-Log schreiben

### Admin-Setup (Digistore24-Seite)
1. Produkt in Digistore24 anlegen
2. IPN-URL eintragen: `https://{subdomain}.glulando.de/webhooks/digistore24`
3. IPN-Passwort in glulando unter Einstellungen → API-Keys → `digistore24_ipn` speichern
4. Kurs mit `digistore_product_id` verknüpfen (Kurs-Editor oder Wizard)

---

## Stripe — B2B (Plattform-Abos)

### Endpoints
```
POST https://glulando.de/api/v1/webhooks/stripe
POST https://glulando.de/api/webhooks/stripe
```

### Controller
`BillingController::stripeWebhook()`

### Events
- `checkout.session.completed` — Checkout abgeschlossen → Plan aktivieren
- `customer.subscription.updated` — Abo-Status geändert
- `customer.subscription.deleted` — Abo gelöscht → Tenant suspendieren
- `invoice.payment_succeeded` — Monatliche Zahlung OK → Credits gutschreiben
- `invoice.payment_failed` — Zahlung fehlgeschlagen → Status past_due
- `payout.paid` / `payout.failed` — → PayoutController (lexoffice)

### Setup
- `STRIPE_SECRET_KEY` + `STRIPE_WEBHOOK_SECRET` in `.env`
- Webhook-URL in Stripe Dashboard: `https://glulando.de/api/webhooks/stripe`

---

## Mailgun

### Endpoint
```
POST https://glulando.de/webhooks/mailgun
```

### Events
- `delivered` — Zugestellt
- `opened` — Geöffnet
- `clicked` — Link geklickt
- `bounced` — Bounce
