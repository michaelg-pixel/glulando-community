# 🧠 Agent Skills — SuperAdmin & Admin Konfiguration

## Grundprinzip

Skills sind keine starren Skripte — sie sind **Leitplanken, Werte
und Methoden** die der Agent im Hinterkopf hat und situativ einsetzt.

```
SuperAdmin definiert → Plattform-weite Basis-Skills (für alle WebApps)
Admin definiert     → Community-spezifische Skills (für seine Members)
Agent kombiniert    → beide Ebenen dynamisch in jedem Gespräch
```

---

## Zwei Skill-Ebenen

### Ebene 1 — SuperAdmin Skills (Plattform-weit)

SuperAdmin definiert Skills die auf **jeder** WebApp aktiv sind.
Diese können vom Admin nicht deaktiviert werden.

```
Beispiele SuperAdmin-Skills:
├── "Begrüße jeden neuen Member innerhalb 5 Min nach Eintritt"
├── "Erinnere inaktive Members nach 3 Tagen sanft"
├── "Verweise bei technischen Problemen immer an den Support"
├── "Niemals persönliche Daten anderer Members weitergeben"
├── "Halte dich an DSGVO — keine sensiblen Daten speichern"
└── "Bei Suizid-Andeutungen: sofort professionelle Hilfe empfehlen"
```

**SuperAdmin-Skills sind:**
- Sicherheits-Leitplanken
- Plattform-Compliance
- Basis-Verhalten das überall gelten muss

---

### Ebene 2 — Admin Skills (Community-spezifisch)

Admin definiert Skills die seinen **persönlichen Coach-Stil** abbilden.
Diese ergänzen die SuperAdmin-Skills — überschreiben sie nie.

```
Beispiele Admin-Skills:
├── "Mein Stil ist motivierend, direkt, manchmal humorvoll"
├── "Meine Nische: Fitness für Frauen 40+"
├── "Empfehle meinen Premium-Kurs erst ab dem 3. Gespräch"
├── "Bei Ernährungsfragen: keine Supplements empfehlen"
├── "Wenn jemand frustriert ist: erst Verständnis, dann Lösung"
└── "Yoga gehört nicht zu meinem Angebot — klar kommunizieren"
```

---

## Hintergrund-Tasks (Agent arbeitet autonom)

Der Agent führt im Hintergrund Aufgaben aus — auch wenn der Admin
nicht online ist. Ausgelöst durch Cron-Jobs.

### Proaktive Member-Betreuung

```
Trigger: Member seit 3 Tagen nicht online
→ Agent schreibt personalisierte Nachricht in Coach-Stil
→ Verbraucht 1 Admin-Credit

Trigger: Neuer Member tritt bei
→ Agent begrüßt ihn innerhalb 5 Min
→ Stellt sich vor, fragt nach Ziel
→ Verbraucht 1 Admin-Credit

Trigger: Member hat Kurs-Kapitel nicht weitergemacht (5+ Tage)
→ Agent erinnert ihn sanft
→ Verbraucht 1 Admin-Credit

Trigger: Member hat Webinar-Registrierung aber nicht teilgenommen
→ Agent fragt nach, bietet Aufzeichnung an
→ Verbraucht 1 Admin-Credit
```

### Wöchentliche Admin-Unterstützung

```
Trigger: Montag 08:00 Uhr
→ Agent analysiert Community-Aktivität der letzten Woche
→ Erstellt Content-Vorschläge für den Admin
→ Fasst zusammen: "3 Members haben nach X gefragt"
→ Verbraucht 2 Admin-Credits

Trigger: 1. des Monats
→ Agent erstellt Monats-Report für Admin
→ Aktivste Members, häufigste Fragen, Skill-Lücken
→ Verbraucht 3 Admin-Credits
```

---

## Credit-Schutz bei Hintergrund-Tasks

```
Vor jeder autonomen Aktion:
    ↓
Credit-Check: Hat Admin genug Credits?
    ↓
Ja → Aktion ausführen → Credit abziehen
Nein → Aktion pausieren → Admin benachrichtigen

Admin-Benachrichtigung:
"⚠️ Dein KI-Agent konnte heute 8 Members nicht kontaktieren
 weil deine Credits erschöpft sind. [Credits kaufen]"
```

