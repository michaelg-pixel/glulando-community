/**
 * community-wa-open-post-from-url.js v2.1
 *
 * Liest ?openPost=NN aus der URL und bringt den Nutzer zum Beitrag.
 *
 * v2.1 (2026-07-22): FIX — Handler brach vorher STILL ab (clearParam), wenn
 *   der Feed nicht rechtzeitig auto-oeffnete ODER die Karte nicht in der
 *   geladenen Feed-Liste lag (Post nicht auf Seite 1, falsche/keine
 *   Auto-Open-Community, Feed >15s). Ergebnis: Push-Klick landete im
 *   Dashboard, aber NICHT am Beitrag ("Link funktioniert nicht"). Jetzt:
 *   Feed-Scroll bleibt PRIMAER; scheitert er, oeffnet openDetailFallback()
 *   die vorhandene Einzelpost-Ansicht (WaContent.open type:'feed', geladen
 *   via /posts/{id}) — der Beitrag wird damit IMMER erreicht.
 *
 * v2.0 (2026-06-27): Feed-Scroll + Highlight statt isolierter Detailansicht.
 *
 * Nutzung: Push-Notifications (PostBroadcastService, CommunityPushService)
 *          linken auf /dashboard?openPost={id}.
 */
(function(){
'use strict';

var MAX_LOADMORE = 8;   // Sicherheitslimit fuer automatisches Nachladen
var FEED_MAX_TRIES = 50; // ~10s auf Feed warten, dann Fallback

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

/* Wartet, bis die Shell + der Community-Feed (#wfc-cards) bereit sind.
   cb(true) = Feed offen; cb(false) = Timeout -> Caller nutzt Fallback. */
function waitForFeed(cb){
    var tries = 0;
    var iv = setInterval(function(){
        var shell = document.getElementById('wa-shell');
        var cards = document.getElementById('wfc-cards');
        if (shell && shell.classList.contains('wa-show-ct') && cards &&
            cards.querySelector('.wfc-card')) {
            clearInterval(iv);
            cb(true);
            return;
        }
        if (++tries > FEED_MAX_TRIES) { clearInterval(iv); cb(false); }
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

/* v2.1: Zuverlaessiger Fallback — laedt den Post via API und oeffnet die
   Einzelpost-Ansicht (member-wa-feed-detail.js patcht WaContent.open fuer
   type:'feed'). Greift, wenn der Feed-Scroll scheitert. Best-effort. */
function openDetailFallback(pid){
    clearParam();
    try{
        if (typeof WaContent === 'undefined' || typeof WaContent.open !== 'function') return;
        if (typeof API === 'undefined' || typeof API.get !== 'function') return;
        if (!document.getElementById('wa-ct')) return; // Dashboard-Shell nicht da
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
    // Keine weiteren Seiten oder Limit erreicht -> Fallback auf Detailansicht
    if (attempts >= MAX_LOADMORE || !lm || lm.classList.contains('done')) {
        openDetailFallback(pid);
        return;
    }

    lm.click();
    setTimeout(function(){ locate(pid, attempts + 1); }, 700);
}

function run(pid){
    waitForFeed(function(ready){
        if (!ready) { openDetailFallback(pid); return; }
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
