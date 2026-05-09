/**
 * community-wa-open-space-from-url.js v2.0
 *
 * Liest ?openSpace=NN aus der URL und oeffnet den Space in der WhatsApp-Shell.
 * Nutzung: Danke-Seite (routes-space-thanks.php) linkt nach DS24-Kauf auf
 *          /dashboard?openSpace={id}.
 *
 * v2.0: Race-Condition gefixt. member-dashboard-wa.js ruft beim /dashboard-
 *       Boot zuerst autoOpenCommunity() auf (oeffnet zuletzt aktive Community).
 *       Frueher hat unser Patch parallel switchSection('channels') gerufen —
 *       autoOpenCommunity ueberschrieb danach den rechten Pane mit dem
 *       Community-Feed (= Effekt: "Menue blinkt, aber Space-Feed kommt nicht").
 *
 *       Jetzt phasen-basiert:
 *         1) Warten bis WaDash bereit
 *         2) Warten bis autoOpenCommunity fertig ist (Marker: .wa-show-ct)
 *            ODER 2s Timeout (z.B. wenn keine Community-Mitgliedschaft)
 *         3) Genau einmal WaDash.switchSection('channels')
 *         4) Polling auf .wa-it[data-id="sp-NN"] → click()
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

function waitForWaDash(cb){
    var tries = 0;
    var iv = setInterval(function(){
        if (typeof WaDash !== 'undefined' && WaDash.switchSection) {
            clearInterval(iv);
            cb();
            return;
        }
        if (++tries > 50) { clearInterval(iv); clearParam(); } // ~10s
    }, 200);
}

function waitForInitialOpen(cb){
    // autoOpenCommunity setzt .wa-show-ct auf #wa-shell.
    // Falls keine Community auto-oeffnet (Edge-Case), nach 2s trotzdem weiter.
    var tries = 0;
    var iv = setInterval(function(){
        var shell = document.getElementById('wa-shell');
        if (shell && shell.classList.contains('wa-show-ct')) {
            clearInterval(iv);
            cb();
            return;
        }
        if (++tries > 10) { clearInterval(iv); cb(); } // ~2s Timeout
    }, 200);
}

function pollAndClickItem(sid){
    var tries = 0;
    var iv = setInterval(function(){
        var item = document.querySelector('.wa-it[data-id="sp-' + sid + '"]');
        if (item) {
            clearInterval(iv);
            item.click();
            clearParam();
            return;
        }
        if (++tries > 30) { clearInterval(iv); clearParam(); } // ~6s
    }, 200);
}

function run(sid){
    waitForWaDash(function(){
        waitForInitialOpen(function(){
            // Genau einmal Section wechseln — kein Spam-Loop mehr
            try { WaDash.switchSection('channels'); } catch(e){}
            // Kurze Pause, damit loadSection('channels') die Spaces gerendert hat
            setTimeout(function(){ pollAndClickItem(sid); }, 250);
        });
    });
}

function init(){
    if (location.pathname !== '/dashboard') return;
    var sid = getParam();
    if (!sid) return;

    if (document.readyState === 'complete') {
        run(sid);
    } else {
        window.addEventListener('load', function(){ run(sid); });
    }
}

init();
})();
