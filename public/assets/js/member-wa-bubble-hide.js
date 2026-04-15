/**
 * member-wa-bubble-hide.js v1.3
 * v1.3: Nur noch /referral versteckt — Dashboard + Spaces erlaubt
 * v1.2: Immer verstecken auf /dashboard + /referral (nicht nur mobil)
 */
(function(){
setInterval(function(){
 var p=location.pathname;
 var hide=p==='/referral';

 var fw=document.getElementById('ba-feature-wrap');
 if(fw)fw.style.display=hide?'none':'';

 var ab=document.getElementById('gl-agent-bubble-wrap');
 if(ab)ab.style.display=hide?'none':'';
},500);
})();
