/**
 * gl-post-email-toggle.js v1.1 (26.08.2026)
 *
 * v1.1: + GEPLANTE POSTS. Der Schalter wirkte bisher nur beim Sofort-Posten
 *       (POST /posts). Beim Planen (POST /community/schedule-post, gesetzt in
 *       member-wa-composer-extras.js) ging der Zustand verloren -> der Beitrag
 *       erschien spaeter mit Push + Glocke, aber ohne Mail.
 *       Neu: notify_email=1 wird auch an den Schedule-Endpoint gehaengt.
 *       Serverseitig: scheduled_posts.notify_email -> beim Publish
 *       PostMailNotifyService::queue() (ScheduledPostController v3.8).
 *       Zwei Unterschiede zum Sofort-Post, bewusst:
 *       1) KEIN notify_members: geplante Posts pushen ohnehin immer
 *          (sendPublishPush laeuft im Cron unabhaengig vom Toggle).
 *       2) composerOpen()-Pruefung entfaellt: waehrend das Planen-Sheet offen
 *          ist, kann der Composer verdeckt sein. _mail ist ausschliesslich
 *          ueber diesen Button setzbar, der Pfad ist also eindeutig genug.
 *       Nach erfolgreichem Planen wird der Schalter zurueckgesetzt (AUS),
 *       damit der naechste Beitrag nicht versehentlich die Liste anmailt.
 *
 * v1.0 (22.08.2026): Zweiter Composer-Schalter neben "Benachrichtigen: AN/AUS":
 *   "E-Mail: AN/AUS" — schickt zum Post zusaetzlich eine E-Mail an die
 *   Mitglieder (Backend: PostBroadcastService v1.4 -> post_mail_queue ->
 *   PostMailNotifyService im Minuten-Cron).
 *
 * WARUM EIGENE DATEI statt Erweiterung von member-wa-notify-members-toggle.js:
 *   additiver Patch, die bestehende Datei bleibt unangetastet. Faellt dieses
 *   Skript aus, funktioniert Push/Glocke unveraendert weiter.
 *
 * WARUM DEFAULT AUS (anders als der Push-Toggle): Push und Glocke kosten den
 *   Empfaenger nichts. Eine Mail an die ganze Liste kostet Aufmerksamkeit und
 *   Zustellreputation — die soll bewusst ausgeloest werden, nicht versehentlich.
 *
 * KOPPLUNG (nur Sofort-Post): Der Mailversand haengt serverseitig am
 *   notify_members-Pfad (broadcastNewPost). Ist E-Mail aktiv, wird
 *   notify_members deshalb mitgesetzt — sonst waere der Schalter wirkungslos,
 *   sobald der Admin den Push-Toggle ausgeschaltet hat.
 *
 * Admin-only. gl-Praefix fuer alle Marker/CSS. Kein MutationObserver.
 */
