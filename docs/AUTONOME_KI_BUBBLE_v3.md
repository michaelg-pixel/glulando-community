# GLULANDO — Autonome KI-Bubble: Finaler Plan v3.2

## Vision

Die KI-Bubble ist der **persoenliche Coach-Clone** des Admins. Sie kennt sein gesamtes Wissen (RAG), spricht in seiner Stimme (Voice Clone), zeigt sein Foto als Avatar, lernt aus Verhalten, handelt autonom als Navigator, Ueberwacher, Co-Editor, sendet intelligente Push-Nachrichten, empfiehlt Produkte, erkennt Emotionen, erstellt Micro-Content, reagiert im Feed und kann im Autopilot-Modus die komplette Community managen.

**Kein Chatbot. Ein lernender, sprechender, verkaufender, empathischer Coach-Klon.**

---

## Die 11 Kernfaehigkeiten

| # | Faehigkeit | Beschreibung |
|---|-----------|-------------|
| 1 | **NAVIGATOR** | Einzige Navigation. Kein Menue. User sagt was er will. |
| 2 | **UEBERWACHER** | Liest DOM, kennt Kontext, erkennt Fehler in Echtzeit. |
| 3 | **CO-EDITOR** | Greift direkt in Editoren ein. Sections einfuegen, Texte schreiben. |
| 4 | **WISSENS-COACH** | RAG-gestuetzt. Beantwortet im Stil des Coaches. |
| 5 | **SPRECHENDER AVATAR** | Voice Clone (ElevenLabs). Coach-Foto als Avatar. |
| 6 | **PUSH-INTELLIGENCE** | Erinnert, motiviert, begleitet — zur richtigen Zeit. |
| 7 | **PRODUKT-BERATER** | Empfiehlt eigene + Affiliate-Produkte kontextbezogen. |
| 8 | **MOOD-DETECTOR** | Erkennt Frustration, Motivation, Unsicherheit — passt Ton an. |
| 9 | **MICRO-CONTENT-ENGINE** | Generiert Daily Nuggets, Quiz, Zusammenfassungen aus RAG. |
| 10 | **AUTOPILOT** | Admin uebergibt — Bubble managed die Community autonom. |
| 11 | **COMMUNITY-PERSONA** | Reagiert im Feed, begruesst neue Members, matched Buddys. |

---

## Bubble-Avatar und Erscheinung

```
Admin-Einstellungen -> KI-Bubble:

  [Bubble-Avatar hochladen] JPG/PNG, mind. 200x200px
  [Coach-Name]              Wird in allen Nachrichten verwendet
  [Bubble-Farbe]            Primaerfarbe der Ringe (aus Branding)
  
  Fallback: Initialen des Coach-Namens (z.B. "LC")
```

Members sehen: Coach-Foto, Coach-Name, Coach-Schreibstil, Coach-Stimme.
Nicht eine generische KI.

---

## 8 Bubble-Zustaende

| Zustand | Farbe | Animation | Bedeutung |
|---------|-------|-----------|-----------|
| Idle | Blau (sanft) | Langsame Wellen | Beobachtet still |
| Listening | Cyan | Schnelles Pulsieren | Hoert zu |
| Thinking | Lila | Wellen nach innen + Spinner | Verarbeitet |
| Planning | Lila (sanft) | Sanftes Pulsieren | Zeigt Plan |
| Speaking | Blau (intensiv) | Starkes Glow | Antwortet |
| Acting | Cyan (schnell) | Rotierende Wellen | Fuehrt aus |
| Success | Gruen | Burst-Effekt | Erledigt |
| Proactive | Gold | Shimmer + Badge | Hat etwas erkannt |

---

## 3 UI-Zustaende

**Zustand 1 — Home (zentral, 150px):** Coach-Foto gross, Proaktive Chips, Input-Bar
**Zustand 2 — Quickstart (Widgets):** 3x3 Grid um Bubble, konfigurierbar
**Zustand 3 — Im Feature (bottom-right, 46px):** Liest mit, greift ein

---

## NEU: Mood-Detection — Emotionale Intelligenz

### Wie es funktioniert

Die Bubble analysiert den Ton jeder Member-Nachricht und passt ihre Reaktion an:

