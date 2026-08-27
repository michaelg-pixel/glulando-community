/**
 * member-ar-tags.js v1.1 (27.08.2026)
 *
 * Bereich "Tags": Merkmale anlegen, umbenennen, einfaerben, loeschen.
 * Backend: /api/v1/member/autoresponder/tags/manage (Liste mit Zaehlern),
 * POST /tags, PATCH /tags/{id}, POST /tags/{id}/delete.
 *
 * v1.1: Farbwahl zeichnet die Liste NICHT neu, sondern setzt nur die
 *       Markierung um. Ein Neuzeichnen haette den bereits getippten
 *       Namen aus dem Eingabefeld geworfen. Loeschfrage steht jetzt
 *       unter der betroffenen Zeile, nicht darueber.
 *
 * DER SCHLUESSEL IST NICHT EDITIERBAR und wird nur angezeigt. Sequenzen,
 * Kampagnen und Formulare verweisen darauf; eine Aenderung wuerde
 * laufende Automationen ins Leere laufen lassen. Umbenannt wird die
 * Anzeige (label).
 *
 * ZWEISTUFIGES LOESCHEN statt confirm(): der Systemdialog reisst auf dem
 * Telefon den Kontext weg und ist nicht gestaltbar. Die Zeile fragt
 * stattdessen selbst nach und nennt die Zahl der betroffenen Kontakte.
 *
 * SYSTEM-MERKMALE sind umbenennbar, aber nicht loeschbar — der
 * Loeschknopf fehlt dort ganz, statt zu erscheinen und dann zu meckern.
 *
 * Eigenes CSS (gl-tag-), mobil einspaltig, 16px in Eingaben (sonst zoomt
 * iOS). Kein MutationObserver (CPU-Freeze) — setInterval mit Waechter.
 */
