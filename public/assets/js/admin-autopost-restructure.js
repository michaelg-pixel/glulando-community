/**
 * admin-autopost-restructure.js v3.1
 * v3.1: FIX - tab bar placed outside panels so it remains visible on switch
 * v3.0: Robust 3-tab system with polling
 */
(function(){
'use strict';

if(!document.getElementById('ap-tabs-css')){
 var s=document.createElement('style');s.id='ap-tabs-css';
 s.textContent='.ap-tabs{display:flex;gap:0;border-bottom:2px solid var(--border);margin-bottom:16px;overflow-x:auto;-webkit-overflow-scrolling:touch}.ap-tab{padding:10px 18px;font-size:14px;font-weight:600;cursor:pointer;border:none;background:none;color:var(--text-muted,#888);white-space:nowrap;border-bottom:2px solid transparent;margin-bottom:-2px;transition:all .2s}.ap-tab.active{color:var(--primary,#6366f1);border-bottom-color:var(--primary,#6366f1)}.ap-tab-panel{display:none}.ap-tab-panel.active{display:block}@media(max-width:600px){.ap-tab{padding:8px 12px;font-size:13px}}';
 document.head.appendChild(s);
}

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

 /* Create tab bar */
 var bar=document.createElement('div');bar.id='ap-tab-bar';bar.className='ap-tabs';
 bar.innerHTML='<button class="ap-tab active" data-tab="autopost">\ud83d\udcdd AutoPost</button><button class="ap-tab" data-tab="fakemembers">\ud83d\udc65 Fake Members</button><button class="ap-tab" data-tab="experten">\ud83e\uddd1\u200d\ud83d\udcbb KI-Experten</button>';

 /* Create panels */
 var pAuto=document.createElement('div');pAuto.id='panel-autopost';pAuto.className='ap-tab-panel active';
 var pFake=document.createElement('div');pFake.id='panel-fakemembers';pFake.className='ap-tab-panel';
 pFake.innerHTML='<p style="padding:20px;color:#888">Lade Fake Members...</p>';
 var pExp=document.createElement('div');pExp.id='panel-experten';pExp.className='ap-tab-panel';

 /* Find header (title + buttons) to keep above tabs */
 var header=el.querySelector('.page-title')?.closest('div');
 var headerEl=null;
 if(header){
  headerEl=header;
 }

 /* Move ALL existing content into autopost panel */
 while(el.firstChild)pAuto.appendChild(el.firstChild);

 /* Build structure: header -> tabs -> panels (all in el, not nested) */
 if(headerEl){
  pAuto.removeChild(headerEl);
  el.appendChild(headerEl);
 }
 el.appendChild(bar);
 el.appendChild(pAuto);
 el.appendChild(pFake);
 el.appendChild(pExp);

 /* Bind tab clicks */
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
