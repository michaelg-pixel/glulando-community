/**
 * glulando.de — Webinar-Room v1.9
 * v1.9 28.08.2026: Viewer-Counter ist jetzt eine Kurve statt eines festen
 *      Startwerts. Vorher stand direkt zu Beginn der volle Basiswert (180+)
 *      im Raum — unglaubwuerdig, weil die Chats zeitgleich erst anlaufen.
 *      Jetzt: Start 90, ansteigend bis 201 (Minute 50), Plateau bis zum
 *      Pitch, dort (Minute 56) Abgang um 10 Personen ueber 3 Minuten,
 *      danach langsames Ausduennen. Der Wert haengt an der echten Video-
 *      Position (roomOffset + Laufzeit), Spaeteinsteiger sehen also den
 *      passenden Stand. D.viewers.base steuert weiterhin nur Ein/Aus.
 * v1.8 14.08.2026: FIX Video-Neustart am Ende ("Schleife kurz vor Schluss").
 *      Wenn die eingestellte Dauer laenger ist als das Video (69 Min Slot,
 *      67:21 Video), lief nach dem Videoende Folgendes: YouTube meldet ENDED,
 *      der Resync-Timer rechnet weiter gegen die Slot-Zeit, will auf Sekunde
 *      4050 springen — das liegt hinter dem Videoende — und der Guard startete
 *      via playVideo() wieder bei 0. Ergebnis: Das Webinar begann sichtbar
 *      von vorn, bis das Ende-Overlay griff.
 *      Jetzt: ENDED setzt videoEnded, danach kein Resync und kein Auto-Resume
 *      mehr. Zusaetzlich zwei DOM-Events fuer wsf-room-beacon.js:
 *        'gl:webinar-ended'   — echtes Videoende (YT + MP4)
 *        'gl:webinar-videolen'— echte Videolaenge in Sekunden (detail.sec)
 *      Damit haengen Vorwarnung und Weiterleitung am Video, nicht mehr an der
 *      im SuperAdmin eingetragenen Slot-Dauer.
 * v1.7 07.08.2026: FIX "Jetzt gleich" im Raum. slotInfo() kannte JIT gar nicht
 *      — ohne gebuchten Termin (Vorschau-Link, Direktaufruf ohne ?reg) lief
 *      der Countdown IMMER auf den naechsten festen Slot, egal ob JIT aktiv
 *      war. Daher stand dort stets dieselbe Uhrzeit. Jetzt: jitNext() rechnet
 *      den naechsten X-Minuten-Start (30 s Mindestvorlauf); der frueheste aus
 *      JIT und festem Slot gewinnt. Ein bereits laufender fester Slot hat
 *      weiterhin Vorrang, ebenso die individuell gebuchte Zeit (D.regStart).
 * v1.6 15.07.2026: Chat ohne KI. Eine eingegebene Nachricht wird nur lokal
 *      angezeigt und an den Server geloggt — keine Coach-/KI-Antwort mehr,
 *      kein "Coach antwortet …"-Typing. sendMsg() feuert den POST nur noch
 *      "fire-and-forget" (Rate-Limit/Logging bleibt serverseitig).
 * v1.5 25.06.2026: slotInfo() priorisiert die individuell gewaehlte Anmelde-
 *      zeit (D.regStart, ISO). Zukunft → Countdown; laeuft → Player ab Offset;
 *      vorbei → Fallback auf Schedule-Slots.
 * v1.4 25.06.2026: Wartemusik entfernt. Schedule pro-Tag-Slots.
 * v1.3 25.06.2026: Fix YouTube-3-Sek-Schleife (Resync nur bei echtem Slot).
 * v1.2 25.06.2026: YouTube-Fallback initStart nach 4s; Warteraum-Chats gestaffelt.
 * v1.1 25.06.2026: Warteraum-Slideshow, Pre-Start-Chat.
 * Live-Sync (Schedule-basiert, Seek-Block), Fake-Chat-Timing,
 * Viewer-Counter, CTA-Einblendung, Join-Overlay (iOS-Autoplay-Fix).
 */
