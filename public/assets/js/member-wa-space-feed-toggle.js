/**
 * member-wa-space-feed-toggle.js v1.0
 * Admin-only Toggle im Space-Composer: "Auch im Feed anzeigen".
 * Beim Posten in einen Space kann der Admin festlegen, dass der Beitrag
 * zusaetzlich im Hauptfeed erscheint (Post bleibt im Space sichtbar).
 *
 * Sendet show_in_feed:1 mit dem /posts-Request. Backend (PostController v4.17)
 * speichert das als metadata.show_in_feed=true und nimmt den Post in feed() auf.
 *
 * Muster identisch zu admin-poll-post-btn.js / member-wa-space-composer-extras.js:
 *  - Button als .wce-btn[data-wce-pos=left]-Nachbar im Space-Composer (#sf-composer)
 *  - globaler /posts-Hook haengt show_in_feed nur an wenn aktiv UND space_id gesetzt
 *  - kein Backend-Schema-Change, kein Eingriff in bestehende Dateien
 *
 * Greift NUR im Space-Composer (#sf-composer), NICHT im Feed-Composer
 * (#wfc-composer) — dort waeren Posts ohnehin im Feed.
 */
(function(){
'use strict';

var _active = false; // Toggle-Zustand fuer den naechsten Post

function isAdmin(){
  try { var r = (window.State && State.user && State.user.role) || ''; return r === 'admin' || r === 'superadmin'; }
  catch(e){ return false; }
}

/* CSS einmalig */
if(!document.getElementById('gl-sft-css')){
  var s=document.createElement('style');s.id='gl-sft-css';
  s.textContent=
    '.gl-sft-btn{display:inline-flex;align-items:center;gap:5px;padding:5px 10px;border-radius:8px;border:none;'+
    'background:#f3f4f6;cursor:pointer;font-size:12px;color:#374151;font-family:inherit;font-weight:500;'+
    'white-space:nowrap;line-height:1;height:32px;-webkit-tap-highlight-color:transparent;transition:background .15s,color .15s}'+
    '.gl-sft-btn:hover{background:#e5e7eb}'+
    '.gl-sft-btn.gl-sft-on{background:#d1fae5;color:#065f46}'+
    '.gl-sft-btn .gl-sft-dot{width:7px;height:7px;border-radius:50%;background:#9ca3af;flex-shrink:0;transition:background .15s}'+
    '.gl-sft-btn.gl-sft-on .gl-sft-dot{background:#10b981}';
  document.head.appendChild(s);
}

function repaint(){
  document.querySelectorAll('.gl-sft-btn').forEach(function(b){
    if(_active) b.classList.add('gl-sft-on'); else b.classList.remove('gl-sft-on');
  });
}

function makeBtn(){
  var b=document.createElement('button');
  b.type='button';
  b.className='gl-sft-btn';
  b.dataset.glSft='1';
  b.title='Beitrag zusaetzlich im Haupt-Feed anzeigen';
  b.innerHTML='<span class="gl-sft-dot"></span><span>Im Feed</span>';
  b.onclick=function(e){
    e.preventDefault();e.stopPropagation();
    _active=!_active;
    repaint();
    if(typeof Toast!=='undefined'){
      if(_active) Toast.success('Erscheint zusaetzlich im Feed');
      else Toast.info('Nur im Space sichtbar');
    }
  };
  return b;
}

/* Anker: der Space-Composer setzt einen .wce-btn[data-wce-pos=left]
   (Video-Link-Button aus member-wa-space-composer-extras.js). */
function findAnchor(comp){
  var wce=comp.querySelector('.wce-btn[data-wce-pos="left"]');
  if(wce&&wce.offsetParent) return wce;
  var btns=comp.querySelector('.wfc-comp-btns');
  return btns||null;
}

function tryInject(){
  if(!isAdmin()) return;
  var comp=document.getElementById('sf-composer');
  if(!comp||comp.style.display==='none') return;
  var existing=comp.querySelector('button[data-gl-sft]');
  if(existing&&existing.offsetParent) return;
  var anchor=findAnchor(comp);
  if(!anchor) return;
  var btn=makeBtn();
  if(anchor.classList&&anchor.classList.contains('wfc-comp-btns')){
    anchor.appendChild(btn);
  } else if(anchor.parentNode){
    anchor.parentNode.insertBefore(btn, anchor.nextSibling);
  } else {
    return;
  }
  repaint();
}

/* globaler /posts-Hook: show_in_feed nur anhaengen wenn aktiv UND space_id gesetzt */
(function hook(){
  if(typeof API==='undefined'||!API.post){setTimeout(hook,200);return;}
  if(API._glSftHooked)return;API._glSftHooked=true;
  var orig=API.post.bind(API);
  API.post=function(path,body,opts){
    var isPost=(path==='/posts'||path==='posts');
    if(isPost&&_active&&body&&body.space_id){
      body.show_in_feed=1;
    }
    var p=orig(path,body,opts);
    if(isPost&&_active){
      Promise.resolve(p).finally(function(){ _active=false; repaint(); });
    }
    return p;
  };
})();

/* Inject + Reset bei Composer-Wechsel (setInterval-Muster, kein Body-Observer-Loop) */
setInterval(function(){
  tryInject();
  if(_active){
    var c=document.getElementById('sf-composer');
    if(!c||c.style.display==='none'){ _active=false; }
  }
},600);

console.log('[gl-sft] v1.0 ready');
})();
