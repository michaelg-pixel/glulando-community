# Videokurse-Feature — Finale Dokumentation

**Stand:** 12.05.2026 | **Branch:** `glulando-lite` | **Status:** ✅ Production-ready

---

## 1. Übersicht

Komplettes Videokurs-System mit Verkauf, Gamification, Zertifikaten und KI-Marketing
als Add-On für die Glulando Lite Plattform.

**Add-On-Modell:**
- DS24-Produkt-ID: `75457`
- Preis: **777 €** einmalig
- Feature-Key: `video_courses`
- Gating via `FeatureService::hasPurchased($tenantId, 'video_courses')`

---

## 2. Komponenten

### Backend (PHP / PSR-4 `Glulando\`)

| Datei | Zweck |
|---|---|
| `src/controllers/AdminCourseController.php` v1.2 | Admin-CRUD Kurs/Modul/Lektion/Bundle |
| `src/controllers/AdminCoursePromoController.php` v1.1 | Feed-Post-Promotion (Admin + KI-Experte) |
| `src/controllers/MemberCourseController.php` v1.2 | Member-Grid + Detail + Player + Progress |
| `src/controllers/CourseCertificateController.php` v1.0 | Zertifikat-Config + Issue + Print-View |
| `src/controllers/CourseThankYouController.php` v1.0 | Dankesseite nach DS24-Kauf |
| `src/services/CoursePaymentService.php` v1.0 | DS24-IPN → User-Anlage + Enrollment + Mail |
| `src/services/KiExpertCoursePromoService.php` v1.0 | KI-Experte empfiehlt Kurs (max. 3/Woche) |
| `src/controllers/BillingController.php` v3.5 | Routing-Hook für CoursePaymentService |

### Routes

| Datei | Endpoints |
|---|---|
| `src/routes/routes-admin-courses.php` v1.4 | Alle Admin-Endpoints |
| `src/routes/routes-courses-stub.php` v2.1 | Member-Endpoints |
| `src/routes/routes-course-thanks.php` v1.0 | Public `/kurs/danke/{slug}` |
| `src/routes/routes-certificate-public.php` v1.0 | Public `/zertifikat/{number}` |
| `src/routes/api.php` v10.10 | Route-Loader |

### Frontend (in `public/assets/js/`, registriert in `scripts.json` v2332)

| Datei | Zweck |
|---|---|
| `admin-courses.js` | Kurs-Liste mit Feature-Gating + Modals |
| `admin-course-editor.js` v1.1 | Detail-Editor mit fixed_date-Picker |
| `admin-courses-promote-btn.js` v1.2 | 📣 Mini-Menü (Admin/KI-Experte) |
| `admin-course-cert-settings.js` v1.0 | 🎓 Zertifikat-Config-Modal |
| `member-courses.js` | Member-Grid + Detail + Bundle-View |
| `member-course-player.js` | 3-Spalten-Player mit Mobile-Drawer |
| `member-course-cert.js` v1.0 | Zertifikat-Banner bei 100% Fortschritt |
| `community-feed-course-card.js` v1.0 | Verkaufs-Karte für Feed-Posts |

### Datenbank-Tabellen (alle existieren bereits, nur erweitert)

| Tabelle | Erweiterungen |
|---|---|
| `courses` | + `slug`, `sales_headline`, `sales_bullets` (JSON), `ds24_thankyou_url` |
| `course_bundles` | + `slug`, `digistore_product_id`, `ds24_thankyou_url` |
| `course_modules` | + `fixed_unlock_date` DATETIME |
| `course_access_tokens` | **NEU** — Auto-Login-Tokens (7 Tage gültig) |
| `posts.linked_type` | ENUM erweitert um `'course_bundle'` |
| `course_progress` | bestehend, nutzt `video_id` (varchar) |
| `course_certificates` | bestehend, vollständig genutzt |
| `issued_certificates` | bestehend, vollständig genutzt |
| `course_enrollments` | bestehend, mit `source='digistore24'` |

---

## 3. Käufer-Flow (End-to-End)

```
1. Member klickt CTA auf Kurs-Detailseite
   └─► /courses/{slug}                       (öffentliche Verkaufsseite)

2. Klick "Kaufen"
   └─► DS24-Checkout (extern)

3. DS24 sendet IPN
   └─► /api/webhooks/digistore
       └─► BillingController::handleDigistorePayment
           └─► CoursePaymentService::activateFromDs24:
               ├─ User-Account anlegen (Temp-PW falls neu)
               ├─ course_enrollments (Bundle = alle Kurse)
               ├─ course_access_tokens (7 Tage)
               └─ Mailjet: Welcome-Mail mit Auto-Login-Link

4. DS24 leitet Käufer weiter
   └─► /kurs/danke/{slug}                   (Dankesseite + DS24-Pflichthinweis)

5. Member klickt Mail-Link
   └─► /kurs/danke/{slug}?token=...         (Auto-Login-JWT generiert)
       └─► Redirect zu Player

6. Lektion abschließen
   └─► POST /courses/lessons/{id}/complete
       └─► MemberActivityHooks::onVideoCompleted:
           ├─ +20 Punkte (video_complete)
           ├─ Bei 100%: +100 Punkte (course_complete)
           └─ Bei 100%: Badges 🎓 + 🏆

7. Bei 100% Fortschritt
   └─► Banner im Player: "🎓 Zertifikat anfordern"
       └─► POST /courses/{slug}/certificate
           └─► issued_certificates-Eintrag
           └─► Print-View: /zertifikat/{number}
```

