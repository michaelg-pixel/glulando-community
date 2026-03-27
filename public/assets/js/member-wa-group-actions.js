/**
 * member-wa-group-actions.js v1.1
 * Patcht WaContent.open direkt — fuegt Loeschen-Button in Gruppen-Header ein.
 * Kein setInterval DOM-Manipulation — direkt beim Oeffnen.
 */
(function(){
'use strict';

var _waitIv = setInterval(function(){
 if(typeof WaContent === 'undefined') return;
 if(WaContent._grpActionsBound) return;
 clearInterval(_waitIv);
 WaContent._grpActionsBound = true;

 var _origOpen = WaContent.open;
 WaContent.open = function(item){
  _origOpen.apply(WaContent, arguments);
  if(!item || item.type !== 'room') return;
  // Kurz warten bis DOM gerendert
  setTimeout(function(){ injectBtn(item); }, 350);
 };

}, 200);

function injectBtn(item){
 // Alle alten Buttons entfernen
 document.querySelectorAll('.wa-grp-del-btn').forEach(function(b){ b.remove(); });

 var head = document.querySelector('#wa-ct .wa-ct-head');
 if(!head){ return; }

 var btn = document.createElement('button');
 btn.className = 'wa-grp-del-btn';
 btn.innerHTML = '&#8942;';
 btn.title = 'Gruppenoptionen';
 btn.style.cssText = [
  'background:none',
  'border:none',
  'cursor:pointer',
  'font-size:22px',
  'padding:4px 10px',
  'color:#54656f',
  'margin-left:auto',
  'flex-shrink:0',
  'border-radius:6px',
  'line-height:1'
 ].join(';');

 head.style.display = 'flex';
 head.style.alignItems = 'center';
 head.appendChild(btn);

 btn.addEventListener('click', function(e){
  e.stopPropagation();
  openGroupOptions(item, btn);
 });
}

async function openGroupOptions(item, triggerBtn){
 triggerBtn.disabled = true;

 var raw = item && item.raw;
 if(!raw || !raw.id){
  triggerBtn.disabled = false;
  return;
 }

 // Raum-Daten + Members laden
 var roomData = null;
 try{
  var r = await API.get('/chat-rooms/' + raw.id + '/messages?limit=1');
  roomData = r && r.room;
 }catch(e){}

 triggerBtn.disabled = false;

 if(!roomData){
  Toast.error('Gruppeninfo konnte nicht geladen werden');
  return;
 }

 // Members sicherstellen
 if(!roomData.members){ roomData.members = []; }

 // Owner-Check
 var myId = State.user && State.user.id;
 var myMember = roomData.members.find(function(m){
  return String(m.id) === String(myId);
 });
 var isOwner = myMember && myMember.role === 'owner';

 // Wenn showGroupInfo verfuegbar — nutzen
 if(typeof showGroupInfo === 'function' && roomData.members.length > 0){
  showGroupInfo(roomData);
  return;
 }

 // Fallback: eigenes Mini-Modal
 document.getElementById('wa-grp-modal')?.remove();
 var modal = document.createElement('div');
 modal.id = 'wa-grp-modal';
 modal.style.cssText = [
  'position:fixed','inset:0','background:rgba(0,0,0,.5)',
  'z-index:1001','display:flex','align-items:center','justify-content:center','padding:16px'
 ].join(';');

 var groupName = H.esc(roomData.name || 'Gruppe');
 modal.innerHTML =
  '<div style="background:var(--bg-card,#fff);border-radius:16px;width:100%;max-width:380px;overflow:hidden;box-shadow:0 20px 60px rgba(0,0,0,.3)">' +
   '<div style="padding:16px 20px;border-bottom:1px solid var(--border);display:flex;justify-content:space-between;align-items:center">' +
    '<h3 style="margin:0;font-size:16px">' + groupName + '</h3>' +
    '<button id="wa-grp-close" style="background:none;border:none;cursor:pointer;font-size:20px;color:#999">&#10005;</button>' +
   '</div>' +
   '<div style="padding:20px;display:flex;flex-direction:column;gap:10px">' +
    (isOwner
     ? '<button id="wa-grp-delete" style="background:#ef4444;color:#fff;border:none;border-radius:10px;padding:12px;font-size:15px;font-weight:600;cursor:pointer">&#128465; Gruppe l\u00f6schen</button>'
     : '<button id="wa-grp-leave" style="background:#f3f4f6;color:#374151;border:none;border-radius:10px;padding:12px;font-size:15px;font-weight:600;cursor:pointer">Gruppe verlassen</button>') +
    '<button id="wa-grp-cancel" style="background:none;border:1px solid var(--border,#e5e7eb);border-radius:10px;padding:10px;font-size:14px;cursor:pointer;color:var(--text-muted)">Abbrechen</button>' +
   '</div>' +
  '</div>';

 document.body.appendChild(modal);

 var close = function(){ modal.remove(); };
 document.getElementById('wa-grp-close').onclick = close;
 document.getElementById('wa-grp-cancel').onclick = close;
 modal.addEventListener('click', function(e){ if(e.target === modal) close(); });

 // Löschen
 var delBtn = document.getElementById('wa-grp-delete');
 if(delBtn){
  delBtn.addEventListener('click', async function(){
   if(!confirm('Gruppe "' + (roomData.name || 'Gruppe') + '" wirklich f\u00fcr alle l\u00f6schen?')) return;
   delBtn.disabled = true;
   delBtn.textContent = 'Wird gel\u00f6scht...';
   try{
    var res = await fetch('/api/v1/chat-rooms/' + raw.id + '/delete-group', {
     method: 'DELETE',
     headers: { 'Authorization': 'Bearer ' + State.token, 'Content-Type': 'application/json' },
     credentials: 'include'
    });
    var d = {};
    try{ d = await res.json(); }catch(e){}
    if(res.ok){
     modal.remove();
     Toast.success('Gruppe gel\u00f6scht');
     // Zurueck zur Chats-Liste
     if(typeof WaDash !== 'undefined') WaDash.switchSection('chats');
     else document.getElementById('wa-shell')?.classList.remove('wa-show-ct');
    }else{
     delBtn.disabled = false;
     delBtn.textContent = '\uD83D\uDDD1\uFE0F Gruppe l\u00f6schen';
     Toast.error(d.message || 'Fehler beim L\u00f6schen');
    }
   }catch(ex){
    delBtn.disabled = false;
    delBtn.textContent = '\uD83D\uDDD1\uFE0F Gruppe l\u00f6schen';
    Toast.error('Verbindungsfehler');
   }
  });
 }

 // Verlassen
 var leaveBtn = document.getElementById('wa-grp-leave');
 if(leaveBtn){
  leaveBtn.addEventListener('click', async function(){
   if(!confirm('Gruppe wirklich verlassen?')) return;
   leaveBtn.disabled = true;
   leaveBtn.textContent = 'Verlasse...';
   try{
    var res = await fetch('/api/v1/chat-rooms/' + raw.id, {
     method: 'DELETE',
     headers: { 'Authorization': 'Bearer ' + State.token },
     credentials: 'include'
    });
    if(res.ok){
     modal.remove();
     Toast.info('Verlassen');
     if(typeof WaDash !== 'undefined') WaDash.switchSection('chats');
     else document.getElementById('wa-shell')?.classList.remove('wa-show-ct');
    }else{
     leaveBtn.disabled = false;
     leaveBtn.textContent = 'Gruppe verlassen';
     Toast.error('Fehler');
    }
   }catch(ex){
    leaveBtn.disabled = false;
    leaveBtn.textContent = 'Gruppe verlassen';
    Toast.error('Verbindungsfehler');
   }
  });
 }
}

})();
