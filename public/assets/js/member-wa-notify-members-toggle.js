/**
 * member-wa-notify-members-toggle.js v1.0
 * Admin-only Toggle im Community-Composer: "Member benachrichtigen".
 *
 * Beim Posten (Feed ODER Space) kann der Admin festlegen, dass aktive
 * Member eine Benachrichtigung erhalten (In-App + Push). Gedacht v.a. fuer
 * Kurs-Posts ("neuer Kurs in der Community").
 * Sendet notify_members:1 mit dem /posts-Request. Backend (PostController
 * v4.19) ruft PostBroadcastService::broadcastNewPost() auf.
 *
 * Muster identisch zu member-wa-space-feed-toggle.js v1.1:
 *  - Button als Nachbar im Composer (#wfc-composer Feed + #sf-composer Space)
 *  - globaler /posts-Hook haengt notify_members nur an wenn aktiv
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

/* CSS einmalig — orange Akzent, klar abgegrenzt vom gruenen "Im Feed"-Toggle */
if(!document.getElementById('gl-nmt-css')){
  var s=document.createElement('style');s.id='gl-nmt-css';
  s.textContent=
    '.gl-nmt-btn{display:inline-flex;align-items:center;gap:5px;padding:5px 10px;border-radius:8px;border:none;'+
    'background:#f3f4f6;cursor:pointer;font-size:12px;color:#374151;font-family:inherit;font-weight:500;'+
    'white-space:nowrap;line-height:1;height:32px;-webkit-tap-highlight-color:transparent;transition:background .15s,color .15s}'+
    '.gl-nmt-btn:hover{background:#e5e7eb}'+
    '.gl-nmt-btn.gl-nmt-on{background:#ffedd5;color:#9a3412}'+
    '.gl-nmt-btn .gl-nmt-dot{width:7px;height:7px;border-radius:50%;background:#9ca3af;flex-shrink:0;transition:background .15s}'+
    '.gl-nmt-btn.gl-nmt-on .gl-nmt-dot{background:#f97316}';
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

/* Anker: bevorzugt .wfc-comp-btns (Bild/KI-Button-Leiste, existiert in beiden
   Composern), sonst linker .wce-btn. */
function findAnchor(comp){
  var btns=comp.querySelector('.wfc-comp-btns');
  if(btns) return btns;
  var wce=comp.querySelector('.wce-btn[data-wce-pos="left"]');
  if(wce) return wce;
  return null;
}

function injectInto(compId){
  var comp=document.getElementById(compId);
  if(!comp) return;
  if(comp.querySelector('button[data-gl-nmt]')) return;
  var anchor=findAnchor(comp);
  if(!anchor) return;
  var btn=makeBtn();
  if(anchor.classList && anchor.classList.contains('wfc-comp-btns')){
    anchor.appendChild(btn);
  } else if(anchor.parentNode){
    anchor.parentNode.insertBefore(btn, anchor.nextSibling);
  } else {
    return;
  }
  repaint();
}

function tryInject(){
  if(!isAdmin()) return;
  injectInto('wfc-composer'); // Feed-Composer
  injectInto('sf-composer');  // Space-Composer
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
   State-Reset bei Composer-Schliessen. */
var _obs=new MutationObserver(function(){ tryInject(); });
_obs.observe(document.body,{childList:true,subtree:true});
setTimeout(tryInject,600);
setTimeout(tryInject,1800);

setInterval(function(){
  tryInject();
  if(_active){
    var f=document.getElementById('wfc-composer');
    var sp=document.getElementById('sf-composer');
    if(!f && !sp){ _active=false; }
  }
},800);

console.log('[gl-nmt] v1.0 ready');
})();
