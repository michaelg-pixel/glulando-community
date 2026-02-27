# 📊 IMPLEMENTATION STATUS — glulando Platform

> Letzte Aktualisierung: 27.02.2026
> Dieses Dokument wird nach jedem Arbeitsblock aktualisiert.

---

## 🖥️ Server-Infrastruktur

| Komponente | Pfad auf Server | Status |
|------------|----------------|--------|
| MCP Bridge (Node.js) | `/home/glulando-bridge/htdocs/bridge.glulando.de/mcp-bridge` | ✅ Läuft (pm2) |
| PHP Platform | **Noch nicht deployed** — nur in GitHub | ⏳ Muss geklont werden |
| Database (MySQL) | Auf srv1183920, via MCP Bridge erreichbar | ✅ 36 Tabellen angelegt, leer |
| Domain | `glulando.de` (Hauptseite), `bridge.glulando.de` (MCP) | ✅ Aktiv |

### Deployment-Anleitung (einmalig)
```bash
# 1. Verzeichnis für die PHP-App anlegen (CloudPanel Site)
# Die PHP-App braucht eine eigene Site in CloudPanel, z.B.:
#   Domain: glulando.de oder app.glulando.de
#   Pfad: /home/glulando/htdocs/glulando.de
#   PHP Version: 8.2+

# 2. Repo klonen in das Site-Verzeichnis
cd /home/glulando/htdocs/glulando.de
git clone https://github.com/OWNER/REPO.git .
# ODER falls Repo privat:
git clone https://GITHUB_TOKEN@github.com/OWNER/REPO.git .

# 3. .env erstellen (Kopie von .env.example, dann echte Keys eintragen)
cp .env.example .env
nano .env

# 4. Composer Autoloader generieren
composer dump-autoload

# 5. Storage-Verzeichnis erstellen
mkdir -p storage/logs
chmod 755 storage/logs

# 6. Seed ausführen
php database/seed.php

# 7. Nginx Document Root auf /public setzen
# In CloudPanel: Site Settings → Document Root → /public
```

---

## 📦 MVP Block-Status

### Block 1: Auth & Multi-Tenancy ✅ FERTIG (27.02.2026)

**Was gebaut wurde:**

| Datei | Beschreibung | Status |
|-------|-------------|--------|
| `composer.json` | PSR-4 Autoloading für alle Namespaces | ✅ |
| `public/index.php` | Entry Point: .env, CORS, Tenant, Maintenance, Router, SPA | ✅ |
| `public/views/app.php` | SPA-Shell mit Loading-State und Config-Injection | ✅ |
| `src/core/Database.php` | PDO Singleton, query/execute/insert/transaction | ✅ |
| `src/core/Router.php` | HTTP Router mit Gruppen, Middleware, Regex-Params | ✅ |
| `src/core/Auth.php` | JWT (HS256), Argon2ID, Tenant Resolution, Refresh Tokens | ✅ |
| `src/core/Response.php` | JSON Response Helper: success/error/paginated | ✅ |
| `src/middleware/AuthMiddleware.php` | JWT Bearer Token Validation | ✅ |
| `src/middleware/CorsMiddleware.php` | CORS für *.glulando.de + Custom Domains | ✅ |
| `src/middleware/RoleMiddleware.php` | Role-Check: admin(), superadmin(), member() | ✅ |
| `src/middleware/TenantMiddleware.php` | Auto-Tenant via Subdomain/Custom Domain/Hauptdomain | ✅ |
| `src/controllers/AuthController.php` | register, login, logout, refresh, me(), updateMe() | ✅ |
| `src/controllers/UserController.php` | index, show, update, delete (DSGVO), credits | ✅ |
| `src/controllers/WebAppController.php` | current, update, stats (Dashboard) | ✅ |
| `src/controllers/FeatureController.php` | Feature Flags API | ✅ |
| `src/controllers/AdminController.php` | Tenant CRUD, Platform Stats, Audit Log | ✅ |
| `src/routes/api.php` | Alle Routen mit Auth + Role Middleware | ✅ |
| `database/seed.php` | SuperAdmin, Tenant, WebApp, 4 Agents, Settings, Credits, Flags | ✅ |
| `.env.example` | Vollständige Vorlage aller Umgebungsvariablen | ✅ |

**API-Endpunkte (Block 1):**

| Methode | Route | Auth | Beschreibung |
|---------|-------|------|-------------|
| POST | `/api/v1/auth/register` | — | Registrierung + 10 Gratis-Credits |
| POST | `/api/v1/auth/login` | — | Login → JWT Access + Refresh Token |
| POST | `/api/v1/auth/logout` | — | Logout, Refresh Token revoken |
| POST | `/api/v1/auth/refresh` | Cookie | Token Rotation |
| GET | `/api/v1/users/me` | JWT | Profil + Tenant + Credits + Intent + Features |
| PATCH | `/api/v1/users/me` | JWT | Name, Avatar, Dark Mode, Passwort ändern |
| GET | `/api/v1/users` | JWT | User-Liste (paginiert, Suche, Rolle-Filter) |
| GET | `/api/v1/users/{id}` | JWT | User-Detail mit Credits + Intent |
| PATCH | `/api/v1/users/{id}` | JWT+Admin | Rolle/Access-Level ändern + Audit |
| DELETE | `/api/v1/users/{id}` | JWT+SuperAdmin | DSGVO-konformes Löschen |
| GET | `/api/v1/users/{id}/credits` | JWT | Credit-History (paginiert) |
| GET | `/api/v1/webapp` | JWT | WebApp-Config + Agents + Domains + Features |
| PATCH | `/api/v1/webapp` | JWT+Admin | WebApp-Settings aktualisieren |
| GET | `/api/v1/webapp/stats` | JWT+Admin | Dashboard-Statistiken |
| GET | `/api/v1/features` | JWT | Feature Flags für Frontend |
| GET | `/api/v1/admin/tenants` | JWT+SuperAdmin | Alle Tenants + Stats |
| GET | `/api/v1/admin/tenants/{id}` | JWT+SuperAdmin | Tenant-Detail + Users + WebApps |
| PATCH | `/api/v1/admin/tenants/{id}` | JWT+SuperAdmin | Tenant bearbeiten + Audit |
| GET | `/api/v1/admin/stats` | JWT+Admin | Platform-weite Statistiken |
| GET | `/api/health` | — | Health Check |
| GET | `/api/v1/platform/info` | — | Version, Maintenance, Signup Credits |

