/**
 * admin-home-pc-reset-patch.js v3.0
 * (Datei-Reuse.)
 *
 * FIX: Neuer Admin, der erstmals von /admin/home auf /admin/community-autopost
 *      (oder andere Admin-Seite) klickt: Seite nicht scrollbar + Inhalt nach
 *      rechts verschoben. Erst manuelles Refresh behebt es.
 *
 * Ursache: Auth laedt async -> beim ersten SPA-Render fehlt body.admin-light
 *      im kritischen Frame -> dunkle 260px-Sidebar bleibt sichtbar +
 *      .main-content behaelt margin-left -> Layout verschoben + Scroll kaputt.
 *      Alle JS-Fixes sind timing-abhaengig und greifen in seltenen Faellen
 *      zu spaet.
 *
 * Loesung v3.0 (TIMING-UNABHAENGIG ueber CSS):
 *  - Ein statisches <style> wird sofort beim Script-Load in den <head>
 *    gehaengt. Es haengt an html[data-gl-admin] und erzwingt das korrekte
 *    Layout UNABHAENGIG von body.admin-light / State.user / Render-Reihenfolge.
 *    CSS greift beim ersten Paint -> keine Race-Condition.
 *  - html[data-gl-admin] wird rein anhand der URL gesetzt (kein State noetig),
 *    sofort + bei jeder SPA-Navigation.
 *  - Zusaetzlich body.admin-light defensiv setzen (fuer alle weiteren
 *    admin-light-CSS-Regeln, Farben etc.).
 *  - Mobil unkritisch (Regeln nur >768px; dort ist Off-Canvas-Sidebar gewollt).
 */
(function(){
'use strict';

// ── 1. Statisches CSS sofort einhaengen (timing-unabhaengig) ──
(function injectCSS(){
 if(document.getElementById('gl-admin-layout-guard-css')) return;
 var s = document.createElement('style');
 s.id = 'gl-admin-layout-guard-css';
 s.textContent = [
  '@media(min-width:769px){',
  // Dunkle 260px-Default-Sidebar auf Admin-Routes hart ausblenden.
  ' html[data-gl-admin] .sidebar:not(#admin-rail){display:none!important}',
  ' html[data-gl-admin] .sidebar-backdrop{display:none!important}',
  // main-content darf keinen Versatz haben (Rail uebernimmt die linke Spalte).
  ' html[data-gl-admin] .main-content{margin-left:0!important}',
  '}',
  // Body/HTML muessen scrollen koennen (kein haengender Scroll-Lock).
  ' html[data-gl-admin],html[data-gl-admin] body{overflow-y:auto!important;height:auto!important}',
  // page-content selbst scrollt natuerlich mit dem Dokument.
  ' html[data-gl-admin] .page-content{min-height:0;overflow:visible}'
 ].join('\n');
 (document.head || document.documentElement).appendChild(s);
})();

// ── 2. Marker + admin-light rein per URL setzen ──
function isAdminRoute(){
 var p = location.pathname;
 return p === '/admin' || p.indexOf('/admin/') === 0
     || p === '/dashboard' || p.indexOf('/posts/') === 0 || p === '/profile';
}

function apply(){
 var d = document.documentElement, b = document.body;
 if(!d) return;
 if(isAdminRoute()){
  d.setAttribute('data-gl-admin','1');
  if(b && !b.classList.contains('admin-light')) b.classList.add('admin-light');
  if(b && b.classList.contains('dark')) b.classList.remove('dark');
  if(d.classList.contains('dark')) d.classList.remove('dark');
 } else {
  d.removeAttribute('data-gl-admin');
 }
}

// Burst: ~15 Frames nachziehen (faengt async State + Shell-Neuaufbau ab).
function burst(){
 var n = 0;
 (function loop(){
  apply();
  if(++n < 15) requestAnimationFrame(loop);
 })();
}

['pushState','replaceState'].forEach(function(m){
 var _o = history[m];
 if(_o && !history['_glAdmin_'+m]){
  history['_glAdmin_'+m] = true;
  history[m] = function(){
   var r = _o.apply(this, arguments);
   burst();
   return r;
  };
 }
});
window.addEventListener('popstate', burst);

apply();
burst();
window.addEventListener('load', burst);
})();
