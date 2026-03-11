# 🔧 GLULANDO — TODO-Liste
## Stand: 06. März 2026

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
- `webinars`-Tabelle: vollständig — video_url, slug, landing_config, thank_you_config,
  fake_viewer_count, cta_timestamp, countdown_expires_at, scarcity_text, seats usw. ✅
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
- Übergabe: `{ webinar_id, video_url, title, slug }` an neuen Wizard

### W2. Neue Datei `admin-webinar-4pages.js` erstellen (~280 Zeilen)
**Zweck:** Wizard der nach Webinar-Erstellung die 4 Seiten generiert und im Page Builder öffnet.

```
Wizard-Flow:
1. Overlay öffnet sich: "Dein Webinar-Video ist fertig! Jetzt die 4 Seiten erstellen."
2. KI generiert automatisch Texte für alle 4 Seiten (1 API-Call)
3. Fortschrittsanzeige: "Anmeldung... Webinar-Raum... Replay... Dankeseite..."
4. 4x POST /api/v1/admin/landing-pages → erstellt Einträge in landing_pages-Tabelle
   - Jede Seite bekommt: linked_webinar_id, video_url als eingebettetes Element
5. Fertig-Screen: Links zu allen 4 Seiten + "Seiten bearbeiten" Buttons
```

**4 Seiten die erstellt werden:**

| # | Typ | page_type | Was die KI befüllt |
|---|-----|-----------|-------------------|
| 1 | Anmeldung | `optin` | Headline, Benefits, Opt-in-Formular, Countdown bis Start |
| 2 | Webinar-Raum | `webinar_room` (neu) | LIVE-Badge, Video-Element, Chat-Hinweis, CTA-Info |
| 3 | Replay | `replay` (neu) | "Du hast es verpasst"-Text, Video-Element, Countdown-Ablauf |
| 4 | Dankeseite | `thankyou` | Bestätigung, Termin eintragen, Vorfreude-Text |

**Video wird in Seiten 2 + 3 als Page-Builder-Video-Element eingesetzt:**
```json
{ "type": "video", "video_url": "<webinar_video_url>", "gating_enabled": false }
```

### W3. DB-Migration: `page_type` ENUM erweitern
**Datei:** neue Migration `migrations/2026_03_11_webinar_page_types.sql`

```sql
ALTER TABLE landing_pages
  MODIFY COLUMN page_type
    ENUM('salespage','optin','thankyou','vsl_page','funnel','custom','webinar_room','replay')
    NOT NULL DEFAULT 'custom';
```

### W4. `LandingPageBuilderController.php` erweitern
**Datei:** `src/controllers/LandingPageBuilderController.php`
- Neuen Parameter `webinar_id` beim Erstellen einer Seite annehmen
- Video-URL aus `webinars.video_url` automatisch in `page_data` einsetzen
- `linked_webinar_id` in `landing_pages` speichern

### W5. Video-Pipeline Verknüpfung prüfen
**Betrifft:** `VideoRenderService.php` + `WebinarWizardController.php`
- Nach erfolgreichem Render: `video_url` muss in `webinars.video_url` landen
- Dieser Wert wird dann automatisch an den 4-Seiten-Wizard weitergegeben
- Falls Pipeline noch nicht durchgängig: `WebinarWizardController::create()` prüfen ob `video_url` zurückgegeben wird

### Reihenfolge der Umsetzung
1. W3 — DB-Migration (5 Min, kein Risiko)
2. W2 — `admin-webinar-4pages.js` neu erstellen (~2h)
3. W1 — `_createWebinar()` anpassen (~30 Min)
4. W4 — Controller erweitern (~1h)
5. W5 — Pipeline-Test (~30 Min)

**Geschätzter Aufwand gesamt: ~4 Stunden**

---

## 🟢 NACH LAUNCH (Q2-Q3 2026)

| Feature | Quelle |
|---------|--------|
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
| Server-Konfiguration (5 Tasks) | 🔴 ~4 Std offen |
| Webinar KI-Funnel (4-Seiten-Wizard) | 🟡 ~4 Std offen |
| Post-Launch Features (9) | 🟢 Q2-Q3 2026 |

**Plattform-Completion: ~94%**
**Verbleibende Arbeit bis Launch: ~8 Stunden (Server-Config + Webinar-Wizard)**
