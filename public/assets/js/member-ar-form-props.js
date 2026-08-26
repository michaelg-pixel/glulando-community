/**
 * member-ar-form-props.js v1.0 (26.08.2026)
 *
 * Das fehlende Bedienfeld des Formular-Editors: Aussehen, Einstellungen und
 * die Eigenschaften eines einzelnen Elements.
 *
 * WARUM EIN BLATT VON UNTEN statt einer eigenen Seite: der Kunde soll die
 * Buehne dahinter weiter sehen. Jede Aenderung meldet sich sofort zurueck
 * (Rueckruf -> paint()), das Blatt bleibt dabei stehen, weil es an <body>
 * haengt und nicht an #gl-fb-root.
 *
 * KEIN MutationObserver, kein Fremd-CSS: alles mit Praefix gl-fp-.
 * Gespeichert wird NICHT hier — das macht der Speichern-Knopf des Editors.
 * Die Schluessel entsprechen exakt ArFormService::sanitizeDesign();
 * alles andere wuerde beim Speichern still verworfen.
 *
 * Stellt window.GLArFormProps.open(form, index, onChange) bereit.
 * index -1 = Aussehen & Einstellungen, sonst das Element an der Stelle.
 */
(function () {
  'use strict';

  var _form = null, _i = -1, _cb = null, _tab = 'design', _el = null;

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }

  function styles() {
    if (document.getElementById('gl-fp-styles')) return;
    var css =
      '.gl-fp-bd{position:fixed;inset:0;background:rgba(15,23,42,.45);z-index:90}' +
      '.gl-fp{position:fixed;left:0;right:0;bottom:0;z-index:91;background:var(--card-bg,#fff);' +
        'border-radius:18px 18px 0 0;max-height:86vh;display:flex;flex-direction:column;' +
        'box-shadow:0 -10px 34px rgba(15,23,42,.22)}' +
      '.gl-fp-hd{display:flex;align-items:center;gap:10px;padding:14px 16px 10px;' +
        'border-bottom:1px solid var(--border,#e2e8f0)}' +
      '.gl-fp-ti{flex:1;min-width:0;font-size:15px;font-weight:700;color:var(--text,#0f172a)}' +
      '.gl-fp-x{background:none;border:0;font-size:22px;line-height:1;color:#94a3b8;cursor:pointer;' +
        'padding:2px 4px;font-family:inherit}' +
      '.gl-fp-bd2{overflow-y:auto;-webkit-overflow-scrolling:touch;padding:14px 16px ' +
        'calc(20px + env(safe-area-inset-bottom))}' +
      '.gl-fp-tabs{display:flex;gap:6px;padding:10px 16px 0}' +
      '.gl-fp-tab{flex:1;font-size:12.5px;font-weight:700;padding:8px 10px;border-radius:10px;border:0;' +
        'background:#F1F5F9;color:#475569;cursor:pointer;font-family:inherit}' +
      '.gl-fp-tab.on{background:#0891B2;color:#fff}' +
      '.gl-fp-f{margin-bottom:14px}' +
      '.gl-fp-l{display:block;font-size:12px;font-weight:650;color:var(--text,#334155);margin:0 0 6px}' +
      '.gl-fp-h{font-size:11px;line-height:1.5;color:var(--text-muted,#94a3b8);margin:5px 0 0}' +
      '.gl-fp-in{width:100%;box-sizing:border-box;padding:10px 12px;font-size:16px;font-family:inherit;' +
        'border:1px solid var(--border,#e2e8f0);border-radius:10px;background:var(--card-bg,#fff);' +
        'color:var(--text,#0f172a)}' +
      'textarea.gl-fp-in{font-size:14px;line-height:1.5;resize:vertical}' +
      '.gl-fp-cw{display:flex;align-items:center;gap:10px}' +
      '.gl-fp-cl{width:46px;height:38px;padding:0;border:1px solid var(--border,#e2e8f0);' +
        'border-radius:9px;background:none;cursor:pointer;flex:0 0 auto}' +
      '.gl-fp-rg{width:100%;accent-color:#0891B2}' +
      '.gl-fp-v{font-size:12px;font-weight:700;color:#0E7490;min-width:52px;text-align:right}' +
      '.gl-fp-sw{display:flex;align-items:center;justify-content:space-between;gap:12px;' +
        'padding:11px 0;border-top:1px solid var(--border,#f1f5f9)}' +
      '.gl-fp-sw span{font-size:13px;font-weight:600;color:var(--text,#334155)}' +
      '.gl-fp-sw input{width:22px;height:22px;accent-color:#0891B2;flex:0 0 auto}' +
      '.gl-fp-seg{display:flex;gap:6px}' +
      '.gl-fp-sg{flex:1;font-size:12.5px;font-weight:650;padding:9px;border-radius:9px;' +
        'border:1px solid var(--border,#e2e8f0);background:var(--card-bg,#fff);color:#475569;' +
        'cursor:pointer;font-family:inherit}' +
      '.gl-fp-sg.on{background:#0891B2;border-color:#0891B2;color:#fff}' +
      'body.gl-ar-dark .gl-fp{background:#111C33}' +
      'body.gl-ar-dark .gl-fp-in,body.gl-ar-dark .gl-fp-sg{background:#0B1220;border-color:#1e2d4d;' +
        'color:#e2e8f0}' +
      'body.gl-ar-dark .gl-fp-ti,body.gl-ar-dark .gl-fp-l{color:#e2e8f0}' +
      '@media(min-width:820px){.gl-fp{left:auto;right:24px;bottom:24px;width:380px;border-radius:16px;' +
        'max-height:78vh}}';
    var s = document.createElement('style');
    s.id = 'gl-fp-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  // ── Bausteine der Maske ──────────────────────────────────────────
  function fColor(sc, k, label, val, hint) {
    var v = /^#[0-9a-fA-F]{6}$/.test(val || '') ? val : '#FFFFFF';
    return '<div class="gl-fp-f"><label class="gl-fp-l">' + esc(label) + '</label>' +
      '<div class="gl-fp-cw"><input class="gl-fp-cl" type="color" data-sc="' + sc + '" data-k="' + k +
        '" value="' + esc(v) + '">' +
      '<input class="gl-fp-in" type="text" maxlength="7" data-sc="' + sc + '" data-k="' + k +
        '" value="' + esc(v) + '"></div>' +
      (hint ? '<p class="gl-fp-h">' + esc(hint) + '</p>' : '') + '</div>';
  }

  function fRange(sc, k, label, val, min, max, unit) {
    return '<div class="gl-fp-f"><label class="gl-fp-l">' + esc(label) + '</label>' +
      '<div class="gl-fp-cw"><input class="gl-fp-rg" type="range" min="' + min + '" max="' + max +
        '" data-sc="' + sc + '" data-k="' + k + '" data-num="1" value="' + (val | 0) + '">' +
      '<span class="gl-fp-v" data-out="' + k + '">' + (val | 0) + unit + '</span></div></div>';
  }

  function fText(sc, k, label, val, ph, hint, rows) {
    var body = rows
      ? '<textarea class="gl-fp-in" rows="' + rows + '" data-sc="' + sc + '" data-k="' + k +
        '" placeholder="' + esc(ph || '') + '">' + esc(val || '') + '</textarea>'
      : '<input class="gl-fp-in" type="text" data-sc="' + sc + '" data-k="' + k +
        '" value="' + esc(val || '') + '" placeholder="' + esc(ph || '') + '">';
    return '<div class="gl-fp-f"><label class="gl-fp-l">' + esc(label) + '</label>' + body +
      (hint ? '<p class="gl-fp-h">' + esc(hint) + '</p>' : '') + '</div>';
  }

  function fSwitch(sc, k, label, on) {
    return '<label class="gl-fp-sw"><span>' + esc(label) + '</span>' +
      '<input type="checkbox" data-sc="' + sc + '" data-k="' + k + '" data-bool="1"' +
      (on ? ' checked' : '') + '></label>';
  }

  function fSeg(sc, k, label, val, opts) {
    var b = opts.map(function (o) {
      return '<button class="gl-fp-sg' + (String(val) === String(o.v) ? ' on' : '') + '" type="button" ' +
        'data-sc="' + sc + '" data-k="' + k + '" data-set="' + esc(o.v) + '"' +
        (o.num ? ' data-num="1"' : '') + '>' + esc(o.l) + '</button>';
    }).join('');
    return '<div class="gl-fp-f"><label class="gl-fp-l">' + esc(label) + '</label>' +
      '<div class="gl-fp-seg">' + b + '</div></div>';
  }

  // ── Inhalte ──────────────────────────────────────────────────────
  function designBody() {
    var d = _form.design || {};
    return fColor('d', 'accent', 'Akzentfarbe', d.accent, 'Knopf, Rahmen und Hervorhebungen.') +
      fColor('d', 'background', 'Hintergrund', d.background) +
      fColor('d', 'text', 'Textfarbe', d.text) +
      fRange('d', 'radius', 'Ecken abrunden', d.radius, 0, 28, ' px') +
      fRange('d', 'width', 'Breite des Formulars', d.width, 280, 760, ' px') +
      fSeg('d', 'columns', 'Spalten', d.columns, [{ v: 1, l: '1 Spalte', num: 1 },
        { v: 2, l: '2 Spalten', num: 1 }]) +
      fText('d', 'button_text', 'Beschriftung des Knopfes', d.button_text, 'Jetzt eintragen') +
      fSwitch('d', 'button_full', 'Knopf über die volle Breite', d.button_full) +
      fSwitch('d', 'shadow', 'Schatten unter dem Formular', d.shadow);
  }

  function settingsBody() {
    var s = _form.settings || {};
    return fText('s', 'tag', 'Tag bei Eintragung', s.tag, 'z. B. newsletter',
        'Kleinbuchstaben, keine Leerzeichen. Damit startest du später eine Strecke.') +
      fText('s', 'success_text', 'Text nach dem Absenden', s.success_text, '', '', 3) +
      fText('s', 'redirect_url', 'Weiterleitung statt Text', s.redirect_url, 'https://…',
        'Wenn gesetzt, wird der Besucher dorthin geschickt.') +
      fText('s', 'consent_text', 'Einwilligungstext', s.consent_text, '', 'Pflicht: Zweck und ' +
        'Abmeldemöglichkeit müssen erkennbar sein.', 4) +
      fText('s', 'privacy_url', 'Datenschutzerklärung', s.privacy_url, 'https://…');
  }

  function elBody() {
    var e = _el, t = e.type;
    if (t === 'divider') return '<p class="gl-fp-h">Eine Trennlinie hat keine Einstellungen.</p>';
    if (t === 'spacer') return fRange('e', 'size', 'Höhe des Abstands', e.size || 16, 4, 80, ' px');
    if (t === 'image') {
      return fText('e', 'url', 'Bildadresse', e.url, 'https://…',
        'Vollständige Adresse eines Bildes (jpg, png, webp).');
    }
    if (t === 'headline' || t === 'text_block') {
      return fText('e', 'text', t === 'headline' ? 'Überschrift' : 'Text', e.text, '', '',
          t === 'headline' ? 2 : 4) +
        fRange('e', 'size', 'Schriftgröße', e.size || (t === 'headline' ? 22 : 16), 12, 44, ' px');
    }

    var out = fText('e', 'label', 'Beschriftung', e.label, '') +
      (t === 'checkbox' ? '' : fText('e', 'placeholder', 'Platzhalter im Feld', e.placeholder,
        'z. B. name@beispiel.de'));
    if (t === 'select') {
      out += fText('e', 'options', 'Auswahlmöglichkeiten', (e.options || []).join('\n'),
        'Eine pro Zeile', 'Höchstens zwölf Einträge.', 4);
    }
    if (e.field !== 'email') {
      out += fSwitch('e', 'required', 'Pflichtfeld', e.required);
      out += fSeg('e', 'width', 'Breite', e.width || 'full',
        [{ v: 'full', l: 'Ganze Zeile' }, { v: 'half', l: 'Halbe Zeile' }]);
    } else {
      out += '<p class="gl-fp-h">Die E-Mail-Adresse ist immer Pflicht.</p>';
    }
    return out;
  }

  function render() {
    var sh = document.getElementById('gl-fp');
    if (!sh) return;
    var head, body, tabs = '';

    if (_i < 0) {
      head = 'Aussehen &amp; Einstellungen';
      tabs = '<div class="gl-fp-tabs">' +
        '<button class="gl-fp-tab' + (_tab === 'design' ? ' on' : '') + '" type="button" ' +
          'data-tb="design">Aussehen</button>' +
        '<button class="gl-fp-tab' + (_tab === 'set' ? ' on' : '') + '" type="button" ' +
          'data-tb="set">Verhalten</button></div>';
      body = _tab === 'design' ? designBody() : settingsBody();
    } else {
      head = esc(_el.label || _el.type || 'Element');
      body = elBody();
    }

    sh.innerHTML = '<div class="gl-fp-hd"><div class="gl-fp-ti">' + head + '</div>' +
      '<button class="gl-fp-x" type="button" data-cl="1" aria-label="Schließen">✕</button></div>' +
      tabs + '<div class="gl-fp-bd2">' + body + '</div>';
  }

  // ── Werte uebernehmen ────────────────────────────────────────────
  function target(sc) {
    if (sc === 'd') return (_form.design = _form.design || {});
    if (sc === 's') return (_form.settings = _form.settings || {});
    return _el;
  }

  function apply(sc, k, val, isNum, isBool) {
    var o = target(sc);
    if (!o) return;
    if (isBool) o[k] = !!val;
    else if (isNum) o[k] = parseInt(val, 10) || 0;
    else if (k === 'options') {
      o[k] = String(val).split('\n').map(function (x) { return x.trim(); })
        .filter(Boolean).slice(0, 12);
    } else o[k] = String(val);
    if (_cb) _cb();
  }

  function bind() {
    var sh = document.getElementById('gl-fp');
    if (!sh || sh.__b) return;
    sh.__b = true;

    sh.addEventListener('input', function (e) {
      var t = e.target;
      if (!t || !t.getAttribute || !t.getAttribute('data-k')) return;
      var k = t.getAttribute('data-k'), sc = t.getAttribute('data-sc');
      var num = t.getAttribute('data-num') === '1';
      if (t.type === 'checkbox') return;
      if (t.type === 'text' && /^#[0-9a-fA-F]{6}$/.test(t.value) === false &&
          sh.querySelector('input[type=color][data-k="' + k + '"]')) return;
      apply(sc, k, t.value, num, false);
      if (num) {
        var out = sh.querySelector('[data-out="' + k + '"]');
        if (out) out.textContent = t.value + ' px';
      }
      if (t.type === 'color') {
        var tw = sh.querySelector('input[type=text][data-k="' + k + '"]');
        if (tw) tw.value = t.value;
      }
    });

    sh.addEventListener('change', function (e) {
      var t = e.target;
      if (t && t.type === 'checkbox' && t.getAttribute('data-k')) {
        apply(t.getAttribute('data-sc'), t.getAttribute('data-k'), t.checked, false, true);
      }
    });

    sh.addEventListener('click', function (e) {
      var t = e.target, b;
      if (!t || !t.closest) return;
      if (t.closest('[data-cl]')) { close(); return; }
      if ((b = t.closest('[data-tb]'))) { _tab = b.getAttribute('data-tb'); render(); return; }
      if ((b = t.closest('[data-set]'))) {
        apply(b.getAttribute('data-sc'), b.getAttribute('data-k'), b.getAttribute('data-set'),
          b.getAttribute('data-num') === '1', false);
        render();
      }
    });
  }

  function close() {
    var a = document.getElementById('gl-fp'), b = document.getElementById('gl-fp-bd');
    if (a) a.remove();
    if (b) b.remove();
  }

  function open(form, i, onChange) {
    if (!form) return;
    _form = form; _i = (i == null ? -1 : i); _cb = onChange || null;
    _el = _i >= 0 ? (form.fields || [])[_i] : null;
    if (_i >= 0 && !_el) return;
    styles();
    close();

    var bd = document.createElement('div');
    bd.id = 'gl-fp-bd';
    bd.className = 'gl-fp-bd';
    bd.addEventListener('click', close);
    document.body.appendChild(bd);

    var sh = document.createElement('div');
    sh.id = 'gl-fp';
    sh.className = 'gl-fp';
    document.body.appendChild(sh);

    render();
    bind();
  }

  window.GLArFormProps = { open: open, close: close };
})();
