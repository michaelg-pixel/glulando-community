# WhatsApp-Style Umsetzungsplan — Admin /home + Member /dashboard

**Stand:** 24. März 2026
**Status:** Bereit zur Umsetzung

---

## Übersicht

Zwei parallele Umbauten:

| Route | Ist-Zustand | Soll-Zustand |
|-------|-------------|--------------|
| `/admin/home` | KI-Chat fullscreen, keine Community-Verwaltung | KI-Chat Mitte + Community-Panel rechts |
| `/dashboard` | Klassisches Dashboard (Hero, Action-Cards, Posts) | WhatsApp-Style Hub (Community-Scroll, Tabs, Chat-Liste) |

Beide Layouts teilen dieselbe Datenbank, dieselben Communities, dieselben Chats.

---

## Teil 1: Admin `/admin/home` Umbau

### Was bleibt

- Sidebar links (Stats, Navigation) → unverändert
- KI-Chat Mitte (Bubble-Agent, Greeting, Chips) → bleibt, wird angepasst
- Wave-Canvas, Skeleton-Loading → bleibt
- IntentRouter, Wizard-Integration → bleibt

### Was sich ändert

- **NEU:** Community-Panel rechts (260px)
- **NEU:** KI-Kontext-Badge oben ("KI arbeitet im Kontext: Lars Fitness")
- **NEU:** Community-Farb-Dots im Chat-Header
- **ÄNDERUNG:** KI-Chat wird schmaler (flex:1 statt 100%)
- **ÄNDERUNG:** `POST /bubble/message` bekommt `webapp_id` der aktiven Community

### Dateien

```
NEU:   admin-home-communities.js    — Community-Panel rechts
NEU:   admin-home-communities.css   — Styling für Panel
PATCH: admin-home.js                — Layout anpassen (Flex-Row statt Fullscreen)
```

### Step-by-Step

#### Step 1: Community-Panel Komponente (admin-home-communities.js)

```
- Rendert rechtes Panel mit Header "Communities" + grüner "+" Button
- Lädt Communities via GET /api/v1/admin/communities (oder /webapps)
- Zeigt pro Community: Emoji/Logo, Name, Members, letzte Aktivität, Farb-Dots
- Aktive Community hat farbigen Rahmen + Glow
- Klick setzt window.__activeWebappId und dispatcht CustomEvent 'community-switch'
- "+" Button öffnet Create-Modal (Step 5)
- Unten: Quick-Stats der aktiven Community (Members, Credits, Unread)
- Max 250 Zeilen
```

#### Step 2: Admin-Home Layout anpassen (admin-home.js Patch)

```
- el.style.cssText: flex-direction:row statt column
- #ah-wrap bekommt flex:1 statt width:100%
- Rechts daneben: <div id="ah-community-panel"></div>
- admin-home-communities.js rendert in #ah-community-panel
- CSS: #ah-wrap{flex:1;min-width:0} #ah-community-panel{width:260px;flex-shrink:0}
- Mobile (<768px): Panel versteckt, stattdessen Dropdown im Header
```

#### Step 3: KI-Kontext-Switch

```
- Event-Listener auf 'community-switch'
- Setzt HOME_PAGE_CONTEXT dynamisch:
  "AKTUELLE SEITE: Admin-Home. AKTIVE COMMUNITY: Lars Fitness (webapp_id: 5).
   Wenn du Kurse, Webinare, VSLs, Funnels oder Landing Pages erstellst,
   gehören diese zu: Lars Fitness Coaching."
- Kontext-Badge über dem Chat: "{emoji} Kontext: {community_name}"
- POST /bubble/message bekommt zusätzlich: { context: { webapp_id: X } }
- Chips passen sich an (Community-spezifische Quick-Actions)
```

#### Step 4: Backend — Community-Liste API

```
GET /api/v1/admin/communities
Response: {
  communities: [
    {
      id, webapp_id, name, emoji, logo_url, subdomain,
      color_primary, color_secondary, color_accent,
      member_count, credit_balance, last_activity_at,
      unread_count
    }
  ]
}

- Filtert auf webapps wo der Auth-User admin oder owner ist
- Joined mit Member-Counts, Credit-Balance, letzte Aktivität
- Neue Datei: src/controllers/CommunityListController.php (~80 Zeilen)
- Route: api.php → GET /admin/communities
```

