/**
 * member-wa-bubble-hide.js v1.0
 * Versteckt die KI-Bubble auf /dashboard (mobil),
 * da Coach bereits \u00fcber Tab-Navigation erreichbar ist.
 */
(function(){
var _int=setInterval(function(){
 var bubble=document.getElementById('ba-bubble')||document.querySelector('.ba-bubble');
 if(!bubble)return;
 var onDash=location.pathname==='/dashboard';
 var isMobile=window.innerWidth<=768;
 if(onDash&&isMobile){
  bubble.style.display='none';
 }else{
  bubble.style.display='';
 }
},500);
})();