```
FRUSTRATION erkannt:
  Member: "Ich schaff das nicht, das ist viel zu kompliziert"
  
  Bubble (empathisch, im Coach-Stil aus RAG):
  "Hey, ich versteh dich total. Kapitel 3 ist wirklich der haerteste Teil.
   80% meiner Kunden hatten hier einen Durchhaenger. Aber weisst du was?
   Danach wird's deutlich leichter. Soll ich dir eine Kurzversion machen?"
  
  -> Ton: warm, motivierend, nicht belehrend
  -> Bietet konkrete Hilfe an (Kurzversion = 1 Credit)
  -> Referenziert echte Coach-Daten aus RAG

BEGEISTERUNG erkannt:
  Member: "Wow, das hat echt funktioniert! 3kg in einer Woche!"
  
  Bubble: "Das ist mega! Genau so soll es laufen. Soll ich dir 
   zeigen was als naechstes kommt? Kapitel 4 baut genau darauf auf."
  
  -> Verstaerkt positive Emotion
  -> Nutzt Momentum fuer naechsten Schritt
  -> Optional: Produkt-Empfehlung wenn passend

UNSICHERHEIT erkannt:
  Member: "Ich weiss nicht ob das richtig ist was ich mache..."
  
  Bubble: "Lass mich mal schauen was du bisher gemacht hast...
   [analysiert Kurs-Fortschritt]
   Du bist auf einem guten Weg! 73% richtig im letzten Quiz.
   Bei Frage 4 lag ein kleiner Fehler — soll ich das erklaeren?"
  
  -> Gibt konkrete Daten statt leere Motivation
  -> Bietet gezielte Hilfe an

ABWANDERUNGS-SIGNAL erkannt:
  Member: "Ich glaube das ist nichts fuer mich"
  
  Bubble: "Das hoere ich oefter am Anfang. Darf ich fragen was 
   dich stoert? Vielleicht kann ich dir einen anderen Einstieg zeigen."
  
  -> Nicht aufdringlich, aber haltend
  -> Meldet dem Admin: Churn-Risiko bei User X
  -> Optional: Push am naechsten Tag mit Motivations-Nachricht
```

### Mood-Kategorien

| Mood | Erkennung | Bubble-Reaktion |
|------|-----------|----------------|
| Frustration | "schaff nicht", "zu schwer", "versteh nicht" | Empathie + konkrete Hilfe |
| Begeisterung | "wow", "funktioniert", "geschafft" | Verstaerken + naechster Schritt |
| Unsicherheit | "weiss nicht", "richtig?", "vielleicht" | Daten zeigen + ermutigen |
| Langeweile | Kurze Antworten, wenig Engagement | Tempo aendern + interaktiver |
| Abwanderung | "nichts fuer mich", "kuendigen", "aufhoeren" | Halten + Admin benachrichtigen |
| Neutral | Normale Fragen | Standard Coach-Stil |

### Mood wird NICHT gespeichert (DSGVO)
Mood wird pro Nachricht erkannt und beeinflusst nur die aktuelle Antwort. Keine dauerhafte Speicherung von emotionalen Zustaenden.

---

## NEU: Micro-Content-Engine — Automatischer Content aus RAG

### Daily Nuggets

Jeden Morgen generiert die Bubble einen kurzen Tipp aus dem Kurs-Content des Members:

```
Push 08:30:
  "Tipp des Tages von [Coach]:
   Wusstest du? Intervallfasten wirkt am besten wenn du 
   dein Essensfenster auf 8 Stunden begrenzt. 
   Mehr dazu in Lektion 3. [Oeffnen]"
```

- Generiert aus RAG (Kurs-Chunks die der Member noch nicht gesehen hat)
- Im Stil des Coaches
- Immer mit Link zur passenden Lektion
- 1 Credit pro generiertem Nugget

### Quiz des Tages

```
Push 12:00:
  "Quick-Quiz von [Coach]:
   Was ist der optimale Proteinbedarf pro kg Koerpergewicht?
   A) 0.8g  B) 1.2g  C) 1.6g  D) 2.0g
   [Antworten]"
```

- 1 Frage aus der letzten abgeschlossenen Lektion
- Richtige Antwort -> Streak + Gamification-Punkte
- Falsche Antwort -> Link zur Lektion als Auffrischung
- 1 Credit fuer KI-generierte Frage

