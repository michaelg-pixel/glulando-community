# 🫧 AI-First Shell — Conversational OS

## Grundprinzip

Keine klassische Navigation mehr. Die KI **ist** die UI.
Alles dahinter bleibt versteckt bis es gebraucht wird.

```
User sagt was er will → KI navigiert ihn hin → Bereich öffnet sich
```

Kein Menü. Keine Kategorien. Nur die KI und ein `+` Button.

---

## 🎨 Interaktive Demo (HTML-Prototyp)

**Datei:** `docs/assets/wave-bubble-demo.html`

Vollständig animierter HTML-Prototyp der Wave-Bubble mit allen Zuständen:

```
Was die Demo zeigt:
├── Zustand 1: Große zentrale Bubble (Idle) + Input-Bar + Plus-Button
├── Alle 7 Wave-Zustände nebeneinander animiert:
│   Idle / Hört zu / Denkt / Antwortet / Aktion / Erfolg / Proaktiv
├── Zustand 2: Quickstart-Widgets Grid um die Bubble
└── Zustand 3: Bubble bottom-right im Feature-Bereich

Technisch:
├── Pure HTML + CSS (keine Abhängigkeiten)
├── CSS-Animationen für alle Wave-Zustände
├── Dark-Theme mit #07080f Hintergrund
├── Sora + DM Sans Fonts (Google Fonts)
└── Voll responsiv (Mobile + Desktop)
```

**Bubble-Zustände im Prototyp:**

| Zustand | Wellen-Verhalten | Farbe |
|---|---|---|
| Idle | Langsam nach außen | Blau/Lila |
| Hört zu | Pulsierend (in/out) | Cyan |
| Denkt | Spiralring rotiert | Indigo |
| Antwortet | Schnell nach außen + Glühen | Blau |
| Aktion | Rotierend + Spin | Cyan |
| Erfolg | Burst + Grün | Grün |
| Proaktiv | Sanft + Gold-Badge | Gold |

---

## Die pulsierende Wave-Bubble

### Visuelles Konzept

Die Bubble ist das Herzstück der ganzen UI.
Sie sitzt **zentral** auf dem Bildschirm — umgeben von konzentrischen
Wellen die sich kontinuierlich verändern je nach Agent-Zustand.

**Im Zentrum der Bubble: das Foto oder Avatar des Coaches.**

```
        ≋≋≋≋≋≋≋≋≋≋≋≋≋
      ≋≋               ≋≋
    ≋≋    ~~~~~~~~~~~    ≋≋
   ≋≋   ~~           ~~   ≋≋
  ≋≋   ~   ┌───────┐   ~   ≋≋
  ≋≋   ~   │  📷   │   ~   ≋≋
  ≋≋   ~   │ Foto  │   ~   ≋≋
   ≋≋   ~   └───────┘   ~   ≋
    ≋≋   ~~           ~~   ≋≋
      ≋≋    ~~~~~~~~~~~    ≋≋
        ≋≋               ≋≋
          ≋≋≋≋≋≋≋≋≋≋≋≋≋
```

Member sieht nicht "eine KI" — er sieht **seinen Coach.**
Das ist der entscheidende emotionale Unterschied.

---

## Coach-Foto / Avatar in der Bubble

### Was der Admin hochladen kann

```
Admin-Einstellungen → KI-Agent → Bubble-Darstellung:

Option A: Eigenes Foto hochladen
  → Rundes Profilbild (min. 400×400px, JPG/PNG/WEBP)
  → Wird automatisch zentriert + kreisförmig beschnitten
  → Bubble-Rahmen passt sich an Branding-Farbe an

Option B: KI-Avatar hochladen
  → Generiertes oder erstelltes Avatar-Bild
  → Gleiche Anforderungen wie Foto
  → Ideal für Coaches die anonym bleiben wollen

Option C: Initials-Fallback (Standard)
  → Wenn kein Foto → Initialen des Coach-Namens
  → Hintergrund = Primärfarbe des Admin-Brandings
  → z.B. "LC" für Lars Coach
```

### Wenn Voice aktiv ist

```
Sprechend:  Foto + goldener Leuchtring + schnelle Wellen
Zuhörend:   Foto + blauer Ring + reagierende Wellen
Wartend:    Foto + langsame sanfte Wellen
```

### Technische Umsetzung — Upload

```php
// POST /admin/agent/bubble-avatar
// Validierung: JPG, PNG, WEBP | Max. 5MB | Min. 200×200px
// Verarbeitung: Zuschneiden auf 400×400px, kreisförmig
// Storage: /uploads/{webapp_id}/agent/bubble_avatar.jpg
// DB: webapp_settings → agent_bubble_avatar, agent_bubble_type
```

### UX — Upload-Flow im Admin

