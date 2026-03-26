/**
 * member-wa-bookmarks.js v1.0
 * Gemerkte Beitraege im WA-Dashboard anzeigen
 * Fuegt Eintrag in Settings + oeffnet Bookmark-Feed im Content-Panel
 */
(function(){
'use strict';

/* Settings-Liste patchen: "Gemerkt" einfuegen */
function patchSettings(){
 var box=document.getElementById('wa-items');
 if(!box)return;
 if(box.querySelector('[data-act="bookmarks"]'))return;

 /* Finde den Medien-Eintrag und fuege Bookmarks davor ein */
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

/* Bookmarks im Content-Panel oeffnen */
async function openBookmarks(){
 var ct=document.getElementById('wa-ct');
 if(!ct)return;

 /* Welcome ausblenden, Content-Panel zeigen */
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
  '<div class="wa-ct-body wfc-scroll" id="wfc-feed" style="padding:10px 12px">'+
   '<div id="wfc-cards"><div class="wfc-empty">Lade...</div></div>'+
  '</div>';

 document.getElementById('wa-bm-back')?.addEventListener('click',function(){
  document.getElementById('wa-shell')?.classList.remove('wa-show-ct');
 });

 /* Bookmarks laden */
 var box=document.getElementById('wfc-cards');
 try{
  var r=await API.get('/bookmarks?limit=50');
  var posts=r?.posts||[];

  if(!posts.length){
   box.innerHTML='<div class="wfc-empty">'+
    '<div style="font-size:40px;margin-bottom:8px">&#128278;</div>'+
    '<div style="font-size:15px;font-weight:600;margin-bottom:4px">Noch nichts gemerkt</div>'+
    '<div style="font-size:13px;color:#8696a0">Tippe auf das F\u00e4hnchen bei einem Beitrag,<br>um ihn hier zu speichern.</div>'+
   '</div>';
   return;
  }

  /* renderCard aus feed-cards-patch wiederverwenden */
  if(typeof renderCard==='undefined'){
   /* Fallback: einfache Darstellung */
   box.innerHTML=posts.map(function(p){
    var name=p.author?.name||'Unbekannt';
    var content=p.content||'';
    if(content.length>200)content=content.substring(0,200)+'...';
    var media='';
    if(p.image_url)media='<img src="'+H.esc(p.image_url)+'" style="width:100%;border-radius:8px;max-height:200px;object-fit:cover;margin-top:6px">';
    else if(p.media_url&&p.media_type==='video')media='<video src="'+H.esc(p.media_url)+'" controls style="width:100%;border-radius:8px;max-height:200px;margin-top:6px"></video>';
    else if(p.media_url)media='<img src="'+H.esc(p.media_url)+'" style="width:100%;border-radius:8px;max-height:200px;object-fit:cover;margin-top:6px">';

    var isCoach=(p.author?.role==='admin'||p.author?.role==='superadmin');
    var avBg=isCoach?'#00a884':'#6366f1';
    var avHtml=p.author?.avatar
     ?'<img src="'+H.esc(p.author.avatar)+'" style="width:100%;height:100%;border-radius:50%;object-fit:cover">'
     :(name[0]||'?').toUpperCase();

    return '<div class="wfc-card" style="margin-bottom:8px" data-post-id="'+p.id+'">'+
     '<div class="wfc-head">'+
      '<div class="wfc-av" style="background:'+avBg+'">'+avHtml+'</div>'+
      '<div style="flex:1;min-width:0">'+
       '<div class="wfc-name">'+H.esc(name)+(isCoach?' <span class="wfc-badge">Coach</span>':'')+'</div>'+
       '<div class="wfc-time">'+formatTimeSimple(p.created_at)+'</div>'+
      '</div>'+
      '<button class="bm-remove" data-id="'+p.id+'" title="Lesezeichen entfernen" style="background:none;border:none;cursor:pointer;font-size:16px;color:#00a884;padding:4px">&#128278;</button>'+
     '</div>'+
     '<div class="wfc-body">'+H.esc(content).replace(/\n/g,'<br>')+'</div>'+
     (media?'<div class="wfc-media">'+media+'</div>':'')+
    '</div>';
   }).join('');

   /* Remove-Bookmark Handler */
   box.querySelectorAll('.bm-remove').forEach(function(btn){
    btn.addEventListener('click',async function(e){
     e.stopPropagation();
     var id=btn.dataset.id;
     try{
      await API.post('/posts/'+id+'/bookmark');
      Toast.success('Lesezeichen entfernt');
      btn.closest('.wfc-card').remove();
      /* Leer-Check */
      if(!box.querySelector('.wfc-card')){
       box.innerHTML='<div class="wfc-empty"><div style="font-size:40px;margin-bottom:8px">&#128278;</div><div>Keine gemerkten Beitr\u00e4ge mehr</div></div>';
      }
     }catch(e){Toast.error('Fehler');}
    });
   });

   /* Bild-Zoom */
   box.querySelectorAll('.wfc-media img').forEach(function(img){
    img.style.cursor='zoom-in';
    img.addEventListener('click',function(){
     var ov=document.createElement('div');
     ov.style.cssText='position:fixed;inset:0;background:rgba(0,0,0,.85);display:flex;align-items:center;justify-content:center;z-index:9999;cursor:zoom-out;padding:16px';
     ov.innerHTML='<img src="'+img.src+'" style="max-width:95%;max-height:90vh;border-radius:8px;object-fit:contain">';
     ov.onclick=function(){ov.remove();};
     document.body.appendChild(ov);
    });
   });
  }
 }catch(e){
  box.innerHTML='<div class="wfc-empty">Fehler beim Laden</div>';
 }
}

function formatTimeSimple(dateStr){
 if(!dateStr)return '-';
 var d=new Date(dateStr);
 if(typeof dateStr==='string'&&!dateStr.endsWith('Z')&&dateStr.indexOf('+')===-1)
  d=new Date(dateStr.replace(' ','T')+'Z');
 if(isNaN(d.getTime()))return '-';
 var now=new Date(),diff=Math.floor((now-d)/86400000);
 if(diff===0)return 'Heute, '+d.toLocaleTimeString('de-DE',{hour:'2-digit',minute:'2-digit'});
 if(diff===1)return 'Gestern';
 if(diff<7)return ['So','Mo','Di','Mi','Do','Fr','Sa'][d.getDay()]+', '+d.toLocaleTimeString('de-DE',{hour:'2-digit',minute:'2-digit'});
 return d.toLocaleDateString('de-DE',{day:'2-digit',month:'2-digit',year:'2-digit'});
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

/* Auch auf WaDash.switchSection reagieren */
var _lastP='';
setInterval(function(){
 if(location.pathname!=='/dashboard')return;
 var box=document.getElementById('wa-items');
 if(box&&box.querySelector('[data-act="media"]')&&!box.querySelector('[data-act="bookmarks"]')){
  patchSettings();
 }
},800);

})();
