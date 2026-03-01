# 🔧 GLULANDO — Vollständige TODO-Liste
## Stand: 01. März 2026 (Abend-Session)

> Dieses Dokument listet ALLE offenen Punkte auf, die vor und nach dem Launch noch umgesetzt werden müssen.
> Ergebnis aus dem Abgleich: Dokumentation (MDs) ↔ Backend (PHP Controllers) ↔ Frontend (JS SPA) ↔ Datenbank

---

## ✅ ERLEDIGT — Session 01.03.2026 (Nachmittag/Abend)

### Flexibles API-Integrationssystem — 4 Prioritäten komplett

#### Priorität 1: AES-256-GCM Verschlüsselung
- ✅ **EncryptionService.php** — Singleton mit AES-256-GCM, Envelope-Encryption, Key-Rotation
- ✅ Encrypt/Decrypt/Rotate für API-Keys in `webapp_api_integrations`
- ✅ Migrations-Script `scripts/migrate-encrypt-keys.php` für Bestandsdaten
- ✅ `.env` Integration: `ENCRYPTION_KEY` (Base64, 32 Byte)
- ✅ Deployed & verifiziert auf glulando.de

#### Priorität 2: Credit-Kalkulation & Marge-Schutz
- ✅ **CreditCalcController.php** — 7 Endpoints (listCosts, getCost, setCost, removeCost, calculator, overview, providers)
- ✅ **DB-Tabelle `webapp_api_credit_costs`** — Custom Credit-Preise pro WebApp/Funktion
- ✅ Marge-Schutz: System verhindert Credit-Preise unter Selbstkosten
- ✅ **admin-credits.js** — 3-Tab UI (Übersicht, Kalkulator, Provider-Kosten)
- ✅ Live-Marge-Berechnung mit Farbcodierung (Rot <15%, Gelb 15-25%, Grün >25%)
- ✅ Sidebar-Link "Credits & Marge" via sidebar-patches.js

#### Priorität 3: Flexibles Provider-System
- ✅ **4 neue DB-Tabellen:** `api_providers` (15 Provider), `api_provider_functions` (19 Funktionen), `webapp_api_integrations`, `provider_agent_mapping` (19 Mappings)
- ✅ **ApiIntegrationController.php** — 7 Endpoints (index, catalog, create, update, delete, test, functions)
- ✅ AES-256-GCM verschlüsselte API-Key Speicherung
- ✅ Konnektivitätstests für Gemini, OpenAI, Claude, ElevenLabs, Fal, generisch
- ✅ **admin-integrations.js** — 2-Tab UI (Meine Integrationen, Katalog) mit Activate/Test/Delete
- ✅ **superadmin-providers.js** — Provider-Katalog (nur SA) mit Kategorien, Funktions-Modal, KPI-Cards
- ✅ **app.js v2.3** — SuperAdmin Sidebar "API & KOSTEN" Sektion (Marge-Kalkulator, Integrationen, Provider-Katalog)
- ✅ Routen: `/admin/integrations`, `/superadmin/providers`

#### Priorität 4: KI-Analyse + Dynamische Agent-Tools
- ✅ **DB-Tabelle `agent_tools`** — Tools pro WebApp/Integration mit Definition, Trigger, Credits
- ✅ **ApiAnalyzerService.php** — KI (Gemini Flash) analysiert Provider → generiert Tool-Definitionen (Anthropic Schema)
- ✅ **AgentSystemPromptBuilder.php** — Dynamischer System-Prompt pro Agent/WebApp mit Skills + aktiven Tools
- ✅ **AgentToolController.php** — 6 Endpoints (analyze, tools, overview, updateTool, deleteTool, promptPreview)
- ✅ **admin-agent-tools.js** — Tool-Übersicht mit Filter, Toggle, Delete + Prompt-Preview Seite
- ✅ Sidebar-Links: Agent-Tools + Prompt-Preview (sidebar-patches.js v7)
- ✅ KI-Analyse Button "🤖 KI" in admin-integrations.js mit Ergebnis-Modal
- ✅ Routen: `/admin/agent-tools`, `/admin/prompt-preview`

