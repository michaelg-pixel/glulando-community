/**
 * member-wa-feed-fix.js v3.0
 * v3.0: KEIN Compose-Handler mehr (Original in feed-cards-patch reicht)
 *       Nur: Home-Button hide + FAB hide + Footer-Input hide
 */
(function(){
'use strict';

/* ── CSS: Home Button komplett verstecken fuer Members ── */
var s = document.createElement('style');
s.id = 'wa-feed-fix-css-v3';
s.textContent = '#ah-back-btn{display:none!important}';
document.head.appendChild(s);

/* ── Runtime: Dashboard-Layout-Fixes ── */
setInterval(function(){
 if(location.pathname !== '/dashboard') return;
 if(typeof State === 'undefined' || !State.user) return;
 var role = State.user.role;

 /* Home-Button entfernen (fuer alle Rollen auf /dashboard) */
 var hb = document.getElementById('ah-back-btn');
 if(hb) hb.remove();

 /* Fuer Members: zusaetzlich alle Home-Links verstecken */
 if(role !== 'admin' && role !== 'superadmin'){
  document.querySelectorAll('a[data-link]').forEach(function(a){
   var txt = a.textContent.trim();
   var href = a.getAttribute('href') || '';
   if(txt === 'Home' || txt.indexOf('Home') === 0 || href === '/admin/home'){
    a.style.display = 'none';
   }
  });
 }

 /* FAB verstecken */
 var fab = document.getElementById('wa-fab');
 if(fab) fab.style.display = 'none';

 /* Bottom-Input-Bar verstecken wenn Card-Feed aktiv */
 if(document.getElementById('wfc-feed')){
  var foot = document.querySelector('.wa-ct-foot');
  if(foot) foot.style.display = 'none';
 }
}, 300);

})();
