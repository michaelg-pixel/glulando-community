/**
 * admin-autopost-window-guard.js v1.0 (2026-07-29)
 *
 * Verhindert ein invertiertes AutoPost-Zeitfenster ("Posten bis" <= "Posten ab").
 * URSACHE: cronAutoPost() prueft "if ($now < $tStart || $now > $tEnd) continue;".
 * Bei z.B. ab 09:00 / bis 06:00 war die Bedingung NIE erfuellt -> der komplette
 * Tag fiel aus, ohne Fehlermeldung im UI.
 *
 * Rein additiv: bindet sich nur an #ap-time / #ap-time-end auf
 * /admin/community-autopost. Kein MutationObserver (CPU), stattdessen ein
 * schlanker Interval-Poll mit dataset-Guard (Seite wird per SPA neu gerendert).
 * Mobil optimiert: nur ein kurzer Hinweis unter dem Feld + Toast.
 */
(function () {
  'use strict';

  var TICK = 700;

  function values(sel) {
    return Array.prototype.map.call(sel.options, function (o) { return o.value; });
  }

  // Korrigiert das Fenster. Rueckgabe: true, wenn korrigiert wurde.
  function fixWindow(startSel, endSel, silent) {
    var s = startSel.value, e = endSel.value;
    if (!s || !e) return false;
    if (e > s) return false; // gueltig (HH:MM ist lexikografisch sortierbar)

    var list = values(endSel), next = null;
    for (var i = 0; i < list.length; i++) {
      if (list[i] > s) { next = list[i]; break; }
    }
    if (next) {
      endSel.value = next;
    } else {
      // Start liegt bereits auf dem letzten Slot -> Start eine Stufe zurueck.
      var sl = values(startSel);
      if (sl.length > 1) {
        startSel.value = sl[sl.length - 2];
        endSel.value = sl[sl.length - 1];
      } else {
        return false;
      }
    }
    if (!silent && window.Toast && typeof Toast.error === 'function') {
      Toast.error('"Posten bis" muss nach "Posten ab" liegen \u2013 automatisch korrigiert.');
    }
    return true;
  }

  function addHint(endSel) {
    if (document.getElementById('gl-ap-win-hint')) return;
    var box = endSel.closest ? endSel.closest('.form-group') : null;
    if (!box) return;
    var d = document.createElement('div');
    d.id = 'gl-ap-win-hint';
    d.className = 'text-sm text-muted';
    d.style.cssText = 'margin-top:4px;font-size:12px;line-height:1.4';
    d.textContent = 'Muss nach "Posten ab" liegen.';
    box.appendChild(d);
  }

  function bind() {
    var s = document.getElementById('ap-time');
    var e = document.getElementById('ap-time-end');
    if (!s || !e) return;
    if (s.dataset.glWinGuard === '1') return;
    s.dataset.glWinGuard = '1';
    e.dataset.glWinGuard = '1';

    addHint(e);
    fixWindow(s, e, true); // bereits gespeicherte Fehleingabe still geradeziehen

    s.addEventListener('change', function () { fixWindow(s, e, false); });
    e.addEventListener('change', function () { fixWindow(s, e, false); });
  }

  setInterval(bind, TICK);
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bind);
  } else {
    bind();
  }
})();
