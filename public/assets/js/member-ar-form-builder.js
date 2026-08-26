/**
 * member-ar-form-builder.js v1.0 (26.08.2026)
 *
 * Editor fuer Anmeldeformulare: Liste, Buehne, Palette, Live-Vorschau.
 * Backend: /api/v1/member/autoresponder/forms
 *
 * WARUM TIPPEN STATT ZIEHEN AUF DEM HANDY: echtes Drag&Drop braucht dort
 * einen langen Druck und blockiert das Scrollen — auf einer Buehne mit
 * zwanzig Elementen ist das unbenutzbar. Deshalb: Palette antippen legt
 * das Element ans Ende, Sortieren ueber Pfeile am Element. Am Rechner
 * kommt zusaetzlich echtes Ziehen dazu (HTML5-Drag, nur dort aktiv).
 *
 * DIE BUEHNE IST DIE VORSCHAU. Ein getrennter Vorschau-Knopf wuerde auf
 * einem Handybildschirm nur Platz kosten; stattdessen sieht der Kunde das
 * fertige Formular und tippt direkt auf ein Element, um es zu bearbeiten.
 *
 * KEIN MutationObserver (CPU-Freeze), Praefix gl-fb- fuer alles.
 * Aussehen und Vorschau liegen in member-ar-form-view.js.
 * Die Eigenschaften eines Elements oeffnet member-ar-form-props.js —
 * fehlt die Datei, bleibt der Editor bedienbar, nur ohne Feinjustierung.
 */
