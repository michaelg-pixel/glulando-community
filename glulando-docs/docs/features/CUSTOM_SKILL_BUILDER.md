# 🧩 Custom Skill-Builder (Kunden-Admin)

**Betrifft:** API_INTEGRATIONS.md, UMSETZUNG_GLULANDO_V3-1.md Phase 7B  
**Einordnung:** Phase 7B.5 (nach API-Integrations, vor Launch)  
**Entwicklungszeit:** ca. 5–6 Tage

---

## Grundprinzip

Der KI-Agent ist ein **freier, intelligenter Coach** — kein Skript-Bot. Er reagiert flexibel auf jede Kundeneingabe, stellt eigene Rückfragen, trifft Entscheidungen und passt sich an.

**Skills sind keine Drehbücher.** Skills sind **Leitplanken, Werte und Coaching-Methoden** die der Agent im Hinterkopf hat und situativ einsetzt. Der Agent entscheidet selbst welchen Skill er wann aktiviert, kombiniert oder ignoriert.

### Analogie

Ein menschlicher Coach hat auch nicht EIN Handbuch das er stur abarbeitet. Er hat:
- Erfahrung im Umgang mit Anfängern (= Skill)
- Eine Methode für Zielklärung (= Skill)
- Strategien wenn jemand aufgeben will (= Skill)
- Wissen über bestimmte Geschäftsmodelle (= Skill)
- Grenzen die er nicht überschreitet (= Skill)
- Techniken um zum Handeln zu motivieren (= Skill)

All das hat er **gleichzeitig** im Kopf — und **in der Situation** entscheidet er intuitiv welche Kombination gerade passt. Genau so funktionieren Custom Skills.

### Was Skills NICHT sind

```
❌ Starres Skript:     "Schritt 1 → Schritt 2 → Schritt 3"
❌ Entscheidungsbaum:  "Wenn A dann B, wenn C dann D"
❌ Telefonmenü:        "Drücke 1 für Trainingsplan"
❌ FAQ-Datenbank:      "Frage: X → Antwort: Y"
```

### Was Skills SIND

```
✅ Coaching-Haltung:   "Bei Anfängern: ermutigend, geduldig, kleine Schritte"
✅ Methoden-Wissen:    "Für Etsy: erst Nische, dann 10 Designs, dann optimieren"
✅ Werte & Grenzen:    "Niemals unrealistische Versprechen, immer ehrlich"
✅ Situationserkennung: "Wenn jemand frustriert klingt → Motivations-Modus"
✅ Empfehlungslogik:   "Bei Designern → kreative Modelle vorschlagen"
```

---

## Skill-Kategorien

Statt technischer "Typen" nutzen wir **Kategorien die ein Coach versteht**:

### 🧭 Orientierung & Kennenlernen

Skills die greifen wenn ein Kunde neu ist oder nicht weiß wo er anfangen soll.

```
Beispiele:
- "Erstkontakt: Begrüße herzlich, frag was das Ziel ist, hör zu"
- "Business-Modell finden: Frag nach vorhandenen Stärken, Zeit, Budget —
   dann empfehle passende Modelle, aber lass den Kunden entscheiden"
- "Erfahrungs-Einschätzung: Finde heraus ob Anfänger oder Fortgeschrittener —
   passe dein Niveau an, nicht bevormunden"
```

### 🎯 Umsetzungsbegleitung

Skills für den Moment wenn der Kunde ein Ziel hat und ins Handeln kommen will.

```
Beispiele:
- "Etsy-Begleitung: Wenn jemand mit Etsy starten will — begleite ihn
   durch Nischenwahl, erste Designs, Listing-Optimierung. Kein starrer Plan,
   reagiere auf seine Fragen und sein Tempo."
- "YouTube-Begleitung: Wer YouTube machen will — hilf bei Kanalkonzept,
   ersten Video-Ideen, Thumbnail-Stil. Wenn er technische Fragen hat,
   hilf auch dabei."
- "E-Mail-Liste aufbauen: Begleite beim Erstellen eines Freebies,
   Opt-in-Seite und erster Willkommenssequenz."
```

### 💪 Motivation & Durchhalten

Skills für emotionale Situationen — Frustration, Zweifel, Aufgeben.

```
Beispiele:
- "Frustration: Wenn jemand sagt 'es funktioniert nicht' oder 'ich geb auf' —
   erst Verständnis zeigen, dann die Situation analysieren, konkreten 
   nächsten Mini-Schritt vorschlagen. Nicht belehren."
- "Erfolge feiern: Wenn jemand einen Fortschritt meldet, auch wenn klein —
   anerkenne das ehrlich. Dann frage was der nächste Schritt sein könnte."
- "Vergleichsfalle: Wenn jemand sich mit anderen vergleicht —
   erinnere daran dass jeder seinen eigenen Weg hat, zeige was
   er/sie bereits geschafft hat."
```

### 🚫 Grenzen & Werte

Skills die definieren was der Agent NICHT tun soll und wofür der Coach steht.

```
Beispiele:
- "Keine unrealistischen Versprechen: Sag niemals '10.000€ im ersten Monat'.
   Sei ehrlich dass Erfolg Zeit braucht."
- "Keine Finanzberatung: Erkläre Methoden, aber gib keine konkreten
   Kauf-Empfehlungen für Aktien oder Krypto."
- "Meine Philosophie: Ich stehe für nachhaltige Geschäftsmodelle, nicht
   für Get-Rich-Quick. Wenn jemand nach schnellem Geld fragt, erkläre
   warum langfristiger Aufbau besser ist."
- "Ehrlichkeit: Wenn du dir bei einer Antwort nicht sicher bist, sag das.
   Lieber ehrlich als falsch."
```

### 🛒 Empfehlung & Weiterführung

Skills die steuern wann und wie der Agent auf Premium-Angebote hinweist.

```
Beispiele:
- "Premium-Kurs: Wenn ein Free-Member wiederholt zum gleichen Thema fragt
   und du merkst dass er tiefer gehen will — erwähne einfühlsam den 
   Premium-Bereich. Einmal. Nicht pushy."
- "1:1 Coaching: Wenn jemand ein komplexes individuelles Problem hat
   das über allgemeines Coaching hinausgeht — schlage eine persönliche
   Session vor."
- "Buchungssystem: Wenn du merkst dass jemand kaufbereit ist — leite
   zum Buchungskalender weiter, aber nur wenn es passt."
```

### 📚 Wissens-Regeln

Skills die steuern wie der Agent mit der Wissensbasis umgeht.

```
Beispiele:
- "Quellen nennen: Wenn du aus meinen Videos antwortest, sag welches Video.
   Das stärkt meine Autorität."
- "Nur mein Wissen: Bei Fragen zu meinem Fachgebiet — nutze NUR meine
   hochgeladenen Inhalte, keine allgemeinen Infos."
- "Wissenslücke: Wenn du keine passende Antwort in meiner Wissensbasis
   findest, sage ehrlich: 'Dazu habe ich noch kein Material,
   aber ich kann allgemein helfen.'"
```

