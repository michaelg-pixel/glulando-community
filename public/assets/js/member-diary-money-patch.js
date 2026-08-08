/**
 * member-diary-money-patch.js v1.0 (08.08.2026)
 * Additiver Patch: macht aus dem Erfolgs-Tagebuch ein Momentum-Tagebuch
 * fuer die Nische "online Geld verdienen". Aendert member-diary.js NICHT.
 *
 * Aktiv nur, wenn GET /diary/status mode = "money" liefert (Widget-Config
 * community_widgets.config des diary_checkin-Widgets, Backend v2.1).
 * In allen anderen Communities passiert nichts.
 *
 * Was der Patch macht:
 *  1) Check-in: Hunger-/Schlaf-Slider ausblenden, Fokus-Minuten-Feld und
 *     Aktions-Chips ergaenzen, Labels/Platzhalter aus der Config setzen.
 *  2) API.post-Wrapper: haengt focus_min + actions an /diary/checkin an,
 *     ohne die Speicherfunktion von member-diary.js anzufassen.
 *  3) Ziel-Formular: Gewichts- auf Umsatz-Labels umstellen.
 *  4) Verlauf: Einheit kg -> EUR in Meta-Zeilen und Chart-Skala.
 * Fail-silent: jeder Schritt in try/catch, Kernfunktion bricht nie.
 */