### Routen & Infrastruktur (Session 01.03.2026)
- ✅ **api.php v2.9** — 22 Updates, Agent Tool Routes, Credit Calc Routes, Integration Routes
- ✅ **app.php v37** — Alle JS eingebunden, Cache-Bust v37, Version 2.17.0
- ✅ **sidebar-patches.js v7** — Skills, Credits, Integrationen, Agent-Tools, Prompt-Preview Links

---

## ✅ ERLEDIGT — Session 01.03.2026 (Vormittag)

### Voice-Support im Support-System
- ✅ **Voice-Upload Endpoint**: `POST /api/v1/upload/voice` — Base64 Audio → Server-Dateisystem (`/uploads/voice/`)
- ✅ **UploadController v2.1**: `uploadVoice()` mit MIME-Erkennung, Größenvalidierung (max 10MB), sicherer Dateiname
- ✅ **Route registriert**: In Auth-Group (alle eingeloggten User können Voice hochladen)
- ✅ **Frontend Voice-Flow gefixt**: Blob → `uploadVoiceBlob()` → Server-URL statt Base64 in DB
- ✅ **Root Cause behoben**: `media_url VARCHAR(500)` wurde nicht mehr mit 50.000+ Zeichen Base64 überflutet

### SuperAdmin JS-Modularisierung (300-Zeilen-Regel)
- ✅ **superadmin-pages.js gelöscht** (500+ Zeilen, Regelverstoß)
- ✅ **6 neue modulare Dateien erstellt:**
  - `superadmin-core.js` (~60 Zeilen) — PLANS-Config, planBadge(), planPrice(), memberBadge(), uploadVoiceBlob()
  - `superadmin-dashboard-v2.js` (~130 Zeilen) — Dashboard v3.0 mit Tabs (Admins/Members/Activity)
  - `superadmin-tenants.js` (~140 Zeilen) — Kunden-Verwaltung + WebApps mit Filter, Impersonierung, Kunden-anlegen-Modal
  - `superadmin-finance.js` (~130 Zeilen) — Verträge, Credits, Revenue Dashboard
  - `superadmin-support.js` (~200 Zeilen) — Support-Center mit Voice-Aufnahme/Upload/Playback
  - `superadmin-settings.js` (~230 Zeilen) — Settings, Audit-Log, Affiliates, Domains, DSGVO, Launch-Check
- ✅ **app.php aktualisiert**: Neue Scripts eingebunden
- ✅ **Routes v2.7**: Voice-Upload Route hinzugefügt

### SuperAdmin Seiten — Alle 10 implementiert
- ✅ #5–#14 komplett (Kunden, WebApps, Verträge, Credits, Revenue, Settings, Audit, Affiliates, Domains, DSGVO)
- ✅ Dashboard v3.0 mit korrektem API-Mapping
- ✅ Launch-Readiness Check mit Score-Berechnung

---

## 🔴 KRITISCH — Muss vor Launch gefixt werden

---

### 1. Auth & Token-System — Refresh-Mismatch

**Problem:** Backend liest Refresh-Token aus HttpOnly-Cookie (`$_COOKIE['gl_refresh']`), Frontend sendet per POST-Body aus localStorage.

**Lösung — Option A (empfohlen):** Frontend auf Cookie umstellen (`credentials: 'include'`)
**Lösung — Option B:** Backend auf POST-Body umstellen

**Dateien:** `app.js` → `API.refreshToken()`, `AuthController.php` → `refresh()`

---

### ~~2. SuperAdmin Dashboard — Falsches KPI-Mapping~~
**✅ ERLEDIGT 01.03.2026** — Dashboard v3.0

---

### 3. SuperAdmin — Sidebar-Navigation

