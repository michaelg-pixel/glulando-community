# Glulando Lite – Videokurse System

**Stand:** Mai 2026 | **Branch:** `glulando-lite`

---

## 1. Vision

Admin erstellt Videokurse mit externen Video-Links (YouTube, Vimeo, Loom etc.).  
Member sieht alle Kurse in einer Grid-Übersicht im „Kurse"-Space.  
Kauf läuft über Digistore24 → IPN schaltet Kurs frei.  
Kurse erscheinen als Verkaufs-Posts im Feed mit CTA-Button.  
Bundles (mehrere Kurse als Paket) möglich.

---

## 2. Space „Kurse"

### Menü links
```
📚 Kurse
  └ Alle Kurse      → Grid-Übersicht (alle Angebote inkl. Bundles)
  └ Meine Kurse     → nur gekaufte Kurse
```

### Grid-Übersicht
- Kacheln: Thumbnail, Titel, Teaser, Preis, Badge „Neu" / „Bundle"
- Gekaufte Kurse: Progress-Balken + „Weiter lernen"-Button
- Nicht gekaufte: „Mehr erfahren" → Kurs-Detailseite
- Filter: Alle / Gekauft / Kostenlos / Bundles

### Kurs-Detailseite (im Feed-Bereich)
- Verkaufstext: Headline, Bullet-Points, Vorschau-Video (erste Lektion frei)
- CTA-Button → DS24-Checkout-Link
- Nach Kauf: Button wechselt zu „Jetzt starten"
- Linke Spalte: Modul/Lektionen-Akkordeon (nur für Käufer)

---

## 3. Kurs-Struktur

```
Course (oder Bundle = mehrere Courses)
 └── Module (Kapitel)
      └── Lesson
           ├── Video-URL (YouTube / Vimeo / Loom / beliebig)
           ├── Beschreibung / Text
           ├── Dokument-Upload (PDF, max. 20 MB, VPS)
           └── Notizen-Feld (Member)
```

### Freischalt-Logik pro Lektion
- **Sofort** – immer verfügbar nach Kauf
- **Datum** – ab bestimmtem Datum sichtbar (Drip-Content)
- **Fortschritt** – erst nach Abschluss der vorherigen Lektion
- **Kostenlos** – auch ohne Kauf sichtbar (Vorschau)

### Modul-Status
- Gesperrte Lektionen: grau + 🔒
- Abgeschlossene Lektionen: ✓ grün
- Aktuelle Lektion: farblich hervorgehoben

---

## 4. Käufer-Flow (komplett)

```
1. Klick auf CTA "Jetzt kaufen" im Feed oder Kurs-Detail
        ↓
2. Weiterleitung zu individueller DS24-Verkaufsseite (pro Kurs/Bundle)
        ↓
3. Kunde zahlt auf DS24 (Standard-Checkout)
        ↓
4. DS24 sendet IPN-Webhook an glulando.de/api/webhooks/digistore
        ↓
5. Backend prüft: Email bereits Member dieser Community?
   ├─ JA  → Kurs(e) zugeordnet (course_purchases-Eintrag)
   └─ NEIN → Auto-Account erstellt (Random-Passwort + Membership)
        ↓
6. DS24 leitet auf individuelle Glulando-Dankesseite:
   https://{subdomain}.glulando.de/kurs/danke/{slug}?token={access_token}
        ↓
7. Dankesseite zeigt:
   ✅ "Kauf erfolgreich – Willkommen zu [Kursname]"
   📧 "Deine Zugangsdaten wurden per Email an [email] gesendet"
   💳 "Abbuchung erfolgt durch Digistore24 GmbH"
   🎓 [ JETZT ZUM KURS → ]
        ↓
8. Parallel: Email via Mailjet
   - Login-URL mit Auto-Login-Token
   - Bei Neukunde: Passwort + Aufforderung zu ändern
   - Direktlink zum gekauften Kurs/Bundle
   - Hinweis "Abbuchung durch Digistore24 GmbH"
        ↓
9. Klick auf "Jetzt zum Kurs" → Auto-Login → Kurs-Player öffnet
```

