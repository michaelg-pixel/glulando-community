/**
 * member-wa-settings-lite.js v1.0
 * Lite-Cleanup der Member-Settings-Liste im WA-Dashboard
 *
 * - Entfernt: Credits, Gamification, Freunde einladen (kein Credit/Punkte-System in Lite)
 * - F\u00fcgt hinzu: Benachrichtigungen (verlinkt auf /profile, wo Push-Settings gerendert werden)
 * - Blendet Suchleiste in Settings-Section aus (sinnlos hier)
 *
 * Cache-bust: 20260502-v2041
 */
(function(){
'use strict';

/* Items die in Lite verschwinden */
var REMOVE_NAVS = ['/credits', '/rewards', '/referral'];

/* Notifications-Eintrag */
function buildNotifItem(){
 var el = document.createElement('div');
 el.className = 'wa-settings-item';
 el.dataset.nav = '/profile';
 el.dataset.liteAdd = 'notifications';
 el.style.cursor = 'pointer';
 el.innerHTML =
  '<div style="font-size:22px;width:36px;text-align:center">\uD83D\uDD14</div>'+
  '<div>'+
   '<div style="font-weight:600;font-size:15px">Benachrichtigungen</div>'+
   '<div class="wa-it-msg">Push-Einstellungen</div>'+
  '</div>';
 el.addEventListener('click', function(){
  if(typeof Router !== 'undefined') Router.navigate('/profile');
 });
 return el;
}

/* Settings-Liste s\u00e4ubern + erg\u00e4nzen */
function patchSettingsList(){
 var box = document.getElementById('wa-items');
 if(!box) return;

 /* Nur aktiv wenn Settings-Section gerendert ist */
 if(!box.querySelector('.wa-settings-item')) return;

 /* 1. Items entfernen die in Lite nicht hingeh\u00f6ren */
 REMOVE_NAVS.forEach(function(nav){
  var el = box.querySelector('.wa-settings-item[data-nav="'+nav+'"]');
  if(el) el.remove();
 });

 /* 2. Benachrichtigungen einf\u00fcgen (vor Support, falls vorhanden) */
 if(!box.querySelector('[data-lite-add="notifications"]')){
  var supportItem = box.querySelector('.wa-settings-item[data-nav="/support"]');
  var notifEl = buildNotifItem();
  if(supportItem){
   supportItem.parentNode.insertBefore(notifEl, supportItem);
  } else {
   /* Fallback: vor Logout */
   var logoutItem = box.querySelector('.wa-settings-item[data-act="logout"]');
   if(logoutItem) logoutItem.parentNode.insertBefore(notifEl, logoutItem);
   else box.appendChild(notifEl);
  }
 }
}

/* Suchleiste in Settings-Section ausblenden */
function toggleSearch(){
 var box = document.getElementById('wa-items');
 var searchWrap = document.querySelector('.wa-search');
 if(!box || !searchWrap) return;

 var isSettings = !!box.querySelector('.wa-settings-item');
 searchWrap.style.display = isSettings ? 'none' : '';
}

/* MutationObserver: reagiert auf Section-Wechsel */
var _obs = new MutationObserver(function(){
 if(location.pathname !== '/dashboard') return;
 var box = document.getElementById('wa-items');
 if(!box) return;

 /* Settings aktiv? Liste patchen + Suche ausblenden */
 if(box.querySelector('.wa-settings-item')){
  patchSettingsList();
 }
 toggleSearch();
});

_obs.observe(document.body, {childList:true, subtree:true});

/* Backup: Periodischer Check (initiales Laden) */
setInterval(function(){
 if(location.pathname !== '/dashboard') return;
 var box = document.getElementById('wa-items');
 if(!box) return;
 if(box.querySelector('.wa-settings-item')){
  patchSettingsList();
 }
 toggleSearch();
}, 1000);

})();
