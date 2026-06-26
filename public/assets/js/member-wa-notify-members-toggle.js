/**
 * member-wa-notify-members-toggle.js v1.3
 * v1.3 (2026-06-26): UX — Toast-Texte verdeutlichen, dass der Versand erst
 *   BEIM SENDEN passiert (vorher "Member werden benachrichtigt" klang, als sei
 *   es schon geschehen, obwohl nur der Toggle umgelegt wurde).
 * v1.2 (2026-06-26): FIX Anker grundlegend. Es gibt MEHRERE Composer-Varianten
 *   (wfc-ta/wa-input/wa-post-ta/cf-post-ta). Statt eine ID zu raten, haengt sich
 *   das Toggle jetzt neben die bereits zuverlaessig platzierten wce-Buttons
 *   (member-wa-composer-extras.js: .wce-btn[data-wce-pos="left"], konkret den
 *   "Geplant"-Button .wce-later-btn). Wo die erscheinen, erscheint auch dieser.
 * v1.1/v1.0: zielten auf #wa-composer / #wfc-composer (existieren so nicht).
 *
 * Sendet notify_members:1 mit dem /posts-Request. Backend (PostController
 * v4.19) ruft PostBroadcastService::broadcastNewPost() auf.
 * Admin-only. gl-Praefix fuer alle Marker/CSS.
 */
(function(){
'use strict';

var _active = false; // Toggle-Zustand fuer den naechsten Post

function isAdmin(){
  try { var r = (State && State.user && State.user.role) || ''; return r === 'admin' || r === 'superadmin'; }
  catch(e){ return false; }
}

/* CSS einmalig — Stil exakt wie die wce-Buttons (makeStyledBtn), damit es sich
   nahtlos in die Button-Leiste einreiht. Orange im aktiven Zustand. */
if(!document.getElementById('gl-nmt-css')){
  var s=document.createElement('style');s.id='gl-nmt-css';
  s.textContent=
    '.gl-nmt-btn{background:#f3f4f6;border:none;border-radius:8px;padding:6px 12px;cursor:pointer;'+
    'font-size:13px;display:inline-flex;align-items:center;gap:6px;color:#374151;font-family:inherit;'+
    'font-weight:500;line-height:1;height:32px;white-space:nowrap;-webkit-tap-highlight-color:transparent;'+
    'transition:background .15s,color .15s}'+
    '.gl-nmt-btn:hover{background:#e5e7eb}'+
    '.gl-nmt-btn.gl-nmt-on{background:#f97316;color:#fff}'+
    '.gl-nmt-btn.gl-nmt-on:hover{background:#ea6a0c}';
  document.head.appendChild(s);
}

function repaint(){
  document.querySelectorAll('.gl-nmt-btn').forEach(function(b){
    if(_active) b.classList.add('gl-nmt-on'); else b.classList.remove('gl-nmt-on');
  });
}

function makeBtn(){
  var b=document.createElement('button');
  b.type='button';
  b.className='gl-nmt-btn';
  b.dataset.glNmt='1';
  b.title='Aktive Member ueber diesen Beitrag benachrichtigen (In-App + Push). Versand erfolgt beim Senden.';
  b.innerHTML='<span style="font-size:15px;line-height:1">\uD83D\uDCE2</span><span>Benachrichtigen</span>';
  b.onclick=function(e){
    e.preventDefault();e.stopPropagation();
    _active=!_active;
    repaint();
    if(typeof Toast!=='undefined'){
      if(_active) Toast.success('Aktiv: Beim Senden werden Member benachrichtigt');
      else Toast.info('Aus: Keine Benachrichtigung beim Senden');
    }
  };
  return b;
}

/* Haengt das Toggle neben die wce-Buttons (Geplant/Video-Link). Diese werden
   von member-wa-composer-extras.js zuverlaessig in ALLEN Composer-Varianten
   platziert — wir nutzen sie als Anker. */
function tryInject(){
  if(!isAdmin()) return;
  // schon platziert + noch sichtbar?
  var existing = document.querySelector('.gl-nmt-btn[data-gl-nmt]');
  if(existing && existing.offsetParent) return;

  // Anker: "Geplant"-Button, sonst irgendein linker wce-Button.
  var anchor = document.querySelector('.wce-later-btn[data-wce-pos="left"]')
            || document.querySelector('.wce-btn[data-wce-pos="left"]');
  if(!anchor || !anchor.parentNode || !anchor.offsetParent) return;

  // evtl. verwaiste (unsichtbare) alte Instanzen entfernen
  document.querySelectorAll('.gl-nmt-btn').forEach(function(b){ if(!b.offsetParent) b.remove(); });
  if(document.querySelector('.gl-nmt-btn[data-gl-nmt]')) { repaint(); return; }

  var btn=makeBtn();
  anchor.parentNode.insertBefore(btn, anchor.nextSibling);
  repaint();
}

/* globaler /posts-Hook: notify_members nur anhaengen wenn aktiv */
(function hook(){
  if(typeof API==='undefined'||!API.post){setTimeout(hook,200);return;}
  if(API._glNmtHooked)return;API._glNmtHooked=true;
  var orig=API.post.bind(API);
  API.post=function(path,body,opts){
    var isPost=(path==='/posts'||path==='posts');
    if(isPost&&_active&&body){
      body.notify_members=1;
    }
    var p=orig(path,body,opts);
    if(isPost&&_active){
      Promise.resolve(p).finally(function(){ _active=false; repaint(); });
    }
    return p;
  };
})();

var _obs=new MutationObserver(function(){ tryInject(); });
_obs.observe(document.body,{childList:true,subtree:true});
setTimeout(tryInject,800);
setTimeout(tryInject,2000);
setTimeout(tryInject,3500);

setInterval(function(){
  tryInject();
  // Reset wenn keine wce-Buttons mehr sichtbar (Composer/Seite weg)
  if(_active && !document.querySelector('.wce-btn[data-wce-pos="left"]')){ _active=false; }
},900);

console.log('[gl-nmt] v1.3 ready');
})();
