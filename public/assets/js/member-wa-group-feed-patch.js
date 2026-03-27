/**
 * member-wa-group-feed-patch.js v1.0
 * Injiziert Tab-Leiste (Chat | Feed) in WA-Desktop-Layout fuer Gruppen-Rooms
 * Patcht WaContent.open + member-wa-chat-patch reloadChat
 */
(function(){
var _patched=false;

function tryPatch(){
 if(_patched) return true;
 if(typeof WaContent==='undefined'||!WaContent._chatPatched) return false;
 _patched=true;

 var _prevOpen=WaContent.open;
 WaContent.open=function(item){
  // Nur Gruppen-Rooms bekommen Tabs
  if(!item||item.type!=='room'){return _prevOpen.call(WaContent,item);}
  WaContent._lastItem=item;
  var ct=document.getElementById('wa-ct');if(!ct)return _prevOpen.call(WaContent,item);
  var w=document.getElementById('wa-welcome');if(w)w.style.display='none';

  var raw=item.raw||{};
  var name=H.esc(item.name||raw.name||'Gruppe');
  var sub=(raw.member_count||'')+' Mitglieder';

  ct.innerHTML=
   '<div class="wa-ct-head">'+
    '<button class="wa-back" id="wa-back-btn">&#8592;</button>'+
    '<div class="wa-ct-head-av">'+(item.ico||'&#128101;')+'</div>'+
    '<div class="wa-ct-head-info"><div class="wa-ct-head-name">'+name+'</div><div class="wa-ct-head-sub">'+sub+'</div></div>'+
   '</div>'+
   '<div class="wgf-tabs">'+
    '<button class="wgf-tab wgf-active" data-t="chat">Chat</button>'+
    '<button class="wgf-tab" data-t="feed">Feed</button>'+
   '</div>'+
   '<div id="wgf-panel" style="flex:1;display:flex;flex-direction:column;overflow:hidden;">'+
    '<div id="wgf-chat" style="flex:1;display:flex;flex-direction:column;">'+
     '<div class="wa-ct-body" id="wa-msgs"><div class="wa-empty">Lade...</div></div>'+
     '<div class="wa-ct-foot"><input id="wa-input" placeholder="Nachricht..." autocomplete="off"><button class="wa-send" id="wa-send-btn">&#10148;</button></div>'+
    '</div>'+
    '<div id="wgf-feed" style="display:none;flex:1;overflow-y:auto;padding:12px 16px;"></div>'+
   '</div>';

  injectCSS();
  bindBack();
  bindInput();

  // Chat laden via chat-patch
  if(WaContent.reloadCurrent) setTimeout(function(){ WaContent.reloadCurrent(); },100);

  // Info-Button
  setTimeout(function(){ injectInfoBtn(item); },150);

  // Tab-Switching
  var activeTab='chat';
  ct.querySelectorAll('.wgf-tab').forEach(function(t){
   t.addEventListener('click',function(){
    if(t.dataset.t===activeTab) return;
    activeTab=t.dataset.t;
    ct.querySelectorAll('.wgf-tab').forEach(function(x){x.classList.remove('wgf-active');});
    t.classList.add('wgf-active');
    var chatEl=document.getElementById('wgf-chat');
    var feedEl=document.getElementById('wgf-feed');
    if(activeTab==='chat'){
     if(chatEl)chatEl.style.display='flex';
     if(feedEl)feedEl.style.display='none';
    } else {
     if(chatEl)chatEl.style.display='none';
     if(feedEl)feedEl.style.display='block';
     loadGroupFeed(raw.id);
    }
   });
  });
 };

 // reloadCurrent auch patchen
 var _prevReload=WaContent.reloadCurrent;
 WaContent.reloadCurrent=function(){
  var ctx=WaContent._lastItem;
  if(ctx&&ctx.type==='room'){
   reloadRoomChat(ctx);
  } else if(_prevReload){
   _prevReload.call(WaContent);
  }
 };
 return true;
}

function reloadRoomChat(item){
 var raw=item.raw;if(!raw)return;
 setTimeout(async function(){
  var msgs=document.getElementById('wa-msgs');if(!msgs)return;
  try{
   var r=await API.get('/chat-rooms/'+raw.id+'/messages');
   var items=(r?.messages||[]).map(function(m){
    return {id:m.id,content:m.content,user_id:m.sender?.id||m.sender_id,
     sender_name:m.sender?.name||'',sender_avatar:m.sender?.avatar,
     created_at:m.created_at,type:m.message_type||'text',
     file_url:m.media_url,is_mine:m.is_mine};
   });
   if(typeof WaChatRender!=='undefined') WaChatRender.render(msgs,items,{isGroup:true,myId:State.user?.id});
  }catch(e){}
 },200);
}

function bindBack(){
 document.getElementById('wa-back-btn')?.addEventListener('click',function(){
  document.getElementById('wa-shell')?.classList.remove('wa-show-ct');
 });
}
function bindInput(){
 var i=document.getElementById('wa-input'),b=document.getElementById('wa-send-btn');
 if(i)i.addEventListener('keydown',function(e){if(e.key==='Enter'&&!e.shiftKey){e.preventDefault();WaContent.doSend();}});
 if(b)b.addEventListener('click',function(){WaContent.doSend();});
}

function injectInfoBtn(item){
 var head=document.querySelector('.wa-ct-head');
 if(!head||head.dataset.infoBound)return;
 head.dataset.infoBound='1';
 var btn=document.createElement('button');
 btn.className='wa-back';
 btn.style.cssText='margin-left:auto;font-size:20px;padding:4px 8px;flex-shrink:0;color:var(--text-muted,#54656f)';
 btn.innerHTML='&#8942;';btn.title='Gruppeninfo';
 head.appendChild(btn);
 btn.addEventListener('click',async function(e){
  e.stopPropagation();btn.disabled=true;
  try{
   var r=await API.get('/chat-rooms/'+item.raw.id+'/messages?limit=1');
   if(r?.room&&typeof showGroupInfo==='function') showGroupInfo(r.room);
  }catch(ex){}
  btn.disabled=false;
 });
}

// ── Gruppen-Feed laden ──
var _gfPage=1;
async function loadGroupFeed(roomId){
 var el=document.getElementById('wgf-feed');if(!el)return;
 _gfPage=1;
 el.innerHTML=
  '<div class="card mb-3" style="border-radius:12px;"><div class="card-body" style="padding:12px;">'+
   '<textarea class="form-textarea" id="wgf-txt" placeholder="Was gibt es Neues?" rows="2" style="resize:vertical;min-height:60px;"></textarea>'+
   '<div class="flex justify-between items-center mt-2">'+
    '<label class="btn btn-ghost btn-sm" style="cursor:pointer">&#128444;&#65039; Bild<input type="file" id="wgf-img" accept="image/*" style="display:none;"></label>'+
    '<button class="btn btn-primary btn-sm" id="wgf-post">Posten</button>'+
   '</div>'+
   '<div id="wgf-img-prev" style="display:none;margin-top:8px;position:relative;"><img id="wgf-prev-src" style="max-height:150px;border-radius:8px;"><button class="btn btn-ghost btn-sm" id="wgf-rm-img" style="position:absolute;top:2px;right:2px;background:rgba(0,0,0,.6);color:#fff;border-radius:50%;width:24px;height:24px;padding:0;">&#10005;</button></div>'+
  '</div></div>'+
  '<div id="wgf-list"></div>'+
  '<div id="wgf-more" class="flex justify-center mt-2" style="display:none;"><button class="btn btn-ghost btn-sm" id="wgf-load-more">Mehr laden</button></div>';

 var mediaUrl=null;
 document.getElementById('wgf-img')?.addEventListener('change',async function(e){
  var f=e.target.files[0];if(!f)return;
  if(f.size>5*1024*1024){Toast.error('Max 5 MB');return;}
  var fd=new FormData();fd.append('file',f);fd.append('purpose','post');
  Toast.info('Hochladen...');
  try{
   var r=await fetch(API.base+'/upload/image',{method:'POST',headers:{'Authorization':'Bearer '+State.token},credentials:'include',body:fd});
   var d=await r.json();
   if(r.ok&&d.data?.url){mediaUrl=d.data.url;document.getElementById('wgf-prev-src').src=mediaUrl;document.getElementById('wgf-img-prev').style.display='block';}
   else Toast.error('Upload fehlgeschlagen');
  }catch(err){Toast.error('Fehler');}
  e.target.value='';
 });
 document.getElementById('wgf-rm-img')?.addEventListener('click',function(){mediaUrl=null;document.getElementById('wgf-img-prev').style.display='none';});

 document.getElementById('wgf-post')?.addEventListener('click',async function(){
  var txt=document.getElementById('wgf-txt')?.value?.trim();
  if(!txt&&!mediaUrl){Toast.error('Beitrag darf nicht leer sein');return;}
  var btn=this;btn.disabled=true;btn.textContent='Wird gepostet...';
  var body={content:txt};if(mediaUrl){body.media_url=mediaUrl;body.media_type='image';}
  var res=await API.post('/chat-rooms/'+roomId+'/feed',body);
  if(res){Toast.success('Gepostet!');document.getElementById('wgf-txt').value='';mediaUrl=null;document.getElementById('wgf-img-prev').style.display='none';_gfPage=1;await fetchFeed(roomId);}
  btn.disabled=false;btn.textContent='Posten';
 });
 document.getElementById('wgf-load-more')?.addEventListener('click',function(){_gfPage++;fetchFeed(roomId,true);});
 await fetchFeed(roomId);
}

async function fetchFeed(roomId,append){
 var list=document.getElementById('wgf-list');if(!list)return;
 if(!append)list.innerHTML='<div class="card"><div class="card-body skeleton" style="height:80px"></div></div>';
 var data=await API.get('/chat-rooms/'+roomId+'/feed?page='+_gfPage+'&limit=20');
 if(!data?.posts?.length&&!append){
  list.innerHTML='<div style="text-align:center;padding:40px;opacity:.5"><div style="font-size:36px;margin-bottom:8px">&#128221;</div><div>Noch keine Beitraege</div></div>';
  var m=document.getElementById('wgf-more');if(m)m.style.display='none';return;
 }
 var html=(data.posts||[]).map(renderPost).join('');
 if(append)list.insertAdjacentHTML('beforeend',html);else list.innerHTML=html;
 bindFeedEvents(list,roomId);
 var more=document.getElementById('wgf-more');
 if(more)more.style.display=(data.pagination?.page<data.pagination?.total_pages)?'flex':'none';
}

function renderPost(p){
 var i=(p.author?.name||'?')[0].toUpperCase();
 var n=H.esc(p.author?.name||'Unbekannt');
 var badge=p.author?.role==='admin'?' <span style="background:#00a884;color:#fff;font-size:10px;padding:1px 6px;border-radius:8px;">Coach</span>':'';
 var media='';
 if(p.media_url&&p.media_type==='image')media='<div style="margin:8px 0;"><img src="'+H.esc(p.media_url)+'" style="max-width:100%;max-height:300px;border-radius:8px;" loading="lazy"></div>';
 var like=p.liked_by_me?'&#10084;&#65039;':'&#128420;';
 var del=p.is_mine?'<button class="btn btn-ghost btn-sm wgf-del" data-id="'+p.id+'" style="font-size:12px;">&#128465;</button>':'';
 return '<div class="card mb-3" style="border-radius:12px;" data-post-id="'+p.id+'"><div class="card-body" style="padding:12px;">'+
  '<div class="flex items-center gap-3 mb-2">'+
   '<div class="avatar" style="width:36px;height:36px;font-size:14px;flex-shrink:0;">'+i+'</div>'+
   '<div style="flex:1;min-width:0;"><div class="font-semibold" style="font-size:14px;">'+n+badge+'</div><div class="text-sm text-muted">'+H.ago(p.created_at)+'</div></div>'+del+
  '</div>'+
  '<div style="white-space:pre-wrap;word-break:break-word;font-size:14px;">'+H.esc(p.content||'')+'</div>'+media+
  '<div class="flex gap-3 mt-2" style="border-top:1px solid var(--border);padding-top:8px;">'+
   '<button class="btn btn-ghost btn-sm wgf-like" data-id="'+p.id+'" style="font-size:13px;">'+like+' '+(p.likes_count||0)+'</button>'+
   '<button class="btn btn-ghost btn-sm wgf-cmt" data-id="'+p.id+'" style="font-size:13px;">&#128172; '+(p.comments_count||0)+'</button>'+
  '</div>'+
  '<div id="wgf-c-'+p.id+'" style="display:none;margin-top:8px;"></div>'+
 '</div></div>';
}

function bindFeedEvents(container,roomId){
 container.querySelectorAll('.wgf-like').forEach(function(b){
  b.onclick=async function(){await API.post('/posts/'+b.dataset.id+'/like');fetchFeed(roomId);};
 });
 container.querySelectorAll('.wgf-del').forEach(function(b){
  b.onclick=async function(){if(!confirm('Post loeschen?'))return;await API.del('/posts/'+b.dataset.id);Toast.success('Geloescht');fetchFeed(roomId);};
 });
 container.querySelectorAll('.wgf-cmt').forEach(function(b){
  b.onclick=async function(){
   var sec=document.getElementById('wgf-c-'+b.dataset.id);if(!sec)return;
   if(sec.style.display!=='none'){sec.style.display='none';return;}
   sec.style.display='block';sec.innerHTML='<div class="text-sm text-muted">Laden...</div>';
   var d=await API.get('/posts/'+b.dataset.id);if(!d){sec.innerHTML='';return;}
   var cmts=d.comments||[];
   sec.innerHTML=(cmts.length?cmts.map(function(c){
    return '<div class="flex gap-2 mb-2"><div class="avatar" style="width:24px;height:24px;font-size:10px;flex-shrink:0;">'+(c.author?.name||'?')[0].toUpperCase()+'</div>'+
     '<div style="flex:1;min-width:0;"><div style="font-size:12px;"><strong>'+H.esc(c.author?.name||'')+'</strong> <span class="text-muted">'+H.ago(c.created_at)+'</span></div>'+
     '<div style="font-size:13px;white-space:pre-wrap;">'+H.esc(c.content)+'</div></div>'+
     (c.is_mine?'<button class="btn btn-ghost btn-sm wgf-dc" data-cid="'+c.id+'" style="font-size:10px;">&#128465;</button>':'')+
    '</div>';
   }).join(''):'<div class="text-sm text-muted mb-2">Noch keine Kommentare</div>')+
   '<div class="flex gap-2 mt-2"><input class="form-input" style="flex:1;font-size:13px;" placeholder="Kommentar..." id="wgf-ci-'+b.dataset.id+'"><button class="btn btn-primary btn-sm wgf-sc" data-id="'+b.dataset.id+'">Senden</button></div>';

   sec.querySelector('.wgf-sc')?.addEventListener('click',async function(){
    var inp=document.getElementById('wgf-ci-'+b.dataset.id);if(!inp?.value?.trim())return;
    await API.post('/posts/'+b.dataset.id+'/comments',{content:inp.value.trim()});
    Toast.success('Kommentar gesendet');inp.value='';sec.style.display='none';
    setTimeout(function(){b.onclick();},100);fetchFeed(roomId);
   });
   var ci=document.getElementById('wgf-ci-'+b.dataset.id);
   if(ci)ci.onkeydown=function(e){if(e.key==='Enter')sec.querySelector('.wgf-sc')?.click();};
   sec.querySelectorAll('.wgf-dc').forEach(function(d){
    d.onclick=async function(){if(!confirm('Kommentar loeschen?'))return;await API.del('/comments/'+d.dataset.cid);Toast.success('Geloescht');sec.style.display='none';setTimeout(function(){b.onclick();},100);fetchFeed(roomId);};
   });
  };
 });
}

function injectCSS(){
 if(document.getElementById('wgf-css'))return;
 var s=document.createElement('style');s.id='wgf-css';
 s.textContent='.wgf-tabs{display:flex;border-bottom:1px solid var(--border,#e9edef);flex-shrink:0;background:var(--bg-card,#fff)}'+
  '.wgf-tab{flex:1;padding:10px;text-align:center;font-size:14px;font-weight:600;background:none;border:none;color:var(--text-muted,#667781);cursor:pointer;border-bottom:2px solid transparent;transition:all .2s}'+
  '.wgf-tab.wgf-active{color:var(--primary,#00a884);border-bottom-color:var(--primary,#00a884)}'+
  '.wgf-tab:hover{color:var(--text,#111b21)}'+
  '#wgf-feed .card{box-shadow:none;border:1px solid var(--border,#e9edef)}';
 document.head.appendChild(s);
}

// Warten bis chat-patch fertig ist
var _t=0,_iv=setInterval(function(){
 _t++;if(_t>80){clearInterval(_iv);return;}
 if(tryPatch())clearInterval(_iv);
},350);
})();