**Seed-Daten (nach `php database/seed.php`):**
- 1 Tenant: "glulando Platform" (enterprise, lifetime)
- 1 WebApp: "glulando Community" (subdomain: app)
- 1 SuperAdmin: admin@glulando.de (1000 Credits)
- 4 KI-Agents: coach, onboarding, support, sales (alle Gemini 2.0 Flash)
- 7 Platform-Settings (signup_credits=10, default_model, etc.)
- 12 Credit-Kosten (chat, image, voice, business-tools)
- 10 Feature Flags (community_feed=ON, ki_coach=ON, rest=OFF)

---

### Block 2: Onboarding-Flow ⏳ NÄCHSTER SCHRITT

**Geplant:**
- `OnboardingController.php` — 3-Fragen-Flow per Chat
- KI-Agent "onboarding" stellt max 3 Fragen
- Personalisierter 7-Tage-Startplan
- Quick Win in ersten 15 Minuten
- `user_intent_profiles` wird befüllt (niche, level, goals)
- Push-Erinnerung nach 24h

---

### Block 3: KI-Coach Chat ⏳

**Geplant:**
- `ChatController.php` — Streaming-Chat mit Gemini/Claude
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
- `CreditController.php` — Balance, Purchase, Usage
- Stripe Checkout Integration
- Credit-Pakete (50/100/500 Credits)
- Automatische Credit-Abrechnung bei jeder KI-Aktion
- Webhook für Stripe-Events

---

### Block 6: Mailjet + Nurture ⏳

**Geplant:**
- `MailService.php` — Mailjet API Integration
- Willkommens-E-Mail bei Registrierung
- 7-Tage Nurture-Sequenz
- Credit-Warnung bei < 10 Credits
- Re-Engagement nach 7 Tagen Inaktivität

---

## 🗄️ Datenbank-Status

**36 Tabellen existieren (alle leer, warten auf Seed):**

```
affiliate_assets, affiliate_clicks, affiliate_conversions, affiliates,
ai_agents, ai_provider_configs, audit_log, chat_messages, coach_memory,
comments, contracts, course_progress, courses, credit_costs,
credit_packages, credit_transactions, custom_domains, feature_flags,
likes, notifications, platform_settings, posts, push_subscriptions,
refresh_tokens, sessions, support_messages, support_tickets, tenants,
user_credits, user_intent_profiles, users, vsls, webapp_api_configs,
webapp_credits, webapps, webinars
```

**Wichtige Schema-Besonderheiten (für zukünftige Entwicklung):**
- `platform_settings`: Spalten heißen `key` und `value` (nicht setting_key/setting_value)
- `feature_flags`: Hat `webapp_id` + `feature` + `enabled` + `config` (JSON)
- `ai_agents`: Hat `persona` statt `description`, `active` statt `is_active`, kein `provider`-Feld
- `credit_costs`: PK ist `feature_key`, hat `credits_required` + `category` + `api_providers`
- `credit_transactions`: `type` ist enum mit `monthly_grant/launch_bonus/purchase/usage/refund/admin_adjustment`
- `audit_log`: `admin_user_id` + `entity_type` + `entity_id` + `old_value`/`new_value` (JSON)
- `user_intent_profiles`: `intent` (enum), `niche`, `experience_level`, `onboarding_completed`, `onboarding_step`
- `user_credits`: Composite PK `(user_id, webapp_id)`, kein `signup_bonus_granted`

---

## 📁 Repo-Struktur (aktuell)

```
glulando/
├── .env.example
├── .github/workflows/deploy.yml
├── composer.json
├── package.json
├── README.md
│
├── database/
│   └── seed.php
│
├── public/
│   ├── .htaccess
│   ├── index.php              ← Entry Point
│   └── views/
│       └── app.php            ← SPA Shell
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
│   │   ├── UserController.php
│   │   └── WebAppController.php
│   │
│   ├── middleware/
│   │   ├── AuthMiddleware.php
│   │   ├── CorsMiddleware.php
│   │   ├── RoleMiddleware.php
│   │   └── TenantMiddleware.php
│   │
│   └── routes/
│       └── api.php
│
├── docs/                      ← Feature-Dokumentation
├── glulando-docs/             ← Vollständige Projektdokumentation
└── (bridge/ — MCP Bridge, separat deployed)
```

---

## ⚠️ Bekannte offene Punkte

1. **PHP-App noch nicht auf Server deployed** — Nur im GitHub-Repo
2. **Composer Autoloader** — `composer dump-autoload` muss nach Deployment laufen
3. **Seed noch nicht ausgeführt** — DB hat 36 Tabellen aber keine Daten
4. **Kein Frontend** — SPA-Shell existiert, aber kein JavaScript-App-Code
5. **Kein Rate Limiting** — In auth.php konfiguriert, aber nicht implementiert
6. **CORS Custom Domains** — Aktuell nur *.glulando.de, Custom Domains nur via Nginx
7. **Storage-Verzeichnis** — `/storage/logs` muss auf Server erstellt werden
