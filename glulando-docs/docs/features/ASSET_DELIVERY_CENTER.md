# 📦 Asset-Delivery-Center — Mediathek für KI-generierte Assets

**Status:** In Umsetzung
**Betrifft:** Neuer Dashboard-Bereich "Meine Assets" für Members + Admins
**Priorität:** Hoch — Kernfeature für Business Navigator Output

---

## Problemstellung

Der KI Business Navigator erstellt Assets (Bilder, Videos, Texte, PDFs) für verschiedene Plattformen (Pinterest, YouTube, Etsy, Instagram etc.). Aktuell gibt es keinen zentralen Ort, wo der User diese Assets übersichtlich findet, in der Vorschau sieht und im richtigen Format downloaden kann.

**Ohne Asset-Center:** KI sagt "Fertig!" — aber wo sind die Dateien?
**Mit Asset-Center:** KI sagt "Fertig! Dein Paket liegt unter Meine Assets → [Link]"

---

## Konzept

### Asset-Pakete

Jeder KI-Task der Assets produziert, erstellt ein "Asset-Paket" — eine logische Gruppierung zusammengehöriger Dateien.

```
Asset-Paket = {
    Name:       "Pinterest Fitness Nische — 30 Pins"
    Plattform:  "pinterest"
    Typ:        "social_media_pack"
    Status:     "completed"
    Assets:     [30 Bilder + 1 CSV + 1 PDF-Anleitung]
    ZIP:        "paket_pinterest_fitness_2026-03-02.zip"
    Credits:    32
}
```

### Unterstützte Paket-Typen

```
social_media_pack    → Pinterest Pins, Instagram Posts, TikTok Covers
youtube_pack         → Video + Thumbnail + Beschreibung + Tags
course_pack          → Video-Kurs mit allen Materialien
ebook_pack           → PDF + Cover + Listing-Texte
etsy_pack            → Produktbilder + Listings + Tags
email_pack           → Email-Sequenz als HTML/Text
branding_pack        → Logos, Banner, Social Headers
custom_pack          → Beliebige Asset-Sammlung
```

### Plattform-Formate (automatisch)

| Plattform | Bild-Format | Video-Format |
|---|---|---|
| Pinterest | 1000×1500px (2:3) | — |
| Instagram Feed | 1080×1080px (1:1) | 1080×1080, max 60s |
| Instagram Reels/Story | 1080×1920px (9:16) | 1080×1920, max 90s |
| YouTube Thumbnail | 1280×720px (16:9) | — |
| YouTube Video | — | 1920×1080, MP4 |
| Facebook | 1200×630px | 1280×720 |
| TikTok | 1080×1920px (9:16) | 1080×1920, max 3min |
| Etsy Listing | 2000×2000px (1:1) | — |
| KDP Cover | 2560×1600px | — |
| LinkedIn | 1200×627px | 1920×1080 |

---

## Datenbank-Schema

### Tabelle: asset_packages

```sql
CREATE TABLE asset_packages (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    webapp_id BIGINT NOT NULL,
    user_id BIGINT NOT NULL,
    title VARCHAR(255) NOT NULL,
    description TEXT NULL,
    package_type ENUM(
        'social_media_pack','youtube_pack','course_pack',
        'ebook_pack','etsy_pack','email_pack',
        'branding_pack','custom_pack'
    ) NOT NULL DEFAULT 'custom_pack',
    platform VARCHAR(50) NULL,
    status ENUM('generating','completed','failed','partial') DEFAULT 'generating',
    total_assets INT DEFAULT 0,
    completed_assets INT DEFAULT 0,
    credits_used INT DEFAULT 0,
    zip_url VARCHAR(500) NULL,
    zip_size_bytes BIGINT NULL,
    generation_job_id INT NULL,
    metadata JSON NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_webapp_user (webapp_id, user_id),
    INDEX idx_status (status),
    INDEX idx_platform (platform),
    INDEX idx_created (created_at DESC)
);
```

### Tabelle: asset_items

```sql
CREATE TABLE asset_items (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    package_id BIGINT NOT NULL,
    webapp_id BIGINT NOT NULL,
    user_id BIGINT NOT NULL,
    file_name VARCHAR(255) NOT NULL,
    file_type ENUM('image','video','audio','document','text','archive') NOT NULL,
    mime_type VARCHAR(100) NULL,
    file_url VARCHAR(500) NOT NULL,
    thumbnail_url VARCHAR(500) NULL,
    file_size_bytes BIGINT NULL,
    width_px INT NULL,
    height_px INT NULL,
    duration_seconds INT NULL,
    platform_format VARCHAR(100) NULL,
    sort_order INT DEFAULT 0,
    title VARCHAR(255) NULL,
    description TEXT NULL,
    tags JSON NULL,
    metadata JSON NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_package (package_id),
    INDEX idx_webapp_user (webapp_id, user_id),
    INDEX idx_file_type (file_type),
    FOREIGN KEY (package_id) REFERENCES asset_packages(id) ON DELETE CASCADE
);
```

