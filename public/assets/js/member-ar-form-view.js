/**
 * member-ar-form-view.js v1.1 (27.08.2026)
 *
 * Darstellung des Formular-Editors: Aussehen (CSS), Vorschau eines
 * Elements, Buehne und Palette. Herausgeloest aus member-ar-form-builder.js,
 * damit dort nur die Bedienlogik steht und keine Datei zu gross wird.
 *
 * v1.1: ZWEI FEHLER AN DER EINSTELLUNG "SPALTEN".
 *   (1) Sie hatte keinerlei Wirkung: die Buehne las `width` je Element,
 *       `design.columns` wurde nirgends ausgewertet — weder hier noch im
 *       ausgelieferten Formular. Jetzt gilt: bei zwei Spalten stehen
 *       Eingabefelder paarweise nebeneinander. Ueberschrift, Textabsatz,
 *       Bild, Trennlinie, Abstand, mehrzeilige Felder und Haekchen
 *       bleiben ganzzeilig — sie nebeneinander zu stellen sieht auf dem
 *       Telefon zerrissen aus. Eine ausdrueckliche Feldbreite ("Ganze
 *       Zeile") hat weiterhin Vorrang.
 *   (2) Im Dark Mode war die Auswahl unsichtbar: die Regel
 *       `body.gl-ar-dark .gl-fp-sg` (Spezifitaet 0,2,1) uebertrumpfte
 *       `.gl-fp-sg.on` (0,2,0) und faerbte den aktiven Knopf wieder
 *       dunkel. Der Klick wirkte dadurch wie ohne Reaktion. Die
 *       Gegenregel steht hier statt in member-ar-form-props.js, damit
 *       jene Datei unangetastet bleibt; geladen wird dieses Blatt nur im
 *       Editor, wo auch das Eigenschaftsblatt aufgeht.
 *
 * WICHTIG: die Vorschau baut bewusst DIESELBE Struktur wie das spaetere
 * oeffentliche Formular. Was der Kunde hier sieht, bekommt der Besucher
 * auch — ein Editor, dessen Vorschau luegt, ist schlimmer als keiner.
 * Die Spaltenregel steht deshalb wortgleich in ArFormRenderController.
 *
 * Alle Klassen tragen den Praefix gl-fb-. Generische Namen koennen von
 * eingespielten Fremdstilen ueberschrieben werden und zerlegen dann das
 * Layout.
 *
 * Stellt window.GLArFormView bereit: styles(), preview(), stage(), palette().
 * Wird VOR member-ar-form-builder.js geladen.
 */
