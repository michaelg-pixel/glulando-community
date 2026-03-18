# 🤖 AVATAR STACK — Glulando Self-Hosted Avatar Pipeline
## Stand: März 2026

> Vollständige Dokumentation des Avatar-Video-Systems für Gruppencoaching,
> Videokurse, Webinare und zukünftig 1:1 Live-Sessions.

---

## 🎯 Grundprinzip

Glulando betreibt einen eigenen Avatar-Stack — **keine Abhängigkeit von teuren
SaaS-Anbietern** wie HeyGen ($60/Std) oder Tavus ($18+/Std).

```
Admin filmt sich + spricht 2 Min
         ↓
ElevenLabs klont Stimme (bereits integriert)
         ↓
Admin gibt Skript ein (oder KI generiert es)
         ↓
ElevenLabs: Text → Audio mit Coach-Stimme
         ↓
MuseTalk (Open Source, MIT): Foto + Audio → sprechendes Video
         ↓
Bunny.net: Video-Hosting (bereits integriert)
         ↓
Member schaut Video im Gruppencoaching-Raum / Kurs
```

---

## 🧩 Komponenten

### 1. ElevenLabs — Stimme (bereits integriert ✅)
- Admin nimmt 2 Min Sprachprobe auf
- ElevenLabs klont die Stimme
- Jeder Text wird danach mit der Coach-Stimme gesprochen
- Kosten: ~€0,50 pro 60 Min Audio

### 2. MuseTalk — Lip-Sync Video (Open Source, MIT-Lizenz)
- Von Tencent Music Lyra Lab entwickelt
- Nimmt: Foto/Video des Admins + Audio-Datei
- Erzeugt: Video wo das Gesicht des Admins perfekt lip-synced spricht
- 30fps+ Echtzeit auf NVIDIA GPU
- **Kostenlos, auch kommerziell nutzbar (MIT-Lizenz)**
- GitHub: https://github.com/TMElyralab/MuseTalk
- Version: MuseTalk 1.5 (März 2025) — beste Qualität

**Was MuseTalk KANN:**
```
✅ Gesicht + Audio → Video mit perfektem Lipsync
✅ Mehrsprachig (DE, EN, JP, CN...)
✅ 30fps+ in Echtzeit auf GPU
✅ MIT-Lizenz — kostenlos auch kommerziell
✅ Unbegrenzte Admins/Clones — kein Pro-User-Limit
```

**Was MuseTalk NICHT kann:**
```
❌ Text zu Sprache (TTS) — das macht ElevenLabs
❌ Läuft auf CPU sinnvoll (braucht GPU)
❌ Noch keine native 4K (256×256 Gesichtsregion, via GFPGAN erweiterbar)
```

### 3. RunPod — GPU-Server (Pay-as-you-go)
- Serverless GPU-Rendering: GPU nur aktiv während Rendering
- RTX 4090 (24GB VRAM): ~$0,44/Stunde
- 60-Min Video rendern: ~20-30 Min GPU-Zeit = ~$0,15-0,25
- MuseTalk-Templates bereits verfügbar auf RunPod
- API-basiert: Glulando PHP sendet Job → RunPod rendert → Video kommt zurück

**Alternative: Hetzner GPU (Deutschland)**
- DSGVO-konform ohne Extra-Aufwand (EU-Server)
- RTX 4090 Server: ~€1,50-2,50/Monat dedicated
- Empfohlen ab Phase 2 (100+ Admins)

---

## 💶 Kostenvergleich

| Lösung | 60-Min Video | 100 Videos/Monat |
|--------|-------------|-----------------|
| HeyGen API | ~€60 | ~€6.000 ❌ |
| Tavus CVI | ~€18 | ~€1.800 ❌ |
| **Self-Hosted MuseTalk** | **~€0,80** | **~€80 ✅** |

**Ersparnis: 97% günstiger als HeyGen**

### Kostenberechnung pro Video (60 Min)

```
GPU-Rendering (RunPod RTX 4090):  ~€0,25
ElevenLabs TTS (60 Min Audio):    ~€0,50
Bunny.net Speicher:               ~€0,05
─────────────────────────────────────────
Gesamtkosten Glulando:            ~€0,80

Was Admin zahlt (Credits):         50 Credits = €4,50
Marge:                            ~82% 🔥
```

---

## 🔐 DSGVO-Konformität

### Das Problem
RunPod-Server stehen primär in den **USA** — Gesichter und Stimmen sind
personenbezogene Daten die besonders geschützt sind (Art. 9 DSGVO).

### Die Lösung: Sofortige Löschung + DPA

**Technische Umsetzung in PHP:**

