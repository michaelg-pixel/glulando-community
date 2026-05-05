/**
 * admin-autopost-restructure.js v4.2
 * v4.2: FIX - "Fehler: HTTP 404" Darstellungsbug beim ersten Seitenaufruf.
 *       Race-Condition zwischen diesem Patch und admin-autopost-experts-v2.js.
 *       admin-autopost-experts-v2.js rendert bereits das KI-Experten-Team
 *       als #ki-experts-panel. Dieser Patch versuchte zusaetzlich
 *       _loadExpertTeam (admin-expert-team.js) -> doppelter API-Call ->
 *       404-Fehler beim zweiten Render. Loesung: ensureExpertSection raus.
 * v4.1: KI-Experten-Team wurde inline als Section am Ende geladen.
 * v4.0: Tabs komplett entfernt - Konzept geaendert.
 * v3.6: Dark-Text CSS nur auf AutoPost-Seite (body.ap-page), nicht global
 */
(function(){
'use strict';

var oldCss=document.getElementById('ap-tabs-css');
if(oldCss)oldCss.remove();
var s=document.createElement('style');s.id='ap-tabs-css';
s.textContent=[
 // v4.1: Tab-Bar bleibt versteckt, Fake-Members bleiben versteckt
 '#ap-tab-bar{display:none!important}',
 '.ap-tabs{display:none!important}',
 '#panel-fakemembers{display:none!important}',
 'body.ap-page #fm-section{display:none!important}',
 'body.ap-page #fmcs-wrap{display:none!important}',
 // v4.2: panel-experten ausblenden falls von admin-expert-team.js spaet injiziert
 'body.ap-page #panel-experten{display:none!important}',
 // Dark-Text-Fixes fu\u0308r die AutoPost-Seite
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
 * v4.2: panel-experten wird auch entfernt falls von admin-expert-team.js
 * spaet eingefuegt wurde - admin-autopost-experts-v2.js hat schon gerendert.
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

 // v4.2: alten panel-experten entfernen falls vorhanden -
 // ki-experts-panel ist die einzige Quelle
 var oldExpertPanel=document.getElementById('panel-experten');
 if(oldExpertPanel) oldExpertPanel.remove();
}

setInterval(function(){
 syncBodyClass();
 cleanupLegacyTabs();
},600);

window.addEventListener('popstate',function(){
 syncBodyClass();
});
})();