---

## 4. Admin-Workflow

```
/admin/courses
├─ Liste aller eigenen Kurse + Bundles
├─ "＋ Neuer Kurs" → Modal (Titel, Preis, DS24-ID, Headline, Bullets)
└─ Pro Kurs-Karte:
   ├─ Editor (Module + Lektionen, Drip-Content)
   ├─ ⚙️  Grunddaten
   ├─ 📣 Feed-Post (Mini-Menü):
   │   ├─ 👤 Als Admin posten
   │   └─ 🤖 KI-Experte empfiehlt (max. 3/Woche)
   ├─ 🎓 Zertifikat-Config
   └─ 🗑 Löschen

/admin/courses/{id}/edit
├─ Module + Lektionen verwalten
├─ Drip-Content pro Modul:
│   ├─ Sofort verfügbar
│   ├─ X Tage nach Kauf
│   ├─ X Tage nach vorigem Modul
│   └─ 📅 Festes Datum (datetime-local)
└─ Pro Lektion:
   ├─ YouTube/Vimeo/Loom-URL
   ├─ Drip-Tage relativ zum Modul-Start
   └─ "Kostenlose Vorschau" Toggle
```

---

## 5. Gamification

### Punkte (über `GamificationService`)

| Aktion | Punkte | Regel-Key |
|---|---|---|
| Lektion abgeschlossen | **+20** | `video_complete` |
| Kurs vollständig | **+100** | `course_complete` |

Globale Fallback-Regeln (`webapp_id=0`) sind aktiv — funktioniert in allen Communities.

### Badges (über `BadgeService`)

| Badge | Bedingung |
|---|---|
| 🎓 Kurs-Starter | Erste Lektion + alle weiteren |
| 🏆 Kurs-Profi | Kurs zu 100% abgeschlossen |
| 👑 Top-Contributor | 500 Punkte/Monat (automatisch via BadgeService::check) |

### Level (auto)

| Level | Punkte | Name |
|---|---|---|
| 1 | 0+ | Einsteiger |
| 2 | 500+ | Content Creator |
| 3 | 1.500+ | Digitaler Unternehmer |
| 4 | 4.000+ | Online-Profi |
| 5 | 10.000+ | Business-Veteran |

---

## 6. KI-Experten-Marketing

`KiExpertCoursePromoService` lässt einen zufälligen Fake-Member organische
Empfehlungs-Posts erstellen:

- **Auswahl**: Rotation — bevorzugt Experten die zuletzt keinen Kurs-Post gemacht haben
- **AI-Generierung**: persona_type, writing_tone, expertise_prompt fließen ein
- **Anti-Spam**: max. 3 KI-Empfehlungen pro Kurs in 7 Tagen
- **Compliance**: `is_ai_generated=1`, `fake_member_id` ≥ 900000 → EU AI Act Badge
  automatisch im Frontend
- **Werbung**: `AdvertLabelEnforcer` fügt UWG §5a-konforme Labels hinzu
- **Fallback**: Template-Post wenn AI fehlschlägt

---

## 7. Zertifikate

**Approach:** HTML-Print-View (kein TCPDF nötig).

- Admin konfiguriert pro Kurs: Titel, Subtitle, Issuer, Logo, Farben, Bedingungen
- Bei 100% Fortschritt: Member fordert Zertifikat an → `issued_certificates`
- Eindeutige Nummer: `GLU-2026-XXXXXXXX`
- Public-URL: `https://{subdomain}.glulando.de/zertifikat/{number}` (teilbar)
- Print-CSS: A4 landscape, 6-px-Doppelrahmen, Akzentfarbe, Brush-Script-Name
- Mobile-optimiert (< 640px gestapelt)
- Browser-Print → User speichert als PDF

---

## 8. Compliance & Legal

| Bereich | Umsetzung |
|---|---|
| **EU AI Act Art. 50** | `is_ai_generated=1` auf KI-Posts, fake_member_id-Erkennung im Frontend |
| **UWG §5a Werbung** | `AdvertLabelEnforcer` auf KI-Posts |
| **§356 Abs. 5 BGB** | DS24-Pflichthinweis "Abbuchung durch Digistore24 GmbH" auf Dankesseite + Mail |
| **DSGVO** | Auto-Login-Token (7 Tage), Temp-Passwort beim Erstkauf, kein Klartext-Passwort in Mail |
| **Refund** | `cancelFromDs24Refund` setzt `course_enrollments.status='revoked'` |

