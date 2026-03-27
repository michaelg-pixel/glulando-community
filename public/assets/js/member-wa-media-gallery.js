/**
 * member-wa-media-gallery.js v1.2 — Media Gallery Section
 * v1.2: + "Alle loeschen" Button (einzeln + Bulk-Delete)
 * v1.1: Uses /upload/my-media endpoint, proper delete
 */
(function(){
var _iv=setInterval(function(){
 if(typeof WaDash==='undefined')return;clearInterval(_iv);
 var origSwitch=WaDash.switchSection;
 WaDash.switchSection=function(s,isInit){
  if(s==='media'){renderMediaGallery();return;}
  origSwitch(s,isInit);
 };
},300);

async function renderMediaGallery(){
 document.querySelectorAll('.wa-rb[data-s]').forEach(function(b){b.classList.toggle('active',b.dataset.s==='media');});
 document.querySelectorAll('.wa-mob-tabs button').forEach(function(b){b.classList.toggle('active',b.dataset.s==='media');});
 var t=document.getElementById('wa-lh-title');if(t)t.textContent='Medien';

 var fl=document.getElementById('wa-filters');
 if(fl)fl.innerHTML=
  '<button class="wa-fb active" data-f="all">Alle</button>'+
  '<button class="wa-fb" data-f="image">Fotos</button>'+
  '<button class="wa-fb" data-f="video">Videos</button>'+
  '<button class="wa-fb" data-f="document">Dateien</button>';

 var box=document.getElementById('wa-items');if(!box)return;
 box.innerHTML='<div class="wa-empty">Lade Medien...</div>';
 document.getElementById('wa-shell')?.classList.remove('wa-show-ct');

 var allMedia=[];
 try{
  var r=await API.get('/upload/my-media');
  allMedia=r?.media||[];
 }catch(e){allMedia=[];}

 var _filter='all';
 renderList();

 fl?.querySelectorAll('.wa-fb').forEach(function(b){
  b.addEventListener('click',function(){
   _filter=b.dataset.f;
   fl.querySelectorAll('.wa-fb').forEach(function(x){x.classList.toggle('active',x.dataset.f===_filter);});
   renderList();
  });
 });

 function getFilteredItems(){
  return _filter==='all' ? allMedia : allMedia.filter(function(m){return m.type===_filter;});
 }

 function renderList(){
  var items=getFilteredItems();

  if(!items.length){
   box.innerHTML='<div class="wa-empty"><div style="font-size:40px;margin-bottom:8px">&#128247;</div>Keine Medien'+(allMedia.length?' in dieser Kategorie':'')+'<div style="margin-top:12px;font-size:12px;opacity:.5">Lade Fotos, Videos oder Dateien hoch</div></div>';
   return;
  }

  // Toolbar mit "Alle löschen" Button
  var toolbar='<div class="wa-mg-toolbar">'+
   '<span style="font-size:12px;color:#8696a0">'+items.length+' Medium'+(items.length!==1?'ien':'')+'</span>'+
   '<button class="wa-mg-del-all" style="background:none;border:1px solid #ef4444;color:#ef4444;border-radius:8px;padding:4px 12px;font-size:12px;cursor:pointer;font-family:inherit;transition:all .15s" onmouseover="this.style.background=\'#ef4444\';this.style.color=\'#fff\'" onmouseout="this.style.background=\'none\';this.style.color=\'#ef4444\'">&#128465; Alle l\u00f6schen</button>'+
  '</div>';

  box.innerHTML=toolbar+'<div class="wa-mg-grid">'+items.map(function(m,i){
   if(m.type==='image'){
    return '<div class="wa-mg-item" data-idx="'+i+'"><img src="'+H.esc(m.url)+'" loading="lazy"><div class="wa-mg-overlay"><span>'+H.ago(m.created_at)+'</span><button class="wa-mg-del" data-idx="'+i+'">&#128465;</button></div></div>';
   }else if(m.type==='video'){
    return '<div class="wa-mg-item wa-mg-vid" data-idx="'+i+'"><video src="'+H.esc(m.url)+'" preload="metadata"></video><div class="wa-mg-play">&#9654;</div><div class="wa-mg-overlay"><span>'+H.ago(m.created_at)+'</span><button class="wa-mg-del" data-idx="'+i+'">&#128465;</button></div></div>';
   }else{
    var ext=(m.name||'file').split('.').pop().toUpperCase();
    return '<div class="wa-mg-file" data-idx="'+i+'"><div class="wa-mg-file-ico">'+H.esc(ext.substring(0,4))+'</div><div class="wa-mg-file-info"><div style="font-weight:600;font-size:13px">'+H.esc(m.name||'Datei')+'</div><div style="font-size:11px;opacity:.4">'+H.ago(m.created_at)+'</div></div><a href="'+H.esc(m.url)+'" target="_blank" style="font-size:13px;color:#00a884;text-decoration:none;margin-right:8px">&#8599;</a><button class="wa-mg-del" data-idx="'+i+'" style="font-size:18px;background:none;border:none;cursor:pointer;opacity:.4">&#128465;</button></div>';
   }
  }).join('')+'</div>';

  // Einzelnes Medium löschen
  box.querySelectorAll('.wa-mg-del').forEach(function(btn){
   btn.addEventListener('click',async function(e){
    e.stopPropagation();
    var idx=parseInt(btn.dataset.idx);
    var m=items[idx];if(!m)return;
    if(!confirm('Medium l\u00f6schen?'))return;
    btn.disabled=true;
    try{
     await API.del('/upload/media/'+m.id);
     allMedia=allMedia.filter(function(x){return x.id!==m.id;});
     renderList();
     Toast.success('Gel\u00f6scht');
    }catch(er){
     btn.disabled=false;
     Toast.error('Fehler beim L\u00f6schen');
    }
   });
  });

  // Alle löschen (aktiver Filter oder alle)
  box.querySelector('.wa-mg-del-all')?.addEventListener('click',async function(){
   var count=items.length;
   var label=_filter==='all'?'alle '+count+' Medien':count+' '+(_filter==='image'?'Fotos':_filter==='video'?'Videos':'Dateien');
   if(!confirm('Wirklich '+label+' unwiderruflich l\u00f6schen?'))return;

   var btn=this;
   btn.disabled=true;
   btn.textContent='L\u00f6sche...';

   try{
    // Payload: type nur mitschicken wenn Filter aktiv
    var body=(_filter!=='all')?{type:_filter}:{};
    var res=await API.del('/upload/media/all',body);
    var deleted=res?.data?.deleted||res?.deleted||count;
    // Lokal entfernen
    if(_filter==='all'){
     allMedia=[];
    }else{
     allMedia=allMedia.filter(function(m){return m.type!==_filter;});
    }
    renderList();
    Toast.success(deleted+' Medium/Medien gel\u00f6scht');
   }catch(er){
    btn.disabled=false;
    btn.textContent='\uD83D\uDDD1\uFE0F Alle l\u00f6schen';
    Toast.error('Fehler beim L\u00f6schen');
   }
  });

  // Bild-Vorschau
  box.querySelectorAll('.wa-mg-item img').forEach(function(img){
   img.addEventListener('click',function(){showPreview(img.src);});
  });
  // Video abspielen
  box.querySelectorAll('.wa-mg-vid .wa-mg-play').forEach(function(btn){
   btn.addEventListener('click',function(){var v=btn.parentElement.querySelector('video');if(v){v.controls=true;v.play();btn.style.display='none';}});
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

// API.del mit optionalem Body
if(!API._delWithBodyPatched){
 API._delWithBodyPatched=true;
 var _origDel=API.del.bind(API);
 API.del=function(url,body){
  if(body&&Object.keys(body).length>0){
   return fetch(API.base+url,{
    method:'DELETE',
    headers:{'Content-Type':'application/json','Authorization':'Bearer '+State.token},
    credentials:'include',
    body:JSON.stringify(body)
   }).then(function(r){return r.json();}).then(function(d){return d?.data||d||null;}).catch(function(){return null;});
  }
  return _origDel(url);
 };
}

if(!document.getElementById('wa-mg-css')){var s=document.createElement('style');s.id='wa-mg-css';
s.textContent=
 '.wa-mg-toolbar{display:flex;align-items:center;justify-content:space-between;padding:8px 12px 4px;flex-shrink:0}'+
 '.wa-mg-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:3px;padding:4px}'+
 '.wa-mg-item{position:relative;aspect-ratio:1;overflow:hidden;cursor:pointer;border-radius:4px}'+
 '.wa-mg-item img,.wa-mg-item video{width:100%;height:100%;object-fit:cover}'+
 '.wa-mg-overlay{position:absolute;bottom:0;left:0;right:0;background:linear-gradient(transparent,rgba(0,0,0,.6));padding:6px 8px;display:flex;justify-content:space-between;align-items:center;opacity:0;transition:opacity .2s}'+
 '.wa-mg-item:hover .wa-mg-overlay{opacity:1}'+
 '.wa-mg-overlay span{font-size:10px;color:#fff}'+
 '.wa-mg-overlay .wa-mg-del{background:none;border:none;cursor:pointer;font-size:18px;color:#fff;opacity:.7;padding:2px}'+
 '.wa-mg-overlay .wa-mg-del:hover{opacity:1}'+
 '.wa-mg-play{position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);width:40px;height:40px;border-radius:50%;background:rgba(0,0,0,.6);color:#fff;display:flex;align-items:center;justify-content:center;font-size:18px;cursor:pointer}'+
 '.wa-mg-vid{position:relative;aspect-ratio:1;overflow:hidden;border-radius:4px}'+
 '.wa-mg-vid video{width:100%;height:100%;object-fit:cover}'+
 '.wa-mg-file{display:flex;align-items:center;gap:10px;padding:12px 16px;border-bottom:1px solid #f0f2f5}'+
 '.wa-mg-file:hover{background:#f5f6f6}'+
 '.wa-mg-file-ico{width:40px;height:40px;border-radius:8px;background:#3b82f6;color:#fff;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;flex-shrink:0}'+
 '.wa-mg-file-info{flex:1;min-width:0}';
document.head.appendChild(s);}
})();