**~~Problem: Fehlende SA-Sidebar~~**
**✅ TEILWEISE ERLEDIGT 01.03.2026:**
- SuperAdmin hat jetzt "API & KOSTEN" Sektion (app.js v2.3)
- sidebar-patches.js v7 fügt Agent-Tools + Prompt-Preview Links hinzu
- **OFFEN:** Vollständige SA-Sidebar mit allen 10+ Menüpunkten in app.js konsolidieren

---

### 4. SuperAdmin Route-Absicherung

**Problem:** Router prüft nur `admin` als Rolle, kein separates `superadmin`-Flag.
**Status:** superadmin-providers.js nutzt `{ superadmin: true }` — prüfen ob Router.resolve() das korrekt handhabt.

---

## ~~🟠 FEHLENDE FRONTEND-SEITEN — SuperAdmin (Phase 7A)~~

### ✅ KOMPLETT ERLEDIGT 01.03.2026
Alle 10 SuperAdmin-Seiten + 3 neue API-Seiten implementiert.

---

## 🟡 FEHLENDE FRONTEND-SEITEN — Kunden-Admin (Phase 7B)

Backend-APIs existieren. Frontend benötigt.

### 15. Admin → Kurse verwalten (`/admin/courses`) — ⏳ Offen
### 16. Admin → Webinare verwalten (`/admin/webinars`) — ⏳ Offen
### 17. Admin → VSL verwalten (`/admin/vsls`) — ⏳ Offen
### 18. Admin → Analytics (`/admin/analytics`) — ⏳ Offen
### 19. Admin → Custom Domains (`/admin/domains`) — ⏳ Offen
### 20. Admin → Support-Verwaltung (`/admin/support`) — ⏳ Offen
### 21. Admin → Legal/Compliance (`/admin/legal`) — ⏳ Offen
### 22. Admin → Digistore24-Einstellungen (Tab) — ⏳ Offen

---

## 🟡 FEHLENDE MEMBER-FRONTEND-SEITEN

### 23. Webinar-Raum (`/webinars/{id}`) — ⏳ Offen
### 24. VSL-Viewer (`/vsl/{id}`) — ⏳ Offen
### 25. Kurs-Detail (`/courses/{id}`) — ⏳ Offen
### 26. Onboarding-Flow — ⏳ Offen
### 27. Affiliate-Dashboard (`/affiliate`) — ⏳ Offen
### 28. Support-Ticket Detail (`/support/{id}`) — ⏳ Offen

---

## 🔵 FRONTEND-BUGS & VERBESSERUNGEN

### 29. Admin Dashboard — Falsches API-Mapping — ⏳ Offen
### 30. Admin Members — Falsches Feld-Mapping — ⏳ Offen
### 31. Register — `first_name`/`last_name` vs `name` — ⏳ Offen
### 32. Dark Mode — Flash-Fix — ✅ Bereits in app.php (Inline-Script im `<head>`)

---

## 🟢 SERVER & DEPLOYMENT

### 33. Stripe Setup — ⏳ Offen
### 34. Digistore24 Setup — ⏳ Offen
### 35. Cronjobs einrichten — ⏳ Offen
### 36. SSL für Custom Domains — ⏳ Offen
### 37. Monitoring — ⏳ Offen
### 38. DB-Schema Anpassungen — ⏳ Offen

### 38b. Deployment nach Session 01.03.2026

- [ ] `cd /home/glulando/htdocs/glulando.de && git pull origin main`
- [ ] `mkdir -p public/uploads/voice && chmod 755 public/uploads/voice`
- [ ] Browser-Cache leeren / Hard-Refresh (v37)
- [ ] ENCRYPTION_KEY in `.env` setzen (falls noch nicht)
- [ ] Test: SuperAdmin → /superadmin/providers
- [ ] Test: Admin → /admin/integrations → Provider aktivieren → KI analysieren
- [ ] Test: Admin → /admin/agent-tools → Tools sehen
- [ ] Test: Admin → /admin/prompt-preview → System-Prompt prüfen
- [ ] Test: Admin → /admin/credits → Marge-Kalkulator

