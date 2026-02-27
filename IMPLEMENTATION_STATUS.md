# 📊 IMPLEMENTATION STATUS — glulando Platform

> Letzte Aktualisierung: 27.02.2026, 23:45 Uhr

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

### Block 7: Video-Kurse ✅ CODE FERTIG (27.02.2026)

| Datei | Beschreibung |
|-------|-------------|
| `src/controllers/CourseController.php` | Kurs-Katalog, Detail, Fortschritt, Admin CRUD + Publish |

**Endpunkte:**

| Methode | Route | Auth | Beschreibung |
|---------|-------|------|-------------|
| GET | `/api/v1/courses` | JWT | Kurs-Katalog (Admins sehen alle, Members nur published) |
| GET | `/api/v1/courses/my/progress` | JWT | Eigene Kurs-Fortschritte |
| GET | `/api/v1/courses/{id}` | JWT | Kurs-Detail mit Videos + Fortschritt pro Video |
| POST | `/api/v1/courses/{id}/progress` | JWT | Video-Position speichern (Sekunden) |
| POST | `/api/v1/courses/{id}/complete` | JWT | Video als abgeschlossen markieren |
| POST | `/api/v1/admin/courses` | Admin | Kurs erstellen (als Draft) |
| PATCH | `/api/v1/admin/courses/{id}` | Admin | Kurs bearbeiten |
| DELETE | `/api/v1/admin/courses/{id}` | Admin | Kurs löschen (+ Fortschritte) |
| PATCH | `/api/v1/admin/courses/{id}/publish` | Admin | Veröffentlichen/Zurückziehen |

**Features:** Access-Level (free/member/premium), Video-Fortschritt in Sekunden, Prozent-Berechnung, Kurs-Completion-Tracking, Flexible Video-IDs (JSON).

---

### Block 8: Webinare ✅ CODE FERTIG (27.02.2026)

| Datei | Beschreibung |
|-------|-------------|
| `src/controllers/WebinarController.php` | EverWebinar-Style: Video, Chat, CTA, Offer, Fake-Viewer |

**Endpunkte:**

| Methode | Route | Auth | Beschreibung |
|---------|-------|------|-------------|
| GET | `/api/v1/webinars` | JWT | Anstehende + Live Webinare |
| GET | `/api/v1/webinars/{id}` | JWT | Webinar-Raum (Video + CTA + Offer) |
| POST | `/api/v1/webinars/{id}/register` | JWT | Anmelden (+ Notification) |
| POST | `/api/v1/admin/webinars` | Admin | Webinar erstellen |
| PATCH | `/api/v1/admin/webinars/{id}` | Admin | Webinar bearbeiten |
| DELETE | `/api/v1/admin/webinars/{id}` | Admin | Webinar löschen |
| PATCH | `/api/v1/admin/webinars/{id}/status` | Admin | Status: upcoming/live/ended |

**Features:** Fake-Viewer-Count (dynamisch), CTA ab Timestamp, Angebots-Popup, Chat-Toggle, Registration mit Notification.

---

### Block 9: VSLs ✅ CODE FERTIG (27.02.2026)

| Datei | Beschreibung |
|-------|-------------|
| `src/controllers/VslController.php` | Video Sales Letters: Conversion-optimiert, minimalistisch |

**Endpunkte:**

| Methode | Route | Auth | Beschreibung |
|---------|-------|------|-------------|
| GET | `/api/v1/vsls/{id}` | JWT | VSL-Seite (Video + CTA + Countdown) |
| GET | `/api/v1/admin/vsls` | Admin | Alle VSLs auflisten |
| POST | `/api/v1/admin/vsls` | Admin | VSL erstellen |
| PATCH | `/api/v1/admin/vsls/{id}` | Admin | VSL bearbeiten |
| DELETE | `/api/v1/admin/vsls/{id}` | Admin | VSL löschen |
| PATCH | `/api/v1/admin/vsls/{id}/publish` | Admin | Veröffentlichen/Zurückziehen |

