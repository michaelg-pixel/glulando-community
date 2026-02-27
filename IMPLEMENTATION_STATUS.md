# 📊 IMPLEMENTATION STATUS — glulando Platform

> Letzte Aktualisierung: 27.02.2026, 21:30 Uhr
> Dieses Dokument wird nach jedem Arbeitsblock aktualisiert.

---

## 🖥️ Server-Infrastruktur

| Komponente | Pfad auf Server | Status |
|------------|----------------|--------|
| MCP Bridge (Node.js) | `/home/glulando-bridge/htdocs/bridge.glulando.de/mcp-bridge` | ✅ Läuft (pm2) |
| PHP Platform | `/home/glulando/htdocs/glulando.de` | ✅ Deployed & getestet |
| Database (MySQL) | srv1183920, DB: `glulandodb`, User: `bridgeglulando` | ✅ 36 Tabellen + Seed-Daten |
| Domain | `glulando.de` → PHP-App, `bridge.glulando.de` → MCP | ✅ Aktiv |

### Deployment
```bash
cd /home/glulando/htdocs/glulando.de && git pull origin main
```

---

## 📦 MVP Block-Status

### Block 1: Auth & Multi-Tenancy ✅ FERTIG + DEPLOYED
18 Dateien, 21 API-Endpunkte.

### Block 2: Onboarding-Flow ✅ CODE FERTIG
3 Dateien, 5 API-Endpunkte. 3-Fragen-Flow + 7-Tage-Plan + Quick Win.

### Block 3: KI-Coach Chat ✅ CODE FERTIG
2 Dateien, 7 API-Endpunkte. Agent-Switching + Coach Memory + Pro-Model.

### Block 4: Community Feed ✅ CODE FERTIG
3 Dateien, 9 API-Endpunkte. Posts, Kommentare, Likes.

### Block 5: Credits + Stripe ✅ CODE FERTIG (27.02.2026)

**Was gebaut wurde:**

| Datei | Beschreibung | Status |
|-------|-------------|--------|
| `src/services/StripeService.php` | Checkout Session + Webhook Signature Verification (pure API, kein SDK) | ✅ |
| `src/controllers/CreditController.php` | Packages, Balance, History, Purchase, Verify, Webhook | ✅ |
| `src/routes/api.php` | 5 geschützte + 1 öffentlicher Webhook-Endpunkt | ✅ |

**Neue API-Endpunkte (Block 5):**

| Methode | Route | Auth | Beschreibung |
|---------|-------|------|-------------|
| GET | `/api/v1/credits/balance` | JWT | Aktuelles Guthaben + letzte Transaktion |
| GET | `/api/v1/credits/history?page=1&type=usage` | JWT | Transaktions-History (paginiert, filterbar) |
| GET | `/api/v1/credits/packages` | JWT | Verfügbare Credit-Pakete mit Preisen |
| POST | `/api/v1/credits/purchase` | JWT | Stripe Checkout starten → Redirect-URL |
| GET | `/api/v1/credits/verify/{session}` | JWT | Zahlung manuell prüfen (Fallback) |
| POST | `/api/webhooks/stripe` | Signature | Stripe Webhook (kein JWT, Signatur-verifiziert) |

**Purchase Flow:**
```
1. GET  /credits/packages          → User sieht 4 Pakete (100-3000 Credits)
2. POST /credits/purchase          → { package_id: 2 } → Stripe Checkout URL
3. User bezahlt auf Stripe-Seite
4. Stripe sendet Webhook           → POST /api/webhooks/stripe
5. Credits werden gutgeschrieben   → credit_transactions + user_credits
6. Oder: GET /credits/verify/{s}   → Fallback-Prüfung
```

