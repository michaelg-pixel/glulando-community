/**
 * member-support-shell-immersive-patch.js v1.1 (03.06.2026)
 *
 * Blendet auf /support die Topbar (Burger-Menue + Logout) und Sidebar aus
 * (wie /profile und /my-plugins) und zeigt stattdessen einen fixen
 * "Zurueck"-Button oben links (-> /dashboard).
 *
 * Nur fuer eingeloggte Member (nicht Admin/SuperAdmin).
 *
 * v1.1: Fuer Admin/SuperAdmin macht der Patch jetzt GAR NICHTS mehr —
 *       vorher rief manageShell() bei jedem 400ms-Tick exit()/showShell()
 *       und hat die Admin-Sidebar auf /support falsch re-positioniert
 *       (ueberlagerndes Menue). Jetzt: kein Poll, kein Shell-Eingriff fuer Admin.
 */
(function () {
  'use strict';

  var IMMERSIVE_CLASS = 'gl-support-immersive';
  var _shellHidden = false;

  function isMember() {
    var r = (typeof State !== 'undefined' && State.user && State.user.role) || '';
    return r && r !== 'admin' && r !== 'superadmin';
  }

  function ensureCSS() {
    if (document.getElementById('gl-support-immersive-css')) return;
    var s = document.createElement('style');
    s.id = 'gl-support-immersive-css';
    s.textContent =
      'body.' + IMMERSIVE_CLASS + ' .sidebar,' +
      'body.' + IMMERSIVE_CLASS + ' .topbar{display:none !important}' +
      'body.' + IMMERSIVE_CLASS + ' .main-content{margin-left:0 !important}' +
      'body.' + IMMERSIVE_CLASS + ' #page-content{padding:60px 16px 80px !important;max-width:none !important}' +
      '#gl-support-back{position:fixed;top:14px;left:14px;z-index:10000;background:#fff;color:#0f172a;' +
        'padding:8px 14px;border-radius:8px;border:1px solid #e2e8f0;font-size:13px;font-weight:600;' +
        'box-shadow:0 2px 6px rgba(0,0,0,.06);cursor:pointer;display:inline-flex;align-items:center;gap:6px;font-family:inherit}' +
      '#gl-support-back:hover{background:#f8fafc}';
    document.head.appendChild(s);
  }

  function ensureBackBtn() {
    if (document.getElementById('gl-support-back')) return;
    var btn = document.createElement('button');
    btn.id = 'gl-support-back';
    btn.type = 'button';
    btn.innerHTML = '\u2190 Zur\u00fcck';
    btn.addEventListener('click', function () {
      if (typeof Router !== 'undefined' && Router.navigate) Router.navigate('/dashboard');
      else location.href = '/dashboard';
    });
    document.body.appendChild(btn);
  }
  function removeBackBtn() {
    var b = document.getElementById('gl-support-back');
    if (b) b.remove();
  }

  function enter() {
    if (_shellHidden) { ensureBackBtn(); return; }
    document.body.classList.add(IMMERSIVE_CLASS);
    if (typeof Layout !== 'undefined' && Layout.hideShell) Layout.hideShell();
    _shellHidden = true;
    ensureBackBtn();
  }
  function exit() {
    if (!_shellHidden && !document.body.classList.contains(IMMERSIVE_CLASS)) {
      removeBackBtn();
      return;
    }
    document.body.classList.remove(IMMERSIVE_CLASS);
    if (typeof Layout !== 'undefined' && Layout.showShell) Layout.showShell();
    _shellHidden = false;
    removeBackBtn();
  }

  function manageShell() {
    // Admin/SuperAdmin: Patch ruht komplett. Kein ensureCSS, kein exit(),
    // kein Layout.showShell() — sonst Sidebar-Ueberlagerung auf /support.
    if (!isMember()) return;
    ensureCSS();
    if (location.pathname === '/support') enter();
    else exit();
  }

  setInterval(manageShell, 400);
  window.addEventListener('popstate', manageShell);
})();
