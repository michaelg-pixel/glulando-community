# 🔧 GLULANDO — TODO-Liste
## Stand: 13. März 2026

> Ergebnis aus vollständigem Code-Review aller JS-Dateien, PHP-Controller und DB-Schema.

---

## ✅ ALLE FRONTEND-SEITEN IMPLEMENTIERT (58 Seiten)

### SuperAdmin (13 Seiten)
| Seite | Datei | Route |
|-------|-------|-------|
| Dashboard | superadmin-dashboard-v2.js | /superadmin |
| Kunden/Tenants | superadmin-tenants.js | /superadmin/tenants |
| WebApps | superadmin-tenants.js | /superadmin/webapps |
| Verträge | superadmin-finance.js | /superadmin/contracts |
| Revenue | superadmin-finance.js | /superadmin/revenue |
| Credits | superadmin-finance.js | /superadmin/credits |
| Support-Center | superadmin-support.js | /superadmin/support |
| Provider-Katalog | superadmin-providers.js | /superadmin/providers |
| Tutorial-Videos | superadmin-tutorial-videos.js | /superadmin/tutorial-videos |
| Settings | superadmin-settings.js | /superadmin/settings |
| Audit-Log | superadmin-settings.js | /superadmin/audit |
| Domains | superadmin-settings.js | /superadmin/domains |
| DSGVO/Compliance | superadmin-settings.js | /superadmin/compliance |

### Admin (26 Seiten)
| Seite | Datei | Route |
|-------|-------|-------|
| Dashboard | app.js | /admin |
| Members v2 | admin-members-v2.js | /admin/members |
| Kurse | admin-pages.js | /admin/courses |
| Kurs-Editor v2 | admin-course-editor-v2.js | (Modal) |
| Webinare | admin-pages.js | /admin/webinars |
| VSLs | admin-pages.js | /admin/vsls |
| Landing Pages | admin-pages.js | /admin/landing-pages |
| Analytics | admin-pages.js | /admin/analytics |
| Support | admin-pages.js | /admin/support |
| Domains | admin-pages.js | /admin/domains |
| Legal/DSGVO | admin-pages.js | /admin/legal |
| Settings (6 Tabs) | pages.js | /admin/settings |
| Booking/Termine | pages.js | /admin/booking |
| Credits & Marge | admin-credits.js | /admin/credits |
| Integrations | admin-integrations.js | /admin/integrations |
| Agent-Tools | admin-agent-tools.js | /admin/agent-tools |
| RAG/Wissensdatenbank | admin-rag.js | /admin/rag |
| Skills | admin-skills.js | /admin/skills |
| Gamification | admin-feature-pages.js | /admin/gamification |
| ContentFlow | admin-contentflow.js | /admin/content |
| Group-Coaching | admin-group-coaching.js | /admin/group-coaching |
| 1:1 Coaching | admin-coaching-setup.js | /admin/coaching |
| Plan & Upgrade | admin-plan.js | /admin/upgrade |
| Quizzes | admin-quizzes.js | /admin/quizzes |
| Stripe Products | admin-stripe-products.js | /admin/stripe-products |
| Assets | admin-assets.js | /admin/assets |

### Member (17 Seiten)
| Seite | Datei | Route |
|-------|-------|-------|
| Dashboard | app.js | /dashboard |
| KI-Chat v2 | chat-v2.js | /chat |
| Community Feed | community-v2.js | /feed |
| Kurse (Übersicht) | missing-routes-patch.js | /courses |
| Kurs-Detail | member-pages.js | /courses/:id |
| Webinare (Liste) | missing-routes-patch.js | /webinars |
| Webinar-Raum | member-pages.js | /webinars/:id |
| Credits | app.js | /credits |
| Support (Liste) | app.js | /support |
| Support-Detail | member-pages.js | /support/:id |
| Onboarding | member-pages.js | /onboarding |
| Affiliate | member-pages.js | /affiliate |
| Profil | missing-routes-patch.js | /profile |
| ContentFlow | app.js | /content |
| SmartCRM | app.js | /crm |
| Booking | pages.js | /booking |
| Assets | member-assets.js | /assets |

### Public (2 Seiten)
| Seite | Datei | Route |
|-------|-------|-------|
| Booking (öffentlich) | pages.js | /booking/:slug |
| VSL-Viewer | member-pages.js | /vsl/:id |

---

## ✅ ALLE BACKEND-CONTROLLER VORHANDEN (44 Controller)

