# GLULANDO — Autonome KI-Bubble: Finaler Plan v3.1

## Vision

Die KI-Bubble ist der **persoenliche Coach-Clone** des Admins. Sie kennt sein gesamtes Wissen (RAG), spricht in seiner Stimme (ElevenLabs Voice Clone), zeigt sein Foto als Avatar, lernt aus seinem Verhalten und dem seiner Community, handelt autonom als Navigator, Ueberwacher und Co-Editor, sendet intelligente Push-Nachrichten und empfiehlt passende Produkte. Jede Aktion laeuft ueber das Credit-System.

**Kein Chatbot. Ein lernender, sprechender, verkaufender Coach-Klon.**

---

## Die 7 Kernfaehigkeiten

### 1. NAVIGATOR — Einzige Navigation
Kein Menue. User sagt was er will. Bubble oeffnet das richtige Feature.

### 2. UEBERWACHER — Sieht alles, weiss alles
Liest den DOM, kennt den Kontext, erkennt Fehler und Chancen in Echtzeit.

### 3. CO-EDITOR — Greift direkt in Editoren ein
Sections einfuegen, Texte schreiben, Bilder generieren, Elemente umordnen.

### 4. WISSENS-COACH — RAG-gestuetzt
Greift auf die komplette Wissensbasis des Admins zu (Qdrant). Beantwortet Fragen im Stil und mit dem Wissen des Coaches.

### 5. SPRECHENDER AVATAR — Voice Clone
Spricht in der geklonten Stimme des Coaches (ElevenLabs). Zeigt sein Foto als Avatar in der Bubble.

### 6. PUSH-INTELLIGENCE — Erinnert, motiviert, begleitet
Sendet intelligente Push-Nachrichten basierend auf Session-Gedaechtnis, Verhalten und Kontext. Nicht aufdringlich, aber zur richtigen Zeit.

### 7. PRODUKT-BERATER — Empfiehlt passende Produkte
Kennt den gesamten product_catalog (eigene + Affiliate-Produkte) und empfiehlt sie kontextbezogen wenn es Sinn macht.

---

## Bubble-Avatar und Erscheinung

### Coach-Foto als Avatar

```
Admin-Einstellungen -> KI-Bubble Konfiguration:

  [Bubble-Avatar hochladen]
  -> JPG/PNG, mind. 200x200px
  -> Wird rund zugeschnitten im Bubble-Zentrum
  -> Fallback: Initialen des Coach-Namens

  [Coach-Name fuer die Bubble]
  -> "Hey, ich bin Lars! Was kann ich fuer dich tun?"

  [Bubble-Farbe]
  -> Primaerfarbe der Bubble-Ringe (aus Branding oder manuell)
```

### Was Members sehen

Members sehen NICHT eine generische KI. Sie sehen:
- Das Foto ihres Coaches in der Bubble
- Seinen Namen in den Nachrichten
- Seinen Schreibstil (aus RAG gelernt)
- Optional: seine Stimme (Voice Clone)

---

## 8 Bubble-Zustaende

| Zustand | Farbe | Animation | Bedeutung |
|---------|-------|-----------|-----------|
| Idle | Blau (sanft) | Langsame Wellen | Wartet, beobachtet still |
| Listening | Cyan | Schnelles Pulsieren | Hoert Sprache/Text |
| Thinking | Lila | Wellen nach innen + Spinner | Verarbeitet |
| Planning | Lila (sanft) | Sanftes Pulsieren | Zeigt WAS sie vorhat |
| Speaking | Blau (intensiv) | Starkes Glow | Antwortet (Text oder Stimme) |
| Acting | Cyan (schnell) | Rotierende Wellen | Fuehrt Aktion aus |
| Success | Gruen | Burst-Effekt | Aktion abgeschlossen |
| Proactive | Gold | Shimmer + Badge | Hat eigenstaendig etwas erkannt |

---

## 3 UI-Zustaende

**Zustand 1 — Home (Bubble zentral, 150px)**
Grosses Coach-Foto in der Mitte. Proaktive Nachricht + Kontext-Chips + Input-Bar.

**Zustand 2 — Quickstart (Widgets um Bubble)**
3x3 Grid mit Schnellzugriffen. Konfigurierbar per Drag und Drop.

**Zustand 3 — Im Feature (Bubble bottom-right, 46px)**
Coach-Foto klein unten-rechts. Liest mit. Greift ein wenn noetig.

