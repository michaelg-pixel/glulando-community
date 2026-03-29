/**
 * member-wa-mobile-courses-tab.js v1.0
 * Fuegt "Kurse" Tab in die Mobile-Navigation ein.
 * Ersetzt "Mehr" durch "Kurse" und verschiebt "Mehr" ins Menue.
 * 5 Tabs: Chats | Aktuelles | Community | Kurse | Men&uuml;
 */
(function(){
'use strict';
if(typeof Router==='undefined')return;

var tBook='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:22px;height:22px"><path d="M4 19.5A2.5 2.5 0 016.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 014 19.5v-15A2.5 2.5 0 016.5 2z"/></svg>';
var tMore='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:22px;height:22px"><circle cx="12" cy="5" r="1.5"/><circle cx="12" cy="12" r="1.5"/><circle cx="12" cy="19" r="1.5"/></svg>';

function patchTabs(){
 var tabs=document.getElementById('wa-mob-tabs');
 if(!tabs||tabs.dataset.patched)return;
 tabs.dataset.patched='1';

 // Aktuellen "Mehr" Button durch "Kurse" ersetzen
 var moreBtn=tabs.querySelector('[data-s="settings"]');
 if(!moreBtn)return;

 // Neuen Kurse-Button erstellen
 var courseBtn=document.createElement('button');
 courseBtn.setAttribute('data-s','courses');
 courseBtn.innerHTML='<span>'+tBook+'</span>Kurse';

 // Neuen Mehr-Button erstellen (kleiner)
 var newMore=document.createElement('button');
 newMore.setAttribute('data-s','settings');
 newMore.innerHTML='<span>'+tMore+'</span>Men\u00fc';

 // Alten Mehr-Button ersetzen durch Kurse + neuen Mehr
 moreBtn.replaceWith(courseBtn);
 tabs.appendChild(newMore);

 // Click-Events binden
 [courseBtn,newMore].forEach(function(btn){
  btn.addEventListener('click',function(){
   if(typeof WaDash!=='undefined') WaDash.switchSection(btn.dataset.s);
  });
 });

 // Tabs etwas kompakter stylen fuer 5 Tabs
 var sty=document.createElement('style');
 sty.textContent=
  '#wa-mob-tabs button{font-size:10px;padding:6px 2px}'+
  '#wa-mob-tabs button span{margin-bottom:1px}'+
  '#wa-mob-tabs button svg{width:20px;height:20px}';
 document.head.appendChild(sty);
}

// Warte bis Tabs gerendert sind
var _iv=setInterval(function(){
 var tabs=document.getElementById('wa-mob-tabs');
 if(!tabs)return;
 clearInterval(_iv);
 patchTabs();
},200);

// Bei SPA re-render erneut patchen
var _obs=null;
setInterval(function(){
 var tabs=document.getElementById('wa-mob-tabs');
 if(tabs&&!tabs.dataset.patched) patchTabs();
},1000);

})();