(function () {
  'use strict';

  /** Feldarten, die sich paarweise nebeneinander vertragen. */
  var PAIRABLE = { text: 1, email: 1, tel: 1, url: 1, date: 1, select: 1 };

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }

  function styles() {
    if (document.getElementById('gl-fb-styles')) return;
    var css =
      '.gl-fb{max-width:760px;margin:0 auto;padding:14px 14px 96px}' +
      '.gl-fb-h1{font-size:19px;font-weight:700;margin:0 0 4px;color:var(--text,#1e293b)}' +
      '.gl-fb-sub{font-size:12.5px;line-height:1.6;color:var(--text-muted,#64748b);margin:0 0 14px}' +
      '.gl-fb-card{background:var(--card-bg,#fff);border:1px solid var(--border,#e5e7eb);' +
        'border-radius:13px;padding:13px;margin-bottom:11px}' +
      '.gl-fb-row{display:flex;align-items:center;gap:11px;cursor:pointer}' +
      '.gl-fb-nm{font-size:14.5px;font-weight:650;color:var(--text,#0f172a)}' +
      '.gl-fb-mt{font-size:11.5px;color:var(--text-muted,#94a3b8);margin-top:2px}' +
      '.gl-fb-chip{font-size:10.5px;font-weight:700;padding:3px 8px;border-radius:20px;' +
        'text-transform:uppercase;letter-spacing:.4px}' +
      '.gl-fb-chip.on{background:#ECFEFF;color:#155E75}.gl-fb-chip.off{background:#F1F5F9;color:#64748B}' +
      '.gl-fb-btn{width:100%;background:#0891B2;color:#fff;border:0;font-weight:700;font-size:14.5px;' +
        'padding:13px;border-radius:11px;cursor:pointer;font-family:inherit}' +
      '.gl-fb-btn.ghost{background:transparent;color:#0E7490;border:1px solid var(--border,#e2e8f0)}' +
      '.gl-fb-btn.dngr{background:transparent;color:#B91C1C;border:1px solid #FECACA}' +
      '.gl-fb-btn+.gl-fb-btn{margin-top:9px}' +
      /* Kopfzeile des Editors */
      '.gl-fb-top{display:flex;gap:9px;align-items:center;margin-bottom:12px}' +
      '.gl-fb-back{background:none;border:0;font-size:22px;line-height:1;padding:4px 8px 4px 0;' +
        'cursor:pointer;color:var(--text-muted,#64748b);font-family:inherit}' +
      '.gl-fb-nin{flex:1;min-width:0;font-size:16px;font-weight:650;font-family:inherit;padding:9px 11px;' +
        'border:1px solid var(--border,#e2e8f0);border-radius:10px;background:var(--card-bg,#fff);' +
        'color:var(--text,#0f172a);box-sizing:border-box}' +
      /* Buehne */
      '.gl-fb-stage{border:1px dashed var(--border,#cbd5e1);border-radius:14px;padding:14px;' +
        'margin-bottom:12px;background:var(--card-bg,#fff)}' +
      '.gl-fb-el{position:relative;border:1px solid transparent;border-radius:10px;padding:8px;' +
        'margin-bottom:6px;cursor:pointer;transition:border-color .12s}' +
      '.gl-fb-el:hover{border-color:#A5F3FC}' +
      '.gl-fb-el.sel{border-color:#0891B2;background:rgba(8,145,178,.05)}' +
      '.gl-fb-el.drag{opacity:.4}' +
      '.gl-fb-tools{display:flex;gap:4px;justify-content:flex-end;margin-top:4px}' +
      '.gl-fb-t{width:30px;height:30px;border-radius:8px;border:1px solid var(--border,#e2e8f0);' +
        'background:var(--card-bg,#fff);color:#475569;font-size:13px;line-height:1;cursor:pointer;' +
        'font-family:inherit;padding:0}' +
      '.gl-fb-t.x{color:#B91C1C;border-color:#FECACA}' +
      /* Formular-Vorschau */
      '.gl-fb-lb{display:block;font-size:12.5px;font-weight:600;margin:0 0 5px}' +
      '.gl-fb-req{color:#DC2626}' +
      '.gl-fb-inp{width:100%;box-sizing:border-box;padding:11px 12px;font-size:15px;font-family:inherit;' +
        'border:1px solid #CBD5E1;background:#fff;color:#0f172a}' +
      '.gl-fb-hl{font-weight:800;margin:0 0 6px;line-height:1.3}' +
      '.gl-fb-tx{font-size:13.5px;line-height:1.6;margin:0 0 6px;opacity:.85}' +
      '.gl-fb-hr{border:0;border-top:1px solid #E2E8F0;margin:10px 0}' +
      '.gl-fb-img{width:100%;border-radius:8px;display:block}' +
      '.gl-fb-imgph{background:#F1F5F9;color:#94A3B8;font-size:12px;text-align:center;padding:22px;' +
        'border-radius:8px}' +
      '.gl-fb-cons{display:flex;gap:8px;align-items:flex-start;font-size:11.5px;line-height:1.55;' +
        'margin:10px 0 0;opacity:.85}' +
      '.gl-fb-half{display:inline-block;width:calc(50% - 3px);vertical-align:top}' +
      '.gl-fb-half+.gl-fb-half{margin-left:6px}' +
      /* Palette */
      '.gl-fb-pal{position:fixed;left:0;right:0;bottom:0;z-index:70;background:var(--card-bg,#fff);' +
        'border-top:1px solid var(--border,#e2e8f0);padding:9px 10px calc(9px + env(safe-area-inset-bottom));' +
        'box-shadow:0 -6px 20px rgba(15,23,42,.10)}' +
      '.gl-fb-grp{font-size:10px;font-weight:800;text-transform:uppercase;letter-spacing:.5px;' +
        'color:var(--text-muted,#94a3b8);margin:0 0 6px}' +
      '.gl-fb-scroll{display:flex;gap:7px;overflow-x:auto;-webkit-overflow-scrolling:touch;' +
        'padding-bottom:3px;scrollbar-width:none}' +
      '.gl-fb-scroll::-webkit-scrollbar{display:none}' +
      '.gl-fb-p{flex:0 0 auto;font-size:12.5px;font-weight:600;padding:9px 13px;border-radius:20px;' +
        'border:1px solid var(--border,#e2e8f0);background:var(--card-bg,#fff);color:#0E7490;' +
        'cursor:pointer;font-family:inherit;white-space:nowrap}' +
      '.gl-fb-p:disabled{opacity:.4;cursor:default}' +
      '.gl-fb-tabs{display:flex;gap:6px;margin-bottom:8px;overflow-x:auto;scrollbar-width:none}' +
      '.gl-fb-tab{flex:0 0 auto;font-size:11.5px;font-weight:700;padding:6px 11px;border-radius:16px;' +
        'border:0;background:#F1F5F9;color:#475569;cursor:pointer;font-family:inherit}' +
      '.gl-fb-tab.on{background:#0891B2;color:#fff}' +
      '.gl-fb-save{position:fixed;right:14px;bottom:calc(112px + env(safe-area-inset-bottom));z-index:71;' +
        'background:#0891B2;color:#fff;border:0;border-radius:26px;padding:13px 20px;font-weight:750;' +
        'font-size:14px;font-family:inherit;cursor:pointer;box-shadow:0 6px 18px rgba(8,145,178,.36)}' +
      '.gl-fb-empty{padding:34px 16px;text-align:center;font-size:13.5px;line-height:1.6;' +
        'color:var(--text-muted,#94a3b8)}' +
      'body.gl-ar-dark .gl-fb-h1{color:#f1f5f9}' +
      'body.gl-ar-dark .gl-fb-card,body.gl-ar-dark .gl-fb-pal{background:#111C33;border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-fb-nin,body.gl-ar-dark .gl-fb-t,body.gl-ar-dark .gl-fb-p' +
        '{background:#0B1220;border-color:#1e2d4d;color:#e2e8f0}' +
      'body.gl-ar-dark .gl-fb-stage{border-color:#1e2d4d;background:#0B1220}' +
      /* Auswahl im Eigenschaftsblatt sichtbar halten (siehe Kopf v1.1) */
      'body.gl-ar-dark .gl-fp-sg.on{background:#0891B2;border-color:#0891B2;color:#fff}' +
      '@media(min-width:820px){.gl-fb{padding-bottom:120px}}';
    var s = document.createElement('style');
    s.id = 'gl-fb-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  // ── Vorschau eines Elements ──────────────────────────────────────
  // Bewusst dieselbe Struktur wie im spaeteren oeffentlichen Formular:
  // was der Kunde hier sieht, bekommt der Besucher auch.
  function preview(el, d) {
    var t = el.type;
    var accent = d.accent || '#0891B2';
    var rad = 'border-radius:' + (d.radius || 12) + 'px;';

    if (t === 'headline') {
      return '<p class="gl-fb-hl" style="font-size:' + (el.size || 22) + 'px">' +
        esc(el.text || 'Überschrift') + '</p>';
    }
    if (t === 'text_block') {
      return '<p class="gl-fb-tx">' + esc(el.text || 'Textabsatz') + '</p>';
    }
    if (t === 'divider') return '<hr class="gl-fb-hr">';
    if (t === 'spacer') return '<div style="height:' + (el.size || 16) + 'px"></div>';
    if (t === 'image') {
      return el.url
        ? '<img class="gl-fb-img" src="' + esc(el.url) + '" alt="">'
        : '<div class="gl-fb-imgph">Bild — Adresse in den Einstellungen eintragen</div>';
    }

    var lbl = '<label class="gl-fb-lb">' + esc(el.label || '') +
      (el.required ? ' <span class="gl-fb-req">*</span>' : '') + '</label>';
    var ph = ' placeholder="' + esc(el.placeholder || '') + '"';

    if (t === 'textarea') {
      return lbl + '<textarea class="gl-fb-inp" rows="3" disabled style="' + rad + '"' + ph + '></textarea>';
    }
    if (t === 'select') {
      var o = (el.options || []).map(function (x) { return '<option>' + esc(x) + '</option>'; }).join('');
      return lbl + '<select class="gl-fb-inp" disabled style="' + rad + '">' + o + '</select>';
    }
    if (t === 'checkbox') {
      return '<label class="gl-fb-cons"><input type="checkbox" disabled>' +
        '<span>' + esc(el.label || '') + '</span></label>';
    }
    var it = (t === 'email' || t === 'tel' || t === 'url' || t === 'date') ? t : 'text';
    return lbl + '<input class="gl-fb-inp" type="' + it + '" disabled style="' + rad +
      'border-color:' + esc(accent) + '33"' + ph + '>';
  }

  /**
   * Halbe Breite? Ausdrueckliche Feldbreite zuerst, sonst entscheidet die
   * Spalteneinstellung. Gestaltungselemente und lange Eingaben bleiben
   * immer ganzzeilig — dieselbe Regel wie in ArFormRenderController.
   */
  function isHalf(el, cols) {
    if (!PAIRABLE[el.type]) return false;
    if (el.width === 'half') return true;
    return cols === 2;
  }

  /**
   * Die ganze Buehne. Einwilligungshaken und Knopf haengen fest am Ende —
   * sie sind keine Bausteine, weil ein Formular ohne sie nicht
   * absendbar (und nicht rechtssicher) waere.
   */
  function stage(form) {
    var d = form.design || {};
    var cols = (parseInt(d.columns, 10) === 2) ? 2 : 1;
    var html = '';

    (form.fields || []).forEach(function (el, i) {
      var half = isHalf(el, cols);
      html += '<div class="gl-fb-el' + (half ? ' gl-fb-half' : '') + '" data-i="' + i + '"' +
        ' draggable="true">' + preview(el, d) +
        '<div class="gl-fb-tools">' +
          '<button class="gl-fb-t" type="button" data-mv="-1" data-i="' + i + '" aria-label="Nach oben">↑</button>' +
          '<button class="gl-fb-t" type="button" data-mv="1" data-i="' + i + '" aria-label="Nach unten">↓</button>' +
          '<button class="gl-fb-t x" type="button" data-rm="' + i + '" aria-label="Entfernen">✕</button>' +
        '</div></div>';
    });

    var s = form.settings || {};
    html += '<label class="gl-fb-cons"><input type="checkbox" disabled><span>' +
      esc(s.consent_text || '') + '</span></label>';
    html += '<button class="gl-fb-btn" type="button" disabled style="margin-top:12px;background:' +
      esc(d.accent || '#0891B2') + ';border-radius:' + (d.radius || 12) + 'px">' +
      esc(d.button_text || 'Jetzt eintragen') + '</button>';

    return '<div class="gl-fb-stage" id="gl-fb-stage" style="background:' +
      esc(d.background || '#FFFFFF') + ';color:' + esc(d.text || '#0F172A') + '">' + html + '</div>';
  }

  // ── Palette ──────────────────────────────────────────────────────
  function groups(cat) {
    var out = {};
    (cat.catalog || []).forEach(function (c) {
      (out[c.group] = out[c.group] || []).push({ k: c.key, l: c.label, block: false });
    });
    (cat.blocks || []).forEach(function (b) {
      (out[b.group] = out[b.group] || []).push({ k: b.type, l: b.label, block: true });
    });
    return out;
  }

  /**
   * Bereits verwendete Felder werden abgeschaltet statt versteckt: der
   * Haken zeigt, dass sie da sind, und die Palette springt nicht bei
   * jedem Handgriff um.
   */
  function palette(cat, form, tab) {
    var g = groups(cat);
    var names = Object.keys(g);
    if (!tab || names.indexOf(tab) === -1) tab = names[0];

    var tabs = names.map(function (n) {
      return '<button class="gl-fb-tab' + (n === tab ? ' on' : '') + '" type="button" ' +
        'data-tab="' + esc(n) + '">' + esc(n) + '</button>';
    }).join('');

    var used = {};
    (form.fields || []).forEach(function (f) { if (f.field) used[f.field] = 1; });

    var items = (g[tab] || []).map(function (it) {
      var off = !it.block && used[it.k];
      return '<button class="gl-fb-p" type="button" data-add="' + esc(it.k) + '"' +
        ' data-block="' + (it.block ? '1' : '0') + '"' + (off ? ' disabled' : '') + '>' +
        (off ? '✓ ' : '+ ') + esc(it.l) + '</button>';
    }).join('');

    return '<div class="gl-fb-pal" id="gl-fb-pal"><div class="gl-fb-tabs">' + tabs + '</div>' +
      '<div class="gl-fb-scroll">' + items + '</div></div>';
  }

  window.GLArFormView = {
    styles: styles,
    preview: preview,
    stage: stage,
    palette: palette,
    groups: groups
  };
})();
