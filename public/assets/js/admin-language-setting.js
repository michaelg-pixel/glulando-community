/**
 * admin-language-setting.js v1.0
 * Sprach-Toggle (DE/EN) in den Admin-Einstellungen
 * Liest + setzt webapps.language
 */
(function(){
'use strict';
if(typeof Router==='undefined')return;

function inject(){
 if(location.pathname!=='/admin/settings')return;
 var form=document.querySelector('.settings-form,.admin-form,[data-settings]');
 if(!form||form.dataset.langDone)return;

 // Suche einen guten Platz — nach dem ersten Abschnitt oder am Anfang
 var target=form.querySelector('.form-section:first-child')||form;
 if(target.dataset.langDone)return;
 target.dataset.langDone='1';

 var wrap=document.createElement('div');
 wrap.style.cssText='margin:16px 0;padding:16px;background:#fff;border:1px solid #e5e7eb;border-radius:12px';
 wrap.innerHTML=
  '<div style="font-weight:700;font-size:14px;margin-bottom:8px">\uD83C\uDF10 Community-Sprache</div>'+
  '<div style="font-size:12px;color:#64748b;margin-bottom:12px">Bestimmt die Sprache f\u00fcr Member-Bereich, KI-Coach, Fake Members, Push-Nachrichten und Kurse.</div>'+
  '<div style="display:flex;gap:8px" id="lang-btns">'+
   '<button class="lang-btn" data-lang="de" style="flex:1;padding:10px;border-radius:10px;border:2px solid #e5e7eb;background:#fff;cursor:pointer;font-size:13px;font-weight:600;transition:all .2s">\uD83C\uDDE9\uD83C\uDDEA Deutsch</button>'+
   '<button class="lang-btn" data-lang="en" style="flex:1;padding:10px;border-radius:10px;border:2px solid #e5e7eb;background:#fff;cursor:pointer;font-size:13px;font-weight:600;transition:all .2s">\uD83C\uDDEC\uD83C\uDDE7 English</button>'+
  '</div>'+
  '<div id="lang-status" style="font-size:11px;color:#94a3b8;margin-top:6px;text-align:center"></div>';

 target.insertBefore(wrap,target.firstChild);
 loadCurrent();

 wrap.querySelectorAll('.lang-btn').forEach(function(btn){
  btn.addEventListener('click',function(){setLang(btn.dataset.lang);});
 });
}

async function loadCurrent(){
 try{
  var r=await API.get('/webapp');
  var lang=(r?.language||r?.data?.language||'de');
  highlight(lang);
 }catch(e){highlight('de');}
}

async function setLang(lang){
 var status=document.getElementById('lang-status');
 if(status)status.textContent='Speichere...';
 try{
  await API.patch('/webapp',{language:lang});
  highlight(lang);
  if(status)status.textContent=lang==='en'?'Saved! Members will see English.':'Gespeichert! Members sehen Deutsch.';
  // Update State
  if(typeof State!=='undefined'&&State.webapp)State.webapp.language=lang;
  if(typeof L!=='undefined'&&L.refresh)L.refresh();
  if(typeof Toast!=='undefined')Toast.success(lang==='en'?'Language: English':'Sprache: Deutsch');
 }catch(e){
  if(status)status.textContent='Fehler beim Speichern';
 }
}

function highlight(lang){
 document.querySelectorAll('.lang-btn').forEach(function(b){
  var on=b.dataset.lang===lang;
  b.style.borderColor=on?'#4f46e5':'#e5e7eb';
  b.style.background=on?'#eef2ff':'#fff';
  b.style.color=on?'#4f46e5':'#64748b';
 });
}

// Observer fuer SPA
var _obs=new MutationObserver(function(){inject();});
_obs.observe(document.body,{childList:true,subtree:true});
setTimeout(inject,300);
window.addEventListener('popstate',function(){setTimeout(inject,200);});

})();