### Wochen-Zusammenfassung (fuer Members)

```
Push Sonntag 18:00:
  "Deine Woche mit [Coach]:
   - 3 Lektionen abgeschlossen
   - Quiz-Score: 85% (besser als letzte Woche!)
   - 7-Tage-Streak! 
   - Naechste Woche: Kapitel 4 'Meal Prep'
   Weiter so!"
```

- Automatisch generiert aus Fortschritts-Daten
- Motivierend, im Coach-Stil
- 1 Credit

### Content-Kalender (fuer Admin)

Die Bubble plant automatisch welcher Micro-Content wann rausgeht:

```
Mo 08:30  Daily Nugget (aus Lektion die Member gerade macht)
Di 12:00  Quiz des Tages (letzte Lektion)
Mi 08:30  Daily Nugget
Do 12:00  Quiz des Tages
Fr 08:30  Motivations-Zitat (aus Coach-Content)
So 18:00  Wochen-Zusammenfassung
```

Admin kann den Kalender anpassen oder der Bubble komplett ueberlassen.

---

## NEU: Admin-Autopilot-Modus

### Was ist Autopilot?

Der Admin sagt: "Kuemmere dich diese Woche um alles."
Die Bubble uebernimmt autonom die Community-Verwaltung.

### Was die Bubble im Autopilot kann

```
CONTENT:
  - Postet 2-3x pro Woche im Feed (aus RAG, im Coach-Stil)
  - Erstellt Daily Nuggets + Quiz automatisch
  - Teilt Kurs-Highlights als Feed-Posts

COMMUNITY:
  - Beantwortet Member-Fragen im Chat (RAG-basiert)
  - Reagiert auf Feed-Posts (Likes, Kommentare im Coach-Stil)
  - Begruesst neue Members mit personalisierter Nachricht
  - Matched Buddys bei aehnlichen Fragen

RETENTION:
  - Sendet Push-Erinnerungen an inaktive Members
  - Erkennt Churn-Risiko und greift ein
  - Empfiehlt Produkte wenn passend

REPORTING:
  - Taeglicher Report an Admin (Push oder Email):
    "Heute: 8 Member-Chats beantwortet, 1 Post erstellt,
     2 Members per Push zurueckgeholt, 3 Produkt-Empfehlungen.
     12 Credits verbraucht."
```

### Autopilot-Grenzen (was die Bubble NICHT autonom macht)

```
NIE ohne Admin-Bestaetigung:
  - Preise aendern
  - Kurse loeschen oder veroeffentlichen
  - Emails an ALLE Members senden (Broadcast)
  - Produkte erstellen oder aendern
  - Members sperren oder loeschen
  - Geld-Transaktionen ausloesen
  
  -> Bei solchen Aktionen: Push an Admin mit Vorschlag
     "3 Members sind seit 30 Tagen inaktiv. Soll ich sie entfernen?
      [Ja] [Nein] [Spaeter]"
```

### Autopilot-Budget

```
Admin legt fest:
  Max Credits pro Tag im Autopilot: [25]
  Max Credits pro Woche:            [120]
  
  Wenn Budget erreicht:
  -> Bubble stoppt autonome Aktionen
  -> Push an Admin: "Autopilot-Budget erreicht. Aufstocken?"
```

### Autopilot-Einstellungen

```
Admin-Einstellungen -> Autopilot:

  Autopilot aktivieren     [OFF] <-> [ON]
  
  CONTENT
    Feed-Posts erstellen       [ON]  Max [3] pro Woche
    Daily Nuggets              [ON]
    Quiz des Tages             [ON]
  
  COMMUNITY
    Member-Fragen beantworten  [ON]
    Feed-Reaktionen            [ON]  Max [5] pro Tag
    Neue Members begrüssen     [ON]
    Buddy-Matching             [ON]
  
  RETENTION
    Inaktivitaets-Push         [ON]
    Churn-Intervention         [ON]
    Produkt-Empfehlungen       [ON]
  
  BUDGET
    Max Credits/Tag            [25]
    Max Credits/Woche          [120]
  
  REPORTING
    Taeglicher Report          [ON]  Per [Push]
    Woechentlicher Report      [ON]  Per [Email]
```

---

## NEU: 7-Tage Onboarding-Sequenz

### Automatische Begleitung neuer Members

