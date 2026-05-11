/**
 * member-wa-bookmarks.js v1.1
 * Gemerkte Beitraege im WA-Dashboard anzeigen
 *
 * v1.1 (2026-05-11): BUG FIX — "Lade..." blieb stehen, weil v1.0 nur rendert
 *      wenn typeof renderCard === 'undefined'. Wenn renderCard existiert (durch
 *      Hoisting/Closure-Leak), fiel der Code durch ohne box.innerHTML zu setzen.
 *      v1.1 rendert IMMER eigenstaendig, ohne Abhaengigkeit von externem renderCard.
 * v1.0: Initial.
 */
(function(){
'use strict';

/* Settings-Liste patchen: "Gemerkt" einfuegen */
function patchSettings(){
 var box=document.getElementById('wa-items');
 if(!box)return;
 if(box.querySelector('[data-act="bookmarks"]'))return;

 var mediaItem=box.querySelector('[data-act="media"]');
 if(!mediaItem) return;

 var el=document.createElement('div');
 el.className='wa-settings-item';
 el.dataset.act='bookmarks';
 el.innerHTML='<div style="font-size:22px;width:36px;text-align:center">&#128278;</div>'+
  '<div><div style="font-weight:600;font-size:15px">Gemerkte Beitr\u00e4ge</div>'+
  '<div class="wa-it-msg">Deine gespeicherten Posts</div></div>';
 el.style.cursor='pointer';
 el.addEventListener('click',function(){openBookmarks();});

 mediaItem.parentNode.insertBefore(el,mediaItem);
}

/* Helper: formatiert Datum */
function fmtTime(s){
 if(!s)return '-';
 var d=new Date(s);
 if(typeof s==='string'&&!s.endsWith('Z')&&s.indexOf('+')===-1)d=new Date(s.replace(' ','T')+'Z');
 if(isNaN(d.getTime()))return '-';
 var now=new Date(),diff=Math.floor((now-d)/86400000);
 if(diff===0)return 'Heute, '+d.toLocaleTimeString('de-DE',{hour:'2-digit',minute:'2-digit'});
 if(diff===1)return 'Gestern';
 if(diff<7)return ['So','Mo','Di','Mi','Do','Fr','Sa'][d.getDay()];
 return d.toLocaleDateString('de-DE',{day:'2-digit',month:'2-digit',year:'2-digit'});
}

/* Helper: ein Post-Card rendern (eigene Implementierung, unabhaengig von externem renderCard) */
function renderBookmarkCard(p){
 var name=p.author?.name||'Unbekannt';
 var content=p.content||'';
 if(content.length>240)content=content.substring(0,240)+'...';

 var media='';
 if(p.image_url){
  media='<img src="'+H.esc(p.image_url)+'" loading="lazy" style="width:100%;border-radius:8px;max-height:220px;object-fit:cover;margin-top:8px;cursor:zoom-in">';
 } else if(p.media_url&&p.media_type==='video'){
  media='<video src="'+H.esc(p.media_url)+'" controls style="width:100%;border-radius:8px;max-height:220px;margin-top:8px"></video>';
 } else if(p.media_url&&p.media_type==='bunny_video'){
  media='<div style="position:relative;width:100%;padding-top:56.25%;border-radius:8px;overflow:hidden;background:#000;margin-top:8px"><iframe src="'+H.esc(p.media_url)+'?autoplay=false&preload=false" style="position:absolute;top:0;left:0;width:100%;height:100%;border:none" loading="lazy" allowfullscreen></iframe></div>';
 } else if(p.media_url){
  media='<img src="'+H.esc(p.media_url)+'" loading="lazy" style="width:100%;border-radius:8px;max-height:220px;object-fit:cover;margin-top:8px;cursor:zoom-in">';
 }

 var isCoach=(p.author?.role==='admin'||p.author?.role==='superadmin');
 var avBg=isCoach?'#00a884':'#6366f1';
 var avHtml=p.author?.avatar
  ?'<img src="'+H.esc(p.author.avatar)+'" loading="lazy" style="width:100%;height:100%;border-radius:50%;object-fit:cover">'
  :(name[0]||'?').toUpperCase();

 var aiBadge=p.is_ai_generated?'<span style="font-size:9px;font-weight:700;color:#8b5cf6;background:rgba(139,92,246,.12);padding:1px 6px;border-radius:3px;margin-left:4px">\uD83E\uDD16 KI</span>':'';
 var coachBadge=isCoach?'<span style="font-size:9px;font-weight:700;color:#00a884;background:rgba(0,168,132,.1);padding:1px 5px;border-radius:3px;margin-left:4px">Coach</span>':'';

 return '<div class="wfc-card" style="background:var(--bg-card,#fff);border-radius:10px;border:1px solid #e5e7eb;margin-bottom:10px;padding:12px" data-post-id="'+p.id+'">'+
  '<div style="display:flex;align-items:center;gap:10px;margin-bottom:8px">'+
   '<div style="width:36px;height:36px;border-radius:50%;background:'+avBg+';color:#fff;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:14px;flex-shrink:0">'+avHtml+'</div>'+
   '<div style="flex:1;min-width:0">'+
    '<div style="font-weight:700;font-size:13px;display:flex;align-items:center;flex-wrap:wrap">'+H.esc(name)+aiBadge+coachBadge+'</div>'+
    '<div style="font-size:11px;color:#8696a0">'+fmtTime(p.created_at)+'</div>'+
   '</div>'+
   '<button class="bm-remove" data-id="'+p.id+'" title="Lesezeichen entfernen" style="background:none;border:none;cursor:pointer;font-size:18px;color:#00a884;padding:4px;line-height:1">&#128278;</button>'+
  '</div>'+
  '<div style="font-size:13px;line-height:1.5;word-break:break-word;white-space:pre-wrap;color:var(--text,#111827)">'+H.esc(content).replace(/\n/g,'<br>')+'</div>'+
  media+
 '</div>';
}

/* Bookmarks im Content-Panel oeffnen */
async function openBookmarks(){
 var ct=document.getElementById('wa-ct');
 if(!ct)return;

 var w=document.getElementById('wa-welcome');
 if(w)w.style.display='none';
 document.getElementById('wa-shell')?.classList.add('wa-show-ct');

 ct.innerHTML=
  '<div class="wa-ct-head">'+
   '<button class="wa-back" id="wa-bm-back">&#8592;</button>'+
   '<div class="wa-ct-head-av" style="background:#f59e0b18;border-radius:14px">'+
    '<span style="font-size:22px">&#128278;</span>'+
   '</div>'+
   '<div class="wa-ct-head-info">'+
    '<div class="wa-ct-head-name">Gemerkte Beitr\u00e4ge</div>'+
    '<div class="wa-ct-head-sub">Deine gespeicherten Posts</div>'+
   '</div>'+
  '</div>'+
  '<div class="wa-ct-body" id="wa-bm-body" style="padding:12px;overflow-y:auto">'+
   '<div id="wfc-cards"><div style="text-align:center;padding:40px 20px;opacity:.4">Lade...</div></div>'+
  '</div>';

 document.getElementById('wa-bm-back')?.addEventListener('click',function(){
  document.getElementById('wa-shell')?.classList.remove('wa-show-ct');
 });

 var box=document.getElementById('wfc-cards');
 if(!box)return;

 try{
  var r=await API.get('/bookmarks?limit=50');

  /* API.get gibt null bei Fehler, sonst entpackt es .data */
  if(r===null){
   box.innerHTML='<div style="text-align:center;padding:40px 20px;opacity:.6">'+
    '<div style="font-size:32px;margin-bottom:8px">&#9888;&#65039;</div>'+
    '<div style="font-size:14px">Konnte Lesezeichen nicht laden.</div>'+
    '<div style="font-size:12px;color:#8696a0;margin-top:4px">Bitte sp\u00e4ter erneut versuchen.</div>'+
   '</div>';
   return;
  }

  var posts=(r&&r.posts)||[];

  if(!posts.length){
   box.innerHTML='<div style="text-align:center;padding:40px 20px;opacity:.5">'+
    '<div style="font-size:40px;margin-bottom:8px">&#128278;</div>'+
    '<div style="font-size:15px;font-weight:600;margin-bottom:4px">Noch nichts gemerkt</div>'+
    '<div style="font-size:13px;color:#8696a0">Tippe auf das F\u00e4hnchen bei einem Beitrag,<br>um ihn hier zu speichern.</div>'+
   '</div>';
   return;
  }

  /* Immer eigenstaendig rendern */
  box.innerHTML=posts.map(renderBookmarkCard).join('');

  /* Remove-Bookmark Handler */
  box.querySelectorAll('.bm-remove').forEach(function(btn){
   btn.addEventListener('click',async function(e){
    e.stopPropagation();
    var id=btn.dataset.id;
    try{
     await API.post('/posts/'+id+'/bookmark');
     if(typeof Toast!=='undefined')Toast.success('Lesezeichen entfernt');
     var card=btn.closest('.wfc-card');
     if(card)card.remove();
     if(!box.querySelector('.wfc-card')){
      box.innerHTML='<div style="text-align:center;padding:40px 20px;opacity:.5"><div style="font-size:40px;margin-bottom:8px">&#128278;</div><div style="font-size:15px;font-weight:600">Keine gemerkten Beitr\u00e4ge mehr</div></div>';
     }
    }catch(err){if(typeof Toast!=='undefined')Toast.error('Fehler');}
   });
  });

  /* Bild-Zoom (Lightbox) */
  box.querySelectorAll('img[loading="lazy"]').forEach(function(img){
   img.addEventListener('click',function(){
    var ov=document.createElement('div');
    ov.style.cssText='position:fixed;inset:0;background:rgba(0,0,0,.88);display:flex;align-items:center;justify-content:center;z-index:9999;cursor:zoom-out;padding:16px';
    ov.innerHTML='<img src="'+img.src+'" style="max-width:95%;max-height:90vh;border-radius:8px;object-fit:contain">';
    ov.addEventListener('click',function(){ov.remove();});
    document.body.appendChild(ov);
   });
  });

 }catch(e){
  console.error('[bookmarks] Render-Fehler:',e);
  box.innerHTML='<div style="text-align:center;padding:40px 20px;opacity:.6">'+
   '<div style="font-size:32px;margin-bottom:8px">&#9888;&#65039;</div>'+
   '<div style="font-size:14px">Fehler beim Anzeigen</div>'+
   '<div style="font-size:11px;color:#8696a0;margin-top:6px;font-family:monospace">'+H.esc(String(e.message||e))+'</div>'+
  '</div>';
 }
}

/* Observer: Settings patchen wenn Settings-Sektion geladen wird */
var _obs=new MutationObserver(function(){
 var box=document.getElementById('wa-items');
 if(!box)return;
 if(box.querySelector('[data-act="media"]')&&!box.querySelector('[data-act="bookmarks"]')){
  patchSettings();
 }
});
_obs.observe(document.body,{childList:true,subtree:true});

/* Auch via Polling reagieren */
setInterval(function(){
 if(location.pathname!=='/dashboard')return;
 var box=document.getElementById('wa-items');
 if(box&&box.querySelector('[data-act="media"]')&&!box.querySelector('[data-act="bookmarks"]')){
  patchSettings();
 }
},800);

})();
