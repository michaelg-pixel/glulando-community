# 🔔 Webhooks

## Digistore24

### IPN Endpoint
```
POST https://glulando.de/webhooks/digistore24
```

### Events
- `payment` - Neue Zahlung
- `subscription.created` - Abo gestartet
- `subscription.cancelled` - Abo gekündigt
- `refund` - Erstattung

## Mailgun

### Endpoint
```
POST https://glulando.de/webhooks/mailgun
```

### Events
- `delivered`
- `opened`
- `clicked`
- `bounced`
