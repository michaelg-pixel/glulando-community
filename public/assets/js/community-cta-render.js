/**
 * community-cta-render.js v2.5
 * v2.5: + WORKSHOP-RAUM IM SELBEN FENSTER. Der Rueckweg in den laufenden
 *         Workshop wurde wie jeder andere CTA in einem neuen Tab geoeffnet —
 *         der Teilnehmer hatte danach zwei Raum-Tabs offen, mit doppeltem
 *         Video und doppeltem Watch-Beacon. Zeigt der Button auf
 *         /webinarraum/, wird jetzt im selben Fenster navigiert. Alle
 *         uebrigen Ziele (Checkout, Kurs, Freebie) bleiben target="_blank".
 * v2.4: + BUTTON BLEIBT SICHTBAR. Zwei Ursachen, warum der CTA (z.B. der
 *         Workshop-Rueckweg im Funnel-Post) nach einiger Zeit verschwand:
 *         1) Re-Render: Aktualisiert der Feed eine Karte (Reaktionen,
 *            Kommentare, Polling), wird der eingefuegte .ccr-wrap mit
 *            entfernt — das Merkmal card.dataset.ccrRendered blieb aber
 *            stehen, also wurde NIE neu gerendert. Jetzt entscheidet die
 *            tatsaechliche Anwesenheit von .ccr-wrap in der Karte.
 *         2) Race: Laedt der Feed BEVOR der API.get-Hook steht (schneller
 *            zweiter Seitenaufruf, Assets aus dem Cache), bleibt der
 *            CTA-Cache leer und kein Button erscheint. Jetzt wird der Feed
 *            in diesem Fall EINMAL nachgeladen (nur wenn der Cache leer ist
 *            und Karten im DOM stehen).
 * v2.3: + ANGEBOTS-ABLAUF. Kampagnen-Posts setzen countdown_cta_expires; nach
 *         diesem Zeitpunkt ist die Aktion vorbei. Das Countdown-Widget
 *         (community-countdown-post.js) zeigte dann bereits "Angebot nicht
 *         mehr verfuegbar" — DIESER Button blieb aber aktiv und verlinkte
 *         weiter auf den Checkout. Jetzt: bei cta.expired (serverseitig
 *         berechnet, PostController v4.22) wird statt des Links ein
 *         deaktivierter Hinweis gerendert. Laeuft die Zeit waehrend einer
 *         offenen Sitzung ab, schaltet ein Timer den Button automatisch um
 *         (kein Reload noetig). Fehlt cta.expires_at -> Verhalten wie bisher.
 * v2.2: Anchor erweitert auf .post-actions und .cf-comments/.comments-section
 *         - Fix: CTA erschien im V2-Feed (.feed-post) UNTER den Kommentaren
 *         - Jetzt zuverlaessig VOR dem Kommentar-Block
 * v2.1: Fix Position - CTA immer direkt vor .cf-card-stats (=ganz unten, nach Bild)
 * v2.0: + 8 Button-Design-Presets + full-width
 * v1.0: Initial
 */
