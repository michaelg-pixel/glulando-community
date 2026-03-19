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

```
        ≋≋≋≋≋≋≋≋≋≋≋≋≋
      ≋≋               ≋≋
    ≋≋    ~~~~~~~~~~~    ≋≋
   ≋≋   ~~           ~~   ≋≋
  ≋≋   ~   ┌───────┐   ~   ≋≋
  ≋≋   ~   │  KI   │   ~   ≋≋
  ≋≋   ~   │Bubble │   ~   ≋≋
   ≋≋   ~   └───────┘   ~   ≋
    ≋≋   ~~           ~~   ≋≋
      ≋≋    ~~~~~~~~~~~    ≋≋
        ≋≋               ≋≋
          ≋≋≋≋≋≋≋≋≋≋≋≋≋
```

### Wave-Zustände nach Agent-Aktivität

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

### CSS-Konzept

```css
.bubble-wrapper {
    position: relative;
    display: flex;
    align-items: center;
    justify-content: center;
}

/* Wellen-Ringe */
.wave-ring {
    position: absolute;
    border-radius: 50%;
    border: 2px solid var(--wave-color);
    animation: waveExpand var(--wave-speed) ease-out infinite;
    opacity: 0;
}

.wave-ring:nth-child(1) { animation-delay: 0s; }
.wave-ring:nth-child(2) { animation-delay: 0.6s; }
.wave-ring:nth-child(3) { animation-delay: 1.2s; }

@keyframes waveExpand {
    0%   { transform: scale(1);   opacity: 0.8; }
    100% { transform: scale(2.5); opacity: 0; }
}

/* Zustand: Wartet */
.bubble-idle    { --wave-color: #6366f1; --wave-speed: 3s; }

/* Zustand: Denkt */
.bubble-thinking { --wave-color: #8b5cf6; --wave-speed: 1.5s; }

/* Zustand: Antwortet */
.bubble-speaking { --wave-color: #3b82f6; --wave-speed: 0.8s; }

/* Zustand: Proaktiv */
.bubble-proactive { --wave-color: #f59e0b; --wave-speed: 2s; }
```

---

## 3 Zustände der Bubble

### Zustand 1 — Home (Bubble zentral)

Leerer Bildschirm. Nichts ablenkt.
Bubble pulsiert in der Mitte. Wartet auf Eingabe.

```
┌─────────────────────────────────┐
│                                 │
│                                 │
│         ≋≋≋≋≋≋≋≋≋              │
│       ≋≋   ~~~~   ≋≋            │
│      ≋   ~  KI  ~   ≋           │
│       ≋≋   ~~~~   ≋≋            │
│         ≋≋≋≋≋≋≋≋≋              │
│                                 │
│    "Was möchtest du tun?"       │
│    [Tippen oder Sprechen...]    │
│                                 │
│              [+]                │
└─────────────────────────────────┘
```

### Zustand 2 — Quickstart Layer (`+` geklickt)

User hat eigene Widgets gepinnt.
Bubble bleibt — Widgets erscheinen drum herum.

```
┌─────────────────────────────────┐
│  [📹 Kurs]      [📡 Webinar]   │
│                                 │
│  [✍️ Post]   ≋≋≋≋≋≋≋≋≋         │
│            ≋≋  ~~~~  ≋≋         │
│  [👥 CRM]  ≋  ~ KI ~  ≋  [📊] │
│            ≋≋  ~~~~  ≋≋         │
│  [📅 Plan]   ≋≋≋≋≋≋≋≋≋         │
│                                 │
│              [+]                │
└─────────────────────────────────┘
```

User konfiguriert selbst welche Widgets er sieht.
Admin und Member haben unterschiedliche Widgets.

### Zustand 3 — Im Feature (Bubble bottom-right)

Sobald ein Bereich geöffnet wird wandert die Bubble
in die untere rechte Ecke — klein, dezent, immer da.