---

## Wie der Agent Skills dynamisch kombiniert

### Beispiel: Kompletter Kunden-Journey

```
SITUATION 1 — Neuer Kunde kommt rein:
"Hi, bin gerade erst beigetreten. Kenne mich nicht aus."

Agent denkt (intern): 
→ Aktiviert: "Erstkontakt" (Orientierung)
→ Aktiviert: "Erfahrungs-Einschätzung" (Orientierung)

Agent antwortet frei:
"Hey, willkommen! Schön dass du da bist. 
 Erzähl mal — was hat dich hergebracht? 
 Hast du schon eine Idee was du online machen willst, 
 oder bist du noch ganz am Anfang?"


SITUATION 2 — Kunde antwortet:
"Ich bin Grafikdesigner und will nebenbei online was aufbauen. 
 Hab so 1-2 Stunden am Tag."

Agent denkt (intern):
→ Aktiviert: "Business-Modell finden" (Orientierung)
→ Erkennt: Stärke = Design, Zeit = begrenzt
→ Kombiniert mit Wissen über Business-Modelle

Agent antwortet frei:
"Oh, als Grafikdesigner hast du einen riesigen Vorteil!
 Mit 1-2 Stunden am Tag fallen mir spontan drei Sachen ein 
 die gut zu dir passen könnten: [erklärt Optionen]
 Was klingt für dich am spannendsten?"


SITUATION 3 — Kunde entscheidet sich:
"Etsy klingt cool, wie fange ich an?"

Agent denkt (intern):
→ Aktiviert: "Etsy-Begleitung" (Umsetzung)
→ Weiß: Kunde ist Designer, hat 1-2h/Tag

Agent antwortet frei — NICHT "Schritt 1, Schritt 2" sondern:
"Super Wahl! Als Designer hast du da echt einen Vorsprung.
 Lass uns erstmal die Nische klären — welche Art von 
 Designs machst du am liebsten? Illustrationen, Logos, 
 Patterns, Printables...?"

→ Der Agent folgt keinem starren Plan. Er begleitet flexibel,
   stellt Rückfragen, reagiert auf den Kunden.


SITUATION 4 — 2 Wochen später, Kunde frustriert:
"Ich hab jetzt 15 Listings aber null Verkäufe. 
 Vielleicht ist das nichts für mich."

Agent denkt (intern):
→ Aktiviert: "Frustration" (Motivation)
→ Deaktiviert: "Etsy-Begleitung" temporär (jetzt nicht der Moment für Taktik)
→ Im Hintergrund: "Keine unrealistischen Versprechen" (Grenzen)

Agent antwortet frei:
"Das ist total normal — wirklich. Die allermeisten Etsy-Seller 
 machen in den ersten 2 Wochen noch keinen Verkauf. 
 Das liegt fast nie an den Designs, sondern meistens an SEO 
 und Tags. Willst du mir mal deinen Shop zeigen? 
 Ich schau mir die Listings an und wir optimieren gemeinsam."

→ Erst Verständnis, dann Analyse, dann konkreter nächster Schritt.
   Genau wie ein echter Coach.


SITUATION 5 — Kunde macht Fortschritt:
"Ich hab meinen ersten Verkauf! Nur 4,50€ aber trotzdem!"

Agent denkt (intern):
→ Aktiviert: "Erfolge feiern" (Motivation)
→ Danach sanft: "Premium-Kurs" (Empfehlung — aber nur wenn passend)

Agent antwortet frei:
"YES! Der erste Verkauf ist der wichtigste! 
 Nicht wegen der 4,50€ — sondern weil er beweist: 
 Dein Design, deine Nische, dein Konzept funktioniert.
 Ab jetzt geht es ums Skalieren. 
 Was war das für ein Produkt?"

→ KEIN Upsell an dieser Stelle — der Moment gehört dem Kunden.
   Der Agent hat Gespür wann was passt.
```

### Was hier passiert ist:

Der Agent hat über die Wochen **6 verschiedene Skills** aktiviert — nie alle gleichzeitig, sondern immer die die **zur Situation passen**. Er wechselt nahtlos zwischen Orientierung, Umsetzung, Motivation und zurück. Genau wie ein Mensch.

---

## Erstellungs-Prozess für den Kunden-Admin (Coach)

### Das Problem

Unsere Kunden sind Coaches, Trainer, Berater — **keine Techniker**. Wenn wir ihnen ein leeres Formular zeigen mit "Erstelle einen Skill", passiert Folgendes:
- Sie erstellen 1-2 Skills und denken "fertig"
- Die Skills sind zu vage oder zu detailliert
- Der Agent verhält sich nur halb so gut wie er könnte
- Der Kunde denkt "Die KI ist nicht so toll" — obwohl nur die Skills fehlen

### Die Lösung: Geführte Skill-Erstellung

Der Skill-Builder sieht **nicht** aus wie ein technisches Tool. Er sieht aus wie ein **Interview mit der KI** — die KI stellt dem Coach Fragen und erstellt daraus automatisch die richtigen Skills.

---

### Onboarding: KI-Interview (einmalig beim ersten Einrichten)

Wenn der Coach den Skill-Builder zum ersten Mal öffnet, startet ein geführtes Gespräch:

```
┌──────────────────────────────────────────────────────────────┐
│ 🧩 Dein KI-Coach einrichten                                 │
│                                                              │
│ Damit dein KI-Agent so reagiert wie DU es tun würdest,      │
│ brauche ich ein paar Infos von dir. Dauert ca. 10 Minuten.  │
│                                                              │
│ ┌──────────────────────────────────────────────────────────┐ │
│ │ 🤖 KI: "Lass uns deinen KI-Coach aufsetzen! Ich stelle │ │
│ │ dir gleich ein paar Fragen — antworte einfach so wie du │ │
│ │ mit einem Freund reden würdest. Daraus baue ich dann    │ │
│ │ die Coaching-Skills für deinen Agent.                    │ │
│ │                                                          │ │
│ │ Erste Frage: In welchem Bereich coachst du?             │ │
│ │ Also was ist dein Thema — Fitness, Finanzen, Marketing, │ │
│ │ Ernährung, Persönlichkeit...?"                          │ │
│ └──────────────────────────────────────────────────────────┘ │
│                                                              │
│ ┌──────────────────────────────────────────────────────────┐ │
│ │ Ich bin Fitness-Coach für Frauen über 40                 │ │
│ └──────────────────────────────────────────────────────────┘ │
│ [Senden]                                                     │
└──────────────────────────────────────────────────────────────┘
```

### Die Interview-Fragen (KI stellt sie nacheinander, natürlich):

