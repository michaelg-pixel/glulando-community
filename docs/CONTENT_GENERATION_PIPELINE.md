# Content Generation Pipeline — Architektur

## Ueberblick

Die Content-Generierung fuer Videokurse, Webinare, VSLs und Funnels folgt einem
6-stufigen Prozess mit vollstaendigem Lern-Loop: Das System lernt automatisch
aus echten Nutzungsdaten, welche Strukturen am besten funktionieren.

## Die 6 Steps

### Step 1: Mehrstufige Generierung (`ContentPromptTemplates`)
- NIE alles in einem Prompt — erst Struktur, dann pro Modul/Abschnitt
- Kurs: Punkt A → Punkt B Transformation mit Micro-Ergebnissen
- Webinar: Hook → 3 Secrets → Stack → Close Framework

### Step 2: Nischen-RAG (`ContentRagEnricher` v1.1)
- Qdrant Admin-Dokumente (PDFs, Texte)
- Bestehende Kurs-/Webinar-Skripte (Tonalitaet)
- Community-Posts (Schreibstil)
- WebApp-Profil (Nische)
- **NEU: Plattform-Learnings aus Qdrant** (Gewinner-Muster aller Admins)

### Step 3: Beispiel-Bibliothek (`NicheExampleLibrary`)
- 2-3 bewaehrte Strukturen pro Nische als Few-Shot-Examples
- Fitness, Business, Ernaehrung, Mindfulness, Social Media, Finanzen

### Step 4: Self-Review (`ContentSelfReviewer`)
- Score 1-10 auf 5-6 Dimensionen
- Bei Score < 7: automatische Ueberarbeitung

### Step 5: Admin-Preview (`ContentPreviewService`)
- Approve, Regenerate, Ton aendern, Kuerzer/Laenger, Manuell editieren

### Step 6: Performance-Tracking + Lern-Loop
- `ContentConversionTracker` v1.1 — trackt Kurse, Webinare, VSLs, Funnels
- `ContentMetricsCollector` — Cron taeglich, sammelt echte Nutzungsdaten
- `PerformanceLearningService` — Cron woechentlich, indexiert Gewinner in Qdrant

## Der Lern-Loop (geschlossener Kreislauf)

```
Admin erstellt Kurs/Webinar/VSL/Funnel
    ↓
ContentConversionTracker speichert Struktur-Signatur
    ↓
Members nutzen den Content (schauen Videos, besuchen Webinare, klicken Funnels)
    ↓
ContentMetricsCollector (CRON DAILY) sammelt echte Daten:
  - course_progress → Completion-Rate, Watch-%
  - webinar_watch_progress → Watch-%, Completed
  - funnels → Views, Conversions, Revenue
  - vsls → Views, CTA-Klicks
    ↓
content_performance Tabelle wird aktualisiert
    ↓
PerformanceLearningService (CRON WEEKLY) analysiert:
  - Identifiziert Top-Performer pro Nische
  - z.B. "Kurse mit Mindset-Modul haben 15% hoehere Completion"
  - z.B. "Webinare mit CTA ab Minute 28 konvertieren 3x besser"
  - z.B. "VSL-Funnels mit 5 Steps haben beste Conversion in Fitness"
    ↓
Gewinner-Muster → Qdrant Collection "glulando_learnings" indexiert
    ↓
Naechster Admin erstellt Content
    ↓
ContentRagEnricher zieht automatisch Plattform-Learnings
    ↓
KI baut datenbasierte Empfehlungen in den neuen Content ein
    ↓
Content wird besser → mehr Daten → bessere Empfehlungen → ...
```

## Cron-Zeitplan

| Cron | Service | Was passiert |
|------|---------|-------------|
| Daily | `ContentMetricsCollector` | Echte Metriken aus DB sammeln → content_performance |
| Daily | `FunnelAnalysisCronService` | Funnel-Health-Score berechnen |
| Weekly | `PerformanceLearningService` | Gewinner → Qdrant indexieren |

## DB-Tabellen

| Tabelle | Funktion |
|---------|----------|
| `content_performance` | Tracking aller Inhalte (course/webinar/vsl/funnel) + Metriken |
| `content_reviews` | Self-Review Ergebnisse |
| `content_generation_previews` | Admin-Preview Zustand |

## Datenquellen fuer Metriken

| Content-Typ | Quelle | Metriken |
|-------------|--------|----------|
| Kurse | `course_progress` | completion_rate, avg_watch_percent |
| Webinare | `webinar_watch_progress` | completion_rate, avg_watch_percent |
| VSLs | `funnels` + `vsls` | conversion_rate, total_views |
| Funnels | `funnels` + `funnel_step_views` | conversion_rate, revenue, views |

## Dateien

| Datei | Funktion |
|-------|----------|
| `ContentPromptTemplates.php` | Prompt-Templates Kurs + Webinar |
| `ContentRagEnricher.php` v1.1 | Admin-Content + Plattform-Learnings |
| `NicheExampleLibrary.php` | Few-Shot-Examples pro Nische |
| `ContentSelfReviewer.php` v1.1 | KI-Selbstbewertung + Auto-Iteration |
| `ContentPreviewService.php` v1.1 | Admin-Preview + Edit-Loop |
| `ContentConversionTracker.php` v1.1 | Tracking Kurs/Webinar/VSL/Funnel |
| `ContentMetricsCollector.php` | Cron: echte Metriken sammeln |
| `PerformanceLearningService.php` | Cron: Gewinner → Qdrant |
| `AiServiceHelper.php` | Statischer KI-Wrapper |
| `CourseGeneratorV2.php` | Orchestrator Kurs |
| `WebinarGeneratorV2.php` | Orchestrator Webinar |
| `ContentGeneratorV2Controller.php` | API-Controller |

## Deploy-Checklist

1. `git pull origin main`
2. `composer dump-autoload`
3. `sudo systemctl restart php8.5-fpm`
4. Qdrant Collection "glulando_learnings" wird beim ersten Cron-Lauf automatisch erstellt
5. Crons in CloudPanel aktivieren (falls noch nicht geschehen)
