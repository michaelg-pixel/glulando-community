# 🎬 VIDEO PLAYER — FRONTEND IMPLEMENTIERUNG
*Stand: März 2026 — Basis: Prototyp video-ux-prototype.html*
*Ergänzt: IMMERSIVE_VIDEO_UX.md (Konzept) + CREDITS.md (Whisper)*

---

## 🎯 PRINZIP

```
Video oben → Untertitel direkt darunter → Agent-Box → Eingabe
Keine Modulstruktur. Keine Lektionsliste. Nur Fokus.
```

---

## 📁 DATEIEN & ZUSTÄNDIGKEITEN

| Datei | Aufgabe |
|-------|---------|
| `member-video-player.js` | Kurs-Player, Smart Resume, Subtitle-Sync |
| `member-webinar-player.js` | Webinar-Player, CTA-Reveal, Countdown |
| `member-agent.js` (existiert) | Agent-Chat, Kontext wird erweitert |
| `app.php` | Route + Script-Tags registrieren |

---

## 🗂️ LAYOUT-STRUKTUR (HTML)

### Kurs-Player (`/member/course/{id}`)

```html
<div class="gl-player-layout">

  <!-- SIDEBAR: wächst dynamisch -->
  <aside class="gl-sidebar">
    <div class="sidebar-logo">[Community-Name]</div>
    <!-- Einträge via JS injiziert -->
    <!-- Nur: Kursname + aktuelles Video (dot ●) -->
    <!-- KEIN Modul-Tree, KEINE Lektionsliste -->
  </aside>

  <main class="gl-player-main">

    <!-- 1. VIDEO -->
    <div class="gl-video-wrap">
      <video id="glVideoPlayer" playsinline></video>
      <div class="gl-video-topbar">
        <span id="glLessonTitle"></span>
        <button id="glNextBtn">Weiter &rsaquo;&rsaquo;</button>
      </div>
    </div>

    <!-- 2. UNTERTITEL (Whisper-Sync) -->
    <div class="gl-subtitle-bar" id="glSubtitle"></div>

    <!-- 3. AGENT -->
    <div class="gl-agent-box">
      <div class="gl-messages" id="glMessages"></div>
      <div class="gl-input-row">
        <button class="gl-mic-btn" id="glMicBtn">🎤</button>
        <input id="glAgentInput" placeholder="Frag zum Video…" />
        <button class="gl-send-btn" id="glSendBtn">Senden</button>
      </div>
    </div>

  </main>
</div>
```

### Webinar-Player (`/member/webinar/{id}`)

```html
<div class="gl-webinar-layout">

  <!-- HEADER: Live-Badge + Viewer-Counter -->
  <header class="gl-webinar-header">
    <span class="gl-live-badge">● LIVE</span>
    <span class="gl-viewer-count">👁 <span id="glViewerNum">0</span></span>
    <span class="gl-webinar-title"></span>
  </header>

  <div class="gl-webinar-body">

    <div class="gl-webinar-video-col">
      <!-- VIDEO -->
      <div class="gl-video-wrap">
        <video id="glWebinarVideo" playsinline></video>
      </div>

      <!-- UNTERTITEL -->
      <div class="gl-subtitle-bar" id="glWebinarSubtitle"></div>

      <!-- AGENT -->
      <div class="gl-agent-box">
        <div class="gl-messages" id="glWebinarMessages"></div>
        <div class="gl-input-row">
          <button class="gl-mic-btn">🎤</button>
          <input id="glWebinarInput" placeholder="Frag zum Webinar-Thema…" />
          <button class="gl-send-btn">Senden</button>
        </div>
      </div>
    </div>

    <!-- ZUSCHAUER-SIDEBAR (blur, kein Fokus) -->
    <aside class="gl-viewers-sidebar">
      <div class="viewers-title">👥 Live</div>
      <div class="viewers-list" id="glViewersList">
        <!-- Fake-Chats via JS injiziert -->
      </div>
    </aside>

  </div>

  <!-- CTA-ZONE (versteckt bis Pitch-Timestamp) -->
  <div class="gl-cta-zone" id="glCtaZone" style="display:none">
    <button class="gl-cta-btn">[CTA-Text vom Admin]</button>
    <div class="gl-countdown-wrap">
      <span class="gl-countdown-label">⏱ Angebot läuft ab in</span>
      <span class="gl-countdown-timer" id="glCountdown"></span>
    </div>
    <div class="gl-scarcity" id="glScarcity"></div>
  </div>

  <!-- EXPIRED OVERLAY -->
  <div class="gl-expired-overlay" id="glExpiredOverlay" style="display:none">
    <div>⏰</div>
    <h2>Dieses Angebot ist abgelaufen.</h2>
    <p>Du erhältst in Kürze eine Nachricht.</p>
  </div>

</div>
```

