# 💎 Credit-System — Vollständige Dokumentation

## Grundprinzip

Credits decken die echten API-Kosten aller KI-intensiven Aktionen.
Das System gilt auf zwei Ebenen:

```
EBENE 1 — WebApp-Credits (Kunden-Admin):
  Plattform-Nutzung, Content-Erstellung, alle Generierungen

EBENE 2 — Member-Credits (End-User innerhalb einer WebApp):
  Optional — Admin kann eigenes Credit-System für seine Members aktivieren
```

**Was KEINE Credits kostet (läuft über Abo):**
- Community Feed (Posts, Likes, Kommentare)
- Kurse & Webinare ansehen
- KI-Coaching-Chat (Basis-Nutzung, bis 20 Nachrichten/Tag)
- Dashboard, Profil, Einstellungen

**Alles was generiert, rendert oder externe APIs nutzt → kostet Credits.**

## 1-Credit-Wert

```
1 Credit = €0,09 — API-Kosten immer gedeckt + Marge
```

## 💳 Zusatz-Credits kaufen

| Paket  | Credits | Preis  | Pro Credit |
|--------|---------|--------|------------|
| Small  | 100     | €12    | €0,12      |
| Medium | 300     | €27    | €0,09      |
| Large  | 1000    | €75    | €0,075     |
| XL     | 3000    | €189   | €0,063     |

Credits verfallen nie.

---

## 🖼️ Bild-Generierung (via Replicate)

Replicate ist für Bilder **sehr wettbewerbsfähig** — günstiger als Runway oder Ideogram direkt.

| Modell                     | API-Kosten  | Credits | Marge     | Empfehlung          |
|----------------------------|-------------|---------|-----------|---------------------|
| FLUX Schnell (Replicate)   | ~€0,003     | 1 Cr    | +€0,087✅ | Schnell, günstig    |
| FLUX Dev (Replicate)       | ~€0,023     | 1 Cr    | +€0,067✅ | Gutes Preis-Leistung|
| FLUX 1.1 Pro (Replicate)   | ~€0,037     | 1 Cr    | +€0,053✅ | **Standard-Empfehlung** |
| Ideogram v3 (Replicate)    | ~€0,083     | 2 Cr    | +€0,097✅ | Texte in Bildern    |

---

## 🎬 Video-Generierung — Preisvergleich der Anbieter

> ⚠️ **Wichtig:** Replicate Wan-Modelle werden **pro Sekunde Output-Video** berechnet,
> nicht pro Clip. Das macht sie für Video teurer als zunächst angenommen.

### 5-Sekunden Clip — Was kostet es wirklich?

| Anbieter / Modell              | Qualität | API-Kosten/5-Sek | Fazit               |
|--------------------------------|----------|------------------|---------------------|
| Kling Standard (direkt API)    | 720p     | ~€0,13           | ✅ **Günstigster**  |
| Runway Gen-4 Turbo (API)       | 1080p    | ~€0,23           | ✅ Gut & schnell    |
| Replicate — Wan 2.2 (480p)     | 480p     | ~€0,42           | ⚠️ Teuer für 480p  |
| Kling Pro (direkt API)         | 1080p    | ~€0,45           | Hohe Qualität       |
| Runway Gen-4 (API)             | 1080p    | ~€0,55           | Premium-Qualität    |
| Replicate — Wan 2.2 (720p)     | 720p     | ~€1,15           | ❌ Zu teuer         |

### Strategie-Empfehlung für glulando

```
Bild-Generierung:    Replicate (FLUX) → günstig & top Qualität ✅
Video-Generierung:   Kling API (direkt) → günstigster Pay-per-Use ✅
Hochwertige Videos:  Runway Gen-4 Turbo API → wenn Qualität kritisch ✅
Replicate für Video: NUR als Fallback wenn andere Anbieter nicht verfügbar
```

---

## 📊 Video-Credits (korrigiert & anbieterübergreifend)

### Kling AI (direkt API — Empfehlung für Video)

| Clip-Länge | Qualität | API-Kosten | Credits | Marge     |
|-----------|----------|------------|---------|-----------|
| 5 Sek     | 720p     | ~€0,13     | 3 Cr    | +€0,14 ✅ |
| 10 Sek    | 720p     | ~€0,26     | 5 Cr    | +€0,19 ✅ |
| 5 Sek     | 1080p    | ~€0,45     | 7 Cr    | +€0,18 ✅ |
| 10 Sek    | 1080p    | ~€0,90     | 13 Cr   | +€0,27 ✅ |

