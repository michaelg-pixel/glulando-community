# Glulando Lite – Videokurse System

**Stand:** Mai 2026 | **Branch:** `glulando-lite`

> **Wichtig:** Komplette Kurs-Infrastruktur (Tabellen + Services + Feature-Gating) existiert bereits im Codebase. Plan fokussiert auf **Wiederverwendung** + minimale Ergänzungen.

---

## 1. Vision

Admin erstellt Videokurse mit externen Video-Links (YouTube, Vimeo, Loom etc.).  
Member sieht alle Kurse in einer Grid-Übersicht im „Kurse"-Space.  
Kauf läuft über Digistore24 → IPN schaltet Kurs frei.  
Kurse erscheinen als Verkaufs-Posts im Feed mit CTA-Button.  
Bundles möglich.

**Admin-Zugriff auf Videokurs-Funktion nur wenn das Feature `video_courses` via Digistore24 gekauft wurde** (existierendes Add-On-Modell, DS24-Produkt-ID `75457`, 777€).

---

## 2. Admin-Gating (zentrales Element)

### Mechanismus (bereits vorhanden!)
- `platform_features.feature_key = 'video_courses'` – DS24-Produkt 75457 / 777€
- `FeatureService::hasPurchased($tenantId, 'video_courses')` → boolean
- DS24-IPN → `FeatureService::registerPurchase()` → setzt `feature_flags` automatisch

### UI-Verhalten
- **Admin ohne Kauf:** Menüpunkt „Kurse" zeigt **Kauf-CTA** („Jetzt für 777€ freischalten") → DS24-Checkout
- **Admin mit Kauf:** Vollzugriff auf Kurs-Erstellung, Module, Lektionen, Bundles
- Member sehen Kurse **immer** wenn Admin welche veröffentlicht hat (Member-Käufe sind getrennt)

### Code-Stelle für Gating
```php
// In CourseController (Admin-Bereich)
if (!$featureService->hasPurchased($tenantId, 'video_courses')) {
    return $this->renderUpgradePage(); // CTA: DS24-Checkout
}
```

---

## 3. Existierende Infrastruktur (Wiederverwendung)

### DB-Tabellen (alle vorhanden, keine neuen!)
| Tabelle | Zweck |
|---|---|
| `courses` | Kurs (mit `digistore_product_id`, `payment_provider`, `thankyou_page_id`, `salespage_id`, `price`, `launch_price`, `is_free_preview`) |
| `course_modules` | Module (mit `drip_days`, `drip_type` für Freischalt-Logik) |
| `course_videos` | Lektionen (mit `video_url`, `drip_days`, `is_free_preview`, `transcript`) |
| `course_enrollments` | Käufe/Zugänge (mit `source='digistore24'`, `status='active'/'revoked'`) |
| `course_bundles` | Bundles (mit `bundle_price`, JSON `courses`-Liste) |
| `course_certificates` | Zertifikate (komplettes Custom-Design) |
| `course_progress` | Fortschritt |
| `feature_purchases` | DS24-IPN-Daten |
| `platform_features` | Feature-Gating mit DS24-Produkten |
| `feature_flags` | Aktive Features pro Webapp |

### Services (alle vorhanden)
| Service | Zweck |
|---|---|
| `FeatureService` | Admin-Gating: `hasPurchased()`, `registerPurchase()` |
| `CourseCheckoutService` | Stripe/DS24 Checkout für Member |
| `CourseCompletionService` | Kurs-Abschluss-Logik |
| `CourseEngagementService` | Engagement-Tracking |
| `CourseChapterService` | Modul/Kapitel-Verwaltung |
| `CourseUpsellService` | Upsells |
| `CourseRewardSync` | Punkte/Belohnungen bei Abschluss |
| `PlatformPurchaseMailService` | Mailjet-Email nach Kauf |
| `PendingFeaturePurchaseResolver` | Pending-Käufe (Account anlegen falls Email neu) |
| `RefundDisputeService` | Refunds |

