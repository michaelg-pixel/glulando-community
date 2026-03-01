# 🔍 ADMIN SYSTEM — Status & Roadmap

> Stand: 01.03.2026 | Update #2: Backend-Fixes deployed, Frontend-Fix in Progress

---

## Architektur-Überblick

```
┌─────────────────────────────────────────────────────────────────┐
│                      GLULANDO PLATTFORM                         │
├─────────────────────────────────────────────────────────────────┤
│                                                                  │
│  SuperAdmin (Michael)            Kunden-Admins (Lars, Sabine…)  │
│  ┌──────────────────┐            ┌──────────────────┐           │
│  │ /superadmin/*     │            │ /admin/*          │           │
│  │ Plattform-        │            │ Eigene WebApp     │           │
│  │ verwaltung        │            │ KI-Agent config   │           │
│  │ Revenue, Kunden   │            │ Kurse, Webinare   │           │
│  └────────┬─────────┘            │ Mitglieder        │           │
│           │ hat auch /admin/*     └────────┬─────────┘           │
│           │ für app.glulando.de            │                     │
│           ▼                                ▼                     │
│  ┌───────────────────────────────────────────────────┐          │
│  │               Members (End-User)                   │          │
│  │  Community Feed │ KI-Chat │ Kurse │ Webinare       │          │
│  │  (sehen NUR Member-Seiten, keine Admin-Settings)   │          │
│  └───────────────────────────────────────────────────┘          │
└─────────────────────────────────────────────────────────────────┘
```

### Datenfluss: Admin konfiguriert → Member nutzt KI

```
Admin: /admin/settings → KI-Agent Tab
  │  speichert: agent_name, agent_persona, base_prompt,
  │             provider_coaching, model_coaching
  │
  ▼
DB: webapp_ai_settings (pro WebApp)
  │
  ▼
ChatController v2: buildSystemPrompt()
  │  liest: webapp_ai_settings → Fallback ai_agents
  │  routet: provider_coaching → AiService.resolveModel()
  │
  ▼
AiService v2: resolveApiKey()
  │  Priorität: webapp_api_configs → .env → Exception
  │
  ▼
Member: /chat → sieht "Coach Max" mit konfigurierter Persona
```

---

## ✅ ERLEDIGT — Alle Frontend-Seiten

### SuperAdmin (/superadmin/*) — 12 Seiten

| Route | Seite | Backend | Frontend |
|-------|-------|---------|----------|
| `/superadmin` | Dashboard v2 (Admins vs Members getrennt, 3 Tabs) | ✅ | ✅ |
| `/superadmin/tenants` | Kunden-Verwaltung + Anlegen-Modal + Impersonate | ✅ | ✅ |
| `/superadmin/webapps` | WebApp-Übersicht + Feature-Toggles | ✅ | ✅ |
| `/superadmin/contracts` | Verträge & Compliance | ✅ | ✅ |
| `/superadmin/credits` | Credit-Verwaltung + Manual Adjustment | ✅ | ✅ |
| `/superadmin/revenue` | Revenue Dashboard (MRR/ARR/Digistore) | ✅ | ✅ |
| `/superadmin/settings` | System-Einstellungen + Maintenance-Mode | ✅ | ✅ |
| `/superadmin/audit` | Audit-Log mit Pagination | ✅ | ✅ |
| `/superadmin/affiliates` | Affiliate-Verwaltung + Top-10 | ✅ | ✅ |
| `/superadmin/domains` | Custom Domains aller Kunden + SSL | ✅ | ✅ |
| `/superadmin/compliance` | DSGVO (Löschanfragen, Consents, Export) | ✅ | ✅ |
| `/superadmin/launch` | Launch-Readiness Checklist | ✅ | ✅ |

### Admin (/admin/*) — 11 Seiten

