# 📊 IMPLEMENTATION STATUS — glulando Platform

> Letzte Aktualisierung: 27.02.2026, 20:30 Uhr
> Dieses Dokument wird nach jedem Arbeitsblock aktualisiert.

---

## 🖥️ Server-Infrastruktur

| Komponente | Pfad auf Server | Status |
|------------|----------------|--------|
| MCP Bridge (Node.js) | `/home/glulando-bridge/htdocs/bridge.glulando.de/mcp-bridge` | ✅ Läuft (pm2) |
| PHP Platform | `/home/glulando/htdocs/glulando.de` | ✅ Deployed & getestet |
| Database (MySQL) | srv1183920, DB: `glulandodb`, User: `bridgeglulando` | ✅ 36 Tabellen + Seed-Daten |
| Domain | `glulando.de` → PHP-App, `bridge.glulando.de` → MCP | ✅ Aktiv |
| Nginx | Document Root auf `/public`, SSL via CloudPanel | ✅ Konfiguriert |
| PHP Version | 8.5 | ✅ |

### Deployment-Workflow (für Updates)
```bash
cd /home/glulando/htdocs/glulando.de
git pull origin main
# Fertig — kein Neustart nötig, PHP lädt bei jedem Request neu
```

---

## ✅ Verifizierte API-Endpunkte (live getestet auf glulando.de)

| Test | Ergebnis | Zeitpunkt |
|------|----------|-----------|
| `GET /api/health` | ✅ `{"status":"ok","version":"1.0.0","tenant":1}` | 27.02.2026 19:44 |
| `GET /api/v1/platform/info` | ✅ Version, Maintenance=false, Credits=10 | 27.02.2026 19:44 |
| `POST /api/v1/auth/login` | ✅ JWT Token + User + 1000 Credits | 27.02.2026 19:44 |
| `GET /api/v1/users/me` | ✅ User + Tenant + WebApp + Credits + Intent + Features | 27.02.2026 19:45 |

---

## 📦 MVP Block-Status

### Block 1: Auth & Multi-Tenancy ✅ FERTIG + DEPLOYED (27.02.2026)

**18 Dateien, 21 API-Endpunkte.** Details siehe Git-History.

---

### Block 2: Onboarding-Flow ✅ CODE FERTIG (27.02.2026)

**Was gebaut wurde:**

| Datei | Beschreibung | Status |
|-------|-------------|--------|
| `src/services/AiService.php` | Universeller AI-Provider (Gemini + Claude), Chat History, Message Storage | ✅ |
| `src/services/CreditService.php` | Credit Check, Deduct, Add, Balance, Cost Lookup | ✅ |
| `src/controllers/OnboardingController.php` | 3-Fragen-Flow, 7-Tage-Plan, Quick Win Generator | ✅ |
| `src/routes/api.php` | 5 neue Onboarding-Endpunkte hinzugefügt | ✅ |

**Neue API-Endpunkte (Block 2):**

| Methode | Route | Auth | Beschreibung |
|---------|-------|------|-------------|
| GET | `/api/v1/onboarding/status` | JWT | Onboarding-Status + Chat-History + Profil |
| POST | `/api/v1/onboarding/start` | JWT | KI begrüßt User + stellt erste Frage (1 Credit) |
| POST | `/api/v1/onboarding/message` | JWT | User antwortet, KI stellt nächste Frage oder Plan (1 Credit) |
| POST | `/api/v1/onboarding/complete` | JWT | Markiert Onboarding als abgeschlossen |
| POST | `/api/v1/onboarding/quick-win` | JWT | Personalisierter Quick Win (2 Credits) |

**Flow:**
```
1. POST /start          → KI: "Willkommen Michael! Was willst du erreichen?"
2. POST /message        → User antwortet → KI: "Wie viel Zeit pro Tag?"
3. POST /message        → User antwortet → KI: "Welche Erfahrung?"
4. POST /message        → User antwortet → KI: "Hier ist dein 7-Tage-Plan!" (intent_profile wird befüllt)
5. POST /quick-win      → KI liefert sofort konkreten Mehrwert (z.B. 5 Content-Ideen)
6. POST /complete       → Onboarding abgeschlossen, Coach freigeschaltet
```

**Features:**
- Persönliche Begrüßung mit User-Name
- 3 intelligente Fragen (Ziel, Zeit, Erfahrung)
- Automatische Intent-Erkennung (explorer/business_builder)
- Experience-Level-Erkennung (beginner/intermediate/advanced)
- 7-Tage-Startplan mit täglichen konkreten Aufgaben
- Quick Win: Personalisierter erster Mehrwert in 15 Minuten
- Credit-Tracking pro Nachricht
- Chat-History wird persistent gespeichert
- Fortsetzbares Onboarding (Resume bei Unterbrechung)
- Idempotente Endpunkte (doppelter Start/Complete gibt sinnvolle Fehler)

**Wiederverwendbare Services (auch für Block 3+):**
- `AiService` → Gemini 2.0 Flash + Claude Sonnet 4 API-Integration
- `CreditService` → Credit-Check, Abzug, Gutschrift, Cost-Lookup