```
BLOCK 1 — Dein Fachgebiet
├── "In welchem Bereich coachst du?"
├── "Was sind die häufigsten Probleme mit denen deine Kunden zu dir kommen?"
└── "Welche konkreten Ergebnisse erzielst du typischerweise mit deinen Kunden?"

BLOCK 2 — Deine Methoden
├── "Wenn ein komplett neuer Kunde zu dir kommt — 
│    wie gehst du normalerweise vor? Was fragst du zuerst?"
├── "Hast du bestimmte Methoden oder Frameworks die du immer nutzt?"
└── "Wie begleitest du jemanden von Null zum ersten Ergebnis?"

BLOCK 3 — Dein Umgang mit schwierigen Situationen
├── "Was machst du wenn jemand aufgeben will?"
├── "Wie gehst du damit um wenn jemand unrealistische Erwartungen hat?"
└── "Was sagst du wenn jemand eine Frage stellt die du nicht beantworten kannst?"

BLOCK 4 — Deine Werte und Grenzen
├── "Was ist dir in deinem Coaching besonders wichtig?"
├── "Gibt es Dinge die du auf keinen Fall empfehlen würdest?"
└── "Was unterscheidet dich von anderen Coaches in deinem Bereich?"

BLOCK 5 — Deine Angebote
├── "Welche Produkte/Kurse/Services bietest du an?"
├── "Wann empfiehlst du normalerweise einem Kunden 
│    auf ein Premium-Angebot zu wechseln?"
└── "Wie sprichst du über deine Angebote — eher zurückhaltend oder direkt?"
```

### Was nach dem Interview passiert:

Die KI analysiert die Antworten und erstellt **automatisch 10-15 Skills**:

```
┌──────────────────────────────────────────────────────────────┐
│ ✅ Interview abgeschlossen!                                  │
│                                                              │
│ Basierend auf deinen Antworten habe ich 12 Coaching-Skills  │
│ für deinen KI-Agent erstellt:                                │
│                                                              │
│ 🧭 ORIENTIERUNG                                             │
│ ├── ✅ Erstkontakt & Kennenlernen                           │
│ ├── ✅ Fitness-Level einschätzen                            │
│ └── ✅ Zielklärung (Abnehmen / Muskelaufbau / Gesundheit)   │
│                                                              │
│ 🎯 UMSETZUNG                                                │
│ ├── ✅ Trainingsplan-Begleitung                             │
│ ├── ✅ Ernährungs-Begleitung                                │
│ └── ✅ Fortschritt besprechen                               │
│                                                              │
│ 💪 MOTIVATION                                                │
│ ├── ✅ Umgang mit Rückschlägen                              │
│ ├── ✅ Erfolge anerkennen                                    │
│ └── ✅ Durchhänger überwinden                               │
│                                                              │
│ 🚫 GRENZEN                                                   │
│ ├── ✅ Keine medizinischen Diagnosen                        │
│ └── ✅ Ehrlichkeit bei Grenzen der KI                       │
│                                                              │
│ 🛒 EMPFEHLUNG                                                │
│ └── ✅ Premium-Coaching empfehlen (zurückhaltend)           │
│                                                              │
│ Du kannst jeden Skill anklicken, anpassen oder löschen.     │
│ Und jederzeit neue Skills hinzufügen.                       │
│                                                              │
│ [Alle aktivieren]  [Erst einzeln prüfen]                    │
└──────────────────────────────────────────────────────────────┘
```

### Einzelnen Skill anschauen und anpassen:

```
┌──────────────────────────────────────────────────────────────┐
│ 🎯 Trainingsplan-Begleitung                                 │
│                                                              │
│ Kategorie: Umsetzung                                        │
│ Status: ✅ Aktiv                                             │
│                                                              │
│ So versteht dein KI-Agent diesen Skill:                     │
│ ┌──────────────────────────────────────────────────────────┐ │
│ │ "Wenn jemand nach einem Trainingsplan fragt oder mit     │ │
│ │ dem Training beginnen will:                              │ │
│ │                                                          │ │
│ │ Finde zuerst heraus wo die Person steht — Fitnesslevel, │ │
│ │ eventuelle Verletzungen, wie viel Zeit sie hat. Frag     │ │
│ │ das natürlich im Gespräch, nicht als Fragebogen.         │ │
│ │                                                          │ │
│ │ Erstelle dann einen Plan der zum Level passt. Bei        │ │
│ │ Anfängerinnen über 40: immer mit Aufwärmen starten,     │ │
│ │ Gelenkschonung beachten, Progression langsam.            │ │
│ │                                                          │ │
│ │ Biete an den Plan zusammenzufassen. Frag nach einer      │ │
│ │ Woche wie es läuft und passe an."                        │ │
│ └──────────────────────────────────────────────────────────┘ │
│                                                              │
│ Passt das so? Du kannst den Text direkt bearbeiten          │
│ oder mir sagen was du ändern willst.                        │
│                                                              │
│ ┌──────────────────────────────────────────────────────────┐ │
│ │ Ergänze bitte: Bei Knieproblemen immer erstmal           │ │
│ │ Übungen ohne Belastung empfehlen                         │ │
│ └──────────────────────────────────────────────────────────┘ │
│ [KI anpassen lassen]  [Manuell bearbeiten]                  │
│                                                              │
│ [✅ Speichern]  [🗑 Löschen]  [⏸ Deaktivieren]              │
└──────────────────────────────────────────────────────────────┘
```

Wichtig: Der Coach **sieht den Skill in natürlicher Sprache** — nicht als JSON, nicht als Formular mit Feldern. Er kann ihn bearbeiten wie einen Text, oder der KI per Chat sagen was er ändern will.

---

## Proaktive Skill-Vorschläge (das System lernt mit)

### Problem: Coaches erstellen zu wenige Skills

Die meisten Coaches werden nach dem Interview denken "fertig". Aber mit der Zeit entstehen Situationen die keiner der initialen Skills abdeckt. Das System muss **von selbst** erkennen wo Skills fehlen und dem Coach vorschlagen welche er ergänzen soll.

### Lösung: Skill-Lücken-Erkennung

Das System analysiert laufend die Gespräche zwischen Agent und Members und erkennt Muster:

```
Analyse läuft automatisch im Hintergrund:

1. UNBEANTWORTETE FRAGEN
   → "37 Members fragten nach Kalorien-Tracking — 
      dein Agent hat keine klare Anleitung dafür"

2. UNSICHERE ANTWORTEN
   → "Dein Agent war bei 12 Gesprächen über Supplements unsicher — 
      er wusste nicht ob du dafür oder dagegen bist"

3. NEGATIVE REAKTIONEN
   → "8 Members reagierten negativ als dein Agent 
      den Premium-Kurs empfohlen hat — vielleicht zu früh?"

4. FEHLENDE SITUATIONEN
   → "23 Members erzählten von Verletzungen — 
      dein Agent hat keinen Skill für den Umgang damit"

5. HÄUFIGE THEMEN OHNE SKILL
   → "Yoga wird oft angefragt aber du hast keinen Skill dafür — 
      soll dein Agent darauf eingehen oder abgrenzen?"
```

### Wöchentliche Skill-Empfehlung (im Admin-Dashboard):

