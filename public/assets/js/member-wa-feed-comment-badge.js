/**
 * member-wa-feed-comment-badge.js v1.1
 * Kommentar-Anzahl Badge am Avatar im Aktuelles-Feed.
 * v1.1: Groesseres Badge, nur Zahl, bessere Sichtbarkeit
 */
(function(){
'use strict';
if(typeof Router==='undefined')return;

var sty=document.createElement('style');
sty.textContent=
'.wa-it-av{position:relative}'+
'.wa-av-badge{position:absolute;bottom:-2px;right:-6px;min-width:22px;height:22px;'+
'border-radius:11px;background:#e74c3c;color:#fff;font-size:12px;font-weight:700;'+
'display:flex;align-items:center;justify-content:center;padding:0 5px;'+
'border:2.5px solid #fff;line-height:1;pointer-events:none;z-index:2;'+
'box-shadow:0 1px 3px rgba(0,0,0,.3)}'+
'.wa-av-badge[data-c="0"]{display:none}';
document.head.appendChild(sty);

var _iv=setInterval(function(){
 if(typeof WaDash==='undefined')return;
 clearInterval(_iv);
 patchFeed();
},100);

function patchFeed(){
 var lastSec='';
 var origSwitch=WaDash.switchSection;
 WaDash.switchSection=function(s,init){
  lastSec=s;
  origSwitch.apply(this,arguments);
  if(s==='feed') setTimeout(injectBadges,80);
 };
 var obs=new MutationObserver(function(){
  if(lastSec==='feed') injectBadges();
 });
 var box=document.getElementById('wa-items');
 if(box) obs.observe(box,{childList:true});
 setInterval(function(){
  var b=document.getElementById('wa-items');
  if(b && b!==box){box=b;obs.disconnect();obs.observe(b,{childList:true});}
 },1000);
}

function injectBadges(){
 var box=document.getElementById('wa-items');
 if(!box)return;
 box.querySelectorAll('.wa-it[data-id^="fp-"]').forEach(function(el){
  if(el.querySelector('.wa-av-badge'))return;
  var av=el.querySelector('.wa-it-av');
  if(!av)return;
  var postId=el.dataset.id.replace('fp-','');
  var count=getCommentCount(postId);
  if(count>0){
   var badge=document.createElement('span');
   badge.className='wa-av-badge';
   badge.setAttribute('data-c',count);
   badge.textContent=count;
   av.appendChild(badge);
  }
 });
}

function getCommentCount(postId){
 try{
  if(window.__feedPostsCache){
   var p=window.__feedPostsCache.find(function(x){return ''+x.id===postId;});
   if(p) return parseInt(p.comments_count||0);
  }
 }catch(e){}
 return 0;
}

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