---

## Intelligente Push-Nachrichten

### Das Prinzip

Die Bubble vergisst nichts. Was in der Session besprochen wurde, wird gespeichert. Wenn der User die Plattform verlaesst, uebernimmt Push. Nicht aufdringlich, aber zur richtigen Zeit, am richtigen Ort.

### Session-Gedaechtnis + Push

```
SESSION 1 (Montag 14:00):
  Admin: "Ich will einen Fitness-Kurs mit 5 Kapiteln machen"
  Bubble: "Super! Soll ich gleich starten?"
  Admin: "Morgen, heute keine Zeit"
  
  -> agent_context speichert:
     { key: "pending_task", value: {
         type: "course_creation",
         title: "Fitness-Kurs",
         chapters: 5,
         postponed_to: "tomorrow",
         original_session: "2026-03-23T14:00:00"
     }}
  
  -> Push geplant fuer Dienstag 10:00:
     "Hey [Name]! Gestern wolltest du den Fitness-Kurs starten.
      Ich hab schon 5 Kapitel-Ideen vorbereitet. Soll ich loslegen?"
     [Button: Kurs starten]

SESSION 2 (Dienstag — User oeffnet Push):
  Bubble (proaktiv, Gold-Shimmer):
  "Willkommen zurueck! Dein Fitness-Kurs wartet.
   Ich habe 5 Kapitel vorbereitet:
   1. Grundlagen der Ernaehrung
   2. Makronaehrstoffe verstehen
   3. Dein persoenlicher Plan
   4. Meal Prep
   5. Langfristig dranbleiben
   Soll ich den Editor oeffnen und die Kapitel einfuegen? (5 Credits)"

SESSION 3 (Mittwoch — Admin im Page Builder):
  Bubble erkennt: Salespage wird fuer den Fitness-Kurs erstellt
  "Die Salespage ist fuer deinen Fitness-Kurs, richtig?
   Ich nutze den gleichen Schreibstil wie in Kapitel 1."
```

### Push-Nachrichten-Typen

#### Fuer Members (Admin-Credits)

| Trigger | Timing | Push-Text (im Coach-Stil) | Aktion |
|---------|--------|--------------------------|--------|
| Kurs angefangen, nicht beendet | Nach 48h Inaktivitaet | "Hey! Lektion 4 wartet — nur 12 Min. Du schaffst das!" | Oeffnet Kurs |
| Webinar in 2h | 2h + 15min vorher | "In 2 Stunden geht's los! Dein Platz ist reserviert." | Oeffnet Webinar-Room |
| Streak droht zu brechen | 3h vor Mitternacht | "Noch 3h bis dein 7-Tage-Streak bricht! Eine Lektion reicht." | Oeffnet naechste Lektion |
| Neuer Post vom Coach | Sofort | "[Coach] hat einen neuen Post: 'Die 3 groessten Fehler beim...'" | Oeffnet Feed |
| Neues Kapitel freigeschaltet | Sofort | "Kapitel 5 ist jetzt fuer dich verfuegbar!" | Oeffnet Kurs |
| Gruppen-Coaching Session | 1h vorher | "Heute Live-Coaching um 19h! 14 Teilnehmer sind dabei." | Oeffnet Booking |
| Member war 7+ Tage inaktiv | Tag 7 um 10:00 | "Ich vermisse dich! Hier ist dein Wiedereinstiegsplan." | Oeffnet Dashboard |
| Quiz bestanden | Sofort | "Glueckwunsch! Kapitel 3 bestanden. Weiter zu Kapitel 4?" | Oeffnet naechstes Kapitel |
| Zertifikat verdient | Sofort | "Du hast es geschafft! Dein Zertifikat ist fertig." | Oeffnet PDF |

#### Fuer Admins (Admin-Credits)

| Trigger | Timing | Push-Text | Aktion |
|---------|--------|-----------|--------|
| Aufgeschobene Aufgabe | Naechster Tag 10:00 | "Gestern wolltest du [X] machen. Soll ich starten?" | Oeffnet Feature |
| Neue Leads ueber Nacht | Morgens 09:00 | "12 neue Opt-ins seit gestern! 3 davon Premium-Leads." | Oeffnet CRM |
| Conversion-Alert | Taeglich 18:00 | "Deine Salespage hat heute nur 1.2% Conversion. Optimieren?" | Oeffnet Page Builder |
| Credits fast leer | Bei < 20 Credits | "Noch 18 Credits. Reicht fuer ca. 2 Tage. Nachkaufen?" | Oeffnet Credit-Shop |
| Member-Churn-Warnung | Woechtl. Mo 09:00 | "4 Members waren letzte Woche inaktiv. Soll ich sie anschreiben?" | Oeffnet Member-Liste |
| Umsatz-Update | Woechtl. So 20:00 | "Diese Woche: 3 Verkaeufe, 847 EUR. +23% vs. letzte Woche." | Oeffnet Analytics |

