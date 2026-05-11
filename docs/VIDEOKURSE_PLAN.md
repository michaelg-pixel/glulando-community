# Glulando Lite – Videokurse System

**Stand:** Mai 2026 | **Branch:** `glulando-lite`

---

## 1. Vision

Admin erstellt Videokurse mit externen Video-Links (YouTube, Vimeo, Loom etc.).  
Member sieht alle Kurse in einer Grid-Übersicht im „Kurse"-Space.  
Kauf läuft über Digistore24 → IPN schaltet Kurs frei.  
Kurse erscheinen als Verkaufs-Posts im Feed mit CTA-Button.

---

## 2. Space „Kurse"

### Menü links
```
📚 Kurse
  └ Alle Kurse      → Grid-Übersicht (alle Angebote)
  └ Meine Kurse     → nur gekaufte Kurse
```

### Grid-Übersicht (alle Kurse)
- Kacheln: Thumbnail, Titel, Teaser, Preis, Badge „Neu" / „Bestseller"
- Gekaufte Kurse: Progress-Balken + „Weiter lernen"-Button
- Nicht gekaufte: „Mehr erfahren"-Button → Kurs-Detailseite
- Filter: Alle / Gekauft / Kostenlos

### Kurs-Detailseite (im Feed-Bereich)
- Verkaufstext: Headline, Bullet-Points, Vorschau-Video (erste Lektion frei)
- CTA-Button → DS24-Checkout-Link (mit Admin-DS24-ID)
- Nach Kauf: Button wechselt zu „Jetzt starten"
- Linke Spalte: Modul/Lektionen-Akkordeon (nur für Käufer)

---

## 3. Kurs-Struktur

