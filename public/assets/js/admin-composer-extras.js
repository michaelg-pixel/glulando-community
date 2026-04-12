/**
 * admin-composer-extras.js v5.1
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
  '.ace-row{display:flex;gap:8px}.ace-row>*{flex:1;min-width:0}'+
  '@media(max-width:480px){.ace-row{flex-direction:column}}';
 document.head.appendChild(s);
}

/* Countdown button */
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
 p.innerHTML=
  '<label>Countdown-Ziel</label>'+
  '<input type="datetime-local" class="ace-cd-t" value="'+_cdTarget+'">'+
  '<div class="ace-row">'+
   '<div><label>Label</label><input class="ace-cd-l" value="Launch Countdown" maxlength="60"></div>'+
   '<div><label>Emoji</label><select class="ace-cd-e">'+
    '<option value="\ud83d\ude80">\ud83d\ude80 Rakete</option>'+
    '<option value="\ud83d\udd25">\ud83d\udd25 Feuer</option>'+
    '<option value="\u23f0">\u23f0 Wecker</option>'+
    '<option value="\ud83c\udf89">\ud83c\udf89 Party</option>'+
    '<option value="\u26a1">\u26a1 Blitz</option>'+
   '</select></div>'+
  '</div>'+
  '<label>CTA-Link (erscheint bei Ablauf)</label>'+
  '<input type="url" class="ace-cd-url" placeholder="https://dein-angebot.de">';
 var tb=comp.querySelector('.wfc-comp-toolbar');
 if(tb)comp.insertBefore(p,tb);else comp.appendChild(p);
 p.querySelector('.ace-cd-t').onchange=function(){_cdTarget=this.value;};
 p.querySelector('.ace-cd-l').oninput=function(){_cdLabel=this.value;};
 p.querySelector('.ace-cd-e').onchange=function(){_cdEmoji=this.value;};
 p.querySelector('.ace-cd-url').oninput=function(){_cdUrl=this.value.trim();};
});

/* CTA button */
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
 p.innerHTML=
  '<label>CTA-Link URL</label>'+
  '<input type="url" class="ace-cta-u" placeholder="https://example.com/angebot">'+
  '<label>Button-Text</label>'+
  '<input type="text" class="ace-cta-t" value="Jetzt sichern" maxlength="40">'+
  '<div style="font-size:11px;color:#9ca3af">Wird als klickbarer Link unter dem Post angezeigt.</div>';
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
    API.post('/community/countdown-posts/'+ps[0].id,{
     countdown_target:t,
     countdown_label:l||'Launch Countdown',
     countdown_emoji:em||'\ud83d\ude80',
     countdown_url:u||''
    }).then(function(){
     Toast.info('\u23f0 Countdown gesetzt!');
     if(typeof reinitCountdowns==='function') reinitCountdowns();
    });
   });
  },1200);
 };
})();

})();
