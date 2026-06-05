/**
 * admin-autopost-rail-fix.js v2.0 (05.06.2026)
 *
 * v2.0: Layout-Wurzelursache wird jetzt strukturell in
 *   admin-autopost-restructure.js v5.0 geloest (statisches body.ap-page CSS,
 *   greift ab Frame 1). Dieser Patch ist daher entschlackt:
 *   - Der aggressive Scroll-Reset (scrollTop=0 / window.scrollTo ueber 14 Frames)
 *     ist ENTFERNT -> er verhinderte normales Scrollen kurz nach dem Eintritt.
 *   - Bleibt nur die defensive Rail-Einsortierung (Rail VOR .main-content) +
 *     admin-light-Absicherung als Backup zur Hook-Kette. Idempotent, mobil unkritisch.
 *
 * Laedt NACH admin-layout-rail.js + admin-rail-bot-cleanup.js.
 */
(function(){
'use strict';

function isAP(){ return location.pathname === '/admin/community-autopost'; }

function adminOK(){
 try{
  return !window.State || !State.user ||
         State.user.role === 'admin' || State.user.role === 'superadmin';
 }catch(e){ return true; }
}

function fix(){
 if(!isAP() || !adminOK()) return;

 var b = document.body, d = document.documentElement;

 // 1) admin-light defensiv erzwingen (State.user-null-Frame).
 if(!b.classList.contains('admin-light')){
  b.classList.add('admin-light');
  b.classList.remove('dark');
  d.classList.remove('dark');
 }

 // 2) Kanonischer Pfad: Rail + CSS sicherstellen (no-op wenn ok).
 try{ if(window.AdminRail && window.AdminRail.inject) window.AdminRail.inject(); }catch(e){}

 var layout = document.querySelector('.layout');
 var rail   = document.getElementById('admin-rail');
 var mc     = document.querySelector('.main-content');

 // 3) Flex-Reihenfolge: Rail VOR .main-content.
 if(layout && rail && mc){
  if(!(rail.compareDocumentPosition(mc) & 4)){
   layout.insertBefore(rail, mc);
  }
 }
}

// Self-healing: kurzes Settle-Fenster (~8 Frames), dann stoppen.
// KEIN Scroll-Reset mehr (siehe v2.0).
function settle(){
 if(!isAP()) return;
 var n = 0;
 (function loop(){
  fix();
  if(++n < 8 && isAP()) requestAnimationFrame(loop);
 })();
}

// Router-Hook: VOR Render (kein falscher Erstpaint) + Settle nach Render.
function hook(){
 if(typeof Router === 'undefined' || !Router.resolve){ setTimeout(hook, 80); return; }
 if(Router._apRailFixHooked) return;
 Router._apRailFixHooked = true;
 var _o = Router.resolve.bind(Router);
 Router.resolve = async function(){
  if(isAP()) fix();
  var r = await _o();
  if(isAP()) settle();
  return r;
 };
}

hook();
window.addEventListener('popstate', settle);
settle();

console.log('[AutopostRailFix] v2.0 active (Scroll-Reset entfernt, Layout-Fix in restructure v5.0)');
})();
