# 📊 IMPLEMENTATION STATUS — glulando Platform

> Letzte Aktualisierung: 27.02.2026, 20:50 Uhr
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

18 Dateien, 21 API-Endpunkte. Details siehe Git-History.

---

### Block 2: Onboarding-Flow ✅ CODE FERTIG (27.02.2026)

3 Dateien, 5 API-Endpunkte. 3-Fragen-Flow + 7-Tage-Plan + Quick Win.

**Endpunkte:**

| Methode | Route | Beschreibung |
|---------|-------|-------------|
| GET | `/api/v1/onboarding/status` | Status + History + Profil |
| POST | `/api/v1/onboarding/start` | KI begrüßt + Frage 1 (1 Credit) |
| POST | `/api/v1/onboarding/message` | Antwort → nächste Frage / Plan (1 Credit) |
| POST | `/api/v1/onboarding/complete` | Abschluss markieren |
| POST | `/api/v1/onboarding/quick-win` | Personalisierter Quick Win (2 Credits) |

---

### Block 3: KI-Coach Chat ✅ CODE FERTIG (27.02.2026)

**Was gebaut wurde:**

| Datei | Beschreibung | Status |
|-------|-------------|--------|
| `src/services/CoachMemoryService.php` | Persistentes KI-Gedächtnis: Load, Save, Extract, Import, Cleanup | ✅ |
| `src/controllers/ChatController.php` | Chat mit Agent-Switching, Memory, Pro-Model, Credits | ✅ |
| `src/routes/api.php` | 7 neue Chat-Endpunkte hinzugefügt | ✅ |

**Neue API-Endpunkte (Block 3):**

| Methode | Route | Auth | Beschreibung |
|---------|-------|------|-------------|
| POST | `/api/v1/chat/message` | JWT | Nachricht an Agent senden (1 oder 3 Credits) |
| GET | `/api/v1/chat/history?agent=coach` | JWT | Chat-Verlauf laden (bis 100 Msgs) |
| GET | `/api/v1/chat/agents` | JWT | Verfügbare Agents + letzte Nachricht |
| DELETE | `/api/v1/chat/history?agent=coach` | JWT | Chat-Verlauf löschen |
| GET | `/api/v1/chat/memory` | JWT | Coach-Gedächtnis anzeigen |
| DELETE | `/api/v1/chat/memory` | JWT | Gesamtes Gedächtnis löschen |
| DELETE | `/api/v1/chat/memory/{key}` | JWT | Einzelne Memory löschen |

**POST /chat/message Body:**
```json
{
  "message": "Wie baue ich einen Funnel?",
  "agent": "coach",
  "use_pro": false
}
```

**Features:**
- **Agent-Switching:** coach (Business-Coach), support (technischer Support), sales (Conversion-Experte)
- **Coach Memory:** KI merkt sich Fakten über den User persistent ([MEMORY:key:value] Tags)
- **Onboarding-Import:** Beim ersten Coach-Chat werden Nische, Level, Ziele automatisch aus dem Onboarding importiert
- **Pro-Model:** `use_pro: true` → Claude Sonnet 4 statt Gemini 2.0 Flash (3 statt 1 Credit)
- **Credit-Tracking:** Automatischer Abzug pro Nachricht mit Transaction-Log
- **Memory-Prompt-Injection:** Gespeicherte Fakten werden in jeden System Prompt injiziert
- **Memory-Limit:** Max 50 Memories pro User, älteste/niedrigste Confidence wird rotiert
- **Memory-Management:** User kann Memories ansehen und einzeln oder komplett löschen
- **Agent-Übersicht:** Zeigt letzte Nachricht und Credit-Kosten pro Agent

**Coach Memory System im Detail:**
```
1. User chattet mit Coach
2. System Prompt enthält alle bisherigen Memories
3. KI antwortet + markiert neue Fakten: [MEMORY:Budget:500€/Monat]
4. Tags werden aus sichtbarer Antwort entfernt
5. Fakten werden in coach_memory Tabelle gespeichert
6. Beim nächsten Chat: Memories sind wieder im System Prompt
→ Coach "erinnert sich" automatisch
```

**Wiederverwendbare Services (Gesamtübersicht Block 2+3):**
- `AiService` → Gemini 2.0 Flash + Claude Sonnet 4 API, Chat History, Message Storage
- `CreditService` → Balance, Check, Deduct, Add, Cost Lookup
- `CoachMemoryService` → Load, Save, Extract, Import, Cleanup, Prompt Block

---

### Block 4: Community Feed ⏳ NÄCHSTER SCHRITT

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

**Wichtige Schema-Besonderheiten:**
- `coach_memory`: `user_id` + `webapp_id` + `memory_key` + `memory_value` + `source` (enum: user_stated/ai_detected/onboarding) + `confidence` (decimal)
- `chat_messages`: `webapp_id` + `user_id` + `agent_key` + `role` (enum: user/assistant/system) + `content` + `tokens_used` + `model`
- `credit_costs`: `chat_message` = 1 Credit (Gemini), `chat_message_pro` = 3 Credits (Claude)
- `ai_agents`: 4 Agents seeded (coach, onboarding, support, sales)

---

## 📁 Repo-Struktur (aktuell)

```
glulando/ (GitHub: michaelg-pixel/glulando-community)
├── .env.example
├── composer.json
├── IMPLEMENTATION_STATUS.md
│
├── database/
│   └── seed.php
│
├── public/
│   ├── .htaccess
│   ├── index.php
│   └── views/app.php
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
│   │   ├── ChatController.php          ← NEU (Block 3)
│   │   ├── FeatureController.php
│   │   ├── OnboardingController.php    ← Block 2
│   │   ├── UserController.php
│   │   └── WebAppController.php
│   │
│   ├── middleware/
│   │   ├── AuthMiddleware.php
│   │   ├── CorsMiddleware.php
│   │   ├── RoleMiddleware.php
│   │   └── TenantMiddleware.php
│   │
│   ├── services/
│   │   ├── AiService.php               ← Block 2
│   │   ├── CoachMemoryService.php      ← NEU (Block 3)
│   │   └── CreditService.php           ← Block 2
│   │
│   └── routes/
│       └── api.php
│
├── docs/
└── storage/logs/
```

---

## 📊 Gesamtübersicht API-Endpunkte

| Block | Endpunkte | Status |
|-------|-----------|--------|
| Block 1: Auth & Multi-Tenancy | 21 | ✅ Deployed |
| Block 2: Onboarding | 5 | ✅ Code fertig |
| Block 3: KI-Coach Chat | 7 | ✅ Code fertig |
| Block 4: Community Feed | — | ⏳ Nächster Schritt |
| Block 5: Credits + Stripe | — | ⏳ |
| Block 6: Mailjet + Nurture | — | ⏳ |
| **GESAMT** | **33** | |

---

## ⚠️ Bekannte offene Punkte

1. **GEMINI_API_KEY fehlt in .env auf Server** — Muss vor Chat-Test gesetzt werden
2. **Block 2+3 noch nicht deployed** — `git pull` auf Server nötig
3. **Kein Frontend** — SPA-Shell existiert, aber kein JavaScript-App-Code
4. **Kein Rate Limiting** — Middleware fehlt noch
5. **APP_DEBUG=true** — Vor Launch auf `false` setzen
