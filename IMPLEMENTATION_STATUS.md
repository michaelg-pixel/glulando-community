# 📊 IMPLEMENTATION STATUS — glulando Platform

> Letzte Aktualisierung: 27.02.2026, 23:55 Uhr

---

## 🖥️ Server

| Komponente | Status |
|------------|--------|
| PHP Platform (`glulando.de`) | ✅ Deployed |
| MCP Bridge (`bridge.glulando.de`) | ✅ Läuft (pm2) |
| MySQL (36 Tabellen) | ✅ Aktiv |

```bash
cd /home/glulando/htdocs/glulando.de && git pull origin main
```

---

## 📦 Alle Implementierungs-Blöcke

### Block 1: Auth & Multi-Tenancy ✅ DEPLOYED
18 Dateien, 21 Endpunkte. JWT, Tenant Resolution, RBAC, DSGVO-Delete.

### Block 2: Onboarding-Flow ✅ CODE FERTIG
3 Dateien, 5 Endpunkte. 3-Fragen-Flow, 7-Tage-Plan, Quick Win.

### Block 3: KI-Coach Chat ✅ CODE FERTIG
2 Dateien, 7 Endpunkte. Agent-Switching, Coach Memory, Pro-Model (Claude).

### Block 4: Community Feed ✅ CODE FERTIG
3 Dateien, 9 Endpunkte. Posts, Kommentare, Likes, Pagination.

### Block 5: Credits + Stripe ✅ CODE FERTIG
2 Dateien, 6 Endpunkte. Checkout, Webhook, Pakete, Balance, History.

### Block 6: Mailjet + Notifications ✅ CODE FERTIG
2 Dateien, 8 Endpunkte. Welcome, Nurture 7-Day, Credit-Warning, Re-Engage.

### Block 7: Video-Kurse ✅ CODE FERTIG
1 Datei, 9 Endpunkte. Kurs-Katalog, Fortschritt, Admin CRUD + Publish.

### Block 8: Webinare ✅ CODE FERTIG
1 Datei, 7 Endpunkte. EverWebinar-Style, Fake-Viewer, CTA, Registration.

### Block 9: VSLs ✅ CODE FERTIG
1 Datei, 6 Endpunkte. Video Sales Letters, CTA-Delay, Countdown, Exit-Popup.

### Block 10: Custom Domains ✅ CODE FERTIG
1 Datei, 9 Endpunkte. CNAME-Verification, SSL via acme.sh, Nginx VHost.

---

### Block 11: Billing + Digistore24 ✅ CODE FERTIG (27.02.2026)

| Datei | Beschreibung |
|-------|-------------|
| `src/controllers/BillingController.php` | Digistore24 IPN, Plan-Management, Revenue Dashboard |

**Endpunkte:**

| Methode | Route | Auth | Beschreibung |
|---------|-------|------|-------------|
| POST | `/api/webhooks/digistore24` | IPN-Sig | Digistore24 IPN Webhook |
| GET | `/api/v1/admin/billing/plan` | Admin | Aktuellen Plan anzeigen |
| GET | `/api/v1/admin/billing/plans` | Admin | Verfügbare Pläne + Preise |
| POST | `/api/v1/admin/billing/checkout` | Admin | Checkout-Link generieren |
| GET | `/api/v1/superadmin/billing/revenue` | SuperAdmin | Revenue Dashboard (MRR/ARR) |
| POST | `/api/v1/superadmin/billing/activate` | SuperAdmin | Manuell Plan aktivieren |

**Features:**
- Digistore24 IPN Webhook: payment, subscription_created, subscription_cancelled, refund, subscription_payment
- Automatische Kunden-Erstellung bei Kauf (User + Tenant + WebApp + Credits + Feature-Flags)
- Plan-basierte Feature-Flag-Synchronisierung (starter/professional/enterprise)
- Idempotente IPN-Verarbeitung (Duplikat-Schutz via audit_log)
- Preismodell: Lifetime Deals (€499/€999/€1.999) + Monatsabos (€49/€99/€199)
- Revenue Dashboard: MRR, ARR, Lifetime Revenue, Plan-Breakdown, Churn-Rate
- Affiliate-Conversion-Tracking bei Digistore24-Käufen
- SuperAdmin: Manuelle Plan-Aktivierung für Support-Fälle

---

### Block 12: Affiliate-Programm ✅ CODE FERTIG (27.02.2026)

| Datei | Beschreibung |
|-------|-------------|
| `src/controllers/AffiliateController.php` | Affiliate-Dashboard, Click-Tracking, Werbematerial |

**Endpunkte:**

