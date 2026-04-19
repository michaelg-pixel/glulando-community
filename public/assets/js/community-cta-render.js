/**
 * community-cta-render.js v1.0
 * Rendert CTA-Buttons aus post.cta (server-seitig gating'd).
 * Server liefert post.cta.founder NUR an Founder-User -> kein Spoofing moeglich.
 * Ersetzt den alten Text-URL-Renderer fuer neue Posts mit metadata.cta.
 */
(function(){
'use strict';

if(document.getElementById('ccr-css'))return;
var s=document.createElement('style');s.id='ccr-css';
s.textContent=
 '.ccr-wrap{display:flex;flex-wrap:wrap;gap:8px;padding:10px 16px 4px}'+
 '.ccr-btn{flex:1;min-width:140px;display:inline-flex;align-items:center;justify-content:center;gap:6px;padding:10px 14px;border-radius:10px;font-size:14px;font-weight:700;text-decoration:none;transition:transform .1s,box-shadow .15s;cursor:pointer;border:none;font-family:inherit}'+
 '.ccr-btn:hover{transform:translateY(-1px);box-shadow:0 4px 12px rgba(0,0,0,.12)}'+
 '.ccr-btn.primary{background:linear-gradient(135deg,var(--primary,#1a9e7a),#0d6b52);color:#fff}'+
 '.ccr-btn.founder{background:linear-gradient(135deg,#6366f1,#8b5cf6);color:#fff;position:relative}'+
 '.ccr-btn.founder::before{content:"\ud83d\udc8e";margin-right:2px}'+
 '@media(max-width:640px){.ccr-wrap{flex-direction:column;padding:8px 12px 4px}.ccr-btn{width:100%}}';
document.head.appendChild(s);

function esc(s){return String(s||'').replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];});}

function renderCtaFor(card,cta){
 if(!cta||card.dataset.ccrRendered)return;
 card.dataset.ccrRendered='1';
 var html='<div class="ccr-wrap">';
 if(cta.primary&&cta.primary.url){
  html+='<a class="ccr-btn primary" href="'+esc(cta.primary.url)+'" target="_blank" rel="noopener" data-ccr-track="primary">\ud83c\udfaf '+esc(cta.primary.text||'Jetzt sichern')+'</a>';
 }
 if(cta.founder&&cta.founder.url){
  html+='<a class="ccr-btn founder" href="'+esc(cta.founder.url)+'" target="_blank" rel="noopener" data-ccr-track="founder">'+esc(cta.founder.text||'Bestandskunden')+'</a>';
 }
 html+='</div>';
 // nach .cf-card-content einfuegen
 var content=card.querySelector('.cf-card-content, .post-content');
 if(content&&content.parentNode){
  var wrap=document.createElement('div');wrap.innerHTML=html;
  content.parentNode.insertBefore(wrap.firstChild,content.nextSibling);
 }
}

// Cache: post.cta per post.id aus API-Response zwischenspeichern
var _ctaCache={};

// Hook: API.get('/feed...') abfangen und cta extrahieren
(function hookFeed(){
 if(typeof API==='undefined'||!API.get){setTimeout(hookFeed,200);return;}
 if(API._ccrHooked)return;API._ccrHooked=true;
 var _o=API.get.bind(API);
 API.get=function(path){
  var p=_o.apply(null,arguments);
  if(typeof path==='string'&&path.indexOf('/feed')===0){
   Promise.resolve(p).then(function(r){
    var posts=(r&&r.posts)||[];
    posts.forEach(function(po){if(po&&po.id&&po.cta)_ctaCache[po.id]=po.cta;});
    // render nach kurzer delay (feed-cards rendert async)
    setTimeout(applyAll,60);setTimeout(applyAll,300);setTimeout(applyAll,800);
   }).catch(function(){});
  }
  return p;
 };
})();

function applyAll(){
 document.querySelectorAll('.cf-card[data-post-id], .feed-post[data-post-id]').forEach(function(c){
  var id=c.dataset.postId;
  if(id&&_ctaCache[id])renderCtaFor(c,_ctaCache[id]);
 });
}

// MutationObserver: neue Cards (InfiniteScroll) auch abdecken
var mo=new MutationObserver(function(){applyAll();});
if(document.body)mo.observe(document.body,{childList:true,subtree:true});
else document.addEventListener('DOMContentLoaded',function(){mo.observe(document.body,{childList:true,subtree:true});});

// Tracking (optional - re-uses /api/v1/sales/track-click logic falls URL erkannt)
document.addEventListener('click',function(e){
 var b=e.target.closest('.ccr-btn[data-ccr-track]');if(!b)return;
 var url=b.href||'';var m=url.match(/courses\/(\d+)/);
 if(m){
  try{fetch('/api/v1/sales/track-click',{method:'POST',headers:{'Content-Type':'application/json','Authorization':'Bearer '+(localStorage.getItem('token')||'')},body:JSON.stringify({course_id:parseInt(m[1]),cta_type:b.dataset.ccrTrack})});}catch(_){}
 }
});
})();
