/**
 * member-ar-palette.js v1.4 (25.08.2026)
 * v1.4: EREIGNISELEMENTE WAREN UNSICHTBAR. Sie legen keinen neuen Kasten
 *       an, sondern tauschen den vorhandenen Start aus — der blieb aber an
 *       seiner alten Stelle (oft ausserhalb des Bildausschnitts). Auf dem
 *       Telefon sah das aus, als passiere nichts. Jetzt springt der Start
 *       an die Stelle, an der abgelegt wurde, und seine Felder oeffnen
 *       sich gleich: der Ausloeser braucht fast immer eine Angabe (Tag,
 *       Produkt), und seine alte Angabe wurde beim Wechsel verworfen.
 * v1.3: Fingerwackeln nicht mehr als Zug werten.
 * v1.2: Eigenes Ziehen per Pointer-Events statt HTML5-Drag.
 *
 * Elementeschiene links auf der Buehne (auf dem Telefon unter der Flaeche).
 *
 * ZWEI WEGE, EIN ELEMENT ZU SETZEN:
 *   Ziehen  — Kachel auf die Flaeche ziehen (Maus wie Finger)
 *   Tippen  — Kachel antippen (markiert), dann auf die Flaeche tippen
 * Beide Wege enden in drop().
 *
 * Kein MutationObserver.
 */
