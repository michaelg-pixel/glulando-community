/**
 * member-wa-feed-loadmore.js v2.0
 * "Mehr laden" im Aktuelles-Tab — direkt per MutationObserver, kein fragiles setInterval
 */
(function(){
'use strict';

var _page=1, _hasMore=true, _loading=false;

// Watch for #wa-items changes — when feed items appear, add button
var _obs=null;
function startWatching(){
 if(_obs)return;
 var target=document.getElementById('wa-items');
 if(!target)return;
 _obs=new MutationObserver(function(){
  setTimeout(tryAddButton,100);
 });
 _obs.observe(target,{childList:true});
}

function isFeedActive(){
 var r=document.querySelector('.wa-rb[data-s="feed"].active');
 var m=document.querySelector('.wa-mob-tabs button[data-s="feed"].active');
 return !!(r||m);
}

function tryAddButton(){
 if(!isFeedActive())return;
 var box=document.getElementById('wa-items');
 if(!box)return;
 // Reset if section was switched (no button present but items exist)
 var btn=document.getElementById('wlm-btn');
 var items=box.querySelectorAll('.wa-it');
 if(items.length<5)return;
 if(btn)return; // already there

 _page=1;_hasMore=true;_loading=false;
 var el=document.createElement('div');
 el.id='wlm-btn';
 el.style.cssText='text-align:center;padding:16px 12px;cursor:pointer;color:#00a884;font-weight:600;font-size:14px;margin-top:2px';
 el.textContent='\u2193 Mehr laden';
 el.addEventListener('click',loadMore);
 box.appendChild(el);
}

async function loadMore(){
 if(_loading||!_hasMore)return;
 var btn=document.getElementById('wlm-btn');
 if(!btn)return;
 _loading=true;
 btn.textContent='Laden...';btn.style.opacity='.5';
 _page++;
 try{
  var r=await API.get('/feed?page='+_page+'&limit=30');
  var posts=(r&&(r.posts||r.data&&r.data.posts))||[];
  if(!posts.length){
   _hasMore=false;
   btn.textContent='\u2713 Alle geladen';
   btn.style.cursor='default';_loading=false;return;
  }
  var box=document.getElementById('wa-items');
  if(!box){_loading=false;return;}
  var exist={};box.querySelectorAll('[data-id]').forEach(function(e){exist[e.dataset.id]=1;});

  posts.forEach(function(p){
   var key='fp-'+p.id;
   if(exist[key])return;
   var name=(p.author&&p.author.name)||'Mitglied';
   var av=(p.author&&p.author.avatar)||null;
   var aid=(p.author&&p.author.id)||null;
   var ini=(name[0]||'?').toUpperCase();
   var d=document.createElement('div');
   d.className='wa-it';d.dataset.id=key;
   if(aid)d.dataset.author=''+aid;
   d.innerHTML='<div class="wa-it-av">'+(av?'<img src="'+H.esc(av)+'">':ini)+'</div><div class="wa-it-info"><div class="wa-it-row"><span class="wa-it-name">'+H.esc(name)+'</span><span class="wa-it-time">'+H.ago(p.created_at)+'</span></div><div class="wa-it-row"><span class="wa-it-msg">'+H.esc(H.truncate(p.content,50))+'</span></div></div>';
   d.onclick=function(){
    if(typeof WaContent!=='undefined'){
     WaContent.open({id:key,type:'feed',name:name,raw:p});
     document.getElementById('wa-shell')?.classList.add('wa-show-ct');
    }
   };
   box.insertBefore(d,btn);
  });

  var tp=r.pagination?r.pagination.total_pages:1;
  if(_page>=tp){_hasMore=false;btn.textContent='\u2713 Alle geladen';btn.style.cursor='default';}
  else{btn.textContent='\u2193 Mehr laden';btn.style.opacity='1';}
 }catch(e){
  btn.textContent='\u2193 Mehr laden';btn.style.opacity='1';_page--;
 }
 _loading=false;
}

// Init: poll for #wa-items to exist, then attach observer
var _poll=setInterval(function(){
 if(location.pathname!=='/dashboard')return;
 if(!document.getElementById('wa-items'))return;
 startWatching();
 // Also try immediately in case feed is already loaded
 setTimeout(tryAddButton,500);
 clearInterval(_poll);
},300);

// Re-init on SPA navigation
var _lastPath='';
setInterval(function(){
 var p=location.pathname;
 if(p===_lastPath)return;
 _lastPath=p;
 if(p==='/dashboard'){_obs=null;_poll=setInterval(function(){if(!document.getElementById('wa-items'))return;startWatching();setTimeout(tryAddButton,500);clearInterval(_poll);},300);}
},500);

// Also trigger on tab clicks (belt and suspenders)
document.addEventListener('click',function(e){
 var btn=e.target.closest('[data-s="feed"]');
 if(!btn)return;
 // Remove old button so it gets re-added fresh
 var old=document.getElementById('wlm-btn');
 if(old)old.remove();
 setTimeout(tryAddButton,600);
},true);

})();
