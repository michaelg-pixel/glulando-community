/**
 * DEBUG v2: Compose-Button Visual Tracker
 * TEMPORAER — nach Fix wieder loeschen!
 */
(function(){
'use strict';

/* Klick-Tracking (capture phase) */
document.addEventListener('click', function(e){
 var btn = e.target.closest('#wfc-compose-btn');
 if(!btn) return;
 var comp = document.getElementById('wfc-composer');
 console.log('%c[DEBUG] CLICK auf compose-btn', 'color:#00a884;font-weight:bold');
 console.log('  composer display BEFORE:', comp ? comp.style.display : 'NOT FOUND');
 
 /* Nach 50ms: Position + Sichtbarkeit pruefen */
 setTimeout(function(){
  var comp2 = document.getElementById('wfc-composer');
  if(!comp2) { console.log('%c  ⚠ COMPOSER NICHT IM DOM!', 'color:red;font-weight:bold'); return; }
  console.log('  display AFTER:', comp2.style.display);
  var rect = comp2.getBoundingClientRect();
  console.log('  getBoundingClientRect:', JSON.stringify({top:Math.round(rect.top), left:Math.round(rect.left), width:Math.round(rect.width), height:Math.round(rect.height), bottom:Math.round(rect.bottom)}));
  console.log('  offsetHeight:', comp2.offsetHeight);
  console.log('  scrollHeight:', comp2.scrollHeight);
  console.log('  clientHeight:', comp2.clientHeight);
  
  /* Ist es im sichtbaren Bereich? */
  var inView = rect.top >= 0 && rect.bottom <= window.innerHeight && rect.width > 0 && rect.height > 0;
  console.log('  im sichtbaren Bereich?', inView);
  
  if(rect.height === 0){
   console.log('%c  ⚠ COMPOSER HAT HOEHE 0!', 'color:red;font-weight:bold');
   /* computed styles checken */
   var cs = getComputedStyle(comp2);
   console.log('  computed height:', cs.height);
   console.log('  computed maxHeight:', cs.maxHeight);
   console.log('  computed overflow:', cs.overflow);
   console.log('  computed padding:', cs.padding);
   /* Kinder pruefen */
   console.log('  children count:', comp2.children.length);
   console.log('  innerHTML laenge:', comp2.innerHTML.length);
  }
  
  /* Scroll-Container finden */
  var scrollP = comp2.closest('.wfc-scroll') || comp2.closest('.wa-ct-body');
  if(scrollP){
   var sr = scrollP.getBoundingClientRect();
   console.log('  scroll-container rect:', JSON.stringify({top:Math.round(sr.top), height:Math.round(sr.height), scrollTop:Math.round(scrollP.scrollTop), scrollHeight:Math.round(scrollP.scrollHeight)}));
   console.log('  composer offsetTop im container:', comp2.offsetTop);
  }
  
  /* VISUELLER MARKER: Roter Rand + scrollIntoView */
  comp2.style.border = '3px solid red';
  comp2.style.background = '#fff0f0';
  comp2.scrollIntoView({behavior:'smooth', block:'center'});
  console.log('%c  → scrollIntoView + roter Rand gesetzt', 'color:#f59e0b;font-weight:bold');
  
 }, 50);
}, true);

/* Pruefen ob openCardFeed den Composer ZERSTOERT nach dem Klick */
var _compCount = 0;
var _obs = new MutationObserver(function(muts){
 var comp = document.getElementById('wfc-composer');
 var btn = document.getElementById('wfc-compose-btn');
 if(btn && !btn.dataset.dbg2){
  btn.dataset.dbg2 = '1';
  _compCount++;
  console.log('%c[DEBUG] compose-btn NEU erstellt (#' + _compCount + ')', 'color:#3b82f6;font-weight:bold');
  console.trace('Erstellt von:');
 }
});
_obs.observe(document.body, {childList:true, subtree:true});

/* Display-Watcher: loggt JEDE Aenderung */
var _lastDisp = null;
setInterval(function(){
 var comp = document.getElementById('wfc-composer');
 if(!comp) { if(_lastDisp !== null) { console.log('%c[DEBUG] Composer aus DOM ENTFERNT!', 'color:red;font-weight:bold'); console.trace(); _lastDisp = null; } return; }
 var d = comp.style.display;
 if(d !== _lastDisp){
  console.log('%c[DEBUG] Composer display: ' + _lastDisp + ' → ' + d, 'color:#f59e0b;font-weight:bold');
  if(_lastDisp === 'block' && d === 'none'){
   console.log('%c  ⚠ COMPOSER WURDE GESCHLOSSEN! Wer war das?', 'color:red;font-weight:bold');
   console.trace('Geschlossen von:');
  }
  _lastDisp = d;
 }
}, 30);

console.log('%c[DEBUG v2] compose-debug.js geladen ✓', 'color:#00a884;font-size:14px;font-weight:bold');
})();
