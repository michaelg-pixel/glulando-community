/**
 * member-wa-bookmarks-debug.js v1.0
 * TEMPORAER: Diagnose warum "Gemerkte Beitraege" bei "Lade..." haengt.
 * Macht parallelen direkten fetch() neben API.get() und logt alles in Console.
 * Schreibt Status zusaetzlich sichtbar in den wfc-cards Container.
 * Nach Diagnose: Datei loeschen + aus scripts.json entfernen.
 */
(function(){
'use strict';

function log(msg, obj){
 try{ console.log('[BM-DEBUG]', msg, obj!==undefined?obj:''); }catch(e){}
}

function showInBox(html){
 var box=document.getElementById('wfc-cards');
 if(box) box.innerHTML='<div class="wfc-empty" style="text-align:left;padding:12px;font-family:monospace;font-size:11px;white-space:pre-wrap;word-break:break-all">'+html+'</div>';
}

async function diagnose(){
 log('Diagnose gestartet');
 var token=localStorage.getItem('gl_token')||'(kein Token)';
 var base=(window.API&&window.API.base)||'/api/v1';
 var url=base+'/bookmarks?limit=50';
 var info={
  url:url,
  token_present:!!localStorage.getItem('gl_token'),
  token_preview:token.substring(0,20)+'...',
  user_agent:navigator.userAgent.substring(0,80)
 };
 log('Request-Info', info);

 var statusLines=['BOOKMARKS DEBUG', '', 'URL: '+url, 'Token: '+(info.token_present?'JA':'NEIN'), '', 'Sende Request...'];
 showInBox(statusLines.join('\n'));

 var startTime=Date.now();
 var controller=new AbortController();
 var timeoutId=setTimeout(function(){controller.abort();log('TIMEOUT nach 15s');},15000);

 try{
  var headers={'Content-Type':'application/json','Accept':'application/json'};
  if(localStorage.getItem('gl_token')) headers['Authorization']='Bearer '+localStorage.getItem('gl_token');

  var res=await fetch(url,{method:'GET',headers:headers,credentials:'include',signal:controller.signal});
  clearTimeout(timeoutId);
  var elapsed=Date.now()-startTime;
  log('Response erhalten nach '+elapsed+'ms', {status:res.status,statusText:res.statusText,ok:res.ok});

  var rawText='';
  try{ rawText=await res.text(); }catch(e){ rawText='(read error: '+e.message+')'; }
  log('Raw Response Body', rawText.substring(0,500));

  var ct=res.headers.get('content-type')||'(none)';
  var serverHeader=res.headers.get('server')||'(none)';

  statusLines=[
   'BOOKMARKS DEBUG',
   '',
   'Status: '+res.status+' '+res.statusText,
   'Zeit: '+elapsed+'ms',
   'Content-Type: '+ct,
   'Server: '+serverHeader,
   '',
   'Body (max 800 Zeichen):',
   rawText.substring(0,800)
  ];
  showInBox(statusLines.join('\n'));

  try{
   var parsed=JSON.parse(rawText);
   log('JSON parsed', parsed);
  }catch(e){
   log('JSON parse FEHLER', e.message);
  }
 }catch(err){
  clearTimeout(timeoutId);
  var elapsed=Date.now()-startTime;
  log('FETCH FEHLER nach '+elapsed+'ms', err);
  statusLines=[
   'BOOKMARKS DEBUG',
   '',
   'FETCH FEHLER nach '+elapsed+'ms',
   '',
   'Name: '+err.name,
   'Message: '+err.message,
   '',
   err.name==='AbortError'?'Request wurde nach 15s abgebrochen (Timeout).\nBackend antwortet nicht.':''
  ];
  showInBox(statusLines.join('\n'));
 }
}

/* Beobachte wann wfc-cards erscheint und "Lade..." enthaelt -> dann Diagnose */
var _ran=false;
var _obs=new MutationObserver(function(){
 if(_ran)return;
 var box=document.getElementById('wfc-cards');
 if(!box)return;
 if(box.textContent.indexOf('Lade')===-1)return;
 _ran=true;
 setTimeout(function(){
  /* Falls in 2s noch immer "Lade...", diagnostiziere */
  var b=document.getElementById('wfc-cards');
  if(b&&b.textContent.indexOf('Lade')!==-1){
   diagnose();
  }
 },2000);
 /* reset nach 30s damit naechster Klick wieder triggert */
 setTimeout(function(){_ran=false;},30000);
});
_obs.observe(document.body,{childList:true,subtree:true});

log('Debug-Hook aktiv. Klicke auf "Gemerkte Beitraege".');

})();
