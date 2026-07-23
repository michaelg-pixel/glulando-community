/**
 * member-fridge-recipes.js v1.0 (23.07.2026)
 *
 * Erweitert den Kuehlschrank-Check (member-fridge-scan.js v1.3) um:
 *   1. Ernaehrungsform-Auswahl (Select ueber dem Kamera-Button)
 *   2. Tagesrezepte (Fruehstueck/Mittag/Abend) als Accordion unter dem Ergebnis
 *   3. Wiederherstellung des heutigen Ergebnisses nach Reload (today_result)
 *
 * Eigene Datei, weil member-fridge-scan.js bereits ~380 Zeilen hat.
 * Rein additiv: haengt sich per Wrapper an window.FridgeScan.render und
 * an API.post('/fridge-scan') — Originaldatei bleibt unveraendert.
 *
 * Kein MutationObserver auf document.body (Projekt-Regel).
 * Klassen mit gl-Praefix. Mobile-first, 44px+ Touch-Targets.
 */
(function () {
  'use strict';

  var MEALS = {
    fruehstueck: { ico: '\uD83C\uDF05', label: 'Fr\u00fchst\u00fcck' },
    mittag:      { ico: '\u2600\uFE0F',  label: 'Mittag' },
    abend:       { ico: '\uD83C\uDF19', label: 'Abend' }
  };

  // Ampel-Spiegel zu member-fridge-scan.js (nur fuer Wiederherstellung)
  var AMPEL = {
    gruen: { dot: '\uD83D\uDFE2', label: 'Gesund',        cls: 'fs-g' },
    gelb:  { dot: '\uD83D\uDFE1', label: 'In Ma\u00dfen', cls: 'fs-y' },
    rot:   { dot: '\uD83D\uDD34', label: 'Reduzieren',    cls: 'fs-r' }
  };

  var DEFAULT_DIETS = [
    { key: 'standard',    label: 'Keine Einschr\u00e4nkung' },
    { key: 'lowcarb',     label: 'Low Carb' },
    { key: 'keto',        label: 'Ketogen' },
    { key: 'vegetarisch', label: 'Vegetarisch' },
    { key: 'vegan',       label: 'Vegan' },
    { key: 'paleo',       label: 'Paleo' },
    { key: 'glutenfrei',  label: 'Glutenfrei' },
    { key: 'laktosefrei', label: 'Laktosefrei' },
    { key: 'mittelmeer',  label: 'Mittelmeer-K\u00fcche' }
  ];

  var R = { diets: DEFAULT_DIETS.slice(), diet: 'standard' };

  function esc(s) {
    var d = document.createElement('div');
    d.textContent = String(s == null ? '' : s);
    return d.innerHTML;
  }

  function injectStyles() {
    if (document.getElementById('gl-fsr-css')) return;
    var s = document.createElement('style');
    s.id = 'gl-fsr-css';
    s.textContent =
      '.gl-fsr-diet{margin-bottom:12px}' +
      '.gl-fsr-diet label{display:block;font-size:12.5px;font-weight:700;color:var(--text,#334155);margin-bottom:5px}' +
      '.gl-fsr-diet select{width:100%;min-height:46px;padding:0 12px;border:1px solid #cbd5e1;border-radius:11px;background:#fff;font-size:14.5px;font-family:inherit;color:#1e293b}' +
      '.gl-fsr-diet-hint{font-size:11.5px;color:var(--text-muted,#94a3b8);margin-top:4px;line-height:1.4}' +
      '.gl-fsr-wrap{margin-top:18px}' +
      '.gl-fsr-h{font-size:15px;font-weight:800;color:var(--text,#1e293b);margin-bottom:4px;display:flex;align-items:center;gap:7px}' +
      '.gl-fsr-sub{font-size:12px;color:var(--text-muted,#94a3b8);margin-bottom:10px;line-height:1.45}' +
      '.gl-fsr-card{background:var(--card-bg,#fff);border:1px solid var(--border,#e5e7eb);border-radius:13px;margin-bottom:9px;overflow:hidden}' +
      '.gl-fsr-tog{width:100%;min-height:52px;display:flex;align-items:center;gap:10px;padding:10px 13px;background:transparent;border:0;cursor:pointer;text-align:left;font-family:inherit;-webkit-tap-highlight-color:transparent}' +
      '.gl-fsr-tog:active{background:#f8fafc}' +
      '.gl-fsr-ico{font-size:20px;line-height:1;flex-shrink:0}' +
      '.gl-fsr-meta{flex:1;min-width:0}' +
      '.gl-fsr-meal{font-size:10.5px;font-weight:800;text-transform:uppercase;letter-spacing:.4px;color:#059669;display:block}' +
      '.gl-fsr-t{font-size:14px;font-weight:700;color:var(--text,#1e293b);line-height:1.3;margin-top:1px}' +
      '.gl-fsr-dur{font-size:11.5px;color:var(--text-muted,#94a3b8);margin-top:2px}' +
      '.gl-fsr-arr{font-size:13px;color:#94a3b8;flex-shrink:0;transition:transform .2s}' +
      '.gl-fsr-card.gl-open .gl-fsr-arr{transform:rotate(180deg)}' +
      '.gl-fsr-panel{display:none;padding:0 13px 13px;border-top:1px solid #f1f5f9}' +
      '.gl-fsr-card.gl-open .gl-fsr-panel{display:block}' +
      '.gl-fsr-lbl{font-size:11px;font-weight:800;text-transform:uppercase;letter-spacing:.3px;color:#64748b;margin:11px 0 5px}' +
      '.gl-fsr-ing span{display:inline-block;background:#f0fdf4;border:1px solid #d1fae5;border-radius:7px;padding:3px 8px;margin:0 4px 4px 0;font-size:12.5px;color:#065f46}' +
      '.gl-fsr-step{display:flex;gap:9px;font-size:13px;color:#475569;line-height:1.5;margin-bottom:6px}' +
      '.gl-fsr-num{flex-shrink:0;width:20px;height:20px;border-radius:50%;background:#10B981;color:#fff;font-size:11px;font-weight:800;display:flex;align-items:center;justify-content:center;margin-top:1px}' +
      '.gl-fsr-miss{background:#fffbeb;border:1px solid #fde68a;border-radius:9px;padding:8px 10px;font-size:12.5px;color:#92400e;line-height:1.45;margin-top:10px}' +
      '@media(max-width:480px){.gl-fsr-tog{padding:10px}.gl-fsr-panel{padding:0 10px 12px}}';
    document.head.appendChild(s);
  }

  /* ── Diet-Select oberhalb der Kamera ───────────────────────────── */
  function mountDietSelect() {
    var main = document.getElementById('fs-main');
    if (!main) return;
    // Nur wenn die Kamera sichtbar ist (nicht bei Paywall / Tageslimit)
    if (!document.getElementById('fs-cam')) return;
    if (main.querySelector('.gl-fsr-diet')) return;

    var opts = R.diets.map(function (d) {
      return '<option value="' + esc(d.key) + '"' +
             (d.key === R.diet ? ' selected' : '') + '>' + esc(d.label) + '</option>';
    }).join('');

    var box = document.createElement('div');
    box.className = 'gl-fsr-diet';
    box.innerHTML =
      '<label for="gl-fsr-sel">\uD83E\uDD57 Deine Ern\u00e4hrungsform</label>' +
      '<select id="gl-fsr-sel">' + opts + '</select>' +
      '<div class="gl-fsr-diet-hint">Passend dazu bekommst du nach dem Scan 3 Rezepte f\u00fcr heute.</div>';

    main.insertBefore(box, main.firstChild);
    var sel = box.querySelector('#gl-fsr-sel');
    if (sel) sel.addEventListener('change', function () { R.diet = sel.value; });
  }

  /* ── Rezept-Rendering ──────────────────────────────────────────── */
  function recipeCard(r, idx) {
    var m = MEALS[r.mahlzeit] || MEALS.mittag;
    var ing = (r.zutaten || []).map(function (z) {
      return '<span>' + esc(z) + '</span>';
    }).join('');
    var steps = (r.zubereitung || []).map(function (s, i) {
      return '<div class="gl-fsr-step"><div class="gl-fsr-num">' + (i + 1) +
             '</div><div>' + esc(s) + '</div></div>';
    }).join('');
    var miss = (r.fehlende_zutaten && r.fehlende_zutaten.length)
      ? '<div class="gl-fsr-miss">\uD83D\uDED2 Daf\u00fcr fehlt dir noch: ' +
        r.fehlende_zutaten.map(esc).join(', ') + '</div>' : '';
    var dur = r.dauer_min ? '<div class="gl-fsr-dur">\u23F1 ca. ' + r.dauer_min + ' Min.</div>' : '';

    return '<div class="gl-fsr-card" data-i="' + idx + '">' +
      '<button type="button" class="gl-fsr-tog">' +
        '<span class="gl-fsr-ico">' + m.ico + '</span>' +
        '<span class="gl-fsr-meta">' +
          '<span class="gl-fsr-meal">' + m.label + '</span>' +
          '<span class="gl-fsr-t">' + esc(r.titel) + '</span>' + dur +
        '</span>' +
        '<span class="gl-fsr-arr">\u25BC</span>' +
      '</button>' +
      '<div class="gl-fsr-panel">' +
        (ing ? '<div class="gl-fsr-lbl">Zutaten</div><div class="gl-fsr-ing">' + ing + '</div>' : '') +
        (steps ? '<div class="gl-fsr-lbl">So geht\'s</div>' + steps : '') +
        miss +
      '</div></div>';
  }

  function renderRecipes(list) {
    var results = document.getElementById('fs-results');
    if (!results) return;
    var old = results.querySelector('.gl-fsr-wrap');
    if (old) old.remove();
    if (!list || !list.length) return;

    var wrap = document.createElement('div');
    wrap.className = 'gl-fsr-wrap';
    wrap.innerHTML =
      '<div class="gl-fsr-h">\uD83C\uDF73 Deine Rezepte f\u00fcr heute</div>' +
      '<div class="gl-fsr-sub">Aus deinen erkannten Lebensmitteln \u2014 tippe ein Rezept an.</div>' +
      list.map(recipeCard).join('');

    // Accordion: immer nur eines offen (mobil uebersichtlicher)
    wrap.querySelectorAll('.gl-fsr-tog').forEach(function (btn) {
      btn.addEventListener('click', function () {
        var card = btn.parentNode;
        var wasOpen = card.classList.contains('gl-open');
        wrap.querySelectorAll('.gl-fsr-card').forEach(function (c) {
          c.classList.remove('gl-open');
        });
        if (!wasOpen) card.classList.add('gl-open');
      });
    });

    // Vor den "Noch ein Foto"-Button, falls vorhanden
    var again = document.getElementById('fs-again');
    if (again && again.parentNode === results) results.insertBefore(wrap, again);
    else results.appendChild(wrap);
  }

  /* ── API.post abfangen: diet mitsenden, rezepte abgreifen ───────── */
  function hookApi() {
    if (typeof API === 'undefined' || !API.post) return setTimeout(hookApi, 200);
    if (API.__fsrHooked) return;

    var _post = API.post.bind(API);
    API.post = function (path, body) {
      var p2 = String(path);
      if (p2 === '/fridge-scan') {
        body = body || {};
        body.diet = R.diet;
      }
      var p = _post(path, body);
      if (p2 === '/fridge-scan' && p && typeof p.then === 'function') {
        p.then(function (r) {
          var list = (r && r.rezepte) ? r.rezepte : [];
          if (r && r.diet) R.diet = r.diet;
          // Nach dem Render-Durchlauf von member-fridge-scan.js einhaengen
          setTimeout(function () { renderRecipes(list); }, 80);
        }).catch(function () { /* Fehler behandelt die Originaldatei */ });
      }
      return p;
    };
    API.__fsrHooked = true;
  }

  /* ── FridgeScan.render umhuellen: Diets laden + heutiges Ergebnis ── */
  function afterRender() {
    if (typeof API === 'undefined' || !API.get) { mountDietSelect(); return; }
    API.get('/fridge-scan/status').then(function (st) {
      if (st) {
        if (st.diets && st.diets.length) R.diets = st.diets;
        if (st.today_diet) R.diet = st.today_diet;
      }
      mountDietSelect();
      if (st && st.today_result) restoreToday(st.today_result);
    }).catch(function () { mountDietSelect(); });
  }

  function hookRender() {
    if (!window.FridgeScan || typeof window.FridgeScan.render !== 'function') {
      return setTimeout(hookRender, 150);
    }
    if (window.FridgeScan.__fsrHooked) return;
    var _render = window.FridgeScan.render;

    window.FridgeScan.render = function (el) {
      injectStyles();
      var p = _render(el);
      if (p && typeof p.then === 'function') p.then(afterRender, afterRender);
      else setTimeout(afterRender, 300);
      return p;
    };
    window.FridgeScan.__fsrHooked = true;
    console.log('[member-fridge-recipes v1.0] hooks active');
  }

  /* Ergebnis des heutigen Scans nach Reload wieder anzeigen. */
  function restoreToday(tr) {
    var results = document.getElementById('fs-results');
    if (!results || results.innerHTML.trim() !== '') return;

    var html = '';
    (tr.items || []).forEach(function (it) {
      var a = AMPEL[it.ampel] || AMPEL.gelb;
      var alt = (it.alternative && it.ampel !== 'gruen')
        ? '<div class="fs-alt">\uD83D\uDCA1 Besser: ' + esc(it.alternative) + '</div>' : '';
      html += '<div class="fs-card ' + a.cls + '">' +
        '<div class="fs-dot">' + a.dot + '</div>' +
        '<div class="fs-body">' +
          '<div class="fs-name">' + esc(it.name) +
            '<span class="fs-tag">' + a.label + '</span></div>' +
          (it.grund ? '<div class="fs-grund">' + esc(it.grund) + '</div>' : '') +
          alt +
        '</div></div>';
    });
    if (tr.fazit) html += '<div class="fs-fazit">\u2728 ' + esc(tr.fazit) + '</div>';
    if (html) results.innerHTML = html;
    renderRecipes(tr.rezepte || []);
  }

  hookApi();
  hookRender();
})();
