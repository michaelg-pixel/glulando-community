/**
 * admin-composer-extras.js v4.0
 * v4.0: Hook WaContent.open — inject after community panel renders
 * Adds Countdown + CTA-Link buttons to WFC composer on /dashboard
 */
(function(){
'use strict';

var _cdTarget=null,_cdLabel='',_cdEmoji='\ud83d\ude80';
var _ctaUrl='',_ctaText='Jetzt sichern';

function isAdm(){
 try{return window.State&&State.user&&(State.user.role==='admin'||State.user.role==='superadmin');}catch(e){return false;}
}

/* CSS — inject once */
function ensureCSS(){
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
}

/* Inject buttons next to #wfc-ai */
function doInject(){
 if(!isAdm())return;
 var ai=document.getElementById('wfc-ai');
 if(!ai||!ai.parentElement)return;
 if(ai.parentElement.querySelector('.ace-btn'))return;
 ensureCSS();
 var comp=document.getElementById('wfc-composer');if(!comp)return;

 var cd=document.createElement('button');
 cd.type='button';cd.className='ace-btn';cd.innerHTML='\u23f0 Countdown';
 cd.onclick=function(e){e.preventDefault();e.stopPropagation();togPanel(comp,'cd',cd);};

 var cta=document.createElement('button');
 cta.type='button';cta.className='ace-btn';cta.innerHTML='\uD83D\uDD17 CTA';
 cta.onclick=function(e){e.preventDefault();e.stopPropagation();togPanel(comp,'cta',cta);};

 ai.parentElement.appendChild(cd);
 ai.parentElement.appendChild(cta);
}

function togPanel(comp,type,btn){
 var cls='ace-'+type+'-panel';
 var ex=comp.querySelector('.'+cls);
 if(ex){ex.remove();btn.classList.remove('active');
  if(type==='cd')_cdTarget=null;if(type==='cta')_ctaUrl='';return;}
 btn.classList.add('active');
 var p=document.createElement('div');p.className='ace-panel '+cls;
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

/* CTA: capture click on #wfc-send */
document.addEventListener('click',function(e){
 if(!e.target.closest('#wfc-send'))return;
 if(!isAdm()||!_ctaUrl)return;
 var ta=document.getElementById('wfc-ta');if(!ta)return;
 ta.value+=(ta.value.trim()?'\n\n':'')+'\ud83d\udc49 '+(_ctaText||'Jetzt sichern')+': '+_ctaUrl;
 ta.dispatchEvent(new Event('input',{bubbles:true}));
 _ctaUrl='';
},true);

/* Countdown: hook Toast */
var _th=false;
function hookT(){
 if(_th||typeof Toast==='undefined')return;_th=true;
 var _o=Toast.success;
 Toast.success=function(m){
  _o.call(Toast,m);
  if(!isAdm()||!_cdTarget||typeof m!=='string'||m.indexOf('Gepostet')===-1)return;
  var t=_cdTarget,l=_cdLabel,em=_cdEmoji;
  var el=document.querySelector('.ace-cd-t');if(el)t=el.value;
  var lE=document.querySelector('.ace-cd-l');if(lE)l=lE.value||l;
  var eE=document.querySelector('.ace-cd-e');if(eE)em=eE.value||em;
  _cdTarget=null;
  var pp=document.querySelector('.ace-cd-panel');if(pp)pp.remove();
  setTimeout(function(){
   API.get('/feed?limit=1').then(function(r){
    var ps=r?.posts||[];if(!ps.length)return;
    API.post('/community/countdown-posts/'+ps[0].id,{countdown_target:t,countdown_label:l||'Launch Countdown',countdown_emoji:em||'\ud83d\ude80'}).then(function(){Toast.info('\u23f0 Countdown gesetzt!');});
   });
  },1200);
 };
}

/* ══ HOOK: Wait for WaContent._cardPatched, then wrap .open() ══ */
var _hookIv=setInterval(function(){
 if(typeof WaContent==='undefined'||!WaContent._cardPatched)return;
 if(WaContent._aceHook)return;
 WaContent._aceHook=true;
 clearInterval(_hookIv);

 var _prevOpen=WaContent.open;
 WaContent.open=function(item){
  _prevOpen.call(WaContent,item);
  if(item&&item.type==='community'&&isAdm()){
   /* Community panel just rendered — inject buttons after short delay */
   setTimeout(doInject,300);
   setTimeout(doInject,800); /* retry in case of slow render */
  }
 };

 hookT();

 /* If community is already open, inject now */
 if(location.pathname==='/dashboard'){
  setTimeout(doInject,500);
  setTimeout(doInject,1500);
 }
},200);

})();