### Controller (Großteil vorhanden)
- `BillingController` – DS24-IPN (existiert, ggf. erweitern für `course_enrollments`-Pfad)
- `LessonDiscussionController` – **NICHT nutzen** (Member-Wunsch: nur Feed-Kommentare)
- Admin-CRUD für Kurse: nicht klar vorhanden → ggf. **neu bauen** als `AdminCourseController`

---

## 4. Was fehlt / muss gebaut werden

### Klein – ergänzen
1. **Admin-UI:** Kurs-CRUD-Oberfläche (Listenansicht + Editor)
   - `AdminCourseController` (~250 Zeilen)
   - Views: `views/admin/courses/index.php`, `editor.php`
2. **Member-UI:** „Kurse"-Space mit Grid-Übersicht + Detailseite
   - `MemberCourseController` (~200 Zeilen)
   - Views: `views/community/courses/grid.php`, `player.php`
3. **Feed-Post Typ `course_promo`** – Rendering im Feed
   - `posts.post_type = 'course_promo'` + `posts.course_id`
   - JS-Patch für Rendering (~80 Zeilen)
4. **Dankesseite** `/kurs/danke/{slug}?token=...`
   - Route + Controller (~80 Zeilen)
   - Pflicht-Hinweis „Abbuchung erfolgt durch Digistore24 GmbH" + Email-Info
5. **Auto-Login-Token** für Email-Links
   - Neue Tabelle `course_access_tokens` (klein)
   - Alternativ existierende `password_resets`/JWT-Token-Logik mitbenutzen
6. **Bundle-Verkauf-Flow** – DS24-IPN erkennt Bundle-Produkt-ID → `course_enrollments` für jeden enthaltenen Kurs

### Mailjet (vorhanden, neue Templates)
- Template „Kurs-Zugang nach Kauf" (Login-Link + DS24-Hinweis)
- Template „Bundle-Zugang nach Kauf"

---

## 5. Käufer-Flow (komplett)

```
1. Member klickt CTA im Feed-Post oder Kurs-Detailseite
        ↓
2. Weiterleitung zu DS24-Verkaufsseite des Kurses
        ↓
3. Kauf auf DS24 (Standard-Checkout)
        ↓
4. DS24 sendet IPN an glulando.de/api/webhooks/digistore
        ↓
5. BillingController prüft Email:
   ├─ Member existiert → course_enrollments-Eintrag (source='digistore24')
   └─ Neu → PendingFeaturePurchaseResolver: Account anlegen
        ↓
6. DS24 leitet auf Glulando-Dankesseite:
   /kurs/danke/{slug}?token={access_token}
        ↓
7. Dankesseite (Glulando-Branding):
   ✅ "Kauf erfolgreich – Willkommen zu [Kursname]"
   📧 "Deine Zugangsdaten wurden an [email] gesendet"
   💳 "Abbuchung erfolgt durch Digistore24 GmbH" [📋 kopieren]
   🎓 [ JETZT ZUM KURS → ]
        ↓
8. Parallel: PlatformPurchaseMailService.send() via Mailjet
   - Begrüßung mit Name
   - Login-Link mit Auto-Login-Token
   - Bei Neukunde: Passwort
   - Direktlink zum Kurs
   - Hinweis "Abbuchung durch Digistore24 GmbH"
        ↓
9. Klick auf "Jetzt zum Kurs" → Auto-Login → Kurs-Player
```

### Pro Kurs eigene DS24-Thank-You-URL
- Admin trägt bei Kurs-Anlage die DS24-Thank-You-URL ein  
  (DS24 verwaltet Thank-You-URL pro Produkt → Admin kopiert sie aus DS24-Dashboard)
- Format: `https://{subdomain}.glulando.de/kurs/danke/{slug}`
- Feld bereits da: `courses.thankyou_page_id` (kann ggf. umgenutzt werden) oder neue Spalte `ds24_thankyou_url VARCHAR(500)` ergänzen

---

## 6. Space „Kurse"

### Menü links
```
📚 Kurse
  └ Alle Kurse      → Grid-Übersicht (alle Angebote inkl. Bundles)
  └ Meine Kurse     → nur gekaufte Kurse
```

