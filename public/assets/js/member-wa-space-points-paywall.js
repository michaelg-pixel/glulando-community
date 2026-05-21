/**
 * member-wa-space-points-paywall.js v1.2
 *
 * v1.2: Nach erfolgreichem Punkte-Eintausch wird Event 'gulu:points-changed'
 *       gefeuert -> der Punkte-Chip (member-wa-mobile-rewards-chip.js) aktualisiert
 *       den angezeigten Punktestand SOFORT (statt erst beim 20s-Poll).
 * v1.1: FIX leere Feeds — modulweite _prevOpen-Variable verursachte zusammen mit
 *       der Paid-Paywall (gegenseitiges Re-Wrapping per Interval) einen Zyklus in
 *       WaContent.open -> Endlos-Rekursion -> Feed blieb bei ALLEN Spaces leer.
 *       Jetzt: closure-lokales prev, nur EINMAL wrappen, Reopen ohne _prevOpen.
 * v1.0: Erste Punkte-Paywall.
 *
 * Zeigt im wa-Space-Feed eine Punkte-Paywall wenn ein Member einen
 * Space mit access_type='credits' (Punkte-Eintausch) oeffnet, den er
 * noch nicht freigeschaltet hat. Button -> POST /spaces/{id}/redeem-points
 * (Backend: SpaceCheckoutController::redeemPoints -> SpacePaymentService).
 * Nach Erfolg wird der echte Feed geoeffnet.
 *
 * Greift NUR bei access_type='credits' & has_access!==true & kein Admin.
 * Aendert keine bestehende Datei. Analog zu member-wa-space-paywall.js (paid).
 * Abhaengig von: member-wa-space-feed.js, community-helpers.js
 */
