# 🔧 GLULANDO — Vollständige TODO-Liste
## Stand: 09. März 2026

> Dieses Dokument listet ALLE offenen Punkte auf, die vor und nach dem Launch noch umgesetzt werden müssen.
> Letztes Update: Avatar Stack (MuseTalk + RunPod) dokumentiert.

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

| # | Feature | Status | Priorität |
|---|---------|--------|-----------|
| 39 | Remotion Video-Generierung | Geplant Q2 | 🔮 |
| 40 | AutoPilot Mode | Geplant Q3 | 🔮 |
| 41 | Buddy System | Geplant Q3 | 🔮 |
| 42 | Success Pattern Recognition | Geplant Q3 | 🔮 |
| 43 | Custom Skill Builder | ✅ ERLEDIGT | — |
| 44 | Voice-Clone & Voice-Input | Teilweise (ElevenLabs integriert) | 🔮 |
| 45 | Google TTS als 3. Provider | ✅ ERLEDIGT | — |
| 46 | Web Push VAPID Notifications | ❌ Dokumentiert, nicht implementiert | 🔮 |
| 47 | Admin Autoresponder (7 Provider) | ❌ Dokumentiert, nicht implementiert | 🔮 |
| 48 | **🤖 Avatar-Videos (MuseTalk + RunPod)** | ❌ Geplant Q3 | 🔥 |
| 49 | **🎥 Live Avatar 1:1 (Tavus CVI)** | ❌ Geplant Q4 | 🔥 |

---

### #48 — Avatar-Video Pipeline (MuseTalk + RunPod) — Detailbeschreibung

**Vollständige Dokumentation:** `docs/AVATAR_STACK.md`

**Konzept:**
Admin nimmt einmalig Foto + 2 Min Stimme auf → ElevenLabs klont Stimme →
Admin tippt Skript → ElevenLabs generiert Audio → MuseTalk rendert Avatar-Video →
Video auf Bunny.net → Members schauen im Gruppencoaching / Kurs / Webinar.

**Warum Self-Hosted statt HeyGen/Tavus:**
- HeyGen: ~€60 pro 60-Min Video ❌
- Self-Hosted MuseTalk: ~€0,80 pro 60-Min Video ✅
- Ersparnis: 97% günstiger
- Unbegrenzte Admins — kein Pro-User-Limit
- DSGVO: Rohdaten sofort nach Rendering gelöscht

**Tech-Stack:**
```
ElevenLabs (bereits integriert) → Audio mit Coach-Stimme
MuseTalk (MIT-Lizenz, kostenlos) → Lip-Sync Video
RunPod Serverless → GPU-Rendering (pay-per-render, ~€0,25/Video)
Bunny.net (bereits integriert) → Video-Hosting
```

**DSGVO-Umsetzung:**
- Foto + Audio temporär auf Hostinger → sofort nach Senden löschen (`unlink()`)
- RunPod: Job nach Rendering löschen (`deleteJob()`)
- Einwilligung des Admins beim Setup (Consent-Checkbox)
- DPA mit RunPod abschließen (einmalig)
- Ab Phase 2: Hetzner GPU (Deutschland) → 100% EU, kein DPA nötig

**Glulando Credit-Modell:**
- 50 Credits pro 60-Min Video → €4,50 für Admin
- Kosten: ~€0,80
- Marge: ~82% 🔥

**Use Cases:**
1. Videokurs-Lektionen mit Coach-Avatar
2. Evergreen Webinare mit Avatar
3. Gruppencoaching-Videos + KI-Textchat
4. VSL-Videos mit Coach-Gesicht

**Umsetzungsaufwand:** ~4 Wochen
```
Woche 1: RunPod Account + MuseTalk Serverless Endpoint
Woche 2: AvatarRenderService.php (ElevenLabs → MuseTalk → Bunny)
          DSGVO-Löschlogik (unlink + deleteJob)
Woche 3: Admin-UI (Foto-Upload, Stimme aufnehmen, Skript, Consent)
Woche 4: Credit-Abrechnung + Testing + Qualitätsprüfung
```

**DB-Änderungen:**
```sql
ALTER TABLE webapps ADD COLUMN avatar_photo_url VARCHAR(500) NULL;
ALTER TABLE webapps ADD COLUMN avatar_voice_id VARCHAR(100) NULL;
ALTER TABLE webapps ADD COLUMN avatar_consent TINYINT(1) DEFAULT 0;
ALTER TABLE webapps ADD COLUMN avatar_consent_at TIMESTAMP NULL;

CREATE TABLE avatar_videos (
    id          BIGINT PRIMARY KEY AUTO_INCREMENT,
    webapp_id   BIGINT NOT NULL,
    title       VARCHAR(255) NOT NULL,
    video_url   VARCHAR(500) NOT NULL,
    duration    INT NOT NULL,
    type        ENUM('course','webinar','coaching','vsl') NOT NULL,
    credits_used INT DEFAULT 0,
    created_at  TIMESTAMP DEFAULT NOW()
);
```

---

### #49 — Live Avatar 1:1 (Tavus CVI) — Detailbeschreibung

**Konzept:** Member startet Live-Video-Session mit dem geklonten KI-Coach-Avatar.
Echtzeit-Dialog, Coach-Stimme, Coach-Gesicht — 24/7 verfügbar.

**Nur für 1:1 — nicht für Gruppencoaching** (zu teuer für Gruppen).

**Tech-Stack:**
```
Tavus CVI API → Echtzeit WebRTC Video-Stream
RAG + Custom Skills (bereits vorhanden) → Antwort-Logik
ElevenLabs Voice (bereits vorhanden) → Stimme
```

**Kosten:**
- Tavus Starter: $59/Monat für 100 Minuten CVI
- Overage: ~$0,32/Minute
- Glulando berechnet: 6 Credits/Minute = €0,54
- Marge: ~55%

**60-Min 1:1 Session für Member: ~€43–54 (vs. echter Coach €100–300)**

**Umsetzungsaufwand:** ~10–14 Tage nach Avatar-Stack (Phase 1) fertig.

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
| Nach Launch | 11 | 2 | 9 | 🔮 Q2-Q4 |
| **GESAMT** | **49** | **17** | **32** | |

**Fortschritt: ~35% der TODO-Items erledigt**

---

## 🏗️ EMPFOHLENE NÄCHSTE SCHRITTE

```
1. Auth-Fix (Token-Refresh Cookie)              → 30 Min
2. DB-Schema (name vs first_name)               → 15 Min
3. SuperAdmin Route-Absicherung                 → 15 Min
4. Admin Dashboard KPI-Fix                      → 15 Min
5. Stripe Setup (Launch-Blocker!)               → 1 Std Server
6. Digistore24 Setup (Launch-Blocker!)          → 30 Min Server
7. Cronjobs einrichten                          → 15 Min Server
8. Monitoring                                   → 15 Min
9. Fehlende SuperAdmin-Seiten (5 Stk)          → je 30 Min = 2.5 Std
10. Fehlende Admin-Seiten (3 Stk)              → je 30 Min = 1.5 Std
11. Member Onboarding + Affiliate              → 1.5 Std
12. Finaler Test                                → 2 Std

Geschätzte Restzeit bis Launch: ~10-12 Stunden
Nach Launch: Avatar Stack (Q3) → Live Avatar (Q4)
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