### Tabelle: asset_instructions

```sql
CREATE TABLE asset_instructions (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    package_id BIGINT NOT NULL,
    instruction_type ENUM('upload_guide','posting_plan','seo_tips','manual_steps') NOT NULL,
    title VARCHAR(255) NOT NULL,
    content_html LONGTEXT NOT NULL,
    sort_order INT DEFAULT 0,
    estimated_minutes INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (package_id) REFERENCES asset_packages(id) ON DELETE CASCADE
);
```

---

## API-Endpoints

### Member-Bereich

```
GET    /api/v1/assets                      → Liste aller Pakete (mit Filter)
GET    /api/v1/assets/{id}                 → Paket-Detail mit allen Items
GET    /api/v1/assets/{id}/download        → ZIP-Download des gesamten Pakets
GET    /api/v1/assets/{id}/items/{itemId}  → Einzelnes Asset downloaden
GET    /api/v1/assets/stats                → Statistiken (Anzahl, Speicher)
DELETE /api/v1/assets/{id}                 → Paket löschen
```

### Admin-Bereich

```
GET    /api/v1/admin/assets                → Alle Pakete aller Member
GET    /api/v1/admin/assets/stats          → Plattform-weite Asset-Statistiken
DELETE /api/v1/admin/assets/{id}           → Paket eines Members löschen
```

### KI-Agent Tool Calls (intern)

```
create_asset_package(user_id, title, type, platform)
    → Erstellt neues Paket, gibt package_id zurück

add_asset_to_package(package_id, file_url, file_name, type, dimensions)
    → Fügt einzelnes Asset zum Paket hinzu

add_instruction_to_package(package_id, type, title, content_html)
    → Fügt Anleitung zum Paket hinzu

finalize_package(package_id)
    → Setzt Status auf 'completed', generiert ZIP, benachrichtigt User

get_user_packages(user_id, platform?, type?)
    → Listet Pakete des Users (für KI-Kontext)
```

---

## Dashboard-UI

### Übersichtsseite "Meine Assets"

```
┌──────────────────────────────────────────────────────────────┐
│ 📦 Meine Assets                                    [Filter] │
│                                                              │
│ Filter: [Alle ▾] [Pinterest ▾] [YouTube ▾] [Diesen Monat ▾]│
│                                                              │
│ ┌── 📌 Pinterest-Paket "Fitness Nische" ─────────────────┐  │
│ │   02.03.2026 · 30 Assets · ✅ Fertig · 32 Credits       │  │
│ │   Formate: 1000×1500px                                   │  │
│ │   [👁️ Öffnen]  [⬇️ ZIP Download (12.4 MB)]             │  │
│ └──────────────────────────────────────────────────────────┘  │
│                                                              │
│ ┌── 🎥 YouTube-Paket "HIIT Training Video 5" ────────────┐  │
│ │   01.03.2026 · 5 Assets · ✅ Fertig · 35 Credits         │  │
│ │   Video 1080p + Thumbnail + Beschreibung                  │  │
│ │   [👁️ Öffnen]  [⬇️ ZIP Download (89.2 MB)]             │  │
│ └──────────────────────────────────────────────────────────┘  │
│                                                              │
│ ┌── ⏳ Email-Sequenz "Webinar Follow-up" ─────────────────┐  │
│ │   02.03.2026 · 8 Emails · 🔄 Wird erstellt...           │  │
│ │   Fortschritt: ████████░░ 6/8                             │  │
│ └──────────────────────────────────────────────────────────┘  │
│                                                              │
│ Speicher: 234.5 MB von 5 GB verwendet                       │
└──────────────────────────────────────────────────────────────┘
```

### Paket-Detailseite