**Features:**
- **Pure API:** Kein Stripe SDK nötig, nur cURL (leichtgewichtig)
- **Webhook-Verifizierung:** HMAC-SHA256 Signatur + Timestamp-Tolerance (5 Min)
- **Idempotenz:** Doppelte Webhooks werden erkannt und ignoriert (Session-ID Check)
- **Flexible Preise:** Pakete aus DB, Admin kann Preise + Badges anpassen
- **Stripe Price ID:** Optional vordefinierte Stripe-Preise oder dynamische price_data
- **History-Filter:** Nach Typ filterbar (usage, purchase, launch_bonus, etc.)
- **Verify-Fallback:** Falls Webhook fehlschlägt, kann User manuell prüfen

**Credit-Pakete (aus DB):**

| Paket | Credits | Preis | €/Credit | Badge |
|-------|---------|-------|----------|-------|
| Small | 100 | 12,00€ | 0,12€ | — |
| Medium | 300 | 24,00€ | 0,08€ | Beliebteste Wahl |
| Large | 1.000 | 69,00€ | 0,069€ | Bestes Preis-Leistung |
| XL | 3.000 | 179,00€ | 0,06€ | — |

**⚠️ Noch zu tun:**
- `STRIPE_SECRET_KEY` in .env auf Server eintragen
- `STRIPE_WEBHOOK_SECRET` in .env eintragen
- Stripe Webhook-Endpunkt in Stripe Dashboard registrieren: `https://glulando.de/api/webhooks/stripe`
- Optional: `stripe_price_id` in credit_packages Tabelle setzen (sonst dynamische Preise)

---

### Block 6: Mailjet + Nurture ⏳ NÄCHSTER SCHRITT

**Geplant:**
- `MailService.php` — Mailjet API Integration
- `MailController.php` — Willkommens-E-Mail, Nurture-Sequenz
- Willkommens-E-Mail bei Registrierung
- 7-Tage Nurture-Sequenz
- Credit-Warnung bei < 10 Credits
- Re-Engagement nach 7 Tagen Inaktivität

---

## 📊 Gesamtübersicht API-Endpunkte

| Block | Endpunkte | Status |
|-------|-----------|--------|
| Block 1: Auth & Multi-Tenancy | 21 | ✅ Deployed |
| Block 2: Onboarding | 5 | ✅ Code fertig |
| Block 3: KI-Coach Chat | 7 | ✅ Code fertig |
| Block 4: Community Feed | 9 | ✅ Code fertig |
| Block 5: Credits + Stripe | 6 | ✅ Code fertig |
| Block 6: Mailjet + Nurture | — | ⏳ |
| **GESAMT** | **48** | |

---

## 📁 Repo-Struktur (aktuell)

```
src/
├── config/          (app.php, auth.php, database.php)
├── core/            (Auth, Database, Response, Router)
├── controllers/
│   ├── AdminController.php
│   ├── AuthController.php
│   ├── ChatController.php          ← Block 3
│   ├── CommentController.php       ← Block 4
│   ├── CreditController.php        ← Block 5
│   ├── FeatureController.php
│   ├── LikeController.php          ← Block 4
│   ├── OnboardingController.php    ← Block 2
│   ├── PostController.php          ← Block 4
│   ├── UserController.php
│   └── WebAppController.php
├── middleware/      (Auth, CORS, Role, Tenant)
├── services/
│   ├── AiService.php               ← Block 2
│   ├── CoachMemoryService.php      ← Block 3
│   ├── CreditService.php           ← Block 2
│   └── StripeService.php           ← Block 5
└── routes/api.php
```

---

## ⚠️ Offene Punkte

1. **GEMINI_API_KEY** — In .env auf Server eintragen
2. **STRIPE_SECRET_KEY + STRIPE_WEBHOOK_SECRET** — In .env eintragen
3. **Stripe Webhook URL** — In Stripe Dashboard registrieren
4. **Block 2-5 noch nicht deployed** — `git pull` auf Server nötig
5. **Kein Frontend** — API steht (48 Endpunkte), SPA fehlt noch
6. **APP_DEBUG=true** — Vor Launch auf `false` setzen
