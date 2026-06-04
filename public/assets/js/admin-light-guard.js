/**
 * admin-light-guard.js v1.0
 *
 * BUG (bestand schon vor Lite): Beim SPA-Navigieren auf eine Admin-Seite
 * (z.B. Klick "Einstellungen" -> /admin/community-autopost) fehlt zeitweise
 * body.admin-light. Folge: die dunkle .sidebar (260px) bleibt sichtbar,
 * .main-content behaelt margin-left -> Layout verschoben + Body-Scroll
 * blockiert. Erst manuelles Refresh korrigiert es.
 *
 * Ursache: Alle bestehenden Fixes (admin-layout-rail.js, admin-autopost-
 * rail-fix.js, admin-autopost-restructure.js) haengen REAKTIV an
 * Router.resolve / pushState. Router.navigate ist mehrfach umhuellt
 * (admin-home-redirect, admin-root-redirect, boot-final-resolve) -> in
 * seltenen Timing-Faellen laeuft die resolve-Hook-Kette nicht sauber durch,
 * der admin-light-Setter wird ausgelassen, und kein weiteres Event triggert
 * eine Korrektur -> Fehlzustand bleibt bis Refresh.
 *
 * Loesung (routing-UNABHAENGIG, self-healing): ein leichtgewichtiger
 * Dauerwaechter, der auf jeder Admin-Seite garantiert admin-light setzt,
 * solange der User Admin/SuperAdmin ist. Deckt JEDES Timing-Loch ab, ohne
 * in die fragile Hook-Kette einzugreifen. Idempotent, kein eigenes CSS.
 *
 * MUSS als letztes (oder nahezu letztes) Script laden.
 */
(function(){
'use strict';

function isAdminPage(){
 var p = location.pathname;
 return p === '/admin' || p.indexOf('/admin/') === 0
     || p === '/dashboard' || p.indexOf('/posts/') === 0 || p === '/profile';
}

function isAdminUser(){
 try{
  // Bei noch nicht geladenem State.user defensiv true (Auth laedt async).
  if(typeof State === 'undefined' || !State.user) return true;
  return State.user.role === 'admin' || State.user.role === 'superadmin';
 }catch(e){ return true; }
}

// Setzt admin-light NUR wenn noetig (kein unnoetiger Reflow).
function ensureLight(){
 if(!isAdminPage() || !isAdminUser()) return;
 var b = document.body, d = document.documentElement;
 if(!b) return;
 if(!b.classList.contains('admin-light')){
  b.classList.add('admin-light');
 }
 // Dark darf auf Admin-Seiten nie aktiv sein (dunkle .sidebar 260px).
 if(b.classList.contains('dark')) b.classList.remove('dark');
 if(d && d.classList.contains('dark')) d.classList.remove('dark');
}

// Burst nach jeder Navigation: ~15 Frames lang nachziehen (faengt den
// State.user-null-Frame + spaete Router-Wrapper ab), dann Ruhe.
function burst(){
 if(!isAdminPage()) return;
 var n = 0;
 (function loop(){
  ensureLight();
  if(++n < 15 && isAdminPage()) requestAnimationFrame(loop);
 })();
}

// SPA-Navigationsquellen abdecken (alle, die eine URL-Aenderung ausloesen).
['pushState','replaceState'].forEach(function(m){
 var _o = history[m];
 if(_o && !history['_lightGuard_'+m]){
  history['_lightGuard_'+m] = true;
  history[m] = function(){
   var r = _o.apply(this, arguments);
   burst();
   return r;
  };
 }
});
window.addEventListener('popstate', burst);

// Defensiver Dauer-Sweep: faengt Faelle ab, in denen WEDER pushState NOCH
// popstate feuert (z.B. interner Router-Render ohne URL-API). 500ms ist
// unkritisch fuer CPU und korrigiert spaetestens nach einem halben Sekunde.
setInterval(ensureLight, 500);

// Initial sofort + nach vollstaendigem Load.
ensureLight();
burst();
window.addEventListener('load', burst);

console.log('[AdminLightGuard] v1.0 active');
})();
