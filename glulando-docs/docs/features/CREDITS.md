# 💎 Credit-System — Vollständige Dokumentation

## 🏗️ Credit-Fluss — Das Modell

```
SuperAdmin (Michael)
  └── Stellt API-Infrastruktur bereit (OpenAI, fal.ai, ElevenLabs, etc.)
  └── Verwaltet ALLE API-Keys zentral

Kunden-Admin
  └── Wählt: Managed (Michael's Keys) ODER Eigene Keys
  └── Konfiguriert Credit-Pakete + Preise für seine Members
  └── Kauft Credits bei Bedarf für eigene Nutzung
  └── Kein Abo — rein credit-basiert

Member (End-User)
  └── Kauft Credits DIREKT auf der Plattform des Admins
  └── Zahlt via Stripe direkt an glulando
  └── Verbraucht Credits für KI-Generierungen
```

**Admin-Credits:** Admin kauft Credits für eigene Nutzung
(Content erstellen, Features testen, eigene Generierungen).

**Member-Credits:** Member kaufen selbst nach — Admin legt nur Paket-Größen und
Credit-Preise fest. Kein Durchreichen, kein Vorfinanzieren.

---

## Grundprinzip

Credits decken die echten API-Kosten aller KI-intensiven Aktionen.
Das System gilt auf zwei Ebenen:

```
EBENE 1 — WebApp-Credits (Kunden-Admin):
  Plattform-Nutzung, Content-Erstellung, alle eigenen Generierungen
  → Zukauf direkt bei glulando

EBENE 2 — Member-Credits (End-User innerhalb einer WebApp):
  Aktivierbar durch Admin — Member kauft Credits selbst
  → Admin definiert Pakete (z.B. 100 Cr für €12)
  → Member kauft direkt, Credits werden sofort gutgeschrieben
```

**Was KEINE Credits kostet (Basis-Features):**
- Community Feed (Posts, Likes, Kommentare)
- Kurse & Webinare ansehen
- KI-Coaching-Chat (Basis-Nutzung, bis 20 Nachrichten/Tag)
- Dashboard, Profil, Einstellungen
- Manuelles Anlegen von Kursen, Webinaren, Posts

**Alles was generiert, rendert oder externe APIs nutzt → kostet Credits.**

## 1-Credit-Wert

```
1 Credit = €0,09 — API-Kosten gedeckt + ~200% Marge
```

## 💳 Credits kaufen

| Paket  | Credits | Preis  | Pro Credit |
|--------|---------|--------|------------|
| Small  | 100     | €12    | €0,12      |
| Medium | 300     | €27    | €0,09      |
| Large  | 1000    | €75    | €0,075     |
| XL     | 3000    | €189   | €0,063     |

Credits verfallen nie.

---

## 📚 Videokurs-Generierung (~200% Marge)

*Pro Kapitel/Video oder als Komplett-Kurs. Manuelles Anlegen = 0 Credits.*

| Feature | APIs genutzt | API-Kosten ca. | Credits | €-Preis |
|---|---|---|---|---|
| Kursstruktur + Kapitel-Outline | Claude / Gemini | ~€0,05 | 1 | €0,09 |
| Skript pro Kapitel schreiben | Claude / Gemini | ~€0,05 | 2 | €0,18 |
| Slides pro Kapitel | Google Slides + Claude | ~€0,15 | 5 | €0,45 |
| Voice-Over 10 Min / Kapitel (ElevenLabs) | ElevenLabs | ~€0,50 | 17 | €1,53 |
| Video rendern pro Kapitel (FFmpeg) | FFmpeg / Server | ~€0,15 | 5 | €0,45 |
| Auto-Untertitel pro Kapitel (Whisper) | OpenAI Whisper | ~€0,10 | 3 | €0,27 |
| Video-Analyse (hochgeladenes Video) | Gemini | ~€0,20 | 7 | €0,63 |
| Quiz-Fragen pro Kapitel generieren | Claude / Gemini | ~€0,03 | 1 | €0,09 |
| **🎯 Kapitel KOMPLETT (10 Min)** | alle oben | **~€1,00** | **34** | **€3,06** |
| **🎯 Kurs KOMPLETT 5 Kapitel** | alle oben ×5 | **~€5,05** | **168** | **€15,12** |
| **🎯 Kurs KOMPLETT 10 Kapitel** | alle oben ×10 | **~€10,10** | **336** | **€30,24** |