AddOnController, AdminController, AdminSettingsExtraController, AffiliateController, AgentToolController, ApiIntegrationController, AssetController, AuthController, BillingController, BookingCheckoutController, BookingController, BookingPaymentController, ChatController, CoachingAgentController, CoachingController, CommentController, ComplianceController, ContentGeneratorController, CourseController, CourseGeneratorController, CreditCalcController, CreditController, CreditSettingsController, CustomDomainController, CustomerAdminController, FeatureController, GamificationController, GroupCoachingController, LandingPageController, LikeController, MemberDetailController, NotificationController, OnboardingController, PlanController, PostController, QuizController, RagController, SkillController, StripeProductController, SuperAdminController, SupportController, TutorialVideoController, UploadController, UserController, VslController, WebAppController, WebinarController

---

## ✅ AUTH & DB-SCHEMA KORREKT

- Token-Refresh: Dual-Auth (Cookie + Body Fallback) ✅
- Auto-Refresh Timer: 14 Min vor Ablauf ✅
- users-Tabelle: name, first_name, last_name alle vorhanden ✅
- SuperAdmin Sidebar: Eigene Sektion mit allen Links ✅

---

## ✅ RAG-INTEGRATION IM WEBINAR-WIZARD — BEREITS FERTIG

> Analyse vom 11. März 2026 — `WebinarWizardController.php` v2.1

Der `WebinarWizardController` hat **vollständige RAG-Integration** bereits eingebaut:

```
getRagContext() wird aufgerufen in:
├── handleTopic()        → Themenvorschläge aus Admin-Wissen
├── handleAudience()     → Zielgruppen-Kontext
├── generateOutline()    → Gliederung mit Fachwissen anreichern
├── generateConversion() → CTA/Chat-Texte nischenspezifisch
└── applyOutlineEdit()   → Edits mit Kontext verbessern
```

**Was das bedeutet:** Wenn ein Admin Webinar-Templates, Skripte oder Fachwissen
ins RAG (`/admin/rag`) hochlädt, nutzt der Wizard das **automatisch und ohne
weitere Änderungen**. Die KI erwähnt die Wissensdatenbank nicht explizit —
die Vorschläge werden einfach präziser und nischenspezifischer.

**Empfohlene RAG-Upload-Formate für beste Ergebnisse:**
```
webinar_template_[name].txt    → Bewährte Webinar-Struktur/Skript
vsl_script_[produkt].txt       → VSL-Skript als Vorlage
zielgruppe_[nische].txt        → Personas, Schmerzpunkte, Sprache
angebot_[produkt].txt          → Produkt-Details, USPs, Preise
```

---

## 🔴 OFFEN — Server-Konfiguration (vor Launch)

### S1. Stripe Setup (~30 Min)
- [ ] `STRIPE_SECRET_KEY` in `.env` eintragen
- [ ] `STRIPE_PUBLISHABLE_KEY` in `.env` eintragen
- [ ] `STRIPE_WEBHOOK_SECRET` in `.env` eintragen
- [ ] Webhook URL in Stripe Dashboard registrieren: `https://glulando.de/api/webhooks/stripe`
- [ ] Events aktivieren: `checkout.session.completed`, `customer.subscription.*`, `invoice.payment_failed`

### S2. Digistore24 IPN (~15 Min)
- [ ] IPN-URL in Digistore24 eintragen: `https://glulando.de/api/webhooks/digistore24`
- [ ] Test-IPN senden und verifizieren

### S3. Cronjobs einrichten (~45 Min)
- [ ] Tägliche Nurture-E-Mails
- [ ] Credit-Warnungen (Balance < Threshold)
- [ ] Stündliche Booking-Reminder
- [ ] Wöchentliche Subscription-Checks
- [ ] Automatisierte MySQL-Backups (`mysqldump`)

### S4. Monitoring (~15 Min)
- [ ] UptimeRobot: `https://glulando.de/api/health`
- [ ] UptimeRobot: `https://bridge.glulando.de/health`
- [ ] PHP Error-Log Pfad verifizieren
- [ ] `APP_DEBUG=false` in Produktion

### S5. Finaler Deployment-Test (~2 Std)
- [ ] Auth-Flows: Register, Login, Refresh, Forgot, Reset
- [ ] Admin-Signup mit neuer Subdomain
- [ ] Wildcard-SSL auf neuer Subdomain verifizieren
- [ ] Credit-Kauf: Stripe Checkout → Webhook → Balance
- [ ] Kurs-Zugang nach Kauf
- [ ] E-Mail-Versand (Welcome, Reset, Reminder)
- [ ] Impersonierung testen
- [ ] Mobile Responsiveness prüfen

