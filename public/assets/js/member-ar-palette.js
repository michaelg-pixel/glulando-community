/**
 * member-ar-palette.js v1.0 (25.08.2026)
 *
 * Elementeschiene links auf der Buehne. Zwei Gruppen: Ereigniselemente
 * (womit startet der Ablauf) und Aufgabenelemente (was passiert dann).
 * Beide sind einklappbar.
 *
 * ZWEI WEGE, EIN ELEMENT ZU SETZEN:
 *   Maus   — Kachel auf die Flaeche ziehen (HTML5-Drag, echte Ablageposition)
 *   Finger — Kachel antippen (markiert), dann auf die Flaeche tippen
 * Der zweite Weg ist kein Notbehelf: Ziehen ueber eine scrollende Flaeche
 * ist auf dem Telefon unzuverlaessig, Tippen nicht.
 *
 * EREIGNISELEMENTE ersetzen den vorhandenen Start, statt einen zweiten
 * anzulegen — mehr als ein Startpunkt ist im Modell nicht vorgesehen, und
 * eine Fehlermeldung waere hier nur im Weg.
 *
 * Kein MutationObserver.
 */
(function () {
  'use strict';

  var esc = function (s) {
    if (window.GLAutoresponder && window.GLAutoresponder.esc) return window.GLAutoresponder.esc(s);
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  };

  var IC = {
    start_doi: '\u2709', start_tag: '\uD83C\uDFF7', start_purchase: '\uD83D\uDCB3',
    start_manual: '\u270B', mail: '\u2709\uFE0F', wait: '\u23F3', tag_add: '\uD83C\uDFF7',
    tag_remove: '\u2702', condition: '\u2753', end: '\u23F9'
  };

  var _pending = null;   // angetippte Kachel, wartet auf Ablageort

  function styles() {
    if (document.getElementById('gl-arp-styles')) return;
    var css =
      '#gl-arp{width:186px;flex-shrink:0;background:#fff;border-right:1px solid #e2e8f0;' +
        'overflow-y:auto;font-family:inherit;padding:8px}' +
      '.gl-arp-g{margin-bottom:8px}' +
      '.gl-arp-h{display:flex;align-items:center;justify-content:space-between;width:100%;' +
        'padding:8px 9px;border:0;border-radius:8px;cursor:pointer;font-family:inherit;' +
        'font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;' +
        'background:#ECFEFF;color:#155E75}' +
      '.gl-arp-h.act{background:#FEF3C7;color:#92400E}' +
      '.gl-arp-l{display:flex;flex-direction:column;gap:6px;margin-top:6px}' +
      '.gl-arp-g.zu .gl-arp-l{display:none}' +
      '.gl-arp-t{display:flex;align-items:center;gap:8px;padding:9px 10px;text-align:left;' +
        'border:1px solid #e2e8f0;border-radius:10px;background:#fff;cursor:grab;' +
        'font-family:inherit;color:#0f172a;font-size:12.5px;font-weight:600;line-height:1.25}' +
      '.gl-arp-t:hover{border-color:#a5f3fc;box-shadow:0 2px 6px rgba(8,145,178,.12)}' +
      '.gl-arp-t.on{border-color:#0891B2;box-shadow:0 0 0 3px rgba(8,145,178,.18)}' +
      '.gl-arp-t i{font-style:normal;font-size:15px;flex-shrink:0}' +
      '.gl-arp-note{font-size:10.5px;color:#94a3b8;line-height:1.45;padding:6px 4px 2px}' +
      /* ── Mobil: Schiene wandert unter die Flaeche ─────────────── */
      '@media(max-width:760px){' +
        // order, weil die Schiene im Markup VOR der Flaeche steht — auf dem
        // Telefon gehoert sie darunter, sonst schiebt sie die Buehne weg.
        '#gl-arp{width:auto;order:2;border-right:0;border-top:1px solid #e2e8f0;' +
          'max-height:32vh;padding:6px 8px}' +
        '.gl-arst-host{order:1}' +
        '.gl-arp-l{flex-direction:row;flex-wrap:nowrap;overflow-x:auto;gap:7px;' +
          'padding-bottom:2px}' +
        '.gl-arp-t{flex-shrink:0;cursor:pointer}' +
        '.gl-arp-note{display:none}}' +
      'body.gl-ar-dark #gl-arp{background:#111C33;border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-arp-t{background:#0B1220;border-color:#1e2d4d;color:#e2e8f0}' +
      'body.gl-ar-dark .gl-arp-h{background:rgba(34,211,238,.16);color:#a5f3fc}' +
      'body.gl-ar-dark .gl-arp-h.act{background:rgba(245,158,11,.18);color:#fcd34d}';
    var s = document.createElement('style');
    s.id = 'gl-arp-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function tile(c) {
    return '<button class="gl-arp-t" type="button" draggable="true" data-type="' +
      esc(c.type) + '" title="' + esc(c.hint) + '">' +
      '<i>' + (IC[c.type] || '\u2022') + '</i><span>' + esc(c.label) + '</span></button>';
  }

  function group(id, title, list, cls) {
    return '<div class="gl-arp-g" data-g="' + id + '">' +
      '<button class="gl-arp-h' + cls + '" type="button" data-fold="' + id + '">' +
        '<span>' + title + '</span><span>\u25be</span></button>' +
      '<div class="gl-arp-l">' + list.map(tile).join('') + '</div></div>';
  }

  function clearPending(host) {
    _pending = null;
    var on = host.querySelector('.gl-arp-t.on');
    if (on) on.classList.remove('on');
  }

  function render(host, S) {
    if (!host) return;
    styles();

    var ev = S.catalog.filter(function (c) { return c.group === 'event'; });
    var ac = S.catalog.filter(function (c) { return c.group === 'action'; });

    host.innerHTML =
      group('ev', 'Ereigniselemente', ev, '') +
      group('ac', 'Aufgabenelemente', ac, ' act') +
      '<div class="gl-arp-note">Element auf die Fl\u00e4che ziehen \u2014 ' +
        'oder antippen und dann die Stelle antippen.</div>';

    host.addEventListener('click', function (e) {
      var f = e.target.closest ? e.target.closest('[data-fold]') : null;
      if (f) {
        var g = host.querySelector('.gl-arp-g[data-g="' + f.getAttribute('data-fold') + '"]');
        if (g) g.classList.toggle('zu');
        return;
      }
      var t = e.target.closest ? e.target.closest('[data-type]') : null;
      if (!t) return;
      // Zweiter Tipp auf dieselbe Kachel hebt die Auswahl wieder auf.
      var was = _pending === t.getAttribute('data-type');
      clearPending(host);
      if (!was) {
        _pending = t.getAttribute('data-type');
        t.classList.add('on');
      }
    });

    host.addEventListener('dragstart', function (e) {
      var t = e.target.closest ? e.target.closest('[data-type]') : null;
      if (!t) return;
      clearPending(host);
      try {
        e.dataTransfer.setData('text/plain', t.getAttribute('data-type'));
        e.dataTransfer.effectAllowed = 'copy';
      } catch (x) {}
    });
  }

  /**
   * Legt das Element ab. Ereigniselemente ersetzen den Start, alle anderen
   * kommen als neuer Knoten an die angegebene Stelle.
   */
  function drop(S, type, x, y) {
    if (!type || !S.meta(type)) return null;
    if (S.isStart(type)) return S.setStart(type);
    return S.addNodeAt(type, x, y);
  }

  function pending() { return _pending; }

  function clear() {
    var host = document.getElementById('gl-arp');
    if (host) clearPending(host);
    else _pending = null;
  }

  window.GLArPalette = { render: render, drop: drop, pending: pending, clear: clear };
})();