| Methode | Route | Auth | Beschreibung |
|---------|-------|------|-------------|
| GET | `/ref/{code}` | Öffentlich | Affiliate-Click tracken + Redirect |
| GET | `/api/v1/affiliate/dashboard` | JWT | Affiliate-Dashboard (Stats, Earnings) |
| POST | `/api/v1/affiliate/register` | JWT | Als Affiliate registrieren |
| PATCH | `/api/v1/affiliate/settings` | JWT | Einstellungen (Digistore Vendor-ID) |
| GET | `/api/v1/affiliate/links` | JWT | Promo-Links generieren |
| GET | `/api/v1/affiliate/assets` | JWT | Werbematerial zum Download |
| GET | `/api/v1/superadmin/affiliates` | SuperAdmin | Alle Affiliates verwalten |
| PATCH | `/api/v1/superadmin/affiliates/{id}` | SuperAdmin | Affiliate bearbeiten (Status, Provision) |
| POST | `/api/v1/superadmin/affiliates/assets` | SuperAdmin | Werbematerial hochladen |
| GET | `/api/v1/superadmin/affiliates/top` | SuperAdmin | Top-Affiliates Ranking |

**Features:**
- Automatische Affiliate-Registrierung (opt-in) mit Promo-Code-Generator
- Click-Tracking mit 30-Tage-Cookie auf `.glulando.de`
- Conversion-Tracking über Digistore24 IPN (Affiliate-Feld)
- 30% Standard-Provision (pro Affiliate anpassbar)
- Werbematerial-Download (Banner, Email-Texte, Social Posts, Videos)
- SuperAdmin: Alle Affiliates mit Stats, Status-Management, Top-Ranking
- Promo-Links für alle Digistore24-Produkte + direkter glulando-Link

---

## 📊 GESAMTÜBERSICHT

| Block | Endpunkte | Status |
|-------|-----------|--------|
| 1: Auth & Multi-Tenancy | 21 | ✅ Deployed |
| 2: Onboarding | 5 | ✅ Code fertig |
| 3: KI-Coach Chat | 7 | ✅ Code fertig |
| 4: Community Feed | 9 | ✅ Code fertig |
| 5: Credits + Stripe | 6 | ✅ Code fertig |
| 6: Mail + Notifications | 8 | ✅ Code fertig |
| 7: Video-Kurse | 9 | ✅ Code fertig |
| 8: Webinare | 7 | ✅ Code fertig |
| 9: VSLs | 6 | ✅ Code fertig |
| 10: Custom Domains | 9 | ✅ Code fertig |
| 11: Billing + Digistore24 | 6 | ✅ Code fertig |
| 12: Affiliate-Programm | 10 | ✅ Code fertig |
| **GESAMT** | **103** | |

---

## 📁 Repo-Struktur

```
src/controllers/
├── AdminController.php
├── AffiliateController.php      ← Block 12
├── AuthController.php
├── BillingController.php        ← Block 11
├── ChatController.php
├── CommentController.php
├── CourseController.php         ← Block 7
├── CreditController.php
├── CustomDomainController.php   ← Block 10
├── FeatureController.php
├── LikeController.php
├── NotificationController.php
├── OnboardingController.php
├── PostController.php
├── UserController.php
├── VslController.php            ← Block 9
├── WebAppController.php
└── WebinarController.php        ← Block 8

src/services/
├── AiService.php
├── CoachMemoryService.php
├── CreditService.php
├── MailService.php
└── StripeService.php
```

---

## ⚠️ Offene Punkte

1. **API Keys in .env:** GEMINI_API_KEY, MAILJET_API_KEY/SECRET
2. **Stripe Keys:** STRIPE_SECRET_KEY, STRIPE_WEBHOOK_SECRET
3. **Digistore24:** DIGISTORE_IPN_PASSWORD + Produkt-IDs in platform_settings
4. **`git pull` auf Server** — Block 2-12 deployen
5. **Cronjobs** für Nurture + Credit-Warning + Subscription-Prüfung
6. **Frontend (SPA)** — 103 API-Endpunkte stehen, JavaScript-App fehlt
7. **APP_DEBUG=false** vor Launch
8. **acme.sh** auf Server installieren (für Custom Domains)
9. **sudoers** für www-data (acme.sh + nginx reload)
10. **Digistore24 IPN URL** registrieren: `https://glulando.de/api/webhooks/digistore24`

---

## 🗺️ Nächste Phasen laut Roadmap

| Phase | Inhalt | Status |
|-------|--------|--------|
| ~~Custom Domains (CNAME + SSL)~~ | ~~Phase 5b~~ | ✅ Block 10 |
| ~~Pro-WebApp-Billing + Digistore24~~ | ~~Phase 6~~ | ✅ Block 11 |
| ~~Affiliate-Programm~~ | ~~Phase 6b~~ | ✅ Block 12 |
| SuperAdmin Dashboard | Phase 7A | ⏳ |
| KundenAdmin Dashboard | Phase 7B | ⏳ |
| Support-System (KI-Tickets) | Phase 7C | ⏳ |
| Launch-Vorbereitung + DSGVO | Phase 8 | ⏳ |
| **🚀 LAUNCH** | **Phase 9** | 🎯 |
