/**
 * admin-home-sparkline-mobile-fix.js v1.0
 * FIX: Sparkline-Cards auf Mobile — Text nicht mehr abgeschnitten/kaputt
 * Credits-Sparkline komplett ausblenden (Abo-Modell)
 */
(function(){
'use strict';

var css = document.createElement('style');
css.id = 'ali-mobile-fix-css';
css.textContent = [
 /* Credits-Sparkline komplett weg */
 '.ali-spark-card:has(.ali-spark-label)',
 '{display:flex}',

 /* Mobile: 1 Spalte statt 2 auf sehr kleinen Screens */
 '@media(max-width:400px){',
 ' .ali-sparks{grid-template-columns:1fr!important;gap:6px}',
 '}',

 /* Label kuerzen / nicht umbrechen */
 '.ali-spark-label{',
 ' overflow:hidden;',
 ' text-overflow:ellipsis;',
 ' white-space:nowrap;',
 ' max-width:60px;',
 '}',

 /* Trend auch nicht umbrechen */
 '.ali-spark-trend{',
 ' white-space:nowrap;',
 ' flex-shrink:0;',
 '}',

 /* Card min-width damit nichts bricht */
 '.ali-spark-card{',
 ' min-width:0;',
 ' overflow:hidden;',
 '}',

 /* Burn-Rate (Credits) ausblenden */
 '.ali-burn{display:none!important}',
].join('\n');
document.head.appendChild(css);

/* Credits-Sparkline per Observer entfernen */
var obs = new MutationObserver(function(){
 document.querySelectorAll('.ali-spark-label').forEach(function(lbl){
  if(lbl.textContent.trim() === 'Credits'){
   var card = lbl.closest('.ali-spark-card');
   if(card) card.style.display = 'none';
  }
 });
});
obs.observe(document.body, {childList:true, subtree:true});

})();
