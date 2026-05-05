/**
 * admin-community-calendar-mutex.js v1.0
 * Erzwingt im Post-Modal nur EINE Marketing-Mechanik gleichzeitig:
 *   - Countdown  (#accd-wrap)
 *   - Verknappung (#accs-wrap)
 * Wenn eine Gruppe geoeffnet ist, wird die andere visuell gesperrt
 * (Toggle nicht klickbar, Hint sichtbar). Externer Link/CTA bleibt frei
 * kombinierbar — er ist das Ziel beider Mechaniken.
 */
(function(){
'use strict';

if (!document.getElementById('accm-css')){
 var st = document.createElement('style'); st.id = 'accm-css';
 st.textContent =
  '.accm-locked{position:relative;opacity:.5;pointer-events:none;filter:saturate(.4)}'+
  '.accm-locked-info{display:inline-block;font-size:11px;color:#9ca3af;margin-left:auto;font-weight:500}'+
  '.accm-locked .accm-locked-info{pointer-events:auto}';
 document.head.appendChild(st);
}

var GROUPS = [
 {wrapId:'accd-wrap', headSel:'.accd-head', bodySel:'.accd-body', name:'Countdown', icon:'\u23F3'},
 {wrapId:'accs-wrap', headSel:'.accs-head', bodySel:'.accs-body', name:'Verkn\u00fcpfung', icon:'\u26A1'}
];
/* Note: name typo absichtlich vermieden */
GROUPS[1].name = 'Verknappung';

function isOpen(g){
 var wrap = document.getElementById(g.wrapId); if (!wrap) return false;
 var body = wrap.querySelector(g.bodySel);
 return !!(body && body.style.display !== 'none');
}

function getHead(g){
 var wrap = document.getElementById(g.wrapId); if (!wrap) return null;
 return wrap.querySelector(g.headSel);
}

function setLockHint(g, activeName, activeIcon){
 var head = getHead(g); if (!head) return;
 var info = head.querySelector('.accm-locked-info');
 if (!info){
  info = document.createElement('span');
  info.className = 'accm-locked-info';
  head.appendChild(info);
 }
 info.textContent = '\uD83D\uDD12 ' + activeIcon + ' ' + activeName + ' aktiv';
}

function clearLockHint(g){
 var head = getHead(g); if (!head) return;
 var info = head.querySelector('.accm-locked-info');
 if (info) info.remove();
}

function update(){
 if (!document.getElementById('cal-modal-overlay')) return;
 var active = null;
 GROUPS.forEach(function(g){ if (isOpen(g)) active = g; });
 GROUPS.forEach(function(g){
  var wrap = document.getElementById(g.wrapId); if (!wrap) return;
  if (active && active.wrapId !== g.wrapId){
   wrap.classList.add('accm-locked');
   setLockHint(g, active.name, active.icon);
  } else {
   wrap.classList.remove('accm-locked');
   clearLockHint(g);
  }
 });
}

setInterval(function(){
 if (location.pathname === '/admin/community-calendar') update();
}, 500);

})();