```
TAG 1 (Sofort nach Registrierung):
  Bubble: "Willkommen bei [Community]! Ich bin [Coach-Name].
   Lass uns kurz kennenlernen — 3 Fragen, dauert 1 Minute."
  -> Ziel, Erfahrung, Erwartung abfragen
  -> Profil in user_intent_profiles speichern
  -> Personalisierte Startseite einrichten

TAG 2 (10:00 Push):
  "Hey [Name]! Bereit fuer deine erste Lektion?
   Basierend auf deinem Ziel empfehle ich: '[Lektion 1 Titel]'
   Nur 8 Minuten. [Starten]"

TAG 3 (10:00 Push):
  "Du bist jetzt 2 Tage dabei! Zeit die Community kennenzulernen.
   Stell dich kurz vor — ich hab dir einen Text vorbereitet:
   '[KI-generierter Vorstellungstext im Stil des Members]'
   [Posten] [Anpassen]"

TAG 4 (12:00 Push):
  "Quick-Quiz zu Lektion 1! Teste dein Wissen.
   [Quiz starten]"

TAG 5 (10:00 Push):
  "5 Tage Streak! Du bist auf Kurs.
   Heute: Lektion 2. Baut direkt auf gestern auf.
   [Weiter]"

TAG 6 (14:00 Push):
  "Hast du schon [Member X] kennengelernt?
   Ihr habt das gleiche Ziel. Tauscht euch aus!
   [Nachricht schreiben]"
  -> Buddy-Matching aus dem Buddy-System

TAG 7 (18:00 Push):
  "Erste Woche geschafft! Hier dein Report:
   - 4 Lektionen abgeschlossen
   - 1 Community-Post
   - 1 Buddy gefunden
   - Quiz-Score: 88%
   Weiter so! Die naechste Woche wird noch besser."
  -> Optional: Produkt-Empfehlung wenn passend
```

### Onboarding-Einstellungen

```
Admin -> KI-Onboarding:

  7-Tage-Sequenz aktivieren    [ON]
  Sequenz anpassen             [-> Editor]
  Buddy-Matching in Tag 6      [ON]
  Produkt-Empfehlung in Tag 7  [ON]
  Onboarding-Sprache           [Auto-detect]
```

### Credit-Kosten Onboarding

| Tag | Aktion | Credits |
|-----|--------|---------|
| 1 | Begruessung + 3 Fragen | 1 |
| 2 | Personalisierte Lektion-Empfehlung | 1 |
| 3 | Vorstellungstext generieren | 1 |
| 4 | Quiz generieren | 1 |
| 5 | Motivations-Push | 0 |
| 6 | Buddy-Match finden | 0 |
| 7 | Wochen-Report generieren | 1 |
| **Gesamt pro Member** | | **5** |

---

## NEU: Bubble-to-Bubble — Buddy-Matching

### Members helfen sich gegenseitig

```
Member A fragt: "Wie berechne ich meinen Kalorienbedarf?"

Bubble checkt:
  1. Hat ein anderer Member diese Frage schon beantwortet? -> JA
  2. Member B hat letzte Woche eine aehnliche Frage gestellt UND geloest

Bubble an Member A:
  "Gute Frage! [Member B] hatte genau das gleiche Thema 
   und hat eine super Loesung gefunden. Soll ich euch verbinden?
   [Ja, verbinden] [Nein, KI soll antworten (1 Credit)]"
  
  Bei "Ja": Bubble erstellt eine Gruppen-Nachricht
  Bei "Nein": Bubble antwortet selbst aus RAG
```

### Vorteile

- Staerkt die Community (Members interagieren)
- Spart Admin-Credits (keine KI-Antwort noetig)
- Nutzt das bestehende Buddy-System
- Members fuehlen sich wertgeschaetzt ("Ich konnte jemandem helfen")

### Buddy-Matching-Logik

```
Match-Kriterien:
  1. Gleiches Kurs-Kapitel (+-1)
  2. Aehnliche Fragen gestellt
  3. Aehnliches Ziel (aus Onboarding)
  4. Beide aktiv in letzten 7 Tagen
  5. Noch nicht gematched
  
  Score > 0.7 -> Vorschlag an beide Members
```

---

## NEU: Revenue-Dashboard fuer die Bubble

### Was der Admin sieht