```php
class AvatarRenderService {

    public function renderVideo(int $adminId, string $scriptText): string
    {
        $jobId = uniqid('avatar_', true);
        
        // Temporäre Pfade
        $tempPhoto = "/tmp/avatar_{$jobId}.jpg";
        $tempAudio = "/tmp/audio_{$jobId}.mp3";
        $tempVideo = "/tmp/video_{$jobId}.mp4";

        try {
            // 1. Foto + Audio temporär auf Hostinger speichern
            $this->prepareFiles($adminId, $tempPhoto, $tempAudio);

            // 2. An RunPod senden (HTTPS = automatisch verschlüsselt)
            $runpodJobId = $this->runpodApi->submitJob([
                'photo'     => $tempPhoto,
                'audio'     => $tempAudio,
                'job_id'    => $jobId,
            ]);

            // 3. SOFORT nach dem Senden löschen — Rohdaten weg von Hostinger
            @unlink($tempPhoto);
            @unlink($tempAudio);

            // 4. Auf fertiges Video warten (Webhook oder Polling)
            $videoUrl = $this->runpodApi->waitForResult($runpodJobId);

            // 5. Fertiges Video herunterladen
            file_put_contents($tempVideo, file_get_contents($videoUrl));

            // 6. Auf Bunny.net hochladen (EU-Server)
            $finalUrl = $this->bunny->upload($tempVideo, "avatars/{$adminId}/");

            // 7. Temporäres Video von Hostinger löschen
            @unlink($tempVideo);

            // 8. RunPod anweisen IHRE Kopie zu löschen
            $this->runpodApi->deleteJob($runpodJobId);

            return $finalUrl;

        } catch (\Exception $e) {
            // Auch bei Fehler aufräumen
            @unlink($tempPhoto);
            @unlink($tempAudio);
            @unlink($tempVideo);
            throw $e;
        }
    }
}
```

### Was wo wie lange liegt

| Ort | Daten | Dauer |
|-----|-------|-------|
| Hostinger VPS | Foto + Audio (temp) | ~1-2 Sekunden → sofort gelöscht |
| Hostinger VPS | Fertiges Video (temp) | ~5 Sek Upload zu Bunny → gelöscht |
| RunPod (USA) | Eingabe + Ausgabe | ~20-30 Min Rendering → dann gelöscht |
| Bunny.net (EU) | Fertiges Video | Dauerhaft (gewollt, kein Rohmaterial) |

### Rechtliche Maßnahmen

**1. DPA mit RunPod abschließen (einmalig, 5 Minuten)**
RunPod bietet einen Data Processing Agreement an — damit ist RunPod
rechtlich als DSGVO-konformer Auftragsverarbeiter eingestuft.

**2. Einwilligung des Admins beim Avatar-Setup:**
```
Checkbox (Pflicht):
"Ich stimme zu, dass mein Foto und meine Stimmaufnahme 
zur Erstellung meines KI-Avatars verarbeitet werden. 
Die Rohdaten werden unmittelbar nach der Verarbeitung 
dauerhaft gelöscht. Es wird ausschließlich das fertige 
Avatar-Video auf EU-Servern gespeichert."
```

**3. Datenschutzerklärung ergänzen:**
```
"Für die Erstellung von Avatar-Videos werden Bild- und 
Stimmaufnahmen des Admins temporär verarbeitet. Die 
Verarbeitung erfolgt durch einen DSGVO-konformen 
Auftragsverarbeiter. Rohdaten werden unmittelbar nach 
der Verarbeitung gelöscht. Das fertige Video wird auf 
EU-Servern gespeichert."
```

### Sauberste Alternative: Hetzner GPU (Phase 2)
```
Hetzner GPU-Server in Deutschland/Finnland:
  → Daten verlassen die EU nie
  → Kein DPA nötig (EU-intern)
  → 100% DSGVO ohne Aufwand
  → ~€1,50-2,50/Monat RTX-Server
  → Ab Phase 2 (100+ Admins) empfohlen
```

---

## 🏗️ Technische Architektur

### Ablauf komplett

```
Admin-Dashboard
    │
    ├── 1. Foto hochladen (einmalig)
    ├── 2. Stimme aufnehmen (2 Min, einmalig)
    │       → ElevenLabs: Voice Clone erstellen → voice_id gespeichert
    │
    ├── 3. Skript eingeben / KI generiert Skript
    │
    └── 4. "Avatar-Video erstellen" klicken
            │
            ▼
    AvatarRenderService.php
            │
            ├── ElevenLabs API: Text → MP3 mit Coach-Stimme
            │
            ├── RunPod API: Foto + MP3 → MuseTalk rendert Video
            │       (HTTPS verschlüsselt, ~20-30 Min)
            │
            ├── Temp-Dateien sofort löschen
            │
            ├── Bunny.net: Video hochladen
            │
            └── DB: Video-URL speichern → Admin Dashboard
```

