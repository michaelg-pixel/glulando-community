# 💬 MEMBER CHAT ROOMS — DMs + Gruppen

## Übersicht

Members können private 1:1-Chats (DMs) und Gruppen-Chaträume erstellen.
DMs sind kostenlos, Gruppenräume kosten Credits.
KI-Integration kommt als spätere Erweiterung.

---

## Datenmodell

```
chat_rooms (type: dm | group)
  ├── chat_room_members (owner, admin, member)
  └── chat_room_messages (text, image, voice, file, system)
```

**DM:** max_members=2, name=NULL, automatisch erstellt bei erstem Kontakt
**Gruppe:** max_members=3–50, name pflicht, created_by=owner

---

## API Endpoints

```
GET    /api/v1/chat-rooms                    → Liste aller Räume des Users
POST   /api/v1/chat-rooms                    → Raum erstellen (DM oder Gruppe)
GET    /api/v1/chat-rooms/{id}               → Raum-Details + letzte Nachrichten
DELETE /api/v1/chat-rooms/{id}               → Raum verlassen / löschen (nur Owner)
PATCH  /api/v1/chat-rooms/{id}               → Name/Beschreibung ändern (Owner/Admin)

POST   /api/v1/chat-rooms/{id}/messages      → Nachricht senden
GET    /api/v1/chat-rooms/{id}/messages      → Nachrichten laden (Pagination)
PATCH  /api/v1/chat-rooms/messages/{id}      → Nachricht bearbeiten
DELETE /api/v1/chat-rooms/messages/{id}      → Nachricht löschen

POST   /api/v1/chat-rooms/{id}/members       → Member einladen (nur Gruppe)
DELETE /api/v1/chat-rooms/{id}/members/{uid}  → Member entfernen
PATCH  /api/v1/chat-rooms/{id}/mute          → Stummschalten toggle
POST   /api/v1/chat-rooms/{id}/read          → Als gelesen markieren

POST   /api/v1/chat-rooms/dm/{userId}        → DM starten/finden mit User
GET    /api/v1/chat-rooms/unread-count       → Ungelesene Nachrichten gesamt
```

---

## Credit-Kosten

| Aktion | Credits |
|--------|---------|
| DM erstellen | 0 (kostenlos) |
| Gruppenraum erstellen | 5 Credits |
| Nachrichten senden | 0 (kostenlos) |
| Bilder/Voice senden | 0 (kostenlos) |

Credit-Abzug bei `POST /chat-rooms` mit `type: group`.
action_type = `chat_room_create` in credit_transactions.

---

## Frontend-Seiten

### 1. Nachrichten-Übersicht (`/messages`)

```
┌─────────────────────────────────────────┐
│ 💬 Nachrichten          [+ Neue Gruppe] │
├─────────────────────────────────────────┤
│ 🔍 Suche...                             │
├─────────────────────────────────────────┤
│ ┌─────────────────────────────────────┐ │
│ │ 👤 Max Mustermann            14:32  │ │
│ │    Hey, wie läuft dein Launch?  ●2  │ │
│ ├─────────────────────────────────────┤ │
│ │ 👥 Mastermind Gruppe          13:15 │ │
│ │    Lisa: Neues Update! 🎉      ●5  │ │
│ ├─────────────────────────────────────┤ │
│ │ 👤 Anna Schmidt              gestern│ │
│ │    Danke für den Tipp!              │ │
│ └─────────────────────────────────────┘ │
└─────────────────────────────────────────┘
```

### 2. Chat-Ansicht (`/messages/{roomId}`)

```
┌─────────────────────────────────────────┐
│ ← 👤 Max Mustermann              ⋮     │
├─────────────────────────────────────────┤
│                                         │
│   Max: Hey, wie läuft dein Launch?      │
│                              14:32      │
│                                         │
│          Gut! Bin bei 50 Leads 🎉       │
│          14:35                     Du   │
│                                         │
│   Max: Nice! Zeig mal deine LP          │
│                              14:36      │
│                                         │
├─────────────────────────────────────────┤
│ [📎] [Nachricht eingeben...]    [➤]    │
└─────────────────────────────────────────┘
```

### 3. Gruppe erstellen (Modal)

```
┌─────────────────────────────────────────┐
│ 👥 Neue Gruppe erstellen    (5 Credits) │
├─────────────────────────────────────────┤
│ Name: [Mastermind Q2 2026          ]    │
│ Emoji: [💬 ▼]                           │
│                                         │
│ Mitglieder einladen:                    │
│ [🔍 Name suchen...                ]    │
│  ✓ Max Mustermann                       │
│  ✓ Anna Schmidt                         │
│  ✓ Lisa Weber                           │
│                                         │
│ [Abbrechen]          [Gruppe erstellen] │
└─────────────────────────────────────────┘
```

---

## DM-Einstieg aus Community Feed

Im Feed bei jedem Member-Avatar/Name ein Chat-Icon:

```
┌──────────────────────────────────────┐
│ 👤 Max Mustermann  [💬]      · 2 Std│
│ Heute meinen ersten Kurs gelauncht!  │
└──────────────────────────────────────┘
```

Klick auf 💬 → `POST /chat-rooms/dm/{userId}` → öffnet `/messages/{roomId}`

---

## Sidebar-Integration

Neuer Nav-Eintrag für Members:

```javascript
// In app.js Layout.shell() — Member-Navigation
${nav('/messages','chat','Nachrichten')}
```

Mit Unread-Badge aus `/chat-rooms/unread-count`.

---

## Regeln & Limits

- DM: Nur innerhalb derselben webapp_id
- Gruppe: Max 50 Members, Owner kann Members entfernen
- Nachrichten: Max 2000 Zeichen, Bilder via Upload-API
- Gelöschte Nachrichten: Soft-Delete (is_deleted=1)
- Bearbeitung: Nur eigene Nachrichten, nur innerhalb 15 Min
- Admin (webapp) kann alle Räume seiner Community sehen (Moderation)
- system-Messages: "Max hat die Gruppe erstellt", "Anna wurde hinzugefügt"

---

## Polling-Strategie (kein WebSocket nötig)

```javascript
// Aktiver Chat: Alle 3 Sekunden neue Nachrichten laden
// Nachrichten-Liste: Alle 15 Sekunden Unread-Count aktualisieren
// Hintergrund: Alle 60 Sekunden Unread-Count (schon vorhanden)
```

---

## Spätere Erweiterungen

- [ ] KI-Coach in Chat einladen (@ki-coach)
- [ ] Buddy-System Match → Auto-DM erstellen
- [ ] Sprachnachrichten (Recording + Playback)
- [ ] Datei-Sharing (PDFs, Dokumente)
- [ ] Typing-Indicator via Polling
- [ ] Admin-Moderation: Nachrichten melden/löschen
- [ ] Push-Notifications

---

## Umsetzungs-Reihenfolge

```
1. Migration ausführen (chat_rooms, chat_room_members, chat_room_messages)
2. ChatRoomController.php erstellen (alle Endpoints)
3. Routes in routes-member.php registrieren
4. member-chat-rooms.js — Frontend (Übersicht + Chat-Ansicht)
5. Sidebar-Eintrag + Unread-Badge
6. DM-Button im Community Feed
7. Gruppenraum-Erstellung mit Credit-Abzug
```