### Push-Intelligenz-Regeln

```
TIMING:
  - Nie zwischen 22:00 und 08:00 (Zeitzone des Users)
  - Max 2 Push pro Tag pro User (Members)
  - Max 3 Push pro Tag pro Admin
  - Aufgeschobene Tasks: naechster Werktag 10:00
  - Streak-Warnungen: 3h vor Mitternacht
  - Webinar-Erinnerungen: 2h + 15min vorher

NICHT SENDEN WENN:
  - User ist gerade online (dann In-App Bubble statt Push)
  - User hat Push-Typ deaktiviert
  - Gleiche Nachricht wurde in letzten 24h schon gesendet
  - Admin hat < 5 Credits (Member-Pushs kosten Credits)

PERSONALISIERUNG:
  - Push-Text wird im Stil des Coaches geschrieben (RAG)
  - Coach-Name + Avatar im Push-Header
  - Direkte Anrede mit Vornamen des Members
  - Bezug auf letzten Fortschritt / letzte Aktion
```

### Push-Einstellungen fuer Admin

```
Admin-Einstellungen -> Push-Nachrichten:

MEMBER-PUSH
  Kurs-Erinnerungen          [ON]  — nach 48h Inaktivitaet
  Streak-Warnungen           [ON]  — 3h vor Mitternacht
  Webinar-Erinnerungen       [ON]  — 2h + 15min vorher
  Community-Updates           [ON]  — neue Posts vom Coach
  Inaktivitaets-Rueckholung  [ON]  — nach 7 Tagen
  Produkt-Empfehlungen       [ON]  — kontextbasiert (siehe unten)
  
  Max Push pro Tag/Member    [2]
  Ruhezeiten                 [22:00 - 08:00]

ADMIN-PUSH (fuer mich)
  Aufgeschobene Tasks        [ON]
  Lead-Benachrichtigungen    [ON]
  Conversion-Alerts          [ON]  — unter 3%
  Credit-Warnungen           [ON]  — unter 20 Credits
  Wochen-Report              [ON]  — Sonntag 20:00
```

### DB-Schema fuer Push-Queue

```sql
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
```

---

## Intelligente Produkt-Empfehlungen

### Das Prinzip

Die Bubble kennt den gesamten product_catalog des Admins — eigene Produkte, Coaching-Angebote, Credit-Pakete UND Affiliate-Produkte. Sie empfiehlt sie genau dann wenn es passt, nie aufdringlich, immer im Kontext.

### Wie die Bubble Produkte empfiehlt

Die Bubble nutzt die Felder aus product_catalog:
- `target_audience` — fuer wen ist das Produkt?
- `pain_points` — welches Problem loest es?
- `benefits` — was bringt es dem Kaeufer?
- `ai_pitch_hint` — wie soll die KI es pitchen?
- `category` — product / coaching / credit_pack / affiliate
- `upsell_product_id` — was kommt danach?
- `priority` — welches Produkt bevorzugt der Admin?

### Empfehlungs-Trigger (fuer Members)

| Kontext | Was die Bubble empfiehlt | Beispiel |
|---------|------------------------|---------|
| Member schliesst Kurs ab | Upsell: naechster Kurs oder Coaching | "Glueckwunsch! Fuer den naechsten Level empfehle ich 'Advanced Fitness'. [Mehr erfahren]" |
| Member stellt Frage die ueber Kursinhalt hinausgeht | Coaching-Buchung | "Das ist eine super Frage. Am besten klaerst du das direkt mit [Coach] im 1:1 Coaching. [Termin buchen]" |
| Member fragt nach spezifischem Thema | Passender Kurs/Produkt aus Katalog | "Dazu gibt es den Kurs 'Ernaehrungsplan-Masterclass'. Genau dein Thema! [Ansehen]" |
| Member ist seit 30+ Tagen aktiv, kein Premium | Premium-Upgrade | "Du bist seit einem Monat dabei und machst super Fortschritte. Mit Premium bekommst du Zugang zu allen Kursen. [Upgrade]" |
| Member erwaehnt Tool/Software | Affiliate-Produkt | "Fuer Meal-Prep nutzen viele meiner Kunden [Affiliate-App]. Hier ist ein Link mit Rabatt. [Ansehen]" |
| Member hat Kurs gekauft | Upsell-Produkt (upsell_product_id) | "Passend zu deinem Kurs: Das Workbook als Download. [Zum Workbook]" |
| Saisonaler Kontext (Neujahr, Sommer) | Passendes saisonales Angebot | "Neues Jahr, neues Ziel? Mein '12-Wochen-Challenge' startet am 7. Januar. [Anmelden]" |

