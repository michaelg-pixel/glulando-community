/**
 * glulando.de — Webinar-Room v1.3
 * v1.3 25.06.2026: Fix YouTube-3-Sek-Schleife. Bei JIT-only/ohne feste Slot-
 *      Zeiten gibt es keinen echten Live-Offset → Video laeuft FREI durch
 *      (kein Resync, kein seekTo). Live-Sync-Timer nur bei echtem Slot-Start.
 *      Resync-Schwelle 4s→30s. Anlaufzeit 12s vor erstem Sync.
 * v1.2 25.06.2026: YouTube-Fallback initStart nach 4s; Warteraum-Chats gestaffelt.
 * v1.1 25.06.2026: Warteraum-Slideshow, Wartemusik, Pre-Start-Chat.
 * Live-Sync (Schedule-basiert, Seek-Block), Fake-Chat-Timing, KI-Q&A,
 * Viewer-Counter, CTA-Einblendung, Join-Overlay (iOS-Autoplay-Fix).
 * YouTube ueber IFrame-API (Position-Sync + Logo-Klick-Schutz via Overlay).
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

  // ── Schedule: naechsten/aktuellen Slot finden ───────────────────
  // Liefert:
  //   { live:true, offset:N, synced:true }  → echter Slot laeuft, Position-Sync aktiv
  //   { live:false, start:Date }            → Warteraum bis Slot-Start
  //   { live:true, offset:0, synced:false } → kein echter Slot (JIT-only / replay /
  //                                            kein Schedule) → Video laeuft FREI durch
  function slotInfo() {
    var hasTimes = D.schedule && D.schedule.times && D.schedule.times.length > 0
                && D.schedule.days && D.schedule.days.length > 0;
    if (D.mode !== 'live' || !hasTimes) {
      return { live: true, offset: 0, synced: false };
    }
    var now = new Date(), best = null;
    for (var d = 0; d < 8; d++) {
      var chk = new Date(now.getTime() + d * 86400000);
      var key = Object.keys(DAY).find(function (k) { return DAY[k] === chk.getDay(); });
      if (!key || D.schedule.days.indexOf(key) === -1) continue;
      for (var i = 0; i < D.schedule.times.length; i++) {
        var p = D.schedule.times[i].split(':');
        var slot = new Date(chk); slot.setHours(+p[0], +p[1], 0, 0);
        var end = new Date(slot.getTime() + durSec * 1000);
        if (now >= slot && now < end) return { live: true, offset: Math.floor((now - slot) / 1000), synced: true };
        if (slot > now && (!best || slot < best)) best = slot;
      }
    }
    return best ? { live: false, start: best } : { live: true, offset: 0, synced: false };
  }

  // ── Countdown bis naechster Slot ────────────────────────────────
  function runCountdown(start) {
    if (join) join.style.display = 'none';
    var wrap = document.getElementById('glVideoWrap');
    [].forEach.call(wrap.querySelectorAll('iframe,video'), function (el) { el.style.visibility = 'hidden'; });
    startSlideshow();
    startWaitingChat(start);
    if (cdOverlay) {
      cdOverlay.style.display = 'flex';
      // Musik braucht User-Geste: Klick aufs Overlay aktiviert Ton.
      if (D.music) {
        cdOverlay.style.cursor = 'pointer';
        cdOverlay.addEventListener('click', armMusic, { once: true });
        var hint = cdOverlay.querySelector('.gl-wr-cdhint');
        if (!hint) {
          hint = document.createElement('div');
          hint.className = 'sub gl-wr-cdhint';
          hint.textContent = '🔊 Tippe für Wartemusik';
          cdOverlay.appendChild(hint);
        }
      }
    }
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

  // ── Wartemusik (startet erst nach User-Geste) ───────────────────
  var musicEl = document.getElementById('glMusic');
  var musicArmed = false;
  function armMusic() {
    if (!D.music || !musicEl || musicArmed) return;
    musicArmed = true;
    musicEl.src = D.music;
    musicEl.volume = 0.35;
    musicEl.play().then(function () {
      var ind = document.getElementById('glMusicInd');
      if (ind) ind.classList.add('on');
    }).catch(function () {});
  }
  function fadeOutMusic() {
    if (!musicEl || !musicArmed) return;
    var v = musicEl.volume;
    var iv = setInterval(function () {
      v -= 0.05;
      if (v <= 0) { clearInterval(iv); musicEl.pause(); var ind = document.getElementById('glMusicInd'); if (ind) ind.classList.remove('on'); }
      else { musicEl.volume = Math.max(0, v); }
    }, 120);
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
    if (cdOverlay) cdOverlay.style.display = 'none';
    var sl = document.getElementById('glSlides'); if (sl) sl.classList.remove('on');
    fadeOutMusic();
    var wrap = document.getElementById('glVideoWrap');
    if (wrap) [].forEach.call(wrap.querySelectorAll('iframe,video'), function (el) { el.style.visibility = 'visible'; });
    if (D.videoType === 'mp4') {
      try { if (synced) video.currentTime = offset; video.play(); } catch (e) {}
      // Seek-Sperre nur bei echtem Slot-Sync (sonst darf frei gespult werden)
      if (D.mode === 'live' && synced) {
        video.addEventListener('seeking', function () {
          var inf = slotInfo();
          if (!inf.synced) return;
          var t = inf.offset || 0;
          if (Math.abs(video.currentTime - t) > 30) video.currentTime = t;
        });
      }
    } else if (D.videoType === 'youtube' && ytPlayer && ytPlayer.seekTo) {
      // Nur bei echtem Slot-Sync auf Offset springen; sonst Video von vorne frei laufen lassen.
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
    // Fallback: Wenn die YT-API/Embedding nicht laedt, trotzdem starten.
    setTimeout(initStart, 4000);
    // Pausen-Sperre (Video soll im Live-Modus nicht angehalten werden)
    function ytGuard(ev) {
      if (D.mode !== 'live' || !started) return;
      if (ev.data === YT.PlayerState.PAUSED && ytPlayer.playVideo) ytPlayer.playVideo();
    }
    // Position-Resync NUR bei echtem Slot-Sync, mit Anlaufzeit + grosser Schwelle.
    // (Verhindert die 3-Sek-Schleife bei JIT-only/ohne feste Zeiten.)
    setInterval(function () {
      if (D.mode !== 'live' || !started || !ytPlayer || !ytPlayer.getCurrentTime) return;
      if (Date.now() - playStartMs < 12000) return; // 12s Anlaufzeit
      var inf = slotInfo();
      if (!inf.synced) return;                       // kein echter Slot → kein Resync
      var want = inf.offset || 0, is = ytPlayer.getCurrentTime();
      if (Math.abs(is - want) > 30) ytPlayer.seekTo(want, true);
    }, 5000);
  } else {
    initStart();
  }

  // ── Viewer-Counter (simuliert, leicht schwankend) ───────────────
  (function () {
    var el = document.getElementById('glViewerCount');
    if (!el) return;
    var base = (D.viewers && D.viewers.base) || 0;
    if (base <= 0) { el.parentElement.style.display = 'none'; return; }
    var c = base + Math.floor(Math.random() * 8);
    el.textContent = c;
    setInterval(function () {
      c += Math.floor(Math.random() * 3) - 1; if (c < 1) c = 1;
      el.textContent = c;
    }, 7000);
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
    var badge = kind === 'ai' ? '<span class="badge">🤖 KI</span>' : '';
    d.innerHTML = '<span class="nm">' + esc(name) + badge + '</span><span class="tx">' + esc(text) + '</span>';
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

  // ── KI-Chat senden ──────────────────────────────────────────────
  var input = document.getElementById('glChatInput');
  var send = document.getElementById('glChatSend');
  var typing = document.getElementById('glTyping');
  function sendMsg() {
    if (!input || !send) return;
    var txt = input.value.trim();
    if (!txt) return;
    addMsg(D.regName || 'Du', txt, 'me');
    input.value = ''; send.disabled = true;
    if (typing) typing.style.display = 'block';
    fetch('/api/v1/webinar-chat/' + D.webinarId, {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ message: txt, name: D.regName || '' })
    }).then(function (r) { return r.json(); }).then(function (res) {
      if (typing) typing.style.display = 'none';
      send.disabled = false;
      var reply = (res && res.data && res.data.reply) || (res && res.reply);
      var coach = (res && res.data && res.data.coach_name) || 'Coach';
      if (reply) setTimeout(function () { addMsg(coach, reply, 'ai'); }, 600);
    }).catch(function () {
      if (typing) typing.style.display = 'none';
      send.disabled = false;
    });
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
