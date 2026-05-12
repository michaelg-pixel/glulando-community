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

## 3. UI-Darstellung (Member-Sicht)

### 3.1 Grid-Übersicht im Space „Kurse"
Erreichbar über linkes Hauptmenü → „📚 Kurse"

```
┌─────────────────────────────────────────────────────────┐
│  Alle Kurse  |  Meine Kurse  |  Bundles                 │
├─────────────────────────────────────────────────────────┤
│  ┌─────────┐  ┌─────────┐  ┌─────────┐  ┌─────────┐    │
│  │ [thumb] │  │ [thumb] │  │ [thumb] │  │ [thumb] │    │
│  │         │  │         │  │ NEU     │  │ BUNDLE  │    │
│  │ Titel   │  │ Titel   │  │ Titel   │  │ Titel   │    │
│  │ 99€     │  │ ✓ 40%   │  │ 49€     │  │ 199€    │    │
│  │ [Info]  │  │ [Weiter]│  │ [Info]  │  │ [Info]  │    │
│  └─────────┘  └─────────┘  └─────────┘  └─────────┘    │
└─────────────────────────────────────────────────────────┘
```

- **Kacheln:** Thumbnail, Titel, Teaser, Preis, Badges (NEU / BUNDLE / KOSTENLOS)
- **Gekauft:** Progress-Balken (z.B. „✓ 40%") + Button „Weiter lernen"
- **Nicht gekauft:** Button „Info" → Kurs-Detailseite
- **Filter-Tabs:** Alle / Meine Kurse / Bundles
- **Mobile:** 2 Spalten statt 4, sonst gleich

### 3.2 Kurs-Detailseite (= Verkaufsseite im Feed-Bereich)
Erreichbar via Klick auf Kachel ODER über Feed-Post-CTA

```
┌──────────────────────────────────────────────────┐
│  ◀ zurück zur Kursübersicht                      │
├──────────────────────────────────────────────────┤
│                                                  │
│  [VORSCHAU-VIDEO LÄUFT HIER]                     │
│   (erstes Video mit is_free_preview=1)           │
│                                                  │
│  HEADLINE DES KURSES                             │
│  Untertitel / kurzer Hook                        │
│                                                  │
│  Verkaufstext / Beschreibung                     │
│  (Mehrere Absätze, formatierbar)                 │
│                                                  │
│  Was du in diesem Kurs lernst:                   │
│  ✓ Punkt 1                                       │
│  ✓ Punkt 2                                       │
│  ✓ Punkt 3                                       │
│  ✓ Punkt 4                                       │
│                                                  │
│  Modul-Übersicht:                                │
│  ▸ Modul 1: Einführung (3 Lektionen)             │
│  ▸ Modul 2: Grundlagen (5 Lektionen)             │
│  ▸ Modul 3: Profi-Tipps (4 Lektionen)            │
│                                                  │
│  ┌──────────────────────────────────────────┐    │
│  │  🎓  JETZT FÜR 99€ KAUFEN  →             │    │
│  └──────────────────────────────────────────┘    │
│  Sicheres Bezahlen über Digistore24              │
└──────────────────────────────────────────────────┘
```

- **Nach Kauf:** Button wechselt zu „▶ JETZT STARTEN" → führt zu Player
- **CTA-Button:** Verlinkt auf `courses.digistore_product_id`-Checkout

### 3.3 Player-Ansicht (nach Kauf, 3-Spalten-Layout)

```
┌────┬──────────────────┬─────────────────────────┬─────────┐
│ M  │ MODULE/LEKTIONEN │   [VIDEO LÄUFT HIER]    │ Widget  │
│ E  │                  │                         │ Sidebar │
│ N  │ ▼ Modul 1        │   Lektion 3:            │         │
│ Ü  │   ✓ Lektion 1    │   „Verkaufstexte"       │ 🏆      │
│    │   ✓ Lektion 2    │                         │ Punkte  │
│ (  │   ▶ Lektion 3 ●  │   ───────────────       │ 245     │
│ S  │   🔒 Lektion 4   │                         │         │
│ I  │                  │   Beschreibung:         │ Top 5   │
│ D  │ ▼ Modul 2 🔒     │   In dieser Lektion...  │ Member  │
│ E  │   (gesperrt –    │                         │ ...     │
│ B  │    in 3 Tagen)   │   📎 PDF herunterladen  │         │
│ A  │                  │                         │         │
│ R  │ ▼ Modul 3 🔒     │   Notizen:              │         │
│    │                  │   [_________________]   │         │
│ )  │ Fortschritt:     │                         │         │
│    │ ▓▓▓░░░ 40%       │   [✓ Lektion als        │         │
│    │                  │      abgeschlossen      │         │
│    │ [🏆 Zertifikat]  │      markieren]         │         │
│    │  (nach Abschl.)  │                         │         │
└────┴──────────────────┴─────────────────────────┴─────────┘
```

- **Linke Spalte** (Module/Lektionen-Akkordeon):
  - Sticky beim Scrollen
  - ✓ grün = abgeschlossen
  - ▶ farblich hervorgehoben = aktuelle
  - 🔒 grau = gesperrt (mit Drip-Hinweis „in X Tagen")
  - Fortschrittsbalken pro Kurs
  - Zertifikat-Download-Button nach Abschluss
- **Mitte** (Hauptbereich):
  - Video-Embed (YouTube/Vimeo iFrame oder `<video>`-Tag)
  - Titel + Beschreibung
  - PDF-Download falls vorhanden
  - Notizen-Feld (persistiert pro User/Lektion in `lesson_notes`)
  - Button „Als abgeschlossen markieren" → triggert Punkte + Progress
- **Rechte Spalte** (Widget-Sidebar):
  - Standard-Community-Widgets (Punkte, Leaderboard etc.)
  - Kann bei wenig Platz ausgeblendet werden

**Mobile-Layout:**
- Linke Spalte wird zur **Drawer** (Hamburger-Icon oben links)
- Video nimmt volle Breite ein
- Rechte Widget-Sidebar entfällt komplett
- Akkordeon öffnet sich von links über Swipe oder Tap

### 3.4 Feed-Post-Typ `course_promo` (im normalen Community-Feed)

```
┌──────────────────────────────────────────────────┐
│ 🤖 KI-Experte „Anna"      •      vor 2h          │
│                                                  │
│ Hey Community, ich bin gerade durch den neuen    │
│ Kurs durch und MUSSTE den hier teilen 👇         │
│                                                  │
│ ┌──────────────────────────────────────────┐    │
│ │  [Thumbnail des Kurses]                   │    │
│ │                                           │    │
│ │  KURSNAME                                 │    │
│ │  Kurzer Verkaufstext (1-2 Sätze)          │    │
│ │                                           │    │
│ │  ✓ Punkt 1                                │    │
│ │  ✓ Punkt 2                                │    │
│ │  ✓ Punkt 3                                │    │
│ │                                           │    │
│ │  [🎓 Jetzt für 99€ kaufen →]              │    │
│ └──────────────────────────────────────────┘    │
│                                                  │
│ ❤️ 12   💬 3 Kommentare                          │
└──────────────────────────────────────────────────┘
```

- **CTA-Button verlinkt auf:** DS24-Checkout direkt ODER auf Kurs-Detailseite (Admin entscheidet)
- **Nach Kauf:** Button wechselt zu „▶ Kurs öffnen"
- **Kommentare:** wie bei jedem Feed-Post möglich
- **AI-Label:** Pflicht bei KI-generierten Posts (EU AI Act Art. 50)

### 3.5 Dankesseite (`/kurs/danke/{slug}?token=...`)

```
┌──────────────────────────────────────────────────┐
│                                                  │
│              ✅                                  │
│         Kauf erfolgreich!                        │
│                                                  │
│      Willkommen zu [Kursname]                    │
│                                                  │
│   📧 Deine Zugangsdaten wurden an                │
│      anna@example.com gesendet.                  │
│                                                  │
│   💳 Abbuchung erfolgt durch                     │
│      Digistore24 GmbH                            │
│      [Link kopieren 📋]                          │
│                                                  │
│   ┌─────────────────────────────────────┐        │
│   │   🎓  JETZT ZUM KURS  →             │        │
│   └─────────────────────────────────────┘        │
│                                                  │
│   Probleme? support@glulando.de                  │
│                                                  │
└──────────────────────────────────────────────────┘
```

- Vollbild auf Mobile, zentriert auf Desktop
- Klick auf „Jetzt zum Kurs" → Auto-Login via Token → Player

---

## 4. UI-Darstellung (Admin-Sicht)

### 4.1 Ohne Kauf des Add-Ons
```
Menüpunkt „Kurse" → Klick →
┌──────────────────────────────────────────────────┐
│  🔒  Videokurs-Modul nicht aktiviert             │
│                                                  │
│  Erstelle deine eigenen Videokurse und           │
│  verkaufe sie direkt aus der Community.          │
│                                                  │
│  Was du bekommst:                                │
│  ✓ Unbegrenzte Kurse + Module + Lektionen        │
│  ✓ Bundle-Verkauf                                │
│  ✓ Zertifikate                                   │
│  ✓ Drip-Content (zeitgesteuerte Freischaltung)   │
│  ✓ Automatischer Zugang nach DS24-Kauf           │
│                                                  │
│  ┌────────────────────────────────────────┐      │
│  │  Jetzt für 777€ freischalten  →         │      │
│  └────────────────────────────────────────┘      │
└──────────────────────────────────────────────────┘
```

### 4.2 Mit Kauf – Kurs-Verwaltung
```
┌──────────────────────────────────────────────────┐
│  Meine Kurse                  [+ Neuer Kurs]     │
├──────────────────────────────────────────────────┤
│  ┌─────────┐  ┌─────────┐  ┌─────────┐           │
│  │ [thumb] │  │ [thumb] │  │ + Neu   │           │
│  │ Kurs A  │  │ Kurs B  │  │         │           │
│  │ ●       │  │ Entwurf │  │         │           │
│  │ 42 Käufe│  │         │  │         │           │
│  │ [Edit]  │  │ [Edit]  │  │         │           │
│  └─────────┘  └─────────┘  └─────────┘           │
│                                                  │
│  Bundles                      [+ Neues Bundle]   │
│  ┌─────────┐                                     │
│  │ Bundle 1│                                     │
│  └─────────┘                                     │
└──────────────────────────────────────────────────┘
```

### 4.3 Kurs-Editor
- **Tab 1:** Grunddaten (Titel, Slug, Thumbnail, Verkaufstext, Bullets)
- **Tab 2:** Preis + DS24 (Produkt-ID, Thank-You-URL, Sales-Page-URL)
- **Tab 3:** Module + Lektionen (Drag & Drop, Video-URLs, PDFs, Drip-Settings)
- **Tab 4:** Zertifikat (Design + Bedingungen aus `course_certificates`)
- **Tab 5:** Vorschau + Veröffentlichen (Entwurf/Live-Toggle)
- **Button:** „Als Feed-Post veröffentlichen" → erstellt `course_promo`-Post

---

## 5. Existierende Infrastruktur (Wiederverwendung)

### DB-Tabellen (alle vorhanden, keine neuen!)
| Tabelle | Zweck |
|---|---|
| `courses` | Kurs (mit `digistore_product_id`, `payment_provider`, `thankyou_page_id`, `price`) |
| `course_modules` | Module (mit `drip_days`, `drip_type`) |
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
- Admin-CRUD für Kurse: nicht klar vorhanden → **neu bauen** als `AdminCourseController`

---

## 6. Was fehlt / muss gebaut werden

1. **Admin-UI:** Kurs-CRUD (Listenansicht + Editor)
   - `AdminCourseController` (~250 Zeilen, gegated mit `hasPurchased('video_courses')`)
   - Views: `views/admin/courses/index.php`, `editor.php`
2. **Member-UI:** „Kurse"-Space mit Grid + Detailseite + Player
   - `MemberCourseController` (~200 Zeilen)
   - Views: `views/community/courses/grid.php`, `detail.php`, `player.php`
3. **Feed-Post Typ `course_promo`**
   - `posts.post_type = 'course_promo'` + `posts.course_id`
   - JS-Patch für Rendering (~80 Zeilen)
4. **Dankesseite** `/kurs/danke/{slug}?token=...`
   - Route + Controller (~80 Zeilen)
5. **Auto-Login-Token** für Email-Links (`course_access_tokens`)
6. **Bundle-Verkauf-Flow** im DS24-IPN

### Mailjet (vorhanden, neue Templates)
- Template „Kurs-Zugang nach Kauf"
- Template „Bundle-Zugang nach Kauf"

---

## 7. Käufer-Flow (komplett)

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
7. Dankesseite (siehe §3.5)
        ↓
8. Parallel: PlatformPurchaseMailService.send() via Mailjet
   - Begrüßung mit Name + Login-Link mit Auto-Login-Token
   - Bei Neukunde: Passwort
   - Hinweis "Abbuchung durch Digistore24 GmbH"
        ↓
9. Klick auf "Jetzt zum Kurs" → Auto-Login → Player-Ansicht
```

---

## 8. Freischalt-Logik (vorhanden!)

`course_modules.drip_type` ENUM bietet bereits:
- `immediate` → sofort verfügbar
- `days_after_enrollment` → X Tage nach Kauf
- `days_after_previous` → X Tage nach vorigem Modul
- `fixed_date` → festes Datum

`course_videos.drip_days` → Drip pro Lektion zusätzlich  
`course_videos.is_free_preview` → kostenlose Vorschau (für Sales-Page)

---

## 9. Bundles

`course_bundles`-Tabelle vorhanden:
- `name`, `description`, `bundle_price`, `courses` JSON (Liste der Kurs-IDs)
- `stripe_price_id` vorhanden → **`digistore_product_id` ergänzen**

**Bundle-Kauf-Flow:**
- IPN-Webhook erkennt Bundle-Produkt-ID
- Erstellt `course_enrollments` für **jeden** Kurs aus `course_bundles.courses` JSON
- Member sieht alle in „Meine Kurse" (Filter zeigt zusätzlich Bundle-Badge)

---

## 10. Zertifikate (vorhanden!)

`course_certificates`-Tabelle bietet vollständiges Custom-Design:
- Titel, Subtitle, Beschreibung, Issuer-Name, Signatur-URL
- Logo, Hintergrund-Bild/Farbe, Akzentfarbe
- Bedingungen: `require_all_videos`, `require_all_quizzes`, `min_quiz_score`

**Statt PDF-Upload:** Admin pflegt Konfiguration im UI, System rendert PDF dynamisch on-the-fly.

Falls Admin lieber fixes PDF hochlädt → optional `certificate_pdf_url`-Spalte ergänzen.

---

## 11. Kommentare

- **NUR im Community-Feed** (Feed-Post `course_promo`)
- `LessonDiscussionController` / `lesson_discussions`-Tabelle **NICHT nutzen**
- Keine Kommentar-Sektion in Lesson-Player-UI

---

## 12. Umsetzungs-Reihenfolge

| # | Aktion | Wiederverwendung | Aufwand |
|---|---|---|---|
| 1 | DS24-Produkt 75457 + Admin-Gating-Flow testen | `FeatureService` | Klein |
| 2 | Spalten ergänzen (siehe §15) | – | Klein |
| 3 | `AdminCourseController` bauen | – | Mittel |
| 4 | Admin-Editor: Kurs + Module + Lektionen + Bundle | – | Mittel |
| 5 | „Kurse"-Space anlegen, Grid-Ansicht | `SpacesController` | Mittel |
| 6 | Kurs-Detailseite | – | Klein |
| 7 | Lesson-Player (3-Spalten) | – | Mittel |
| 8 | Feed-Post-Typ `course_promo` | `PostController` | Klein |
| 9 | DS24-IPN für `course_enrollments` (Kurs+Bundle) | `BillingController`, `CourseCheckoutService` | Klein |
| 10 | Dankesseite + Auto-Login-Token | – | Klein |
| 11 | Mailjet-Templates | `PlatformPurchaseMailService` | Klein |
| 12 | Drip-Content prüfen | `CourseChapterService` | Klein |
| 13 | Punkte + Badge bei Abschluss | `CourseRewardSync`, `GamificationService` | Klein |
| 14 | Zertifikat-Generierung | `course_certificates` | Mittel |
| 15 | KI-Experten Kurs-Empfehlungs-Posts | `CommunityAutoPostController` | Klein |
| 16 | scripts.json bumpen + SW + CF-Purge | – | Klein |

---

## 13. Entscheidungen (geklärt)

- ✅ Admin-Zugriff nur nach DS24-Kauf des Add-Ons `video_courses` (777€, Produkt 75457)
- ✅ Bestehende Infrastruktur maximal wiederverwenden
- ✅ Pro Kurs eigene DS24-Thank-You-URL
- ✅ Pflicht-Hinweis „Abbuchung durch Digistore24 GmbH" auf Dankesseite + Email
- ✅ Zugangs-Email nach Kauf via Mailjet
- ✅ Zertifikat: `course_certificates` Custom-Design, optional PDF-Upload als Fallback
- ✅ Bewertungen: nein
- ✅ Kommentare: nur Community-Feed, nicht pro Lektion
- ✅ Bundles: mit eigener DS24-Produkt-ID

---

## 14. Was ist neu vs. alt übernommen?

| Bereich | Alt (übernommen) | Neu (für Anforderungen) |
|---|---|---|
| DB-Tabellen | ✅ alle 10 Tabellen | – |
| Services (Checkout, Mail, Completion) | ✅ alle 9 Services | – |
| Drip-Content-Logik | ✅ | – |
| Feature-Gating | ✅ `FeatureService` | – |
| Zertifikate (Datenstruktur) | ✅ `course_certificates` | – |
| Grid-Übersicht im „Kurse"-Space | – | ✅ neu (UI) |
| Verkaufstext-Layout in Kurs-Detailseite | – | ✅ neu (UI) |
| 3-Spalten-Player mit Akkordeon | – | ✅ neu (UI) |
| Feed-Post-Typ `course_promo` | – | ✅ neu |
| DS24-Dankesseite pro Kurs | – | ✅ neu |
| Pflicht-Hinweis „Abbuchung durch DS24" | – | ✅ neu |
| Auto-Login per Email-Token | – | ✅ neu |
| Bundles mit DS24-Produkt-ID | teils alt (Stripe) | ✅ DS24-Erweiterung |
| Mobile-Drawer-Layout | – | ✅ neu |

---

## 15. Minimale DB-Migration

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

-- Optional Token-Tabelle:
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

→ **0 neue große Tabellen**, nur 1 kleine Token-Tabelle + Spalten-Erweiterungen.
