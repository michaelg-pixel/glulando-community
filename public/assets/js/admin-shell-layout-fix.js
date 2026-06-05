/**
 * admin-shell-layout-fix.js v2.0 (05.06.2026)
 *
 * WURZEL-FIX (per DevTools verifiziert) fuer den Layout/Scroll-Bug beim
 * SPA-Wechsel /admin/home -> /admin/community-autopost.
 *
 * BEFUND im Bug-Zustand:
 *   body { position: fixed; height: ~695px; top: -1531px (Scroll-Lock) }
 *   -> #app (3758px hoch) wird oben abgeschnitten + Dokument nicht scrollbar.
 *   margin-left/overflow waren alle korrekt -> es war NICHT das Layout, sondern
 *   ein haengender Body-Scroll-LOCK (position:fixed + top:-Npx), wie ihn
 *   Sidebar-Open / iOS-Scroll-Lock / Immersive-Reste setzen. Beim Refresh wird
 *   der Body frisch ohne Lock gebaut -> deshalb war Refresh immer ok.
 *
 * LOESUNG:
 *  (A) gl-admin-shell-Klasse ab Frame 1 in den .layout-Wrapper (Layout.shell-Wrap)
 *      -> horizontales Layout timing-frei korrekt.
 *  (B) unlockBody(): entfernt auf Admin-Seiten einen haengenden Body-Lock
 *      (position/top/height/overflow/width inline zuruecksetzen) + State.sidebarOpen
 *      false. Laeuft via Layout.shell-Wrap (vor Render), Router-Hook (nach Render)
 *      und kurzem Sicherheitsnetz. Idempotent.
 *
 * Muss NACH app.js laden.
 */
(function(){
'use strict';

function isAdminPath(){
 var p = location.pathname;
 return p === '/admin' || p.indexOf('/admin/') === 0
     || p === '/dashboard' || p.indexOf('/posts/') === 0 || p === '/profile';
}

function isAdminUser(){
 try{
  var r = (window.State && State.user && State.user.role) || '';
  return r === 'admin' || r === 'superadmin';
 }catch(e){ return false; }
}

// Haengenden Body-Scroll-Lock loesen (position:fixed/top:-Npx/height/overflow).
function unlockBody(){
 if(!isAdminPath()) return;
 var b = document.body;
 if(!b) return;
 var cs = getComputedStyle(b);
 // Nur eingreifen, wenn tatsaechlich gesperrt (vermeidet unnoetige Reflows).
 var locked = cs.position === 'fixed'
   || b.style.position === 'fixed'
   || b.style.top !== ''
   || b.style.height !== ''
   || cs.overflowY === 'hidden'
   || b.style.overflow === 'hidden';
 if(!locked) return;
 b.style.position = '';
 b.style.top = '';
 b.style.left = '';
 b.style.right = '';
 b.style.bottom = '';
 b.style.width = '';
 b.style.height = '';
 b.style.overflow = '';
 b.style.overflowY = '';
 // Sidebar-Lock-Flag zuruecksetzen, falls Layout.openSidebar es gesetzt hat.
 try{ if(window.State) State.sidebarOpen = false; }catch(e){}
}

function wrap(){
 if(typeof Layout==='undefined' || !Layout.shell){ setTimeout(wrap,40); return; }
 if(Layout._adminShellWrapped) return;
 Layout._adminShellWrapped = true;

 var _shell = Layout.shell.bind(Layout);
 Layout.shell = function(){
  var html = _shell();
  if(isAdminUser() && typeof html === 'string' && html.indexOf('gl-admin-shell')===-1){
   html = html.replace('<div class="layout">', '<div class="layout gl-admin-shell">');
  }
  // Vor dem Render schon mal entsperren (haengender Lock von der Vorseite).
  unlockBody();
  return html;
 };
}

// Router-Hook: nach jedem Resolve (Render fertig) entsperren.
function hook(){
 if(typeof Router==='undefined' || !Router.resolve){ setTimeout(hook,80); return; }
 if(Router._shellUnlockHooked) return;
 Router._shellUnlockHooked = true;
 var _o = Router.resolve.bind(Router);
 Router.resolve = async function(){
  unlockBody();
  var r = await _o();
  unlockBody();
  return r;
 };
}

wrap();
hook();
window.addEventListener('popstate', unlockBody);

// Kurzes Sicherheitsnetz: ~10 Frames nach Navigation nachziehen.
['pushState','replaceState'].forEach(function(m){
 var _o = history[m];
 if(_o && !history['_shellUnlock_'+m]){
  history['_shellUnlock_'+m] = true;
  history[m] = function(){
   var r = _o.apply(this, arguments);
   var n = 0;
   (function loop(){ unlockBody(); if(++n < 10) requestAnimationFrame(loop); })();
   return r;
  };
 }
});

unlockBody();

console.log('[AdminShellLayoutFix] v2.0 active (Body-Scroll-Lock-Unlock)');
})();
