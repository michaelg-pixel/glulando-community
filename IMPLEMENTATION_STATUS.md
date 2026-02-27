# 📊 IMPLEMENTATION STATUS — glulando Platform

> Letzte Aktualisierung: 27.02.2026, 21:50 Uhr
> Dieses Dokument wird nach jedem Arbeitsblock aktualisiert.

---

## 🖥️ Server-Infrastruktur

| Komponente | Pfad auf Server | Status |
|------------|----------------|--------|
| MCP Bridge (Node.js) | `/home/glulando-bridge/htdocs/bridge.glulando.de/mcp-bridge` | ✅ Läuft (pm2) |
| PHP Platform | `/home/glulando/htdocs/glulando.de` | ✅ Deployed |
| Database (MySQL) | srv1183920, DB: `glulandodb` | ✅ 36 Tabellen + Seed-Daten |
| Domain | `glulando.de` → PHP, `bridge.glulando.de` → MCP | ✅ Aktiv |

### Deployment
```bash
cd /home/glulando/htdocs/glulando.de && git pull origin main
```

---

## ✅ ALLE 6 MVP-BLÖCKE FERTIG

### Block 1: Auth & Multi-Tenancy ✅ DEPLOYED
18 Dateien, 21 Endpunkte. JWT, Tenant Resolution, RBAC, DSGVO-Delete.

### Block 2: Onboarding-Flow ✅ CODE FERTIG
3 Dateien, 5 Endpunkte. 3-Fragen-Flow, 7-Tage-Plan, Quick Win.

### Block 3: KI-Coach Chat ✅ CODE FERTIG
2 Dateien, 7 Endpunkte. Agent-Switching, Coach Memory, Pro-Model (Claude).

### Block 4: Community Feed ✅ CODE FERTIG
3 Dateien, 9 Endpunkte. Posts, Kommentare, Likes, Pagination.

### Block 5: Credits + Stripe ✅ CODE FERTIG
2 Dateien, 6 Endpunkte. Checkout, Webhook, Pakete, Balance, History.

### Block 6: Mailjet + Nurture + Notifications ✅ CODE FERTIG (27.02.2026)

**Was gebaut wurde:**

| Datei | Beschreibung | Status |
|-------|-------------|--------|
| `src/services/MailService.php` | Mailjet v3.1 API, HTML-Templates, Welcome, Nurture (Day 1-7), Credit-Warning, Re-Engagement | ✅ |
| `src/controllers/NotificationController.php` | In-App Notifications CRUD + E-Mail-Trigger für Cronjobs | ✅ |
| `src/routes/api.php` | 4 User-Endpunkte + 4 Admin-Endpunkte | ✅ |

**Neue API-Endpunkte (Block 6):**

| Methode | Route | Auth | Beschreibung |
|---------|-------|------|-------------|
| GET | `/api/v1/notifications` | JWT | Notifications laden (paginiert) |
| PATCH | `/api/v1/notifications/{id}/read` | JWT | Als gelesen markieren |
| POST | `/api/v1/notifications/read-all` | JWT | Alle als gelesen markieren |
| GET | `/api/v1/notifications/unread-count` | JWT | Badge-Counter für Frontend |
| POST | `/api/v1/admin/mail/welcome` | JWT+Admin | Willkommens-E-Mail senden |
| POST | `/api/v1/admin/mail/nurture` | JWT+Admin | 7-Tage Nurture-Sequenz triggern |
| POST | `/api/v1/admin/mail/credit-warning` | JWT+Admin | Credit-Warnung für User < 10 |
| POST | `/api/v1/admin/mail/re-engage` | JWT+Admin | Re-Engagement (7 Tage inaktiv) |

**E-Mail-Typen:**

| E-Mail | Trigger | Inhalt |
|--------|---------|--------|
| Willkommen | Nach Registrierung | Begrüßung + Gratis-Credits + CTA: Onboarding |
| Nurture Tag 1 | +1 Tag | Startplan-Erinnerung |
| Nurture Tag 2 | +2 Tage | Momentum aufbauen |
| Nurture Tag 3 | +3 Tage | Community entdecken |
| Nurture Tag 5 | +5 Tage | Halbzeit-Check |
| Nurture Tag 7 | +7 Tage | Woche 1 Gratulation + Ausblick |
| Credit-Warnung | Balance < 10 | Nachlade-Aufforderung |
| Re-Engagement | 7-30 Tage inaktiv | Coach wartet + CTA |

