/**
 * admin-home-pc-reset-patch.js v3.4
 * (Datei-Reuse.)
 *
 * FIX: Admin-Seite beim SPA-Eintritt verschoben/zentriert + grauer Streifen
 *      links. v3.3 nullte padding ALLSEITIG -> dadurch fiel das Top-Padding
 *      weg und der obere Seitenbereich verschwand hinter dem fixierten Header.
 *
 * Loesung v3.4: nur LINKS/RECHTS-Versatz neutralisieren, Top-/Bottom-Padding
 *      unangetastet lassen (Header-Abstand bleibt erhalten).
 *
 * Mechanik (TIMING-UNABHAENGIG):
 *  - Statisches <style> an html[data-gl-admin]: full-width, kein zentrierendes
 *    margin/max-width, padding-left/right:0 (NICHT top/bottom).
 *  - JS entfernt haengende Inline-Styles (max-width/margin/padding-left) auf
 *    #app + #page-content.
 *  - html[data-gl-admin] rein per URL, sofort + bei jeder Nav. Mobil unkritisch.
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
  // App-Root + body full-width, kein zentrierendes margin/max-width.
  // WICHTIG: nur padding-left/right nullen, NICHT top/bottom (sonst rutscht
  // der Inhalt unter den fixierten Header und der obere Teil ist weg).
  ' html[data-gl-admin] #app{width:100%!important;max-width:none!important;margin-left:0!important;margin-right:0!important;padding-left:0!important;padding-right:0!important}',
  ' html[data-gl-admin] body{max-width:none!important;margin-left:0!important;margin-right:0!important;padding-left:0!important;padding-right:0!important}',
  // Dunkle 260px-Default-Sidebar auf Admin-Routes hart ausblenden.
  ' html[data-gl-admin] .sidebar:not(#admin-rail){display:none!important}',
  ' html[data-gl-admin] .sidebar-backdrop{display:none!important}',
  // main-content darf keinen Versatz haben (Rail uebernimmt die linke Spalte).
  ' html[data-gl-admin] .main-content{margin-left:0!important}',
  // Layout full-width + links buendig (nur horizontal nullen).
  ' html[data-gl-admin] .layout{width:100%!important;max-width:none!important;margin-left:0!important;margin-right:0!important;padding-left:0!important;padding-right:0!important}',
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

// Entfernt nur HORIZONTAL zentrierende/versetzende Inline-Styles
// (max-width/margin-left/right, padding-left). Top/Bottom bleiben unberuehrt.
function clearCentering(elId){
 var el = document.getElementById(elId);
 if(!el) return;
 var st = el.style;
 if(st.maxWidth) st.maxWidth = '';
 if(st.marginLeft && st.marginLeft !== '0px') st.marginLeft = '';
 if(st.marginRight && st.marginRight !== '0px') st.marginRight = '';
 // 'margin:auto' (Kurzform) entfernen, aber nur wenn es zentriert.
 if(st.margin && st.margin.indexOf('auto') !== -1) st.margin = '';
 if(elId === 'app'){
  if(st.paddingLeft && st.paddingLeft !== '0px') st.paddingLeft = '';
 }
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