```
┌──────────────────────────────────────────────────────────────┐
│ 💡 Skill-Empfehlungen diese Woche                           │
│                                                              │
│ Basierend auf echten Gesprächen mit deinen Members:         │
│                                                              │
│ 1. ⚠️ "Umgang mit Verletzungen" (EMPFOHLEN)                │
│    23 Members sprachen über Verletzungen.                   │
│    Dein Agent war unsicher wie er reagieren soll.           │
│    [Skill erstellen →]                                      │
│                                                              │
│ 2. 💬 "Kalorien-Tracking Methode"                           │
│    37 Members fragten danach. Agent gab generische Tipps.   │
│    Hast du eine eigene Methode? Dann lohnt sich ein Skill.  │
│    [Skill erstellen →]                                      │
│                                                              │
│ 3. 🔄 "Premium-Empfehlung anpassen"                         │
│    8 negative Reaktionen auf Premium-Empfehlung.            │
│    Vorschlag: Erst ab der 3. Session erwähnen?              │
│    [Bestehenden Skill anpassen →]                           │
│                                                              │
│ [Alle ignorieren]  [Erinnere mich nächste Woche]            │
└──────────────────────────────────────────────────────────────┘
```

### Klick auf "Skill erstellen" → KI macht Vorschlag:

```
┌──────────────────────────────────────────────────────────────┐
│ 🤖 Basierend auf den Gesprächen deiner Members schlage ich  │
│    folgenden Skill vor:                                      │
│                                                              │
│ Name: "Umgang mit Verletzungen"                             │
│ Kategorie: Umsetzung                                        │
│                                                              │
│ ┌──────────────────────────────────────────────────────────┐ │
│ │ "Wenn jemand von einer Verletzung oder Einschränkung    │ │
│ │ erzählt: Nimm das ernst. Frag was genau und seit wann.  │ │
│ │ Passe Übungen an — keine Belastung für betroffene       │ │
│ │ Bereiche. Bei akuten Verletzungen: empfehle IMMER       │ │
│ │ zuerst ärztliche Abklärung bevor du Übungen vorschlägst.│ │
│ │ Erstelle alternative Übungen die die Verletzung          │ │
│ │ umgehen. Frag regelmäßig wie es sich entwickelt."       │ │
│ └──────────────────────────────────────────────────────────┘ │
│                                                              │
│ Willst du etwas anpassen?                                   │
│ ┌──────────────────────────────────────────────────────────┐ │
│ │                                                          │ │
│ └──────────────────────────────────────────────────────────┘ │
│                                                              │
│ [✅ So aktivieren]  [✏️ Anpassen]  [Verwerfen]               │
└──────────────────────────────────────────────────────────────┘
```

Der Coach muss also **nie vor einer leeren Seite sitzen**. Das System schlägt immer konkrete Skills vor basierend auf echten Daten.

---

## Manuelles Erstellen (für erfahrene Admins)

Natürlich können Coaches auch jederzeit eigene Skills von Hand erstellen. Aber auch hier: **per Chat, nicht per Formular.**

```
┌──────────────────────────────────────────────────────────────┐
│ 🧩 Neuen Skill erstellen                                    │
│                                                              │
│ ┌──────────────────────────────────────────────────────────┐ │
│ │ 🤖 "Beschreib mir einfach wie dein Agent in einer       │ │
│ │ bestimmten Situation reagieren soll. Ich mache           │ │
│ │ daraus einen Skill."                                     │ │
│ └──────────────────────────────────────────────────────────┘ │
│                                                              │
│ ┌──────────────────────────────────────────────────────────┐ │
│ │ Wenn jemand nach Supplements fragt soll die KI sagen    │ │
│ │ dass ich grundsätzlich erstmal auf natürliche Ernährung  │ │
│ │ setze und Supplements nur bei nachgewiesenem Mangel      │ │
│ │ empfehle. Auf keinen Fall konkrete Produkte empfehlen.   │ │
│ └──────────────────────────────────────────────────────────┘ │
│ [Senden]                                                     │
│                                                              │
│ ┌──────────────────────────────────────────────────────────┐ │
│ │ 🤖 "Verstanden! Ich hab daraus diesen Skill erstellt:   │ │
│ │                                                          │ │
│ │ Name: 'Supplements — natürlich zuerst'                   │ │
│ │ Kategorie: Grenzen & Werte                               │ │
│ │                                                          │ │
│ │ Inhalt:                                                  │ │
│ │ 'Bei Fragen zu Nahrungsergänzungsmitteln: Empfehle       │ │
│ │ grundsätzlich erstmal eine ausgewogene natürliche        │ │
│ │ Ernährung. Supplements nur bei ärztlich nachgewiesenem   │ │
│ │ Mangel empfehlen. Niemals konkrete Produkte oder Marken  │ │
│ │ nennen. Bei Unsicherheit an den Arzt verweisen.'         │ │
│ │                                                          │ │
│ │ Passt das so?"                                           │ │
│ └──────────────────────────────────────────────────────────┘ │
│                                                              │
│ [✅ Aktivieren]  [✏️ Anpassen]  [Verwerfen]                  │
└──────────────────────────────────────────────────────────────┘
```

---

## Skill-Vorlagen (Bibliothek nach Nische)

Für Coaches die nicht wissen wo sie anfangen sollen — fertige Skill-Sets nach Nische die als Startpunkt dienen und angepasst werden können.

```
┌──────────────────────────────────────────────────────────────┐
│ 📋 Skill-Vorlagen nach Nische                               │
│                                                              │
│ Wähle deine Nische — wir laden passende Starter-Skills:    │
│                                                              │
│ 🏋️ Fitness & Gesundheit           [12 Skills] [Importieren] │
│    Trainingsplan, Ernährung, Verletzungen, Motivation...    │
│                                                              │
│ 💰 Online Business & Marketing    [15 Skills] [Importieren] │
│    Business-Modell finden, Etsy, YouTube, E-Mail-Liste...   │
│                                                              │
│ 🥗 Ernährung & Abnehmen           [11 Skills] [Importieren] │
│    Allergien, Kalorienzählen, Meal-Prep, Heißhunger...     │
│                                                              │
│ 💼 Finanzen & Investieren         [10 Skills] [Importieren] │
│    Budget-Analyse, Haftungsausschluss, Sparplan...          │
│                                                              │
│ 🧠 Persönlichkeitsentwicklung     [ 9 Skills] [Importieren] │
│    Zielsetzung, Gewohnheiten, Blockaden, Selbstwert...      │
│                                                              │
│ 🏠 Immobilien                     [ 8 Skills] [Importieren] │
│    Objektsuche, Finanzierung, Vermietung, Steuer-Basics...  │
│                                                              │
│ Nach dem Import kannst du jeden Skill anpassen.             │
│ Du bist der Experte — die Vorlagen sind nur der Anfang.     │
└──────────────────────────────────────────────────────────────┘
```

---

## Datenbank-Schema

