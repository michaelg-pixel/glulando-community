/**
 * member-diary-goal-safety-patch.js v1.0 (31.07.2026)
 * Additive Erweiterung des Ziel-Formulars im Erfolgs-Tagebuch. Aendert
 * member-diary.js NICHT, sondern:
 *  1) injiziert ein optionales Feld "Koerpergroesse (cm)" in das Ziel-Formular
 *     (#gl-dy-goal-card), sobald es geoeffnet wird,
 *  2) haengt height_cm an den bestehenden POST /diary/goal an (API.post-Wrapper,
 *     strikt nur fuer diese eine Route),
 *  3) zeigt den Hinweis aus goal.safety_note als ruhige Info-Karte unter der
 *     Ziel-Karte an, wenn das Wunschgewicht unter dem gesunden Bereich liegt.
 *
 * Backend: DiaryController v2.0 + DiarySafetyHelper (BMI-Grenze 18.5, Fallback
 * 78 % vom Startgewicht). Ohne Groesse greift nur der groebere Fallback — daher
 * dieses Feld.
 *
 * Der Hinweis blockiert nichts: das Ziel wird immer gespeichert. Es entfallen
 * lediglich Punkte, Meilenstein-Feier und der oeffentliche Gratulations-Post.
 * Fail-silent: bricht das Tagebuch bei keinem Fehler.
 */
(function () {
  'use strict';

  var _note = null;      // aktueller safety_note-Text (oder null)
  var _height = null;    // zuletzt bekannte Koerpergroesse
  var _patched = false;

  function esc(s) {
    var d = document.createElement('div');
    d.textContent = String(s == null ? '' : s);
    return d.innerHTML;
  }

  function injectCSS() {
    if (document.getElementById('gl-dygs-css')) return;
    var s = document.createElement('style');
    s.id = 'gl-dygs-css';
    s.textContent =
      '.gl-dygs-note{background:#fffbeb;border:1px solid #fde68a;border-radius:14px;' +
        'padding:12px 14px;margin-bottom:12px;font-size:13px;line-height:1.55;color:#92400e}' +
      '.gl-dygs-note b{display:block;font-weight:800;margin-bottom:4px;color:#7c2d12}' +
      '.gl-dygs-hint{font-size:11px;color:#94a3b8;font-weight:500}' +
      '@media(max-width:480px){.gl-dygs-note{font-size:12.5px}}';
    document.head.appendChild(s);
  }

  /* ── 1) Groessen-Feld ins Ziel-Formular injizieren ── */
  function injectHeightField() {
    var dateIn = document.getElementById('gl-dy-g-date');
    if (!dateIn) return;                                  // Formular nicht offen
    if (document.getElementById('gl-dy-g-height')) return; // schon injiziert

    // Label des Datumsfeldes finden, um davor einzufuegen
    var anchor = dateIn.previousElementSibling;
    if (!anchor || anchor.className.indexOf('gl-dy-lbl') === -1) anchor = dateIn;

    var val = (_height != null && _height !== '') ? String(_height) : '';
    var html =
      '<label class="gl-dy-lbl">K\u00f6rpergr\u00f6\u00dfe (cm) ' +
        '<span class="gl-dygs-hint">(optional \u2014 hilft uns, dein Ziel realistisch einzuordnen)</span></label>' +
      '<input class="gl-dy-in" id="gl-dy-g-height" type="number" step="1" min="120" max="250" ' +
        'inputmode="numeric" placeholder="z.B. 168" value="' + esc(val) + '">';
    anchor.insertAdjacentHTML('beforebegin', html);
  }

  /* ── 3) Hinweis-Karte unter der Ziel-Karte ── */
  function renderNote() {
    var card = document.getElementById('gl-dy-goal-card');
    if (!card) return;
    var existing = document.getElementById('gl-dygs-note');

    if (!_note) { if (existing) existing.remove(); return; }
    if (existing) return; // schon da

    injectCSS();
    var html =
      '<div class="gl-dygs-note" id="gl-dygs-note">' +
        '<b>\uD83D\uDCA1 Kurzer Hinweis zu deinem Ziel</b>' +
        esc(_note) +
      '</div>';
    card.insertAdjacentHTML('afterend', html);
  }

  /* ── 2) height_cm an POST /diary/goal anhaengen ── */
  function patchApi() {
    if (_patched) return;
    if (typeof API === 'undefined' || typeof API.post !== 'function') return;
    _patched = true;

    var orig = API.post;
    API.post = function (url, data) {
      var isGoal = false;
      try { isGoal = String(url).indexOf('/diary/goal') === 0; } catch (e) {}
      if (!isGoal) return orig.apply(API, arguments);

      var payload = data || {};
      try {
        var h = document.getElementById('gl-dy-g-height');
        if (h && h.value !== '') {
          var n = parseInt(h.value, 10);
          if (!isNaN(n) && n >= 120 && n <= 250) {
            payload = Object.assign({}, payload, { height_cm: n });
            _height = n;
          }
        }
      } catch (e) { /* ohne Groesse weiter */ }

      var p = orig.call(API, url, payload);
      try {
        return p.then(function (r) {
          try {
            _note = (r && r.safety_note) ? r.safety_note : null;
            if (r && r.goal && r.goal.height_cm != null) _height = r.goal.height_cm;
            setTimeout(renderNote, 60); // nach dem Re-Render von renderCheckin()
          } catch (e) {}
          return r;
        });
      } catch (e) { return p; }
    };
  }

  /* ── Initialer Status: Groesse + evtl. bestehender Hinweis ── */
  async function loadStatus() {
    try {
      if (typeof API === 'undefined' || !API.get) return;
      var st = await API.get('/diary/status');
      var g = st && st.goal;
      if (!g) return;
      if (g.height_cm != null) _height = g.height_cm;
      _note = g.safety_note || null;
      renderNote();
    } catch (e) { /* fail-silent */ }
  }

  /* ── Poll-Hook (Muster wie member-diary-plus-patch.js) ── */
  function boot() {
    injectCSS();
    patchApi();

    var loaded = false;
    setInterval(function () {
      if (typeof State === 'undefined' || !State.user) return;
      if (typeof API === 'undefined') return;
      patchApi();

      // Nur aktiv, wenn das Tagebuch gerendert ist
      if (!document.getElementById('gl-dy-body')) return;

      if (!loaded) { loaded = true; loadStatus(); }
      injectHeightField();
      renderNote();
    }, 800);

    console.log('[member-diary-goal-safety v1.0] active');
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
  } else {
    boot();
  }
})();
