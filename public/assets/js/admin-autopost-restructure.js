/**
 * admin-autopost-restructure.js v5.2
 * v5.2: Body-Marker 'ap-page' -> 'gl-ap-page' (Konflikt mit fremder
 *       .ap-page{position:fixed}-Regel aus ap-redesign-styles, per DevTools
 *       verifiziert). Alle Dark-Text-Selektoren + syncBodyClass nutzen jetzt
 *       'gl-ap-page'. Sonst unveraendert zu v5.1.
 * v5.1: REVERT schaedliche Scroll-/Height-Overrides aus v5.0. Scroll-Modell
 *       unangetastet. Horizontales Layout via .layout.gl-admin-shell.
 * v5.0: (zurueckgenommen) statische Layoutregeln inkl. Scroll/Height.
 * v4.3: Klasse SOFORT beim Routing setzen.
 * v4.2: FIX 404-Darstellungsbug.
 * v4.0: Tabs entfernt.
 */
(function(){
'use strict';

var oldCss=document.getElementById('ap-tabs-css');
if(oldCss)oldCss.remove();
var s=document.createElement('style');s.id='ap-tabs-css';
s.textContent=[
 /* ===== Tab-/Legacy-Strukturen versteckt ===== */
 '#ap-tab-bar{display:none!important}',
 '.ap-tabs{display:none!important}',
 '#panel-fakemembers{display:none!important}',
 'body.gl-ap-page #fm-section{display:none!important}',
 'body.gl-ap-page #fmcs-wrap{display:none!important}',
 'body.gl-ap-page #panel-experten{display:none!important}',
 /* ===== Dark-Text-Fixes fu\u0308r die AutoPost-Seite (KEINE Layout/Scroll-Regeln!) ===== */
 'body.gl-ap-page #page-content h1,body.gl-ap-page #page-content h2,body.gl-ap-page #page-content h3{color:#1e293b!important}',
 'body.gl-ap-page #page-content .page-title{color:#1e293b!important}',
 'body.gl-ap-page #page-content .card-header h3{color:#1e293b!important}',
 'body.gl-ap-page #page-content .card-body{color:#334155!important}',
 'body.gl-ap-page #page-content p{color:#334155!important}',
 'body.gl-ap-page #page-content label{color:#374151!important}',
 'body.gl-ap-page #page-content .form-label{color:#374151!important}',
 'body.gl-ap-page #page-content .form-input,body.gl-ap-page #page-content .form-textarea,body.gl-ap-page #page-content select.form-input{color:#1e293b!important}',
 'body.gl-ap-page #page-content .text-sm{color:#64748b!important}',
 'body.gl-ap-page #page-content .text-muted{color:#64748b!important}',
 'body.gl-ap-page #page-content strong{color:#1e293b!important}',
 'body.gl-ap-page #page-content div{color:#334155}',
 'body.gl-ap-page .ap-camp div,body.gl-ap-page .ap-camp span{color:#334155!important}',
 'body.gl-ap-page .ap-mode-opt div{color:#334155!important}',
 'body.gl-ap-page #ap-autopilot div{color:#334155}',
 'body.gl-ap-page #ap-autopilot strong{color:#1e293b!important}',
 'body.gl-ap-page #page-content [style*="font-weight:600"]{color:#1e293b!important}',
 'body.gl-ap-page #page-content .btn{color:revert}',
 'body.gl-ap-page #page-content .btn-primary{color:#fff!important}',
 'body.gl-ap-page #page-content .btn-ghost{color:#64748b!important}'
].join('\n');
document.head.appendChild(s);

function isPage(){return location.pathname==='/admin/community-autopost';}

function syncBodyClass(){
 if(isPage()) document.body.classList.add('gl-ap-page');
 else document.body.classList.remove('gl-ap-page');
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

// Marker SOFORT beim Routing setzen (vor Render).
syncBodyClass();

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
