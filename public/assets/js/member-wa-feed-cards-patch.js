/**
 * member-wa-feed-cards-patch.js v1.0
 * Ersetzt Chat-Bubbles im Dashboard mit Card-Feed fuer Communities
 * Abhaengig von: member-wa-chat-patch.js, community-helpers.js
 */
(function(){
'use strict';
var CSS_ID='wfc-css';

function injectCSS(){
 if(document.getElementById(CSS_ID))return;
 var s=document.createElement('style');s.id=CSS_ID;
 s.textContent=`
.wfc-scroll{overflow-y:auto;padding:12px;display:flex;flex-direction:column;gap:10px;height:100%}
.wfc-compose{display:flex;align-items:center;gap:8px;padding:10px 12px;background:var(--bg-card,#fff);border-radius:10px;border:1px solid #e5e7eb;cursor:pointer}
.wfc-compose-av{width:32px;height:32px;border-radius:50%;background:#00a884;color:#fff;display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:700;flex-shrink:0}
.wfc-compose-av img{width:100%;height:100%;border-radius:50%;object-fit:cover}
.wfc-compose span{flex:1;color:#8696a0;font-size:13px}
.wfc-card{background:var(--bg-card,#fff);border-radius:10px;border:1px solid #e5e7eb;overflow:hidden}
.wfc-card:hover{box-shadow:0 1px 6px rgba(0,0,0,.06)}
.wfc-head{padding:10px 12px 0;display:flex;align-items:center;gap:8px}
.wfc-av{width:36px;height:36px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:14px;flex-shrink:0;color:#fff}
.wfc-av img{width:100%;height:100%;border-radius:50%;object-fit:cover}
.wfc-name{font-weight:700;font-size:13px;display:flex;align-items:center;gap:4px}
.wfc-badge{font-size:9px;font-weight:700;color:#00a884;background:rgba(0,168,132,.1);padding:1px 5px;border-radius:3px}
.wfc-time{font-size:11px;color:#8696a0}
.wfc-pin{font-size:9px;background:rgba(245,158,11,.1);color:#f59e0b;padding:1px 5px;border-radius:3px;font-weight:600}
.wfc-body{padding:8px 12px 0;font-size:13px;line-height:1.5;word-break:break-word;white-space:pre-wrap}
.wfc-media{margin:8px 8px 0}
.wfc-media img,.wfc-media video{width:100%;border-radius:8px;max-height:280px;object-fit:cover;display:block;cursor:zoom-in}
.wfc-stats{padding:4px 12px 0;display:flex;justify-content:space-between;font-size:11px;color:#8696a0}
.wfc-actions{display:flex;border-top:1px solid #e5e7eb;margin:6px 12px 0}
.wfc-actions button{flex:1;padding:8px 0;background:none;border:none;cursor:pointer;font-size:12px;color:#8696a0;font-family:inherit;transition:color .15s}
.wfc-actions button:hover,.wfc-actions button.active{color:#00a884}
.wfc-comments{border-top:1px solid #e5e7eb;padding:10px 12px;background:#f0f2f5}
.wfc-menu{display:flex;gap:2px}
.wfc-menu button{background:none;border:none;cursor:pointer;padding:2px;color:#8696a0;font-size:14px;line-height:1}
.wfc-empty{text-align:center;padding:40px 20px;opacity:.4}
.wfc-composer-full{background:var(--bg-card,#fff);border-radius:10px;border:1px solid #e5e7eb;padding:12px;display:none}
.wfc-composer-full textarea{width:100%;border:1px solid #e5e7eb;border-radius:8px;padding:8px 10px;font-size:13px;resize:vertical;min-height:60px;font-family:inherit}
`;
 document.head.appendChild(s);
}

function patchWaContent(){
 if(typeof WaContent==='undefined')return false;
 /* Warte bis chat-patch fertig ist */
 if(!WaContent._chatPatched)return false;
 if(WaContent._cardPatched)return true;
 WaContent._cardPatched=true;

 var _prev=WaContent.open;
 WaContent.open=function(item){
  WaContent._lastItem=item;
  if(item&&item.type==='community'){
   openCardFeed(item);
   return;
  }
  _prev.call(WaContent,item);
 };

 var _prevReload=WaContent.reloadCurrent;
 WaContent.reloadCurrent=function(){
  var ctx=WaContent._lastItem;
  if(ctx&&ctx.type==='community'){loadCards();return;}
  if(_prevReload)_prevReload.call(WaContent);
 };
 return true;
}

function openCardFeed(item){
 injectCSS();
 var ct=document.getElementById('wa-ct');if(!ct)return;
 var c=item.raw,col=c.primary_color||'#00a884';
 var avC=c.logo_url?'<img src="'+H.esc(c.logo_url)+'" style="width:40px;height:40px;border-radius:14px;object-fit:cover">':'<span style="color:'+col+';font-weight:700;font-size:18px">'+(c.name||'?')[0].toUpperCase()+'</span>';
 var w=document.getElementById('wa-welcome');if(w)w.style.display='none';

 var u=State.user,ini=(typeof H!=='undefined'&&H.initials)?H.initials(u):(u?.name||'?')[0].toUpperCase();
 var uAv=u?.avatar_url?'<img src="'+H.esc(u.avatar_url)+'">':ini;

 ct.innerHTML='<div class="wa-ct-head"><button class="wa-back" id="wa-back-btn">&#8592;</button><div class="wa-ct-head-av" style="border-radius:14px;background:'+col+'18">'+avC+'</div><div class="wa-ct-head-info"><div class="wa-ct-head-name">'+H.esc(c.name)+'</div><div class="wa-ct-head-sub">'+(c.member_count||0)+' Mitglieder</div></div></div>'+
  '<div class="wa-ct-body wfc-scroll" id="wfc-feed" style="padding:10px 12px">'+
   '<div class="wfc-compose" id="wfc-compose-btn"><div class="wfc-compose-av">'+uAv+'</div><span>Teile etwas mit der Community...</span></div>'+
   '<div class="wfc-composer-full" id="wfc-composer"><textarea id="wfc-ta" placeholder="Was beschaeftigt dich?" rows="2"></textarea><div style="display:flex;justify-content:flex-end;gap:6px;margin-top:6px"><button class="btn btn-ghost btn-sm" id="wfc-cancel">Abbrechen</button><button class="btn btn-primary btn-sm" id="wfc-send">Posten</button></div></div>'+
   '<div id="wfc-cards"></div>'+
  '</div>';

 document.getElementById('wa-back-btn')?.addEventListener('click',function(){document.getElementById('wa-shell')?.classList.remove('wa-show-ct');});
 document.getElementById('wfc-compose-btn')?.addEventListener('click',function(){var c=document.getElementById('wfc-composer');c.style.display=c.style.display==='none'?'block':'none';if(c.style.display==='block')document.getElementById('wfc-ta')?.focus();});
 document.getElementById('wfc-cancel')?.addEventListener('click',function(){document.getElementById('wfc-composer').style.display='none';});
 document.getElementById('wfc-send')?.addEventListener('click',async function(){
  var ta=document.getElementById('wfc-ta'),val=ta.value.trim();if(!val)return;
  var btn=document.getElementById('wfc-send');btn.disabled=true;btn.textContent='...';
  var res=await API.post('/posts',{content:val});
  if(res){Toast.success('Gepostet!');ta.value='';document.getElementById('wfc-composer').style.display='none';loadCards();}
  btn.disabled=false;btn.textContent='Posten';
 });

 loadCards();
}

async function loadCards(){
 var box=document.getElementById('wfc-cards');if(!box)return;
 box.innerHTML='<div class="wfc-empty">Lade...</div>';
 try{
  var r=await API.get('/feed?limit=30');
  var posts=r?.posts||[];
  if(!posts.length){box.innerHTML='<div class="wfc-empty"><div style="font-size:32px;margin-bottom:6px">&#128221;</div>Noch keine Beitraege</div>';return;}
  box.innerHTML=posts.map(renderCard).join('');
  bindCardEvents(box);
 }catch(e){box.innerHTML='<div class="wfc-empty">Fehler beim Laden</div>';}
}

function renderCard(p){
 var aInit=(p.author?.name||'?')[0].toUpperCase();
 var aName=H.esc(p.author?.name||'Unbekannt');
 var aRole=p.author?.role||'member';
 var isCoach=aRole==='admin'||aRole==='superadmin';
 var avBg=isCoach?'#00a884':'#6366f1';
 var avHtml=p.author?.avatar?'<img src="'+H.esc(p.author.avatar)+'" loading="lazy">':aInit;
 var badge=isCoach?'<span class="wfc-badge">Coach</span>':'';
 var pin=p.is_pinned?'<span class="wfc-pin">&#128204; Angepinnt</span>':'';
 var media=(typeof renderMedia==='function')?renderMedia(p):'';
 var link=(typeof renderSalespageBadge==='function')?renderSalespageBadge(p):'';
 var rc=p.reaction_counts||{},totalR=Object.values(rc).reduce(function(a,b){return a+b;},0);
 var myR=p.my_reaction;
 var cCount=p.comments_count||0;
 var acts=[];
 if(p.is_mine)acts.push('<button class="delete-post" data-id="'+p.id+'" title="Loeschen">&#128465;</button>');
 acts.push('<button class="bookmark-btn" data-id="'+p.id+'" style="'+(p.bookmarked_by_me?'color:#00a884':'')+'">'+(p.bookmarked_by_me?'&#128278;':'&#127991;')+'</button>');

 var rHtml=(typeof REACTIONS!=='undefined')?Object.entries(REACTIONS).map(function(e){var k=e[0],v=e[1],c=(rc[k]||0),a=myR===k;return '<button class="react-btn'+(a?' active':'')+'" data-id="'+p.id+'" data-type="'+k+'">'+v+(c?' '+c:'')+'</button>';}).join(''):'';

 return '<div class="wfc-card feed-post" data-post-id="'+p.id+'" data-author-id="'+(p.author?.id||'')+'">'+
  '<div class="wfc-head"><div class="wfc-av" style="background:'+avBg+'">'+avHtml+'</div><div style="flex:1;min-width:0"><div class="wfc-name">'+aName+' '+badge+' '+pin+'</div><div class="wfc-time">'+H.ago(p.created_at)+'</div></div><div class="wfc-menu">'+acts.join('')+'</div></div>'+
  '<div class="wfc-body post-content" data-raw="'+H.esc(p.content)+'" data-role="'+aRole+'">'+(typeof renderContent==='function'?renderContent(p.content,aRole):H.esc(p.content||''))+'</div>'+
  (media?'<div class="wfc-media">'+media+'</div>':'')+link+
  '<div class="wfc-stats"><span>'+(totalR>0?rSummary(rc,totalR):'')+'</span><span class="comment-toggle" data-id="'+p.id+'" style="cursor:pointer">'+cCount+' Kommentar'+(cCount!==1?'e':'')+'</span></div>'+
  '<div class="wfc-actions">'+rHtml+'<button class="comment-toggle" data-id="'+p.id+'">&#128172; Kommentar</button></div>'+
  '<div class="wfc-comments comments-section" id="comments-'+p.id+'" style="display:none"></div>'+
 '</div>';
}

function rSummary(rc,total){
 if(typeof REACTIONS==='undefined')return total;
 var top=Object.entries(rc).filter(function(e){return e[1]>0;}).sort(function(a,b){return b[1]-a[1];}).slice(0,3).map(function(e){return REACTIONS[e[0]]||'';}).join('');
 return top+' '+total;
}

function bindCardEvents(container){
 if(typeof bindSharedPostEvents==='function'){
  bindSharedPostEvents(container,loadCards,false);
 }
 container.querySelectorAll('.comment-toggle').forEach(function(b){
  b.addEventListener('click',async function(){
   var id=b.dataset.id,sec=document.getElementById('comments-'+id);
   if(!sec)return;
   if(sec.style.display!=='none'){sec.style.display='none';return;}
   sec.style.display='block';
   if(typeof loadAndRenderComments==='function')await loadAndRenderComments(id,sec,false);
  });
 });
 container.querySelectorAll('.wfc-media img').forEach(function(img){
  img.addEventListener('click',function(){
   var ov=document.createElement('div');
   ov.style.cssText='position:fixed;inset:0;background:rgba(0,0,0,.85);display:flex;align-items:center;justify-content:center;z-index:9999;cursor:zoom-out;padding:16px';
   ov.innerHTML='<img src="'+img.src+'" style="max-width:95%;max-height:90vh;border-radius:8px;object-fit:contain">';
   ov.onclick=function(){ov.remove();};
   document.body.appendChild(ov);
  });
 });
}

var _tries=0;
var _iv=setInterval(function(){
 _tries++;if(_tries>120){clearInterval(_iv);return;}
 if(patchWaContent())clearInterval(_iv);
},250);
})();
