# ✂️ Clip Extractor — Long-to-Short Video AI
> Feature Spec · Status: Roadmap · Noch nicht implementiert  
> Ähnlich: Opus Pro (opus.pro)  
> Voraussetzung: FFmpeg ✅ (`/usr/bin/ffmpeg` auf srv1183920 bestätigt)

---

## 🎯 Feature-Ziel

Ein langes Video (Webinar, Podcast, Kurs-Lektion, YouTube-Video) wird hochgeladen oder per URL eingegeben. Die KI analysiert das Transkript, bewertet jeden möglichen Clip mit einem **Hook-Score** und schneidet automatisch die besten 3–5 Shorts heraus — mit eingebrannten Untertiteln im gewählten Stil.

**Output:** Fertige MP4-Dateien (9:16) für TikTok, Instagram Reels, YouTube Shorts.

---

## 🔄 Workflow

```
1. Input
   └── Video-Upload (MP4/MOV) ODER YouTube-URL
       └── Max. Länge: 60 Min · Max. Dateigröße: 500 MB

2. Transkription
   └── Whisper via OpenAI API (oder fal.ai Whisper-Endpoint)
   └── Output: vollständiges Transkript mit Zeitstempeln (SRT-Format)

3. KI-Analyse (Claude / Gemini)
   └── Transkript wird segmentiert (je ~30–90 Sekunden)
   └── Jedes Segment bekommt Hook-Score (0–100):
       - Emotionaler Trigger     (0–25)
       - Cliffhanger-Potential   (0–25)
       - Zielgruppen-Relevanz    (0–25)
       - Sprach-Energie / Tempo  (0–25)
   └── Top 3–5 Clips werden ausgegeben

4. Clip-Vorschau (Admin/Member wählt)
   └── Tabelle: Clip-Titel · Zeitstempel · Hook-Score · Vorschau-Button
   └── User kann Auswahl anpassen (ablehnen / hinzufügen)

5. Schrift-Konfiguration (je Clip oder global)
   └── Font: Impact / Bold / Montserrat / Custom Upload
   └── Textfarbe + Highlight-Farbe (aktives Wort Karaoke-Style)
   └── Position: oben / mitte / unten
   └── Style: statisch / Karaoke (Wort für Wort) / Satz für Satz
   └── Schriftgröße: S / M / L

6. Rendering via FFmpeg
   └── Video auf 9:16 croppen (center-crop oder smart-crop)
   └── Untertitel via drawtext-Filter einbrennen
   └── Output: MP4 H.264, 1080x1920, AAC Audio

7. Download / Bibliothek
   └── ZIP mit allen Clips
   └── Einzeldownload pro Clip
   └── Clips in Member-Asset-Bibliothek gespeichert (48h TTL)
```

---

## 🏆 Hook-Score System

Claude analysiert jeden Clip und gibt strukturiertes JSON zurück:

```json
{
  "clips": [
    {
      "start": "00:04:32",
      "end": "00:05:18",
      "title": "Der Moment als alles kippte",
      "transcript_snippet": "Ich hatte keine 100 Euro mehr auf dem Konto...",
      "hook_score": 91,
      "score_breakdown": {
        "emotional_trigger": 24,
        "cliffhanger": 23,
        "relevance": 22,
        "energy": 22
      },
      "hook_reason": "Persönliche Krisengeschichte mit sofortigem Identifikationspotenzial"
    }
  ]
}
```

---

## 🛠️ Technischer Stack

| Komponente | Tool | Anmerkung |
|---|---|---|
| Video-Upload | PHP `move_uploaded_file` | `/uploads/video_jobs/{uuid}/` |
| YouTube-URL Input | `yt-dlp` CLI (apt install yt-dlp) | Prüfen ob erlaubt/installierbar |
| Transkription | OpenAI Whisper API | `audio/transcriptions` Endpoint |
| KI-Analyse | Claude (primär) / Gemini | Transkript → Hook-Scores |
| Video-Schnitt | FFmpeg `-ss -to -c:v` | Schnell via Stream-Copy |
| Untertitel-Overlay | FFmpeg `drawtext` Filter | `.srt` → FFmpeg subtitles |
| 9:16 Crop | FFmpeg `crop=ih*9/16:ih` | Center-Crop |
| Packaging | PHP `ZipArchive` | Bereits in PHP 8.5 |
| Job-Queue | Async via DB-Status-Polling | `clip_jobs` Tabelle |

---

## 🗄️ Datenbank-Schema

