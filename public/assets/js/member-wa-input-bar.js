/**
 * member-wa-input-bar.js v1.0 — WhatsApp Input Bar Enhancement
 * Replaces simple input with: [+attach] [emoji] [input] [mic/send]
 * All media uploads cost credits
 */
(function(){
var CREDIT_COSTS={image:2,video:5,voice:1,document:1};
var _recording=false,_mediaRec=null,_chunks=[];

var _obs=new MutationObserver(function(){
 var foot=document.querySelector('.wa-ct-foot');
 if(!foot||foot.dataset.enhanced)return;
 enhance(foot);
});
_obs.observe(document.body,{childList:true,subtree:true});

function enhance(foot){
 foot.dataset.enhanced='1';
 var input=foot.querySelector('#wa-input');
 if(!input)return;
 var ph=input.placeholder;

 foot.innerHTML=
  '<button class="wa-ib-btn" id="wa-attach" title="Anh&auml;nge">'+svgPlus()+'</button>'+
  '<button class="wa-ib-btn" id="wa-emoji" title="Emoji">'+svgEmoji()+'</button>'+
  '<input id="wa-input" placeholder="'+H.esc(ph)+'" autocomplete="off">'+
  '<button class="wa-ib-action" id="wa-action-btn" title="Sprachnachricht">'+svgMic()+'</button>'+
  '<input type="file" id="wa-file-input" accept="image/*,video/*,.pdf,.doc,.docx" style="display:none" multiple>'+
  '<div class="wa-attach-menu" id="wa-attach-menu" style="display:none">'+
   '<div class="wa-am-item" data-type="image"><div class="wa-am-ico" style="background:#7c3aed">'+svgImage()+'</div>Foto ('+CREDIT_COSTS.image+' Cr.)</div>'+
   '<div class="wa-am-item" data-type="video"><div class="wa-am-ico" style="background:#e74c3c">'+svgVideo()+'</div>Video ('+CREDIT_COSTS.video+' Cr.)</div>'+
   '<div class="wa-am-item" data-type="document"><div class="wa-am-ico" style="background:#3b82f6">'+svgDoc()+'</div>Dokument ('+CREDIT_COSTS.document+' Cr.)</div>'+
  '</div>';

 var newInput=foot.querySelector('#wa-input');
 var actionBtn=foot.querySelector('#wa-action-btn');

 /* Toggle mic/send icon based on input */
 newInput.addEventListener('input',function(){
  var hasText=newInput.value.trim().length>0;
  actionBtn.innerHTML=hasText?svgSend():svgMic();
  actionBtn.title=hasText?'Senden':'Sprachnachricht';
  actionBtn.classList.toggle('wa-ib-send',hasText);
 });

 /* Enter to send */
 newInput.addEventListener('keydown',function(e){
  if(e.key==='Enter'&&!e.shiftKey){
   e.preventDefault();
   if(newInput.value.trim())triggerSend();
  }
 });

 /* Action: send text or record voice */
 actionBtn.addEventListener('click',function(){
  if(newInput.value.trim()){
   triggerSend();
  }else{
   toggleVoice();
  }
 });

 /* Attach menu */
 foot.querySelector('#wa-attach').addEventListener('click',function(e){
  e.stopPropagation();
  var menu=foot.querySelector('#wa-attach-menu');
  menu.style.display=menu.style.display==='none'?'flex':'none';
 });
 document.addEventListener('click',function(){
  var m=document.getElementById('wa-attach-menu');if(m)m.style.display='none';
 });

 /* File type selection */
 foot.querySelectorAll('.wa-am-item').forEach(function(item){
  item.addEventListener('click',function(){
   var type=item.dataset.type;
   var fi=document.getElementById('wa-file-input');
   if(type==='image')fi.accept='image/*';
   else if(type==='video')fi.accept='video/*';
   else fi.accept='.pdf,.doc,.docx,.txt';
   fi.dataset.uploadType=type;fi.click();
   document.getElementById('wa-attach-menu').style.display='none';
  });
 });

 /* File chosen */
 document.getElementById('wa-file-input').addEventListener('change',async function(e){
  var files=e.target.files;if(!files.length)return;
  var type=e.target.dataset.uploadType||'document';
  var cost=CREDIT_COSTS[type]||1;
  /* Credit check */
  var ok=await checkCredits(cost);
  if(!ok){Toast.error('Nicht gen\u00fcgend Credits ('+cost+' ben\u00f6tigt)');e.target.value='';return;}
  for(var i=0;i<files.length;i++){await uploadFile(files[i],type,cost);}
  e.target.value='';
 });

 /* Emoji picker */
 foot.querySelector('#wa-emoji').addEventListener('click',function(e){
  e.stopPropagation();showEmojiPicker(newInput);
 });

 setTimeout(function(){newInput.focus();},100);
}

function triggerSend(){
 var btn=document.getElementById('wa-send-btn')||document.getElementById('wa-action-btn');
 var input=document.getElementById('wa-input');
 if(!input||!input.value.trim())return;
 /* Find the original send handler via custom event */
 var ev=new CustomEvent('wa-do-send',{detail:{message:input.value.trim()}});
 document.dispatchEvent(ev);
 /* Fallback: simulate Enter on original logic */
 var sendBtn=document.querySelector('.wa-ct-foot .wa-ib-action.wa-ib-send');
 if(typeof window.WaContent!=='undefined'){
  /* Trigger doSend from wa-content */
  var kd=new KeyboardEvent('keydown',{key:'Enter',bubbles:true});
  input.dispatchEvent(kd);
 }
}

async function checkCredits(cost){
 try{
  var r=await API.get('/credits/balance');
  return (r?.balance||0)>=cost;
 }catch(e){return false;}
}

async function uploadFile(file,type,cost){
 Toast.info('Lade '+file.name+' hoch... ('+cost+' Credits)');
 var fd=new FormData();
 fd.append('file',file);fd.append('type',type);
 try{
  var res=await fetch(API.base+'/upload/media',{
   method:'POST',
   headers:{'Authorization':'Bearer '+State.token},
   body:fd
  });
  var data=await res.json();
  if(!res.ok){Toast.error(data.message||'Upload fehlgeschlagen');return;}
  var url=data.data?.url||data.url;
  if(!url){Toast.error('Keine URL erhalten');return;}
  /* Deduct credits */
  await API.post('/credits/deduct',{amount:cost,reason:type+'_upload',description:file.name});
  /* Post/send with media */
  appendMedia(url,type,file.name);
  Toast.success('Hochgeladen! (-'+cost+' Credits)');
 }catch(e){Toast.error('Upload-Fehler');}
}

function appendMedia(url,type,name){
 var msgs=document.getElementById('wa-msgs');if(!msgs)return;
 var el=document.createElement('div');el.className='wa-msg wa-msg-out';
 if(type==='image'){
  el.innerHTML='<img src="'+H.esc(url)+'" style="width:100%;max-width:280px;border-radius:8px"><div class="wa-msg-time">gerade eben</div>';
 }else if(type==='video'){
  el.innerHTML='<video src="'+H.esc(url)+'" controls style="width:100%;max-width:280px;border-radius:8px"></video><div class="wa-msg-time">gerade eben</div>';
 }else{
  el.innerHTML='<div style="display:flex;align-items:center;gap:8px">'+svgDoc()+'<a href="'+H.esc(url)+'" target="_blank" style="color:inherit;font-size:13px">'+H.esc(name)+'</a></div><div class="wa-msg-time">gerade eben</div>';
 }
 msgs.appendChild(el);
 msgs.scrollTop=msgs.scrollHeight;
}

/* Voice recording */
async function toggleVoice(){
 if(_recording){stopRecording();return;}
 var cost=CREDIT_COSTS.voice;
 var ok=await checkCredits(cost);
 if(!ok){Toast.error('Nicht gen\u00fcgend Credits ('+cost+')');return;}
 try{
  var stream=await navigator.mediaDevices.getUserMedia({audio:true});
  _mediaRec=new MediaRecorder(stream);_chunks=[];_recording=true;
  _mediaRec.ondataavailable=function(e){if(e.data.size)_chunks.push(e.data);};
  _mediaRec.onstop=async function(){
   stream.getTracks().forEach(function(t){t.stop();});
   var blob=new Blob(_chunks,{type:'audio/webm'});
   _recording=false;updateRecUI(false);
   var file=new File([blob],'voice_'+Date.now()+'.webm',{type:'audio/webm'});
   await uploadFile(file,'voice',cost);
  };
  _mediaRec.start();
  updateRecUI(true);
  Toast.info('Aufnahme l\u00e4uft... Nochmal tippen zum Stoppen');
 }catch(e){Toast.error('Mikrofon nicht verf\u00fcgbar');_recording=false;}
}

function stopRecording(){
 if(_mediaRec&&_recording){_mediaRec.stop();_recording=false;}
}

function updateRecUI(isRec){
 var btn=document.getElementById('wa-action-btn');if(!btn)return;
 if(isRec){
  btn.innerHTML='<div style="width:16px;height:16px;border-radius:3px;background:#e74c3c"></div>';
  btn.style.animation='wa-pulse 1s infinite';
  btn.title='Aufnahme stoppen';
 }else{
  btn.innerHTML=svgMic();btn.style.animation='';btn.title='Sprachnachricht';
 }
}

/* Simple emoji picker */
function showEmojiPicker(input){
 var old=document.getElementById('wa-emoji-pick');if(old){old.remove();return;}
 var emojis=['&#128512;','&#128514;','&#128525;','&#128557;','&#128077;','&#128079;',
  '&#10084;&#65039;','&#128293;','&#127881;','&#128640;','&#129315;','&#128591;',
  '&#128175;','&#128161;','&#127775;','&#128170;','&#129310;','&#128151;',
  '&#128522;','&#128517;','&#128528;','&#128530;','&#128532;','&#128536;'];
 var pick=document.createElement('div');pick.id='wa-emoji-pick';pick.className='wa-emoji-grid';
 pick.innerHTML=emojis.map(function(e){return '<button class="wa-em-btn">'+e+'</button>';}).join('');
 var foot=input.closest('.wa-ct-foot');
 foot.style.position='relative';foot.appendChild(pick);
 pick.querySelectorAll('.wa-em-btn').forEach(function(b){
  b.addEventListener('click',function(){
   /* Insert emoji text at cursor */
   var txt=b.textContent;
   var start=input.selectionStart||input.value.length;
   input.value=input.value.substring(0,start)+txt+input.value.substring(input.selectionEnd||start);
   input.focus();pick.remove();
   input.dispatchEvent(new Event('input'));
  });
 });
 setTimeout(function(){document.addEventListener('click',function rm(e){
  if(!pick.contains(e.target)){pick.remove();document.removeEventListener('click',rm);}
 });},10);
}

/* SVG Icons */
function svgPlus(){return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:22px;height:22px"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>';}
function svgEmoji(){return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" style="width:22px;height:22px"><circle cx="12" cy="12" r="10"/><path d="M8 14s1.5 2 4 2 4-2 4-2"/><line x1="9" y1="9" x2="9.01" y2="9"/><line x1="15" y1="9" x2="15.01" y2="9"/></svg>';}
function svgMic(){return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:20px;height:20px"><path d="M12 1a3 3 0 00-3 3v8a3 3 0 006 0V4a3 3 0 00-3-3z"/><path d="M19 10v2a7 7 0 01-14 0v-2"/><line x1="12" y1="19" x2="12" y2="23"/><line x1="8" y1="23" x2="16" y2="23"/></svg>';}
function svgSend(){return '<svg viewBox="0 0 24 24" fill="currentColor" style="width:20px;height:20px"><path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/></svg>';}
function svgImage(){return '<svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" style="width:20px;height:20px"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>';}
function svgVideo(){return '<svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" style="width:20px;height:20px"><polygon points="23 7 16 12 23 17"/><rect x="1" y="5" width="15" height="14" rx="2"/></svg>';}
function svgDoc(){return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:20px;height:20px"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>';}

/* Inject CSS */
if(!document.getElementById('wa-ib-css')){
 var s=document.createElement('style');s.id='wa-ib-css';
 s.textContent=
  '.wa-ct-foot{gap:4px!important;padding:8px 10px!important}'+
  '.wa-ct-foot #wa-input{flex:1;padding:10px 14px;border-radius:22px;border:none;font-size:14px;outline:none;box-sizing:border-box}'+
  '.wa-ib-btn{background:none;border:none;cursor:pointer;padding:6px;color:#54656f;flex-shrink:0;border-radius:50%;display:flex;align-items:center;justify-content:center}'+
  '.wa-ib-btn:hover{background:rgba(0,0,0,.05)}'+
  '.wa-ib-action{width:40px;height:40px;border-radius:50%;border:none;cursor:pointer;display:flex;align-items:center;justify-content:center;background:none;color:#54656f;flex-shrink:0;transition:all .15s}'+
  '.wa-ib-action.wa-ib-send{background:#00a884;color:#fff}'+
  '.wa-attach-menu{position:absolute;bottom:56px;left:10px;background:#fff;border-radius:14px;box-shadow:0 4px 20px rgba(0,0,0,.12);padding:8px;display:flex;flex-direction:column;gap:2px;z-index:20;min-width:200px}'+
  '.wa-am-item{display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:10px;cursor:pointer;font-size:14px;transition:background .1s}'+
  '.wa-am-item:hover{background:#f0f2f5}'+
  '.wa-am-ico{width:36px;height:36px;border-radius:50%;display:flex;align-items:center;justify-content:center;flex-shrink:0}'+
  '.wa-emoji-grid{position:absolute;bottom:50px;left:40px;background:#fff;border-radius:14px;box-shadow:0 4px 20px rgba(0,0,0,.12);padding:10px;display:grid;grid-template-columns:repeat(6,1fr);gap:2px;z-index:20;max-width:240px}'+
  '.wa-em-btn{background:none;border:none;font-size:24px;padding:6px;cursor:pointer;border-radius:8px;transition:background .1s}'+
  '.wa-em-btn:hover{background:#f0f2f5}'+
  '@keyframes wa-pulse{0%,100%{opacity:1}50%{opacity:.5}}';
 document.head.appendChild(s);
}
})();
