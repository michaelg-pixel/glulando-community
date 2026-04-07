# Visual Quality Engine — Implementierungsplan

## Status: Phase 1 deployed ✅ (VisualQualityEngine.php)

---

## Architektur-Übersicht

```
CourseGeneratorPipeline
  │
  ├── VisualQualityEngine::resolve(webappId, price, niche)
  │     → { tier, slides_min, slides_max, use_broll, theme, ... }
  │
  ├── InfographicSlideService (GD-basiert, ALLE Tiers)
  │     → Titel-Slide, Key-Points, Highlight, Summary
  │     → NEU: Stats-Slide, Comparison, Checklist, Quote-Card
  │
  ├── PexelsService (Standard + Premium Tier)
  │     → B-Roll Clips passend zur Nische
  │     → Mehrere Clips pro Lektion (2-4)
  │
  ├── FalAiService (Premium Tier)
  │     → KI-generierte Bilder passend zum Lektionsinhalt
  │     → 2-3 Bilder pro Lektion
  │
  └── EnhancedVideoRenderer
        → Mischt alles: Slides + B-Roll + AI-Images
        → Ken Burns + Übergänge + Untertitel-Bar
```

---

## 3 Qualitäts-Stufen

### Basic (€0-49) — 7 Credits/Kapitel
- 4-6 GD-Infografik-Slides
- Ken Burns Zoom-Effekt
- Nischen-Farbthema
- Titel-Bar unten

### Standard (€50-197) — 9 Credits/Kapitel  
- 6-8 Visuals (Slides + B-Roll Mix)
- 2 Pexels B-Roll Clips (je 5-10 Sek)
- Pexels-Keywords aus Nischen-Profil
- Weichere Übergänge (Crossfade)
- Kapitel-Badge oben links

### Premium (€198+) — 14 Credits/Kapitel
- 8-12 Visuals
- 3-4 Pexels B-Roll Clips
- 2-3 fal.ai KI-Bilder (Flux Schnell)
- Animierte Infografiken
- Professionelle Übergänge
- Wasserzeichen/Branding optional

---

## Nischen-Profile (8 Kategorien)

| Kategorie | Nischen | Farben | Pexels-Keywords | Stil |
|-----------|---------|--------|-----------------|------|
| Fitness | sport, workout, gym | Rot/Orange | fitness workout, gym training | energetic |
| Wellness | meditation, stress, angst | Violett/Indigo | meditation peaceful, nature calm | calm |
| Business | geld, marketing, sales | Blau | business meeting, laptop | professional |
| Cooking | kochen, rezept, ernährung | Amber/Gold | cooking kitchen, fresh ingredients | warm |
| Tech | programmieren, ki, software | Cyan/Teal | technology abstract, coding | modern |
| Creative | design, foto, kunst | Lila/Pink | creative workspace, art studio | vibrant |
| Relationships | beziehung, dating, sozial | Rosa/Rot | people talking, happy couple | warm |
| Education | lernen, sprache, bildung | Grün/Emerald | studying books, classroom | clean |

---

## Implementierung — 4 Phasen

### Phase 1 ✅ DONE
- [x] `VisualQualityEngine.php` erstellt
- [x] Nischen-Profile mit 8 Kategorien
- [x] Preis-Tier Logik (basic/standard/premium)
- [x] Pexels-Keywords pro Nische + Lektion
- [x] fal.ai Prompt-Generator pro Nische

### Phase 2 — Pipeline-Integration (nächster Schritt)
- [ ] `CourseGeneratorPipeline` nutzt `VisualQualityEngine::resolve()`
- [ ] Preis aus `course_generation_queue.payload` an Pipeline übergeben
- [ ] `InfographicSlideService` bekommt Theme aus Engine (statt feste Palette)
- [ ] `EnhancedVideoRenderer` bekommt Visual-Config
- [ ] B-Roll: Mehrere Pexels-Clips statt nur 1

### Phase 3 — Erweiterte Slides
- [ ] Neue Slide-Typen: Stats, Checklist, Comparison, Process-Flow
- [ ] `extractFromScript()` erkennt Zahlen, Listen, Schritte im Skript
- [ ] Slide-Typ passend zum Inhalt wählen (nicht nur Key-Points)
- [ ] Bis zu 10 verschiedene Slides pro Lektion

### Phase 4 — Premium AI-Visuals
- [ ] fal.ai Bilder für Premium-Kurse generieren
- [ ] Google NotebookLM-Style Infografiken (via Gemini Structured Output)
- [ ] ChatGPT/DALL-E 3D-Cover-Boxen für Premium
- [ ] Animierte Übergänge (FFmpeg xfade Filter)
- [ ] Optional: KI-generierte B-Roll Videos (Kling/Minimax via fal.ai)

---

## Credit-Kosten pro Tier

| Tier | GD-Slides | Pexels | fal.ai | Gesamt/Kapitel |
|------|-----------|--------|--------|---------------|
| Basic | ✅ (0) | ❌ | ❌ | ~7 Credits |
| Standard | ✅ (0) | ✅ (+2) | ❌ | ~9 Credits |
| Premium | ✅ (0) | ✅ (+2) | ✅ (+5) | ~14 Credits |

*GD-Slides kosten keine API-Credits, nur CPU-Zeit*

---

## Dateien die geändert werden

```
GEÄNDERT:
  src/services/CourseGeneratorPipeline.php  — Visual-Config an Renderer
  src/services/InfographicSlideService.php  — Theme aus Engine statt fest
  src/services/EnhancedVideoRenderer.php    — B-Roll Mix + Visual-Config
  src/services/PexelsService.php            — fetchMultiple() für mehrere Clips

NEU:
  src/services/VisualQualityEngine.php      — ✅ Zentrale Steuerung
```
