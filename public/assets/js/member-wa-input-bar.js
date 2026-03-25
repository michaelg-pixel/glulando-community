/**
 * member-wa-input-bar.js v1.5 — WhatsApp Input Bar
 * v1.5: Voice posts correctly typed, no extra window
 */
(function(){
var COSTS={image:2,video:5,voice:1,document:1};
var _rec=false,_mr=null,_ch=[];
var EMOJIS={
 'Smileys':['😀','😃','😄','😁','😅','😂','🤣','😊','😇','🙂','😉','😌','😍','🥰','😘','😗','😋','😛','😜','🤪','😝','🤑','🤗','🤭','🤫','🤔','😐','😑','😶','😏','😒','🙄','😬','🤥','😔','😪','🤤','😴','😷','🤒','🤕','🤢','🥵','🥶','🥴','😵','🤯','🤠','🥳','🥸','😎','🤓','🧐'],
 'Gesten':['👍','👎','👊','✊','🤛','🤜','👏','🙌','👐','🤲','🤝','🙏','✌️','🤟','🤘','👌','🤌','🤏','👈','👉','👆','👇','☝️','✋','🤚','🖐️','🖖','👋','🤙','💪','🦾','🖕'],
 'Herzen':['❤️','🧡','💛','💚','💙','💜','🖤','🤍','🤎','💔','❣️','💕','💞','💓','💗','💖','💘','💝','💟','♥️','🫶','❤️‍🔥'],
 'Objekte':['🔥','⭐','✨','💫','🌟','⚡','💥','💯','🎉','🎊','🏆','🥇','🎯','🚀','💎','👑','🎪','🎨','🎭','🎬','📸','🎵','🎶','💰','💸','📱','💻','🔑','🔒'],
 'Natur':['🌈','☀️','🌤️','⛅','🌧️','❄️','🌊','🌸','🌹','🌻','🌺','🍀','🌿','🍃','🌳','🌴','🍄','🦋','🐝','🐶','🐱','🐼','🦊','🦁','🐸','🐵'],
 'Essen':['🍕','🍔','🍟','🌭','🍿','🧁','🍰','🍩','🍪','🍫','☕','🍵','🥤','🍺','🍷','🥂','🍾','🧃','🥑','🍌','🍎','🍇','🍓','🥝','🍑']
};

var _obs=new MutationObserver(function(){
 var f=document.querySelector('.wa-ct-foot');
 if(!f||f.dataset.enhanced)return;enhance(f);
});
_obs.observe(document.body,{childList:true,subtree:true});

function enhance(foot){
 foot.dataset.enhanced='1';
 var oldIn=foot.querySelector('#wa-input');if(!oldIn)return;
 var ph=oldIn.placeholder;foot.style.position='relative';
 foot.innerHTML=
  '<button class="wa-ib-btn" id="wa-attach">'+icoPlus+'</button>'+
  '<button class="wa-ib-btn" id="wa-emoji">'+icoSmile+'</button>'+
  '<input id="wa-input" placeholder="'+H.esc(ph)+'" autocomplete="off">'+
  '<button class="wa-ib-action" id="wa-action-btn">'+icoMic+'</button>'+
  '<input type="file" id="wa-file-in" style="display:none">';
 var inp=foot.querySelector('#wa-input'),act=foot.querySelector('#wa-action-btn');
 inp.addEventListener('input',function(){var h=inp.value.trim().length>0;act.innerHTML=h?icoSend:icoMic;act.classList.toggle('wa-ib-send',h);});
 inp.addEventListener('keydown',function(e){if(e.key==='Enter'&&!e.shiftKey){e.preventDefault();if(inp.value.trim())doSend();}});
 act.addEventListener('click',function(){inp.value.trim()?doSend():toggleVoice();});
 foot.querySelector('#wa-attach').addEventListener('click',function(e){e.stopPropagation();showAttach(foot);});
 document.getElementById('wa-file-in').addEventListener('change',async function(e){
  var files=e.target.files;if(!files.length)return;
  var t=e.target.dataset.ut||'image';
  for(var i=0;i<files.length;i++)await uploadAndPost(files[i],t);
  e.target.value='';
 });
 foot.querySelector('#wa-emoji').addEventListener('click',function(e){e.stopPropagation();emojiPick(inp,foot);});
 setTimeout(function(){inp.focus();},100);
}

function showAttach(foot){
 var old=document.getElementById('wa-am');if(old){old.remove();return;}
 var m=document.createElement('div');m.id='wa-am';m.className='wa-attach-menu';m.style.display='flex';
 m.innerHTML=
  '<div class="wa-am-item" data-t="image"><div class="wa-am-ico" style="background:#7c3aed">'+icoImg+'</div>Foto ('+COSTS.image+' Cr.)</div>'+
  '<div class="wa-am-item" data-t="video"><div class="wa-am-ico" style="background:#e74c3c">'+icoVid+'</div>Video ('+COSTS.video+' Cr.)</div>'+
  '<div class="wa-am-item" data-t="document"><div class="wa-am-ico" style="background:#3b82f6">'+icoFile+'</div>Dokument ('+COSTS.document+' Cr.)</div>';
 foot.appendChild(m);
 m.querySelectorAll('.wa-am-item').forEach(function(it){
  it.addEventListener('click',function(){
   var t=it.dataset.t,fi=document.getElementById('wa-file-in');
   fi.accept=t==='image'?'image/*':t==='video'?'video/*':'.pdf,.doc,.docx,.txt';
   fi.dataset.ut=t;fi.click();m.remove();
  });
 });
 setTimeout(function(){document.addEventListener('click',function rm(){m.remove();document.removeEventListener('click',rm);},{once:true});},50);
}

function doSend(){if(typeof WaContent!=='undefined'&&WaContent.doSend)WaContent.doSend();}

async function uploadAndPost(file,type){
 var cost=COSTS[type]||1;
 try{var bal=await API.get('/credits/balance');if((bal?.balance||0)<cost){Toast.error('Nicht gen\u00fcgend Credits ('+cost+')');return;}}catch(e){return;}
 Toast.info((type==='voice'?'Sprachnachricht':'Datei')+' wird hochgeladen...');
 var fd=new FormData();fd.append('file',file);fd.append('type',type);
 try{
  var res=await fetch(API.base+'/upload/media',{method:'POST',headers:{'Authorization':'Bearer '+State.token},body:fd});
  var d=await res.json();
  if(!res.ok){Toast.error(d.message||'Upload fehlgeschlagen');return;}
  var url=d.data?.url||d.url;
  if(!url){Toast.error('Keine URL');return;}

  /* Create post — type-specific data */
  var postData;
  if(type==='voice'){
   /* Voice: store URL in image_url, mark content so renderer knows */
   postData={content:'[voice:'+url+']',image_url:url};
  }else if(type==='video'){
   postData={content:'',media_url:url,media_type:'video'};
  }else if(type==='document'){
   postData={content:file.name,image_url:url};
  }else{
   /* Image */
   postData={content:'',image_url:url};
  }
  await API.post('/posts',postData);

  /* Deduct credits */
  try{await API.post('/credits/deduct',{amount:cost,reason:type+'_upload',description:file.name});}catch(e){}
  Toast.success('-'+cost+' Credits');

  /* Reload feed after DB write */
  setTimeout(function(){
   if(typeof WaContent!=='undefined'&&WaContent.reloadCurrent)WaContent.reloadCurrent();
  },600);
 }catch(e){Toast.error('Upload-Fehler');}
}

/* Voice recording — no extra window, records inline */
async function toggleVoice(){
 if(_rec){if(_mr)_mr.stop();_rec=false;return;}
 if(!await hasCr(COSTS.voice))return;
 try{
  var stream=await navigator.mediaDevices.getUserMedia({audio:true});
  _mr=new MediaRecorder(stream);_ch=[];_rec=true;
  _mr.ondataavailable=function(e){if(e.data.size)_ch.push(e.data);};
  _mr.onstop=async function(){
   stream.getTracks().forEach(function(t){t.stop();});
   _rec=false;recUI(false);
   var blob=new Blob(_ch,{type:'audio/webm'});
   var file=new File([blob],'voice_'+Date.now()+'.webm',{type:'audio/webm'});
   /* Upload directly — no extra dialog */
   await uploadAndPost(file,'voice');
  };
  _mr.start();
  recUI(true);
  Toast.info('Aufnahme... Tippe nochmal zum Stoppen');
 }catch(e){
  Toast.error('Mikrofon nicht verf\u00fcgbar');
  _rec=false;
 }
}

async function hasCr(n){try{var r=await API.get('/credits/balance');return(r?.balance||0)>=n;}catch(e){return false;}}

function recUI(on){
 var b=document.getElementById('wa-action-btn');if(!b)return;
 if(on){
  b.innerHTML='<div style="width:16px;height:16px;border-radius:3px;background:#e74c3c"></div>';
  b.style.animation='wa-pulse 1s infinite';
  b.classList.add('wa-ib-send');
  b.style.background='#e74c3c';
 }else{
  b.innerHTML=icoMic;
  b.style.animation='';
  b.classList.remove('wa-ib-send');
  b.style.background='';
 }
}

function emojiPick(inp,foot){
 var old=document.getElementById('wa-ep');if(old){old.remove();return;}
 var cats=Object.keys(EMOJIS),activeCat=cats[0];
 var p=document.createElement('div');p.id='wa-ep';p.className='wa-ep-wrap';
 function render(){
  var icons={Smileys:'😊',Gesten:'👍',Herzen:'❤️',Objekte:'🔥',Natur:'🌿',Essen:'🍕'};
  p.innerHTML='<div class="wa-ep-tabs">'+cats.map(function(c){return '<button class="wa-ep-tab'+(c===activeCat?' active':'')+'" data-cat="'+c+'">'+icons[c]+'</button>';}).join('')+'</div><div class="wa-ep-grid">'+EMOJIS[activeCat].map(function(e){return '<button class="wa-em-btn">'+e+'</button>';}).join('')+'</div>';
  p.querySelectorAll('.wa-ep-tab').forEach(function(t){t.addEventListener('click',function(ev){ev.stopPropagation();activeCat=t.dataset.cat;render();});});
  p.querySelectorAll('.wa-em-btn').forEach(function(b){b.addEventListener('click',function(ev){ev.stopPropagation();var s=inp.selectionStart||inp.value.length;inp.value=inp.value.substring(0,s)+b.textContent+inp.value.substring(inp.selectionEnd||s);inp.focus();inp.dispatchEvent(new Event('input'));});});
 }
 render();foot.appendChild(p);
 setTimeout(function(){document.addEventListener('click',function rm(e){if(!p.contains(e.target)){p.remove();document.removeEventListener('click',rm);}});},10);
}

var icoPlus='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:22px;height:22px"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>';
var icoSmile='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" style="width:22px;height:22px"><circle cx="12" cy="12" r="10"/><path d="M8 14s1.5 2 4 2 4-2 4-2"/><line x1="9" y1="9" x2="9.01" y2="9"/><line x1="15" y1="9" x2="15.01" y2="9"/></svg>';
var icoMic='<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:20px;height:20px"><path d="M12 1a3 3 0 00-3 3v8a3 3 0 006 0V4a3 3 0 00-3-3z"/><path d="M19 10v2a7 7 0 01-14 0v-2"/><line x1="12" y1="19" x2="12" y2="23"/><line x1="8" y1="23" x2="16" y2="23"/></svg>';
var icoSend='<svg viewBox="0 0 24 24" fill="currentColor" style="width:20px;height:20px"><path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/></svg>';
var icoImg='<svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" style="width:20px;height:20px"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>';
var icoVid='<svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" style="width:20px;height:20px"><polygon points="23 7 16 12 23 17"/><rect x="1" y="5" width="15" height="14" rx="2"/></svg>';
var icoFile='<svg viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2" style="width:20px;height:20px"><path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>';

if(!document.getElementById('wa-ib-css4')){var s=document.createElement('style');s.id='wa-ib-css4';
s.textContent='.wa-ct-foot{gap:4px!important;padding:8px 10px!important}.wa-ct-foot #wa-input{flex:1;padding:10px 14px;border-radius:22px;border:none;font-size:14px;outline:none;box-sizing:border-box}.wa-ib-btn{background:none;border:none;cursor:pointer;padding:6px;color:#54656f;flex-shrink:0;border-radius:50%;display:flex;align-items:center;justify-content:center}.wa-ib-btn:hover{background:rgba(0,0,0,.05)}.wa-ib-action{width:40px;height:40px;border-radius:50%;border:none;cursor:pointer;display:flex;align-items:center;justify-content:center;background:none;color:#54656f;flex-shrink:0;transition:all .15s}.wa-ib-action.wa-ib-send{background:#00a884;color:#fff}.wa-attach-menu{position:absolute;bottom:52px;left:8px;background:#fff;border-radius:14px;box-shadow:0 4px 20px rgba(0,0,0,.12);padding:8px;flex-direction:column;gap:2px;z-index:20;min-width:200px}.wa-am-item{display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:10px;cursor:pointer;font-size:14px}.wa-am-item:hover{background:#f0f2f5}.wa-am-ico{width:36px;height:36px;border-radius:50%;display:flex;align-items:center;justify-content:center;flex-shrink:0}.wa-ep-wrap{position:absolute;bottom:52px;left:0;right:0;background:#fff;border-radius:14px 14px 0 0;box-shadow:0 -4px 20px rgba(0,0,0,.1);z-index:20;max-height:280px;display:flex;flex-direction:column}.wa-ep-tabs{display:flex;border-bottom:1px solid #e9edef;padding:6px 8px;gap:2px;flex-shrink:0}.wa-ep-tab{background:none;border:none;font-size:20px;padding:6px 10px;cursor:pointer;border-radius:8px;opacity:.5}.wa-ep-tab.active{opacity:1;background:#e7fce9}.wa-ep-grid{display:grid;grid-template-columns:repeat(8,1fr);gap:2px;padding:8px;overflow-y:auto;flex:1;-webkit-overflow-scrolling:touch}.wa-em-btn{background:none;border:none;font-size:24px;padding:4px;cursor:pointer;border-radius:8px}.wa-em-btn:hover{background:#f0f2f5;transform:scale(1.15)}@keyframes wa-pulse{0%,100%{opacity:1}50%{opacity:.4}}@media(max-width:768px){.wa-ep-grid{grid-template-columns:repeat(7,1fr)}}';
document.head.appendChild(s);}
})();
