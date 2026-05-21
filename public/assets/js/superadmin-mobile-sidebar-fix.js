/**
 * superadmin-mobile-sidebar-fix.js v2.0 (21.05.2026)
 *
 * BUGFIX: Auf dem Handy war das SuperAdmin-Menue leer.
 * Ursache: admin-mobile-sidebar-sync.js versteckt auf Mobile die native
 * .sidebar-nav (display:none) und baut #ams-nav — aber NUR fuer /admin-Routes.
 * Fuer /superadmin/* gab es kein Mobile-Pendant -> leeres Menue.
 *
 * v2.0: KEINE eigene Link-Liste mehr. Stattdessen wird die ECHTE .sidebar-nav
 * (befuellt von sidebar-lite-patch.js + allen SuperAdmin-Sidebar-Patches wie
 * WP-Plugins, WP-Lizenzen, Testimonials) auf Mobile wieder sichtbar gemacht und
 * nur umgestylt (weisse Sidebar -> dunkle, lesbare Links). So sind IMMER alle
 * SuperAdmin-Links vollstaendig dabei, egal welcher Patch sie hinzufuegt.
 *
 * Additiv, kein Eingriff in bestehende Files. Greift ausschliesslich auf
 * /superadmin/* + Mobile + Rolle superadmin.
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
  /* native Nav wieder sichtbar (override admin-mobile-sidebar-sync display:none) */
  ' body[data-sa-mobile] .sidebar-nav{display:block!important}',
  ' body[data-sa-mobile] .sidebar-nav a{color:#475569!important;',
  '  border-left:3px solid transparent!important}',
  ' body[data-sa-mobile] .sidebar-nav a:active{background:#f1f5f9!important}',
  ' body[data-sa-mobile] .sidebar-nav a.active{background:rgba(30,64,175,.06)!important;',
  '  color:#1E40AF!important;border-left-color:#1E40AF!important}',
  ' body[data-sa-mobile] .sidebar-nav a .icon,',
  ' body[data-sa-mobile] .sidebar-nav a svg{color:inherit!important}',
  ' body[data-sa-mobile] .sidebar-section span{color:#94a3b8!important}',
  ' body[data-sa-mobile] .sidebar-footer{border-top:1px solid #e2e8f0!important;',
  '  padding:10px 16px!important;background:#fff!important}',
  ' body[data-sa-mobile] .sidebar-footer *{color:#1e293b!important}',
  ' body[data-sa-mobile] .sidebar-footer .badge{color:#fff!important}',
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

setInterval(apply, 400);

var _boot = setInterval(function () {
 if (typeof State === 'undefined') return;
 clearInterval(_boot);
 apply();
}, 100);

window.addEventListener('resize', apply);
apply();

console.log('[SA-MobileSidebar] v2.0 - native Nav sichtbar + umgestylt');
})();
