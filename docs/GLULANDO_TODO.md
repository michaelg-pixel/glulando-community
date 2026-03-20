# 🔧 GLULANDO — Vollständige TODO-Liste
## Stand: 20. März 2026

> Letztes Update: **Funnel Builder 3.0 vollständig umgesetzt** (20.03.2026)

---

## ✅ SEIT LETZTEM UPDATE ERLEDIGT (10.03 – 20.03.2026)

### 🚀 Funnel Builder 3.0 — KOMPLETT (20.03.2026)
- ✅ DB-Tabellen: funnels, funnel_steps, funnel_connections, funnel_email_sequences, push_funnel_triggers, funnel_analysis_results, funnel_phone_logs
- ✅ Canvas-Frontend mit Drag & Drop, Snap-to-Grid (20px), Zoom, Pan, SVG-Connections
- ✅ 19 Node-Typen: optin, vsl, salespage, thankyou, downsell, webinar, course, podcast, email_sequence, push, wait, condition, checkout, upsell, phone_call, call_booking, sms, split_test, note, tag
- ✅ Dark Mode: hellere Stage, Rastermuster, sichtbare Footer/Zoom-Controls
- ✅ KI-Verbindungsvalidierung (3-stufig: erlaubt / Warnung / blockiert) — admin-funnel-conn-validate.js
- ✅ Verbindungen löschen per Hover → rotes X-Button
- ✅ Split-Test System: Traffic-Slider, Varianten-Namen, Live-Ergebnisse
- ✅ Page Builder Integration: Salespage-Template mit 7 Sections (Hero, Problem, Benefits, Social Proof, Preis, FAQ, CTA)
- ✅ Editor-Panels für alle 19 Node-Typen (admin-funnel-panels-v2.js)
- ✅ 9 Funnel-Vorlagen inkl. 6 neue: Coaching, High-Ticket, Membership, Launch, Replay, Downsell
- ✅ Split-Test standardmäßig in jeder Vorlage
- ✅ Traffic-Credit-Billing (stündlicher Cron, 100 Besucher/Monat gratis)
- ✅ KI-Wizard Bubble (3 Modi: KI-Komplett, Vorlage+KI, Manuell)
- ✅ FunnelStepController v1.7 + Route GET /admin/funnels/{id}/steps/{stepId}
- ✅ Upsell-Panel mit Bump-Offer Toggle
- ✅ scripts.json v356 mit allen Funnel-Dateien in korrekter Reihenfolge

### Buchungssystem-Fix (20.03.2026)
- ✅ BookingController + BookingCheckoutController: array $params = [] Pattern (Router v2.3) für alle Methoden

### Behavioral AI Engine (19.03.2026)
- ✅ BehavioralEngineService.php — 12 Trigger-Typen in 5 Kategorien
- ✅ Admin-UI /admin/behavioral mit KPI-Dashboard
- ✅ Cron stündlich, Cooldown-System gegen Spam

### Push Notifications (19.03.2026)
- ✅ Bild-Upload statt URL-Feld, Live-Vorschau

---

## ✅ SEIT LETZTEM UPDATE ERLEDIGT (02.03 – 09.03.2026)

### Wildcard & Infrastruktur
- ✅ DNS von Hostinger zu Cloudflare migriert
- ✅ acme.sh Wildcard-SSL mit auto-renewal via Cloudflare DNS-01
- ✅ Nginx wildcard config → PHP-FPM 8.5 direkt (Port 20002)
- ✅ Alle Subdomains live (z.B. lars-fitness.glulando.de)

### Visual Page Builder (komplett)
- ✅ Builder-Core: Drag & Drop, Sections, Columns, Elements
- ✅ 32 Elemente in 7 Kategorien
- ✅ Credit-System: Live Credit-Banner, Publish-Dialog, Re-Publish-Logik

---

## 🔴 KRITISCH — Muss vor Launch gefixt werden

### 1. Auth & Token-System — Refresh-Mismatch
**Problem:** Backend liest Refresh-Token aus HttpOnly-Cookie, Frontend sendet per POST-Body aus localStorage.
**Lösung:** Frontend auf Cookie umstellen — fetch mit `credentials: 'include'`.
**Dateien:** `app.js` → `API.refreshToken()`, `AuthController.php` → `refresh()`

