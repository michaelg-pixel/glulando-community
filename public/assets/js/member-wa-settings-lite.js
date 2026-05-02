/**
 * member-wa-settings-lite.js v1.4
 * Lite-Cleanup der Member-Settings-Liste im WA-Dashboard
 *
 * - Entfernt: Credits, Gamification, Freunde einladen
 * - F\u00fcgt hinzu: Benachrichtigungen \u2192 /profile + Auto-Scroll zur Push-Card
 * - Member-Profil ohne Admin-Sidebar (immersive) + Back-Button
 *
 * v1.3: CSS-Klasse mit !important + Layout.hideShell() statt inline-styles
 * v1.4: Back-Button cleanup auch auf /dashboard \u2014 manageProfileShell()
 *       wurde dort nicht aufgerufen, deshalb hing der Button fest.
 *
 * Cache-bust: 20260502-v2046
 */
(function(){
'use strict';

var REMOVE_NAVS = ['/credits', '/rewards', '/referral'];
var SCROLL_FLAG = 'gl_scroll_to_push';
var IMMERSIVE_CLASS = 'gl-mem-profile-immersive';
var _shellHidden = false;

function isMember(){
 var r = (typeof State !== 'undefined' && State.user && State.user.role) || '';
 return r !== 'admin' && r !== 'superadmin';
}

/* ========== Settings-Liste ========== */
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
  if(supportItem) supportItem.parentNode.insertBefore(notifEl, supportItem);
  else {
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

/* ========== CSS injizieren (immersive + Highlight) ========== */
function ensureCSS(){
 if(document.getElementById('gl-lite-settings-css')) return;
 var s = document.createElement('style');
 s.id = 'gl-lite-settings-css';
 s.textContent =
  '@keyframes glPushPulse{0%,100%{box-shadow:0 0 0 0 rgba(59,130,246,0)}50%{box-shadow:0 0 0 8px rgba(59,130,246,.18)}}'+
  '.gl-push-highlight{animation:glPushPulse 1.6s ease-in-out 2;border-radius:12px}'+
  'body.'+IMMERSIVE_CLASS+' .sidebar,'+
  'body.'+IMMERSIVE_CLASS+' .topbar{display:none !important}'+
  'body.'+IMMERSIVE_CLASS+' .main-content{margin-left:0 !important}'+
  'body.'+IMMERSIVE_CLASS+' #page-content{padding:60px 16px 80px !important;max-width:none !important}'+
  '#gl-profile-back{position:fixed;top:14px;left:14px;z-index:10000;background:#fff;'+
   'color:#0f172a;padding:8px 14px;border-radius:8px;border:1px solid #e2e8f0;'+
   'font-size:13px;font-weight:600;box-shadow:0 2px 6px rgba(0,0,0,.06);cursor:pointer;'+
   'display:inline-flex;align-items:center;gap:6px;font-family:inherit}'+
  '#gl-profile-back:hover{background:#f8fafc}';
 document.head.appendChild(s);
}

/* ========== Auto-Scroll zur Push-Card ========== */
function tryScrollToPush(){
 var flag;
 try { flag = sessionStorage.getItem(SCROLL_FLAG); } catch(e){}
 if(flag !== '1' || location.pathname !== '/profile') return;
 var card = document.getElementById('push-settings-card');
 if(!card) return;

 try { sessionStorage.removeItem(SCROLL_FLAG); } catch(e){}
 setTimeout(function(){
  card.scrollIntoView({behavior:'smooth', block:'center'});
  card.classList.add('gl-push-highlight');
  setTimeout(function(){ card.classList.remove('gl-push-highlight'); }, 3500);
 }, 100);
}

/* ========== Member-Profil immersive ========== */
function ensureBackBtn(){
 if(document.getElementById('gl-profile-back')) return;
 var btn = document.createElement('button');
 btn.id = 'gl-profile-back';
 btn.type = 'button';
 btn.innerHTML = '\u2190 Zur\u00fcck';
 btn.addEventListener('click', function(){
  if(typeof Router !== 'undefined') Router.navigate('/dashboard');
 });
 document.body.appendChild(btn);
}

function removeBackBtn(){
 var b = document.getElementById('gl-profile-back');
 if(b) b.remove();
}

function manageProfileShell(){
 var path = location.pathname;
 var shouldHide = isMember() && path === '/profile';

 if(shouldHide){
  if(!_shellHidden){
   document.body.classList.add(IMMERSIVE_CLASS);
   if(typeof Layout !== 'undefined' && Layout.hideShell) Layout.hideShell();
   _shellHidden = true;
  }
  ensureBackBtn();
 } else {
  /* v1.4: cleanup auch wenn _shellHidden noch false war (z.B. nach Refresh) */
  if(_shellHidden){
   document.body.classList.remove(IMMERSIVE_CLASS);
   if(typeof Layout !== 'undefined' && Layout.showShell) Layout.showShell();
   _shellHidden = false;
  }
  /* Back-Button immer entfernen wenn nicht auf /profile */
  removeBackBtn();
  /* CSS-Klasse zur Sicherheit entfernen */
  if(document.body.classList.contains(IMMERSIVE_CLASS)){
   document.body.classList.remove(IMMERSIVE_CLASS);
  }
 }
}

/* ========== Tick (Observer + Polling) ========== */
function tick(){
 ensureCSS();
 var path = location.pathname;

 /* v1.4: manageProfileShell IMMER aufrufen, sonst h\u00e4ngt der Back-Button */
 manageProfileShell();

 if(path === '/dashboard'){
  var box = document.getElementById('wa-items');
  if(box && box.querySelector('.wa-settings-item')) patchSettingsList();
  toggleSearch();
 } else if(path === '/profile'){
  tryScrollToPush();
 }
}

var _obs = new MutationObserver(tick);
_obs.observe(document.body, {childList:true, subtree:true});
setInterval(tick, 600);
ensureCSS();

})();
