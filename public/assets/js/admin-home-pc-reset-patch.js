/**
 * admin-home-pc-reset-patch.js v3.2
 * (Datei-Reuse.)
 *
 * FIX: Admin-Seite (z.B. /admin/community-autopost) beim SPA-Eintritt:
 *      Das KOMPLETTE Layout (Icon-Rail + Content) sitzt als zentrierter Block
 *      in der Fenstermitte (grauer Rand links UND rechts gleich), statt
 *      full-width links-buendig. Erst Refresh behebt es.
 *
 * Ursache: Die /admin/home-Seite setzt eine max-width + margin:auto auf einem
 *      ELTERN-Container (#app bzw. #page-content). Beim SPA-Wechsel bleibt das
 *      haengen -> der gesamte .layout-Block wird mittig zentriert.
 *      Fixes, die nur .layout/.main-content adressieren, greifen nicht, weil
 *      der Parent (#app) begrenzt ist.
 *
 * Loesung (TIMING-UNABHAENGIG):
 *  - Statisches <style> an html[data-gl-admin]: #app, body, .layout, .main-content
 *    full-width + kein zentrierendes margin/max-width. CSS greift beim ersten Paint.
 *  - Zusaetzlich aktiv per JS haengende INLINE-Styles (max-width/margin) auf
 *    #app + #page-content auf Admin-Routes entfernen (inline schlaegt CSS).
 *  - html[data-gl-admin] rein per URL (kein State noetig), sofort + bei jeder Nav.
 *  - Mobil unkritisch (Layout-Regeln nur >768px).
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
  // App-Root + body full-width, kein zentrierendes margin/max-width (sonst
  // sitzt der gesamte .layout-Block mittig im Fenster).
  ' html[data-gl-admin] #app{width:100%!important;max-width:none!important;margin:0!important}',
  ' html[data-gl-admin] body{max-width:none!important;margin:0!important}',
  // Dunkle 260px-Default-Sidebar auf Admin-Routes hart ausblenden.
  ' html[data-gl-admin] .sidebar:not(#admin-rail){display:none!important}',
  ' html[data-gl-admin] .sidebar-backdrop{display:none!important}',
  // main-content darf keinen Versatz haben (Rail uebernimmt die linke Spalte).
  ' html[data-gl-admin] .main-content{margin-left:0!important}',
  // Layout MUSS volle Fensterbreite einnehmen + links buendig.
  ' html[data-gl-admin] .layout{width:100%!important;max-width:none!important;margin-left:0!important;margin-right:0!important}',
  // Icon-Rail klebt ganz links am Fensterrand.
  ' html[data-gl-admin] #admin-rail{margin-left:0!important;left:0!important}',
  '}',
  // Body/HTML muessen scrollen koennen (kein haengender Scroll-Lock).
  ' html[data-gl-admin],html[data-gl-admin] body{overflow-y:auto!important;height:auto!important}',
  // page-content selbst scrollt natuerlich mit dem Dokument.
  ' html[data-gl-admin] .page-content{min-height:0;overflow:visible}'
 ].join('\n');
 (document.head || document.documentElement).appendChild(s);
})();

// ── 2. Marker + admin-light + haengende Inline-Styles bereinigen ──
function isAdminRoute(){
 var p = location.pathname;
 return p === '/admin' || p.indexOf('/admin/') === 0
     || p === '/dashboard' || p.indexOf('/posts/') === 0 || p === '/profile';
}

// Entfernt zentrierende Inline-Styles (max-width/margin), die /admin/home auf
// #app / #page-content hinterlassen koennte (inline schlaegt sonst das CSS).
function clearCentering(elId){
 var el = document.getElementById(elId);
 if(!el) return;
 var st = el.style;
 if(st.maxWidth) st.maxWidth = '';
 if(st.marginLeft && st.marginLeft !== '0px') st.marginLeft = '';
 if(st.marginRight && st.marginRight !== '0px') st.marginRight = '';
 if(st.margin && st.margin.indexOf('auto') !== -1) st.margin = '';
}

function apply(){
 var d = document.documentElement, b = document.body;
 if(!d) return;
 if(isAdminRoute()){
  d.setAttribute('data-gl-admin','1');
  if(b && !b.classList.contains('admin-light')) b.classList.add('admin-light');
  if(b && b.classList.contains('dark')) b.classList.remove('dark');
  if(d.classList.contains('dark')) d.classList.remove('dark');
  if(window.innerWidth > 768){
   clearCentering('app');
   clearCentering('page-content');
  }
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