| Route | Seite | Backend | Frontend |
|-------|-------|---------|----------|
| `/admin` | Dashboard (Members, Content, Engagement, Credits) | ✅ | ✅ |
| `/admin/members` | Mitglieder-Verwaltung (CRUD, Filter, Export) | ✅ | ✅ |
| `/admin/courses` | Kurse verwalten (Publish/Unpublish/Delete) | ✅ | ✅ |
| `/admin/webinars` | Webinare verwalten (CRUD, Status) | ✅ | ✅ |
| `/admin/vsls` | VSL-Verwaltung (CRUD, CTA-Delay) | ✅ | ✅ |
| `/admin/analytics` | Analytics (30 Tage, Sparklines, Credit-Verbrauch) | ✅ | ✅ |
| `/admin/support` | Support-Tickets (Status-Änderung, Priorität) | ✅ | ✅ |
| `/admin/domains` | Custom Domains (DNS-Verify, SSL-Status) | ✅ | ✅ |
| `/admin/legal` | Rechtliches (Legal Pages, Consent-Übersicht) | ✅ | ✅ |
| `/admin/settings` | **5-Tab Settings** → siehe Detail unten | ✅ | ✅ |
| `/admin/booking` | Smart Booking (Termin-Typen, Upcoming) | ⚠️ | ✅ |

#### Admin Settings Detail (/admin/settings)

| Tab | Felder | API-Endpoint | Status |
|-----|--------|-------------|--------|
| 🤖 KI-Agent | Name, Persona, Provider, Modell, Temperatur, Kontext, Skills | `GET/PATCH /admin/settings/ai` | ✅ |
| 🔑 API-Keys | Gemini, Claude, OpenAI, ElevenLabs, Bunny, Stripe (maskiert) | `GET/PATCH /admin/settings/api-keys` | ✅ |
| 🎨 Branding | Name, Beschreibung, Nische, Farbe, Logo + Live-Preview | `PATCH /admin/settings/general` | ✅ |
| 🔔 Notifications | New Member, Ticket, Low Credits, Weekly Report | `PATCH /admin/settings/general` | ✅ |
| 💰 Credit-Preise | Preis/Credit, Signup-Credits, Kostenübersicht | `PATCH /admin/settings/general` | ✅ |

### Member (/dashboard, /community, /chat, etc.) — 6 Seiten

| Route | Seite | Backend | Frontend |
|-------|-------|---------|----------|
| `/dashboard` | Member-Dashboard | ✅ | ✅ |
| `/community` | Community Feed (Posts, Likes, Kommentare) | ✅ | ✅ |
| `/chat` | KI-Coach Chat (Agent-Switching, Memory, Pro-Mode) | ✅ | ✅ |
| `/courses` | Kurse anschauen + Fortschritt | ✅ | ✅ |
| `/webinars` | Webinare besuchen + Registrierung | ✅ | ✅ |
| `/profile` | Profil bearbeiten | ✅ | ✅ |

---

## ✅ KRITISCHE BACKEND-FIXES — Deployed 01.03.2026

### Fix 1: AiService v2 — Per-WebApp API-Keys ✅

**Commit:** `2245a05` — `fix: AiService v2 — Per-WebApp API-Keys, OpenAI Provider, Admin-Settings Support`

**Was gefixt wurde:**
- `resolveApiKey()`: webapp_api_configs → .env → Exception (3-stufig)
- `resolveModel()`: webapp_ai_settings → ai_agents → Default
- `getWebappAiSettings()`: Cached DB-Lookup
- `getAvailableModels()`: Prüft welche Keys konfiguriert sind
- OpenAI Provider (gpt-4o, gpt-4o-mini) hinzugefügt
- Claude Haiku hinzugefügt
- Gemini 1.5 Pro hinzugefügt
- Provider-Name Normalisierung ("gemini" → "gemini-2.0-flash")
- API-Key Cache pro Request

### Fix 2: ChatController v2 — Admin-Settings für Prompt + Provider ✅

**Commit:** `b31a50c` — `fix: ChatController v2 — Admin-Settings für Prompt, Modell, Provider, Daily Limit`

**Was gefixt wurde:**
- `buildSystemPrompt()`: Merged webapp_ai_settings (Admin) mit ai_agents (Default)
  - Agent-Name: adminSettings.agent_name → agent.name
  - Persona: adminSettings.agent_persona → agent.persona
  - Base-Prompt: adminSettings.base_prompt → agent.system_prompt
- Modell-Auswahl: `ai.resolveModel(webappId, 'coaching')` statt hardcoded
- Support-Agent: eigener Provider aus `provider_support`
- Daily Message Limit aus `webapp_ai_settings.daily_message_limit`
- Agent-Enabled Check (403 wenn deaktiviert)
- Fallback: wenn Admin-Key fehlschlägt → Gemini (.env)
- `availableModels()`: Neuer Endpoint GET /chat/models
- Agent-Liste zeigt Admin-Name statt Default

