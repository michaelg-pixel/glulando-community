/**
 * immersive-cleanup-patch.js v2.0
 * Fix: Beim Browser-Zurueck von /courses/:id oder /webinars/:id
 * bleiben gl-immersive + Layout.hideShell() Inline-Styles haengen.
 * v2.0: Robuster Ansatz — popstate-Listener + Intervall-Watcher statt
 *       fragiler Router.resolve-Wrapper-Kette.
 */
(function(){
'use strict';

var IMMERSIVE_RE = /^\/(courses|webinars)\/\d+$/;
var _wasImmersive = false;

function isImmersive(path){
  return IMMERSIVE_RE.test(path || location.pathname);
}

function cleanup(){
  /* Body-Klasse entfernen */
  document.body.classList.remove('gl-immersive');

  /* main-content: position:fixed + inset:0 zuruecksetzen */
  var mc = document.querySelector('.main-content');
  if(mc){
    mc.style.position = '';
    mc.style.inset = '';
    mc.style.height = '';
    mc.style.maxHeight = '';
    mc.style.overflow = '';
    mc.style.margin = '';
    mc.style.padding = '';
  }

  /* Sidebar + Topbar sichtbar machen (Dashboard versteckt sie spaeter selbst) */
  var sb = document.querySelector('.sidebar');
  if(sb) sb.style.display = '';
  var tb = document.querySelector('.topbar');
  if(tb) tb.style.display = '';

  /* page-content padding zuruecksetzen */
  var pc = document.getElementById('page-content');
  if(pc) pc.style.padding = '';
}

/* 1) popstate — greift SOFORT bei Browser-Zurueck */
window.addEventListener('popstate', function(){
  if(_wasImmersive && !isImmersive()){
    cleanup();
  }
});

/* 2) Intervall-Watcher — Sicherheitsnetz, greift auch bei SPA-Navigation */
setInterval(function(){
  var now = isImmersive();
  if(_wasImmersive && !now){
    /* Gerade von immersiver Seite weg navigiert */
    if(document.body.classList.contains('gl-immersive')){
      cleanup();
    }
    /* main-content noch fixed? */
    var mc = document.querySelector('.main-content');
    if(mc && mc.style.position === 'fixed'){
      cleanup();
    }
  }
  _wasImmersive = now;
}, 300);

/* 3) Initiale Erkennung */
_wasImmersive = isImmersive();

})();