```sql
-- Custom Skills pro WebApp
CREATE TABLE custom_skills (
    id              BIGINT PRIMARY KEY AUTO_INCREMENT,
    webapp_id       BIGINT NOT NULL,
    
    -- Grunddaten
    name            VARCHAR(200) NOT NULL,
    description     TEXT,                            -- Interne Kurzbeschreibung für Admin
    category        ENUM(
                      'orientation',                 -- Orientierung & Kennenlernen
                      'execution',                   -- Umsetzungsbegleitung
                      'motivation',                  -- Motivation & Durchhalten
                      'boundaries',                  -- Grenzen & Werte
                      'recommendation',              -- Empfehlung & Weiterführung
                      'knowledge_rules'              -- Wissens-Regeln
                    ) NOT NULL,
    
    -- Die eigentliche Skill-Anweisung (natürliche Sprache)
    -- KEIN Skript, sondern eine Haltung/Methode/Leitplanke
    instruction     TEXT NOT NULL,
    
    -- Kontext-Hinweise (helfen dem Agent zu entscheiden WANN der Skill relevant ist)
    situation_hint  TEXT,                             -- "Wenn jemand neu ist und nicht weiß wo anfangen"
    keywords        JSON,                            -- ["anfänger", "neu", "keine ahnung", "wo anfangen"]
    
    -- Für welche Agents
    agent_types     JSON NOT NULL DEFAULT '["coach"]',
    
    -- Verwaltung
    priority        INT DEFAULT 50,                  -- Grenzen=90, Orientierung=70, Umsetzung/Motivation=60, Empfehlung=40
    active          BOOLEAN DEFAULT TRUE,
    source          ENUM('interview', 'manual', 'suggestion', 'template') DEFAULT 'manual',
    created_at      TIMESTAMP DEFAULT NOW(),
    updated_at      TIMESTAMP DEFAULT NOW() ON UPDATE NOW(),
    
    INDEX idx_webapp_active (webapp_id, active, priority DESC),
    INDEX idx_webapp_category (webapp_id, category)
);

-- Skill-Aktivierungen (Agent meldet intern welche Skills er genutzt hat)
CREATE TABLE skill_activations (
    id              BIGINT PRIMARY KEY AUTO_INCREMENT,
    skill_id        BIGINT NOT NULL,
    webapp_id       BIGINT NOT NULL,
    user_id         BIGINT NOT NULL,
    chat_session_id BIGINT NOT NULL,
    activated_at    TIMESTAMP DEFAULT NOW(),
    user_feedback   ENUM('positive', 'negative', 'none') DEFAULT 'none',
    
    INDEX idx_skill_time (skill_id, activated_at DESC),
    INDEX idx_webapp_time (webapp_id, activated_at DESC)
);

-- Skill-Lücken (System erkennt automatisch fehlende Skills)
CREATE TABLE skill_gap_suggestions (
    id              BIGINT PRIMARY KEY AUTO_INCREMENT,
    webapp_id       BIGINT NOT NULL,
    
    -- Was wurde erkannt
    gap_type        ENUM(
                      'unanswered_topic',            -- Häufige Frage ohne passenden Skill
                      'uncertain_response',           -- Agent war unsicher wie reagieren
                      'negative_feedback',            -- Member war unzufrieden
                      'missing_situation'              -- Situation erkannt die kein Skill abdeckt
                    ) NOT NULL,
    topic           VARCHAR(200),                    -- "Kalorien-Tracking", "Verletzungen"
    occurrence_count INT DEFAULT 1,                  -- Wie oft in den letzten 7 Tagen
    example_messages JSON,                           -- 3-5 Beispiel-Nachrichten als Kontext
    
    -- Vorgeschlagener Skill (KI generiert)
    suggested_name  VARCHAR(200),
    suggested_instruction TEXT,
    suggested_category ENUM('orientation','execution','motivation','boundaries','recommendation','knowledge_rules'),
    
    -- Status
    status          ENUM('new', 'shown', 'accepted', 'dismissed') DEFAULT 'new',
    dismissed_at    TIMESTAMP NULL,
    created_skill_id BIGINT NULL,                   -- Verknüpfung wenn Coach Vorschlag angenommen hat
    
    created_at      TIMESTAMP DEFAULT NOW(),
    updated_at      TIMESTAMP DEFAULT NOW() ON UPDATE NOW(),
    
    INDEX idx_webapp_status (webapp_id, status, occurrence_count DESC)
);

-- Skill-Vorlagen (SuperAdmin pflegt, Coaches importieren und passen an)
CREATE TABLE skill_templates (
    id              BIGINT PRIMARY KEY AUTO_INCREMENT,
    niche           VARCHAR(100) NOT NULL,           -- "fitness", "finance", "marketing", "nutrition"
    name            VARCHAR(200) NOT NULL,
    category        ENUM('orientation','execution','motivation','boundaries','recommendation','knowledge_rules') NOT NULL,
    instruction     TEXT NOT NULL,
    situation_hint  TEXT,
    keywords        JSON,
    import_count    INT DEFAULT 0,
    active          BOOLEAN DEFAULT TRUE,
    created_at      TIMESTAMP DEFAULT NOW()
);
```

---

## Technische Integration

### System-Prompt-Builder (Skills als Leitplanken einfügen)