### Fix 3: Route /chat/models + Version 1.6.0 ✅

**Commit:** `1ef9f91` — `feat: Route /chat/models + API Version 1.6.0`

---

## 🔴 OFFENER FIX — Frontend Endpoint-Mapping

### Problem: admin-pages.js ruft falsche Endpoints auf

Das Frontend (PageAdminSettings) wurde mit Platzhalter-Endpoints gebaut.
Diese müssen auf die echten Backend-Routes gemapped werden:

```
FALSCH (Frontend aktuell)         RICHTIG (Backend-Routes)
──────────────────────────────    ──────────────────────────
API.get('/admin/ai-config')    →  API.get('/admin/settings/ai')
API.patch('/admin/ai-config')  →  API.patch('/admin/settings/ai')
API.get('/admin/api-keys')     →  API.patch('/admin/settings/api-keys')
API.patch('/admin/api-keys')   →  API.patch('/admin/settings/api-keys')
API.get('/admin/settings')     →  API.get('/admin/settings/general')
API.patch('/admin/settings')   →  API.patch('/admin/settings/general')
```

### Problem: Feld-Namen im Payload stimmen nicht

```
FRONTEND sendet              BACKEND erwartet (webapp_ai_settings)
──────────────────           ──────────────────────────
persona                   →  agent_persona
provider                  →  provider_coaching
model                     →  model_coaching
context                   →  base_prompt
greeting                  →  (existiert nicht — in base_prompt einbauen)
skills                    →  (existiert nicht — eigene Tabelle nötig)
```

**Status:** Fix wird jetzt implementiert.

---

## 🟡 MITTELFRISTIG — Features aus .md Dokumentation

### Phase 2: Custom Skill Builder (CUSTOM_SKILL_BUILDER.md)

Geführtes KI-Interview damit Coaches ihre KI konfigurieren — ohne technisches Wissen.

| Sub-Feature | Beschreibung | Status |
|-------------|-------------|--------|
| Onboarding-Interview | KI fragt Coach 5 Blöcke (Bereich, Zielgruppe, Stil, Grenzen, Angebote) | ❌ |
| Auto Skill-Erstellung | 10-15 Skills automatisch aus Interview generiert | ❌ |
| Skill-Editor | Natürliche Sprache statt JSON, inline editierbar | ❌ |
| Proaktive Vorschläge | System erkennt Lücken aus Chat-Analyse | ❌ |
| Sicherheits-Check | Prompt-Injection erkennen, Limits (30 Skills, 4000 Token) | ❌ |

### Phase 3: Erweiterte KI-Features

| Feature | .md Quelle | Aufwand | Status |
|---------|-----------|---------|--------|
| Behavioral Engine | MASTER_UPDATE.md | Groß | ❌ |
| Style-Aware RAG | SKILL.md | Mittel | ❌ |
| Coach Memory v2 | MASTER_UPDATE.md | — | ✅ Basis vorhanden |
| Auto-Pilot Mode | AUTO_PILOT_MODE.md | Groß | ❌ |
| ContentFlow | CONTENTFLOW.md | Groß | ❌ |
| Smart CRM | SMARTCRM.md | Mittel | ❌ |
| Success Pattern Recognition | SUCCESS_PATTERN_RECOGNITION.md | Mittel | ❌ |
| Buddy System | BUDDY_SYSTEM.md | Klein | ❌ |
| Voice Clone | UMSETZUNG_GLULANDO_V3-1.md | Mittel | ❌ |
| Business Navigator | UMSETZUNG_GLULANDO_V3-1.md | Groß | ❌ |
| Free-to-Paid Conversion | FREE_TO_PAID.md | Klein | ❌ |

### Phase 4: Integrationen

| Integration | Status |
|------------|--------|
| Stripe Payments | Backend ✅, Webhook registrieren ⚠️ |
| Digistore24 IPN | Backend ✅, Config ⚠️ |
| OpenAI Provider | ✅ AiService v2 |
| Mistral/Groq Provider | ❌ (nur Mapping nötig) |
| Remotion Video | ❌ |

---

## 📋 Umsetzungs-Reihenfolge

### ✅ Erledigt (01.03.2026)