```
/admin/bubble-analytics

DIESE WOCHE:
  ┌──────────────────────────────────────────────┐
  │  Bubble-ROI                                  │
  │                                              │
  │  Credits verbraucht:  47    (€4,23)          │
  │  ─────────────────────────────────────       │
  │  Verkaeufe durch Empfehlungen:  4   (€396)   │
  │  Affiliate-Klicks:             23   (~€69)    │
  │  Members reaktiviert:           8             │
  │  Member-Fragen beantwortet:    34             │
  │  Arbeitszeit gespart:         ~12h            │
  │  ─────────────────────────────────────       │
  │  ROI:  93x                                   │
  └──────────────────────────────────────────────┘

MEMBER-ENGAGEMENT:
  Bubble-Interaktionen:     142 diese Woche
  Durchschnittl. Mood:      78% positiv
  Onboarding-Completion:    89% (7-Tage)
  Streak-Rettungen:         12
  Buddy-Matches:            3

TOP PRODUKT-EMPFEHLUNGEN:
  1. "Fitness Masterclass"  — 3 Verkaeufe (€297)
  2. "1:1 Coaching"         — 1 Verkauf (€99)
  3. "Protein-App" (Affi)   — 14 Klicks (~€42)

AUTOPILOT-REPORT:
  Posts erstellt:     3
  Fragen beantwortet: 21
  Push gesendet:      47
  Credits verbraucht: 34
```

### Tracking

```sql
CREATE TABLE agent_revenue_events (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    webapp_id BIGINT NOT NULL,
    event_type ENUM('product_recommendation_shown','product_recommendation_clicked',
                    'product_sold_via_bubble','affiliate_click','member_reactivated',
                    'question_answered','content_generated','streak_saved') NOT NULL,
    user_id BIGINT,
    product_id BIGINT,
    revenue_eur DECIMAL(10,2) DEFAULT 0,
    credits_used INT DEFAULT 0,
    metadata JSON,
    created_at TIMESTAMP DEFAULT NOW(),
    INDEX idx_webapp_date (webapp_id, created_at)
);
```

---

## NEU: Multi-Language

### Automatische Spracherkennung

```
Member schreibt auf Englisch:
  "How does intermittent fasting work?"

Bubble:
  1. Sprache erkennt: Englisch
  2. RAG-Search auf Deutsch (Coach-Content ist Deutsch)
  3. KI uebersetzt Antwort ins Englische — im Stil des Coaches
  4. Antwortet auf Englisch:
     "Great question! Intermittent fasting is super simple —
      and let me tell you why 80% of my clients have seen results..."
```

### Unterstuetzte Sprachen

Alle Sprachen die Claude/Gemini unterstuetzen. Kernsprachen:
Deutsch, Englisch, Spanisch, Franzoesisch, Tuerkisch, Portugiesisch

### Voice-Ausgabe bei Multi-Language

ElevenLabs Voice Clone spricht IMMER in der Original-Sprache des Coaches.
Bei fremdsprachigen Members: Text-Antwort in Member-Sprache, Audio in Coach-Sprache mit Hinweis.

### Admin-Einstellung

```
Multi-Language         [OFF] <-> [ON]
Primaersprache         [Deutsch]
Auto-detect            [ON]
Antwortsprache         [Sprache des Members] / [Immer Primaersprache]
```

---

## NEU: Bubble-Reactions im Feed

### Die Bubble als Community-Persona

Die Bubble reagiert im Feed als Coach-Persona — nicht als offensichtlicher Bot.

```
NEUER MEMBER POSTET ZUM ERSTEN MAL:
  Bubble (als Coach): "Willkommen [Name]! Schoen dass du hier bist. 
   Erzaehl uns mehr ueber dein Ziel!"

MEMBER POSTET FORTSCHRITTSFOTO:
  Bubble: "Der Unterschied ist krass! Weiter so."

MEMBER STELLT FRAGE IM FEED:
  Bubble: "[Antwort aus RAG im Coach-Stil]
   Mehr dazu findest du in Lektion 3."

MEMBER FEIERT MEILENSTEIN:
  Bubble: "100-Tage-Streak! Das schaffen weniger als 5% meiner Kunden.
   Respekt."
```

### Regeln fuer Feed-Reactions

