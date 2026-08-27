/**
 * member-ar-forms-flow-link-patch.js v1.0 (27.08.2026)
 *
 * Beantwortet im Formularbereich die Frage "und dann?".
 *
 * DAS PROBLEM: nach dem Veroeffentlichen sagte nichts, was mit einem neuen
 * Kontakt passiert. Die Verbindung entsteht an anderer Stelle — im
 * Startelement "Anmeldung bestaetigt" einer Kampagne ueber dessen form_id.
 * Wer nur den Editor kennt, baut ein Formular ins Leere.
 *
 * Datenquelle: GET /member/autoresponder/forms/flows
 * (MemberArFormFlowsController) — eine Antwort fuer alle Formulare.
 *
 * DREI ZUSTAENDE, DREI TEXTE:
 *   - Kampagne haengt an genau diesem Formular  -> Name nennen
 *   - Kampagne startet fuer JEDE Anmeldung (form_id 0) -> ebenfalls nennen,
 *     aber als "alle Anmeldungen" kennzeichnen. Der Unterschied ist wichtig:
 *     wer zwei Freebies betreibt, verschickt sonst beides an jeden.
 *   - nichts verbunden -> deutlich sagen und den Weg zu den Kampagnen zeigen
 *
 * ENTWURFS-KAMPAGNEN ZAEHLEN NICHT als Verbindung: eine Kampagne im Status
 * "draft" startet nicht. Sie wird genannt, aber als inaktiv markiert.
 *
 * KEIN MutationObserver (CPU-Freeze) — Abgleich per setInterval.
 */
(function () {
  'use strict';

  var FLOWS = '/autoresponder/kampagnen';
  var _links = null;
  var _asked = false;

  function B() { return window.GLArFormBuilder || null; }

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }

  function styles() {
    if (document.getElementById('gl-ffl-styles')) return;
    var css =
      '.gl-ffl{font-size:11.5px;line-height:1.55;color:var(--text-muted,#94a3b8);' +
        'margin-top:9px;padding-top:9px;border-top:1px solid var(--border,#eef2f7)}' +
      '.gl-ffl b{color:#0E7490}' +
      '.gl-ffl .gl-ffl-no{color:#B45309;font-weight:650}' +
      '.gl-ffl-btn{margin-top:8px;width:100%;background:transparent;color:#0E7490;' +
        'border:1px solid var(--border,#e2e8f0);border-radius:9px;padding:9px;font-size:12px;' +
        'font-weight:650;font-family:inherit;cursor:pointer}' +
      'body.gl-ar-dark .gl-ffl{border-top-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-ffl b{color:#67E8F9}' +
      'body.gl-ar-dark .gl-ffl-btn{border-color:#1e2d4d;color:#67E8F9}';
    var s = document.createElement('style');
    s.id = 'gl-ffl-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function nav() {
    if (typeof Router !== 'undefined' && Router.navigate) Router.navigate(FLOWS);
    else location.href = FLOWS;
  }

  /** Text fuer ein Formular. */
  function text(formId) {
    var mine = [], all = [];
    (_links || []).forEach(function (l) {
      if (+l.form_id === +formId) mine.push(l);
      else if (+l.form_id === 0) all.push(l);
    });

    function nm(l) {
      return '<b>' + esc(l.name) + '</b>' + (l.status === 'active' ? '' : ' (nicht aktiv)');
    }

    if (mine.length) {
      return 'Startet nach der Best\u00e4tigung: ' + mine.map(nm).join(', ') + '.';
    }
    if (all.length) {
      return 'Startet nach der Best\u00e4tigung: ' + all.map(nm).join(', ') +
        ' \u2014 diese Kampagne l\u00e4uft f\u00fcr <u>alle</u> Anmeldungen, nicht nur f\u00fcr ' +
        'dieses Formular.';
    }
    return '<span class="gl-ffl-no">Keine Kampagne verbunden.</span> Nach der Best\u00e4tigung ' +
      'passiert nichts weiter. Verbinden geht in der Kampagne \u00fcber das Startelement ' +
      '\u201eAnmeldung best\u00e4tigt\u201c.';
  }

  function listSync(root, b) {
    var forms = (b.catalog() && b.catalog().forms) || [];
    if (!forms.length) return;
    var rows = root.querySelectorAll('.gl-fb-row[data-open]');
    for (var i = 0; i < rows.length; i++) {
      var card = rows[i].parentNode;
      if (!card || card.querySelector('.gl-ffl')) continue;
      var id = +rows[i].getAttribute('data-open');
      card.insertAdjacentHTML('beforeend', '<div class="gl-ffl">' + text(id) + '</div>');
    }
  }

  function editorSync(root, b) {
    var f = b.current();
    if (!f || !f.id) return;                     // ungespeichert: noch nichts zu binden
    var anchor = document.getElementById('gl-fb-design');
    if (!anchor || root.querySelector('.gl-ffl')) return;
    anchor.insertAdjacentHTML('beforebegin',
      '<div class="gl-ffl" style="border-top:0;padding-top:0;margin:0 0 11px">' + text(f.id) +
      '<button class="gl-ffl-btn" type="button" data-ffl="1">Kampagnen \u00f6ffnen</button></div>');
  }

  function sync() {
    var b = B();
    if (!b || !b.catalog || !b.current) return;
    var root = document.getElementById('gl-fb-root');
    if (!root) return;

    if (!_asked) {
      _asked = true;
      API.get('/member/autoresponder/forms/flows').then(function (r) {
        _links = (r && r.links) || [];
      }).catch(function () { _links = []; });
      return;
    }
    if (_links === null) return;

    styles();
    if (!root.__glFflBound) {
      root.__glFflBound = true;
      root.addEventListener('click', function (e) {
        var t = e.target && e.target.closest && e.target.closest('[data-ffl]');
        if (!t) return;
        e.stopPropagation();
        nav();
      });
    }

    if (b.current()) editorSync(root, b); else listSync(root, b);
  }

  setInterval(sync, 600);
  sync();
})();
