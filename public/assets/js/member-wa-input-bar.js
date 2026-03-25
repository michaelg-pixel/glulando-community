/**
 * member-wa-input-bar.js v1.1 — WhatsApp Input Bar Enhancement
 * [+attach] [emoji] [input] [mic/send] — all media costs credits
 */
(function(){
var COSTS={image:2,video:5,voice:1,document:1};
var _rec=false,_mr=null,_ch=[];

var _obs=new MutationObserver(function(){
 var f=document.querySelector('.wa-ct-foot');
 if(!f||f.dataset.enhanced)return;
 enhance(f);
});
_obs.observe(document.body,{childList:true,subtree:true});

function enhance(foot){
 foot.dataset.enhanced='1';
 var oldIn=foot.querySelector('#wa-input');if(!oldIn)return;
 var ph=oldIn.placeholder;
 foot.style.position='relative';

 foot.innerHTML=
  '<button class="wa-ib-btn" id="wa-attach" title="Anh\u00e4nge">'+icoPlus+'</button>'+
  '<button class="wa-ib-btn" id="wa-emoji" title="Emoji">'+icoSmile+'</button>'+
  '<input id="wa-input" placeholder="'+H.esc(ph)+'" autocomplete="off">'+
  '<button class="wa-ib-action" id="wa-action-btn" title="Sprachnachricht">'+icoMic+'</button>'+
  '<input type="file" id="wa-file-in" style="display:none">'+
  '<div class="wa-attach-menu" id="wa-am" style="display:none">'+
   '<div class="wa-am-item" data-t="image"><div class="wa-am-ico" style="background:#7c3aed">'+icoImg+'</div>Foto ('+COSTS.image+' Cr.)</div>'+
   '<div class="wa-am-item" data-t="video"><div class="wa-am-ico" style="background:#e74c3c">'+icoVid+'</div>Video ('+COSTS.video+' Cr.)</div>'+
   '<div class="wa-am-item" data-t="document"><div class="wa-am-ico" style="background:#3b82f6">'+icoFile+'</div>Dokument ('+COSTS.document+' Cr.)</div>'+
  '</div>';

 var inp=foot.querySelector('#wa-input');
 var act=foot.querySelector('#wa-action-btn');

 inp.addEventListener('input',function(){
  var has=inp.value.trim().length>0;
  act.innerHTML=has?icoSend:icoMic;
  act.classList.toggle('wa-ib-send',has);
 });

 inp.addEventListener('keydown',function(e){
  if(e.key==='Enter'&&!e.shiftKey){e.preventDefault();if(inp.value.trim())doSend();}
 });

 act.addEventListener('click',function(){
  if(inp.value.trim())doSend();
  else toggleVoice();
 });

 foot.querySelector('#wa-attach').addEventListener('click',function(e){
  e.stopPropagation();
  var m=foot.querySelector('#wa-am');
  m.style.display=m.style.display==='none'?'flex':'none';
 });

 foot.querySelectorAll('.wa-am-item').forEach(function(it){
  it.addEventListener('click',function(){
   var t=it.dataset.t;var fi=document.getElementById('wa-file-in');
   fi.accept=t==='image'?'image/*':t==='video'?'video/*':'.pdf,.doc,.docx,.txt';
   fi.dataset.ut=t;fi.click();
   foot.querySelector('#wa-am').style.display='none';
  });
 });

 document.getElementById('wa-file-in').addEventListener('change',async function(e){
  var files=e.target.files;if(!files.length)return;
  var t=e.target.dataset.ut||'document';var c=COSTS[t]||1;
  if(!await hasCr(c)){Toast.error('Nicht gen\u00fcgend Credits ('+c+' ben\u00f6tigt)');e.target.value='';return;}
  for(var i=0;i<files.length;i++)await upload(files[i],t,c);
  e.target.value='';
 });

 foot.querySelector('#wa-emoji').addEventListener('click',function(e){
  e.stopPropagation();emojiPick(inp,foot);
 });

 document.addEventListener('click',function(){var m=document.getElementById('wa-am');if(m)m.style.display='none';});
 setTimeout(function(){inp.focus();},100);
}

function doSend(){
 if(typeof WaContent!=='undefined'&&WaContent.doSend)WaContent.doSend();
}

async function hasCr(n){try{var r=await API.get('/credits/balance');return(r?.balance||0)>=n;}catch(e){return false;}}

async function upload(file,type,cost){
 Toast.info(file.name+' wird hochgeladen... ('+cost+' Credits)');
 var fd=new FormData();fd.append('file',file);fd.append('type',type);
 try{
  var res=await fetch(API.base+'/upload/media',{method:'POST',headers:{'Authorization':'Bearer '+State.token},body:fd});
  var d=await res.json();
  if(!res.ok){Toast.error(d.message||'Upload fehlgeschlagen');return;}
  var url=d.data?.url||d.url;if(!url){Toast.error('Keine URL');return;}
  await API.post('/credits/deduct',{amount:cost,reason:type+'_upload',description:file.name});
  if(typeof WaContent!=='undefined'&&WaContent.appendMedia)WaContent.appendMedia(url,type);
  Toast.success('Hochgeladen! (-'+cost+' Credits)');
 }catch(e){Toast.error('Upload-Fehler');}
}

async function toggleVoice(){
 if(_rec){if(_mr)_mr.stop();_rec=false;return;}
 if(!await hasCr(COSTS.voice)){Toast.error('Nicht gen\u00fcgend Credits');return;}
 try{
  var s=await navigator.mediaDevices.getUserMedia({audio:true});
  _mr=new MediaRecorder(s);_ch=[];_rec=true;
  _mr.ondataavailable=function(e){if(e.data.size)_ch.push(e.data);};
  _mr.onstop=async function(){
   s.getTracks().forEach(function(t){t.stop();});
   _rec=false;recUI(false);
   var f=new File([new Blob(_ch,{type:'audio/webm'})],'voice_'+Date.now()+'.webm',{type:'audio/webm'});
   await upload(f,'voice',COSTS.voice);
  };
  _mr.start();recUI(true);
  Toast.info('Aufnahme... Nochmal tippen zum Stoppen');
 }catch(e){Toast.error('Mikrofon nicht verf\u00fcgbar');_rec=false;}
}

function recUI(on){
 var b=document.getElementById('wa-action-btn');if(!b)return;
 if(on){b.innerHTML='<div style="width:14px;height:14px;border-radius:3px;background:#e74c3c"></div>';b.style.animation='wa-pulse 1s infinite';}
 else{b.innerHTML=icoMic;b.style.animation='';}
}

function emojiPick(inp,foot){
 var old=document.getElementById('wa-ep');if(old){old.remove();return;}
 var em=['&#128512;','&#128514;','&#128525;','&#128557;','&#128077;','&#128079;','&#10084;&#65039;','&#128293;','&#127881;','&#128640;','&#129315;','&#128591;','&#128175;','&#128161;','&#127775;','&#128170;','&#129310;','&#128151;','&#128522;','&#128517;','&#128528;','&#128536;','&#128532;','&#128526;'];
 var p=document.createElement('div');p.id='wa-ep';p.className='wa-emoji-grid';
 p.innerHTML=em.map(function(e){return '<button class="wa-em-btn">'+e+'</button>';}).join('');
 foot.appendChild(p);
 p.querySelectorAll('.wa-em-btn').forEach(function(b){
  b.addEventListener('click',function(){
   var s=inp.selectionStart||inp.value.length;
   inp.value=inp.value.substring(0,s)+b.textContent+inp.value.substring(inp.selectionEnd||s);
   inp.focus();p.remove();inp.dispatchEvent(new Event('input'));
  });
 });
 setTimeout(function(){document.addEventListener('click',function rm(e){if(!p.contains(e.target)){p.remove();document.removeEventListener('click',rm);}});},10);
}

/* SVG icons as strings */
var icoPlus='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:22px;height:22px"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>';
var icoSmile='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" style="width:22px;height:22px"><circle cx="12" cy="12" r="10"/><path d="M8 14s1.5 2 4 2 4-2 4-2"/><line x1="9" y1="9" x2="9.01" y2="9"/><line x1="15" y1="9" x2="15.01" y2="9"/></svg>';
var icoMic='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:20px;height:20px"><path d="M12 1a3 3 0 00-3 3v8a3 3 0 006 0V4a3 3 0 00-3-3z"/><path d="M19 10v2a7 7 0 01-14 0v-2"/><line x1="12" y1="19" x2="12" y2="23"/><line x1="8" y1="23" x2="16" y2="23"/></svg>';
var icoSend='<svg viewBox="0 0 24 24" fill="currentColor" style="width:20px;height:20px"><path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/></svg>';
var icoImg='<svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" style="width:20px;height:20px"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>';
var icoVid='<svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" style="width:20px;height:20px"><polygon points="23 7 16 12 23 17"/><rect x="1" y="5" width="15" height="14" rx="2"/></svg>';
var icoFile='<svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" style="width:20px;height:20px"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>';

/* CSS */
if(!document.getElementById('wa-ib-css')){
 var s=document.createElement('style');s.id='wa-ib-css';
 s.textContent=
  '.wa-ct-foot{gap:4px!important;padding:8px 10px!important}'+
  '.wa-ct-foot #wa-input{flex:1;padding:10px 14px;border-radius:22px;border:none;font-size:14px;outline:none;box-sizing:border-box}'+
  '.wa-ib-btn{background:none;border:none;cursor:pointer;padding:6px;color:#54656f;flex-shrink:0;border-radius:50%;display:flex;align-items:center;justify-content:center}'+
  '.wa-ib-btn:hover{background:rgba(0,0,0,.05)}'+
  '.wa-ib-action{width:40px;height:40px;border-radius:50%;border:none;cursor:pointer;display:flex;align-items:center;justify-content:center;background:none;color:#54656f;flex-shrink:0;transition:all .15s}'+
  '.wa-ib-action.wa-ib-send{background:#00a884;color:#fff}'+
  '.wa-attach-menu{position:absolute;bottom:52px;left:8px;background:#fff;border-radius:14px;box-shadow:0 4px 20px rgba(0,0,0,.12);padding:8px;flex-direction:column;gap:2px;z-index:20;min-width:200px}'+
  '.wa-am-item{display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:10px;cursor:pointer;font-size:14px;transition:background .1s}'+
  '.wa-am-item:hover{background:#f0f2f5}'+
  '.wa-am-ico{width:36px;height:36px;border-radius:50%;display:flex;align-items:center;justify-content:center;flex-shrink:0}'+
  '.wa-emoji-grid{position:absolute;bottom:52px;left:40px;background:#fff;border-radius:14px;box-shadow:0 4px 20px rgba(0,0,0,.12);padding:10px;display:grid;grid-template-columns:repeat(6,1fr);gap:2px;z-index:20}'+
  '.wa-em-btn{background:none;border:none;font-size:22px;padding:6px;cursor:pointer;border-radius:8px}'+
  '.wa-em-btn:hover{background:#f0f2f5}'+
  '@keyframes wa-pulse{0%,100%{opacity:1}50%{opacity:.4}}';
 document.head.appendChild(s);
}
})();