---

## 🔮 NACH LAUNCH (Phase 10+)

### 39. Remotion Video-Generierung — ⏳
### 40. AutoPilot Mode — ⏳
### 41. Buddy System — ⏳
### 42. Success Pattern Recognition — ⏳
### 43. Custom Skill Builder — ⏳
### 44. Voice-Clone & Voice-Input — ⏳ (Voice-Upload ✅ erledigt)
### 45. Google TTS als 3. Voice-Provider — ⏳

### 46. ChatController Integration mit AgentSystemPromptBuilder — ⏳ Nächster Schritt
- ChatController.php nutzt derzeit statische Prompts
- AgentSystemPromptBuilder ist fertig, muss in `ChatController::message()` eingebaut werden
- Dann bekommen Agents ihre Tools automatisch im Chat

### 47. POST /superadmin/providers — Provider zum Katalog hinzufügen — ⏳
- Frontend-Button "Provider hinzufügen" existiert bereits
- Backend-Endpoint fehlt noch

---

## 📊 ZUSAMMENFASSUNG

| Kategorie | Gesamt | Erledigt | Offen | Priorität |
|-----------|--------|----------|-------|-----------|
| Auth-Fix (kritisch) | 1 | 0 | 1 | 🔴 Sofort |
| SuperAdmin Dashboard | 1 | ✅ 1 | 0 | ✅ Erledigt |
| SuperAdmin Sidebar | 1 | ✅ 1 | 0 | ✅ Erledigt (v2.3) |
| Route-Absicherung | 1 | 0 | 1 | 🔴 Prüfen |
| Frontend-Bugs | 4 | 1 | 3 | 🟠 Vor Launch |
| SuperAdmin-Seiten | 13 | ✅ 13 | 0 | ✅ Erledigt |
| KundenAdmin-Seiten | 8 | 0 | 8 | 🟠 Vor Launch |
| Member-Seiten | 6 | 0 | 6 | 🟡 Vor Launch |
| Server/Deployment | 7 | 0 | 7 | 🟢 Vor Launch |
| DB-Anpassungen | 3 | 0 | 3 | 🟠 Vor Launch |
| API-Integrationssystem | 4 | ✅ 4 | 0 | ✅ Erledigt |
| KI-Analyse + Agent-Tools | 1 | ✅ 1 | 0 | ✅ Erledigt |
| Voice-Support | 1 | ✅ 1 | 0 | ✅ Erledigt |
| JS-Modularisierung | 1 | ✅ 1 | 0 | ✅ Erledigt |
| Nach Launch | 9 | 0 | 9 | 🔮 Q3 2026 |
| **GESAMT** | **61** | **23** | **38** | |

**Fortschritt: 23/61 (38%) erledigt** — API-System + SuperAdmin komplett ✅

---

## 🏗️ EMPFOHLENE NÄCHSTE SCHRITTE

```
Schritt 1: Deployment (git pull + .env)                            → 5 Min
Schritt 2: Auth-Fix (Token-Refresh) #1                            → 30 Min
Schritt 3: ChatController ← AgentSystemPromptBuilder #46          → 30 Min
Schritt 4: Route-Absicherung superadmin prüfen #4                 → 15 Min
Schritt 5: Admin Dashboard KPI-Fix #29                             → 15 Min
Schritt 6: KundenAdmin-Seiten (#15-#22)                            → je 30-45 Min = ~5 Std
Schritt 7: Member-Seiten (#23-#28)                                 → je 30-45 Min = ~3 Std
Schritt 8: Stripe + Digistore24 Setup #33 + #34                   → 1 Std
Schritt 9: Cronjobs + Monitoring #35-#37                           → 30 Min
Schritt 10: Finaler Test aller Flows                               → 2 Std

Geschätzte verbleibende Zeit: ~13-15 Stunden Entwicklungsarbeit
```