### Empfehlungs-Trigger (fuer Admins)

| Kontext | Was die Bubble empfiehlt | Beispiel |
|---------|------------------------|---------|
| Admin hat Produkt ohne Upsell | Upsell-Kette einrichten | "Dein Kurs 'Fitness Basics' hat kein Upsell-Produkt. Soll ich die 'Advanced' Version als Upsell verknuepfen?" |
| Affiliate-Produkte passen zu Community | Affiliate bewerben | "Deine Members fragen oft nach Protein-Shakes. Du hast ein Affiliate-Produkt dafuer. Soll ich es in die Empfehlungen aufnehmen?" |
| Produkt hat keine Verkaeufe | Promotion vorschlagen | "'Coaching Premium' hat 0 Verkaeufe. Soll ich eine Push-Kampagne an deine aktivsten Members starten? (3 Credits)" |
| Neues Produkt erstellt | Funnel vorschlagen | "Neues Produkt! Soll ich einen Verkaufsfunnel dafuer aufbauen? (8 Credits)" |

### Empfehlungs-Intelligenz

```
REGELN:
  - Max 1 Produktempfehlung pro Tag pro Member
  - Nie direkt nach dem Login (erst nach 5+ Minuten Aktivitaet)
  - Nie waehrend aktiver Arbeit (Kurs schauen, Post schreiben)
  - Affiliate-Produkte NUR wenn thematisch 100% passend
  - Bereits gekaufte Produkte NIE erneut empfehlen
  - Empfehlung immer als hilfreicher Tipp, nie als Werbung

PRIORISIERUNG:
  1. Eigene Produkte des Admins (category = 'product')
  2. Coaching-Angebote (category = 'coaching')
  3. Affiliate-Produkte (category = 'affiliate')
  4. Credit-Pakete nur wenn Credits fast leer

KONTEXT-MATCHING:
  KI vergleicht:
  - Member-Verhalten (was schaut er, was fragt er)
  - product_catalog.target_audience
  - product_catalog.pain_points
  - Aktueller Kurs-Fortschritt
  - Bisherige Kaeufe (nicht doppelt empfehlen)
  
  Nur wenn Relevanz-Score > 0.7 wird empfohlen.
```

### Empfehlungs-Darstellung

```
IN-APP (Bubble bottom-right):
  Bubble zeigt Gold-Badge mit Produkticon
  Bei Klick: "Passend zu deinem Fortschritt: [Produktname]
              [Kurze Beschreibung aus ai_pitch_hint]
              [Button: Mehr erfahren -> purchase_url]"

PUSH-NACHRICHT:
  "Hey [Name]! Du hast gerade Kapitel 3 abgeschlossen.
   Fuer den naechsten Schritt empfehle ich dir: [Produktname].
   [Button: Ansehen]"

IM CHAT (wenn Member fragt):
  Member: "Hast du was zum Thema Ernaehrungsplaene?"
  Bubble: "Ja! [Coach] hat den Kurs 'Meal Prep Masterclass' 
           — genau dein Thema. 12 Lektionen, sofort verfuegbar.
           [Button: Zum Kurs -> purchase_url]
           
           Ausserdem nutzen viele aus der Community die App
           '[Affiliate-Produkt]' fuer ihre Plaene.
           [Button: App ansehen -> affiliate_promo_url]"
```

### Produkt-Empfehlungs-Engine

```
ProactiveEngine (Cron alle 15 Min):
  -> Fuer jeden Member mit Push-Abo:
    -> Letzte Aktivitaet pruefen
    -> Kurs-Fortschritt laden
    -> Bisherige Kaeufe laden
    -> product_catalog laden (active=1, im Gueltigkeitszeitraum)
    -> KI: Relevanz-Matching (Member-Profil vs. target_audience + pain_points)
    -> Score > 0.7 UND noch nicht empfohlen? -> Push planen
    -> Score > 0.85? -> In-App Bubble-Badge setzen
```