(function(){
'use strict';

var _mail = false;   // Default AUS

function isAdmin(){
  try { var r = (State && State.user && State.user.role) || ''; return r === 'admin' || r === 'superadmin'; }
  catch(e){ return false; }
}

/* Stil bewusst identisch zum Push-Toggle, nur andere Aktivfarbe (blau statt
   orange), damit beide Zustaende auf einen Blick unterscheidbar sind. */
if(!document.getElementById('gl-pmt-css')){
  var s=document.createElement('style');s.id='gl-pmt-css';
  s.textContent=
    '.gl-pmt-btn{background:#f3f4f6;border:none;border-radius:8px;padding:6px 12px;cursor:pointer;'+
    'font-size:13px;display:inline-flex;align-items:center;gap:6px;color:#374151;font-family:inherit;'+
    'font-weight:500;line-height:1;height:32px;white-space:nowrap;-webkit-tap-highlight-color:transparent;'+
    'transition:background .15s,color .15s}'+
    '.gl-pmt-btn:hover{background:#e5e7eb}'+
    '.gl-pmt-btn.gl-pmt-on{background:#2563eb;color:#fff}'+
    '.gl-pmt-btn.gl-pmt-on:hover{background:#1d4ed8}';
  document.head.appendChild(s);
}

function label(b){
  b.innerHTML = '<span style="font-size:15px;line-height:1">\u2709\uFE0F</span>'
    + '<span>' + (_mail ? 'E-Mail: AN' : 'E-Mail: AUS') + '</span>';
}

function repaint(){
  document.querySelectorAll('.gl-pmt-btn').forEach(function(b){
    if(_mail) b.classList.add('gl-pmt-on'); else b.classList.remove('gl-pmt-on');
    label(b);
  });
}

function makeBtn(){
  var b=document.createElement('button');
  b.type='button';
  b.className='gl-pmt-btn';
  b.dataset.glPmt='1';
  b.title='Zusaetzlich eine E-Mail an die Mitglieder senden. Versand startet nach dem Senden bzw. zum geplanten Zeitpunkt (bis zu 1 Minute Verzoegerung).';
  label(b);
  b.onclick=function(e){
    e.preventDefault();e.stopPropagation();
    _mail=!_mail;
    repaint();
    if(typeof Toast!=='undefined'){
      if(_mail) Toast.success('E-Mail aktiv: Mitglieder bekommen den Beitrag auch per Mail');
      else Toast.info('E-Mail aus: nur Push und Glocke');
    }
  };
  return b;
}

/* Anker: das Push-Toggle (gleiche Button-Leiste). Faellt es aus, hilfsweise
   ein linker wce-Button — so bleibt der Schalter auch dann erreichbar. */
function tryInject(){
  if(!isAdmin()) return;
  var existing = document.querySelector('.gl-pmt-btn[data-gl-pmt]');
  if(existing && existing.offsetParent) return;

  var anchor = document.querySelector('.gl-nmt-btn[data-gl-nmt]')
            || document.querySelector('.wce-later-btn[data-wce-pos="left"]')
            || document.querySelector('.wce-btn[data-wce-pos="left"]');
  if(!anchor || !anchor.parentNode || !anchor.offsetParent) return;

  document.querySelectorAll('.gl-pmt-btn').forEach(function(b){ if(!b.offsetParent) b.remove(); });
  if(document.querySelector('.gl-pmt-btn[data-gl-pmt]')) { repaint(); return; }

  var btn=makeBtn();
  anchor.parentNode.insertBefore(btn, anchor.nextSibling);
  repaint();
}

/* /posts-Hook: notify_email nur anhaengen wenn aktiv — und dann zwingend
   notify_members mit, weil der Mail-Job am Broadcast-Pfad haengt.
   v1.1: /community/schedule-post analog, aber ohne notify_members. */
(function hook(){
  if(typeof API==='undefined'||!API.post){setTimeout(hook,200);return;}
  if(API._glPmtHooked)return;API._glPmtHooked=true;
  var orig=API.post.bind(API);
  function composerOpen(){
    var b=document.querySelector('.gl-pmt-btn[data-gl-pmt]');
    return !!(b && b.offsetParent);
  }
  API.post=function(path,body,opts){
    var isPost=(path==='/posts'||path==='posts') && composerOpen();
    var isSched=(path==='/community/schedule-post'||path==='community/schedule-post');
    if(isPost&&_mail&&body){
      body.notify_email=1;
      body.notify_members=1;
    }
    if(isSched&&_mail&&body){
      body.notify_email=1;
    }
    var p=orig(path,body,opts);
    if(isPost&&_mail){
      Promise.resolve(p).then(function(){
        if(typeof Toast!=='undefined') Toast.success('\u2709\uFE0F E-Mail wird versendet');
      }).catch(function(){});
    }
    if(isSched&&_mail){
      Promise.resolve(p).then(function(){
        if(typeof Toast!=='undefined') Toast.success('\u2709\uFE0F E-Mail geht zum geplanten Zeitpunkt raus');
        _mail=false;   // Schutz: naechster Beitrag mailt nicht versehentlich
        repaint();
      }).catch(function(){});
    }
    return p;
  };
})();

setTimeout(tryInject,900);
setTimeout(tryInject,2100);
setTimeout(tryInject,3600);
setInterval(tryInject,900);

console.log('[gl-pmt] v1.1 ready (default OFF, schedule supported)');
})();
