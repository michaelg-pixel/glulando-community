/**
 * glulando — Video Watch Heartbeat v1.0
 *
 * Erfasst tatsaechlich angesehene Bunny-Stream-Sekunden im Kurs-Player und
 * meldet sie alle 15s an POST /api/v1/video/heartbeat. Dient der Schaetzung
 * des Bunny-Traffics pro Tenant (SuperAdmin-Kostenuebersicht).
 *
 * Funktionsweise:
 *  - Beobachtet den DOM auf Bunny-iframes (iframe.mediadelivery.net/embed/...).
 *  - Bindet Bunnys Player.js an den iframe und liest die abgespielte Zeit.
 *  - Sendet nur das DELTA der real abgespielten Sekunden (kein Doppelzaehlen
 *    bei Pause/Seek), gedeckelt auf das Intervall.
 *
 * Additiv, fail-silent. Beeinflusst die Wiedergabe nicht.
 */

(function () {
  'use strict';

  var PLAYERJS_SRC = 'https://assets.mediadelivery.net/playerjs/player-0.1.0.min.js';
  var INTERVAL_MS = 15000;
  var tracked = new WeakSet();
  var playerjsLoading = false;
  var playerjsReady = (typeof window.playerjs !== 'undefined');

  function loadPlayerJs(cb) {
    if (playerjsReady) { cb(); return; }
    if (playerjsLoading) {
      var t = setInterval(function () {
        if (typeof window.playerjs !== 'undefined') {
          clearInterval(t); playerjsReady = true; cb();
        }
      }, 200);
      return;
    }
    playerjsLoading = true;
    var s = document.createElement('script');
    s.src = PLAYERJS_SRC;
    s.async = true;
    s.onload = function () { playerjsReady = true; cb(); };
    s.onerror = function () { /* fail-silent: kein Tracking, Player laeuft normal */ };
    document.head.appendChild(s);
  }

  function currentCourseId() {
    // Player-Route ist /courses/:slug/learn — course_id liegt nicht im Pfad.
    // Wir lesen sie aus einem optionalen data-Attribut, sonst null (Backend
    // faellt dann auf die Community-Mitgliedschaft zurueck).
    var el = document.querySelector('[data-course-id]');
    if (el) {
      var v = parseInt(el.getAttribute('data-course-id'), 10);
      if (!isNaN(v) && v > 0) return v;
    }
    return null;
  }

  function videoGuidFromSrc(src) {
    // .../embed/{libraryId}/{videoGuid}[?...]
    var m = (src || '').match(/\/embed\/\d+\/([0-9a-fA-F-]+)/);
    return m ? m[1] : null;
  }

  function authHeaders() {
    var h = { 'Content-Type': 'application/json' };
    try {
      if (typeof State !== 'undefined' && State.token) {
        h['Authorization'] = 'Bearer ' + State.token;
      }
    } catch (e) {}
    return h;
  }

  function sendBeat(videoId, delta) {
    if (!videoId || delta <= 0) return;
    var base = (typeof API !== 'undefined' && API.base) ? API.base : '/api/v1';
    try {
      fetch(base + '/video/heartbeat', {
        method: 'POST',
        headers: authHeaders(),
        credentials: 'include',
        body: JSON.stringify({
          video_id: videoId,
          course_id: currentCourseId(),
          delta_seconds: Math.round(delta)
        })
      }).catch(function () {});
    } catch (e) {}
  }

  function attach(iframe) {
    if (tracked.has(iframe)) return;
    var videoId = videoGuidFromSrc(iframe.getAttribute('src'));
    if (!videoId) return;
    tracked.add(iframe);

    loadPlayerJs(function () {
      var player;
      try { player = new window.playerjs.Player(iframe); } catch (e) { return; }

      var lastTime = 0;      // zuletzt gemeldete Abspielposition (Sek.)
      var accrued = 0;       // noch nicht gemeldete Sekunden
      var timer = null;

      player.on('ready', function () {
        try {
          player.on('timeupdate', function (data) {
            var t = (data && typeof data.seconds === 'number') ? data.seconds : 0;
            var diff = t - lastTime;
            // Nur vorwaerts laufende, plausible Zuwaechse zaehlen (kein Seek/Rewind).
            if (diff > 0 && diff < 5) { accrued += diff; }
            lastTime = t;
          });
        } catch (e) {}

        timer = setInterval(function () {
          if (accrued > 0) {
            // Deckeln auf Intervalllaenge + kleiner Puffer.
            var d = Math.min(accrued, (INTERVAL_MS / 1000) + 2);
            sendBeat(videoId, d);
            accrued = 0;
          }
        }, INTERVAL_MS);
      });

      // Aufraeumen, wenn der iframe aus dem DOM verschwindet (SPA-Navigation).
      var cleanup = setInterval(function () {
        if (!document.body.contains(iframe)) {
          if (accrued > 0) { sendBeat(videoId, Math.min(accrued, INTERVAL_MS / 1000 + 2)); }
          if (timer) clearInterval(timer);
          clearInterval(cleanup);
          tracked.delete(iframe);
        }
      }, 5000);
    });
  }

  function scan() {
    var iframes = document.querySelectorAll('iframe[src*="iframe.mediadelivery.net/embed/"]');
    for (var i = 0; i < iframes.length; i++) { attach(iframes[i]); }
  }

  // Initialer Scan + Beobachtung von DOM-Aenderungen (Player re-rendert).
  function init() {
    scan();
    try {
      var obs = new MutationObserver(function () { scan(); });
      obs.observe(document.body, { childList: true, subtree: true });
    } catch (e) {}
    // Letzter Beat beim Verlassen der Seite.
    window.addEventListener('pagehide', scan, { once: false });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
