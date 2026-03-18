# 🔧 GLULANDO — Vollständige TODO-Liste
## Stand: 09. März 2026

> Dieses Dokument listet ALLE offenen Punkte auf, die vor und nach dem Launch noch umgesetzt werden müssen.
> Letztes Update: Page Builder Credit-System + V2-Element-Renderer fertig.

---

## ✅ SEIT LETZTEM UPDATE ERLEDIGT (02.03 – 09.03.2026)

### Wildcard & Infrastruktur
- ✅ DNS von Hostinger zu Cloudflare migriert (Zone-ID: c1471f6bf294563b7efa598269b480ac)
- ✅ acme.sh Wildcard-SSL mit auto-renewal via Cloudflare DNS-01
- ✅ Nginx wildcard config → PHP-FPM 8.5 direkt (Port 20002, Varnish bypass)
- ✅ Alle Subdomains live (z.B. lars-fitness.glulando.de)

### Visual Page Builder (komplett)
- ✅ Builder-Core: Drag & Drop, Sections, Columns, Elements (admin-lp-builder-core.js)
- ✅ Start-Wizard: 4 Seitentypen, 4 Ziele, 4 Styles, 6 Blueprints (admin-lp-builder-start.js)
- ✅ 14 Basis-Elemente: headline, text, image, button, video, divider, spacer, list, testimonial, price_box, faq, countdown, icon, html
- ✅ 18 neue V2-Elemente: email_optin, order_bump, pricing_table, popup_button, sticky_cta, trust_badges, star_rating, logo_bar, counter, evergreen_timer, seats_counter, progress_bar, tabs, accordion, before_after, carousel, alert_box, cookie_banner
- ✅ Sidebar mit 7 Kategorien + Filter (admin-lp-builder-sidebar.js)
- ✅ Settings-Panels für alle 32 Elemente (admin-lp-builder-settings.js + settings-v2.js)
- ✅ JS-Renderer für alle 32 Elemente (admin-lp-builder-elements.js + elements-v2.js)
- ✅ PHP HTML-Renderer für alle 32 Elemente (LandingPageBuilderController + PageElementRendererV2.php)
- ✅ Interaktive Elemente: Evergreen-Timer (Cookie-basiert), Carousel (Auto-Rotation), Tabs (Click-Switch), Cookie-Banner (localStorage)
- ✅ Responsive CSS-Fallback: Grid → 1-spaltig auf Mobile

### Credit-System Page Builder
- ✅ PageCreditCalculator.php — granulare Berechnung pro Element
- ✅ Credit-Check bei Publish (402 wenn zu wenig)
- ✅ POST /lp-builder/{id}/calculate-credits Endpoint
- ✅ Live Credit-Banner im Builder (admin-lp-builder-credits.js)
- ✅ Publish-Bestätigungsdialog mit Breakdown
- ✅ Re-Publish: 5 kostenlos, danach 1 Credit
- ✅ DB: publish_count Spalte in landing_pages
- ✅ Pro feature_key einzelnes Credit-Tracking in credit_transactions

### Weitere erledigte Features (vor 02.03)
- ✅ Agent Action Layer Plan (6 Phasen)
- ✅ Video-Kurs-Pipeline (TTS + fal.ai + FFmpeg + Bunny.net)
- ✅ Clip Extractor (yt-dlp + Whisper + Hook Score)
- ✅ Immersive Video UX (distraction-free, fake viewers, seat counter)
- ✅ Admin Onboarding (11-step Tour + 8-step Quick-Start)
- ✅ Products & Affiliates (intent scoring, purchase blacklist)
- ✅ RAG/Qdrant Integration
- ✅ Quiz System (AI generation, full CRUD)
- ✅ Group Coaching Rooms (6 DB tables, 15 endpoints)
- ✅ Asset Delivery Center
- ✅ Member Management v2, Support System, Booking System
- ✅ Registration Pages (Admin /signup + Member /register)
- ✅ Public Landing Page Funnel (/p/:slug)

---

## 🔴 KRITISCH — Muss vor Launch gefixt werden

---

### 1. Auth & Token-System — Refresh-Mismatch

**Problem:** Backend liest Refresh-Token aus HttpOnly-Cookie, Frontend sendet per POST-Body aus localStorage.

**Lösung (empfohlen):** Frontend auf Cookie umstellen — fetch mit `credentials: 'include'`.

**Dateien:** `app.js` → `API.refreshToken()`, `AuthController.php` → `refresh()`

