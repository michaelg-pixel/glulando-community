/**
 * member-wa-feed-fix.js v1.0
 * Fixes: 1) Compose toggle, 2) Hide + FAB, 3) Hide Home btn, 4) Hide bottom input bar
 */
(function(){
'use strict';

/* 1) Fix compose toggle — delegated click on document level */
document.addEventListener('click', function(e){
 var trigger = e.target.closest('#wfc-compose-btn');
 if(!trigger) return;
 e.preventDefault();
 e.stopPropagation();
 var comp = document.getElementById('wfc-composer');
 if(!comp) return;
 var isOpen = comp.style.display === 'block';
 comp.style.display = isOpen ? 'none' : 'block';
 if(!isOpen){
  var ta = document.getElementById('wfc-ta');
  if(ta) setTimeout(function(){ ta.focus(); }, 50);
 }
}, true); /* useCapture=true to fire before other handlers */

/* Cancel button */
document.addEventListener('click', function(e){
 if(!e.target.closest('#wfc-cancel')) return;
 var comp = document.getElementById('wfc-composer');
 if(comp) comp.style.display = 'none';
}, true);

/* 2+3+4) Hide FAB, Home button, bottom input bar when card feed is active */
var _fixCss = document.createElement('style');
_fixCss.textContent = [
 /* Hide Home button for members */
 'body:not(.ah-active) .wa-shell a[href="/admin/home"],' +
 'body:not(.ah-active) .topbar a[href="/admin/home"],' +
 '.wa-shell .wa-mob-tabs button[data-s="settings"] ~ a[href="/admin/home"],' +
 'a.wa-back-home[href="/admin/home"]{ display:none !important }',
 /* Hide the left-arrow Home link for members */
 '.wa-shell ~ a[data-link][href="/admin/home"]{ display:none !important }',
 /* Member: hide "Home" link in top-left corner */
 'body:not(.ah-active) a[data-link][href="/admin/home"]{ display:none !important }',
].join('\n');
document.head.appendChild(_fixCss);

/* Runtime: hide FAB + bottom input bar when wfc-feed is active */
setInterval(function(){
 var cardFeed = document.getElementById('wfc-feed');
 var fab = document.getElementById('wa-fab');
 var foot = document.querySelector('.wa-ct-foot');
 
 if(cardFeed){
  /* Card feed is showing — hide FAB and bottom input bar */
  if(fab) fab.style.display = 'none';
  if(foot) foot.style.display = 'none';
 } else {
  /* Not card feed — restore */
  if(fab && fab.style.display === 'none') fab.style.display = '';
  if(foot && foot.style.display === 'none') foot.style.display = '';
 }
}, 300);

/* Hide "← Home" link for member role */
var _homeInt = setInterval(function(){
 if(typeof State === 'undefined' || !State.user) return;
 var role = State.user.role;
 if(role === 'admin' || role === 'superadmin') { clearInterval(_homeInt); return; }
 /* Member — hide all Home-links */
 document.querySelectorAll('a[href="/admin/home"], a[href*="Home"]').forEach(function(a){
  if(a.textContent.trim().includes('Home') || a.getAttribute('href') === '/admin/home'){
   a.style.display = 'none';
  }
 });
 /* Hide the top-left "← Home" button */
 var backHome = document.querySelector('a[data-link]');
 if(backHome && backHome.textContent.trim().includes('Home')){
  backHome.style.display = 'none';
 }
}, 500);

})();
