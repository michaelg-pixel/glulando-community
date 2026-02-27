# 🔔 Webhooks

## Digistore24

### IPN Endpoint
```
POST https://glulando.de/webhooks/digistore24
```

### Events
- `payment` — Neue Zahlung → access_level setzen, Credits gutschreiben
- `subscription.created` — Abo gestartet → Zugang freischalten
- `subscription.cancelled` — Abo gekündigt → Zugang entziehen
- `refund` — Erstattung → Zugang entziehen, Credits abziehen

## Stripe

### Endpoint
```
POST https://glulando.de/webhooks/stripe
```

### Events
- `checkout.session.completed` — Zahlung abgeschlossen → Credits gutschreiben
- `customer.subscription.created` — Abo gestartet → Zugang freischalten
- `customer.subscription.deleted` — Abo gekündigt → Zugang entziehen
- `invoice.payment_failed` — Zahlung fehlgeschlagen → Warnung an User
- `charge.refunded` — Erstattung → Credits abziehen

### Sicherheit
- Webhook-Signatur-Validierung via `stripe_webhook_secret`
- Replay-Schutz über Timestamp-Check

## Mailjet

### Endpoint
```
POST https://glulando.de/webhooks/mailjet
```

### Events
- `sent` — E-Mail zugestellt
- `open` — E-Mail geöffnet
- `click` — Link geklickt
- `bounce` — Zustellung fehlgeschlagen
- `spam` — Als Spam markiert
- `unsub` — Abmeldung

### Konfiguration
- Event-Tracking im Mailjet Dashboard aktivieren
- Webhook-URL pro Event-Typ hinterlegen
- Authentifizierung über Custom Header oder IP-Whitelist