**Cronjob-Setup (auf Server):**
```bash
# Täglich um 9:00 Uhr morgens
0 9 * * * curl -s -X POST https://glulando.de/api/v1/admin/mail/nurture -H "Authorization: Bearer $ADMIN_TOKEN" > /dev/null
0 9 * * * curl -s -X POST https://glulando.de/api/v1/admin/mail/credit-warning -H "Authorization: Bearer $ADMIN_TOKEN" > /dev/null
0 9 * * 1 curl -s -X POST https://glulando.de/api/v1/admin/mail/re-engage -H "Authorization: Bearer $ADMIN_TOKEN" > /dev/null
```

**Features:**
- **Responsive HTML-Templates:** glulando-Branding (Blau #1E40AF), Mobile-optimiert
- **Dual-Notification:** Jede E-Mail erstellt auch eine In-App Notification
- **Unread-Counter:** Für Badge im Frontend Header
- **Nurture-Personalisierung:** User-Name + Nische in allen E-Mails
- **Idempotent:** Nurture-Trigger sendet nur an User mit passendem Registrierungstag
- **Re-Engagement:** Nur 7-30 Tage inaktiv (nicht älter, keine Spam-Gefahr)

**⚠️ Noch zu tun:**
- `MAILJET_API_KEY` + `MAILJET_API_SECRET` in .env eintragen
- `MAIL_FROM_EMAIL` + `MAIL_FROM_NAME` in .env eintragen
- Willkommens-E-Mail in AuthController.register() einbauen (aktuell nur manuell via Admin)
- Cronjobs auf Server einrichten

---

## 📊 GESAMTÜBERSICHT

| Block | Endpunkte | Dateien | Status |
|-------|-----------|---------|--------|
| 1: Auth & Multi-Tenancy | 21 | 18 | ✅ Deployed |
| 2: Onboarding | 5 | 3 | ✅ Code fertig |
| 3: KI-Coach Chat | 7 | 2 | ✅ Code fertig |
| 4: Community Feed | 9 | 3 | ✅ Code fertig |
| 5: Credits + Stripe | 6 | 2 | ✅ Code fertig |
| 6: Mail + Notifications | 8 | 2 | ✅ Code fertig |
| **GESAMT** | **56** | **30** | **✅ MVP KOMPLETT** |

---

## 📁 Repo-Struktur (final)

```
src/
├── config/              (app.php, auth.php, database.php)
├── core/                (Auth, Database, Response, Router)
├── controllers/
│   ├── AdminController.php
│   ├── AuthController.php
│   ├── ChatController.php
│   ├── CommentController.php
│   ├── CreditController.php
│   ├── FeatureController.php
│   ├── LikeController.php
│   ├── NotificationController.php
│   ├── OnboardingController.php
│   ├── PostController.php
│   ├── UserController.php
│   └── WebAppController.php
├── middleware/           (Auth, CORS, Role, Tenant)
├── services/
│   ├── AiService.php
│   ├── CoachMemoryService.php
│   ├── CreditService.php
│   ├── MailService.php
│   └── StripeService.php
└── routes/api.php
```

---

## ⚠️ Offene Punkte (vor Deploy)

1. **API Keys in .env eintragen:** GEMINI_API_KEY, STRIPE_SECRET_KEY, STRIPE_WEBHOOK_SECRET, MAILJET_API_KEY, MAILJET_API_SECRET
2. **`git pull` auf Server** — Block 2-6 deployen
3. **Stripe Webhook URL** im Stripe Dashboard registrieren
4. **Cronjobs** für Nurture + Credit-Warning + Re-Engage einrichten
5. **Willkommens-E-Mail** automatisch in register() einbauen
6. **APP_DEBUG=false** vor Launch
7. **Frontend (SPA)** — API steht komplett, JavaScript-App fehlt noch
