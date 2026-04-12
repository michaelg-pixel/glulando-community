/**
 * admin-composer-extras.js v5.2
 * v5.2: + Counter button (inject via DOM) with slot config + [live-counter] insert
 * v5.1: + countdown_url field, auto-reload via reinitCountdowns()
 */
(function(){
'use strict';

var _cdTarget=null,_cdLabel='',_cdEmoji='\ud83d\ude80',_cdUrl='';
var _ctaUrl='',_ctaText='Jetzt sichern';

if(!document.getElementById('ace-css')){
 var s=document.createElement('style');s.id='ace-css';
 s.textContent=
  '.ace-panel{background:#f9fafb;border:1px solid #e5e7eb;border-radius:10px;padding:10px 12px;margin:8px 0 0;font-size:13px}'+
  '.ace-panel label{display:block;font-size:12px;font-weight:600;color:#6b7280;margin-bottom:3px}'+
  '.ace-panel input,.ace-panel select{width:100%;padding:7px 10px;border:1px solid #e5e7eb;border-radius:8px;font-size:13px;background:#fff;color:#1f2937;font-family:inherit;box-sizing:border-box;margin-bottom:6px}'+
  '.ace-panel button.ace-save{width:100%;padding:8px;border:none;border-radius:8px;background:#6366f1;color:#fff;font-weight:700;font-size:13px;cursor:pointer;font-family:inherit;margin-top:4px}'+
  '.ace-panel button.ace-save:hover{background:#4f46e5}'+
  '.ace-row{display:flex;gap:8px}.ace-row>*{flex:1;min-width:0}'+
  '.ace-live{background:#0f172a;border-radius:8px;padding:10px;margin:8px 0 4px;text-align:center;color:#e2e8f0}'+
  '.ace-live-num{font-size:28px;font-weight:900;color:#fff}'+
  '.ace-live-bar{height:6px;background:rgba(255,255,255,.1);border-radius:3px;margin:6px 0;overflow:hidden}'+
  '.ace-live-fill{height:100%;border-radius:3px;background:linear-gradient(90deg,#6366f1,#8b5cf6);transition:width .3s}'+
  '@media(max-width:480px){.ace-row{flex-direction:column}}';
 document.head.appendChild(s);
}

/* ── Inject Counter button via DOM ── */
function injectCounterBtn(){
 var cta=document.getElementById('wfc-cta-btn');
 if(!cta||document.getElementById('wfc-counter-btn'))return;
 var btn=document.createElement('button');
 btn.type='button';btn.id='wfc-counter-btn';
 btn.style.cssText='display:inline-flex;align-items:center;gap:4px;padding:5px 10px;border-radius:8px;border:none;background:#eef2ff;cursor:pointer;font-size:12px;color:#4338ca;font-family:inherit;transition:background .15s;font-weight:600';
 btn.textContent='\uD83D\uDCCA Counter';
 cta.parentElement.insertBefore(btn,cta.nextSibling);
}
setInterval(function(){
 if(location.pathname!=='/dashboard'&&location.pathname!=='/feed')return;
 injectCounterBtn();
},600);

/* ── Counter button click ── */
document.addEventListener('click',function(e){
 if(!e.target.closest('#wfc-counter-btn'))return;
 e.preventDefault();e.stopPropagation();
 var comp=document.getElementById('wfc-composer');if(!comp)return;
 var ex=comp.querySelector('.ace-counter-panel');
 var btn=document.getElementById('wfc-counter-btn');
 if(ex){ex.remove();if(btn)btn.style.background='';return;}
 if(btn)btn.style.background='rgba(99,102,241,.1)';

 var p=document.createElement('div');p.className='ace-panel ace-counter-panel';
 p.innerHTML=
  '<div style="font-weight:700;font-size:13px;margin-bottom:8px">\uD83D\uDCCA Slot-Counter konfigurieren</div>'+
  '<div class="ace-row">'+
   '<div><label>Gesamt-Pl\u00e4tze</label><input type="number" class="ace-ct-total" value="100" min="1" max="10000"></div>'+
   '<div><label>Bereits vergeben</label><input type="number" class="ace-ct-sold" value="0" min="0" max="10000"></div>'+
  '</div>'+
  '<div class="ace-live"><div style="font-size:11px;color:#94a3b8;margin-bottom:2px">Vorschau</div><div class="ace-live-num ace-ct-preview-num">100</div><div style="font-size:11px;color:#94a3b8">von 100 Pl\u00e4tzen noch verf\u00fcgbar</div><div class="ace-live-bar"><div class="ace-live-fill ace-ct-preview-bar" style="width:0%"></div></div></div>'+
  '<button class="ace-save ace-ct-save">\u2705 Speichern &amp; [live-counter] einf\u00fcgen</button>'+
  '<div style="font-size:11px;color:#9ca3af;margin-top:4px">F\u00fcgt [live-counter] in den Post ein. Widget aktualisiert sich live alle 15 Sek.</div>';

 var tb=comp.querySelector('.wfc-comp-toolbar');
 if(tb)comp.insertBefore(p,tb);else comp.appendChild(p);

 /* Load current values */
 API.get('/launch/slots').then(function(r){
  var d=r?.data||r||{};
  var tI=p.querySelector('.ace-ct-total'),sI=p.querySelector('.ace-ct-sold');
  if(d.total)tI.value=d.total;
  if(d.sold)sI.value=d.sold;
  updPreview();
 }).catch(function(){});

 function updPreview(){
  var t=parseInt(p.querySelector('.ace-ct-total').value)||100;
  var s=parseInt(p.querySelector('.ace-ct-sold').value)||0;
  var rem=Math.max(0,t-s),pct=Math.round(s/t*100);
  p.querySelector('.ace-ct-preview-num').textContent=rem;
  p.querySelector('.ace-ct-preview-bar').style.width=pct+'%';
  var sub=p.querySelector('.ace-live');
  if(sub)sub.querySelectorAll('div')[2].textContent='von '+t+' Pl\u00e4tzen noch verf\u00fcgbar';
 }
 p.querySelector('.ace-ct-total').addEventListener('input',updPreview);
 p.querySelector('.ace-ct-sold').addEventListener('input',updPreview);

 p.querySelector('.ace-ct-save').addEventListener('click',async function(){
  var t=parseInt(p.querySelector('.ace-ct-total').value)||100;
  var s=parseInt(p.querySelector('.ace-ct-sold').value)||0;
  this.disabled=true;this.textContent='Speichern...';
  try{
   await API.request('PATCH','/admin/launch/slots',{total:t,sold:s});
   Toast.success('Counter gespeichert: '+Math.max(0,t-s)+' von '+t+' frei');
   /* Insert [live-counter] into textarea */
   var ta=document.getElementById('wfc-ta');
   if(ta&&ta.value.indexOf('[live-counter]')===-1){
    ta.value+=(ta.value.trim()?'\n\n':'')+'[live-counter]';
    ta.dispatchEvent(new Event('input',{bubbles:true}));
   }
   p.remove();
   if(btn)btn.style.background='';
  }catch(ex){Toast.error('Fehler beim Speichern');}
  this.disabled=false;this.textContent='\u2705 Speichern & [live-counter] einf\u00fcgen';
 });
});

/* ── Countdown button ── */
document.addEventListener('click',function(e){
 if(!e.target.closest('#wfc-cd-btn'))return;
 e.preventDefault();e.stopPropagation();
 var comp=document.getElementById('wfc-composer');if(!comp)return;
 var ex=comp.querySelector('.ace-cd-panel');
 var btn=document.getElementById('wfc-cd-btn');
 if(ex){ex.remove();if(btn)btn.style.background='';_cdTarget=null;_cdUrl='';return;}
 if(btn)btn.style.background='rgba(0,168,132,.08)';
 var d=new Date();d.setDate(d.getDate()+60);
 _cdTarget=d.toISOString().slice(0,16);_cdLabel='Launch Countdown';_cdEmoji='\ud83d\ude80';_cdUrl='';
 var p=document.createElement('div');p.className='ace-panel ace-cd-panel';
 p.innerHTML='<label>Countdown-Ziel</label><input type="datetime-local" class="ace-cd-t" value="'+_cdTarget+'"><div class="ace-row"><div><label>Label</label><input class="ace-cd-l" value="Launch Countdown" maxlength="60"></div><div><label>Emoji</label><select class="ace-cd-e"><option value="\ud83d\ude80">\ud83d\ude80 Rakete</option><option value="\ud83d\udd25">\ud83d\udd25 Feuer</option><option value="\u23f0">\u23f0 Wecker</option><option value="\ud83c\udf89">\ud83c\udf89 Party</option><option value="\u26a1">\u26a1 Blitz</option></select></div></div><label>CTA-Link (erscheint bei Ablauf)</label><input type="url" class="ace-cd-url" placeholder="https://dein-angebot.de">';
 var tb=comp.querySelector('.wfc-comp-toolbar');
 if(tb)comp.insertBefore(p,tb);else comp.appendChild(p);
 p.querySelector('.ace-cd-t').onchange=function(){_cdTarget=this.value;};
 p.querySelector('.ace-cd-l').oninput=function(){_cdLabel=this.value;};
 p.querySelector('.ace-cd-e').onchange=function(){_cdEmoji=this.value;};
 p.querySelector('.ace-cd-url').oninput=function(){_cdUrl=this.value.trim();};
});

/* ── CTA button ── */
document.addEventListener('click',function(e){
 if(!e.target.closest('#wfc-cta-btn'))return;
 e.preventDefault();e.stopPropagation();
 var comp=document.getElementById('wfc-composer');if(!comp)return;
 var ex=comp.querySelector('.ace-cta-panel');
 var btn=document.getElementById('wfc-cta-btn');
 if(ex){ex.remove();if(btn)btn.style.background='';_ctaUrl='';return;}
 if(btn)btn.style.background='rgba(0,168,132,.08)';
 _ctaText='Jetzt sichern';_ctaUrl='';
 var p=document.createElement('div');p.className='ace-panel ace-cta-panel';
 p.innerHTML='<label>CTA-Link URL</label><input type="url" class="ace-cta-u" placeholder="https://example.com/angebot"><label>Button-Text</label><input type="text" class="ace-cta-t" value="Jetzt sichern" maxlength="40"><div style="font-size:11px;color:#9ca3af">Wird als klickbarer Link unter dem Post angezeigt.</div>';
 var tb=comp.querySelector('.wfc-comp-toolbar');
 if(tb)comp.insertBefore(p,tb);else comp.appendChild(p);
 p.querySelector('.ace-cta-u').oninput=function(){_ctaUrl=this.value.trim();};
 p.querySelector('.ace-cta-t').oninput=function(){_ctaText=this.value.trim()||'Jetzt sichern';};
});

/* CTA: inject URL before send */
document.addEventListener('click',function(e){
 if(!e.target.closest('#wfc-send'))return;
 if(!_ctaUrl)return;
 var ta=document.getElementById('wfc-ta');if(!ta)return;
 ta.value+=(ta.value.trim()?'\n\n':'')+'\ud83d\udc49 '+(_ctaText||'Jetzt sichern')+': '+_ctaUrl;
 ta.dispatchEvent(new Event('input',{bubbles:true}));
 _ctaUrl='';
},true);

/* Countdown: after post success */
var _th=false;
(function hookT(){
 if(typeof Toast==='undefined'){setTimeout(hookT,300);return;}
 if(_th)return;_th=true;
 var _o=Toast.success;
 Toast.success=function(m){
  _o.call(Toast,m);
  if(!_cdTarget||typeof m!=='string'||m.indexOf('Gepostet')===-1)return;
  var t=_cdTarget,l=_cdLabel,em=_cdEmoji,u=_cdUrl;
  var el=document.querySelector('.ace-cd-t');if(el)t=el.value;
  var lE=document.querySelector('.ace-cd-l');if(lE)l=lE.value||l;
  var eE=document.querySelector('.ace-cd-e');if(eE)em=eE.value||em;
  var uE=document.querySelector('.ace-cd-url');if(uE)u=uE.value.trim();
  _cdTarget=null;_cdUrl='';
  var pp=document.querySelector('.ace-cd-panel');if(pp)pp.remove();
  var cdBtn=document.getElementById('wfc-cd-btn');if(cdBtn)cdBtn.style.background='';
  setTimeout(function(){
   API.get('/feed?limit=1').then(function(r){
    var ps=r?.posts||[];if(!ps.length)return;
    API.post('/community/countdown-posts/'+ps[0].id,{countdown_target:t,countdown_label:l||'Launch Countdown',countdown_emoji:em||'\ud83d\ude80',countdown_url:u||''}).then(function(){
     Toast.info('\u23f0 Countdown gesetzt!');
     if(typeof reinitCountdowns==='function')reinitCountdowns();
    });
   });
  },1200);
 };
})();

})();
