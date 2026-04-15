/**
 * member-wa-content.js v1.9 — WhatsApp Desktop Right Panel
 * v1.9: openCourse Desktop — direkt navigieren (kein API-Preview-Call)
 *       Zeigt saubere Course-Card mit Klick-Button statt fehleranfaelliger Preview
 * v1.8: Fix Kurs-Klick — Mobile navigiert direkt zu /courses/{id}
 * v1.7: Fix sendCoach response key (message statt response), agent statt agent_type
 * v1.6: Fix space posts loading, sendFeedPost uses reloadCurrent
 */
(function(){
var WaContent={},_sending=false,_ctx=null;

function isMobile(){return window.innerWidth<=768;}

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
WaContent.doSend=function(){doSend();};
WaContent.appendMedia=function(url,type){appendMedia(url,type);};

function panelHead(ico,av,name,sub,bg){
 var s=bg?'background:'+bg+';color:#fff':'';
 var c=av?'<img src="'+H.esc(av)+'" style="width:40px;height:40px;border-radius:50%;object-fit:cover">':ico;
 return '<div class="wa-ct-head">'+backBtn()+'<div class="wa-ct-head-av" style="'+s+'">'+c+'</div><div class="wa-ct-head-info"><div class="wa-ct-head-name">'+H.esc(name)+'</div><div class="wa-ct-head-sub">'+H.esc(sub||'')+'</div></div></div>';
}
function inputBar(ph){return '<div class="wa-ct-foot"><input id="wa-input" placeholder="'+(ph||'Nachricht...')+'" autocomplete="off"><button class="wa-send" id="wa-send-btn">&#10148;</button></div>';}
function backBtn(){return '<button class="wa-back" id="wa-back-btn">&#8592;</button>';}
function hideWelcome(){var w=document.getElementById('wa-welcome');if(w)w.style.display='none';}

/* Community */
function openCommunityFeed(ct,item){
 var c=item.raw,col=c.primary_color||'#00a884';
 var avC=c.logo_url?'<img src="'+H.esc(c.logo_url)+'" style="width:40px;height:40px;border-radius:14px;object-fit:cover">':'<span style="color:'+col+';font-weight:700;font-size:18px">'+(c.name||'?')[0].toUpperCase()+'</span>';
 ct.innerHTML='<div class="wa-ct-head">'+backBtn()+'<div class="wa-ct-head-av" style="border-radius:14px;background:'+col+'18">'+avC+'</div><div class="wa-ct-head-info"><div class="wa-ct-head-name">'+H.esc(c.name)+'</div><div class="wa-ct-head-sub">'+(c.member_count||0)+' Mitglieder</div></div></div>'+
  '<div class="wa-ct-body" id="wa-msgs" style="padding:0"><div class="wa-empty">Lade...</div></div>'+
  inputBar('Schreib etwas in '+H.esc(c.name)+'...');
 bindInput();
}

/* Chat */
function openChat(ct,item){
 ct.innerHTML=panelHead(item.ico,item.avatar,item.name,item.type==='room'?'Gruppe':'Online')+
  '<div class="wa-ct-body" id="wa-msgs"><div class="wa-empty">Lade...</div></div>'+inputBar('Nachricht...');
 bindInput();
}

/* Space */
function openSpace(ct,item){
 ct.innerHTML=panelHead(item.ico,null,item.name,item.raw?.description||'Space')+
  '<div class="wa-ct-body" id="wa-msgs"><div class="wa-empty">Lade...</div></div>'+inputBar();
 bindInput();loadSpacePosts(item.raw);
}
async function loadSpacePosts(s){
 var m=document.getElementById('wa-msgs');if(!m)return;
 try{
  var r=await API.get('/spaces/'+s.id+'/posts?limit=30');var p=r?.posts||[];
  if(!p.length){m.innerHTML='<div class="wa-empty">Keine Beitr&auml;ge</div>';return;}
  m.innerHTML='';var uid=State.user?.id;
  p.forEach(function(x){
   var d=x.user_id==uid?'out':'in';
   var el=document.createElement('div');el.className='wa-msg wa-msg-'+d;
   el.innerHTML=(d==='in'?'<div style="font-size:11px;color:#00a884;font-weight:600">'+H.esc(H.fullName(x))+'</div>':'')+
    H.esc(x.content||'').replace(/\n/g,'<br>')+'<div class="wa-msg-time">'+H.ago(x.created_at)+'</div>';
   m.appendChild(el);
  });scrollBottom();
 }catch(e){m.innerHTML='<div class="wa-empty">Fehler</div>';}
}

/* Course — v1.9: Navigiert direkt (Mobile + Desktop) */
function openCourse(ct,item){
 var c=item.raw;
 var vid=c.video_count||0;
 var thumb=c.thumbnail_url;
 var pct=c.progress_pct||0;

 // Direkt navigieren auf Mobile
 if(isMobile()){
  Router.navigate('/courses/'+c.id);
  return;
 }

 // Desktop: saubere Kurs-Karte ohne API-Call
 ct.innerHTML=
  '<div class="wa-ct-head">'+backBtn()+
   '<div class="wa-ct-head-av" style="border-radius:10px;'+(thumb?'':'background:linear-gradient(135deg,#1E40AF,#7C3AED);font-size:20px;')+'">'+
    (thumb?'<img src="'+H.esc(thumb)+'" style="width:40px;height:40px;border-radius:10px;object-fit:cover">':'&#128218;')+
   '</div>'+
   '<div class="wa-ct-head-info">'+
    '<div class="wa-ct-head-name">'+H.esc(c.title||'Kurs')+'</div>'+
    '<div class="wa-ct-head-sub">'+vid+' Videos</div>'+
   '</div>'+
  '</div>'+
  '<div class="wa-ct-body" style="display:flex;align-items:center;justify-content:center;padding:32px 20px;">'+
   '<div style="text-align:center;max-width:320px;">'+
    (thumb
     ?'<img src="'+H.esc(thumb)+'" style="width:100%;max-width:260px;border-radius:16px;margin-bottom:20px;box-shadow:0 8px 24px rgba(0,0,0,.12)">'
     :'<div style="width:100%;max-width:260px;margin:0 auto 20px;height:140px;border-radius:16px;background:linear-gradient(135deg,#1E40AF,#7C3AED);display:flex;align-items:center;justify-content:center;font-size:56px;">&#128218;</div>'
    )+
    '<h3 style="font-size:16px;font-weight:700;margin:0 0 8px;line-height:1.3;">'+H.esc(c.title||'Kurs')+'</h3>'+
    '<p style="color:#667781;font-size:13px;margin:0 0 16px;">'+vid+' Video'+(vid!==1?'s':'')+(pct?' &bull; '+pct+'% abgeschlossen':'')+'</p>'+
    (pct?'<div style="height:6px;background:#e9edef;border-radius:3px;margin-bottom:20px;"><div style="height:100%;width:'+pct+'%;background:#00a884;border-radius:3px;"></div></div>':'')+
    '<button onclick="Router.navigate(\'/courses/'+c.id+'\')" style="display:inline-flex;align-items:center;gap:8px;background:#00a884;color:#fff;border:none;border-radius:10px;padding:12px 28px;font-size:15px;font-weight:600;cursor:pointer;transition:background .15s;" onmouseover="this.style.background=\'#005c4b\'" onmouseout="this.style.background=\'#00a884\'">'+
     '&#9654; '+(pct>0?'Fortsetzen':'Kurs starten')+
    '</button>'+
   '</div>'+
  '</div>';

 bindBack();
}

/* Coach */
async function loadCoachHistory(){var m=document.getElementById('wa-msgs');if(!m)return;try{var r=await API.get('/chat/history?agent=coach');var items=r?.messages||[];if(!items.length){m.innerHTML='<div style="text-align:center;padding:40px;opacity:.4"><div style="font-size:48px;margin-bottom:8px">&#129302;</div><div>Starte eine Unterhaltung!</div></div>';return;}m.innerHTML='';items.forEach(function(x){appendMsg(x.content,x.role==='user'?'out':'in',false);});scrollBottom();}catch(e){m.innerHTML='<div class="wa-empty">Fehler</div>';}}

/* Send */
function bindInput(){bindBack();var i=document.getElementById('wa-input'),b=document.getElementById('wa-send-btn');if(i)i.addEventListener('keydown',function(e){if(e.key==='Enter'&&!e.shiftKey){e.preventDefault();doSend();}});if(b)b.addEventListener('click',doSend);}
function bindBack(){document.getElementById('wa-back-btn')?.addEventListener('click',function(){document.getElementById('wa-shell')?.classList.remove('wa-show-ct');});}

function doSend(){var i=document.getElementById('wa-input');if(!i)return;var m=i.value.trim();if(!m||_sending)return;i.value='';i.dispatchEvent(new Event('input'));if(!_ctx||_ctx.type==='coach')sendCoach(m);else if(_ctx.type==='room')sendRoom(m);else if(_ctx.type==='channel')sendChannel(m);else if(_ctx.type==='space')sendSpacePost(m);else if(_ctx.type==='community')sendFeedPost(m);else sendCoach(m);}

async function sendCoach(m){if(_sending)return;_sending=true;appendMsg(m,'out');appendTyping();try{var r=await API.post('/chat/message',{message:m,agent:'coach'});removeTyping();appendMsg(r?.message||'Keine Antwort.','in');}catch(e){removeTyping();appendMsg('Fehler.','in');}_sending=false;focusInput();}
async function sendRoom(m){if(_sending)return;_sending=true;appendMsg(m,'out');try{await API.post('/chat-rooms/'+_ctx.raw.id+'/messages',{content:m,message_type:'text'});}catch(e){}_sending=false;focusInput();}
async function sendChannel(m){if(_sending)return;_sending=true;appendMsg(m,'out');try{await API.post('/hub/channels/'+_ctx.raw.id+'/messages',{content:m});}catch(e){}_sending=false;focusInput();}
async function sendSpacePost(m){if(_sending)return;_sending=true;appendMsg(m,'out');try{await API.post('/spaces/'+_ctx.raw.id+'/posts',{content:m});}catch(e){}_sending=false;focusInput();}

async function sendFeedPost(m){
 if(_sending)return;_sending=true;
 try{
  await API.post('/posts',{content:m});
  Toast.success('Gepostet!');
  setTimeout(function(){if(WaContent.reloadCurrent)WaContent.reloadCurrent();},400);
 }catch(e){Toast.error('Fehler');}
 _sending=false;focusInput();
}

function focusInput(){var i=document.getElementById('wa-input');if(i)i.focus();}
function appendMsg(t,d,s){var m=document.getElementById('wa-msgs');if(!m)return;var e=m.querySelector('.wa-empty');if(e)e.remove();var el=document.createElement('div');el.className='wa-msg wa-msg-'+d;el.innerHTML=H.esc(t).replace(/\n/g,'<br>')+'<div class="wa-msg-time">gerade eben</div>';m.appendChild(el);if(s!==false)scrollBottom();}
function appendMedia(url,type){var m=document.getElementById('wa-msgs');if(!m)return;var el=document.createElement('div');el.className='wa-msg wa-msg-out';if(type==='image')el.innerHTML='<img src="'+H.esc(url)+'" style="max-width:280px;border-radius:8px;width:100%"><div class="wa-msg-time">gerade eben</div>';else if(type==='video')el.innerHTML='<video src="'+H.esc(url)+'" controls style="max-width:280px;border-radius:8px;width:100%"></video><div class="wa-msg-time">gerade eben</div>';else el.innerHTML='<a href="'+H.esc(url)+'" target="_blank" style="color:#00a884">Datei</a><div class="wa-msg-time">gerade eben</div>';m.appendChild(el);scrollBottom();}
function appendTyping(){var m=document.getElementById('wa-msgs');if(!m)return;var e=document.createElement('div');e.className='wa-msg wa-msg-in wa-typing';e.innerHTML='<div style="display:flex;gap:4px;padding:4px"><span style="width:8px;height:8px;border-radius:50%;background:currentColor;opacity:.4;animation:wa-dot .6s infinite alternate"></span><span style="width:8px;height:8px;border-radius:50%;background:currentColor;opacity:.4;animation:wa-dot .6s .2s infinite alternate"></span><span style="width:8px;height:8px;border-radius:50%;background:currentColor;opacity:.4;animation:wa-dot .6s .4s infinite alternate"></span></div>';m.appendChild(e);scrollBottom();if(!document.getElementById('wa-dot-css')){var s=document.createElement('style');s.id='wa-dot-css';s.textContent='@keyframes wa-dot{from{opacity:.3}to{opacity:.8;transform:translateY(-4px)}}';document.head.appendChild(s);}}
function removeTyping(){var m=document.getElementById('wa-msgs');if(m){var t=m.querySelector('.wa-typing');if(t)t.remove();}}
function scrollBottom(){var m=document.getElementById('wa-msgs');if(m)requestAnimationFrame(function(){m.scrollTop=m.scrollHeight;});}

window.WaContent=WaContent;
})();