---

## 🎨 CSS-KERNREGELN (in `member.css` ergänzen)

```css
/* ── LAYOUT ── */
.gl-player-layout  { display:flex; height:100vh; overflow:hidden; }
.gl-sidebar        { width:220px; background:var(--bg2); border-right:1px solid var(--border); overflow-y:auto; }
.gl-player-main    { flex:1; display:flex; flex-direction:column; overflow:hidden; }

/* ── VIDEO ── */
.gl-video-wrap     { position:relative; background:#000; flex-shrink:0; }
.gl-video-wrap video { width:100%; max-height:52vh; display:block; object-fit:cover; }

/* ── UNTERTITEL ── */
.gl-subtitle-bar {
  background:rgba(0,0,0,.85); padding:7px 16px;
  font-size:13px; color:#fff; text-align:center;
  min-height:34px; border-bottom:1px solid var(--border);
  font-style:italic; transition:opacity .3s;
}

/* ── WEBINAR ZUSCHAUER-SIDEBAR ── */
.gl-viewers-sidebar { width:140px; background:var(--bg2); border-left:1px solid var(--border); }
.gl-viewers-sidebar .viewers-list {
  opacity: 0.35;
  filter: blur(0.6px);
  pointer-events: none;
  font-size: 11px;
  padding: 8px;
}

/* ── CTA ── */
.gl-cta-zone {
  padding:14px 16px; background:var(--bg2);
  border-top:1px solid var(--border);
  display:flex; align-items:center; gap:14px; flex-wrap:wrap;
  animation: glSlideUp .4s ease;
}
@keyframes glSlideUp { from{transform:translateY(20px);opacity:0} to{transform:translateY(0);opacity:1} }
.gl-cta-btn {
  background:linear-gradient(135deg, var(--accent), #c1553d);
  color:#fff; border:none; cursor:pointer;
  padding:12px 28px; border-radius:10px;
  font-size:15px; font-weight:600;
}
.gl-countdown-timer { font-family:monospace; font-size:18px; color:var(--accent2); }

/* ── EXPIRED OVERLAY ── */
.gl-expired-overlay {
  position:fixed; inset:0; z-index:200;
  background:rgba(0,0,0,.85); backdrop-filter:blur(10px);
  display:flex; flex-direction:column;
  align-items:center; justify-content:center;
  gap:16px; text-align:center; padding:24px;
}

/* ── MOBILE ── */
@media (max-width: 640px) {
  .gl-sidebar          { display:none; }
  .gl-video-wrap video { max-height:35vw; min-height:200px; }
  .gl-viewers-sidebar  { width:90px; min-width:90px; }
  .gl-cta-zone         { flex-direction:column; align-items:stretch; }
  .gl-webinar-body     { flex-direction:column; }
}
```

---

## ⚙️ JS — KURS-PLAYER (`member-video-player.js`)

```javascript
// Kontext für Agent setzen (Kurs-Modus)
window.__GL_AGENT_CONTEXT__ = {
  mode: 'course',
  courseId: COURSE_ID,
  lessonId: LESSON_ID,
  lessonTitle: LESSON_TITLE
};

// Smart Resume
async function initSmartResume(videoId) {
  const res = await glFetch(`/api/v1/member/watch-progress/${videoId}`);
  if (res?.last_second > 10) {
    agentSay(`Weiter bei ${formatTime(res.last_second)}?`, [
      { label: 'Ja ▶', action: () => player.currentTime = res.last_second },
      { label: 'Von vorn', action: () => {} }
    ]);
  }
}

// Progress speichern (alle 5 Sek.)
player.addEventListener('timeupdate', () => {
  if (Math.round(player.currentTime) % 5 === 0)
    glFetch('/api/v1/member/watch-progress', 'POST',
      { video_id: LESSON_ID, last_second: Math.round(player.currentTime) });
});

// Video-Ende → Agent + Micro-Win
player.addEventListener('ended', () => {
  triggerConfetti();   // Canvas-Konfetti, 2 Sek.
  agentSay('🎉 Video abgeschlossen! Bereit für das nächste?', [
    { label: 'Weiter ▶', action: loadNextLesson },
    { label: 'Zusammenfassung', action: requestSummary }
  ]);
  glFetch('/api/v1/agent/video-complete', 'POST', { video_id: LESSON_ID });
});

// Timestamp-Navigation per Agent
// Agent antwortet mit: { action: 'seek', seconds: 500 }
function handleAgentAction(action) {
  if (action.type === 'seek') player.currentTime = action.seconds;
}
```

---

## ⚙️ JS — WEBINAR-PLAYER (`member-webinar-player.js`)

