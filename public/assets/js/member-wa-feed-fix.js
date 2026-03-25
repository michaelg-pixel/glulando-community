/**
 * member-wa-feed-fix.js v4.0
 * Problem 1: Home-Button fuer Members ausblenden
 * Problem 2: Compose-Toggle delegiert (Fallback)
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

/* 2) Compose-Toggle: Delegiert auf document (bubble phase) */
document.addEventListener('click',function(e){
 var btn=e.target.closest('#wfc-compose-btn');
 if(!btn)return;
 var comp=document.getElementById('wfc-composer');
 if(!comp)return;
 var open=comp.style.display==='block';
 comp.style.display=open?'none':'block';
 if(!open){
  var ta=document.getElementById('wfc-ta');
  if(ta)setTimeout(function(){ta.focus();},60);
 }
});

/* 3) Cancel */
document.addEventListener('click',function(e){
 if(!e.target.closest('#wfc-cancel'))return;
 var c=document.getElementById('wfc-composer');
 if(c)c.style.display='none';
});

/* 4) FAB + Footer hide auf /dashboard */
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