---

### 2. SuperAdmin Dashboard — Falsches KPI-Mapping

**Problem:** Frontend erwartet `data?.total_webapps`, API liefert `data?.webapps`.

**Lösung:** Frontend-Mapping in `PageSuperAdmin()` anpassen.

**Datei:** `superadmin-dashboard-v2.js`

---

### 3. SuperAdmin — Sidebar-Navigation ✅ TEILWEISE ERLEDIGT

**Status:** `superadmin-core.js` + 5 modulare Dateien existieren. Sidebar mit eigener SuperAdmin-Sektion vorhanden. Route-Absicherung prüfen.

---

### 4. SuperAdmin Route-Absicherung

**Problem:** Kein separates `superadmin`-Flag im Router. Jeder Admin kann auf `/superadmin/*` zugreifen.

**Lösung:** `{ superadmin: true }` Flag + Prüfung in `Router.resolve()`.

**Datei:** `app.js` → `Router.resolve()`

---

## 🟠 FEHLENDE FRONTEND-SEITEN — SuperAdmin

| # | Seite | Status | Datei |
|---|-------|--------|-------|
| 5 | /superadmin/tenants | ✅ superadmin-tenants.js | Vorhanden |
| 6 | /superadmin/webapps | ❌ TODO | — |
| 7 | /superadmin/contracts | ❌ TODO | — |
| 8 | /superadmin/credits | ❌ TODO | — |
| 9 | /superadmin/revenue | ✅ superadmin-finance.js | Vorhanden |
| 10 | /superadmin/settings | ✅ superadmin-settings.js | Vorhanden |
| 11 | /superadmin/audit | ❌ TODO | — |
| 12 | /superadmin/affiliates | ❌ TODO | — |
| 13 | /superadmin/domains | ❌ TODO | — |
| 14 | /superadmin/compliance | ❌ TODO | — |

---

## 🟡 FEHLENDE FRONTEND-SEITEN — Kunden-Admin

| # | Seite | Status | Datei |
|---|-------|--------|-------|
| 15 | /admin/courses | ✅ admin-editors.js + admin-course-editor-v2.js | Vorhanden |
| 16 | /admin/webinars | ✅ admin-webinar-schedule.js + wizard | Vorhanden |
| 17 | /admin/vsls | ✅ In admin-editors.js | Vorhanden |
| 18 | /admin/analytics | ❌ TODO (API vorhanden) | — |
| 19 | /admin/domains | ❌ TODO (API vorhanden) | — |
| 20 | /admin/support | ✅ admin-support.js | Vorhanden |
| 21 | /admin/legal | ✅ admin-legal-wizard.js | Vorhanden |
| 22 | /admin/settings/digistore | ❌ TODO (Tab fehlt) | — |

---

## 🟡 FEHLENDE MEMBER-FRONTEND-SEITEN

| # | Seite | Status | Datei |
|---|-------|--------|-------|
| 23 | /webinars/{id} (Raum) | ✅ member-webinar-player.js | Vorhanden |
| 24 | /vsl/{id} (Viewer) | ✅ member-video-player.js | Vorhanden |
| 25 | /courses/{id} (Detail) | ✅ In member-pages.js | Vorhanden |
| 26 | /onboarding | ❌ TODO (API vorhanden) | — |
| 27 | /affiliate | ❌ TODO (API vorhanden) | — |
| 28 | /support/{id} (Detail) | ✅ member-support.js | Vorhanden |

---

## 🔵 FRONTEND-BUGS & VERBESSERUNGEN

| # | Bug | Status |
|---|-----|--------|
| 29 | Admin Dashboard — Falsches API-Mapping | ❌ TODO |
| 30 | Admin Members — Falsches Feld-Mapping (name vs first/last) | ❌ TODO |
| 31 | Register — first_name/last_name vs name Mismatch | ❌ TODO |
| 32 | Dark Mode — Flash (Inline-Script) | ✅ ERLEDIGT (app.php hat inline script im head) |

---

## 🟢 SERVER & DEPLOYMENT

| # | Aufgabe | Status |
|---|---------|--------|
| 33 | Stripe Setup (.env + Webhook) | ❌ TODO — Launch-Blocker |
| 34 | Digistore24 Setup (Produkte + IPN) | ❌ TODO — Launch-Blocker |
| 35 | Cronjobs einrichten (cron.sh) | ❌ TODO |
| 36 | SSL Wildcard | ✅ ERLEDIGT (acme.sh + Cloudflare) |
| 37 | Monitoring (UptimeRobot) | ❌ TODO |
| 38 | DB-Schema Anpassungen (name-Split) | ❌ TODO |