(function () {
  'use strict';

  var W = 200, H = 74;   // Kastenmass, muss zu member-ar-canvas.js passen

  var esc = function (s) {
    if (window.GLAutoresponder && window.GLAutoresponder.esc) return window.GLAutoresponder.esc(s);
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  };

  var IC = {
    start_doi: '\u2709', start_tag: '\uD83C\uDFF7', start_purchase: '\uD83D\uDCB3',
    start_manual: '\u270B', sequence: '\uD83D\uDCEC', mail: '\u2709\uFE0F', wait: '\u23F3',
    tag_add: '\uD83C\uDFF7', tag_remove: '\u2702', condition: '\u2753', end: '\u23F9'
  };

  var _pending = null;    // vorgemerkte Kachel, wartet auf Ablageort
  var _noClick = false;   // nach einem echten Zug den folgenden Klick verschlucken

  function styles() {
    if (document.getElementById('gl-arp-styles')) return;
    var css =
      '#gl-arp{width:186px;flex-shrink:0;background:#fff;border-right:1px solid #e2e8f0;overflow-y:auto;font-family:inherit;padding:8px}' +
      '.gl-arp-g{margin-bottom:8px}' +
      '.gl-arp-h{display:flex;align-items:center;justify-content:space-between;width:100%;padding:8px 9px;border:0;border-radius:8px;cursor:pointer;font-family:inherit;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.5px;background:#ECFEFF;color:#155E75}' +
      '.gl-arp-h.act{background:#FEF3C7;color:#92400E}' +
      '.gl-arp-l{display:flex;flex-direction:column;gap:6px;margin-top:6px}' +
      '.gl-arp-g.zu .gl-arp-l{display:none}' +
      '.gl-arp-t{display:flex;align-items:center;gap:8px;padding:9px 10px;text-align:left;border:1px solid #e2e8f0;border-radius:10px;background:#fff;cursor:grab;font-family:inherit;color:#0f172a;font-size:12.5px;font-weight:600;line-height:1.25;touch-action:pan-x pan-y;user-select:none}' +
      '.gl-arp-t:hover,.gl-arp-t:focus-visible{background:#0f172a;border-color:#0f172a;color:#fff;outline:none}' +
      '.gl-arp-t:active{cursor:grabbing}' +
      '.gl-arp-t.on{background:#0f172a;border-color:#0891B2;color:#fff;box-shadow:0 0 0 3px rgba(8,145,178,.28)}' +
      '.gl-arp-t i{font-style:normal;font-size:15px;flex-shrink:0}' +
      '.gl-arp-note{font-size:10.5px;color:#94a3b8;line-height:1.45;padding:6px 4px 2px}' +
      '.gl-arp-ghost{position:fixed;z-index:10090;pointer-events:none;transform:translate(-50%,-50%);display:flex;align-items:center;gap:8px;padding:9px 12px;border-radius:10px;background:#0f172a;color:#fff;font-size:12.5px;font-weight:600;box-shadow:0 8px 22px rgba(15,23,42,.35)}' +
      '.gl-arcv.gl-arp-over{outline:2px dashed #0891B2;outline-offset:-6px}' +
      '.gl-arp-tip{position:fixed;left:50%;bottom:72px;transform:translateX(-50%);z-index:10085;background:#0f172a;color:#fff;font-size:12.5px;font-weight:600;padding:9px 14px;border-radius:99px;box-shadow:0 8px 22px rgba(15,23,42,.35);pointer-events:none}' +
      '@media(max-width:760px){' +
        '#gl-arp{width:auto;order:2;border-right:0;border-top:1px solid #e2e8f0;max-height:32vh;padding:6px 8px}' +
        '.gl-arst-host{order:1}' +
        '.gl-arp-l{flex-direction:row;flex-wrap:nowrap;overflow-x:auto;gap:7px;padding-bottom:2px}' +
        '.gl-arp-t{flex-shrink:0;cursor:pointer}' +
        '.gl-arp-t:hover{background:#fff;border-color:#e2e8f0;color:#0f172a}' +
        '.gl-arp-t.on{background:#0f172a;border-color:#0891B2;color:#fff}' +
        '.gl-arp-tip{bottom:auto;top:64px}' +
        '.gl-arp-note{display:none}}' +
      'body.gl-ar-dark #gl-arp{background:#111C33;border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-arp-t{background:#0B1220;border-color:#1e2d4d;color:#e2e8f0}' +
      'body.gl-ar-dark .gl-arp-t:hover,body.gl-ar-dark .gl-arp-t.on{background:#0891B2;border-color:#22D3EE;color:#fff}' +
      'body.gl-ar-dark .gl-arp-h{background:rgba(34,211,238,.16);color:#a5f3fc}' +
      'body.gl-ar-dark .gl-arp-h.act{background:rgba(245,158,11,.18);color:#fcd34d}';
    var s = document.createElement('style');
    s.id = 'gl-arp-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function tile(c) {
    return '<button class="gl-arp-t" type="button" data-type="' + esc(c.type) +
      '" title="' + esc(c.hint) + '">' +
      '<i>' + (IC[c.type] || '\u2022') + '</i><span>' + esc(c.label) + '</span></button>';
  }

  function group(id, title, l, cls) {
    return '<div class="gl-arp-g" data-g="' + id + '">' +
      '<button class="gl-arp-h' + cls + '" type="button" data-fold="' + id + '">' +
        '<span>' + title + '</span><span>\u25be</span></button>' +
      '<div class="gl-arp-l">' + l.map(tile).join('') + '</div></div>';
  }

  function tipOff() {
    var t = document.getElementById('gl-arp-tip');
    if (t) t.remove();
  }

  function tipOn() {
    tipOff();
    var t = document.createElement('div');
    t.className = 'gl-arp-tip';
    t.id = 'gl-arp-tip';
    t.textContent = 'Jetzt die Stelle auf der Fl\u00e4che antippen';
    document.body.appendChild(t);
  }

  function clearPending(host) {
    _pending = null;
    tipOff();
    var on = host ? host.querySelector('.gl-arp-t.on') : document.querySelector('.gl-arp-t.on');
    if (on) on.classList.remove('on');
  }

  /** Kachel vormerken: der naechste Tipp auf die Flaeche legt sie ab. */
  function setPending(host, t) {
    clearPending(host);
    _pending = t.getAttribute('data-type');
    t.classList.add('on');
    tipOn();
  }

  function area() { return document.getElementById('gl-arcv'); }

  function inside(a, x, y) {
    var r = a.getBoundingClientRect();
    return x >= r.left && x <= r.right && y >= r.top && y <= r.bottom;
  }

  /** Ablegen an der Zeigerposition. Gibt zurueck, ob es geklappt hat. */
  function placeAt(S, type, cx, cy) {
    var a = area();
    if (!a || !inside(a, cx, cy)) return false;
    var r = a.getBoundingClientRect();
    var v = S.view || { x: 0, y: 0, z: 1 };
    var n = drop(S, type, (cx - r.left - v.x) / v.z - W / 2, (cy - r.top - v.y) / v.z - H / 2);
    if (!n) return false;
    S.sel = n.key;
    S.draw();
    return true;
  }

  function ghost(t) {
    var g = document.createElement('div');
    g.className = 'gl-arp-ghost';
    g.innerHTML = t.innerHTML;
    document.body.appendChild(g);
    return g;
  }

  /** Eigenes Ziehen. HTML5-Drag entfaellt: auf Touch gibt es das nicht. */
  function dragFrom(host, S, e) {
    var t = e.target.closest ? e.target.closest('[data-type]') : null;
    if (!t || e.button > 0) return;
    var type = t.getAttribute('data-type');
    // Der Finger wackelt beim Tippen. 6 px waren zu wenig — damit wurde
    // jeder Tipp zum Zug und lief ins Leere.
    var slop = (e.pointerType === 'mouse') ? 6 : 16;
    var sx = e.clientX, sy = e.clientY;
    var moved = false, g = null;

    function move(ev) {
      if (!moved) {
        if (Math.abs(ev.clientX - sx) < slop && Math.abs(ev.clientY - sy) < slop) return;
        moved = true;
        clearPending(host);
        g = ghost(t);
      }
      ev.preventDefault();
      g.style.left = ev.clientX + 'px';
      g.style.top = ev.clientY + 'px';
      var a = area();
      if (a) a.classList.toggle('gl-arp-over', inside(a, ev.clientX, ev.clientY));
    }

    function up(ev) {
      t.removeEventListener('pointermove', move);
      t.removeEventListener('pointerup', up);
      t.removeEventListener('pointercancel', up);
      var a = area();
      if (a) a.classList.remove('gl-arp-over');
      if (g) g.remove();
      if (!moved) return;              // reiner Tipp: der Klick-Weg uebernimmt
      _noClick = true;
      setTimeout(function () { _noClick = false; }, 400);
      if (ev.type === 'pointercancel') { setPending(host, t); return; }
      // Nicht auf der Flaeche losgelassen? Dann war es gemeint wie ein Tipp.
      if (!placeAt(S, type, ev.clientX, ev.clientY)) setPending(host, t);
    }

    try { t.setPointerCapture(e.pointerId); } catch (x) { /* aeltere Browser */ }
    t.addEventListener('pointermove', move);
    t.addEventListener('pointerup', up);
    t.addEventListener('pointercancel', up);
  }

  function render(host, S) {
    if (!host) return;
    styles();
    clearPending(host);

    var ev = S.catalog.filter(function (c) { return c.group === 'event'; });
    var ac = S.catalog.filter(function (c) { return c.group === 'action'; });

    host.innerHTML =
      group('ev', 'Ereigniselemente', ev, '') +
      group('ac', 'Aufgabenelemente', ac, ' act') +
      '<div class="gl-arp-note">Element auf die Fl\u00e4che ziehen \u2014 oder antippen ' +
        'und dann die Stelle antippen. Ein Ereigniselement ersetzt den ' +
        'vorhandenen Start, statt einen zweiten anzulegen.</div>';

    // Nur einmal binden: render() kann mehrfach laufen (Patch-Dateien
    // huellen es ein), doppelte Handler wuerden jeden Tipp zweimal werten.
    if (host._glArpBound) { host._glArpS = S; return; }
    host._glArpBound = true;
    host._glArpS = S;

    host.addEventListener('pointerdown', function (e) { dragFrom(host, host._glArpS, e); });

    host.addEventListener('click', function (e) {
      if (_noClick) { _noClick = false; return; }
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
      if (was) { clearPending(host); return; }
      setPending(host, t);
    });
  }

  /**
   * Legt das Element ab.
   *
   * AUFGABENELEMENTE kommen als neuer Knoten an die Ablagestelle.
   *
   * EREIGNISELEMENTE ersetzen den vorhandenen Start — mehr als ein
   * Startpunkt ist im Modell nicht vorgesehen. Damit das sichtbar wird,
   * springt der Start an die Ablagestelle; sonst bleibt er irgendwo oben
   * links liegen und es wirkt, als sei nichts passiert. Seine Felder
   * oeffnen sich gleich, weil die alte Angabe (Tag, Produkt) beim Wechsel
   * des Ausloesers verworfen wird.
   */
  function drop(S, type, x, y) {
    if (!type || !S.meta(type)) return null;
    if (!S.isStart(type)) return S.addNodeAt(type, x, y);

    var n = S.setStart(type);
    if (!n) return null;
    n.x = Math.max(0, Math.round(x / 10) * 10);
    n.y = Math.max(0, Math.round(y / 10) * 10);
    S.markDirty();
    // Nach dem Neuzeichnen oeffnen, sonst waere das Blatt vor dem Kasten da.
    setTimeout(function () {
      if (window.GLArNodeEditor && typeof window.GLArNodeEditor.open === 'function') {
        window.GLArNodeEditor.open(S, n.key);
      }
    }, 0);
    return n;
  }

  function pending() { return _pending; }

  function clear() { clearPending(document.getElementById('gl-arp')); }

  window.GLArPalette = { render: render, drop: drop, pending: pending, clear: clear };
})();