### Datenbankfelder (Ergänzung)

```sql
-- In webapp_settings oder eigene Tabelle:
ALTER TABLE webapps ADD COLUMN avatar_photo_url VARCHAR(500) NULL;
ALTER TABLE webapps ADD COLUMN avatar_voice_id VARCHAR(100) NULL;
ALTER TABLE webapps ADD COLUMN avatar_consent TINYINT(1) DEFAULT 0;
ALTER TABLE webapps ADD COLUMN avatar_consent_at TIMESTAMP NULL;

-- Für generierte Videos:
CREATE TABLE avatar_videos (
    id          BIGINT PRIMARY KEY AUTO_INCREMENT,
    webapp_id   BIGINT NOT NULL,
    title       VARCHAR(255) NOT NULL,
    video_url   VARCHAR(500) NOT NULL,
    duration    INT NOT NULL COMMENT 'Sekunden',
    type        ENUM('course','webinar','coaching','vsl') NOT NULL,
    credits_used INT DEFAULT 0,
    created_at  TIMESTAMP DEFAULT NOW()
);
```

---

## 📋 Use Cases

### Use Case 1: Videokurs-Lektion
```
Admin tippt Lektionstext (oder KI generiert ihn)
→ ElevenLabs: Text → Audio mit Coach-Stimme
→ MuseTalk: Admin-Gesicht spricht den Text
→ Video = Kurslektion mit echtem Coach-Gesicht und Stimme
→ Kosten: ~€0,80 für 60 Min
```

### Use Case 2: Evergreen Webinar
```
Admin erstellt Webinar-Skript
→ ElevenLabs: Skript → Audio
→ MuseTalk: Avatar-Webinar-Video
→ Video läuft als Evergreen-Webinar für Members
→ Members sehen "live" den Coach — der nichts tun muss
```

### Use Case 3: Gruppencoaching-Session
```
Admin erstellt Coaching-Content
→ Avatar-Video wird generiert
→ Members schauen gemeinsam + stellen Fragen im KI-Textchat
→ KI antwortet mit Coach-Wissen (RAG bereits integriert)
→ Hybrid aus Video-Coaching + Live-KI-Chat
```

### Use Case 4 (Phase 2): 1:1 Live Avatar
```
→ Tavus CVI für echten Echtzeit-Dialog
→ Member startet Live-Session mit Coach-Avatar
→ Kosten: ~€0,23/Min → Member zahlt 6 Credits/Min
→ 60 Min = €43 für Member, ~55% Marge für Glulando
```

---

## 🚀 Umsetzungsplan

### Phase 1 — Avatar-Videos (Q3 2026)
```
Woche 1:  RunPod Account + MuseTalk Serverless Endpoint einrichten
Woche 2:  AvatarRenderService.php bauen
           ElevenLabs → MuseTalk Pipeline
           Temp-Dateien Löschlogik
           Bunny.net Upload
Woche 3:  Admin-UI: Foto-Upload + Stimme aufnehmen + Skript eingeben
           Consent-Checkbox + DSGVO-Text
Woche 4:  Credit-Abrechnung (50 Credits pro 60-Min Video)
           Testing + Qualitätsprüfung
```

### Phase 2 — Hetzner GPU (ab 100 Admins)
```
Eigener GPU-Server in Deutschland mieten
MuseTalk direkt auf Hetzner deployen
Kein RunPod mehr nötig → 100% EU
```

### Phase 3 — Live Avatar 1:1 (Q4 2026)
```
Tavus CVI API Integration
Echtzeit-Konversation mit geklontem Avatar
6 Credits/Min → ~55% Marge
Nur für Premium-Admins
```

---

## 📊 Business Case

```
100 Admins × 4 Videos/Monat (à 30 Min) = 400 Videos

Kosten Glulando:
  GPU-Rendering: 400 × €0,15 = €60
  ElevenLabs:    400 × €0,25 = €100
  Bunny.net:     400 × €0,02 = €8
  ──────────────────────────────────
  Gesamt:        €168/Monat

Einnahmen (30 Credits pro 30-Min Video):
  400 × 30 Credits × €0,09 = €1.080/Monat

Marge:           €912/Monat = 84% 🔥
```

---

## 🔗 Relevante Links

- MuseTalk GitHub: https://github.com/TMElyralab/MuseTalk
- MuseTalk 1.5 (latest): https://huggingface.co/kevinwang676/MuseTalk1.5
- RunPod Pricing: https://www.runpod.io/pricing
- Hetzner GPU Server: https://www.hetzner.com/dedicated-rootserver/
- ElevenLabs Voice Clone: bereits in `IntegrationKeyHelper` integriert
- Bunny.net: bereits in `VideoKursController` integriert

---

*Erstellt: März 2026 | Status: Geplant Q3 2026*