```javascript
// Kontext für Agent (Webinar-Modus — KEIN Preis bis Pitch)
window.__GL_AGENT_CONTEXT__ = {
  mode: 'webinar',
  webinarId: WEBINAR_ID,
  pitchReached: false
};

// CTA-Reveal beim Admin-definierten Timestamp
player.addEventListener('timeupdate', () => {
  const t = Math.round(player.currentTime);
  if (CTA_REVEAL_AT && t >= CTA_REVEAL_AT && !ctaShown) {
    ctaShown = true;
    window.__GL_AGENT_CONTEXT__.pitchReached = true;
    document.getElementById('glCtaZone').style.display = 'flex';
    startSeatCountdown(SEATS_TOTAL);
    agentSay('👇 Lars stellt jetzt das Angebot vor. Hast du Fragen?');
  }
  if (SCARCITY_AT && t >= SCARCITY_AT && !scarcityShown) {
    scarcityShown = true;
    document.getElementById('glScarcity').textContent = SCARCITY_TEXT;
    document.getElementById('glScarcity').style.display = 'block';
  }
});

// Countdown bis countdown_expires_at
function startCountdown(expiresAt) {
  const tick = setInterval(() => {
    const diff = Math.max(0, Math.floor((expiresAt - Date.now()) / 1000));
    renderCountdown(diff);
    if (diff === 0) { clearInterval(tick); showExpiredOverlay(); }
  }, 1000);
}

function showExpiredOverlay() {
  document.getElementById('glExpiredOverlay').style.display = 'flex';
  glFetch('/api/v1/member/webinar-expired', 'POST', { webinar_id: WEBINAR_ID });
}

// Fake Viewer Counter
function animateViewers(startCount, growthRate) {
  setInterval(() => {
    startCount += Math.floor(Math.random() * growthRate * 2);
    document.getElementById('glViewerNum').textContent =
      startCount.toLocaleString('de-DE');
  }, 3000);
}

// Fake Chat Nachrichten (aus DB geladen)
function scheduleFakeChats(chats) {
  chats.forEach(({ name, message, show_at_second }) => {
    setTimeout(() => appendViewerChat(name, message), show_at_second * 1000);
  });
}
```

---

## 🔌 API-ENDPUNKTE (in `api.php` registrieren)

```php
// Kurs-Player
GET  /api/v1/member/course/{id}/current-lesson
POST /api/v1/member/watch-progress
GET  /api/v1/member/watch-progress/{video_id}
POST /api/v1/agent/video-complete

// Webinar-Player
GET  /api/v1/member/webinar/{id}/config
POST /api/v1/member/webinar-expired
```

### `/api/v1/member/webinar/{id}/config` — Response

```json
{
  "title": "Funnel Basics Masterclass",
  "video_url": "https://...",
  "fake_viewer_count": 1200,
  "fake_viewer_growth": 0.1,
  "cta_reveal_at_second": 2280,
  "cta_text": "Jetzt sichern — nur heute",
  "cta_url": "https://...",
  "countdown_expires_at": "2026-03-10T23:59:00Z",
  "scarcity_text": "⚡ Nur noch 3 Plätze",
  "scarcity_at_second": 2400,
  "seats_total": 50,
  "seats_display": 47,
  "fake_chats": [
    { "name": "Sandra K.", "message": "Das ist genau was ich brauchte!", "show_at_second": 120 }
  ]
}
```

---

## 🗄️ DB — NEUE TABELLEN

```sql
-- Kurs-Fortschritt (Smart Resume)
CREATE TABLE course_watch_progress (
    id          BIGINT PRIMARY KEY AUTO_INCREMENT,
    member_id   BIGINT NOT NULL,
    video_id    BIGINT NOT NULL,
    webapp_id   BIGINT NOT NULL,
    last_second INT DEFAULT 0,
    completed   BOOLEAN DEFAULT FALSE,
    updated_at  TIMESTAMP DEFAULT NOW() ON UPDATE NOW(),
    UNIQUE KEY uq_prog (member_id, video_id)
);

-- Webinar-Fortschritt → siehe IMMERSIVE_VIDEO_UX.md (webinar_watch_progress)
-- Fake-Chats         → siehe IMMERSIVE_VIDEO_UX.md (webinar_fake_chats)

-- Plätze-Counter: Felder in webinars-Tabelle ergänzen
ALTER TABLE webinars
  ADD COLUMN seats_total   INT DEFAULT NULL,
  ADD COLUMN seats_sold    INT DEFAULT 0,
  ADD COLUMN seats_display INT DEFAULT NULL;
-- seats_display gesetzt → Demo-Wert anzeigen
-- seats_display NULL   → seats_total - seats_sold (echte Käufe via Stripe)
```

---

## 🪑 DYNAMISCHER PLÄTZE-COUNTER

Visuell in der CTA-Zone:
```
┌─────────────────────────────────────────┐
│ 🔥 Verfügbare Plätze                    │
│  [████████░░]  23  von 50               │
└─────────────────────────────────────────┘
Balken schrumpft live — Zahl zählt runter
```