---

## 🔮 NACH LAUNCH (Phase 10+)

| # | Feature | Status |
|---|---------|--------|
| 39 | Remotion Video-Generierung | Geplant Q2 |
| 40 | AutoPilot Mode | Geplant Q3 |
| 41 | Buddy System | Geplant Q3 |
| 42 | Success Pattern Recognition | Geplant Q3 |
| 43 | Custom Skill Builder | ✅ ERLEDIGT (admin-skills.js, SkillController) |
| 44 | Voice-Clone & Voice-Input | Teilweise (ElevenLabs integriert) |
| 45 | Google TTS als 3. Provider | ✅ ERLEDIGT (TtsService mit Google) |
| 46 | Web Push VAPID Notifications | ❌ Dokumentiert, nicht implementiert |
| 47 | Admin Autoresponder (7 Provider) | ❌ Dokumentiert, nicht implementiert |
| 48 | **🤖 HeyGen LiveAvatar — KI-Coach-Klon (WOW-Feature)** | ❌ Geplant Q3/Q4 |

### #48 — HeyGen LiveAvatar KI-Coach-Klon — Detailbeschreibung

**Konzept:** Admin filmt sich einmal (~5 Min Video + 2 Min Stimme) → HeyGen klont Aussehen, Gestik, Mimik & Stimme komplett → Member kann per Knopfdruck einen echten Live-Video-Call mit dem KI-Klon des Coaches führen — 24/7, für alle Members gleichzeitig.

**Warum es ein Game Changer ist:**
- Kein einziger Konkurrent im DACH-Raum hat das (nicht Kajabi, nicht Mentortools, nicht FunnelCockpit)
- Coach ist skalierbar: 1 Aufnahme → 10.000 simultane "persönliche" Sessions
- Emotionale Bindung als Produkt — Members erleben ihren Coach als immer verfügbar
- Stärkstes Demo-Feature: Live zeigen = sofortiger Kaufentscheid

**Tech-Stack:**
```
HeyGen LiveAvatar API  (Aussehen + Stimik + Stimme — alles nativ in einem)
     ↓
WebRTC Video-Stream    (Live-Übertragung im Browser)
     ↓
RAG + Custom Skills    (Coach-Wissen + Coaching-Stil — bereits vorhanden)
     ↓
Glulando Frontend      (Video-Call-Fenster im Member-Dashboard)
```

**HeyGen Pricing:**
- API Pro: ~$99/Monat als Plattform-Basis
- LiveAvatar Streaming: $100 = 100 Credits = 500 Minuten (Custom SDK)
- Kosten pro Minute: ~€0,19 (HeyGen) + ~€0,04 (LLM) = ~€0,23/Min

**Glulando Credit-Modell:**
- 6 Credits/Minute für Member → €0,54/Min
- Marge: ~55% pro Minute
- 10-Min Session = 60 Credits = €5,40 für Member — akzeptabler Preis für "persönliches Coaching"

**Business Case:**
```
100 Members pro Admin × 1 Session/Woche (10 Min) × €0,30 Marge × 4 Wochen
= €720 Marge / Admin / Monat — nur aus diesem Feature
Bei 500 Admins = €360.000 Marge/Monat
```

**Einschränkung:** Custom Digital Twin via API aktuell nur für HeyGen Enterprise.
→ Phase 1: Stock-Avatare + echter ElevenLabs Voice-Clone (sofort möglich)
→ Phase 2: Eigener Avatar-Klon nach HeyGen Enterprise Deal / Alternativ-Anbieter (Tavus.io, D-ID)

**Umsetzungsaufwand:** ~10–14 Tage
```
HeyGen LiveAvatar SDK einbinden     2–3 Tage
WebRTC Video-Fenster Frontend       2–3 Tage
Credit-Abrechnung pro Minute        1 Tag
Avatar-Setup Wizard für Admin       2 Tage
Testing + Stabilität                2–3 Tage
```

**Admin-Setup Flow (geplant):**
1. "Klon dich" Button im Admin-Dashboard
2. Anleitung: 5 Min Video mit Handy aufnehmen
3. Upload → HeyGen verarbeitet (Minuten)
4. Stimme aufnehmen (2 Min, direkt im Browser)
5. Fertig → "Dein KI-Coach ist jetzt live"

---

