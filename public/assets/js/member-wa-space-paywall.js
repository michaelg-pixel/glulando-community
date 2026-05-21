/**
 * member-wa-space-paywall.js v1.0
 * Zeigt im wa-Space-Feed eine grafische Paywall (Teaser + Benefits + Preis +
 * Digistore24-Checkout) wenn ein Member einen kostenpflichtigen Space oeffnet,
 * den er noch nicht freigeschaltet hat. Nach Kauf (DS24-IPN) -> Zugang.
 *
 * Greift NUR bei access_type='paid' & has_access!==true & kein Admin.
 * Umschliesst WaContent.open (re-assert, damit es ausserhalb wa-space-feed bleibt).
 * Aendert keine bestehende Datei. Abhaengig von: member-wa-space-feed.js, community-helpers.js
 */
(function(){
'use strict';

var CROWN='<svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><path d="M2.5 19h19v2h-19zM22 7l-5 5-5-7-5 7-5-5 2.5 12h15z"/></svg>';
var LOCK='<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>';
var CHECK='<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>';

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
function priceLabel(s){
 var iv={monthly:'/ Monat',yearly:'/ Jahr',once:'einmalig'};
 return parseFloat(s.price_eur||0).toFixed(2).replace('.',',')+' \u20AC '+(iv[s.price_interval]||'');
}
function thumb(s){
 var col=s.color||'#6366F1';
 if(s.image_url) return '<img src="'+H.esc(s.image_url)+'" style="width:44px;height:44px;border-radius:12px;object-fit:cover;flex-shrink:0">';
 return '<div style="flex-shrink:0;width:44px;height:44px;border-radius:12px;background:'+col+'18;display:flex;align-items:center;justify-content:center;font-size:22px">'+H.esc(s.icon||'\uD83D\uDCAC')+'</div>';
}
function av(url,name){
 if(url) return '<img src="'+H.esc(url)+'" style="width:24px;height:24px;border-radius:50%;object-fit:cover;border:2px solid #fff;margin-left:-6px">';
 return '<div style="width:24px;height:24px;border-radius:50%;background:#6366f1;color:#fff;display:flex;align-items:center;justify-content:center;font-size:10px;border:2px solid #fff;margin-left:-6px">'+((name||'?')[0]||'?').toUpperCase()+'</div>';
}

async function renderPaywall(s){
 var ct=document.getElementById('wa-ct'); if(!ct) return;
 var w=document.getElementById('wa-welcome'); if(w) w.style.display='none';

 ct.innerHTML='<div class="wa-ct-head"><button class="wa-back" id="pw-back">&#8592;</button>'+
  thumb(s)+'<div class="wa-ct-head-info" style="margin-left:10px"><div class="wa-ct-head-name">'+H.esc(s.name||'Space')+'</div>'+
  '<div class="wa-ct-head-sub">Premium-Space</div></div></div>'+
  '<div class="wa-ct-body wfc-scroll" id="pw-body" style="padding:14px 12px"><div style="text-align:center;padding:30px;opacity:.4">Lade...</div></div>';
 document.getElementById('pw-back')?.addEventListener('click',function(){
  document.getElementById('wa-shell')?.classList.remove('wa-show-ct');
 });

 var sid=s.id, data=null;
 try{ data=await API.get('/spaces/'+sid+'/preview'); }catch(e){}
 var sp=(data&&data.space)?data.space:s;
 var members=(data&&data.members)?data.members:(s.preview_members||[]);
 var benefits=sp.teaser_benefits||[];
 if(typeof benefits==='string'){ try{benefits=JSON.parse(benefits);}catch(e){benefits=[];} }
 var isSub=sp.price_interval==='monthly'||sp.price_interval==='yearly';
 var cta=sp.access_type==='paid'?(isSub?'Jetzt abonnieren':'Jetzt freischalten'):'Jetzt freischalten';

 var ring=members.slice(0,6).map(function(m){return av(m.avatar_url,m.first_name||m.name);}).join('');
 var body=document.getElementById('pw-body'); if(!body) return;
 body.innerHTML=''+
  '<div style="display:flex;align-items:center;gap:8px;margin-bottom:12px">'+
   '<span style="display:inline-flex;align-items:center;gap:4px;background:linear-gradient(135deg,#F59E0B,#D97706);color:#fff;font-size:11px;font-weight:700;padding:4px 10px;border-radius:12px">'+CROWN+' Premium-Inhalt</span>'+
  '</div>'+
  '<div style="border:1.5px solid #F59E0B40;border-radius:14px;background:linear-gradient(135deg,#FEF9C320,#FDE68A10);padding:16px">'+
   '<div style="display:flex;align-items:flex-start;gap:8px;margin-bottom:10px">'+LOCK_BIG()+
    '<p style="font-size:14px;line-height:1.6;margin:0">'+H.esc(sp.teaser_text||sp.description||'Schalte diesen Space frei und erhalte Zugang zu exklusiven Inhalten deines Coaches.')+'</p></div>'+
   (benefits.length?'<div style="margin:12px 0">'+benefits.map(function(b){return '<div style="display:flex;align-items:flex-start;gap:8px;margin-bottom:6px"><span style="color:#10B981;flex-shrink:0;margin-top:2px">'+CHECK+'</span><span style="font-size:14px">'+H.esc(b)+'</span></div>';}).join('')+'</div>':'')+
   (ring?'<div style="display:flex;align-items:center;margin:10px 0 4px;padding-left:6px">'+ring+'<span style="margin-left:10px;font-size:13px;color:#6b7280">'+(sp.member_count||0)+' Mitglieder</span></div>':'')+
   '<div style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding-top:12px;margin-top:8px;border-top:1px solid #F59E0B30;flex-wrap:wrap">'+
    '<div><div style="font-size:20px;font-weight:800;color:#D97706">'+priceLabel(sp)+'</div>'+(isSub?'<div style="font-size:12px;color:#6b7280">Jederzeit k\u00FCndbar</div>':'')+'</div>'+
    '<button id="pw-cta" style="background:linear-gradient(135deg,#F59E0B,#D97706);border:none;color:#fff;font-weight:700;padding:11px 22px;border-radius:10px;cursor:pointer;font-size:14px;font-family:inherit;flex:1;min-width:160px">'+cta+'</button>'+
   '</div>'+
  '</div>'+
  '<p style="font-size:11px;color:#9ca3af;text-align:center;margin-top:12px">Sichere Zahlung \u00FCber Digistore24 \u00B7 Zugang sofort nach Kauf</p>';

 document.getElementById('pw-cta')?.addEventListener('click',async function(){
  var btn=this; btn.disabled=true; var orig=btn.textContent; btn.textContent='Wird geladen...';
  try{
   var ref=refId(), payload=ref?{ref:ref}:{};
   var r=await API.post('/spaces/'+sid+'/checkout',payload);
   if(r&&r.checkout_url){ window.location.href=r.checkout_url; return; }
   Toast.error((r&&r.message)||'Checkout nicht verf\u00FCgbar'); btn.disabled=false; btn.textContent=orig;
  }catch(e){ Toast.error((e&&e.message)||'Fehler beim Checkout'); btn.disabled=false; btn.textContent=orig; }
 });
}
function LOCK_BIG(){
 return '<span style="flex-shrink:0;color:#D97706">'+'<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>'+'</span>';
}

/* --- WaContent.open umschliessen + re-assert (bleibt aussen) --- */
function shouldPaywall(item){
 if(!item||item.type!=='space') return false;
 var s=item.raw||{};
 return s.access_type==='paid' && s.has_access!==true && !isAdmin();
}
function wrap(){
 if(typeof WaContent==='undefined'||!WaContent.open) return false;
 if(WaContent.open.__pwWrapped) return true;
 var prev=WaContent.open;
 var fn=function(item){
  if(shouldPaywall(item)){ renderPaywall(item.raw||{}); return; }
  return prev.call(WaContent,item);
 };
 fn.__pwWrapped=true;
 WaContent.open=fn;
 return true;
}
var tries=0;
var iv=setInterval(function(){
 tries++;
 wrap();
 if(tries>30) clearInterval(iv);
},250);
})();