(function () {
  'use strict';

  var PATH = '/autoresponder/formulare';
  var API_BASE = '/member/autoresponder/forms';

  var _cat = null;     // Antwort von GET /forms
  var _form = null;    // aktuell offenes Formular
  var _dirty = false;
  var _tab = null;     // aktive Gruppe in der Palette

  /** Darstellung liegt in member-ar-form-view.js. */
  function V() { return window.GLArFormView || null; }

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }

  function ok(m) { if (window.Toast && Toast.success) Toast.success(m); }
  function err(m) { if (window.Toast && Toast.error) Toast.error(m); }

  /** DELETE heisst nicht in jeder Fassung des Clients gleich. */
  function apiDel(url) {
    if (API.delete) return API.delete(url);
    if (API.del) return API.del(url);
    return API.request('DELETE', url);
  }

  // ── Elemente hinzufuegen / bewegen ───────────────────────────────
  function addField(key, isBlock) {
    if ((_form.fields || []).length >= (_cat.max_fields || 25)) {
      err('Mehr Elemente sind nicht vorgesehen.');
      return;
    }
    if (isBlock) {
      _form.fields.push({ type: key, text: '', url: '', size: key === 'headline' ? 22 : 16 });
    } else {
      var c = (_cat.catalog || []).filter(function (x) { return x.key === key; })[0];
      if (!c) return;
      _form.fields.push({
        type: c.type, field: c.key, store: c.store, label: c.label,
        placeholder: '', required: !!c.required, options: (c.options || []).slice(), width: 'full'
      });
    }
    _dirty = true;
    paint();
    var st = document.getElementById('gl-fb-stage');
    if (st) st.scrollIntoView({ block: 'end', behavior: 'smooth' });
  }

  function move(i, dir) {
    var f = _form.fields, j = i + dir;
    if (j < 0 || j >= f.length) return;
    var tmp = f[i]; f[i] = f[j]; f[j] = tmp;
    _dirty = true;
    paint();
  }

  /**
   * Das E-Mail-Feld bleibt. Ohne es gibt es keine Anmeldung — und das
   * Backend wuerde das Formular ohnehin ablehnen. Besser hier freundlich
   * abfangen als beim Speichern mit einer Fehlermeldung.
   */
  function remove(i) {
    var el = _form.fields[i];
    if (el && el.field === 'email') {
      err('Das E-Mail-Feld wird für die Anmeldung gebraucht.');
      return;
    }
    _form.fields.splice(i, 1);
    _dirty = true;
    paint();
  }

  // ── Speichern ────────────────────────────────────────────────────
  async function save(publish) {
    var nin = document.getElementById('gl-fb-name');
    if (nin) _form.name = nin.value;
    if (publish != null) _form.status = publish ? 'live' : 'draft';

    try {
      var r = await API.post(API_BASE, {
        id: _form.id || 0,
        name: _form.name,
        status: _form.status,
        fields: _form.fields,
        design: _form.design,
        settings: _form.settings
      });
      if (r && r.form) _form = r.form;
      _dirty = false;
      ok('Gespeichert.');
      paint();
    } catch (e) {
      err((e && e.message) || 'Speichern fehlgeschlagen.');
    }
  }

  // ── Ansichten ────────────────────────────────────────────────────
  function listView(root) {
    var rows = (_cat.forms || []).map(function (f) {
      return '<div class="gl-fb-card"><div class="gl-fb-row" data-open="' + f.id + '">' +
        '<div style="flex:1;min-width:0"><div class="gl-fb-nm">' + esc(f.name) + '</div>' +
        '<div class="gl-fb-mt">' + f.submits + ' Anmeldungen · ' + f.views + ' Aufrufe</div></div>' +
        '<span class="gl-fb-chip ' + (f.status === 'live' ? 'on">Live' : 'off">Entwurf') + '</span>' +
        '</div></div>';
    }).join('');

    root.innerHTML = '<div class="gl-fb">' +
      '<h1 class="gl-fb-h1">Formulare</h1>' +
      '<p class="gl-fb-sub">Bau dir ein Anmeldeformular aus fertigen Bausteinen. ' +
      'Frag nur ab, was du wirklich brauchst — jedes zusätzliche Pflichtfeld kostet Anmeldungen.</p>' +
      (rows || '<div class="gl-fb-empty">Noch kein Formular angelegt.</div>') +
      '<button class="gl-fb-btn" type="button" id="gl-fb-new" style="margin-top:12px">' +
      'Neues Formular</button></div>';
  }

  function editorView(root) {
    var v = V();
    if (!v) {
      root.innerHTML = '<div class="gl-fb"><div class="gl-fb-empty">Editor wird geladen. ' +
        'Bitte die Seite neu laden.</div></div>';
      return;
    }
    root.innerHTML = '<div class="gl-fb">' +
      '<div class="gl-fb-top">' +
        '<button class="gl-fb-back" type="button" id="gl-fb-close" aria-label="Zurück">‹</button>' +
        '<input class="gl-fb-nin" id="gl-fb-name" type="text" maxlength="120" value="' +
          esc(_form.name || '') + '" placeholder="Name des Formulars">' +
      '</div>' +
      '<p class="gl-fb-sub">Tippe unten auf einen Baustein, um ihn anzuhängen. ' +
      'Tippe auf ein Element auf der Bühne, um es zu bearbeiten.</p>' +
      v.stage(_form) +
      '<button class="gl-fb-btn ghost" type="button" id="gl-fb-design">Aussehen &amp; Einstellungen</button>' +
      '<button class="gl-fb-btn ' + (_form.status === 'live' ? 'ghost' : '') + '" type="button" ' +
        'id="gl-fb-pub">' + (_form.status === 'live' ? 'Auf Entwurf zurücksetzen' : 'Veröffentlichen') +
      '</button>' +
      (_form.id ? '<button class="gl-fb-btn dngr" type="button" id="gl-fb-del">Formular löschen</button>' : '') +
      '</div>' +
      v.palette(_cat, _form, _tab) +
      '<button class="gl-fb-save" type="button" id="gl-fb-save">Speichern</button>';
  }

  function paint() {
    var root = document.getElementById('gl-fb-root');
    if (!root) return;
    if (_form) editorView(root); else listView(root);
  }

  // ── Ereignisse (delegiert, genau EINMAL) ─────────────────────────
  function bind(root) {
    if (!root || root.__glFbBound) return;
    root.__glFbBound = true;

    root.addEventListener('click', function (e) {
      var t = e.target;
      if (!t || !t.closest) return;
      var b;

      if ((b = t.closest('[data-open]'))) { open(+b.getAttribute('data-open')); return; }
      if (t.closest('#gl-fb-new')) { open(0); return; }
      if (t.closest('#gl-fb-close')) { close(); return; }
      if (t.closest('#gl-fb-save')) { save(null); return; }
      if (t.closest('#gl-fb-pub')) { save(_form.status !== 'live'); return; }
      if (t.closest('#gl-fb-del')) { del(); return; }
      if (t.closest('#gl-fb-design')) { openProps(-1); return; }

      if ((b = t.closest('[data-tab]'))) { _tab = b.getAttribute('data-tab'); paint(); return; }
      if ((b = t.closest('[data-add]'))) {
        addField(b.getAttribute('data-add'), b.getAttribute('data-block') === '1');
        return;
      }
      // Werkzeuge VOR dem Element pruefen, sonst oeffnet jeder Pfeil
      // zusaetzlich die Einstellungen.
      if ((b = t.closest('[data-mv]'))) {
        e.stopPropagation();
        move(+b.getAttribute('data-i'), +b.getAttribute('data-mv'));
        return;
      }
      if ((b = t.closest('[data-rm]'))) {
        e.stopPropagation();
        remove(+b.getAttribute('data-rm'));
        return;
      }
      if ((b = t.closest('.gl-fb-el'))) { openProps(+b.getAttribute('data-i')); return; }
    });

    root.addEventListener('input', function (e) {
      if (e.target && e.target.id === 'gl-fb-name') _dirty = true;
    });

    // Ziehen nur mit Maus — auf Touchgeraeten uebernehmen die Pfeile.
    var from = -1;
    root.addEventListener('dragstart', function (e) {
      var el = e.target && e.target.closest && e.target.closest('.gl-fb-el');
      if (!el) return;
      from = +el.getAttribute('data-i');
      el.classList.add('drag');
    });
    root.addEventListener('dragover', function (e) { e.preventDefault(); });
    root.addEventListener('drop', function (e) {
      var el = e.target && e.target.closest && e.target.closest('.gl-fb-el');
      if (!el || from < 0) return;
      e.preventDefault();
      var to = +el.getAttribute('data-i');
      if (to !== from) {
        var m = _form.fields.splice(from, 1)[0];
        _form.fields.splice(to, 0, m);
        _dirty = true;
        paint();
      }
      from = -1;
    });
    root.addEventListener('dragend', function () {
      from = -1;
      var d = root.querySelector('.gl-fb-el.drag');
      if (d) d.classList.remove('drag');
    });
  }

  /** Eigenschaften liegen in member-ar-form-props.js — fehlt sie, kein Absturz. */
  function openProps(i) {
    var p = window.GLArFormProps;
    if (p && p.open) p.open(_form, i, function () { _dirty = true; paint(); });
    else err('Einstellungen sind noch nicht geladen. Bitte die Seite neu laden.');
  }

  async function open(id) {
    if (!id) {
      _form = {
        id: 0, name: 'Anmeldeformular', status: 'draft',
        fields: JSON.parse(JSON.stringify(_cat.starter || [])),
        design: Object.assign({}, _cat.design || {}),
        settings: Object.assign({}, _cat.settings || {})
      };
      _dirty = true;
      paint();
      return;
    }
    try {
      var r = await API.get(API_BASE + '/' + id);
      _form = (r && r.form) || null;
      _dirty = false;
      paint();
    } catch (e) {
      err('Formular konnte nicht geladen werden.');
    }
  }

  async function close() {
    if (_dirty && !confirm('Änderungen verwerfen?')) return;
    _form = null;
    _dirty = false;
    await load();
  }

  async function del() {
    if (!_form.id || !confirm('Formular wirklich löschen?')) return;
    try {
      await apiDel(API_BASE + '/' + _form.id);
      _form = null;
      _dirty = false;
      await load();
      ok('Gelöscht.');
    } catch (e) {
      err('Löschen fehlgeschlagen.');
    }
  }

  async function load() {
    try { _cat = await API.get(API_BASE); } catch (e) { _cat = null; }
    var root = document.getElementById('gl-fb-root');
    if (!root) return;
    if (!_cat) {
      root.innerHTML = '<div class="gl-fb"><div class="gl-fb-empty">Bereich gerade nicht ' +
        'erreichbar. Falls du den Autoresponder noch nicht aktiviert hast, starte auf der ' +
        'Übersicht.</div></div>';
      return;
    }
    paint();
  }

  async function Page(_, el) {
    if (!el) return;
    if (V()) V().styles();
    if (window.Layout && Layout.setTitle) Layout.setTitle('Formulare');
    el.innerHTML = '<div id="gl-fb-root"><div class="gl-fb">' +
      '<div class="skeleton" style="height:210px;border-radius:14px"></div></div></div>';
    bind(document.getElementById('gl-fb-root'));
    _form = null;
    await load();
  }

  if (typeof Router !== 'undefined' && Router.add) Router.add(PATH, Page, { auth: true });

  window.GLArFormBuilder = {
    repaint: paint,
    current: function () { return _form; },
    catalog: function () { return _cat; }
  };

  // ── Menueeintrag neben "Anmeldeformular" ─────────────────────────
  var IC = '<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" ' +
    'stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
    '<rect x="3" y="4" width="18" height="16" rx="2.5"/><path d="M7 9h10"/><path d="M7 13h6"/>' +
    '<circle cx="17" cy="16" r="1.6"/></svg>';

  function railSync() {
    var rail = document.getElementById('gl-ar-rail');
    if (!rail || rail.querySelector('[data-go="' + PATH + '"]')) return;
    var after = rail.querySelector('[data-go="/autoresponder/formular"]');
    var b = document.createElement('button');
    b.className = 'gl-arn-i';
    b.type = 'button';
    b.setAttribute('data-go', PATH);
    b.innerHTML = IC + '<span>Formulare</span>';
    if (after && after.parentNode) after.parentNode.insertBefore(b, after.nextSibling);
    else {
      var sp = rail.querySelector('div.gl-arn-sp');
      if (!sp || !sp.parentNode) return;
      sp.parentNode.insertBefore(b, sp);
    }
    if (location.pathname === PATH) b.classList.add('on');
  }
  setInterval(railSync, 500);
  railSync();
})();
