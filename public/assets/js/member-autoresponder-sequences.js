/**
 * member-autoresponder-sequences.js v1.0 (25.08.2026)
 *
 * Sequenzen-Uebersicht des Autoresponders. Wird von member-autoresponder.js
 * ueber window.GLAutoresponderSequences aufgerufen.
 *
 * Backend: /api/v1/member/autoresponder/sequences
 *
 * WARUM DER SCHALTER IN DER LISTE SITZT: Aktivieren und Pausieren ist der
 * haeufigste Vorgang ueberhaupt. Ihn ins Detail zu verstecken wuerde bei
 * jedem Stop zwei zusaetzliche Schritte kosten.
 *
 * Das Backend lehnt das Aktivieren ohne Schritt ab und liefert dazu einen
 * Klartext. Der wird unveraendert angezeigt statt durch ein allgemeines
 * "Fehler" ersetzt — sonst raetselt der Nutzer, warum nichts passiert.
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

  var _triggers = [];

  function label(v) {
    for (var i = 0; i < _triggers.length; i++) if (_triggers[i].value === v) return _triggers[i].label;
    return v;
  }

  function styles() {
    if (document.getElementById('gl-ars-styles')) return;
    var css =
      '.gl-ars-top{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:12px}' +
      '.gl-ars-add{background:#0891B2;color:#fff;border:0;border-radius:9px;padding:9px 15px;' +
        'font-size:13px;font-weight:700;cursor:pointer;font-family:inherit;flex-shrink:0}' +
      '.gl-ars-list{display:flex;flex-direction:column;gap:9px}' +
      '.gl-ars-c{display:flex;align-items:flex-start;gap:11px;padding:13px 14px;' +
        'background:var(--card-bg,#fff);border:1px solid var(--border,#e5e7eb);border-radius:12px}' +
      '.gl-ars-main{flex:1;min-width:0;cursor:pointer}' +
      '.gl-ars-n{font-size:14px;font-weight:700;color:var(--text,#1e293b);' +
        'overflow:hidden;text-overflow:ellipsis;white-space:nowrap}' +
      '.gl-ars-badge{display:inline-block;margin-top:5px;padding:3px 9px;border-radius:99px;' +
        'font-size:11px;font-weight:600;background:#ECFEFF;color:#155E75}' +
      '.gl-ars-meta{font-size:11.5px;color:var(--text-muted,#94a3b8);margin-top:6px}' +
      '.gl-ars-sw{flex-shrink:0;width:42px;height:24px;border-radius:99px;border:0;padding:0;' +
        'background:#cbd5e1;position:relative;cursor:pointer;transition:background .18s;margin-top:2px}' +
      '.gl-ars-sw::after{content:"";position:absolute;top:3px;left:3px;width:18px;height:18px;' +
        'border-radius:50%;background:#fff;transition:transform .18s}' +
      '.gl-ars-sw.on{background:#0891B2}' +
      '.gl-ars-sw.on::after{transform:translateX(18px)}' +
      '.gl-ars-sw:disabled{opacity:.5;cursor:default}' +
      /* Anlegen */
      '.gl-ars-form{margin-bottom:12px;padding:14px;background:var(--card-bg,#fff);' +
        'border:1px solid var(--border,#e5e7eb);border-radius:12px}' +
      '.gl-ars-lbl{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.4px;' +
        'color:var(--text-muted,#94a3b8);margin:0 0 6px}' +
      '.gl-ars-in,.gl-ars-sel{width:100%;box-sizing:border-box;padding:10px 12px;font-size:14px;' +
        'border:1px solid var(--border,#e2e8f0);border-radius:9px;background:var(--card-bg,#fff);' +
        'color:var(--text,#1e293b);font-family:inherit}' +
      '.gl-ars-hint{font-size:11.5px;color:var(--text-muted,#94a3b8);margin-top:6px;line-height:1.5}' +
      '.gl-ars-row{display:flex;gap:8px;margin-top:14px}' +
      '.gl-ars-row button{flex:1;padding:11px;border-radius:9px;font-size:13px;font-weight:700;' +
        'cursor:pointer;font-family:inherit;border:1px solid var(--border,#e2e8f0);' +
        'background:var(--card-bg,#fff);color:var(--text-muted,#64748b)}' +
      '.gl-ars-row button.pri{background:#0891B2;color:#fff;border-color:#0891B2}' +
      '.gl-ars-row button:disabled{opacity:.55;cursor:default}' +
      'body.gl-ar-dark .gl-ars-c,body.gl-ar-dark .gl-ars-form{background:#111C33;border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-ars-n{color:#f1f5f9}' +
      'body.gl-ar-dark .gl-ars-badge{background:rgba(34,211,238,.16);color:#a5f3fc}' +
      'body.gl-ar-dark .gl-ars-in,body.gl-ar-dark .gl-ars-sel{background:#0B1220;color:#e2e8f0;' +
        'border-color:#1e2d4d}';
    var s = document.createElement('style');
    s.id = 'gl-ars-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function card(s) {
    var tag = (s.trigger_config && s.trigger_config.tag) ? ' \u00b7 ' + esc(s.trigger_config.tag) : '';
    var meta = s.steps + (s.steps === 1 ? ' Schritt' : ' Schritte');
    if (s.running > 0) meta += ' \u00b7 ' + s.running + ' laufend';
    if (s.steps === 0) meta = 'Noch kein Schritt angelegt';

    return '<div class="gl-ars-c" data-id="' + s.id + '">' +
      '<div class="gl-ars-main" data-open="' + s.id + '">' +
        '<div class="gl-ars-n">' + esc(s.name) + '</div>' +
        '<span class="gl-ars-badge">' + esc(label(s.trigger_type)) + tag + '</span>' +
        '<div class="gl-ars-meta">' + esc(meta) + '</div>' +
      '</div>' +
      '<button class="gl-ars-sw' + (s.active ? ' on' : '') + '" type="button" ' +
        'data-tog="' + s.id + '" data-on="' + (s.active ? '1' : '0') + '" ' +
        'aria-label="' + (s.active ? 'Pausieren' : 'Starten') + '"></button>' +
    '</div>';
  }

  function form() {
    var opts = _triggers.map(function (t) {
      return '<option value="' + esc(t.value) + '">' + esc(t.label) + '</option>';
    }).join('');
    return '<div class="gl-ars-form" id="gl-ars-form">' +
      '<div class="gl-ars-lbl">Name</div>' +
      '<input class="gl-ars-in" id="gl-ars-name" maxlength="120" placeholder="z.\u00a0B. Willkommensserie">' +
      '<div class="gl-ars-lbl" style="margin-top:14px">Ausl\u00f6ser</div>' +
      '<select class="gl-ars-sel" id="gl-ars-trig">' + opts + '</select>' +
      '<div class="gl-ars-hint" id="gl-ars-hint"></div>' +
      '<div id="gl-ars-tagbox" style="display:none;margin-top:12px">' +
        '<div class="gl-ars-lbl">Tag</div>' +
        '<input class="gl-ars-in" id="gl-ars-tag" maxlength="60" placeholder="z.\u00a0B. webinar-angemeldet">' +
      '</div>' +
      '<div class="gl-ars-row">' +
        '<button type="button" id="gl-ars-cancel">Abbrechen</button>' +
        '<button type="button" class="pri" id="gl-ars-save">Anlegen</button>' +
      '</div></div>';
  }

  function syncForm(root) {
    var sel = root.querySelector('#gl-ars-trig');
    if (!sel) return;
    var t = null;
    for (var i = 0; i < _triggers.length; i++) if (_triggers[i].value === sel.value) t = _triggers[i];
    root.querySelector('#gl-ars-hint').textContent = t ? t.hint : '';
    root.querySelector('#gl-ars-tagbox').style.display = (t && t.needs_tag) ? '' : 'none';
  }

  async function create(root, reload) {
    var btn = root.querySelector('#gl-ars-save');
    var name = (root.querySelector('#gl-ars-name').value || '').trim();
    var trig = root.querySelector('#gl-ars-trig').value;
    var tagEl = root.querySelector('#gl-ars-tag');
    var tag = tagEl ? (tagEl.value || '').trim() : '';

    if (!name) { err('Bitte einen Namen vergeben'); return; }
    if (trig === 'tag_added' && !tag) { err('Bitte den Tag angeben'); return; }

    btn.disabled = true;
    btn.textContent = 'Wird angelegt\u2026';
    var res = null;
    try {
      res = await API.post('/member/autoresponder/sequences', {
        name: name, trigger_type: trig, trigger_config: { tag: tag }
      });
    } catch (e) { res = null; }

    if (!res || !res.id) {
      btn.disabled = false;
      btn.textContent = 'Anlegen';
      err('Sequenz konnte nicht angelegt werden');
      return;
    }
    ok('Sequenz angelegt');
    // Direkt ins Detail: ohne Schritt kann sie nichts tun, der naechste
    // Handgriff ist immer derselbe.
    if (window.GLArSeqDetail) window.GLArSeqDetail.open(res.id, reload);
    reload();
  }

  async function toggle(btn, reload) {
    var id = btn.getAttribute('data-tog');
    var on = btn.getAttribute('data-on') === '1';
    btn.disabled = true;
    var res = null, msg = '';
    try {
      res = await API.patch('/member/autoresponder/sequences/' + id, { active: !on });
    } catch (e) {
      res = null;
      msg = (e && e.message) ? e.message : '';
    }
    btn.disabled = false;
    if (!res) { err(msg || 'Nicht ge\u00e4ndert'); return; }
    btn.classList.toggle('on', !on);
    btn.setAttribute('data-on', on ? '0' : '1');
    ok(on ? 'Sequenz pausiert' : 'Sequenz gestartet');
    reload();
  }

  async function render(root) {
    if (!root) return;
    styles();
    var G = window.GLAutoresponder || {};
    var r = null;
    try { r = await API.get('/member/autoresponder/sequences'); } catch (e) { r = null; }
    if (!r) {
      root.innerHTML = '<div class="gl-ar-empty">Sequenzen gerade nicht erreichbar.</div>';
      return;
    }
    _triggers = r.triggers || [];
    var list = r.sequences || [];

    root.innerHTML =
      (G.head ? G.head('Sequenzen') : '') +
      '<div class="gl-ars-top">' +
        '<div class="gl-ar-note">' + list.length +
          (list.length === 1 ? ' Sequenz' : ' Sequenzen') + '</div>' +
        '<button class="gl-ars-add" id="gl-ars-new">+ Neue Sequenz</button>' +
      '</div>' +
      '<div id="gl-ars-formwrap"></div>' +
      (list.length
        ? '<div class="gl-ars-list">' + list.map(card).join('') + '</div>'
        : '<div class="gl-ar-empty">Noch keine Sequenz.<br>' +
          'Eine Sequenz schreibt Kontakte nach einem Ausl\u00f6ser automatisch an.</div>');

    var reload = function () { render(root); };

    root.querySelector('#gl-ars-new').onclick = function () {
      var w = root.querySelector('#gl-ars-formwrap');
      if (w.innerHTML) { w.innerHTML = ''; return; }
      w.innerHTML = form();
      syncForm(root);
      root.querySelector('#gl-ars-trig').onchange = function () { syncForm(root); };
      root.querySelector('#gl-ars-cancel').onclick = function () { w.innerHTML = ''; };
      root.querySelector('#gl-ars-save').onclick = function () { create(root, reload); };
      root.querySelector('#gl-ars-name').focus();
    };

    // Nur EINMAL binden. root bleibt ueber Neuaufbauten hinweg dasselbe
    // Element — ein Listener je Render wuerde sich stapeln und jeden Klick
    // mehrfach ausloesen.
    if (!root._glArsBound) {
      root._glArsBound = true;
      root.addEventListener('click', function (e) {
        var rl = function () { render(root); };
        var t = e.target.closest ? e.target.closest('[data-tog]') : null;
        if (t) { toggle(t, rl); return; }
        var o = e.target.closest ? e.target.closest('[data-open]') : null;
        if (o && window.GLArSeqDetail) window.GLArSeqDetail.open(o.getAttribute('data-open'), rl);
      });
    }
  }

  window.GLAutoresponderSequences = { render: render };
})();
