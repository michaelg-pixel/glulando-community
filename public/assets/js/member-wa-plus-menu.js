/**
 * member-wa-plus-menu.js v1.1
 * v1.1: createGroup() ruft showCreateGroupModal() statt prompt()
 *       init() guard verhindert mehrfache Event-Listener (Bug: Menu oeffnete sich sofort wieder)
 * v1.0: WhatsApp "Neuer Chat" Menu
 */
(function(){
var _open = false;
var _inited = false; // FIX: verhindert mehrfache Listener auf wa-menu-btn

function init(){
 var btn = document.getElementById('wa-menu-btn');
 if(!btn) return;
 if(btn._plusMenuBound) return; // FIX: guard statt _inited — prueft direkt am Element
 btn._plusMenuBound = true;

 btn.addEventListener('click', function(e){
  e.stopPropagation();
  if(_open){ closeMenu(); return; }
  openMenu();
 });
}

function openMenu(){
 closeMenu(); _open = true;
 var list = document.getElementById('wa-list'); if(!list) return;
 list.style.position = 'relative';
 var menu = document.createElement('div');
 menu.className = 'wa-plus-menu'; menu.id = 'wa-plus-overlay';
 menu.innerHTML =
  '<div class="wa-plus-item" data-act="group">'+
   '<div class="wa-plus-ico">&#128101;</div>'+
   '<div><div class="wa-plus-label">Neue Gruppe</div>'+
   '<div class="wa-plus-sub">Erstelle einen Gruppenchat</div></div></div>'+
  '<div class="wa-plus-item" data-act="chat">'+
   '<div class="wa-plus-ico" style="background:#00a884">&#128172;</div>'+
   '<div><div class="wa-plus-label">Neuer Chat</div>'+
   '<div class="wa-plus-sub">Starte eine Unterhaltung</div></div></div>'+
  '<div class="wa-plus-item" data-act="post">'+
   '<div class="wa-plus-ico" style="background:#25D366">&#9998;</div>'+
   '<div><div class="wa-plus-label">Neuer Beitrag</div>'+
   '<div class="wa-plus-sub">Schreib in den Community Feed</div></div></div>';
 list.appendChild(menu);

 menu.querySelector('[data-act="group"]').addEventListener('click', function(){
  closeMenu(); createGroup();
 });
 menu.querySelector('[data-act="chat"]').addEventListener('click', function(){
  closeMenu(); createChat();
 });
 menu.querySelector('[data-act="post"]').addEventListener('click', function(){
  closeMenu(); createPost();
 });

 setTimeout(function(){
  document.addEventListener('click', function rm(){ closeMenu(); document.removeEventListener('click', rm); }, { once: true });
 }, 10);
}

function closeMenu(){
 _open = false;
 var el = document.getElementById('wa-plus-overlay'); if(el) el.remove();
}

// FIX: ruft showCreateGroupModal() statt prompt()
function createGroup(){
 if(typeof showCreateGroupModal === 'function'){
  showCreateGroupModal();
 } else {
  // Fallback falls Patch-Datei nicht geladen
  var name = prompt('Gruppenname:');
  if(!name || !name.trim()) return;
  API.post('/chat-rooms', { name: name.trim(), type: 'group' }).then(function(res){
   if(res){ Toast.success('Gruppe erstellt!'); if(window.WaDash) WaDash.switchSection('chats'); }
  }).catch(function(){ Toast.error('Fehler beim Erstellen'); });
 }
}

async function createChat(){
 var members = null;
 try{ members = await API.get('/admin/members?limit=50'); }catch(e){}
 var users = (members?.members || []).filter(function(m){ return m.id !== State.user?.id; });
 if(!users.length){ Toast.info('Keine Mitglieder zum Chatten gefunden'); return; }
 var list = users.map(function(u){ return H.fullName(u) + ' (' + u.email + ')'; }).join('\n');
 var pick = prompt('Mit wem m\u00f6chtest du chatten?\n\n' + list.substring(0, 500));
 if(!pick) return;
 var found = users.find(function(u){ return H.fullName(u).toLowerCase().includes(pick.toLowerCase()) || u.email.toLowerCase().includes(pick.toLowerCase()); });
 if(!found){ Toast.error('Mitglied nicht gefunden'); return; }
 try{
  var res = await API.post('/chat-rooms', { name:'', type:'dm', member_ids:[found.id] });
  if(res){ Toast.success('Chat gestartet!'); if(window.WaDash) WaDash.switchSection('chats'); }
 }catch(e){ Toast.error('Fehler'); }
}

function createPost(){
 if(typeof WaContent !== 'undefined' && window.WaDash){
  WaDash.switchSection('community');
  setTimeout(function(){
   var input = document.getElementById('wa-input');
   if(input){ input.focus(); input.placeholder = 'Schreib deinen Beitrag...'; }
  }, 300);
 }
}

// Warten bis Dashboard gerendert, dann einmalig init()
var _wait = setInterval(function(){
 if(!document.getElementById('wa-menu-btn')) return;
 clearInterval(_wait);
 init();
}, 300);

// Bei Route-Wechsel: init() nochmal versuchen (guard am Element verhindert Doppel-Listener)
var _lastPath = '';
setInterval(function(){
 if(location.pathname !== _lastPath){
  _lastPath = location.pathname;
  if(_lastPath === '/dashboard'){
   setTimeout(init, 500);
  }
 }
}, 500);

})();