(function () {
  'use strict';

  var CFG = null;          // Labels aus /diary/status
  var ACTIVE = false;      // Money-Mode erkannt
  var CHIPS = ['Content erstellt', 'Mail versendet', 'Angebot gemacht', 'Netzwerk / DM',
               'Setup / Technik', 'Gelernt', 'Anzeige geschaltet', 'Verkauf gemacht'];

  function esc(s) {
    var d = document.createElement('div');
    d.textContent = String(s == null ? '' : s);
    return d.innerHTML;
  }
  function lbl(k, fb) { return (CFG && CFG[k]) ? CFG[k] : fb; }

  function injectStyles() {
    if (document.getElementById('gl-dym-styles')) return;
    var css =
      '.gl-dym-hide{display:none !important}' +
      '.gl-dym-chips{display:flex;flex-wrap:wrap;gap:7px;margin-top:2px}' +
      '.gl-dym-chip{min-height:40px;padding:8px 13px;border:1px solid #e2e8f0;background:#fff;color:#475569;' +
        'border-radius:999px;font-size:13px;font-weight:600;cursor:pointer;font-family:inherit;line-height:1.2;' +
        '-webkit-tap-highlight-color:transparent;transition:background .15s,border-color .15s,color .15s}' +
      '.gl-dym-chip.on{background:#00a884;border-color:#00a884;color:#fff}' +
      '.gl-dym-focus-row{display:flex;align-items:center;gap:8px}' +
      '.gl-dym-focus-row input{flex:1}' +
      '.gl-dym-quick{min-height:40px;min-width:48px;padding:0 10px;border:1px solid #e2e8f0;background:#f8fafc;' +
        'color:#475569;border-radius:10px;font-size:12.5px;font-weight:700;cursor:pointer;font-family:inherit}' +
      '@media(max-width:400px){.gl-dym-chip{font-size:12.5px;padding:8px 11px}}';
    var s = document.createElement('style');
    s.id = 'gl-dym-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  // ── Ausgewaehlte Aktionen aus den Chips lesen ──
  function selectedActions() {
    var out = [];
    try {
      document.querySelectorAll('.gl-dym-chip.on').forEach(function (c) {
        var v = c.getAttribute('data-a');
        if (v) out.push(v);
      });
    } catch (e) {}
    return out;
  }
  function focusMinutes() {
    var el = document.getElementById('gl-dym-focus');
    if (!el || el.value === '') return null;
    var n = parseInt(el.value, 10);
    return (isNaN(n) || n < 0 || n > 1440) ? null : n;
  }

  // ── API.post abfangen: Zusatzfelder an den Check-in haengen ──
  function wrapApi() {
    if (typeof API === 'undefined' || !API.post || API.__glDymWrapped) return;
    var orig = API.post.bind(API);
    API.post = function (url, body) {
      try {
        if (ACTIVE && typeof url === 'string' && url.indexOf('/diary/checkin') === 0 && body && typeof body === 'object') {
          body.focus_min = focusMinutes();
          body.actions = selectedActions();
          // Hunger/Schlaf sind im Money-Mode ausgeblendet -> nicht speichern
          body.hunger = null;
          body.sleep = null;
        }
      } catch (e) {}
      return orig.apply(null, arguments);
    };
    API.__glDymWrapped = true;
  }

  // ── Check-in-Formular umbauen ──
  function patchCheckin() {
    var metric = document.getElementById('gl-dy-w');
    if (!metric || metric.getAttribute('data-dym') === '1') return;
    metric.setAttribute('data-dym', '1');
    injectStyles();

    try {
      // 1) Metrik-Feld: Euro statt Kilogramm
      metric.setAttribute('step', '0.01');
      metric.setAttribute('max', '99999999');
      metric.placeholder = lbl('metric_placeholder', 'z.B. 24,90 \u2014 0 ist auch ein Eintrag');

      // 2) Hunger + Schlaf ausblenden (bleiben im DOM, damit member-diary.js
      //    weiter darauf zugreifen kann)
      ['gl-dy-hunger', 'gl-dy-sleep'].forEach(function (id) {
        var inp = document.getElementById(id);
        if (!inp) return;
        var row = inp.closest('.gl-dy-slider-row');
        if (!row) return;
        row.classList.add('gl-dym-hide');
        var lab = row.previousElementSibling;
        if (lab && lab.classList.contains('gl-dy-lbl')) lab.classList.add('gl-dym-hide');
      });

      // 3) Fokus-Minuten + Aktions-Chips nach dem Energie-Slider einsetzen
      var energy = document.getElementById('gl-dy-energy');
      var anchor = energy ? energy.closest('.gl-dy-slider-row') : null;
      if (anchor && !document.getElementById('gl-dym-focus')) {
        var html =
          '<label class="gl-dy-lbl">\u23F1 ' + esc(lbl('focus_label', 'Fokus-Minuten heute')) + '</label>' +
          '<div class="gl-dym-focus-row">' +
            '<input class="gl-dy-in" id="gl-dym-focus" type="number" inputmode="numeric" min="0" max="1440" placeholder="z.B. 45">' +
            '<button type="button" class="gl-dym-quick" data-q="15">+15</button>' +
            '<button type="button" class="gl-dym-quick" data-q="30">+30</button>' +
            '<button type="button" class="gl-dym-quick" data-q="60">+60</button>' +
          '</div>' +
          '<label class="gl-dy-lbl">\u2699 ' + esc(lbl('actions_label', 'Was hast du heute umgesetzt?')) +
            ' <span class="gl-dy-hint">(Mehrfachauswahl)</span></label>' +
          '<div class="gl-dym-chips" id="gl-dym-chips">' +
            CHIPS.map(function (c) {
              return '<button type="button" class="gl-dym-chip" data-a="' + esc(c) + '">' + esc(c) + '</button>';
            }).join('') +
          '</div>';
        anchor.insertAdjacentHTML('afterend', html);

        document.getElementById('gl-dym-chips').addEventListener('click', function (ev) {
          var b = ev.target && ev.target.closest ? ev.target.closest('.gl-dym-chip') : null;
          if (!b) return;
          ev.preventDefault();
          b.classList.toggle('on');
        });
        document.querySelectorAll('.gl-dym-quick').forEach(function (b) {
          b.addEventListener('click', function (ev) {
            ev.preventDefault();
            var f = document.getElementById('gl-dym-focus');
            if (!f) return;
            var cur = parseInt(f.value, 10);
            if (isNaN(cur)) cur = 0;
            f.value = Math.min(1440, cur + parseInt(b.getAttribute('data-q'), 10));
          });
        });
      }

      // 4) NSV-Feld: "Erfolg ohne Waage" -> "Fortschritt ohne Umsatz"
      var nsv = document.getElementById('gl-dy-nsv');
      if (nsv) {
        nsv.placeholder = 'Auch ohne Umsatz: Was ist dir heute gelungen?';
        var nlab = nsv.previousElementSibling;
        if (nlab && nlab.classList.contains('gl-dy-lbl')) {
          nlab.innerHTML = '\uD83C\uDFC6 ' + esc(lbl('nsv_label', 'Fortschritt ohne Umsatz')) +
            ' <span class="gl-dy-hint">(' + esc(lbl('nsv_hint', 'z.B. erster Lead, 3 Klicks, positives Feedback')) + ')</span>';
        }
      }

      // 5) Foto-Label: Screenshot statt Fortschritts-Foto
      var photoBox = document.getElementById('gl-dy-photo-box');
      if (photoBox) {
        var plab = photoBox.previousElementSibling;
        if (plab && plab.classList.contains('gl-dy-lbl')) {
          plab.textContent = 'Screenshot / Beleg (optional, nur f\u00fcr dich)';
        }
      }

      // 6) Untertitel im Kopfbereich
      var sub = document.querySelector('.gl-dy-head p');
      if (sub) sub.textContent = '2 Minuten am Tag: Umsetzung festhalten, Muster erkennen, dranbleiben.';
    } catch (e) { /* fail-silent */ }
  }

  // ── Ziel-Formular umbauen (erscheint erst nach Klick auf den Stift) ──
  function patchGoalForm() {
    var start = document.getElementById('gl-dy-g-start');
    if (!start || start.getAttribute('data-dym') === '1') return;
    start.setAttribute('data-dym', '1');
    try {
      var target = document.getElementById('gl-dy-g-target');
      var sLab = start.previousElementSibling;
      if (sLab && sLab.classList.contains('gl-dy-lbl')) sLab.textContent = lbl('goal_start_label', 'Start-Umsatz (\u20ac/Monat)');
      if (target) {
        var tLab = target.previousElementSibling;
        if (tLab && tLab.classList.contains('gl-dy-lbl')) tLab.textContent = lbl('goal_target_label', 'Ziel-Umsatz (\u20ac/Monat)');
        target.setAttribute('step', '1');
      }
      start.setAttribute('step', '1');
      var txt = document.getElementById('gl-dy-g-txt');
      if (txt) {
        txt.placeholder = 'z.B. 500 \u20ac pro Monat bis Weihnachten';
        var xLab = txt.previousElementSibling;
        if (xLab && xLab.classList.contains('gl-dy-lbl')) xLab.textContent = lbl('goal_label', 'Mein Umsatzziel') + ' (Text)';
      }
    } catch (e) {}
  }

  // ── Verlauf: kg -> EUR in Meta-Zeilen und Chart-Skala ──
  function patchVerlauf() {
    try {
      var body = document.getElementById('gl-dy-body');
      if (!body) return;
      var nodes = body.querySelectorAll('.gl-dy-e-meta, .gl-dy-chart + div span');
      nodes.forEach(function (n) {
        if (n.getAttribute('data-dym') === '1') return;
        if (n.textContent.indexOf(' kg') === -1) return;
        n.setAttribute('data-dym', '1');
        n.textContent = n.textContent.split(' kg').join(' \u20ac');
      });
    } catch (e) {}
  }

  // ── Abnehm-spezifische Fremd-Patches entfernen ──
  // member-diary-nutrition-patch.js haengt ein Ernaehrungs-Journal an und
  // schreibt ueber /nutrition/entry in meals + water_ml - genau die Spalten,
  // die im Money-Mode Aktionen und Fokus-Minuten tragen. Karte entfernen.
  // member-diary-goal-safety-patch.js injiziert ein Koerpergroessen-Feld,
  // das hier keinen Sinn ergibt (Backend ignoriert height_cm im Money-Mode).
  function cleanupWeightUi() {
    try {
      var nut = document.getElementById('gl-dyn-card');
      if (nut) nut.remove();
      var h = document.getElementById('gl-dy-g-height');
      if (h) {
        var hl = h.previousElementSibling;
        if (hl && hl.classList.contains('gl-dy-lbl')) hl.remove();
        h.remove();
      }
    } catch (e) {}
  }

  // ── Mode ermitteln und Polling starten ──
  async function boot() {
    try {
      if (typeof API === 'undefined' || !API.get) return false;
      var st = await API.get('/diary/status');
      if (!st) return false;
      CFG = st.labels || null;
      var mode = st.mode || (CFG && CFG.mode) || 'weight';
      ACTIVE = (mode === 'money');
    } catch (e) { return false; }
    if (!ACTIVE) {
      console.log('[member-diary-money v1.0] inaktiv (mode != money)');
      return true;
    }
    injectStyles();
    wrapApi();
    // Intervall-Polling statt MutationObserver (kein CPU-Risiko am body).
    setInterval(function () {
      patchCheckin();
      patchGoalForm();
      patchVerlauf();
      cleanupWeightUi();
    }, 450);
    console.log('[member-diary-money v1.0] aktiv');
    return true;
  }

  // Erst starten, wenn die Diary-Seite ueberhaupt sichtbar ist.
  (function waitForDiary() {
    if (document.getElementById('gl-dy-body')) { boot(); return; }
    setTimeout(waitForDiary, 800);
  })();
})();
