# Member Dashboard — WhatsApp-Style Rebuild

> Alle alten Dashboard-Dateien geloescht. Diese Doku beschreibt den Neuaufbau.

---

## 1. Geloeschte Dateien

| Datei | Inhalt | Status |
|-------|--------|--------|
| `member-hub-wa.js` | Haupt-Hub, Route `/dashboard`, 4 Tabs | GELOESCHT |
| `member-hub-wa-enhance.js` | Credit-Badge, FAB, Coach-Upgrade | GELOESCHT |
| `member-hub-wa-patch.js` | BubbleAgent-Guard fuer /dashboard | GELOESCHT |
| `member-hub-wa-channels.js` | Deprecated (leer) | GELOESCHT |
| `member-hub-wa-css-ensure.js` | CSS-Fallback Inject | GELOESCHT |
| `member-dashboard-patch.js` | Deprecated (leer) | GELOESCHT |

---

## 2. Design-System (Prototyp-Referenz)

### Farbpalette Dark Mode (primaer)
```
bg:      #0b141a    — Hintergrund
card:    #111b21    — Karten/Container
el:      #1f2c34    — Elemente (Inputs, Tabs-BG)
hov:     #2a3942    — Hover/Active
brd:     #222d34    — Borders
txt:     #e9edef    — Text primaer
mut:     #8696a0    — Text muted/sekundaer
grn:     #00A884    — Primaer-Akzent (WhatsApp-Gruen)
grnD:    #005c4b    — Gruen dunkel (eigene Bubbles)
badge:   #25D366    — Badges, Unread-Counter
```

### Farbpalette Light Mode
```
bg:      #f8fafc
card:    #ffffff
el:      #f1f5f9
hov:     #e2e8f0
brd:     #e2e8f0
txt:     #1e293b
mut:     #64748b
grn:     #16a34a
```

### Typografie
```
Font:    -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif
Greet:   22px, weight 700
Name:    16-18px, weight 600-700
Body:    14-15px, weight 400
Meta:    12-13px, weight 400-600
Badge:   10-11px, weight 800
```

### Sizing
```
Avatar gross:     54x54px (Community-Switcher)
Avatar mittel:    50-52px (Chat-Liste)
Avatar klein:     44px (Chat-Header)
Border-Radius:    rund=50%, Space=14px, Card=12px
Chip:             padding 8px 16px, radius 20px
FAB:              56x56, radius 50%, shadow
Input:            radius 22-24px, padding 12px 16px
Progress-Bar:     4-5px Hoehe, radius 2-4px
```

---

## 3. Layout-Architektur

### Gesamtstruktur
```
.wa-hub (100vh - 56px, flex-column, overflow hidden)
  |— .wa-community-bar (horizontal scroll, flex-shrink 0)
  |— .wa-community-info (Name + Online-Count)
  |— .wa-tabs (4 Tabs, flex, border-bottom)
  |— .wa-content (flex 1, overflow-y auto)
```

### Community-Switcher (oben, horizontal scroll)
- Runde Icons 54x54 mit Emoji
- Aktiv: borderRadius 14px + 2px solid border in Community-Farbe
- Inaktiv: borderRadius 27px (rund), border transparent
- Unread-Badge oben rechts (position absolute)
- "+" Button am Ende (Mehr entdecken)

### Tab-Leiste
4 Tabs mit Icon + Label:
- `chats` (Chat-Icon + "Chats")
- `spaces` (Globe-Icon + "Spaces")
- `content` (Buch-Icon + "Content")
- `coach` (Robot-Icon + "Coach")

Active: 2px solid bottom-border in grn-Farbe, text grn
Inactive: transparent border, text muted

---

## 4. Tab-Inhalte im Detail

### Tab: Chats
**Datenquellen:** `GET /spaces` + `GET /chat-rooms` (parallel)

**Darstellung pro Item:**
```
[Avatar 52px] | [Name]          [Time]
              | [Last-Message]  [Unread-Badge]
```
- DMs: Partner-Avatar oder Initiale
- Gruppen: Emoji-Avatar
- Spaces: Emoji in gerundeter Box (radius 12-14px)
- Badges: "Space" (indigo), "Gruppe" (gruen)
- Sortierung: nach letzter Aktivitaet (neueste oben)
- Leer-State: Emoji + "Noch keine Kanaele"

**Tap-Aktion:**
- Spaces → `/spaces/{id}`
- DMs/Gruppen → `/messages/{id}`

### Tab: Spaces
**Datenquelle:** `GET /spaces`

**Zwei Sektionen:**
1. "Deine Spaces" — beigetretene Spaces (Icon 46x46, radius 12px)
2. "Entdecken" — oeffentliche Spaces mit "Beitreten"-Button

### Tab: Content (Kurse)
**Datenquelle:** `GET /courses/my/progress` (Fallback: `GET /courses`)

**Darstellung:**
```
[Thumbnail 42x42] | [Kurs-Titel]     [Play-Icon]
                   | [X/Y Lektionen]
                   | [====----] Progress-Bar
```
- Events-Sektion darunter (Live Q&A, Webinare)
- "Erinnerung setzen"-Button bei Events

### Tab: Coach
**Datenquelle:** BubbleAgent.coach (Name + Avatar)

**Layout (zentriert):**
```
     [Coach-Avatar 64px, gradient bg]
     [Coach-Name, 17px bold]
     [Subtitle: "Frag mich..."]

     [Quick-Question 1]
     [Quick-Question 2]
     [Quick-Question 3]
     [Quick-Question 4]
```
- Quick-Questions als Buttons (full-width, text-align left)
- Tap → `/chat` mit sessionStorage Message
- Online-Dot + "Online"-Status
- Puls-Animation auf Avatar