### 2. SuperAdmin Route-Absicherung
**Problem:** Kein separates `superadmin`-Flag im Router — jeder Admin kann auf `/superadmin/*` zugreifen.
**Lösung:** `{ superadmin: true }` Flag + Prüfung in `Router.resolve()`.
**Datei:** `app.js` → `Router.resolve()`

### 3. Stripe Setup (Launch-Blocker!)
**Aufwand:** `STRIPE_SECRET_KEY` + `STRIPE_WEBHOOK_SECRET` in `.env`, Webhook in Stripe Dashboard registrieren (`https://glulando.de/api/webhooks/stripe`)

---

## 🟠 FEHLENDE SEITEN — SuperAdmin

| # | Seite | Status |
|---|-------|--------|
| 1 | /superadmin/webapps | ❌ TODO |
| 2 | /superadmin/contracts | ✅ superadmin-contracts.js |
| 3 | /superadmin/credits | ✅ superadmin-credit-costs.js |
| 4 | /superadmin/revenue | ✅ superadmin-finance.js |
| 5 | /superadmin/affiliates | ✅ superadmin-affiliates.js |
| 6 | /superadmin/compliance | ✅ superadmin-compliance.js |
| 7 | /superadmin/audit | ❌ TODO |
| 8 | /superadmin/domains | ❌ TODO |

---

## 🟡 FEHLENDE SEITEN — Admin + Member

| # | Seite | Status |
|---|-------|--------|
| 9 | /admin/analytics | ❌ TODO |
| 10 | /admin/domains | ❌ TODO |
| 11 | /admin/funnels | ✅ KOMPLETT (20.03.2026) |
| 12 | /member/onboarding | ❌ TODO |
| 13 | /member/affiliate | ❌ TODO |

---

## 🟢 SERVER & DEPLOYMENT

| # | Aufgabe | Status |
|---|---------|--------|
| 14 | Stripe Setup (.env + Webhook) | ❌ TODO — Launch-Blocker |
| 15 | Digistore24 Setup (Produkte + IPN) | ❌ TODO |
| 16 | Cronjobs einrichten | ❌ TODO |
| 17 | SSL Wildcard | ✅ ERLEDIGT |
| 18 | Monitoring (UptimeRobot) | ❌ TODO |

---

## 🔮 NACH LAUNCH

| # | Feature | Status | Priorität |
|---|---------|--------|-----------|
| 19 | Avatar-Videos (MuseTalk + RunPod) | Geplant Q3 | 🔥 |
| 20 | Live Avatar 1:1 (Tavus CVI) | Geplant Q4 | 🔥 |
| 21 | AutoPilot Mode | Geplant Q3 | 🔮 |
| 22 | Remotion Video-Generierung | Geplant Q2 | 🔮 |
| 23 | Buddy System | Geplant Q3 | 🔮 |
| 24 | Funnel-Marktplatz | Geplant Q2 | 🔮 |

---

## 📊 ZUSAMMENFASSUNG (Stand 20.03.2026)

| Kategorie | Gesamt | Erledigt | Offen |
|-----------|--------|----------|-------|
| Kritische Fixes | 3 | 0 | 3 |
| SuperAdmin-Seiten | 8 | 5 | 3 |
| Admin/Member-Seiten | 5 | 3 | 2 |
| Server/Deployment | 5 | 1 | 4 |
| Nach Launch | 6 | 0 | 6 |
| **GESAMT** | **27** | **9** | **18** |

**Geschätzte Restzeit bis Launch: ~8–10 Stunden**

---

## 🏗️ NÄCHSTE SCHRITTE (Priorität)

```
1. Stripe Setup (.env + Webhook registrieren)     → 30 Min
2. Auth-Fix (Token-Refresh Cookie)                → 30 Min
3. SuperAdmin Route-Absicherung                   → 15 Min
4. Cronjobs einrichten (CloudPanel)               → 15 Min
5. Monitoring (UptimeRobot)                       → 15 Min
6. Fehlende Admin-Seiten (Analytics, Domains)     → je 1 Std
7. Member Onboarding + Affiliate                  → 1.5 Std
8. Finaler Test                                   → 2 Std
```