```sql
CREATE TABLE clip_jobs (
    id           BIGINT PRIMARY KEY AUTO_INCREMENT,
    webapp_id    BIGINT NOT NULL,
    user_id      BIGINT NOT NULL,
    status       ENUM('uploading','transcribing','analyzing','rendering','done','error') DEFAULT 'uploading',
    input_type   ENUM('upload','youtube_url') DEFAULT 'upload',
    input_path   VARCHAR(500),
    input_url    VARCHAR(500),
    duration_sec INT,
    transcript   LONGTEXT,
    ai_analysis  JSON,
    credits_used INT DEFAULT 0,
    error_msg    TEXT,
    created_at   TIMESTAMP DEFAULT NOW(),
    updated_at   TIMESTAMP DEFAULT NOW() ON UPDATE NOW()
);

CREATE TABLE clip_results (
    id           BIGINT PRIMARY KEY AUTO_INCREMENT,
    job_id       BIGINT NOT NULL,
    webapp_id    BIGINT NOT NULL,
    user_id      BIGINT NOT NULL,
    clip_index   INT,
    title        VARCHAR(300),
    start_sec    FLOAT,
    end_sec      FLOAT,
    hook_score   INT,
    score_detail JSON,
    hook_reason  TEXT,
    file_path    VARCHAR(500),
    file_size_kb INT,
    font_config  JSON,
    expires_at   TIMESTAMP,
    created_at   TIMESTAMP DEFAULT NOW()
);
```

---

## 💸 Credits & Pricing

| Aktion | Credits |
|---|---|
| Video transkribieren (bis 10 Min) | 2 Credits |
| Video transkribieren (10–30 Min) | 4 Credits |
| Video transkribieren (30–60 Min) | 7 Credits |
| Hook-Score Analyse (alle Clips) | 2 Credits |
| Pro Clip rendern (mit Untertiteln) | 3 Credits |
| **Beispiel: 30 Min Video, 5 Clips** | **~16 Credits** |

---

## 🎨 Schrift-Konfiguration UI

```
┌──────────────────────────────────────────┐
│ 🎨 Untertitel-Style                      │
│                                          │
│ Font:    [Impact ▾]                      │
│ Größe:   [S]  [M ●]  [L]                │
│ Farbe:   [■ Weiß ▾]                     │
│ Highlight:[■ Gelb ▾] (aktives Wort)     │
│ Position: [Oben] [Mitte] [Unten ●]      │
│ Stil:    [● Karaoke] [Satz] [Statisch]  │
│                                          │
│ Vorschau: [Ich hatte keine 100 Euro...]  │
└──────────────────────────────────────────┘
```

---

## ⚙️ Implementierungs-Phasen

### Phase A — Backend (Voraussetzung)
- [ ] `ClipExtractorController.php` (max. 300 Zeilen → ggf. aufteilen)
- [ ] `clip_jobs` + `clip_results` DB-Tabellen anlegen
- [ ] Whisper-Integration (OpenAI API) für Transkription
- [ ] FFmpeg-Service für Schnitt + Overlay
- [ ] Job-Status-Polling Endpoint (`GET /api/v1/clips/jobs/{id}/status`)

### Phase B — KI-Analyse
- [ ] Claude-Prompt für Hook-Score Analyse
- [ ] JSON-Output validieren + in DB speichern
- [ ] Fallback auf Gemini wenn Claude nicht verfügbar

### Phase C — Frontend
- [ ] Upload-Wizard (3 Schritte: Upload → Analyse → Konfiguration)
- [ ] Clip-Auswahl mit Hook-Score Cards
- [ ] Schrift-Konfigurator mit Live-Vorschau
- [ ] Fortschrittsanzeige (Server-Sent Events oder Polling)
- [ ] Download-Bereich mit Ablaufdatum

### Phase D — Optimierung
- [ ] Smart-Crop (Gesichtserkennung für optimalen Bildausschnitt)
- [ ] Batch-Rendering (alle Clips gleichzeitig)
- [ ] YouTube-URL Input via `yt-dlp`

---

## 📌 Offene Fragen

1. **yt-dlp** auf Server prüfen: `sudo which yt-dlp` — für YouTube-Input
2. **Max. Upload-Größe** in Nginx anpassen: `client_max_body_size 500M`
3. **Render-Zeit** schätzen: ~2–3x Echtzeit bei FFmpeg → 10 Min Video = ~20 Sek
4. **Speicher-TTL**: Clips nach 48h automatisch löschen (Cronjob)
5. **Parallelisierung**: mehrere FFmpeg-Jobs gleichzeitig → Server-Last prüfen

---

## 🔗 Einordnung in den Agent-Plan

Dieses Feature ist eine **Erweiterung von Phase 2.3** (Reels/Shorts Creator) aus `glulando_agent_plan-1.md`.

- Phase 2.3 = KI erstellt *neue* Shorts aus generierten Assets
- Clip Extractor = KI extrahiert *beste Momente* aus *bestehendem* Video

Beide Features nutzen FFmpeg als gemeinsame Engine und können denselben `FfmpegService.php` teilen.

**Empfohlene Implementierungsreihenfolge:**  
Phase 1 → Phase 2.3 → **Clip Extractor** → Phase 5
