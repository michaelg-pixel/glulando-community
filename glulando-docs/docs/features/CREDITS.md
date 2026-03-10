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
Alle Preise kalkuliert mit **~200% Marge** auf API-Kosten.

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

## 📚 Videokurs-Generierung

*Pro Kapitel/Video oder als Komplett-Kurs. Manuelles Anlegen = 0 Credits.*

### KI-Wizard (Komplett-Generierung)

| Feature | APIs | API-Kosten | Credits | €-Preis |
|---|---|---|---|---|
| Kursstruktur + Outline | Claude/Gemini | ~€0,05 | 1 | €0,09 |
| Skript pro Kapitel | Claude/Gemini | ~€0,05 | 2 | €0,18 |
| Slides pro Kapitel | Google Slides + Claude | ~€0,15 | 5 | €0,45 |
| Voice-Over 10 Min (ElevenLabs) | ElevenLabs | ~€0,50 | 17 | €1,53 |
| Video rendern pro Kapitel | FFmpeg/Server | ~€0,15 | 5 | €0,45 |
| Auto-Untertitel (Whisper) | OpenAI Whisper | ~€0,10 | 3 | €0,27 |
| Video-Analyse | Gemini | ~€0,20 | 7 | €0,63 |
| Quiz-Fragen pro Kapitel | Claude/Gemini | ~€0,03 | 1 | €0,09 |
| **🎯 Kapitel KOMPLETT (10 Min)** | alle | **~€1,00** | **34** | **€3,06** |
| **🎯 Kurs KOMPLETT 5 Kapitel** | alle ×5 | **~€5,05** | **168** | **€15,12** |
| **🎯 Kurs KOMPLETT 10 Kapitel** | alle ×10 | **~€10,10** | **336** | **€30,24** |

### Optionale KI-Add-ons (manueller Editor)

| Feature | Trigger | APIs | Credits | €-Preis |
|---|---|---|---|---|
| KI-Kursbeschreibung | ✨-Button | Claude/Gemini | 1 | €0,09 |
| Thumbnail generieren | ✨-Button | fal.ai | 3 | €0,27 |
| SEO-Tags generieren | ✨-Button | Claude/Gemini | 1 | €0,09 |

---

## 🎥 Webinar-Generierung

*Manuelles Anlegen = 0 Credits. KI-Features optional zubuchbar.*

### KI-Wizard (Komplett-Generierung)

| Feature | APIs | API-Kosten | Credits | €-Preis |
|---|---|---|---|---|
| Webinar-Struktur (Text) | Claude/Gemini | ~€0,05 | 2 | €0,18 |
| Webinar-Skript komplett | Claude/Gemini | ~€0,15 | 5 | €0,45 |
| Slides (Google Slides API) | Google Slides + Claude | ~€0,20 | 7 | €0,63 |
| Voice-Over 30 Min (ElevenLabs) | ElevenLabs | ~€2,50 | 84 | €7,56 |
| Voice-Over 60 Min (ElevenLabs) | ElevenLabs | ~€5,00 | 167 | €15,03 |
| Video rendern (FFmpeg) | FFmpeg/Server | ~€0,20 | 7 | €0,63 |
| **🎯 Webinar KOMPLETT 30 Min** | alle | **~€3,20** | **107** | **€9,63** |
| **🎯 Webinar KOMPLETT 60 Min** | alle | **~€5,70** | **190** | **€17,10** |

### Optionale KI-Add-ons (manueller Editor)

| Feature | Trigger | APIs | Credits | €-Preis |
|---|---|---|---|---|
| KI-Beschreibung generieren | ✨-Button bei Beschreibung | Claude/Gemini | 1 | €0,09 |
| Thumbnail generieren | ✨-Button bei Thumbnail | fal.ai | 3 | €0,27 |
| Fake-Chat-Nachrichten generieren | ✨-Button bei Chat-Config | Claude/Gemini | 2 | €0,18 |
| CTA-Text + Offer-Text generieren | ✨-Button bei CTA-Bereich | Claude/Gemini | 1 | €0,09 |
| Landingpage generieren | ✨-Button bei Landing-Config | Claude/Gemini | 3 | €0,27 |
| Scarcity-Texte generieren | ✨-Button bei Scarcity | Claude/Gemini | 1 | €0,09 |
| Auto-Untertitel (Whisper) | Toggle bei Video-Upload | Whisper | 3 | €0,27 |

### Kombi-Pakete

