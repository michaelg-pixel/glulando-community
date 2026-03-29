/**
 * member-wa-feed-comment-badge.js v1.2
 * Kommentar-Anzahl als Badge RECHTS in der Zeile (wie WhatsApp unread).
 * v1.2: Badge neben Zeitstempel statt auf Avatar
 */
(function(){
'use strict';
if(typeof Router==='undefined')return;

var sty=document.createElement('style');
sty.textContent=
'.wa-comment-count{display:inline-flex;align-items:center;gap:3px;'+
'min-width:20px;height:20px;border-radius:10px;background:#25d366;'+
'color:#fff;font-size:11px;font-weight:700;padding:0 6px;'+
'justify-content:center;line-height:1;margin-top:4px;flex-shrink:0}';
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
  if(el.querySelector('.wa-comment-count'))return;
  var postId=el.dataset.id.replace('fp-','');
  var count=getCommentCount(postId);
  if(count>0){
   // Finde die rechte Spalte (wo Zeit + unread badge sind)
   var row=el.querySelector('.wa-it-row:last-child');
   if(!row) row=el.querySelector('.wa-it-info');
   if(row){
    var badge=document.createElement('span');
    badge.className='wa-comment-count';
    badge.innerHTML='&#128172; '+count;
    row.appendChild(badge);
   }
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
