/**
 * admin-autopost-restructure.js v4.0
 * v4.0: Tabs komplett entfernt - Konzept geaendert.
 *       Keine Fake Members mehr. 10 KI-Experten antworten nur auf Fragen,
 *       posten aber nicht selbst. Die Seite zeigt nur noch den direkten
 *       AutoPost-Inhalt (Modus-Konfiguration), ohne Tabs, ohne Fake-Members.
 *       Defensiver Cleanup: bestehende Tab-Bars aus aelteren Sessions werden
 *       automatisch entfernt.
 * v3.6: FIX - Dark-Text CSS nur auf AutoPost-Seite (body.ap-page), nicht global
 * v3.5: FIX SyntaxError
 */
(function(){
'use strict';

var oldCss=document.getElementById('ap-tabs-css');
if(oldCss)oldCss.remove();
var s=document.createElement('style');s.id='ap-tabs-css';
s.textContent=[
 // v4.0: Alte Tab-Bars und Fake-Members-Sections dauerhaft verstecken
 '#ap-tab-bar{display:none!important}',
 '.ap-tabs{display:none!important}',
 '#panel-fakemembers{display:none!important}',
 '#panel-experten{display:none!important}',
 'body.ap-page #fm-section{display:none!important}',
 'body.ap-page #fmcs-wrap{display:none!important}',
 // Dark-Text-Fixes fu\u0308r die AutoPost-Seite bleiben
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
 * v4.0 Defensive Cleanup: falls alte Tab-Strukturen im DOM haengen
 * (aus alten Sessions / Cache), entfernen und Inhalte zurueck in #page-content.
 */
function cleanupLegacyTabs(){
 if(!isPage()) return;

 var bar=document.getElementById('ap-tab-bar');
 if(bar) bar.remove();

 // AutoPost-Panel zurueckloesen (Inhalt wandert zurueck in #page-content)
 var autoPanel=document.getElementById('panel-autopost');
 if(autoPanel){
  var pc=document.getElementById('page-content');
  if(pc){
   while(autoPanel.firstChild) pc.appendChild(autoPanel.firstChild);
  }
  autoPanel.remove();
 }

 // Fake-Members & Experten-Panels komplett entfernen
 var fp=document.getElementById('panel-fakemembers');
 if(fp) fp.remove();
 var ep=document.getElementById('panel-experten');
 if(ep) ep.remove();

 // Falls eine Fake-Members-Sektion vom Admin-Fake-Members-Script
 // spaeter noch injected wird - direkt im DOM verstecken
 var fmSec=document.getElementById('fm-section');
 if(fmSec) fmSec.style.display='none';
 var fmcsWrap=document.getElementById('fmcs-wrap');
 if(fmcsWrap) fmcsWrap.style.display='none';
}

setInterval(function(){
 syncBodyClass();
 cleanupLegacyTabs();
},600);

window.addEventListener('popstate',function(){syncBodyClass();});
})();