```
- Max [5] Reaktionen pro Tag (Admin konfigurierbar)
- Nie auf eigene Posts des Admins reagieren (waere seltsam)
- Nie 2x auf den gleichen Post reagieren
- Priorisierung: Neue Members > Meilensteine > Fragen > Normal
- Ton: authentisch, kurz, im Coach-Stil
- Nie Produkt-Empfehlungen in Feed-Kommentaren (nur via Chat/Push)
- 1 Credit pro KI-generierter Reaktion
```

### Admin-Einstellung

```
Feed-Reactions            [OFF] <-> [ON]
Max Reaktionen/Tag        [5]
Neue Members begrüssen    [ON]
Auf Fragen antworten      [ON]
Meilensteine kommentieren [ON]
Fortschritts-Posts loben  [ON]
```

---

## Alle vorherigen Features (unveraendert)

### RAG-Integration
Jeder Admin hat eigene Qdrant-Collection. Bubble durchsucht bei jeder Interaktion.

### Lernverhalten
Admin-Stil lernen, Community-Muster erkennen, Confidence-System (0.50 -> 0.95).

### Voice Clone
ElevenLabs, 3 Modi, Coach-Stimme.

### Co-Editor + EditorBridge
PageBuilder, Funnel, Kurs, Webinar, Email, Feed — live DOM-Manipulation.

### Push-Intelligence
Session-Gedaechtnis, aufgeschobene Tasks, Streak-Warnungen, Kontext-Pushs.

### Produkt-Empfehlungen
product_catalog (eigene + affiliate), Relevanz-Score > 0.7, max 1/Tag.

### Echtzeit-Ueberwachung
Fehler sofort, Tipps als Badge, Silent-Mode.

### Handoff: Manuell / KI / Hybrid

---

## Credit-System komplett

| Aktion | Credits | Wer zahlt |
|--------|---------|-----------|
| Navigation | 0 | Kostenlos |
| Proaktive Nachricht (Text) | 0 | Kostenlos |
| Chat bis 5/Tag | 0 | Kostenlos |
| Chat ab 6. Nachricht | 1 pro 5 | Admin-Pool |
| KI-Text generieren | 1-2 | Admin |
| Section einfuegen | 2 | Admin |
| Seite analysieren | 2 | Admin |
| Analyse + Fixes | 5-8 | Admin |
| KI-Bild (fal.ai) | 1 | Admin |
| Voice Clone erstellen | 5 | Admin |
| Sprachausgabe | 1-2 | Admin-Pool |
| Komplette Seite | 5-6 | Admin |
| 5 Kurs-Kapitel | 5 | Admin |
| 5 Emails | 3 | Admin |
| Funnel optimieren | 8 | Admin |
| Community-Analyse | 2 | Admin |
| Push-Nachricht (KI) | 1 | Admin-Pool |
| Produkt-Empfehlung generieren | 1 | Admin |
| Daily Nugget generieren | 1 | Admin-Pool |
| Quiz des Tages generieren | 1 | Admin-Pool |
| Wochen-Report generieren | 1 | Admin-Pool |
| Feed-Reaktion (KI-Kommentar) | 1 | Admin-Pool |
| Onboarding pro Member (7 Tage) | 5 | Admin-Pool |
| Buddy-Match vorschlagen | 0 | Kostenlos |
| Mood-angepasste Antwort | 0 | Kein Aufpreis |
| Autopilot pro Tag (Durchschnitt) | 15-25 | Admin |

---

## Admin-Einstellungen (komplett)

