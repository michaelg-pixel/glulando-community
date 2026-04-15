/**
 * admin-autopost-restructure.js v3.4
 * v3.4: FIX gelbe Schrift — force dark text on entire autopost page via !important
 * v3.3: FIX - always replace CSS (old version was cached in DOM)
 */
(function(){
'use strict';

var oldCss=document.getElementById('ap-tabs-css');
if(oldCss)oldCss.remove();
var s=document.createElement('style');s.id='ap-tabs-css';
s.textContent=[
 /* Tabs */
 '.ap-tabs{display:flex;gap:0;border-bottom:2px solid #e2e8f0;margin-bottom:16px;overflow-x:auto;-webkit-overflow-scrolling:touch}',
 '.ap-tab{padding:10px 18px;font-size:14px;font-weight:600;cursor:pointer;border:none;background:none;color:#64748b!important;white-space:nowrap;border-bottom:2px solid transparent;margin-bottom:-2px;transition:all .2s}',
 '.ap-tab:hover{color:#334155!important}',
 '.ap-tab.active{color:#1e293b!important;border-bottom-color:var(--primary,#6366f1)}',
 '.ap-tab-panel{display:none}.ap-tab-panel.active{display:block}',
 '@media(max-width:600px){.ap-tab{padding:8px 12px;font-size:13px}}',

 /* === FORCE DARK TEXT auf gesamter Autopost-Seite === */',
 '#page-content h1,#page-content h2,#page-content h3{color:#1e293b!important}',
 '#page-content .page-title{color:#1e293b!important}',
 '#page-content .card-header h3{color:#1e293b!important}',
 '#page-content .card-body{color:#334155!important}',
 '#page-content p{color:#334155!important}',
 '#page-content label{color:#374151!important}',
 '#page-content .form-label{color:#374151!important}',
 '#page-content .form-input,#page-content .form-textarea,#page-content select.form-input{color:#1e293b!important}',
 '#page-content .text-sm{color:#64748b!important}',
 '#page-content .text-muted,#page-content .text-sm.text-muted{color:#64748b!important}',
 '#page-content strong{color:#1e293b!important}',
 '#page-content div{color:#334155}',

 /* Kampagnen + Mode Cards */
 '.ap-camp div,.ap-camp span{color:#334155!important}',
 '.ap-camp [style*="font-weight:600"],.ap-camp [style*="font-weight:700"]{color:#1e293b!important}',
 '.ap-mode-opt div{color:#334155!important}',
 '.ap-mode-opt [style*="font-weight"]{color:#1e293b!important}',

 /* Autopilot Card */
 '#ap-autopilot div{color:#334155}',
 '#ap-autopilot strong{color:#1e293b!important}',
 '#ap-autopilot .text-sm,#ap-autopilot .text-muted{color:#64748b!important}',

 /* Toggle labels */
 '#page-content [style*="font-weight:600"]{color:#1e293b!important}',

 /* Buttons behalten ihre Farbe */
 '#page-content .btn{color:revert}',
 '#page-content .btn-primary{color:#fff!important}',
 '#page-content .btn-ghost{color:#64748b!important}',
].join('\n');
document.head.appendChild(s);

var done=false,activeTab='autopost',expertenLoaded=false;

function isPage(){return location.pathname==='/admin/community-autopost';}

function switchTab(name){
 activeTab=name;
 document.querySelectorAll('.ap-tab').forEach(function(t){t.classList.toggle('active',t.dataset.tab===name);});
 document.querySelectorAll('.ap-tab-panel').forEach(function(p){p.classList.toggle('active',p.id==='panel-'+name);});
 if(name==='experten'&&!expertenLoaded){
  expertenLoaded=true;
  var panel=document.getElementById('panel-experten');
  if(panel&&typeof window._loadExpertTeam==='function'){
   panel.innerHTML='<p style="padding:20px;color:#888">Lade KI-Experten...</p>';
   window._loadExpertTeam(panel);
  }
 }
}

function inject(){
 if(!isPage()||done)return;
 var el=document.getElementById('page-content');
 if(!el)return;
 if(!document.getElementById('ap-save'))return;
 if(document.getElementById('ap-tab-bar'))return;
 done=true;

 var bar=document.createElement('div');bar.id='ap-tab-bar';bar.className='ap-tabs';
 bar.innerHTML='<button class="ap-tab active" data-tab="autopost">\ud83d\udcdd AutoPost</button><button class="ap-tab" data-tab="fakemembers">\ud83d\udc65 Fake Members</button><button class="ap-tab" data-tab="experten">\ud83e\uddd1\u200d\ud83d\udcbb KI-Experten</button>';

 var pAuto=document.createElement('div');pAuto.id='panel-autopost';pAuto.className='ap-tab-panel active';
 var pFake=document.createElement('div');pFake.id='panel-fakemembers';pFake.className='ap-tab-panel';
 pFake.innerHTML='<p style="padding:20px;color:#888">Lade Fake Members...</p>';
 var pExp=document.createElement('div');pExp.id='panel-experten';pExp.className='ap-tab-panel';

 var header=el.querySelector('.page-title')?.closest('div');
 var headerEl=null;
 if(header)headerEl=header;

 while(el.firstChild)pAuto.appendChild(el.firstChild);

 if(headerEl){
  pAuto.removeChild(headerEl);
  el.appendChild(headerEl);
 }
 el.appendChild(bar);
 el.appendChild(pAuto);
 el.appendChild(pFake);
 el.appendChild(pExp);

 bar.querySelectorAll('.ap-tab').forEach(function(t){t.onclick=function(){switchTab(t.dataset.tab);};});
 watchForFakeMembers();
}

function watchForFakeMembers(){
 var attempts=0;
 var iv=setInterval(function(){
  attempts++;
  if(attempts>30){clearInterval(iv);return;}
  var fmSection=document.getElementById('fm-section');
  var fmcsWrap=document.getElementById('fmcs-wrap');
  var panel=document.getElementById('panel-fakemembers');
  if(!panel)return;
  if(fmSection){
   clearInterval(iv);
   panel.innerHTML='';
   if(fmcsWrap)panel.appendChild(fmcsWrap);
   panel.appendChild(fmSection);
  }
 },500);
}

var pollIv=setInterval(function(){
 if(!isPage()){done=false;expertenLoaded=false;activeTab='autopost';return;}
 inject();
},600);

window.addEventListener('popstate',function(){done=false;expertenLoaded=false;activeTab='autopost';});
})();
