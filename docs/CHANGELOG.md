# 📋 CHANGELOG — Glulando Platform

---

## 13. März 2026

### ✅ Course Wizard v3.1 — Modul-Struktur (Masterclass-Kurse)

**Dateien:** `CourseWizardController.php`, `CourseGeneratorPipeline.php`, `CourseGeneratorController.php`

- Masterclass-Option: 3-6 Module × 3-5 Lektionen = bis 30 Videos
- Modulare Outline-Generierung per KI
- Pipeline speichert `course_modules` + `course_videos.module_id`
- Limit 15 → 30, Timeout 1200s
- Bei 10+ Lektionen automatische Modul-Aufteilung

### ✅ Course Wizard v3.0 — Sales-Phasen

**Dateien:** `CourseWizardSalesController.php` (NEU), `CourseWizardController.php`, `admin-course-wizard.js`

- Neue Phasen: price → salespage → final_confirm
- Preisauswahl (47/97/197/custom), Boni, Digistore-URL
- KI generiert Salespage + Dankeseite Texte
- Erstellt 2 Landing Pages in DB, verknüpft via `courses.salespage_id` + `thankyou_page_id`
- Route: `POST /course-wizard/create-pages`

### ✅ Digistore24 B2C Webhook — Member-Kurs-Kauf

**Dateien:** `MemberDigistoreController.php` (NEU), `routes-public.php` v5.0

- Member kauft Kurs via DS24 → Auto-Zugang + Zugangsdaten-Mail
- User anlegen (Argon2) oder bestehenden upgraden
- access_level Upgrade (free → member → premium)
- Refund → Zugang entziehen
- IPN pro Admin aus `webapp_api_integrations` (Slug `digistore24_ipn`)
- URLs: `https://{subdomain}.glulando.de/webhooks/digistore24`

### Nächste Schritte

1. Deploy + Cache-Bust (scripts.json v181)
2. Wizard testen (Masterclass mit Modulen)
3. Stripe Setup
4. Digistore24 Admin-UI (Settings-Tab)
