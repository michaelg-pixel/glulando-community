/**
 * member-wa-settings-lite.js v1.1
 * Lite-Cleanup der Member-Settings-Liste im WA-Dashboard
 *
 * - Entfernt: Credits, Gamification, Freunde einladen (kein Credit/Punkte-System in Lite)
 * - F\u00fcgt hinzu: Benachrichtigungen \u2192 /profile + Auto-Scroll zur Push-Card
 * - Blendet Suchleiste in Settings-Section aus (sinnlos hier)
 *
 * v1.1: Auto-Scroll-Fix \u2014 Push-Settings sitzen am Ende der Profile-Page,
 *       User m\u00fcsste sonst manuell scrollen. Wir scrollen automatisch hin
 *       und highlighten die Card kurz.
 *
 * Cache-bust: 20260502-v2042
 */
(function(){
'use strict';

var REMOVE_NAVS = ['/credits', '/rewards', '/referral'];
var SCROLL_FLAG = 'gl_scroll_to_push';

/* Notifications-Eintrag */
function buildNotifItem(){
 var el = document.createElement('div');
 el.className = 'wa-settings-item';
 el.dataset.liteAdd = 'notifications';
 el.style.cursor = 'pointer';
 el.innerHTML =
  '<div style="font-size:22px;width:36px;text-align:center">\uD83D\uDD14</div>'+
  '<div>'+
   '<div style="font-weight:600;font-size:15px">Benachrichtigungen</div>'+
   '<div class="wa-it-msg">Push-Einstellungen</div>'+
  '</div>';
 el.addEventListener('click', function(){
  try { sessionStorage.setItem(SCROLL_FLAG, '1'); } catch(e){}
  if(typeof Router !== 'undefined') Router.navigate('/profile');
 });
 return el;
}

/* Settings-Liste s\u00e4ubern + erg\u00e4nzen */
function patchSettingsList(){
 var box = document.getElementById('wa-items');
 if(!box || !box.querySelector('.wa-settings-item')) return;

 REMOVE_NAVS.forEach(function(nav){
  var el = box.querySelector('.wa-settings-item[data-nav="'+nav+'"]');
  if(el) el.remove();
 });

 if(!box.querySelector('[data-lite-add="notifications"]')){
  var supportItem = box.querySelector('.wa-settings-item[data-nav="/support"]');
  var notifEl = buildNotifItem();
  if(supportItem){
   supportItem.parentNode.insertBefore(notifEl, supportItem);
  } else {
   var logoutItem = box.querySelector('.wa-settings-item[data-act="logout"]');
   if(logoutItem) logoutItem.parentNode.insertBefore(notifEl, logoutItem);
   else box.appendChild(notifEl);
  }
 }
}

function toggleSearch(){
 var box = document.getElementById('wa-items');
 var searchWrap = document.querySelector('.wa-search');
 if(!box || !searchWrap) return;
 searchWrap.style.display = box.querySelector('.wa-settings-item') ? 'none' : '';
}

/* Auto-Scroll zur Push-Card auf /profile */
function ensureHighlightStyle(){
 if(document.getElementById('gl-push-highlight-css')) return;
 var s = document.createElement('style');
 s.id = 'gl-push-highlight-css';
 s.textContent =
  '@keyframes glPushPulse{'+
   '0%,100%{box-shadow:0 0 0 0 rgba(59,130,246,0)}'+
   '50%{box-shadow:0 0 0 8px rgba(59,130,246,.18)}'+
  '}'+
  '.gl-push-highlight{animation:glPushPulse 1.6s ease-in-out 2;border-radius:12px}';
 document.head.appendChild(s);
}

function tryScrollToPush(){
 var flag;
 try { flag = sessionStorage.getItem(SCROLL_FLAG); } catch(e){}
 if(flag !== '1') return false;
 if(location.pathname !== '/profile') return false;

 var card = document.getElementById('push-settings-card');
 if(!card) return false;

 try { sessionStorage.removeItem(SCROLL_FLAG); } catch(e){}
 ensureHighlightStyle();

 setTimeout(function(){
  card.scrollIntoView({behavior:'smooth', block:'center'});
  card.classList.add('gl-push-highlight');
  setTimeout(function(){ card.classList.remove('gl-push-highlight'); }, 3500);
 }, 100);
 return true;
}

/* Observer: deckt Settings-Patch + Auto-Scroll ab */
var _obs = new MutationObserver(function(){
 var path = location.pathname;
 if(path === '/dashboard'){
  var box = document.getElementById('wa-items');
  if(box && box.querySelector('.wa-settings-item')) patchSettingsList();
  toggleSearch();
 } else if(path === '/profile'){
  tryScrollToPush();
 }
});
_obs.observe(document.body, {childList:true, subtree:true});

/* Polling-Backup f\u00fcr beide Szenarien */
setInterval(function(){
 var path = location.pathname;
 if(path === '/dashboard'){
  var box = document.getElementById('wa-items');
  if(box && box.querySelector('.wa-settings-item')) patchSettingsList();
  toggleSearch();
 } else if(path === '/profile'){
  tryScrollToPush();
 }
}, 800);

})();