#### Step 5: Create-Community Modal (3-Step Flow)

```
Step 1 — Grundinfo:
  - Name (Input)
  - Emoji (16 zur Auswahl) ODER eigenes Bild hochladen
  - Subdomain (.glulando.de)

Step 2 — Branding:
  - Logo/Bild Upload (200x200 empfohlen)
  - Favicon Upload (32x32 PNG)
  - 6 Farbschema-Vorlagen (klick → Farben befüllen)
  - Manuelle Farbwahl: Primär, Sekundär, Akzent
  - Live-Vorschau

Step 3 — Fertig:
  - Bestätigung mit Subdomain-URL
  - Info: "KI erkennt ab jetzt diese Community"

POST /api/v1/admin/communities
Body: { name, emoji, subdomain, logo (base64), favicon (base64),
        color_primary, color_secondary, color_accent }

Backend:
  - Erstellt neuen Eintrag in webapps
  - Erstellt webapp_settings mit Branding
  - Erstellt DNS-Eintrag (Wildcard greift automatisch)
  - Gibt webapp_id zurück
  - Neue Datei: src/controllers/CommunityCreateController.php (~120 Zeilen)
```

#### Step 6: CSS + Mobile

```
admin-home-communities.css:
  - Panel: Dark Theme, passend zum bestehenden Admin-Design
  - Community-Item: Hover-State, Active-State mit Glow
  - Create-Modal: Overlay, Steps, Live-Preview
  - Mobile: Panel wird zum Horizontal-Scroll über dem Chat
  - Breakpoint 768px: Panel → Horizontal-Bar
  - Cache-Bust in app.php: ?v=20260324-vXXX
```

---

## Teil 2: Member `/dashboard` Umbau

### Was ersetzt wird

- `member-dashboard-v2.js` → komplett neues Layout
- Altes Dashboard: Hero-Gradient, Action-Cards Grid, Posts, Webinar-Card
- Neues Dashboard: WhatsApp-Style Hub

### Was bleibt

- Onboarding-Check (redirect zu /onboarding wenn nicht completed)
- API-Calls für Feed-Daten, Credits
- Bestehende Chat-Rooms, Spaces, Courses Pages (werden verlinkt, nicht ersetzt)

### Dateien

```
NEU:   member-hub.js              — WhatsApp-Hub Layout + Community-Scroll
NEU:   member-hub.css             — Dark WhatsApp Theme
PATCH: member-dashboard-v2.js     — Route /dashboard → rendert Hub statt altes Layout
PATCH: member-sidebar-minimal.js  — Sidebar ausblenden wenn Hub aktiv
```

### Step-by-Step

#### Step 7: Hub-Daten API

```
GET /api/v1/hub/communities
Response: {
  communities: [
    { webapp_id, name, emoji, logo_url, color, unread_count,
      last_message, last_message_at, member_count, online_count }
  ]
}

- Liest aus user_community_memberships (NEU, Step 9)
- Fallback: Wenn Tabelle leer, nutze users.webapp_id als einzige Community
- Neue Datei: src/controllers/HubController.php (~100 Zeilen)
- Route: api.php → GET /hub/communities
```

#### Step 8: Community-Scroll Bar (member-hub.js, Teil 1)

```
- Horizontale Scroll-Leiste oben
- Pro Community: Rundes Badge (54px), Emoji/Logo, Unread-Count
- Aktive Community: eckigere Ecken (borderRadius 14), farbiger Border
- Name darunter (abgekürzt auf erstes Wort, max 58px breit)
- "+" Button am Ende → Discovery-Modal
- Scrollen mit overflow-x:auto, scrollbar-hidden
- Klick setzt aktive Community, lädt Rooms neu
```

#### Step 9: Datenbank — user_community_memberships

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
    UNIQUE KEY uq_user_webapp (user_id, webapp_id),
    KEY idx_user (user_id),
    KEY idx_webapp (webapp_id)
);
```

Migration:
```sql
-- Bestehende User-WebApp-Zuordnungen migrieren
INSERT IGNORE INTO user_community_memberships (user_id, webapp_id, joined_at)
SELECT id, webapp_id, created_at FROM users WHERE webapp_id IS NOT NULL AND role = 'member';
```

#### Step 10: 4 Tabs (member-hub.js, Teil 2)

```
Tabs: Chats | Spaces | Content | Coach

