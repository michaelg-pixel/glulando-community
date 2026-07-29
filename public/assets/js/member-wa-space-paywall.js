/**
 * member-wa-space-paywall.js v2.1
 * v2.1: Premium-Redesign.
 *       - Theme-Erkennung: liest die tatsaechliche Hintergrundfarbe des
 *         Containers und waehlt danach die Palette. Die Karte war bisher fest
 *         weiss und stand als heller Block in der dunklen Community.
 *       - Hero mit Bild: ist image_url gesetzt, wird es als Cover mit
 *         Verlauf-Overlay gezeigt (statt nur als kleines Thumbnail).
 *       - Icon-Fallback: icon enthaelt bei ueber die Admin-UI angelegten
 *         Spaces oft einen Lucide-NAMEN ("users") statt eines Emojis - der
 *         wurde bisher als Text gerendert (sichtbarer Fehler). Nicht-Emojis
 *         werden jetzt erkannt und durch ein SVG ersetzt.
 *       - Preis mit Kontext, Benefit-Block mit Ueberschrift, Trust-Zeile.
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
var CHECK='<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>';
var LOCK='<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/></svg>';
var USERS='<svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75"/></svg>';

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

/* v2.1: Palette aus dem tatsaechlichen Hintergrund ableiten.
   Die App hat einen eigenen Dark-Toggle - prefers-color-scheme waere also
   falsch. Stattdessen die gerenderte Farbe messen und die Helligkeit
   bestimmen. Faellt bei transparent/unbekannt auf hell zurueck. */
function palette(){
 var dark=false;
 try{
  var el=document.getElementById('wa-ct')||document.body;
  var bg='';
  while(el && !bg){
   var c=getComputedStyle(el).backgroundColor||'';
   if(c && c!=='transparent' && c.indexOf('rgba(0, 0, 0, 0)')===-1) bg=c;
   el=el.parentElement;
  }
  var m=bg.match(/(\d+)\D+(\d+)\D+(\d+)/);
  if(m){
   var lum=(0.299*+m[1]+0.587*+m[2]+0.114*+m[3]);
   dark=lum<128;
  }
 }catch(e){}
 return dark ? {
  card:'#1c1f26', border:'rgba(255,255,255,.09)', title:'#f5f6f8',
  text:'#b9bfca', soft:'#7f8794', shadow:'0 18px 50px rgba(0,0,0,.45)',
  chip:'rgba(255,255,255,.06)'
 } : {
  card:'#ffffff', border:'#ececec', title:'#1f2937',
  text:'#4b5563', soft:'#9ca3af', shadow:'0 14px 40px rgba(0,0,0,.10)',
  chip:'#f6f7f9'
 };
}

/* v2.1: icon ist oft ein Lucide-Name ("users","video"), kein Emoji.
   Reine ASCII-Woerter werden als Icon-Namen behandelt -> SVG statt Text. */
function isEmoji(v){
 if(!v) return false;
 return !/^[a-z0-9_-]+$/i.test(String(v).trim());
}
function glyph(s,size){
 var ic=s.icon||'';
 if(isEmoji(ic)) return '<span style="font-size:'+Math.round(size*0.52)+'px;line-height:1">'+H.esc(ic)+'</span>';
 return USERS;
}
function priceTxt(s){
 var p=parseFloat(s.price_eur||0);
 if(!p) return '';
 var iv={monthly:'/ Monat',yearly:'/ Jahr',once:'einmalig'};
 return p.toFixed(2).replace('.',',')+' \u20AC '+(iv[s.price_interval]||'');
}
function thumb(s,sz){
 if(s.image_url) return '<img src="'+H.esc(s.image_url)+'" style="width:'+sz+'px;height:'+sz+'px;border-radius:12px;object-fit:cover">';
 var col=s.color||'#6366F1';
 return '<div style="width:'+sz+'px;height:'+sz+'px;border-radius:12px;background:'+col+'26;color:'+col+';display:flex;align-items:center;justify-content:center">'+glyph(s,sz)+'</div>';
}
function av(url,name,P){
 var br=P.card;
 if(url) return '<img src="'+H.esc(url)+'" style="width:28px;height:28px;border-radius:50%;object-fit:cover;border:2px solid '+br+';margin-left:-8px">';
 return '<div style="width:28px;height:28px;border-radius:50%;background:#6366f1;color:#fff;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;border:2px solid '+br+';margin-left:-8px">'+((name||'?')[0]||'?').toUpperCase()+'</div>';
}

