/**
 * member-wa-notify-members-toggle.js v1.4
 *
 * v1.4 (2026-08-21): DEFAULT AN + MutationObserver entfernt.
 *   PROBLEM: Der Toggle startete auf AUS und sprang nach JEDEM Post wieder
 *     zurueck. Ergebnis: kein einziger new_post-Broadcast in der DB — Posts
 *     und Videos erreichten niemanden per Push, obwohl Subscriber da waren.
 *     Der Admin musste vor jedem Senden daran denken; der graue Button neben
 *     "Geplant" fiel dabei kaum auf.
 *   FIX: Fuer Admins ist der Toggle jetzt standardmaessig AKTIV (orange) und
 *     bleibt es auch nach dem Senden. Wer NICHT benachrichtigen will, schaltet
 *     bewusst ab — die Ausnahme kostet einen Tipp, nicht der Normalfall.
 *     Der Zustand haelt fuer die Session (kein Reset beim Composer-Wechsel).
 *   FIX 2: MutationObserver auf document.body mit subtree:true entfernt —
 *     CPU-Freeze-Risiko und ohnehin redundant, weil der 900ms-setInterval
 *     unten dasselbe tut (approved Pattern mit Guard-Flag).
 *
 * v1.3 (2026-06-26): UX — Toast-Texte verdeutlichen, dass der Versand erst
 *   BEIM SENDEN passiert.
 * v1.2 (2026-06-26): FIX Anker grundlegend. Es gibt MEHRERE Composer-Varianten
 *   (wfc-ta/wa-input/wa-post-ta/cf-post-ta). Statt eine ID zu raten, haengt sich
 *   das Toggle neben die bereits zuverlaessig platzierten wce-Buttons
 *   (member-wa-composer-extras.js: .wce-btn[data-wce-pos="left"]).
 * v1.1/v1.0: zielten auf #wa-composer / #wfc-composer (existieren so nicht).
 *
 * Sendet notify_members:1 mit dem /posts-Request. Backend (PostController
 * v4.19) ruft PostBroadcastService::broadcastNewPost() auf — In-App-Notification
 * fuer alle aktiven Member + Web-Push an Segment 'all'.
 * Admin-only. gl-Praefix fuer alle Marker/CSS.
 */
(function(){
'use strict';

var _active = true;   // v1.4: Default AN — der Normalfall ist "Member sollen es sehen"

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

/* v1.4: Label macht den Zustand lesbar — Farbe allein wurde uebersehen. */
function label(b){
  b.innerHTML = '<span style="font-size:15px;line-height:1">\uD83D\uDCE2</span>'
    + '<span>' + (_active ? 'Benachrichtigen: AN' : 'Benachrichtigen: AUS') + '</span>';
}

function repaint(){
  document.querySelectorAll('.gl-nmt-btn').forEach(function(b){
    if(_active) b.classList.add('gl-nmt-on'); else b.classList.remove('gl-nmt-on');
    label(b);
  });
}

function makeBtn(){
  var b=document.createElement('button');
  b.type='button';
  b.className='gl-nmt-btn';
  b.dataset.glNmt='1';
  b.title='Aktive Member ueber diesen Beitrag benachrichtigen (In-App + Push). Versand erfolgt beim Senden.';
  label(b);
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

/* globaler /posts-Hook: notify_members nur anhaengen wenn aktiv.
   v1.4: KEIN Reset mehr nach dem Senden — der Zustand haelt fuer die Session. */
(function hook(){
  if(typeof API==='undefined'||!API.post){setTimeout(hook,200);return;}
  if(API._glNmtHooked)return;API._glNmtHooked=true;
  var orig=API.post.bind(API);
  /* v1.4: Nur wenn der Community-Composer sichtbar offen ist. Schuetzt davor,
     dass Seeding-/Autopost-Routen ungewollt einen Broadcast ausloesen. */
  function composerOpen(){
    var b=document.querySelector('.gl-nmt-btn[data-gl-nmt]');
    return !!(b && b.offsetParent);
  }
  API.post=function(path,body,opts){
    var isPost=(path==='/posts'||path==='posts') && composerOpen();
    if(isPost&&_active&&body){
      body.notify_members=1;
    }
    var p=orig(path,body,opts);
    if(isPost&&_active){
      Promise.resolve(p).then(function(){
        if(typeof Toast!=='undefined') Toast.success('\uD83D\uDCE2 Member werden benachrichtigt');
      }).catch(function(){});
    }
    return p;
  };
})();

/* v1.4: MutationObserver entfernt (CPU-Freeze-Risiko, redundant).
   Nur noch Guard-Flag-Interval + gestaffelte Erstversuche. */
setTimeout(tryInject,800);
setTimeout(tryInject,2000);
setTimeout(tryInject,3500);
setInterval(tryInject,900);

console.log('[gl-nmt] v1.4 ready (default ON)');
})();
