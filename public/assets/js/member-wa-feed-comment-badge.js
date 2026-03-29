/**
 * member-wa-feed-comment-badge.js v1.0
 * Badge mit Kommentar-Anzahl oben rechts am Avatar im Aktuelles-Feed.
 * Patcht renderFeed + chatItemHtml fuer feed-Items.
 */
(function(){
'use strict';
if(typeof Router==='undefined')return;

// CSS fuer Badge
var sty=document.createElement('style');
sty.textContent=
'.wa-it-av{position:relative}'+
'.wa-av-badge{position:absolute;top:-4px;right:-4px;min-width:18px;height:18px;'+
'border-radius:9px;background:#25d366;color:#fff;font-size:10px;font-weight:700;'+
'display:flex;align-items:center;justify-content:center;padding:0 4px;'+
'border:2px solid #fff;line-height:1;pointer-events:none;z-index:2}'+
'.wa-av-badge[data-c="0"]{display:none}';
document.head.appendChild(sty);

// Warte auf WaDash
var _iv=setInterval(function(){
 if(typeof WaDash==='undefined')return;
 clearInterval(_iv);
 patchFeed();
},100);

function patchFeed(){
 // Observer auf #wa-items: nach jedem Render Badges einfuegen
 var lastSec='';
 var origSwitch=WaDash.switchSection;
 WaDash.switchSection=function(s,init){
  lastSec=s;
  origSwitch.apply(this,arguments);
  if(s==='feed') setTimeout(injectBadges,80);
 };

 // Auch beim ersten Laden
 var obs=new MutationObserver(function(){
  if(lastSec==='feed') injectBadges();
 });
 var box=document.getElementById('wa-items');
 if(box) obs.observe(box,{childList:true});

 // Re-observe nach Section-Switch (SPA)
 setInterval(function(){
  var b=document.getElementById('wa-items');
  if(b && b!==box){box=b;obs.disconnect();obs.observe(b,{childList:true});}
 },1000);
}

function injectBadges(){
 var box=document.getElementById('wa-items');
 if(!box)return;

 box.querySelectorAll('.wa-it[data-id^="fp-"]').forEach(function(el){
  // Skip wenn Badge schon da
  if(el.querySelector('.wa-av-badge'))return;

  var av=el.querySelector('.wa-it-av');
  if(!av)return;

  // Kommentar-Count aus ITEMS.feed holen
  var postId=el.dataset.id.replace('fp-','');
  var count=getCommentCount(postId);

  if(count>0){
   var badge=document.createElement('span');
   badge.className='wa-av-badge';
   badge.setAttribute('data-c',count);
   badge.innerHTML='&#128172; '+count;
   av.appendChild(badge);
  }
 });
}

function getCommentCount(postId){
 // Zugriff auf Feed-Daten via DOM data oder globalen Cache
 try{
  // API-Response wird in ITEMS.feed gespeichert (Closure in member-dashboard-wa.js)
  // Wir nutzen einen API-Cache falls vorhanden
  if(window.__feedPostsCache){
   var p=window.__feedPostsCache.find(function(x){return ''+x.id===postId;});
   if(p) return parseInt(p.comments_count||0);
  }
 }catch(e){}
 return 0;
}

// API.get patchen um Feed-Posts zu cachen
if(typeof API!=='undefined'){
 var _origGet=API.get;
 API.get=function(url){
  var p=_origGet.apply(this,arguments);
  if(typeof url==='string' && url.indexOf('/feed')===0){
   p.then(function(r){
    if(r && r.posts) window.__feedPostsCache=r.posts;
   }).catch(function(){});
  }
  return p;
 };
}

})();
