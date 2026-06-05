/**
 * admin-autopost-restructure.js v5.0
 * v5.0: ROOT-CAUSE-FIX Layout/Scroll-Bug (Rail klebt nicht links, oben
 *       abgeschnitten, kein Scrollen) beim SPA-Eintritt.
 *       URSACHE: Das Layout-CSS fuer den Lite-Modus (.main-content{margin-left:0},
 *       .sidebar{display:none}) lebt in einem JS-injizierten <style id="ar-css">,
 *       das ERST beim Routing (admin-layout-rail.js) entsteht. Im allerersten
 *       Render-Frame greift daher der app.css-Default .main-content{margin-left:260px}
 *       + die dunkle .sidebar -> horizontaler Versatz + verdeckter/abgeschnittener
 *       oberer Bereich. Bisherige JS-Fixes kaempften reaktiv gegen dieses Timing.
 *       LOESUNG: Statische CSS-Regeln HIER (dieses <style> existiert ab Skript-Load,
 *       nicht erst beim Routing) an body.ap-page gebunden. body.ap-page wird synchron
 *       VOR dem Render gesetzt (Route-Handler + Router-Hook unten) -> korrektes
 *       Layout ab Frame 1, voellig timing-unabhaengig von admin-light/Rail-JS.
 * v4.3: ap-page SOFORT beim Routing setzen (Router.resolve + pushState + popstate).
 * v4.2: FIX 404-Darstellungsbug (Race admin-autopost-experts-v2.js) - ensureExpertSection raus.
 * v4.1: KI-Experten-Team inline als Section.
 * v4.0: Tabs komplett entfernt.
 * v3.6: Dark-Text CSS nur auf AutoPost-Seite (body.ap-page).
 */
(function(){
'use strict';

var oldCss=document.getElementById('ap-tabs-css');
if(oldCss)oldCss.remove();
var s=document.createElement('style');s.id='ap-tabs-css';
s.textContent=[
 /* ===== v5.0 STRUKTUR-FIX: Layout ab Frame 1 korrekt (timing-unabhaengig) ===== */
 /* Desktop: dunkle Default-Sidebar weg, main-content nicht eingerueckt. */
 '@media(min-width:769px){',
 ' body.ap-page .sidebar{display:none!important}',
 ' body.ap-page .sidebar-backdrop{display:none!important}',
 ' body.ap-page .main-content{margin-left:0!important}',
 '}',
 /* Body-Scroll garantieren (kein haengendes overflow:hidden vom Immersive-Mode o.ae.). */
 'body.ap-page{overflow-y:auto!important}',
 'body.ap-page .layout{min-height:100vh;min-height:100dvh}',
 'body.ap-page .main-content{min-height:100vh;min-height:100dvh}',
 /* ===== Tab-/Legacy-Strukturen versteckt ===== */
 '#ap-tab-bar{display:none!important}',
 '.ap-tabs{display:none!important}',
 '#panel-fakemembers{display:none!important}',
 'body.ap-page #fm-section{display:none!important}',
 'body.ap-page #fmcs-wrap{display:none!important}',
 'body.ap-page #panel-experten{display:none!important}',
 /* ===== Dark-Text-Fixes fu\u0308r die AutoPost-Seite ===== */
 'body.ap-page #page-content h1,body.ap-page #page-content h2,body.ap-page #page-content h3{color:#1e293b!important}',
 'body.ap-page #page-content .page-title{color:#1e293b!important}',
 'body.ap-page #page-content .card-header h3{color:#1e293b!important}',
 'body.ap-page #page-content .card-body{color:#334155!important}',
 'body.ap-page #page-content p{color:#334155!important}',
 'body.ap-page #page-content label{color:#374151!important}',
 'body.ap-page #page-content .form-label{color:#374151!important}',
 'body.ap-page #page-content .form-input,body.ap-page #page-content .form-textarea,body.ap-page #page-content select.form-input{color:#1e293b!important}',
 'body.ap-page #page-content .text-sm{color:#64748b!important}',
 'body.ap-page #page-content .text-muted{color:#64748b!important}',
 'body.ap-page #page-content strong{color:#1e293b!important}',
 'body.ap-page #page-content div{color:#334155}',
 'body.ap-page .ap-camp div,body.ap-page .ap-camp span{color:#334155!important}',
 'body.ap-page .ap-mode-opt div{color:#334155!important}',
 'body.ap-page #ap-autopilot div{color:#334155}',
 'body.ap-page #ap-autopilot strong{color:#1e293b!important}',
 'body.ap-page #page-content [style*="font-weight:600"]{color:#1e293b!important}',
 'body.ap-page #page-content .btn{color:revert}',
 'body.ap-page #page-content .btn-primary{color:#fff!important}',
 'body.ap-page #page-content .btn-ghost{color:#64748b!important}'
].join('\n');
document.head.appendChild(s);

function isPage(){return location.pathname==='/admin/community-autopost';}

function syncBodyClass(){
 if(isPage()) document.body.classList.add('ap-page');
 else document.body.classList.remove('ap-page');
}

/**
 * Defensive Cleanup: alte Tab-Strukturen + alten panel-experten entfernen.
 */
function cleanupLegacyTabs(){
 if(!isPage()) return;

 var bar=document.getElementById('ap-tab-bar');
 if(bar && !bar.dataset.dummy) bar.remove();

 var autoPanel=document.getElementById('panel-autopost');
 if(autoPanel){
  var pc=document.getElementById('page-content');
  if(pc){
   while(autoPanel.firstChild) pc.appendChild(autoPanel.firstChild);
  }
  autoPanel.remove();
 }

 var fp=document.getElementById('panel-fakemembers');
 if(fp) fp.remove();

 var fmSec=document.getElementById('fm-section');
 if(fmSec) fmSec.style.display='none';
 var fmcsWrap=document.getElementById('fmcs-wrap');
 if(fmcsWrap) fmcsWrap.style.display='none';

 var oldExpertPanel=document.getElementById('panel-experten');
 if(oldExpertPanel) oldExpertPanel.remove();
}

// ap-page SOFORT beim Routing setzen (vor Render).
syncBodyClass();

// Router-Hook: syncBodyClass laeuft VOR dem Seiten-Render.
(function hookRouter(){
 if(typeof Router==='undefined' || !Router.resolve){ setTimeout(hookRouter,80); return; }
 if(Router._apClassHooked) return;
 Router._apClassHooked=true;
 var _o=Router.resolve.bind(Router);
 Router.resolve=async function(){
  syncBodyClass();
  var r=await _o();
  syncBodyClass();
  return r;
 };
})();

// pushState/replaceState patchen (SPA-Navigation ohne popstate).
['pushState','replaceState'].forEach(function(m){
 var _o=history[m];
 if(_o && !history['_apClass_'+m]){
  history['_apClass_'+m]=true;
  history[m]=function(){
   var r=_o.apply(this,arguments);
   syncBodyClass();
   return r;
  };
 }
});

setInterval(function(){
 syncBodyClass();
 cleanupLegacyTabs();
},600);

window.addEventListener('popstate',function(){
 syncBodyClass();
});
})();
