/**
 * member-dm-inbox-popup.js v1.0
 * Messenger-Style DM-Inbox als Overlay-Popup.
 * - Inbox-Liste (alle DMs/Gruppen) <-> Chat-Verlauf in EINEM Popup.
 * - Oeffnet sich beim Klick auf den "Nachrichten"-Sidebar-Link (statt /messages).
 * - Bei neuer eingehender DM: dezenter Toast (haengt am vorhandenen 15s-Badge-Poll).
 * Nutzt ausschliesslich vorhandene /chat-rooms Endpoints.
 */
(function(){
if(window.__glDmInboxLoaded)return;
window.__glDmInboxLoaded=true;

/* ─── CSS ─── */
var sty=document.createElement('style');
sty.textContent=`
.gl-inbox-ov{position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:10020;display:flex;align-items:center;justify-content:center;padding:16px;animation:glIbFade .18s}
.gl-inbox{background:#fff;border-radius:18px;width:100%;max-width:440px;height:600px;max-height:90vh;display:flex;flex-direction:column;overflow:hidden;position:relative;animation:glIbUp .22s;box-shadow:0 20px 50px rgba(0,0,0,.3)}
.dark .gl-inbox{background:#1e293b}
.gl-ib-head{display:flex;align-items:center;gap:10px;padding:14px 16px;border-bottom:1px solid #eef2f6;flex-shrink:0}
.dark .gl-ib-head{border-color:#334155}
.gl-ib-back{background:none;border:none;font-size:20px;cursor:pointer;color:#64748b;padding:0 4px;display:none}
.gl-ib-title{font-size:17px;font-weight:700;flex:1;color:#0f172a;line-height:1.2}
.dark .gl-ib-title{color:#f1f5f9}
.gl-ib-sub{font-size:12px;color:#94a3b8;font-weight:400}
.gl-ib-close{background:none;border:none;font-size:22px;color:#94a3b8;cursor:pointer;line-height:1;padding:0 4px}
.gl-ib-body{flex:1;overflow-y:auto;-webkit-overflow-scrolling:touch}
.gl-ib-item{display:flex;align-items:center;gap:12px;padding:12px 16px;cursor:pointer;border-bottom:1px solid #f5f7fa}
.dark .gl-ib-item{border-color:#283548}
.gl-ib-item:hover{background:#f8fafc}
.dark .gl-ib-item:hover{background:#283548}
.gl-ib-av{width:44px;height:44px;border-radius:50%;background:#e2e8f0;display:flex;align-items:center;justify-content:center;font-size:17px;font-weight:600;color:#64748b;flex-shrink:0;object-fit:cover;overflow:hidden}
.gl-ib-av img{width:100%;height:100%;object-fit:cover}
.gl-ib-meta{flex:1;min-width:0}
.gl-ib-row1{display:flex;justify-content:space-between;align-items:center;gap:8px}
.gl-ib-name{font-size:14px;font-weight:600;color:#0f172a;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.dark .gl-ib-name{color:#f1f5f9}
.gl-ib-time{font-size:11px;color:#94a3b8;flex-shrink:0}
.gl-ib-row2{display:flex;justify-content:space-between;align-items:center;gap:8px;margin-top:2px}
.gl-ib-prev{font-size:13px;color:#94a3b8;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;flex:1}
.gl-ib-badge{background:#ef4444;color:#fff;font-size:11px;font-weight:600;min-width:18px;height:18px;border-radius:9px;display:flex;align-items:center;justify-content:center;padding:0 5px;flex-shrink:0}
.gl-ib-empty{text-align:center;padding:48px 24px;color:#94a3b8}
.gl-ib-empty .ic{font-size:42px;margin-bottom:10px}
.gl-ib-msgs{flex:1;overflow-y:auto;padding:14px 16px;display:flex;flex-direction:column;gap:6px;background:#f8fafc}
.dark .gl-ib-msgs{background:#0f172a}
.gl-ib-msg{display:flex;flex-direction:column;max-width:80%}
.gl-ib-mine{align-self:flex-end;align-items:flex-end}
.gl-ib-other{align-self:flex-start;align-items:flex-start}
.gl-ib-bub{padding:8px 13px;border-radius:14px;font-size:14px;line-height:1.45;word-break:break-word}
.gl-ib-mine .gl-ib-bub{background:#00a884;color:#fff;border-bottom-right-radius:4px}
.gl-ib-other .gl-ib-bub{background:#fff;color:#0f172a;border:1px solid #e2e8f0;border-bottom-left-radius:4px}
.dark .gl-ib-other .gl-ib-bub{background:#1e293b;color:#e2e8f0;border-color:#334155}
.gl-ib-mtime{font-size:10px;color:#94a3b8;margin-top:2px}
.gl-ib-foot{display:flex;gap:8px;padding:12px 16px;border-top:1px solid #eef2f6;flex-shrink:0;align-items:flex-end}
.dark .gl-ib-foot{border-color:#334155}
.gl-ib-input{flex:1;border:1px solid #e2e8f0;border-radius:20px;padding:9px 14px;font-size:14px;font-family:inherit;outline:none;resize:none;max-height:90px;line-height:1.4;box-sizing:border-box}
.gl-ib-input:focus{border-color:#00a884}
.dark .gl-ib-input{background:#0f172a;border-color:#334155;color:#e2e8f0}
.gl-ib-send{background:#00a884;color:#fff;border:none;width:40px;height:40px;border-radius:50%;font-size:16px;cursor:pointer;flex-shrink:0;display:flex;align-items:center;justify-content:center}
.gl-ib-send:disabled{opacity:.5;cursor:not-allowed}
@keyframes glIbFade{from{opacity:0}to{opacity:1}}
@keyframes glIbUp{from{transform:translateY(20px);opacity:0}to{transform:translateY(0);opacity:1}}
@media(max-width:480px){.gl-inbox{max-width:100%;height:100%;max-height:100%;border-radius:0}.gl-inbox-ov{padding:0}}
`;
document.head.appendChild(sty);

function esc(s){return (window.H&&H.esc)?H.esc(s):String(s==null?'':s).replace(/[&<>"']/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];});}
function ago(t){return (window.H&&H.ago)?H.ago(t):'';}
function toastErr(m){if(window.Toast&&Toast.error)Toast.error(m);else alert(m);}

var ov=null, viewPoll=null, curRoom=0, lastId=0;

function close(){
 if(viewPoll){clearInterval(viewPoll);viewPoll=null;}
 if(ov){ov.remove();ov=null;}
 curRoom=0;
}

function shell(){
 ov=document.createElement('div');
 ov.className='gl-inbox-ov';
 ov.innerHTML=
  '<div class="gl-inbox">'+
   '<div class="gl-ib-head">'+
    '<button class="gl-ib-back" id="gl-ib-back">&#8592;</button>'+
    '<div class="gl-ib-title" id="gl-ib-title">Nachrichten<div class="gl-ib-sub" id="gl-ib-sub"></div></div>'+
    '<button class="gl-ib-close" id="gl-ib-close">&times;</button>'+
   '</div>'+
   '<div class="gl-ib-body" id="gl-ib-body"><div class="gl-ib-empty">Lade...</div></div>'+
  '</div>';
 document.body.appendChild(ov);
 ov.addEventListener('click',function(e){if(e.target===ov)close();});
 document.getElementById('gl-ib-close').onclick=close;
 document.getElementById('gl-ib-back').onclick=backToList;
}

/* Chat-Layout abbauen, Body wiederherstellen, dann Liste rendern */
function backToList(){
 curRoom=0;
 if(viewPoll){clearInterval(viewPoll);viewPoll=null;}
 var inbox=document.querySelector('.gl-inbox');
 if(!inbox)return;
 var m=document.getElementById('gl-ib-msgs');if(m)m.remove();
 var f=inbox.querySelector('.gl-ib-foot');if(f)f.remove();
 if(!document.getElementById('gl-ib-body')){
  inbox.insertAdjacentHTML('beforeend','<div class="gl-ib-body" id="gl-ib-body"></div>');
 }
 renderList();
}

/* ─── Inbox-Liste ─── */
async function renderList(){
 document.getElementById('gl-ib-back').style.display='none';
 document.getElementById('gl-ib-title').firstChild.textContent='Nachrichten';
 document.getElementById('gl-ib-sub').textContent='';
 var body=document.getElementById('gl-ib-body');
 body.className='gl-ib-body';
 body.innerHTML='<div class="gl-ib-empty">Lade...</div>';
 var data=await API.get('/chat-rooms');
 if(!body.isConnected)return;
 var rooms=(data&&data.rooms)||[];
 if(!rooms.length){
  body.innerHTML='<div class="gl-ib-empty"><div class="ic">&#128172;</div>Noch keine Nachrichten.<br>Schreib einem Mitglied im Feed.</div>';
  return;
 }
 body.innerHTML=rooms.map(function(r){
  var isDm=r.type==='dm';
  var name=isDm?((r.partner&&r.partner.name)||'Chat'):((r.emoji||'\uD83D\uDC65')+' '+(r.name||''));
  var avUrl=isDm&&r.partner&&r.partner.avatar?r.partner.avatar:null;
  var ini=isDm?((((r.partner&&r.partner.name)||'?')[0]||'?').toUpperCase()):(r.emoji||'\uD83D\uDC65');
  var av=avUrl?'<img src="'+esc(avUrl)+'">':esc(ini);
  var prev=r.last_message?esc(r.last_message):'Noch keine Nachrichten';
  var time=r.last_message_at?ago(r.last_message_at):'';
  var badge=r.unread>0?'<span class="gl-ib-badge">'+r.unread+'</span>':'';
  return '<div class="gl-ib-item" data-room="'+r.id+'" data-name="'+esc(name)+'" data-av="'+esc(avUrl||'')+'">'+
   '<div class="gl-ib-av">'+av+'</div>'+
   '<div class="gl-ib-meta">'+
    '<div class="gl-ib-row1"><span class="gl-ib-name">'+esc(name)+'</span><span class="gl-ib-time">'+time+'</span></div>'+
    '<div class="gl-ib-row2"><span class="gl-ib-prev">'+prev+'</span>'+badge+'</div>'+
   '</div></div>';
 }).join('');
 body.querySelectorAll('.gl-ib-item').forEach(function(it){
  it.addEventListener('click',function(){
   openRoom(parseInt(it.dataset.room),it.dataset.name,it.dataset.av||null);
  });
 });
}

/* ─── Chat-Verlauf ─── */
async function openRoom(roomId,name,avatar){
 curRoom=roomId;
 document.getElementById('gl-ib-back').style.display='block';
 document.getElementById('gl-ib-title').firstChild.textContent=name||'Chat';
 document.getElementById('gl-ib-sub').textContent='';
 var inbox=document.querySelector('.gl-inbox');
 // Body durch Chat-Layout ersetzen
 var oldBody=document.getElementById('gl-ib-body');
 if(oldBody)oldBody.remove();
 if(!document.getElementById('gl-ib-msgs')){
  inbox.insertAdjacentHTML('beforeend',
   '<div class="gl-ib-msgs" id="gl-ib-msgs"><div class="gl-ib-empty">Lade...</div></div>'+
   '<div class="gl-ib-foot">'+
    '<textarea class="gl-ib-input" id="gl-ib-input" rows="1" placeholder="Nachricht..."></textarea>'+
    '<button class="gl-ib-send" id="gl-ib-send">&#10148;</button>'+
   '</div>');
 }
 var data=await API.get('/chat-rooms/'+roomId+'/messages');
 if(curRoom!==roomId)return;
 var msgs=(data&&data.messages)||[];
 lastId=msgs.length?msgs[msgs.length-1].id:0;
 renderMsgs(msgs);
 API.post('/chat-rooms/'+roomId+'/read').catch(function(){});

 var input=document.getElementById('gl-ib-input');
 var sendBtn=document.getElementById('gl-ib-send');
 var sending=false;
 input.addEventListener('input',function(){input.style.height='auto';input.style.height=Math.min(input.scrollHeight,90)+'px';});
 input.addEventListener('keydown',function(e){if(e.key==='Enter'&&!e.shiftKey){e.preventDefault();doSend();}});
 sendBtn.onclick=doSend;
 setTimeout(function(){input.focus();},80);

 async function doSend(){
  if(sending)return;
  var txt=input.value.trim();
  if(!txt)return;
  if(txt.length>2000){toastErr('Max 2000 Zeichen.');return;}
  sending=true;sendBtn.disabled=true;
  input.value='';input.style.height='auto';
  appendMsg({content:txt,is_mine:true,created_at:new Date().toISOString()});
  try{
   var res=await API.post('/chat-rooms/'+roomId+'/messages',{content:txt});
   if(res&&res.message&&res.message.id)lastId=Math.max(lastId,res.message.id);
  }catch(e){toastErr('Senden fehlgeschlagen.');}
  sending=false;sendBtn.disabled=false;input.focus();
 }

 if(viewPoll)clearInterval(viewPoll);
 viewPoll=setInterval(async function(){
  if(curRoom!==roomId){clearInterval(viewPoll);viewPoll=null;return;}
  var fresh=await API.get('/chat-rooms/'+roomId+'/messages?limit=20');
  var fm=(fresh&&fresh.messages)||[];
  var neu=fm.filter(function(m){return m.id>lastId;});
  if(neu.length){
   neu.forEach(appendMsg);
   lastId=neu[neu.length-1].id;
   API.post('/chat-rooms/'+roomId+'/read').catch(function(){});
  }
 },3000);
}

function renderMsgs(msgs){
 var el=document.getElementById('gl-ib-msgs');if(!el)return;
 if(!msgs.length){el.innerHTML='<div class="gl-ib-empty">Schreib die erste Nachricht.</div>';return;}
 el.innerHTML=msgs.map(msgHtml).join('');
 el.scrollTop=el.scrollHeight;
}
function appendMsg(m){
 var el=document.getElementById('gl-ib-msgs');if(!el)return;
 var emptyEl=el.querySelector('.gl-ib-empty');if(emptyEl)el.innerHTML='';
 el.insertAdjacentHTML('beforeend',msgHtml(m));
 el.scrollTop=el.scrollHeight;
}
function msgHtml(m){
 if(m.message_type==='system')return '<div class="gl-ib-mtime" style="text-align:center;width:100%;font-style:italic">'+esc(m.content||'')+'</div>';
 var cls=m.is_mine?'gl-ib-mine':'gl-ib-other';
 var t=m.created_at?new Date(m.created_at).toLocaleTimeString('de-DE',{hour:'2-digit',minute:'2-digit'}):'';
 return '<div class="gl-ib-msg '+cls+'"><div class="gl-ib-bub">'+esc(m.content||'')+'</div><div class="gl-ib-mtime">'+t+'</div></div>';
}

/* ─── Oeffentliche Open-Funktion ─── */
window.glOpenDmInbox=function(){
 if(ov){close();return;}
 shell();
 renderList();
};

/* ─── Sidebar-Link "/messages" abfangen → Popup statt Navigation ─── */
document.addEventListener('click',function(e){
 var a=e.target.closest('a[href="/messages"], a[href$="/messages"]');
 if(!a)return;
 // nur den Member-Nav-Link, nicht interne Chat-Buttons
 e.preventDefault();
 e.stopImmediatePropagation();
 window.glOpenDmInbox();
},true);

/* ─── Neue-DM-Erkennung: dezenter Toast bei steigendem Unread ─── */
var _lastUnread=null;
setInterval(async function(){
 if(!State.token)return;
 try{
  var d=await API.get('/chat-rooms/unread-count');
  var c=(d&&d.unread)||0;
  if(_lastUnread!==null&&c>_lastUnread&&!ov){
   if(window.Toast&&Toast.info)Toast.info('\uD83D\uDCAC Neue Nachricht');
  }
  _lastUnread=c;
 }catch(e){}
},20000);
})();
