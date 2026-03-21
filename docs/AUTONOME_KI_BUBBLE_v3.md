# GLULANDO — Autonome KI-Bubble: Finaler Plan v3

## Vision

Die KI-Bubble ist der **persoenliche Coach-Clone** des Admins. Sie kennt sein gesamtes Wissen (RAG), spricht in seiner Stimme (ElevenLabs Voice Clone), zeigt sein Foto als Avatar, lernt aus seinem Verhalten und dem seiner Community, und handelt autonom als Navigator, Ueberwacher und Co-Editor. Jede Aktion laeuft ueber das Credit-System.

**Kein Chatbot. Ein lernender, sprechender Coach-Klon.**

---

## Die 5 Kernfaehigkeiten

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

---

## Bubble-Avatar und Erscheinung

### Coach-Foto als Avatar

```
Admin-Einstellungen -> KI-Bubble Konfiguration:

  [Bubble-Avatar hochladen]
  -> JPG/PNG, mind. 200x200px
  -> Wird rund zugeschnitten im Bubble-Zentrum
  -> Fallback: Initialen des Coach-Namens (z.B. "LC" fuer Lars Coach)

  [Coach-Name fuer die Bubble]
  -> Wird in Begruessung und Nachrichten verwendet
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

## RAG-Integration: Die Bubble kennt das gesamte Wissen

### Wie die Bubble auf RAG zugreift

Jeder Admin hat seine eigene Qdrant-Collection mit seinem Wissen:
- YouTube-Videos (transkribiert + chunked)
- PDFs, E-Books, Dokumente
- Eigene Texte, FAQs, Methoden
- Kursinhalt, Webinar-Aufzeichnungen

Die Bubble durchsucht dieses Wissen bei JEDER Interaktion:

```
Member fragt: "Wie funktioniert Intervallfasten?"

Bubble-Flow:
  1. RagService::search("Intervallfasten", webapp_id)
     -> Qdrant Hybrid Search (Vektor + BM25)
     -> Top 5 relevante Chunks zurueck
     -> Cohere Reranker -> Top 3
  
  2. Stil-Chunks laden (wie wuerde der Coach das formulieren?)
     -> meta_type = 'style' aus Qdrant
     -> Typische Saetze, Tonalitaet, Energie-Level
  
  3. Claude API mit Context:
     System: "Du bist [Coach-Name]. Antworte im Stil des Coaches.
              Nutze nur das folgende Wissen: [RAG-Chunks]
              Stil-Vorgabe: [Stil-Chunks]"
     User: "Wie funktioniert Intervallfasten?"
  
  4. Antwort in Coach-Stil:
     "Intervallfasten ist mega simpel — und ich sag dir warum 
      es bei 80% meiner Kunden funktioniert hat..."
  
  5. Optional: ElevenLabs TTS -> Sprachausgabe in Coach-Stimme
```

### RAG fuer Admin (andere Nutzung)

Wenn der Admin die Bubble nutzt, greift RAG AUCH auf Community-Daten zu:

```
Admin fragt: "Welches Thema interessiert meine Members am meisten?"

Bubble-Flow:
  1. Community-Analyse:
     -> Posts mit meisten Likes/Kommentaren
     -> Meistbesuchte Kurs-Lektionen
     -> Haeufigste Fragen im KI-Chat
  
  2. RAG-Kontext:
     -> Admins eigene Kurs-Themen
     -> Geplante aber nicht erstellte Inhalte
  
  3. Antwort:
     "Deine Members interessieren sich am meisten fuer 
      'Ernaehrungsplaene' (42 Interaktionen diese Woche).
      Du hast dazu nur 1 Lektion. Soll ich 3 weitere erstellen?"
```

---

## Lernverhalten: Die Bubble lernt dazu

### Was die Bubble ueber den Admin lernt

| Beobachtung | Was gespeichert wird | Wie es genutzt wird |
|-------------|---------------------|---------------------|
| Admin schreibt Headlines immer kurz | writing_style.headline_length = short | KI generiert auch kurze Headlines |
| Admin nutzt immer Emojis in Posts | writing_style.emojis = true | KI-generierte Texte haben Emojis |
| Admin plant Webinare immer Do 19h | preferences.webinar_day = thursday_19 | Vorschlag: "Wieder Donnerstag 19h?" |
| Admin loescht immer Testimonials | preferences.skip_testimonials = true | Keine Testimonials mehr vorschlagen |
| Admin korrigiert KI-Texte immer kuerzer | writing_style.length_correction = shorter | KI generiert kuerzere Texte |

### Was die Bubble ueber die Community lernt

| Beobachtung | Gespeichert | Genutzt fuer |
|-------------|-------------|-------------|
| Members brechen Kurs nach Kapitel 3 ab | course_42.drop_off_chapter = 3 | Admin: "Kapitel 3 hat 60% Drop-off. Zu lang?" |
| Members fragen immer nach Ernaehrungsplan | faq_topics.top = ernaehrungsplan | Admin: "Soll ich einen Ernaehrungsplan-Kurs erstellen?" |
| Members sind Di + Do am aktivsten | engagement.peak_days = [tue, thu] | Admin: "Poste am Dienstag — da sind 73% deiner Members aktiv" |
| 5 Members waren 7+ Tage inaktiv | churn_risk.users = [12,15,18,22,31] | Admin: "5 Members drohen abzuspringen. Anschreiben?" |
| Webinar-Teilnahme sinkt | webinar.attendance_trend = declining | Admin: "Teilnahme sinkt. Anderer Zeitpunkt?" |

### Coaching-Vorschlaege fuer Members (dem Admin vorgeschlagen)

```
Bubble an Admin (proaktiv, Gold-Shimmer):

