/**
 * glulando — Rueckweg Community -> Admin v1.0
 * 07.08.2026
 *
 * admin-community-bridge.js hat einen Switch-Button Admin -> Community, aber
 * nur im Admin-Rail. Der Rueckweg fehlte komplett — und der Rail existiert im
 * mobilen Member-Layout ohnehin nicht. Ein Admin, der in der Community landet
 * (per Magic Link, ueber den Switch-Button oder einen geteilten Post), kam auf
 * dem Handy nicht mehr ins Dashboard zurueck.
 *
 * Loesung: kleiner fixed Chip unten links, nur fuer admin/superadmin und nur
 * auf Member-Pfaden. Unten LINKS, weil Composer- und Chat-FABs rechts sitzen;
 * 84px ueber dem Rand, damit eine eventuelle Bottom-Navigation frei bleibt.
 *
 * Additiv: keine bestehende Datei geaendert. Rueckbau = Zeile aus
 * scripts.json entfernen.
 */
(function () {
  'use strict';

  var BTN_ID = 'gl-admin-back';
  var TARGET = '/admin/home';

  function isAdmin() {
    try {
      if (typeof State === 'undefined' || !State.user) return false;
      var r = State.user.role;
      return r === 'admin' || r === 'superadmin';
    } catch (e) { return false; }
  }

  // Member-Bereich = alles ausserhalb der Admin-Oberflaechen.
  function inMemberArea() {
    var p = (location.pathname || '').replace(/\/+$/, '') || '/';
    if (p.indexOf('/admin') === 0) return false;
    if (p.indexOf('/superadmin') === 0) return false;
    // Auth-/Standalone-Seiten haben kein Member-Layout.
    if (p === '/login' || p === '/register' || p === '/verify-email') return false;
    return true;
  }

  function styles() {
    if (document.getElementById('gl-ab-css')) return;
    var s = document.createElement('style');
    s.id = 'gl-ab-css';
    s.textContent =
      '#' + BTN_ID + '{position:fixed;left:12px;bottom:calc(84px + env(safe-area-inset-bottom,0px));' +
        'z-index:9990;display:flex;align-items:center;gap:7px;background:rgba(17,24,39,.92);' +
        'color:#fff;border:1px solid rgba(255,255,255,.18);border-radius:999px;' +
        'padding:10px 16px;font-size:13px;font-weight:600;cursor:pointer;' +
        'font-family:-apple-system,BlinkMacSystemFont,sans-serif;' +
        'box-shadow:0 4px 16px rgba(0,0,0,.35);-webkit-tap-highlight-color:transparent;' +
        'backdrop-filter:blur(6px);min-height:44px}' +
      '#' + BTN_ID + ':active{transform:scale(.96)}' +
      '@media(min-width:900px){#' + BTN_ID + '{bottom:24px}}';
    document.head.appendChild(s);
  }

  function mount() {
    if (!isAdmin() || !inMemberArea()) { unmount(); return; }
    if (document.getElementById(BTN_ID)) return;

    styles();
    var b = document.createElement('button');
    b.id = BTN_ID;
    b.type = 'button';
    b.setAttribute('aria-label', 'Zur\u00fcck zum Admin-Dashboard');
    b.innerHTML = '<span style="font-size:15px;line-height:1">\u2190</span>' +
                  '<span>Dashboard</span>';
    document.body.appendChild(b);

    b.addEventListener('click', function () {
      try {
        if (typeof Router !== 'undefined' && Router.navigate) {
          Router.navigate(TARGET);
          return;
        }
      } catch (e) {}
      location.href = TARGET;
    });
  }

  function unmount() {
    var b = document.getElementById(BTN_ID);
    if (b) { try { b.remove(); } catch (e) {} }
  }

  function sync() {
    if (isAdmin() && inMemberArea()) mount();
    else unmount();
  }

  // State.user steht erst nach Auth.init bereit -> kurzes Polling.
  var tries = 0;
  var iv = setInterval(function () {
    tries++;
    if (tries > 40) { clearInterval(iv); return; }   // ~10s
    if (typeof State !== 'undefined' && State.user) {
      clearInterval(iv);
      sync();
    }
  }, 250);

  // SPA-Navigation: Chip beim Wechsel zwischen Admin und Community
  // ein- bzw. ausblenden.
  ['pushState', 'replaceState'].forEach(function (m) {
    var orig = history[m];
    if (typeof orig !== 'function') return;
    history[m] = function () {
      var r = orig.apply(this, arguments);
      setTimeout(sync, 80);
      return r;
    };
  });
  window.addEventListener('popstate', function () { setTimeout(sync, 80); });
})();