**Drei Phasen nach Pitch-Reveal:**
```
Phase 1 (0–3 Min):   schnell  — alle 8–15 Sek. ein Platz weg
Phase 2 (3–8 Min):   mittel   — alle 25–60 Sek.
Phase 3 (≤5 Plätze): langsam  — alle 60–150 Sek. + Urgency-Pulse (rot)
```

**Agent-Nudges automatisch bei Schwellwerten:**
```
50% der Plätze weg  → "⚡ Schon die Hälfte der Plätze weg!"
5 Plätze übrig      → "🚨 Nur noch 5 Plätze! Danach ist das Angebot weg."
0 Plätze            → Overlay "Ausverkauft" (Admin reaktivierbar)
```

**JS-Algorithmus (`member-webinar-player.js`):**
```javascript
function startSeatCountdown(total) {
  let seats = total, elapsed = 0;
  function scheduleNext() {
    if (seats <= 0) return;
    let delay;
    if (elapsed < 180)      delay = 8000  + Math.random() * 7000;
    else if (elapsed < 480) delay = 25000 + Math.random() * 35000;
    else                    delay = 60000 + Math.random() * 90000;
    setTimeout(() => {
      seats--; elapsed += delay / 1000;
      renderSeatCounter(seats, total);
      triggerAgentNudge(seats, total);
      scheduleNext();
    }, delay);
  }
  renderSeatCounter(seats, total);
  scheduleNext();
}
```

**CSS — Urgency-Pulse (in member.css):**
```css
.seat-bar-wrap { width:80px; height:5px; background:rgba(255,255,255,.1); border-radius:3px; }
.seat-bar { height:100%; background:linear-gradient(90deg,#ef4444,#f97316); transition:width .8s ease; }
.seat-urgent .seat-number { color:#ef4444; animation:seatPulse 1s infinite; }
.seat-urgent .seat-bar    { background:#ef4444; }
@keyframes seatPulse { 0%,100%{opacity:1} 50%{opacity:.5} }
```

---

## 🖱️ SCROLLBARS — DARK DESIGN

```css
/* Globale Regel — ganz oben in member.css einfügen */
* { scrollbar-width: thin; scrollbar-color: rgba(255,255,255,.12) transparent; }

::-webkit-scrollbar        { width: 4px; height: 4px; }
::-webkit-scrollbar-track  { background: transparent; }
::-webkit-scrollbar-thumb  { background: rgba(255,255,255,.12); border-radius: 4px; }
::-webkit-scrollbar-thumb:hover { background: rgba(255,255,255,.22); }
```

---

## 🔤 UNTERTITEL — WHISPER-SYNC

```
Ablauf (bei Kurs-Upload):
  1. Admin lädt Video hoch
  2. Job ruft OpenAI Whisper API → gibt .vtt zurück
  3. .vtt in DB: course_subtitles (video_id, vtt_content)
  4. Player lädt .vtt via <track> Element

Kosten: 2 Credits (bereits in CREDITS.md definiert)
Sprache: automatisch erkannt, Deutsch bevorzugt
```

---

## 🚀 UMSETZUNGS-REIHENFOLGE

```
SCHRITT 1 — DB
  ✦ course_watch_progress anlegen
  ✦ webinars ALTER (cta_reveal_at_second, scarcity_*, seats_total, seats_sold, seats_display)

SCHRITT 2 — API (VideoController / WebinarController)
  ✦ GET /member/course/{id}/current-lesson
  ✦ POST/GET /member/watch-progress
  ✦ GET /member/webinar/{id}/config
  ✦ POST /member/webinar-expired

SCHRITT 3 — Frontend JS
  ✦ member-video-player.js (Smart Resume, Progress, Konfetti, Agent-Hook)
  ✦ member-webinar-player.js (CTA-Reveal, Countdown, Fake-Viewer, Fake-Chats, Seat-Counter)
  ✦ CSS in member.css (Layout, Blur-Sidebar, CTA-Animation, Scrollbars, Urgency-Pulse)

SCHRITT 4 — Agent-Kontext
  ✦ __GL_AGENT_CONTEXT__ in agent/chat auswerten
  ✦ Timestamp-Seek Action im Player-Handler
  ✦ Pitch-Flag: Agent nennt keinen Preis bis pitchReached = true

SCHRITT 5 — Untertitel
  ✦ Whisper-Job bei Video-Upload
  ✦ <track> Element im Player
  ✦ 2 Credits abziehen (bereits in CREDITS.md)
```

---

*Basis: Prototyp video-ux-prototype.html (März 2026)*
*Konzept: IMMERSIVE_VIDEO_UX.md — Untertitel-Kosten: CREDITS.md*
