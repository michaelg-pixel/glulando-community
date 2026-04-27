/**
 * member-gc-external-meeting-patch.js v1.0
 * Wenn Room ein externes Meeting hat (Zoom/Meet/Teams/Custom) und ai_enabled=0:
 * - Grosser "Zum Meeting"-Button anstelle des Chat-Inputs
 * - Hinweis dass Coach extern stattfindet
 * - Chat-Input wird ausgeblendet (keine KI vorhanden = kein sinnvolles Chatten)
 */
(function(){
'use strict';

var EXT_TYPES = ['zoom','google_meet','teams','custom'];
var LABELS = {
 zoom: 'Zoom-Meeting', google_meet: 'Google Meet',
 teams: 'Microsoft Teams', custom: 'Live-Meeting'
};
var ICONS = {
 zoom: '\uD83D\uDCF9', google_meet: '\uD83D\uDCF9',
 teams: '\uD83D\uDCBC', custom: '\uD83D\uDD17'
};

var css = document.createElement('style'); css.id='gc-ext-css';
css.textContent = [
'.gc-ext-meeting{margin:12px 0;padding:18px;background:linear-gradient(135deg,#4f46e5,#7c3aed);border-radius:14px;text-align:center;color:#fff;animation:gc-ext-in .35s ease}',
'@keyframes gc-ext-in{from{opacity:0;transform:translateY(8px)}to{opacity:1;transform:translateY(0)}}',
'.gc-ext-icon{font-size:32px;margin-bottom:8px}',
'.gc-ext-title{font-size:16px;font-weight:700;margin-bottom:4px}',
'.gc-ext-sub{font-size:13px;opacity:.85;margin-bottom:14px}',
'.gc-ext-btn{display:inline-block;background:#fff;color:#4f46e5;font-weight:700;font-size:15px;padding:12px 28px;border-radius:10px;text-decoration:none;transition:transform .15s;cursor:pointer;border:none;min-width:200px}',
'.gc-ext-btn:active{transform:scale(.96)}',
'.gc-ext-btn:hover{box-shadow:0 4px 14px rgba(0,0,0,.2)}',
'.gc-ext-info{margin-top:10px;font-size:11px;opacity:.7}',
'@media(max-width:640px){.gc-ext-meeting{margin:8px 0;padding:16px;border-radius:12px}.gc-ext-btn{width:100%;padding:14px}}'
].join('\n');
if(!document.getElementById('gc-ext-css')) document.head.appendChild(css);

/* Room-Daten merken (analog zu evergreen-Patch) */
var _origPost = window.API && window.API.post;
if(_origPost){
 window.API.post = function(url){
  var result = _origPost.apply(this, arguments);
  if(typeof url === 'string' && url.match(/\/group-coaching\/\d+\/join/)){
   result.then(function(res){
    if(res && res.room) window.__gcCurrentRoom = res.room;
   }).catch(function(){});
  }
  return result;
 };
}

var observer = new MutationObserver(function(){
 var roomEl = document.getElementById('gc-room');
 if(!roomEl || roomEl.dataset.extDone) return;

 var room = window.__gcCurrentRoom;
 if(!room) return;

 var mt = room.meeting_type || 'internal';
 var aiOff = !room.ai_enabled || room.ai_enabled === '0' || room.ai_enabled === 0;
 var isExt = EXT_TYPES.indexOf(mt) !== -1;

 /* Nur greifen wenn extern UND KI aus UND URL vorhanden */
 if(!isExt || !aiOff || !room.meeting_url) return;

 roomEl.dataset.extDone = '1';
 injectMeetingCta(roomEl, room, mt);
});
observer.observe(document.body, {childList:true, subtree:true});

function injectMeetingCta(roomEl, room, mt){
 var chatEl = roomEl.querySelector('.gc-room__chat');
 if(!chatEl) return;

 /* Chat-Input verstecken */
 var inputArea = chatEl.querySelector('.gc-room__input');
 if(inputArea) inputArea.style.display = 'none';

 /* Messages-Container leeren / Hinweis einblenden */
 var msgs = chatEl.querySelector('.gc-messages');
 if(msgs){
  msgs.innerHTML = '<div class="gc-messages__empty">' +
   '<p style="font-size:14px;color:var(--text-muted)">Diese Session findet im externen Meeting statt.</p>' +
  '</div>';
 }

 /* CTA-Karte einfuegen */
 var label = LABELS[mt] || 'Meeting';
 var icon = ICONS[mt] || '\uD83D\uDD17';
 var html = '<div class="gc-ext-meeting">' +
  '<div class="gc-ext-icon">' + icon + '</div>' +
  '<div class="gc-ext-title">' + esc(room.title || label) + '</div>' +
  '<div class="gc-ext-sub">Live-Session laeuft auf ' + esc(label) + '</div>' +
  '<a href="' + esc(room.meeting_url) + '" target="_blank" rel="noopener" class="gc-ext-btn">' +
   '\u25B6 Zum Meeting beitreten' +
  '</a>' +
  '<div class="gc-ext-info">Oeffnet in neuem Fenster</div>' +
 '</div>';

 chatEl.insertAdjacentHTML('afterbegin', html);
}

function esc(s){
 return s ? String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;') : '';
}

})();