**Features:** CTA ab Timestamp, Countdown-Timer, Exit-Popup, Custom Colors (Background/Text), Draft/Published Status.

---

### Block 10: Custom Domains ✅ CODE FERTIG (27.02.2026)

| Datei | Beschreibung |
|-------|-------------|
| `src/controllers/CustomDomainController.php` | Custom Domains: CNAME-Verification, SSL via acme.sh, Nginx VHost |

**Endpunkte:**

| Methode | Route | Auth | Beschreibung |
|---------|-------|------|-------------|
| GET | `/api/v1/domains` | JWT | Meine Custom Domains auflisten |
| POST | `/api/v1/admin/domains` | Admin | Domain hinzufügen (max 2 pro WebApp) |
| PATCH | `/api/v1/admin/domains/{id}` | Admin | Domain bearbeiten (use_case, slot) |
| DELETE | `/api/v1/admin/domains/{id}` | Admin | Domain entfernen + SSL cleanup |
| POST | `/api/v1/admin/domains/{id}/verify` | Admin | DNS CNAME verifizieren + SSL ausstellen |
| GET | `/api/v1/admin/domains/{id}/status` | Admin | Domain-Status (DNS + SSL) |
| GET | `/api/v1/internal/domain-lookup` | Intern | Nginx Domain → WebApp-ID Lookup |
| GET | `/api/v1/superadmin/domains` | SuperAdmin | Alle Domains mit Stats + Filter |
| POST | `/api/v1/superadmin/domains/{id}/retry-ssl` | SuperAdmin | SSL erneut versuchen |

**Features:**
- 2 Domains pro WebApp (primary + secondary)
- Automatische CNAME-Verification per `dns_get_record()`
- SSL via acme.sh (Let's Encrypt) — Webroot-Modus
- Dynamische Nginx VHost-Generierung + Reload
- White-Label: Kein glulando-Branding in Headern
- Interner Lookup-Endpoint für Nginx Proxy
- SuperAdmin-Dashboard mit Filterung (active/pending/failed/unverified)
- SSL Retry für fehlgeschlagene Ausstellungen
- Domain-Validierung (Format, Duplikate, glulando.de-Schutz)

**Server-Voraussetzung für Deployment:**
```bash
# acme.sh installieren (einmalig)
curl https://get.acme.sh | sh
# PHP-User braucht sudo-Rechte für acme.sh + nginx reload
# /etc/sudoers.d/glulando:
# www-data ALL=(ALL) NOPASSWD: /root/.acme.sh/acme.sh, /usr/sbin/nginx, /bin/systemctl reload nginx
```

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
| **GESAMT** | **87** | |

---

## 📁 Repo-Struktur

```
src/controllers/
├── AdminController.php
├── AuthController.php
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
3. **`git pull` auf Server** — Block 2-10 deployen
4. **Cronjobs** für Nurture + Credit-Warning
5. **Frontend (SPA)** — 87 API-Endpunkte stehen, JavaScript-App fehlt
6. **APP_DEBUG=false** vor Launch
7. **acme.sh** auf Server installieren (für Custom Domains)
8. **sudoers** für www-data (acme.sh + nginx reload)

---

## 🗺️ Nächste Phasen laut Roadmap

| Phase | Inhalt | Status |
|-------|--------|--------|
| ~~Custom Domains (CNAME + SSL)~~ | ~~Phase 5b~~ | ✅ Block 10 |
| Pro-WebApp-Billing + Digistore24 | Phase 6 | ⏳ |
| Affiliate-Programm | Phase 6b | ⏳ |
| SuperAdmin Dashboard | Phase 7A | ⏳ |
| KundenAdmin Dashboard | Phase 7B | ⏳ |
| Support-System (KI-Tickets) | Phase 7C | ⏳ |
| Launch-Vorbereitung + DSGVO | Phase 8 | ⏳ |
| **🚀 LAUNCH** | **Phase 9** | 🎯 |
