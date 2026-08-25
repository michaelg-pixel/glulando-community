/**
 * member-ar-flows.js v1.0 (25.08.2026)
 *
 * Uebersicht der grafischen Kampagnen. Wird von member-autoresponder.js
 * ueber window.GLArFlows aufgerufen.
 *
 * Backend: /api/v1/member/autoresponder/flows
 *
 * ABGRENZUNG ZU SEQUENZEN: die Sequenz ist eine gerade Kette von Mails.
 * Eine Kampagne ist ein Ablauf mit Verzweigungen (Bedingung, Tags, Warten).
 * Beide bleiben nebeneinander bestehen — die Sequenz ist der schnelle Weg,
 * die Kampagne der maechtige.
 *
 * DIE BUEHNE IST KEINE EIGENE ROUTE, sondern eine Vollbild-Ebene ueber
 * dieser Liste (GLArStage). Grund: die Buehne haelt ungespeicherte
 * Aenderungen im Speicher; ein Routenwechsel wuerde sie verlieren, und
 * jeder Zurueck-Wisch waere ein Datenverlust.
 *
 * Kein MutationObserver. Neu geladen wird nur nach echten Aenderungen.
 */
(function () {
  'use strict';

  var esc = function (s) {
    if (window.GLAutoresponder && window.GLAutoresponder.esc) return window.GLAutoresponder.esc(s);
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  };
  var ok = function (m) { if (typeof Toast !== 'undefined') Toast.success(m); };
  var err = function (m) { if (typeof Toast !== 'undefined') Toast.error(m); };

  var _catalog = [];

  var LBL = { draft: 'Entwurf', active: 'Aktiv', paused: 'Pausiert' };

  function events() {
    return _catalog.filter(function (c) { return c.group === 'event'; });
  }

  function styles() {
    if (document.getElementById('gl-arf-styles')) return;
    var css =
      '.gl-arf-top{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:12px}' +
      '.gl-arf-add{background:#0891B2;color:#fff;border:0;border-radius:9px;padding:9px 15px;' +
        'font-size:13px;font-weight:700;cursor:pointer;font-family:inherit;flex-shrink:0}' +
      '.gl-arf-list{display:flex;flex-direction:column;gap:9px}' +
      '.gl-arf-c{display:flex;align-items:flex-start;gap:11px;padding:13px 14px;' +
        'background:var(--card-bg,#fff);border:1px solid var(--border,#e5e7eb);border-radius:12px}' +
      '.gl-arf-main{flex:1;min-width:0;cursor:pointer}' +
      '.gl-arf-n{font-size:14px;font-weight:700;color:var(--text,#1e293b);' +
        'overflow:hidden;text-overflow:ellipsis;white-space:nowrap}' +
      '.gl-arf-badge{display:inline-block;margin-top:5px;padding:3px 9px;border-radius:99px;' +
        'font-size:11px;font-weight:600;background:#ECFEFF;color:#155E75}' +
      '.gl-arf-badge.on{background:#DCFCE7;color:#166534}' +
      '.gl-arf-badge.pa{background:#FEF3C7;color:#92400E}' +
      '.gl-arf-meta{font-size:11.5px;color:var(--text-muted,#94a3b8);margin-top:6px}' +
      '.gl-arf-sw{flex-shrink:0;width:42px;height:24px;border-radius:99px;border:0;padding:0;' +
        'background:#cbd5e1;position:relative;cursor:pointer;transition:background .18s;margin-top:2px}' +
      '.gl-arf-sw::after{content:"";position:absolute;top:3px;left:3px;width:18px;height:18px;' +
        'border-radius:50%;background:#fff;transition:transform .18s}' +
      '.gl-arf-sw.on{background:#0891B2}' +
      '.gl-arf-sw.on::after{transform:translateX(18px)}' +
      '.gl-arf-sw:disabled{opacity:.5;cursor:default}' +
      '.gl-arf-form{margin-bottom:12px;padding:14px;background:var(--card-bg,#fff);' +
        'border:1px solid var(--border,#e5e7eb);border-radius:12px}' +
      '.gl-arf-lbl{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.4px;' +
        'color:var(--text-muted,#94a3b8);margin:0 0 6px}' +
      '.gl-arf-in,.gl-arf-sel{width:100%;box-sizing:border-box;padding:10px 12px;font-size:14px;' +
        'border:1px solid var(--border,#e2e8f0);border-radius:9px;background:var(--card-bg,#fff);' +
        'color:var(--text,#1e293b);font-family:inherit}' +
      '.gl-arf-hint{font-size:11.5px;color:var(--text-muted,#94a3b8);margin-top:6px;line-height:1.5}' +
      '.gl-arf-row{display:flex;gap:8px;margin-top:14px}' +
      '.gl-arf-row button{flex:1;padding:11px;border-radius:9px;font-size:13px;font-weight:700;' +
        'cursor:pointer;font-family:inherit;border:1px solid var(--border,#e2e8f0);' +
        'background:var(--card-bg,#fff);color:var(--text-muted,#64748b)}' +
      '.gl-arf-row button.pri{background:#0891B2;color:#fff;border-color:#0891B2}' +
      '.gl-arf-row button:disabled{opacity:.55;cursor:default}' +
      'body.gl-ar-dark .gl-arf-c,body.gl-ar-dark .gl-arf-form{background:#111C33;border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-arf-n{color:#f1f5f9}' +
      'body.gl-ar-dark .gl-arf-badge{background:rgba(34,211,238,.16);color:#a5f3fc}' +
      'body.gl-ar-dark .gl-arf-in,body.gl-ar-dark .gl-arf-sel{background:#0B1220;color:#e2e8f0;' +
        'border-color:#1e2d4d}';
    var s = document.createElement('style');
    s.id = 'gl-arf-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function card(f) {
    var cls = f.status === 'active' ? ' on' : (f.status === 'paused' ? ' pa' : '');
    var meta = f.node_count + (f.node_count === 1 ? ' Element' : ' Elemente');
    if (f.running > 0) meta += ' \u00b7 ' + f.running + ' laufend';
    if (f.ai_generated) meta += ' \u00b7 von Hermes';

    return '<div class="gl-arf-c" data-id="' + f.id + '">' +
      '<div class="gl-arf-main" data-open="' + f.id + '">' +
        '<div class="gl-arf-n">' + esc(f.name) + '</div>' +
        '<span class="gl-arf-badge' + cls + '">' + esc(LBL[f.status] || f.status) + '</span>' +
        '<div class="gl-arf-meta">' + esc(meta) + '</div>' +
      '</div>' +
      '<button class="gl-arf-sw' + (f.status === 'active' ? ' on' : '') + '" type="button" ' +
        'data-tog="' + f.id + '" data-on="' + (f.status === 'active' ? '1' : '0') + '" ' +
        'aria-label="' + (f.status === 'active' ? 'Pausieren' : 'Starten') + '"></button>' +
    '</div>';
  }

  function form() {
    var opts = events().map(function (t) {
      return '<option value="' + esc(t.type) + '">' + esc(t.label) + '</option>';
    }).join('');
    return '<div class="gl-arf-form" id="gl-arf-form">' +
      '<div class="gl-arf-lbl">Name</div>' +
      '<input class="gl-arf-in" id="gl-arf-name" maxlength="120" placeholder="z.\u00a0B. Produkt-Kampagne">' +
      '<div class="gl-arf-lbl" style="margin-top:14px">Startelement</div>' +
      '<select class="gl-arf-sel" id="gl-arf-start">' + opts + '</select>' +
      '<div class="gl-arf-hint" id="gl-arf-hint"></div>' +
      '<div class="gl-arf-row">' +
        '<button type="button" id="gl-arf-cancel">Abbrechen</button>' +
        '<button type="button" class="pri" id="gl-arf-save">Anlegen</button>' +
      '</div></div>';
  }

  function syncForm(root) {
    var sel = root.querySelector('#gl-arf-start');
    var box = root.querySelector('#gl-arf-hint');
    if (!sel || !box) return;
    var list = events();
    var hint = '';
    for (var i = 0; i < list.length; i++) if (list[i].type === sel.value) hint = list[i].hint;
    box.textContent = hint || '';
  }

  async function create(root, reload) {
    var btn = root.querySelector('#gl-arf-save');
    var name = (root.querySelector('#gl-arf-name').value || '').trim();
    var start = root.querySelector('#gl-arf-start').value;
    if (!name) { err('Bitte einen Namen vergeben'); return; }

    btn.disabled = true;
    btn.textContent = 'Wird angelegt\u2026';
    var res = null;
    try {
      res = await API.post('/member/autoresponder/flows', { name: name, start: start });
    } catch (e) { res = null; }

    if (!res || !res.id) {
      btn.disabled = false;
      btn.textContent = 'Anlegen';
      err('Kampagne konnte nicht angelegt werden');
      return;
    }
    ok('Kampagne angelegt');
    // Direkt auf die Buehne: mit nur einem Startelement kann sie nichts tun.
    if (window.GLArStage) window.GLArStage.open(res.id, reload);
    else reload();
  }

  async function toggle(btn, reload) {
    var id = btn.getAttribute('data-tog');
    var on = btn.getAttribute('data-on') === '1';
    btn.disabled = true;
    var res = null, msg = '';
    try {
      res = await API.patch('/member/autoresponder/flows/' + id,
        { status: on ? 'paused' : 'active' });
    } catch (e) {
      res = null;
      msg = (e && e.message) ? e.message : '';
    }
    btn.disabled = false;
    // Das Backend lehnt unfertige Kampagnen mit Klartext ab. Der wird
    // unveraendert gezeigt — sonst raetselt der Nutzer, warum nichts geht.
    if (!res) { err(msg || 'Nicht ge\u00e4ndert'); return; }
    ok(on ? 'Kampagne pausiert' : 'Kampagne gestartet');
    reload();
  }

  async function render(root) {
    if (!root) return;
    styles();
    var G = window.GLAutoresponder || {};
    var r = null;
    try { r = await API.get('/member/autoresponder/flows'); } catch (e) { r = null; }
    if (!r) {
      root.innerHTML = '<div class="gl-ar-empty">Kampagnen gerade nicht erreichbar.</div>';
      return;
    }
    if (!_catalog.length) {
      try {
        var c = await API.get('/member/autoresponder/flows/catalog');
        _catalog = (c && c.catalog) || [];
      } catch (e) { _catalog = []; }
    }
    var list = r.flows || [];

    root.innerHTML =
      (G.head ? G.head('Kampagnen') : '') +
      '<div class="gl-arf-top">' +
        '<div class="gl-ar-note">' + list.length +
          (list.length === 1 ? ' Kampagne' : ' Kampagnen') + '</div>' +
        '<button class="gl-arf-add" id="gl-arf-new">+ Neue Kampagne</button>' +
      '</div>' +
      '<div id="gl-arf-formwrap"></div>' +
      (list.length
        ? '<div class="gl-arf-list">' + list.map(card).join('') + '</div>'
        : '<div class="gl-ar-empty">Noch keine Kampagne.<br>' +
          'Eine Kampagne verbindet Mails, Wartezeiten und Bedingungen ' +
          'zu einem Ablauf.</div>');

    var reload = function () { render(root); };

    root.querySelector('#gl-arf-new').onclick = function () {
      var w = root.querySelector('#gl-arf-formwrap');
      if (w.innerHTML) { w.innerHTML = ''; return; }
      if (!events().length) { err('Elemente konnten nicht geladen werden'); return; }
      w.innerHTML = form();
      syncForm(root);
      root.querySelector('#gl-arf-start').onchange = function () { syncForm(root); };
      root.querySelector('#gl-arf-cancel').onclick = function () { w.innerHTML = ''; };
      root.querySelector('#gl-arf-save').onclick = function () { create(root, reload); };
      root.querySelector('#gl-arf-name').focus();
    };

    // Nur EINMAL binden: root bleibt ueber Neuaufbauten dasselbe Element,
    // ein Listener je Render wuerde sich stapeln.
    if (!root._glArfBound) {
      root._glArfBound = true;
      root.addEventListener('click', function (e) {
        var rl = function () { render(root); };
        var t = e.target.closest ? e.target.closest('[data-tog]') : null;
        if (t) { toggle(t, rl); return; }
        var o = e.target.closest ? e.target.closest('[data-open]') : null;
        if (!o) return;
        if (window.GLArStage) window.GLArStage.open(o.getAttribute('data-open'), rl);
        else err('B\u00fchne wird noch geladen');
      });
    }
  }

  window.GLArFlows = { render: render, catalog: function () { return _catalog; } };
})();
