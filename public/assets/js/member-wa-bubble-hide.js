/**
 * member-wa-bubble-hide.js v1.2
 * Versteckt BubbleAgent auf /dashboard (Community) und /referral.
 * v1.2: Immer verstecken auf /dashboard + /referral (nicht nur mobil)
 * v1.1: Target #ba-feature-wrap + .ba-circle (BubbleAgent v2)
 */
(function(){
setInterval(function(){
 var p=location.pathname;
 var hide=p==='/dashboard'||p==='/referral';

 var fw=document.getElementById('ba-feature-wrap');
 if(fw)fw.style.display=hide?'none':'';

 var ab=document.getElementById('gl-agent-bubble-wrap');
 if(ab)ab.style.display=hide?'none':'';
},500);
})();