---

## 🖼️ Bild-Generierung (via fal.ai — primär)

fal.ai ist für Bilder **günstiger oder gleichwertig** zu Replicate, aber schneller.

| Modell                          | Provider  | API-Kosten  | Credits | Marge     | Empfehlung           |
|---------------------------------|-----------|-------------|---------|-----------|----------------------|
| Seedream V4 (ByteDance)         | fal.ai    | ~€0,028     | 1 Cr    | +€0,062✅ | Günstigster          |
| FLUX Kontext Pro                | fal.ai    | ~€0,037     | 1 Cr    | +€0,053✅ | **Standard**         |
| Nano Banana (fal.ai eigen)      | fal.ai    | ~€0,037     | 1 Cr    | +€0,053✅ | Schnell & günstig    |
| FLUX 1.1 Pro                    | Replicate | ~€0,037     | 1 Cr    | +€0,053✅ | Fallback             |
| Ideogram v3                     | Replicate | ~€0,083     | 2 Cr    | +€0,097✅ | Texte in Bildern     |

---

## 🎬 Video-Generierung — Vollständiger Preisvergleich

> ⚠️ Video-APIs werden **pro Sekunde Output** berechnet — nicht pro Clip.
> Ein 5-Sek-Clip = 5 × Sekundenpreis.

### 5-Sekunden-Clip Preisvergleich

| Anbieter / Modell               | Provider  | Qualität | Kosten/5-Sek | Credits | Marge     |
|---------------------------------|-----------|----------|--------------|---------|-----------|
| Kling Standard (direkt API)     | Kling     | 720p     | ~€0,12       | 3 Cr    | +€0,15 ✅ |
| **Wan 2.5**                     | **fal.ai**| 720p     | **~€0,23**   | 4 Cr    | +€0,13 ✅ |
| Runway Gen-4 Turbo              | Runway    | 1080p    | ~€0,23       | 4 Cr    | +€0,13 ✅ |
| **Kling 2.5 Turbo**             | **fal.ai**| 720p     | **~€0,32**   | 6 Cr    | +€0,22 ✅ |
| Wan 2.2 480p                    | Replicate | 480p     | ~€0,42       | 7 Cr    | +€0,21 ✅ |
| Kling Pro (direkt API)          | Kling     | 1080p    | ~€0,45       | 7 Cr    | +€0,18 ✅ |
| Runway Gen-4 Standard           | Runway    | 1080p    | ~€0,55       | 9 Cr    | +€0,26 ✅ |
| Wan 2.2 720p                    | Replicate | 720p     | ~€1,15       | 16 Cr   | +€0,29 ✅ |

### Strategie-Empfehlung

```
Günstigste Option:   Kling direkt API (Standard 720p) → ~€0,12 / 5 Sek
Beste Balance:       fal.ai Wan 2.5 → ~€0,23 / 5 Sek, neueres Modell
Höchste Qualität:    Runway Gen-4 / Kling 2.5 Turbo via fal.ai
Nicht empfohlen:     Replicate Wan 2.2 720p → zu teuer für die Qualität
```

---

## 🧑‍💻 Avatar / LipSync

| Modell               | Provider  | API-Kosten/Clip | Credits | Marge     |
|----------------------|-----------|-----------------|---------|-----------|
| lipsync-2-pro        | fal.ai    | ~€0,046         | 2 Cr    | +€0,13 ✅ |
| omni-human           | fal.ai    | ~€0,074         | 2 Cr    | +€0,11 ✅ |

---

## 🎙️ Voice / TTS

