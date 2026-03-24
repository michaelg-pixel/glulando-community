# KI-Editor-Copilot — Implementierungsplan

## Konzept
Die Marketing-KI (Bubble) kann direkt Landing Pages im Page Builder bearbeiten.
Admin wird vorher gefragt, KI zeigt Vorher/Nachher mit 2-3 Varianten, Admin waehlt.

## Datenmodell
- `landing_pages.page_data` = JSON mit sections > columns > elements
- Element-Typen: headline, text, button, list, testimonial, image, spacer
- Editierbar: headline.content.text, text.content.html, button.content.text/subtext, list.content.items, testimonial.content.quote

## API Endpoints

### GET /api/v1/admin/pages/{id}/ki-context
Gibt page_data als KI-lesbaren Kontext zurueck (nur editierbare Elemente).

### POST /api/v1/admin/pages/{id}/ki-edit
Body: { scope: "element"|"section"|"page", element_id?: "e_xxx", instruction: "CTA verbessern" }
Returns: { variants: [{ label, changes: [{element_id, field, old, new}] }], undo_key }

### POST /api/v1/admin/pages/{id}/ki-apply
Body: { variant_index: 0, undo_key: "xxx" }
Wendet die gewaehlte Variante an. Speichert Undo-Snapshot.

### POST /api/v1/admin/pages/{id}/ki-undo
Body: { undo_key: "xxx" }
Stellt vorherigen Zustand wieder her.

## Undo-Mechanismus
- Tabelle `ki_edit_history`: id, page_id, webapp_id, user_id, previous_data (JSON), undo_key, created_at
- Max 10 Eintraege pro Seite, aelteste werden geloescht

## Frontend (admin-ki-editor-copilot.js)
1. Ueberschreibt BubbleAgent._getPageContent() fuer Page-Builder-Seiten
2. Erkennt KI-Antworten mit ##KI_EDIT## Marker
3. Rendert Varianten-Widget in Bubble (Vorher/Nachher Cards)
4. Apply-Button -> PATCH -> Page Builder refresh
5. Undo-Chip nach Apply

## Credit-Kosten
- Element-Edit: 1 Credit
- Section-Edit: 2 Credits
- Page-Edit: 3 Credits
- Undo: kostenlos

## Files
1. `src/controllers/KiEditorCopilotController.php` (~250 Zeilen)
2. `src/routes/routes-ki-editor.php` (~30 Zeilen)
3. `public/assets/js/admin-ki-editor-copilot.js` (~280 Zeilen)
4. Migration: `ki_edit_history` Tabelle

## Phasen
- Phase 1: Backend API + Undo-Tabelle (dieser Chat)
- Phase 2: Frontend Varianten-Widget in Bubble
- Phase 3: A/B Test Auto-Erstellung
