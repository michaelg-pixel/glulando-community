/**
 * member-wa-feed-loadmore.js v1.0
 * Patch: Feed in "Aktuelles" ladet mehr Posts + "Mehr laden" Button
 * Overrides loadSection('feed') behavior for higher limit + pagination
 */
(function(){
'use strict';

var _feedPage=1, _feedHasMore=true;

// Override the feed loading to support pagination
var _iv=setInterval(function(){
 if(typeof WaDash==='undefined')return;
 if(WaDash._feedLoadMorePatched)return;
 WaDash._feedLoadMorePatched=true;
 clearInterval(_iv);

 // Patch switchSection to reset pagination on feed switch
 var _origSwitch=WaDash.switchSection;
 WaDash.switchSection=function(s,isInit){
  if(s==='feed'){_feedPage=1;_feedHasMore=true;}
  _origSwitch.call(WaDash,s,isInit);
 };
},200);

// Watch for feed items container and add "load more" when needed
setInterval(function(){
 if(location.pathname!=='/dashboard')return;
 var isFeed=!!(document.querySelector('.wa-rb[data-s="feed"].active')||document.querySelector('.wa-mob-tabs button[data-s="feed"].active'));
 if(!isFeed)return;

 var box=document.getElementById('wa-items');
 if(!box||box.querySelector('#wa-loadmore-btn'))return;
 if(!_feedHasMore)return;

 // Only add button if there are already items (first load done)
 var items=box.querySelectorAll('.wa-it');
 if(items.length<20)return; // less than limit = no more pages

 var btn=document.createElement('div');
 btn.id='wa-loadmore-btn';
 btn.style.cssText='text-align:center;padding:12px;cursor:pointer;color:#00a884;font-weight:600;font-size:14px';
 btn.innerHTML='&#8595; Mehr laden';
 btn.addEventListener('click',async function(){
  btn.innerHTML='Laden...';btn.style.opacity='.5';
  _feedPage++;
  try{
   var r=await API.get('/feed?page='+_feedPage+'&limit=20');
   var posts=r?.posts||[];
   if(!posts.length||_feedPage>=(r?.pagination?.total_pages||1)){
    _feedHasMore=false;btn.innerHTML='Alle geladen';btn.style.cursor='default';
    return;
   }
   posts.forEach(function(p){
    var name=(p.author&&p.author.name)||'Mitglied';
    var avatar=(p.author&&p.author.avatar)||null;
    var authorId=(p.author&&p.author.id)||null;
    var extra=authorId?' data-author="'+authorId+'"':'';
    var el=document.createElement('div');
    el.className='wa-it';
    el.dataset.id='fp-'+p.id;
    if(authorId)el.dataset.author=authorId;
    var ini=(name||'?')[0].toUpperCase();
    el.innerHTML='<div class="wa-it-av">'+(avatar?'<img src="'+H.esc(avatar)+'">':ini)+'</div>'+
     '<div class="wa-it-info"><div class="wa-it-row"><span class="wa-it-name">'+H.esc(name)+'</span>'+
     '<span class="wa-it-time">'+H.ago(p.created_at)+'</span></div>'+
     '<div class="wa-it-row"><span class="wa-it-msg">'+H.esc(H.truncate(p.content,50))+'</span></div></div>';
    el.addEventListener('click',function(){
     if(typeof WaContent!=='undefined'){
      WaContent.open({id:'fp-'+p.id,type:'feed',name:name,raw:p});
      document.getElementById('wa-shell')?.classList.add('wa-show-ct');
     }
    });
    box.insertBefore(el,btn);
   });
   btn.innerHTML='&#8595; Mehr laden';btn.style.opacity='1';
  }catch(e){btn.innerHTML='Fehler';btn.style.opacity='1';}
 });
 box.appendChild(btn);
},500);
})();