(function(){
'use strict';
if(document.getElementById('ccr-css'))return;
var s=document.createElement('style');s.id='ccr-css';
s.textContent=
 '.ccr-wrap{display:flex;flex-direction:column;gap:8px;padding:12px 16px 4px}'+
 '.ccr-btn{width:100%;box-sizing:border-box;display:flex;align-items:center;justify-content:center;gap:8px;padding:14px 18px;border-radius:12px;font-size:15px;font-weight:700;text-decoration:none;cursor:pointer;border:none;font-family:inherit;text-align:center;transition:transform .15s,box-shadow .2s;letter-spacing:.01em}'+
 '.ccr-btn:hover{transform:translateY(-1px);box-shadow:0 6px 16px rgba(0,0,0,.15)}'+
 '.ccr-btn.style-classic{background:linear-gradient(135deg,var(--primary,#1a9e7a),#0d6b52);color:#fff}'+
 '.ccr-btn.style-sunset{background:linear-gradient(135deg,#f97316,#ef4444);color:#fff;box-shadow:0 4px 14px rgba(239,68,68,.3)}'+
 '@keyframes ccr-purple{0%,100%{box-shadow:0 0 0 0 rgba(139,92,246,.5)}50%{box-shadow:0 0 22px 6px rgba(139,92,246,.55)}}'+
 '.ccr-btn.style-purple{background:linear-gradient(135deg,#7c3aed,#ec4899);color:#fff;animation:ccr-purple 2.4s ease-in-out infinite}'+
 '.ccr-btn.style-gold{background:linear-gradient(135deg,#f59e0b 0%,#fbbf24 50%,#f59e0b 100%);color:#fff;text-shadow:0 1px 2px rgba(0,0,0,.2);box-shadow:0 4px 14px rgba(245,158,11,.45)}'+
 '.ccr-btn.style-dark{background:#111827;color:#fff;border:1.5px solid #374151}'+
 '.ccr-btn.style-dark:hover{background:#1f2937;border-color:var(--primary,#1a9e7a)}'+
 '.ccr-btn.style-outline{background:transparent;color:var(--primary,#1a9e7a);border:2px solid var(--primary,#1a9e7a)}'+
 '.ccr-btn.style-outline:hover{background:var(--primary,#1a9e7a);color:#fff}'+
 '@keyframes ccr-fire{0%{background-position:0% 50%}100%{background-position:200% 50%}}'+
 '.ccr-btn.style-fire{background:linear-gradient(110deg,#dc2626,#f97316,#fbbf24,#f97316,#dc2626);background-size:200% 100%;color:#fff;animation:ccr-fire 3s linear infinite;font-weight:800}'+
 '@keyframes ccr-neon{0%,100%{box-shadow:0 0 5px #06b6d4,0 0 18px rgba(6,182,212,.5),inset 0 0 8px rgba(6,182,212,.3)}50%{box-shadow:0 0 10px #06b6d4,0 0 26px rgba(6,182,212,.7),inset 0 0 12px rgba(6,182,212,.4)}}'+
 '.ccr-btn.style-neon{background:#0f172a;color:#06b6d4;border:1.5px solid #06b6d4;animation:ccr-neon 2s ease-in-out infinite;text-shadow:0 0 6px rgba(6,182,212,.6)}'+
 '.ccr-btn.founder{background:linear-gradient(135deg,#6366f1,#8b5cf6);color:#fff}'+
 '.ccr-btn.founder::before{content:"\ud83d\udc8e";margin-right:2px}'+
 /* v2.3: abgelaufenes Angebot — kein Link, kein Hover, klar erkennbar inaktiv */
 '.ccr-btn.ccr-expired{background:#e5e7eb;color:#6b7280;cursor:not-allowed;box-shadow:none;animation:none;border:none;font-weight:600}'+
 '.ccr-btn.ccr-expired:hover{transform:none;box-shadow:none}'+
 '@media(max-width:640px){.ccr-wrap{padding:8px 12px 4px}.ccr-btn{padding:12px 14px;font-size:14px}}';
document.head.appendChild(s);

function esc(s){return String(s||'').replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];});}
var VALID_STYLES = ['classic','sunset','purple','gold','dark','outline','fire','neon'];

/* v2.5: Der Workshop-Raum ist kein externes Ziel, sondern der Ort, an dem
   der Teilnehmer gerade war. Ein zweiter Tab bedeutet zwei laufende Videos
   und zwei Watch-Beacons auf denselben Lauf. */
function isRoomUrl(url){
 return /\/webinarraum\//.test(String(url||''));
}
function targetAttr(url){
 return isRoomUrl(url) ? '' : ' target="_blank" rel="noopener"';
}

/* v2.3: DB liefert UTC ohne Zonen-Suffix -> explizit als UTC parsen
   (gleiches Muster wie community-countdown-post.js v1.5). */
function parseUtc(s){
 if(!s)return 0;
 var d=String(s);
 if(d.length>=19&&!/Z$/.test(d)&&!/[+-]\d{2}:\d{2}$/.test(d))d=d.replace(' ','T')+'Z';
 var t=new Date(d).getTime();
 return isNaN(t)?0:t;
}

/* v2.3: Ist das Angebot abgelaufen?
   Primaer gilt das serverseitige Flag (manipulationssicher). Zusaetzlich wird
   expires_at geprueft, damit ein Post auch waehrend einer offenen Sitzung
   ablaeuft, ohne dass neu geladen werden muss. */
function isExpired(cta){
 if(cta.expired===true)return true;
 var ms=parseUtc(cta.expires_at);
 return ms>0&&Date.now()>=ms;
}

function expiredMarkup(){
 return '<div class="ccr-btn ccr-expired" role="status" aria-disabled="true">'
      + '\uD83D\uDD12 Angebot nicht mehr verf\u00fcgbar'
      + '</div>';
}

