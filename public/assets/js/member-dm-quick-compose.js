/**
 * member-dm-quick-compose.js v1.1
 * Ersetzt den "Nachricht"-Button im Profil-Popup (member-profile.js):
 * statt Redirect auf die (kaputte) /messages-Liste oeffnet sich ein
 * kleines Compose-Popup. Beim Senden: DM-Raum anlegen -> Nachricht posten
 * -> Toast -> schliessen. Kein Redirect.
 *
 * v1.1: robuste uid (data-uid am Button via Wrapper), saubere Fehler-Toasts
 *       statt throw/alert.
 *
 * Technik: delegierter Capture-Listener auf #mp-dm-btn faengt den Klick
 * VOR dem Original-Handler ab (stopImmediatePropagation), sodass
 * member-profile.js NICHT modifiziert werden muss.
 */
(function(){
if(window.__glDmQuickComposeLoaded)return;
window.__glDmQuickComposeLoaded=true;

/* ─── CSS ─── */
var sty=document.createElement('style');
sty.textContent=`
.gl-dmc-overlay{position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:10010;display:flex;align-items:center;justify-content:center;padding:16px;animation:glDmcFade .18s}
.gl-dmc-box{background:#fff;border-radius:18px;width:100%;max-width:400px;padding:20px;position:relative;animation:glDmcUp .22s;box-shadow:0 20px 50px rgba(0,0,0,.25)}
.dark .gl-dmc-box{background:#1e293b}
.gl-dmc-close{position:absolute;top:10px;right:12px;background:none;border:none;font-size:22px;color:#94a3b8;cursor:pointer;line-height:1}
.gl-dmc-head{display:flex;align-items:center;gap:10px;margin-bottom:14px;padding-right:24px}
.gl-dmc-av{width:40px;height:40px;border-radius:50%;object-fit:cover;flex-shrink:0}
.gl-dmc-av-ph{width:40px;height:40px;border-radius:50%;background:#e5e7eb;display:flex;align-items:center;justify-content:center;font-size:18px;color:#9ca3af;flex-shrink:0}
.gl-dmc-to{font-size:12px;color:#94a3b8;line-height:1.2}
.gl-dmc-name{font-size:16px;font-weight:700;color:#0f172a;line-height:1.3}
.dark .gl-dmc-name{color:#f1f5f9}
.gl-dmc-ta{width:100%;min-height:96px;max-height:200px;border:1px solid #e2e8f0;border-radius:12px;padding:12px;font-size:14px;font-family:inherit;resize:vertical;box-sizing:border-box;outline:none;line-height:1.45}
.gl-dmc-ta:focus{border-color:#00a884}
.dark .gl-dmc-ta{background:#0f172a;border-color:#334155;color:#e2e8f0}
.gl-dmc-foot{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-top:12px}
.gl-dmc-cnt{font-size:12px;color:#94a3b8}
.gl-dmc-send{display:inline-flex;align-items:center;gap:6px;padding:10px 22px;border-radius:10px;background:#00a884;color:#fff;border:none;font-size:14px;font-weight:600;cursor:pointer}
.gl-dmc-send:hover{background:#009674}
.gl-dmc-send:disabled{opacity:.5;cursor:not-allowed}
@keyframes glDmcFade{from{opacity:0}to{opacity:1}}
@keyframes glDmcUp{from{transform:translateY(20px);opacity:0}to{transform:translateY(0);opacity:1}}
@media(max-width:480px){.gl-dmc-box{max-width:100%;border-radius:16px}}
`;
document.head.appendChild(sty);

var MAX=2000;

function esc(s){return (window.H&&H.esc)?H.esc(s):String(s==null?'':s).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];});}
function toastOk(m){if(window.Toast&&Toast.success)Toast.success(m);}
function toastErr(m){if(window.Toast&&Toast.error)Toast.error(m);else alert(m);}

