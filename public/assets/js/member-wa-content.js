/**
 * member-wa-content.js v1.3 — WhatsApp Desktop Right Panel
 * v1.3: Better feed cards, text collapse, edit/delete own posts, comments
 */
(function(){
var WaContent={},_sending=false,_ctx=null;

WaContent.open=function(item){
 var ct=document.getElementById('wa-ct');if(!ct||!item)return;
 hideWelcome();_ctx=item;
 if(item.type==='community') openCommunityFeed(ct,item);
 else if(item.type==='channel'||item.type==='room') openChat(ct,item);
 else if(item.type==='coach') WaContent.openCoach(item.msg);
 else if(item.type==='space') openSpace(ct,item);
 else if(item.type==='course') openCourse(ct,item);
};
WaContent.openCoach=function(msg){
 var ct=document.getElementById('wa-ct');if(!ct)return;
 hideWelcome();_ctx={type:'coach'};
 ct.innerHTML=panelHead('&#129302;',null,(State.branding||{}).agent_name||'KI-Coach','Online','linear-gradient(135deg,#00a884,#005c4b)')+
  '<div class="wa-ct-body" id="wa-msgs"></div>'+inputBar('Nachricht eingeben...');
 bindInput();loadCoachHistory().then(function(){if(msg)sendCoach(msg);});
};

function panelHead(ico,avatar,name,sub,bg){
 var s=bg?'background:'+bg+';color:#fff':'';
 var c=avatar?'<img src="'+H.esc(avatar)+'" style="width:40px;height:40px;border-radius:50%;object-fit:cover">':ico;
 return '<div class="wa-ct-head">'+backBtn()+'<div class="wa-ct-head-av" style="'+s+'">'+c+'</div><div class="wa-ct-head-info"><div class="wa-ct-head-name">'+H.esc(name)+'</div><div class="wa-ct-head-sub">'+H.esc(sub||'')+'</div></div></div>';
}
function inputBar(ph){return '<div class="wa-ct-foot"><input id="wa-input" placeholder="'+(ph||'Nachricht...')+'" autocomplete="off"><button class="wa-send" id="wa-send-btn">&#10148;</button></div>';}
function backBtn(){return '<button class="wa-back" id="wa-back-btn">&#8592;</button>';}
function hideWelcome(){var w=document.getElementById('wa-welcome');if(w)w.style.display='none';}

/* === COMMUNITY FEED === */
function openCommunityFeed(ct,item){
 var c=item.raw,col=c.primary_color||'#00a884';
 var av=c.logo_url?'<img src="'+H.esc(c.logo_url)+'" style="width:40px;height:40px;border-radius:14px;object-fit:cover">':'<span style="color:'+col+';font-weight:700;font-size:18px">'+(c.name||'?')[0].toUpperCase()+'</span>';
 ct.innerHTML='<div class="wa-ct-head">'+backBtn()+'<div class="wa-ct-head-av" style="border-radius:14px;background:'+col+'18">'+av+'</div><div class="wa-ct-head-info"><div class="wa-ct-head-name">'+H.esc(c.name)+'</div><div class="wa-ct-head-sub">'+(c.member_count||0)+' Mitglieder</div></div></div>'+
  '<div class="wa-ct-body" id="wa-msgs" style="padding:0"><div class="wa-empty">Lade Feed...</div></div>'+
  inputBar('Schreib etwas in '+H.esc(c.name)+'...');
 bindInput();loadCommunityFeed(c);
}

async function loadCommunityFeed(com){
 var box=document.getElementById('wa-msgs');if(!box)return;
 try{
  var r=await API.get('/feed?limit=30');var posts=r?.posts||[];
  if(!posts.length){box.innerHTML='<div style="text-align:center;padding:60px 20px"><div style="font-size:48px;margin-bottom:12px">&#128075;</div><div style="font-size:16px;font-weight:600">Willkommen!</div><div style="font-size:13px;opacity:.5;margin-top:4px">Schreib den ersten Beitrag.</div></div>';return;}
  box.innerHTML='';var uid=State.user?.id;
  posts.forEach(function(p){box.appendChild(buildFeedCard(p,uid));});
 }catch(e){box.innerHTML='<div class="wa-empty">Fehler beim Laden</div>';}
}

function buildFeedCard(p,uid){
 var isOwn=p.user_id==uid;
 var text=p.content||'';
 var collapsed=text.length>200;
 var displayText=collapsed?text.substring(0,200)+'...':text;
 var card=document.createElement('div');
 card.className='wa-fc';
 card.dataset.pid=p.id;
 card.innerHTML=
  '<div class="wa-fc-head">'+
   '<div class="wa-fc-av">'+(p.avatar_url?'<img src="'+H.esc(p.avatar_url)+'">':H.initials(p))+'</div>'+
   '<div class="wa-fc-meta"><div class="wa-fc-name">'+H.esc(H.fullName(p))+'</div><div class="wa-fc-time">'+H.ago(p.created_at)+'</div></div>'+
   (isOwn?'<button class="wa-fc-menu" data-pid="'+p.id+'">&#8942;</button>':'')+
  '</div>'+
  '<div class="wa-fc-text" data-full="'+H.esc(text)+'">'+H.esc(displayText).replace(/\n/g,'<br>')+'</div>'+
  (collapsed?'<button class="wa-fc-more" data-pid="'+p.id+'">Mehr anzeigen</button>':'')+
  (p.image_url?'<img class="wa-fc-img" src="'+H.esc(p.image_url)+'">':'')+
  '<div class="wa-fc-bar">'+
   '<button class="wa-fc-btn wa-like-btn" data-pid="'+p.id+'"><span style="color:#e74c3c">&#9829;</span> '+(p.likes_count||0)+'</button>'+
   '<button class="wa-fc-btn wa-cmt-btn" data-pid="'+p.id+'">&#128172; '+(p.comments_count||0)+'</button>'+
   '<button class="wa-fc-btn">&#8599; Teilen</button>'+
  '</div>'+
  '<div class="wa-fc-comments" id="cmt-'+p.id+'" style="display:none"></div>';
 // More button
 var moreBtn=card.querySelector('.wa-fc-more');
 if(moreBtn)moreBtn.addEventListener('click',function(){
  var tx=card.querySelector('.wa-fc-text');
  tx.innerHTML=H.esc(tx.dataset.full).replace(/\n/g,'<br>');
  moreBtn.remove();
 });
 // Like
 card.querySelector('.wa-like-btn')?.addEventListener('click',async function(btn){
  await API.post('/posts/'+p.id+'/like');
  var el=card.querySelector('.wa-like-btn');
  var cnt=(p.likes_count||0)+1;p.likes_count=cnt;
  el.innerHTML='<span style="color:#e74c3c">&#9829;</span> '+cnt;
 });
 // Comments toggle
 card.querySelector('.wa-cmt-btn')?.addEventListener('click',function(){toggleComments(p.id);});
 // 3-dot menu
 if(isOwn){
  card.querySelector('.wa-fc-menu')?.addEventListener('click',function(e){
   e.stopPropagation();showPostMenu(p,card);
  });
 }
 return card;
}

function showPostMenu(p,card){
 var old=document.querySelector('.wa-fc-dropdown');if(old)old.remove();
 var dd=document.createElement('div');dd.className='wa-fc-dropdown';
 dd.innerHTML='<button data-act="edit">&#9998; Bearbeiten</button><button data-act="delete" style="color:#e74c3c">&#128465; L&ouml;schen</button>';
 card.querySelector('.wa-fc-head').appendChild(dd);
 dd.querySelector('[data-act="edit"]').addEventListener('click',function(){
  dd.remove();editPost(p,card);
 });
 dd.querySelector('[data-act="delete"]').addEventListener('click',async function(){
  dd.remove();
  if(!confirm('Post wirklich l\u00f6schen?'))return;
  await API.del('/posts/'+p.id);card.remove();Toast.success('Gel\u00f6scht');
 });
 setTimeout(function(){document.addEventListener('click',function rm(){dd.remove();document.removeEventListener('click',rm);},{once:true});},10);
}

function editPost(p,card){
 var tx=card.querySelector('.wa-fc-text');
 var orig=p.content||'';
 tx.innerHTML='<textarea class="wa-fc-edit" style="width:100%;min-height:60px;border:1px solid #00a884;border-radius:8px;padding:8px;font-size:14px;resize:vertical;outline:none;font-family:inherit">'+H.esc(orig)+'</textarea><div style="display:flex;gap:6px;margin-top:6px"><button class="wa-fc-save" style="background:#00a884;color:#fff;border:none;padding:6px 16px;border-radius:16px;font-size:13px;cursor:pointer">Speichern</button><button class="wa-fc-cancel" style="background:none;border:1px solid #ddd;padding:6px 16px;border-radius:16px;font-size:13px;cursor:pointer">Abbrechen</button></div>';
 tx.querySelector('.wa-fc-cancel').addEventListener('click',function(){
  tx.innerHTML=H.esc(orig).replace(/\n/g,'<br>');
 });
 tx.querySelector('.wa-fc-save').addEventListener('click',async function(){
  var val=tx.querySelector('textarea').value.trim();if(!val)return;
  await API.patch('/posts/'+p.id,{content:val});
  p.content=val;
  tx.innerHTML=H.esc(val).replace(/\n/g,'<br>');
  Toast.success('Gespeichert');
 });
}

async function toggleComments(pid){
 var box=document.getElementById('cmt-'+pid);if(!box)return;
 if(box.style.display!=='none'){box.style.display='none';return;}
 box.style.display='block';box.innerHTML='<div style="padding:8px;opacity:.5;font-size:13px">Lade...</div>';
 try{
  var r=await API.get('/posts/'+pid+'/comments');var cmts=r?.comments||[];
  var uid=State.user?.id;
  box.innerHTML='<div class="wa-fc-cmt-list">'+
   (cmts.length?cmts.map(function(c){return '<div class="wa-fc-cmt"><span class="wa-fc-cmt-name">'+H.esc(c.first_name||c.name||'Anonym')+'</span> '+H.esc(c.content)+'<span class="wa-fc-cmt-time">'+H.ago(c.created_at)+'</span></div>';}).join(''):'<div style="padding:8px;opacity:.4;font-size:13px">Noch keine Kommentare</div>')+
   '</div><div class="wa-fc-cmt-input"><input placeholder="Kommentar..." id="cmt-in-'+pid+'"><button data-pid="'+pid+'">&#10148;</button></div>';
  box.querySelector('button[data-pid]').addEventListener('click',async function(){
   var inp=document.getElementById('cmt-in-'+pid);if(!inp)return;
   var val=inp.value.trim();if(!val)return;inp.value='';
   await API.post('/posts/'+pid+'/comments',{content:val});
   toggleComments(pid);toggleComments(pid);
  });
 }catch(e){box.innerHTML='<div style="padding:8px;color:#e74c3c;font-size:13px">Fehler</div>';}
}

/* === CHAT === */
function openChat(ct,item){
 ct.innerHTML=panelHead(item.ico,item.avatar,item.name,item.type==='room'?'Gruppe':'Online')+
  '<div class="wa-ct-body" id="wa-msgs"><div class="wa-empty">Lade...</div></div>'+inputBar('Nachricht...');
 bindInput();loadChatMessages(item);
}
async function loadChatMessages(item){
 var msgs=document.getElementById('wa-msgs');if(!msgs)return;
 var raw=item.raw;if(!raw){msgs.innerHTML='<div class="wa-empty">Keine Daten</div>';return;}
 try{
  var ep=item.type==='room'?'/chat-rooms/'+raw.id+'/messages':'/hub/channels/'+raw.id+'/messages';
  var r=await API.get(ep);var items=r?.messages||[];
  if(!items.length){msgs.innerHTML='<div class="wa-empty">Schreib die erste Nachricht!</div>';return;}
  msgs.innerHTML='';var uid=State.user?.id;
  items.forEach(function(m){
   var dir=(m.user_id==uid||m.sender_id==uid)?'out':'in';
   var s=dir==='in'&&m.sender_name?'<div style="font-size:11px;color:#00a884;font-weight:600;margin-bottom:2px">'+H.esc(m.sender_name)+'</div>':'';
   var el=document.createElement('div');el.className='wa-msg wa-msg-'+dir;
   el.innerHTML=s+H.esc(m.content||m.message||'').replace(/\n/g,'<br>')+'<div class="wa-msg-time">'+(m.created_at?H.ago(m.created_at):'')+'</div>';
   msgs.appendChild(el);
  });scrollBottom();
 }catch(e){msgs.innerHTML='<div class="wa-empty">Fehler</div>';}
}

/* === SPACE / COURSE === */
function openSpace(ct,item){ct.innerHTML=panelHead(item.ico,null,item.name,item.raw?.description||'Space')+'<div class="wa-ct-body" id="wa-msgs"><div class="wa-empty">Lade...</div></div>'+inputBar();bindInput();loadSpacePosts(item.raw);}
async function loadSpacePosts(space){var m=document.getElementById('wa-msgs');if(!m)return;try{var r=await API.get('/spaces/'+space.id+'/posts?limit=30');var p=r?.posts||[];if(!p.length){m.innerHTML='<div class="wa-empty">Noch keine Beitr&auml;ge</div>';return;}m.innerHTML='';var uid=State.user?.id;p.forEach(function(x){var d=x.user_id==uid?'out':'in';var el=document.createElement('div');el.className='wa-msg wa-msg-'+d;el.innerHTML=(d==='in'?'<div style="font-size:11px;color:#00a884;font-weight:600">'+H.esc(H.fullName(x))+'</div>':'')+H.esc(x.content||'').replace(/\n/g,'<br>')+'<div class="wa-msg-time">'+H.ago(x.created_at)+'</div>';m.appendChild(el);});scrollBottom();}catch(e){m.innerHTML='<div class="wa-empty">Fehler</div>';}}
function openCourse(ct,item){var c=item.raw;ct.innerHTML=panelHead(item.ico,c?.thumbnail_url,item.name,(c?.video_count||0)+' Videos')+'<div class="wa-ct-body" id="wa-msgs"><div class="wa-empty">Lade...</div></div>';bindBack();API.get('/courses/'+c.id).then(function(r){var l=r?.lessons||r?.videos||[];var m=document.getElementById('wa-msgs');if(!m)return;if(!l.length){m.innerHTML='<div style="text-align:center;padding:30px"><a href="/courses/'+c.id+'" data-link style="color:#00a884;font-weight:600">Kurs &ouml;ffnen</a></div>';return;}m.innerHTML='<div style="padding:8px">'+l.map(function(x,i){var d=x.completed||x.watched;return '<div style="display:flex;align-items:center;gap:12px;padding:10px;border-radius:10px;margin-bottom:4px;background:'+(d?'rgba(0,168,132,.06)':'#f0f2f5')+';cursor:pointer" onclick="Router.navigate(\'/courses/'+c.id+'\')"><div style="width:32px;height:32px;border-radius:50%;background:'+(d?'#00a884':'#dfe5e7')+';color:'+(d?'#fff':'#54656f')+';display:flex;align-items:center;justify-content:center;font-size:14px">'+(d?'&#10003;':(i+1))+'</div><div style="flex:1"><div style="font-weight:600;font-size:14px">'+H.esc(x.title||'Lektion '+(i+1))+'</div></div></div>';}).join('')+'</div>';}).catch(function(){});}

/* === COACH === */
async function loadCoachHistory(){var m=document.getElementById('wa-msgs');if(!m)return;try{var r=await API.get('/chat/history');var items=r?.messages||[];if(!items.length){m.innerHTML='<div style="text-align:center;padding:40px;opacity:.4"><div style="font-size:48px;margin-bottom:8px">&#129302;</div><div>Starte eine Unterhaltung!</div></div>';return;}m.innerHTML='';items.forEach(function(x){appendMsg(x.content,x.role==='user'?'out':'in',false);});scrollBottom();}catch(e){m.innerHTML='<div class="wa-empty">Fehler</div>';}}

/* === SEND === */
function bindInput(){bindBack();var i=document.getElementById('wa-input'),b=document.getElementById('wa-send-btn');if(i){i.addEventListener('keydown',function(e){if(e.key==='Enter'&&!e.shiftKey){e.preventDefault();doSend();}});setTimeout(function(){i.focus();},100);}if(b)b.addEventListener('click',doSend);}
function bindBack(){document.getElementById('wa-back-btn')?.addEventListener('click',function(){document.getElementById('wa-shell')?.classList.remove('wa-show-ct');});}
function doSend(){var i=document.getElementById('wa-input');if(!i)return;var m=i.value.trim();if(!m||_sending)return;i.value='';if(!_ctx||_ctx.type==='coach')sendCoach(m);else if(_ctx.type==='room')sendRoom(m);else if(_ctx.type==='channel')sendChannel(m);else if(_ctx.type==='space')sendSpacePost(m);else if(_ctx.type==='community')sendFeedPost(m);else sendCoach(m);}
async function sendCoach(m){if(_sending)return;_sending=true;appendMsg(m,'out');appendTyping();try{var r=await API.post('/chat/message',{message:m,agent_type:'coach'});removeTyping();appendMsg(r?.response||'Keine Antwort.','in');}catch(e){removeTyping();appendMsg('Fehler.','in');}_sending=false;focusInput();}
async function sendRoom(m){if(_sending)return;_sending=true;appendMsg(m,'out');try{await API.post('/chat-rooms/'+_ctx.raw.id+'/messages',{message:m});}catch(e){}_sending=false;focusInput();}
async function sendChannel(m){if(_sending)return;_sending=true;appendMsg(m,'out');try{await API.post('/hub/channels/'+_ctx.raw.id+'/messages',{content:m});}catch(e){}_sending=false;focusInput();}
async function sendSpacePost(m){if(_sending)return;_sending=true;appendMsg(m,'out');try{await API.post('/spaces/'+_ctx.raw.id+'/posts',{content:m});}catch(e){}_sending=false;focusInput();}
async function sendFeedPost(m){if(_sending)return;_sending=true;try{await API.post('/posts',{content:m});Toast.success('Gepostet!');loadCommunityFeed(_ctx.raw);}catch(e){Toast.error('Fehler');}_sending=false;focusInput();}
function focusInput(){var i=document.getElementById('wa-input');if(i)i.focus();}

function appendMsg(t,d,s){var m=document.getElementById('wa-msgs');if(!m)return;var e=m.querySelector('.wa-empty');if(e)e.remove();var el=document.createElement('div');el.className='wa-msg wa-msg-'+d;el.innerHTML=H.esc(t).replace(/\n/g,'<br>')+'<div class="wa-msg-time">gerade eben</div>';m.appendChild(el);if(s!==false)scrollBottom();}
function appendTyping(){var m=document.getElementById('wa-msgs');if(!m)return;var e=document.createElement('div');e.className='wa-msg wa-msg-in wa-typing';e.innerHTML='<div style="display:flex;gap:4px;padding:4px"><span style="width:8px;height:8px;border-radius:50%;background:currentColor;opacity:.4;animation:wa-dot .6s infinite alternate"></span><span style="width:8px;height:8px;border-radius:50%;background:currentColor;opacity:.4;animation:wa-dot .6s .2s infinite alternate"></span><span style="width:8px;height:8px;border-radius:50%;background:currentColor;opacity:.4;animation:wa-dot .6s .4s infinite alternate"></span></div>';m.appendChild(e);scrollBottom();if(!document.getElementById('wa-dot-css')){var s=document.createElement('style');s.id='wa-dot-css';s.textContent='@keyframes wa-dot{from{opacity:.3}to{opacity:.8;transform:translateY(-4px)}}';document.head.appendChild(s);}}
function removeTyping(){var m=document.getElementById('wa-msgs');if(m){var t=m.querySelector('.wa-typing');if(t)t.remove();}}
function scrollBottom(){var m=document.getElementById('wa-msgs');if(m)requestAnimationFrame(function(){m.scrollTop=m.scrollHeight;});}

window.WaContent=WaContent;
})();