---

## 🟡 OFFEN — Webinar KI-Funnel (4-Seiten-Wizard)

> Analyse vom 11. März 2026 — nach Code-Review aller Webinar-Dateien.
> Ziel: Nach KI-Webinar-Erstellung automatisch 4 Seiten im Page Builder generieren
> (Anmeldung, Webinar-Raum, Replay, Dankeseite) — alle mit Video vorbelegt.

### Was bereits existiert (nicht neu bauen!)
- `webinars`-Tabelle: vollständig inkl. video_url, slug, landing_config usw. ✅
- `webinar_registrations`: optin_token, confirmed, confirmed_at → Double Opt-in ready ✅
- `WebinarWizardController.php` + `admin-webinar-wizard.js`: KI-Chat-Wizard fertig ✅
- `WebinarLandingGeneratorController.php`: KI generiert Headline, Benefits, Testimonials ✅
- `admin-webinar-landing.js`: Landing-Tab im Webinar-Editor komplett ✅
- `landing_pages`-Tabelle: hat `linked_webinar_id` Spalte ✅
- `VideoRenderService.php`: Render-Service vorhanden ✅
- `member-webinar-player.js`: Webinar-Raum-Player fertig ✅

### W1. `_createWebinar()` in `admin-webinar-wizard.js` anpassen
**Datei:** `public/assets/js/admin-webinar-wizard.js`
- Aktuell: Nach Erstellung → `Router.navigate('/admin/webinars')`
- Neu: Nach Erstellung → öffnet 4-Seiten-Wizard mit webinar_id + video_url

### W2. Neue Datei `admin-webinar-4pages.js` erstellen (~280 Zeilen)
4 Seiten: Anmeldung (`optin`), Webinar-Raum (`webinar_room`), Replay (`replay`), Dankeseite (`thankyou`) — alle mit Video-Element vorbelegt.

### W3. DB-Migration: `page_type` ENUM erweitern
```sql
ALTER TABLE landing_pages
  MODIFY COLUMN page_type
    ENUM('salespage','optin','thankyou','vsl_page','funnel','custom','webinar_room','replay')
    NOT NULL DEFAULT 'custom';
```

### W4. `LandingPageBuilderController.php` erweitern
Parameter `webinar_id` annehmen, Video-URL automatisch einsetzen, `linked_webinar_id` speichern.

### W5. Video-Pipeline Verknüpfung prüfen
Nach Render: `video_url` muss in `webinars.video_url` landen und an 4-Seiten-Wizard weitergegeben werden.

**Reihenfolge:** W3 → W2 → W1 → W4 → W5 | **Aufwand: ~4 Stunden**

---

## 🟡 OFFEN — Webinar Credit-Kalkulation

> Ergänzt am 13. März 2026
> Ziel: Transparentes Credit-Modell für KI-Webinar-Erstellung

### Wann Credits anfallen

```
PHASE 1 — Generierung (einmalig, beim Erstellen)
├── Skript + Outline generieren (Claude API)     → ~5 Credits
├── TTS pro Folie (Cartesia/OpenAI/Google/11Labs) → ~1-2 Credits/Min
└── Slide-Bilder generieren (fal.ai)              → ~1 Credit/Slide

PHASE 2 — Bearbeiten (KOSTENLOS)
├── Folien umsortieren                            → 0 Credits
├── Text bearbeiten                                → 0 Credits
├── Eigene Bilder/Videos einfügen                  → 0 Credits
└── Folien löschen/hinzufügen (ohne TTS)           → 0 Credits

PHASE 3 — Neu-Generierung (nur bei Bedarf, pro Folie)
├── Einzelne Folie neu mit TTS                     → ~3-5 Credits
├── Einzelne Folie neues Bild (fal.ai)             → ~1 Credit
└── Komplett neu rendern (vermeiden!)               → voller Preis

PHASE 4 — Publizieren
├── Webinar veröffentlichen                        → ~2 Credits
└── 4 Funnel-Seiten generieren                     → ~5 Credits
```

### Kalkulation nach Dauer

| Dauer | Folien | TTS | Bilder | Skript | Publish | Gesamt |
|-------|--------|-----|--------|--------|---------|--------|
| 30 Min | ~20 | ~30 Cr | ~20 Cr | 5 Cr | 7 Cr | **~62 Credits** |
| 45 Min | ~30 | ~45 Cr | ~30 Cr | 5 Cr | 7 Cr | **~87 Credits** |
| 60 Min | ~40 | ~60 Cr | ~40 Cr | 5 Cr | 7 Cr | **~112 Credits** |
| 90 Min | ~60 | ~90 Cr | ~60 Cr | 5 Cr | 7 Cr | **~162 Credits** |

