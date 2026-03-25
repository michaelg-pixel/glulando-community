/**
 * member-wa-content.js v1.2 — WhatsApp Desktop Right Panel
 * v1.2: Community feed in WhatsApp-style card design
 */
(function(){
var WaContent={};
var _sending=false,_ctx=null;

WaContent.open=function(item){
 var ct=document.getElementById('wa-ct');if(!ct||!item)return;
 hideWelcome();_ctx=item;
 if(item.type==='community') openCommunityFeed(ct,item);
 else if(item.type==='channel'||item.type==='room') openChat(ct,item);
 else if(item.type==='coach') WaContent.openCoach(item.msg);
 else if(item.type==='space') openSpace(ct,item);
 else if(item.type==='feed') openFeedPost(ct,item);
 else if(item.type==='course') openCourse(ct,item);
};

WaContent.openCoach=function(msg){
 var ct=document.getElementById('wa-ct');if(!ct)return;
 hideWelcome();_ctx={type:'coach'};
 ct.innerHTML=panelHead('&#129302;',null,(State.branding||{}).agent_name||'KI-Coach','Online','linear-gradient(135deg,#00a884,#005c4b)')+
  '<div class="wa-ct-body" id="wa-msgs"></div>'+inputBar();
 bindInput();
 loadCoachHistory().then(function(){if(msg)sendCoach(msg);});
};

function panelHead(ico,avatar,name,sub,bg){
 var avStyle=bg?'background:'+bg+';color:#fff':'';
 var avContent=avatar?'<img src="'+H.esc(avatar)+'" style="width:40px;height:40px;border-radius:50%;object-fit:cover">':ico;
 return '<div class="wa-ct-head">'+backBtn()+
  '<div class="wa-ct-head-av" style="'+avStyle+'">'+avContent+'</div>'+
  '<div class="wa-ct-head-info"><div class="wa-ct-head-name">'+H.esc(name)+'</div>'+
  '<div class="wa-ct-head-sub">'+H.esc(sub||'')+'</div></div></div>';
}
function inputBar(){
 return '<div class="wa-ct-foot"><input id="wa-input" placeholder="Nachricht eingeben..." autocomplete="off">'+
  '<button class="wa-send" id="wa-send-btn">&#10148;</button></div>';
}
function backBtn(){
 return '<button class="wa-back" id="wa-back-btn" title="Zur\u00fcck">&#8592;</button>';
}
function hideWelcome(){var w=document.getElementById('wa-welcome');if(w)w.style.display='none';}

/* === COMMUNITY FEED === */
function openCommunityFeed(ct,item){
 var c=item.raw;
 var col=c.primary_color||'#00a884';
 var avBg='background:'+col+'18';
 var avContent=c.logo_url?'<img src="'+H.esc(c.logo_url)+'" style="width:40px;height:40px;border-radius:14px;object-fit:cover">':'<span style="color:'+col+';font-weight:700;font-size:18px">'+(c.name||'?').charAt(0).toUpperCase()+'</span>';

 ct.innerHTML='<div class="wa-ct-head">'+backBtn()+
  '<div class="wa-ct-head-av" style="border-radius:14px;'+avBg+'">'+avContent+'</div>'+
  '<div class="wa-ct-head-info"><div class="wa-ct-head-name">'+H.esc(c.name)+'</div>'+
  '<div class="wa-ct-head-sub">'+(c.member_count||0)+' Mitglieder</div></div>'+
  '<button id="wa-feed-search" style="background:none;border:none;cursor:pointer;opacity:.5;padding:6px"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="width:18px;height:18px"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg></button>'+
 '</div>'+
 '<div class="wa-ct-body" id="wa-msgs" style="padding:12px 16px"><div class="wa-empty">Lade Feed...</div></div>'+
 '<div class="wa-ct-foot"><input id="wa-input" placeholder="Schreib etwas in '+H.esc(c.name)+'..." autocomplete="off">'+
 '<button class="wa-send" id="wa-send-btn">&#10148;</button></div>';

 bindInput();
 loadCommunityFeed(c);
}

async function loadCommunityFeed(community){
 var msgs=document.getElementById('wa-msgs');if(!msgs)return;
 try{
  var r=await API.get('/feed?limit=30');
  var posts=r?.posts||[];
  if(!posts.length){
   msgs.innerHTML='<div style="text-align:center;padding:40px 20px"><div style="font-size:48px;margin-bottom:12px">&#128172;</div><div style="font-size:15px;font-weight:600;margin-bottom:4px">Willkommen in '+H.esc(community.name)+'!</div><div style="font-size:13px;opacity:.5">Noch keine Beitr&auml;ge. Schreib den ersten!</div></div>';
   return;
  }
  msgs.innerHTML='';
  var uid=State.user?.id;
  posts.forEach(function(p){
   var isOwn=p.user_id==uid;
   var ini=H.initials(p);
   var card=document.createElement('div');
   card.className='wa-feed-card';
   card.innerHTML=
    '<div class="wa-feed-head">'+
     '<div class="wa-feed-avatar">'+(p.avatar_url?'<img src="'+H.esc(p.avatar_url)+'">':ini)+'</div>'+
     '<div style="flex:1"><div class="wa-feed-author">'+H.esc(H.fullName(p))+'</div>'+
     '<div class="wa-feed-date">'+H.ago(p.created_at)+'</div></div>'+
    '</div>'+
    '<div class="wa-feed-text">'+H.esc(p.content||'').replace(/\n/g,'<br>')+'</div>'+
    (p.image_url?'<img src="'+H.esc(p.image_url)+'" style="width:100%;border-radius:8px;margin-bottom:8px">':'')+
    '<div class="wa-feed-actions">'+
     '<button class="wa-like-btn" data-pid="'+p.id+'">&#10084;&#65039; '+(p.likes_count||0)+'</button>'+
     '<button>&#128172; '+(p.comments_count||0)+'</button>'+
     '<button>&#8599;&#65039; Teilen</button>'+
    '</div>';
   msgs.appendChild(card);
  });
  /* Like handler */
  msgs.querySelectorAll('.wa-like-btn').forEach(function(btn){
   btn.addEventListener('click',async function(){
    await API.post('/posts/'+btn.dataset.pid+'/like');
    btn.style.color='#e74c3c';
   });
  });
 }catch(e){msgs.innerHTML='<div class="wa-empty">Fehler beim Laden</div>';}
}

/* === CHAT (Channel / Room) === */
function openChat(ct,item){
 var sub=item.type==='room'?(item.raw?.member_count||'')+' Mitglieder':'Online';
 ct.innerHTML=panelHead(item.ico,item.avatar,item.name,sub)+
  '<div class="wa-ct-body" id="wa-msgs"><div class="wa-empty">Lade Nachrichten...</div></div>'+inputBar();
 bindInput();
 loadChatMessages(item);
}

async function loadChatMessages(item){
 var msgs=document.getElementById('wa-msgs');if(!msgs)return;
 var raw=item.raw;if(!raw){msgs.innerHTML='<div class="wa-empty">Keine Daten</div>';return;}
 try{
  var endpoint=item.type==='room'?'/chat-rooms/'+raw.id+'/messages':'/hub/channels/'+raw.id+'/messages';
  var r=await API.get(endpoint);
  var items=r?.messages||[];
  if(!items.length){msgs.innerHTML='<div class="wa-empty">Noch keine Nachrichten. Schreib die erste!</div>';return;}
  msgs.innerHTML='';
  var uid=State.user?.id;
  items.forEach(function(m){
   var dir=(m.user_id==uid||m.sender_id==uid)?'out':'in';
   var sender=dir==='in'&&m.sender_name?'<div style="font-size:11px;color:#00a884;font-weight:600;margin-bottom:2px">'+H.esc(m.sender_name)+'</div>':'';
   var el=document.createElement('div');el.className='wa-msg wa-msg-'+dir;
   el.innerHTML=sender+H.esc(m.content||m.message||'').replace(/\n/g,'<br>')+'<div class="wa-msg-time">'+(m.created_at?H.ago(m.created_at):'')+'</div>';
   msgs.appendChild(el);
  });
  scrollBottom();
 }catch(e){msgs.innerHTML='<div class="wa-empty">Fehler beim Laden</div>';}
}

/* === SPACE === */
function openSpace(ct,item){
 ct.innerHTML=panelHead(item.ico,null,item.name,item.raw?.description||'Space')+
  '<div class="wa-ct-body" id="wa-msgs"><div class="wa-empty">Lade...</div></div>'+inputBar();
 bindInput();
 loadSpacePosts(item.raw);
}

async function loadSpacePosts(space){
 var msgs=document.getElementById('wa-msgs');if(!msgs)return;
 try{
  var r=await API.get('/spaces/'+space.id+'/posts?limit=30');
  var posts=r?.posts||[];
  if(!posts.length){msgs.innerHTML='<div class="wa-empty">Noch keine Beitr&auml;ge</div>';return;}
  msgs.innerHTML='';var uid=State.user?.id;
  posts.forEach(function(p){
   var dir=(p.user_id==uid)?'out':'in';
   var sender=dir==='in'?'<div style="font-size:11px;color:#00a884;font-weight:600;margin-bottom:2px">'+H.esc(H.fullName(p)||'Mitglied')+'</div>':'';
   var el=document.createElement('div');el.className='wa-msg wa-msg-'+dir;
   el.innerHTML=sender+H.esc(p.content||'').replace(/\n/g,'<br>')+'<div class="wa-msg-time">'+(p.created_at?H.ago(p.created_at):'')+'</div>';
   msgs.appendChild(el);
  });
  scrollBottom();
 }catch(e){msgs.innerHTML='<div class="wa-empty">Fehler</div>';}
}

/* === FEED POST === */
function openFeedPost(ct,item){
 var p=item.raw;
 ct.innerHTML=panelHead('&#128172;',null,item.name,H.ago(p?.created_at))+
  '<div class="wa-ct-body" id="wa-msgs"></div>';
 var msgs=document.getElementById('wa-msgs');if(!msgs)return;
 var card=document.createElement('div');card.className='wa-feed-card';
 card.innerHTML='<div class="wa-feed-head"><div class="wa-feed-avatar">'+H.initials(p)+'</div><div><div class="wa-feed-author">'+H.esc(item.name)+'</div><div class="wa-feed-date">'+H.ago(p.created_at)+'</div></div></div><div class="wa-feed-text">'+H.esc(p.content||'').replace(/\n/g,'<br>')+'</div>';
 msgs.appendChild(card);
 bindBack();
}

/* === COURSE === */
function openCourse(ct,item){
 var c=item.raw;var pct=c?.progress_pct||0;
 ct.innerHTML=panelHead(item.ico,c?.thumbnail_url,item.name,(c?.video_count||0)+' Videos'+(pct?' - '+pct+'%':''))+
  '<div class="wa-ct-body" id="wa-msgs"><div class="wa-empty">Lade...</div></div>';
 bindBack();
 loadCourseLessons(c);
}

async function loadCourseLessons(course){
 var msgs=document.getElementById('wa-msgs');if(!msgs)return;
 try{
  var r=await API.get('/courses/'+course.id);
  var lessons=r?.lessons||r?.videos||[];
  if(!lessons.length){
   msgs.innerHTML='<div style="text-align:center;padding:30px"><a href="/courses/'+course.id+'" data-link style="color:#00a884;font-weight:600;font-size:15px;text-decoration:none">&#9654; Kurs &ouml;ffnen</a></div>';
   return;
  }
  msgs.innerHTML='<div style="padding:8px">'+lessons.map(function(l,i){
   var done=l.completed||l.watched;
   return '<div style="display:flex;align-items:center;gap:12px;padding:10px;border-radius:10px;margin-bottom:4px;background:'+(done?'rgba(0,168,132,.06)':'#f0f2f5')+';cursor:pointer" onclick="Router.navigate(\'/courses/'+course.id+'\')">'+
    '<div style="width:32px;height:32px;border-radius:50%;background:'+(done?'#00a884':'#dfe5e7')+';color:'+(done?'#fff':'#54656f')+';display:flex;align-items:center;justify-content:center;font-size:14px;flex-shrink:0">'+(done?'&#10003;':(i+1))+'</div>'+
    '<div style="flex:1;min-width:0"><div style="font-weight:600;font-size:14px">'+H.esc(l.title||'Lektion '+(i+1))+'</div>'+(l.duration?'<div style="font-size:12px;opacity:.5">'+l.duration+'</div>':'')+'</div></div>';
  }).join('')+'</div>';
 }catch(e){
  msgs.innerHTML='<div style="text-align:center;padding:30px"><a href="/courses/'+course.id+'" data-link style="color:#00a884;font-weight:600">&#9654; Kurs &ouml;ffnen</a></div>';
 }
}

/* === COACH === */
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
 }catch(e){msgs.innerHTML='<div class="wa-empty">Fehler</div>';}
}

