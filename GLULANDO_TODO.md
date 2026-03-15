# 🔧 GLULANDO — TODO-Liste
## Stand: 15. März 2026 (aktualisiert nach Mobile-Optimierung + Coaching-Pricing Session)

> Ergebnis aus Session-Protokollen 11.–15. März 2026

---

## ✅ ALLE FRONTEND-SEITEN IMPLEMENTIERT (65+ Seiten)

### SuperAdmin (17), Admin (28), Member (18), Public (2)
→ Inkl. neue Seiten vom 14.–15. März: Analytics, Credits-Übersicht, Affiliates, Compliance, Credit-Costs

---

## ✅ ALLE BACKEND-CONTROLLER VORHANDEN (55+ Controller)

Inkl. neu am 15. März: CoachingCheckoutController, CommunityAiController,
MemberEngagementController, MemberDetailController, AdminMemberExtController

---

## ✅ SUPERADMIN-AUDIT — KOMPLETT (15. März 2026)

| # | Item | Datei | Status |
|---|------|-------|--------|
| 1 | PLANS-Config (3 Pläne, korrekte Preise) | `superadmin-core.js` | ✅ |
| 2 | Sidebar komplett (6 Kategorien, 17+ Seiten) | `sidebar-patches.js` | ✅ |
| 3 | Credit-Kosten-Konfigurator | `superadmin-credit-costs.js` | ✅ |
| 4 | Member /credits Seite | `credits-patch.js` | ✅ |
| 5 | Kunden-Anlegen-Modal (PLANS dynamisch) | `superadmin-tenants.js` | ✅ |
| 6 | Support-Center responsive | `superadmin-support.js` | ✅ |
| 7 | Provider-Katalog "Neu anlegen" | `superadmin-providers.js` | ✅ |
| 8 | Registrierungs-Flow + Stripe Checkout | `registration-pages.js` | ✅ |
| 9 | Settings Plan-Tabelle korrigiert | `superadmin-settings.js` | ✅ |
| 10 | Affiliates-Seite | `superadmin-affiliates.js` | ✅ |
| 11 | DSGVO/Compliance-Seite | `superadmin-compliance.js` | ✅ |
| 12 | Admin Credits-Übersicht + Stripe-Nachkauf | `admin-credits-overview.js` | ✅ |

---

## ✅ COMMUNITY FEED — v1.7 (15. März 2026)

- [x] `reaction_type` Spalte auf `likes` Tabelle (Migration live)
- [x] Spracheingabe im Feed + Kommentare (`community-voice.js`)
- [x] Pausen-tolerant (3.5s Timeout, kein vorzeitiges Abbrechen)
- [x] Bookmarks: Toggle + eigene `/feed/bookmarks` Seite
- [x] Edit/Delete-Berechtigungen (nur eigene Posts, Admin darf alle löschen)
- [x] KI-Kommentar-Agent mit RAG + Produktempfehlungen
- [x] Video-Upload im Feed (Admin, max 50MB, 3 Credits)

---

## ✅ COMMUNITY KALENDER — v2.1 (15. März 2026)

- [x] Spracheingabe im Post-Modal (Mikrofon-Button neben Textarea)
- [x] Mobile-optimiert: Kalender-Grid responsive, Modal fullscreen auf Mobile
- [x] Recurring Posts, Best-Time-Analyse, Feed-Vorschau, Video-Upload

---

## ✅ MEMBER DASHBOARD — v2.2 (15. März 2026)

- [x] Widget-Boxen klickbar → direkte Links in Abteilungen (Kurse, Feed, Credits etc.)
- [x] Besseres Light/Dark-Mode Design (subtile Farb-Akzente, Hover-Effekte)
- [x] Tagesplan sendet `no_save: true` (keine Spam-Nachrichten im Chat)
- [x] Minimale Member-Sidebar (`member-sidebar-minimal.js`): nur 4 Basis-Items sichtbar (Dashboard, KI-Coach, Community, Kurse), Rest progressiv freigeschaltet

---

## ✅ ADMIN INTEGRATIONS — Rollen-Trennung (15. März 2026)

- [x] Admins sehen nur "💳 Payment" Tab (Stripe, Digistore24, Produkt-Mappings)
- [x] SuperAdmin sieht alle 4 Tabs (KI-Provider, Katalog, Agent-Tools, Payment)
- [x] Mobile-optimiert: Card-Layouts mit `.int-card-row` / `.int-card-actions`

---

## ✅ ADMIN ANALYTICS — NEU (15. März 2026)

- [x] 4 KPI-Karten (Mitglieder, Posts, Chat, Credits)
- [x] 3 Line-Charts (Canvas, HiDPI, Dark Mode)
- [x] Credit-Verbrauch Balkendiagramm (Top 10 Features)
- [x] Kurs-Fortschritt Progress-Bars
- [x] Mobile-optimiert, keine externe Library

---

## ✅ GRUPPEN-COACHING PRICING — NEU (15. März 2026)

