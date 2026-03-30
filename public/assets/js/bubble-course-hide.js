/**
 * bubble-course-hide.js v2.0
 * Bubble auf Kurs-Detailseiten komplett ausblenden (eigener Kurs-Chat vorhanden)
 * v2.0: Beide Bubble-Systeme (v1 AgentBubble + v2 BubbleAgent) robust ausblenden
 */
(function(){
'use strict';

function isCoursePage(){
 return /^\/courses\/\d+/.test(location.pathname);
}

function hideBubbles(){
 if(!isCoursePage()) return;
 // AgentBubble v1
 var ab=document.getElementById('gl-agent-bubble-wrap');
 if(ab) ab.style.display='none';
 if(typeof AgentBubble!=='undefined'&&AgentBubble.initialized){
  try{ AgentBubble.destroy(); }catch(e){}
 }
 // BubbleAgent v2
 var ba=document.getElementById('ba-feature-wrap');
 if(ba) ba.style.display='none';
 // Generic bubble selectors
 document.querySelectorAll('.ba-circle,[class*="bubble-agent"],[id*="ba-bubble"]').forEach(function(el){
  el.style.display='none';
 });
}

// Run on route changes
if(typeof Router!=='undefined'&&Router.resolve){
 var _orig=Router.resolve.bind(Router);
 Router.resolve=async function(){
  await _orig();
  hideBubbles();
 };
}

// Polling fallback fuer Race Conditions
setInterval(hideBubbles,500);
})();
