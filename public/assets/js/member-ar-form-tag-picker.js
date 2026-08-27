/**
 * member-ar-form-tag-picker.js v1.0 (27.08.2026)
 *
 * Im Formular-Editor unter "Verhalten" stand bisher ein leeres Textfeld:
 * der Kunde musste den Tag-Schluessel aus dem Kopf richtig tippen. Ein
 * Tippfehler legte still einen zweiten Tag an, und die daran haengende
 * Sequenz startete nie. Hier wird daraus eine Auswahl der bereits
 * angelegten Tags — plus die Moeglichkeit, direkt einen neuen anzulegen.
 *
 * WARUM ADDITIV: member-ar-form-props.js baut das Blatt komplett selbst
 * und ist bereits umfangreich. Diese Datei haengt sich nur an das
 * vorhandene Feld und laesst dessen Datenfluss unangetastet: der Wert
 * wird weiterhin in DAS Originalfeld geschrieben, danach ein input-
 * Ereignis ausgeloest. Damit greift apply() der Props-Datei wie zuvor,
 * und das Speichern bleibt Sache des Editors.
 *
 * DAS ORIGINALFELD BLEIBT IM DOM (nur ausgeblendet). Der Props-Handler
 * sucht Felder ueber sh.querySelector([data-k]) — waere es entfernt,
 * liefe die Farb- und Zahlenlogik ins Leere.
 *
 * EIN TAG JE FORMULAR: das Backend (ArFormService::sanitizeSettings,
 * ArOptinController) fuehrt genau einen Schluessel. Mehrfachauswahl waere
 * eine Aenderung an Speicherformat, Renderer und Annahme — bewusst nicht
 * hier mitgemacht.
 *
 * Kein MutationObserver (CPU-Freeze) — setInterval mit Waechterflagge.
 */