| Anbieter                                 | API-Kosten    | Credits/Min | Marge      | Empfehlung               |
|------------------------------------------|---------------|-------------|------------|--------------------------|
| ElevenLabs (Voice Clone)                 | ~€0,28/Min    | 5 Cr        | +€0,17 ✅  | #1 — eigene Stimme       |
| Minimax Speech 2.8 HD (fal.ai/Replicate) | ~€0,018/Min   | 1 Cr        | +€0,072 ✅ | Standard-TTS, günstig    |
| OpenAI TTS                               | ~€0,014/Min   | 1 Cr        | +€0,076 ✅ | Mittelklasse             |
| Google TTS WaveNet                       | ~€0,004/Min   | 1 Cr        | +€0,086 ✅ | Günstigster Fallback     |

---

## 📦 Komplett-Pakete

| Paket                           | Credits | Enthält                                         |
|---------------------------------|---------|-------------------------------------------------|
| Salespage-Bild-Paket (5 Bilder) | 5 Cr    | 5× FLUX Kontext Pro via fal.ai                  |
| Erklär-Clip (5 Sek, 720p)       | 4 Cr    | Wan 2.5 via fal.ai                              |
| Erklär-Clip (5 Sek) günstig     | 3 Cr    | Kling Standard direkt API                       |
| Avatar-Video (5 Sek + Voice)    | 5 Cr    | lipsync-2-pro (fal.ai) + Minimax TTS            |
| VSL komplett (10 Min Voice)     | 14 Cr   | ElevenLabs Voice                                |
| Content-Paket (Bild + Video)    | 7 Cr    | 3× FLUX Bild + 5-Sek Wan 2.5 (fal.ai)          |

---

## 🔄 Provider-Wahl UI (vor jeder Generierung)

```
+----------------------------------------------------------+
|  Video erstellen — 5 Sekunden                           |
|                                                          |
|  *  Wan 2.5 (fal.ai)     720p, beste Balance   4 Cr ✅  |
|  o  Kling Standard       720p, günstigster     3 Cr     |
|  o  Kling 2.5 Turbo      720p, hochwertig      6 Cr     |
|  o  Runway Gen-4 Turbo   1080p, Premium        8 Cr     |
|                                                          |
|  Dein Guthaben: 84 Credits                               |
|  [Jetzt generieren]    [30-Sek Vorschau — kostenlos]    |
+----------------------------------------------------------+
```

---

## 🔑 fal.ai Key — Optionen für Kunden-Admin

```
Option A — Plattform-Key (glulando übernimmt):
├── Kein eigener Key nötig
├── Credits laufen über glulando fal.ai-Account
└── Member kauft Credits → glulando zahlt fal.ai

Option B — Eigener fal.ai-Key (fal_...):
├── Kunden-Admin trägt eigenen Key ein
├── Zahlt direkt bei fal.ai (minimaler Aufschlag)
├── Credit-Marge geht 100% an den Kunden-Admin
└── Empfehlung für Admins mit hohem Media-Volumen
```

---

## 📊 Provider-Übersicht (Priorität)

```
PRIORITÄT 1 — fal.ai (Unified API, primär):
├── Bilder: FLUX Kontext Pro, Seedream V4, Nano Banana
├── Videos: Wan 2.5, Kling 2.5 Turbo
├── Avatar: lipsync-2-pro, omni-human
├── TTS/STT: Minimax, Whisper
└── Vorteil: Günstiger + 2-3× schneller als Replicate

PRIORITÄT 2 — Kling direkt (Video, günstigst):
├── Standard 720p: günstigstes Video überhaupt (~€0,12/5Sek)
└── Empfehlung wenn Kunden-Admin eigenen Key einträgt

PRIORITÄT 3 — Runway (Premium-Video):
├── Gen-4 Turbo: beste Qualität für 1080p
└── Empfehlung wenn höchste Ausgabequalität gefragt

PRIORITÄT 4 — Replicate (Fallback):
├── Fallback wenn fal.ai nicht verfügbar
└── Modelle die nur auf Replicate existieren
```