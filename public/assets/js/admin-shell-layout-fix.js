/**
 * admin-shell-layout-fix.js v2.1 (05.06.2026)
 *
 * WURZEL-FIX (per DevTools verifiziert) fuer den Layout/Scroll-Bug beim
 * SPA-Wechsel zwischen Admin-Seiten (/home -> /community-autopost).
 *
 * BEFUND (schrittweise per DevTools):
 *  1) body war position:fixed + top:-Npx (Scroll-Lock) -> v2.0 entfernt das.
 *  2) DANACH: body { display:flex; flex-direction:column; min-height:100vh }
 *     inline gesetzt (Fremd-Patch, vmtl. cw*-Klassen). Ein Flex-Column-Body
 *     macht das .layout/#app-Kind zum Flex-Item mit impliziter min-height ->
 *     Dokument-Scroll bricht (sichtbar: schmal=scrollbar, breit=nicht,
 *     oben abgeschnitten). app.css definiert den Body NICHT als Flex-Container,
 *     d.h. dieser Inline-Stil ist ein Artefakt und darf auf Admin-Seiten weg.
 *
 * LOESUNG:
 *  (A) gl-admin-shell-Klasse ab Frame 1 in den .layout-Wrapper (Layout.shell-Wrap)
 *      -> horizontales Layout timing-frei korrekt.
 *  (B) unlockBody(): neutralisiert auf Admin-Seiten einen haengenden Body-
 *      Scroll-Lock UND einen haengenden Flex/Height-Inline-Stil
 *      (position/top/height/overflow/display/flex-direction/min-height).
 *      Laeuft via Layout.shell-Wrap (vor Render), Router-Hook (nach Render),
 *      pushState-Burst (~10 Frames) und MutationObserver auf body[style].
 *      Idempotent, nur Inline-Styles, kein Klassen-Eingriff.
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

var _cleaning = false;

// Haengende Body-Inline-Styles neutralisieren (Scroll-Lock + Flex/Height-Artefakt).
function unlockBody(){
 if(!isAdminPath()) return;
 var b = document.body;
 if(!b) return;
 var st = b.style;
 // Pruefen, ob ueberhaupt einer der stoerenden Inline-Styles gesetzt ist.
 var dirty = st.position === 'fixed'
   || st.top !== '' || st.bottom !== '' || st.left !== '' || st.right !== ''
   || st.height !== ''
   || st.overflow === 'hidden' || st.overflowY === 'hidden'
   || st.display === 'flex'
   || st.flexDirection !== ''
   || st.minHeight !== '';
 if(!dirty) return;

 _cleaning = true;
 // Scroll-Lock
 st.position = '';
 st.top = '';
 st.left = '';
 st.right = '';
 st.bottom = '';
 st.width = '';
 st.height = '';
 st.overflow = '';
 st.overflowY = '';
 // Flex/Height-Artefakt (Body ist im Original KEIN Flex-Container)
 st.display = '';
 st.flexDirection = '';
 st.minHeight = '';
 _cleaning = false;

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
  unlockBody();
  return html;
 };
}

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

// MutationObserver: faengt einen Fremd-Patch, der body[style] SPAETER wieder setzt.
try{
 var mo = new MutationObserver(function(){
  if(_cleaning) return;          // eigene Aenderung nicht re-triggern
  if(isAdminPath()) unlockBody();
 });
 mo.observe(document.body, { attributes:true, attributeFilter:['style'] });
}catch(e){}

unlockBody();

console.log('[AdminShellLayoutFix] v2.1 active (Body-Lock + Flex/Height-Artefakt-Unlock)');
})();