### DS24-Dankesseite pro Kurs
- **Admin trägt bei Kurs-Anlage die DS24-Thank-You-URL ein**  
  (DS24 verwaltet pro Produkt eine eigene Thank-You-URL → Admin kopiert sie)
- Standard-URL-Format: `https://{subdomain}.glulando.de/kurs/danke/{slug}`
- Auf der Dankesseite: Pflicht-Hinweis "Abbuchung erfolgt durch Digistore24 GmbH" (als kopierbarer Text-Link)

---

## 5. DS24-Integration

- Pro Kurs: `ds24_product_id` + `ds24_thankyou_url` hinterlegen
- IPN-Webhook (`/api/webhooks/digistore`):
  - Event `payment_made` → `course_purchases` mit `status='active'`
  - Event `refund_made` → `status='refunded'`, Zugang gesperrt
- Bundle: ein DS24-Produkt → IPN schaltet **alle Kurse des Bundles** frei
- Mailjet-Trigger nach Kauf: Welcome-Email mit Auto-Login-Token

---

## 6. Bundle-System

### Admin legt Bundle an
- Bundle = Sammlung mehrerer existierender Kurse
- Eigener Preis (z.B. günstiger als Summe der Einzelpreise)
- Eigene DS24-Produkt-ID + eigene Thank-You-URL
- Eigene Verkaufstext + Thumbnail

### Beim Kauf eines Bundles
- IPN-Webhook erkennt Bundle-Produkt
- Erstellt für **jeden enthaltenen Kurs** einen `course_purchases`-Eintrag
- Member sieht alle Kurse in „Meine Kurse"

### DB-Tabelle
```sql
course_bundles (
  id, tenant_id, title, slug, description, sales_headline,
  sales_bullets, thumbnail, price, ds24_product_id,
  ds24_thankyou_url, is_published, sort_order, created_at
)
course_bundle_items (
  bundle_id, course_id, position
)
```

---

## 7. Zertifikate

- **Admin lädt fertige PDF-Vorlage pro Kurs hoch** (kein Generator nötig)
- Beim Kurs-Abschluss: Member sieht Button „🏆 Zertifikat herunterladen"
- Optional: Personalisierung im PDF (Name eingebrannt via TCPDF oder einfach generisches PDF)
- Speicher-Pfad: `storage/certificates/{tenant_id}/{course_id}.pdf`
- DB: `courses.certificate_pdf VARCHAR(500) NULL`

---

## 8. DB-Schema

