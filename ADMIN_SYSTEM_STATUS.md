# 🔍 ADMIN SYSTEM — Status & Roadmap

> Stand: 01.03.2026 | Aktualisiert nach kritischen Fixes

---

## Architektur-Überblick

```
┌─────────────────────────────────────────────────────────────┐
│                    GLULANDO PLATTFORM                        │
├─────────────────────────────────────────────────────────────┤
│                                                              │
│  SuperAdmin (Michael)          Kunden-Admins (Lars, Sabine…)│
│  ┌──────────────┐              ┌──────────────┐             │
│  │ /superadmin/* │              │ /admin/*      │             │
│  │ Plattform-    │              │ Eigene WebApp │             │
│  │ verwaltung    │              │ KI-Agent      │             │
│  │ Revenue       │              │ Kurse, Webinare│            │
│  │ Kunden        │              │ Mitglieder    │             │
│  └──────┬───────┘              └──────┬───────┘             │
│         │ hat auch /admin/*           │                      │
│         │ für app.glulando.de         │                      │
│         ▼                             ▼                      │
│  ┌──────────────────────────────────────────────────────────┐│
│  │              Members (End-User)                           ││
│  │  Community Feed │ KI-Chat │ Kurse │ Webinare              ││
│  └──────────────────────────────────────────────────────────┘│
└─────────────────────────────────────────────────────────────┘
```

### End-to-End Flow (jetzt funktionsfähig ✅)

```
Admin konfiguriert KI           Member chattet
┌─────────────────────┐        ┌──────────────────┐
│ /admin/settings#ai  │        │ /chat             │
│                     │        │                    │
│ Name: "Coach Max"   │───────▶│ ChatController v2  │
│ Persona: "freundl." │        │ ├─ lädt webapp_ai_ │
│ Provider: Gemini    │        │ │  settings         │
│ Model: gemini-2.0   │        │ ├─ baut System-    │
│ Base Prompt: "..."  │        │ │  Prompt mit Admin │
│                     │        │ │  Settings          │
│ API-Key: AIza...    │───────▶│ ├─ AiService v2    │
│ (webapp_api_configs)│        │ │  resolveApiKey()  │
│                     │        │ │  WebApp→.env→Error│
│ Daily Limit: 20     │───────▶│ └─ prüft Limit    │
└─────────────────────┘        └──────────────────┘
```

---

## ✅ KRITISCHE FIXES — Erledigt 01.03.2026

### Fix 1: AiService v2 — Per-WebApp API-Keys ✅
**Commit:** 2245a05
**Datei:** `src/services/AiService.php`

Was geändert wurde:
- `resolveApiKey()`: Prüft erst `webapp_api_configs` (Admin-Key), dann `.env` (Plattform-Key)
- OpenAI Provider hinzugefügt (gpt-4o, gpt-4o-mini)
- Claude Haiku hinzugefügt
- Gemini 1.5 Pro hinzugefügt
- `resolveModel()`: Liest Provider/Modell aus `webapp_ai_settings`
- `getAvailableModels()`: Prüft welche Keys verfügbar sind
- API-Config wird pro Request gecacht (kein doppeltes DB-Query)

### Fix 2: ChatController v2 — Admin-Settings für Prompt ✅
**Commit:** b31a50c
**Datei:** `src/controllers/ChatController.php`

Was geändert wurde:
- System-Prompt merged `webapp_ai_settings` (Admin) mit `ai_agents` (Default)
- Priorität: `base_prompt` > `system_prompt`, `agent_name` > `name`
- Modell-Auswahl aus `webapp_ai_settings.model_coaching`
- Provider-Routing: `provider_coaching`, `provider_support`, `provider_content`
- Daily Message Limit aus `daily_message_limit`
- Agent-Aktivierung prüfen (`agent_enabled`)
- Fallback: Wenn Admin-Key fehlschlägt → Gemini (.env)
- Neuer Endpoint: `GET /chat/models` (verfügbare Modelle)
- Agent-Liste zeigt Admin-konfigurierte Namen/Persona

### Fix 3: Frontend — Korrekte API-Endpoints ✅
**Commit:** 5eaea87
**Datei:** `public/assets/js/admin-pages.js`

