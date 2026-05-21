/**
 * admin-autopost-rail-fix.js v1.0 (21.05.2026)
 *
 * FIX: /admin/community-autopost - Icon-Rail links sitzt beim SPA-Eintritt
 * falsch (nicht ganz links / dark-Sidebar sichtbar), erst nach manuellem
 * Refresh korrekt. Ursache: bei SPA-Navigation existiert #admin-rail bereits
 * (data-lite-v=40) -> admin-layout-rail.js::injectRail() macht nur
 * updateActive() und RE-POSITIONIERT NICHT. Steht admin-light/DOM-Reihenfolge
 * beim Eintritt nicht, bleibt es bis zum Reload falsch.
 *
 * Loesung (analog zum v2.9 FOUC-Fix derselben Seite):
 *  - Im Router-Hook VOR dem Render (Pre-Phase) Layout erzwingen.
 *  - AdminRail.inject() erneut aufrufen (setzt admin-light + injectCSS).
 *  - #admin-rail defensiv direkt VOR .main-content einsortieren, falls
 *    die Flex-Reihenfolge verrutscht ist.
 *  - Idempotent, kein CSS, mobil unkritisch (Rail ist <=768px ausgeblendet).
 *
 * Laedt NACH admin-layout-rail.js + admin-rail-bot-cleanup.js.
 */
(function(){
'use strict';

function isAP(){ return location.pathname === '/admin/community-autopost'; }

function fix(){
 if(!isAP()) return;
 // 1) admin-light + Rail sicherstellen (kapselt forceLight + injectCSS)
 try{ if(window.AdminRail && window.AdminRail.inject) window.AdminRail.inject(); }catch(e){}
 // 2) Flex-Reihenfolge garantieren: Rail muss vor .main-content stehen
 var layout = document.querySelector('.layout');
 var rail   = document.getElementById('admin-rail');
 var mc     = document.querySelector('.main-content');
 if(layout && rail && mc){
  // mc folgt rail? (4 = DOCUMENT_POSITION_FOLLOWING) -> sonst neu einsortieren
  if(!(rail.compareDocumentPosition(mc) & 4)){
   layout.insertBefore(rail, mc);
  }
 }
}

function hook(){
 if(typeof Router === 'undefined' || !Router.resolve){ setTimeout(hook, 80); return; }
 if(Router._apRailFixHooked) return;
 Router._apRailFixHooked = true;
 var _o = Router.resolve.bind(Router);
 Router.resolve = async function(){
  if(isAP()) fix();                         // VOR Render -> kein falscher Erstpaint
  var r = await _o();
  if(isAP()){ fix(); requestAnimationFrame(fix); } // nach Render + naechster Frame
  return r;
 };
}

hook();
window.addEventListener('popstate', function(){ requestAnimationFrame(fix); });
fix();

console.log('[AutopostRailFix] v1.0 active');
})();
