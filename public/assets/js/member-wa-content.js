/**
 * member-wa-content.js v1.0 — WhatsApp Desktop Right Panel
 * Renders chat/coach/content in the wa-ct panel
 */
(function(){
var WaContent={};
var _history=[], _sending=false;

WaContent.open=function(item){
 var ct=document.getElementById('wa-ct');if(!ct)return;
 var w=document.getElementById('wa-welcome');if(w)w.style.display='none';
 if(!item)return;
 if(item.type==='channel'||item.type==='room') openChat(ct,item);
 else if(item.type==='coach') WaContent.openCoach(item.msg);
};

WaContent.openCoach=function(msg){
 var ct=document.getElementById('wa-ct');if(!ct)return;
 var w=document.getElementById('wa-welcome');if(w)w.style.display='none';
 var cn=(State.branding||{}).agent_name||'KI-Coach';
 ct.innerHTML=
  '<div class="wa-ct-head">'+backBtn()+
   '<div class="wa-ct-head-av" style="background:linear-gradient(135deg,#00a884,#005c4b);color:#fff">&#129302;</div>'+
   '<div class="wa-ct-head-info"><div class="wa-ct-head-name">'+H.esc(cn)+'</div>'+
   '<div class="wa-ct-head-sub">Online</div></div></div>'+
  '<div class="wa-ct-body" id="wa-msgs"></div>'+
  '<div class="wa-ct-foot"><input id="wa-input" placeholder="Nachricht eingeben..." autocomplete="off">'+
  '<button class="wa-send" id="wa-send-btn">&#10148;</button></div>';
 _history=[];
 bindInput();
 loadCoachHistory().then(function(){
  if(msg)sendCoach(msg);
 });
};

function openChat(ct,item){
 ct.innerHTML=
  '<div class="wa-ct-head">'+backBtn()+
   '<div class="wa-ct-head-av">'+(item.avatar?'<img src="'+H.esc(item.avatar)+'" style="width:40px;height:40px;border-radius:50%;object-fit:cover">':item.ico||'&#128172;')+'</div>'+
   '<div class="wa-ct-head-info"><div class="wa-ct-head-name">'+H.esc(item.name)+'</div>'+
   '<div class="wa-ct-head-sub">Tippen um zu chatten</div></div></div>'+
  '<div class="wa-ct-body" id="wa-msgs"><div class="wa-empty">Lade Nachrichten...</div></div>'+
  '<div class="wa-ct-foot"><input id="wa-input" placeholder="Nachricht eingeben..." autocomplete="off">'+
  '<button class="wa-send" id="wa-send-btn">&#10148;</button></div>';
 _history=[];
 bindInput();
 loadChatMessages(item);
}

function backBtn(){
 return '<button class="wa-back" id="wa-back-btn" title="Zur&uuml;ck">&#8592;</button>';
}

function bindInput(){
 document.getElementById('wa-back-btn')?.addEventListener('click',function(){
  document.getElementById('wa-shell')?.classList.remove('wa-show-ct');
 });
 var input=document.getElementById('wa-input');
 var btn=document.getElementById('wa-send-btn');
 if(input){
  input.addEventListener('keydown',function(e){if(e.key==='Enter'&&!e.shiftKey){e.preventDefault();doSend();}});
  setTimeout(function(){input.focus();},100);
 }
 if(btn)btn.addEventListener('click',doSend);
}

function doSend(){
 var input=document.getElementById('wa-input');if(!input)return;
 var msg=input.value.trim();if(!msg||_sending)return;
 input.value='';
 var item=null;
 try{item=window.WaDash?null:null;}catch(e){}
 sendCoach(msg);
}

async function sendCoach(msg){
 if(_sending)return;_sending=true;
 appendMsg(msg,'out');
 appendTyping();
 try{
  var res=await API.post('/chat/message',{message:msg,agent_type:'coach'});
  removeTyping();
  if(res?.response)appendMsg(res.response,'in');
  else appendMsg('Keine Antwort erhalten.','in');
 }catch(e){removeTyping();appendMsg('Fehler bei der Verbindung.','in');}
 _sending=false;
 var input=document.getElementById('wa-input');if(input)input.focus();
}

async function loadCoachHistory(){
 var msgs=document.getElementById('wa-msgs');if(!msgs)return;
 try{
  var r=await API.get('/chat/history');
  var items=r?.messages||[];
  if(!items.length){
   msgs.innerHTML='<div style="text-align:center;padding:40px 20px;opacity:.4"><div style="font-size:48px;margin-bottom:8px">&#129302;</div><div style="font-size:14px">Starte eine Unterhaltung!</div></div>';
   return;
  }
  msgs.innerHTML='';
  items.forEach(function(m){appendMsg(m.content,m.role==='user'?'out':'in',false);});
  scrollBottom();
 }catch(e){msgs.innerHTML='<div class="wa-empty">Fehler beim Laden</div>';}
}

async function loadChatMessages(item){
 var msgs=document.getElementById('wa-msgs');if(!msgs)return;
 var raw=item.raw;if(!raw)return;
 try{
  var endpoint='';
  if(item.type==='room')endpoint='/chat-rooms/'+raw.id+'/messages';
  else if(item.type==='channel')endpoint='/hub/channels/'+raw.id+'/messages';
  var r=await API.get(endpoint);
  var items=r?.messages||[];
  if(!items.length){msgs.innerHTML='<div class="wa-empty">Noch keine Nachrichten</div>';return;}
  msgs.innerHTML='';
  var uid=State.user?.id;
  items.forEach(function(m){
   var dir=(m.user_id==uid||m.sender_id==uid)?'out':'in';
   var sender=dir==='in'&&m.sender_name?'<div style="font-size:11px;color:#00a884;font-weight:600;margin-bottom:2px">'+H.esc(m.sender_name)+'</div>':'';
   var el=document.createElement('div');el.className='wa-msg wa-msg-'+dir;
   el.innerHTML=sender+H.esc(m.content||m.message||'')+'<div class="wa-msg-time">'+(m.created_at?H.ago(m.created_at):'')+'</div>';
   msgs.appendChild(el);
  });
  scrollBottom();
 }catch(e){msgs.innerHTML='<div class="wa-empty">Fehler beim Laden</div>';}
}

function appendMsg(text,dir,scroll){
 var msgs=document.getElementById('wa-msgs');if(!msgs)return;
 var empty=msgs.querySelector('.wa-empty');if(empty)empty.remove();
 var typing=msgs.querySelector('.wa-typing');if(typing)typing.remove();
 var el=document.createElement('div');
 el.className='wa-msg wa-msg-'+dir;
 el.innerHTML=H.esc(text).replace(/\n/g,'<br>')+'<div class="wa-msg-time">gerade eben</div>';
 msgs.appendChild(el);
 if(scroll!==false)scrollBottom();
}

function appendTyping(){
 var msgs=document.getElementById('wa-msgs');if(!msgs)return;
 var el=document.createElement('div');el.className='wa-msg wa-msg-in wa-typing';
 el.innerHTML='<div style="display:flex;gap:4px;padding:4px 0"><span style="width:8px;height:8px;border-radius:50%;background:currentColor;opacity:.4;animation:wa-dot .6s infinite alternate"></span><span style="width:8px;height:8px;border-radius:50%;background:currentColor;opacity:.4;animation:wa-dot .6s .2s infinite alternate"></span><span style="width:8px;height:8px;border-radius:50%;background:currentColor;opacity:.4;animation:wa-dot .6s .4s infinite alternate"></span></div>';
 msgs.appendChild(el);
 scrollBottom();
 if(!document.getElementById('wa-dot-css')){
  var s=document.createElement('style');s.id='wa-dot-css';
  s.textContent='@keyframes wa-dot{from{opacity:.3;transform:translateY(0)}to{opacity:.8;transform:translateY(-4px)}}';
  document.head.appendChild(s);
 }
}

function removeTyping(){
 var msgs=document.getElementById('wa-msgs');if(!msgs)return;
 var t=msgs.querySelector('.wa-typing');if(t)t.remove();
}

function scrollBottom(){
 var msgs=document.getElementById('wa-msgs');
 if(msgs)requestAnimationFrame(function(){msgs.scrollTop=msgs.scrollHeight;});
}

window.WaContent=WaContent;
})();