**⚠️ Noch zu tun:**
- `GEMINI_API_KEY` in .env auf Server eintragen (ohne Key → 500er Fehler)
- Nach `git pull` auf Server: Endpunkte testen
- Optional: Onboarding für Gratis-User credit-frei machen (aktuell kostet es Credits)

---

### Block 3: KI-Coach Chat ⏳ NÄCHSTER SCHRITT

**Geplant:**
- `ChatController.php` — Streaming-Chat mit Gemini/Claude
- Nutzt bestehenden `AiService` + `CreditService`
- Chat-History pro User + Agent
- Credit-Abzug pro Nachricht
- Coach Memory (`coach_memory` Tabelle)
- Custom Skills Integration (system_prompt + skills)
- Agent-Switching (coach/support/sales)

---

### Block 4: Community Feed ⏳

**Geplant:**
- `PostController.php` — CRUD für Posts
- `CommentController.php` — Verschachtelte Kommentare
- `LikeController.php` — Likes auf Posts + Kommentare
- Media-Upload (Bilder)
- Feed-Algorithmus (chronologisch + gepinnt)

---

### Block 5: Credits + Stripe ⏳

**Geplant:**
- Stripe Checkout Integration
- Credit-Pakete (50/100/500 Credits)
- Webhook für Stripe-Events
- `CreditService` ist bereits fertig (Block 2)

---

### Block 6: Mailjet + Nurture ⏳

**Geplant:**
- `MailService.php` — Mailjet API Integration
- Willkommens-E-Mail bei Registrierung
- 7-Tage Nurture-Sequenz
- Credit-Warnung bei < 10 Credits

---

## 🗄️ Datenbank-Status

**36 Tabellen, Seed-Daten eingespielt.**

**Wichtige Schema-Besonderheiten (für zukünftige Entwicklung):**
- `platform_settings`: Spalten heißen `key` und `value` (nicht setting_key/setting_value)
- `feature_flags`: Hat `webapp_id` + `feature` + `enabled` + `config` (JSON)
- `ai_agents`: Hat `persona` statt `description`, `active` statt `is_active`, kein `provider`-Feld
- `credit_costs`: PK ist `feature_key`, hat `credits_required` + `category` + `api_providers`
- `credit_transactions`: `type` ist enum mit `monthly_grant/launch_bonus/purchase/usage/refund/admin_adjustment`
- `user_intent_profiles`: `intent` (enum: buyer/business_builder/explorer), `niche`, `experience_level` (enum: beginner/intermediate/advanced), `onboarding_completed`, `onboarding_step`, `onboarding_answers` (JSON), `first_quick_win_at`, `first_quick_win_type`
- `chat_messages`: `webapp_id` + `user_id` + `agent_key` + `role` (enum: user/assistant/system) + `content` + `tokens_used` + `model`

---

## 📁 Repo-Struktur (aktuell)

```
glulando/ (GitHub: michaelg-pixel/glulando-community)
├── .env.example
├── .github/workflows/deploy.yml
├── composer.json
├── package.json
├── README.md
├── IMPLEMENTATION_STATUS.md
│
├── database/
│   └── seed.php
│
├── public/
│   ├── .htaccess
│   ├── index.php
│   └── views/
│       └── app.php
│
├── src/
│   ├── config/
│   │   ├── app.php
│   │   ├── auth.php
│   │   └── database.php
│   │
│   ├── core/
│   │   ├── Auth.php
│   │   ├── Database.php
│   │   ├── Response.php
│   │   └── Router.php
│   │
│   ├── controllers/
│   │   ├── AdminController.php
│   │   ├── AuthController.php
│   │   ├── FeatureController.php
│   │   ├── OnboardingController.php  ← NEU (Block 2)
│   │   ├── UserController.php
│   │   └── WebAppController.php
│   │
│   ├── middleware/
│   │   ├── AuthMiddleware.php
│   │   ├── CorsMiddleware.php
│   │   ├── RoleMiddleware.php
│   │   └── TenantMiddleware.php
│   │
│   ├── services/                      ← NEU (Block 2)
│   │   ├── AiService.php
│   │   └── CreditService.php
│   │
│   └── routes/
│       └── api.php
│
├── docs/
├── glulando-docs/
└── storage/logs/
```

---

## ⚠️ Bekannte offene Punkte

1. ~~PHP-App noch nicht auf Server deployed~~ → ✅ ERLEDIGT
2. ~~Composer Autoloader~~ → ✅ ERLEDIGT
3. ~~Seed noch nicht ausgeführt~~ → ✅ ERLEDIGT
4. **Kein Frontend** — SPA-Shell existiert, aber kein JavaScript-App-Code
5. **Kein Rate Limiting** — In auth.php konfiguriert, aber Middleware fehlt
6. **CORS Custom Domains** — Aktuell nur *.glulando.de, Custom Domains nur via Nginx
7. ~~Storage-Verzeichnis~~ → ✅ ERLEDIGT
8. **APP_DEBUG=true** — Vor Launch auf `false` setzen!
9. **GEMINI_API_KEY fehlt in .env auf Server** — Muss vor Onboarding-Test gesetzt werden
10. **Block 2 noch nicht deployed** — `git pull` auf Server nötig