```sql
-- Kurse
CREATE TABLE courses (
  id                BIGINT AUTO_INCREMENT PRIMARY KEY,
  tenant_id         BIGINT NOT NULL,
  title             VARCHAR(255) NOT NULL,
  slug              VARCHAR(255) NOT NULL,
  description       TEXT,
  sales_headline    VARCHAR(255),
  sales_bullets     JSON,
  thumbnail         VARCHAR(500),
  preview_video     VARCHAR(500),
  certificate_pdf   VARCHAR(500),       -- Admin-Upload
  price             DECIMAL(8,2) DEFAULT 0,
  ds24_product_id   VARCHAR(100),
  ds24_thankyou_url VARCHAR(500),       -- URL die Admin in DS24 einträgt
  is_published      BOOLEAN DEFAULT FALSE,
  is_free           BOOLEAN DEFAULT FALSE,
  sort_order        INT DEFAULT 0,
  created_at        TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_tenant (tenant_id),
  UNIQUE KEY unique_slug (tenant_id, slug)
);

-- Module
CREATE TABLE course_modules (
  id         BIGINT AUTO_INCREMENT PRIMARY KEY,
  course_id  BIGINT NOT NULL,
  title      VARCHAR(255) NOT NULL,
  position   INT DEFAULT 0,
  is_free    BOOLEAN DEFAULT FALSE,
  INDEX idx_course (course_id)
);

-- Lektionen
CREATE TABLE course_lessons (
  id             BIGINT AUTO_INCREMENT PRIMARY KEY,
  module_id      BIGINT NOT NULL,
  title          VARCHAR(255) NOT NULL,
  video_url      VARCHAR(500),
  content        TEXT,
  pdf_path       VARCHAR(500),
  position       INT DEFAULT 0,
  is_free        BOOLEAN DEFAULT FALSE,
  unlock_type    ENUM('instant','date','progress') DEFAULT 'instant',
  unlock_at      DATETIME NULL,
  duration_min   INT DEFAULT 0,
  INDEX idx_module (module_id)
);

-- Käufe (Einzelkurs UND Bundle-Kurse landen hier)
CREATE TABLE course_purchases (
  id              BIGINT AUTO_INCREMENT PRIMARY KEY,
  user_id         BIGINT NOT NULL,
  course_id       BIGINT NOT NULL,
  tenant_id       BIGINT NOT NULL,
  ds24_order_id   VARCHAR(100),
  bundle_id       BIGINT NULL,         -- gesetzt wenn über Bundle erworben
  status          ENUM('active','refunded') DEFAULT 'active',
  purchased_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY unique_purchase (user_id, course_id)
);

-- Bundles
CREATE TABLE course_bundles (
  id                BIGINT AUTO_INCREMENT PRIMARY KEY,
  tenant_id         BIGINT NOT NULL,
  title             VARCHAR(255) NOT NULL,
  slug              VARCHAR(255) NOT NULL,
  description       TEXT,
  sales_headline    VARCHAR(255),
  sales_bullets     JSON,
  thumbnail         VARCHAR(500),
  price             DECIMAL(8,2) DEFAULT 0,
  ds24_product_id   VARCHAR(100),
  ds24_thankyou_url VARCHAR(500),
  is_published      BOOLEAN DEFAULT FALSE,
  sort_order        INT DEFAULT 0,
  created_at        TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_tenant (tenant_id)
);

CREATE TABLE course_bundle_items (
  bundle_id  BIGINT NOT NULL,
  course_id  BIGINT NOT NULL,
  position   INT DEFAULT 0,
  PRIMARY KEY (bundle_id, course_id)
);

-- Fortschritt
CREATE TABLE course_progress (
  id           BIGINT AUTO_INCREMENT PRIMARY KEY,
  user_id      BIGINT NOT NULL,
  lesson_id    BIGINT NOT NULL,
  completed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY unique_progress (user_id, lesson_id)
);

-- Notizen
CREATE TABLE lesson_notes (
  id         BIGINT AUTO_INCREMENT PRIMARY KEY,
  user_id    BIGINT NOT NULL,
  lesson_id  BIGINT NOT NULL,
  content    TEXT,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY unique_note (user_id, lesson_id)
);

-- Auto-Login Tokens (für Email-Links nach Kauf)
CREATE TABLE course_access_tokens (
  token        VARCHAR(64) PRIMARY KEY,
  user_id      BIGINT NOT NULL,
  course_id    BIGINT NULL,
  bundle_id    BIGINT NULL,
  expires_at   DATETIME NOT NULL,
  used_at      DATETIME NULL,
  created_at   TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
```

---

## 9. Admin-UI

### Kurs anlegen/bearbeiten
- Titel, Beschreibung, Verkaufstext (Headline + Bullets)
- Thumbnail-Upload + Vorschau-Video-URL
- Preis + DS24-Produkt-ID + **DS24-Thank-You-URL**
- Zertifikat-PDF Upload (optional)
- Veröffentlichen / Entwurf

### Bundle anlegen
- Eigener Titel, Beschreibung, Verkaufstext
- Kurse auswählen (Multi-Select aus eigenen Kursen)
- Bundle-Preis + DS24-Produkt-ID + Thank-You-URL
- Veröffentlichen / Entwurf

### Module & Lektionen
- Drag & Drop Reihenfolge
- Pro Lektion: Video-URL, Text, PDF-Upload, Freischalt-Typ
- Zeitgesteuert: Datum-Picker
- Fortschrittsbasiert: Checkbox

### Kurs-Post generieren
- Button „Als Feed-Post veröffentlichen"
- KI kann Verkaufstext generieren
- Sofort oder geplant

---

## 10. Member-UI

