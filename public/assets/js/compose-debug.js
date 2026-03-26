/**
 * DEBUG: Compose-Button Click Tracker
 * TEMPORAER — nach Fix wieder loeschen!
 */
(function(){
'use strict';

/* 1) Alle Klicks auf/nahe dem Compose-Button loggen */
document.addEventListener('click', function(e){
 var btn = e.target.closest('#wfc-compose-btn');
 var comp = document.getElementById('wfc-composer');
 if(btn){
  console.log('%c[DEBUG] wfc-compose-btn CLICKED', 'color:#00a884;font-weight:bold');
  console.log('  composer element:', comp);
  console.log('  composer display BEFORE:', comp ? comp.style.display : 'NOT FOUND');
  console.log('  _composerOpen flag (window):', window._dbgComposerOpen);
  console.log('  event.defaultPrevented:', e.defaultPrevented);
  console.log('  event.cancelBubble:', e.cancelBubble);
 }
}, true); /* capture phase = sieht ALLE clicks zuerst */

/* 2) Compose-Button Existenz pruefen wenn Feed geladen */
var _obs = new MutationObserver(function(){
 var btn = document.getElementById('wfc-compose-btn');
 var comp = document.getElementById('wfc-composer');
 if(btn && !btn.dataset.dbg){
  btn.dataset.dbg = '1';
  console.log('%c[DEBUG] wfc-compose-btn im DOM gefunden', 'color:#3b82f6;font-weight:bold');
  console.log('  composer element:', comp);
  
  /* Pruefen: Hat der Button direkte Event-Listener? */
  var clone = btn.cloneNode(true);
  console.log('  button HTML:', btn.outerHTML.substring(0, 200));
  
  /* Pruefen: Ist der Button von einem anderen Element ueberdeckt? */
  var rect = btn.getBoundingClientRect();
  if(rect.width > 0 && rect.height > 0){
   var topEl = document.elementFromPoint(rect.left + rect.width/2, rect.top + rect.height/2);
   console.log('  elementFromPoint (Mitte):', topEl);
   console.log('  ist compose-btn oder Kind davon?', btn.contains(topEl));
   if(!btn.contains(topEl)){
    console.log('%c  ⚠ BUTTON IST UEBERDECKT von:', 'color:red;font-weight:bold', topEl);
    console.log('  ueberdeckendes Element:', topEl?.outerHTML?.substring(0, 300));
   }
  } else {
   console.log('%c  ⚠ BUTTON HAT KEINE GROESSE (unsichtbar?)', 'color:red');
  }
  
  /* Pruefen: pointer-events, z-index, overflow */
  var cs = getComputedStyle(btn);
  console.log('  pointer-events:', cs.pointerEvents);
  console.log('  visibility:', cs.visibility);
  console.log('  opacity:', cs.opacity);
  console.log('  position:', cs.position);
  console.log('  z-index:', cs.zIndex);
  
  /* Parent overflow pruefen */
  var p = btn.parentElement;
  while(p && p !== document.body){
   var ps = getComputedStyle(p);
   if(ps.overflow === 'hidden' || ps.overflowY === 'hidden'){
    console.log('  Parent mit overflow:hidden:', p.id || p.className, p);
   }
   p = p.parentElement;
  }
 }
});
_obs.observe(document.body, {childList:true, subtree:true});

/* 3) toggleComposer Monkey-Patch fuer Logging */
var _waitPatch = setInterval(function(){
 if(typeof window._dbgComposerOpen !== 'undefined') return;
 window._dbgComposerOpen = false;
 
 /* Alle 200ms den Composer-Status loggen wenn er sich aendert */
 var _lastState = null;
 setInterval(function(){
  var comp = document.getElementById('wfc-composer');
  if(!comp) return;
  var state = comp.style.display;
  if(state !== _lastState){
   console.log('%c[DEBUG] Composer display geaendert: ' + _lastState + ' → ' + state, 'color:#f59e0b;font-weight:bold');
   /* Stack trace: WER hat es geaendert? */
   console.trace('Aenderung ausgeloest von:');
   _lastState = state;
  }
 }, 50);
 
 clearInterval(_waitPatch);
}, 100);

/* 4) Pruefen ob /feed Route-Handler den Click abfaengt */
document.addEventListener('click', function(e){
 if(!e.target.closest('#wfc-compose-btn')) return;
 /* Nach 10ms pruefen ob Composer sich geoeffnet hat */
 setTimeout(function(){
  var comp = document.getElementById('wfc-composer');
  if(comp){
   console.log('%c[DEBUG] Composer Status 10ms nach Klick: display=' + comp.style.display, 
    comp.style.display === 'block' ? 'color:green;font-weight:bold' : 'color:red;font-weight:bold');
  }
 }, 10);
 /* Nochmal nach 100ms */
 setTimeout(function(){
  var comp = document.getElementById('wfc-composer');
  if(comp){
   console.log('%c[DEBUG] Composer Status 100ms nach Klick: display=' + comp.style.display, 
    comp.style.display === 'block' ? 'color:green;font-weight:bold' : 'color:red;font-weight:bold');
  }
 }, 100);
}, true);

console.log('%c[DEBUG] compose-debug.js geladen ✓', 'color:#00a884;font-size:14px;font-weight:bold');
})();
