/**
 * booking-embed-frame.js v1.0 — laeuft NUR im Embed-Modus (/termin/{slug}?embed=1).
 * Meldet der einbettenden Seite (booking-embed.js) per postMessage:
 *   {gl:'bk', t:'h', h}  aktuelle Inhaltshoehe (auto-resize, auch kleiner)
 *   {gl:'bk', t:'ok', event, value, currency}  Buchung bestaetigt (.bk-ok sichtbar)
 * Keine personenbezogenen Daten in den Nachrichten. Kein MutationObserver.
 */
(function () {
  'use strict';
  if (window.__glBkEmbedFrame) return;
  window.__glBkEmbedFrame = true;
  if (window.parent === window) return;

  var cfg = window.GL_BK_EMBED || {};
  var lastH = 0, sent = false;

  function post(m) {
    m.gl = 'bk';
    try { window.parent.postMessage(m, '*'); } catch (e) { /* fail-silent */ }
  }

  setInterval(function () {
    var w = document.getElementById('gl-booking');
    if (w) {
      var h = Math.ceil(w.getBoundingClientRect().height) + 8;
      if (Math.abs(h - lastH) > 2) { lastH = h; post({ t: 'h', h: h }); }
    }
    if (!sent && document.querySelector('#bk-app .bk-ok')) {
      sent = true;
      post({
        t: 'ok',
        event: cfg.event || 'Schedule',
        value: Number(cfg.value) || 0,
        currency: cfg.currency || 'EUR'
      });
    }
  }, 400);
})();