| Feature | Enthält | Credits | €-Preis | Ersparnis |
|---|---|---|---|---|
| **✨ KI-Aufhübschen komplett** | Beschreibung + Thumbnail + Fake-Chats + CTA + Scarcity | **8** | **€0,72** | 27% vs. einzeln (11 Cr) |
| **🔄 Webinar klonen + KI-Optimierung** | Duplikat + KI optimiert Titel, Beschreibung, CTA | **2** | **€0,18** | — |

---

## 🎬 VSL-Generierung (Video Sales Letter)

| Feature | APIs | API-Kosten | Credits | €-Preis |
|---|---|---|---|---|
| VSL-Skript schreiben | Claude/Gemini | ~€0,10 | 4 | €0,36 |
| Voice-Over 5 Min | ElevenLabs | ~€0,25 | 9 | €0,81 |
| Voice-Over 15 Min | ElevenLabs | ~€0,75 | 25 | €2,25 |
| Video rendern | FFmpeg | ~€0,20 | 7 | €0,63 |
| **🎯 VSL KOMPLETT 5 Min** | alle | **~€0,70** | **24** | **€2,16** |
| **🎯 VSL KOMPLETT 15 Min** | alle | **~€1,20** | **40** | **€3,60** |

---

## 🌐 Web-Generierung

| Feature | APIs | API-Kosten | Credits | €-Preis |
|---|---|---|---|---|
| Salespage generieren | Claude/Gemini | ~€0,10 | 4 | €0,36 |
| Opt-in Seite generieren | Claude/Gemini | ~€0,05 | 2 | €0,18 |
| Danke-Seite generieren | Claude/Gemini | ~€0,05 | 2 | €0,18 |
| VSL-Seite (HTML) generieren | Claude/Gemini | ~€0,08 | 3 | €0,27 |
| Komplette Funnel-Seite | Claude/Gemini | ~€0,15 | 5 | €0,45 |

---

## 💼 Business & Marketing

| Feature | APIs | API-Kosten | Credits | €-Preis |
|---|---|---|---|---|
| Content-Ideen (5 Stk) | Claude/Gemini | ~€0,05 | 2 | €0,18 |
| E-Mail-Sequenz generieren | Claude/Gemini | ~€0,10 | 4 | €0,36 |
| Landingpage generieren | Claude/Gemini | ~€0,10 | 4 | €0,36 |
| Landing Page KI-Wizard | Claude/Gemini | ~€0,15 | 5 | €0,45 |
| 3D Produktbox-Bild | fal.ai | ~€0,04 | 2 | €0,18 |
| Dankeseite (Wizard) | Claude/Gemini | ~€0,08 | 3 | €0,27 |
| Nischen-Analyse | Claude/Gemini | ~€0,15 | 5 | €0,45 |
| Salespage generieren | Claude/Gemini | ~€0,10 | 4 | €0,36 |

---

## 📊 Analyse

| Feature | APIs | API-Kosten | Credits | €-Preis |
|---|---|---|---|---|
| Wettbewerbs-Analyse | Claude/Gemini | ~€0,20 | 7 | €0,63 |
| Keyword-Recherche SEO | Claude/Gemini | ~€0,08 | 3 | €0,27 |
| Nischen-Analyse | Claude/Gemini | ~€0,15 | 5 | €0,45 |
| Success Pattern Report | Claude/Gemini | ~€0,15 | 5 | €0,45 |

---

## 📝 Content-Erstellung

| Feature | APIs | API-Kosten | Credits | €-Preis |
|---|---|---|---|---|
| Blog-Artikel (1500 Wörter) | Claude/Gemini | ~€0,08 | 3 | €0,27 |
| Email-Sequenz (5 Mails) | Claude/Gemini | ~€0,10 | 4 | €0,36 |
| Lead Magnet PDF | Claude/Gemini | ~€0,12 | 4 | €0,36 |
| Social Media 30 Posts | Claude/Gemini | ~€0,15 | 5 | €0,45 |
| KI-generiertes HTML/JS Tool | Claude/Gemini | ~€0,003 | 5 | €0,45 |

---

## 🤖 Chat / KI-Agent

| Feature | APIs | API-Kosten | Credits | €-Preis |
|---|---|---|---|---|
| Chat-Nachricht (Standard) | Gemini/Groq | ~€0,01 | 1 | €0,09 |
| Chat-Nachricht (Claude/GPT-4) | Claude/GPT-4 | ~€0,05 | 2 | €0,18 |

---

## 🖼️ Bild-Generierung

| Feature | APIs | API-Kosten | Credits | €-Preis |
|---|---|---|---|---|
| Bild generieren | fal.ai | ~€0,04 | 2 | €0,18 |
| Banner generieren | fal.ai | ~€0,04 | 2 | €0,18 |
| Thumbnail generieren | fal.ai | ~€0,04 | 2 | €0,18 |
| Bilderset (5 Bilder) | fal.ai | ~€0,20 | 7 | €0,63 |