/* Hero: mit Bild als Cover, sonst Farbverlauf aus der Space-Farbe. */
function heroHtml(s){
 var col=s.color||'#F59E0B';
 var badge='<div style="display:inline-flex;align-items:center;gap:6px;background:rgba(255,255,255,.92);color:#92400e;font-size:10.5px;font-weight:800;padding:5px 12px;border-radius:20px;letter-spacing:.6px;text-transform:uppercase">'+CROWN+' Premium</div>';
 var title='<div style="font-size:21px;font-weight:800;color:#fff;margin-top:10px;line-height:1.25;text-shadow:0 2px 12px rgba(0,0,0,.35)">'+H.esc(s.name||'Space')+'</div>';

 if(s.image_url){
  return '<div style="position:relative;height:190px;background:#111 url(\''+H.esc(s.image_url)+'\') center/cover no-repeat">'+
   '<div style="position:absolute;inset:0;background:linear-gradient(180deg,rgba(0,0,0,.15) 0%,rgba(0,0,0,.35) 45%,rgba(0,0,0,.82) 100%)"></div>'+
   '<div style="position:absolute;left:0;right:0;bottom:0;padding:18px 20px;text-align:left">'+badge+title+'</div>'+
  '</div>';
 }
 return '<div style="position:relative;padding:26px 20px 22px;text-align:center;background:linear-gradient(140deg,'+col+' 0%,'+col+'cc 55%,#0f172a 160%);overflow:hidden">'+
  '<div style="position:absolute;top:-40px;right:-30px;width:150px;height:150px;border-radius:50%;background:rgba(255,255,255,.10)"></div>'+
  '<div style="position:absolute;bottom:-55px;left:-25px;width:120px;height:120px;border-radius:50%;background:rgba(255,255,255,.07)"></div>'+
  '<div style="position:relative">'+badge+
   '<div style="display:flex;justify-content:center;margin:14px 0 4px">'+
    '<div style="width:76px;height:76px;border-radius:22px;background:rgba(255,255,255,.18);border:1px solid rgba(255,255,255,.28);color:#fff;display:flex;align-items:center;justify-content:center">'+glyph(s,76)+'</div>'+
   '</div>'+title+
  '</div>'+
 '</div>';
}

function renderPaywall(s){
 var ct=document.getElementById('wa-ct'); if(!ct) return;
 var w=document.getElementById('wa-welcome'); if(w) w.style.display='none';
 var P=palette();

 var benefits=s.teaser_benefits||[];
 if(typeof benefits==='string'){ try{benefits=JSON.parse(benefits);}catch(e){benefits=[];} }
 if(!Array.isArray(benefits)) benefits=[];
 var members=(s.preview_members||[]);
 var isSub=s.price_interval==='monthly'||s.price_interval==='yearly';
 var price=priceTxt(s);
 var ctaTxt=isSub?'Jetzt abonnieren':'Zugang freischalten';
 var ring=members.slice(0,6).map(function(m){return av(m.avatar_url,m.first_name||m.name,P);}).join('');
 var teaser=s.teaser_text||s.description||'Schalte diesen Space frei und erhalte Zugang zu exklusiven Inhalten deines Coaches.';

 ct.innerHTML=''+
  '<div class="wa-ct-head"><button class="wa-back" id="pw-back">&#8592;</button>'+
   '<div style="display:flex;align-items:center;gap:10px;margin-left:4px">'+thumb(s,38)+
   '<div class="wa-ct-head-info"><div class="wa-ct-head-name">'+H.esc(s.name||'Space')+'</div>'+
   '<div class="wa-ct-head-sub">Premium-Space</div></div></div></div>'+
  '<div class="wa-ct-body wfc-scroll" style="padding:22px 14px 34px;display:flex;justify-content:center">'+
   '<div style="width:100%;max-width:470px">'+
    '<div style="background:'+P.card+';border:1px solid '+P.border+';border-radius:22px;box-shadow:'+P.shadow+';overflow:hidden">'+
     heroHtml(s)+
     '<div style="padding:20px 20px 22px">'+
      '<p style="font-size:14.5px;line-height:1.65;color:'+P.text+';margin:0 0 18px;text-align:center">'+H.esc(teaser)+'</p>'+
      (benefits.length?
       '<div style="font-size:10.5px;font-weight:800;letter-spacing:.7px;text-transform:uppercase;color:'+P.soft+';margin-bottom:11px">Das ist enthalten</div>'+
       '<div style="margin-bottom:20px">'+benefits.map(function(b){
        return '<div style="display:flex;align-items:flex-start;gap:10px;margin-bottom:10px">'+
         '<span style="display:inline-flex;align-items:center;justify-content:center;width:21px;height:21px;border-radius:50%;background:#10B98122;color:#10B981;flex-shrink:0;margin-top:1px">'+CHECK+'</span>'+
         '<span style="font-size:14px;color:'+P.title+';line-height:1.5">'+H.esc(b)+'</span></div>';
       }).join('')+'</div>':'')+
      (ring?'<div style="display:flex;align-items:center;justify-content:center;margin-bottom:18px;padding-left:8px">'+ring+
        '<span style="margin-left:13px;font-size:13px;color:'+P.soft+'">'+(s.member_count||0)+' Mitglieder dabei</span></div>':'')+
      (price?'<div style="text-align:center;background:'+P.chip+';border-radius:14px;padding:14px;margin-bottom:16px">'+
        '<div style="font-size:27px;font-weight:800;color:'+P.title+';letter-spacing:-.5px">'+price+'</div>'+
        '<div style="font-size:12px;color:'+P.soft+';margin-top:3px">'+(isSub?'Jederzeit k\u00FCndbar':'Einmalig \u2013 keine Folgekosten')+'</div>'+
       '</div>':'')+
      '<button id="pw-cta" style="width:100%;background:linear-gradient(135deg,#F59E0B,#D97706);border:none;color:#fff;font-weight:800;padding:16px;border-radius:14px;cursor:pointer;font-size:15.5px;font-family:inherit;letter-spacing:.2px;box-shadow:0 8px 22px rgba(217,119,6,.34)">'+ctaTxt+'</button>'+
      '<p style="font-size:11.5px;color:'+P.soft+';text-align:center;margin:13px 0 0;display:flex;align-items:center;justify-content:center;gap:6px;flex-wrap:wrap">'+LOCK+' Sichere Zahlung \u00FCber Digistore24 \u00B7 Zugang sofort nach Kauf</p>'+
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
