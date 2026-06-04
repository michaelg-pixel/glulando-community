/**
 * admin-home-pc-reset-patch.js v1.0
 * FIX: Beim ERSTEN SPA-Wechsel von /admin/home auf z.B.
 *      /admin/community-autopost ist die Zielseite nicht scrollbar und
 *      der Inhalt verschoben - erst ein manueller Reload behebt es.
 *
 * Ursache: Der /admin/home-Handler (admin-home.js) setzt harte Inline-Styles
 *          direkt auf #page-content:
 *            el.style.cssText='padding:0!important;...;overflow-y:auto!important;
 *                              background:#f0f2f5!important;'
 *          Zurueckgesetzt wird das nur per setInterval(1000ms) und nur, wenn
 *          /admin/home bereits verlassen wurde. Beim ersten Navigieren greift
 *          das Reset zu spaet (bis zu 1s) bzw. der Folge-Render erbt die
 *          fremden Inline-Styles -> Layout/Scroll kaputt bis Reload.
 *
 * Loesung (hook-basiert, synchron vor Render):
 *  - An Router.resolve haengen: wenn Ziel-Route != /admin/home, die von
 *    admin-home.js gesetzten Inline-Styles auf #page-content entfernen,
 *    BEVOR die naechste Seite rendert.
 *  - Idempotent, keine grosse Datei veraendert, mobil unkritisch.
 *
 * Laedt NACH admin-home.js + admin-home-scroll-fix.js.
 */
(function(){
'use strict';

function resetPageContent(){
 if(location.pathname === '/admin/home') return;
 var pc = document.getElementById('page-content');
 if(!pc) return;
 // Nur zuruecksetzen, wenn admin-home.js seine Inline-Styles hinterlassen hat.
 // (cssText vorhanden + typische Marker -> sicher von admin-home.js).
 var cs = pc.style.cssText;
 if(cs && (cs.indexOf('#f0f2f5') !== -1 || cs.indexOf('overflow-y') !== -1)){
  pc.style.cssText = '';
 }
}

// Router-Hook: VOR + NACH Resolve zuruecksetzen (vor Render greift sofort).
function hook(){
 if(typeof Router === 'undefined' || !Router.resolve){ setTimeout(hook, 80); return; }
 if(Router._pcResetHooked) return;
 Router._pcResetHooked = true;
 var _o = Router.resolve.bind(Router);
 Router.resolve = async function(){
  resetPageContent();
  var r = await _o();
  resetPageContent();
  return r;
 };
}

hook();
window.addEventListener('popstate', resetPageContent);
resetPageContent();
})();