### Grid-Übersicht
- Kacheln: Thumbnail, Titel, Teaser, Preis, Badge „Neu" / „Bundle"
- Gekaufte Kurse: Progress-Balken + „Weiter lernen"
- Nicht gekaufte: „Mehr erfahren" → Kurs-Detailseite
- Filter: Alle / Gekauft / Kostenlos / Bundles

### Kurs-Detailseite
- Verkaufstext (`courses.description` + ggf. JSON-Bullets-Spalte ergänzen)
- Vorschau-Video: erstes Video mit `is_free_preview=1`
- CTA-Button → DS24-Checkout (`courses.digistore_product_id`)
- Nach Kauf (`course_enrollments` aktiv): Button wechselt zu „Jetzt starten"
- Linke Spalte: Akkordeon Module/Lektionen (nur für Käufer)

---

## 7. Freischalt-Logik (vorhanden!)

`course_modules.drip_type` ENUM bietet bereits:
- `immediate` → sofort verfügbar
- `days_after_enrollment` → X Tage nach Kauf
- `days_after_previous` → X Tage nach vorigem Modul
- `fixed_date` → festes Datum

`course_videos.drip_days` → Drip pro Lektion zusätzlich möglich  
`course_videos.is_free_preview` → kostenlose Vorschau

---

## 8. Feed-Integration

### Neuer Post-Typ `course_promo`
- `posts.post_type = 'course_promo'` + neue Spalte `posts.course_id BIGINT NULL`
- Rendering im Feed:
```
┌──────────────────────────────────────────┐
│ [Thumbnail]                              │
│ Kursname – Headline                      │
│ Teaser-Text                              │
│ ✓ Punkt 1                                │
│ ✓ Punkt 2                                │
│ [🎓 Jetzt für 99€ kaufen →]              │
└──────────────────────────────────────────┘
```
- Nach Kauf: Button wechselt zu „Kurs öffnen"
- Admin-UI: Button „Als Feed-Post veröffentlichen" beim Kurs
- KI-Experten können Kurs-Empfehlungs-Posts generieren (über `CommunityAutoPostController`)

---

## 9. Bundles

### Vorhanden: `course_bundles`
- `name`, `description`, `bundle_price`, `courses` JSON (Liste der Kurs-IDs)
- `stripe_price_id` vorhanden – **`digistore_product_id` ergänzen**

### Bundle-Kauf-Flow
- IPN-Webhook erkennt Bundle-Produkt-ID
- Erstellt `course_enrollments` für **jeden** Kurs aus `course_bundles.courses` JSON
- Member sieht alle in „Meine Kurse"

---

## 10. Zertifikate (vorhanden!)

`course_certificates`-Tabelle bietet vollständiges Custom-Design:
- Titel, Subtitle, Beschreibung
- Issuer-Name, Issuer-Titel, Signatur-URL
- Logo, Hintergrund-Bild/Farbe, Akzentfarbe
- Bedingungen: `require_all_videos`, `require_all_quizzes`, `min_quiz_score`
- E-Mail-Versand-Toggle `send_email`

**Statt PDF-Upload:** Admin pflegt Konfiguration im UI, System rendert PDF dynamisch on-the-fly (TCPDF oder HTML-to-PDF).

Falls Admin lieber fixes PDF hochlädt → Spalte `certificate_pdf_url VARCHAR(500)` ergänzen, optional zur dynamischen Variante.

---

## 11. Kommentare

- **NUR im Community-Feed** (Feed-Post `course_promo`)
- `LessonDiscussionController` / `lesson_discussions`-Tabelle **NICHT nutzen** (Member-Wunsch)
- Keine Kommentar-Sektion in Lesson-Player-UI

---

## 12. Umsetzungs-Reihenfolge