### Credit-Kosten fuer Empfehlungen

| Aktion | Credits |
|--------|---------|
| Produkt-Empfehlung generieren (KI-Text) | 1 |
| Produkt-Empfehlung per Push senden | 1 |
| Produkt-Empfehlung In-App (Badge) | 0 |
| Affiliate-Link-Klick tracken | 0 |

---

## RAG-Integration

### Wie die Bubble auf RAG zugreift

Jeder Admin hat seine eigene Qdrant-Collection:
- YouTube-Videos, PDFs, E-Books, eigene Texte
- Kursinhalt, Webinar-Aufzeichnungen
- Stil-Chunks (meta_type = 'style')

Die Bubble durchsucht bei JEDER Interaktion das RAG.
Antworten kommen im Stil des Coaches, basierend auf seinem echten Wissen.

### RAG fuer Admin

Greift zusaetzlich auf Community-Daten zu:
- Posts mit meisten Likes
- Meistbesuchte Lektionen
- Haeufigste Fragen im Chat
- Churn-Muster und Engagement-Peaks

---

## Lernverhalten

### Was die Bubble lernt

**Vom Admin:** Schreibstil, Headline-Laenge, Emoji-Nutzung, bevorzugte Zeiten, Korrekturen an KI-Texten

**Von der Community:** Drop-off-Punkte, Peak-Zeiten, haeufige Fragen, Produkt-Interesse, Engagement-Muster

### Confidence-System

- 0.50 — Neue Beobachtung (nur als Tipp)
- 0.70 — 5+ Beobachtungen (in Vorschlaege eingebaut)
- 0.85 — 10+ Beobachtungen (proaktiv angewendet)
- 0.95 — 20+ Beobachtungen (automatisch, ohne Nachfrage)

### Coaching-Vorschlaege fuer Members (dem Admin vorgeschlagen)

```
Bubble an Admin:
"8 Members stecken bei Kapitel 3 fest. Vorschlaege:
 1. Kapitel aufteilen (3 Credits)
 2. Erklaervideo hinzufuegen (0 Credits)
 3. Quiz vereinfachen (1 Credit)
 4. Persoenliche Nachricht in deinem Stil (2 Credits)"
```

### Lern-Datenbank

```sql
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
```

---

## Voice Clone

### Setup

```
Audio-Sample hochladen (min. 30 Sek, empfohlen 2-3 Min)
Voice Clone erstellen -> ElevenLabs API (5 Credits)
3 Modi: Immer vorlesen / Nur auf Anfrage / Nur proaktive Nachrichten
```

### Credit-Kosten

| Aktion | Credits |
|--------|---------|
| Voice Clone erstellen | 5 |
| Sprachausgabe kurz (< 30 Sek) | 1 |
| Sprachausgabe lang (> 30 Sek) | 2 |
| Voice Clone aktualisieren | 3 |
| Spracheingabe (Web Speech API) | 0 |

---

## Co-Editor

### EditorBridge pro Feature

```
EditorBridge (Interface)
  |- PageBuilderBridge
  |- FunnelCanvasBridge
  |- CourseEditorBridge
  |- WebinarWizardBridge
  |- EmailEditorBridge
  '- FeedBridge
```

### Echtzeit-Ueberwachung

Fehler (sofort melden): Salespage ohne CTA, Kurs live mit 0 Lektionen, Funnel ohne Dankeseite
Tipps (nur Badge, max alle 10 Min): Bessere Headlines, fehlende Testimonials
Stille: User arbeitet fliessend -> still. "Lass mich in Ruhe" -> 30 Min Silent.

---

## Handoff: Manuell vs. KI vs. Hybrid

```
"Ich will ein Webinar machen"

  KI-Komplett — Ich erstelle alles (5 Credits)
  Manuell — Wizard oeffnet, ich begleite still
  Hybrid — Du machst Basics, ich generiere Texte (2 Credits)
```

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
| Coaching umsetzen | 2-5 | Admin |
| Push-Nachricht (KI-generiert) | 1 | Admin-Pool |
| Produkt-Empfehlung generieren | 1 | Admin |
| Produkt-Empfehlung per Push | 1 | Admin |
| Produkt-Empfehlung In-App | 0 | Kostenlos |

