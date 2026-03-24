# WhatsApp-Style Umbau — Glulando Member Interface

**Stand:** 24. März 2026
**Status:** Plan — noch nicht gestartet

---

## Vision

Member öffnet Glulando wie WhatsApp:
- **Eine App** → alle Communities sichtbar
- **Chat-Liste** = Communities + DMs + Gruppen
- **Spaces** = wie WhatsApp-Kanäle (beitreten/entdecken)
- **Content-Tab** = Kurse, Webinare, Fortschritt
- **Coach-Tab** = KI-Agent mit @Coach im Chat

Admin bleibt bei klassischer Sidebar — das ist sein Profi-Werkzeug.

---

## Architektur-Entscheidung

### Problem: Tenant-Isolation

Aktuell: Member auf `lars-fitness.glulando.de` sieht NUR Lars-Community.
WhatsApp-Modell: Member sieht ALLE Communities auf einmal.

### Lösung: Zwei Modi

```
MODUS A — Subdomain (bestehend, bleibt)
  lars-fitness.glulando.de → Nur Lars-Community
  TenantMiddleware setzt $GLOBALS['webapp_id']
  Für: Admins, öffentliche Landing Pages, SEO

MODUS B — Hub-View (NEU)
  app.glulando.de ODER glulando.de/app
  Member sieht alle Communities übergreifend
  Für: Members die in mehreren Communities sind
```

Der Member kann wählen:
- Direkt auf Subdomain → klassische Single-Community-View
- Auf Hub → WhatsApp-Style Multi-Community-View

### Warum Hub statt nur Subdomain-Switcher?

Ein Subdomain-Switcher würde bei jedem Wechsel einen Page-Reload brauchen (anderer Origin). Der Hub lädt alle Daten über eine zentrale API und wechselt per State — instant, wie WhatsApp.

---

## Datenbank-Änderungen

### Neue Tabelle: `user_community_memberships`

```sql
CREATE TABLE user_community_memberships (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    user_id BIGINT NOT NULL,
    webapp_id BIGINT NOT NULL,
    role ENUM('member','vip','moderator') DEFAULT 'member',
    joined_at TIMESTAMP DEFAULT NOW(),
    last_seen_at TIMESTAMP NULL,
    muted BOOLEAN DEFAULT FALSE,
    pinned BOOLEAN DEFAULT FALSE,
    sort_order INT DEFAULT 0,
    UNIQUE KEY uq_user_webapp (user_id, webapp_id),
    KEY idx_user (user_id),
    KEY idx_webapp (webapp_id)
);
```

**Hinweis:** Daten aus bestehender `users.webapp_id` Zuordnung migrieren.

### Neue Tabelle: `chat_polls`

```sql
CREATE TABLE chat_polls (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    room_id BIGINT NOT NULL,
    creator_id BIGINT NOT NULL,
    question VARCHAR(500) NOT NULL,
    options JSON NOT NULL,
    allow_multiple BOOLEAN DEFAULT FALSE,
    closes_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT NOW(),
    KEY idx_room (room_id)
);

CREATE TABLE chat_poll_votes (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    poll_id BIGINT NOT NULL,
    user_id BIGINT NOT NULL,
    option_index INT NOT NULL,
    created_at TIMESTAMP DEFAULT NOW(),
    UNIQUE KEY uq_vote (poll_id, user_id, option_index),
    KEY idx_poll (poll_id)
);
```

### Neue Tabelle: `chat_rich_cards`

```sql
CREATE TABLE chat_rich_cards (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    room_id BIGINT NOT NULL,
    message_id BIGINT NULL,
    card_type ENUM('course','webinar','quiz','upsell','milestone') NOT NULL,
    reference_id BIGINT NULL,
    card_data JSON NOT NULL,
    created_at TIMESTAMP DEFAULT NOW(),
    KEY idx_room (room_id)
);
```

### Erweiterung: `chat_room_messages`

```sql
ALTER TABLE chat_room_messages
    ADD COLUMN message_type ENUM('text','image','voice','video','poll','rich_card','system')
        DEFAULT 'text',
    ADD COLUMN poll_id BIGINT NULL,
    ADD COLUMN card_id BIGINT NULL;
```

**Prüfen:** Ob `message_type` ENUM schon existiert und erweitert werden muss.

---

## API-Endpoints (NEU)

### Hub-API (Cross-Community)

