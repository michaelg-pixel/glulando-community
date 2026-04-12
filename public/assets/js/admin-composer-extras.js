/**
 * admin-composer-extras.js v3.1
 * v3.1: bulletproof injection via #wfc-ai sibling detection
 * Adds Countdown + CTA-Link buttons to WFC composer on /dashboard
 */
(function(){
'use strict';

var _cdTarget=null,_cdLabel='',_cdEmoji='\ud83d\ude80';
var _ctaUrl='',_ctaText='Jetzt sichern';

function isAdm(){
 try{return window.State&&State.user&&(State.user.role==='admin'||State.user.role==='superadmin');}catch(e){return false;}
}

/* CSS */
(function(){
 if(document.getElementById('ace-css'))return;
 var s=document.createElement('style');s.id='ace-css';
 s.textContent=
  '.ace-btn{display:inline-flex;align-items:center;gap:4px;padding:5px 10px;border-radius:8px;border:1px solid #d1d5db;background:#f3f4f6;color:#6b7280;font-size:12px;font-weight:600;cursor:pointer;transition:all .15s;font-family:inherit;white-space:nowrap}'+
  '.ace-btn:hover{border-color:#00a884;color:#00a884}'+
  '.ace-btn.active{border-color:#00a884;background:rgba(0,168,132,.08);color:#00a884}'+
  '.ace-panel{background:#f9fafb;border:1px solid #e5e7eb;border-radius:10px;padding:10px 12px;margin:8px 0 0;font-size:13px}'+
  '.ace-panel label{display:block;font-size:12px;font-weight:600;color:#6b7280;margin-bottom:3px}'+
  '.ace-panel input,.ace-panel select{width:100%;padding:7px 10px;border:1px solid #e5e7eb;border-radius:8px;font-size:13px;background:#fff;color:#1f2937;font-family:inherit;box-sizing:border-box;margin-bottom:6px}'+
  '.ace-row{display:flex;gap:8px}.ace-row>*{flex:1;min-width:0}'+
  '@media(max-width:480px){.ace-row{flex-direction:column}}';
 document.head.appendChild(s);
})();

/* Inject: find #wfc-ai button, add siblings */
function tryInject(){
 if(!isAdm())return;
 var ai=document.getElementById('wfc-ai');
 if(!ai)return;
 var parent=ai.parentElement;
 if(!parent)return;
 if(parent.querySelector('.ace-btn'))return;

 var comp=document.getElementById('wfc-composer');
 if(!comp)return;

 var cd=document.createElement('button');
 cd.type='button';cd.className='ace-btn';cd.innerHTML='\u23f0 Countdown';
 cd.onclick=function(e){e.preventDefault();e.stopPropagation();togPanel(comp,'cd',cd);};
 parent.appendChild(cd);

 var cta=document.createElement('button');
 cta.type='button';cta.className='ace-btn';cta.innerHTML='\uD83D\uDD17 CTA';
 cta.onclick=function(e){e.preventDefault();e.stopPropagation();togPanel(comp,'cta',cta);};
 parent.appendChild(cta);
}

function togPanel(comp,type,btn){
 var cls='ace-'+type+'-panel';
 var ex=comp.querySelector('.'+cls);
 if(ex){ex.remove();btn.classList.remove('active');if(type==='cd')_cdTarget=null;if(type==='cta')_ctaUrl='';return;}
 btn.classList.add('active');

 var p=document.createElement('div');
 p.className='ace-panel '+cls;

 if(type==='cd'){
  var d=new Date();d.setDate(d.getDate()+60);
  _cdTarget=d.toISOString().slice(0,16);_cdLabel='Launch Countdown';_cdEmoji='\ud83d\ude80';
  p.innerHTML='<label>Countdown-Ziel</label><input type="datetime-local" class="ace-cd-t" value="'+_cdTarget+'"><div class="ace-row"><div><label>Label</label><input class="ace-cd-l" value="Launch Countdown" maxlength="60"></div><div><label>Emoji</label><select class="ace-cd-e"><option value="\ud83d\ude80">\ud83d\ude80 Rakete</option><option value="\ud83d\udd25">\ud83d\udd25 Feuer</option><option value="\u23f0">\u23f0 Wecker</option><option value="\ud83c\udf89">\ud83c\udf89 Party</option><option value="\u26a1">\u26a1 Blitz</option></select></div></div>';
 }
 if(type==='cta'){
  _ctaText='Jetzt sichern';_ctaUrl='';
  p.innerHTML='<label>CTA-Link URL</label><input type="url" class="ace-cta-u" placeholder="https://example.com/angebot"><label>Button-Text</label><input type="text" class="ace-cta-t" value="Jetzt sichern" maxlength="40"><div style="font-size:11px;color:#9ca3af">Wird als klickbarer Link unter dem Post angezeigt.</div>';
 }

 var tb=comp.querySelector('.wfc-comp-toolbar');
 if(tb)comp.insertBefore(p,tb);else comp.appendChild(p);

 if(type==='cd'){
  p.querySelector('.ace-cd-t').onchange=function(){_cdTarget=this.value;};
  p.querySelector('.ace-cd-l').oninput=function(){_cdLabel=this.value;};
  p.querySelector('.ace-cd-e').onchange=function(){_cdEmoji=this.value;};
 }
 if(type==='cta'){
  p.querySelector('.ace-cta-u').oninput=function(){_ctaUrl=this.value.trim();};
  p.querySelector('.ace-cta-t').oninput=function(){_ctaText=this.value.trim()||'Jetzt sichern';};
 }
}

/* CTA: capture click on #wfc-send, inject URL */
document.addEventListener('click',function(e){
 if(!e.target.closest('#wfc-send'))return;
 if(!isAdm()||!_ctaUrl)return;
 var ta=document.getElementById('wfc-ta');if(!ta)return;
 var sep=ta.value.trim()?'\n\n':'';
 ta.value+=sep+'\ud83d\udc49 '+(_ctaText||'Jetzt sichern')+': '+_ctaUrl;
 ta.dispatchEvent(new Event('input',{bubbles:true}));
 _ctaUrl='';
 var cp=document.querySelector('.ace-cta-panel');if(cp)cp.remove();
 document.querySelectorAll('.ace-btn').forEach(function(b){if(b.textContent.indexOf('CTA')!==-1)b.classList.remove('active');});
},true);

/* Countdown: hook Toast.success */
var _toastHooked=false;
function hookToast(){
 if(_toastHooked||typeof Toast==='undefined')return;
 _toastHooked=true;
 var _o=Toast.success;
 Toast.success=function(m){
  _o.call(Toast,m);
  if(!isAdm()||!_cdTarget)return;
  if(typeof m==='string'&&m.indexOf('Gepostet')!==-1){
   var t=_cdTarget,l=_cdLabel,em=_cdEmoji;
   var el=document.querySelector('.ace-cd-t');if(el)t=el.value;
   var lE=document.querySelector('.ace-cd-l');if(lE)l=lE.value||l;
   var eE=document.querySelector('.ace-cd-e');if(eE)em=eE.value||em;
   _cdTarget=null;
   var pp=document.querySelector('.ace-cd-panel');if(pp)pp.remove();
   document.querySelectorAll('.ace-btn').forEach(function(b){if(b.textContent.indexOf('Countdown')!==-1)b.classList.remove('active');});
   setTimeout(function(){doCD(t,l,em);},1200);
  }
 };
}

async function doCD(t,l,em){
 try{
  var r=await API.get('/feed?limit=1');
  var ps=r?.posts||[];if(!ps.length)return;
  await API.post('/community/countdown-posts/'+ps[0].id,{countdown_target:t,countdown_label:l||'Launch Countdown',countdown_emoji:em||'\ud83d\ude80'});
  Toast.info('\u23f0 Countdown gesetzt!');
 }catch(e){}
}

/* Poll every 500ms */
setInterval(function(){
 if(location.pathname!=='/dashboard'&&location.pathname!=='/feed')return;
 tryInject();
 hookToast();
},500);

})();
