/**
 * member-ar-forms-ready-patch.js v1.0 (27.08.2026)
 *
 * Warnt im Formularbereich, wenn der Versand noch nicht eingerichtet ist.
 *
 * DAS PROBLEM: der Baukasten prueft nichts. Der Kunde baut ein Formular,
 * veroeffentlicht es, Anmeldungen laufen ein — aber ohne bestaetigte
 * Absenderdomain geht die Bestaetigungsmail nie raus. Jeder Kontakt bleibt
 * auf "Offen", niemand darf angeschrieben werden (§ 7 UWG), und nichts auf
 * der Seite sagt es. Ein stiller Totalausfall.
 *
 * Die alte Seite /autoresponder/formular hatte diesen Hinweis; der neue
 * Editor uebernahm ihn nicht.
 *
 * DATENQUELLE ist der vorhandene, nur lesende Endpunkt
 * GET /member/autoresponder/form (send_ready, domain, reason). Kein
 * zweiter Pruefweg — zwei Wahrheiten ueber denselben Zustand waeren
 * schlimmer als keine.
 *
 * EINMAL GEHOLT, DANN GEMERKT: der Zustand aendert sich nicht waehrend
 * man ein Formular baut, und die Liste wird bei jeder Aenderung neu
 * gezeichnet. Ein Aufruf je Seitenbesuch reicht.
 *
 * KEIN MutationObserver (CPU-Freeze) — Abgleich per setInterval.
 */
(function () {
  'use strict';

  var ID = 'gl-fry';
  var DOMAIN = '/autoresponder/domain';
  var _d = null;        // Antwort, sobald da
  var _asked = false;

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  }

  function styles() {
    if (document.getElementById('gl-fry-styles')) return;
    var css =
      '.gl-fry{display:flex;gap:10px;align-items:flex-start;border-radius:12px;' +
        'padding:12px 13px;margin:0 0 12px;font-size:12.5px;line-height:1.6;' +
        'background:#FFF7ED;color:#9A3412}' +
      '.gl-fry.ok{background:#ECFEFF;color:#155E75}' +
      '.gl-fry-ic{flex:0 0 auto;font-weight:800}' +
      '.gl-fry-go{display:inline-block;margin-top:8px;background:#0891B2;color:#fff;border:0;' +
        'font-family:inherit;font-size:12.5px;font-weight:700;padding:8px 13px;border-radius:9px;' +
        'cursor:pointer}' +
      'body.gl-ar-dark .gl-fry{background:rgba(245,158,11,.16);color:#fcd34d}' +
      'body.gl-ar-dark .gl-fry.ok{background:rgba(34,211,238,.16);color:#a5f3fc}';
    var s = document.createElement('style');
    s.id = 'gl-fry-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function nav() {
    if (typeof Router !== 'undefined' && Router.navigate) Router.navigate(DOMAIN);
    else location.href = DOMAIN;
  }

  function html() {
    if (_d.send_ready) {
      return '<div class="gl-fry ok" id="' + ID + '"><span class="gl-fry-ic">\u2713</span>' +
        '<span>Versand bereit \u2014 Best\u00e4tigungsmails gehen \u00fcber ' +
        esc(_d.domain || 'deine Domain') + ' raus.</span></div>';
    }
    return '<div class="gl-fry" id="' + ID + '"><span class="gl-fry-ic">!</span><span>' +
      '<b>Der Versand ist noch nicht eingerichtet.</b> ' +
      esc(_d.reason || 'Bitte Absenderdomain best\u00e4tigen.') +
      ' Das Formular nimmt Anmeldungen zwar an, die Best\u00e4tigungsmail kann aber nicht ' +
      'raus \u2014 damit bleibt jeder Kontakt auf \u201eOffen\u201c und darf nicht ' +
      'angeschrieben werden.' +
      '<br><button class="gl-fry-go" type="button" data-fry="1">Einrichtung \u00f6ffnen</button>' +
      '</span></div>';
  }

  function sync() {
    var root = document.getElementById('gl-fb-root');
    if (!root) return;
    var box = root.querySelector('.gl-fb');
    if (!box) return;

    if (!_asked) {
      _asked = true;
      API.get('/member/autoresponder/form').then(function (r) { _d = r || null; })
        .catch(function () { _d = null; });
      return;
    }
    if (!_d) return;
    // Ein gruenes "alles bereit" waere reine Deko und kostet auf dem Handy
    // eine Bildschirmhoehe. Nur der Warnfall wird gezeigt.
    if (_d.send_ready) return;
    if (document.getElementById(ID)) return;

    styles();
    var first = box.firstElementChild;
    if (first) first.insertAdjacentHTML('afterend', html());
    else box.insertAdjacentHTML('afterbegin', html());

    if (!root.__glFryBound) {
      root.__glFryBound = true;
      root.addEventListener('click', function (e) {
        var b = e.target && e.target.closest && e.target.closest('[data-fry]');
        if (!b) return;
        e.stopPropagation();
        nav();
      });
    }
  }

  setInterval(sync, 600);
  sync();
})();