- [x] Admin kann Sessions kostenlos, via Stripe oder Digistore24 verkaufen
- [x] Pricing-UI im Erstellformular (3 Karten: 🆓 / 💳 / 🛒)
- [x] `CoachingCheckoutController.php` — Stripe Checkout Session, Digistore24 Orderlink, Free-Booking
- [x] `group_coaching_bookings` Tabelle (Migration live)
- [x] Neue Spalten: `pricing_type`, `price_amount`, `price_currency`, `digistore_product_id`, `stripe_price_id`, `sales_page_text`
- [x] Bookings-Modal mit Umsatz-Stats (📊 Buchungen Button pro Session)
- [x] Stripe-Webhook-Handler (`handleStripeWebhook()` für `metadata.type = coaching_session`)
- [x] Auto-Join nach Zahlung (Member wird automatisch Participant)
- [x] Routes: `POST /coaching/{id}/checkout`, `GET /coaching/{id}/booking-status`, `GET /admin/group-coaching/{id}/bookings`

---

## ✅ MOBILE-OPTIMIERUNGEN — Batch (15. März 2026)

- [x] `/admin/integrations` — Card-Layouts statt Tabelle
- [x] `/admin/community-calendar` — Kalender-Grid, Modal fullscreen
- [x] `/admin/support` — Filter-Grid, Detail-Layout stackt vertikal

---

## ✅ CHATCONTROLLER FIXES (15. März 2026)

- [x] `no_save` Flag: Chat-Nachrichten werden nicht gespeichert wenn `no_save: true`
- [x] Syntax-Fix: `??` innerhalb String-Interpolation
- [x] Daily-Limit wird bei `no_save` nicht gezählt

---

## ✅ WEBINAR-SYSTEM — KOMPLETT (13. März 2026)

(Unverändert — siehe vorherige Version)

---

## 🔴 OFFEN — Server-Konfiguration (vor Launch)

### S1. Stripe Setup (~30 Min)
- [ ] `STRIPE_SECRET_KEY` + `STRIPE_PUBLISHABLE_KEY` + `STRIPE_WEBHOOK_SECRET` in `.env`
- [ ] Webhook: `https://glulando.de/api/webhooks/stripe`
- [ ] Events: `checkout.session.completed`, `customer.subscription.*`, `invoice.payment_failed`
- [ ] **NEU:** Coaching-Checkout Webhook-Handler registrieren (`metadata.type = coaching_session`)

### S2. Digistore24 IPN (~15 Min)
- [ ] IPN-URL: `https://glulando.de/api/webhooks/digistore24`
- [ ] Test-IPN senden
- [ ] **NEU:** Coaching-Session Buchungen über `custom` Feld matchen

### S3. Cronjobs einrichten (~15 Min)
- [ ] `*/5 * * * * /usr/bin/php /home/glulando/htdocs/glulando.de/cli/webinar-cron.php`
- [ ] Tägliche Nurture-E-Mails, Credit-Warnungen, Booking-Reminder

### S4. Monitoring (~15 Min)
- [ ] UptimeRobot: `https://glulando.de/api/health` + `https://bridge.glulando.de/health`
- [ ] `APP_DEBUG=false` in Produktion

### S5. Finaler Deployment-Test (~2 Std)
- [ ] Auth-Flows, Admin-Signup, Wildcard-SSL, Credit-Kauf, E-Mail-Versand, Mobile
- [ ] **NEU:** Coaching-Checkout Stripe + Digistore24 End-to-End Test

---

## 🟡 OFFEN — Webinar Credit-Abzug

(Unverändert)

---

## 🟡 OFFEN — Webinar Folien-Editor (Q2 2026)

(Unverändert)

---

## 🟢 NACH LAUNCH (Q2-Q3 2026)

| Feature | Quelle |
|---------|--------|
| Webinar Folien-Editor | TODO oben |
| Webinar Credit-Integration | TODO oben |
| Admin Onboarding Tour | ADMIN_QUICKSTART.md |
| Push Notifications | Backlog |
| Remotion Video Studio | REMOTION.md |
| AutoPilot Mode | AUTO_PILOT_MODE.md |
| Buddy System | BUDDY_SYSTEM.md |
| Success Pattern Recognition | SUCCESS_PATTERN_RECOGNITION.md |
| Custom Skill Builder | CUSTOM_SKILL_BUILDER.md |
| Member Agent-First UI (Full) | KI_AGENT_FIRST_UI.md |
| English Market Expansion | Backlog |

---

## 📊 ZUSAMMENFASSUNG

| Kategorie | Status |
|-----------|--------|
| Frontend-Seiten (65+) | ✅ Fertig |
| Backend-Controller (55+) | ✅ Fertig |
| Auth, DB, Multi-Tenant, SSL | ✅ Fertig |
| Webinar-System komplett | ✅ Fertig |
| RAG/Qdrant überall aktiv | ✅ Fertig |
| SuperAdmin Audit (12 Items) | ✅ Fertig |
| Community Feed v1.7 | ✅ Fertig |
| Member Dashboard v2.2 | ✅ Fertig |
| Gruppen-Coaching Pricing | ✅ Fertig |
| Analytics-Seite | ✅ Fertig |
| Mobile-Optimierung (6 Seiten) | ✅ Fertig |
| Server-Config (Stripe, Cron, Monitoring) | 🔴 ~3 Std offen |
| Credit-Abzug Webinar | 🟡 Konzept fertig |

**Plattform-Completion: ~97%**
**Verbleibende Arbeit bis Launch: ~4 Stunden (Server-Config + Stripe-Test)**