### Prinzip: Bearbeiten ist gratis, Generieren kostet

- Der Admin kann nach der KI-Erstellung beliebig lang am Webinar arbeiten
- Credits fallen erst an, wenn KI-Dienste genutzt werden (TTS, Bildgenerierung)
- Reihenfolge ändern, Texte editieren, eigene Medien einfügen = immer 0 Credits
- Erst beim Publizieren oder Neu-Generieren einzelner Folien werden Credits fällig

### Umsetzung
- [ ] Credit-Abzug in `WebinarWizardController::create()` für Phase 1
- [ ] Credit-Abzug in Slide-Replace-Endpoint für Phase 3
- [ ] Credit-Abzug in Publish-Endpoint für Phase 4
- [ ] Credit-Vorschau im Wizard anzeigen ("Dieses Webinar kostet ca. X Credits")
- [ ] In CREDITS.md dokumentieren

---

## 🟡 OFFEN — Webinar Folien-Editor (Variante A — erweitert)

> Erstellt 11. März 2026, erweitert 13. März 2026
> Ziel: Admin kann einzelne Folien einsehen, bearbeiten, ersetzen UND
> eigene Folien (Bilder, Videos) einfügen + Reihenfolge per Drag & Drop ändern.

### Warum nötig
Das KI-Webinar rendert als MP4. Wenn einzelne Folien inhaltlich nicht passen,
gibt es ohne dieses Feature nur die teure Option: alles neu generieren.
Der Folien-Editor ermöglicht chirurgischen Eingriff + Hybrid-Webinare
(KI-Folien + eigene Kamera-Clips gemischt).

### F1. Neue DB-Tabelle `webinar_slides`
```sql
CREATE TABLE webinar_slides (
    id               BIGINT PRIMARY KEY AUTO_INCREMENT,
    webinar_id       BIGINT NOT NULL,
    webapp_id        BIGINT NOT NULL,
    slide_index      INT NOT NULL,
    slide_type       ENUM('ai_generated','custom_image','custom_video') DEFAULT 'ai_generated',
    title            VARCHAR(255),
    body_text        TEXT,
    image_url        VARCHAR(500),
    video_url        VARCHAR(500),
    audio_url        VARCHAR(500),
    duration_seconds INT DEFAULT 30,
    status           ENUM('ok','replaced','pending','new') DEFAULT 'ok',
    created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_webinar (webinar_id)
);
```

### F2. Render-Pipeline erweitern
**Datei:** `VideoRenderService.php` (+ `WebinarWizardController.php`)
- Vor dem FFmpeg-Render: jede Folie als Zeile in `webinar_slides` speichern
- Felder: title, body_text, image_url, audio_url, duration_seconds
- slide_type = 'ai_generated' für KI-Folien

### F3. Folien-Galerie im Admin-Editor
**Datei:** neue JS-Datei `admin-webinar-slides.js` (~280 Zeilen)
- Tab "Folien" im `openWebinarEditor()` Modal
- Zeigt alle Folien als Grid: Vorschau-Bild + Titel + Dauer + Status-Badge
- Drag & Drop zum Umsortieren (slide_index aktualisieren)
- Pro Folie 3 Aktionen:
  - `[▶ Vorschau]` — Bild/Video + Audio abspielen
  - `[✏️ Bearbeiten]` — Text ändern (gratis, kein TTS)
  - `[🔄 Neu generieren]` — TTS + Bild neu (kostet Credits)

### F4. Eigene Folien einfügen (NEU — 13.03.2026)
Im Folien-Grid: Button `[+ Eigene Folie]` zwischen beliebigen Folien
3 Optionen im Insert-Modal:
```
┌─────────────────────────────────────┐
│  Eigene Folie einfügen              │
│                                     │
│  [🖼️ Bild hochladen]               │
│     → JPG/PNG, wird als Standbild   │
│       mit einstellbarer Dauer       │
│       eingefügt (10-120 Sek.)       │
│                                     │
│  [🎬 Video einfügen]               │
│     → YouTube, Bunny, MP4-URL       │
│       Dauer wird automatisch        │
│       erkannt oder manuell gesetzt  │
│                                     │
│  [📝 Textfolie (ohne KI)]          │
│     → Titel + Text manuell tippen   │
│       Bild wird einfarbig generiert │
│       Kein TTS = 0 Credits          │
│                                     │
└─────────────────────────────────────┘
```
- slide_type = 'custom_image' oder 'custom_video'
- Eigene Folien kosten 0 Credits (kein KI-Dienst nötig)
- Optional: TTS für Textfolie nachträglich generieren (dann Credits)

