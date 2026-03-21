# 🔧 GLULANDO — Vollständige TODO-Liste
## Stand: 21. März 2026 (Abend)

> Letztes Update: **DSGVO-Pseudonymisierung + Chat-Aktionen + Memory-Fix** (21.03.2026 Abend)

---

## ✅ SEIT LETZTEM UPDATE ERLEDIGT (21.03.2026 Abend)

### 🔒 DSGVO: PromptAnonymizerService
- ✅ PII-Pseudonymisierung vor jedem KI-API-Call (Gemini/OpenAI/Anthropic)
- ✅ Geschuetzt: Namen → `[NUTZER]`, E-Mails → `[EMAIL_N]`, Telefon → `[TELEFON]`, Member-Namen → `[PERSON_N]`
- ✅ `restore()` setzt echte Daten in KI-Antwort wieder ein
- ✅ Regex fuer unbekannte E-Mails + DE-Telefonnummern
- ✅ Lokale DB-Speicherung bleibt unveraendert (nur API-Traffic anonymisiert)

### 💬 Chat-Aktionen (Reactions + Loeschen)
- ✅ Quick-Reactions: 4 Emojis (👍❤️🔥👏) auf KI-Nachrichten
- ✅ Einzelne Nachricht loeschen (Tap → 🗑️ → fade-out)
- ✅ Kompletten Chat leeren (2-stufig: Chat + optional Memory)
- ✅ DB: `chat_message_reactions` Tabelle
- ✅ 5 neue API-Endpoints (routes-bubble.php v13)
- ✅ Frontend: `bubble-chat-actions.js` v1.1 (scripts.json v438)

### 🧠 Memory-Bug behoben
- ✅ `[MEMORY:]`-Anweisung fehlte im System-Prompt → KI hat nie Fakten gespeichert
- ✅ Jetzt: Prompt enthaelt explizite Anweisung + Beispiel fuer Member UND Admin
- ✅ Stimmungs-Adaption: KI passt Ton an Mood an (frustriert/motiviert/unsicher)

### 📦 Aktualisierte Versionen
- ✅ BubbleChatController v3.4 (Memory + Anonymizer + Stimmung)
- ✅ BubbleConfigController v2.6 (History mit IDs + Reactions)
- ✅ routes-bubble.php v13 (5 neue Endpoints)
- ✅ scripts.json v438

---

## ✅ VORHER ERLEDIGT (21.03.2026 Vormittag)

### 🤖 KI-Bubble v3.2 — KOMPLETT (15 Phasen)

- ✅ Phase 1–15 komplett (siehe CHANGELOG fuer Details)
- ✅ ~30 PHP, ~14 JS, 1 CSS, 18 API-Endpoints, 5 Cron-Jobs, 8 DB-Tabellen
- ✅ scripts.json v386 → v392

---

## ✅ VORHER ERLEDIGT (20.03.2026)

### 🚀 Funnel Builder 3.0 — KOMPLETT
- ✅ 19 Node-Typen, Canvas, KI-Wizard, 9 Templates, Split-Test, Traffic-Billing

### Behavioral AI Engine (19.03.2026)
- ✅ 12 Trigger-Typen, Admin-UI, Cron, Cooldown-System

### Push Notifications (19.03.2026)
- ✅ Bild-Upload, Live-Vorschau

---

## 🔴 KRITISCH — Muss vor Launch gefixt werden

### 1. Auth & Token-System — Refresh-Mismatch
**Problem:** Backend liest Refresh-Token aus HttpOnly-Cookie, Frontend sendet per POST-Body aus localStorage.
**Lösung:** Frontend auf Cookie umstellen — fetch mit `credentials: 'include'`.
**Dateien:** `app.js` → `API.refreshToken()`, `AuthController.php` → `refresh()`

### 2. SuperAdmin Route-Absicherung
**Problem:** Kein separates `superadmin`-Flag im Router — jeder Admin kann auf `/superadmin/*` zugreifen.
**Lösung:** `{ superadmin: true }` Flag + Prüfung in `Router.resolve()`.

### 3. Stripe Setup (Launch-Blocker!)
**Aufwand:** `STRIPE_SECRET_KEY` + `STRIPE_WEBHOOK_SECRET` in `.env`, Webhook registrieren

