/**
 * member-wa-mobile-spaces-tab.js v1.0
 * F\u00fcgt "Spaces" Tab in die Mobile-Bottom-Navigation ein.
 * Position: nach Community, vor Kurse.
 */
(function(){
'use strict';
if(typeof Router==='undefined')return;

var tGlobe='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:22px;height:22px"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 014 10 15.3 15.3 0 01-4 10 15.3 15.3 0 01-4-10 15.3 15.3 0 014-10z"/></svg>';

function patchTabs(){
 var tabs=document.getElementById('wa-mob-tabs');
 if(!tabs||tabs.dataset.spacesPatch)return;

 // Nur patchen wenn Spaces-Tab noch nicht existiert
 if(tabs.querySelector('[data-s="channels"]'))return;
 tabs.dataset.spacesPatch='1';

 // Spaces-Button erstellen
 var spacesBtn=document.createElement('button');
 spacesBtn.setAttribute('data-s','channels');
 spacesBtn.innerHTML='<span>'+tGlobe+'</span>Spaces';

 // Nach Community, vor Kurse einf\u00fcgen
 var coursesBtn=tabs.querySelector('[data-s="courses"]');
 if(coursesBtn){
  tabs.insertBefore(spacesBtn,coursesBtn);
 }else{
  // Fallback: vor Men\u00fc einf\u00fcgen
  var menuBtn=tabs.querySelector('[data-s="settings"]');
  if(menuBtn)tabs.insertBefore(spacesBtn,menuBtn);
  else tabs.appendChild(spacesBtn);
 }

 // Click-Event binden
 spacesBtn.addEventListener('click',function(){
  if(typeof WaDash!=='undefined') WaDash.switchSection('channels');
 });

 // 6 Tabs kompakt stylen
 var sty=document.createElement('style');
 sty.id='spaces-tab-style';
 sty.textContent=
  '#wa-mob-tabs button{font-size:10px;padding:6px 1px}'+
  '#wa-mob-tabs button span{margin-bottom:1px}'+
  '#wa-mob-tabs button svg{width:20px;height:20px}';
 if(!document.getElementById('spaces-tab-style'))document.head.appendChild(sty);
}

// Warte bis Tabs gerendert
var _iv=setInterval(function(){
 var tabs=document.getElementById('wa-mob-tabs');
 if(!tabs)return;
 clearInterval(_iv);
 // Kurz warten damit andere Patches (courses-tab) zuerst laufen
 setTimeout(patchTabs,400);
},200);

// Bei SPA re-render erneut patchen
setInterval(function(){
 var tabs=document.getElementById('wa-mob-tabs');
 if(tabs&&!tabs.dataset.spacesPatch) patchTabs();
},1500);

})();
