/**
 * admin-autopilot-redirect-patch.js v1.0
 * FIX: Autopilot-Report-Push (autopilot_report) + veraltete Links zeigen auf
 *      /admin/autopilot — diese Route existiert nicht (Autopilot-Panel lebt
 *      unter /admin/home) -> "Seite nicht gefunden". Leitet sauber um.
 *      Greift sowohl beim direkten Aufruf (z.B. aus Push) als auch bei
 *      spaeterer In-App-Navigation.
 */
(function(){
'use strict';
if (typeof Router === 'undefined' || !Router.add) return;

function redirect(){
    try { Router.navigate('/admin/home'); }
    catch(e){ location.replace('/admin/home'); }
}

// 1) Route registrieren, damit kein 404-Handler greift
Router.add('/admin/autopilot', function(){ redirect(); }, { auth: true });

// 2) Falls die Seite direkt via Push geoeffnet wurde (Router evtl. schon
//    durchlaufen), sofort umleiten.
if (location.pathname === '/admin/autopilot') {
    if (document.readyState === 'complete') redirect();
    else window.addEventListener('load', redirect);
}
})();
