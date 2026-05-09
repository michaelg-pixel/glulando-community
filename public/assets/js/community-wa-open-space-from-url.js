/**
 * community-wa-open-space-from-url.js v1.0
 *
 * Liest ?openSpace=NN aus der URL und oeffnet den Space in der WhatsApp-Shell.
 * Nutzung: Danke-Seite (routes-space-thanks.php) linkt nach DS24-Kauf auf
 *          /dashboard?openSpace={id} — dieser Patch klickt das passende
 *          Sidebar-Item, sodass der Kunde direkt im Space landet, mit
 *          Channel-Sidebar links und Widgets rechts.
 *
 * Mechanik (uebernommen aus member-wa-spaces-strip.js gotoSpace()):
 *   1. Section auf 'channels' wechseln (WaDash.switchSection)
 *   2. Spaces-Strip refreshen (sodass Item gerendert wird)
 *   3. Polling auf .wa-it[data-id="sp-NN"] und click()
 *   4. URL-Param entfernen (kein Re-Trigger bei Reload)
 *
 * Voraussetzungen: WaDash + member-wa-spaces-strip.js geladen.
 */
(function(){
'use strict';

function getParam(){
    try{
        var p = new URLSearchParams(location.search);
        var v = p.get('openSpace');
        return v && /^\d+$/.test(v) ? parseInt(v, 10) : null;
    } catch(e){ return null; }
}

function clearParam(){
    try{
        var u = new URL(location.href);
        u.searchParams.delete('openSpace');
        history.replaceState({}, '', u.pathname + (u.search || '') + (u.hash || ''));
    } catch(e){}
}

function tryOpen(sid){
    var tries = 0;
    var iv = setInterval(function(){
        tries++;

        // WaDash bereit?
        if (typeof WaDash !== 'undefined' && WaDash.switchSection) {
            try { WaDash.switchSection('channels'); } catch(e){}
            if (typeof refreshSpacesStrip === 'function') {
                try { refreshSpacesStrip(); } catch(e){}
            }
            var item = document.querySelector('.wa-it[data-id="sp-' + sid + '"]');
            if (item) {
                clearInterval(iv);
                item.click();
                clearParam();
                return;
            }
        }

        // Timeout nach ~10s — dann aufgeben, Param trotzdem clearen
        if (tries > 50) {
            clearInterval(iv);
            clearParam();
        }
    }, 200);
}

function init(){
    if (location.pathname !== '/dashboard') return;
    var sid = getParam();
    if (!sid) return;

    if (document.readyState === 'complete') {
        setTimeout(function(){ tryOpen(sid); }, 300);
    } else {
        window.addEventListener('load', function(){
            setTimeout(function(){ tryOpen(sid); }, 300);
        });
    }
}

init();
})();
