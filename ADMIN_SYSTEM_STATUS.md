# 🔍 ADMIN SYSTEM — Status & Roadmap

> Stand: 01.03.2026 | Letzte Aktualisierung nach Gap-Analyse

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
│  ┌──────────────────────────────────────────────┐           │
│  │              Members (End-User)               │           │
│  │  Community Feed │ KI-Chat │ Kurse │ Webinare  │           │
│  └──────────────────────────────────────────────┘           │
└─────────────────────────────────────────────────────────────┘
```

### Rollen-Hierarchie
- **SuperAdmin**: Plattform-Betrieb + eigene Community (app.glulando.de)
- **Admin**: Kunden-Admin einer WebApp (z.B. lars-fitness.glulando.de)
- **Member**: End-User in einer WebApp, nutzt KI-Coach, Kurse etc.

---

## ✅ ERLEDIGT — Frontend-Seiten

### SuperAdmin (/superadmin/*)

| Route | Seite | Backend | Frontend |
|-------|-------|---------|----------|
| `/superadmin` | Dashboard v2 (Admins vs Members getrennt) | ✅ | ✅ |
| `/superadmin/tenants` | Kunden-Verwaltung + Anlegen-Modal | ✅ | ✅ |
| `/superadmin/webapps` | WebApp-Übersicht | ✅ | ✅ |
| `/superadmin/contracts` | Verträge & Compliance | ✅ | ✅ |
| `/superadmin/credits` | Credit-Verwaltung + Adjustment | ✅ | ✅ |
| `/superadmin/revenue` | Revenue Dashboard | ✅ | ✅ |
| `/superadmin/settings` | System-Einstellungen | ✅ | ✅ |
| `/superadmin/audit` | Audit-Log mit Pagination | ✅ | ✅ |
| `/superadmin/affiliates` | Affiliate-Verwaltung + Top-10 | ✅ | ✅ |
| `/superadmin/domains` | Custom Domains aller Kunden | ✅ | ✅ |
| `/superadmin/compliance` | DSGVO (Löschanfragen, Consents, Export) | ✅ | ✅ |
| `/superadmin/launch` | Launch-Readiness Checklist | ✅ | ✅ |

### Admin (/admin/*)

| Route | Seite | Backend | Frontend |
|-------|-------|---------|----------|
| `/admin` | Dashboard (Members, Content, Engagement, Credits) | ✅ | ✅ |
| `/admin/members` | Mitglieder-Verwaltung (CRUD, Filter, Export) | ✅ | ✅ |
| `/admin/courses` | Kurse verwalten (Publish/Unpublish/Delete) | ✅ | ✅ |
| `/admin/webinars` | Webinare verwalten | ✅ | ✅ |
| `/admin/vsls` | VSL-Verwaltung | ✅ | ✅ |
| `/admin/analytics` | Analytics (30 Tage, Sparklines) | ✅ | ✅ |
| `/admin/support` | Support-Tickets mit Status-Änderung | ✅ | ✅ |
| `/admin/domains` | Custom Domains (DNS-Verify, SSL) | ✅ | ✅ |
| `/admin/legal` | Rechtliches (Legal Pages, Consents) | ✅ | ✅ |
| `/admin/settings` | **5-Tab Settings** (KI, Keys, Branding, Notif, Credits) | ✅ | ✅ |
| `/admin/booking` | Smart Booking (Termin-Typen, Upcoming) | ⚠️ | ✅ |

### Member (Community)

| Route | Seite | Backend | Frontend |
|-------|-------|---------|----------|
| `/dashboard` | Member-Dashboard | ✅ | ✅ |
| `/community` | Community Feed (Posts, Likes) | ✅ | ✅ |
| `/chat` | KI-Coach Chat | ✅ | ✅ |
| `/courses` | Kurse anschauen + Fortschritt | ✅ | ✅ |
| `/webinars` | Webinare besuchen | ✅ | ✅ |
| `/profile` | Profil bearbeiten | ✅ | ✅ |
| `/settings` | User-Einstellungen | ✅ | ✅ |

---

## ✅ ERLEDIGT — Backend-Controller

| Controller | Endpoints | Status |
|------------|-----------|--------|
| AuthController | Login, Register, Logout, Password-Reset | ✅ |
| ChatController | Message, History, Agents, Memory | ✅ |
| CourseController | CRUD + Progress | ✅ |
| WebinarController | CRUD + Registrations | ✅ |
| VslController | CRUD + Views | ✅ |
| PostController | CRUD + Feed | ✅ |
| CommentController | CRUD | ✅ |
| LikeController | Toggle | ✅ |
| CreditController | Balance, Purchase, History | ✅ |
| SupportController | Tickets CRUD | ✅ |
| CustomerAdminController | Dashboard, Members, Settings, API-Keys, AI-Settings | ✅ |
| SuperAdminController | Tenants, Revenue, Credits, Domains, Compliance | ✅ |
| AffiliateController | Affiliates CRUD | ✅ |
| CustomDomainController | Domains + DNS Verify | ✅ |
| ComplianceController | DSGVO (Deletions, Consents, Export) | ✅ |
| BillingController | Stripe + Digistore24 Webhooks | ✅ |

---

## 🔴 KRITISCHE LÜCKEN — Muss vor Launch gefixt werden

### Lücke 1: AiService ignoriert Admin-API-Keys

**Problem:** `AiService.php` liest API-Keys aus `.env` (Plattform-Keys).
Wenn ein Admin eigene Keys unter `/admin/settings` → API-Keys einträgt, werden diese in `webapp_api_configs` gespeichert — aber der Chat benutzt sie NICHT.

**Ist-Zustand:**
```php
// AiService.php Zeile ~65
$apiKey = getenv('GEMINI_API_KEY'); // ← immer aus .env
```

**Soll-Zustand:**
```php
// Erst WebApp-spezifischen Key prüfen, dann Plattform-Fallback
$apiKey = $this->getApiKeyForWebapp($webappId, 'gemini_api_key')
       ?: getenv('GEMINI_API_KEY');