---

## Admin-Einstellungen

```
KI-Bubble Konfiguration:

ERSCHEINUNG
  Bubble-Avatar         [Bild hochladen]
  Coach-Name            [____________]
  Bubble-Primaerfarbe   [#6366f1]

WISSENSBASIS (RAG)
  RAG aktiviert                  [ON]
  Auto-Indexierung neuer Kurse   [ON]
  Quellen verwalten              [-> /admin/knowledge]

STIMME
  Voice Clone            [Audio hochladen] [Erstellen: 5 Credits]
  Voice aktiviert        [OFF] <-> [ON]
  Sprachausgabe-Modus    [Nur auf Anfrage]

KI-FEATURES FUER MEMBERS
  KI-Begruessung          [OFF] <-> [ON]
  KI-Navigation (Bubble)  [OFF] <-> [ON]
  KI-Chat                 [OFF] <-> [ON]
  KI-Proaktiv             [OFF] <-> [ON]
  KI-Co-Editor            [OFF] <-> [ON]
  KI-Sprachausgabe        [OFF] <-> [ON]

PUSH-NACHRICHTEN
  Kurs-Erinnerungen            [ON]
  Streak-Warnungen             [ON]
  Webinar-Erinnerungen         [ON]
  Community-Updates             [ON]
  Inaktivitaets-Rueckholung    [ON]
  Produkt-Empfehlungen         [ON]
  Aufgeschobene-Task-Reminder  [ON] (nur Admin)
  Max Push pro Tag/Member      [2]
  Max Push pro Tag/Admin       [3]
  Ruhezeiten                   [22:00 - 08:00]

PRODUKT-EMPFEHLUNGEN
  Eigene Produkte empfehlen    [ON]
  Coaching empfehlen           [ON]
  Affiliate-Produkte empfehlen [ON]
  Max 1 Empfehlung/Tag/Member  [ON]
  Nie beim Login               [ON]
  Nur wenn Relevanz > 70%      [ON]

LERNVERHALTEN
  Admin-Stil lernen            [ON]
  Community-Muster erkennen    [ON]
  Coaching-Vorschlaege         [ON]
  Produkt-Affinitaet lernen    [ON]

Alle aktivierten Features verbrauchen Admin-Credits.
```

---

## Umsetzungsplan

| Phase | Dauer | Abhaengigkeit |
|-------|-------|--------------|
| 1 — Bubble UI + Avatar | 3-4 Tage | Keine |
| 2 — RAG-Anbindung | 3-4 Tage | Phase 1 |
| 3 — EditorBridge | 5-6 Tage | Phase 1 |
| 4 — Lernverhalten | 4-5 Tage | Phase 2 |
| 5 — Voice Clone | 3-4 Tage | Phase 1 |
| 6 — Proactive Engine + Push | 5-6 Tage | Phase 2+4 |
| 7 — Intent + Monitor | 4-5 Tage | Phase 3 |
| 8 — Widget-System | 2-3 Tage | Phase 1 |
| 9 — Produkt-Empfehlungen | 3-4 Tage | Phase 4+6 |

**Gesamt: 31-40 Tage**

Parallel moeglich: Phase 2+3+5 nach Phase 1.
Kritischer Pfad: Phase 1 -> Phase 2 -> Phase 4 -> Phase 6 -> Phase 9.

---

## Wettbewerbs-Vergleich

| Feature | Skool | Kajabi | Circle | glulando |
|---------|-------|--------|--------|----------|
| KI-Navigation (kein Menue) | Nein | Nein | Nein | Ja |
| KI greift in Editor ein | Nein | Nein | Nein | Ja |
| Voice Clone des Coaches | Nein | Nein | Nein | Ja |
| RAG aus Coach-Wissen | Nein | Nein | Nein | Ja |
| Lernt Schreibstil | Nein | Nein | Nein | Ja |
| Community-Muster erkennen | Nein | Nein | Nein | Ja |
| Intelligente Push im Coach-Stil | Nein | Nein | Nein | Ja |
| Kontextbezogene Produkt-Empfehlungen | Nein | Nein | Nein | Ja |
| Affiliate-Produkte KI-empfohlen | Nein | Nein | Nein | Ja |
| Spricht in Coach-Stimme | Nein | Nein | Nein | Ja |
| Credit-basiert (pay per use) | Nein | Nein | Nein | Ja |
