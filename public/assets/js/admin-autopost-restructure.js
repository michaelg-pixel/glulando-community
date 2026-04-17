/**
 * admin-autopost-restructure.js v4.1
 * v4.1: KI-Experten-Team wird jetzt INLINE als Section am Ende der Seite
 *       geladen (nicht mehr als Tab-Panel). Nur Fake-Members bleibt versteckt.
 * v4.0: Tabs komplett entfernt - Konzept geaendert (keine Fake Members mehr,
 *       nur noch 10 KI-Experten die auf Fragen antworten).
 * v3.6: FIX - Dark-Text CSS nur auf AutoPost-Seite (body.ap-page), nicht global
 */
(function(){
'use strict';

var oldCss=document.getElementById('ap-tabs-css');
if(oldCss)oldCss.remove();
var s=document.createElement('style');s.id='ap-tabs-css';
s.textContent=[
 // v4.1: Tab-Bar bleibt versteckt, Fake-Members bleiben versteckt,
 // Experten-Panel ist jetzt eine normale Inline-Section (NICHT versteckt)
 '#ap-tab-bar{display:none!important}',
 '.ap-tabs{display:none!important}',
 '#panel-fakemembers{display:none!important}',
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
 * v4.0 Defensive Cleanup: falls alte Tab-Strukturen im DOM haengen,
 * entfernen und Inhalte zurueck in #page-content.
 */
function cleanupLegacyTabs(){
 if(!isPage()) return;

 var bar=document.getElementById('ap-tab-bar');
 if(bar) bar.remove();

 // AutoPost-Panel aufloesen (Inhalt wandert zurueck in #page-content)
 var autoPanel=document.getElementById('panel-autopost');
 if(autoPanel){
  var pc=document.getElementById('page-content');
  if(pc){
   while(autoPanel.firstChild) pc.appendChild(autoPanel.firstChild);
  }
  autoPanel.remove();
 }

 // Fake-Members-Panel komplett entfernen
 var fp=document.getElementById('panel-fakemembers');
 if(fp) fp.remove();

 // Fake-Members-Section direkt verstecken falls spaeter injected
 var fmSec=document.getElementById('fm-section');
 if(fmSec) fmSec.style.display='none';
 var fmcsWrap=document.getElementById('fmcs-wrap');
 if(fmcsWrap) fmcsWrap.style.display='none';
}

/**
 * v4.1: KI-Experten-Team inline als Section laden
 * Statt das Experten-Team in einem Tab zu verstecken, wird es jetzt am Ende
 * der AutoPost-Seite als normale Section gerendert. Das CSS in admin-expert-team.js
 * nutzt #panel-experten als Selektor - deshalb behalten wir diese ID.
 */
var _expertLoaded=false;
function ensureExpertSection(){
 if(!isPage()) return;

 // Nicht doppelt laden
 if(_expertLoaded && document.getElementById('panel-experten')) return;

 // Warten bis AutoPost-Content fertig geladen ist (Save-Button als Indikator)
 if(!document.getElementById('ap-save')) return;

 // Warten bis das _loadExpertTeam von admin-expert-team.js verfuegbar ist
 if(typeof window._loadExpertTeam !== 'function') return;

 var pc=document.getElementById('page-content');
 if(!pc) return;

 // Falls ein alter panel-experten noch existiert (z.B. als Tab-Panel), entfernen
 var oldPanel=document.getElementById('panel-experten');
 if(oldPanel && !oldPanel.dataset.inline) oldPanel.remove();

 var section=document.createElement('div');
 section.id='panel-experten';
 section.dataset.inline='1';
 section.style.cssText='margin-top:24px';
 pc.appendChild(section);

 try {
  window._loadExpertTeam(section);
  _expertLoaded=true;
 } catch(e){
  console.error('[AutoPost] Expert-Team Load Error:', e);
 }
}

setInterval(function(){
 syncBodyClass();
 cleanupLegacyTabs();
 ensureExpertSection();
},600);

window.addEventListener('popstate',function(){
 _expertLoaded=false;
 syncBodyClass();
});
})();