### 4. DSGVO: DPAs mit KI-Providern (NEU)
**Problem:** Keine Auftragsverarbeitungsvertraege mit Google (Gemini), OpenAI, Anthropic abgeschlossen.
**Loesung:** DPAs abschliessen (alle bieten kostenlos an) + Datenschutzerklaerung erweitern.
**Status:** Pseudonymisierung technisch umgesetzt ✅, rechtliche Vertraege noch offen ❌

---

## 🟡 DSGVO-MASSNAHMEN

| # | Massnahme | Status |
|---|-----------|--------|
| 1 | PromptAnonymizerService (PII-Pseudonymisierung) | ✅ Implementiert |
| 2 | DPA mit Google (Gemini API) abschliessen | ❌ TODO |
| 3 | DPA mit OpenAI abschliessen | ❌ TODO |
| 4 | DPA mit Anthropic (Claude API) abschliessen | ❌ TODO |
| 5 | Datenschutzerklaerung: KI-Hinweis-Textbaustein | ❌ TODO |
| 6 | Consent-Banner beim ersten Chat-Oeffnen | ❌ TODO |
| 7 | EU-gehostete Modelle als Option (Mistral EU) | 🔮 Spaeter |

---

## 🟠 FEHLENDE SEITEN

| # | Seite | Status |
|---|-------|--------|
| 1 | /superadmin/webapps | ❌ TODO |
| 2 | /superadmin/audit | ❌ TODO |
| 3 | /superadmin/domains | ❌ TODO |
| 4 | /admin/analytics | ❌ TODO |
| 5 | /admin/domains | ❌ TODO |
| 6 | /member/affiliate | ❌ TODO |

---

## 🟢 SERVER & DEPLOYMENT

| # | Aufgabe | Status |
|---|---------|--------|
| 1 | Stripe Setup (.env + Webhook) | ❌ Launch-Blocker |
| 2 | Digistore24 Setup (Produkte + IPN) | ❌ TODO |
| 3 | Cronjobs einrichten (CloudPanel) | ❌ TODO |
| 4 | composer dump-autoload (neue Services) | ❌ Nach Deploy |
| 5 | SSL Wildcard | ✅ ERLEDIGT |
| 6 | Monitoring (UptimeRobot) | ❌ TODO |

---

## 🔮 NACH LAUNCH

| # | Feature | Status | Priorität |
|---|---------|--------|-----------|
| 1 | Avatar-Videos (MuseTalk + RunPod) | Geplant Q3 | 🔥 |
| 2 | Live Avatar 1:1 (Tavus CVI) | Geplant Q4 | 🔥 |
| 3 | Remotion Video-Generierung | Geplant Q2 | 🔮 |
| 4 | Funnel-Marktplatz | Geplant Q2 | 🔮 |
| 5 | Custom Domains (White-Label) | Geplant Q3 | 🔮 |
| 6 | API für Entwickler | Geplant Q4 | 🔮 |
| 7 | EU-Modelle (Mistral/Aleph Alpha) | Geplant Q2 | 🔮 |

---

## 📊 ZUSAMMENFASSUNG (Stand 21.03.2026 Abend)

| Kategorie | Gesamt | Erledigt | Offen |
|-----------|--------|----------|-------|
| Kritische Fixes | 4 | 0 | 4 |
| DSGVO-Massnahmen | 7 | 1 | 6 |
| Fehlende Seiten | 6 | 0 | 6 |
| Server/Deployment | 6 | 1 | 5 |
| Nach Launch | 7 | 0 | 7 |
| **GESAMT** | **30** | **2** | **28** |

**Geschätzte Restzeit bis Launch: ~6–8 Stunden** (Stripe + Auth-Fix + DPAs + Cron + Test)

---

## 🏗️ NÄCHSTE SCHRITTE (Priorität)

```
1. Deploy + composer dump-autoload                → 5 Min
2. Stripe Setup (.env + Webhook)                  → 30 Min
3. Auth-Fix (Token-Refresh Cookie)                → 30 Min
4. SuperAdmin Route-Absicherung                   → 15 Min
5. DPAs abschliessen (Google/OpenAI/Anthropic)    → 1 Std (Papierkram)
6. DSGVO-Textbaustein fuer Admin-Datenschutz      → 15 Min
7. Consent-Banner beim ersten Chat                → 30 Min
8. Cronjobs einrichten (CloudPanel)               → 15 Min
9. Monitoring (UptimeRobot)                       → 15 Min
10. Finaler Test (Bubble, Chat, Anonymizer)       → 2 Std
```