---

## 5. Features (aus Enhance-Layer)

### Credit-Badge (Header)
- Position: Header-Actions, vor Settings-Button
- Daten: `GET /credits/balance`
- Darstellung: Gem-Emoji + Zahl, gruen-transparent BG
- Tap → `/credits`

### FAB (Floating Action Button)
- Position: absolute bottom 20px, right 16px
- Icon: Stift-Emoji
- Tap → Menue mit 3 Optionen:
  1. KI-Coach fragen → `/chat`
  2. Chat-Raum → `/messages`
  3. Space beitreten → `/spaces`
- Menue: Slide-Up Animation, shadow
- Auto-Close bei Klick ausserhalb
- Cleanup bei Navigation weg von `/dashboard`

### BubbleAgent-Guard
- `/dashboard`, `/settings`, `/profile` → BubbleAgent deaktivieren
- `ba-feature-wrap`, `gl-agent-bubble-wrap` auf display:none
- `ba-back-btn` entfernen
- Sidebar/Topbar: `ba-hide` Klasse entfernen
- Polling-Fallback alle 500ms fuer spaete Renders

---

## 6. Chat-Ansicht (Deep-View aus Prototyp)

Wenn ein Chat-Raum geoeffnet wird:

### Header
```
[Back-Btn] [Avatar 44px] [Name + "X Mitglieder · Y online"] [Video] [Menu]
```

### Message-Bubbles
```
Eigene:   bg #005c4b, radius "14 14 4 14", rechtsbuendig
Fremde:   bg #1f2c34, radius "14 14 14 4", linksbuendig
Admin:    Name in #25D366 + Krone-Emoji
```

### Spezial-Nachrichten (Prototyp-Ideen)
- **Zusammenfassung:** "3 Tage verpasst" Pill zentriert
- **Umfrage:** Inline-Poll mit Prozent-Balken
- **Rich Card:** Thumbnail + Titel + Progress + CTA-Button
- **Lektion-Link:** Mini-Karten mit Play-Button

### Input-Leiste
```
[Attachment] [Emoji] [Input radius 22px] [Mention @] [Mic-Button 42px rund]
```

---

## 7. Technische Anforderungen

### Route-Registration
```javascript
Router.add('/dashboard', async function(_, el) { ... }, { auth: true });
```

### Rolle-Guards
```javascript
if (role === 'admin') Router.navigate('/admin/home', true);
if (role === 'superadmin') Router.navigate('/superadmin', true);
if (!State.user?.onboarding_completed) Router.navigate('/onboarding', true);
```

### API-Endpunkte
```
GET /spaces              → { spaces: [...] }
GET /chat-rooms          → { rooms: [...] }
GET /feed?page=1&limit=15 → { posts: [...] }
GET /courses/my/progress → { courses: [...] }
GET /courses             → { courses: [...] } (Fallback)
GET /credits/balance     → { balance: number }
```

### Sidebar-Integration
Neue Routen muessen in `member-sidebar-minimal.js` registriert werden:
- `alwaysShow` Array oder
- `featureMap` Objekt

### CSS-Injection
Inline `<style>` mit ID fuer Deduplizierung (`wa-hub-css`).
Dark/Light via `.dark` Klasse auf Body.

### scripts.json Eintrag
Neue Datei(en) muessen in `public/assets/js/scripts.json` eingetragen werden:
- Position: nach Dependencies (Router, State, API, Layout, H, BubbleAgent)
- Version-Bump erforderlich

### Max-Dateigroesse
- JS: max 300 Zeilen pro Datei
- Bei mehr: Split in logische Module

---

## 8. Empfohlene Datei-Aufteilung (Neuaufbau)

```
member-dashboard-wa.js        — Route + Layout + Tab-Switching + CSS (~250 Zeilen)
member-dashboard-wa-chats.js  — Chats-Tab Rendering (~150 Zeilen)
member-dashboard-wa-content.js — Content/Kurse Tab (~120 Zeilen)
member-dashboard-wa-coach.js  — Coach Tab + Quick-Questions (~100 Zeilen)
member-dashboard-wa-fab.js    — FAB + Credit-Badge + Guard (~150 Zeilen)
```

### Reihenfolge in scripts.json
```
member-dashboard-wa.js         (Haupt-Modul, registriert Route)
member-dashboard-wa-chats.js   (erweitert Chats-Tab)
member-dashboard-wa-content.js (erweitert Content-Tab)
member-dashboard-wa-coach.js   (erweitert Coach-Tab)
member-dashboard-wa-fab.js     (UI-Extras: FAB, Credits, Guard)
```

---

## 9. Wichtige Regeln

1. **Keine Emojis in PHP/JS-Strings** → HTML-Entities nutzen (`&#128172;` statt direkt)
2. **`H.esc()`** fuer alle User-Daten (XSS-Schutz)
3. **`_timeAgo()`** Funktion fuer relative Zeitanzeige (jetzt/5m/3h/2d/Datum)
4. **Cleanup bei Route-Wechsel** — FAB, Menus, CSS-Overrides entfernen
5. **BubbleAgent supprimieren** auf /dashboard (Feature-Wrap, Back-Btn, Agent-Wrap)
6. **`el.style.cssText`** fuer Padding/Margin-Reset auf Content-Container
7. **Promise.all** fuer parallele API-Calls (Spaces + Chat-Rooms)
8. **Cache-Tab-Content** in `_loaded` Objekt fuer schnelles Tab-Switching
