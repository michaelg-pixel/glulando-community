# Glulando Visual Page Builder — Architekturplan

## Konzept
Thrive Architect / Elementor-Style Drag & Drop Editor.
Kein starrer Section-Editor — visueller Canvas mit Element-Palette.

## Datenmodell
**KEIN** sections/columns/elements Tabellen-Split.
Alles in einem JSON-Feld `landing_pages.page_data` (LONGTEXT):

```json
{
  "sections": [
    {
      "id": "s_abc12",
      "bg": "#ffffff",
      "bgImage": "",
      "padding": "60px 0",
      "columns": [
        {
          "id": "c_def34",
          "width": "1/2",
          "elements": [
            {
              "id": "e_ghi56",
              "type": "headline",
              "content": { "text": "Willkommen", "tag": "h2" },
              "styles": { "fontSize": "36px", "color": "#1f2937", "textAlign": "center" }
            }
          ]
        }
      ]
    }
  ],
  "globalStyles": {
    "fontFamily": "Inter",
    "primaryColor": "#8b5cf6",
    "bgColor": "#ffffff",
    "textColor": "#1f2937"
  }
}
```

## Spalten-Layouts
| Key | Beschreibung | Grid |
|-----|-------------|------|
| `1` | Volle Breite | `1fr` |
| `1/2 1/2` | 2 gleich | `1fr 1fr` |
| `1/3 2/3` | Links schmal | `1fr 2fr` |
| `2/3 1/3` | Rechts schmal | `2fr 1fr` |
| `1/3 1/3 1/3` | 3 gleich | `1fr 1fr 1fr` |
| `1/4 1/4 1/4 1/4` | 4 gleich | `1fr 1fr 1fr 1fr` |
| `1/4 1/2 1/4` | Mitte breit | `1fr 2fr 1fr` |
| `1/4 3/4` | Links mini | `1fr 3fr` |
| `3/4 1/4` | Rechts mini | `3fr 1fr` |

## Element-Typen (Phase 1)
| Typ | Beschreibung |
|-----|-------------|
| `headline` | H1-H4, inline-editierbar |
| `text` | Rich-Text (contenteditable) |
| `image` | Upload oder URL, alt, border-radius |
| `button` | Text, Link, Größe, Form, Animation, Farbe |
| `video` | YouTube, Vimeo, Wistia, Custom URL |
| `divider` | Linie, Farbe, Dicke |
| `spacer` | Höhe einstellbar |
| `icon` | FontAwesome Icon + Text |
| `countdown` | Evergreen oder Fixed |
| `testimonial` | Quote, Author, Rating, Bild |
| `price_box` | Preis, Features, Button, Badge |
| `faq` | Accordion Items |
| `list` | Checkmark-Liste |
| `columns` | Verschachtelte Spalten |

## Dateistruktur
```
public/assets/js/
  admin-lp-builder-core.js      — Canvas, DnD, Save/Load, Undo (~280 Zeilen)
  admin-lp-builder-sidebar.js   — Element-Palette rechts (~200 Zeilen)
  admin-lp-builder-elements.js  — Element-Renderer + Inline-Edit (~280 Zeilen)
  admin-lp-builder-settings.js  — Settings-Panel links (~250 Zeilen)

src/controllers/
  LandingPageBuilderController.php — API: load, save, publish, render (~200 Zeilen)
```

## API Endpoints
| Method | Path | Beschreibung |
|--------|------|-------------|
| GET | `/api/admin/lp-builder/{id}` | Lade page_data JSON |
| POST | `/api/admin/lp-builder/{id}/save` | Speichere page_data (draft) |
| POST | `/api/admin/lp-builder/{id}/publish` | Render HTML + publish (Credits) |
| POST | `/api/admin/lp-builder/upload` | Bild-Upload |

## Editor-Layout (3-Panel)
```
┌──────────┬──────────────────────┬──────────┐
│ Settings │      Canvas          │ Elements │
│  Panel   │   (Live Preview)     │  Palette │
│  (Left)  │                      │  (Right) │
│          │  ┌────────────────┐  │          │
│ - Farben │  │   Section 1    │  │ Text     │
│ - Größen │  │ ┌────┬────────┐│  │ Headline │
│ - Fonts  │  │ │Col1│  Col2  ││  │ Image    │
│ - etc.   │  │ │    │        ││  │ Button   │
│          │  │ └────┴────────┘│  │ Video    │
│          │  └────────────────┘  │ ...      │
│          │                      │          │
│          │  [+ Section]         │          │
└──────────┴──────────────────────┴──────────┘
        ┌─────────────────────────┐
        │ 💾 Save  👀 Preview  🚀 │
        └─────────────────────────┘
```

## Mobile: Sidebar wird Bottom-Sheet
Auf < 768px: Settings-Panel + Element-Palette als Slide-Up Sheet.
Canvas wird Vollbreite. Touch-DnD via long-press + drag.

## Render-Pipeline
1. Admin editiert im Builder → JSON in `page_data`
2. "Publish" → `LandingPageBuilderController::publish()`
3. PHP rendert JSON → HTML (Tailwind-basiert) → speichert in `body_html`
4. Public Route `/p/{slug}` liefert `body_html` wie bisher

## Credits
- Editieren im Builder: **GRATIS** (kein AI-Call)
- Publish: **Credits** nur wenn KI-generierte Inhalte genutzt (AI-Headlines etc.)
- Manueller Publish ohne KI: **GRATIS** oder 1 Credit flat

## Undo/Redo
JSON-History Array im JS-State (max 50 Einträge).
Ctrl+Z / Ctrl+Y.

## DnD-Engine
HTML5 Drag and Drop API:
- `dragstart` auf Element-Palette → `dataTransfer.setData('element-type', 'headline')`
- `dragover` auf Column-Dropzone → Drop-Indikator anzeigen
- `drop` → Element in JSON einfügen → Canvas re-rendern
- Zwischen Columns: Element raus + in neue Column rein
- Sections: Drag-Handle oben → Reihenfolge ändern

## Phase 2 (später)
- Templates/Vorlagen laden
- KI-Section-Generator ("Generiere mir eine Testimonial-Section")
- Global-Styles Editor (CSS-Variablen)
- Custom CSS pro Element
- Animations per Element
- Responsive-Override pro Breakpoint