(function(){
'use strict';

var STAR='<svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14l-5-4.87 6.91-1.01z"/></svg>';
var CHECK='<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>';

function isAdmin(){
 return typeof State!=='undefined' && State.user && (State.user.role==='admin' || State.user.role==='superadmin');
}
function intervalTxt(s){
 return s.credit_interval==='monthly' ? 'fuer 30 Tage' : 'dauerhaft';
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

async function fetchBalance(){
 try{ var r=await API.get('/gamification/balance'); return parseInt((r&&(r.points!=null?r.points:r.balance))||0,10); }
 catch(e){ return 0; }
}

async function renderPaywall(s){
 var ct=document.getElementById('wa-ct'); if(!ct) return;
 var w=document.getElementById('wa-welcome'); if(w) w.style.display='none';

 var benefits=s.teaser_benefits||[];
 if(typeof benefits==='string'){ try{benefits=JSON.parse(benefits);}catch(e){benefits=[];} }
 var members=(s.preview_members||[]);
 var cost=parseInt(s.credit_cost||0,10);
 var ring=members.slice(0,6).map(function(m){return av(m.avatar_url,m.first_name||m.name);}).join('');
 var teaser=s.teaser_text||s.description||'Schalte diesen Space mit deinen gesammelten Punkten frei.';

 ct.innerHTML=''+
  '<div class="wa-ct-head"><button class="wa-back" id="ppw-back">&#8592;</button>'+
   '<div style="display:flex;align-items:center;gap:10px;margin-left:4px">'+thumb(s,38)+
   '<div class="wa-ct-head-info"><div class="wa-ct-head-name">'+H.esc(s.name||'Space')+'</div>'+
   '<div class="wa-ct-head-sub">Punkte-Space</div></div></div></div>'+
  '<div class="wa-ct-body wfc-scroll" style="padding:24px 16px;display:flex;justify-content:center">'+
   '<div style="width:100%;max-width:480px">'+
    '<div style="background:#fff;border:1px solid #ececec;border-radius:20px;box-shadow:0 6px 24px rgba(0,0,0,.06);overflow:hidden">'+
     '<div style="background:linear-gradient(135deg,#EDE9FE,#DDD6FE);padding:22px 20px 18px;text-align:center">'+
      '<div style="display:inline-flex;align-items:center;gap:5px;background:linear-gradient(135deg,#7C3AED,#6366F1);color:#fff;font-size:11px;font-weight:700;padding:4px 11px;border-radius:20px;letter-spacing:.3px;margin-bottom:12px">'+STAR+' PUNKTE-SPACE</div>'+
      '<div style="display:flex;justify-content:center;margin-bottom:10px">'+thumb(s,64)+'</div>'+
      '<div style="font-size:19px;font-weight:800;color:#1f2937">'+H.esc(s.name||'Space')+'</div>'+
     '</div>'+
     '<div style="padding:20px">'+
      '<p style="font-size:14px;line-height:1.6;color:#4b5563;margin:0 0 16px;text-align:center">'+H.esc(teaser)+'</p>'+
      (benefits.length?'<div style="margin-bottom:18px">'+benefits.map(function(b){return '<div style="display:flex;align-items:flex-start;gap:9px;margin-bottom:9px"><span style="display:inline-flex;align-items:center;justify-content:center;width:22px;height:22px;border-radius:50%;background:#7C3AED15;color:#7C3AED;flex-shrink:0">'+CHECK+'</span><span style="font-size:14px;color:#374151;line-height:1.4;padding-top:1px">'+H.esc(b)+'</span></div>';}).join('')+'</div>':'')+
      (ring?'<div style="display:flex;align-items:center;justify-content:center;margin-bottom:18px;padding-left:7px">'+ring+'<span style="margin-left:12px;font-size:13px;color:#6b7280">'+(s.member_count||0)+' Mitglieder dabei</span></div>':'')+
      '<div style="text-align:center;margin-bottom:6px"><div style="font-size:24px;font-weight:800;color:#7C3AED">'+cost+' Punkte</div><div style="font-size:12px;color:#9ca3af">Zugang '+intervalTxt(s)+'</div></div>'+
      '<div id="ppw-bal" style="text-align:center;font-size:13px;color:#6b7280;margin-bottom:14px">Dein Punktestand wird geladen...</div>'+
      '<button id="ppw-cta" disabled style="width:100%;background:linear-gradient(135deg,#7C3AED,#6366F1);border:none;color:#fff;font-weight:700;padding:14px;border-radius:12px;cursor:pointer;font-size:15px;font-family:inherit;box-shadow:0 4px 12px rgba(124,58,237,.3);opacity:.6">Mit '+cost+' Punkten freischalten</button>'+
      '<p id="ppw-hint" style="font-size:11px;color:#9ca3af;text-align:center;margin:12px 0 0;display:flex;align-items:center;justify-content:center;gap:5px">\u2B50 Punkte sammelst du durch Aktivitaet in der Community</p>'+
     '</div>'+
    '</div>'+
   '</div>'+
  '</div>';

 document.getElementById('ppw-back')?.addEventListener('click',function(){
  document.getElementById('wa-shell')?.classList.remove('wa-show-ct');
 });

 var balEl=document.getElementById('ppw-bal');
 var cta=document.getElementById('ppw-cta');
 var bal=await fetchBalance();
 if(balEl) balEl.textContent='Dein Punktestand: '+bal+' Punkte';
 if(cta){
  if(bal>=cost){
   cta.disabled=false; cta.style.opacity='1';
   cta.addEventListener('click',function(){ doRedeem(s, this); });
  }else{
   var miss=cost-bal;
   cta.textContent='Dir fehlen noch '+miss+' Punkte';
   var hint=document.getElementById('ppw-hint');
   if(hint) hint.textContent='Sammle '+miss+' weitere Punkte durch Posts, Kommentare und Logins.';
  }
 }
}

async function doRedeem(s, btn){
 var orig=btn.textContent; btn.disabled=true; btn.style.opacity='.6'; btn.textContent='Wird freigeschaltet...';
 try{
  var res=await fetch(API.base+'/spaces/'+s.id+'/redeem-points',{
   method:'POST',
   headers:{'Content-Type':'application/json','Authorization':'Bearer '+(typeof State!=='undefined'?State.token:'')},
   credentials:'include',
   body:'{}'
  });
  var j={}; try{ j=await res.json(); }catch(e){}
  var d=j.data||j;
  if(res.ok && (d.space_id||j.success)){
   if(typeof Toast!=='undefined') Toast.success('Space freigeschaltet! \uD83C\uDF89');
   // Punkte-Chip + Strip sofort aktualisieren, dann echten Feed oeffnen
   try{ window.dispatchEvent(new Event('gulu:points-changed')); }catch(e){}
   try{ if(typeof window.refreshSpacesStrip==='function') window.refreshSpacesStrip(); }catch(e){}
   s.has_access=true;
   reopenFeed(s);
   return;
  }
  var msg=j.message||j.error||(res.status===402?'Nicht genug Punkte.':'Freischalten nicht moeglich.');
  if(typeof Toast!=='undefined') Toast.error(msg);
  btn.disabled=false; btn.style.opacity='1'; btn.textContent=orig;
 }catch(e){
  if(typeof Toast!=='undefined') Toast.error('Verbindungsfehler.');
  btn.disabled=false; btn.style.opacity='1'; btn.textContent=orig;
 }
}

/* Nach Unlock echten Space-Feed oeffnen. has_access ist jetzt true -> shouldPaywall
 * liefert false -> der Aufruf faellt durch die Wrapper-Kette bis zu openSpaceFeed. */
function reopenFeed(s){
 try{
  if(typeof WaContent!=='undefined' && WaContent.open){
   WaContent.open({type:'space',id:s.id,raw:s});
   return;
  }
 }catch(e){}
 setTimeout(function(){ location.reload(); }, 300);
}

/* --- WaContent.open umschliessen ---
 * WICHTIG: closure-lokales prev (kein geteiltes Modul-Var!) und nur EINMAL wrappen,
 * sonst Zyklus/Rekursion durch gegenseitiges Re-Wrapping mit der Paid-Paywall. */
var _wrapped=false;
function shouldPaywall(item){
 if(!item||item.type!=='space') return false;
 var s=item.raw||{};
 return s.access_type==='credits' && s.has_access!==true && !isAdmin();
}
function wrap(){
 if(_wrapped) return;
 if(typeof WaContent==='undefined'||!WaContent.open) return;
 if(WaContent.open.__ppWrapped){ _wrapped=true; return; }
 var prev=WaContent.open;
 var fn=function(item){
  if(shouldPaywall(item)){ renderPaywall(item.raw||{}); return; }
  return prev.call(WaContent,item);
 };
 fn.__ppWrapped=true;
 WaContent.open=fn;
 _wrapped=true;
}
var tries=0;
var iv=setInterval(function(){ tries++; wrap(); if(_wrapped||tries>40) clearInterval(iv); },250);
})();
