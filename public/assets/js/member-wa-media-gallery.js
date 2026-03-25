/**
 * member-wa-media-gallery.js v1.0 — Media Gallery Section
 * Shows user's uploaded media with preview + delete
 * Activated via 'media' section in WaDash
 */
(function(){
/* Register media section renderer on WaDash */
var _iv=setInterval(function(){
 if(typeof WaDash==='undefined')return;
 clearInterval(_iv);

 var origSwitch=WaDash.switchSection;
 WaDash.switchSection=function(s,isInit){
  if(s==='media'){renderMediaGallery();return;}
  origSwitch(s,isInit);
 };
},300);

async function renderMediaGallery(){
 /* Update UI */
 document.querySelectorAll('.wa-rb[data-s]').forEach(function(b){b.classList.toggle('active',b.dataset.s==='media');});
 document.querySelectorAll('.wa-mob-tabs button').forEach(function(b){b.classList.toggle('active',b.dataset.s==='media');});
 var t=document.getElementById('wa-lh-title');if(t)t.textContent='Medien';
 var fl=document.getElementById('wa-filters');if(fl)fl.innerHTML='<button class="wa-fb active" data-f="all">Alle</button><button class="wa-fb" data-f="image">Fotos</button><button class="wa-fb" data-f="video">Videos</button><button class="wa-fb" data-f="document">Dateien</button>';
 var box=document.getElementById('wa-items');if(!box)return;
 box.innerHTML='<div class="wa-empty">Lade Medien...</div>';

 /* Hide content panel */
 document.getElementById('wa-shell')?.classList.remove('wa-show-ct');

 var allMedia=[];
 try{
  var r=await API.get('/upload/my-media?limit=50');
  allMedia=r?.media||r?.files||[];
 }catch(e){
  /* Fallback: collect from posts */
  try{
   var r2=await API.get('/feed?limit=50');
   var posts=r2?.posts||[];
   posts.forEach(function(p){
    if(p.image_url&&p.user_id==State.user?.id){
     allMedia.push({id:p.id,url:p.image_url,type:'image',name:'Bild',created_at:p.created_at,source:'post',source_id:p.id});
    }
   });
  }catch(e2){}
 }

 var _filter='all';
 renderList();

 fl?.querySelectorAll('.wa-fb').forEach(function(b){
  b.addEventListener('click',function(){
   _filter=b.dataset.f;
   fl.querySelectorAll('.wa-fb').forEach(function(x){x.classList.toggle('active',x.dataset.f===_filter);});
   renderList();
  });
 });

 function renderList(){
  var items=_filter==='all'?allMedia:allMedia.filter(function(m){return m.type===_filter;});
  if(!items.length){
   box.innerHTML='<div class="wa-empty"><div style="font-size:40px;margin-bottom:8px">&#128247;</div>Keine Medien'+(allMedia.length?' in dieser Kategorie':'')+'</div>';
   return;
  }
  box.innerHTML='<div class="wa-mg-grid">'+items.map(function(m,i){
   if(m.type==='image'){
    return '<div class="wa-mg-item" data-idx="'+i+'"><img src="'+H.esc(m.url)+'" loading="lazy"><div class="wa-mg-overlay"><span>'+H.ago(m.created_at)+'</span><button class="wa-mg-del" data-idx="'+i+'" title="L\u00f6schen">&#128465;</button></div></div>';
   }else if(m.type==='video'){
    return '<div class="wa-mg-item wa-mg-vid" data-idx="'+i+'"><video src="'+H.esc(m.url)+'" preload="metadata"></video><div class="wa-mg-play">&#9654;</div><div class="wa-mg-overlay"><span>'+H.ago(m.created_at)+'</span><button class="wa-mg-del" data-idx="'+i+'">&#128465;</button></div></div>';
   }else{
    var ext=(m.name||'').split('.').pop().toUpperCase();
    return '<div class="wa-mg-file" data-idx="'+i+'"><div class="wa-mg-file-ico">'+H.esc(ext.substring(0,4))+'</div><div class="wa-mg-file-info"><div style="font-weight:600;font-size:13px">'+H.esc(m.name||'Datei')+'</div><div style="font-size:11px;opacity:.4">'+H.ago(m.created_at)+'</div></div><button class="wa-mg-del" data-idx="'+i+'">&#128465;</button></div>';
   }
  }).join('')+'</div>';

  /* Click image → fullscreen preview */
  box.querySelectorAll('.wa-mg-item img').forEach(function(img){
   img.addEventListener('click',function(){showPreview(img.src);});
  });
  /* Click video → play */
  box.querySelectorAll('.wa-mg-vid').forEach(function(v){
   v.querySelector('.wa-mg-play')?.addEventListener('click',function(){
    var vid=v.querySelector('video');if(vid){vid.controls=true;vid.play();}
   });
  });
  /* Delete */
  box.querySelectorAll('.wa-mg-del').forEach(function(btn){
   btn.addEventListener('click',async function(e){
    e.stopPropagation();
    var idx=parseInt(btn.dataset.idx);var m=items[idx];if(!m)return;
    if(!confirm('Medium l\u00f6schen?'))return;
    try{
     if(m.source==='post')await API.del('/posts/'+m.source_id);
     else if(m.id)await API.del('/upload/media/'+m.id);
     allMedia=allMedia.filter(function(x){return x!==m;});
     renderList();Toast.success('Gel\u00f6scht');
    }catch(er){Toast.error('Fehler beim L\u00f6schen');}
   });
  });
 }
}

function showPreview(src){
 var ov=document.createElement('div');
 ov.style.cssText='position:fixed;inset:0;background:rgba(0,0,0,.85);z-index:200;display:flex;align-items:center;justify-content:center;cursor:pointer';
 ov.innerHTML='<img src="'+H.esc(src)+'" style="max-width:90vw;max-height:90vh;border-radius:8px;object-fit:contain">';
 ov.addEventListener('click',function(){ov.remove();});
 document.body.appendChild(ov);
}

/* CSS for media gallery */
if(!document.getElementById('wa-mg-css')){var s=document.createElement('style');s.id='wa-mg-css';
s.textContent=
 '.wa-mg-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:3px;padding:4px}'+
 '.wa-mg-item{position:relative;aspect-ratio:1;overflow:hidden;cursor:pointer;border-radius:4px}'+
 '.wa-mg-item img,.wa-mg-item video{width:100%;height:100%;object-fit:cover}'+
 '.wa-mg-overlay{position:absolute;bottom:0;left:0;right:0;background:linear-gradient(transparent,rgba(0,0,0,.6));padding:4px 6px;display:flex;justify-content:space-between;align-items:center;opacity:0;transition:opacity .2s}'+
 '.wa-mg-item:hover .wa-mg-overlay{opacity:1}'+
 '.wa-mg-overlay span{font-size:10px;color:#fff}'+
 '.wa-mg-del{background:none;border:none;cursor:pointer;font-size:16px;padding:2px;filter:grayscale(1);transition:filter .15s}'+
 '.wa-mg-del:hover{filter:none}'+
 '.wa-mg-play{position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);width:40px;height:40px;border-radius:50%;background:rgba(0,0,0,.6);color:#fff;display:flex;align-items:center;justify-content:center;font-size:18px;cursor:pointer}'+
 '.wa-mg-vid{position:relative;aspect-ratio:1;overflow:hidden;border-radius:4px}'+
 '.wa-mg-vid video{width:100%;height:100%;object-fit:cover}'+
 '.wa-mg-file{display:flex;align-items:center;gap:10px;padding:12px 16px;border-bottom:1px solid #f0f2f5;cursor:pointer}'+
 '.wa-mg-file:hover{background:#f5f6f6}'+
 '.wa-mg-file-ico{width:40px;height:40px;border-radius:8px;background:#3b82f6;color:#fff;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;flex-shrink:0}'+
 '.wa-mg-file-info{flex:1;min-width:0}'+
 '@media(max-width:768px){.wa-mg-grid{grid-template-columns:repeat(3,1fr)}}';
document.head.appendChild(s);}
})();
