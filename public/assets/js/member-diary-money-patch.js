/**
 * member-diary-money-patch.js v1.4 (08.08.2026)
 * Additiver Patch: macht aus dem Erfolgs-Tagebuch ein Momentum-Tagebuch fuer
 * die Nische "online Geld verdienen". Aendert member-diary.js NICHT.
 * Aktiv nur, wenn GET /diary/status mode = "money" liefert (Widget-Config des
 * diary_checkin-Widgets, Backend v2.1).
 *
 * v1.1: KEIN AUFBLITZEN MEHR. Die Ausblend-Regeln werden schon beim Laden des
 *       Scripts synchron in den <head> geschrieben, also bevor member-diary.js
 *       rendert. Der erkannte Mode wird in localStorage gecacht; ergibt der
 *       Status "weight", wird die Vorab-Ausblendung sofort wieder entfernt.
 *
 * v1.2: Screenshot-/Beleg-Feld entfernt. Die Karte "Datenschutz &
 *       Einwilligungen" (member-diary-privacy-patch.js) zeigt hier keine
 *       Einwilligungs-Zeilen mehr: das Ernaehrungs-Journal ist im Money-Mode
 *       nicht nutzbar, und die Tagebuch-Einwilligung nach Art. 9 entfaellt
 *       (HealthConsentMiddleware v1.1) - ein Widerruf-Button ohne Wirkung waere
 *       irrefuehrend. Der Loesch-Button nach Art. 17 bleibt erhalten.
 *
 * v1.3: Kopfzeile umgestellt. Titel und Untertitel kommen aus
 *       member-diary-space-card.js bzw. member-diary-standalone-header-patch.js
 *       und waren dort hart auf "Erfolgs-Tagebuch" / "Taeglich reflektieren,
 *       Muster erkennen" gesetzt. Wird jetzt aus der Widget-Config abgeleitet.
 *
 * v1.4: Verlauf-Tab. Der wird komplett von member-diary-verlauf-chart-patch.js
 *       gerendert und hatte "Gewichtsverlauf", "2x gewogen", "kg" usw. hart
 *       im Code. Statt punktueller Selektoren laeuft jetzt ein TreeWalker mit
 *       Ersetzungstabelle ueber #gl-dy-body - idempotent, deckt Chart-Titel,
 *       Trend-Karten, Hinweiskarte und Eintragsliste in einem Rutsch ab.
 *       Ausserdem: die weissen Chart-/Trend-Karten bekommen im Dark Mode
 *       passende Farben (waren #fff auf dunklem Grund).
 *
 * Umbau: Hunger/Schlaf raus, Fokus-Minuten + Aktions-Chips rein, Ziel- und
 * Verlauf-Labels auf Umsatz, focus_min/actions per API.post-Wrapper an den
 * Check-in, abnehm-spezifische Fremd-Patches raus. Alles fail-silent.
 */
