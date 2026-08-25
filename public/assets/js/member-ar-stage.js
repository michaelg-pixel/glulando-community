/**
 * member-ar-stage.js v1.3 (25.08.2026)
 * v1.3: SPEICHERN UND VEROEFFENTLICHEN LAUFEN JETZT UEBER POST.
 *       Vorher: PUT fuer den Graphen, PATCH fuer den Status. Beides kommt
 *       nicht zuverlaessig durch — Proxys und Firewalls lassen gerne nur
 *       GET/POST durch, und nicht jede Fassung des API-Clients kennt
 *       API.put/API.patch (dann ist der Aufruf schlicht undefined und
 *       scheitert lautlos). Das Backend nimmt beide Wege entgegen
 *       (POST /flows/{id}/graph, POST /flows/{id}/status).
 * v1.2: Veroeffentlichen/Pausieren auf der Buehne.
 * v1.1: Elementeschiene links (GLArPalette).
 *
 * Vollbild-Buehne einer Kampagne. Haelt den Zustand (Knoten, Kanten) im
 * Speicher, zeichnen tut GLArCanvas, bearbeiten GLArNodeEditor.
 *
 * WARUM KEINE EIGENE ROUTE: ungespeicherte Aenderungen leben hier im
 * Speicher. Ein Routenwechsel (oder Zurueck-Wisch) wuerde sie verlieren.
 *
 * Kein MutationObserver.
 */
