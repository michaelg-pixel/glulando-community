/**
 * member-perks-active-mount-fix.js v1.0
 * Fix: Eingeloeste Perks-Pills ("2x Punkte aktiv" / "2x Referral-Punkte")
 * erscheinen beim ersten /dashboard-Mount erst nach manuellem Refresh.
 *
 * Ursache: Race-Condition zwischen member-perks-active (rendert in #wa-ct)
 * und WaContent.open() (ueberschreibt #wa-ct.innerHTML komplett).
 * Der eigene 1500ms-Polling-Loop von member-perks-active holt es erst spaeter zurueck.
 *
 * Loesung:
 * 1. Hook in WaContent.open → nach jedem open() ein simuliertes API.post auf
 *    /gamification/redeem feuern? NEIN — wir simulieren stattdessen einen
 *    visibilitychange + setzen lastFetch zurueck.
 * 2. Initiale Retry-Timeouts (200/500/1000ms) nach Dashboard-Mount.
 *
 * Trick: Da renderStatus() in member-perks-active private ist, triggern wir
 * den visibilitychange-Listener (der dort registriert ist), der refreshPerks()
 * + dadurch renderStatus() aufruft.
 *
 * Lite-only. Patch-File-Architektur. ~80 Zeilen.
 */
(function(){
'use strict';

var hooked = false;
var lastTrigger = 0;

function fireRefresh(){
    var now = Date.now();
    if(now - lastTrigger < 250) return; // Debounce: keine Spam-Refreshes
    lastTrigger = now;
    // Simuliere Tab-Focus → triggert refreshPerks(false) in member-perks-active
    try{
        document.dispatchEvent(new Event('visibilitychange'));
    }catch(e){}
}

function hookWaContent(){
    if(hooked) return;
    if(typeof window.WaContent === 'undefined' || !window.WaContent.open) return;
    hooked = true;

    var origOpen = window.WaContent.open;
    window.WaContent.open = function(){
        var r = origOpen.apply(this, arguments);
        // Nach Slot-Wechsel: kurze Verzoegerung, dann Re-Render-Trigger
        setTimeout(fireRefresh, 120);
        setTimeout(fireRefresh, 500);
        return r;
    };
}

function isMember(){
    return typeof State !== 'undefined' && State.user && State.user.role === 'member';
}

function init(){
    if(!isMember()) return;

    // Direkt versuchen + retry alle 200ms bis WaContent da ist
    hookWaContent();
    if(!hooked){
        var iv = setInterval(function(){
            hookWaContent();
            if(hooked) clearInterval(iv);
        }, 200);
        setTimeout(function(){ clearInterval(iv); }, 10000); // max 10s
    }

    // Initiale Retries beim Mount (falls /dashboard direkt geladen wird)
    if(location.pathname === '/dashboard'){
        [400, 900, 1600].forEach(function(t){
            setTimeout(fireRefresh, t);
        });
    }
}

// Boot-Wartung: erst starten wenn State.user verfuegbar
var bootInt = setInterval(function(){
    if(typeof State !== 'undefined' && State.user){
        clearInterval(bootInt);
        init();
    }
}, 500);
setTimeout(function(){ clearInterval(bootInt); }, 15000);

// Bei Route-Wechsel zu /dashboard ebenfalls retriggern
var lastPath = location.pathname;
setInterval(function(){
    var p = location.pathname;
    if(p !== lastPath){
        lastPath = p;
        if(p === '/dashboard' && isMember()){
            [400, 900, 1600].forEach(function(t){ setTimeout(fireRefresh, t); });
        }
    }
}, 400);

})();
