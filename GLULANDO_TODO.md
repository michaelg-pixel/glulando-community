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
| Post-Launch Features (9) | 🟢 Q2-Q3 2026 |

**Plattform-Completion: ~96%**
**Verbleibende Arbeit bis Launch: ~4 Stunden (nur Server-Config)**