(function () {
  'use strict';

  var ok = function (m) { if (typeof Toast !== 'undefined') Toast.success(m); };
  var err = function (m) { if (typeof Toast !== 'undefined') Toast.error(m); };
  var esc = function (s) {
    if (window.GLAutoresponder && window.GLAutoresponder.esc) return window.GLAutoresponder.esc(s);
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  };

  var STARTS = ['start_doi', 'start_tag', 'start_purchase', 'start_manual'];

  function styles() {
    if (document.getElementById('gl-arst-styles')) return;
    var css =
      '.gl-arst{position:fixed;inset:0;z-index:10060;background:#F1F5F9;display:flex;flex-direction:column;font-family:inherit}' +
      '.gl-arst-bar{display:flex;align-items:center;gap:8px;padding:9px 12px;background:#fff;border-bottom:1px solid #e2e8f0;flex-shrink:0}' +
      '.gl-arst-name{flex:1;min-width:0;font-size:14px;font-weight:700;color:#0f172a;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}' +
      '.gl-arst-st{font-size:11px;font-weight:600;padding:3px 8px;border-radius:99px;background:#ECFEFF;color:#155E75;flex-shrink:0}' +
      '.gl-arst-st.dirty{background:#FEF3C7;color:#92400E}' +
      '.gl-arst-st.live{background:#DCFCE7;color:#166534}' +
      '.gl-arst-b{border:1px solid #e2e8f0;background:#fff;color:#334155;border-radius:9px;padding:8px 12px;font-size:13px;font-weight:600;cursor:pointer;font-family:inherit;flex-shrink:0;line-height:1}' +
      '.gl-arst-b.pri{background:#0891B2;border-color:#0891B2;color:#fff}' +
      '.gl-arst-b.go{background:#16a34a;border-color:#16a34a;color:#fff}' +
      '.gl-arst-b:disabled{opacity:.5;cursor:default}' +
      '.gl-arst-body{flex:1;display:flex;min-height:0}' +
      '.gl-arst-host{flex:1;position:relative;overflow:hidden;touch-action:none}' +
      '@media(max-width:760px){.gl-arst-body{flex-direction:column}}' +
      '.gl-arst-foot{display:flex;gap:8px;padding:9px 12px;background:#fff;border-top:1px solid #e2e8f0;flex-shrink:0;align-items:center}' +
      '.gl-arst-foot .sp{flex:1}' +
      '.gl-arst-hint{font-size:11.5px;color:#94a3b8;line-height:1.4;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}' +
      '@media(max-width:560px){.gl-arst-b{padding:8px 10px;font-size:12.5px}.gl-arst-hint{display:none}}' +
      'body.gl-ar-dark .gl-arst{background:#0B1220}' +
      'body.gl-ar-dark .gl-arst-bar,body.gl-ar-dark .gl-arst-foot{background:#111C33;border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-arst-name{color:#f1f5f9}' +
      'body.gl-ar-dark .gl-arst-b{background:#0B1220;color:#e2e8f0;border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-arst-b.pri{background:#0891B2;border-color:#0891B2;color:#fff}';
    var s = document.createElement('style');
    s.id = 'gl-arst-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  /** Naechster freier Schluessel: n1, n2, ... Nie einen alten wiederverwenden. */
  function nextKey(nodes) {
    var max = 0;
    nodes.forEach(function (n) {
      var m = /^n(\d+)$/.exec(n.key);
      if (m && +m[1] > max) max = +m[1];
    });
    return 'n' + (max + 1);
  }

  function meta(S, type) {
    for (var i = 0; i < S.catalog.length; i++) if (S.catalog[i].type === type) return S.catalog[i];
    return null;
  }

  /** Ebene = Abstand zum Start, Geschwister nebeneinander. */
  function layout(S) {
    var start = null;
    S.nodes.forEach(function (n) { if (STARTS.indexOf(n.type) >= 0) start = n; });
    if (!start) return;

    var next = {};
    S.edges.forEach(function (e) { (next[e.from] = next[e.from] || []).push(e.to); });

    var depth = {};
    var queue = [[start.key, 0]];
    depth[start.key] = 0;
    while (queue.length) {
      var cur = queue.shift();
      (next[cur[0]] || []).forEach(function (to) {
        if (depth[to] !== undefined) return;
        depth[to] = cur[1] + 1;
        queue.push([to, cur[1] + 1]);
      });
    }
    var perRow = {};
    S.nodes.forEach(function (n) {
      var d = depth[n.key];
      if (d === undefined) d = 99; // nicht verbunden: eigene Spur unten
      perRow[d] = perRow[d] || 0;
      n.x = 60 + perRow[d] * 240;
      n.y = 50 + d * 160;
      perRow[d]++;
    });
    S.markDirty();
  }

  function build(S) {
    var el = document.createElement('div');
    el.className = 'gl-arst';
    el.innerHTML =
      '<div class="gl-arst-bar">' +
        '<button class="gl-arst-b" data-act="close">\u2190</button>' +
        '<div class="gl-arst-name">' + esc(S.flow.name) + '</div>' +
        '<span class="gl-arst-st" id="gl-arst-state">Entwurf</span>' +
        '<button class="gl-arst-b pri" data-act="save">Speichern</button>' +
      '</div>' +
      '<div class="gl-arst-body">' +
        '<aside id="gl-arp"></aside>' +
        '<div class="gl-arst-host" id="gl-arst-host"></div>' +
      '</div>' +
      '<div class="gl-arst-foot">' +
        '<button class="gl-arst-b" data-act="tidy">Anordnen</button>' +
        '<button class="gl-arst-b go" data-act="publish" id="gl-arst-pub">Ver\u00f6ffentlichen</button>' +
        '<span class="sp"></span>' +
        '<span class="gl-arst-hint">Element antippen zum Bearbeiten, ' +
          '\u201e+\u201c am Rand verbindet weiter.</span>' +
      '</div>';
    return el;
  }

  function markState(S) {
    var b = document.getElementById('gl-arst-state');
    if (b) {
      var live = S.flow.status === 'active';
      b.textContent = S._dirty ? 'Nicht gespeichert'
        : (live ? 'Aktiv' : (S.flow.status === 'paused' ? 'Pausiert' : 'Entwurf'));
      b.classList.toggle('dirty', !!S._dirty);
      b.classList.toggle('live', !S._dirty && live);
    }
    var p = document.getElementById('gl-arst-pub');
    if (p) p.textContent = S.flow.status === 'active' ? 'Pausieren' : 'Ver\u00f6ffentlichen';
  }

  async function save(S, quiet) {
    var btn = S.el.querySelector('[data-act="save"]');
    btn.disabled = true;
    btn.textContent = 'Speichert\u2026';
    var res = null, msg = '';
    try {
      // Bewusst POST: PUT kommt nicht ueberall durch, und nicht jede Fassung
      // des Clients hat API.put ueberhaupt. Das Backend nimmt beides.
      res = await API.post('/member/autoresponder/flows/' + S.id + '/graph',
        { nodes: S.nodes, edges: S.edges });
    } catch (e) {
      res = null;
      msg = (e && e.message) ? e.message : '';
    }
    btn.disabled = false;
    btn.textContent = 'Speichern';
    if (!res) { err(msg || 'Speichern fehlgeschlagen'); return false; }

    S._dirty = false;
    S.changed = true;
    // warn = gespeichert, aber noch nicht startklar. Kein Fehler, nur Hinweis.
    if (res.warn) { S.flow.status = 'draft'; err(res.warn); }
    else if (!quiet) ok('Gespeichert');
    markState(S);
    return true;
  }

  /**
   * Erst speichern, dann Status schalten. Andernfalls wuerde das Backend den
   * zuletzt gespeicherten (womoeglich aelteren) Graphen pruefen und der
   * Nutzer bekaeme eine Meldung, die nicht zu dem passt, was er sieht.
   */
  async function publish(S) {
    var btn = document.getElementById('gl-arst-pub');
    var toActive = S.flow.status !== 'active';
    if (toActive && !(await save(S, true))) return;

    btn.disabled = true;
    var old = btn.textContent;
    btn.textContent = '\u2026';
    var res = null, msg = '';
    try {
      res = await API.post('/member/autoresponder/flows/' + S.id + '/status',
        { status: toActive ? 'active' : 'paused' });
    } catch (e) {
      res = null;
      msg = (e && e.message) ? e.message : '';
    }
    btn.disabled = false;
    btn.textContent = old;
    // Das Backend lehnt unfertige Ablaeufe mit Klartext ab ("Es fehlt ein
    // Startelement", "Der Ablauf laeuft im Kreis"). Der Text steht bereits
    // im Toast des API-Clients — hier nur der Notnagel.
    if (!res) { err(msg || 'Ver\u00f6ffentlichen fehlgeschlagen'); return; }

    S.flow.status = toActive ? 'active' : 'paused';
    S.changed = true;
    markState(S);
    ok(toActive ? 'Kampagne l\u00e4uft' : 'Kampagne pausiert');
  }

  async function open(id, onClose) {
    if (!id) return;
    styles();

    var data = null;
    try { data = await API.get('/member/autoresponder/flows/' + id); } catch (e) { data = null; }
    if (!data || !data.flow) { err('Kampagne nicht gefunden'); return; }

    var S = {
      id: id,
      flow: data.flow,
      nodes: data.flow.nodes || [],
      edges: data.flow.edges || [],
      catalog: data.catalog || [],
      sel: null,
      _dirty: false,
      changed: false
    };

    var vp = data.flow.viewport || {};
    S.view = { x: +vp.x || 20, y: +vp.y || 20, z: +vp.z || 1 };

    S.meta = function (t) { return meta(S, t); };
    S.markDirty = function () { S._dirty = true; markState(S); };
    S.node = function (k) {
      for (var i = 0; i < S.nodes.length; i++) if (S.nodes[i].key === k) return S.nodes[i];
      return null;
    };
    S.isStart = function (t) { return STARTS.indexOf(t) >= 0; };

    /** Legt einen Knoten an und haengt ihn optional an einen Ausgang. */
    S.addNode = function (type, fromKey, port) {
      var m = meta(S, type);
      if (!m) return null;
      if (S.isStart(type)) { err('Es darf nur ein Startelement geben'); return null; }
      var base = fromKey ? S.node(fromKey) : null;
      var n = {
        key: nextKey(S.nodes),
        type: type,
        config: {},
        x: base ? base.x + (port === 'no' ? 200 : 0) : 320,
        // Ohne Vorgaenger versetzt ablegen, sonst stapeln sich die Kaesten.
        y: base ? base.y + 160 : 220 + (S.nodes.length % 6) * 30
      };
      S.nodes.push(n);
      if (fromKey) S.connect(fromKey, port || 'out', n.key);
      S.markDirty();
      return n;
    };

    /** Ablage per Ziehen: Koordinaten kommen von der Buehne. */
    S.addNodeAt = function (type, x, y) {
      var m = meta(S, type);
      if (!m || S.isStart(type)) return null;
      var n = {
        key: nextKey(S.nodes), type: type, config: {},
        x: Math.max(0, Math.round(x / 10) * 10),
        y: Math.max(0, Math.round(y / 10) * 10)
      };
      S.nodes.push(n);
      S.markDirty();
      return n;
    };

    /**
     * Startelement austauschen statt ein zweites anzulegen. Die Kanten des
     * alten Starts bleiben — der Ablauf dahinter aendert sich ja nicht.
     */
    S.setStart = function (type) {
      if (!S.isStart(type)) return null;
      var cur = null;
      S.nodes.forEach(function (n) { if (S.isStart(n.type)) cur = n; });
      if (!cur) {
        var n0 = { key: nextKey(S.nodes), type: type, config: {}, x: 80, y: 80 };
        S.nodes.push(n0);
        S.markDirty();
        return n0;
      }
      if (cur.type === type) return cur;
      cur.type = type;
      cur.config = {};   // Tag/Produkt des alten Ausloesers passt nicht mehr
      S.markDirty();
      return cur;
    };

    /** Je Ausgang genau ein Weg — ein zweiter ersetzt den ersten. */
    S.connect = function (from, port, to) {
      if (from === to) return;
      S.edges = S.edges.filter(function (e) {
        return !(e.from === from && e.port === port);
      });
      S.edges.push({ from: from, port: port, to: to });
      S.markDirty();
    };

    S.disconnect = function (from, port) {
      S.edges = S.edges.filter(function (e) {
        return !(e.from === from && e.port === port);
      });
      S.markDirty();
    };

    S.edgeAt = function (from, port) {
      for (var i = 0; i < S.edges.length; i++) {
        if (S.edges[i].from === from && S.edges[i].port === port) return S.edges[i];
      }
      return null;
    };

    S.removeNode = function (k) {
      var n = S.node(k);
      if (!n) return;
      if (S.isStart(n.type)) { err('Das Startelement bleibt'); return; }
      S.nodes = S.nodes.filter(function (x) { return x.key !== k; });
      S.edges = S.edges.filter(function (e) { return e.from !== k && e.to !== k; });
      if (S.sel === k) S.sel = null;
      S.markDirty();
      S.draw();
    };

    S.draw = function () {
      var host = document.getElementById('gl-arst-host');
      if (!host) return;
      if (window.GLArCanvas) window.GLArCanvas.render(host, S);
      else host.innerHTML = '<div class="gl-ar-empty">B\u00fchne wird geladen\u2026</div>';
    };

    S.save = function () { return save(S); };

    S.el = build(S);
    document.body.appendChild(S.el);

    // Ohne Koordinaten (frisch angelegt oder von Hermes) einmal ordnen.
    var unplaced = S.nodes.filter(function (n) { return !n.x && !n.y; }).length;
    if (unplaced > 1) { layout(S); S._dirty = false; }

    function close() {
      if (S._dirty && !confirm('Es gibt ungespeicherte \u00c4nderungen. Trotzdem schliessen?')) return;
      S.el.remove();
      if (S.changed && onClose) onClose();
    }

    S.el.addEventListener('click', function (e) {
      var b = e.target.closest ? e.target.closest('[data-act]') : null;
      if (!b) return;
      var a = b.getAttribute('data-act');
      if (a === 'close') close();
      else if (a === 'save') save(S);
      else if (a === 'publish') publish(S);
      else if (a === 'tidy') { layout(S); S.draw(); }
    });

    markState(S);
    if (window.GLArPalette) window.GLArPalette.render(document.getElementById('gl-arp'), S);
    S.draw();
  }

  window.GLArStage = { open: open, layout: layout };
})();
