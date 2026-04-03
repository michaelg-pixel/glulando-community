/**
 * bubble-no-autoopen.js v1.0
 * Verhindert dass KI-Bubbles sich selbst oeffnen.
 * Nutzer muss immer manuell klicken.
 *
 * Blockiert:
 * - BehaviorTrigger Toast (45s idle)
 * - Proaktive Hints (idle + confused_nav)
 * - Onboarding Auto-Start
 * - Proaktive Polls
 * - togglePanel() Aufrufe ausser durch User-Click
 */
(function(){
'use strict';

// ═══ 1. BehaviorTrigger Toast blockieren ═══
// Verhindert dass bbt-toast angezeigt wird
var _origCreateElement=document.createElement.bind(document);
var _blockToast=false;

// Einfacher: Globales Flag das der BehaviorTrigger prueft
window.__glBubbleNoAutoOpen=true;

// BehaviorTrigger: triggerIfIdle() returnt sofort
// Wir patchen die Toast-Funktion bevor sie existiert
var _origAppendChild=Element.prototype.appendChild;
Element.prototype.appendChild=function(child){
 // Blockiere bbt-toast
 if(child&&child.id==='bbt-toast')return child;
 return _origAppendChild.call(this,child);
};

// ═══ 2. Proaktive Hints blockieren ═══
// bubble-proactive-hints.js zeigt Hints nach Idle/Navigation
// Wir setzen den Cooldown auf "unendlich"
setTimeout(function(){
 if(typeof BubbleAgent!=='undefined'){
  // Patch: panelOpen Setter — nur durch echte User-Events
  var _userClicked=false;

  document.addEventListener('click',function(e){
   var bubble=e.target.closest('#gl-bubble-toggle,.bubble-toggle,#ba-toggle,.ba-toggle-btn');
   _userClicked=!!bubble;
   setTimeout(function(){_userClicked=false;},200);
  },true);

  // Patch togglePanel wenn vorhanden
  if(BubbleAgent.togglePanel){
   var _origToggle=BubbleAgent.togglePanel.bind(BubbleAgent);
   BubbleAgent.togglePanel=function(){
    if(!_userClicked&&!BubbleAgent.panelOpen){
     // Nicht oeffnen — nur schliessen erlaubt ohne User-Click
     return;
    }
    return _origToggle();
   };
  }
 }

 // AgentBubble (member-agent-bubble.js)
 if(typeof AgentBubble!=='undefined'&&AgentBubble.toggle){
  var _origABToggle=AgentBubble.toggle.bind(AgentBubble);
  AgentBubble.toggle=function(){
   if(!_userClicked&&!AgentBubble.isOpen)return;
   return _origABToggle();
  };
 }
},100);

// ═══ 3. Onboarding Auto-Start blockieren ═══
setTimeout(function(){
 if(typeof BubbleOnboarding!=='undefined'){
  BubbleOnboarding.shouldRun=function(){return false;};
 }
},50);

// ═══ 4. Proactive Poll blockieren ═══
setTimeout(function(){
 if(typeof window.__proactivePollDisabled==='undefined'){
  window.__proactivePollDisabled=true;
 }
},50);

})();