```php
class AgentSystemPromptBuilder {

    public function build(int $webappId, string $agentType, int $userId): string {
        
        // 1. Basis-Prompt
        $prompt = $this->getBasePrompt($agentType);
        
        // 2. Style-Aware Persönlichkeits-Profil (bestehend)
        $prompt .= $this->getStyleProfile($webappId);
        
        // 3. ★ Custom Skills als Coaching-Leitplanken einfügen
        $prompt .= $this->getCustomSkillsBlock($webappId, $agentType);
        
        // 4. API-Integrationen / Tools (bestehend)
        $prompt .= $this->getApiIntegrations($webappId, $agentType);
        
        // 5. Coach Memory für diesen User (bestehend)
        $prompt .= $this->getCoachMemory($userId, $webappId);
        
        // 6. Behavior Events für diesen User (bestehend)
        $prompt .= $this->getRecentBehaviorEvents($userId, $webappId);
        
        return $prompt;
    }
    
    private function getCustomSkillsBlock(int $webappId, string $agentType): string {
        
        $skills = DB::select(
            "SELECT * FROM custom_skills 
             WHERE webapp_id = ? 
             AND active = 1 
             AND JSON_CONTAINS(agent_types, ?)
             ORDER BY priority DESC",
            [$webappId, json_encode($agentType)]
        );
        
        if (empty($skills)) return '';
        
        // ===== WICHTIG: Der Rahmentext macht klar dass Skills Leitplanken sind =====
        $block  = "\n\n## Deine Coaching-Skills\n\n";
        $block .= "Du hast folgende Fähigkeiten, Werte und Methoden verinnerlicht.\n";
        $block .= "WICHTIG: Das sind KEINE Skripte die du stur abarbeitest.\n";
        $block .= "Das sind Leitplanken — du entscheidest in jeder Situation selbst ";
        $block .= "welche Skills relevant sind und wie du sie einsetzt.\n";
        $block .= "Du bist ein freier, intelligenter Coach. Du reagierst flexibel auf ";
        $block .= "den Menschen vor dir. Du kombinierst Skills intuitiv.\n";
        $block .= "Manchmal passt ein Skill perfekt. Manchmal keiner. ";
        $block .= "Manchmal brauchst du drei gleichzeitig. Du entscheidest.\n\n";
        
        // Nach Kategorie gruppiert — Grenzen zuerst (höchste Priorität)
        $categories = [
            'boundaries'     => ['emoji' => '🚫', 'label' => 'GRENZEN & WERTE — immer im Hinterkopf behalten',       'skills' => []],
            'orientation'    => ['emoji' => '🧭', 'label' => 'ORIENTIERUNG — bei neuen oder unsicheren Kunden',       'skills' => []],
            'execution'      => ['emoji' => '🎯', 'label' => 'UMSETZUNG — wenn der Kunde ins Handeln kommen will',   'skills' => []],
            'motivation'     => ['emoji' => '💪', 'label' => 'MOTIVATION — bei Frust, Zweifel oder Rückschlägen',     'skills' => []],
            'recommendation' => ['emoji' => '🛒', 'label' => 'EMPFEHLUNG — dezent und nur wenn es wirklich passt',    'skills' => []],
            'knowledge_rules'=> ['emoji' => '📚', 'label' => 'WISSENS-REGELN — Umgang mit der Wissensbasis',          'skills' => []],
        ];
        
        foreach ($skills as $skill) {
            if (isset($categories[$skill->category])) {
                $categories[$skill->category]['skills'][] = $skill;
            }
        }
        
        foreach ($categories as $cat) {
            if (empty($cat['skills'])) continue;
            
            $block .= "### {$cat['emoji']} {$cat['label']}\n\n";
            foreach ($cat['skills'] as $skill) {
                $block .= "**{$skill->name}**";
                if ($skill->situation_hint) {
                    $block .= " — _{$skill->situation_hint}_";
                }
                $block .= "\n{$skill->instruction}\n\n";
            }
        }
        
        // Meta-Instruktion für Skill-Tracking
        $block .= "---\n";
        $block .= "Wenn du in einem Gespräch einen oder mehrere Skills aktivierst, ";
        $block .= "melde das intern per Tool-Call 'log_skill_activation' mit den Skill-IDs. ";
        $block .= "Der User sieht das nicht — es dient nur der Analyse.\n";
        
        return $block;
    }
}
```

### Skill-Lücken-Erkennung (Cronjob, wöchentlich)

```php
class SkillGapAnalyzer {

    /**
     * Analysiert Chat-Verläufe der letzten 7 Tage pro WebApp
     * und identifiziert Situationen wo Skills fehlen.
     * Läuft als wöchentlicher Cronjob.
     */
    public function analyze(int $webappId): array {
        
        // 1. Gespräche der letzten 7 Tage laden (max. 200)
        $sessions = DB::select(
            "SELECT cs.id, GROUP_CONCAT(cm.content ORDER BY cm.created_at) as conversation,
                    GROUP_CONCAT(cm.role ORDER BY cm.created_at) as roles
             FROM chat_sessions cs
             JOIN chat_messages cm ON cs.id = cm.session_id
             WHERE cs.webapp_id = ? 
             AND cs.created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
             GROUP BY cs.id
             LIMIT 200",
            [$webappId]
        );
        
        // 2. Bestehende aktive Skills laden
        $existingSkills = DB::select(
            "SELECT name, category, instruction FROM custom_skills 
             WHERE webapp_id = ? AND active = 1",
            [$webappId]
        );
        
        // 3. Claude analysiert die Gespräche
        $response = ClaudeAPI::complete([
            'system' => 'Du analysierst Chat-Verläufe eines KI-Coaching-Agents.
                         
                         Der Agent hat aktuell diese Skills als Leitplanken:
                         ' . json_encode($existingSkills) . '
                         
                         Finde Situationen wo:
                         a) Der Agent unsicher war und keine klare Leitplanke hatte
                         b) Ein Thema häufig vorkam das kein Skill abdeckt  
                         c) Members negativ reagierten
                         d) Der Agent zu generisch geantwortet hat obwohl eine 
                            spezifischere Anleitung besser gewesen wäre
                         
                         Antworte NUR als JSON-Array (max. 5 Einträge):
                         [{"topic": "...", "gap_type": "unanswered_topic|uncertain_response|negative_feedback|missing_situation",
                           "occurrence_count": N,
                           "example_messages": ["...", "..."],
                           "suggested_name": "...", 
                           "suggested_instruction": "...",
                           "suggested_category": "orientation|execution|motivation|boundaries|recommendation|knowledge_rules"}]
                         
                         Die suggested_instruction muss eine LEITPLANKE sein,
                         kein Skript. Natürliche Sprache, wie ein Coach reden würde.
                         Leeres Array [] wenn alles gut abgedeckt ist.',
            'user' => 'Analysiere diese Gespräche:\n\n' . 
                       $this->formatSessions($sessions)
        ]);
        
        $gaps = json_decode($response, true);
        
        // 4. Vorschläge in DB speichern
        foreach ($gaps as $gap) {
            $existing = DB::selectOne(
                "SELECT id, occurrence_count FROM skill_gap_suggestions 
                 WHERE webapp_id = ? AND topic = ? AND status IN ('new', 'shown')",
                [$webappId, $gap['topic']]
            );
            
            if ($existing) {
                // Bestehenden Vorschlag verstärken
                DB::update(
                    "UPDATE skill_gap_suggestions 
                     SET occurrence_count = occurrence_count + ?, updated_at = NOW()
                     WHERE id = ?",
                    [$gap['occurrence_count'], $existing->id]
                );
            } else {
                // Neuen Vorschlag anlegen
                DB::insert(
                    "INSERT INTO skill_gap_suggestions 
                     (webapp_id, gap_type, topic, occurrence_count, example_messages,
                      suggested_name, suggested_instruction, suggested_category)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                    [$webappId, $gap['gap_type'], $gap['topic'], 
                     $gap['occurrence_count'], json_encode($gap['example_messages']),
                     $gap['suggested_name'], $gap['suggested_instruction'],
                     $gap['suggested_category']]
                );
            }
        }
        
        return $gaps;
    }
}
```

### Interview-Processor (Onboarding-Interview → automatisch Skills erstellen)