(function () {
  'use strict';

  var CACHE_KEY = 'gl_diary_mode';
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

  function cachedMode() {
    try { return localStorage.getItem(CACHE_KEY); } catch (e) { return null; }
  }
  function setCachedMode(m) {
    try {
      if (m) localStorage.setItem(CACHE_KEY, m);
      else localStorage.removeItem(CACHE_KEY);
    } catch (e) {}
  }

  /**
   * Synchrone Vorab-Ausblendung. Wird sofort beim Laden geschrieben, damit
   * abnehm-spezifische Bloecke gar nicht erst sichtbar werden. :has() deckt
   * alle aktuellen Mobile-Browser ab; faellt es aus, greift weiterhin das
   * Polling (dann blitzt es hoechstens kurz, aber nichts geht kaputt).
   */
  function injectPrehide() {
    if (document.getElementById('gl-dym-prehide')) return;
    var css =
      '#gl-dyn-card{display:none !important}' +
      '#gl-dy-g-height{display:none !important}' +
      '.gl-dy-lbl:has(+ #gl-dy-g-height){display:none !important}' +
      '.gl-dy-slider-row:has(#gl-dy-hunger),.gl-dy-slider-row:has(#gl-dy-sleep){display:none !important}' +
      '.gl-dy-lbl:has(+ .gl-dy-slider-row #gl-dy-hunger),' +
      '.gl-dy-lbl:has(+ .gl-dy-slider-row #gl-dy-sleep){display:none !important}' +
      // v1.2: Screenshot-Feld + Einwilligungs-Zeilen der Datenschutz-Karte
      '#gl-dy-photo-box,#gl-dy-file{display:none !important}' +
      '.gl-dy-lbl:has(+ #gl-dy-photo-box){display:none !important}' +
      '#gl-dyp2 .gl-dyp2-row{display:none !important}';
    var s = document.createElement('style');
    s.id = 'gl-dym-prehide';
    s.textContent = css;
    (document.head || document.documentElement).appendChild(s);
  }
  function removePrehide() {
    var s = document.getElementById('gl-dym-prehide');
    if (s) s.remove();
  }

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
      '@media(max-width:400px){.gl-dym-chip{font-size:12.5px;padding:8px 11px}}' +
      // v1.4: Chart-/Trend-Karten des Verlauf-Patches im Dark Mode lesbar machen
      'body.dark .gl-dvc-chart-card,body.dark .gl-dvc-trend-box{background:#111b21;border-color:#2a3942}' +
      'body.dark .gl-dvc-chart-title,body.dark .gl-dvc-chart-card b{color:#e9edef}' +
      'body.dark .gl-dvc-chart-card div{color:#aebac1}';
    var s = document.createElement('style');
    s.id = 'gl-dym-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  // ── Eingaben lesen ──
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
      metric.setAttribute('step', '0.01');
      metric.setAttribute('max', '99999999');
      metric.placeholder = lbl('metric_placeholder', 'z.B. 24,90 \u2014 0 ist auch ein Eintrag');

      // Hunger + Schlaf ausblenden (bleiben im DOM fuer member-diary.js)
      ['gl-dy-hunger', 'gl-dy-sleep'].forEach(function (id) {
        var inp = document.getElementById(id);
        if (!inp) return;
        var row = inp.closest('.gl-dy-slider-row');
        if (!row) return;
        row.classList.add('gl-dym-hide');
        var lab = row.previousElementSibling;
        if (lab && lab.classList.contains('gl-dy-lbl')) lab.classList.add('gl-dym-hide');
      });

      // Fokus-Minuten + Aktions-Chips nach dem Energie-Slider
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

      // NSV-Feld umbenennen
      var nsv = document.getElementById('gl-dy-nsv');
      if (nsv) {
        nsv.placeholder = 'Auch ohne Umsatz: Was ist dir heute gelungen?';
        var nlab = nsv.previousElementSibling;
        if (nlab && nlab.classList.contains('gl-dy-lbl')) {
          nlab.innerHTML = '\uD83C\uDFC6 ' + esc(lbl('nsv_label', 'Fortschritt ohne Umsatz')) +
            ' <span class="gl-dy-hint">(' + esc(lbl('nsv_hint', 'z.B. erster Lead, 3 Klicks, positives Feedback')) + ')</span>';
        }
      }

      var sub = document.querySelector('.gl-dy-head p');
      if (sub) sub.textContent = '2 Minuten am Tag: Umsetzung festhalten, Muster erkennen, dranbleiben.';
    } catch (e) { /* fail-silent */ }
  }

  // ── Ziel-Formular umbauen ──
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

  // ── Verlauf-Tab: Gewichts- auf Umsatz-Sprache ──
  // Der Tab wird von member-diary-verlauf-chart-patch.js gerendert. Statt
  // einzelne Selektoren zu treffen, laeuft ein TreeWalker ueber die Textknoten.
  // Die Ersetzungen sind idempotent: ist "Gewicht" einmal weg, passiert nichts.
  var TXT = [
    ['Gewichtsverlauf', 'Umsatzverlauf'],
    ['dein Gewicht ein', 'deine Einnahmen ein'],
    ['2\u00d7 gewogen', '2\u00d7 eingetragen'],
    ['Wiege-Eintrag', 'Umsatz-Eintrag'],
    ['Fortschritts-Foto', 'Beleg'],
    [' kg', ' \u20ac']
  ];

  function patchVerlauf() {
    try {
      var body = document.getElementById('gl-dy-body');
      if (!body) return;
      var walker = document.createTreeWalker(body, NodeFilter.SHOW_TEXT, null);
      var node;
      while ((node = walker.nextNode())) {
        var t = node.nodeValue;
        if (!t || t.length < 3) continue;
        var out = t;
        for (var i = 0; i < TXT.length; i++) {
          if (out.indexOf(TXT[i][0]) !== -1) out = out.split(TXT[i][0]).join(TXT[i][1]);
        }
        if (out !== t) node.nodeValue = out;
      }
    } catch (e) {}
  }

  // ── Kopfzeile (Space-Card bzw. Standalone-Header) ──
  function headerTitle() {
    var t = lbl('title', 'Momentum-Tagebuch');
    return t.replace(/^Mein\s+/i, '');
  }

  function patchHeader() {
    try {
      var sub = 'Umsetzung festhalten, Muster erkennen';
      document.querySelectorAll('.wa-ct-head-name, .gl-dy-sah-title').forEach(function (n) {
        if (n.getAttribute('data-dym') === '1') return;
        if (n.textContent.indexOf('Tagebuch') === -1) return;
        n.setAttribute('data-dym', '1');
        n.textContent = headerTitle();
      });
      document.querySelectorAll('.wa-ct-head-sub').forEach(function (n) {
        if (n.getAttribute('data-dym') === '1') return;
        if (n.textContent.indexOf('reflektieren') === -1) return;
        n.setAttribute('data-dym', '1');
        n.textContent = sub;
      });
    } catch (e) {}
  }

  // ── Abnehm-spezifische Fremd-Patches entfernen ──
  // member-diary-nutrition-patch.js schreibt ueber /nutrition/entry in
  // meals + water_ml - genau die Spalten, die im Money-Mode Aktionen und
  // Fokus-Minuten tragen. member-diary-goal-safety-patch.js injiziert ein
  // Koerpergroessen-Feld (Backend ignoriert height_cm im Money-Mode).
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
      // v1.2: Screenshot-/Beleg-Block komplett entfernen
      var pbox = document.getElementById('gl-dy-photo-box');
      if (pbox) {
        var plab = pbox.previousElementSibling;
        if (plab && plab.classList.contains('gl-dy-lbl')) plab.remove();
        pbox.remove();
      }
      var pfile = document.getElementById('gl-dy-file');
      if (pfile) pfile.remove();
      // v1.2: Datenschutz-Karte - Einwilligungs-Zeilen raus, Loeschung bleibt
      var priv = document.getElementById('gl-dyp2');
      if (priv && priv.getAttribute('data-dym') !== '1') {
        priv.setAttribute('data-dym', '1');
        priv.querySelectorAll('.gl-dyp2-row').forEach(function (r) { r.remove(); });
        var head = priv.querySelector('.gl-dyp2-h');
        if (head) head.innerHTML = '\uD83D\uDD12 Deine Daten';
        var note = priv.querySelector('.gl-dyp2-note');
        if (note) note.textContent = 'Deine Eintr\u00e4ge sind privat und nur f\u00fcr dich sichtbar. '
          + 'Beitr\u00e4ge, die du in der Community geteilt hast, bleiben bestehen und kannst du dort selbst entfernen.';
      }
    } catch (e) {}
  }

  function tick() {
    if (!ACTIVE) return;   // Status hat doch weight ergeben -> nichts anfassen
    patchCheckin();
    patchGoalForm();
    patchVerlauf();
    patchHeader();
    cleanupWeightUi();
  }

  function startPolling() {
    // Erste 6 Sekunden engmaschig (Render-Phase), danach sparsam.
    var fast = setInterval(tick, 150);
    setTimeout(function () {
      clearInterval(fast);
      setInterval(tick, 600);
    }, 6000);
    tick();
  }

  // ── Mode ermitteln ──
  async function boot() {
    var started = false;
    // Cache -> sofort loslegen, ohne auf das Netz zu warten.
    if (cachedMode() === 'money') {
      ACTIVE = true;
      injectStyles();
      wrapApi();
      startPolling();
      started = true;
    }
    try {
      if (typeof API === 'undefined' || !API.get) { removePrehide(); return; }
      var st = await API.get('/diary/status');
      if (!st) { removePrehide(); return; }
      CFG = st.labels || null;
      var mode = st.mode || (CFG && CFG.mode) || 'weight';
      setCachedMode(mode);
      if (mode !== 'money') {
        // Community ist doch nicht im Money-Mode -> Vorab-Ausblendung zuruecknehmen
        ACTIVE = false;
        removePrehide();
        console.log('[member-diary-money v1.4] inaktiv (mode != money)');
        return;
      }
      ACTIVE = true;
      if (!started) {
        injectStyles();
        wrapApi();
        startPolling();
      }
      console.log('[member-diary-money v1.4] aktiv');
    } catch (e) { removePrehide(); }
  }

  // Vorab-Ausblendung sofort - ausser die Community ist bekannt als weight-Mode.
  // Ohne Cache lieber kurz zu wenig zeigen als das falsche Tagebuch aufblitzen.
  if (cachedMode() !== 'weight') injectPrehide();

  // Boot, sobald das Tagebuch gerendert wird.
  (function waitForDiary() {
    if (document.getElementById('gl-dy-body')) { boot(); return; }
    setTimeout(waitForDiary, 400);
  })();
})();
