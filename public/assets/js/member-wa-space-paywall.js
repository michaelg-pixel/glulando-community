/**
 * member-wa-space-paywall.js v2.0
 * v2.0: Redesign (zentrierte Karte, Desktop+Mobile), Checkout via raw fetch mit
 *       echter Backend-Fehlermeldung, kein /preview-Call mehr (Daten aus item.raw).
 * v1.0: Erste Paywall.
 *
 * Zeigt im wa-Space-Feed eine grafische Paywall (Teaser + Benefits + Preis +
 * Digistore24-Checkout) wenn ein Member einen kostenpflichtigen Space oeffnet,
 * den er noch nicht freigeschaltet hat. Nach Kauf (DS24-IPN) -> Zugang.
 * Greift NUR bei access_type='paid' & has_access!==true & kein Admin.
 * Aendert keine bestehende Datei. Abhaengig von: member-wa-space-feed.js, community-helpers.js
 */
(function(){
'use strict';

var CROWN='<svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor"><path d="M2.5 19h19v2h-19zM22 7l-5 5-5-7-5 7-5-5 2.5 12h15z"/></svg>';
var CHECK='<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>';

function isAdmin(){
 return typeof State!=='undefined' && State.user && (State.user.role==='admin' || State.user.role==='superadmin');
}
function refId(){
 try{
  var u=new URL(location.href), r=(u.searchParams.get('ref')||'').trim();
  if(r){ try{localStorage.setItem('gl_aff_ref',r);}catch(e){} return r; }
  return (localStorage.getItem('gl_aff_ref')||'').trim();
 }catch(e){ return ''; }
}
function priceTxt(s){
 var p=parseFloat(s.price_eur||0);
 if(!p) return '';
 var iv={monthly:'/ Monat',yearly:'/ Jahr',once:'einmalig'};
 return p.toFixed(2).replace('.',',')+' \u20AC '+(iv[s.price_interval]||'');
}
function thumb(s,sz){
 var col=s.color||'#6366F1';
 if(s.image_url) return '<img src="'+H.esc(s.image_url)+'" style="width:'+sz+'px;height:'+sz+'px;border-radius:16px;object-fit:cover">';
 return '<div style="width:'+sz+'px;height:'+sz+'px;border-radius:16px;background:'+col+'1a;display:flex;align-items:center;justify-content:center;font-size:'+Math.round(sz*0.5)+'px">'+H.esc(s.icon||'\uD83D\uDCAC')+'</div>';
}
function av(url,name){
 if(url) return '<img src="'+H.esc(url)+'" style="width:26px;height:26px;border-radius:50%;object-fit:cover;border:2px solid #fff;margin-left:-7px">';
 return '<div style="width:26px;height:26px;border-radius:50%;background:#6366f1;color:#fff;display:flex;align-items:center;justify-content:center;font-size:11px;border:2px solid #fff;margin-left:-7px">'+((name||'?')[0]||'?').toUpperCase()+'</div>';
}

function renderPaywall(s){
 var ct=document.getElementById('wa-ct'); if(!ct) return;
 var w=document.getElementById('wa-welcome'); if(w) w.style.display='none';

 var benefits=s.teaser_benefits||[];
 if(typeof benefits==='string'){ try{benefits=JSON.parse(benefits);}catch(e){benefits=[];} }
 var members=(s.preview_members||[]);
 var isSub=s.price_interval==='monthly'||s.price_interval==='yearly';
 var price=priceTxt(s);
 var ctaTxt=isSub?'Jetzt abonnieren':'Jetzt freischalten';
 var ring=members.slice(0,6).map(function(m){return av(m.avatar_url,m.first_name||m.name);}).join('');
 var teaser=s.teaser_text||s.description||'Schalte diesen Space frei und erhalte Zugang zu exklusiven Inhalten deines Coaches.';

 ct.innerHTML=''+
  '<div class="wa-ct-head"><button class="wa-back" id="pw-back">&#8592;</button>'+
   '<div style="display:flex;align-items:center;gap:10px;margin-left:4px">'+thumb(s,38)+
   '<div class="wa-ct-head-info"><div class="wa-ct-head-name">'+H.esc(s.name||'Space')+'</div>'+
   '<div class="wa-ct-head-sub">Premium-Space</div></div></div></div>'+
  '<div class="wa-ct-body wfc-scroll" style="padding:24px 16px;display:flex;justify-content:center">'+
   '<div style="width:100%;max-width:480px">'+
    '<div style="background:#fff;border:1px solid #ececec;border-radius:20px;box-shadow:0 6px 24px rgba(0,0,0,.06);overflow:hidden">'+
     '<div style="background:linear-gradient(135deg,#FEF3C7,#FDE68A);padding:22px 20px 18px;text-align:center">'+
      '<div style="display:inline-flex;align-items:center;gap:5px;background:linear-gradient(135deg,#F59E0B,#D97706);color:#fff;font-size:11px;font-weight:700;padding:4px 11px;border-radius:20px;letter-spacing:.3px;margin-bottom:12px">'+CROWN+' PREMIUM</div>'+
      '<div style="display:flex;justify-content:center;margin-bottom:10px">'+thumb(s,64)+'</div>'+
      '<div style="font-size:19px;font-weight:800;color:#1f2937">'+H.esc(s.name||'Space')+'</div>'+
     '</div>'+
     '<div style="padding:20px">'+
      '<p style="font-size:14px;line-height:1.6;color:#4b5563;margin:0 0 16px;text-align:center">'+H.esc(teaser)+'</p>'+
      (benefits.length?'<div style="margin-bottom:18px">'+benefits.map(function(b){return '<div style="display:flex;align-items:flex-start;gap:9px;margin-bottom:9px"><span style="display:inline-flex;align-items:center;justify-content:center;width:22px;height:22px;border-radius:50%;background:#10B98115;color:#10B981;flex-shrink:0">'+CHECK+'</span><span style="font-size:14px;color:#374151;line-height:1.4;padding-top:1px">'+H.esc(b)+'</span></div>';}).join('')+'</div>':'')+
      (ring?'<div style="display:flex;align-items:center;justify-content:center;margin-bottom:18px;padding-left:7px">'+ring+'<span style="margin-left:12px;font-size:13px;color:#6b7280">'+(s.member_count||0)+' Mitglieder dabei</span></div>':'')+
      (price?'<div style="text-align:center;margin-bottom:14px"><div style="font-size:24px;font-weight:800;color:#D97706">'+price+'</div>'+(isSub?'<div style="font-size:12px;color:#9ca3af">Jederzeit k\u00FCndbar</div>':'')+'</div>':'')+
      '<button id="pw-cta" style="width:100%;background:linear-gradient(135deg,#F59E0B,#D97706);border:none;color:#fff;font-weight:700;padding:14px;border-radius:12px;cursor:pointer;font-size:15px;font-family:inherit;box-shadow:0 4px 12px rgba(217,119,6,.3)">'+ctaTxt+'</button>'+
      '<p style="font-size:11px;color:#9ca3af;text-align:center;margin:12px 0 0;display:flex;align-items:center;justify-content:center;gap:5px">\uD83D\uDD12 Sichere Zahlung \u00FCber Digistore24 \u00B7 Zugang sofort nach Kauf</p>'+
     '</div>'+
    '</div>'+
   '</div>'+
  '</div>';

 document.getElementById('pw-back')?.addEventListener('click',function(){
  document.getElementById('wa-shell')?.classList.remove('wa-show-ct');
 });

 document.getElementById('pw-cta')?.addEventListener('click',function(){ doCheckout(s.id, this); });
}

async function doCheckout(sid, btn){
 var orig=btn.textContent; btn.disabled=true; btn.textContent='Wird geladen...';
 try{
  var ref=refId();
  var res=await fetch(API.base+'/spaces/'+sid+'/checkout',{
   method:'POST',
   headers:{'Content-Type':'application/json','Authorization':'Bearer '+(typeof State!=='undefined'?State.token:'')},
   credentials:'include',
   body:JSON.stringify(ref?{ref:ref}:{})
  });
  var j={}; try{ j=await res.json(); }catch(e){}
  var url=j.checkout_url||(j.data&&j.data.checkout_url);
  if(res.ok && url){ window.location.href=url; return; }
  var msg=j.message||j.error||(res.status===403?'Du bist kein Mitglied dieser Community.':'Checkout nicht verf\u00FCgbar.');
  Toast.error(msg); btn.disabled=false; btn.textContent=orig;
 }catch(e){ Toast.error('Verbindungsfehler beim Checkout.'); btn.disabled=false; btn.textContent=orig; }
}

/* --- WaContent.open umschliessen + re-assert (bleibt aussen) --- */
function shouldPaywall(item){
 if(!item||item.type!=='space') return false;
 var s=item.raw||{};
 return s.access_type==='paid' && s.has_access!==true && !isAdmin();
}
function wrap(){
 if(typeof WaContent==='undefined'||!WaContent.open) return;
 if(WaContent.open.__pwWrapped) return;
 var prev=WaContent.open;
 var fn=function(item){
  if(shouldPaywall(item)){ renderPaywall(item.raw||{}); return; }
  return prev.call(WaContent,item);
 };
 fn.__pwWrapped=true;
 WaContent.open=fn;
}
var tries=0;
var iv=setInterval(function(){ tries++; wrap(); if(tries>30) clearInterval(iv); },250);
})();
