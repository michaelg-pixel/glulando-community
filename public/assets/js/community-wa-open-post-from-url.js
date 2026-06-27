/**
 * community-wa-open-post-from-url.js v2.0
 *
 * Liest ?openPost=NN aus der URL und scrollt im NORMALEN Community-Feed
 * (WhatsApp-Shell auf /dashboard) zu diesem Beitrag und hebt ihn kurz hervor.
 *
 * v2.0 (2026-06-27): Verhalten geaendert. Frueher (v1.x) oeffnete der Handler
 *   die ISOLIERTE Post-Detailansicht (WaContent.open type:'feed'). Gewuenscht
 *   ist stattdessen: im regulaeren Feed landen, den Ziel-Post markiert/
 *   hervorgehoben anzeigen. Die Community oeffnet ohnehin automatisch
 *   (autoOpenCommunity -> #wfc-cards mit Bubbles, data-post-id="{id}"). Wir
 *   warten darauf, suchen die Karte, laden bei Bedarf "Mehr laden" nach, bis
 *   sie da ist, scrollen hin und flashen sie kurz gelb an.
 *
 * Nutzung: Push-Notifications (PostBroadcastService) linken auf
 *          /dashboard?openPost={id}.
 */
(function(){
'use strict';

var MAX_LOADMORE = 8; // Sicherheitslimit fuer automatisches Nachladen

function getParam(){
    try{
        var p = new URLSearchParams(location.search);
        var v = p.get('openPost');
        return v && /^\d+$/.test(v) ? parseInt(v, 10) : null;
    } catch(e){ return null; }
}

function clearParam(){
    try{
        var u = new URL(location.href);
        u.searchParams.delete('openPost');
        history.replaceState({}, '', u.pathname + (u.search || '') + (u.hash || ''));
    } catch(e){}
}

/* CSS fuer den Highlight-Flash einmalig injizieren (gl-Praefix). */
function ensureCss(){
    if (document.getElementById('gl-openpost-css')) return;
    var s = document.createElement('style');
    s.id = 'gl-openpost-css';
    s.textContent =
        '@keyframes gl-openpost-flash{0%{background:rgba(0,168,132,.20);box-shadow:0 0 0 2px #00a884}'+
        '70%{background:rgba(0,168,132,.10);box-shadow:0 0 0 2px rgba(0,168,132,.4)}'+
        '100%{background:transparent;box-shadow:none}}'+
        '.gl-openpost-hl{animation:gl-openpost-flash 2.2s ease-out 1;border-radius:10px}';
    document.head.appendChild(s);
}

/* Wartet, bis die Shell + der Community-Feed (#wfc-cards) bereit sind. */
function waitForFeed(cb){
    var tries = 0;
    var iv = setInterval(function(){
        var shell = document.getElementById('wa-shell');
        var cards = document.getElementById('wfc-cards');
        // Community offen (.wa-show-ct) UND Karten-Container vorhanden UND
        // erste Karte bereits gerendert (Lade-Platzhalter ist dann weg).
        if (shell && shell.classList.contains('wa-show-ct') && cards &&
            cards.querySelector('.wfc-card')) {
            clearInterval(iv);
            cb(true);
            return;
        }
        if (++tries > 75) { clearInterval(iv); cb(false); } // ~15s
    }, 200);
}

function findCard(pid){
    var cards = document.getElementById('wfc-cards');
    if (!cards) return null;
    return cards.querySelector('.wfc-card[data-post-id="' + pid + '"]');
}

/* Scrollt zur Karte und hebt sie kurz hervor. */
function highlight(card){
    ensureCss();
    try { card.scrollIntoView({ behavior: 'smooth', block: 'center' }); } catch(e){ card.scrollIntoView(); }
    card.classList.remove('gl-openpost-hl');
    // Reflow erzwingen, damit die Animation auch bei wiederholtem Lauf greift
    void card.offsetWidth;
    card.classList.add('gl-openpost-hl');
    setTimeout(function(){ card.classList.remove('gl-openpost-hl'); }, 2400);
}

/* Sucht die Karte; wenn nicht da, klickt "Mehr laden" und versucht erneut. */
function locate(pid, attempts){
    var card = findCard(pid);
    if (card) { highlight(card); clearParam(); return; }

    if (attempts >= MAX_LOADMORE) { clearParam(); return; } // Post nicht im Feed

    var lm = document.getElementById('wfc-loadmore');
    // "done"-Variante = alle geladen, kein Nachladen mehr moeglich
    if (!lm || lm.classList.contains('done')) { clearParam(); return; }

    lm.click();
    // Nach dem Nachladen kurz warten, dann erneut suchen.
    setTimeout(function(){ locate(pid, attempts + 1); }, 700);
}

function run(pid){
    waitForFeed(function(ready){
        if (!ready) { clearParam(); return; }
        // kurzer Puffer, damit Bindings/Render sicher fertig sind
        setTimeout(function(){ locate(pid, 0); }, 300);
    });
}

function init(){
    if (location.pathname !== '/dashboard') return;
    var pid = getParam();
    if (!pid) return;

    if (document.readyState === 'complete') {
        run(pid);
    } else {
        window.addEventListener('load', function(){ run(pid); });
    }
}

init();
})();
