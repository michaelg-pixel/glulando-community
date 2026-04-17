# 🔔 Webhooks — Stand: 17. April 2026

Kurze technische Referenz der Webhook-Endpoints. Admin-Setup-Anleitung siehe [DIGISTORE24_SETUP.md](./DIGISTORE24_SETUP.md).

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

### IPN-Passphrase
- ENV: `DIGISTORE_IPN_PASSWORD` in `.env`

### Flow
1. IPN kommt rein → Signatur prüfen (sha_sign + IPN-Passwort aus `.env`)
2. `product_id` → `digistore_product_mappings` oder `platform_settings` matchen → Plan ermitteln
3. User existiert? → Plan aktivieren. Nicht? → User + Tenant + WebApp automatisch anlegen
4. Feature-Flags + Credits synchronisieren
5. Affiliate-Tracking (wenn `affiliate` Parameter vorhanden)

---

## Digistore24 — B2C (Member kauft Kurs/Credits eines Admins)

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

### IPN-Passphrase Lookup (ab v2.9)
1. `webapp_api_configs.digistore_ipn_password` — pro Community, verschlüsselt via `EncryptionService`. Admin trägt das im UI ein: `/admin/settings` → Payment-Tab → Digistore24 → *IPN-Passwort*
2. ENV `DIGISTORE_IPN_PASSWORD` — globaler Fallback

Wenn nichts gesetzt ist: `WARN` im Log, Webhook wird akzeptiert (Development-Fallback). Für Production unbedingt Stufe 1 setzen.

**Historischer Bug (vor v2.8):** Der alte Code las aus `webapp_api_integrations.slug` — diese Column existiert nicht, Query schlug still fehl, Signatur-Prüfung wurde komplett übersprungen. v2.8 hatte `platform_settings` als Fallback — v2.9 liest jetzt aus der tatsächlich von der UI genutzten Tabelle `webapp_api_configs`.

### Custom-Parameter-Mapping
| Custom-Wert bei Digistore | Glulando-Verhalten |
|---|---|
| `course_{id}` | Kurs-Zugang via `course_price_tiers.digistore_product_id` oder `courses.digistore_product_id` |
| `lp_{id}` | Learning Path via `LearningPathPaymentHandler` |
| `booking_{id}` | Booking-Bestätigung via `BookingCheckoutController::confirmPaidBooking` |
| *(leer)* | Credit-Paket via `credit_packages.digistore_product_id` oder generisches `digistore_product_mappings` |

### Flow
1. IPN an Subdomain des Admins → `TenantMiddleware` setzt `webapp_id`
2. IPN-Passphrase-Lookup (siehe oben), SHA1-Signatur prüfen
3. Dedup-Check via `audit_log.member_ds24_ipn` (key = `event:order_id`)
4. `custom`-Parameter prüfen → spezifischer Handler
5. Sonst: Produkt-ID-Mapping gegen `courses.digistore_product_id` / `digistore_product_mappings`
6. User finden (email + tenant_id) oder neu anlegen (Argon2, Temp-Passwort)
7. `access_level` upgraden (free → member → premium)
8. `ProductDeliveryService::enrollCourse()` bzw. `CreditService::add()`
9. Zugangsdaten-Mail senden
10. Audit-Log schreiben

### Admin-Setup-Anleitung
Siehe [DIGISTORE24_SETUP.md](./DIGISTORE24_SETUP.md)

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
