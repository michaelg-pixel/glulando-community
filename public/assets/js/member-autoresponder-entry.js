/**
 * member-autoresponder-entry.js v1.1 (25.08.2026)
 * v1.1: Space-Erkennung prueft Slug UND Name. Die Admin-UI vergibt Slugs
 *       teilweise automatisch ("allgemeiner-feed-3") — eine reine
 *       Slug-Erkennung waere dort still ausgefallen.
 *
 * Einstiegspunkte zum Autoresponder:
 *   1. Space-Karte — Space mit "autoresponder" oder "hermes" im Slug oder
 *      Namen zeigt die Produktkarte. Keine DB-Config noetig.
 *      Muster wie member-diary-space-card.js.
 *   2. Sidebar-Link — erscheint erst, wenn der Zugang aktiviert wurde.
 *
 * WARUM DER LINK ERST NACH AKTIVIERUNG KOMMT: Ein dauerhafter Menuepunkt zu
 * einem Bereich, den man nicht nutzt, ist Rauschen. Der Space ist der
 * Verkaufsort, die Sidebar der Arbeitsweg. Statuspruefung genau einmal je
 * Sitzung, verzoegert — sie darf den Start nicht ausbremsen.
 */
(function () {
  'use strict';

  var PATH = '/autoresponder';
  var MATCH = /autoresponder|hermes/;
  var _checked = false;

  function esc(str) {
    if (str == null) return '';
    var d = document.createElement('div');
    d.textContent = String(str);
    return d.innerHTML;
  }

  function go() {
    if (typeof Router !== 'undefined' && Router.navigate) Router.navigate(PATH);
    else location.href = PATH;
  }

  // ── 1. Space-Karte ───────────────────────────────────────────────
  function isArSpace(s) {
    if (!s) return false;
    // Slug UND Name pruefen: die Admin-UI vergibt Slugs nicht immer aus
    // dem Namen, ein neu angelegter Space kann "allgemeiner-feed-4" heissen.
    return MATCH.test((s.slug || '').toLowerCase())
        || MATCH.test((s.name || '').toLowerCase());
  }

  function cardHtml() {
    return '<div style="padding:22px 18px 40px;max-width:560px;margin:0 auto">' +
      '<div style="text-align:center;font-size:44px;margin-bottom:6px">\u2709\uFE0F</div>' +
      '<h2 style="font-size:19px;font-weight:700;text-align:center;margin:0 0 10px">' +
        'Deine eigene E-Mail-Liste</h2>' +
      '<p style="font-size:14px;line-height:1.65;text-align:center;opacity:.75;margin:0 0 20px">' +
        'Sammle Kontakte, ordne sie mit Tags und schreibe sie automatisch an \u2014 ' +
        'in deinem eigenen, getrennten Bereich.</p>' +

      '<div style="background:rgba(30,64,175,.06);border:1px solid rgba(30,64,175,.18);' +
        'border-radius:14px;padding:16px 18px;margin-bottom:16px">' +
        '<div style="font-size:12.5px;font-weight:700;text-transform:uppercase;' +
          'letter-spacing:.4px;color:#1E40AF;margin-bottom:9px">Kostenlos starten</div>' +
        '<div style="font-size:13.5px;line-height:1.9">' +
          '\u2713 Bis 500 Kontakte<br>' +
          '\u2713 Tags, Sequenzen, Double-Opt-in<br>' +
          '\u2713 Digistore24-Webhooks unbegrenzt<br>' +
          '\u2713 Kein Abo, keine Kreditkarte' +
        '</div>' +
      '</div>' +

      '<button id="gl-arsp-go" style="width:100%;background:#1E40AF;color:#fff;border:0;' +
        'font-weight:700;font-size:14.5px;padding:14px;border-radius:11px;cursor:pointer;' +
        'font-family:inherit">Autoresponder \u00f6ffnen</button>' +

      '<p style="font-size:11.5px;line-height:1.6;opacity:.6;text-align:center;margin:14px 0 0">' +
        'Deine Kontakte liegen in einem eigenen, von der Community getrennten ' +
        'Bereich. Ab 501 Kontakten greift eine Preisstufe \u2014 wir sagen ' +
        'vorher Bescheid und sperren nichts.</p>' +
      '</div>';
  }

  function openArSpace(item) {
    var ct = document.getElementById('wa-ct');
    if (!ct) return;
    var w = document.getElementById('wa-welcome');
    if (w) w.style.display = 'none';

    var s = item.raw || {};
    var col = s.color || '#1E40AF';
    var ico = s.icon || '\u2709\uFE0F';

    ct.innerHTML =
      '<div class="wa-ct-head"><button class="wa-back" id="gl-arsp-back">&#8592;</button>' +
      '<div class="wa-ct-head-av" style="border-radius:12px;background:' + col +
        '18;font-size:22px;display:flex;align-items:center;justify-content:center">' +
        esc(ico) + '</div>' +
      '<div class="wa-ct-head-info"><div class="wa-ct-head-name">' +
        esc(s.name || 'Autoresponder') + '</div>' +
      '<div class="wa-ct-head-sub">' +
        esc(s.description || 'Eigene E-Mail-Liste aufbauen') + '</div></div></div>' +
      '<div class="wa-ct-body wfc-scroll" id="gl-arsp-body" style="padding:0">' +
        cardHtml() + '</div>';

    var back = document.getElementById('gl-arsp-back');
    if (back) back.addEventListener('click', function () {
      var shell = document.getElementById('wa-shell');
      if (shell) shell.classList.remove('wa-show-ct');
    });

    var btn = document.getElementById('gl-arsp-go');
    if (btn) btn.addEventListener('click', go);
  }

  function waitHook() {
    if (typeof WaContent === 'undefined' || !WaContent.open) {
      return setTimeout(waitHook, 200);
    }
    var _prev = WaContent.open;
    WaContent.open = function (item) {
      var s = item && item.raw ? item.raw : null;
      if (item && item.type === 'space' && isArSpace(s)) {
        openArSpace(item);
        return;
      }
      _prev.call(WaContent, item);
    };
  }
  waitHook();

  // ── 2. Sidebar-Link ──────────────────────────────────────────────
  var MAIL_SVG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" ' +
    'stroke-width="2" style="width:18px;height:18px">' +
    '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/></svg>';

  function addLink() {
    var nav = document.querySelector('.sidebar-nav');
    if (!nav || document.getElementById('gl-link-autoresponder')) return;

    var a = document.createElement('a');
    a.id = 'gl-link-autoresponder';
    a.href = PATH;
    a.setAttribute('data-link', '');
    a.innerHTML = '<span class="icon">' + MAIL_SVG + '</span> Autoresponder';

    var anchor = nav.querySelector('a[data-link][href="/profile"]')
      || nav.querySelector('a[data-link][href="/spaces"]');
    if (anchor && anchor.parentNode) anchor.parentNode.insertBefore(a, anchor);
    else nav.appendChild(a);
  }

  // Genau ein Statuscheck je Sitzung, verzoegert. Ein Fehler bleibt still —
  // der Space-Einstieg funktioniert unabhaengig davon weiter.
  var iv = setInterval(function () {
    if (typeof State === 'undefined' || !State.user || _checked) return;
    _checked = true;
    clearInterval(iv);

    setTimeout(function () {
      if (typeof API === 'undefined' || !API.get) return;
      API.get('/member/autoresponder/status').then(function (r) {
        if (!r || !r.active) return;
        addLink();
        // Sidebar wird bei Navigation neu aufgebaut — Link nachziehen.
        setInterval(function () {
          if (!document.getElementById('gl-link-autoresponder')) addLink();
        }, 1200);
      }).catch(function () { /* still */ });
    }, 2000);
  }, 700);

  window.addEventListener('beforeunload', function () { clearInterval(iv); });
})();
