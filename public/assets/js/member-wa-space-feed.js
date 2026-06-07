/**
 * member-wa-space-feed.js v1.4
 * v1.4: FIX (EU AI Act Art. 50) — KI-Badge wird jetzt DIREKT aus p.is_ai_generated
 *       im renderCard gesetzt (analog Haupt-Feed v6.5). Vorher kam das Badge nur ueber
 *       den fragilen DOM-Patch (member-wa-space-feed-ai-badge-patch.js) + /community/ai-labels
 *       -> bei leerer/falscher Label-Liste fehlte das Badge. SpacesController v3.9 liefert
 *       is_ai_generated jetzt mit. Badge VOR dem Coach-Badge, data-ai-generated="1" auf
 *       der Card verhindert Doppel-Badge (Patch/member-ai-label.js pruefen .ai-badge).
 * v1.3: Header-Avatar mappt Lucide-Icon-Keys (z.B. "calendar") auf SVG via Icons[] statt Roh-Text
 * v1.2: 4 Hooks fuer GLEventUI (Space-Open, Composer-Toggle, Post-Body-Enrich, Card-Enrich)
 * v1.1: Reactions, Kommentare, Bookmark, Delete \u2014 nutzt shared community-helpers
 * v1.0: Card layout, correct API endpoints, composer
 */
