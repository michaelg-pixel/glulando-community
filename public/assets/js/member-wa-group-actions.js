/**
 * member-wa-group-actions.js v1.0
 * Fuegt ⋮-Button in Gruppen-Chat-Header ein (Dashboard).
 * Unabhaengig von WaContent-Patch-Kette — nutzt setInterval auf DOM.
 */
(function(){
'use strict';

var _lastRoomId = null;

// Alle 400ms pruefen ob ein Gruppen-Chat offen ist
setInterval(function(){
 if(location.pathname !== '/dashboard') return;

 var head = document.querySelector('.wa-ct-head');
 if(!head) return;

 // Bereits eingebunden?
 if(head.dataset.grpBtn) return;

 // Ist es ein Gruppen-Chat? Pruefen ob WaContent._lastItem ein room ist
 var item = (typeof WaContent !== 'undefined') ? WaContent._lastItem : null;
 if(!item || item.type !== 'room') return;

 head.dataset.grpBtn = '1';

 var btn = document.createElement('button');
 btn.id = 'wa-grp-info-btn';
 btn.innerHTML = '&#8942;';
 btn.title = 'Gruppenoptionen';
 btn.style.cssText = 'background:none;border:none;cursor:pointer;font-size:22px;padding:4px 8px;' +
  'color:var(--text-muted,#54656f);flex-shrink:0;line-height:1;margin-left:auto;border-radius:6px;transition:background .15s';
 btn.onmouseover = function(){ btn.style.background = 'rgba(0,0,0,.07)'; };
 btn.onmouseout  = function(){ btn.style.background = 'none'; };
 head.appendChild(btn);

 btn.addEventListener('click', async function(e){
  e.stopPropagation();
  btn.disabled = true;
  btn.style.opacity = '.5';

  try{
   var raw = item.raw;
   if(!raw || !raw.id){
    btn.disabled = false; btn.style.opacity = '1';
    return;
   }

   // Raum laden (members werden mitgeliefert)
   var r = await API.get('/chat-rooms/' + raw.id + '/messages?limit=1');
   var roomData = r && r.room;

   if(!roomData){
    Toast.error('Gruppe nicht gefunden');
    btn.disabled = false; btn.style.opacity = '1';
    return;
   }

   // members sicherstellen
   if(!roomData.members || !roomData.members.length){
    roomData.members = raw.members || [];
   }

   if(typeof showGroupInfo === 'function'){
    showGroupInfo(roomData);
   } else {
    Toast.error('showGroupInfo nicht verfuegbar');
   }

  }catch(ex){
   Toast.error('Fehler beim Laden der Gruppeninfo');
  }

  btn.disabled = false;
  btn.style.opacity = '1';
 });

}, 400);

// Wenn sich der angezeigte Raum aendert: Button-Guard zuruecksetzen
setInterval(function(){
 if(location.pathname !== '/dashboard') return;
 var item = (typeof WaContent !== 'undefined') ? WaContent._lastItem : null;
 var roomId = (item && item.type === 'room' && item.raw) ? item.raw.id : null;
 if(roomId !== _lastRoomId){
  _lastRoomId = roomId;
  // Guard entfernen damit beim naechsten Aufruf neuer Button gesetzt werden kann
  var head = document.querySelector('.wa-ct-head');
  if(head) delete head.dataset.grpBtn;
  // Alten Button entfernen
  var old = document.getElementById('wa-grp-info-btn');
  if(old) old.remove();
 }
}, 300);

})();