| # | Aktion | Wiederverwendung | Aufwand |
|---|---|---|---|
| 1 | DS24-Produkt-ID `75457` ist bereits konfiguriert – Admin-Gating-Flow testen | `FeatureService` | Klein |
| 2 | Spalten ergänzen: `courses.ds24_thankyou_url`, `courses.sales_headline`, `courses.sales_bullets` (JSON), `posts.course_id`, `course_bundles.digistore_product_id` | – | Klein |
| 3 | `AdminCourseController` bauen (Listen + Editor, gegated mit `hasPurchased('video_courses')`) | – | Mittel |
| 4 | Admin-View: Kurs anlegen + Module + Lektionen + Bundle | – | Mittel |
| 5 | „Kurse"-Space anlegen (über `SpacesController`), Grid-Ansicht (Member) | `SpacesController` | Mittel |
| 6 | Kurs-Detailseite + Lesson-Player + Akkordeon | – | Mittel |
| 7 | Feed-Post-Typ `course_promo` Rendering | `PostController` | Klein |
| 8 | DS24-IPN für `course_enrollments` (Kurs+Bundle) | `BillingController`, `CourseCheckoutService` | Klein |
| 9 | Dankesseite `/kurs/danke/{slug}` + Auto-Login-Token | – | Klein |
| 10 | Mailjet-Template + `PlatformPurchaseMailService` erweitern | `PlatformPurchaseMailService` | Klein |
| 11 | Drip-Content prüfen (existierende Felder nutzen) | `CourseChapterService` | Klein |
| 12 | Punkte + Badge bei Abschluss | `CourseRewardSync`, `GamificationService` | Klein |
| 13 | Zertifikat-Generierung (PDF on-the-fly) | `course_certificates` | Mittel |
| 14 | KI-Experten Kurs-Empfehlungs-Posts | `CommunityAutoPostController` | Klein |
| 15 | scripts.json bumpen + SW + Cloudflare Purge | – | Klein |

---

## 13. Entscheidungen (geklärt)

- ✅ Admin-Zugriff nur nach DS24-Kauf des Add-Ons `video_courses` (777€, Produkt 75457)
- ✅ Bestehende Infrastruktur maximal wiederverwenden
- ✅ Pro Kurs eigene DS24-Thank-You-URL (Admin trägt sie bei Kurs-Anlage ein)
- ✅ Pflicht-Hinweis „Abbuchung durch Digistore24 GmbH" auf Dankesseite + Email
- ✅ Zugangs-Email nach Kauf via Mailjet (PlatformPurchaseMailService)
- ✅ Zertifikat: existierende `course_certificates` Custom-Design, optional PDF-Upload als Fallback
- ✅ Bewertungen: nein
- ✅ Kommentare: nur Community-Feed, nicht pro Lektion
- ✅ Bundles: mit eigener DS24-Produkt-ID

---

## 14. Minimale DB-Migration

```sql
ALTER TABLE courses
  ADD COLUMN ds24_thankyou_url VARCHAR(500) NULL AFTER digistore_product_id,
  ADD COLUMN sales_headline VARCHAR(255) NULL AFTER description,
  ADD COLUMN sales_bullets JSON NULL AFTER sales_headline,
  ADD COLUMN slug VARCHAR(255) NULL AFTER title,
  ADD UNIQUE KEY unique_slug (webapp_id, slug);

ALTER TABLE course_bundles
  ADD COLUMN digistore_product_id VARCHAR(100) NULL AFTER stripe_price_id,
  ADD COLUMN ds24_thankyou_url VARCHAR(500) NULL AFTER digistore_product_id,
  ADD COLUMN slug VARCHAR(255) NULL AFTER name;

ALTER TABLE posts
  ADD COLUMN course_id BIGINT NULL AFTER post_type,
  ADD COLUMN bundle_id BIGINT NULL AFTER course_id;

-- Optional, falls keine bestehende Token-Logik passt:
CREATE TABLE course_access_tokens (
  token VARCHAR(64) PRIMARY KEY,
  user_id BIGINT NOT NULL,
  course_id BIGINT NULL,
  bundle_id BIGINT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
```

→ Insgesamt **0 neue große Tabellen**, nur 1 kleine Token-Tabelle + Spalten-Erweiterungen.