(function () {
  'use strict';
  var root = document.getElementById('glRoom');
  if (!root) return;
  var D;
  try { D = JSON.parse(root.getAttribute('data-room') || '{}'); } catch (e) { return; }

  var DAY = { sun:0, mon:1, tue:2, wed:3, thu:4, fri:5, sat:6 };
  var durSec = (D.duration || 60) * 60;
  var video = document.getElementById('glVideo');
  var join = document.getElementById('glJoin');
  var cdOverlay = document.getElementById('glCountdown');
  var cdClock = document.getElementById('glCdClock');
  var started = false, ytPlayer = null;
  var playStartMs = 0; // Zeitpunkt des Player-Starts (fuer Anlaufzeit)
  var roomOffset = 0;  // v1.9: Video-Position beim Start (Spaeteinsteiger)

  // ── v1.8: Videoende-Zustand + Signale nach aussen ───────────────
  var videoEnded = false, lenSent = false;
  function emitEnd() {
    if (videoEnded) return;
    videoEnded = true;
    try { document.dispatchEvent(new CustomEvent('gl:webinar-ended')); } catch (e) {}
  }
  function emitLen(sec) {
    if (lenSent || !(sec > 0)) return;
    lenSent = true;
    try { document.dispatchEvent(new CustomEvent('gl:webinar-videolen', { detail: { sec: sec } })); } catch (e) {}
  }

  // ── Gewaehlte Anmeldezeit (ISO 'YYYY-MM-DDTHH:MM:SS') als Date oder null ─
  function regStartDate() {
    var iso = D.regStart;
    if (!iso || typeof iso !== 'string') return null;
    var m = iso.match(/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})$/);
    if (!m) return null;
    // Als lokale Zeit interpretieren (Server liefert Europe/Berlin).
    var dt = new Date(+m[1], +m[2] - 1, +m[3], +m[4], +m[5], +m[6], 0);
    return isNaN(dt.getTime()) ? null : dt;
  }

  // ── Slot-Zeiten je Wochentag aufloesen (neu: slots{}, alt: times[]+days[]) ─
  function timesForDay(dayKey) {
    var s = D.schedule || {};
    if (s.slots && s.slots[dayKey] && s.slots[dayKey].length) return s.slots[dayKey];
    // Abwaertskompatibel: globale times[] gelten fuer alle days[]
    if (s.times && s.times.length && s.days && s.days.indexOf(dayKey) !== -1) return s.times;
    return [];
  }
  function hasAnySlots() {
    var s = D.schedule || {};
    if (s.slots) { for (var k in s.slots) { if (s.slots[k] && s.slots[k].length) return true; } }
    return !!(s.times && s.times.length && s.days && s.days.length);
  }

  // ── v1.7: naechster JIT-Start ("Jetzt gleich", Raster = interval Min) ──
  //   Spiegelt WebinarEmbedController::nextJitStart(). 30 s Mindestvorlauf,
  //   damit der Countdown nicht bei 00:00:02 aufschlaegt.
  function jitNext() {
    var s = D.schedule || {};
    if (!s.jit || !s.jit.enabled) return null;
    var iv = Math.max(5, parseInt(s.jit.interval, 10) || 15);
    var now = new Date();
    var n = new Date(now.getTime()); n.setSeconds(0, 0);
    var guard = 0;
    do {
      var add = iv - (n.getMinutes() % iv);
      if (add <= 0) add = iv;
      n = new Date(n.getTime() + add * 60000);
      guard++;
    } while ((n.getTime() - now.getTime()) < 30000 && guard < 20);
    return n;
  }

  // ── Schedule: naechsten/aktuellen Slot finden ───────────────────
  function slotInfo() {
    if (D.mode !== 'live') {
      return { live: true, offset: 0, synced: false };
    }

    // 1) Individuell gebuchte Startzeit hat Vorrang (JIT oder fester Slot).
    var rs = regStartDate();
    if (rs) {
      var now0 = Date.now();
      var startMs = rs.getTime();
      var endMs = startMs + durSec * 1000;
      if (now0 < startMs) return { live: false, start: rs };
      if (now0 < endMs)  return { live: true, offset: Math.floor((now0 - startMs) / 1000), synced: true };
      // Webinar bereits vorbei → unten auf Schedule-Slots zurueckfallen.
    }

    // 2) Schedule-basierte Slot-Suche (Fallback / kein regStart).
    var jit = jitNext();
    if (!hasAnySlots()) {
      return jit ? { live: false, start: jit } : { live: true, offset: 0, synced: false };
    }
    var now = new Date(), best = null;
    for (var d = 0; d < 8; d++) {
      var chk = new Date(now.getTime() + d * 86400000);
      var key = Object.keys(DAY).find(function (k) { return DAY[k] === chk.getDay(); });
      if (!key) continue;
      var times = timesForDay(key);
      for (var i = 0; i < times.length; i++) {
        var p = String(times[i]).split(':');
        var slot = new Date(chk); slot.setHours(+p[0], +p[1], 0, 0);
        var end = new Date(slot.getTime() + durSec * 1000);
        if (now >= slot && now < end) return { live: true, offset: Math.floor((now - slot) / 1000), synced: true };
        if (slot > now && (!best || slot < best)) best = slot;
      }
    }
    // v1.7: JIT-Start beruecksichtigen — der fruehere Termin gewinnt.
    if (jit && (!best || jit < best)) best = jit;
    return best ? { live: false, start: best } : { live: true, offset: 0, synced: false };
  }

  // ── Countdown bis naechster Slot ────────────────────────────────
  function runCountdown(start) {
    if (join) join.style.display = 'none';
    var wrap = document.getElementById('glVideoWrap');
    [].forEach.call(wrap.querySelectorAll('iframe,video'), function (el) { el.style.visibility = 'hidden'; });
    startSlideshow();
    startWaitingChat(start);
    if (cdOverlay) cdOverlay.style.display = 'flex';
    var iv = setInterval(function () {
      var diff = Math.max(0, Math.floor((start.getTime() - Date.now()) / 1000));
      var h = Math.floor(diff / 3600), m = Math.floor((diff % 3600) / 60), s = diff % 60;
      if (cdClock) cdClock.textContent = pad(h) + ':' + pad(m) + ':' + pad(s);
      if (diff <= 0) { clearInterval(iv); location.reload(); }
    }, 1000);
  }
  function pad(n) { return String(n).padStart(2, '0'); }

  // ── Warteraum-Slideshow ─────────────────────────────────────────
  function startSlideshow() {
    var box = document.getElementById('glSlides');
    if (!box || !D.slides || !D.slides.length) return;
    box.classList.add('on');
    box.innerHTML = '';
    var els = D.slides.map(function (url, i) {
      var d = document.createElement('div');
      d.className = 'gl-wr-slide' + (i === 0 ? ' active' : '');
      d.style.backgroundImage = 'url("' + url.replace(/"/g, '') + '")';
      box.appendChild(d);
      return d;
    });
    if (els.length < 2) return;
    var idx = 0;
    setInterval(function () {
      els[idx].classList.remove('active');
      idx = (idx + 1) % els.length;
      els[idx].classList.add('active');
    }, 5000);
  }

  // ── Fake-Chat im Warteraum (negative show_at_second) ────────────
  var waitingChatStarted = false;
  function startWaitingChat(start) {
    if (waitingChatStarted || !D.fakeChats) return;
    waitingChatStarted = true;
    var pre = D.fakeChats.filter(function (c) { return c.at < 0; });
    if (!pre.length) return;
    pre.sort(function (a, b) { return a.at - b.at; });
    var startMs = start.getTime();
    var now = Date.now();
    var earliestLeadMs = Math.abs(pre[0].at) * 1000;
    var untilStart = startMs - now;
    if (untilStart > earliestLeadMs + 5000) {
      var span = Math.min(earliestLeadMs, 180000);
      var n = pre.length;
      pre.forEach(function (c, i) {
        var delay = Math.round((i + 1) / (n + 1) * span);
        setTimeout(function () { addMsg(c.name, c.message, ''); }, delay);
      });
      return;
    }
    pre.forEach(function (c) {
      var showAt = startMs + (c.at * 1000);
      var delay = showAt - Date.now();
      if (delay < 0) { addMsg(c.name, c.message, ''); return; }
      setTimeout(function () { addMsg(c.name, c.message, ''); }, delay);
    });
  }

  // ── Player starten ab offset ────────────────────────────────────
  function startPlayback(offset, synced) {
    started = true;
    playStartMs = Date.now();
    roomOffset = offset || 0; // v1.9
    if (cdOverlay) cdOverlay.style.display = 'none';
    var sl = document.getElementById('glSlides'); if (sl) sl.classList.remove('on');
    var wrap = document.getElementById('glVideoWrap');
    if (wrap) [].forEach.call(wrap.querySelectorAll('iframe,video'), function (el) { el.style.visibility = 'visible'; });
    if (D.videoType === 'mp4') {
      // v1.8: echte Laenge + echtes Ende melden.
      if (video.duration > 0) emitLen(video.duration);
      video.addEventListener('loadedmetadata', function () { emitLen(video.duration); });
      video.addEventListener('ended', emitEnd);
      try { if (synced) video.currentTime = offset; video.play(); } catch (e) {}
      if (D.mode === 'live' && synced) {
        video.addEventListener('seeking', function () {
          if (videoEnded) return; // v1.8: nach dem Ende nicht zurueckspringen
          var inf = slotInfo();
          if (!inf.synced) return;
          var t = inf.offset || 0;
          if (Math.abs(video.currentTime - t) > 30) video.currentTime = t;
        });
      }
    } else if (D.videoType === 'youtube' && ytPlayer && ytPlayer.seekTo) {
      try { if (synced && offset > 0) ytPlayer.seekTo(offset, true); ytPlayer.playVideo(); } catch (e) {}
    } else {
      // bunny/vimeo iframe: autoplay laeuft frei.
    }
    scheduleFakeChats(offset);
    scheduleCta(offset);
  }

  // ── Start-Logik (unabhaengig vom Player-Ready) ──────────────────
  var startInitDone = false;
  function initStart() {
    if (startInitDone) return;
    startInitDone = true;
    var info = slotInfo();
    if (!info.live) { runCountdown(info.start); return; }
    if (join) {
      join.addEventListener('click', function () { join.style.display = 'none'; startPlayback(info.offset || 0, !!info.synced); });
    } else {
      startPlayback(info.offset || 0, !!info.synced);
    }
  }

  // ── YouTube IFrame-API ──────────────────────────────────────────
  if (D.videoType === 'youtube' && video) {
    var ytId = video.getAttribute('data-yt');
    var tag = document.createElement('script'); tag.src = 'https://www.youtube.com/iframe_api';
    document.head.appendChild(tag);
    window.onYouTubeIframeAPIReady = function () {
      try {
        ytPlayer = new YT.Player('glVideo', {
          videoId: ytId,
          playerVars: { autoplay: 0, controls: 0, modestbranding: 1, rel: 0, disablekb: 1, fs: 0, iv_load_policy: 3, playsinline: 1 },
          events: { onReady: initStart, onStateChange: ytGuard }
        });
      } catch (e) { initStart(); }
    };
    setTimeout(initStart, 4000);
    function ytGuard(ev) {
      // v1.8: Ende zuerst — unabhaengig von Modus und Guard-Bedingungen.
      if (ev.data === YT.PlayerState.ENDED) { emitEnd(); return; }
      if (D.mode !== 'live' || !started || videoEnded) return;
      if (ev.data === YT.PlayerState.PAUSED && ytPlayer.playVideo) ytPlayer.playVideo();
    }
    // v1.8: echte Videolaenge einmalig melden, sobald die API sie kennt.
    setInterval(function () {
      if (lenSent || !ytPlayer || !ytPlayer.getDuration) return;
      try { emitLen(ytPlayer.getDuration()); } catch (e) {}
    }, 3000);
    setInterval(function () {
      if (D.mode !== 'live' || !started || videoEnded) return;
      if (!ytPlayer || !ytPlayer.getCurrentTime) return;
      if (Date.now() - playStartMs < 12000) return;
      var inf = slotInfo();
      if (!inf.synced) return;
      var want = inf.offset || 0, is = ytPlayer.getCurrentTime();
      // v1.8: Nie hinter das Videoende springen — genau das erzeugte den
      // Neustart bei Slot-Dauer > Videolaenge.
      var dur = 0;
      try { dur = ytPlayer.getDuration ? ytPlayer.getDuration() : 0; } catch (e) {}
      if (dur > 0 && want >= dur - 2) { emitEnd(); return; }
      if (Math.abs(is - want) > 30) ytPlayer.seekTo(want, true);
    }, 5000);
  } else {
    initStart();
  }

  // ── Viewer-Counter (v1.9: Kurve statt fixem Startwert) ──────────
  //   90 → 201 (Minute 50), Plateau bis Pitch, Minute 56 Abgang -10,
  //   danach langsames Ausduennen. Basis nur noch Ein/Aus-Schalter.
  (function () {
    var el = document.getElementById('glViewerCount');
    if (!el) return;
    var base = (D.viewers && D.viewers.base) || 0;
    if (base <= 0) { if (el.parentElement) el.parentElement.style.display = 'none'; return; }

    var V_START = 90;    // Minute 0
    var V_PEAK  = 201;   // Hoechststand
    var T_PEAK  = 3000;  // Minute 50 → Peak erreicht
    var T_PITCH = 3360;  // Minute 56 → Pitch
    var DIP     = 10;    // Abgang beim Pitch
    var DIP_DUR = 180;   // ueber 3 Minuten verteilt
    var shown   = V_START;

    function elapsed() {
      if (!started || !playStartMs) return 0;
      return roomOffset + (Date.now() - playStartMs) / 1000;
    }
    function target(t) {
      if (t <= 0) return V_START;
      if (t < T_PEAK) {
        var p = t / T_PEAK;
        return V_START + (V_PEAK - V_START) * (1 - Math.pow(1 - p, 1.8));
      }
      if (t < T_PITCH) return V_PEAK;
      var v = V_PEAK - DIP * Math.min(1, (t - T_PITCH) / DIP_DUR);
      if (t > T_PITCH + DIP_DUR) v -= Math.min(15, (t - T_PITCH - DIP_DUR) / 90);
      return v;
    }
    function tick() {
      shown += (target(elapsed()) - shown) * 0.5;
      var out = Math.round(shown) + (Math.floor(Math.random() * 3) - 1);
      if (out > V_PEAK) out = V_PEAK;
      if (out < 1) out = 1;
      el.textContent = out;
    }
    tick();
    setInterval(tick, 7000);
  })();

  // ── Chat: Toggle (ein-/ausklappbar) ─────────────────────────────
  var chat = document.getElementById('glChat');
  var toggle = document.getElementById('glChatToggle');
  var closeBtn = document.getElementById('glChatClose');
  var msgs = document.getElementById('glMsgs');
  function openChat() { if (!chat) return; chat.classList.remove('collapsed'); chat.classList.add('open'); }
  function closeChat() { if (!chat) return; chat.classList.add('collapsed'); chat.classList.remove('open'); }
  if (toggle) toggle.addEventListener('click', function () {
    if (chat.classList.contains('collapsed')) openChat(); else closeChat();
  });
  if (closeBtn) closeBtn.addEventListener('click', closeChat);
  if (window.innerWidth > 860 && chat) chat.classList.remove('collapsed');

  function addMsg(name, text, kind) {
    if (!msgs) return;
    var d = document.createElement('div');
    d.className = 'gl-wr-msg' + (kind === 'me' ? ' me' : '');
    d.innerHTML = '<span class="nm">' + esc(name) + '</span><span class="tx">' + esc(text) + '</span>';
    msgs.appendChild(d);
    msgs.scrollTop = msgs.scrollHeight;
  }
  function esc(s) { var p = document.createElement('span'); p.textContent = s; return p.innerHTML; }

  // ── Fake-Chats zeitgesteuert (nur Start +) ──────────────────────
  function scheduleFakeChats(offset) {
    if (!D.fakeChats || !msgs) return;
    D.fakeChats.forEach(function (c) {
      if (c.at < 0) return;
      var delay = (c.at - offset) * 1000;
      if (delay < -5000) return;
      if (delay < 0) { addMsg(c.name, c.message, ''); return; }
      setTimeout(function () { addMsg(c.name, c.message, ''); }, delay);
    });
  }

  // ── Chat senden: Nachricht nur anzeigen + serverseitig loggen ───
  //   Keine KI-Antwort. Client-Rate-Limit gegen Doppel-Sends.
  var input = document.getElementById('glChatInput');
  var send = document.getElementById('glChatSend');
  var lastSentMs = 0;
  var RATE_MS = 3000; // min. 3s zwischen Nachrichten
  function sendMsg() {
    if (!input) return;
    var txt = input.value.trim();
    if (!txt) return;
    var since = Date.now() - lastSentMs;
    if (since < RATE_MS) return; // still: kein Spam-Hinweis noetig
    lastSentMs = Date.now();
    addMsg(D.regName || 'Du', txt, 'me');
    input.value = '';
    // Fire-and-forget: Nachricht loggen. Fehler werden ignoriert, die
    // Nachricht steht lokal bereits im Chat.
    try {
      fetch('/api/v1/webinar-chat/' + D.webinarId, {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ message: txt, name: D.regName || '' }),
        keepalive: true
      }).catch(function () {});
    } catch (e) {}
  }
  if (send) send.addEventListener('click', sendMsg);
  if (input) input.addEventListener('keydown', function (e) { if (e.key === 'Enter') sendMsg(); });

  // ── CTA-Einblendung bei Timestamp ───────────────────────────────
  function scheduleCta(offset) {
    var cta = document.getElementById('glCta');
    if (!cta || !D.cta) return;
    var delay = (D.cta.sec - offset) * 1000;
    function show() {
      cta.style.display = 'block';
      if (D.cta.expires > 0) startCtaExpiry(D.cta.expires);
    }
    if (delay <= 0) show(); else setTimeout(show, delay);
  }
  function startCtaExpiry(sec) {
    var el = document.getElementById('glCtaExp');
    if (!el) return;
    var left = sec;
    var iv = setInterval(function () {
      var m = Math.floor(left / 60), s = left % 60;
      el.textContent = '⏳ Angebot endet in ' + m + ':' + pad(s);
      if (--left < 0) { clearInterval(iv); el.textContent = '⏳ Angebot abgelaufen'; }
    }, 1000);
  }
})();
