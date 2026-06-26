/**
 * admin-autopost-mobile-nav-fix.js v1.0 (26.06.2026)
 *
 * BUG: Auf /admin/community-autopost oeffnet sich auf Mobile die Sidebar,
 *   aber ein Tipp auf eine Kategorie bewirkt nichts. Ursache: Auf der
 *   Autopost-Seite laufen mehrere konkurrierende Router.resolve-Hooks +
 *   Dauer-Intervalle (restructure 600ms, rail-fix settle, layout-rail).
 *   Der #ams-nav-Klickhandler macht closeSidebar() -> setTimeout(120ms) ->
 *   Router.navigate(). In diesem Fenster feuert ein Reflow/Re-Render und
 *   verschluckt die Navigation -> Klick wirkt "tot".
 *
 * FIX: Auf der Autopost-Seite faengt ein eigener Capture-Listener Klicks auf
 *   #ams-nav-Eintraege ab und navigiert SOFORT (ohne 120ms-Verzoegerung),
 *   bevor die konkurrierenden Hooks dazwischenfunken. Idempotent, nur Mobile,
 *   nur Autopost-Seite. Aendert keine bestehende Datei.
 *
 * Laedt NACH admin-mobile-sidebar-sync.js + admin-autopost-rail-fix.js.
 */
(function(){
'use strict';

function isAP(){ return location.pathname === '/admin/community-autopost'; }
function isMob(){ return window.innerWidth <= 768; }

function onCapture(e){
 if(!isAP() || !isMob()) return;
 var item = e.target && e.target.closest && e.target.closest('#ams-nav .ams-i[data-path]');
 if(!item) return;
 var path = item.dataset.path;
 if(!path) return;

 // Eigene, sofortige Navigation -> umgeht das 120ms-Race der Standard-Handler.
 e.preventDefault();
 e.stopPropagation();

 try{ if(typeof Layout !== 'undefined' && Layout.closeSidebar) Layout.closeSidebar(); }catch(_){}

 // Direkt navigieren (kein setTimeout): die konkurrierenden Reflows kommen
 // erst NACH dem pushState/resolve und koennen die Navigation nicht mehr schlucken.
 try{
  if(typeof Router !== 'undefined' && Router.navigate) Router.navigate(path);
  else location.href = path;
 }catch(_){
  location.href = path;
 }
}

// Capture-Phase (true) -> laeuft VOR dem normalen #ams-nav-Click-Handler.
document.addEventListener('click', onCapture, true);

console.log('[AutopostMobileNavFix] v1.0 active');
})();