/* ─── Compose-Popup oeffnen ─── */
window.glOpenDmCompose=function(uid,name,avatar){
 if(!uid)return;
 var ov=document.createElement('div');
 ov.className='gl-dmc-overlay';
 var ini=(name||'?').trim().charAt(0).toUpperCase()||'?';
 var avH=avatar
  ?'<img class="gl-dmc-av" src="'+esc(avatar)+'">'
  :'<div class="gl-dmc-av-ph">'+esc(ini)+'</div>';
 ov.innerHTML=
  '<div class="gl-dmc-box">'+
   '<button class="gl-dmc-close" aria-label="Schliessen">&times;</button>'+
   '<div class="gl-dmc-head">'+avH+
    '<div><div class="gl-dmc-to">Nachricht an</div>'+
    '<div class="gl-dmc-name">'+esc(name||'Mitglied')+'</div></div>'+
   '</div>'+
   '<textarea class="gl-dmc-ta" id="gl-dmc-ta" maxlength="'+MAX+'" placeholder="Schreib eine Nachricht..."></textarea>'+
   '<div class="gl-dmc-foot">'+
    '<span class="gl-dmc-cnt"><span id="gl-dmc-cnt">0</span>/'+MAX+'</span>'+
    '<button class="gl-dmc-send" id="gl-dmc-send">&#10148; Senden</button>'+
   '</div>'+
  '</div>';
 document.body.appendChild(ov);

 var ta=ov.querySelector('#gl-dmc-ta');
 var cnt=ov.querySelector('#gl-dmc-cnt');
 var btn=ov.querySelector('#gl-dmc-send');
 var sending=false;

 function close(){ov.remove();}
 ov.querySelector('.gl-dmc-close').onclick=close;
 ov.addEventListener('click',function(e){if(e.target===ov)close();});
 ta.addEventListener('input',function(){cnt.textContent=ta.value.length;});
 ta.addEventListener('keydown',function(e){
  if((e.metaKey||e.ctrlKey)&&e.key==='Enter'){e.preventDefault();doSend();}
 });
 setTimeout(function(){ta.focus();},80);

 async function doSend(){
  if(sending)return;
  var txt=ta.value.trim();
  if(!txt){toastErr('Nachricht ist leer.');return;}
  if(txt.length>MAX){toastErr('Max '+MAX+' Zeichen.');return;}
  if(!uid){toastErr('Empfänger nicht erkannt.');return;}
  sending=true;btn.disabled=true;btn.innerHTML='&#8987; Senden...';
  function reset(){sending=false;btn.disabled=false;btn.innerHTML='&#10148; Senden';}
  try{
   var r=await API.post('/chat-rooms/dm/'+uid);
   // API.post liefert data.data||data → room_id liegt direkt vor
   var roomId=(r&&r.room_id)||(r&&r.data&&r.data.room_id);
   if(!roomId){reset();return;} // API.post hat bei Fehler bereits Toast gezeigt
   var sent=await API.post('/chat-rooms/'+roomId+'/messages',{content:txt});
   if(!sent){reset();return;} // dito
   close();
   toastOk('Nachricht gesendet');
  }catch(e){
   reset();
   toastErr('Senden fehlgeschlagen.');
  }
 }
 btn.addEventListener('click',doSend);
};

/* ─── Original-DM-Button abfangen (Capture-Phase) ─── */
document.addEventListener('click',function(e){
 var btn=e.target.closest('#mp-dm-btn');
 if(!btn)return;
 // Original-Handler (Redirect auf /messages) verhindern
 e.preventDefault();
 e.stopImmediatePropagation();

 var modal=btn.closest('.mp-modal');
 var ov=btn.closest('.mp-overlay');
 var name=modal?(modal.querySelector('.mp-modal-name')||{}).textContent:'';
 var avImg=modal?modal.querySelector('.mp-modal-av'):null;
 var avatar=avImg?avImg.getAttribute('src'):null;
 // uid aus Datensatz holen: am Button hinterlegt, sonst aus Profil-State
 var uid=btn.dataset.uid||window.__glLastProfileUid||null;

 if(ov)ov.remove();
 if(uid)window.glOpenDmCompose(uid,(name||'').trim(),avatar);
},true);

/* uid-Brücke: showMemberProfile bekommt uid als erstes Argument.
   Wir merken sie UND setzen sie nach dem Render direkt an den Button,
   damit der Klick-Handler die uid zuverlässig aus dataset.uid liest. */
(function wrapSmp(){
 if(window.__glSmpWrapped)return;
 if(typeof window.showMemberProfile!=='function'){
  // showMemberProfile evtl. noch nicht definiert → kurz retry
  return setTimeout(wrapSmp,300);
 }
 var _orig=window.showMemberProfile;
 window.__glSmpWrapped=true;
 window.showMemberProfile=function(uid){
  window.__glLastProfileUid=uid;
  var ret=_orig.apply(this,arguments);
  // Nach Render (Popup async) uid an Button heften
  var tries=0;
  var iv=setInterval(function(){
   tries++;
   var b=document.getElementById('mp-dm-btn');
   if(b){b.dataset.uid=uid;clearInterval(iv);}
   if(tries>20)clearInterval(iv);
  },120);
  return ret;
 };
})();
})();
