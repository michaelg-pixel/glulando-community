/**
 * admin-composer-extras.js v5.11
 * v5.11 (28.05.2026): CTA-Redesign
 *  - Zweiter Button (Gruenderkunden/Bestandskunden) aus der UI entfernt.
 *    cta_founder_* wird nicht mehr gesendet (Backend-Feld bleibt, Rollback-safe).
 *  - NEU: Design-Auswahl fuer den CTA-Button (8 Presets, mobil-optimiert).
 *    Sendet cta_primary_style. Render-Klassen existieren bereits in
 *    community-cta-render.js (style-classic..neon). Backend buildCtaMetadata
 *    wurde um style-Whitelist erweitert.
 * v5.10 (19.05.2026): Robustness-Fixes (Toast-Hook Timestamp-Korrelation,
 *    Stale-State-Cleanup bei API-Fehler, Anti-Doppel-Trigger).
 * v5.9: Countdown nutzt echte Post-ID aus POST /posts-Response.
 * v5.8: + Banner-Farbauswahl im Countdown-Panel.
 * v5.7: Counter-Lite — Werte inline im Token.
 * v5.6: CTA als Post-Metadata.
 */
(function(){
'use strict';

var _cdTarget=null,_cdLabel='',_cdEmoji='\ud83d\ude80',_cdUrl='',_cdCtaExp='',_cdExpText='',_cdBannerColor='green';
var _ctaUrl='',_ctaText='Jetzt sichern',_ctaStyle='classic';
var _lastCreatedPostId=0;  /* v5.9: ID des zuletzt erstellten Posts via API.post-Hook */
var _lastCreatedAt=0;      /* v5.10: Timestamp fuer Trigger-Korrelation (Anti-False-Positive) */

/* v5.11: Button-Design-Presets (synchron mit community-cta-render.js style-*) */
var CTA_STYLES=[
 ['classic','Classic','linear-gradient(135deg,var(--primary,#1a9e7a),#0d6b52)','#fff'],
 ['sunset','Sunset','linear-gradient(135deg,#f97316,#ef4444)','#fff'],
 ['purple','Pulse \u2728','linear-gradient(135deg,#7c3aed,#ec4899)','#fff'],
 ['gold','Gold','linear-gradient(135deg,#f59e0b,#fbbf24,#f59e0b)','#fff'],
 ['dark','Dark','#111827','#fff'],
 ['outline','Outline','#ffffff','var(--primary,#1a9e7a)'],
 ['fire','Fire \u2728','linear-gradient(110deg,#dc2626,#f97316,#fbbf24)','#fff'],
 ['neon','Neon \u2728','#0f172a','#06b6d4']
];
function ctaStyleChips(){
 return CTA_STYLES.map(function(s){
  var isOutline=s[0]==='outline';
  var extra=isOutline?'border:2px solid '+s[3]+';text-shadow:none;':'';
  var sel=s[0]==='classic'?' sel':'';
  return '<button type="button" class="ace-style-chip'+sel+'" data-style="'+s[0]+'" '+
   'style="background:'+s[2]+';color:'+s[3]+';'+extra+'">'+s[1]+'</button>';
 }).join('');
}

if(!document.getElementById('ace-css')){
 var s=document.createElement('style');s.id='ace-css';
 s.textContent=
  '.ace-panel{background:#f9fafb;border:1px solid #e5e7eb;border-radius:10px;padding:10px 12px;margin:8px 0 0;font-size:13px}'+
  '.ace-panel label{display:block;font-size:12px;font-weight:600;color:#6b7280;margin-bottom:3px}'+
  '.ace-panel input,.ace-panel select{width:100%;padding:7px 10px;border:1px solid #e5e7eb;border-radius:8px;font-size:13px;background:#fff;color:#1f2937;font-family:inherit;box-sizing:border-box;margin-bottom:6px}'+
  '.ace-panel button.ace-save{width:100%;padding:8px;border:none;border-radius:8px;background:#6366f1;color:#fff;font-weight:700;font-size:13px;cursor:pointer;font-family:inherit;margin-top:4px}'+
  '.ace-panel button.ace-save:hover{background:#4f46e5}'+
  '.ace-row{display:flex;gap:8px}.ace-row>*{flex:1;min-width:0}'+
  '.ace-divider{border:none;border-top:1px dashed #e5e7eb;margin:10px 0 8px}'+
  '.ace-subhead{font-size:11px;font-weight:700;color:#6366f1;text-transform:uppercase;letter-spacing:.5px;margin-bottom:6px}'+
  '.ace-live{background:#0f172a;border-radius:8px;padding:10px;margin:8px 0 4px;text-align:center;color:#e2e8f0}'+
  '.ace-live-num{font-size:28px;font-weight:900;color:#fff}'+
  '.ace-live-bar{height:6px;background:rgba(255,255,255,.1);border-radius:3px;margin:6px 0;overflow:hidden}'+
  '.ace-live-fill{height:100%;border-radius:3px;background:linear-gradient(90deg,#6366f1,#8b5cf6);transition:width .3s}'+
  '.ace-hint{font-size:11px;color:#9ca3af;margin-top:2px;margin-bottom:6px}'+
  '.ace-cta-col{min-width:0}'+
  '.ace-style-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:6px;margin:2px 0 4px}'+
  '.ace-style-chip{height:40px;border-radius:8px;border:2px solid transparent;cursor:pointer;font-size:10px;font-weight:700;font-family:inherit;display:flex;align-items:center;justify-content:center;text-align:center;padding:2px;overflow:hidden;line-height:1.1;text-shadow:0 1px 2px rgba(0,0,0,.3);transition:transform .12s}'+
  '.ace-style-chip:active{transform:scale(.95)}'+
  '.ace-style-chip.sel{border-color:#1f2937;box-shadow:0 0 0 2px #fff inset,0 2px 6px rgba(0,0,0,.18)}'+
  '.ace-cd-preview{height:8px;border-radius:4px;margin:2px 0 8px}'+
  '@media(max-width:380px){.ace-style-grid{grid-template-columns:repeat(2,1fr)}}'+
  '@media(max-width:480px){.ace-row{flex-direction:column}}';
 document.head.appendChild(s);
}

/* Counter button inject */
function injectCounterBtn(){
 var cta=document.getElementById('wfc-cta-btn');
 if(!cta||document.getElementById('wfc-counter-btn'))return;
 var btn=document.createElement('button');
 btn.type='button';btn.id='wfc-counter-btn';
 btn.style.cssText='display:inline-flex;align-items:center;gap:4px;padding:5px 10px;border-radius:8px;border:none;background:#eef2ff;cursor:pointer;font-size:12px;color:#4338ca;font-family:inherit;transition:background .15s;font-weight:600';
 btn.textContent='\uD83D\uDCCA Counter';
 cta.parentElement.insertBefore(btn,cta.nextSibling);
}
setInterval(function(){if(location.pathname!=='/dashboard'&&location.pathname!=='/feed')return;injectCounterBtn();},600);

/* Counter click — Lite: Token-basiert, kein API-Call */
document.addEventListener('click',function(e){
 if(!e.target.closest('#wfc-counter-btn'))return;
 e.preventDefault();e.stopPropagation();
 var comp=document.getElementById('wfc-composer');if(!comp)return;
 var ex=comp.querySelector('.ace-counter-panel');
 var btn=document.getElementById('wfc-counter-btn');
 if(ex){ex.remove();if(btn)btn.style.background='';return;}
 if(btn)btn.style.background='rgba(99,102,241,.1)';

 var ta=document.getElementById('wfc-ta');
 var initT=100,initS=0;
 if(ta){
  var m=ta.value.match(/\[live-counter:(\d+):(\d+)\]/);
  if(m){initT=parseInt(m[1],10)||100;initS=parseInt(m[2],10)||0;}
 }

 var p=document.createElement('div');p.className='ace-panel ace-counter-panel';
 p.innerHTML='<div style="font-weight:700;font-size:13px;margin-bottom:8px">\uD83D\uDCCA Slot-Counter</div>'+
   '<div class="ace-row"><div><label>Gesamt</label><input type="number" class="ace-ct-total" value="'+initT+'" min="1"></div>'+
   '<div><label>Vergeben</label><input type="number" class="ace-ct-sold" value="'+initS+'" min="0"></div></div>'+
   '<div class="ace-live"><div class="ace-live-num ace-ct-preview-num">'+Math.max(0,initT-initS)+'</div>'+
   '<div style="font-size:11px;color:#94a3b8">noch verf\u00fcgbar</div>'+
   '<div class="ace-live-bar"><div class="ace-live-fill ace-ct-preview-bar" style="width:'+Math.round(initS/initT*100)+'%"></div></div></div>'+
   '<button class="ace-save ace-ct-save">\u2705 Speichern &amp; einf\u00fcgen</button>';
 var tb=comp.querySelector('.wfc-comp-toolbar');
 if(tb)comp.insertBefore(p,tb);else comp.appendChild(p);

 function updP(){
  var t=parseInt(p.querySelector('.ace-ct-total').value)||100,s=parseInt(p.querySelector('.ace-ct-sold').value)||0;
  if(s>t)s=t;
  p.querySelector('.ace-ct-preview-num').textContent=Math.max(0,t-s);
  p.querySelector('.ace-ct-preview-bar').style.width=Math.round(s/t*100)+'%';
 }
 p.querySelector('.ace-ct-total').addEventListener('input',updP);
 p.querySelector('.ace-ct-sold').addEventListener('input',updP);

 p.querySelector('.ace-ct-save').addEventListener('click',function(){
  var t=parseInt(p.querySelector('.ace-ct-total').value)||100,s=parseInt(p.querySelector('.ace-ct-sold').value)||0;
  if(t<1)t=1;if(s<0)s=0;if(s>t)s=t;
  var token='[live-counter:'+t+':'+s+']';
  var ta2=document.getElementById('wfc-ta');
  if(ta2){
   var cleaned=ta2.value.replace(/\[live-counter(?::\d+:\d+)?\]\s*/g,'').trim();
   ta2.value=cleaned?cleaned+'\n\n'+token:token;
   ta2.dispatchEvent(new Event('input',{bubbles:true}));
  }
  if(typeof Toast!=='undefined')Toast.success('Counter eingef\u00fcgt');
  p.remove();
  if(btn)btn.style.background='';
 });
});

/* Banner-Color Presets (synchron mit community-countdown-post.js v1.4) */
var CD_COLORS={
 green: ['#059669','#10b981','\uD83D\uDFE2 Gr\u00fcn'],
 blue:  ['#1d4ed8','#3b82f6','\uD83D\uDD35 Blau'],
 purple:['#7c3aed','#a855f7','\uD83D\uDFE3 Lila'],
 red:   ['#dc2626','#ef4444','\uD83D\uDD34 Rot'],
 orange:['#ea580c','#f97316','\uD83D\uDFE0 Orange'],
 dark:  ['#1e293b','#475569','\u26AB Dunkel']
};
function colorOptions(){
 var h='';Object.keys(CD_COLORS).forEach(function(k){h+='<option value="'+k+'">'+CD_COLORS[k][2]+'</option>';});return h;
}
function colorGradient(k){var c=CD_COLORS[k]||CD_COLORS.green;return 'linear-gradient(135deg,'+c[0]+','+c[1]+')';}

/* Countdown button */
document.addEventListener('click',function(e){
 if(!e.target.closest('#wfc-cd-btn'))return;
 e.preventDefault();e.stopPropagation();
 var comp=document.getElementById('wfc-composer');if(!comp)return;
 var ex=comp.querySelector('.ace-cd-panel');
 var btn=document.getElementById('wfc-cd-btn');
 if(ex){ex.remove();if(btn)btn.style.background='';_cdTarget=null;return;}
 if(btn)btn.style.background='rgba(0,168,132,.08)';
 var d=new Date();d.setDate(d.getDate()+60);
 var d2=new Date();d2.setDate(d2.getDate()+67);
 _cdTarget=d.toISOString().slice(0,16);_cdLabel='Launch Countdown';_cdEmoji='\ud83d\ude80';_cdUrl='';_cdCtaExp=d2.toISOString().slice(0,16);_cdExpText='Angebot abgelaufen \u2014 Lifetime Deal ist nicht mehr verf\u00fcgbar.';_cdBannerColor='green';
 var p=document.createElement('div');p.className='ace-panel ace-cd-panel';
 p.innerHTML=
  '<label>Countdown-Ziel</label><input type="datetime-local" class="ace-cd-t" value="'+_cdTarget+'">'+
  '<div class="ace-row"><div><label>Label</label><input class="ace-cd-l" value="Launch Countdown" maxlength="60"></div><div><label>Emoji</label><select class="ace-cd-e"><option value="\ud83d\ude80">\ud83d\ude80 Rakete</option><option value="\ud83d\udd25">\ud83d\udd25 Feuer</option><option value="\u23f0">\u23f0 Wecker</option><option value="\ud83c\udf89">\ud83c\udf89 Party</option><option value="\u26a1">\u26a1 Blitz</option></select></div></div>'+
  '<label>Banner-Farbe (CTA nach Ablauf)</label><select class="ace-cd-bg">'+colorOptions()+'</select>'+
  '<div class="ace-cd-preview" style="background:'+colorGradient('green')+'"></div>'+
  '<label>CTA-Link (erscheint bei Ablauf)</label><input type="url" class="ace-cd-url" placeholder="https://dein-angebot.de">'+
  '<hr style="border:none;border-top:1px solid #e5e7eb;margin:8px 0">'+
  '<label>CTA-Button l\u00e4uft ab am</label><input type="datetime-local" class="ace-cd-cta-exp" value="'+_cdCtaExp+'">'+
  '<div class="ace-hint">Nach diesem Datum verschwindet der Button.</div>'+
  '<label>Text nach Ablauf</label><input class="ace-cd-exp-text" value="'+_cdExpText+'" maxlength="120" placeholder="z.B. Angebot abgelaufen">';
 var tb=comp.querySelector('.wfc-comp-toolbar');
 if(tb)comp.insertBefore(p,tb);else comp.appendChild(p);
 p.querySelector('.ace-cd-t').onchange=function(){_cdTarget=this.value;};
 p.querySelector('.ace-cd-l').oninput=function(){_cdLabel=this.value;};
 p.querySelector('.ace-cd-e').onchange=function(){_cdEmoji=this.value;};
 p.querySelector('.ace-cd-url').oninput=function(){_cdUrl=this.value.trim();};
 p.querySelector('.ace-cd-cta-exp').onchange=function(){_cdCtaExp=this.value;};
 p.querySelector('.ace-cd-exp-text').oninput=function(){_cdExpText=this.value;};
 p.querySelector('.ace-cd-bg').onchange=function(){
  _cdBannerColor=this.value;
  p.querySelector('.ace-cd-preview').style.background=colorGradient(this.value);
 };
});

/* CTA button - Panel oeffnen/schliessen (v5.11: ein Button + Design-Auswahl) */
document.addEventListener('click',function(e){
 if(!e.target.closest('#wfc-cta-btn'))return;
 e.preventDefault();e.stopPropagation();
 var comp=document.getElementById('wfc-composer');if(!comp)return;
 var ex=comp.querySelector('.ace-cta-panel');var btn=document.getElementById('wfc-cta-btn');
 if(ex){ex.remove();if(btn)btn.style.background='';_ctaUrl='';_ctaStyle='classic';return;}
 if(btn)btn.style.background='rgba(0,168,132,.08)';
 _ctaText='Jetzt sichern';_ctaUrl='';_ctaStyle='classic';
 var p=document.createElement('div');p.className='ace-panel ace-cta-panel';
 p.innerHTML=
  '<div class="ace-cta-col">'+
   '<div class="ace-subhead">\ud83c\udfaf CTA-Button</div>'+
   '<label>CTA-Link URL</label>'+
   '<input type="url" class="ace-cta-u" placeholder="https://example.com/angebot">'+
   '<label>Button-Text</label>'+
   '<input type="text" class="ace-cta-t" value="Jetzt sichern" maxlength="40">'+
   '<label>Button-Design</label>'+
   '<div class="ace-style-grid">'+ctaStyleChips()+'</div>'+
   '<div class="ace-hint">\u2728 = animiert. Leer lassen = kein Button.</div>'+
  '</div>';
 var tb=comp.querySelector('.wfc-comp-toolbar');
 if(tb)comp.insertBefore(p,tb);else comp.appendChild(p);
 p.querySelector('.ace-cta-u').oninput=function(){_ctaUrl=this.value.trim();};
 p.querySelector('.ace-cta-t').oninput=function(){_ctaText=this.value.trim()||'Jetzt sichern';};
 p.querySelectorAll('.ace-style-chip').forEach(function(ch){
  ch.addEventListener('click',function(ev){
   ev.preventDefault();ev.stopPropagation();
   p.querySelectorAll('.ace-style-chip').forEach(function(x){x.classList.remove('sel');});
   ch.classList.add('sel');
   _ctaStyle=ch.dataset.style||'classic';
  });
 });
});

/* v5.11: CTA via API-Metadata (nur primaerer Button + Style) */
(function hookAPI(){
 if(typeof API==='undefined'||!API.post){setTimeout(hookAPI,200);return;}
 if(API._aceCtaHooked)return;API._aceCtaHooked=true;
 var _orig=API.post.bind(API);
 API.post=function(path,body,opts){
  var isCreatePost=(path==='/posts'||path==='posts');
  if(isCreatePost&&_ctaUrl){
   body=body||{};
   body.cta_primary_url=_ctaUrl;
   body.cta_primary_text=_ctaText||'Jetzt sichern';
   body.cta_primary_style=_ctaStyle||'classic';
  }
  var p=_orig(path,body,opts);
  if(isCreatePost){
   /* v5.9/v5.10: Post-ID + Timestamp aus Response merken (fuer Countdown).
      Bei Fehler returnt API.post null -> CD-State clearen. */
   Promise.resolve(p).then(function(r){
    if(r===null||r===undefined){
     _cdTarget=null;_lastCreatedPostId=0;_lastCreatedAt=0;
     return;
    }
    var pid=0;
    if(r&&r.post&&r.post.id)pid=r.post.id;
    else if(r&&r.data&&r.data.post&&r.data.post.id)pid=r.data.post.id;
    if(pid){
     _lastCreatedPostId=pid;
     _lastCreatedAt=Date.now();
    }
   }).catch(function(){
    _cdTarget=null;_lastCreatedPostId=0;_lastCreatedAt=0;
   });
  }
  if(isCreatePost&&_ctaUrl){
   Promise.resolve(p).finally(function(){
    _ctaUrl='';_ctaStyle='classic';
    var pp=document.querySelector('.ace-cta-panel');if(pp)pp.remove();
    var btn=document.getElementById('wfc-cta-btn');if(btn)btn.style.background='';
   });
  }
  return p;
 };
})();

/* Countdown: nach erfolgreichem Post auf neue Post-ID anwenden */
function _applyCountdown(postId,t,l,em,u,ce,et,bc){
 if(!postId||!t)return;
 API.post('/community/countdown-posts/'+postId,{
  countdown_target:t,countdown_label:l||'Launch Countdown',countdown_emoji:em||'\ud83d\ude80',
  countdown_url:u||'',countdown_cta_expires:ce||'',countdown_expired_text:et||'',
  countdown_banner_color:bc||'green'
 }).then(function(){
  Toast.info('\u23f0 Countdown gesetzt!');
  if(typeof reinitCountdowns==='function')reinitCountdowns();
 }).catch(function(e){
  var m=String(e?.message||'');
  if(typeof Toast!=='undefined')Toast.error(m.indexOf('eigenen')!==-1?'Countdown nur auf eigenen Posts erlaubt':'Countdown konnte nicht gesetzt werden');
 });
}

var _th=false;
(function hookT(){
 if(typeof Toast==='undefined'){setTimeout(hookT,300);return;}
 if(_th)return;_th=true;
 var _o=Toast.success;
 Toast.success=function(m){
  _o.call(Toast,m);
  if(!_cdTarget||typeof m!=='string'||m.indexOf('Gepostet')===-1)return;

  /* v5.10: Anti-False-Positive — nur triggern wenn echter Post in letzten 5 Sek
     erstellt wurde. */
  if(!_lastCreatedAt||(Date.now()-_lastCreatedAt)>5000)return;

  var t=_cdTarget,l=_cdLabel,em=_cdEmoji,u=_cdUrl,ce=_cdCtaExp,et=_cdExpText,bc=_cdBannerColor;
  var el=document.querySelector('.ace-cd-t');if(el)t=el.value;
  var lE=document.querySelector('.ace-cd-l');if(lE)l=lE.value||l;
  var eE=document.querySelector('.ace-cd-e');if(eE)em=eE.value||em;
  var uE=document.querySelector('.ace-cd-url');if(uE)u=uE.value.trim();
  var cE=document.querySelector('.ace-cd-cta-exp');if(cE)ce=cE.value;
  var tE=document.querySelector('.ace-cd-exp-text');if(tE)et=tE.value;
  var bE=document.querySelector('.ace-cd-bg');if(bE)bc=bE.value||'green';
  _cdTarget=null;_cdUrl='';_cdCtaExp='';_cdExpText='';_cdBannerColor='green';
  var pp=document.querySelector('.ace-cd-panel');if(pp)pp.remove();
  var cdBtn=document.getElementById('wfc-cd-btn');if(cdBtn)cdBtn.style.background='';

  setTimeout(function(){
   var pid=_lastCreatedPostId;
   _lastCreatedPostId=0;_lastCreatedAt=0;
   if(pid){
    _applyCountdown(pid,t,l,em,u,ce,et,bc);
    return;
   }
   API.get('/feed?limit=10').then(function(r){
    var ps=r?.posts||[];
    var mine=null;
    for(var i=0;i<ps.length;i++){if(ps[i].is_mine===true){mine=ps[i];break;}}
    if(!mine){if(typeof Toast!=='undefined')Toast.error('Eigener Post nicht gefunden f\u00fcr Countdown');return;}
    _applyCountdown(mine.id,t,l,em,u,ce,et,bc);
   }).catch(function(){});
  },1200);
 };
})();

})();
