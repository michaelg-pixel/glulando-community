/**
 * member-ar-canvas.js v1.8 (27.08.2026)
 * v1.8: Die neue Pruefung "Bestimmten Link geklickt" braucht eine eigene
 *       Beschriftung im Kasten. Ohne sie stand dort gar nichts — die
 *       Zuordnungstabelle kannte den Wert nicht und lieferte undefined.
 *       Ausserdem gilt der Kasten jetzt als unvollstaendig (gelber Rand),
 *       solange das Textstueck des Links fehlt; genau das lehnt das
 *       Backend beim Veroeffentlichen ab.
 * v1.7: FESTGEFAHRENER VERBINDE-ZUSTAND. Endete ein Zug vom "+" ausserhalb
 *       der Buehne (Elementeschiene, Fussleiste, Fensterrand), kam nie ein
 *       pointerup an — "link" blieb gesetzt und ab da lief JEDER weitere
 *       Klick in endLink() statt in den Editor. Symptom: Kaesten liessen
 *       sich nicht mehr oeffnen, ohne jede Meldung. Jetzt raeumt jeder neue
 *       pointerdown zuerst den alten Zustand ab, und der Editor-Aufruf
 *       laeuft in einem try/catch mit sichtbarer Meldung.
 * v1.6: • ZIEHEN ZUM VERBINDEN. Vom "+" am Kasten auf einen bestehenden
 *         Kasten ziehen. Bisher legte das "+" immer ein NEUES Element an —
 *         zwei vorhandene Kaesten liessen sich ueberhaupt nicht verbinden.
 *         Loslassen auf freier Flaeche oeffnet weiterhin die Auswahl.
 *         Kreise werden abgelehnt, bevor sie entstehen: das Backend wuerde
 *         sie erst beim Veroeffentlichen bemaengeln, und dann ist die
 *         Ursache nicht mehr zu sehen.
 *       • SEQUENZ-CONTAINER. Die Sequenz zeigt ihre Mails gestapelt im
 *         Kasten (Nummer, Betreff, Abstand). Dafuer haben Kaesten jetzt
 *         eine variable Hoehe — alle Masse laufen ueber hOf().
 * v1.5: Kreuz an Kante und Kasten, KPI-Zeile.
 *
 * Kein MutationObserver.
 */
