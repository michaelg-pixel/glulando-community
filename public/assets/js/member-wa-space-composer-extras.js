/**
 * member-wa-space-composer-extras.js v1.1
 * v1.1 (26.05.2026): Video-UPLOAD (#sf-vid) wird im Space-Composer entfernt.
 *      Admin darf KEINE Videos hochladen, nur Video-LINK hinterlegen.
 * v1.0: Bringt Video-Link + Umfrage in den Space-Composer (#sf-composer).
 *  - Video-Link: eigener Embed-Dialog, haengt media_url nur im Space an /posts.
 *  - Umfrage: dieser Button traegt .wce-btn[data-wce-pos=left] -> der bestehende
 *    admin-poll-post-btn.js-Observer haengt seinen Umfrage-Button automatisch
 *    daneben (kein Modal-Nachbau noetig).
 * Beide laufen ueber den globalen /posts-Hook -> landen via space_id (aus dem
 * Space-doPost) korrekt im Space. Kein Backend-Change noetig.
 * HINWEIS: "Geplant" folgt separat -> braucht scheduled_posts.space_id im Backend.
 */
(function(){
'use strict';
var _embed=null;

function toEmbed(u){
 u=(u||'').trim();
 var yt=u.match(/(?:youtube\.com\/watch\?v=|youtu\.be\/)([a-zA-Z0-9_-]{11})/);
 if(yt)return 'https://www.youtube.com/embed/'+yt[1];
 var vi=u.match(/vimeo\.com\/(\d+)/);
 if(vi)return 'https://player.vimeo.com/video/'+vi[1];
 if(/^https?:\/\/.+\.(mp4|webm)/i.test(u))return u;
 if(/^https:\/\//i.test(u))return u;
 return null;
}

function markActive(a){
 var b=document.getElementById('scv-vbtn');if(!b)return;
 if(a){b.style.background='#d1fae5';b.style.color='#065f46';}
 else{b.style.background='#f3f4f6';b.style.color='#374151';}
}

function showDialog(){
 var old=document.getElementById('scv-ov');if(old)old.remove();
 var ov=document.createElement('div');ov.id='scv-ov';
 ov.style.cssText='position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:99999;display:flex;align-items:flex-end;justify-content:center';
 ov.innerHTML='<div style="background:#fff;border-radius:16px 16px 0 0;padding:20px 18px 28px;width:100%;max-width:520px">'+
  '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px">'+
   '<b style="font-size:15px;color:#111b21">\uD83D\uDCF9 Video-Link einf\u00fcgen</b>'+
   '<button id="scv-x" style="background:none;border:none;font-size:22px;cursor:pointer;color:#54656f">\u2715</button></div>'+
  '<div style="font-size:12px;color:#54656f;margin-bottom:10px">YouTube \u00b7 Vimeo \u00b7 oder https-Link</div>'+
  '<input id="scv-u" type="url" placeholder="https://www.youtube.com/watch?v=..." style="width:100%;padding:11px 14px;border:1.5px solid #d1d7db;border-radius:10px;font-size:14px;box-sizing:border-box;font-family:inherit">'+
  '<div id="scv-p" style="margin-top:10px;display:none"><iframe id="scv-if" src="" style="width:100%;height:180px;border-radius:8px;border:none" allowfullscreen></iframe></div>'+
  '<button id="scv-ok" style="margin-top:14px;width:100%;padding:12px;background:#00a884;color:#fff;border:none;border-radius:10px;font-size:15px;font-weight:600;cursor:pointer">\u00dcbernehmen</button></div>';
 document.body.appendChild(ov);
 var inp=ov.querySelector('#scv-u'),pv=ov.querySelector('#scv-p'),ifr=ov.querySelector('#scv-if'),t;
 inp.addEventListener('input',function(){clearTimeout(t);t=setTimeout(function(){var e=toEmbed(inp.value);if(e){ifr.src=e;pv.style.display='block';}else pv.style.display='none';},600);});
 ov.querySelector('#scv-x').onclick=function(){ov.remove();};
 ov.addEventListener('click',function(e){if(e.target===ov)ov.remove();});
 ov.querySelector('#scv-ok').onclick=function(){
  var e=toEmbed(inp.value);
  if(!e){if(typeof Toast!=='undefined')Toast.error('Ung\u00fcltige URL');return;}
  _embed=e;ov.remove();markActive(true);
  if(typeof Toast!=='undefined')Toast.success('Video bereit \u2013 jetzt "Posten" dr\u00fccken');
 };
 setTimeout(function(){inp.focus();},50);
}

/* Video-Link-Button einhaengen + Video-UPLOAD entfernen.
   Der Button dient zugleich als wce-Anker fuer admin-poll-post-btn.js (Umfrage). */
function injectAnchor(){
 var comp=document.getElementById('sf-composer');
 if(!comp||comp.style.display==='none')return;
 /* Video-Upload dauerhaft entfernen (nur Link erlaubt) */
 var vid=comp.querySelector('#sf-vid');
 if(vid){var lbl=vid.closest('label');(lbl||vid).remove();}
 var btns=comp.querySelector('.wfc-comp-btns');if(!btns)return;
 if(comp.querySelector('#scv-vbtn'))return;
 var b=document.createElement('button');
 b.type='button';b.id='scv-vbtn';b.className='wce-btn';b.dataset.wcePos='left';
 b.style.cssText='display:flex;align-items:center;gap:4px;padding:5px 10px;border-radius:8px;border:none;background:#f3f4f6;cursor:pointer;font-size:12px;color:#374151;font-family:inherit;font-weight:500;white-space:nowrap';
 b.innerHTML='\uD83D\uDCF9 Video-Link';
 b.onclick=function(e){e.preventDefault();e.stopPropagation();showDialog();};
 btns.appendChild(b);
}

/* globaler /posts-Hook: Embed nur anhaengen wenn im Space gesetzt */
(function hook(){
 if(typeof API==='undefined'||!API.post){setTimeout(hook,200);return;}
 if(API._scvHooked)return;API._scvHooked=true;
 var orig=API.post.bind(API);
 API.post=function(path,body,opts){
  var isPost=(path==='/posts'||path==='posts');
  if(isPost&&_embed&&body&&!body.media_url){body.media_url=_embed;body.media_type='bunny_video';}
  var p=orig(path,body,opts);
  if(isPost&&_embed){Promise.resolve(p).finally(function(){_embed=null;markActive(false);});}
  return p;
 };
})();

/* Poll- & wce-Patches nutzen identisches Muster (Guard verhindert Loop).
   setInterval statt body-MutationObserver -> kein Infinite-Loop-Risiko. */
setInterval(function(){
 injectAnchor();
 if(_embed){var c=document.getElementById('sf-composer');if(!c||c.style.display==='none')_embed=null;}
},600);

console.log('[scv] v1.1 ready');
})();
