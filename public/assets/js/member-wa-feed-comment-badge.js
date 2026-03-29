/**
 * member-wa-feed-comment-badge.js v1.3
 * v1.3: Badges sofort nach API-Response + wiederholtes Retry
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

// API.get patchen — Cache + sofort Badges injizieren nach Response
if(typeof API!=='undefined'){
 var _origGet=API.get;
 API.get=function(url){
  var p=_origGet.apply(this,arguments);
  if(typeof url==='string' && url.indexOf('/feed')===0){
   p.then(function(r){
    if(r && r.posts){
     window.__feedPostsCache=r.posts;
     // Badges nach kurzem Delay injizieren (DOM muss erst rendern)
     setTimeout(injectBadges,50);
     setTimeout(injectBadges,200);
     setTimeout(injectBadges,500);
    }
   }).catch(function(){});
  }
  return p;
 };
}

// MutationObserver als Backup
var _obsBox=null;
setInterval(function(){
 var box=document.getElementById('wa-items');
 if(!box||box===_obsBox)return;
 _obsBox=box;
 var obs=new MutationObserver(function(){
  if(window.__feedPostsCache) setTimeout(injectBadges,30);
 });
 obs.observe(box,{childList:true});
},500);

function injectBadges(){
 var box=document.getElementById('wa-items');
 if(!box||!window.__feedPostsCache)return;

 box.querySelectorAll('.wa-it[data-id^="fp-"]').forEach(function(el){
  if(el.querySelector('.wa-comment-count'))return;
  var postId=el.dataset.id.replace('fp-','');
  var count=getCommentCount(postId);
  if(count>0){
   var row=el.querySelector('.wa-it-row:last-child');
   if(!row) row=el.querySelector('.wa-it-info');
   if(row){
    var badge=document.createElement('span');
    badge.className='wa-comment-count';
    badge.innerHTML='&#128172;\u00a0'+count;
    row.appendChild(badge);
   }
  }
 });
}

function getCommentCount(postId){
 try{
  if(window.__feedPostsCache){
   var p=window.__feedPostsCache.find(function(x){return ''+x.id===''+postId;});
   if(p) return parseInt(p.comments_count||0);
  }
 }catch(e){}
 return 0;
}

})();