(function(){
'use strict';
var _spaceCtx=null,_composerOpen=false,_mediaUrl=null,_mediaType=null;
var _page=1,_hasMore=true,_loading=false;

function waitPatch(){
 if(typeof WaContent==='undefined'||!WaContent.open)return setTimeout(waitPatch,200);
 var _prev=WaContent.open;
 WaContent.open=function(item){
  if(item&&item.type==='space'){openSpaceFeed(item);return;}
  _prev.call(WaContent,item);
 };
}
waitPatch();

function spaceAvatar(s,col){
 if(s.image_url)return '<img src="'+H.esc(s.image_url)+'" style="width:40px;height:40px;border-radius:12px;object-fit:cover">';
 var ic=s.icon||'';
 if(ic&&typeof Icons!=='undefined'&&Icons[ic]){
  return '<span class="icon" style="width:22px;height:22px;display:inline-flex;color:'+col+'">'+Icons[ic]+'</span>';
 }
 return ic||'&#128172;';
}

function openSpaceFeed(item){
 _spaceCtx=item;_composerOpen=false;_mediaUrl=null;_mediaType=null;
 _page=1;_hasMore=true;_loading=false;
 try{window.GLEventUI&&window.GLEventUI.onSpaceOpen&&window.GLEventUI.onSpaceOpen(item);}catch(e){}
 var ct=document.getElementById('wa-ct');if(!ct)return;
 var w=document.getElementById('wa-welcome');if(w)w.style.display='none';
 var s=item.raw||{},col=s.color||'#6366F1';
 var avH=spaceAvatar(s,col);
 var u=State.user,uAv=u?.avatar_url?'<img src="'+H.esc(u.avatar_url)+'">':H.initials(u);

 ct.innerHTML='<div class="wa-ct-head"><button class="wa-back" id="wa-back-btn">&#8592;</button>'+
  '<div class="wa-ct-head-av" style="border-radius:12px;background:'+col+'18;font-size:22px;display:flex;align-items:center;justify-content:center">'+avH+'</div>'+
  '<div class="wa-ct-head-info"><div class="wa-ct-head-name">'+H.esc(s.name||'Space')+'</div>'+
  '<div class="wa-ct-head-sub">'+H.esc(s.description?H.truncate(s.description,40):'')+'</div></div></div>'+
  '<div class="wa-ct-body wfc-scroll" id="sf-body" style="padding:10px 12px">'+
   '<div class="wfc-compose" id="sf-compose-btn"><div class="wfc-compose-av">'+uAv+'</div>'+
   '<div style="flex:1"><div style="font-size:14px;color:#065f46;font-weight:500">&#9998; Beitrag schreiben</div>'+
   '<div style="font-size:11px;color:#6b7280">Text, Bilder oder Videos</div></div></div>'+
   '<div class="wfc-comp-full" id="sf-composer" style="display:none">'+
    '<textarea id="sf-ta" placeholder="Was m\u00f6chtest du teilen?" rows="3" style="width:100%;border:none;border-bottom:1px solid #e5e7eb;padding:12px 14px;font-size:14px;resize:vertical;min-height:70px;font-family:inherit;outline:none;box-sizing:border-box"></textarea>'+
    '<div id="sf-preview" style="display:none;padding:8px 12px"></div>'+
    '<div class="wfc-comp-toolbar"><div class="wfc-comp-btns">'+
     '<label style="display:flex;align-items:center;gap:4px;padding:5px 10px;border-radius:8px;border:none;background:#f3f4f6;cursor:pointer;font-size:12px;color:#374151">&#128247; Bild<input type="file" id="sf-img" accept="image/*" style="display:none"></label>'+
     '<label style="display:flex;align-items:center;gap:4px;padding:5px 10px;border-radius:8px;border:none;background:#f3f4f6;cursor:pointer;font-size:12px;color:#374151">&#127909; Video<input type="file" id="sf-vid" accept="video/mp4,video/webm" style="display:none"></label>'+
     '<button id="sf-ai" style="display:flex;align-items:center;gap:4px;padding:5px 10px;border-radius:8px;border:none;background:#f3f4f6;cursor:pointer;font-size:12px;color:#374151;font-family:inherit">&#10024; KI</button>'+
    '</div><div style="display:flex;align-items:center;gap:8px">'+
     '<button class="btn btn-ghost btn-sm" id="sf-cancel">Abbrechen</button>'+
     '<button class="btn btn-primary btn-sm" id="sf-send" style="border-radius:8px;padding:6px 18px">Posten</button>'+
    '</div></div>'+
   '</div>'+
   '<div id="sf-cards"></div>'+
  '</div>';

 document.getElementById('wa-back-btn')?.addEventListener('click',function(){
  document.getElementById('wa-shell')?.classList.remove('wa-show-ct');
 });
 document.getElementById('sf-compose-btn')?.addEventListener('click',function(e){
  e.stopPropagation();toggleComposer();
 });
 document.getElementById('sf-cancel')?.addEventListener('click',function(){toggleComposer(false);clearMedia();});
 document.getElementById('sf-img')?.addEventListener('change',function(e){handleUpload(e.target.files[0],'image');e.target.value='';});
 document.getElementById('sf-vid')?.addEventListener('change',function(e){handleUpload(e.target.files[0],'video');e.target.value='';});
 document.getElementById('sf-ai')?.addEventListener('click',doAI);
 document.getElementById('sf-send')?.addEventListener('click',doPost);
 loadSpaceFeed();
}

function toggleComposer(force){
 var c=document.getElementById('sf-composer');if(!c)return;
 _composerOpen=typeof force==='boolean'?force:!_composerOpen;
 c.style.display=_composerOpen?'block':'none';
 if(_composerOpen){var ta=document.getElementById('sf-ta');if(ta)ta.focus();}
 try{window.GLEventUI&&window.GLEventUI.onComposerToggle&&window.GLEventUI.onComposerToggle(_composerOpen,_spaceCtx);}catch(e){}
}
function clearMedia(){
 _mediaUrl=null;_mediaType=null;
 var p=document.getElementById('sf-preview');if(p){p.innerHTML='';p.style.display='none';}
}

async function handleUpload(file,type){
 if(!file)return;
 var max=type==='video'?50:5;
 if(file.size>max*1024*1024){Toast.error('Max '+max+' MB');return;}
 Toast.info('Wird hochgeladen...');
 var fd=new FormData();fd.append('file',file);fd.append('type',type);
 try{
  var r=await fetch(API.base+'/upload/media',{method:'POST',headers:{'Authorization':'Bearer '+State.token},credentials:'include',body:fd});
  if(!r.ok){Toast.error('Upload fehlgeschlagen');return;}
  var d=await r.json();var url=d?.data?.url||d?.url;
  if(!url){Toast.error('Keine URL');return;}
  _mediaUrl=url;_mediaType=type;
  var p=document.getElementById('sf-preview');if(p){
   p.style.display='block';
   p.innerHTML='<div style="position:relative;display:inline-block;border-radius:8px;overflow:hidden;border:1px solid #e5e7eb">'+
    (type==='video'?'<video src="'+H.esc(url)+'" controls muted style="height:80px;display:block"></video>':'<img src="'+H.esc(url)+'" style="height:80px;display:block;object-fit:cover">')+
    '<button onclick="this.parentElement.remove();document.getElementById(\'sf-preview\').style.display=\'none\'" style="position:absolute;top:2px;right:2px;width:18px;height:18px;border-radius:50%;background:rgba(0,0,0,.7);color:#fff;border:none;cursor:pointer;font-size:9px">&#10005;</button></div>';
  }
  Toast.success('Bereit!');
 }catch(e){Toast.error('Upload-Fehler');}
}

async function doAI(){
 var ta=document.getElementById('sf-ta');if(!ta||!ta.value.trim()){Toast.error('Schreib zuerst etwas');return;}
 var btn=document.getElementById('sf-ai');if(btn){btn.disabled=true;btn.textContent='...';}
 try{var r=await API.post('/community/improve-text',{text:ta.value.trim()});
  if(r?.improved_text){ta.value=r.improved_text;Toast.success('Verbessert!');}
 }catch(e){Toast.error('KI-Fehler');}
 if(btn){btn.disabled=false;btn.innerHTML='&#10024; KI';}
}

async function doPost(){
 var ta=document.getElementById('sf-ta');var val=ta?ta.value.trim():'';
 if(!val&&!_mediaUrl){Toast.error('Beitrag darf nicht leer sein');return;}
 var btn=document.getElementById('sf-send');if(btn){btn.disabled=true;btn.textContent='...';}
 var body={content:val,space_id:_spaceCtx.raw.id};
 if(_mediaUrl){body.media_url=_mediaUrl;body.media_type=_mediaType||'image';}
 var wid=null;try{wid=localStorage.getItem('gl_last_community');}catch(e){}
 if(wid)body.webapp_id=parseInt(wid);
 try{window.GLEventUI&&window.GLEventUI.enrichPostBody&&window.GLEventUI.enrichPostBody(body,_spaceCtx);}catch(e){if(btn){btn.disabled=false;btn.textContent='Posten';}return;}
 try{
  var r=await API.post('/posts',body);
  if(r){Toast.success('Gepostet!');if(ta)ta.value='';clearMedia();toggleComposer(false);loadSpaceFeed();}
 }catch(e){Toast.error('Fehler');}
 if(btn){btn.disabled=false;btn.textContent='Posten';}
}

async function loadSpaceFeed(append){
 if(!_spaceCtx)return;
 var box=document.getElementById('sf-cards');if(!box)return;
 if(!append){_page=1;_hasMore=true;box.innerHTML='<div style="text-align:center;padding:20px;opacity:.4">Lade...</div>';}
 if(_loading||!_hasMore)return;_loading=true;
 try{
  var r=await API.get('/spaces/'+_spaceCtx.raw.id+'/feed?page='+_page);
  var posts=r?.posts||[];var uid=r?.current_user_id||State.user?.id;
  if(!append)box.innerHTML='';
  if(!posts.length&&_page===1){
   box.innerHTML='<div style="text-align:center;padding:40px;opacity:.4"><div style="font-size:32px;margin-bottom:6px">&#128221;</div>Noch keine Beitr\u00e4ge &mdash; sei der Erste!</div>';
   _loading=false;return;
  }
  var frag=document.createElement('div');
  frag.innerHTML=posts.map(function(p){return renderCard(p,uid);}).join('');
  try{window.GLEventUI&&window.GLEventUI.enrichCards&&window.GLEventUI.enrichCards(frag,posts);}catch(e){}
  bindCardEvents(frag);
  while(frag.firstChild)box.appendChild(frag.firstChild);
  if(posts.length<20)_hasMore=false;
  if(_hasMore){
   var lm=document.createElement('div');lm.style.cssText='text-align:center;padding:16px;cursor:pointer;color:#00a884;font-weight:600;font-size:14px';
   lm.textContent='\u2193 Mehr laden';
   lm.addEventListener('click',function(){_page++;loadSpaceFeed(true);lm.remove();});
   box.appendChild(lm);
  }
 }catch(e){if(!append)box.innerHTML='<div style="text-align:center;padding:40px;opacity:.4">Fehler beim Laden</div>';}
 _loading=false;
}

function renderCard(p,uid){
 var a=p.author||{},isCoach=a.role==='admin'||a.role==='superadmin';
 var avBg=isCoach?'#00a884':'#6366f1';
 var avH=a.avatar?'<img src="'+H.esc(a.avatar)+'" loading="lazy">':(a.name||'?')[0].toUpperCase();
 var isMine=(parseInt(p.user_id)===parseInt(uid));
 var rc=p.reaction_counts||{};
 /* v1.4: KI-Badge direkt aus is_ai_generated (EU AI Act Art. 50) — VOR dem Coach-Badge */
 var isAi=(parseInt(p.is_ai_generated,10)===1);
 var aiBadge=isAi?'<span class="wfc-ai-inline ai-badge" title="Dieser Inhalt wurde durch k\u00fcnstliche Intelligenz erstellt">\uD83E\uDD16 KI</span>':'';
 var badge=isCoach?'<span class="wfc-badge">Coach</span>':'';
 var pin=p.is_pinned?'<span class="wfc-pin">&#128204;</span>':'';
 var media=(typeof renderMedia==='function')?renderMedia(p):'';
 var rBar=(typeof reactionBar==='function')?reactionBar(p.id,p.my_reaction,rc):'';
 var cCount=p.comments_count||0;
 var acts=[];
 if(isMine)acts.push('<button class="delete-post" data-id="'+p.id+'" style="background:none;border:none;cursor:pointer;padding:2px;color:#8696a0;font-size:14px">&#128465;</button>');
 acts.push('<button class="bookmark-btn" data-id="'+p.id+'" style="background:none;border:none;cursor:pointer;padding:2px;color:'+(p.bookmarked_by_me?'#00a884':'#8696a0')+';font-size:14px">'+(p.bookmarked_by_me?'&#128278;':'&#127991;')+'</button>');

 return '<div class="wfc-card feed-post" data-post-id="'+p.id+'" data-author-id="'+(a.id||'')+'"'+(isAi?' data-ai-generated="1"':'')+'>'+
  '<div class="wfc-head"><div class="wfc-av" style="background:'+avBg+'">'+avH+'</div>'+
  '<div style="flex:1;min-width:0"><div class="wfc-name">'+H.esc(a.name||'Mitglied')+' '+aiBadge+' '+badge+' '+pin+'</div>'+
  '<div class="wfc-time">'+(typeof glTime==='function'?glTime(p.created_at):H.ago(p.created_at))+'</div></div>'+
  '<div style="display:flex;gap:2px">'+acts.join('')+'</div></div>'+
  '<div class="wfc-body post-content" data-raw="'+H.esc(p.content||'')+'" data-role="'+(a.role||'member')+'">'+(typeof renderContent==='function'?renderContent(p.content,a.role):H.esc(p.content||''))+'</div>'+
  media+
  '<div class="wfc-stats"><span>'+rBar+'</span>'+
  '<span class="comment-toggle" data-id="'+p.id+'" style="cursor:pointer">'+cCount+' Kommentar'+(cCount!==1?'e':'')+'</span></div>'+
  '<div class="wfc-actions"><button class="comment-toggle" data-id="'+p.id+'" style="flex:1;padding:8px 0;background:none;border:none;cursor:pointer;font-size:12px;color:#8696a0;font-family:inherit">&#128172; Kommentieren</button></div>'+
  '<div class="wfc-comments comments-section" id="comments-'+p.id+'" style="display:none;border-top:1px solid #e5e7eb;padding:10px 12px;background:#f0f2f5"></div>'+
  '</div>';
}

function bindCardEvents(container){
 if(typeof bindSharedPostEvents==='function')bindSharedPostEvents(container,loadSpaceFeed,false);
 container.querySelectorAll('.comment-toggle').forEach(function(b){
  b.addEventListener('click',async function(){
   var id=b.dataset.id,sec=document.getElementById('comments-'+id);if(!sec)return;
   if(sec.style.display!=='none'){sec.style.display='none';return;}
   sec.style.display='block';
   if(typeof loadAndRenderComments==='function')await loadAndRenderComments(id,sec,false);
  });
 });
 container.querySelectorAll('.post-img').forEach(function(img){
  img.addEventListener('click',function(){
   var ov=document.createElement('div');ov.style.cssText='position:fixed;inset:0;background:rgba(0,0,0,.85);display:flex;align-items:center;justify-content:center;z-index:9999;cursor:zoom-out;padding:16px';
   ov.innerHTML='<img src="'+img.src+'" style="max-width:95%;max-height:90vh;border-radius:8px;object-fit:contain">';
   ov.onclick=function(){ov.remove();};document.body.appendChild(ov);
  });
 });
}
})();
