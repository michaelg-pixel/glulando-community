# 🎬 Video-Kurs-Pipeline — Architektur & Implementierungsplan

## Ziel
Admin klickt "Kurs mit KI generieren" → bekommt fertigen Videokurs mit Videos, Voice-Over, Thumbnails.

## Pipeline-Schritte

```
Schritt 1: LLM → Kursstruktur + vollständige Skripte pro Kapitel
Schritt 2: TTS → Voice-Over Audio pro Kapitel (ElevenLabs / Google TTS / OpenAI TTS)
Schritt 3: fal.ai → Thumbnail pro Kurs + Hintergrundbild pro Kapitel
Schritt 4: FFmpeg → Hintergrundbild + Voice-Audio → MP4-Video pro Kapitel
Schritt 5: Bunny.net → Video hochladen → Streaming-URL
Schritt 6: DB → Kurs + Videos automatisch anlegen
```

## Neue Dateien

| Datei | Zweck |
|---|---|
| `src/services/TtsService.php` | ElevenLabs + Google TTS + OpenAI TTS |
| `src/services/VideoRenderService.php` | FFmpeg: Bild + Audio → MP4 |
| `src/services/CourseGeneratorPipeline.php` | Orchestrator: alle Schritte |
| `src/controllers/CourseGeneratorController.php` | API-Endpoints für Pipeline |

## API-Endpoints (neu)

```
POST /api/v1/admin/generate/course-complete   → Pipeline starten
GET  /api/v1/admin/generate/course-progress/{id} → Fortschritt abfragen
```

## DB-Erweiterung

```sql
ALTER TABLE content_generation_jobs
  ADD COLUMN pipeline_step VARCHAR(50) NULL AFTER status,
  ADD COLUMN pipeline_progress INT DEFAULT 0 AFTER pipeline_step,
  ADD COLUMN pipeline_total INT DEFAULT 0 AFTER pipeline_progress,
  ADD COLUMN voice_provider VARCHAR(50) NULL AFTER pipeline_total,
  ADD COLUMN chapter_results JSON NULL AFTER voice_provider;
```

## TTS Provider-Vergleich

| Provider | Key-Spalte | Qualität | Kosten/10 Min | Credits |
|---|---|---|---|---|
| ElevenLabs | `elevenlabs_api_key` | Premium | ~€0,50 | 6 |
| OpenAI TTS | `openai_api_key` | Mittel | ~€0,15 | 3 |
| Google TTS | `google_tts_key` | Gut/günstig | ~€0,03 | 1 |

## Video-Rendering (FFmpeg)

Einfaches Layout: Hintergrundbild (1920x1080) + Voice-Audio = MP4
- Kein Remotion nötig, FFmpeg ist auf dem Server verfügbar
- Slide-Wechsel optional: 1 Bild pro Kapitel oder Kapitel-Titel als Text-Overlay

## Credit-Kosten Gesamt

| Paket | ElevenLabs | Google TTS |
|---|---|---|
| 1 Kapitel (10 Min) | 12 Credits | 7 Credits |
| 5 Kapitel Kurs | 56 Credits | 31 Credits |
| 10 Kapitel Kurs | 112 Credits | 62 Credits |
