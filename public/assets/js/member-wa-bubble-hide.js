/**
 * member-wa-bubble-hide.js v1.1
 * Versteckt BubbleAgent (#ba-feature-wrap) auf /dashboard (mobil),
 * da Coach bereits ueber Tab-Navigation erreichbar ist.
 * v1.1: Target #ba-feature-wrap + .ba-circle (BubbleAgent v2)
 */
(function(){
var _int=setInterval(function(){
 var onDash=location.pathname==='/dashboard';
 var isMobile=window.innerWidth<=768;
 var hide=onDash&&isMobile;

 // BubbleAgent v2 floating circle + panel
 var fw=document.getElementById('ba-feature-wrap');
 if(fw)fw.style.display=hide?'none':'';

 // AgentBubble v1 wrapper
 var ab=document.getElementById('gl-agent-bubble-wrap');
 if(ab)ab.style.display=hide?'none':'';
},500);
})();