## 📊 ZUSAMMENFASSUNG

| Kategorie | Gesamt | Erledigt | Offen | Priorität |
|-----------|--------|----------|-------|-----------|
| Auth-Fix (kritisch) | 1 | 0 | 1 | 🔴 Sofort |
| Frontend-Bugs (kritisch) | 4 | 1 | 3 | 🔴 Sofort |
| SuperAdmin-Seiten | 10 | 3 | 7 | 🟠 Vor Launch |
| KundenAdmin-Seiten | 8 | 5 | 3 | 🟡 Vor Launch |
| Member-Seiten | 6 | 4 | 2 | 🟡 Vor Launch |
| Server/Deployment | 6 | 1 | 5 | 🟢 Vor Launch |
| DB-Anpassungen | 3 | 0 | 3 | 🟠 Vor Launch |
| Nach Launch | 10 | 2 | 8 | 🔮 Q2-Q4 |
| **GESAMT** | **48** | **16** | **32** | |

**Fortschritt: ~33% der TODO-Items erledigt**

---

## 🏗️ EMPFOHLENE NÄCHSTE SCHRITTE

```
1. Auth-Fix (Token-Refresh Cookie)              → 30 Min
2. DB-Schema (name vs first_name)                → 15 Min
3. SuperAdmin Route-Absicherung                  → 15 Min
4. Admin Dashboard KPI-Fix                       → 15 Min
5. Stripe Setup (Launch-Blocker!)                → 1 Std Server
6. Digistore24 Setup (Launch-Blocker!)           → 30 Min Server
7. Cronjobs einrichten                           → 15 Min Server
8. Monitoring                                    → 15 Min
9. Fehlende SuperAdmin-Seiten (5 Stk)           → je 30 Min = 2.5 Std
10. Fehlende Admin-Seiten (3 Stk)               → je 30 Min = 1.5 Std
11. Member Onboarding + Affiliate               → 1.5 Std
12. Finaler Test                                 → 2 Std

Geschätzte Restzeit: ~10-12 Stunden
```

---

## 📁 AKTUELLE JS-DATEIEN (v101, 09.03.2026)

```
app.js, guest-mode.js, pages.js, registration-pages.js,
public-landing.js, public-legal.js, legal-footer.js,
member-pages.js, member-quiz.js, member-course-quiz-patch.js,
member-certificate.js, member-assets.js, member-support.js,
member-video-player.js, member-webinar-player.js,
missing-routes-patch.js, community-v2.js, chat-v2.js,
member-tool-chat.js, coaching-room.js,
admin-coaching-setup.js, admin-coaching-agent.js,
group-coaching-room.js, admin-editors.js, admin-ai-generator.js,
admin-course-editor-v2.js, admin-ai-integration.js,
admin-email-settings.js, admin-pages.js, admin-landing-pages.js,
admin-legal-wizard.js, admin-webinar-schedule.js,
admin-webinar-landing.js, admin-webinar-wizard.js,
admin-webinar-ai-btn.js, admin-landing-wizard.js,
admin-lp-builder-core.js, admin-lp-builder-sidebar.js,
admin-lp-builder-elements.js, admin-lp-builder-elements-v2.js,
admin-lp-builder-settings.js, admin-lp-builder-settings-v2.js,
admin-lp-builder-start.js, admin-lp-builder-page.js,
admin-lp-builder-credits.js,
admin-quizzes.js, admin-quiz-wizard.js, admin-certificate.js,
admin-contentflow.js, admin-skills.js,
admin-credit-packages.js, admin-credits.js,
admin-telephony.js, admin-integrations.js, admin-agent-tools.js,
admin-assets.js, admin-group-coaching.js, admin-rag.js,
admin-plan.js, admin-feature-pages.js, admin-gamification.js,
admin-booking.js, admin-stripe-products.js,
admin-product-catalog.js, admin-video-kurs.js,
admin-course-wizard.js, admin-tool-generator.js,
admin-notifications.js, admin-email-templates.js,
admin-onboarding-autoresponder.js, admin-patches.js,
admin-members-v2.js, settings-patches.js, sidebar-patches.js,
superadmin-core.js, superadmin-dashboard-v2.js,
superadmin-tenants.js, superadmin-finance.js,
superadmin-support.js, superadmin-settings.js,
superadmin-providers.js, superadmin-tutorial-videos.js,
admin-support.js
```

**Total: 76 JS-Dateien | Cache-Bust: v101 | Version: 3.17.0**
