/**
 * gl-view-tracker.js v1.0
 *
 * Meldet an POST /track/view, welchen Space / Kurs / welches Tool der Member
 * gerade ansieht. Datenbasis fuer die BehavioralEngine-Regel
 * "mehrfach angesehen, nicht gekauft".
 *
 * Erfassung:
 *  A) Space  -> delegierter Klick auf .wa-it[data-id="sp-NN"] (WA-Shell)
 *  B) Kurs   -> URL-Polling auf /courses/{id} bzw. /kurs/{id}
 *  C) Tool   -> URL-Polling auf /tool/{id}
 *
 * Bewusst KEIN MutationObserver auf document.body (CPU-Freeze-Risiko),
 * stattdessen setInterval mit Guard-Flag (approved pattern).
 *
 * Sparsam by design:
 *  - nur wenn Auth-Token vorhanden (kein 401-Spam fuer Gaeste)
 *  - lokaler Dedupe: gleiches Ziel max. 1x pro 5 Min pro Tab
 *  - Backend drosselt zusaetzlich (MIN_GAP_SECONDS + MAX_PER_DAY)
 *  - fail-silent, blockiert nie die App
 */
(function () {
  'use strict';

  if (typeof API === 'undefined' || !API || typeof API.post !== 'function') return;

  var POLL_MS = 2000;
  var DEDUPE_MS = 300000; // 5 Min
  var _sent = {};         // "course:126" -> timestamp
  var _busy = false;
  var _lastPath = '';

  function hasAuth() {
    try {
      for (var i = 0; i < localStorage.length; i++) {
        var k = localStorage.key(i);
        if (!k || !/token/i.test(k)) continue;
        var v = localStorage.getItem(k);
        if (v && v.length > 20) return true;
      }
    } catch (_) {}
    return false;
  }

  async function send(type, id) {
    if (_busy) return;
    if (!id || id <= 0) return;
    if (!hasAuth()) return;

    var key = type + ':' + id;
    var now = Date.now();
    if (_sent[key] && now - _sent[key] < DEDUPE_MS) return;
    _sent[key] = now;

    _busy = true;
    try {
      await API.post('/track/view', { target_type: type, target_id: id });
    } catch (_) {
      /* still: Tracking darf nie stoeren */
    }
    _busy = false;
  }

  /* ---------- A) Space-Klicks in der WA-Shell ---------- */

  document.addEventListener('click', function (e) {
    try {
      var t = e.target;
      if (!t || !t.closest) return;
      var item = t.closest('.wa-it[data-id^="sp-"]');
      if (!item) return;
      var raw = item.getAttribute('data-id') || '';
      var m = raw.match(/^sp-(\d+)$/);
      if (m) send('space', parseInt(m[1], 10));
    } catch (_) {}
  }, true);

  /* ---------- B/C) Kurs- und Tool-URLs ---------- */

  function checkPath() {
    var p;
    try { p = location.pathname || ''; } catch (_) { return; }
    if (p === _lastPath) return;
    _lastPath = p;

    var m = p.match(/^\/(?:courses|course|kurs|kurse)\/(\d+)/);
    if (m) { send('course', parseInt(m[1], 10)); return; }

    m = p.match(/^\/tool\/(\d+)/);
    if (m) { send('tool', parseInt(m[1], 10)); return; }
  }

  // Erster Check kurz nach Boot (Token/Session ist dann sicher da)
  setTimeout(checkPath, 3000);

  setInterval(function () {
    if (document.hidden) return;
    checkPath();
  }, POLL_MS);

  // Tab-Rueckkehr -> sofort pruefen
  document.addEventListener('visibilitychange', function () {
    if (!document.hidden) checkPath();
  });
})();
