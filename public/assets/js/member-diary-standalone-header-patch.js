/**
 * member-diary-standalone-header-patch.js v1.0 (21.07.2026)
 *
 * Problem: Beim Oeffnen von /diary als eigenstaendige Route (z.B. via
 * Widget-CTA href="/diary") rendert member-diary.js nur den nackten
 * Tagebuch-Inhalt in den Content-Bereich — OHNE Kopfzeile mit
 * Zurueck-Button. Neue Member landen so auf einer Seite ohne Weg zurueck.
 *
 * Fix: Sobald der Tagebuch-Wrap (.gl-dy-wrap) OHNE bereits vorhandenen
 * wa-back-Header gerendert ist, wird EINMALIG eine schlanke Kopfzeile mit
 * Zurueck-Button davor eingefuegt. Der Space-Weg (member-diary-space-card.js)
 * hat bereits einen wa-back-Header -> dort greift der Patch NICHT.
 *
 * Zurueck-Logik: history.back() wenn moeglich, sonst Router -> /dashboard.
 * Additiv, kein Eingriff in member-diary.js. Kein MutationObserver auf
 * document.body (CPU!) — leichter 700ms-Poll mit Guard.
 */
(function () {
  'use strict';

  var HEAD_ID = 'gl-dy-standalone-head';

  function injectCSS() {
    if (document.getElementById('gl-dy-sah-css')) return;
    var s = document.createElement('style');
    s.id = 'gl-dy-sah-css';
    s.textContent =
      '#' + HEAD_ID + '{display:flex;align-items:center;gap:10px;max-width:640px;' +
      'margin:0 auto 4px;padding:12px 16px 0}' +
      '#' + HEAD_ID + ' .gl-dy-sah-back{display:flex;align-items:center;justify-content:center;' +
      'width:40px;height:40px;min-width:40px;border:1px solid #e2e8f0;background:#fff;' +
      'border-radius:12px;font-size:20px;line-height:1;color:#334155;cursor:pointer;' +
      'font-family:inherit;padding:0}' +
      '#' + HEAD_ID + ' .gl-dy-sah-back:active{background:#f1f5f9}' +
      '#' + HEAD_ID + ' .gl-dy-sah-title{font-size:15px;font-weight:800;color:#0f172a}' +
      '@media(max-width:480px){#' + HEAD_ID + '{padding:10px 12px 0}}';
    document.head.appendChild(s);
  }

  function goBack() {
    try {
      if (window.history && window.history.length > 1) {
        window.history.back();
        return;
      }
    } catch (e) {}
    if (typeof Router !== 'undefined' && Router.go) Router.go('/dashboard');
    else window.location.hash = '#/dashboard';
  }

  function hasWaHeader(wrap) {
    // Im Space-Weg sitzt der wa-back-Button im Container darueber (wa-ct-head).
    var ct = wrap.closest('#wa-ct') || wrap.closest('.wa-ct-body');
    if (ct && ct.querySelector && ct.querySelector('.wa-back')) return true;
    // Bereits von diesem Patch eingefuegt?
    var prev = wrap.previousElementSibling;
    return !!(prev && prev.id === HEAD_ID);
  }

  function tick() {
    // Nur auf der /diary-Route aktiv werden
    var path = (window.location.pathname || '') + (window.location.hash || '');
    if (path.indexOf('/diary') === -1) return;

    var wrap = document.querySelector('.gl-dy-wrap');
    if (!wrap) return;
    if (hasWaHeader(wrap)) return;

    injectCSS();
    var head = document.createElement('div');
    head.id = HEAD_ID;
    head.innerHTML =
      '<button class="gl-dy-sah-back" type="button" aria-label="Zur\u00fcck">\u2190</button>' +
      '<span class="gl-dy-sah-title">Erfolgs-Tagebuch</span>';
    wrap.parentNode.insertBefore(head, wrap);
    var btn = head.querySelector('.gl-dy-sah-back');
    if (btn) btn.addEventListener('click', goBack);
  }

  setInterval(function () {
    try { tick(); } catch (e) {}
  }, 700);
})();