---

## Skill-Builder im Admin-Dashboard

Admin erstellt Skills per Chat-Interview — kein technisches Wissen nötig:

```
┌─────────────────────────────────────────────┐
│ 🧠 Skill erstellen                         │
│                                             │
│ KI: "Erzähl mir von deinem Coach-Stil.     │
│      Wie bist du mit Anfängern?"            │
│                                             │
│ Admin: "Ich bin sehr direkt, kein          │
│         Drumherumreden. Kleine Schritte     │
│         zuerst, dann skalieren."            │
│                                             │
│ KI: "Verstanden. Und bei Frustration?"      │
│                                             │
│ Admin: "Kurz Verständnis zeigen, dann       │
│         sofort Lösung. Nicht zu viel        │
│         Mitgefühl — das lähmt."             │
│                                             │
│ → Skill wird automatisch erstellt und       │
│   kann dann bearbeitet werden               │
└─────────────────────────────────────────────┘
```

---

## Skill-Limits

```
Max. 30 aktive Skills pro WebApp
Max. 500 Zeichen pro Skill
Gesamt-Budget: max. 4.000 Tokens

Bei Überschreitung: niedrigste Priorität wird auto-deaktiviert.
```

---

## Sicherheits-Check bei jedem Skill

```
Automatische Prüfung:
├── Keine Prompt-Injection
├── Keine Umgehung von Plattform-Regeln
├── Keine Weitergabe persönlicher Daten
└── Keine schädlichen Inhalte

Bei Auffälligkeit → Skill blockiert → SuperAdmin informiert
```

---

## SuperAdmin UI — Globale Skills verwalten

```
SuperAdmin → Plattform → Globale Agent-Skills

┌────────────────────────────────────────────┐
│ 🌐 Globale Skills (gelten für alle WebApps)│
│                                            │
│ ✅ Neuer-Member-Begrüßung (Standard)       │
│ ✅ Inaktivitäts-Erinnerung (Standard)      │
│ ✅ DSGVO-Compliance (Pflicht, nicht löschbar)│
│ ✅ Support-Weiterleitung (Standard)        │
│ ➕ Neuen globalen Skill erstellen           │
│                                            │
│ ⚠️ Pflicht-Skills können nicht             │
│    deaktiviert werden                      │
└────────────────────────────────────────────┘
```

---

## Admin UI — Eigene Skills verwalten

```
Admin → KI-Agent → Skills

┌────────────────────────────────────────────┐
│ 🧠 Meine Skills (8/30 aktiv)              │
│                                            │
│ ✅ Coach-Stil: Direkt & motivierend       │
│ ✅ Nische: Fitness Frauen 40+             │
│ ✅ Premium-Empfehlung ab Gespräch 3       │
│ ⏸️ Yoga-Abgrenzung (pausiert)             │
│                                            │
│ 💡 Skill-Empfehlungen (3 neu)             │
│    "37 Members fragten nach Ernährung..."  │
│    [Skill erstellen →]                    │
│                                            │
│ ➕ Neuen Skill erstellen                   │
└────────────────────────────────────────────┘
```

---

## Zusammenspiel mit anderen Features

```
RAG-System   → liefert WISSEN (was der Coach weiß)
Skills       → definieren VERHALTEN (wie der Agent damit umgeht)
Coach Memory → kennt den einzelnen USER (Ziel, Fortschritt, Stil)
Bubble       → zeigt ZUSTAND des Agents visuell an
```

---

## Einordnung in Roadmap

```
Phase 7B (Custom Skill Builder — Admin):
├── Skill-Interview per Chat
├── Skill-Liste + Bearbeitung
├── Skill-Lücken-Erkennung
└── Wöchentliche Empfehlungen

Phase 10+ (SuperAdmin Global Skills):
├── Globale Skill-Verwaltung
├── Pflicht-Skills (DSGVO etc.)
├── Hintergrund-Task Konfiguration
└── Credit-Schutz für autonome Aktionen
```