```
KI-Bubble Konfiguration:

ERSCHEINUNG
  Bubble-Avatar             [Bild hochladen]
  Coach-Name                [____________]
  Bubble-Primaerfarbe       [#6366f1]

WISSENSBASIS (RAG)
  RAG aktiviert                    [ON]
  Auto-Indexierung neuer Kurse     [ON]

STIMME
  Voice Clone                [Audio hochladen] [Erstellen: 5 Credits]
  Voice aktiviert            [OFF] <-> [ON]
  Sprachausgabe-Modus        [Nur auf Anfrage]

KI-FEATURES FUER MEMBERS
  KI-Navigation (Bubble)     [OFF] <-> [ON]
  KI-Chat                    [OFF] <-> [ON]
  KI-Proaktiv                [OFF] <-> [ON]
  KI-Co-Editor               [OFF] <-> [ON]
  KI-Sprachausgabe           [OFF] <-> [ON]
  Mood-Detection             [OFF] <-> [ON]

PUSH-NACHRICHTEN
  Kurs-Erinnerungen          [ON]
  Streak-Warnungen           [ON]
  Webinar-Erinnerungen       [ON]
  Inaktivitaets-Rueckholung  [ON]
  Produkt-Empfehlungen       [ON]
  Max Push/Tag/Member        [2]
  Ruhezeiten                 [22:00 - 08:00]

MICRO-CONTENT
  Daily Nuggets              [ON]   Uhrzeit [08:30]
  Quiz des Tages             [ON]   Uhrzeit [12:00]
  Wochen-Report              [ON]   Tag [Sonntag 18:00]

ONBOARDING
  7-Tage-Sequenz             [ON]
  Buddy-Match Tag 6          [ON]
  Produkt-Empfehlung Tag 7   [ON]

COMMUNITY
  Feed-Reactions             [ON]   Max/Tag [5]
  Neue Members begrüssen     [ON]
  Buddy-Matching             [ON]

PRODUKT-EMPFEHLUNGEN
  Eigene Produkte            [ON]
  Coaching                   [ON]
  Affiliate-Produkte         [ON]
  Max 1/Tag/Member           [ON]

AUTOPILOT
  Autopilot aktivieren       [OFF] <-> [ON]
  Feed-Posts/Woche           [3]
  Max Credits/Tag            [25]
  Max Credits/Woche          [120]
  Taeglicher Report          [ON]

LERNVERHALTEN
  Admin-Stil lernen          [ON]
  Community-Muster           [ON]
  Coaching-Vorschlaege       [ON]
  Produkt-Affinitaet         [ON]

SPRACHE
  Multi-Language             [OFF] <-> [ON]
  Primaersprache             [Deutsch]
  Auto-detect                [ON]
```

---

## Datenbank-Tabellen (neu)

```sql
-- Session-Gedaechtnis + aufgeschobene Tasks
CREATE TABLE agent_context (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    webapp_id BIGINT NOT NULL,
    user_id BIGINT NOT NULL,
    context_key VARCHAR(100),
    context_value JSON,
    expires_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT NOW(),
    updated_at TIMESTAMP DEFAULT NOW() ON UPDATE NOW(),
    INDEX idx_user_key (user_id, context_key)
);

-- Lernverhalten + Produkt-Affinitaet
CREATE TABLE agent_learnings (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    webapp_id BIGINT NOT NULL,
    learning_type ENUM('admin_style','admin_preference','community_pattern',
                       'member_behavior','product_affinity') NOT NULL,
    learning_key VARCHAR(100) NOT NULL,
    learning_value JSON NOT NULL,
    confidence DECIMAL(3,2) DEFAULT 0.50,
    sample_count INT DEFAULT 1,
    last_observed_at TIMESTAMP DEFAULT NOW(),
    created_at TIMESTAMP DEFAULT NOW(),
    INDEX idx_webapp_type (webapp_id, learning_type)
);

-- Push-Queue
CREATE TABLE agent_push_queue (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    webapp_id BIGINT NOT NULL,
    user_id BIGINT NOT NULL,
    push_type VARCHAR(50) NOT NULL,
    title VARCHAR(200),
    body TEXT,
    action_url VARCHAR(500),
    action_data JSON,
    scheduled_at TIMESTAMP NOT NULL,
    sent_at TIMESTAMP NULL,
    clicked_at TIMESTAMP NULL,
    status ENUM('scheduled','sent','clicked','expired','cancelled') DEFAULT 'scheduled',
    credit_cost INT DEFAULT 0,
    source_context JSON,
    created_at TIMESTAMP DEFAULT NOW(),
    INDEX idx_scheduled (status, scheduled_at),
    INDEX idx_user (user_id, webapp_id)
);

-- Proaktive Events
CREATE TABLE proactive_events (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    webapp_id BIGINT NOT NULL,
    user_id BIGINT NOT NULL,
    trigger_type VARCHAR(50),
    message TEXT,
    action_type VARCHAR(50),
    action_data JSON,
    credit_cost INT DEFAULT 0,
    status ENUM('pending','shown','acted','dismissed') DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT NOW()
);

-- Revenue-Tracking
CREATE TABLE agent_revenue_events (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    webapp_id BIGINT NOT NULL,
    event_type ENUM('product_recommendation_shown','product_recommendation_clicked',
                    'product_sold_via_bubble','affiliate_click','member_reactivated',
                    'question_answered','content_generated','streak_saved') NOT NULL,
    user_id BIGINT,
    product_id BIGINT,
    revenue_eur DECIMAL(10,2) DEFAULT 0,
    credits_used INT DEFAULT 0,
    metadata JSON,
    created_at TIMESTAMP DEFAULT NOW(),
    INDEX idx_webapp_date (webapp_id, created_at)
);

-- Onboarding-Sequenz Tracking
CREATE TABLE agent_onboarding (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    webapp_id BIGINT NOT NULL,
    user_id BIGINT NOT NULL,
    day_number INT NOT NULL,
    step_type VARCHAR(50),
    completed_at TIMESTAMP NULL,
    skipped BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT NOW(),
    UNIQUE KEY uq_onboarding (user_id, webapp_id, day_number)
);
```