(function () {
  'use strict';

  var API_LIST = '/member/autoresponder/tags/manage';
  var API_ADD  = '/member/autoresponder/tags';
  var NEW = '__new';

  var _tags = null;      // null = noch nicht geladen
  var _busy = false;

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }

  /** Gleiche Regel wie MemberArTagsController::slug — nur zum Wiederfinden. */
  function slug(s) {
    var v = String(s || '').toLowerCase();
    v = v.replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue').replace(/ß/g, 'ss');
    v = v.replace(/[^a-z0-9]+/g, '-');
    return v.replace(/^-+|-+$/g, '').slice(0, 60);
  }

  function styles() {
    if (document.getElementById('gl-tp-styles')) return;
    var css =
      '.gl-tp-sel{width:100%;box-sizing:border-box;padding:10px 12px;font-size:16px;' +
        'font-family:inherit;border:1px solid var(--border,#e2e8f0);border-radius:10px;' +
        'background:var(--card-bg,#fff);color:var(--text,#0f172a)}' +
      '.gl-tp-new{display:flex;gap:8px;margin-top:8px}' +
      '.gl-tp-new .gl-fp-in{flex:1;min-width:0}' +
      '.gl-tp-add{flex:0 0 auto;border:0;border-radius:10px;padding:0 14px;font-size:13px;' +
        'font-weight:700;background:#0891B2;color:#fff;cursor:pointer;font-family:inherit}' +
      '.gl-tp-add:disabled{opacity:.55;cursor:default}' +
      'body.gl-ar-dark .gl-tp-sel{background:#0B1220;border-color:#1e2d4d;color:#e2e8f0}';
    var s = document.createElement('style');
    s.id = 'gl-tp-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  // ── Daten ────────────────────────────────────────────────────────
  async function load() {
    if (_busy) return;
    _busy = true;
    var r = null;
    try { r = await API.get(API_LIST); } catch (e) { r = null; }
    _busy = false;
    _tags = (r && r.tags) || [];
    fill();
  }

  function options(cur) {
    var h = '<option value="">\u2014 kein Tag \u2014</option>';
    var known = false;

    (_tags || []).forEach(function (t) {
      if (t.tag_key === cur) known = true;
      h += '<option value="' + esc(t.tag_key) + '"' + (t.tag_key === cur ? ' selected' : '') + '>' +
        esc(t.label) + (t.label !== t.tag_key ? ' (' + esc(t.tag_key) + ')' : '') + '</option>';
    });

    // Ein bereits gespeicherter Schluessel, den es (noch) nicht als Tag
    // gibt, darf nicht still verschwinden — sonst verliert ein Formular
    // beim naechsten Speichern seine Zuordnung.
    if (cur && !known) {
      h += '<option value="' + esc(cur) + '" selected>' + esc(cur) + ' (noch nicht angelegt)</option>';
    }
    h += '<option value="' + NEW + '">\uFF0B Neuen Tag anlegen\u2026</option>';
    return h;
  }

  function fill() {
    var sel = document.getElementById('gl-tp-sel');
    if (!sel) return;
    var inp = document.getElementById('gl-tp-src');
    sel.innerHTML = options(inp ? (inp.value || '') : '');
  }

  // ── Einbau ───────────────────────────────────────────────────────
  function setVal(inp, v) {
    inp.value = v;
    inp.dispatchEvent(new Event('input', { bubbles: true }));
  }

  function build(inp) {
    styles();
    inp.__gtp = 1;
    inp.id = 'gl-tp-src';

    var box = inp.parentNode;
    if (!box) return;

    var sel = document.createElement('select');
    sel.id = 'gl-tp-sel';
    sel.className = 'gl-tp-sel';
    sel.innerHTML = _tags === null
      ? '<option>Tags werden geladen\u2026</option>'
      : options(inp.value || '');
    box.insertBefore(sel, inp);

    // Das Originalfeld wird zur Eingabe fuer einen NEUEN Tag und ruht,
    // solange aus der Liste gewaehlt wird.
    var row = document.createElement('div');
    row.className = 'gl-tp-new';
    row.style.display = 'none';
    box.insertBefore(row, inp.nextSibling);
    row.appendChild(inp);
    inp.placeholder = 'Name des neuen Tags';

    var add = document.createElement('button');
    add.type = 'button';
    add.className = 'gl-tp-add';
    add.textContent = 'Anlegen';
    row.appendChild(add);

    var hint = box.querySelector('.gl-fp-h');
    if (hint) {
      hint.textContent = 'Wird gesetzt, sobald sich jemand eintr\u00e4gt. ' +
        'Damit startest du sp\u00e4ter eine Strecke.';
    }

    sel.addEventListener('change', function () {
      if (sel.value === NEW) {
        row.style.display = 'flex';
        setVal(inp, '');
        inp.focus();
        return;
      }
      row.style.display = 'none';
      setVal(inp, sel.value);
    });

    add.addEventListener('click', function () { create(inp, sel, row, add); });

    inp.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') { e.preventDefault(); create(inp, sel, row, add); }
    });

    if (_tags === null) load();
  }

  async function create(inp, sel, row, add) {
    var label = (inp.value || '').trim();
    if (!label) {
      if (typeof Toast !== 'undefined' && Toast.error) Toast.error('Bitte einen Namen eingeben.');
      return;
    }

    add.disabled = true;
    add.textContent = '\u2026';
    var r = null;
    try { r = await API.post(API_ADD, { label: label }); } catch (e) { r = null; }
    add.disabled = false;
    add.textContent = 'Anlegen';

    var key = slug(label);

    // 409 = Tag existiert bereits. Dann ist die Absicht trotzdem erfuellt:
    // auswaehlen statt meckern. Die Liste wird dafuer neu geholt.
    if (!r) { await load(); pick(sel, row, inp, key); return; }

    _tags = r.tags || _tags || [];
    if (typeof Toast !== 'undefined' && Toast.success) Toast.success('Tag angelegt.');
    pick(sel, row, inp, key);
  }

  function pick(sel, row, inp, key) {
    setVal(inp, key);
    sel.innerHTML = options(key);
    sel.value = key;
    row.style.display = 'none';
  }

  function tick() {
    var sh = document.getElementById('gl-fp');
    if (!sh) return;
    var inp = sh.querySelector('input[data-sc="s"][data-k="tag"]');
    if (!inp || inp.__gtp) return;
    build(inp);
  }

  setInterval(tick, 400);
  tick();
})();
