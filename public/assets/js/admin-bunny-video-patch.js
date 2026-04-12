/**
 * admin-bunny-video-patch.js v1.0
 * Patches handleUpload: Admin videos go to Bunny.net
 * Patches renderCard: Bunny embed URLs render as iframe
 */
(function(){
'use strict';

function isAdm(){return State.user&&(State.user.role==='admin'||State.user.role==='superadmin');}

/* ── Override video file input for admins ── */
document.addEventListener('change',function(e){
 if(!e.target.closest('#wfc-vid'))return;
 if(!isAdm())return;
 var file=e.target.files&&e.target.files[0];
 if(!file)return;
 e.stopImmediatePropagation();
 e.target.value='';
 adminBunnyUpload(file);
},true);

async function adminBunnyUpload(file){
 var maxMB=500;
 if(file.size>maxMB*1024*1024){Toast.error('Max '+maxMB+' MB');return;}
 var ext=file.name.split('.').pop().toLowerCase();
 if(!['mp4','webm','mov','avi','mkv'].includes(ext)){Toast.error('Nur Video-Dateien');return;}

 Toast.info('Video wird zu Bunny hochgeladen... Das kann bei gro\u00dfen Dateien etwas dauern.');
 var fd=new FormData();fd.append('file',file);

 try{
  var r=await fetch(API.base+'/admin/upload/bunny-video',{
   method:'POST',
   headers:{'Authorization':'Bearer '+State.token},
   credentials:'include',
   body:fd
  });
  if(!r.ok){
   var err=null;try{err=await r.json();}catch(x){}
   Toast.error(err?.message||'Upload fehlgeschlagen ('+r.status+')');
   return;
  }
  var d=await r.json();
  var data=d?.data||d;
  var embedUrl=data?.embed_url;
  if(!embedUrl){Toast.error('Keine Bunny-URL erhalten');return;}

  /* Set media in composer scope via DOM */
  window.__wfc_bunny_media={url:embedUrl,type:'bunny_video',thumb:data?.thumbnail_url||''};
  showBunnyPreview(embedUrl,data?.thumbnail_url);
  Toast.success('Video hochgeladen! Wird von Bunny verarbeitet.');
 }catch(ex){
  Toast.error('Upload-Fehler: '+(ex.message||'Netzwerk'));
 }
}

function showBunnyPreview(embedUrl,thumbUrl){
 var p=document.getElementById('wfc-preview');if(!p)return;
 p.style.display='flex';
 p.innerHTML='<div class="wfc-preview-item" style="position:relative">'+
  '<div style="width:140px;height:80px;background:#0f172a;border-radius:8px;display:flex;align-items:center;justify-content:center;color:#10b981;font-size:11px;font-weight:600;text-align:center;padding:6px">\uD83C\uDFA5 Bunny Video<br>bereit</div>'+
  '<button class="wfc-preview-rm" title="Entfernen">&#10005;</button>'+
 '</div>';
 p.querySelector('.wfc-preview-rm')?.addEventListener('click',function(e){
  e.preventDefault();e.stopPropagation();
  window.__wfc_bunny_media=null;
  p.innerHTML='';p.style.display='none';
 });
}

/* ── Hook Send: inject Bunny media before post ── */
document.addEventListener('click',function(e){
 if(!e.target.closest('#wfc-send'))return;
 if(!window.__wfc_bunny_media)return;
 /* Temporarily set _mediaUrl/_mediaType via textarea data attrs */
 var ta=document.getElementById('wfc-ta');if(!ta)return;
 ta.dataset.bunnyUrl=window.__wfc_bunny_media.url;
 ta.dataset.bunnyType=window.__wfc_bunny_media.type;
},true);

/* ── Patch sendPost: check for Bunny media ── */
var _origSend=null;
var _hookIv=setInterval(function(){
 var sendBtn=document.getElementById('wfc-send');
 if(!sendBtn)return;
 /* We override the click at capture phase above, now we also
    need to intercept the API.post call. Simpler: patch the send flow. */
 clearInterval(_hookIv);
},500);

/* Override API.post for /posts to include Bunny media */
var _apiPatched=false;
(function patchApi(){
 if(typeof API==='undefined'){setTimeout(patchApi,300);return;}
 if(_apiPatched)return;_apiPatched=true;
 var _origPost=API.post;
 API.post=function(url,body){
  if(url==='/posts'&&window.__wfc_bunny_media&&body){
   body.media_url=window.__wfc_bunny_media.url;
   body.media_type='bunny_video';
   window.__wfc_bunny_media=null;
   var p=document.getElementById('wfc-preview');
   if(p){p.innerHTML='';p.style.display='none';}
  }
  return _origPost.call(API,url,body);
 };
})();

/* ── Render Bunny embeds in feed ── */
if(!document.getElementById('bv-css')){
 var s=document.createElement('style');s.id='bv-css';
 s.textContent='.bv-embed{position:relative;width:100%;padding-top:56.25%;border-radius:8px;overflow:hidden;background:#000}.bv-embed iframe{position:absolute;top:0;left:0;width:100%;height:100%;border:none}';
 document.head.appendChild(s);
}

/* Patch renderMedia to handle bunny_video */
var _rmPatched=false;
(function patchRenderMedia(){
 if(typeof renderMedia==='undefined'){setTimeout(patchRenderMedia,500);return;}
 if(_rmPatched)return;_rmPatched=true;
 var _orig=renderMedia;
 window.renderMedia=function(p){
  if(p.media_type==='bunny_video'&&p.media_url){
   return '<div class="bv-embed"><iframe src="'+H.esc(p.media_url)+'?autoplay=false&preload=false" loading="lazy" allow="encrypted-media;picture-in-picture" allowfullscreen></iframe></div>';
  }
  return _orig(p);
 };
})();

})();