(function () {
  'use strict';

  var PATH = '/autoresponder/tags';
  var CONTACTS_PATH = '/autoresponder/kontakte';
  var API_BASE = '/member/autoresponder/tags';
  var COLORS = ['#0891B2', '#6366F1', '#8B5CF6', '#EC4899',
                '#F59E0B', '#10B981', '#EF4444', '#64748B'];

  var _tags = [];
  var _newColor = COLORS[0];
  var _editId = 0;
  var _editColor = '';
  var _delId = 0;
  var _busy = false;
  var _root = null;

  function G() { return window.GLAutoresponder || {}; }

  function esc(s) {
    var g = G();
    if (g.esc) return g.esc(s);
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }

  function nav(p) {
    var g = G();
    if (g.nav) g.nav(p);
    else if (typeof Router !== 'undefined' && Router.navigate) Router.navigate(p);
    else location.href = p;
  }

  function toast(kind, msg) {
    if (typeof Toast === 'undefined' || !msg) return;
    if (kind === 'error') { if (Toast.error) Toast.error(msg); }
    else if (Toast.success) Toast.success(msg);
  }

  // ── Styles ───────────────────────────────────────────────────────
  function styles() {
    if (document.getElementById('gl-tag-styles')) return;
    var css =
      '.gl-tag-wrap{max-width:640px;margin:0 auto;padding:16px}' +
      '.gl-tag-h1{font-size:19px;font-weight:700;margin:0 0 4px;color:var(--text,#1e293b)}' +
      '.gl-tag-lead{font-size:13px;line-height:1.6;color:var(--text-muted,#64748b);margin:0 0 14px}' +
      '.gl-tag-card{background:var(--card-bg,#fff);border:1px solid var(--border,#e5e7eb);' +
        'border-radius:12px;padding:14px;margin-bottom:12px}' +
      '.gl-tag-lbl{display:block;font-size:11px;font-weight:700;text-transform:uppercase;' +
        'letter-spacing:.5px;color:var(--text-muted,#94a3b8);margin:0 0 6px}' +
      '.gl-tag-in{width:100%;box-sizing:border-box;padding:12px 13px;font-size:16px;' +
        'font-family:inherit;border:1px solid var(--border,#e2e8f0);border-radius:11px;' +
        'background:var(--card-bg,#fff);color:var(--text,#0f172a)}' +
      '.gl-tag-in:focus{outline:2px solid #22D3EE;outline-offset:-1px}' +
      '.gl-tag-pal{display:flex;flex-wrap:wrap;gap:8px;margin:10px 0 12px}' +
      '.gl-tag-sw{width:28px;height:28px;border-radius:50%;border:2px solid transparent;' +
        'cursor:pointer;padding:0;flex-shrink:0}' +
      '.gl-tag-sw.on{border-color:var(--text,#0f172a);box-shadow:0 0 0 2px var(--card-bg,#fff) inset}' +
      '.gl-tag-btn{width:100%;background:#0891B2;color:#fff;border:0;font-weight:700;' +
        'font-size:14.5px;padding:13px;border-radius:11px;cursor:pointer;font-family:inherit}' +
      '.gl-tag-btn:disabled{opacity:.55;cursor:default}' +
      '.gl-tag-row{display:flex;align-items:center;gap:11px;padding:11px 0;' +
        'border-bottom:1px solid var(--border,#eef2f7)}' +
      '.gl-tag-row:last-child{border-bottom:0}' +
      '.gl-tag-dot{width:11px;height:11px;border-radius:50%;flex-shrink:0}' +
      '.gl-tag-main{flex:1;min-width:0}' +
      '.gl-tag-name{font-size:14.5px;font-weight:600;color:var(--text,#0f172a);' +
        'overflow:hidden;text-overflow:ellipsis;white-space:nowrap}' +
      '.gl-tag-sub{font-size:11.5px;color:var(--text-muted,#94a3b8);margin-top:2px;' +
        'overflow:hidden;text-overflow:ellipsis;white-space:nowrap}' +
      '.gl-tag-sys{display:inline-block;font-size:10px;font-weight:700;letter-spacing:.4px;' +
        'background:rgba(99,102,241,.14);color:#4F46E5;border-radius:5px;padding:1px 5px;' +
        'margin-left:6px;vertical-align:1px}' +
      '.gl-tag-act{display:flex;gap:6px;flex-shrink:0}' +
      '.gl-tag-ib{width:34px;height:34px;border-radius:9px;border:1px solid var(--border,#e2e8f0);' +
        'background:transparent;color:var(--text-muted,#64748b);cursor:pointer;display:flex;' +
        'align-items:center;justify-content:center;padding:0}' +
      '.gl-tag-ib.danger{color:#DC2626;border-color:rgba(220,38,38,.3)}' +
      '.gl-tag-ask{font-size:12.5px;line-height:1.55;color:#9A3412;background:#FFF7ED;' +
        'border-radius:10px;padding:10px 11px;margin:0 0 10px}' +
      '.gl-tag-ask b{display:block;margin-bottom:7px}' +
      '.gl-tag-ask-btns{display:flex;gap:8px}' +
      '.gl-tag-mini{flex:1;border:0;border-radius:9px;padding:9px;font-size:13px;font-weight:700;' +
        'cursor:pointer;font-family:inherit;background:#DC2626;color:#fff}' +
      '.gl-tag-mini.ghost{background:transparent;color:var(--text-muted,#64748b);' +
        'border:1px solid var(--border,#e2e8f0)}' +
      '.gl-tag-empty{padding:30px 14px;text-align:center;font-size:13.5px;line-height:1.6;' +
        'color:var(--text-muted,#94a3b8)}' +
      'body.gl-ar-dark .gl-tag-h1{color:#f1f5f9}' +
      'body.gl-ar-dark .gl-tag-card{background:#111C33;border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-tag-row{border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-tag-name{color:#e2e8f0}' +
      'body.gl-ar-dark .gl-tag-in{background:#0B1220;border-color:#1e2d4d;color:#e2e8f0}' +
      'body.gl-ar-dark .gl-tag-ib{border-color:#1e2d4d;color:#94a3b8}' +
      'body.gl-ar-dark .gl-tag-ask{background:rgba(245,158,11,.16);color:#fcd34d}';
    var s = document.createElement('style');
    s.id = 'gl-tag-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  // ── Bausteine ────────────────────────────────────────────────────
  var IC_EDIT = '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" ' +
    'stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
    '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/></svg>';
  var IC_DEL = '<svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" ' +
    'stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
    '<path d="M3 6h18"/><path d="M8 6V4h8v2"/><path d="M19 6l-1 14H6L5 6"/></svg>';

  function palette(sel, attr) {
    var h = '<div class="gl-tag-pal">';
    for (var i = 0; i < COLORS.length; i++) {
      h += '<button type="button" class="gl-tag-sw' + (COLORS[i] === sel ? ' on' : '') +
        '" style="background:' + COLORS[i] + '" ' + attr + '="' + COLORS[i] + '"></button>';
    }
    return h + '</div>';
  }

  function rowView(t) {
    if (_editId === t.id) {
      return '<div class="gl-tag-row" style="display:block">' +
        '<input class="gl-tag-in" id="gl-tag-edit-in" type="text" maxlength="60" value="' +
          esc(t.label) + '">' +
        palette(_editColor, 'data-ec') +
        '<div class="gl-tag-ask-btns">' +
          '<button class="gl-tag-mini" style="background:#0891B2" data-save="' + t.id + '">Speichern</button>' +
          '<button class="gl-tag-mini ghost" data-cancel="1">Abbrechen</button>' +
        '</div></div>';
    }

    var ask = '';
    if (_delId === t.id) {
      ask = '<div class="gl-tag-ask"><b>Wirklich l\u00f6schen?</b>' +
        'Der Tag wird bei ' + t.contacts + ' Kontakt' + (t.contacts === 1 ? '' : 'en') +
        ' entfernt. Die Kontakte selbst bleiben.' +
        '<div class="gl-tag-ask-btns" style="margin-top:9px">' +
          '<button class="gl-tag-mini" data-yes="' + t.id + '">L\u00f6schen</button>' +
          '<button class="gl-tag-mini ghost" data-no="1">Behalten</button>' +
        '</div></div>';
    }

    // Die Frage steht UNTER der Zeile, auf die sie sich bezieht.
    return '<div class="gl-tag-row"' + (ask ? ' style="border-bottom:0"' : '') + '>' +
      '<span class="gl-tag-dot" style="background:' + esc(t.color || '#94a3b8') + '"></span>' +
      '<div class="gl-tag-main">' +
        '<div class="gl-tag-name">' + esc(t.label) +
          (t.is_system ? '<span class="gl-tag-sys">SYSTEM</span>' : '') + '</div>' +
        '<div class="gl-tag-sub">' + t.contacts + ' Kontakte \u00b7 ' + esc(t.tag_key) + '</div>' +
      '</div>' +
      '<div class="gl-tag-act">' +
        '<button class="gl-tag-ib" data-edit="' + t.id + '" aria-label="Umbenennen">' + IC_EDIT + '</button>' +
        (t.is_system ? '' :
          '<button class="gl-tag-ib danger" data-del="' + t.id + '" aria-label="L\u00f6schen">' +
          IC_DEL + '</button>') +
      '</div></div>' + ask;
  }

  function paint(keepNew) {
    if (!_root) return;
    var list = _tags.length
      ? _tags.map(rowView).join('')
      : '<div class="gl-tag-empty">Noch keine Tags. Lege oben deinen ersten an \u2014 ' +
        'zum Beispiel <b>Interessent</b> oder <b>Kunde</b>.</div>';

    _root.innerHTML = '<div class="gl-tag-wrap">' +
      '<h1 class="gl-tag-h1">Tags</h1>' +
      '<p class="gl-tag-lead">Tags sind Merkmale an deinen Kontakten. Du kannst damit ' +
        'Sequenzen starten, Kampagnen verzweigen und deine Liste filtern.</p>' +

      '<div class="gl-tag-card">' +
        '<label class="gl-tag-lbl" for="gl-tag-new">Neuer Tag</label>' +
        '<input class="gl-tag-in" id="gl-tag-new" type="text" maxlength="60" ' +
          'placeholder="z.\u2009B. Interessent" value="' + esc(keepNew || '') + '">' +
        palette(_newColor, 'data-nc') +
        '<button class="gl-tag-btn" type="button" id="gl-tag-add">Anlegen</button>' +
      '</div>' +

      '<div class="gl-tag-card">' +
        '<label class="gl-tag-lbl">Vorhanden (' + _tags.length + ')</label>' +
        list +
      '</div>' +

      '<button class="gl-tag-btn" type="button" id="gl-tag-toc" ' +
        'style="background:transparent;color:#0E7490;border:1px solid var(--border,#e2e8f0)">' +
        'Zu den Kontakten</button></div>';

    var ed = document.getElementById('gl-tag-edit-in');
    if (ed) { ed.focus(); ed.setSelectionRange(ed.value.length, ed.value.length); }
  }

  /** Farbwahl ohne Neuzeichnen — sonst ginge der getippte Name verloren. */
  function mark(btn) {
    var p = btn.parentNode;
    if (!p) return;
    var sw = p.querySelectorAll('.gl-tag-sw');
    for (var i = 0; i < sw.length; i++) sw[i].classList.remove('on');
    btn.classList.add('on');
  }

  // ── Verhalten ────────────────────────────────────────────────────
  function bind(root) {
    if (root.__glTagBound) return;
    root.__glTagBound = true;

    root.addEventListener('click', function (e) {
      var b = e.target && e.target.closest ? e.target.closest('button') : null;
      if (!b) return;

      var v;
      if ((v = b.getAttribute('data-nc'))) { _newColor = v; mark(b); return; }
      if ((v = b.getAttribute('data-ec'))) { _editColor = v; mark(b); return; }
      if ((v = b.getAttribute('data-edit'))) {
        var t = find(+v);
        _editId = +v; _delId = 0;
        _editColor = (t && t.color) || COLORS[0];
        paint(newVal()); return;
      }
      if (b.getAttribute('data-cancel')) { _editId = 0; paint(newVal()); return; }
      if ((v = b.getAttribute('data-save'))) { save(+v); return; }
      if ((v = b.getAttribute('data-del'))) { _delId = +v; _editId = 0; paint(newVal()); return; }
      if (b.getAttribute('data-no')) { _delId = 0; paint(newVal()); return; }
      if ((v = b.getAttribute('data-yes'))) { remove(+v); return; }
      if (b.id === 'gl-tag-add') { add(b); return; }
      if (b.id === 'gl-tag-toc') { nav(CONTACTS_PATH); return; }
    });

    root.addEventListener('keydown', function (e) {
      if (e.key !== 'Enter') return;
      var id = e.target && e.target.id;
      if (id === 'gl-tag-new') { e.preventDefault(); add(document.getElementById('gl-tag-add')); }
      else if (id === 'gl-tag-edit-in' && _editId) { e.preventDefault(); save(_editId); }
    });
  }

  function newVal() {
    var el = document.getElementById('gl-tag-new');
    return el ? el.value : '';
  }

  function find(id) {
    for (var i = 0; i < _tags.length; i++) if (_tags[i].id === id) return _tags[i];
    return null;
  }

  function apply(res) {
    if (res && res.tags) _tags = res.tags;
    _editId = 0; _delId = 0;
    paint('');
  }

  async function add(btn) {
    if (_busy) return;
    var label = newVal().trim();
    if (!label) { toast('error', 'Bitte einen Namen eingeben.'); return; }

    _busy = true;
    if (btn) { btn.disabled = true; btn.textContent = 'Wird angelegt\u2026'; }
    var r = null;
    try { r = await API.post(API_BASE, { label: label, color: _newColor }); } catch (ex) { r = null; }
    _busy = false;

    if (!r) { if (btn) { btn.disabled = false; btn.textContent = 'Anlegen'; } return; }
    toast('success', 'Tag angelegt.');
    apply(r);
  }

  async function save(id) {
    if (_busy) return;
    var el = document.getElementById('gl-tag-edit-in');
    var label = el ? (el.value || '').trim() : '';
    if (!label) { toast('error', 'Bitte einen Namen eingeben.'); return; }

    _busy = true;
    var r = null;
    try { r = await API.patch(API_BASE + '/' + id, { label: label, color: _editColor }); }
    catch (ex) { r = null; }
    _busy = false;

    if (!r) return;
    toast('success', 'Tag gespeichert.');
    apply(r);
  }

  async function remove(id) {
    if (_busy) return;
    _busy = true;
    var r = null;
    try { r = await API.post(API_BASE + '/' + id + '/delete', {}); } catch (ex) { r = null; }
    _busy = false;

    if (!r) return;
    toast('success', 'Tag gel\u00f6scht.');
    apply(r);
  }

  // ── Einstieg ─────────────────────────────────────────────────────
  async function render(el) {
    if (!el) return;
    styles();
    _root = el;
    _editId = 0; _delId = 0; _newColor = COLORS[0];
    el.innerHTML = '<div class="gl-tag-wrap">' +
      '<div class="skeleton" style="height:200px;border-radius:14px"></div></div>';

    var s = null;
    try { s = await API.get(API_BASE + '/manage'); } catch (e) { s = null; }

    if (!s) {
      el.innerHTML = '<div class="gl-tag-wrap"><div class="gl-tag-empty">' +
        'Bereich gerade nicht erreichbar. Falls du den Autoresponder noch nicht ' +
        'aktiviert hast, starte auf der \u00dcbersicht.</div></div>';
      return;
    }
    _tags = s.tags || [];
    bind(el);
    paint('');
  }

  async function Page(_, el) {
    if (typeof Layout !== 'undefined' && Layout.setTitle) Layout.setTitle('Tags');
    await render(el);
  }

  if (typeof Router !== 'undefined' && Router.add) {
    Router.add(PATH, Page, { auth: true });
  }

  // ── Menueeintrag in der Schiene (Muster: nav-domain-patch) ────────
  var IC_TAG = '<svg viewBox="0 0 24 24" width="17" height="17" fill="none" ' +
    'stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
    '<path d="M20.6 13.4 12 22l-9-9V3h10l7.6 7.6a2 2 0 0 1 0 2.8z"/>' +
    '<circle cx="7.5" cy="7.5" r="1.4"/></svg>';

  function railSync() {
    var rail = document.getElementById('gl-ar-rail');
    if (!rail || rail.querySelector('[data-go="' + PATH + '"]')) return;

    // Direkt hinter die Kontakte: Tags sind ein Merkmal daran.
    var anchor = rail.querySelector('[data-go="' + CONTACTS_PATH + '"]');
    if (!anchor || !anchor.parentNode) return;

    var b = document.createElement('button');
    b.className = 'gl-arn-i';
    b.type = 'button';
    b.setAttribute('data-go', PATH);
    b.innerHTML = IC_TAG + '<span>Tags</span>';
    anchor.parentNode.insertBefore(b, anchor.nextSibling);
    if (location.pathname === PATH) b.classList.add('on');
  }
  setInterval(railSync, 500);
  railSync();

  // ── Kachel auf der Startseite ────────────────────────────────────
  (function patchTiles() {
    var g = window.GLAutoresponder;
    if (!g || !g.tiles || g.__tagTiles) {
      if (!g || !g.tiles) return setTimeout(patchTiles, 300);
      return;
    }
    var orig = g.tiles;
    g.__tagTiles = true;
    g.tiles = function () {
      var html = orig.apply(null, arguments);
      if (typeof html !== 'string' || html.indexOf(PATH) !== -1) return html;
      var tile = '<button class="gl-ar-tile" data-go="' + PATH + '">' +
        '<span class="gl-ar-tile-ic">\uD83C\uDFF7\uFE0F</span><span>' +
        '<span class="gl-ar-tile-t">Tags</span>' +
        '<span class="gl-ar-tile-s" style="display:block">Merkmale verwalten</span>' +
        '</span></button>';
      var i = html.lastIndexOf('</div>');
      return i === -1 ? html + tile : html.slice(0, i) + tile + html.slice(i);
    };
  })();
})();