(function () {
  'use strict';

  var W = 200, H0 = 92;
  var esc = function (s) {
    if (window.GLAutoresponder && window.GLAutoresponder.esc) return window.GLAutoresponder.esc(s);
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  };
  var err = function (m) { if (typeof Toast !== 'undefined') Toast.error(m); };

  var IC = {
    start_doi: '\u2709', start_tag: '\uD83C\uDFF7', start_purchase: '\uD83D\uDCB3',
    start_manual: '\u270B', sequence: '\uD83D\uDCEC', mail: '\u2709\uFE0F', wait: '\u23F3',
    tag_add: '\uD83C\uDFF7', tag_remove: '\u2702', condition: '\u2753', end: '\u23F9'
  };

  function styles() {
    if (document.getElementById('gl-arcv-styles')) return;
    var css =
      '.gl-arcv{position:absolute;inset:0;overflow:hidden;background-image:radial-gradient(#cbd5e1 1px,transparent 1px);background-size:22px 22px;cursor:grab}' +
      '.gl-arcv.pan{cursor:grabbing}' +
      '.gl-arcv-pane{position:absolute;top:0;left:0;transform-origin:0 0}' +
      '.gl-arcv-svg{position:absolute;top:0;left:0;overflow:visible;pointer-events:none}' +
      '.gl-arcv-n{position:absolute;width:' + W + 'px;box-sizing:border-box;padding:9px 11px;background:#fff;border:1px solid #e2e8f0;border-radius:12px;cursor:grab;box-shadow:0 2px 6px rgba(15,23,42,.08);touch-action:none;user-select:none;overflow:hidden}' +
      '.gl-arcv-n.sel{border-color:#0891B2;box-shadow:0 0 0 3px rgba(8,145,178,.18)}' +
      '.gl-arcv-n.ev{border-left:4px solid #0891B2}' +
      '.gl-arcv-n.warn{border-color:#f59e0b}' +
      /* Ziel beim Verbinden — kraeftiger als die Auswahl, damit klar ist, wo die Linie landet. */
      '.gl-arcv-n.tgt{border-color:#16a34a;box-shadow:0 0 0 4px rgba(22,163,74,.22)}' +
      '.gl-arcv-t{display:flex;align-items:center;gap:7px;font-size:12.5px;font-weight:700;color:#0f172a;padding-right:20px}' +
      '.gl-arcv-s{font-size:11px;color:#94a3b8;margin-top:3px;line-height:1.35;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}' +
      '.gl-arcv-k{display:flex;gap:5px;margin-top:6px;flex-wrap:nowrap;overflow:hidden}' +
      '.gl-arcv-k span{font-size:9.5px;font-weight:700;color:#155E75;background:#ECFEFF;border-radius:99px;padding:2px 6px;white-space:nowrap}' +
      /* Sequenz-Container: eine Zeile je Mail. */
      '.gl-arcv-sq{margin-top:4px;display:flex;flex-direction:column;gap:2px}' +
      '.gl-arcv-sqi{display:flex;align-items:center;gap:5px;font-size:10px;line-height:15px;height:15px;background:#F8FAFC;border-radius:5px;padding:0 5px;color:#475569}' +
      '.gl-arcv-sqi b{color:#0891B2;flex-shrink:0}' +
      '.gl-arcv-sqi span{flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}' +
      '.gl-arcv-sqi em{font-style:normal;color:#94a3b8;flex-shrink:0}' +
      '.gl-arcv-sqi.more{justify-content:center;color:#94a3b8;background:none}' +
      '.gl-arcv-del{position:absolute;top:4px;right:4px;width:20px;height:20px;border:0;border-radius:6px;background:none;color:#cbd5e1;font-size:15px;line-height:1;cursor:pointer;font-family:inherit;padding:0;display:flex;align-items:center;justify-content:center}' +
      '.gl-arcv-del:hover{background:#fee2e2;color:#dc2626}' +
      '.gl-arcv-p{position:absolute;width:22px;height:22px;border-radius:50%;border:1px solid #cbd5e1;background:#fff;color:#0891B2;font-size:14px;line-height:1;cursor:crosshair;display:flex;align-items:center;justify-content:center;font-family:inherit;padding:0;box-shadow:0 1px 3px rgba(15,23,42,.12);touch-action:none}' +
      '.gl-arcv-p.done{color:#94a3b8}' +
      '.gl-arcv-pl{position:absolute;font-size:9.5px;font-weight:700;color:#64748b;background:#fff;padding:0 3px;border-radius:4px}' +
      '.gl-arcv-cut{position:absolute;width:20px;height:20px;border-radius:50%;border:1px solid #e2e8f0;background:#fff;color:#94a3b8;font-size:13px;line-height:1;cursor:pointer;font-family:inherit;padding:0;display:flex;align-items:center;justify-content:center;box-shadow:0 1px 3px rgba(15,23,42,.12)}' +
      '.gl-arcv-cut:hover{border-color:#dc2626;color:#dc2626}' +
      '.gl-arcv-zoom{position:absolute;right:10px;bottom:10px;display:flex;flex-direction:column;gap:6px;z-index:3}' +
      '.gl-arcv-zoom button{width:34px;height:34px;border-radius:9px;border:1px solid #e2e8f0;background:#fff;color:#334155;font-size:16px;cursor:pointer;font-family:inherit;line-height:1;padding:0}' +
      'body.gl-ar-dark .gl-arcv{background-image:radial-gradient(#1e2d4d 1px,transparent 1px)}' +
      'body.gl-ar-dark .gl-arcv-n{background:#111C33;border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-arcv-t{color:#f1f5f9}' +
      'body.gl-ar-dark .gl-arcv-k span{background:rgba(34,211,238,.16);color:#a5f3fc}' +
      'body.gl-ar-dark .gl-arcv-sqi{background:rgba(148,163,184,.12);color:#cbd5e1}' +
      'body.gl-ar-dark .gl-arcv-p,body.gl-ar-dark .gl-arcv-cut,body.gl-ar-dark .gl-arcv-zoom button{background:#111C33;border-color:#1e2d4d;color:#22D3EE}' +
      'body.gl-ar-dark .gl-arcv-pl{background:#0B1220;color:#94a3b8}';
    var s = document.createElement('style');
    s.id = 'gl-arcv-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  /** Sichtbare Zeilen im Sequenz-Container (hoechstens vier plus Sammelzeile). */
  function seqRows(n) {
    var st = (n.config && n.config.steps) || [];
    return Math.max(1, Math.min(4, st.length)) + (st.length > 4 ? 1 : 0);
  }

  /** Kastenhoehe. Nur die Sequenz waechst — alles andere bleibt kompakt. */
  function hOf(n) {
    if (n.type !== 'sequence') return H0;
    return 60 + seqRows(n) * 17 + (n.stats ? 20 : 0);
  }

  function seqHtml(n) {
    var st = (n.config && n.config.steps) || [];
    if (!st.length) return '<div class="gl-arcv-s">Noch keine Mail</div>';
    var u = { minutes: 'Min', hours: 'Std', days: 'Tage' };
    var h = st.slice(0, 4).map(function (s, i) {
      var d = !s.delay_amount ? 'sofort' : (s.delay_amount + ' ' + (u[s.delay_unit] || 'Tage'));
      return '<div class="gl-arcv-sqi"><b>' + (i + 1) + '</b><span>' +
        esc(s.subject || 'Betreff fehlt') + '</span><em>' + esc(d) + '</em></div>';
    }).join('');
    if (st.length > 4) h += '<div class="gl-arcv-sqi more">+' + (st.length - 4) + ' weitere</div>';
    return '<div class="gl-arcv-sq">' + h + '</div>';
  }

  /** Kurzbeschreibung im Kasten — was das Element konkret tut. */
  function sub(S, n) {
    var c = n.config || {};
    if (n.type === 'mail') return c.subject || 'Betreff fehlt';
    if (n.type === 'wait') {
      var u = { minutes: 'Minuten', hours: 'Stunden', days: 'Tage' }[c.unit || 'days'];
      return (c.amount || 1) + ' ' + u;
    }
    if (n.type === 'condition') {
      // Der Text muss auf eine Zeile passen — deshalb bei clicked_url nur
      // das Textstueck und nicht die Erklaerung dazu.
      return { opened: 'Mail ge\u00f6ffnet', clicked: 'Link geklickt',
        clicked_url: 'Link mit ' + (c.url_contains || '?'),
        has_tag: 'Hat Tag ' + (c.tag || '?'), purchased: 'Hat gekauft' }[c.check || 'opened'] ||
        'Bedingung';
    }
    if (n.type === 'start_tag' || n.type === 'tag_add' || n.type === 'tag_remove') {
      return c.tag ? c.tag : 'Tag fehlt';
    }
    var m = S.meta(n.type);
    return m ? m.hint : '';
  }

  /**
   * KPI-Zeile. Zeigt NUR, was das Backend in n.stats mitschickt — eine
   * erfundene Null saehe aus wie ein gemessener Wert.
   */
  function kpi(n) {
    var s = n.stats;
    if (!s || typeof s !== 'object') return '';
    var out = [];
    var add = function (label, val) {
      if (val === undefined || val === null) return;
      out.push('<span>' + esc(label + ' ' + val) + '</span>');
    };
    if (n.type === 'mail' || n.type === 'sequence') {
      add('gesendet', s.sent);
      add('ge\u00f6ffnet', s.opened);
      add('Klicks', s.clicked);
    } else if (n.type === 'condition' || n.type === 'split') {
      add('Ja', s.yes);
      add('Nein', s.no);
    } else {
      add('durchlaufen', s.passed);
    }
    if (s.active !== undefined) add('wartet', s.active);
    return out.length ? '<div class="gl-arcv-k">' + out.join('') + '</div>' : '';
  }

  /** Markiert, was das Backend beim Aktivieren ablehnen wuerde. */
  function incomplete(n) {
    var c = n.config || {};
    if (n.type === 'mail') return !c.subject || !c.body_html;
    if (n.type === 'sequence') return !(c.steps && c.steps.length);
    if (n.type === 'start_tag' || n.type === 'tag_add' || n.type === 'tag_remove') return !c.tag;
    if (n.type === 'condition' && c.check === 'has_tag') return !c.tag;
    if (n.type === 'condition' && c.check === 'clicked_url') {
      return !(c.url_contains && String(c.url_contains).trim());
    }
    return false;
  }

  function port(S, n, name, x, y, label) {
    var has = !!S.edgeAt(n.key, name);
    return (label ? '<span class="gl-arcv-pl" style="left:' + (x - 4) + 'px;top:' +
        (y + 22) + 'px">' + label + '</span>' : '') +
      '<button class="gl-arcv-p' + (has ? ' done' : '') + '" data-port="' + name +
      '" data-from="' + n.key + '" style="left:' + x + 'px;top:' + y + 'px" ' +
      'aria-label="Auf ein Element ziehen zum Verbinden">' + (has ? '\u21bb' : '+') + '</button>';
  }

  function box(S, n) {
    var m = S.meta(n.type) || { label: n.type, ports: ['out'] };
    var hh = hOf(n);
    var cls = 'gl-arcv-n' + (S.isStart(n.type) ? ' ev' : '') +
      (S.sel === n.key ? ' sel' : '') + (incomplete(n) ? ' warn' : '');
    var h = '<div class="' + cls + '" data-k="' + n.key + '" ' +
      'style="left:' + n.x + 'px;top:' + n.y + 'px;height:' + hh + 'px">' +
      '<div class="gl-arcv-t"><span>' + (IC[n.type] || '\u2022') + '</span>' +
      '<span>' + esc(m.label) + '</span></div>' +
      (n.type === 'sequence' ? seqHtml(n)
        : '<div class="gl-arcv-s">' + esc(sub(S, n)) + '</div>') + kpi(n) +
      // Der Start bleibt: ohne ihn hat die Kampagne keinen Einstieg.
      (S.isStart(n.type) ? '' :
        '<button class="gl-arcv-del" type="button" data-del="' + n.key +
          '" aria-label="Element entfernen">\u00d7</button>');

    var ports = m.ports || [];
    if (ports.length === 1) {
      h += port(S, n, 'out', W / 2 - 11, hh - 6, '');
    } else if (ports.length === 2) {
      h += port(S, n, 'yes', 28, hh - 6, 'Ja') + port(S, n, 'no', W - 50, hh - 6, 'Nein');
    }
    return h + '</div>';
  }

  /** Ansatzpunkt einer Kante am Ausgang. */
  function fromXY(a, p) {
    return { x: a.x + (p === 'yes' ? 39 : (p === 'no' ? W - 39 : W / 2)), y: a.y + hOf(a) };
  }

  function curve(sx, sy, x2, y2) {
    var dy = Math.max(30, (y2 - sy) / 2);
    return 'M' + sx + ' ' + sy + ' C' + sx + ' ' + (sy + dy) + ' ' +
      x2 + ' ' + (y2 - dy) + ' ' + x2 + ' ' + y2;
  }

  function svg(S) {
    var p = '';
    S.edges.forEach(function (e) {
      var a = S.node(e.from), b = S.node(e.to);
      if (!a || !b) return;
      var s = fromXY(a, e.port);
      var col = e.port === 'no' ? '#f59e0b' : (e.port === 'yes' ? '#16a34a' : '#94a3b8');
      p += '<path d="' + curve(s.x, s.y, b.x + W / 2, b.y) + '" fill="none" stroke="' + col +
        '" stroke-width="2" marker-end="url(#glArrow)"/>';
    });
    return '<svg class="gl-arcv-svg" width="4000" height="4000"><defs>' +
      '<marker id="glArrow" viewBox="0 0 8 8" refX="7" refY="4" markerWidth="6" markerHeight="6" ' +
      'orient="auto"><path d="M0 0 L8 4 L0 8 z" fill="#94a3b8"/></marker></defs>' + p +
      '<path id="gl-arcv-tmp" fill="none" stroke="#0891B2" stroke-width="2" ' +
      'stroke-dasharray="5 4" d=""/></svg>';
  }

  /**
   * Kreuze auf den Kantenmitten. Eigene Knoepfe statt Klick auf die Linie:
   * eine 2 px breite Kurve ist mit dem Finger nicht zu treffen.
   */
  function cuts(S) {
    var h = '';
    S.edges.forEach(function (e) {
      var a = S.node(e.from), b = S.node(e.to);
      if (!a || !b) return;
      var s = fromXY(a, e.port);
      h += '<button class="gl-arcv-cut" type="button" data-cut="' + e.from + '|' + e.port +
        '" style="left:' + ((s.x + b.x + W / 2) / 2 - 10) + 'px;top:' +
        ((s.y + b.y) / 2 - 10) + 'px" aria-label="Verbindung l\u00f6sen">\u00d7</button>';
    });
    return h;
  }

  /** Laesst sich b von a aus erreichen? Verhindert Kreise vor dem Anlegen. */
  function reaches(S, a, b) {
    var next = {}, seen = {}, q = [a];
    S.edges.forEach(function (e) { (next[e.from] = next[e.from] || []).push(e.to); });
    while (q.length) {
      var c = q.shift();
      if (c === b) return true;
      (next[c] || []).forEach(function (t) { if (!seen[t]) { seen[t] = true; q.push(t); } });
    }
    return false;
  }

  function apply(S) {
    if (!S._pane) return;
    S._pane.style.transform = 'translate(' + S.view.x + 'px,' + S.view.y + 'px) scale(' + S.view.z + ')';
  }

  function render(host, S) {
    styles();
    if (!S.view) S.view = { x: 20, y: 20, z: 1 };

    host.innerHTML = '<div class="gl-arcv" id="gl-arcv">' +
      '<div class="gl-arcv-pane" id="gl-arcv-pane">' + svg(S) + cuts(S) +
        S.nodes.map(function (n) { return box(S, n); }).join('') +
      '</div>' +
      '<div class="gl-arcv-zoom">' +
        '<button type="button" data-z="1">+</button>' +
        '<button type="button" data-z="-1">\u2212</button>' +
      '</div></div>';

    var area = host.querySelector('#gl-arcv');
    S._pane = host.querySelector('#gl-arcv-pane');
    apply(S);

    var drag = null, link = null, moved = false, rafOpen = false, lastOpen = 0;
    // Nach einem echten Zieh-Vorgang folgt noch ein click. Ohne diese Marke
    // wuerde er den Editor des Zielkastens aufreissen, direkt nachdem die
    // Verbindung entstanden ist.
    var noClick = false;

    function openNode(k) {
      var now = Date.now();
      if (now - lastOpen < 400) return;
      lastOpen = now;
      S.sel = k;
      if (!window.GLArNodeEditor || typeof window.GLArNodeEditor.open !== 'function') {
        err('Editor nicht geladen \u2014 Seite neu laden');
        return;
      }
      // Ohne Fangnetz waere ein Fehler im Blatt nicht von "nichts passiert"
      // zu unterscheiden.
      try {
        window.GLArNodeEditor.open(S, k);
      } catch (x) {
        err('Element l\u00e4sst sich nicht \u00f6ffnen \u2014 Seite neu laden');
      }
    }

    function redrawEdges(st) {
      if (rafOpen) return;
      rafOpen = true;
      requestAnimationFrame(function () {
        rafOpen = false;
        var old = st._pane.querySelector('.gl-arcv-svg');
        if (old) old.outerHTML = svg(st);
        var list = st._pane.querySelectorAll('.gl-arcv-cut');
        for (var i = list.length - 1; i >= 0; i--) list[i].remove();
        st._pane.insertAdjacentHTML('afterbegin', cuts(st));
      });
    }

    /** Zeigerposition in Buehnenkoordinaten. */
    function stagePt(cx, cy) {
      var r = area.getBoundingClientRect();
      return { x: (cx - r.left - S.view.x) / S.view.z, y: (cy - r.top - S.view.y) / S.view.z };
    }

    function place(type, clientX, clientY) {
      if (!window.GLArPalette) return;
      var p = stagePt(clientX, clientY);
      var n = window.GLArPalette.drop(S, type, p.x - W / 2, p.y - 46);
      window.GLArPalette.clear();
      if (!n) return;
      S.sel = n.key;
      S.draw();
    }

    /** Kasten unter dem Zeiger — waehrend des Ziehens per Trefferpunkt. */
    function nodeAt(cx, cy) {
      var el = document.elementFromPoint(cx, cy);
      return el && el.closest ? el.closest('.gl-arcv-n') : null;
    }

    function tmpLine(d) {
      var p = S._pane.querySelector('#gl-arcv-tmp');
      if (p) p.setAttribute('d', d);
    }

    function clearTgt() {
      var t = S._pane.querySelector('.gl-arcv-n.tgt');
      if (t) t.classList.remove('tgt');
    }

    area.addEventListener('dragover', function (e) {
      e.preventDefault();
      e.dataTransfer.dropEffect = 'copy';
    });

    area.addEventListener('drop', function (e) {
      e.preventDefault();
      var type = '';
      try { type = e.dataTransfer.getData('text/plain'); } catch (x) { type = ''; }
      if (type) place(type, e.clientX, e.clientY);
    });

    /** Haengengebliebenen Zug abraeumen. Ohne das blockiert ein einziger
     *  ins Leere gelaufener Verbinde-Zug die ganze Buehne. */
    function resetGesture() {
      if (link) { link = null; tmpLine(''); clearTgt(); }
      drag = null;
      area.classList.remove('pan');
    }

    area.addEventListener('pointerdown', function (e) {
      resetGesture();
      var pb = e.target.closest ? e.target.closest('[data-port]') : null;
      if (pb) {
        // Verbinden faengt hier an. Der Klick danach wird verschluckt,
        // damit die Auswahl nicht zusaetzlich aufgeht.
        link = { from: pb.getAttribute('data-from'), port: pb.getAttribute('data-port'),
          sx: e.clientX, sy: e.clientY, moved: false,
          slop: (e.pointerType === 'mouse') ? 4 : 12 };
        try { area.setPointerCapture(e.pointerId); } catch (x) { /* egal */ }
        return;
      }
      if (e.target.closest('[data-z]') || e.target.closest('[data-del]') ||
          e.target.closest('[data-cut]')) return;
      var pend = window.GLArPalette && window.GLArPalette.pending();
      if (pend && !e.target.closest('.gl-arcv-n')) { place(pend, e.clientX, e.clientY); return; }
      moved = false;
      var nEl = e.target.closest('.gl-arcv-n');
      if (nEl) {
        var n = S.node(nEl.getAttribute('data-k'));
        if (!n) return;
        drag = { key: n.key, sx: e.clientX, sy: e.clientY, ox: n.x, oy: n.y };
      } else {
        drag = { pan: true, sx: e.clientX, sy: e.clientY, ox: S.view.x, oy: S.view.y };
        area.classList.add('pan');
      }
      // Der Finger wackelt beim Tippen — 3 px waeren zu wenig.
      drag.slop = (e.pointerType === 'mouse') ? 3 : 12;
      try { area.setPointerCapture(e.pointerId); } catch (x) { /* egal */ }
    });

    area.addEventListener('pointermove', function (e) {
      if (link) {
        if (!link.moved) {
          if (Math.abs(e.clientX - link.sx) < link.slop &&
              Math.abs(e.clientY - link.sy) < link.slop) return;
          link.moved = true;
        }
        e.preventDefault();
        var a = S.node(link.from);
        if (!a) return;
        var s = fromXY(a, link.port), p = stagePt(e.clientX, e.clientY);
        tmpLine(curve(s.x, s.y, p.x, p.y));
        clearTgt();
        var t = nodeAt(e.clientX, e.clientY);
        if (t && t.getAttribute('data-k') !== link.from) t.classList.add('tgt');
        return;
      }
      if (!drag) return;
      var dx = e.clientX - drag.sx, dy = e.clientY - drag.sy;
      if (Math.abs(dx) > (drag.slop || 3) || Math.abs(dy) > (drag.slop || 3)) moved = true;
      if (drag.pan) {
        S.view.x = drag.ox + dx;
        S.view.y = drag.oy + dy;
        apply(S);
        return;
      }
      if (!moved) return;
      var n = S.node(drag.key);
      if (!n) return;
      n.x = Math.max(0, Math.round((drag.ox + dx / S.view.z) / 10) * 10);
      n.y = Math.max(0, Math.round((drag.oy + dy / S.view.z) / 10) * 10);
      var el = S._pane.querySelector('.gl-arcv-n[data-k="' + n.key + '"]');
      if (el) { el.style.left = n.x + 'px'; el.style.top = n.y + 'px'; }
      redrawEdges(S);
    });

    /** Auswahl neuer Elemente — der Weg, wenn ins Leere losgelassen wird. */
    function askNew(from, prt) {
      if (window.GLArNodeEditor) window.GLArNodeEditor.palette(S, from, prt);
    }

    function endLink(e) {
      var L = link;
      link = null;
      tmpLine('');
      clearTgt();
      if (!L.moved) { askNew(L.from, L.port); return; }   // reiner Tipp wie bisher
      noClick = true;
      setTimeout(function () { noClick = false; }, 400);
      var t = e.type === 'pointercancel' ? null : nodeAt(e.clientX, e.clientY);
      var to = t ? t.getAttribute('data-k') : '';
      if (!to) { askNew(L.from, L.port); return; }
      if (to === L.from) return;
      var tn = S.node(to);
      if (!tn) return;
      if (S.isStart(tn.type)) { err('Das Startelement hat keinen Eingang'); return; }
      if (reaches(S, to, L.from)) { err('Das w\u00fcrde einen Kreis ergeben'); return; }
      S.connect(L.from, L.port, to);
      S.draw();
    }

    function endDrag(e) {
      if (link) { endLink(e); return; }
      if (!drag) return;
      var wasNode = !drag.pan ? drag.key : null;
      area.classList.remove('pan');
      if (wasNode && moved) S.markDirty();
      drag = null;
      if (wasNode && !moved) openNode(wasNode);
    }
    area.addEventListener('pointerup', endDrag);
    area.addEventListener('pointercancel', endDrag);

    area.addEventListener('click', function (e) {
      if (noClick) { noClick = false; return; }
      // Ausgaenge werden vollstaendig ueber pointerup bedient — sonst ginge
      // die Auswahl nach dem Verbinden ein zweites Mal auf.
      if (e.target.closest && e.target.closest('[data-port]')) return;
      var z = e.target.closest ? e.target.closest('[data-z]') : null;
      if (z) {
        S.view.z = Math.max(0.4, Math.min(1.6, S.view.z + (+z.getAttribute('data-z') * 0.15)));
        apply(S);
        return;
      }
      // Verbindung loesen: ohne Rueckfrage, das Plus stellt sie sofort wieder her.
      var cut = e.target.closest ? e.target.closest('[data-cut]') : null;
      if (cut) {
        var parts = cut.getAttribute('data-cut').split('|');
        S.disconnect(parts[0], parts[1]);
        S.draw();
        return;
      }
      var del = e.target.closest ? e.target.closest('[data-del]') : null;
      if (del) {
        if (!confirm('Element wirklich entfernen?')) return;
        S.removeNode(del.getAttribute('data-del'));
        return;
      }
      var nEl = e.target.closest ? e.target.closest('.gl-arcv-n') : null;
      if (nEl && !moved) openNode(nEl.getAttribute('data-k'));
    });

    area.addEventListener('wheel', function (e) {
      e.preventDefault();
      S.view.z = Math.max(0.4, Math.min(1.6, S.view.z + (e.deltaY > 0 ? -0.08 : 0.08)));
      apply(S);
    }, { passive: false });
  }

  window.GLArCanvas = { render: render };
})();
