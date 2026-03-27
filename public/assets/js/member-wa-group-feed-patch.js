/**
 * member-wa-group-feed-patch.js v2.1
 * v2.1: + Video-Upload, Video-Rendering in Posts, media-type detect
 * v2.0: Gruppen zeigen NUR Feed — kein Chat, kein Tab
 */
(function(){
var _patched=false,_activeRoom=null;

function tryPatch(){
 if(_patched) return true;
 if(typeof WaContent==='undefined'||!WaContent._chatPatched) return false;
 _patched=true;

 var _prevOpen=WaContent.open;
 WaContent.open=function(item){
  if(!item||item.type!=='room'){_activeRoom=null;return _prevOpen.call(WaContent,item);}
  WaContent._lastItem=item;
  _activeRoom=item;
  var ct=document.getElementById('wa-ct');if(!ct)return _prevOpen.call(WaContent,item);
  var w=document.getElementById('wa-welcome');if(w)w.style.display='none';

  var raw=item.raw||{};
  var name=H.esc(item.name||raw.name||'Gruppe');
  var avHtml=item.avatar?'<img src="'+H.esc(item.avatar)+'" style="width:40px;height:40px;border-radius:50%;object-fit:cover">':(item.ico||'&#128101;');

  ct.innerHTML=
   '<div class="wa-ct-head">'+
    '<button class="wa-back" id="wa-back-btn">&#8592;</button>'+
    '<div class="wa-ct-head-av">'+avHtml+'</div>'+
    '<div class="wa-ct-head-info"><div class="wa-ct-head-name">'+name+'</div><div class="wa-ct-head-sub">'+(raw.member_count||'')+' Mitglieder</div></div>'+
   '</div>'+
   '<div id="wgf-feed" style="flex:1;overflow-y:auto;padding:16px;"></div>';

  injectCSS();
  bindBack();
  setTimeout(function(){ injectInfoBtn(item); },100);
  loadGroupFeed(raw.id);
 };

 WaContent.reloadCurrent=function(){
  if(_activeRoom&&_activeRoom.type==='room') loadGroupFeed(_activeRoom.raw.id);
 };
 return true;
}

function bindBack(){
 document.getElementById('wa-back-btn')?.addEventListener('click',function(){
  document.getElementById('wa-shell')?.classList.remove('wa-show-ct');
 });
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

// ── Feed ──
var _gfPage=1;
async function loadGroupFeed(roomId){
 var el=document.getElementById('wgf-feed');if(!el)return;
 _gfPage=1;
 el.innerHTML=
  '<div class="wgf-composer">'+
   '<textarea class="form-textarea" id="wgf-txt" placeholder="Was beschaeftigt dich gerade?" rows="3" style="resize:vertical;"></textarea>'+
   '<div id="wgf-media-prev" style="display:none;margin-top:10px;position:relative;">'+
    '<div id="wgf-prev-content"></div>'+
    '<button class="btn btn-ghost btn-sm" id="wgf-rm-media" style="position:absolute;top:4px;right:4px;background:rgba(0,0,0,.6);color:#fff;border-radius:50%;width:26px;height:26px;padding:0;">&#10005;</button>'+
   '</div>'+
   '<div class="flex justify-between items-center mt-3">'+
    '<div class="flex gap-2">'+
     '<label class="btn btn-ghost btn-sm wgf-upload-btn" style="cursor:pointer" title="Bild anhaengen">'+
      '&#128444;&#65039; Bild'+
      '<input type="file" id="wgf-img" accept="image/*" style="display:none;">'+
     '</label>'+
     '<label class="btn btn-ghost btn-sm wgf-upload-btn" style="cursor:pointer" title="Video anhaengen">'+
      '&#127910; Video'+
      '<input type="file" id="wgf-vid" accept="video/mp4,video/webm" style="display:none;">'+
     '</label>'+
    '</div>'+
    '<div class="flex gap-2 items-center">'+
     '<span class="text-sm text-muted" id="wgf-chars">0/5000</span>'+
     '<button class="btn btn-primary btn-sm" id="wgf-post">Posten</button>'+
    '</div>'+
   '</div>'+
  '</div>'+
  '<div id="wgf-list" style="margin-top:16px;"></div>'+
  '<div id="wgf-more" class="flex justify-center mt-3" style="display:none;">'+
   '<button class="btn btn-ghost btn-sm" id="wgf-load-more">Mehr laden</button>'+
  '</div>';

 var mediaUrl=null,mediaType='none';

 document.getElementById('wgf-txt')?.addEventListener('input',function(e){
  document.getElementById('wgf-chars').textContent=e.target.value.length+'/5000';
 });

 // ── Bild-Upload ──
 document.getElementById('wgf-img')?.addEventListener('change',async function(e){
  var f=e.target.files[0];if(!f)return;
  if(f.size>5*1024*1024){Toast.error('Bild max 5 MB');return;}
  await doUpload(f,'image');
  e.target.value='';
 });

 // ── Video-Upload ──
 document.getElementById('wgf-vid')?.addEventListener('change',async function(e){
  var f=e.target.files[0];if(!f)return;
  if(f.size>100*1024*1024){Toast.error('Video max 100 MB');return;}
  await doUpload(f,'video');
  e.target.value='';
 });

 async function doUpload(f,type){
  var fd=new FormData();fd.append('file',f);fd.append('purpose','post');fd.append('type',type);
  var label=type==='video'?'Video':'Bild';
  Toast.info(label+' wird hochgeladen...');
  try{
   var ep=type==='video'?'/upload/media':'/upload/image';
   var r=await fetch(API.base+ep,{method:'POST',headers:{'Authorization':'Bearer '+State.token},credentials:'include',body:fd});
   var d=await r.json();
   if(r.ok&&d.data?.url){
    mediaUrl=d.data.url;
    mediaType=type;
    showMediaPreview(mediaUrl,mediaType);
    Toast.success(label+' bereit!');
   } else Toast.error('Upload fehlgeschlagen');
  }catch(err){Toast.error('Upload-Fehler');}
 }

 function showMediaPreview(url,type){
  var prev=document.getElementById('wgf-prev-content');
  if(!prev)return;
  if(type==='video'){
   prev.innerHTML='<video src="'+H.esc(url)+'" style="max-height:180px;border-radius:8px;max-width:100%;" controls></video>';
  } else {
   prev.innerHTML='<img src="'+H.esc(url)+'" style="max-height:180px;border-radius:8px;">';
  }
  document.getElementById('wgf-media-prev').style.display='block';
 }

 document.getElementById('wgf-rm-media')?.addEventListener('click',function(){
  mediaUrl=null;mediaType='none';
  document.getElementById('wgf-media-prev').style.display='none';
  document.getElementById('wgf-prev-content').innerHTML='';
 });

 // ── Submit ──
 document.getElementById('wgf-post')?.addEventListener('click',async function(){
  var txt=document.getElementById('wgf-txt')?.value?.trim();
  if(!txt&&!mediaUrl){Toast.error('Beitrag darf nicht leer sein');return;}
  this.disabled=true;this.textContent='Wird gepostet...';
  var body={content:txt};
  if(mediaUrl){body.media_url=mediaUrl;body.media_type=mediaType;}
  var res=await API.post('/chat-rooms/'+roomId+'/feed',body);
  if(res){
   Toast.success('Gepostet!');
   document.getElementById('wgf-txt').value='';
   document.getElementById('wgf-chars').textContent='0/5000';
   mediaUrl=null;mediaType='none';
   document.getElementById('wgf-media-prev').style.display='none';
   document.getElementById('wgf-prev-content').innerHTML='';
   _gfPage=1;await fetchFeed(roomId);
  }
  this.disabled=false;this.textContent='Posten';
 });

 document.getElementById('wgf-load-more')?.addEventListener('click',function(){
  _gfPage++;fetchFeed(roomId,true);
 });

 await fetchFeed(roomId);
}

async function fetchFeed(roomId,append){
 var list=document.getElementById('wgf-list');if(!list)return;
 if(!append)list.innerHTML='<div class="wgf-skeleton"></div>';
 var data=await API.get('/chat-rooms/'+roomId+'/feed?page='+_gfPage+'&limit=20');
 if(!data?.posts?.length&&!append){
  list.innerHTML='<div class="wgf-empty"><div style="font-size:40px;margin-bottom:8px">&#128221;</div><div>Noch keine Beitraege</div><div class="text-sm text-muted" style="margin-top:4px">Starte die Diskussion mit dem ersten Post!</div></div>';
  var m=document.getElementById('wgf-more');if(m)m.style.display='none';return;
 }
 var html=(data.posts||[]).map(renderPost).join('');
 if(append)list.insertAdjacentHTML('beforeend',html);else list.innerHTML=html;
 bindFeedEvents(list,roomId);
 var more=document.getElementById('wgf-more');
 if(more)more.style.display=(data.pagination?.page<data.pagination?.total_pages)?'flex':'none';
}

function renderPost(p){
 var init=(p.author?.name||'?')[0].toUpperCase();
 var n=H.esc(p.author?.name||'Unbekannt');
 var badge=p.author?.role==='admin'?' <span class="wgf-badge-coach">Coach</span>':'';
 var pin=p.is_pinned?'<span class="wgf-badge-pin">&#128204; Angepinnt</span>':'';
 var media='';
 if(p.media_url&&p.media_type==='image'){
  media='<div style="margin:12px 0;"><img src="'+H.esc(p.media_url)+'" style="max-width:100%;max-height:400px;border-radius:8px;cursor:pointer;" onclick="window.open(\''+H.esc(p.media_url)+'\',\'_blank\')" loading="lazy"></div>';
 } else if(p.media_url&&p.media_type==='video'){
  media='<div style="margin:12px 0;"><video src="'+H.esc(p.media_url)+'" controls style="max-width:100%;max-height:400px;border-radius:8px;"></video></div>';
 }
 var likeIcon=p.liked_by_me?'&#10084;&#65039;':'&#128420;';
 var acts='';
 if(p.is_mine){
  acts='<button class="btn btn-ghost btn-sm wgf-edit" data-id="'+p.id+'">&#9999;&#65039;</button>'+
       '<button class="btn btn-ghost btn-sm wgf-del" data-id="'+p.id+'">&#128465;&#65039;</button>';
 }
 return '<div class="wgf-post" data-post-id="'+p.id+'">'+
  '<div class="flex items-center gap-3 mb-3">'+
   '<div class="avatar" style="width:40px;height:40px;font-size:16px;flex-shrink:0;">'+init+'</div>'+
   '<div style="flex:1;min-width:0;">'+
    '<div class="font-semibold">'+n+badge+pin+'</div>'+
    '<div class="text-sm text-muted">'+H.ago(p.created_at)+'</div>'+
   '</div>'+
   '<div class="flex gap-1">'+acts+'</div>'+
  '</div>'+
  '<div class="wgf-post-text">'+H.esc(p.content||'')+'</div>'+
  media+
  '<div class="wgf-post-actions">'+
   '<button class="btn btn-ghost btn-sm wgf-like" data-id="'+p.id+'">'+likeIcon+' '+(p.likes_count||0)+'</button>'+
   '<button class="btn btn-ghost btn-sm wgf-cmt" data-id="'+p.id+'">&#128172; '+(p.comments_count||0)+' Kommentare</button>'+
  '</div>'+
  '<div id="wgf-c-'+p.id+'" style="display:none;margin-top:12px;"></div>'+
 '</div>';
}

function bindFeedEvents(ct,roomId){
 ct.querySelectorAll('.wgf-like').forEach(function(b){
  b.onclick=async function(){await API.post('/posts/'+b.dataset.id+'/like');fetchFeed(roomId);};
 });
 ct.querySelectorAll('.wgf-del').forEach(function(b){
  b.onclick=async function(){if(!confirm('Post wirklich loeschen?'))return;await API.del('/posts/'+b.dataset.id);Toast.success('Geloescht');fetchFeed(roomId);};
 });
 ct.querySelectorAll('.wgf-edit').forEach(function(b){
  b.onclick=async function(){
   var card=b.closest('.wgf-post');var textEl=card?.querySelector('.wgf-post-text');
   if(!textEl)return;var old=textEl.textContent;
   var nw=prompt('Post bearbeiten:',old);
   if(nw!==null&&nw.trim()!==old){
    await API.patch('/posts/'+b.dataset.id,{content:nw.trim()});
    Toast.success('Aktualisiert');fetchFeed(roomId);
   }
  };
 });
 ct.querySelectorAll('.wgf-cmt').forEach(function(b){
  b.onclick=async function(){
   var sec=document.getElementById('wgf-c-'+b.dataset.id);if(!sec)return;
   if(sec.style.display!=='none'){sec.style.display='none';return;}
   sec.style.display='block';
   sec.innerHTML='<div class="text-sm text-muted">Kommentare laden...</div>';
   var d=await API.get('/posts/'+b.dataset.id);
   if(!d){sec.innerHTML='<div class="text-sm text-muted">Fehler</div>';return;}
   var cmts=d.comments||[];
   sec.innerHTML=
    (cmts.length?cmts.map(function(c){
     return '<div class="flex gap-2 mb-3" style="padding-left:'+(c.parent_id?'24px':'0')+'">'+
      '<div class="avatar" style="width:28px;height:28px;font-size:11px;flex-shrink:0;">'+(c.author?.name||'?')[0].toUpperCase()+'</div>'+
      '<div style="flex:1;min-width:0;">'+
       '<div class="text-sm"><strong>'+H.esc(c.author?.name||'')+'</strong> <span class="text-muted">'+H.ago(c.created_at)+'</span></div>'+
       '<div class="text-sm" style="white-space:pre-wrap;">'+H.esc(c.content)+'</div>'+
      '</div>'+
      (c.is_mine?'<button class="btn btn-ghost btn-sm wgf-dc" data-cid="'+c.id+'" style="font-size:12px;">&#128465;&#65039;</button>':'')+
     '</div>';
    }).join(''):'<div class="text-sm text-muted mb-3">Noch keine Kommentare</div>')+
    '<div class="flex gap-2 mt-3">'+
     '<input class="form-input" style="flex:1;" placeholder="Kommentar schreiben..." id="wgf-ci-'+b.dataset.id+'">'+
     '<button class="btn btn-primary btn-sm wgf-sc" data-id="'+b.dataset.id+'">Senden</button>'+
    '</div>';
   sec.querySelector('.wgf-sc')?.addEventListener('click',async function(){
    var inp=document.getElementById('wgf-ci-'+b.dataset.id);
    if(!inp?.value?.trim())return;inp.disabled=true;
    await API.post('/posts/'+b.dataset.id+'/comments',{content:inp.value.trim()});
    Toast.success('Kommentar gesendet!');inp.value='';inp.disabled=false;
    sec.style.display='none';setTimeout(function(){b.onclick();},100);fetchFeed(roomId);
   });
   var ci=document.getElementById('wgf-ci-'+b.dataset.id);
   if(ci)ci.onkeydown=function(e){if(e.key==='Enter')sec.querySelector('.wgf-sc')?.click();};
   sec.querySelectorAll('.wgf-dc').forEach(function(d){
    d.onclick=async function(){
     if(!confirm('Kommentar loeschen?'))return;
     await API.del('/comments/'+d.dataset.cid);Toast.success('Geloescht');
     sec.style.display='none';setTimeout(function(){b.onclick();},100);fetchFeed(roomId);
    };
   });
  };
 });
}

function injectCSS(){
 if(document.getElementById('wgf-css'))return;
 var s=document.createElement('style');s.id='wgf-css';
 s.textContent=
  '#wgf-feed{scrollbar-width:thin}'+
  '.wgf-composer{background:var(--bg-card,#fff);border:1px solid var(--border,#e9edef);border-radius:12px;padding:16px;margin-bottom:4px}'+
  '.wgf-composer textarea{min-height:70px;border-radius:8px}'+
  '.wgf-upload-btn{font-size:13px;gap:4px}'+
  '.wgf-post{background:var(--bg-card,#fff);border:1px solid var(--border,#e9edef);border-radius:12px;padding:16px;margin-bottom:12px}'+
  '.wgf-post-text{white-space:pre-wrap;word-break:break-word;line-height:1.5}'+
  '.wgf-post-actions{display:flex;gap:12px;margin-top:12px;border-top:1px solid var(--border,#e9edef);padding-top:12px}'+
  '.wgf-badge-coach{background:var(--primary,#00a884);color:#fff;font-size:10px;padding:1px 6px;border-radius:8px;margin-left:6px}'+
  '.wgf-badge-pin{background:#f39c12;color:#fff;font-size:10px;padding:1px 6px;border-radius:8px;margin-left:6px}'+
  '.wgf-empty{text-align:center;padding:60px 20px;opacity:.6}'+
  '.wgf-skeleton{height:120px;border-radius:12px;background:var(--bg-card,#fff);border:1px solid var(--border,#e9edef);animation:pulse 1.5s infinite}'+
  '@keyframes pulse{0%,100%{opacity:.6}50%{opacity:.3}}';
 document.head.appendChild(s);
}

var _t=0,_iv=setInterval(function(){
 _t++;if(_t>80){clearInterval(_iv);return;}
 if(tryPatch())clearInterval(_iv);
},350);
})();
