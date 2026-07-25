/**
 * community-wa-open-post-from-url.js v2.2
 *
 * Liest ?openPost=NN aus der URL und bringt den Nutzer zum Beitrag.
 *
 * v2.2 (2026-07-25): FIX "Push angetippt -> es passiert nichts".
 *   Ursachen in v2.1:
 *   1) waitForFeed() verlangte ZUSAETZLICH #wa-shell.wa-show-ct. Steht das
 *      Dashboard auf der Community-LISTE (Normalfall nach Push/Kaltstart),
 *      wird die Klasse nie gesetzt -> 50 x 200ms = 10s Totzeit vor dem
 *      Fallback. Fuer den User: "Link funktioniert nicht".
 *      Jetzt: Feed gilt als bereit, sobald .wfc-card existiert. Timeout 4s.
 *   2) openDetailFallback() loeschte den Param SOFORT und stieg still aus,
 *      wenn WaContent/API/#wa-ct beim Boot noch nicht da waren -> danach war
 *      der Deep-Link endgueltig verloren. Jetzt: Boot-Retry bis ~8s, Param
 *      wird erst geloescht, wenn wirklich geoeffnet (oder final aufgegeben).
 *   3) + Sofortiges UX-Feedback (Toast), damit der Tap nie "tot" wirkt.
 *   4) + Doppel-Trigger-Schutz (sw.js navigate() + postMessage feuern beide).
 *
 * v2.1 (2026-07-22): Detail-Fallback statt stillem Abbruch.
 * v2.0 (2026-06-27): Feed-Scroll + Highlight statt isolierter Detailansicht.
 *
 * Nutzung: Push-Notifications (PostBroadcastService, CommunityPushService)
 *          linken auf /dashboard?openPost={id}.
 */
(function(){
'use strict';

var MAX_LOADMORE = 8;   // Sicherheitslimit fuer automatisches Nachladen
var FEED_TRIES   = 20;  // ~4s auf den Feed warten, dann Detail-Fallback
var BOOT_TRIES   = 40;  // ~8s auf WaContent/API/#wa-ct warten (Kaltstart)

/* v2.2: Doppel-Trigger-Schutz ueber window (Datei wird vom SW-Patch
   community-wa-sw-open-url-patch.js bewusst erneut geladen). */
var GUARD = window.__glOpenPostGuard || (window.__glOpenPostGuard = { pid: 0, at: 0 });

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

function toast(msg){
    try{ if (window.Toast && Toast.info) Toast.info(msg); } catch(e){}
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

/* v2.2: Feed gilt als bereit, sobald Karten gerendert sind. Die frueher
   zusaetzlich geforderte Klasse .wa-show-ct existiert nur, wenn bereits
   eine Community geoeffnet wurde — das ist beim Push-Einstieg meist NICHT
   der Fall und war die Hauptursache der 10s-Totzeit. */
function feedReady(){
    var cards = document.getElementById('wfc-cards');
    return !!(cards && cards.querySelector('.wfc-card'));
}

function waitForFeed(cb){
    if (feedReady()) { cb(true); return; }
    var tries = 0;
    var iv = setInterval(function(){
        if (feedReady()) { clearInterval(iv); cb(true); return; }
        if (++tries > FEED_TRIES) { clearInterval(iv); cb(false); }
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
    void card.offsetWidth; // Reflow erzwingen
    card.classList.add('gl-openpost-hl');
    setTimeout(function(){ card.classList.remove('gl-openpost-hl'); }, 2400);
}

/* v2.2: Detail-Fallback mit Boot-Retry. Laedt den Post via API und oeffnet
   die Einzelpost-Ansicht (member-wa-feed-detail.js patcht WaContent.open
   fuer type:'feed'). Der Param bleibt erhalten, bis wirklich geoeffnet
   wurde — sonst waere der Deep-Link beim Kaltstart verloren. */
function openDetailFallback(pid, tries){
    tries = tries || 0;

    var ready = (typeof WaContent !== 'undefined' && WaContent && typeof WaContent.open === 'function')
             && (typeof API !== 'undefined' && API && typeof API.get === 'function')
             && !!document.getElementById('wa-ct');

    if (!ready){
        if (tries >= BOOT_TRIES) { clearParam(); return; }
        setTimeout(function(){ openDetailFallback(pid, tries + 1); }, 200);
        return;
    }

    clearParam();
    try{
        API.get('/posts/' + pid).then(function(r){
            var post = r && (r.post || (r.data && r.data.post) || r.data || r);
            if (!post || !post.id) return;
            var shell = document.getElementById('wa-shell');
            if (shell) shell.classList.add('wa-show-ct'); // auf Mobile Panel zeigen
            WaContent.open({
                type: 'feed',
                name: (post.author && post.author.name) || 'Beitrag',
                raw: post
            });
        }).catch(function(){});
    } catch(e){}
}

/* Sucht die Karte; wenn nicht da, klickt "Mehr laden" und versucht erneut.
   Ist der Post nach dem Nachladen nicht auffindbar -> Detail-Fallback. */
function locate(pid, attempts){
    var card = findCard(pid);
    if (card) { highlight(card); clearParam(); return; }

    var lm = document.getElementById('wfc-loadmore');
    if (attempts >= MAX_LOADMORE || !lm || lm.classList.contains('done')) {
        openDetailFallback(pid, 0);
        return;
    }

    lm.click();
    setTimeout(function(){ locate(pid, attempts + 1); }, 700);
}

function run(pid){
    toast('Beitrag wird ge\u00f6ffnet \u2026');
    waitForFeed(function(ready){
        if (!ready) { openDetailFallback(pid, 0); return; }
        setTimeout(function(){ locate(pid, 0); }, 300);
    });
}

function init(){
    if (location.pathname !== '/dashboard') return;
    var pid = getParam();
    if (!pid) return;

    // v2.2: gleicher Post innerhalb 3s -> ignorieren (navigate + postMessage)
    var now = Date.now();
    if (GUARD.pid === pid && (now - GUARD.at) < 3000) return;
    GUARD.pid = pid; GUARD.at = now;

    if (document.readyState === 'complete') {
        run(pid);
    } else {
        window.addEventListener('load', function(){ run(pid); });
    }
}

init();
})();