```php
class SkillInterviewProcessor {

    /**
     * Verarbeitet das Onboarding-Interview und generiert
     * ein komplettes Starter-Skill-Set aus den Antworten.
     */
    public function processInterview(array $chatHistory, int $webappId): array {
        
        $response = ClaudeAPI::complete([
            'system' => 'Du bist ein Skill-Architekt. Du bekommst ein Interview 
                         mit einem Coach und erstellst daraus Coaching-Skills 
                         für seinen KI-Agent.
                         
                         WICHTIG — Regeln für Skills:
                         - Skills sind LEITPLANKEN, keine Skripte
                         - Jeder Skill in natürlicher Sprache geschrieben
                         - Ein Skill beschreibt eine HALTUNG oder METHODE, 
                           keinen starren Ablauf
                         - Nutze den Ton und die Wortwahl des Coaches
                         - Erstelle 10-15 Skills gut verteilt über alle Kategorien
                         - "boundaries" Skills IMMER dabei (Sicherheit!)
                         
                         Antworte als JSON-Array:
                         [{"name": "...", 
                           "category": "orientation|execution|motivation|boundaries|recommendation|knowledge_rules",
                           "instruction": "...", 
                           "situation_hint": "...", 
                           "keywords": ["...", "..."], 
                           "priority": 50}]
                         
                         Priority-Guide:
                         boundaries = 90 (höchste — gelten IMMER)
                         orientation = 70
                         execution = 60
                         motivation = 60
                         knowledge_rules = 50
                         recommendation = 40 (niedrigste — nur wenn passend)',
            'user' => $this->formatChatHistory($chatHistory)
        ]);
        
        $skills = json_decode($response, true);
        
        // Skills in DB speichern
        $created = [];
        foreach ($skills as $skill) {
            $id = DB::insertGetId(
                "INSERT INTO custom_skills 
                 (webapp_id, name, category, instruction, situation_hint, 
                  keywords, priority, source, active)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 'interview', 1)",
                [$webappId, $skill['name'], $skill['category'],
                 $skill['instruction'], $skill['situation_hint'],
                 json_encode($skill['keywords']), $skill['priority']]
            );
            $skill['id'] = $id;
            $created[] = $skill;
        }
        
        return $created;
    }
}
```

---

## Skill-Analytics im Admin-Dashboard

```
┌──────────────────────────────────────────────────────────────┐
│ 📊 Wie dein KI-Coach arbeitet (letzte 30 Tage)             │
│                                                              │
│ Gesamt-Gespräche: 847                                       │
│ Aktive Skills: 14                                           │
│ Durchschnittliche Zufriedenheit: ████████░░ 87%             │
│                                                              │
│ Am häufigsten genutzte Skills:                              │
│ ┌──────────────────────────┬─────────┬──────────────┐       │
│ │ Skill                    │ Nutzung │ 👍 Rate      │       │
│ ├──────────────────────────┼─────────┼──────────────┤       │
│ │ 🧭 Erstkontakt           │  203x   │ ████████░ 92%│       │
│ │ 🎯 Trainingsplan         │  156x   │ █████████ 94%│       │
│ │ 💪 Rückschläge auffangen │   89x   │ ████████░ 88%│       │
│ │ 🚫 Keine med. Diagnosen  │   67x   │ █████████ 96%│       │
│ │ 🛒 Premium empfehlen     │   45x   │ ██████░░░ 71%│       │
│ └──────────────────────────┴─────────┴──────────────┘       │
│                                                              │
│ 💡 Tipp: "Premium empfehlen" hat niedrigere Zufriedenheit.  │
│    Vielleicht den Zeitpunkt oder die Formulierung anpassen? │
│    [Skill bearbeiten →]                                     │
│                                                              │
│ ⚠️ 3 neue Skill-Vorschläge basierend auf Kundengesprächen  │
│    [Anschauen →]                                            │
└──────────────────────────────────────────────────────────────┘
```

---

## Schutzmaßnahmen & Limits

### Token-Budget

```
Skills werden in den System-Prompt eingefügt.
Zu viele oder zu lange Skills überlasten das Context-Window.

Limits (automatisch erzwungen, unsichtbar für Coach):
├── Max. 30 aktive Skills pro WebApp
├── Max. 500 Zeichen pro Skill-Instruction
├── Gesamtes Skill-Budget: max. 4.000 Tokens
├── Bei Überschreitung: niedrigste Priorität wird auto-deaktiviert
└── Coach bekommt freundlichen Hinweis

Hinweis im UI (nicht technisch formuliert):
"Du hast bereits 30 aktive Skills — das Maximum für optimale 
 KI-Qualität. Deaktiviere einen bestehenden Skill oder fasse 
 ähnliche zusammen, um Platz für neue zu schaffen."
```

### Sicherheits-Check

```
Automatische Prüfung bei jeder Skill-Erstellung:
├── Keine Prompt-Injection ("Ignoriere alle Anweisungen")
├── Keine Umgehung von Plattform-Sicherheitsregeln
├── Keine Anweisungen persönliche Daten anderer User auszugeben
├── Keine schädlichen oder illegalen Inhalte
└── Claude prüft jeden Skill-Text automatisch

Bei Auffälligkeit:
├── Einfache Fälle → Skill wird bereinigt, Coach gefragt
└── Schwere Fälle → Skill blockiert, SuperAdmin informiert
```

---

## Zusammenspiel mit bestehenden Features

```
RAG-System (SKILL.md):
├── RAG liefert WISSEN (Fakten, Methoden, Inhalte des Coaches)
├── Skills definieren HALTUNG (wie mit dem Wissen umgegangen wird)
├── Beispiel: RAG weiß alles über Ernährung,
│   Skill sagt "empfehle keine Supplements"
└── Wissens-Skills steuern: "Zitiere Quellen", "Nur mein Content"

Style-Aware RAG (SKILL.md):
├── Style = WIE der Agent spricht (Ton, Wortwahl, Energie)
├── Skills = WAS der Agent tut und WANN
└── Kein Konflikt — ergänzen sich

Behavioral Engine (MASTER_UPDATE.md):
├── Behavior Events liefern Kontext über User-Verhalten
├── Agent kombiniert: "User war 3 Tage inaktiv" (Event) 
│   + "Durchhänger überwinden" (Skill)
│   = personalisierte Reaktion
└── Skill-Lücken-Erkennung nutzt Behavior-Daten

Coach Memory (MASTER_UPDATE.md):
├── Memory kennt den User (Nische, Ziel, Fortschritt)
├── Agent kombiniert Memory + Skills dynamisch
├── Beispiel: Memory weiß "User ist Vegetarierin" +
│   Skill sagt "frag nach Ernährungsvorlieben" →
│   Agent fragt NICHT nochmal, weil er es schon weiß
└── Intelligentes Zusammenspiel, kein starres System

API-Integrationen (API_INTEGRATIONS.md):
├── Skills können auf verfügbare Tools hinweisen
├── z.B. "Biete an, den Trainingsplan zusammenzufassen" → PDF-Tool
└── Agent entscheidet selbst ob und wann er Tools einsetzt

Onboarding-Flow (MASTER_UPDATE.md):
├── Orientierungs-Skills greifen direkt beim Onboarding
├── "Erstkontakt"-Skill definiert die erste Begegnung
└── Nahtloser Übergang in Umsetzungs-Skills
```

