/**
 * community-campaign-slots.js v1.1 (20.07.2026)
 *
 * Echter Live-Restplatz-Zaehler fuer Kampagnen-Verkaufsposts im Feed.
 *
 * Fuer Posts MIT CTA-Button fragt das Widget einmalig
 * GET /community/campaign-slots?post_id=X ab. Liefert der Endpoint
 * has_limit=true, wird ueber dem CTA-Button ein Banner angezeigt:
 *   - "🎟️ Nur noch X von Y Plaetzen frei"  (remaining > 0)
 *   - "🚫 Ausverkauft"  (remaining <= 0) + CTA-Button wird deaktiviert
 * Die Zahl ist echt: der Endpoint zaehlt aktive course_enrollments (jeder
 * DS24-Kauf schreibt dort einen Eintrag).
 *
 * v1.1: FIX — MutationObserver auf document.body mit subtree:true entfernt
 *       (bekanntes CPU-Freeze-Muster). Nachladen wird allein vom 1200ms-
 *       Interval erfasst. + API-Call nur noch fuer Karten, die einen
 *       CTA-Button haben (statt fuer JEDEN Post) -> massiv weniger Requests.
 *       Karten ohne Button werden max 6x geprueft (CTA rendert verzoegert),
 *       danach uebersprungen.
 *
 * Nicht-destruktiv: haengt nur ein Banner an, deaktiviert bei Ausverkauf den
 * bestehenden CTA-Button (.ccr-btn / a[data-link]). Nur auf /feed + /dashboard.
 * gl-slot-Prefix, mobil optimiert. Max 300 Zeilen.
 */
(function(){
'use strict';

if(document.getElementById('gl-slot-css'))return;
var st=document.createElement('style');st.id='gl-slot-css';
st.textContent=
 '.gl-slot-banner{margin:10px 12px 4px;padding:10px 14px;border-radius:12px;display:flex;align-items:center;gap:10px;font-size:14px;font-weight:700;line-height:1.3}'+
 '.gl-slot-open{background:linear-gradient(135deg,#fef3c7,#fed7aa);border:1.5px solid #fbbf24;color:#92400e}'+
 '.gl-slot-low{background:linear-gradient(135deg,#fee2e2,#fecaca);border:1.5px solid #f87171;color:#991b1b;animation:gl-slot-pulse 2s ease-in-out infinite}'+
 '.gl-slot-out{background:linear-gradient(135deg,#f3f4f6,#e5e7eb);border:1.5px solid #d1d5db;color:#6b7280}'+
 '.gl-slot-ic{font-size:18px;flex-shrink:0}'+
 '.gl-slot-bar{flex:1;height:7px;background:rgba(0,0,0,.08);border-radius:4px;overflow:hidden;min-width:60px}'+
 '.gl-slot-fill{height:100%;background:linear-gradient(90deg,#f59e0b,#ef4444);border-radius:4px;transition:width .4s}'+
 '.gl-slot-disabled{opacity:.45!important;pointer-events:none!important;filter:grayscale(1)!important;cursor:not-allowed!important}'+
 '@keyframes gl-slot-pulse{0%,100%{box-shadow:0 2px 8px rgba(239,68,68,.15)}50%{box-shadow:0 4px 16px rgba(239,68,68,.35)}}';
document.head.appendChild(st);

var checked={};  // post_id -> true (Anfrage lief bereits)
var attempts={}; // post_id -> Anzahl Pruefungen ohne CTA-Button (max 6)

function esc(s){var d=document.createElement('div');d.textContent=s==null?'':String(s);return d.innerHTML;}

function findBtn(card){
 // CTA-Button aus community-cta-render, sonst Salespage-Badge, sonst Kampagne-CTA
 return card.querySelector('.ccr-btn:not(.founder)')
     || card.querySelector('a[data-link]')
     || card.querySelector('a[href*="digistore24.com"]')
     || null;
}

function render(card, data){
 if(card.querySelector('.gl-slot-banner'))return;
 var limit=data.limit||0, remaining=data.remaining||0, sold=data.sold||0;
 var pct=limit>0?Math.min(100,Math.round(sold/limit*100)):0;
 var banner=document.createElement('div');
 banner.className='gl-slot-banner';

 if(data.sold_out){
  banner.classList.add('gl-slot-out');
  banner.innerHTML='<span class="gl-slot-ic">🚫</span><span>Ausverkauft — alle '+esc(limit)+' Plätze vergeben</span>';
  var btn=findBtn(card);
  if(btn){btn.classList.add('gl-slot-disabled');
   if(btn.tagName==='A'){btn.removeAttribute('href');}
   // Text dezent anpassen, falls moeglich
   var lbl=btn.querySelector('.ccr-btn-label')||btn;
   if(lbl){lbl.textContent='Ausverkauft';}
  }
 } else {
  var low=remaining<=Math.max(3,Math.ceil(limit*0.2));
  banner.classList.add(low?'gl-slot-low':'gl-slot-open');
  banner.innerHTML='<span class="gl-slot-ic">🎟️</span>'+
   '<span>Nur noch '+esc(remaining)+' von '+esc(limit)+' Plätzen frei</span>'+
   '<span class="gl-slot-bar"><span class="gl-slot-fill" style="width:'+pct+'%"></span></span>';
 }

 // Banner ueber den CTA-Button setzen, sonst ans Karten-Ende
 var wrap=card.querySelector('.ccr-wrap')||findBtn(card);
 if(wrap&&wrap.parentNode){wrap.parentNode.insertBefore(banner,wrap);}
 else{
  var body=card.querySelector('.post-content,.wfc-body,.cf-body')||card;
  body.appendChild(banner);
 }
}

function scan(){
 document.querySelectorAll('.cf-card[data-post-id], .feed-post[data-post-id], [data-post-id].wfc-card').forEach(function(card){
  var id=card.dataset.postId;
  if(!id||checked[id])return;
  // v1.1: Nur Karten mit CTA-Button abfragen. CTA rendert evtl. verzoegert,
  // daher max 6 Pruef-Durchlaeufe je Karte, dann endgueltig ueberspringen.
  if(!findBtn(card)){
   attempts[id]=(attempts[id]||0)+1;
   if(attempts[id]>=6)checked[id]=true;
   return;
  }
  checked[id]=true;
  API.get('/community/campaign-slots?post_id='+encodeURIComponent(id)).then(function(r){
   if(r&&r.has_limit){
    render(card,r);
    setTimeout(function(){render(card,r);},400); // falls Karte re-rendert
   }
  }).catch(function(){});
 });
}

function isFeed(){var p=location.pathname;return p==='/feed'||p==='/dashboard';}

// Nur Interval mit Guards — KEIN MutationObserver (v1.1, Freeze-Praevention).
var lastPath='';
setInterval(function(){
 var p=location.pathname;
 if(p!==lastPath){lastPath=p;checked={};attempts={};}
 if(isFeed())scan();
},1200);

if(isFeed())setTimeout(scan,800);
})();