### Kurs-Player (Detailseite)
- Linke Spalte: Akkordeon-Menü Module/Lektionen (sticky)
- Mitte: Video-Embed + Beschreibung
- Unter Video: PDF-Download + Notizen-Feld
- Mobile: Linke Spalte als Drawer
- Nach Kursabschluss: Button „🏆 Zertifikat herunterladen"

### Video-Embed
- YouTube/Vimeo: iFrame-Embed
- Andere URLs: `<video>`-Fallback
- Autoplay nächste Lektion (opt-in)

### Kommentare
- **NUR im Community-Feed**, keine Lektion-Kommentare
- Admin kann Kurs-Post erstellen → dort diskutieren Member

---

## 11. Dankesseite (Pflicht-Elemente)

```
┌─────────────────────────────────────────────┐
│  ✅ Kauf erfolgreich!                       │
│                                             │
│  Willkommen zu [Kursname]                   │
│                                             │
│  📧 Deine Zugangsdaten wurden an            │
│     [email] gesendet.                       │
│                                             │
│  💳 Abbuchung erfolgt durch                 │
│     Digistore24 GmbH                        │
│     [Link kopieren 📋]                      │
│                                             │
│       [ JETZT ZUM KURS → ]                  │
│                                             │
│  Probleme? support@glulando.de              │
└─────────────────────────────────────────────┘
```

### Zugangs-Email (Mailjet-Template)
- Betreff: „Dein Zugang zu [Kursname]"
- Inhalt:
  - Begrüßung mit Name
  - Login-Link (Auto-Login-Token)
  - Bei Neukunde: Passwort + Aufforderung zu ändern
  - Direktlink zum Kurs
  - Hinweis: „Abbuchung erfolgt durch Digistore24 GmbH"
  - Support-Email

---

## 12. Gamification

| Event | Punkte |
|---|---|
| Lektion abgeschlossen | +20 |
| Modul abgeschlossen | +50 |
| Kurs vollständig | +200 |

- Badge `🏆 Kurs-Profi` nach erstem abgeschlossenen Kurs
- Optionaler Feed-Post bei Kursabschluss

---

## 13. Umsetzungs-Reihenfolge

| Schritt | Aktion | Aufwand |
|---|---|---|
| 1 | DB-Tabellen anlegen (8 Tabellen) | Klein |
| 2 | `CourseController` – Admin CRUD | Mittel |
| 3 | `BundleController` – Bundle-Verwaltung | Klein |
| 4 | Admin-UI: Kurs + Bundle anlegen | Mittel |
| 5 | Space „Kurse" + Grid-Übersicht (Member) | Mittel |
| 6 | Kurs-Detailseite + Video-Player + Akkordeon | Mittel |
| 7 | DS24-IPN erweitern (Kurs + Bundle freischalten) | Klein |
| 8 | Dankesseite `/kurs/danke/{slug}` | Klein |
| 9 | Mailjet-Template + Auto-Login-Token | Klein |
| 10 | Feed-Post Typ `course_promo` | Klein |
| 11 | Fortschritts-Tracking + Notizen | Klein |
| 12 | Drip-Content (Datum + Fortschritt) | Klein |
| 13 | Zertifikat-Upload + Download-Button | Klein |
| 14 | Gamification: Punkte + Badge | Klein |
| 15 | KI-Experten Kurs-Empfehlungs-Posts | Klein |
| 16 | scripts.json bumpen + SW + CF-Purge | Klein |

---

## 14. Entscheidungen (geklärt)

- ✅ Zertifikat: Admin lädt fertige PDF-Vorlage hoch (kein Generator)
- ✅ Bewertungen: keine Sterne-Bewertung
- ✅ Kommentare: nur im Community-Feed, nicht pro Lektion
- ✅ Bundles: Admin kann mehrere Kurse als Bundle mit eigenem Preis verkaufen
- ✅ Pro Kurs/Bundle eigene DS24-Thank-You-URL (Admin trägt sie ein)
- ✅ Pflicht-Hinweis „Abbuchung durch Digistore24 GmbH" auf Dankesseite + in Email
- ✅ Zugangs-Email nach Kauf mit Auto-Login-Token
