# 🎙️ Feature Spec: Voice Input & Device Intelligence

> Status: Geplant — bereit zur Implementierung  
> Priorität: Hoch (Mobile UX + Differenzierung)  
> Komplexität: Mittel  
> Abhängigkeiten: Chat-Interface, KI-Agent, Skill-System

---

## Zusammenfassung

Zwei eng verwandte Features die zusammen eine deutlich bessere Mobile-Erfahrung schaffen:

1. **Voice Input** — Nutzer können per Sprache mit dem KI-Coach kommunizieren
2. **Device Intelligence** — KI erkennt das Gerät und passt Verhalten, Output-Empfehlungen und Task-Vorschläge automatisch an

Beide Features arbeiten unsichtbar im Hintergrund und erfordern keine manuelle Konfiguration durch den Nutzer.

---

## Feature 1: Voice Input

### Ziel

Nutzer auf dem Handy sollen den KI-Coach genauso natürlich nutzen können wie eine WhatsApp-Sprachnachricht. Keine langen Tipp-Sessions mehr. Besonders wichtig für unterwegs, beim Spazieren, oder wenn jemand — wie typisch bei Online-Unternehmern — eine Idee hat und sie sofort loswerden will.

### Technische Umsetzung

```
Browser-native: Web Speech API (SpeechRecognition)
Kosten: €0 — keine externe API nötig
Fallback: Whisper API (OpenAI) für Browser ohne Web Speech API Support
Verfügbarkeit: Chrome Mobile, Safari iOS 14.5+, Chrome Desktop
```

### UI/UX

```
Chat-Interface:
├── Mikrofon-Icon neben dem Texteingabefeld
├── Tap → Recording startet (visueller Puls-Indikator)
├── Tap nochmal oder kurze Pause → Recording stoppt
├── Text erscheint automatisch im Eingabefeld (editierbar)
├── Nutzer kann korrigieren bevor er abschickt
└── Oder: sofort abschicken via "Senden" Button

Visuelles Feedback:
├── Roter Puls während Recording
├── Waveform-Animation (zeigt dass Mikrofon aktiv ist)
├── "Hört zu..." Text im Input-Feld
└── Bei Fehler: freundliche Meldung "Mikrofon nicht verfügbar"
```

### KI-Verhalten bei Voice Input (SKILL_VOICE_INPUT)

Wenn die Nachricht per Sprache eingegeben wurde, wird ein verstecktes Metadaten-Flag mitgeschickt: `input_method: "voice"`. Die KI reagiert darauf mit angepasstem Verhalten:

```
ERKANNTE MUSTER bei Voice:
├── Filler-Wörter ignorieren ("ähm", "also", "sozusagen")
├── Satzfragmente sinnvoll ergänzen
├── Emotionalen Ton erkennen (Erschöpfung, Aufregung, Unsicherheit)
├── Bei langen Sprach-Eingaben: kurz zusammenfassen was verstanden wurde
└── Ton der Antwort: wärmer, weniger formal, keine langen Bullet-Listen

ANTWORT-FORMAT bei Voice:
├── Kürzer als bei Text-Eingabe
├── Maximal 3 Hauptpunkte
├── Keine komplizierten Markdown-Strukturen
└── Gesprächston statt Report-Ton
```

### Datenschutz

```
- Sprachdaten werden NICHT gespeichert
- Nur der transkribierte Text wird an die KI übergeben
- Transkription läuft lokal im Browser (Web Speech API)
- Bei Whisper-Fallback: Audio wird nach Transkription sofort gelöscht
- DSGVO-Hinweis beim ersten Mikrofon-Zugriff (Browser-Standard)
```

---

## Feature 2: Device Intelligence

### Ziel

Die KI erkennt ob jemand am Handy oder am PC arbeitet und passt ihr Verhalten entsprechend an — ohne den Nutzer damit zu konfrontieren. Kein "Bitte wechsle zum PC" als erstes. Stattdessen: intelligente Hinweise genau dann wenn ein Task es wirklich erfordert.

### Geräteerkennung

```javascript
// Technische Erkennung im Frontend
const deviceInfo = {
  type: /Mobi|Android/i.test(navigator.userAgent) ? 'mobile' : 'desktop',
  screenWidth: window.innerWidth,
  touchDevice: 'ontouchstart' in window,
  inputMethod: 'text' // oder 'voice' wenn Voice Input genutzt wurde
}
// Wird als Kontext-Header mit jeder Anfrage mitgeschickt
```

### Verhaltenslogik der KI je nach Gerät

