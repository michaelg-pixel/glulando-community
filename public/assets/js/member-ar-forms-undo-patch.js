/**
 * member-ar-forms-undo-patch.js v1.0 (27.08.2026)
 *
 * Rueckgaengig nach dem Entfernen eines Elements auf der Buehne.
 *
 * DAS PROBLEM: das Kreuz am Element loescht sofort und endgueltig. Auf
 * einem Telefon liegen die drei Werkzeuge dicht beieinander — daneben
 * getippt, und ein Textblock samt Inhalt ist weg. Ein Rueckfrage-Dialog
 * waere hier falsch: er stuende bei jedem gewollten Loeschen im Weg.
 * Besser ist der schnelle Weg mit Netz darunter.
 *
 * WIE ES FUNKTIONIERT: der Klick wird in der Erfassungsphase mitgehoert,
 * BEVOR der Editor ihn bearbeitet. Dort wird das Element kopiert. Danach
 * wird geprueft, ob es wirklich verschwunden ist — nur dann erscheint der
 * Streifen. Der Editor selbst wird nicht angefasst; sein Schutz fuer das
 * E-Mail-Feld greift weiterhin, und in dem Fall bleibt der Streifen aus.
 *
 * SIEBEN SEKUNDEN: kurz genug, um nicht im Weg zu stehen, lang genug, um
 * den Fehler zu bemerken. Der Streifen sitzt ueber der Palette, damit er
 * auf dem Telefon nicht darunter verschwindet.
 */
(function () {
  'use strict';

  var _pend = null;    // { i, el }
  var _t = null;

  function B() { return window.GLArFormBuilder || null; }

  function styles() {
    if (document.getElementById('gl-fud-styles')) return;
    var css =
      '#gl-fud{position:fixed;left:12px;right:12px;z-index:80;' +
        'bottom:calc(104px + env(safe-area-inset-bottom));' +
        'background:#0F172A;color:#e2e8f0;border-radius:12px;padding:11px 13px;' +
        'display:flex;align-items:center;gap:10px;font-size:12.5px;line-height:1.4;' +
        'box-shadow:0 8px 22px rgba(15,23,42,.32)}' +
      '#gl-fud span{flex:1;min-width:0}' +
      '#gl-fud button{background:#22D3EE;color:#083344;border:0;border-radius:9px;' +
        'padding:8px 13px;font-size:12.5px;font-weight:750;font-family:inherit;cursor:pointer;' +
        'flex:0 0 auto}' +
      '@media(min-width:820px){#gl-fud{left:auto;right:20px;width:340px}}';
    var s = document.createElement('style');
    s.id = 'gl-fud-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function hide() {
    var el = document.getElementById('gl-fud');
    if (el) el.remove();
    if (_t) { clearTimeout(_t); _t = null; }
    _pend = null;
  }

  function undo() {
    var b = B();
    var f = b && b.current ? b.current() : null;
    if (!f || !_pend) { hide(); return; }
    var i = Math.min(_pend.i, (f.fields || []).length);
    f.fields.splice(i, 0, _pend.el);
    hide();
    if (b.repaint) b.repaint();
  }

  function show(label) {
    styles();
    var old = document.getElementById('gl-fud');
    if (old) old.remove();

    var d = document.createElement('div');
    d.id = 'gl-fud';
    d.innerHTML = '<span>' + label + ' entfernt.</span>' +
      '<button type="button">R\u00fcckg\u00e4ngig</button>';
    d.querySelector('button').addEventListener('click', undo);
    document.body.appendChild(d);

    if (_t) clearTimeout(_t);
    _t = setTimeout(hide, 7000);
  }

  function name(el) {
    if (!el) return 'Element';
    if (el.type === 'headline') return '\u00dcberschrift';
    if (el.type === 'text_block') return 'Textabsatz';
    if (el.type === 'image') return 'Bild';
    if (el.type === 'divider') return 'Trennlinie';
    if (el.type === 'spacer') return 'Abstand';
    return el.label || 'Feld';
  }

  function bind() {
    var root = document.getElementById('gl-fb-root');
    if (!root || root.__glFudBound) return;
    root.__glFudBound = true;

    // Erfassungsphase: laeuft VOR dem Handler des Editors.
    root.addEventListener('click', function (e) {
      var t = e.target && e.target.closest && e.target.closest('[data-rm]');
      if (!t) return;
      var b = B();
      var f = b && b.current ? b.current() : null;
      if (!f) return;

      var i = +t.getAttribute('data-rm');
      var el = (f.fields || [])[i];
      if (!el) return;

      var before = f.fields.length;
      var copy;
      try { copy = JSON.parse(JSON.stringify(el)); } catch (x) { return; }

      // Nach dem Editor nachsehen: nur wenn wirklich entfernt wurde.
      setTimeout(function () {
        var g = b.current ? b.current() : null;
        if (!g || !g.fields || g.fields.length !== before - 1) return;
        _pend = { i: i, el: copy };
        show(name(copy));
      }, 0);
    }, true);
  }

  setInterval(bind, 700);
  bind();
})();