---

## 9. Feature-Matrix

| Feature | Status |
|---|---|
| Kurs anlegen + Module + Lektionen | ✅ |
| Bundle aus mehreren Kursen | ✅ |
| YouTube/Vimeo/Loom-Embeds | ✅ |
| Drip-Content (sofort/Tage/Datum) | ✅ |
| Kostenlose Vorschau-Lektion | ✅ |
| DS24-Kauf → Auto-Provisioning | ✅ |
| Mailjet-Welcome-Mail | ✅ |
| Auto-Login-Token (7 Tage) | ✅ |
| Public Dankesseite | ✅ |
| Member-Grid + Detail + Player | ✅ |
| Mobile-Drawer im Player | ✅ |
| Fortschritts-Tracking | ✅ |
| Punkte pro Lektion (+20) | ✅ |
| Punkte pro Kurs-Vollendung (+100) | ✅ |
| Badges (🎓 + 🏆) | ✅ |
| Level-Up + Toast-Notification | ✅ |
| Zertifikat-Konfiguration | ✅ |
| Zertifikat-Ausstellung bei 100% | ✅ |
| Public Print-View | ✅ |
| Feed-Post-Promotion (Admin) | ✅ |
| Feed-Post-Promotion (KI-Experte) | ✅ |
| Anti-Spam-Limit (3/Woche) | ✅ |
| Verkaufs-Karte im Feed | ✅ |
| Refund → Enrollment-Sperre | ✅ |

---

## 10. Bekannte Limitierungen

- **Quiz-Integration**: `course_progress.quiz_passed` existiert, ist aber noch nicht
  in den Player integriert. Zertifikat-Bedingung `require_all_quizzes` greift erst
  wenn Quizze gebaut werden.
- **Email beim Zertifikat**: `course_certificates.send_email` Toggle existiert, aber
  Versand ist noch nicht automatisiert. Member sieht Banner im Player, klickt selbst.
- **Drag & Drop für Modul-/Lektions-Reihenfolge**: nicht implementiert. Aktuell nur
  `sort_order` Feld manuell.
- **Stripe-Bezahlung**: Nur DS24 aktiv. Stripe-Hook existiert in `BillingController`,
  aber `STRIPE_SECRET_KEY` + `STRIPE_WEBHOOK_SECRET` müssen erst in `.env` gesetzt
  und Webhook in Stripe-Dashboard registriert werden.

---

## 11. Server-Pfade & Deploy

```bash
# Pfad
/home/glulando/htdocs/glulando.de

# Deploy
cd /home/glulando/htdocs/glulando.de
git pull origin glulando-lite

# Cache leeren
# Cloudflare → Caching → Purge Everything
# Browser: Hard-Refresh (Cmd+Shift+R / Strg+F5)
```

---

## 12. Wichtige DB-Migrationen (alle bereits ausgeführt)

```sql
-- Slugs + Sales-Felder
ALTER TABLE courses ADD COLUMN slug VARCHAR(255), ADD COLUMN sales_headline TEXT,
  ADD COLUMN sales_bullets JSON, ADD COLUMN ds24_thankyou_url VARCHAR(500);
ALTER TABLE courses ADD UNIQUE KEY uq_webapp_slug (webapp_id, slug);

ALTER TABLE course_bundles ADD COLUMN slug VARCHAR(255),
  ADD COLUMN digistore_product_id VARCHAR(50), ADD COLUMN ds24_thankyou_url VARCHAR(500);
ALTER TABLE course_bundles ADD UNIQUE KEY uq_webapp_slug (webapp_id, slug);

-- Auto-Login
CREATE TABLE course_access_tokens (
  token VARCHAR(64) PRIMARY KEY,
  user_id BIGINT NOT NULL, course_id BIGINT, bundle_id BIGINT,
  expires_at DATETIME NOT NULL, used_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY idx_user (user_id), KEY idx_expires (expires_at)
);

-- Bundle in Feed-Posts
ALTER TABLE posts MODIFY linked_type
  ENUM('course','webinar','vsl','coaching','course_bundle') NULL;

-- Drip fixed_date
ALTER TABLE course_modules ADD COLUMN fixed_unlock_date DATETIME NULL AFTER drip_type;
```

---

## 13. KPIs zum Tracken

| KPI | Ziel |
|---|---|
| Add-On-Conversion-Rate (Lite → Kurs-Feature) | > 25% |
| Time-to-First-Sale (Add-On-Kauf → erster Kurs-Sale) | < 14 Tage |
| Kurs-Completion-Rate | > 50% |
| Zertifikat-Anforderungs-Rate (von Completed) | > 70% |
| KI-Empfehlungs-Klick-Rate | > 4% |
| Refund-Quote | < 5% |

---

**Ende des Dokuments.** Das System ist produktionsbereit. 🚀