### Runway Gen-4 Turbo (API — Empfehlung wenn höchste Qualität)

| Clip-Länge | Qualität | API-Kosten | Credits | Marge     |
|-----------|----------|------------|---------|-----------|
| 5 Sek     | 1080p    | ~€0,23     | 5 Cr    | +€0,22 ✅ |
| 10 Sek    | 1080p    | ~€0,46     | 8 Cr    | +€0,26 ✅ |

### Replicate Wan 2.2 (nur als Fallback)

| Clip-Länge | Qualität | API-Kosten | Credits | Marge     |
|-----------|----------|------------|---------|-----------|
| 5 Sek     | 480p     | ~€0,42     | 7 Cr    | +€0,21 ✅ |
| 5 Sek     | 720p     | ~€1,15     | 16 Cr   | +€0,29 ✅ |

---

## 🧑‍💻 Avatar / LipSync (via Replicate)

| Modell               | API-Kosten/Clip | Credits | Marge     |
|----------------------|-----------------|---------|-----------|
| lipsync-2-pro        | ~€0,05          | 2 Cr    | +€0,13 ✅ |
| omni-human           | ~€0,07          | 2 Cr    | +€0,11 ✅ |

---

## 🎙️ Voice / TTS

| Anbieter                          | API-Kosten   | Credits/Min | Marge     | Empfehlung               |
|-----------------------------------|--------------|-------------|-----------|--------------------------|
| ElevenLabs (Voice Clone)          | ~€0,28/Min   | 5 Cr        | +€0,17 ✅ | #1 — eigene Stimme       |
| Minimax Speech 2.8 HD (Replicate) | ~€0,018/Min  | 1 Cr        | +€0,07 ✅ | Standard-TTS, günstig    |
| OpenAI TTS                        | ~€0,014/Min  | 1 Cr        | +€0,076✅ | Mittelklasse             |
| Google TTS                        | ~€0,004/Min  | 1 Cr        | +€0,086✅ | Günstigster Fallback     |

---

## 📦 Komplett-Pakete

| Paket                          | Credits | Enthält                                     |
|--------------------------------|---------|---------------------------------------------|
| Salespage-Bild-Paket (5 Bilder)| 5 Cr    | 5× FLUX 1.1 Pro via Replicate               |
| Erklär-Clip (10 Sek, 720p)     | 5 Cr    | Kling Standard-Video                         |
| Avatar-Video (5 Sek + Voice)   | 7 Cr    | lipsync-2-pro + Minimax TTS                 |
| VSL komplett (10 Min Voice)    | 14 Cr   | ElevenLabs Voice                            |
| Content-Paket (Bild + Video)   | 8 Cr    | 3× FLUX Bild + 10-Sek Kling-Video           |

---

## 🔑 Replicate — Stärken und Grenzen

```
✅ STÄRKEN:
├── Bild-Generierung: günstig, top Qualität (FLUX-Familie)
├── Avatar/LipSync: lipsync-2-pro, omni-human (pay-per-use, kein Abo)
├── TTS: Minimax Speech 2.8 HD (ElevenLabs-Alternative, günstig)
├── STT: Whisper (Transkription, sehr günstig)
├── Unified API: ein Key (r8_...) für alle oben genannten Modelle
└── Pay-per-Use: kein Monatsabo, kein Mindestverbrauch

❌ GRENZEN:
├── Video-Generierung: zu teuer vs. Kling/Runway (3-5x teurer)
└── Wan-Modelle: Abrechnung per Sekunde macht kurze Clips unverhältnismäßig teuer

💡 FAZIT:
Replicate = perfekt für Bilder, Avatar, TTS, STT
Kling API direkt = Empfehlung für Video-Generierung
```

---

## 🔄 Provider-Wahl UI (vor jeder Generierung)

```
+----------------------------------------------------------+
|  Video erstellen — 10 Sekunden                           |
|                                                          |
|  *  Kling Standard   720p, günstig           5 Cr  ✅   |
|  o  Runway Turbo     1080p, schnell          8 Cr        |
|  o  Kling Pro        1080p, hochwertig      13 Cr        |
|                                                          |
|  Dein Guthaben: 84 Credits                               |
|  [Jetzt generieren]    [30-Sek Vorschau — kostenlos]    |
+----------------------------------------------------------+
```
