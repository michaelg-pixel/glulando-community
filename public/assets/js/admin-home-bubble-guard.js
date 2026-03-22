/**
 * glulando — Admin Home Bubble Guard v1.0
 *
 * PROBLEM: BubbleAgent.checkRoute() wird ohne await aufgerufen.
 * Bei schnellen Seitenwechseln (<200ms) laeuft ein staler async _origCheckRoute()
 * weiter (await loadCoach ~100ms), und feuert nach destroy() nochmal renderFeature()
 * oder renderHome() → ba-feature-wrap erscheint auf /admin/home.
 *
 * FIX: Aggressiver 250ms-Interval + renderFeature-Patch, der auf /admin/home
 * sofort abricht und ba-feature-wrap entfernt.
 */
(function(){

/* 1. Aggressiver Interval: ba-feature-wrap weg auf /admin/home */
setInterval(function(){
    if(location.pathname !== '/admin/home') return;
    var fw = document.getElementById('ba-feature-wrap');
    if(fw){ fw.remove(); }
    var bb = document.getElementById('ba-back-btn');
    if(bb){ bb.remove(); }
}, 250);

/* 2. renderFeature-Patch: Hard-Block auf /admin/home */
var _waitRF = setInterval(function(){
    if(typeof BubbleAgent === 'undefined') return;
    clearInterval(_waitRF);

    var _origRF = BubbleAgent.renderFeature.bind(BubbleAgent);
    BubbleAgent.renderFeature = function(){
        if(location.pathname === '/admin/home'){
            return; // Aborten — wir sind auf der Chat-Home-Seite
        }
        return _origRF();
    };

    /* 3. renderHome-Patch: Guard gegen stale async calls */
    var _origRH = BubbleAgent.renderHome.bind(BubbleAgent);
    BubbleAgent.renderHome = function(){
        if(location.pathname !== '/admin/home'){
            return; // Stale call — wir sind nicht mehr auf /admin/home
        }
        /* Nur ausfuehren wenn admin-home.js seinen ah-wrap NICHT gebaut hat */
        if(document.getElementById('ah-wrap')){
            return; // admin-home.js hat die Seite schon gerendert → nicht ueberschreiben
        }
        return _origRH();
    };

    console.log('[AdminHomeBubbleGuard] v1.0 — renderFeature + renderHome gepatcht');
}, 50);

})();
