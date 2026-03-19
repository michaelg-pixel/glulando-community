# 🫧 AI-First Shell — Conversational OS

## Grundprinzip

Keine klassische Navigation mehr. Die KI **ist** die UI.
Alles dahinter bleibt versteckt bis es gebraucht wird.

```
User sagt was er will → KI navigiert ihn hin → Bereich öffnet sich
```

Kein Menü. Keine Kategorien. Nur die KI und ein `+` Button.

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
  → Ideal für coaches die anonym bleiben wollen

Option C: Initials-Fallback (Standard)
  → Wenn kein Foto → Initialen des Coach-Namens
  → Hintergrund = Primärfarbe des Admin-Brandings
  → z.B. "LC" für Lars Coach
```

### Wie es für den Member aussieht

```
┌─────────────────────────────────┐
│                                 │
│         ≋≋≋≋≋≋≋≋≋              │
│       ≋≋           ≋≋           │
│      ≋   ┌───────┐   ≋          │
│      ≋   │ 👤🏋️  │   ≋          │
│      ≋   │ Lars  │   ≋          │
│      ≋   └───────┘   ≋          │
│       ≋≋           ≋≋           │
│         ≋≋≋≋≋≋≋≋≋              │
│                                 │
│   "Hey! Wie kann ich dir        │
│    heute helfen?" 🎙️            │
│                                 │
│   [Tippen oder Sprechen...]     │
│              [+]                │
└─────────────────────────────────┘
```

### Wenn Voice aktiv ist

Die Bubble reagiert auf die Sprache des Coaches:
- Foto bleibt sichtbar
- Wellen pulsieren mit der Lautstärke
- Leichtes Glühen um das Foto während gesprochen wird

```
Sprechend:
  Foto + goldener Leuchtring + schnelle Wellen

Zuhörend:
  Foto + blauer Ring + reagierende Wellen

Wartend:
  Foto + langsame sanfte Wellen
```

### Technische Umsetzung — Upload

```php
// Admin-Einstellungen → POST /admin/agent/bubble-avatar

// Validierung:
// - Dateityp: JPG, PNG, WEBP
// - Max. Größe: 5MB
// - Min. Auflösung: 200×200px

// Verarbeitung:
// - Zuschneiden auf 400×400px (quadratisch, zentriert)
// - Als bubble_avatar.jpg in /uploads/{webapp_id}/agent/ speichern
// - URL in webapp_settings speichern: agent_bubble_avatar

// DB:
// webapp_settings: agent_bubble_avatar = '/uploads/42/agent/bubble_avatar.jpg'
//                  agent_bubble_type   = 'photo' | 'avatar' | 'initials'
```

### UX — Upload-Flow im Admin

```
┌─────────────────────────────────────────┐
│ 🫧 Bubble-Darstellung                  │
│                                         │
│  Vorschau:                              │
│      ≋≋≋≋≋                             │
│    ≋≋ 👤  ≋≋    ← Live-Vorschau        │
│      ≋≋≋≋≋                             │
│                                         │
│  [📷 Foto hochladen]                   │
│  [🎨 Avatar hochladen]                 │
│  [✏️ Initialen verwenden]              │
│                                         │
│  Rahmenfarbe: [●] Primärfarbe          │
│               [○] Weiß                 │
│               [○] Benutzerdefiniert    │
│                                         │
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
│                                 │
│         ≋≋≋≋≋≋≋≋≋              │
│       ≋≋   ~~~~   ≋≋            │
│      ≋   ~ [👤] ~   ≋           │
│       ≋≋   ~~~~   ≋≋            │
│         ≋≋≋≋≋≋≋≋≋              │
│                                 │
│    "Was möchtest du tun?"       │
│    [Tippen oder Sprechen...]    │
│              [+]                │
└─────────────────────────────────┘
```

### Zustand 2 — Quickstart Layer

```
┌─────────────────────────────────┐
│  [📹 Kurs]      [📡 Webinar]   │
│                                 │
│  [✍️ Post]   ≋≋≋≋≋≋≋≋≋         │
│            ≋≋  [👤]  ≋≋         │
│  [👥 CRM]  ≋         ≋  [📊]   │
│            ≋≋       ≋≋          │
│  [📅 Plan]   ≋≋≋≋≋≋≋≋≋         │
│              [+]                │
└─────────────────────────────────┘
```

### Zustand 3 — Im Feature (bottom-right)

```
┌─────────────────────────────────┐
│ ← Zurück   Kurs-Editor          │
│─────────────────────────────────│
│   [Kurs-Inhalt hier...]         │
│                                 │
│                        ≋≋≋      │
│                       ≋[👤]≋    │
│                        ≋≋≋      │
└─────────────────────────────────┘
```

---

## Intent → Navigation Flow

```
User: "Ich will ein Webinar erstellen"
    ↓
KI erkennt Intent: webinar_creation
    ↓
KI: "Manuell oder soll ich dir Vorschläge machen?"
    ↓
[Manuell]              [KI-Vorschläge]
    ↓                       ↓
Webinar-Wizard          KI fragt Schritt
öffnet sich             für Schritt durch
    ↓
Bubble wandert → bottom-right, Coach-Foto bleibt sichtbar
```

---

## Quickstart Widgets

### Admin-Widgets
```
📹 Neuen Kurs erstellen
📡 Webinar planen
✍️  Community-Post schreiben
👥 CRM öffnen
📊 Analytics ansehen
📅 Content-Kalender
🎯 Funnel Builder
```

### Member-Widgets
```
▶️  Weitermachen (letzter Kurs)
💬 KI-Coach fragen
📝 In Community posten
📅 Coaching-Termin buchen
🏆 Mein Fortschritt
```

Max. 6 Widgets. Reihenfolge per Drag & Drop.

---

## DSGVO

```
┌─────────────────────────────────────────┐
│ 🤖 Dein persönlicher KI-Assistent      │
│                                         │
│ Um dich optimal zu begleiten merkt      │
│ sich die KI wo du gerade arbeitest.     │
│                                         │
│ ☐ Ich stimme der KI-Navigation zu      │
│                                         │
│ [Weiter]          [Klassische Ansicht]  │
└─────────────────────────────────────────┘
```

---

## Technische Umsetzung

```
Frontend:
├── bubble.js          → Zustandsmaschine + Foto-Rendering
├── wave-animation.js  → CSS-basierte Wellen
├── intent-router.js   → Intent → View Navigation
└── quickstart.js      → Widget-Konfiguration + Drag & Drop

Backend:
├── IntentService.php      → Intent-Erkennung via KI
├── AgentStateService.php  → Aktueller Agent-Zustand
├── BubbleAvatarService.php → Foto-Upload + Verarbeitung
└── Cron-Jobs              → Proaktive Meldungen

Storage:
└── /uploads/{webapp_id}/agent/bubble_avatar.jpg
```

---

## Einordnung in Roadmap

```
Phase 10+ (nach Launch):
├── Basis-Bubble mit Foto-Upload
├── Wave-Animation (5 Zustände)
├── Intent-Erkennung (Top 10 Intents)
├── Quickstart-Widgets
└── Voice + Echtzeit-Wellen
```