### Provider-Vergleich Bilder

| Modell | Provider | API-Kosten | Credits | Empfehlung |
|---|---|---|---|---|
| Seedream V4 (ByteDance) | fal.ai | ~€0,028 | 1 Cr | Günstigster |
| FLUX Kontext Pro | fal.ai | ~€0,037 | 1 Cr | **Standard** |
| Nano Banana | fal.ai | ~€0,037 | 1 Cr | Schnell & günstig |
| FLUX 1.1 Pro | Replicate | ~€0,037 | 1 Cr | Fallback |
| Ideogram v3 | Replicate | ~€0,083 | 2 Cr | Texte in Bildern |

---

## 🎙️ Voice / TTS

| Feature | APIs | API-Kosten | Credits | €-Preis |
|---|---|---|---|---|
| Voice-Over 5 Min (ElevenLabs) | ElevenLabs | ~€0,25 | 9 | €0,81 |
| Voice-Over 10 Min (ElevenLabs) | ElevenLabs | ~€0,50 | 17 | €1,53 |
| Voice-Over 30 Min (ElevenLabs) | ElevenLabs | ~€2,50 | 84 | €7,56 |
| Voice-Over 60 Min (ElevenLabs) | ElevenLabs | ~€5,00 | 167 | €15,03 |
| Voice-Over 10 Min (OpenAI TTS) | OpenAI | ~€0,15 | 5 | €0,45 |
| Untertitel 10 Min (Whisper) | Whisper | ~€0,10 | 4 | €0,36 |

---

## 🎬 Video-Generierung

### 5-Sekunden-Clip Preisvergleich

| Modell | Provider | Qualität | Kosten/5-Sek | Credits |
|---|---|---|---|---|
| Kling Standard | Kling | 720p | ~€0,12 | 3 Cr |
| **Wan 2.5** | **fal.ai** | 720p | **~€0,23** | 4 Cr |
| Runway Gen-4 Turbo | Runway | 1080p | ~€0,23 | 4 Cr |
| **Kling 2.5 Turbo** | **fal.ai** | 720p | **~€0,32** | 6 Cr |
| Kling Pro | Kling | 1080p | ~€0,45 | 7 Cr |
| Runway Gen-4 Standard | Runway | 1080p | ~€0,55 | 9 Cr |

---

## 🧑‍💻 Avatar / LipSync

| Modell | Provider | API-Kosten/Clip | Credits |
|---|---|---|---|
| lipsync-2-pro | fal.ai | ~€0,046 | 2 Cr |
| omni-human | fal.ai | ~€0,074 | 2 Cr |

---

## 📱 Media (Allgemein)

| Feature | APIs | API-Kosten | Credits | €-Preis |
|---|---|---|---|---|
| Bild generieren | fal.ai | ~€0,04 | 2 | €0,18 |
| Transkription | Whisper | ~€0,10 | 4 | €0,36 |
| Video-Analyse | Gemini | ~€0,20 | 7 | €0,63 |
| Voice TTS | ElevenLabs | ~€0,25 | 9 | €0,81 |

---

## 📞 Telefonie (Retell AI)

| Feature | APIs | API-Kosten | Credits | €-Preis |
|---|---|---|---|---|
| Anruf pro Minute | Retell + Gemini | ~€0,085 | 3 | €0,27 |
| Inbound-Call pro Minute | Retell + Gemini | ~€0,07 | 3 | €0,27 |
| Outbound-Call pro Minute | Retell + Gemini | ~€0,085 | 3 | €0,27 |
| Follow-up Call (∅ 2 Min) | Retell + Gemini | ~€0,21 | 7 | €0,63 |
| Call 3 Min (∅ Lead) | Retell + Gemini | ~€0,255 | 9 | €0,81 |
| Lead-Qualifizierung komplett | Retell + Gemini | ~€0,29 | 10 | €0,90 |
| Termin-Buchung via KI-Anruf | Retell + Gemini | ~€0,35 | 12 | €1,08 |
| Batch-Anrufe 10 Leads | Retell + Gemini | ~€0,80 | 27 | €2,43 |

---

## 🏷️ Affiliate

| Feature | APIs | API-Kosten | Credits | €-Preis |
|---|---|---|---|---|
| Banner Text + Bild (1) | fal.ai + Claude | ~€0,12 | 4 | €0,36 |
| Promo-Video 30s | fal.ai + Claude | ~€0,35 | 12 | €1,08 |
| Banner-Set (5 Formate) | fal.ai + Claude | ~€0,40 | 14 | €1,26 |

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