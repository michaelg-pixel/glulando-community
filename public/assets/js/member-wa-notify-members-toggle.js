/**
 * member-wa-notify-members-toggle.js v1.1
 * v1.1 (2026-06-26): FIX Anker. v1.0 zielte auf #wfc-composer/.wfc-comp-btns /
 *   #sf-composer — die existieren im WA-Feed-Composer NICHT. Der echte
 *   Feed-Composer ist #wa-composer mit Button-Leiste .wa-composer-actions und
 *   KI-Button #wa-ai-btn (siehe community-wa-feed.js). Toggle haengt jetzt
 *   direkt neben #wa-ai-btn.
 * v1.0: Admin-only Toggle "Member benachrichtigen".
 *
 * Beim Posten kann der Admin festlegen, dass aktive Member eine
 * Benachrichtigung erhalten (In-App + Push). Gedacht v.a. fuer Kurs-Posts.
 * Sendet notify_members:1 mit dem /posts-Request. Backend (PostController
 * v4.19) ruft PostBroadcastService::broadcastNewPost() auf.
 *
 *  - kein Backend-Schema-Change, kein Eingriff in bestehende Dateien
 *  - gl-Praefix fuer alle Marker/CSS (kein Klau durch injizierte Styles)
 */
(function(){
'use strict';

var _active = false; // Toggle-Zustand fuer den naechsten Post

/* Direkter State-Zugriff (NICHT window.State — das ist undefined). */
function isAdmin(){
  try { var r = (State && State.user && State.user.role) || ''; return r === 'admin' || r === 'superadmin'; }
  catch(e){ return false; }
}

/* CSS einmalig — orange Akzent. Kompakt, passt zur .wa-composer-actions-Leiste. */
if(!document.getElementById('gl-nmt-css')){
  var s=document.createElement('style');s.id='gl-nmt-css';
  s.textContent=
    '.gl-nmt-btn{display:inline-flex;align-items:center;gap:5px;padding:4px 9px;border-radius:14px;border:1px solid var(--border,#33415540);'+
    'background:transparent;cursor:pointer;font-size:12px;color:var(--text,#9ca3af);font-family:inherit;font-weight:600;'+
    'white-space:nowrap;line-height:1;height:28px;-webkit-tap-highlight-color:transparent;transition:background .15s,color .15s,border-color .15s}'+
    '.gl-nmt-btn:hover{background:rgba(249,115,22,.08)}'+
    '.gl-nmt-btn.gl-nmt-on{background:#f97316;color:#fff;border-color:#f97316}'+
    '.gl-nmt-btn .gl-nmt-dot{width:7px;height:7px;border-radius:50%;background:#9ca3af;flex-shrink:0;transition:background .15s}'+
    '.gl-nmt-btn.gl-nmt-on .gl-nmt-dot{background:#fff}';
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
  b.title='Aktive Member ueber diesen Beitrag benachrichtigen (In-App + Push)';
  b.innerHTML='<span class="gl-nmt-dot"></span><span>Benachrichtigen</span>';
  b.onclick=function(e){
    e.preventDefault();e.stopPropagation();
    _active=!_active;
    repaint();
    if(typeof Toast!=='undefined'){
      if(_active) Toast.success('Member werden benachrichtigt');
      else Toast.info('Keine Benachrichtigung');
    }
  };
  return b;
}

function tryInject(){
  if(!isAdmin()) return;
  var comp=document.getElementById('wa-composer');
  if(!comp) return;
  if(comp.querySelector('button[data-gl-nmt]')) return;
  // Anker: KI-Button #wa-ai-btn (linke Aktionsgruppe). Fallback: linke Gruppe
  // (erstes div in .wa-composer-actions).
  var aiBtn=comp.querySelector('#wa-ai-btn');
  var btn=makeBtn();
  if(aiBtn && aiBtn.parentNode){
    aiBtn.parentNode.appendChild(btn);
  } else {
    var actions=comp.querySelector('.wa-composer-actions');
    var leftGroup=actions ? actions.querySelector('div') : null;
    if(leftGroup){ leftGroup.appendChild(btn); }
    else { return; }
  }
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

/* MutationObserver fuer schnelles Einhaengen + setInterval als Fallback /
   State-Reset wenn Composer verschwindet (Seitenwechsel). */
var _obs=new MutationObserver(function(){ tryInject(); });
_obs.observe(document.body,{childList:true,subtree:true});
setTimeout(tryInject,600);
setTimeout(tryInject,1800);

setInterval(function(){
  tryInject();
  if(_active && !document.getElementById('wa-composer')){ _active=false; }
},800);

console.log('[gl-nmt] v1.1 ready');
})();