```
GET  /api/v1/hub/communities        → Alle Communities des Members
GET  /api/v1/hub/feed               → Aggregierter Feed aller Communities
GET  /api/v1/hub/unread             → Unread-Counts pro Community
GET  /api/v1/hub/discover           → Öffentliche Communities zum Beitreten
POST /api/v1/hub/join/{webapp_id}   → Community beitreten
```

### Polls

```
POST   /api/v1/chat-rooms/{id}/polls       → Poll erstellen
POST   /api/v1/chat-rooms/polls/{id}/vote  → Abstimmen
GET    /api/v1/chat-rooms/polls/{id}       → Poll-Ergebnis
```

### Rich Cards

```
POST   /api/v1/chat-rooms/{id}/rich-card   → Card posten (Admin)
```

### @Coach im Chat

```
POST   /api/v1/chat-rooms/{id}/coach-mention → KI-Antwort im Chat
```

---

## Frontend-Architektur

### Bottom-Tab Navigation (Member)

```
┌──────────────────────────────────────┐
│ [Glulando Logo]          [🔍] [⋮]   │
├──────────────────────────────────────┤
│                                      │
│         (Tab-Content)                │
│                                      │
├──────────────────────────────────────┤
│  💬        🌐       📚       🤖     │
│ Chats    Spaces   Content   Coach    │
└──────────────────────────────────────┘
```

### Tab: Chats

```
┌──────────────────────────────────────┐
│ Communities                          │
│                                      │
│ 🏋️ Lars Fitness        14:32    3  │
│   Neues Workout-Video hochgeladen    │
│                                      │
│ 🧠 Mindset Academy     12:15    1  │
│   Live-Call morgen um 19 Uhr!        │
│                                      │
│ ──── Direktnachrichten ────          │
│                                      │
│ 👤 Max K.              Gestern      │
│   Hey, wie war dein Training?        │
│                                      │
│ 👤 Julia R.            Mo           │
│   Danke für den Tipp!                │
└──────────────────────────────────────┘
```

Klick auf Community → Chat-View (bestehend)
Klick auf DM → DM-View (bestehend)
Community-Items zeigen: Avatar, Name, letzte Nachricht, Zeit, Unread-Badge
Sortierung: Pinned → Unread → Letzte Aktivität

### Tab: Spaces

```
┌──────────────────────────────────────┐
│ Deine Spaces                         │
│                                      │
│ 🥗 Ernährungstipps    847 Mitgl.    │
│ 🤝 Accountability     234 Mitgl.    │
│                                      │
│ ──── Entdecken ────                  │
│                                      │
│ 🥑 Keto Rezepte      [Beitreten]   │
│ 💡 Startup Founders   [Beitreten]   │
│ 🕊️ Achtsamkeit Daily [Beitreten]   │
└──────────────────────────────────────┘
```

Bestehende Spaces-Funktionalität + Cross-Community-Discovery.

### Tab: Content

```
┌──────────────────────────────────────┐
│ Weitermachen                         │
│                                      │
│ ┌────────────────────────────────┐  │
│ │ 🏋️ Push-Pull-Legs Woche 3    │  │
│ │ Lars Fitness · 12/24          │  │
│ │ [████████░░░░░░] 50%     ▶   │  │
│ └────────────────────────────────┘  │
│                                      │
│ Nächste Webinare                     │
│                                      │
│ 🎤 Live Q&A Trainingsplanung        │
│   Lars Fitness · Morgen 19:00        │
│   [Erinnerung setzen]               │
│                                      │
│ Neue Lektionen                       │
│                                      │
│ 📹 Facebook Ads 2026                │
│   Marketing Mastery · Gerade veröff. │
└──────────────────────────────────────┘
```

Aggregiert aus allen Communities. Sortiert nach Relevanz/Aktualität.

### Tab: Coach

Bestehende KI-Agent-Bubble als Fullscreen-Chat.
Kontext: aktuelle Community oder Cross-Community.
Quick-Actions als Chips.

---

## Neue Features im Chat

### 1. Polls/Umfragen

Admin tippt `/poll` oder klickt Poll-Button:

```
┌──────────────────────────────────────┐
│ 📊 Lars Meyer (Coach)               │
│                                      │
│ Welches Thema nächste Woche?         │
│                                      │
│ ○ Beintraining              12 (48%)│
│ ● Schulter & Nacken         8 (32%) │
│ ○ Cardio-Strategien         5 (20%) │
│                                      │
│ 25 Stimmen · Endet in 2 Tagen       │
└──────────────────────────────────────┘
```