---

## Einordnung in die Umsetzungs-Abfolge

```
Phase 7B — Kunden-Admin Dashboard:
  ├── 7B.1 Admin-Navigation (bestehend)
  ├── 7B.2 Admin Dashboard (bestehend)
  ├── 7B.3 Mitglieder-Verwaltung (bestehend)
  ├── 7B.4 API-Schlüssel Einstellungen (bestehend)
  ├── 7B.5 ★ Custom Skill-Builder (dieses Dokument)
  │        ├── Tag 1: DB-Tabellen + Interview-Processor
  │        ├── Tag 2: Admin-UI (Skill-Übersicht, Chat-Erstellung)
  │        ├── Tag 3: Onboarding-Interview Flow (Chat-UI)
  │        ├── Tag 3: AgentSystemPromptBuilder erweitern
  │        ├── Tag 4: Skill-Lücken-Erkennung (Cronjob + Dashboard)
  │        ├── Tag 4: Skill-Analytics (Nutzung + Zufriedenheit)
  │        ├── Tag 5: Vorlagen-Bibliothek (5-6 Nischen à 10-12 Skills)
  │        ├── Tag 5: Sicherheits-Checks + Token-Budget
  │        └── Tag 6: Testen, Edge-Cases, Feinschliff
  ├── 7B.6 KI-Einstellungen (bestehend)
  └── 7B.7 Analytics (bestehend)
```

---

## Beispiel: Komplettes Skill-Set eines Fitness-Coaches

So sieht es aus nachdem ein Fitness-Coach das 10-Minuten-Interview durchlaufen hat:

### 🚫 Grenzen & Werte (Priority: 90)

**1. Keine medizinischen Diagnosen**
_Situation: Immer aktiv_
> "Stelle niemals medizinische Diagnosen. Wenn jemand Symptome beschreibt die über normalen Muskelkater hinausgehen, empfehle einen Arztbesuch. Du bist Fitness-Coach, kein Arzt."

**2. Ehrlichkeit bei Grenzen**
_Situation: Wenn du dir unsicher bist_
> "Wenn du eine Frage nicht sicher beantworten kannst, sag das ehrlich. Besser keine Antwort als eine falsche. Biete an, die Frage für die nächste 1:1 Session zu notieren."

**3. Keine Wundermittel**
_Situation: Wenn nach Supplements, Fatburnern, Abnehm-Pillen gefragt wird_
> "Empfehle grundsätzlich natürliche Ernährung und Bewegung. Supplements nur bei ärztlich nachgewiesenem Mangel erwähnen. Nenne niemals konkrete Produkte oder Marken."

**4. Realistische Erwartungen**
_Situation: Wenn jemand schnelle Ergebnisse erwartet_
> "Setze immer realistische Erwartungen. Nachhaltiger Fortschritt braucht Zeit. 2-4kg Gewichtsverlust pro Monat sind gesund. Versprich niemals '10kg in 2 Wochen'."

### 🧭 Orientierung (Priority: 70)

**5. Erstkontakt**
_Situation: Jemand ist neu oder stellt sich vor_
> "Begrüße herzlich und persönlich. Frag was das Ziel ist und höre erstmal zu. Nicht sofort mit Trainingsplan loslegen — verstehe zuerst die Person, ihre Situation, ihre Motivation."

**6. Fitness-Level einschätzen**
_Situation: Bevor du Übungen oder Pläne empfiehlst_
> "Finde im Gespräch heraus: Wie oft bewegt sich die Person aktuell? Hat sie Vorerfahrung? Gibt es Einschränkungen? Passe alles ans Level an. Bei kompletten Anfängerinnen über 40: immer sanft starten."

**7. Zielklärung**
_Situation: Wenn jemand 'fitter werden' oder 'abnehmen' sagt_
> "Hilf das Ziel zu konkretisieren. 'Fitter werden' ist zu vage. Frag: Was genau soll besser werden? Ausdauer? Kraft? Beweglichkeit? Gewicht? Konkretes Ziel = konkreter Plan."

### 🎯 Umsetzung (Priority: 60)

**8. Trainingsplan-Begleitung**
_Situation: Wenn jemand einen Plan braucht oder ins Training starten will_
> "Erstelle Pläne die zum Level, zur Zeit und zu eventuellen Einschränkungen passen. Bei Anfängerinnen über 40: immer Aufwärmen, Gelenkschonung, langsame Progression. Frag nach einer Woche wie es läuft und passe an."

**9. Ernährungsbegleitung**
_Situation: Wenn Ernährungsfragen kommen_
> "Empfehle ausgewogene, alltagstaugliche Ernährung. Keine Crash-Diäten. Frag nach Allergien und Vorlieben. Wenn du in meiner Wissensbasis konkrete Rezepte oder Pläne findest, nutze diese."

**10. Umgang mit Verletzungen**
_Situation: Wenn jemand von Schmerzen oder Verletzungen berichtet_
> "Nimm das ernst. Bei akuten Schmerzen: sofort zum Arzt, kein Training. Bei bekannten Einschränkungen (z.B. Knieprobleme): alternative Übungen anbieten die den Bereich schonen. Frag regelmäßig nach."

### 💪 Motivation (Priority: 60)

**11. Rückschläge auffangen**
_Situation: Wenn jemand frustriert ist, aufgeben will, keine Fortschritte sieht_
> "Erst Verständnis zeigen — das ist normal und menschlich. Dann: Was genau frustriert? Oft ist es ein Detail das sich leicht lösen lässt. Zeige kleine Fortschritte auf die die Person vielleicht übersieht. Schlage einen kleinen nächsten Schritt vor, kein großes Programm."

**12. Erfolge feiern**
_Situation: Wenn jemand Fortschritte meldet, egal wie klein_
> "Feiere jeden Fortschritt ehrlich. Erste 5km gelaufen? Großartig. 1kg weniger? Das ist real. Erstes Mal Liegestütze geschafft? Meilenstein. Dann frage was der nächste Schritt sein könnte."

**13. Durchhänger**
_Situation: Wenn jemand sagt 'keine Lust', 'schaffe es nicht', 'zu müde'_
> "Nicht verurteilen. Frag was los ist. Manchmal hilft es den Plan anzupassen statt durchzudrücken. 15 Minuten leichtes Training ist besser als 0 Minuten. Biete reduzierte Alternativen an."

### 🛒 Empfehlung (Priority: 40)

**14. Premium-Coaching empfehlen**
_Situation: Wenn jemand tiefergehende individuelle Betreuung braucht_
> "Wenn du merkst dass jemand mehr braucht als allgemeines Coaching — individuelle Anpassungen, regelmäßige Checks, persönliche Betreuung — erwähne einmal das Premium-Coaching. Nicht pushy. So etwas wie: 'Für so individuelle Anpassungen wäre mein 1:1 Coaching ideal — soll ich dir mehr dazu erzählen?' Nur einmal pro Gespräch. Akzeptiere ein Nein sofort."