Tab "Chats":
  - Lädt GET /api/v1/chat-rooms (bestehende API, gefiltert auf aktive Community)
  - Zeigt Rooms wie WhatsApp: Avatar, Name, letzte Nachricht, Zeit, Unread-Badge
  - Klick → Router.navigate('/messages/' + room.id)
  - Sortierung: Pinned → Unread → Letzte Aktivität

Tab "Spaces":
  - Oben: "Deine Spaces" (GET /api/v1/spaces, bestehend)
  - Unten: "Entdecken" (GET /api/v1/hub/discover-spaces, NEU)
  - Klick → Router.navigate('/spaces/' + space.id)
  - "Beitreten" Button für nicht-beigetretene Spaces

Tab "Content":
  - "Weitermachen": Kurse mit Fortschrittsbalken (GET /api/v1/courses/progress)
  - "Events": Nächste Webinare (GET /api/v1/webinars?upcoming=true)
  - Klick → Router.navigate('/courses/' + id) bzw. /webinars/
  - Play-Button, Erinnerung-setzen Button

Tab "Coach":
  - KI-Coach Fullscreen (bestehende Bubble-Logik)
  - Quick-Action Chips
  - Spracheingabe-Button
  - Klick auf Chip → Router.navigate('/chat') mit Prefill
```

#### Step 11: Dashboard-Route umschreiben

```javascript
// member-dashboard-v2.js — PATCH

Router.add('/dashboard', async function(_, el) {
    const role = State.user?.role;

    // Admins → altes Admin-Home
    if (role === 'admin' || role === 'superadmin') {
        Router.navigate('/admin/home', true);
        return;
    }

    // Onboarding-Check
    if (!State.user?.onboarding_completed) {
        Router.navigate('/onboarding', true);
        return;
    }

    // Member → WhatsApp Hub
    if (typeof renderMemberHub === 'function') {
        renderMemberHub(el);
    }
}, { auth: true });
```

#### Step 12: Sidebar ausblenden für Hub

```javascript
// member-sidebar-minimal.js — PATCH

// Wenn Hub aktiv → Sidebar komplett ausblenden
if (location.pathname === '/dashboard') {
    sidebar.style.display = 'none';
    // Bottom-Padding für safe-area
    document.getElementById('page-content').style.padding = '0';
}
```

Hinweis: Auf /messages, /spaces, /courses etc. bleibt die Sidebar sichtbar.
Nur auf /dashboard wird sie ausgeblendet (Hub übernimmt Navigation via Tabs).

#### Step 13: Hub CSS (member-hub.css)

```
- WhatsApp Dark Theme: #0b141a, #111b21, #1f2c34, #2a3942
- Grün: #00A884 (aktiv), #25D366 (badges), #005c4b (eigene Nachrichten)
- Community-Scroll: Horizontal, no-scrollbar, snap
- Tabs: Bottom-border aktiv, Icons + Label
- Room-Liste: 52px Avatare, 16px Namen, 14px Preview
- Mobile-first: alles für 375px, dann Breakpoints hoch
- Safe-Area: padding-bottom für iOS
- Cache-Bust: ?v=20260324-vXXX
```

---

## Teil 3: Geteilte Backend-Logik

#### Step 14: KI-Kontext pro Community

```php
// AiController.php / BubbleController.php — PATCH

// Wenn webapp_id im Request mitkommt, nutze diese statt $GLOBALS['webapp_id']
$contextWebappId = $request['context']['webapp_id'] ?? $GLOBALS['webapp_id'];

// System-Prompt erweitern:
"Du arbeitest gerade im Kontext der Community: {community_name}.
 Subdomain: {subdomain}.glulando.de
 Branding: Primär {color_primary}, Sekundär {color_secondary}, Akzent {color_accent}.
 Wenn du Inhalte erstellst (Kurse, Webinare, VSLs, Landing Pages, Funnels),
 gehören diese zu dieser Community und verwenden dieses Branding."

// Alle KI-generierten Inhalte bekommen: webapp_id = $contextWebappId
// Das betrifft: CourseWizard, WebinarWizard, VSLWizard, FunnelWizard, LandingWizard
```

#### Step 15: Wizard-Integration

```
Bestehende Wizards (admin-course-wizard.js, admin-webinar-wizard.js, etc.)
müssen die aktive Community kennen:

