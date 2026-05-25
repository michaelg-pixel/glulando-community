/**
 * admin-autopost-rail-fix.js v1.1 (25.05.2026)
 *
 * FIX: /admin/community-autopost - beim SPA-Eintritt (z.B. von /admin/home)
 * sitzt die Icon-Rail nicht ganz links / dunkle .sidebar blitzt auf,
 * erst nach manuellem Refresh korrekt.
 *
 * Ursache v1.0 (unzureichend): Fix lief nur an den Router-Hook gekoppelt.
 * Lief AdminRail.inject() in einem Frame, in dem State.user noch nicht
 * gesetzt war, returnte injectRail() VOR forceLight() -> body.admin-light
 * fehlte -> .sidebar (display:none nur unter admin-light) wurde sichtbar
 * und schob die Rail nach rechts. Ein einzelner rAF reichte nicht.
 *
 * Loesung v1.1 (self-healing, hook-unabhaengig):
 *  - body.admin-light wird DEFENSIV selbst gesetzt (deckt den Frame ab,
 *    in dem State.user noch null ist) - nur fuer Admin/SuperAdmin.
 *  - AdminRail.inject() zusaetzlich (kanonischer Pfad: CSS + Rail-Rebuild).
 *  - Rail defensiv direkt VOR .main-content einsortieren (Flex-Reihenfolge).
 *  - Kurzes Settle-Fenster (~12 Frames) faengt asynchrones Laden von
 *    State.user + spaet komponierte Router-Wrapper ab, ohne Dauer-Loop.
 *  - Idempotent, kein eigenes CSS, mobil unkritisch (Rail <=768px hidden).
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

 // 1) admin-light defensiv erzwingen (deckt State.user-null-Frame ab,
 //    in dem AdminRail.injectRail() frueh returnt und forceLight ausfaellt).
 //    Ohne admin-light bleibt die dunkle .sidebar sichtbar (-> Rail nicht links).
 var b = document.body, d = document.documentElement;
 if(!b.classList.contains('admin-light')){
  b.classList.add('admin-light');
  b.classList.remove('dark');
  d.classList.remove('dark');
 }

 // 2) Kanonischer Pfad: Rail + CSS sicherstellen (no-op wenn schon ok).
 try{ if(window.AdminRail && window.AdminRail.inject) window.AdminRail.inject(); }catch(e){}

 // 3) Flex-Reihenfolge garantieren: Rail muss VOR .main-content stehen.
 var layout = document.querySelector('.layout');
 var rail   = document.getElementById('admin-rail');
 var mc      = document.querySelector('.main-content');
 if(layout && rail && mc){
  // 4 = DOCUMENT_POSITION_FOLLOWING -> mc folgt rail (= korrekt). Sonst neu.
  if(!(rail.compareDocumentPosition(mc) & 4)){
   layout.insertBefore(rail, mc);
  }
 }
}

// Self-healing: ~12 Frames lang nachziehen, dann stoppen (kein Dauer-Loop).
function settle(){
 if(!isAP()) return;
 var n = 0;
 (function loop(){
  fix();
  if(++n < 12 && isAP()) requestAnimationFrame(loop);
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

console.log('[AutopostRailFix] v1.1 active');
})();
