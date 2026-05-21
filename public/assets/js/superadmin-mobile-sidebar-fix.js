/**
 * superadmin-mobile-sidebar-fix.js v2.0 (21.05.2026)
 *
 * BUGFIX: Auf dem Handy war das SuperAdmin-Menue leer.
 * Ursache: admin-mobile-sidebar-sync.js versteckt auf Mobile die native
 * .sidebar-nav (display:none) und baut #ams-nav — aber NUR fuer /admin-Routes.
 * Fuer /superadmin/* gab es kein Mobile-Pendant -> leeres Menue.
 *
 * v2.0: KEIN eigenes statisches NAV mehr (war unvollstaendig — Patches wie
 * WP-Plugins, WP-Lizenzen, Testimonials fuegen weitere SuperAdmin-Links ein).
 * Stattdessen wird die native .sidebar-nav (von sidebar-lite-patch + allen
 * Patches korrekt befuellt) auf SuperAdmin-Mobile sichtbar gehalten und nur
 * umgefaerbt (weisse Sidebar -> dunkle Items). So sind IMMER alle Links dabei.
 *
 * Additiv, kein Eingriff in bestehende Files. Native data-link Links werden
 * vom globalen Router-Click-Handler abgefangen (schliesst Sidebar + navigiert).
 */
(function () {
'use strict';

function isMob()   { return window.innerWidth <= 768; }
function isSA()    { return location.pathname.indexOf('/superadmin') === 0; }
function isSuper() { return typeof State !== 'undefined' && State.user && State.user.role === 'superadmin'; }

function injectCSS() {
 if (document.getElementById('sams-css')) return;
 var s = document.createElement('style'); s.id = 'sams-css';
 s.textContent = [
  '@media(max-width:768px){',
  ' body[data-sa-mobile] .sidebar{background:#fff!important;color:#1e293b!important;',
  '  display:block!important;height:100vh!important;height:100dvh!important;',
  '  overflow-y:auto!important;overflow-x:hidden!important;-webkit-overflow-scrolling:touch}',
  ' body[data-sa-mobile] .sidebar-logo{border-bottom-color:#e2e8f0!important;color:#1e293b!important;',
  '  padding:10px 16px!important;position:sticky;top:0;z-index:3;background:#fff!important}',
  ' body[data-sa-mobile] .sidebar-logo span{color:#1E40AF!important}',
  ' body[data-sa-mobile] .sidebar-close{background:#f1f5f9!important;color:#64748b!important}',
  // native nav sichtbar halten (ueberschreibt admin-mobile-sidebar-sync display:none)
  ' body[data-sa-mobile] .sidebar-nav{display:block!important;padding:4px 0}',
  ' body[data-sa-mobile] .sidebar-nav a{color:#475569!important;border-left:3px solid transparent!important;',
  '  background:transparent!important}',
  ' body[data-sa-mobile] .sidebar-nav a:active{background:#f1f5f9!important}',
  ' body[data-sa-mobile] .sidebar-nav a.active{color:#1E40AF!important;font-weight:600;',
  '  background:rgba(30,64,175,.06)!important;border-left-color:#1E40AF!important}',
  ' body[data-sa-mobile] .sidebar-nav a .icon,',
  ' body[data-sa-mobile] .sidebar-nav a svg{opacity:.7}',
  ' body[data-sa-mobile] .sidebar-nav a.active .icon,',
  ' body[data-sa-mobile] .sidebar-nav a.active svg{opacity:1}',
  ' body[data-sa-mobile] .sidebar-section span{color:#94a3b8!important}',
  ' body[data-sa-mobile] .sidebar-footer{border-top:1px solid #e2e8f0!important;',
  '  padding:10px 16px!important;margin-top:4px;background:#fff!important}',
  ' body[data-sa-mobile] .sidebar-footer *{color:#1e293b!important}',
  ' body[data-sa-mobile] .sidebar-footer .badge{color:#fff!important}',
  // falls Admin-Mobile-Nav noch im DOM haengt: ausblenden
  ' body[data-sa-mobile] #ams-nav{display:none!important}',
  '}'
 ].join('\n');
 document.head.appendChild(s);
}

function apply() {
 if (isMob() && isSA() && isSuper()) {
  injectCSS();
  document.body.setAttribute('data-sa-mobile', '1');
 } else if (document.body.hasAttribute('data-sa-mobile')) {
  document.body.removeAttribute('data-sa-mobile');
 }
}

var _last = '';
setInterval(function () {
 var p = location.pathname;
 if (p !== _last) { _last = p; }
 apply();
}, 400);

window.addEventListener('resize', apply);

(function boot() {
 if (typeof State === 'undefined') { setTimeout(boot, 100); return; }
 apply();
})();

console.log('[SA-MobileSidebar] v2.0 - native nav recolor on /superadmin mobile');
})();
