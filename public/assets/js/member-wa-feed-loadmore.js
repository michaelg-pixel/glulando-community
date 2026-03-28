/**
 * member-wa-feed-loadmore.js v1.1
 * "Mehr laden" Button im Aktuelles-Tab — laedt weitere Posts per Pagination
 * Matched initial limit=30 aus member-dashboard-wa.js
 */
(function(){
'use strict';

var _page=1, _hasMore=true, _loading=false, _btnAdded=false;

// Reset on section switch
var _iv=setInterval(function(){
 if(typeof WaDash==='undefined')return;
 if(WaDash._loadMoreV11)return;
 WaDash._loadMoreV11=true;
 clearInterval(_iv);
 var _orig=WaDash.switchSection;
 WaDash.switchSection=function(s,init){
  if(s==='feed'){_page=1;_hasMore=true;_loading=false;_btnAdded=false;}
  _orig.call(WaDash,s,init);
 };
},200);

function isFeedTab(){
 return !!(document.querySelector('.wa-rb[data-s="feed"].active')||
           document.querySelector('.wa-mob-tabs button[data-s="feed"].active'));
}

setInterval(function(){
 if(location.pathname!=='/dashboard'||!isFeedTab()||_btnAdded||!_hasMore)return;
 var box=document.getElementById('wa-items');
 if(!box)return;
 var items=box.querySelectorAll('.wa-it');
 if(items.length<5)return; // wait for initial load

 _btnAdded=true;
 var btn=document.createElement('div');
 btn.id='wa-loadmore-btn';
 btn.style.cssText='text-align:center;padding:14px 0;cursor:pointer;color:#00a884;font-weight:600;font-size:14px;border-top:1px solid #e5e7eb;margin-top:4px';
 btn.innerHTML='\u2193 Mehr laden';

 btn.addEventListener('click',async function(){
  if(_loading||!_hasMore)return;
  _loading=true;
  btn.innerHTML='Laden...';btn.style.opacity='.5';
  _page++;
  try{
   var r=await API.get('/feed?page='+_page+'&limit=30');
   var posts=(r&&r.posts)||[];
   if(!posts.length){
    _hasMore=false;
    btn.innerHTML='\u2713 Alle Posts geladen';
    btn.style.cursor='default';btn.style.opacity='.4';
    _loading=false;return;
   }
   // Check existing IDs to avoid duplicates
   var existIds={};box.querySelectorAll('.wa-it[data-id]').forEach(function(el){existIds[el.dataset.id]=true;});

   posts.forEach(function(p){
    var key='fp-'+p.id;
    if(existIds[key])return;
    var name=(p.author&&p.author.name)||'Mitglied';
    var avatar=(p.author&&p.author.avatar)||null;
    var authorId=(p.author&&p.author.id)||null;
    var ini=(name||'?')[0].toUpperCase();
    var el=document.createElement('div');
    el.className='wa-it';
    el.dataset.id=key;
    if(authorId)el.dataset.author=''+authorId;
    el.innerHTML='<div class="wa-it-av">'+(avatar?'<img src="'+H.esc(avatar)+'">':ini)+'</div>'+
     '<div class="wa-it-info"><div class="wa-it-row"><span class="wa-it-name">'+H.esc(name)+'</span>'+
     '<span class="wa-it-time">'+H.ago(p.created_at)+'</span></div>'+
     '<div class="wa-it-row"><span class="wa-it-msg">'+H.esc(H.truncate(p.content,50))+'</span></div></div>';
    el.addEventListener('click',function(){
     if(typeof WaContent!=='undefined'){
      WaContent.open({id:key,type:'feed',name:name,raw:p});
      document.getElementById('wa-shell')?.classList.add('wa-show-ct');
     }
    });
    box.insertBefore(el,btn);
   });

   // More pages?
   var tp=(r.pagination&&r.pagination.total_pages)||1;
   if(_page>=tp){
    _hasMore=false;
    btn.innerHTML='\u2713 Alle Posts geladen';
    btn.style.cursor='default';btn.style.opacity='.4';
   }else{
    btn.innerHTML='\u2193 Mehr laden';btn.style.opacity='1';
   }
  }catch(e){
   btn.innerHTML='\u2193 Mehr laden';btn.style.opacity='1';
   _page--; // retry same page
  }
  _loading=false;
 });
 box.appendChild(btn);
},800);

})();