```

**Impact:** Kunden können keine eigenen API-Keys nutzen → Kern-Feature kaputt.

### Lücke 2: ChatController ignoriert Admin KI-Settings

**Problem:** `ChatController.php` baut den System-Prompt nur aus `ai_agents`-Tabelle.
Wenn ein Admin unter `/admin/settings` → KI-Agent einen Namen, Persona, Provider konfiguriert, wird das in `webapp_ai_settings` gespeichert — aber der Chat benutzt es NICHT.

**Ist-Zustand:**
```php
// ChatController::buildSystemPrompt()
$parts[] = $agent->system_prompt; // ← nur aus ai_agents Tabelle
```

**Soll-Zustand:**
```php
// webapp_ai_settings laden und mit ai_agents mergen
$adminSettings = getWebappAiSettings($webappId);
$agentName = $adminSettings->agent_name ?: $agent->name;
$persona = $adminSettings->agent_persona ?: $agent->system_prompt;
$context = $adminSettings->base_prompt ?: '';
// → Alles zusammen als System-Prompt
```

**Impact:** Admin konfiguriert KI → Members merken keinen Unterschied → Kern-Feature kaputt.

### Lücke 3: ChatController nutzt nicht den konfigurierten Provider/Modell

**Problem:** Der Admin wählt z.B. "Claude" als Provider — aber der Chat benutzt immer `gemini-2.0-flash`.

**Ist-Zustand:**
```php
$model = $usePro ? 'claude-sonnet-4' : ($agent->model ?? 'gemini-2.0-flash');
```

**Soll-Zustand:**
```php
$adminSettings = getWebappAiSettings($webappId);
$defaultModel = $adminSettings->model_coaching ?: ($agent->model ?? 'gemini-2.0-flash');
$model = $usePro ? 'claude-sonnet-4' : $defaultModel;
```

---

## 🟡 MITTELFRISTIG — Features aus .md Dokumentation

### Phase 2: Custom Skill Builder (CUSTOM_SKILL_BUILDER.md)

Das geführte KI-Interview damit Coaches ihre KI konfigurieren können ohne technisches Wissen.

**Was beschrieben ist:**
- Onboarding-Interview: KI fragt Coach 5 Blöcke (Bereich, Zielgruppe, Stil, Grenzen, Angebote)
- Automatische Skill-Erstellung: 10-15 Skills aus Interview-Antworten
- Skill-Editor: Natürliche Sprache statt JSON-Formulare
- Proaktive Skill-Vorschläge: System erkennt Lücken aus Chat-Analyse
- Limits: Max 30 Skills, 500 Zeichen pro Skill, 4000 Token-Budget
- Sicherheits-Check: Prompt-Injection erkennen

**Was existiert:** Nichts. Komplett zu bauen.
**Abhängigkeit:** Lücken 1-3 müssen zuerst gefixt sein.

### Phase 3: Erweiterte KI-Features

| Feature | Quelle | Beschreibung | Aufwand |
|---------|--------|-------------|---------|
| Behavioral Engine | MASTER_UPDATE.md | User-Verhalten tracken, KI reagiert darauf | Groß |
| Style-Aware RAG | SKILL.md | KI übernimmt Schreibstil des Coaches | Mittel |
| Coach Memory v2 | MASTER_UPDATE.md | Persistentes Gedächtnis über Sessions | ✅ Basis da |
| Auto-Pilot Mode | AUTO_PILOT_MODE.md | KI führt Business-Tasks autonom aus | Groß |
| ContentFlow | CONTENTFLOW.md | Automatische Content-Erstellung Pipeline | Groß |
| Smart CRM | SMARTCRM.md | KI-gestütztes Member-Management | Mittel |
| Success Pattern Recognition | SUCCESS_PATTERN_RECOGNITION.md | Lernt aus Community-Erfolgen | Mittel |
| Buddy System | BUDDY_SYSTEM.md | Member-Matching für Accountability | Klein |
| Voice Clone | UMSETZUNG_GLULANDO_V3-1.md | ElevenLabs Voice-Clone Integration | Mittel |
| Business Navigator | UMSETZUNG_GLULANDO_V3-1.md | Orchestrator der Tasks autonom ausführt | Groß |
| Free-to-Paid Conversion | FREE_TO_PAID.md | Intelligente Upgrade-Aufforderungen | Klein |

### Phase 4: Weitere Integrationen

| Integration | Quelle | Status |
|------------|--------|--------|
| Stripe Payments | CREDITS_CHECKOUT.md | Backend ✅, Webhook registrieren ⚠️ |
| Digistore24 IPN | WEBHOOKS.md | Backend ✅, Konfiguration ⚠️ |
| Remotion Video | REMOTION.md | Nicht gebaut |
| Multi-Provider AI | API_INTEGRATIONS.md | AiService unterstützt Gemini+Claude, fehlt: OpenAI, Mistral, Groq |

---

## 📋 Umsetzungs-Reihenfolge

### Sofort (Kritischer Pfad für Launch)

1. **Fix AiService: Per-WebApp API-Keys** → AiService.php patchen
2. **Fix ChatController: Admin-Settings für Prompt** → ChatController.php patchen  
3. **Fix ChatController: Admin-Provider/Modell** → Modell-Auswahl patchen
4. **OpenAI Provider hinzufügen** → AiService.php erweitern
5. **git pull + Test auf Production**

### Kurzfristig (Woche 1-2)

6. Booking-Backend fertigstellen (Slots, Upcoming)
7. Stripe Webhook registrieren + testen
8. Email-Autoresponder (Welcome-Mail bei Registration)
9. Credit-Checkout Flow (Member kauft Credits)

### Mittelfristig (Woche 3-6)

10. Custom Skill Builder MVP (Interview + Auto-Skills)
11. Skill-Editor (natürliche Sprache)
12. Enhanced RAG (Coach-Wissen als Kontext)
13. ContentFlow v1 (Social Media Posts generieren)

### Langfristig (nach Launch)

14. Behavioral Engine
15. Auto-Pilot Mode
16. Voice Clone Integration
17. Business Navigator (Orchestrator)
18. Success Pattern Recognition

---

## Datenbank-Tabellen (relevant für Fixes)

```sql
-- Admin speichert KI-Settings hier:
webapp_ai_settings (
  webapp_id, agent_enabled, agent_name, agent_persona, base_prompt,
  daily_message_limit, provider_coaching, provider_content,
  provider_image, provider_voice, provider_support,
  model_coaching, model_content
)

-- Admin speichert API-Keys hier:
webapp_api_configs (
  webapp_id, gemini_api_key, claude_api_key, openai_api_key,
  elevenlabs_api_key, bunny_api_key, stripe_secret_key, ...
)

-- Chat liest Agents aktuell nur hier:
ai_agents (
  webapp_id, agent_key, name, persona, system_prompt, model, active
)

-- Chat-History:
chat_messages (
  webapp_id, user_id, agent_key, role, content, tokens_used, model
)
```

---

## Commits (chronologisch)

| Commit | Beschreibung |
|--------|-------------|
| 356f553 | feat: Tenant 0 — SuperAdmin 3-Ebenen-Sidebar |
| c3e3b79 | chore: Cache-Bust v2.1.0 Tenant 0 |
| 59b540d | docs: Tenant 0 Plan — Phase A+B+C |
| c8c28b7 | feat: Admin Settings (KI-Agent, API-Keys, Branding, Notif, Credits) + Smart Booking |
| b9905d1 | feat: SuperAdmin Dashboard v2 — Admins vs Members getrennt |
| b6079d7 | chore: Cache-Bust v2.2.0 |
| 6cc2712 | docs: Tenant 0 Plan — Phase D komplett |
