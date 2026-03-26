/**
 * immersive-cleanup-patch.js v1.0
 * Fix: Beim Browser-Zurueck von /courses/:id oder /webinars/:id
 * bleiben gl-immersive + Layout.hideShell() Inline-Styles haengen.
 * Dieser Patch raeumt bei jedem Router.resolve den immersiven Zustand auf,
 * wenn die Zielroute KEINE immersive Seite ist.
 */
(function(){
'use strict';
if(typeof Router==='undefined') return;

var IMMERSIVE_PATTERNS = [
  /^\/courses\/\d+$/,
  /^\/webinars\/\d+$/
];

function isImmersivePath(path){
  for(var i=0;i<IMMERSIVE_PATTERNS.length;i++){
    if(IMMERSIVE_PATTERNS[i].test(path)) return true;
  }
  return false;
}

function cleanupImmersive(){
  document.body.classList.remove('gl-immersive');
  if(typeof Layout!=='undefined' && Layout.showShell){
    Layout.showShell();
  }
  /* Sicherheit: main-content Inline-Styles direkt zuruecksetzen */
  var mc = document.querySelector('.main-content');
  if(mc && mc.style.position === 'fixed'){
    mc.style.cssText = '';
  }
  /* page-content padding wiederherstellen */
  var pc = document.getElementById('page-content');
  if(pc) pc.style.padding = '';
}

var _origResolve = Router.resolve.bind(Router);
Router.resolve = async function(){
  var path = location.pathname;
  /* Vor dem Resolve: immersiven Zustand aufraumen wenn Ziel nicht immersiv */
  if(!isImmersivePath(path)){
    cleanupImmersive();
  }
  return _origResolve();
};

})();