- Inline im Chat als eigener Message-Type
- Max 4 Optionen, optional Ablaufdatum
- Ergebnis live aktualisiert

### 2. Rich Cards für Kurse/Webinare

Admin postet Kurs-Lektion direkt in den Chat:

```
┌──────────────────────────────────────┐
│ 📚 Neue Lektion verfügbar           │
│ ┌────────────────────────────────┐  │
│ │ [Thumbnail]                    │  │
│ │ Push-Pull-Legs: Woche 3       │  │
│ │ 12 Min · Video-Lektion        │  │
│ │ [████░░░░] 50%                │  │
│ │         [▶ Jetzt starten]      │  │
│ └────────────────────────────────┘  │
└──────────────────────────────────────┘
```

- Klick öffnet Kurs-Player direkt
- Progress wird inline angezeigt
- Funktioniert auch für: Webinare, Quizze, Upsells

### 3. @Coach im Chat

Member schreibt `@Coach wie mache ich Kniebeugen richtig?`

```
┌──────────────────────────────────────┐
│ Du:                                  │
│ @Coach wie mache ich Kniebeugen     │
│ richtig?                             │
│                                      │
│ 🤖 KI-Coach:                        │
│ Für korrekte Kniebeugen achte auf    │
│ drei Dinge: 1) Füße schulterbreit,  │
│ 2) Knie über den Zehen, 3) Rücken   │
│ gerade. Lars hat das in Lektion 7    │
│ ausführlich erklärt.                 │
│ [▶ Lektion 7 öffnen]                │
└──────────────────────────────────────┘
```

- KI-Antwort kommt inline im Chat-Thread
- Nutzt RAG für Kurs-Kontext
- Kann Rich Cards einbetten (Link zu Lektion)
- Verbraucht Credits des Admins

### 4. "Was hab ich verpasst?" Zusammenfassung

Member war 3+ Tage inaktiv, sieht Banner:

```
┌──────────────────────────────────────┐
│ 🔄 3 Tage verpasst                  │
│ [Zusammenfassung anzeigen]           │
└──────────────────────────────────────┘
```

Klick → KI fasst zusammen:
- X neue Posts in Y Spaces
- Kurs-Update: Neue Lektion Z
- Webinar morgen um 19 Uhr
- Admin hat Poll gestartet

### 5. Meilenstein-Nachrichten (automatisch)

```
┌──────────────────────────────────────┐
│ 🎉 Max hat Modul 3 abgeschlossen!  │
│ 🔥 7-Tage-Streak!                   │
│                   [Gratulieren 👏]   │
└──────────────────────────────────────┘
```

- Automatisch in Community-Chat gepostet
- Andere können reagieren → Gamification + Social Proof

---

## Dateien-Plan

### Neue JS-Dateien

```
member-hub.js              — Hub-View: Multi-Community Switcher
member-bottom-tabs.js      — WhatsApp-Style Bottom Navigation
member-chat-polls.js       — Poll-Erstellung + Voting im Chat
member-chat-rich-cards.js  — Rich Cards Rendering im Chat
member-chat-coach.js       — @Coach Mention + KI-Inline-Antwort
member-chat-catchup.js     — "Was hab ich verpasst?" Banner + KI
member-chat-milestones.js  — Auto-Meilenstein-Posts
```

### Neue PHP-Dateien

```
src/controllers/HubController.php     — Hub API
src/controllers/ChatPollController.php — Poll CRUD + Voting
src/controllers/ChatCardController.php — Rich Card API
```

### Bestehende Dateien die angepasst werden

```
member-sidebar-minimal.js   — Sidebar ausblenden wenn Hub aktiv
member-chat-rooms.js        — msgHtml erweitern (Polls, Cards)
member-chat-rooms-media.js  — msgHtml Override erweitern
member-spaces.js             — Cross-Community Discovery
app.js                       — Hub-Route registrieren
```

---

## Phasen-Plan

### Phase 1 — Bottom Tabs + Navigation (2 Tage)

**Ziel:** Member-Interface von Sidebar auf Bottom-Tabs umbauen.