/* === SEND === */
function bindInput(){
 bindBack();
 var input=document.getElementById('wa-input');
 var btn=document.getElementById('wa-send-btn');
 if(input){
  input.addEventListener('keydown',function(e){if(e.key==='Enter'&&!e.shiftKey){e.preventDefault();doSend();}});
  setTimeout(function(){input.focus();},100);
 }
 if(btn)btn.addEventListener('click',doSend);
}
function bindBack(){
 document.getElementById('wa-back-btn')?.addEventListener('click',function(){
  document.getElementById('wa-shell')?.classList.remove('wa-show-ct');
 });
}

function doSend(){
 var input=document.getElementById('wa-input');if(!input)return;
 var msg=input.value.trim();if(!msg||_sending)return;
 input.value='';
 if(!_ctx||_ctx.type==='coach')sendCoach(msg);
 else if(_ctx.type==='room')sendRoom(msg);
 else if(_ctx.type==='channel')sendChannel(msg);
 else if(_ctx.type==='space')sendSpacePost(msg);
 else if(_ctx.type==='community')sendFeedPost(msg);
 else sendCoach(msg);
}

async function sendCoach(msg){
 if(_sending)return;_sending=true;
 appendMsg(msg,'out');appendTyping();
 try{
  var res=await API.post('/chat/message',{message:msg,agent_type:'coach'});
  removeTyping();appendMsg(res?.response||'Keine Antwort.','in');
 }catch(e){removeTyping();appendMsg('Verbindungsfehler.','in');}
 _sending=false;focusInput();
}
async function sendRoom(msg){
 if(_sending)return;_sending=true;appendMsg(msg,'out');
 try{await API.post('/chat-rooms/'+_ctx.raw.id+'/messages',{message:msg});}catch(e){appendMsg('Fehler.','in');}
 _sending=false;focusInput();
}
async function sendChannel(msg){
 if(_sending)return;_sending=true;appendMsg(msg,'out');
 try{await API.post('/hub/channels/'+_ctx.raw.id+'/messages',{content:msg});}catch(e){appendMsg('Fehler.','in');}
 _sending=false;focusInput();
}
async function sendSpacePost(msg){
 if(_sending)return;_sending=true;appendMsg(msg,'out');
 try{await API.post('/spaces/'+_ctx.raw.id+'/posts',{content:msg});}catch(e){appendMsg('Fehler.','in');}
 _sending=false;focusInput();
}
async function sendFeedPost(msg){
 if(_sending)return;_sending=true;
 try{
  await API.post('/posts',{content:msg});
  Toast.success('Gepostet!');
  loadCommunityFeed(_ctx.raw);
 }catch(e){Toast.error('Fehler beim Posten');}
 _sending=false;focusInput();
}

function focusInput(){var i=document.getElementById('wa-input');if(i)i.focus();}

/* === MSG RENDERING === */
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
 msgs.appendChild(el);scrollBottom();
 if(!document.getElementById('wa-dot-css')){
  var s=document.createElement('style');s.id='wa-dot-css';
  s.textContent='@keyframes wa-dot{from{opacity:.3;transform:translateY(0)}to{opacity:.8;transform:translateY(-4px)}}';
  document.head.appendChild(s);
 }
}
function removeTyping(){var m=document.getElementById('wa-msgs');if(m){var t=m.querySelector('.wa-typing');if(t)t.remove();}}
function scrollBottom(){var m=document.getElementById('wa-msgs');if(m)requestAnimationFrame(function(){m.scrollTop=m.scrollHeight;});}

window.WaContent=WaContent;
})();