```
┌─────────────────────────────────┐
│ ← Zurück   Kurs-Editor          │
│─────────────────────────────────│
│                                 │
│   [Kurs-Inhalt hier...]         │
│                                 │
│                                 │
│                        ≋≋≋      │
│                       ≋ KI ≋    │
│                        ≋≋≋      │
└─────────────────────────────────┘
```

Proaktive Meldungen der KI: nur als **Badge oder sanftes Pulsieren**
— niemals als Popup, niemals störend.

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
als Slide-in
    ↓
Bubble wandert → bottom-right
KI begleitet weiter im Hintergrund
```

---

## Proaktive Meldungen (nie störend)

Die KI meldet sich von sich aus — aber **leise:**

```
Beispiele:

Im Kurs-Editor nach 20 Min:
→ Badge auf Bubble: "💡"
→ Klick darauf: "Du bist bei Kapitel 3 — soll ich den 
   Einleitungstext schreiben?"

Member war 5 Tage weg:
→ KI schreibt ihm (in Coach-Stimme)
→ Admin sieht in Zusammenfassung was passiert ist

Montag morgen für Admin:
→ Bubble pulsiert golden
→ "Ich hab 3 Content-Ideen für diese Woche — magst du sehen?"
```

---

## Voice — geklonte Coach-Stimme

Wenn der Admin Voice aktiviert:
- Bubble reagiert visuell auf Lautstärke (Echtzeit-Wellen)
- Member hört die Stimme des Coaches — nicht eine generische KI
- Bubble "atmet" mit der Sprache mit

```
DSGVO: Hinweis beim ersten Voice-Erlebnis:
"Du hörst jetzt eine KI-Stimme die auf Basis von 
 [Coach-Name]s Stimme erstellt wurde."
```

---

## Quickstart Widgets — was konfigurierbar ist

### Admin-Widgets
```
📹 Neuen Kurs erstellen
📡 Webinar planen
✍️  Community-Post schreiben
👥 CRM öffnen
📊 Analytics ansehen
💬 Nachrichten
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

User pinnt max. 6 Widgets. Reihenfolge per Drag & Drop.

---

## DSGVO

Beim ersten Login — Einwilligung bevor KI-Shell aktiv wird:

```
┌─────────────────────────────────────────┐
│ 🤖 Dein persönlicher KI-Assistent      │
│                                         │
│ Um dich optimal zu begleiten merkt      │
│ sich die KI wo du gerade arbeitest      │
│ und was du als nächstes vorhast.        │
│                                         │
│ ☐ Ich stimme der KI-Navigation zu      │
│                                         │
│ [Weiter]          [Klassische Ansicht]  │
└─────────────────────────────────────────┘
```

Wer nicht zustimmt → klassische Navigation bleibt.

---

## Technische Umsetzung (Übersicht)

```
Frontend:
├── bubble.js          → Zustandsmaschine (idle/thinking/speaking/acting)
├── wave-animation.js  → Canvas oder CSS-basierte Wellen
├── intent-router.js   → Erkennt Intent → navigiert zur View
└── quickstart.js      → Widget-Konfiguration + Drag & Drop

Backend:
├── IntentService.php  → Intent-Erkennung via KI
├── AgentStateService  → Verwaltet aktuellen Agent-Zustand
└── Cron-Jobs          → Proaktive Meldungen im Hintergrund

Zustand wird via:
├── WebSocket (Echtzeit-Voice-Reaktion)
└── Polling (alle 30s für proaktive Meldungen)
    kommuniziert
```

---

## Einordnung in Roadmap

```
Phase 10+ (nach Launch):
├── Basis-Bubble (Idle + Thinking + Speaking)
├── Intent-Erkennung (Top 10 häufigste Intents)
├── Quickstart-Widgets (Admin + Member)
├── Wave-Animation (CSS-basiert, 5 Zustände)
└── Voice-Integration (ElevenLabs geklont)
```
