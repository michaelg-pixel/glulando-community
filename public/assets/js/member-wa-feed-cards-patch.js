/**
 * member-wa-feed-cards-patch.js v3.0
 * v3.0: FIX — _prev.call() VOR openCardFeed() damit _ctx gesetzt wird
 *       + Eigene Zeitformatierung (exakte Uhrzeit statt H.ago relative Zeit)
 * v2.2: Robust compose toggle with boolean flag
 * Abhaengig von: member-wa-chat-patch.js, community-helpers.js
 */
(function(){
'use strict';
var CSS_ID='wfc-css',_mediaUrl=null,_mediaType=null,_composerOpen=false;

/* ═══ Eigene Zeitformatierung ═══ */
function formatTime(dateStr){
 if(!dateStr) return '-';
 var d=new Date(dateStr);
 if(typeof dateStr==='string' && !dateStr.endsWith('Z') && dateStr.indexOf('+')===- 1){
  d=new Date(dateStr.replace(' ','T')+'Z');
 }
 if(isNaN(d.getTime())) return '-';
 var now=new Date();
 var zeit=d.toLocaleTimeString('de-DE',{hour:'2-digit',minute:'2-digit'});
 if(d.toDateString()===now.toDateString()) return zeit;
 var g=new Date(now);g.setDate(g.getDate()-1);
 if(d.toDateString()===g.toDateString()) return 'gestern, '+zeit;
 var diff=Math.floor((now-d)/1000);
 if(diff<604800){
  var tage=['So','Mo','Di','Mi','Do','Fr','Sa'];
  return tage[d.getDay()]+', '+zeit;
 }
 return d.toLocaleDateString('de-DE',{day:'2-digit',month:'2-digit'})+', '+zeit;
}

function injectCSS(){
 if(document.getElementById(CSS_ID))return;
 var s=document.createElement('style');s.id=CSS_ID;
 s.textContent='.wfc-scroll{overflow-y:auto;padding:12px;display:flex;flex-direction:column;gap:10px;height:100%}.wfc-compose{display:flex;align-items:center;gap:10px;padding:12px 14px;background:linear-gradient(135deg,#f0fdf4,#ecfdf5);border-radius:12px;border:2px solid #00a884;cursor:pointer;transition:all .15s}.wfc-compose:hover{border-color:#059669;box-shadow:0 2px 8px rgba(0,168,132,.15)}.wfc-compose-av{width:36px;height:36px;border-radius:50%;background:#00a884;color:#fff;display:flex;align-items:center;justify-content:center;font-size:14px;font-weight:700;flex-shrink:0}.wfc-compose-av img{width:100%;height:100%;border-radius:50%;object-fit:cover}.wfc-card{background:var(--bg-card,#fff);border-radius:10px;border:1px solid #e5e7eb;overflow:hidden}.wfc-card:hover{box-shadow:0 1px 6px rgba(0,0,0,.06)}.wfc-head{padding:10px 12px 0;display:flex;align-items:center;gap:8px}.wfc-av{width:36px;height:36px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:14px;flex-shrink:0;color:#fff}.wfc-av img{width:100%;height:100%;border-radius:50%;object-fit:cover}.wfc-name{font-weight:700;font-size:13px;display:flex;align-items:center;gap:4px}.wfc-badge{font-size:9px;font-weight:700;color:#00a884;background:rgba(0,168,132,.1);padding:1px 5px;border-radius:3px}.wfc-time{font-size:11px;color:#8696a0}.wfc-pin{font-size:9px;background:rgba(245,158,11,.1);color:#f59e0b;padding:1px 5px;border-radius:3px;font-weight:600}.wfc-body{padding:8px 12px 0;font-size:13px;line-height:1.5;word-break:break-word;white-space:pre-wrap}.wfc-media{margin:8px 8px 0}.wfc-media img,.wfc-media video{width:100%;border-radius:8px;max-height:280px;object-fit:cover;display:block;cursor:zoom-in}.wfc-stats{padding:4px 12px 0;display:flex;justify-content:space-between;font-size:11px;color:#8696a0}.wfc-actions{display:flex;border-top:1px solid #e5e7eb;margin:6px 12px 0}.wfc-actions button{flex:1;padding:8px 0;background:none;border:none;cursor:pointer;font-size:12px;color:#8696a0;font-family:inherit;transition:color .15s}.wfc-actions button:hover,.wfc-actions button.active{color:#00a884}.wfc-comments{border-top:1px solid #e5e7eb;padding:10px 12px;background:#f0f2f5}.wfc-menu{display:flex;gap:2px}.wfc-menu button{background:none;border:none;cursor:pointer;padding:2px;color:#8696a0;font-size:14px;line-height:1}.wfc-empty{text-align:center;padding:40px 20px;opacity:.4}.wfc-comp-full{background:var(--bg-card,#fff);border-radius:12px;border:1px solid #e5e7eb;overflow:hidden}.wfc-comp-full textarea{width:100%;border:none;border-bottom:1px solid #e5e7eb;padding:12px 14px;font-size:14px;resize:vertical;min-height:70px;font-family:inherit;outline:none;box-sizing:border-box}.wfc-comp-toolbar{display:flex;align-items:center;justify-content:space-between;padding:8px 12px;flex-wrap:wrap;gap:6px}.wfc-comp-btns{display:flex;gap:4px;flex-wrap:wrap}.wfc-comp-btns label,.wfc-comp-btns button{display:flex;align-items:center;gap:4px;padding:5px 10px;border-radius:8px;border:none;background:#f3f4f6;cursor:pointer;font-size:12px;color:#374151;font-family:inherit;transition:background .15s}.wfc-comp-btns label:hover,.wfc-comp-btns button:hover{background:#e5e7eb}.wfc-comp-btns input[type=file]{display:none}.wfc-comp-right{display:flex;align-items:center;gap:8px}.wfc-media-prev{margin:0 12px 8px;position:relative}.wfc-media-prev img,.wfc-media-prev video{max-height:140px;border-radius:8px}.wfc-media-prev .wfc-rm{position:absolute;top:4px;right:4px;background:rgba(0,0,0,.6);color:#fff;border:none;border-radius:50%;width:24px;height:24px;cursor:pointer;font-size:12px}';
 document.head.appendChild(s);
}

function patchWaContent(){
 if(typeof WaContent==='undefined')return false;
 if(!WaContent._chatPatched)return false;
 if(WaContent._cardPatched)return true;
 WaContent._cardPatched=true;
 var _prev=WaContent.open;
 WaContent.open=function(item){
  WaContent._lastItem=item;
  if(item&&item.type==='community'){
   /* v3.0 FIX: Original ZUERST aufrufen damit _ctx gesetzt wird */
   _prev.call(WaContent,item);
   /* Dann Panel mit Card-Feed ueberschreiben */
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

function toggleComposer(forceOpen){
 var comp=document.getElementById('wfc-composer');
 if(!comp)return;
 if(typeof forceOpen==='boolean')_composerOpen=forceOpen;
 else _composerOpen=!_composerOpen;
 comp.style.display=_composerOpen?'block':'none';
 if(_composerOpen){var ta=document.getElementById('wfc-ta');if(ta)ta.focus();}
}

function openCardFeed(item){
 injectCSS();_mediaUrl=null;_mediaType=null;_composerOpen=false;
 var ct=document.getElementById('wa-ct');if(!ct)return;
 var c=item.raw,col=c.primary_color||'#00a884';
 var avC=c.logo_url?'<img src="'+H.esc(c.logo_url)+'" style="width:40px;height:40px;border-radius:14px;object-fit:cover">':'<span style="color:'+col+';font-weight:700;font-size:18px">'+(c.name||'?')[0].toUpperCase()+'</span>';
 var w=document.getElementById('wa-welcome');if(w)w.style.display='none';
 var u=State.user,ini=(typeof H!=='undefined'&&H.initials)?H.initials(u):(u?.name||'?')[0].toUpperCase();
 var uAv=u?.avatar_url?'<img src="'+H.esc(u.avatar_url)+'">':ini;

 ct.innerHTML='<div class="wa-ct-head"><button class="wa-back" id="wa-back-btn">&#8592;</button><div class="wa-ct-head-av" style="border-radius:14px;background:'+col+'18">'+avC+'</div><div class="wa-ct-head-info"><div class="wa-ct-head-name">'+H.esc(c.name)+'</div><div class="wa-ct-head-sub">'+(c.member_count||0)+' Mitglieder</div></div></div>'+
  '<div class="wa-ct-body wfc-scroll" id="wfc-feed" style="padding:10px 12px">'+
   '<div class="wfc-compose" id="wfc-compose-btn">'+
    '<div class="wfc-compose-av">'+uAv+'</div>'+
    '<div style="flex:1"><div style="font-size:14px;color:#065f46;font-weight:500">&#9998; Neuen Beitrag erstellen</div><div style="font-size:11px;color:#6b7280">Text, Bilder, Videos oder Sprachnachricht</div></div>'+
   '</div>'+
   '<div class="wfc-comp-full" id="wfc-composer" style="display:none">'+
    '<textarea id="wfc-ta" placeholder="Was beschaeftigt dich gerade?" rows="3"></textarea>'+
    '<div id="wfc-media-prev" style="margin:0 12px 8px;position:relative;display:none"><img id="wfc-prev-img" style="max-height:140px;border-radius:8px"><video id="wfc-prev-vid" controls style="display:none;max-height:140px;border-radius:8px"></video><button class="wfc-rm" id="wfc-rm-media" style="position:absolute;top:4px;right:4px;background:rgba(0,0,0,.6);color:#fff;border:none;border-radius:50%;width:24px;height:24px;cursor:pointer">&#10005;</button></div>'+
    '<div class="wfc-comp-toolbar">'+
     '<div class="wfc-comp-btns">'+
      '<label>&#128247; Bild<input type="file" id="wfc-img" accept="image/*"></label>'+
      '<label>&#127909; Video<input type="file" id="wfc-vid" accept="video/mp4,video/webm"></label>'+
      '<label>&#128196; Datei<input type="file" id="wfc-doc" accept=".pdf,.doc,.docx,.txt,.zip"></label>'+
      '<button id="wfc-voice">&#127908; Voice</button>'+
      '<button id="wfc-ai">&#10024; KI</button>'+
     '</div>'+
     '<div class="wfc-comp-right">'+
      '<span style="font-size:11px;color:#9ca3af" id="wfc-char">0/5000</span>'+
      '<button class="btn btn-ghost btn-sm" id="wfc-cancel">Abbrechen</button>'+
      '<button class="btn btn-primary btn-sm" id="wfc-send" style="border-radius:8px;padding:6px 18px">Posten</button>'+
     '</div>'+
    '</div>'+
   '</div>'+
   '<div id="wfc-cards"></div>'+
  '</div>';

 var $=function(id){return document.getElementById(id);};
 $('wa-back-btn')?.addEventListener('click',function(){document.getElementById('wa-shell')?.classList.remove('wa-show-ct');});
 $('wfc-compose-btn')?.addEventListener('click',function(e){e.preventDefault();e.stopPropagation();toggleComposer();});
 $('wfc-cancel')?.addEventListener('click',function(){toggleComposer(false);resetMedia();});
 var ta=$('wfc-ta');
 if(ta)ta.addEventListener('input',function(){$('wfc-char').textContent=ta.value.length+'/5000';});
 $('wfc-rm-media')?.addEventListener('click',resetMedia);
 $('wfc-img')?.addEventListener('change',function(e){uploadFile(e.target.files[0],'image','post');e.target.value='';});
 $('wfc-vid')?.addEventListener('change',function(e){uploadFile(e.target.files[0],'video','post_video');e.target.value='';});
 $('wfc-doc')?.addEventListener('change',function(e){uploadFile(e.target.files[0],'document','post_document');e.target.value='';});
 $('wfc-voice')?.addEventListener('click',startVoice);
 $('wfc-ai')?.addEventListener('click',async function(){
  if(!ta||!ta.value.trim()){Toast.error('Schreib zuerst etwas');return;}
  var btn=$('wfc-ai');btn.disabled=true;btn.textContent='...';
  try{var r=await API.post('/community/improve-text',{text:ta.value.trim()});if(r?.improved_text){ta.value=r.improved_text;ta.dispatchEvent(new Event('input'));Toast.success('Verbessert!');}}catch(ex){Toast.error('KI-Fehler');}
  btn.disabled=false;btn.innerHTML='&#10024; KI';
 });
 $('wfc-send')?.addEventListener('click',async function(){
  var val=ta?ta.value.trim():'';
  if(!val&&!_mediaUrl){Toast.error('Beitrag darf nicht leer sein');return;}
  var btn=$('wfc-send');btn.disabled=true;btn.textContent='...';
  var body={content:val};if(_mediaUrl){body.media_url=_mediaUrl;body.media_type=_mediaType||'image';}
  var res=await API.post('/posts',body);
  if(res){Toast.success('Gepostet!');ta.value='';$('wfc-char').textContent='0/5000';resetMedia();toggleComposer(false);loadCards();}
  btn.disabled=false;btn.textContent='Posten';
 });
 loadCards();
}

async function uploadFile(file,type,purpose){
 if(!file)return;var maxMB=type==='video'?50:5;
 if(file.size>maxMB*1024*1024){Toast.error('Max '+maxMB+' MB');return;}
 Toast.info('Hochladen...');
 var fd=new FormData();fd.append('file',file);fd.append('purpose',purpose);
 var ep=type==='video'?'/admin/upload/media':'/admin/upload/image';
 try{var r=await fetch(API.base+ep,{method:'POST',headers:{'Authorization':'Bearer '+State.token},credentials:'include',body:fd});
  var d=await r.json();if(r.ok&&d.data?.url){_mediaUrl=d.data.url;_mediaType=type;showPreview(type);Toast.success('Bereit!');}
  else Toast.error(d.message||'Upload fehlgeschlagen');
 }catch(ex){Toast.error('Upload-Fehler');}
}
function showPreview(type){
 var prev=document.getElementById('wfc-media-prev');if(!prev)return;prev.style.display='block';
 if(type==='video'){document.getElementById('wfc-prev-img').style.display='none';var v=document.getElementById('wfc-prev-vid');v.style.display='block';v.src=_mediaUrl;}
 else{document.getElementById('wfc-prev-vid').style.display='none';var im=document.getElementById('wfc-prev-img');im.style.display='block';im.src=_mediaUrl;}
}
function resetMedia(){_mediaUrl=null;_mediaType=null;var p=document.getElementById('wfc-media-prev');if(p)p.style.display='none';}

function startVoice(){
 if(!navigator.mediaDevices?.getUserMedia){Toast.error('Mikrofon nicht verfuegbar');return;}
 var btn=document.getElementById('wfc-voice');
 if(btn.dataset.rec==='1'){btn._stop();return;}
 btn.dataset.rec='1';btn.innerHTML='&#128308; Stop';btn.style.color='#ef4444';
 var chunks=[];
 navigator.mediaDevices.getUserMedia({audio:true}).then(function(stream){
  var rec=new MediaRecorder(stream,{mimeType:'audio/webm'});
  rec.ondataavailable=function(e){if(e.data.size>0)chunks.push(e.data);};
  rec.onstop=function(){stream.getTracks().forEach(function(t){t.stop();});
   btn.dataset.rec='';btn.innerHTML='&#127908; Voice';btn.style.color='';
   uploadFile(new File([new Blob(chunks,{type:'audio/webm'})],'voice.webm',{type:'audio/webm'}),'voice','post_voice');
  };
  rec.start();btn._stop=function(){rec.stop();};
 }).catch(function(){Toast.error('Mikrofon verweigert');btn.dataset.rec='';btn.innerHTML='&#127908; Voice';btn.style.color='';});
}

async function loadCards(){
 var box=document.getElementById('wfc-cards');if(!box)return;
 box.innerHTML='<div class="wfc-empty">Lade...</div>';
 try{var r=await API.get('/feed?limit=30');var posts=r?.posts||[];
  if(!posts.length){box.innerHTML='<div class="wfc-empty"><div style="font-size:32px;margin-bottom:6px">&#128221;</div>Noch keine Beitraege</div>';return;}
  box.innerHTML=posts.map(renderCard).join('');bindCardEvents(box);
 }catch(e){box.innerHTML='<div class="wfc-empty">Fehler beim Laden</div>';}
}

function renderCard(p){
 var aInit=(p.author?.name||'?')[0].toUpperCase(),aName=H.esc(p.author?.name||'Unbekannt'),aRole=p.author?.role||'member';
 var isCoach=aRole==='admin'||aRole==='superadmin',avBg=isCoach?'#00a884':'#6366f1';
 var avHtml=p.author?.avatar?'<img src="'+H.esc(p.author.avatar)+'" loading="lazy">':aInit;
 var badge=isCoach?'<span class="wfc-badge">Coach</span>':'',pin=p.is_pinned?'<span class="wfc-pin">&#128204;</span>':'';
 var media=(typeof renderMedia==='function')?renderMedia(p):'',link=(typeof renderSalespageBadge==='function')?renderSalespageBadge(p):'';
 var rc=p.reaction_counts||{},totalR=Object.values(rc).reduce(function(a,b){return a+b;},0),myR=p.my_reaction,cCount=p.comments_count||0;
 var acts=[];if(p.is_mine)acts.push('<button class="delete-post" data-id="'+p.id+'">&#128465;</button>');
 acts.push('<button class="bookmark-btn" data-id="'+p.id+'" style="'+(p.bookmarked_by_me?'color:#00a884':'')+'">'+(p.bookmarked_by_me?'&#128278;':'&#127991;')+'</button>');
 var rHtml=(typeof REACTIONS!=='undefined')?Object.entries(REACTIONS).map(function(e){var k=e[0],v=e[1],c=(rc[k]||0),a=myR===k;return '<button class="react-btn'+(a?' active':'')+'" data-id="'+p.id+'" data-type="'+k+'">'+v+(c?' '+c:'')+'</button>';}).join(''):'';
 /* v3.0: formatTime() statt H.ago() */
 return '<div class="wfc-card feed-post" data-post-id="'+p.id+'" data-author-id="'+(p.author?.id||'')+'"><div class="wfc-head"><div class="wfc-av" style="background:'+avBg+'">'+avHtml+'</div><div style="flex:1;min-width:0"><div class="wfc-name">'+aName+' '+badge+' '+pin+'</div><div class="wfc-time">'+formatTime(p.created_at)+'</div></div><div class="wfc-menu">'+acts.join('')+'</div></div><div class="wfc-body post-content" data-raw="'+H.esc(p.content)+'" data-role="'+aRole+'">'+(typeof renderContent==='function'?renderContent(p.content,aRole):H.esc(p.content||''))+'</div>'+(media?'<div class="wfc-media">'+media+'</div>':'')+link+'<div class="wfc-stats"><span>'+(totalR>0?rSummary(rc,totalR):'')+'</span><span class="comment-toggle" data-id="'+p.id+'" style="cursor:pointer">'+cCount+' Kommentar'+(cCount!==1?'e':'')+'</span></div><div class="wfc-actions">'+rHtml+'<button class="comment-toggle" data-id="'+p.id+'">&#128172; Kommentar</button></div><div class="wfc-comments comments-section" id="comments-'+p.id+'" style="display:none"></div></div>';
}
function rSummary(rc,total){if(typeof REACTIONS==='undefined')return total;return Object.entries(rc).filter(function(e){return e[1]>0;}).sort(function(a,b){return b[1]-a[1];}).slice(0,3).map(function(e){return REACTIONS[e[0]]||'';}).join('')+' '+total;}

function bindCardEvents(container){
 if(typeof bindSharedPostEvents==='function')bindSharedPostEvents(container,loadCards,false);
 container.querySelectorAll('.comment-toggle').forEach(function(b){b.addEventListener('click',async function(){var id=b.dataset.id,sec=document.getElementById('comments-'+id);if(!sec)return;if(sec.style.display!=='none'){sec.style.display='none';return;}sec.style.display='block';if(typeof loadAndRenderComments==='function')await loadAndRenderComments(id,sec,false);});});
 container.querySelectorAll('.wfc-media img').forEach(function(img){img.addEventListener('click',function(){var ov=document.createElement('div');ov.style.cssText='position:fixed;inset:0;background:rgba(0,0,0,.85);display:flex;align-items:center;justify-content:center;z-index:9999;cursor:zoom-out;padding:16px';ov.innerHTML='<img src="'+img.src+'" style="max-width:95%;max-height:90vh;border-radius:8px;object-fit:contain">';ov.onclick=function(){ov.remove();};document.body.appendChild(ov);});});
}

var _tries=0,_iv=setInterval(function(){_tries++;if(_tries>120){clearInterval(_iv);return;}if(patchWaContent())clearInterval(_iv);},250);
})();