1. ~~Fix AiService: Per-WebApp API-Keys~~ → ✅ Commit 2245a05
2. ~~Fix ChatController: Admin-Settings für Prompt~~ → ✅ Commit b31a50c
3. ~~Fix ChatController: Admin-Provider/Modell~~ → ✅ Commit b31a50c
4. ~~OpenAI Provider hinzufügen~~ → ✅ Commit 2245a05
5. ~~Route /chat/models~~ → ✅ Commit 1ef9f91
6. ~~ADMIN_SYSTEM_STATUS.md Dokumentation~~ → ✅ Commit 7f46d60

### Jetzt (Frontend-Fix)

7. **admin-pages.js: Endpoint-Mapping fixen** → In Arbeit
8. **admin-pages.js: Feld-Mapping fixen** → In Arbeit
9. **Cache-Bust v2.3.0** → nach Frontend-Fix
10. **git pull auf Production** → nach Cache-Bust

### Kurzfristig (Woche 1-2)

11. Booking-Backend fertigstellen
12. Stripe Webhook registrieren + testen
13. Email-Autoresponder (Welcome-Mail)
14. Credit-Checkout Flow

### Mittelfristig (Woche 3-6)

15. Custom Skill Builder MVP
16. Enhanced RAG
17. ContentFlow v1

---

## Datenbank-Tabellen

```sql
-- KI-Settings pro WebApp (Admin konfiguriert)
webapp_ai_settings (
  id, webapp_id UNIQUE,
  agent_enabled TINYINT DEFAULT 1,
  agent_name VARCHAR(100) DEFAULT 'KI-Coach',
  agent_persona TEXT,
  base_prompt TEXT,
  daily_message_limit INT DEFAULT 20,
  provider_coaching VARCHAR(50) DEFAULT 'gemini',
  provider_content VARCHAR(50) DEFAULT 'gemini',
  provider_image VARCHAR(50) DEFAULT 'gemini',
  provider_voice VARCHAR(50) DEFAULT 'elevenlabs',
  provider_support VARCHAR(50) DEFAULT 'gemini',
  model_coaching VARCHAR(100) DEFAULT 'gemini-1.5-flash',
  model_content VARCHAR(100) DEFAULT 'gemini-1.5-flash',
  updated_at TIMESTAMP
)

-- API-Keys pro WebApp (Admin trägt eigene Keys ein)
webapp_api_configs (
  id, webapp_id UNIQUE,
  gemini_api_key, claude_api_key, openai_api_key,
  mistral_api_key, groq_api_key, stability_api_key,
  elevenlabs_api_key, elevenlabs_voice_id,
  bunny_library_id, bunny_api_key, bunny_cdn_url,
  stripe_publishable_key, stripe_secret_key, stripe_webhook_secret,
  digistore_vendor_id, digistore_api_key, digistore_ipn_password,
  email_provider ENUM, email_api_key, mailjet_api_key, mailjet_api_secret,
  google_analytics_id, youtube_api_key,
  updated_at TIMESTAMP
)

-- Agent-Definitionen (Plattform-Defaults)
ai_agents (
  id, webapp_id, agent_key, name, persona,
  system_prompt TEXT, model, active,
  voice_provider, voice_id, tools_enabled, escalation_triggers
)
```

---

## Commits (chronologisch)

| Commit | Beschreibung |
|--------|-------------|
| 356f553 | feat: Tenant 0 — SuperAdmin 3-Ebenen-Sidebar |
| c3e3b79 | chore: Cache-Bust v2.1.0 Tenant 0 |
| 59b540d | docs: Tenant 0 Plan — Phase A+B+C |
| c8c28b7 | feat: Admin Settings (KI, Keys, Branding, Notif, Credits) + Smart Booking |
| b9905d1 | feat: SuperAdmin Dashboard v2 — Admins vs Members |
| b6079d7 | chore: Cache-Bust v2.2.0 |
| 6cc2712 | docs: Tenant 0 Plan — Phase D |
| 7f46d60 | docs: ADMIN_SYSTEM_STATUS — Gap-Analyse + Roadmap |
| 2245a05 | **fix: AiService v2 — Per-WebApp API-Keys, OpenAI, Admin-Settings** |
| b31a50c | **fix: ChatController v2 — Admin-Settings für Prompt, Modell, Provider** |
| 1ef9f91 | **feat: Route /chat/models + API Version 1.6.0** |