"Ich habe ein Muster erkannt: 8 deiner Members stecken bei 
 Kapitel 3 'Makronaehrstoffe' fest. Durchschnittliche 
 Verweildauer ist 4x laenger als bei anderen Kapiteln.

 Meine Vorschlaege:
 
 1. Kapitel aufteilen — Ich mache das (3 Credits)
 2. Erklaervideo hinzufuegen — Du nimmst auf, ich binde ein (0 Credits)
 3. Quiz vereinfachen — Ich passe Fragen an (1 Credit)
 4. Persoenliche Nachricht an die 8 Members — In deinem Stil (2 Credits)
 
 Was moechtest du?"
```

### Lern-Datenbank

```sql
CREATE TABLE agent_learnings (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    webapp_id BIGINT NOT NULL,
    learning_type ENUM('admin_style','admin_preference','community_pattern','member_behavior') NOT NULL,
    learning_key VARCHAR(100) NOT NULL,
    learning_value JSON NOT NULL,
    confidence DECIMAL(3,2) DEFAULT 0.50,
    sample_count INT DEFAULT 1,
    last_observed_at TIMESTAMP DEFAULT NOW(),
    created_at TIMESTAMP DEFAULT NOW(),
    INDEX idx_webapp_type (webapp_id, learning_type)
);
```

### Confidence-System

- Neue Beobachtung: confidence 0.50 (unsicher, nur als Tipp)
- 5+ Beobachtungen: confidence 0.70 (in Vorschlaege eingebaut)
- 10+ Beobachtungen: confidence 0.85 (proaktiv angewendet)
- 20+ Beobachtungen: confidence 0.95 (automatisch, ohne Nachfrage)

---

## Voice Clone: Die Bubble spricht

### Setup durch den Admin

```
Admin-Einstellungen -> KI-Stimme:

  [Audio-Sample hochladen] Min. 30 Sek, empfohlen 2-3 Min
  [Voice Clone erstellen] -> ElevenLabs API (5 Credits)
  [Test-Anhoeren]
  [Aktivieren/Deaktivieren]
  
  Sprachausgabe-Modus:
  -> Immer vorlesen
  -> Nur auf Anfrage
  -> Nur proaktive Nachrichten
```

### Credit-Kosten Voice

| Aktion | Credits |
|--------|---------|
| Voice Clone erstellen (einmalig) | 5 |
| Sprachausgabe kurz (< 30 Sek) | 1 |
| Sprachausgabe lang (> 30 Sek) | 2 |
| Voice Clone aktualisieren | 3 |
| Spracheingabe (Web Speech API) | 0 |

---

## Co-Editor: Bubble greift direkt in Editoren ein

### EditorBridge pro Feature

```
EditorBridge (Interface)
  |- PageBuilderBridge    — Sections, Columns, Elements
  |- FunnelCanvasBridge   — Nodes, Connections, Steps
  |- CourseEditorBridge   — Kapitel, Lektionen, Quizze
  |- WebinarWizardBridge  — Titel, Datum, Settings
  |- EmailEditorBridge    — Betreff, Body, Sequenzen
  '- FeedBridge           — Posts, Kommentare
```

### Beispiel: RAG + Voice + Co-Editor kombiniert

```
Admin ist im Page Builder, spricht:
"Schreib einen Werbetext der zu meinem Kurs passt"

  1. Web Speech API -> Text
  2. RAG-Search: Kurs-Inhalte + Coach-Stil laden
  3. KI generiert Text IM STIL DES COACHES
  4. Planning: "Benefit-Section mit 3 Vorteilen. 2 Credits. Ok?"
  5. Admin: "Ja"
  6. Acting: PageBuilderBridge.insertSection() -> LIVE im Editor
  7. Success + Voice: "Fertig! Schau ob der Ton passt."
```

### Echtzeit-Ueberwachung

Fehler (sofort melden):
- Salespage ohne CTA-Button
- Kurs live mit 0 Lektionen
- Funnel ohne Dankeseite
- Email ohne Betreff

Tipps (nur Badge, max alle 10 Min):
- Bessere Headlines
- Fehlende Testimonials
- Optimaler Webinar-Zeitpunkt

Stille-Regeln:
- User arbeitet fliessend -> still bleiben
- Max 1 Meldung pro 10 Min
- "Lass mich in Ruhe" -> 30 Min Silent-Mode

---

## Handoff: Manuell vs. KI vs. Hybrid

```
Admin: "Ich will ein Webinar machen"

Bubble: "Wie willst du vorgehen?

  KI-Komplett — Ich erstelle alles (5 Credits)
  Manuell — Wizard oeffnet, ich begleite still
  Hybrid — Du machst Basics, ich generiere Texte (2 Credits)"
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

LERNVERHALTEN
  Admin-Stil lernen            [ON]
  Community-Muster erkennen    [ON]
  Coaching-Vorschlaege         [ON]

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
| 6 — Proactive Engine | 4-5 Tage | Phase 2+4 |
| 7 — Intent + Monitor | 4-5 Tage | Phase 3 |
| 8 — Widget-System | 2-3 Tage | Phase 1 |

**Gesamt: 28-36 Tage**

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
| Proaktive Coaching-Vorschlaege | Nein | Nein | Nein | Ja |
| Spricht in Coach-Stimme | Nein | Nein | Nein | Ja |
| Credit-basiert (pay per use) | Nein | Nein | Nein | Ja |
