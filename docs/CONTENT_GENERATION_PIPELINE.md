# Content Generation Pipeline — Architektur

## Ueberblick

Die Content-Generierung fuer Videokurse und Webinare folgt einem 6-stufigen Prozess,
der sicherstellt, dass jeder generierte Inhalt transformativ (Kurse) oder
conversion-optimiert (Webinare) ist.

## Die 6 Steps

### Step 1: Mehrstufige Generierung (`ContentPromptTemplates`)
- NIE alles in einem Prompt — erst Struktur, dann pro Modul/Abschnitt
- Kurs: Punkt A → Punkt B Transformation mit Micro-Ergebnissen
- Webinar: Hook → 3 Secrets → Stack → Close Framework
- Admin prueft Struktur VOR der Skript-Generierung

### Step 2: Nischen-RAG (`ContentRagEnricher`)
- Zieht Admin-eigenen Content aus Qdrant (PDFs, Kurse, Posts)
- Bestehende Skripte als Tonalitaets-Referenz
- Community-Posts fuer Schreibstil-Analyse
- WebApp-Profil fuer Nischen-Kontext
- Ergebnis: KI schreibt wie der Admin, nicht wie ChatGPT

### Step 3: Beispiel-Bibliothek (`NicheExampleLibrary`)
- 2-3 bewaehrte Strukturen pro Nische als Few-Shot-Examples
- Fitness, Business, Ernaehrung, Mindfulness, Social Media, Finanzen
- KI lernt aus konkreten Erfolgsmustern statt abstrakten Regeln
- Wird als Kontext in Prompt-Templates eingebaut

### Step 4: Self-Review (`ContentSelfReviewer`)
- KI bewertet eigenes Ergebnis auf 5-6 Dimensionen (Score 1-10)
- Bei Score < 7: automatische Ueberarbeitung mit konkretem Feedback
- Kurs-Kriterien: Transformation, Flow, Micro-Ergebnisse, Mindset-Shift
- Webinar-Kriterien: Hook-Staerke, Belief-Shifts, Offer-Stack, Urgency
- Ergebnisse werden in `content_reviews` geloggt

### Step 5: Admin-Preview (`ContentPreviewService`)
- Admin sieht jeden Abschnitt einzeln
- Aktionen: Approve, Regenerate, Ton aendern, Kuerzer/Laenger, Manuell editieren
- KI regeneriert NUR den betroffenen Teil — nicht alles neu
- Zustand in `content_generation_previews` persistiert

### Step 6: Conversion-Tracking (`ContentConversionTracker`)
- Speichert Struktur-Signaturen + Metriken pro Nische
- Nach 50+ generierten Inhalten: datenbasierte Empfehlungen
- Metriken: Completion-Rate, Conversion-Rate, Watch-%, Revenue
- Insights werden in zukuenftige Prompts eingebaut

## DB-Tabellen

- `content_performance` — Tracking aller generierten Inhalte + Metriken
- `content_reviews` — Self-Review Ergebnisse
- `content_generation_previews` — Admin-Preview Zustand

## Pipeline-Flow

```
Admin gibt Kontext ein (Thema, Zielgruppe, Punkt A/B)
    ↓
ContentRagEnricher holt Admin-eigenen Content
    ↓
NicheExampleLibrary liefert Few-Shot-Examples
    ↓
ContentPromptTemplates.courseStructure() → Struktur generieren
    ↓
ContentSelfReviewer.reviewCourseStructure() → Score pruefen
    ↓ (bei Score < 7: Auto-Iteration)
ContentPreviewService → Admin prueft + editiert Struktur
    ↓
Pro Modul/Abschnitt:
    ContentPromptTemplates.courseLesson() → Skript generieren
    ContentSelfReviewer.reviewScript() → Score pruefen
    ContentPreviewService → Admin prueft + editiert
    ↓
ContentPreviewService.finalize() → Alles zusammenfuehren
    ↓
CourseGeneratorPipeline / WebinarVideoPipeline → TTS + Render + Upload
    ↓
ContentConversionTracker → Performance tracken
```

## Dateien

| Datei | Funktion |
|-------|----------|
| `ContentPromptTemplates.php` | Prompt-Templates fuer Kurs + Webinar |
| `ContentRagEnricher.php` | Admin-Content aus Qdrant + DB |
| `NicheExampleLibrary.php` | Beispielstrukturen pro Nische |
| `ContentSelfReviewer.php` | KI-Selbstbewertung + Auto-Iteration |
| `ContentPreviewService.php` | Admin-Preview + Edit-Loop |
| `ContentConversionTracker.php` | Performance-Tracking + Insights |