function renderCtaFor(card,cta){
 if(!cta)return;
 /* v2.4: Anwesenheit statt Merkmal. Ein Feed-Re-Render entfernt den Block,
    laesst ein dataset-Flag aber stehen — der Button waere dauerhaft weg. */
 if(card.querySelector('.ccr-wrap'))return;
 var style = VALID_STYLES.indexOf(cta.style) >= 0 ? cta.style : 'classic';
 var expired = isExpired(cta);
 var html='<div class="ccr-wrap">';

 if(expired){
  /* v2.3: Abgelaufen -> KEIN klickbarer Link mehr (auch nicht fuer Founder). */
  html+=expiredMarkup();
 } else {
  if(cta.primary&&cta.primary.url){
   html+='<a class="ccr-btn style-'+style+'" href="'+esc(cta.primary.url)+'"'+targetAttr(cta.primary.url)+' data-ccr-track="primary">'+esc(cta.primary.text||'Jetzt sichern')+'</a>';
  }
  if(cta.founder&&cta.founder.url){
   html+='<a class="ccr-btn founder" href="'+esc(cta.founder.url)+'"'+targetAttr(cta.founder.url)+' data-ccr-track="founder">'+esc(cta.founder.text||'Bestandskunden')+'</a>';
  }
 }
 html+='</div>';
 var wrap=document.createElement('div');wrap.innerHTML=html;
 var el = wrap.firstChild;
 // v2.2: Anchor-Suche erweitert — CTA landet NIE unter den Kommentaren
 // Reihenfolge: neuer Feed (.cf-card-stats/.cf-card-actions) → alter V2 (.post-actions) → Kommentar-Sektion als letzter Rettungsanker
 var anchorBefore = card.querySelector('.cf-card-stats')
                 || card.querySelector('.cf-card-actions')
                 || card.querySelector('.post-actions')
                 || card.querySelector('.cf-comments')
                 || card.querySelector('.comments-section');
 if (anchorBefore && anchorBefore.parentNode) {
  anchorBefore.parentNode.insertBefore(el, anchorBefore);
 } else {
  // Fallback: am Ende der Card anhaengen
  card.appendChild(el);
 }

 // v2.3: Laeuft das Angebot waehrend der Sitzung ab -> Button live umschalten.
 if(!expired){
  var ms=parseUtc(cta.expires_at);
  if(ms>0){
   var delay=ms-Date.now();
   // setTimeout ist auf ~24.8 Tage begrenzt (32-Bit). Laengere Fristen
   // werden beim naechsten Laden ohnehin serverseitig als expired geliefert.
   if(delay>0&&delay<2147483647){
    setTimeout(function(){
     if(!el.isConnected)return;
     el.innerHTML=expiredMarkup();
    },delay);
   }
  }
 }
}

var _ctaCache={};
(function hookFeed(){
 if(typeof API==='undefined'||!API.get){setTimeout(hookFeed,200);return;}
 if(API._ccrHooked)return;API._ccrHooked=true;
 var _o=API.get.bind(API);
 API.get=function(path){
  var p=_o.apply(null,arguments);
  if(typeof path==='string'&&(path.indexOf('/feed')===0||path.indexOf('/posts/')===0)){
   Promise.resolve(p).then(function(r){
    var posts=(r&&r.posts)||(r&&r.post?[r.post]:[]);
    posts.forEach(function(po){if(po&&po.id&&po.cta)_ctaCache[po.id]=po.cta;});
    setTimeout(applyAll,60);setTimeout(applyAll,300);setTimeout(applyAll,800);
   }).catch(function(){});
  }
  return p;
 };
})();

function cards(){
 return document.querySelectorAll('.cf-card[data-post-id], .feed-post[data-post-id]');
}

function applyAll(){
 cards().forEach(function(c){
  var id=c.dataset.postId;
  if(id&&_ctaCache[id])renderCtaFor(c,_ctaCache[id]);
 });
}

/* v2.4: Der Hook greift nur, wenn er VOR dem Feed-Request steht. Bei einem
   schnellen zweiten Aufruf (Assets aus dem Browser-Cache) kann der Feed
   frueher da sein — dann bleibt der Cache leer und kein Button erscheint.
   Genau ein Nachladen, nur wenn Karten stehen und noch nichts gecached ist. */
var _fallbackDone=false;
function fallbackFetch(){
 if(_fallbackDone)return;
 if(typeof API==='undefined'||!API.get)return;
 for(var k in _ctaCache){if(Object.prototype.hasOwnProperty.call(_ctaCache,k))return;}
 if(!cards().length)return;
 _fallbackDone=true;
 try{
  Promise.resolve(API.get('/feed?limit=20')).then(function(r){
   var posts=(r&&r.posts)||[];
   posts.forEach(function(po){if(po&&po.id&&po.cta)_ctaCache[po.id]=po.cta;});
   applyAll();
  }).catch(function(){});
 }catch(e){}
}
setTimeout(fallbackFetch,1500);
setTimeout(fallbackFetch,4000);

var mo=new MutationObserver(function(){applyAll();});
if(document.body)mo.observe(document.body,{childList:true,subtree:true});
else document.addEventListener('DOMContentLoaded',function(){mo.observe(document.body,{childList:true,subtree:true});});

document.addEventListener('click',function(e){
 var b=e.target.closest('.ccr-btn[data-ccr-track]');if(!b)return;
 var url=b.href||'';var m=url.match(/courses\/(\d+)/);
 if(m){
  try{fetch('/api/v1/sales/track-click',{method:'POST',headers:{'Content-Type':'application/json','Authorization':'Bearer '+(localStorage.getItem('token')||'')},body:JSON.stringify({course_id:parseInt(m[1]),cta_type:b.dataset.ccrTrack})});}catch(_){}
 }
});
})();
