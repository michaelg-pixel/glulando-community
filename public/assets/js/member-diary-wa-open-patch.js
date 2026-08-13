/**
 * member-diary-wa-open-patch.js v1.1 (13.08.2026)
 *
 * v1.1: openDiaryInWa() wird als window.GlDiaryWaOpen exportiert, damit
 *   andere Module (Onboarding-Checkliste "Erste Schritte", Tour) das
 *   Tagebuch direkt in der WA-Shell oeffnen koennen, statt per
 *   Router.navigate('/diary') in den alten, kaputten Shell zu springen.
 *
 * Problem: /diary als eigene SPA-Route rendert im ALTEN Shell (leere/kaputte
 * Sidebar, keine Community-Navigation).
 *
 * Fix: Das Tagebuch oeffnet IMMER in der WhatsApp-Community-Shell:
 *  1) Direkter Aufruf von /diary -> Redirect auf /dashboard?openDiary=1
 *  2) Auf /dashboard mit ?openDiary=1 -> Tagebuch im #wa-ct rendern
 *     (analog member-diary-space-card.js, mit wa-back-Header)
 *  3) In-App-Klicks auf a[href="/diary"] (Widget-CTA) werden abgefangen,
 *     wenn die WA-Shell bereits offen ist -> direkt im wa-ct rendern.
 *
 * Additiv. Kein MutationObserver auf body. Phasen-Pattern wie
 * community-wa-open-space-from-url.js v2.0 (Race mit autoOpenCommunity).
 */
(function () {
  'use strict';

  // 1) Direktaufruf /diary -> Dashboard mit Marker
  if (location.pathname === '/diary') {
    location.replace('/dashboard?openDiary=1' + (location.hash || ''));
    return;
  }

  function clearParam() {
    try {
      var u = new URL(location.href);
      u.searchParams.delete('openDiary');
      history.replaceState({}, '', u.pathname + (u.search || '') + (u.hash || ''));
    } catch (e) {}
  }

  function openDiaryInWa() {
    var ct = document.getElementById('wa-ct');
    if (!ct) return false;
    var w = document.getElementById('wa-welcome');
    if (w) w.style.display = 'none';
    var shell = document.getElementById('wa-shell');
    if (shell) shell.classList.add('wa-show-ct');

    ct.innerHTML =
      '<div class="wa-ct-head"><button class="wa-back" id="gl-dywa-back">&#8592;</button>' +
      '<div class="wa-ct-head-av" style="border-radius:12px;background:#00a88418;font-size:22px;display:flex;align-items:center;justify-content:center">\uD83D\uDCD3</div>' +
      '<div class="wa-ct-head-info"><div class="wa-ct-head-name">Erfolgs-Tagebuch</div>' +
      '<div class="wa-ct-head-sub">T\u00e4glich reflektieren, Muster erkennen</div></div></div>' +
      '<div class="wa-ct-body wfc-scroll" id="gl-dywa-body" style="padding:0">' +
      '<div style="text-align:center;padding:40px;opacity:.45">Lade Tagebuch\u2026</div></div>';

    var back = document.getElementById('gl-dywa-back');
    if (back) back.addEventListener('click', function () {
      var sh = document.getElementById('wa-shell');
      if (sh) sh.classList.remove('wa-show-ct');
    });

    var body = document.getElementById('gl-dywa-body');
    var tries = 0;
    (function mount() {
      if (window.GlDiary && typeof window.GlDiary.render === 'function') {
        window.GlDiary.render(body);
      } else if (tries++ < 25) {
        setTimeout(mount, 120);
      } else if (body) {
        body.innerHTML = '<div style="text-align:center;padding:40px;opacity:.45">Tagebuch konnte nicht geladen werden.</div>';
      }
    })();
    return true;
  }

  // v1.1: fuer andere Module (Checkliste, Tour, Widgets)
  window.GlDiaryWaOpen = openDiaryInWa;

  // 3) Klicks auf /diary-Links abfangen, wenn WA-Shell vorhanden
  document.addEventListener('click', function (e) {
    var a = e.target && e.target.closest ? e.target.closest('a[href="/diary"]') : null;
    if (!a) return;
    if (!document.getElementById('wa-ct')) return; // keine WA-Shell -> normale Route
    e.preventDefault();
    e.stopPropagation();
    openDiaryInWa();
  }, true);

  // 2) /dashboard?openDiary=1 -> nach Boot rendern
  function hasMarker() {
    try { return new URLSearchParams(location.search).get('openDiary') === '1'; }
    catch (e) { return false; }
  }

  function waitForShell(cb) {
    var tries = 0;
    var iv = setInterval(function () {
      if (document.getElementById('wa-ct')) { clearInterval(iv); cb(); return; }
      if (++tries > 50) { clearInterval(iv); clearParam(); } // ~10s
    }, 200);
  }

  function waitForInitialOpen(cb) {
    // autoOpenCommunity setzt .wa-show-ct; sonst nach 2s trotzdem weiter
    var tries = 0;
    var iv = setInterval(function () {
      var shell = document.getElementById('wa-shell');
      if (shell && shell.classList.contains('wa-show-ct')) { clearInterval(iv); cb(); return; }
      if (++tries > 10) { clearInterval(iv); cb(); }
    }, 200);
  }

  function init() {
    if (location.pathname !== '/dashboard' || !hasMarker()) return;
    waitForShell(function () {
      waitForInitialOpen(function () {
        setTimeout(function () { openDiaryInWa(); clearParam(); }, 250);
      });
    });
  }

  if (document.readyState === 'complete') init();
  else window.addEventListener('load', init);
})();
