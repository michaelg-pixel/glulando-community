/**
 * member-wa-feed-detail.js v1.2
 * v1.2: KI-Badge direkt im Render bei is_ai_reply=1 (kein Polling-Patch noetig)
 * v1.1: FIX — Kommentare laden via /posts/{id} statt /posts/{id}/comments
 *       + verschachtelte Antworten (parent_id) + Antwort-Button
 */
(function(){
'use strict';

var REACT_MAP={like:'&#128077;',love:'&#10084;&#65039;',fire:'&#128293;',clap:'&#128079;',wow:'&#128562;',sad:'&#128532;'};

function renderReactions(p){
 var rc=p.reaction_counts||{},myR=p.my_reaction;
 return Object.entries(REACT_MAP).map(function(e){
  var k=e[0],v=e[1],c=rc[k]||0,active=myR===k;
  return '<button class="wfd-react-btn" data-type="'+k+'" style="display:inline-flex;align-items:center;gap:4px;padding:4px 10px;border-radius:16px;border:1px solid '+(active?'#00a884':'#e5e7eb')+';background:'+(active?'rgba(0,168,132,.1)':'#f9fafb')+';cursor:pointer;font-size:13px;font-family:inherit;transition:all .15s">'+v+(c?' <span style="font-size:11px;font-weight:700;color:#374151">'+c+'</span>':'')+'</button>';
 }).join('');
}

function bindReactions(postId,p){
 var box=document.getElementById('wfd-reactions');if(!box)return;
 box.querySelectorAll('.wfd-react-btn').forEach(function(btn){
  btn.addEventListener('click',async function(){
   try{
    await API.post('/posts/'+postId+'/react',{type:btn.dataset.type});
    var r2=await API.get('/posts/'+postId);
    if(r2?.post&&box.isConnected){box.innerHTML=renderReactions(r2.post);bindReactions(postId,r2.post);}
   }catch(e){}
  });
 });
}

/* v1.2: KI-Badge inline (statisch, ohne Polling) */
function aiBadgeHtml(){
 return ' <span class="wfd-ai-ki-badge" title="Diese Antwort wurde durch KI erstellt" style="display:inline-flex;align-items:center;font-size:9px;font-weight:700;color:#8b5cf6;background:rgba(139,92,246,.12);padding:1px 6px;border-radius:4px;margin-left:4px;letter-spacing:.3px;vertical-align:middle">\uD83E\uDD16 KI</span>';
}

function renderSingleComment(c,isReply){
 var isCoach=c.author?.role==='admin'||c.author?.role==='superadmin';
 var isAi=!!c.is_ai_reply;
 var avBg=isCoach?'#00a884':'#6366f1';
 var avInit=(c.author?.name||'?')[0].toUpperCase();
 var avHtml=c.author?.avatar?'<img src="'+H.esc(c.author.avatar)+'" style="width:'+(isReply?'26':'30')+'px;height:'+(isReply?'26':'30')+'px;border-radius:50%;object-fit:cover">':avInit;
 var ml=isReply?'margin-left:36px;':'';
 var coachBadge=isCoach?' <span style="font-size:9px;background:rgba(0,168,132,.15);color:#00a884;padding:1px 5px;border-radius:3px">Coach</span>':'';
 var kiBadge=isAi?aiBadgeHtml():'';
 return '<div style="display:flex;gap:8px;margin-bottom:10px;'+ml+'" data-cid="'+c.id+'"'+(isAi?' data-ai-ki-done="1"':'')+'>'+
  '<div style="width:'+(isReply?'26':'30')+'px;height:'+(isReply?'26':'30')+'px;border-radius:50%;background:'+avBg+';color:#fff;display:flex;align-items:center;justify-content:center;font-size:'+(isReply?'10':'12')+'px;font-weight:700;flex-shrink:0">'+avHtml+'</div>'+
  '<div style="flex:1;background:#f0f2f5;border-radius:0 10px 10px 10px;padding:8px 12px">'+
   '<div style="font-size:12px;font-weight:700;color:#374151;margin-bottom:2px">'+H.esc(c.author?.name||'?')+coachBadge+kiBadge+'</div>'+
   '<div style="font-size:13px;line-height:1.5;white-space:pre-wrap;word-break:break-word">'+H.esc(c.content||'')+'</div>'+
   '<div style="display:flex;align-items:center;gap:12px;margin-top:4px">'+
    '<span style="font-size:10px;color:#8696a0">'+H.ago(c.created_at)+'</span>'+
    (!isReply?'<button class="wfd-reply-btn" data-cid="'+c.id+'" data-name="'+H.esc(c.author?.name||'')+'" style="font-size:10px;color:#00a884;background:none;border:none;cursor:pointer;font-weight:600;padding:0">\u21a9 Antworten</button>':'')+'</div>'+
  '</div></div>';
}

async function loadComments(postId){
 var box=document.getElementById('wfd-comments');if(!box)return;
 try{
  var r=await API.get('/posts/'+postId);
  var comments=r?.comments||[];
  if(!comments.length){
   box.innerHTML='<div style="text-align:center;padding:20px;opacity:.4;font-size:13px">Noch keine Kommentare. Sei der Erste!</div>';
   return;
  }
  var topLevel=comments.filter(function(c){return !c.parent_id;});
  var replies=comments.filter(function(c){return !!c.parent_id;});
  var html='';
  topLevel.forEach(function(c){
   html+=renderSingleComment(c,false);
   replies.filter(function(r){return r.parent_id===c.id;}).forEach(function(r){
    html+=renderSingleComment(r,true);
   });
  });
  var usedIds=topLevel.map(function(c){return c.id;});
  replies.filter(function(r){return !usedIds.includes(r.parent_id)&&!topLevel.find(function(t){return t.id===r.parent_id;});}).forEach(function(r){
   html+=renderSingleComment(r,false);
  });
  box.innerHTML=html;

  box.querySelectorAll('.wfd-reply-btn').forEach(function(btn){
   btn.addEventListener('click',function(){
    var input=document.getElementById('wfd-input');
    if(input){
     input.value='@'+btn.dataset.name+' ';
     input.focus();
     input.dataset.parentId=btn.dataset.cid;
    }
   });
  });
 }catch(e){
  box.innerHTML='<div style="text-align:center;padding:20px;opacity:.4;font-size:13px">Fehler beim Laden</div>';
 }
}

function openFeedPost(item){
 var ct=document.getElementById('wa-ct');if(!ct||!item)return;
 var w=document.getElementById('wa-welcome');if(w)w.style.display='none';
 var p=item.raw;if(!p)return;
 var aRole=p.author?.role||'member';
 var isCoach=aRole==='admin'||aRole==='superadmin';
 var avBg=isCoach?'#00a884':'#6366f1';
 var avInit=(p.author?.name||item.name||'?')[0].toUpperCase();
 var avHtml=p.author?.avatar?'<img src="'+H.esc(p.author.avatar)+'" style="width:40px;height:40px;border-radius:50%;object-fit:cover">':avInit;
 var aName=H.esc(p.author?.name||item.name||'Mitglied');
 var mediaHtml='';
 if(p.media_url){
  if(p.media_type==='video'){
   mediaHtml='<div style="margin-bottom:12px;border-radius:10px;overflow:hidden"><video src="'+H.esc(p.media_url)+'" controls style="width:100%;max-height:320px;display:block;border-radius:10px"></video></div>';
  }else{
   mediaHtml='<div style="margin-bottom:12px;border-radius:10px;overflow:hidden"><img src="'+H.esc(p.media_url)+'" id="wfd-img" style="width:100%;max-height:320px;object-fit:cover;border-radius:10px;cursor:zoom-in;display:block"></div>';
  }
 }
 if(!mediaHtml&&p.image_url){
  mediaHtml='<div style="margin-bottom:12px;border-radius:10px;overflow:hidden"><img src="'+H.esc(p.image_url)+'" id="wfd-img" style="width:100%;max-height:320px;object-fit:cover;border-radius:10px;cursor:zoom-in;display:block"></div>';
 }

 ct.innerHTML=
  '<div class="wa-ct-head">'+
   '<button class="wa-back" id="wa-back-btn">&#8592;</button>'+
   '<div class="wa-ct-head-av" style="background:'+avBg+'">'+avHtml+'</div>'+
   '<div class="wa-ct-head-info">'+
    '<div class="wa-ct-head-name">'+aName+(isCoach?' <span style="font-size:10px;background:rgba(0,168,132,.15);color:#00a884;padding:1px 6px;border-radius:4px;font-weight:600;vertical-align:middle">Coach</span>':'')+'</div>'+
    '<div class="wa-ct-head-sub">'+H.ago(p.created_at)+'</div>'+
   '</div>'+
   '<button id="wfd-bm-btn" style="background:none;border:none;cursor:pointer;font-size:18px;padding:8px;color:'+(p.bookmarked_by_me?'#00a884':'#8696a0')+'" title="Merken">'+(p.bookmarked_by_me?'&#128278;':'&#127991;')+'</button>'+
  '</div>'+
  '<div class="wa-ct-body" id="wfd-body" style="padding:16px;overflow-y:auto;flex:1">'+
   '<div style="font-size:15px;line-height:1.65;white-space:pre-wrap;word-break:break-word;margin-bottom:12px">'+
    (typeof renderContent==='function'?renderContent(p.content||'',aRole):H.esc(p.content||''))+
   '</div>'+
   mediaHtml+
   '<div id="wfd-reactions" style="display:flex;gap:6px;flex-wrap:wrap;padding:10px 0;border-top:1px solid #e5e7eb;border-bottom:1px solid #e5e7eb;margin-bottom:14px">'+
    renderReactions(p)+
   '</div>'+
   '<div style="font-size:14px;font-weight:700;margin-bottom:10px;color:#374151">&#128172; Kommentare <span id="wfd-cc" style="font-weight:400;color:#8696a0;font-size:12px">'+(p.comments_count?'('+p.comments_count+')':'')+'</span></div>'+
   '<div id="wfd-comments"><div style="text-align:center;padding:20px;opacity:.4">Lade...</div></div>'+
  '</div>'+
  '<div style="padding:10px 12px;border-top:1px solid #e5e7eb;display:flex;gap:8px;background:#fff;flex-shrink:0">'+
   '<input id="wfd-input" placeholder="Kommentar schreiben..." style="flex:1;border:1px solid #e5e7eb;border-radius:20px;padding:8px 14px;font-size:13px;outline:none;font-family:inherit;transition:border .15s" onfocus="this.style.borderColor=\'#00a884\'" onblur="this.style.borderColor=\'#e5e7eb\'">'+
   '<button id="wfd-send" style="background:#00a884;color:#fff;border:none;border-radius:20px;padding:8px 16px;cursor:pointer;font-size:13px;font-family:inherit;font-weight:600;white-space:nowrap">Senden</button>'+
  '</div>';

 document.getElementById('wa-back-btn')?.addEventListener('click',function(){
  document.getElementById('wa-shell')?.classList.remove('wa-show-ct');
 });

 document.getElementById('wfd-bm-btn')?.addEventListener('click',async function(){
  var btn=this;btn.disabled=true;
  try{
   var r=await API.post('/posts/'+p.id+'/bookmark');
   if(r!=null){var bm=r.bookmarked;btn.innerHTML=bm?'&#128278;':'&#127991;';btn.style.color=bm?'#00a884':'#8696a0';p.bookmarked_by_me=bm;}
  }catch(e){}btn.disabled=false;
 });

 document.getElementById('wfd-img')?.addEventListener('click',function(){
  var ov=document.createElement('div');
  ov.style.cssText='position:fixed;inset:0;background:rgba(0,0,0,.85);display:flex;align-items:center;justify-content:center;z-index:9999;cursor:zoom-out;padding:16px';
  ov.innerHTML='<img src="'+this.src+'" style="max-width:95%;max-height:90vh;border-radius:8px;object-fit:contain">';
  ov.onclick=function(){ov.remove();};
  document.body.appendChild(ov);
 });

 bindReactions(p.id,p);
 loadComments(p.id);

 var cinput=document.getElementById('wfd-input');
 var csend=document.getElementById('wfd-send');
 function doComment(){
  var val=cinput?cinput.value.trim():'';if(!val)return;
  var parentId=cinput.dataset.parentId||null;
  csend.disabled=true;csend.textContent='...';
  var body={content:val};
  if(parentId) body.parent_id=parseInt(parentId);
  API.post('/posts/'+p.id+'/comments',body).then(function(r){
   if(r){cinput.value='';delete cinput.dataset.parentId;loadComments(p.id);
    var cc=document.getElementById('wfd-cc');
    if(cc){var n=parseInt(cc.textContent.replace(/\D/g,''))||0;cc.textContent='('+(n+1)+')';}
   }
   csend.disabled=false;csend.textContent='Senden';
  }).catch(function(){csend.disabled=false;csend.textContent='Senden';});
 }
 cinput?.addEventListener('keydown',function(e){if(e.key==='Enter'&&!e.shiftKey){e.preventDefault();doComment();}});
 csend?.addEventListener('click',doComment);
}

var _tries=0,_iv=setInterval(function(){
 _tries++;if(_tries>120){clearInterval(_iv);return;}
 if(typeof WaContent==='undefined')return;
 if(WaContent._feedDetailPatched){clearInterval(_iv);return;}
 WaContent._feedDetailPatched=true;
 var _orig=WaContent.open;
 WaContent.open=function(item){
  if(item&&item.type==='feed'){openFeedPost(item);return;}
  _orig.call(WaContent,item);
 };
 clearInterval(_iv);
},250);

})();
