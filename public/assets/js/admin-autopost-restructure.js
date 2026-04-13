/**
 * admin-autopost-restructure.js v2.0
 * v2.0: 3 tabs — AutoPost, Fake Members, KI-Experten
 * v1.0: 2 tabs (AutoPost + KI-Experten)
 */
(function(){
'use strict';

var STYLE=document.createElement('style');
STYLE.textContent='.ap-tabs{display:flex;gap:0;border-bottom:2px solid var(--border);margin-bottom:16px;overflow-x:auto;-webkit-overflow-scrolling:touch}.ap-tab{padding:10px 18px;font-size:14px;font-weight:600;cursor:pointer;border:none;background:none;color:var(--text-muted,#888);white-space:nowrap;border-bottom:2px solid transparent;margin-bottom:-2px;transition:all .2s}.ap-tab.active{color:var(--primary,#6366f1);border-bottom-color:var(--primary,#6366f1)}.ap-tab-panel{display:none}.ap-tab-panel.active{display:block}.ap-section{border:1px solid var(--border);border-radius:12px;margin-bottom:12px;overflow:hidden}.ap-section-head{padding:12px 16px;display:flex;align-items:center;justify-content:space-between;cursor:pointer;user-select:none}.ap-section-head h3{margin:0;font-size:15px;display:flex;align-items:center;gap:8px}.ap-section-body{padding:0 16px 16px;display:none}.ap-section.open .ap-section-body{display:block}.ap-section .ap-chev{transition:transform .2s;color:var(--text-muted)}.ap-section.open .ap-chev{transform:rotate(180deg)}@media(max-width:600px){.ap-tab{padding:8px 12px;font-size:13px}}';
document.head.appendChild(STYLE);

var restructured=false;

function tryRestructure(){
 if(location.pathname!=='/admin/community-autopost'){restructured=false;return;}
 if(restructured)return;
 var el=document.querySelector('[data-page="community-autopost"]')||document.querySelector('.page-content')||document.querySelector('main .content');
 if(!el)return;
 var cards=el.querySelectorAll('.card');
 var fmSection=document.getElementById('fm-section');
 if(cards.length<3&&!fmSection)return;

 restructured=true;

 var header=el.querySelector('.page-title')?.closest('div');
 var creditBanner=el.querySelector('[style*="primary-rgb"]');
 var warnDiv=el.querySelector('[style*="rgba(239,68,68"]');
 var challengeActive=el.querySelector('[style*="rgba(245,158,11"]');
 var resultCard=document.getElementById('ap-result');
 var saveBtn=document.getElementById('ap-save');
 var lastRun=Array.from(el.querySelectorAll('.text-sm.text-muted.mb-3')).find(function(e){return e.textContent.includes('Letzter');});

 var cardMap={};
 cards.forEach(function(c){var h=c.querySelector('.card-header h3');if(!h)return;var t=h.textContent.trim().toLowerCase();
  if(t.includes('kampagne'))cardMap.kampagne=c;
  else if(t.includes('zeitplan'))cardMap.zeitplan=c;
  else if(t.includes('post-typ'))cardMap.typen=c;
  else if(t.includes('challenge'))cardMap.challenge=c;
 });

 /* 3 Tabs */
 var tabBar=document.createElement('div');
 tabBar.className='ap-tabs';
 tabBar.innerHTML='<button class="ap-tab active" data-tab="autopost">\ud83d\udcdd AutoPost</button><button class="ap-tab" data-tab="fakemembers">\ud83d\udc65 Fake Members</button><button class="ap-tab" data-tab="experten">\ud83e\uddd1\u200d\ud83d\udcbb KI-Experten</button>';

 var panelAuto=document.createElement('div');panelAuto.className='ap-tab-panel active';panelAuto.id='panel-autopost';
 var panelFake=document.createElement('div');panelFake.className='ap-tab-panel';panelFake.id='panel-fakemembers';
 var panelExp=document.createElement('div');panelExp.className='ap-tab-panel';panelExp.id='panel-experten';

 if(creditBanner)panelAuto.appendChild(creditBanner);
 if(warnDiv)panelAuto.appendChild(warnDiv);
 if(challengeActive)panelAuto.appendChild(challengeActive);

 var sections=[
  {key:'zeitplan',icon:'\u23f0',title:'Zeitplan & Aktivierung',open:true},
  {key:'kampagne',icon:'\ud83c\udfaf',title:'Kampagnen-Modus',open:false},
  {key:'typen',icon:'\ud83d\udccb',title:'Post-Typen & Inhalte',open:false},
  {key:'challenge',icon:'\ud83c\udfc6',title:'Challenge-Budget',open:false}
 ];

 sections.forEach(function(s){
  var card=cardMap[s.key];if(!card)return;
  var section=document.createElement('div');
  section.className='ap-section'+(s.open?' open':'');
  var body=card.querySelector('.card-body');if(!body)return;
  section.innerHTML='<div class="ap-section-head"><h3>'+s.icon+' '+s.title+'</h3><svg class="ap-chev" width="16" height="16" viewBox="0 0 16 16"><path d="M4 6l4 4 4-4" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" fill="none"/></svg></div>';
  var sBody=document.createElement('div');sBody.className='ap-section-body';
  if(s.open)sBody.style.display='block';
  while(body.firstChild)sBody.appendChild(body.firstChild);
  section.appendChild(sBody);
  section.querySelector('.ap-section-head').onclick=function(){var o=section.classList.contains('open');section.classList.toggle('open');sBody.style.display=o?'none':'block';};
  panelAuto.appendChild(section);
  card.remove();
 });

 if(lastRun)panelAuto.appendChild(lastRun);
 if(saveBtn){var w=document.createElement('div');w.style.cssText='margin-top:12px';w.appendChild(saveBtn);panelAuto.appendChild(w);}
 if(resultCard)panelAuto.appendChild(resultCard);

 /* Move Fake Members section to its tab */
 if(fmSection){panelFake.appendChild(fmSection);}
 /* Also move community-select if present */
 var fmcsWrap=document.getElementById('fmcs-wrap');
 if(fmcsWrap)panelFake.insertBefore(fmcsWrap,panelFake.firstChild);

 /* Build page */
 var frag=document.createDocumentFragment();
 if(header)frag.appendChild(header);
 frag.appendChild(tabBar);
 frag.appendChild(panelAuto);
 frag.appendChild(panelFake);
 frag.appendChild(panelExp);

 el.querySelectorAll('.card').forEach(function(c){if(c.id==='ap-result')return;if(c.closest('#fm-section'))return;c.remove();});
 el.innerHTML='';
 el.appendChild(frag);

 var expertenLoaded=false;

 tabBar.querySelectorAll('.ap-tab').forEach(function(tab){
  tab.onclick=function(){
   tabBar.querySelectorAll('.ap-tab').forEach(function(t){t.classList.remove('active');});
   tab.classList.add('active');
   var t=tab.dataset.tab;
   document.getElementById('panel-autopost').classList.toggle('active',t==='autopost');
   document.getElementById('panel-fakemembers').classList.toggle('active',t==='fakemembers');
   document.getElementById('panel-experten').classList.toggle('active',t==='experten');
   /* Lazy-load expert team on first click */
   if(t==='experten'&&!expertenLoaded&&typeof window._loadExpertTeam==='function'){
    expertenLoaded=true;
    window._loadExpertTeam(panelExp);
   }
  };
 });
}

var obs=new MutationObserver(function(){if(location.pathname==='/admin/community-autopost')setTimeout(tryRestructure,800);else restructured=false;});
obs.observe(document.body,{childList:true,subtree:true});
window.addEventListener('popstate',function(){restructured=false;});
})();
