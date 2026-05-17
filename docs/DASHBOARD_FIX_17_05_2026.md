# Dashboard-Stabilisierung 17.05.2026

## Was war kaputt

Auf `community.glulando.de/dashboard` Browser-Tab eingefroren / komplett weiß.
Ursache war kaskadierend:

1. **`member-dashboard-wa.js` v3.2**: Endlos-Polling auf `BubbleAgent` (20×/Sek) — BubbleAgent ist in Lite entfernt
2. **4 neue Chat-Patches** (Pin, Unread-Badge, FAB, Chat-Improve) wrappten parallel `window.fetch` + `Router.resolve` → STATUS_STACK_OVERFLOW
3. **`community-poll-render.js` v1.2**: MutationObserver auf `document.body` mit `subtree:true` → triggerte sich selbst durch eigenes `.poll-box`-Einfügen → CPU-Saturierung → Klicks landeten in saturierter Event-Queue

## Aktueller Stand (Branch `glulando-lite`)

- `scripts.json` v2439 — letzter stabiler Stand
- `member-dashboard-wa.js` v3.3 — BubbleAgent-Polling hat jetzt max. 50 tries
- Aus Loader entfernt (Files bleiben im Repo):
  - `member-wa-chats-improve.js`
  - `member-wa-chat-pin.js`
  - `member-wa-fab-new-chat.js`
  - `member-wa-unread-badge.js`
  - `community-poll-render.js`

## Konsequenz / Was aktuell NICHT geht

- **Polls werden nicht gerendert** — Posts mit `[live-poll]` Token zeigen evtl. den Roh-Token
- **Chat-Features fehlen**: Pin-Funktion, Unread-Badge, FAB-„Neuer Chat"-Modal, Chat-Improve

## Bekanntes Architektur-Problem

**17 stacked API.get-Wraps** + 4 fetch-Wraps. Jeder API-Call läuft durch alle Wrapper. Aktuell nur Performance-Kosten, kein Crash — solange keine Self-Trigger-Schleife in einem MutationObserver dazukommt.

Verdächtige Wrapper-Files (zu konsolidieren):
- `community-avatar-patch.js`, `member-dashboard-community-filter.js`, `member-chat-rooms-feed.js`
- `community-widgets-layout-v2-patch.js`, `community-cta-render.js`, `community-post-scarcity.js`
- `community-widgets-spaces-filter-patch.js`, `community-widgets-extras-patch.js`
- `member-wa-comment-media.js`, `member-wa-feed-comment-badge.js`, `member-wa-feed-avatar-fix.js`
- `admin-community-calendar-scarcity.js`, `admin-community-calendar-countdown-patch.js`
- `admin-fake-members-community-select.js`, `admin-home-bugfix-patch.js`
- `member-composer-ux-patch.js`
- fetch-Wraps: `member-i18n.js`, `member-chat-rooms-delete.js`, `admin-community-calendar-mobile-patch.js`, `member-composer-ux-patch.js`

## Lessons Learned

- **Niemals MutationObserver auf `document.body` mit `subtree:true`** ohne Filter für eigene Einfügungen + Debounce
- **Niemals `window.fetch` oder `API.get` ohne Koordination wrappen** — mehrere Patches stacken ohne Konflikt-Schutz
- Bei Browser-Tab-Freeze und nicht klickbarem F12: erst Inkognito testen, das umgeht Service-Worker-Cache

## Offene TODOs (Priorität für nächste Session)

1. **`community-poll-render.js` v2.0** neu bauen — ohne globalen MutationObserver, stattdessen via Card-Render-Hook
2. **4 Chat-Features** als EIN konsolidierter Patch (`member-wa-chat-features.js`) statt 4 konkurrierende Files
3. (Niedrigprio) **API-Wrap-Konsolidierung**: zentraler Hook-Manager in `app.js` statt 17 unkoordinierter Wraps

## Deploy-Kommando

```bash
cd /home/glulando/htdocs/glulando.de && git pull origin glulando-lite
```

Danach Cloudflare Purge Everything + im Browser Strg+Shift+R.
Bei hartnäckigem Cache: Service Worker via `chrome://serviceworker-internals/` für glulando.de unregistern.

## Bonus: separater Bug (heute aufgefallen, nicht akut)

`admin-home-history.js`: `TypeError: _origRenderMarkdown is not a function`
→ `member-tool-chat.js` Zeile 31: `_origRenderMarkdown` wird aufgerufen aber war beim Wrap nie definiert.
Effekt: Chat-History rendert nicht im Admin-Home. Nicht crash-relevant.