```
MOBILE — KI bevorzugt:
├── Kurze, fokussierte Tasks ("Was soll ich JETZT tun?")
├── Quick Wins statt komplexe Strategien
├── Voice-Input-Reminder wenn viel zu tippen wäre
├── Einfache Checkboxen statt mehrseitiger Dokumente
├── Motivations-Impulse, emotionale Check-ins
└── Link-Delivery: "Ich schicke dir das auch per E-Mail fürs Desktop"

DESKTOP — KI bevorzugt:
├── Vollständige Strategiedokumente und Pläne
├── Landingpage/Webseiten-Erstellung
├── Webinar-Aufbau und Kurs-Erstellung
├── Video-Skripte und längere Content-Pieces
├── Funnel-Planung und komplexe Workflows
└── Vollständige Analytics-Reports
```

### Konkretes Verhalten bei Desktop-only Tasks auf Mobile

Die KI liefert NICHT eine abgespeckte Version. Sie kommuniziert klar und freundlich:

```
BEISPIEL 1 — Webseite auf Mobile:

User (Mobile): "Erstelle mir eine Landingpage für meinen Kurs"

KI: "Sehr gerne! Ich erstelle dir jetzt eine vollständige, 
responsive Landingpage — das dauert 2 Minuten.

Kleiner Hinweis: Zum Bearbeiten und finalen Prüfen empfehle 
ich dir den Desktop. Ich schicke dir den Link auch direkt 
per E-Mail, damit du ihn gleich zur Hand hast.

Soll ich sofort anfangen?"
```

```
BEISPIEL 2 — Webinar-Setup auf Mobile:

User (Mobile): "Ich will ein Webinar aufsetzen"

KI: "Perfekt — Webinare sind dein stärkster Conversion-Kanal.

Das vollständige Setup (Struktur, Technik, Präsentation, 
Follow-up-Sequenz) machen wir am besten gemeinsam am Desktop — 
da hast du alles im Blick und kannst direkt bearbeiten.

Was ich dir JETZT schon auf dem Handy vorbereiten kann:
→ Das Thema und die Kernbotschaft des Webinars definieren
→ Deinen Wunschtermin festlegen
→ Die 3 wichtigsten Fragen deiner Zielgruppe sammeln

Soll ich damit anfangen, damit wir am Desktop sofort loslegen können?"
```

```
BEISPIEL 3 — Quick Win Task auf Mobile (kein Hinweis nötig):

User (Mobile): "Gib mir eine Idee für meinen nächsten Instagram-Post"

KI: [Antwortet direkt und vollständig — kein Desktop-Hinweis nötig]
```

### E-Mail-Weiterleitung bei Desktop-Tasks

```
Wenn KI ein Desktop-Ergebnis auf Mobile liefert:
├── Automatisch E-Mail generieren: "Dein Ergebnis wartet auf dich"
├── Link zur Webapp mit direktem Sprung zum Ergebnis
├── Timing: sofort nach Erstellung
└── Betreff: "[Glulando] Deine [Webseite/Webinar/Strategie] ist fertig"
```

---

## Zusammenspiel beider Features

```
SZENARIEN:

Voice + Mobile → Quick-Win-Modus:
"Hey, ich hab gerade eine Idee — was hältst du von einem 
Mini-Kurs über Instagram Stories?"
→ KI: kurze, enthusiastische Antwort, schlägt sofortigen nächsten Schritt vor

Voice + Mobile → Desktop-Task erkannt:
"Ich will eine komplette Webseite für meinen Kurs machen"
→ KI: "Super Idee! Ich fange sofort an. Den Link schicke ich 
dir per E-Mail — am Desktop kannst du dann alles final anschauen."
→ Erstellt die Webseite trotzdem vollständig

Text + Mobile → normales Verhalten mit Device-Intelligence
Text + Desktop → voller Funktionsumfang, keine Einschränkungen
```

---

## Implementierungs-Reihenfolge

```
Phase 1 — Voice Input (2-3 Tage):
├── Web Speech API Integration im Chat-Interface
├── Mikrofon-Button UI
├── input_method Flag im Request-Header
└── SKILL_VOICE_INPUT aktivieren wenn Flag gesetzt

Phase 2 — Device Detection (1 Tag):
├── deviceInfo Objekt im Frontend
├── Als Kontext-Header mitschicken
└── KI-System-Prompt: Device-Context einbauen

Phase 3 — Smart Routing (2-3 Tage):
├── Desktop-Task-Erkennung in der KI-Logik
├── E-Mail-Weiterleitung bei Mobile + Desktop-Task
└── UX-Tests mit echten Nutzern
```

---

## Metriken für Erfolg

```
- Voice Input Nutzungsrate auf Mobile (Ziel: >30% der Mobile-Sessions)
- Task-Completion-Rate Mobile vs. Desktop (Ziel: Angleichung um >20%)
- E-Mail-Öffnungsrate bei "Dein Ergebnis wartet" (Ziel: >60%)
- Support-Anfragen "Handy-Problem" (Ziel: -50% nach Launch)
- Session-Länge Mobile (Ziel: +40% durch Voice-Eingabe)
```

---

*Erstellt: Februar 2026*
