/**
 * member-wa-feed-fix.js v2.0
 * v2.0: Robuster Home-Button-Hide + Compose-Toggle-Fix
 * Fixes: 1) Compose toggle, 2) Hide FAB, 3) Hide Home btn, 4) Hide bottom input bar
 */
(function(){
'use strict';

/* ── 1) CSS: Home Button + Layout Fixes ── */
var _fixCss = document.createElement('style');
_fixCss.id = 'wa-feed-fix-css';
_fixCss.textContent = [
 /* Hide Home/KI-Home button on /dashboard for ALL roles */
 '#ah-back-btn { display:none !important }',
 /* Hide topbar completely on /dashboard (backup) */
 'body.wa-dashboard-active .topbar { display:none !important }',
 'body.wa-dashboard-active .sidebar { display:none !important }',
 /* Compose button: ensure clickable */
 '.wfc-compose { cursor:pointer; position:relative; z-index:5; -webkit-tap-highlight-color:transparent }',
 '.wfc-compose * { pointer-events:none }',
 /* Composer panel */
 '.wfc-comp-full { position:relative; z-index:4 }',
 '.wfc-comp-full * { pointer-events:auto }',
].join('\n');
document.head.appendChild(_fixCss);

/* ── 2) Compose Toggle — single delegated handler ── */
document.addEventListener('click', function(e){
 /* Only on /dashboard */
 if(location.pathname !== '/dashboard') return;

 var trigger = e.target.closest('#wfc-compose-btn');
 if(!trigger) return;

 e.preventDefault();
 e.stopPropagation();
 e.stopImmediatePropagation();

 var comp = document.getElementById('wfc-composer');
 if(!comp) return;

 var isOpen = comp.style.display === 'block';
 comp.style.display = isOpen ? 'none' : 'block';

 if(!isOpen){
  var ta = document.getElementById('wfc-ta');
  if(ta) setTimeout(function(){ ta.focus(); }, 80);
 }
}, true);

/* Cancel button */
document.addEventListener('click', function(e){
 if(!e.target.closest('#wfc-cancel')) return;
 var comp = document.getElementById('wfc-composer');
 if(comp) comp.style.display = 'none';
}, true);

/* ── 3) Runtime: body class + hide FAB/footer ── */
setInterval(function(){
 var onDash = location.pathname === '/dashboard';
 document.body.classList.toggle('wa-dashboard-active', onDash);

 if(!onDash) return;

 /* Hide FAB */
 var fab = document.getElementById('wa-fab');
 if(fab) fab.style.display = 'none';

 /* Hide bottom input bar when card feed is active */
 var cardFeed = document.getElementById('wfc-feed');
 if(cardFeed){
  var foot = document.querySelector('.wa-ct-foot');
  if(foot) foot.style.display = 'none';
 }

 /* Hide any Home button that might appear */
 var homeBtn = document.getElementById('ah-back-btn');
 if(homeBtn) homeBtn.style.display = 'none';

 /* Hide topbar + sidebar (belt and suspenders) */
 var tb = document.querySelector('.topbar');
 if(tb && tb.style.display !== 'none') tb.style.display = 'none';
 var sb = document.querySelector('.sidebar');
 if(sb && sb.style.display !== 'none') sb.style.display = 'none';
}, 300);

/* ── 4) Restore layout when leaving /dashboard ── */
var _wasDash = false;
setInterval(function(){
 var on = location.pathname === '/dashboard';
 if(!on && _wasDash){
  document.body.classList.remove('wa-dashboard-active');
  ['sidebar','topbar'].forEach(function(c){
   var e = document.querySelector('.' + c);
   if(e) e.style.display = '';
  });
 }
 _wasDash = on;
}, 400);

})();
