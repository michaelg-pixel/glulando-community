/**
 * bubble-no-credits-no-buttons.js v1.0
 * Entfernt Credit-Hinweise und KI-Buttons (Action-Chips) aus dem Chat.
 * Grund: Abo-Modell — keine Credits mehr anzeigen. Buttons unerwuenscht.
 */
(function(){
'use strict';

/* ── 1) CSS: Credit-Elemente + Action-Chips ausblenden ── */
var css = document.createElement('style');
css.id = 'no-credits-no-buttons-css';
css.textContent = [
 '.ba-credit-cost{display:none!important}',
 '.ba-credit-warn{display:none!important}',
 '.ba-credit-badge{display:none!important}',
 '.ba-action-chips{display:none!important}',
 '.ba-action-chip{display:none!important}',
 '.gl-action-credits{display:none!important}'
].join('\n');
document.head.appendChild(css);

/* ── 2) renderBubbleMessage patchen: Chips nicht rendern ── */
var _origRender = window.renderBubbleMessage;
window.renderBubbleMessage = function(rawText){
 if(typeof _origRender === 'function'){
  var html = _origRender(rawText);
  /* Chips-Container entfernen falls doch gerendert */
  return html.replace(/<div class="ba-action-chips">[\s\S]*?<\/div>/g, '');
 }
 /* Fallback: ##ACTIONS## einfach strippen */
 var clean = rawText.replace(/##ACTIONS##[\s\S]*?##ACTIONS##/g, '');
 clean = clean.replace(/##ACTIONS##[\s\S]*$/gm, '');
 clean = clean.replace(/\*\*ACTIONS\*\*\s*\[[\s\S]*?\]/g, '');
 return typeof renderMarkdown === 'function'
  ? renderMarkdown(clean.trim())
  : (typeof H !== 'undefined' ? H.esc(clean.trim()) : clean.trim());
};

/* ── 3) Observer: dynamisch eingefuegte Elemente entfernen ── */
var obs = new MutationObserver(function(){
 document.querySelectorAll('.ba-credit-warn,.ba-credit-badge,.ba-action-chips').forEach(function(el){
  el.remove();
 });
});
obs.observe(document.body, {childList:true, subtree:true});

console.log('[NoCreditNoButtons] v1.0 aktiv');
})();