### F5. "Folie ersetzen" Flow
```
Admin klickt "Neu generieren" auf Folie 3
    ↓
Modal: KI schlägt neuen Text vor (basierend auf Titel + RAG-Kontext)
    ↓
Admin bestätigt / bearbeitet Text
    ↓
POST /api/v1/admin/webinars/{id}/slides/{slide_id}/replace
    → TTS: nur dieses Audio-Segment neu generieren
    → Slide-Bild neu generieren (fal.ai)
    → webinar_slides.status = 'replaced'
    ↓
Fertig — kein Komplett-Neurender nötig (spart ~30 Credits)
```

### F6. Neue API-Endpunkte
```
GET    /api/v1/admin/webinars/{id}/slides          → Alle Folien laden
POST   /api/v1/admin/webinars/{id}/slides           → Eigene Folie einfügen
PUT    /api/v1/admin/webinars/{id}/slides/{sid}      → Folie bearbeiten (Text, gratis)
POST   /api/v1/admin/webinars/{id}/slides/{sid}/regen → Folie neu generieren (Credits)
DELETE /api/v1/admin/webinars/{id}/slides/{sid}      → Folie löschen
PUT    /api/v1/admin/webinars/{id}/slides/reorder    → Reihenfolge ändern (D&D)
POST   /api/v1/admin/webinars/{id}/render            → Finales Video rendern
```

### F7. 90-Minuten-Webinare
- Wizard fragt bereits Dauer (30/45/60/90 Min)
- `slides_count` im Outline-Prompt: 90 Min → ~60 Folien
- TTS wird pro Folie einzeln generiert → skaliert linear
- Kein hartes Limit — Admin entscheidet (max empfohlen: 120 Min)
- Credit-Vorschau im Wizard passt sich dynamisch an Dauer an

### Reihenfolge der Umsetzung
1. F1 — DB-Tabelle erstellen (5 Min)
2. F2 — Render-Pipeline erweitern (~2h)
3. F3 — Folien-Galerie UI (~2h)
4. F4 — Eigene Folien einfügen (~2h)
5. F5/F6 — Ersetzen-Flow + API (~3h)
6. F7 — 90-Min-Support (Prompt anpassen, ~30 Min)

**Aufwand gesamt: ~10 Stunden | Priorität: Nach Launch (Q2 2026)**

---

## 🟢 NACH LAUNCH (Q2-Q3 2026)

| Feature | Quelle |
|---------|--------|
| Webinar Folien-Editor (Variante A erweitert) | TODO F1-F7 oben |
| Webinar Credit-Kalkulation | TODO oben |
| Admin Onboarding (Plattform-Tour + Quick-Start) | ADMIN_QUICKSTART.md |
| Push Notifications (Web-Push + Service Worker) | Phase 1 geplant |
| Remotion Video-Generierung | REMOTION.md |
| AutoPilot Mode (30-Tage KI-Business-Builder) | AUTO_PILOT_MODE.md |
| Buddy System (KI-Matching) | BUDDY_SYSTEM.md |
| Success Pattern Recognition | SUCCESS_PATTERN_RECOGNITION.md |
| Custom Skill Builder (Chat-Interview) | CUSTOM_SKILL_BUILDER.md |
| Voice-Clone & Voice-Input (ElevenLabs) | Backlog |
| Google TTS als 3. Voice-Provider | Backlog |

---

## 📊 ZUSAMMENFASSUNG

| Kategorie | Status |
|-----------|--------|
| Frontend-Seiten (58) | ✅ 100% fertig |
| Backend-Controller (44) | ✅ 100% fertig |
| Auth & DB-Schema | ✅ Korrekt |
| RAG-Integration im Webinar-Wizard | ✅ Bereits fertig (v2.1) |
| Server-Konfiguration (5 Tasks) | 🔴 ~4 Std offen |
| Webinar KI-Funnel (4-Seiten-Wizard) | 🟡 ~4 Std offen |
| Webinar Credit-Kalkulation | 🟡 Konzept fertig, Umsetzung offen |
| Webinar Folien-Editor (erweitert) | 🟡 ~10 Std — Q2 2026 |
| Post-Launch Features (11) | 🟢 Q2-Q3 2026 |

**Plattform-Completion: ~93%**
**Verbleibende Arbeit bis Launch: ~8 Stunden (Server-Config + Webinar-Wizard)**