```
┌──────────────────────────────────────────────────────────────┐
│ ← Zurück    📌 Pinterest-Paket "Fitness Nische"             │
│                                                              │
│ Erstellt: 02.03.2026 · 30 Assets · 32 Credits               │
│ Plattform: Pinterest · Format: 1000×1500px (2:3)            │
│                                                              │
│ [⬇️ ALLES ALS ZIP DOWNLOADEN (12.4 MB)]                    │
│                                                              │
│ ─── 🖼️ Pin-Grafiken (30) ─────────────────────────────────  │
│                                                              │
│ ┌────────┐ ┌────────┐ ┌────────┐ ┌────────┐                │
│ │  Pin 1 │ │  Pin 2 │ │  Pin 3 │ │  Pin 4 │                │
│ │ [Vorsc]│ │ [Vorsc]│ │ [Vorsc]│ │ [Vorsc]│                │
│ │  ⬇️    │ │  ⬇️    │ │  ⬇️    │ │  ⬇️    │                │
│ └────────┘ └────────┘ └────────┘ └────────┘                │
│ (... 26 weitere)                                            │
│                                                              │
│ ─── 📝 Begleit-Dateien ───────────────────────────────────  │
│                                                              │
│ 📄 Pin-Beschreibungen + Keywords (CSV)         [⬇️]        │
│ 📅 Posting-Plan 30 Tage (PDF)                  [⬇️]        │
│                                                              │
│ ─── 📖 Anleitungen ───────────────────────────────────────  │
│                                                              │
│ ▶ Upload-Anleitung für Pinterest (ca. 15 Min)               │
│   1. Boards auf Pinterest anlegen                           │
│   2. Pins hochladen (Drag & Drop)                           │
│   3. Beschreibungen + Links einfügen                        │
│   4. Zeitplan in Tailwind/Later importieren                 │
│                                                              │
│ [🗑️ Paket löschen]                                         │
└──────────────────────────────────────────────────────────────┘
```

---

## KI-Agent Integration

### Wie der Agent Asset-Pakete erstellt

```
Member: "Erstelle mir 30 Pinterest-Pins für meine Fitness-Nische"

KI-Agent intern:
1. create_asset_package(user_id, "Pinterest Fitness Nische", "social_media_pack", "pinterest")
   → package_id = 42

2. Für jeden Pin (30×):
   → Bild generieren via Gemini Image API (1000×1500px)
   → add_asset_to_package(42, bunny_url, "pin_01_5_uebungen.png", "image", {w:1000, h:1500})

3. Beschreibungen + Keywords generieren:
   → CSV erstellen
   → add_asset_to_package(42, csv_url, "beschreibungen_keywords.csv", "document")

4. Posting-Plan erstellen:
   → PDF generieren
   → add_asset_to_package(42, pdf_url, "posting_plan_30_tage.pdf", "document")

5. Upload-Anleitung:
   → add_instruction_to_package(42, "upload_guide", "Pinterest Upload-Anleitung", html_content)

6. finalize_package(42)
   → ZIP wird generiert
   → Status → "completed"
   → Notification an User: "Dein Pinterest-Paket ist fertig!"

KI-Agent antwortet:
"✅ Dein Pinterest-Paket ist fertig!
 30 Pin-Grafiken (1000×1500px) + Beschreibungen + Posting-Plan

 📦 Du findest alles unter: Dashboard → Meine Assets
 Oder klick hier: [Pinterest-Paket öffnen]

 Manuelle Schritte (ca. 15 Min):
 1. Boards auf Pinterest anlegen (10 Boards — Namen stehen im Paket)
 2. Pins hochladen (Drag & Drop)
 3. Beschreibungen einfügen (sind im CSV)

 Nächste Woche checke ich wie deine ersten Pins performen!"
```

### Kursempfehlung mit Asset-Bezug

```
KI-Agent:
"Übrigens — du bist gerade bei Modul 2 im Kurs 'Pinterest SEO Masterclass'.
 In Modul 3 lernst du wie du mit Rich Pins noch mehr Reichweite bekommst.
 Das würde perfekt zu deinen neuen Pins passen.

 [📺 Weiter zum Kurs]"
```

---

## Zusammenfassung

```
NEUE DB-TABELLEN:
├── asset_packages       (Paket-Metadaten, Status, ZIP-Link)
├── asset_items          (Einzelne Dateien mit Format-Info)
└── asset_instructions   (Upload-Anleitungen pro Paket)

NEUE API-ENDPOINTS:
├── GET    /api/v1/assets              (Member: Paket-Liste)
├── GET    /api/v1/assets/{id}         (Member: Paket-Detail)
├── GET    /api/v1/assets/{id}/download (Member: ZIP-Download)
├── GET    /api/v1/assets/stats        (Member: Statistiken)
├── DELETE /api/v1/assets/{id}         (Member: Paket löschen)
├── GET    /api/v1/admin/assets        (Admin: Alle Pakete)
├── GET    /api/v1/admin/assets/stats  (Admin: Statistiken)
└── DELETE /api/v1/admin/assets/{id}   (Admin: Paket löschen)

NEUE KI-AGENT TOOLS:
├── create_asset_package()
├── add_asset_to_package()
├── add_instruction_to_package()
├── finalize_package()
└── get_user_packages()

NEUER DASHBOARD-BEREICH:
├── /assets              (Meine Assets — Übersicht)
└── /assets/{id}         (Paket-Detail mit Vorschau + Download)
```