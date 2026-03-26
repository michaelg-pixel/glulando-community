/**
 * member-wa-feed-fix.js v5.0
 * v5.0: Compose-Toggle Delegation ENTFERNT — verhinderte Double-Toggle
 *       Compose wird jetzt ausschliesslich von member-wa-feed-cards-patch.js gehandelt
 *       (direkter Handler mit stopPropagation)
 * v4.0: Home-Button, Compose-Toggle, FAB/Footer hide
 */
(function(){

/* 1) Home-Button: CSS sofort + JS-Interval */
var css=document.createElement('style');
css.textContent='#ah-back-btn{display:none!important}';
document.head.appendChild(css);

setInterval(function(){
 if(typeof State==='undefined'||!State.user)return;
 if(State.user.role==='admin'||State.user.role==='superadmin')return;
 var el=document.getElementById('ah-back-btn');
 if(el)el.remove();
 document.querySelectorAll('button,a').forEach(function(n){
  var t=n.textContent.trim();
  if(t==='Home'||t==='KI-Home'||(n.getAttribute('href')==='/admin/home')){
   n.style.display='none';
  }
 });
},500);

/* 2) FAB + Footer hide auf /dashboard */
setInterval(function(){
 if(location.pathname!=='/dashboard')return;
 var fab=document.getElementById('wa-fab');
 if(fab)fab.style.display='none';
 if(document.getElementById('wfc-feed')){
  var f=document.querySelector('.wa-ct-foot');
  if(f)f.style.display='none';
 }
},300);

})();
