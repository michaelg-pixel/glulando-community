/**
 * member-wa-feed-search.js v1.0
 * Mitglieder-Suche + Gruppen-Einladung im "Aktuelles"-Bereich
 * Abhaengig von: member-dashboard-wa.js, member-wa-content.js
 */
(function(){
'use strict';

function isFeedActive(){
 return !!(document.querySelector('.wa-rb[data-s="feed"].active')||
           document.querySelector('.wa-mob-tabs button[data-s="feed"].active'));
}

var _timer=null,_inited=false;

function init(){
 if(_inited)return;
 var inp=document.getElementById('wa-search');
 if(!inp)return;
 _inited=true;

 // Capture-Phase: laeuft VOR filterItems (bubble) in member-dashboard-wa.js
 inp.addEventListener('input',function(e){
  if(!isFeedActive())return;
  e.stopImmediatePropagation();
  clearTimeout(_timer);
  var q=e.target.value.trim();
  if(!q){restoreFeed();return;}
  _timer=setTimeout(function(){searchMembers(q);},300);
 },true);

 inp.addEventListener('focus',function(){
  if(isFeedActive()&&!inp.dataset.wfsP){inp.dataset.wfsP='1';inp.placeholder='Mitglieder suchen...';}
 });
}

function restoreFeed(){
 if(typeof WaDash!=='undefined')WaDash.switchSection('feed');
}

async function searchMembers(q){
 var box=document.getElementById('wa-items');if(!box)return;
 box.innerHTML='<div class="wa-empty">Suche...</div>';
 try{
  var r=await API.get('/users?search='+encodeURIComponent(q)+'&per_page=8');
  var users=r?.data||r?.users||[];
  if(!users.length){box.innerHTML='<div class="wa-empty">Keine Mitglieder gefunden</div>';return;}
  box.innerHTML=users.map(function(u){
   var ini=(u.name||'?')[0].toUpperCase();
   var avHtml=u.avatar_url?'<img src="'+H.esc(u.avatar_url)+'" style="width:42px;height:42px;border-radius:50%;object-fit:cover">':ini;
   return '<div class="wa-it wfs-member" data-uid="'+u.id+'" data-uname="'+H.esc(u.name||'?')+'">'+
    '<div class="wa-it-av" style="background:#6366f1;color:#fff;font-weight:700;font-size:14px">'+avHtml+'</div>'+
    '<div class="wa-it-info">'+
     '<div class="wa-it-row"><span class="wa-it-name">'+H.esc(u.name||'?')+'</span></div>'+
     '<div class="wa-it-row"><span class="wa-it-msg" style="color:#00a884">&#128279; Gruppe einladen</span></div>'+
    '</div>'+
   '</div>';
  }).join('');
  box.querySelectorAll('.wfs-member').forEach(function(el){
   el.addEventListener('click',function(){
    openInvitePanel({id:el.dataset.uid,name:el.dataset.uname});
   });
  });
 }catch(e){box.innerHTML='<div class="wa-empty">Suchfehler</div>';}
}

function openInvitePanel(user){
 var ct=document.getElementById('wa-ct');if(!ct)return;
 var w=document.getElementById('wa-welcome');if(w)w.style.display='none';
 document.getElementById('wa-shell')?.classList.add('wa-show-ct');
 var ini=(user.name||'?')[0].toUpperCase();

 ct.innerHTML=
  '<div class="wa-ct-head">'+
   '<button class="wa-back" id="wfs-back">&#8592;</button>'+
   '<div class="wa-ct-head-av" style="background:#6366f1;color:#fff;font-weight:700">'+ini+'</div>'+
   '<div class="wa-ct-head-info">'+
    '<div class="wa-ct-head-name">'+H.esc(user.name)+' einladen</div>'+
    '<div class="wa-ct-head-sub">Gruppe ausw&auml;hlen</div>'+
   '</div>'+
  '</div>'+
  '<div class="wa-ct-body" id="wfs-body" style="padding:16px;overflow-y:auto;flex:1">'+
   '<div class="wa-empty">Lade Gruppen...</div>'+
  '</div>';

 document.getElementById('wfs-back')?.addEventListener('click',function(){
  document.getElementById('wa-shell')?.classList.remove('wa-show-ct');
 });

 loadRooms(user);
}

async function loadRooms(user){
 var body=document.getElementById('wfs-body');if(!body)return;
 try{
  var r=await API.get('/chat-rooms');
  var rooms=(r?.rooms||r||[]).filter(function(rm){return rm.type==='group';});
  if(!rooms.length){
   body.innerHTML='<div style="text-align:center;padding:30px;opacity:.5">'+
    '<div style="font-size:36px;margin-bottom:8px">&#128101;</div>'+
    '<div>Noch keine Gruppe vorhanden.<br>Erstelle erst eine Gruppe im Chat-Bereich.</div>'+
   '</div>';
   return;
  }
  body.innerHTML=
   '<div style="font-size:13px;color:#8696a0;margin-bottom:12px;font-weight:600">'+
    'Gruppe w&auml;hlen f&uuml;r Einladung an <strong>'+H.esc(user.name)+'</strong>:'+
   '</div>'+
   rooms.map(function(rm){
    var cnt=rm.member_count||0;
    return '<div class="wa-it wfs-room" data-rid="'+rm.id+'" data-rname="'+H.esc(rm.name||'Gruppe')+'" '+
     'style="border-radius:10px;margin-bottom:6px;cursor:pointer">'+
     '<div class="wa-it-av" style="background:#00a884;font-size:18px">&#128101;</div>'+
     '<div class="wa-it-info">'+
      '<div class="wa-it-name">'+H.esc(rm.name||'Gruppe')+'</div>'+
      '<div class="wa-it-msg">'+cnt+' Mitglieder</div>'+
     '</div>'+
    '</div>';
   }).join('');
  body.querySelectorAll('.wfs-room').forEach(function(el){
   el.addEventListener('click',function(){
    generateInvite(user,{id:el.dataset.rid,name:el.dataset.rname},body);
   });
  });
 }catch(e){body.innerHTML='<div class="wa-empty">Fehler beim Laden</div>';}
}

async function generateInvite(user,room,body){
 body.innerHTML='<div class="wa-empty">Generiere Link...</div>';
 try{
  var r=await API.post('/chat-rooms/'+room.id+'/invite-link',{});
  var link=r?.data?.link||r?.link;
  if(!link){
   body.innerHTML='<div style="text-align:center;padding:20px;color:#ef4444">&#10005; Nur Gruppen-Owner oder Admin k&ouml;nnen Einlade-Links erstellen.</div>';
   return;
  }
  renderResult(user,room,link,body);
 }catch(e){
  body.innerHTML='<div style="text-align:center;padding:20px;color:#ef4444">&#10005; Nur Owner/Admin d&uuml;rfen Links erstellen.</div>';
 }
}

function renderResult(user,room,link,body){
 body.innerHTML=
  '<div style="margin-bottom:16px">'+
   '<div style="font-size:13px;color:#8696a0;margin-bottom:6px;font-weight:600">Einlade-Link f&uuml;r <em>'+H.esc(room.name)+'</em></div>'+
   '<div style="background:#f0f2f5;border-radius:8px;padding:10px 12px;font-size:12px;word-break:break-all;color:#374151;border:1px solid #e5e7eb">'+H.esc(link)+'</div>'+
   '<button id="wfs-copy" style="width:100%;margin-top:8px;padding:10px;border-radius:8px;background:#00a884;color:#fff;border:none;cursor:pointer;font-size:14px;font-weight:600;font-family:inherit">&#128279; Link kopieren</button>'+
  '</div>'+
  '<div style="border-top:1px solid #e5e7eb;padding-top:14px">'+
   '<div style="font-size:13px;color:#8696a0;margin-bottom:8px;font-weight:600">Push-Einladung senden an <em>'+H.esc(user.name)+'</em>:</div>'+
   '<button id="wfs-push" style="width:100%;padding:10px;border-radius:8px;background:#6366f1;color:#fff;border:none;cursor:pointer;font-size:14px;font-weight:600;font-family:inherit">&#128276; Benachrichtigung senden</button>'+
   '<div id="wfs-hint" style="font-size:11px;text-align:center;margin-top:6px;color:#8696a0">Mitglied erh&auml;lt eine Push-Benachrichtigung</div>'+
  '</div>';

 document.getElementById('wfs-copy')?.addEventListener('click',function(){
  try{navigator.clipboard.writeText(link);Toast.success('Link kopiert!');}
  catch(e){var ta=document.createElement('textarea');ta.value=link;document.body.appendChild(ta);ta.select();document.execCommand('copy');ta.remove();Toast.success('Link kopiert!');}
 });

 document.getElementById('wfs-push')?.addEventListener('click',async function(){
  var btn=this,hint=document.getElementById('wfs-hint');
  btn.disabled=true;btn.textContent='...';
  try{
   var res=await API.post('/push/invite-notify',{
    user_id:parseInt(user.id),
    room_name:room.name,
    invite_link:link,
    sender_name:State.user?.name||'Jemand'
   });
   if(res?.sent>0||res?.success){
    btn.style.background='#10b981';btn.textContent='&#10003; Einladung gesendet!';
    if(hint)hint.textContent='Push wurde erfolgreich versendet.';
    Toast.success('Einladung gesendet!');
   }else{
    btn.disabled=false;btn.textContent='&#128276; Benachrichtigung senden';
    if(hint)hint.textContent='Mitglied hat Push nicht aktiviert.';
    Toast.info('Mitglied hat keine Push-Benachrichtigungen aktiviert.');
   }
  }catch(e){
   btn.disabled=false;btn.textContent='&#128276; Benachrichtigung senden';
   if(hint)hint.textContent='Fehler beim Senden.';
   Toast.error('Push-Fehler');
  }
 });
}

var _iv=setInterval(function(){
 if(typeof API==='undefined'||typeof State==='undefined')return;
 if(!document.getElementById('wa-search'))return;
 init();clearInterval(_iv);
},300);

})();