1. `member-bottom-tabs.js` — Tab-Bar mit 4 Tabs
2. Sidebar für Members ausblenden, Bottom-Tabs einblenden
3. Tab-Routing: Chats → `/messages`, Spaces → `/spaces`, Content → `/content-hub`, Coach → `/chat`
4. Mobile-optimiert: Safe-Area, Touch-Feedback

**Ergebnis:** Member navigiert per Bottom-Tabs statt Sidebar.

### Phase 2 — Hub-View + Multi-Community (3 Tage)

**Ziel:** Member sieht alle Communities in einer Liste.

1. DB: `user_community_memberships` Tabelle
2. Migration: bestehende User-WebApp-Zuordnungen migrieren
3. `HubController.php` — Cross-Community API
4. `member-hub.js` — Community-Liste mit Unread-Counts
5. Hub-Route: `app.glulando.de` oder `/hub`

**Ergebnis:** Multi-Community-Übersicht funktioniert.

### Phase 3 — Polls im Chat (1 Tag)

**Ziel:** Admins können Umfragen im Chat posten, Members voten.

1. DB: `chat_polls` + `chat_poll_votes` Tabellen
2. `ChatPollController.php` — CRUD + Vote
3. `member-chat-polls.js` — Poll-UI im Chat
4. `msgHtml()` erweitern für `message_type = 'poll'`

**Ergebnis:** Interaktive Umfragen im Chat.

### Phase 4 — Rich Cards im Chat (2 Tage)

**Ziel:** Kurse, Webinare, Quizze als schicke Cards im Chat.

1. DB: `chat_rich_cards` Tabelle
2. `ChatCardController.php` — Card-API
3. `member-chat-rich-cards.js` — Card-Rendering
4. Admin kann Kurs/Webinar direkt in Chat teilen
5. Member klickt Card → Feature öffnet sich

**Ergebnis:** Content im Chat-Flow statt separatem Tab.

### Phase 5 — @Coach im Chat (2 Tage)

**Ziel:** Member taggt @Coach, KI antwortet inline.

1. `member-chat-coach.js` — Mention-Detection + API-Call
2. Backend: AiController erweitern für Chat-Kontext
3. RAG-Integration: Kurs-Inhalte als Kontext
4. KI-Antwort als Bot-Message im Chat

**Ergebnis:** KI-Coach direkt im Community-Chat nutzbar.

### Phase 6 — Catch-Up + Milestones (1 Tag)

**Ziel:** Zusammenfassung nach Inaktivität + automatische Erfolgs-Posts.

1. `member-chat-catchup.js` — Inaktivitäts-Banner + KI-Summary
2. `member-chat-milestones.js` — Auto-Posts bei Kurs-Abschluss/Streak
3. Backend: Cron-Job für Milestone-Detection

**Ergebnis:** Wiedereinstieg leicht gemacht + Social Proof.

### Phase 7 — Discover + Space-Entdeckung (1 Tag)

**Ziel:** Öffentliche Spaces/Communities entdecken und beitreten.

1. Hub-API erweitern: `/hub/discover`
2. Spaces-Tab erweitern: Cross-Community Spaces
3. "Beitreten"-Flow optimieren
4. Kategorien + Suchfunktion

**Ergebnis:** WhatsApp-Kanal-Feeling für Spaces.

---

## Zusammenfassung

| Phase | Feature | Aufwand | Priorität |
|-------|---------|---------|-----------|
| 1 | Bottom Tabs | 2 Tage | Höchste |
| 2 | Multi-Community Hub | 3 Tage | Höchste |
| 3 | Polls im Chat | 1 Tag | Hoch |
| 4 | Rich Cards | 2 Tage | Hoch |
| 5 | @Coach im Chat | 2 Tage | Mittel |
| 6 | Catch-Up + Milestones | 1 Tag | Mittel |
| 7 | Discover Spaces | 1 Tag | Mittel |
| **Gesamt** | | **~12 Tage** | |

---

## Wichtige Regeln

- Admin-Interface (Sidebar) bleibt komplett unangetastet
- Bestehende Chat-Rooms, Spaces, Voice bleiben — werden erweitert
- Neue JS-Dateien max 300 Zeilen, registriert in scripts.json
- Mobile-First: alles wird zuerst für 375px gebaut
- Bottom-Tabs nur für Members, nicht für Admin/SuperAdmin
- Hub-View ist optional — Subdomain-Zugang bleibt parallel
- Credits: @Coach verbraucht Admin-Credits, Polls sind kostenlos