---

## Umsetzungsplan

| Phase | Dauer | Abhaengigkeit |
|-------|-------|--------------|
| 1 — Bubble UI + Avatar + States | 3-4 Tage | Keine |
| 2 — RAG-Anbindung | 3-4 Tage | Phase 1 |
| 3 — EditorBridge + Co-Editor | 5-6 Tage | Phase 1 |
| 4 — Lernverhalten + Mood-Detection | 4-5 Tage | Phase 2 |
| 5 — Voice Clone | 3-4 Tage | Phase 1 |
| 6 — Push-Intelligence + Session-Memory | 5-6 Tage | Phase 2+4 |
| 7 — Intent-Router + Echtzeit-Monitor | 4-5 Tage | Phase 3 |
| 8 — Widget-System | 2-3 Tage | Phase 1 |
| 9 — Produkt-Empfehlungen | 3-4 Tage | Phase 4+6 |
| 10 — Micro-Content-Engine | 3-4 Tage | Phase 2+6 |
| 11 — 7-Tage Onboarding-Sequenz | 3-4 Tage | Phase 6+9 |
| 12 — Bubble-Reactions + Buddy-Match | 3-4 Tage | Phase 2+4 |
| 13 — Autopilot-Modus | 4-5 Tage | Phase 6+9+10+12 |
| 14 — Revenue-Dashboard | 2-3 Tage | Phase 9+13 |
| 15 — Multi-Language | 2-3 Tage | Phase 2 |

**Gesamt: 46-60 Tage**

Parallel moeglich: Phase 2+3+5 nach Phase 1. Phase 8+15 jederzeit.
Kritischer Pfad: 1 -> 2 -> 4 -> 6 -> 9 -> 13 -> 14.

---

## Wettbewerbs-Vergleich

| Feature | Skool | Kajabi | Circle | glulando |
|---------|-------|--------|--------|----------|
| KI-Navigation (kein Menue) | Nein | Nein | Nein | Ja |
| KI greift in Editor ein | Nein | Nein | Nein | Ja |
| Voice Clone des Coaches | Nein | Nein | Nein | Ja |
| RAG aus Coach-Wissen | Nein | Nein | Nein | Ja |
| Lernt Schreibstil | Nein | Nein | Nein | Ja |
| Mood-Detection | Nein | Nein | Nein | Ja |
| Auto Micro-Content (Nuggets, Quiz) | Nein | Nein | Nein | Ja |
| Autopilot-Modus | Nein | Nein | Nein | Ja |
| 7-Tage KI-Onboarding | Nein | Nein | Nein | Ja |
| Bubble-to-Bubble Buddy-Match | Nein | Nein | Nein | Ja |
| Feed-Reactions als Coach-Persona | Nein | Nein | Nein | Ja |
| Revenue-Dashboard fuer KI-ROI | Nein | Nein | Nein | Ja |
| Multi-Language auto-detect | Nein | Nein | Nein | Ja |
| Kontextbezogene Produkt-Empfehlungen | Nein | Nein | Nein | Ja |
| Intelligente Push im Coach-Stil | Nein | Nein | Nein | Ja |
| Credit-basiert (pay per use) | Nein | Nein | Nein | Ja |