```
Course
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
- **Kostenlos** – auch ohne Kauf sichtbar (Vorschau/Lead-Magnet)

### Modul-Status
- Gesperrte Lektionen: grau + 🔒
- Abgeschlossene Lektionen: ✓ grün
- Aktuelle Lektion: farblich hervorgehoben

---

## 4. Feed-Integration

### Kurs-Post (neuer Post-Typ)
Admin kann manuell oder automatisch (KI) einen Kurs-Post erstellen:

```
┌──────────────────────────────────────────┐
│ [Thumbnail]                              │
│ Kursname – Headline                      │
│ Teaser-Text (2-3 Zeilen)                 │
│                                          │
│ ✓ Was du lernst:                         │
│   • Punkt 1                              │
│   • Punkt 2                              │
│   • Punkt 3                              │
│                                          │
│ [🎓 Jetzt für 99€ kaufen →]              │
└──────────────────────────────────────────┘
```

- CTA-Button verlinkt auf DS24-Checkout
- Nach Kauf: Button wechselt zu „Kurs öffnen"
- KI-Experten können ebenfalls Kurs-Empfehlungs-Posts generieren
- Post-Typ: `course_promo` (eigenes Rendering)

---

## 5. DS24-Integration

- Pro Kurs: `ds24_product_id` hinterlegen
- IPN-Webhook (`/api/webhooks/digistore`) → `course_purchases`-Eintrag anlegen
- Refund-IPN → `course_purchases.status = 'refunded'`, Zugang gesperrt
- Mehrere Kurse mit je eigener DS24-Produkt-ID möglich
- Optional: Bundle (mehrere Kurse unter einer DS24-ID)

---

## 6. DB-Schema

```sql
-- Kurse
CREATE TABLE courses (
  id               BIGINT AUTO_INCREMENT PRIMARY KEY,
  tenant_id        BIGINT NOT NULL,
  title            VARCHAR(255) NOT NULL,
  slug             VARCHAR(255) NOT NULL,
  description      TEXT,
  sales_headline   VARCHAR(255),
  sales_bullets    JSON,           -- ["Punkt 1", "Punkt 2"]
  thumbnail        VARCHAR(500),
  preview_video    VARCHAR(500),   -- erste Lektion frei
  price            DECIMAL(8,2) DEFAULT 0,
  ds24_product_id  VARCHAR(100),
  is_published     BOOLEAN DEFAULT FALSE,
  is_free          BOOLEAN DEFAULT FALSE,
  sort_order       INT DEFAULT 0,
  created_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_tenant (tenant_id)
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

-- Käufe
CREATE TABLE course_purchases (
  id              BIGINT AUTO_INCREMENT PRIMARY KEY,
  user_id         BIGINT NOT NULL,
  course_id       BIGINT NOT NULL,
  tenant_id       BIGINT NOT NULL,
  ds24_order_id   VARCHAR(100),
  status          ENUM('active','refunded') DEFAULT 'active',
  purchased_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY unique_purchase (user_id, course_id)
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
```

---

## 7. Admin-UI

### Kurs anlegen/bearbeiten
- Titel, Beschreibung, Verkaufstext (Headline + Bullets)
- Thumbnail-Upload + Vorschau-Video-URL
- Preis + DS24-Produkt-ID
- Veröffentlichen / Entwurf

### Module & Lektionen
- Drag & Drop Reihenfolge
- Pro Lektion: Video-URL, Text, PDF-Upload, Freischalt-Typ
- Zeitgesteuert: Datum-Picker für `unlock_at`
- Fortschrittsbasiert: Checkbox „erst nach vorheriger Lektion"

### Kurs-Post generieren
- Button „Als Feed-Post veröffentlichen"
- Admin kann Text anpassen, KI kann Verkaufstext generieren
- Sofort oder geplant

---

## 8. Member-UI

### Kurs-Player (Detailseite)
- Linke Spalte: Akkordeon-Menü Module/Lektionen (sticky)
- Mitte: Video-Embed (YouTube/Vimeo iFrame) + Beschreibung
- Unter Video: PDF-Download (falls vorhanden) + Notizen-Feld
- Mobile: Linke Spalte als Drawer (Hamburger-Trigger)

### Video-Embed
- YouTube/Vimeo: Standard iFrame-Embed
- Andere URLs: `<video>`-Tag als Fallback
- Autoplay nächste Lektion nach Abschluss (opt-in)

---

## 9. Gamification (aus COURSES_POINTS_PLAN.md)

| Event | Punkte |
|---|---|
| Lektion abgeschlossen | +20 |
| Modul abgeschlossen | +50 |
| Kurs vollständig | +200 |
| Kurs bewertet | +15 |

- Badge `🏆 Kurs-Profi` nach erstem abgeschlossenen Kurs
- Optionaler Feed-Post bei Kursabschluss: „[Name] hat [Kurs] abgeschlossen 🎓"

---

## 10. Umsetzungs-Reihenfolge

| Schritt | Aktion | Aufwand |
|---|---|---|
| 1 | DB-Tabellen anlegen (6 Tabellen) | Klein |
| 2 | `CourseController` – Admin CRUD (Kurs/Modul/Lektion) | Mittel |
| 3 | Admin-UI: Kurs anlegen + Module/Lektionen verwalten | Mittel |
| 4 | Space „Kurse" + Grid-Übersicht (Member) | Mittel |
| 5 | Kurs-Detailseite + Video-Player + Akkordeon | Mittel |
| 6 | DS24-IPN → Kurs freischalten | Klein |
| 7 | Feed-Post Typ `course_promo` + Rendering | Klein |
| 8 | Fortschritts-Tracking + Notizen | Klein |
| 9 | Drip-Content (Datum + Fortschritt) | Klein |
| 10 | Gamification: Punkte + Badge bei Abschluss | Klein |
| 11 | KI-Experten Kurs-Empfehlungs-Posts | Klein |
| 12 | scripts.json bumpen + SW-Update + CF-Purge | Klein |

---

## 11. Offene Entscheidungen

- [ ] Zertifikat nach Kursabschluss? (PDF-Generator oder nur Badge)
- [ ] Bewertungssystem (Sterne 1–5) pro Kurs?
- [ ] Kurs-Kommentare je Lektion oder nur im Feed?
- [ ] Bundle-Verkauf: mehrere Kurse unter einer DS24-ID?
