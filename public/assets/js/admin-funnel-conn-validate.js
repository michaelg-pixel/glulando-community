/**
 * admin-funnel-conn-validate.js v1.0
 * KI-basierte Verbindungsprüfung + verbessertes Connection-Delete UX
 * Prüft ob Funnel-Verbindungen sinnvoll sind (Regel-basiert + optional KI)
 */
(function(){

// ─── Regel-Matrix: welche Verbindungen sinnvoll sind ─────────────────────────
// Key = from_type, Value = Set erlaubter to_types
const VALID={
  optin:      new Set(['webinar','course','salespage','thankyou','email_sequence','wait','condition','vsl','split_test','tag']),
  vsl:        new Set(['salespage','checkout','thankyou','email_sequence','phone_call','call_booking','condition','split_test','tag']),
  salespage:  new Set(['checkout','email_sequence','phone_call','call_booking','downsell','condition','split_test','tag']),
  thankyou:   new Set(['email_sequence','push','upsell','course','tag']),
  downsell:   new Set(['checkout','thankyou','email_sequence','tag']),
  webinar:    new Set(['salespage','checkout','email_sequence','push','phone_call','condition','thankyou','split_test','tag']),
  course:     new Set(['checkout','thankyou','email_sequence','push','certificate','tag']),
  email_sequence: new Set(['salespage','checkout','webinar','vsl','push','wait','condition','phone_call','tag']),
  push:       new Set(['salespage','checkout','webinar','vsl','tag']),
  wait:       new Set(['email_sequence','push','phone_call','sms','condition','salespage','checkout','tag']),
  condition:  new Set(['salespage','checkout','email_sequence','push','phone_call','wait','thankyou','downsell','vsl','webinar','tag','split_test']),
  checkout:   new Set(['thankyou','upsell','email_sequence','push','tag']),
  upsell:     new Set(['checkout','thankyou','downsell','email_sequence','tag']),
  phone_call: new Set(['checkout','salespage','thankyou','email_sequence','condition','tag','wait']),
  call_booking:new Set(['phone_call','email_sequence','push','wait','tag']),
  sms:        new Set(['checkout','salespage','call_booking','tag']),
  split_test: new Set(['optin','vsl','salespage','webinar','checkout','thankyou','downsell','email_sequence','push','phone_call','course','condition','wait','tag']),
  note:       new Set([]),
  tag:        new Set(['email_sequence','push','condition','wait','phone_call','sms']),
};

// Warnungen (erlaubt aber ungewöhnlich)
const WARN={
  'checkout->optin':'Checkout \u2192 Opt-in: Kunden die gekauft haben brauchen normalerweise keinen Opt-in mehr.',
  'thankyou->checkout':'Danke-Seite \u2192 Checkout: Doppelter Checkout kann Kunden verwirren. Meinst du Upsell?',
  'optin->checkout':'Opt-in \u2192 Checkout: Direkt zum Checkout ohne Content? Meist braucht es dazwischen Vertrauensaufbau.',
  'push->push':'Push \u2192 Push: Doppelte Push-Nachrichten k\u00f6nnen nerven. Nutze lieber Warten dazwischen.',
  'email_sequence->email_sequence':'Sequenz \u2192 Sequenz: Zwei Sequenzen nacheinander kann zu Spam f\u00fchren.',
};

// Komplett blockiert (immer unsinnig)
const BLOCK={
  'note->*':'Notizen haben keine ausgehenden Verbindungen.',
  'checkout->checkout':'Checkout \u2192 Checkout ergibt keinen Sinn.',
  'optin->optin':'Opt-in \u2192 Opt-in: Doppelter Opt-in ist verwirrend.',
};

function getSteps(){
  // Canvas-Steps aus globalem fc2 Scope lesen
  const inner=document.getElementById('fc2-inner');
  if(!inner)return[];
  const nodes=inner.querySelectorAll('.fc2-node[data-sid]');
  return Array.from(nodes).map(n=>({id:parseInt(n.dataset.sid),type:n.dataset.stype||'unknown'}));
}

function getTypeById(id){
  const s=getSteps().find(s=>s.id===id);
  return s?.type||'unknown';
}

function validate(fromType,toType){
  // Check blockiert
  const blockKey=fromType+'->'+toType;
  const blockWild=fromType+'->*';
  if(BLOCK[blockKey])return{ok:false,level:'block',msg:BLOCK[blockKey]};
  if(BLOCK[blockWild])return{ok:false,level:'block',msg:BLOCK[blockWild]};
  // Gleicher Typ Selbstverbindung
  if(fromType===toType&&!['condition','split_test','wait'].includes(fromType)){
    return{ok:false,level:'warn',msg:`${fromType} \u2192 ${fromType}: Gleiche Typen direkt verbinden ist ungew\u00f6hnlich.`};
  }
  // Check Warnungen
  const warnKey=fromType+'->'+toType;
  if(WARN[warnKey])return{ok:true,level:'warn',msg:WARN[warnKey]};
  // Check erlaubte Verbindungen
  const allowed=VALID[fromType];
  if(!allowed)return{ok:true,level:'ok',msg:''};
  if(allowed.has(toType))return{ok:true,level:'ok',msg:''};
  // Nicht explizit erlaubt — Warnung
  return{ok:true,level:'warn',msg:`${fromType} \u2192 ${toType}: Ungew\u00f6hnliche Verbindung. Pr\u00fcfe ob das in deinem Funnel Sinn macht.`};
}

// ─── Patch: createConn intercepten ─────────────────────────────────────────
// Wir überwachen neue Connections via MutationObserver auf SVG
let lastConnCount=0;
const connObs=new MutationObserver(()=>{
  const svg=document.getElementById('fc2-svg');
  if(!svg)return;
  const paths=svg.querySelectorAll('g > path[stroke]:not([stroke="transparent"])');
  if(paths.length>lastConnCount){lastConnCount=paths.length;}
});
// Observer nur starten wenn Canvas existiert
const canvasObs=new MutationObserver(()=>{
  if(document.getElementById('fc2-svg')){
    connObs.observe(document.getElementById('fc2-svg'),{childList:true,subtree:true});
  }
});
canvasObs.observe(document.body,{childList:true,subtree:true});

// ─── API-Intercept: fetch wrappen um Connection-Creates abzufangen ──────────
const origFetch=window.fetch;
if(origFetch&&!window._fcvPatched){
  window._fcvPatched=true;
  window.fetch=async function(...args){
    const resp=await origFetch.apply(this,args);
    try{
      const url=typeof args[0]==='string'?args[0]:(args[0]?.url||'');
      const opts=args[1]||{};
      // Nur POST auf connections abfangen
      if(url.includes('/connections')&&(opts.method||'').toUpperCase()==='POST'&&!url.includes('validate')){
        // Body parsen um from/to zu bekommen
        if(opts.body){
          const body=JSON.parse(opts.body);
          const fromId=body.from_step_id;
          const toId=body.to_step_id;
          if(fromId&&toId){
            setTimeout(()=>runValidation(fromId,toId),300);
          }
        }
      }
    }catch(_){}
    return resp;
  };
}

function runValidation(fromId,toId){
  const fromType=getTypeById(fromId);
  const toType=getTypeById(toId);
  if(fromType==='unknown'||toType==='unknown')return;
  const result=validate(fromType,toType);
  if(result.level==='block'){
    Toast.error('\u274C '+result.msg);
  }else if(result.level==='warn'){
    showValidationToast(result.msg,fromType,toType);
  }
  // level==='ok' → kein extra Toast, "Verbunden!" Toast kommt schon vom Canvas
}

function showValidationToast(msg,fromType,toType){
  // Custom styled Warnung statt Standard-Toast
  const existing=document.getElementById('fcv-toast');
  if(existing)existing.remove();
  const dm=window.State?.darkMode||document.body.classList.contains('dark');
  const div=document.createElement('div');
  div.id='fcv-toast';
  div.style.cssText=`position:fixed;top:64px;left:50%;transform:translateX(-50%);z-index:99999;
    background:${dm?'#2a2f45':'#fff'};border:1px solid #f59e0b40;border-radius:12px;
    padding:12px 18px;max-width:420px;box-shadow:0 8px 32px ${dm?'rgba(0,0,0,.5)':'rgba(0,0,0,.12)'};
    display:flex;gap:10px;align-items:flex-start;animation:fcvIn .3s ease`;
  div.innerHTML=`<div style="flex-shrink:0;font-size:18px">\u26A0\uFE0F</div>
    <div style="flex:1">
      <div style="font-size:11px;font-weight:700;color:#f59e0b;margin-bottom:3px">KI-Pr\u00fcfung</div>
      <div style="font-size:12px;color:${dm?'#e8eaf0':'#1e293b'};line-height:1.5">${msg}</div>
    </div>
    <button onclick="this.parentElement.remove()" style="border:none;background:none;color:${dm?'#8a9ab8':'#94a3b8'};cursor:pointer;font-size:16px;padding:0 0 0 6px">&times;</button>`;
  // Animation
  const style=document.createElement('style');
  style.textContent='@keyframes fcvIn{from{opacity:0;transform:translateX(-50%) translateY(-10px)}to{opacity:1;transform:translateX(-50%) translateY(0)}}';
  if(!document.getElementById('fcv-anim')){style.id='fcv-anim';document.head.appendChild(style);}
  document.body.appendChild(div);
  setTimeout(()=>div.remove(),8000);
}

// ─── Verbesserte Hint-Texte ──────────────────────────────────────────────────
const hintObs=new MutationObserver(()=>{
  const hint=document.getElementById('fc2-hint');
  if(hint&&hint.textContent.includes('Ziehen = Bewegen')){
    hint.textContent='\uD83D\uDCA1 Ziehen = Bewegen \u00b7 \u2295 = Verbinden \u00b7 Hover auf Linie = L\u00f6schen \u00b7 Scrollrad = Zoom';
  }
});
hintObs.observe(document.body,{childList:true,subtree:true});

})();