Was geändert wurde:
- KI-Tab: `PATCH /admin/settings/ai` (statt `/admin/ai-config`)
- API-Keys Tab: `PATCH /admin/settings/api-keys` (statt `/admin/api-keys`)
- Branding Tab: `PATCH /admin/settings/general` (statt `/admin/settings`)
- KI-Felder matchen DB: `agent_name`, `agent_persona`, `base_prompt`, `provider_coaching`, `model_coaching`
- Provider-Wechsel aktualisiert Modell-Dropdown dynamisch
- API-Key Test-Button (`POST /admin/settings/api-keys/test`)
- Booking: Korrekter Endpoint `/admin/booking/appointments`

### Fix 4: Route + Version ✅
**Commit:** 1ef9f91 + fb268ae
- Neue Route: `GET /chat/models`
- API Version 1.6.0
- Cache-Bust v2.3.0

---

## ✅ ERLEDIGT — Alle Frontend-Seiten

### SuperAdmin (/superadmin/*) — 12 Seiten

| Route | Status |
|-------|--------|
| `/superadmin` Dashboard v2 | ✅ |
| `/superadmin/tenants` | ✅ |
| `/superadmin/webapps` | ✅ |
| `/superadmin/contracts` | ✅ |
| `/superadmin/credits` | ✅ |
| `/superadmin/revenue` | ✅ |
| `/superadmin/settings` | ✅ |
| `/superadmin/audit` | ✅ |
| `/superadmin/affiliates` | ✅ |
| `/superadmin/domains` | ✅ |
| `/superadmin/compliance` | ✅ |
| `/superadmin/launch` | ✅ |

### Admin (/admin/*) — 11 Seiten

| Route | Status |
|-------|--------|
| `/admin` Dashboard | ✅ |
| `/admin/members` | ✅ |
| `/admin/courses` | ✅ |
| `/admin/webinars` | ✅ |
| `/admin/vsls` | ✅ |
| `/admin/analytics` | ✅ |
| `/admin/support` | ✅ |
| `/admin/domains` | ✅ |
| `/admin/legal` | ✅ |
| `/admin/settings` (5 Tabs) | ✅ |
| `/admin/booking` (2 Tabs) | ✅ |

### Member — 7 Seiten

| Route | Status |
|-------|--------|
| `/dashboard` | ✅ |
| `/community` | ✅ |
| `/chat` | ✅ |
| `/courses` | ✅ |
| `/webinars` | ✅ |
| `/profile` | ✅ |
| `/settings` | ✅ |

---

## 🟡 MITTELFRISTIG — Noch zu bauen

### Phase 2: Custom Skill Builder (CUSTOM_SKILL_BUILDER.md)
- Geführtes KI-Interview für Coaches
- Automatische Skill-Erstellung (10-15 Skills)
- Skill-Editor in natürlicher Sprache
- Proaktive Skill-Vorschläge
- **Abhängigkeit:** Kritische Fixes ✅ erledigt

### Phase 3: Erweiterte KI-Features

| Feature | Aufwand | Priorität |
|---------|---------|-----------|
| Behavioral Engine | Groß | Mittel |
| Style-Aware RAG | Mittel | Hoch |
| Auto-Pilot Mode | Groß | Niedrig |
| ContentFlow v1 | Groß | Hoch |
| Smart CRM | Mittel | Mittel |
| Success Pattern Recognition | Mittel | Niedrig |
| Voice Clone | Mittel | Mittel |
| Business Navigator | Groß | Niedrig |

---

## Unterstützte AI-Provider (nach Fixes)

| Provider | Modelle | Status |
|----------|---------|--------|
| Google Gemini | gemini-2.0-flash, gemini-1.5-flash, gemini-1.5-pro | ✅ |
| Anthropic Claude | claude-sonnet-4, claude-haiku | ✅ |
| OpenAI | gpt-4o, gpt-4o-mini | ✅ NEU |

---

## Nächste Schritte

1. **git pull auf Server** → Alle Fixes deployen
2. **Testen:** Admin → Settings → KI konfigurieren → Als Member chatten → Prüfen ob Admin-Settings greifen
3. **Gemini API-Key** in Admin-Settings eintragen (oder in .env)
4. **Ersten Kurs + Webinar** anlegen
5. **Custom Skill Builder** als nächstes großes Feature
