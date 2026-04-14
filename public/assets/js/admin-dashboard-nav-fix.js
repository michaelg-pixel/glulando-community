/**
 * admin-dashboard-nav-fix.js v1.0
 * FIX: /dashboard darf NICHT als Admin-Seite behandelt werden.
 * - Entfernt admin-light + admin-rail auf /dashboard
 * - Stellt sicher dass WA-Dashboard volle Kontrolle hat
 * - Garantiert Navigation von /admin/home → /dashboard funktioniert
 */
(function(){
'use strict';

/* === 1. Patch isA() in admin-layout-rail.js === */
/* Warte bis der Rail-Hook existiert, dann patche */
var _wait = setInterval(function(){
 if(typeof Router === 'undefined') return;
 if(!Router._railHooked) return;
 clearInterval(_wait);

 /* Finde und patche die resolve-Chain:
    Der Rail-Hook ruft nach resolve() injectRail/removeRail.
    Wir patchen resolve NOCHMAL, um auf /dashboard den Rail zu entfernen. */
 var _prev = Router.resolve.bind(Router);
 Router.resolve = async function(){
  await _prev();
  var p = location.pathname;
  if(p === '/dashboard' || p === '/feed' || p === '/chat' || p === '/courses' || p.startsWith('/courses/')){
   /* Member-Seiten: Rail entfernen, admin-light deaktivieren */
   var rail = document.getElementById('admin-rail');
   if(rail) rail.remove();
   document.body.classList.remove('admin-light');
   /* Dark mode wiederherstellen falls noetig */
   if(localStorage.getItem('gl_dark') === '1'){
    document.body.classList.add('dark');
    document.documentElement.classList.add('dark');
   }
  }
 };
}, 100);

/* === 2. Interval-Guard: Sicherstellen dass /dashboard clean bleibt === */
setInterval(function(){
 var p = location.pathname;
 if(p !== '/dashboard') return;
 /* Rail entfernen falls er wieder injected wurde */
 var rail = document.getElementById('admin-rail');
 if(rail) rail.remove();
 /* admin-light entfernen */
 if(document.body.classList.contains('admin-light')){
  document.body.classList.remove('admin-light');
 }
}, 300);

/* === 3. Direkter Navigation-Test: Falls Router.navigate fehlschlaegt,
    verwende window.location als Fallback === */
var _navWait = setInterval(function(){
 if(typeof Router === 'undefined') return;
 clearInterval(_navWait);

 /* Patche Router.navigate fuer /dashboard Fallback */
 var _origNav = Router.navigate.bind(Router);
 Router.navigate = async function(path, replace){
  await _origNav(path, replace);
  /* Wenn nach Navigation auf /dashboard die Seite leer ist, force reload */
  if(path === '/dashboard'){
   setTimeout(function(){
    var pc = document.getElementById('page-content');
    var ws = document.getElementById('wa-shell');
    if(pc && !ws && !pc.innerHTML.trim()){
     /* Fallback: Hard navigation */
     window.location.href = '/dashboard';
    }
   }, 2000);
  }
 };
}, 100);

})();
