# 🔁 Retention-Mechaniken — Member täglich aktiv halten

## Warum Retention das oberste Ziel ist

Aktive Members verbrauchen täglich Credits.
Inaktive Members verbrauchen keine Credits.

Jeder Tag den ein Member nicht auf der Plattform ist
= verlorener Umsatz für Michael und für den Coach.

**Retention ist die wichtigste technische Aufgabe
die der Entwickler direkt beeinflussen kann.**

---

## Mechanik 1 — Streak-System

```
Member chattet täglich → Streak-Zähler erhöht sich
Tag 7:   "🔥 7 Tage am Stück — du bist auf dem Weg!"
Tag 30:  "🏆 30 Tage Streak — du gehörst zu den Top 5%"
Tag 100: "💎 100 Tage — das ist außergewöhnlich"

Streak droht zu brechen:
  Push-Notification: "Dein 12-Tage-Streak läuft heute ab
                      2 Minuten reichen schon"
```

**Psychologisches Prinzip:** Menschen brechen keine Streaks.
Der Streak ist wichtiger als der Inhalt selbst.

### Technische Umsetzung

```sql
-- Streak-Tracking in user_behavior_events bereits vorhanden
-- Zusätzlich: streak_current + streak_max in users oder
--             separates Feld in user_intent_profiles

ALTER TABLE user_intent_profiles
  ADD COLUMN streak_current INT DEFAULT 0,
  ADD COLUMN streak_max     INT DEFAULT 0,
  ADD COLUMN last_active_date DATE NULL;
```

---

## Mechanik 2 — Proaktive KI-Nachrichten

### Zwei Typen — KI entscheidet selbst

```
TYPE A — Template-Nachricht (kostenlos)
  Kurz, automatisch, kein KI-Modell nötig
  Beispiele:
    "Hey [Name], dein Coach wartet auf dich 👋"
    "Du warst 2 Tage nicht da — 5 Minuten reichen"
    "Dein Streak läuft heute ab 🔥"

TYPE B — Personalisierte KI-Nachricht (1 Credit)
  KI generiert individuelle Nachricht basierend auf:
    - Letzter Aktivität
    - Fortschritt im Kurs
    - Coach Memory
    - Verhaltensdaten
  Beispiel:
    "Hey Lisa — du hast letzte Woche 3 Lektionen geschafft.
     Lektion 4 hat einen Tipp der perfekt zu deiner
     Situation passt. Ich hab's schon vorbereitet."
```

### Wer zahlt was

```
Template-Nachricht    → kostenlos  → Michael trägt Kosten (minimal)
KI-Nachricht          → 1 Credit   → Admin zahlt
                                     Admin muss Credits nachkaufen
                                     damit der KI-Coach aktiv bleibt
```

### Cronjob-Logik

```
Täglich läuft:
  → Prüfe alle Members die heute noch nicht aktiv waren
  → War inaktiv 1 Tag:  sende Template-Nachricht
  → War inaktiv 2 Tage: KI entscheidet Template oder personalisiert
  → War inaktiv 5 Tage: personalisierte KI-Nachricht (dringlicher)
  → War inaktiv 7 Tage: Email + Push + personalisierte Nachricht
```

---

## Mechanik 3 — Offene Schleifen erzeugen

Der KI-Coach beendet niemals eine Konversation vollständig.
Immer ein offener Faden der den Member zurückzieht.

```
Statt:  "Hier ist dein Trainingsplan. Viel Erfolg!"

Besser: "Hier ist dein Trainingsplan für diese Woche.
         Morgen schauen wir uns Schritt 2 an —
         ich bereite die Ernährungsoptimierung schon vor."
```

**Psychologisches Prinzip:** Zeigarnik-Effekt.
Unvollendete Aufgaben erzeugen kognitiven Druck.
Member kommt zurück weil etwas auf ihn wartet.

---

## Mechanik 4 — Persönliches Tagesritual

```
Beim ersten Login fragt die KI:
  "Wann bist du normalerweise am aktivsten — morgens oder abends?"

→ KI merkt sich die Uhrzeit in coach_memory
→ Sendet täglich genau zur gewünschten Zeit eine Nachricht
→ Wird zur Gewohnheit wie Zähneputzen
→ Push-Notification: "Dein Coach wartet — guten Morgen [Name]"
```

---

## Mechanik 5 — Fortschritts-Sichtbarkeit

```
Dashboard zeigt immer:
  ██████░░░░  60% zu deinem Ziel

Kurs-Fortschritt:
  Lektion 4 von 10 — du bist auf dem Weg ✅

Plan-Fortschritt:
  Woche 3 von 12 — noch 9 Wochen bis zu deinem Ziel
```

**Psychologisches Prinzip:** Unvollendetes erzeugt Drang
zur Vervollständigung. Der Balken muss gefüllt werden.

---

## Mechanik 6 — KI im Videokurs (Credit-Trigger)

Member schaut Videolektion → kann jederzeit Fragen stellen
→ KI beantwortet direkt im Video-Kontext
→ kostet Credits
→ erhöht Verständnis → Member schaut nächste Lektion
→ erhöht Retention und Credit-Verbrauch gleichzeitig

```
Jede Lektion hat einen "Frag den Coach"-Button
→ Öffnet KI-Chat mit Lektion als Kontext
→ Ø 3 Fragen pro Lektion × 10 Lektionen = 30-60 Credits pro Kurs
```

---

## Zusammenfassung — Was kostet was

| Mechanik | Kosten | Wer zahlt |
|---|---|---|
| Streak-System | €0 | niemand |
| Template-Nachrichten | €0 | niemand |
| Personalisierte KI-Nachrichten | 1 Credit/Nachricht | Admin |
| Offene Schleifen (Prompt-Design) | €0 | niemand |
| Tagesritual (Push-Notification) | €0 | niemand |
| Fortschrittsbalken | €0 | niemand |
| KI im Videokurs | 1-2 Credits/Frage | Member |

---

## Umsatz-Effekt der Retention

```
Ohne Retention:
  Member kommt 5x/Monat → kauft 1x Credits

Mit Retention (Streak + proaktive KI + offene Schleifen):
  Member kommt 20x/Monat → kauft 2-3x Credits

Faktor 2-3x Umsatz pro Member
ohne einen einzigen neuen Member zu akquirieren
```