```
┌─────────────────────────────────────────┐
│ 🫧 Bubble-Darstellung                  │
│  Vorschau:   ≋≋≋≋≋                     │
│            ≋≋ 👤  ≋≋  ← Live-Vorschau  │
│              ≋≋≋≋≋                     │
│  [📷 Foto hochladen]                   │
│  [🎨 Avatar hochladen]                 │
│  [✏️ Initialen verwenden]              │
│  Rahmenfarbe: [●] Primärfarbe          │
│  [Speichern]                            │
└─────────────────────────────────────────┘
```

---

## Wave-Zustände nach Agent-Aktivität

| Agent-Zustand | Wave-Verhalten | Farbe | Geschwindigkeit |
|---|---|---|---|
| Wartet / Idle | Langsam pulsierend | Blau/Lila sanft | 3s Loop |
| Hört zu | Wellen reagieren auf Sprache | Blau lebhaft | Dynamisch |
| Denkt / verarbeitet | Spiralförmig nach innen | Lila/Indigo | 1.5s Loop |
| Antwortet (Text) | Wellen nach außen | Blau/Weiß | 1s Loop |
| Antwortet (Sprache) | Wellen pulsieren mit Voice | Blau lebendig | Echtzeit |
| Aktion ausführt | Rotierend, energetisch | Cyan/Blau | 0.8s Loop |
| Erfolg / fertig | Kurze Explosion nach außen | Grün/Blau | Einmalig |
| Fehler | Kurzes Zittern | Rot/Orange kurz | Einmalig |
| Proaktive Meldung | Sanftes Anstoßen | Lila/Gold | 2s Loop |

---

## 3 Zustände der Bubble

### Zustand 1 — Home (Bubble zentral)

```
┌─────────────────────────────────┐
│         ≋≋≋≋≋≋≋≋≋              │
│       ≋≋   ~~~~   ≋≋            │
│      ≋   ~ [👤] ~   ≋           │
│       ≋≋   ~~~~   ≋≋            │
│         ≋≋≋≋≋≋≋≋≋              │
│    "Was möchtest du tun?"       │
│    [Tippen oder Sprechen...]    │
│              [+]                │
└─────────────────────────────────┘
```

### Zustand 2 — Quickstart Layer

```
┌─────────────────────────────────┐
│  [📹 Kurs]      [📡 Webinar]   │
│  [✍️ Post]   ≋≋≋≋≋≋≋≋≋         │
│            ≋≋  [👤]  ≋≋         │
│  [👥 CRM]  ≋         ≋  [📊]   │
│  [📅 Plan]   ≋≋≋≋≋≋≋≋≋         │
│              [+]                │
└─────────────────────────────────┘
```

### Zustand 3 — Im Feature (bottom-right)

```
┌─────────────────────────────────┐
│ ← Zurück   Kurs-Editor          │
│   [Kurs-Inhalt hier...]         │
│                        ≋≋≋      │
│                       ≋[👤]≋    │
│                        ≋≋≋      │
└─────────────────────────────────┘
```

---

## Intent → Navigation Flow

```
User: "Ich will ein Webinar erstellen"
    ↓ KI erkennt Intent: webinar_creation
    ↓
[Manuell] → Webinar-Wizard öffnet als Slide-in
[KI]      → KI fragt Schritt für Schritt durch
    ↓
Bubble wandert → bottom-right, Coach-Foto bleibt sichtbar
```

---

## Quickstart Widgets

### Admin: 📹 Kurs · 📡 Webinar · ✍️ Post · 👥 CRM · 📊 Analytics · 📅 Kalender · 🎯 Funnel
### Member: ▶️ Weitermachen · 💬 KI-Coach · 📝 Posten · 📅 Buchen · 🏆 Fortschritt

Max. 6 Widgets. Reihenfolge per Drag & Drop.

---

## DSGVO

Einwilligung beim ersten Login. Wer nicht zustimmt → klassische Navigation bleibt.

---

## Technische Umsetzung

```
Frontend:
├── bubble.js              → Zustandsmaschine + Foto-Rendering
├── wave-animation.js      → CSS-basierte Wellen (7 Zustände)
├── intent-router.js       → Intent → View Navigation
└── quickstart.js          → Widget-Grid + Drag & Drop

Backend:
├── IntentService.php      → Intent-Erkennung via KI
├── AgentStateService.php  → Aktueller Agent-Zustand
├── BubbleAvatarService.php → Foto-Upload + Verarbeitung
└── Cron-Jobs              → Proaktive Meldungen

Storage: /uploads/{webapp_id}/agent/bubble_avatar.jpg
```

---

## Einordnung in Roadmap

```
Phase 10+ (nach Launch):
├── Basis-Bubble mit Foto-Upload
├── Wave-Animation (7 Zustände) — Demo: docs/assets/wave-bubble-demo.html
├── Intent-Erkennung (Top 10 Intents)
├── Quickstart-Widgets (Admin + Member)
└── Voice + Echtzeit-Wellen (ElevenLabs)
```
