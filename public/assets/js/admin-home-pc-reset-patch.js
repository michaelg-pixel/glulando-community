/**
 * admin-home-pc-reset-patch.js v2.0
 * (Datei-Reuse: war zuvor page-content-Reset, jetzt admin-light Sofort-Setter.)
 *
 * FIX: Neuer Admin, der erstmals von /admin/home auf /admin/community-autopost
 *      (oder eine andere Admin-Seite) klickt: Seite nicht scrollbar + Inhalt
 *      nach rechts verschoben. Erst manuelles Refresh behebt es.
 *
 * Ursache: Auth laedt asynchron -> beim ersten SPA-Render ist State.user noch
 *      null. Die bestehenden Layout-Fixes (admin-layout-rail, admin-light-guard
 *      usw.) setzen body.admin-light teils erst, wenn State.user da ist, oder
 *      reaktiv ueber die mehrfach umhuellte Router-Hook-Kette. Im Null-Frame
 *      fehlt body.admin-light -> CSS-Regeln
 *         body.admin-light .sidebar{display:none}
 *         body.admin-light .main-content{margin-left:0}
 *      greifen nicht -> dunkle 260px-Sidebar sichtbar + main-content behaelt
 *      margin-left -> Inhalt verschoben + .page-content-Scrollhoehe falsch.
 *
 * Loesung (STATE-UNABHAENGIG, sehr frueh + bei jeder Navigation):
 *  - body.admin-light rein anhand der URL setzen (kein State.user noetig).
 *  - .main-content margin-left:0 zusaetzlich inline absichern, falls #ar-css
 *    im allerersten Frame noch nicht eingehaengt ist.
 *  - Beim Verlassen der Admin-Routes wieder aufraeumen (Dark-Mode-Restore
 *    bleibt Sache von admin-layout-rail.js; hier nur die Inline-Absicherung
 *    und admin-light NICHT entfernen, um Konflikte zu vermeiden).
 *  - Idempotent, kein eigenes Dauer-CSS, mobil unkritisch.
 */
(function(){
'use strict';

function isAdminRoute(){
 var p = location.pathname;
 return p === '/admin' || p.indexOf('/admin/') === 0
     || p === '/dashboard' || p.indexOf('/posts/') === 0 || p === '/profile';
}

// Im Dark-Mode-Account NICHT zwangsweise Light setzen, wenn der User explizit
// dark gewaehlt hat UND kein Admin ist. Auf Admin-Routes ist Light aber Pflicht
// (dunkle 260px-Sidebar wuerde sonst das Layout verschieben).
function applyLight(){
 if(!isAdminRoute()) return;
 var b = document.body, d = document.documentElement;
 if(!b) return;
 if(!b.classList.contains('admin-light')) b.classList.add('admin-light');
 if(b.classList.contains('dark')) b.classList.remove('dark');
 if(d && d.classList.contains('dark')) d.classList.remove('dark');

 // Sofort-Absicherung fuer den Frame, in dem #ar-css evtl. noch fehlt:
 // dunkle Sidebar ausblenden + main-content-Margin neutralisieren.
 if(window.innerWidth > 768){
  var sb = document.querySelector('.sidebar');
  if(sb && sb.style.display !== 'none') sb.style.display = 'none';
  var mc = document.querySelector('.main-content');
  if(mc && mc.style.marginLeft !== '0px') mc.style.marginLeft = '0';
 }
}

// Burst: ~15 Frames lang nachziehen (faengt State.user-null-Frame +
// Layout.shell()-Neuaufbau bei jeder Navigation ab), dann Ruhe.
function burst(){
 if(!isAdminRoute()) return;
 var n = 0;
 (function loop(){
  applyLight();
  if(++n < 15 && isAdminRoute()) requestAnimationFrame(loop);
 })();
}

// SPA-Navigationsquellen abdecken.
['pushState','replaceState'].forEach(function(m){
 var _o = history[m];
 if(_o && !history['_pcLight_'+m]){
  history['_pcLight_'+m] = true;
  history[m] = function(){
   var r = _o.apply(this, arguments);
   burst();
   return r;
  };
 }
});
window.addEventListener('popstate', burst);

// Sofort + nach Load.
applyLight();
burst();
window.addEventListener('load', burst);
})();