- window.__activeWebappId wird von admin-home-communities.js gesetzt
- Wizards lesen diesen Wert und senden ihn im API-Call mit
- Backend erstellt Content für die richtige Community
- Branding wird automatisch aus webapp_settings geladen
```

---

## Reihenfolge

| # | Step | Was | Aufwand | Abhängigkeit |
|---|------|-----|---------|--------------|
| 1 | DB | user_community_memberships + Migration | 15 Min | — |
| 2 | API | GET /admin/communities | 30 Min | — |
| 3 | API | GET /hub/communities + /hub/discover-spaces | 45 Min | Step 1 |
| 4 | JS | admin-home-communities.js (Panel rechts) | 2 Std | Step 2 |
| 5 | JS | admin-home.js Patch (Flex-Row Layout) | 30 Min | Step 4 |
| 6 | JS | KI-Kontext-Switch (Event + Badge) | 45 Min | Step 5 |
| 7 | JS | Create-Community Modal (3-Step) | 2 Std | Step 2 |
| 8 | API | POST /admin/communities (Create) | 1 Std | Step 7 |
| 9 | JS | member-hub.js (Community-Scroll + Tabs) | 3 Std | Step 3 |
| 10 | JS | member-hub.css (WhatsApp Theme) | 1 Std | Step 9 |
| 11 | JS | Dashboard-Route Patch | 15 Min | Step 9 |
| 12 | JS | Sidebar-Patch für Hub | 15 Min | Step 11 |
| 13 | PHP | KI-Kontext pro Community (AiController) | 45 Min | Step 6 |
| 14 | PHP | Wizard webapp_id Integration | 30 Min | Step 13 |
| 15 | CSS | admin-home-communities.css + Mobile | 1 Std | Step 4 |
| 16 | Test | Admin: Community wechseln, KI-Kontext prüfen | 30 Min | Alles |
| 17 | Test | Member: Hub, Tabs, Chat öffnen, Spaces | 30 Min | Alles |
| 18 | Deploy | scripts.json bumpen, Cache purgen | 15 Min | Alles |
| **Gesamt** | | | **~15 Std** | |

---

## Wichtige Regeln

- **Keine großen Dateien ändern** — Patch-Files erstellen, in scripts.json registrieren
- **Max 300 Zeilen pro JS-Datei** — bei Bedarf splitten
- **admin-home.js bleibt** — wird minimal gepatcht, nicht neugeschrieben
- **member-dashboard-v2.js bleibt** — Route wird umgeleitet, alter Code bleibt als Fallback
- **Mobile-First** — alles wird zuerst für 375px gebaut
- **Community-Farben** — kommen aus webapp_settings, NICHT hardcoded
- **KI-Kontext** — wird bei jedem Community-Switch aktualisiert
- **scripts.json** — neue Dateien in korrekter Reihenfolge registrieren
- **Cloudflare Cache** — nach Deploy purgen
- **Read before Write** — immer github_read_file vor github_update_file
- **member-sidebar-minimal.js** — neue Routes in alwaysShow/featureMap eintragen

---

## Dateien-Übersicht

```
NEU:
  public/assets/js/admin-home-communities.js     — Panel rechts
  public/assets/js/admin-home-communities.css     — Panel Styling
  public/assets/js/member-hub.js                  — WhatsApp Hub
  public/assets/css/member-hub.css                — Hub Styling
  src/controllers/CommunityListController.php     — Admin API
  src/controllers/CommunityCreateController.php   — Create API
  src/controllers/HubController.php               — Member Hub API

PATCH:
  public/assets/js/admin-home.js                  — Flex-Row + Panel-Container
  public/assets/js/member-dashboard-v2.js         — Route → Hub
  public/assets/js/member-sidebar-minimal.js      — Sidebar hide auf /dashboard
  src/controllers/AiController.php                — webapp_id Kontext
  public/assets/js/scripts.json                   — Neue Dateien registrieren
  public/views/app.php                            — CSS Cache-Bust

KEIN TOUCH:
  public/assets/js/member-chat-rooms.js           — bleibt
  public/assets/js/member-chat-rooms-media.js     — bleibt
  public/assets/js/member-chat-rooms-voice.js     — bleibt
  public/assets/js/member-spaces.js               — bleibt
  Alle admin-* Dateien außer admin-home.js        — bleiben
```
