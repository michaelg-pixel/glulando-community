/**
 * member-wa-tabs-patch.js v1.0
 * Fix: "Mehr" Tab → Zahnrad-Icon + "Men\u00fc" Label
 */
(function(){
var gearSvg='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:24px;height:24px"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 00.33 1.82l.06.06a2 2 0 010 2.83 2 2 0 01-2.83 0l-.06-.06a1.65 1.65 0 00-1.82-.33 1.65 1.65 0 00-1 1.51V21a2 2 0 01-4 0v-.09A1.65 1.65 0 009 19.4a1.65 1.65 0 00-1.82.33l-.06.06a2 2 0 01-2.83-2.83l.06-.06A1.65 1.65 0 004.68 15a1.65 1.65 0 00-1.51-1H3a2 2 0 010-4h.09A1.65 1.65 0 004.6 9a1.65 1.65 0 00-.33-1.82l-.06-.06a2 2 0 012.83-2.83l.06.06A1.65 1.65 0 009 4.68a1.65 1.65 0 001-1.51V3a2 2 0 014 0v.09a1.65 1.65 0 001 1.51 1.65 1.65 0 001.82-.33l.06-.06a2 2 0 012.83 2.83l-.06.06A1.65 1.65 0 0019.4 9a1.65 1.65 0 001.51 1H21a2 2 0 010 4h-.09a1.65 1.65 0 00-1.51 1z"/></svg>';

var _int=setInterval(function(){
 var tabs=document.getElementById('wa-mob-tabs');
 if(!tabs)return;
 var btn=tabs.querySelector('button[data-s="settings"]');
 if(!btn||btn.dataset.patched)return;
 btn.dataset.patched='1';
 var sp=btn.querySelector('span');
 if(sp)sp.innerHTML=gearSvg;
 // Text-Node nach <span> ersetzen
 var nodes=btn.childNodes;
 for(var i=0;i<nodes.length;i++){
  if(nodes[i].nodeType===3&&nodes[i].textContent.trim()){
   nodes[i].textContent='Men\u00fc';break;
  }
 }
},500);

// Cleanup nach 10s
setTimeout(function(){clearInterval(_int);},10000);
})();
