# ✂️ Clip Extractor — Long-to-Short Video AI
> Feature Spec · Status: Roadmap · Noch nicht implementiert  
> Ähnlich: Opus Pro (opus.pro)  
> FFmpeg ✅ `/usr/bin/ffmpeg` · yt-dlp ✅ `/usr/local/bin/yt-dlp` — beide auf srv1183920 bestätigt

---

## 🎯 Feature-Ziel

Ein langes Video (Webinar, Podcast, Kurs-Lektion, YouTube-Video) wird hochgeladen oder per URL eingegeben. Die KI analysiert das Transkript, bewertet jeden möglichen Clip mit einem **Hook-Score** und schneidet automatisch die besten 3–5 Shorts heraus — mit eingebrannten Untertiteln im gewählten Stil.

**Output:** Fertige MP4-Dateien (9:16) für TikTok, Instagram Reels, YouTube Shorts.

---

## 🔑 Benötigte API-Integrationen (Admin muss selbst registrieren)

| Provider | Wozu | Pflicht | Registrierung |
|---|---|---|---|
| **OpenAI** | Whisper Transkription | ✅ Pflicht | platform.openai.com |
| **Replicate** 🔁 | Smart-Crop + Speaker Detection | ⚪ Optional | replicate.com — normale Selbstregistrierung |

> **Ohne Replicate-Key:** Feature fällt automatisch auf FFmpeg Center-Crop zurück — funktioniert problemlos für Talking-Head-Videos (Webinare, Podcasts).  
> **Ohne OpenAI-Key:** Feature nicht verfügbar (Transkription ist Pflicht).  
> Replicate ist im Provider-Katalog unter `/admin/integrations` → 🎬 Video eingetragen.

---

## 🔄 Workflow

```
1. Input
   └── Video-Upload (MP4/MOV) ODER YouTube-URL
       └── Max. Länge: 60 Min · Max. Dateigröße: 500 MB

2. Transkription
   └── Whisper via OpenAI API (audio/transcriptions)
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

6. Rendering
   └── Smart-Crop (wenn Replicate-Key vorhanden):
       → Replicate TalkNet-ASD: erkennt aktiven Sprecher
       → FFmpeg crop folgt dem Sprecher (9:16)
   └── Standard-Crop (kein Replicate-Key):
       → FFmpeg Center-Crop crop=ih*9/16:ih
   └── Untertitel via FFmpeg drawtext einbrennen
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

| Komponente | Tool | Status |
|---|---|---|
| Video-Upload | PHP `move_uploaded_file` | Implementieren |
| YouTube-URL Input | `yt-dlp` | ✅ `/usr/local/bin/yt-dlp` bestätigt |
| Transkription | OpenAI Whisper API | Admin hinterlegt Key in /admin/integrations |
| KI-Analyse | Claude (primär) / Gemini | Admin hinterlegt Key in /admin/integrations |
| Smart-Crop (optional) | Replicate TalkNet-ASD | Admin hinterlegt Key in /admin/integrations |
| Standard-Crop (immer) | FFmpeg `crop=ih*9/16:ih` | ✅ `/usr/bin/ffmpeg` bestätigt |
| Untertitel-Overlay | FFmpeg `drawtext` Filter | `.srt` → FFmpeg subtitles |
| Packaging | PHP `ZipArchive` | ✅ in PHP 8.5 eingebaut |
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

### Phase A — Backend
- [ ] `ClipExtractorController.php` (max. 300 Zeilen → ggf. aufteilen)
- [ ] `clip_jobs` + `clip_results` DB-Tabellen anlegen
- [ ] Whisper-Integration (OpenAI API via `webapp_api_integrations`)
- [ ] Replicate TalkNet-ASD Integration (optional, via `webapp_api_integrations`)
- [ ] FFmpeg-Service: Standard Center-Crop + Untertitel-Overlay
- [ ] Job-Status-Polling Endpoint (`GET /api/v1/clips/jobs/{id}/status`)

### Phase B — KI-Analyse
- [ ] Claude-Prompt für Hook-Score Analyse
- [ ] JSON-Output validieren + in DB speichern
- [ ] Fallback auf Gemini wenn Claude nicht verfügbar

### Phase C — Frontend
- [ ] Upload-Wizard (3 Schritte: Upload → Analyse → Konfiguration)
- [ ] Clip-Auswahl mit Hook-Score Cards
- [ ] Schrift-Konfigurator mit Live-Vorschau
- [ ] Fortschrittsanzeige (Polling alle 3 Sek auf Job-Status)
- [ ] Download-Bereich mit Ablaufdatum
- [ ] Info-Badge wenn kein Replicate-Key: "Standard-Crop aktiv — Replicate für Speaker-Tracking optional"

### Phase D — Optimierung
- [ ] Batch-Rendering (alle Clips gleichzeitig)
- [ ] Multi-Speaker Erkennung (Replicate TalkNet)

---

## 📌 Offene Aufgaben vor Implementierung

| Aufgabe | Status |
|---|---|
| FFmpeg | ✅ `/usr/bin/ffmpeg` |
| yt-dlp | ✅ `/usr/local/bin/yt-dlp` |
| Replicate als Provider in DB | ✅ id=17, Katalog sichtbar |
| Replicate Test-Case im Controller | ✅ `ApiIntegrationController.php` |
| Nginx Upload-Limit (500M) | ⚠️ Bei Implementierung setzen |
| PHP Upload-Limit (500M) | ⚠️ Bei Implementierung setzen |
| Speicher-Cronjob (48h TTL) | ⚠️ Implementieren |

### Nginx Upload-Limit (bei Implementierung)
```nginx
client_max_body_size 500M;
```
`sudo nginx -t && sudo systemctl reload nginx`

### PHP Upload-Limit (bei Implementierung)
```ini
upload_max_filesize = 500M
post_max_size = 512M
```
`sudo systemctl restart php8.5-fpm`

---

## 🔗 Einordnung in den Agent-Plan

- Phase 2.3 = KI erstellt *neue* Shorts aus generierten Assets
- Clip Extractor = KI extrahiert *beste Momente* aus *bestehendem* Video

Beide Features nutzen FFmpeg als gemeinsame Engine → `FfmpegService.php` teilen.

**Empfohlene Implementierungsreihenfolge:**  
Phase 1 → Phase 2.3 → **Clip Extractor** → Phase 5
