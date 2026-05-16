/**
 * admin-rail-bot-cleanup.js v1.1 (16.05.2026)
 *
 * v1.1: KORREKTUR
 *  - Support-Button NICHT mehr ausblenden (v1.0 hat ihn faelschlich entfernt).
 *  - Stattdessen: Im gesamten #admin-rail alle .ar-btn finden, die das
 *    Community-SVG enthalten ("M21 15a2 2 0 01-2 2H7l-4 4V5...").
 *    Der erste bleibt sichtbar (= oberes Community-Icon im NAV).
 *    Alle weiteren (= redundante Duplikate im .ar-bot) per display:none
 *    ausblenden.
 * v1.0: Erste Version (falsch — hat Support-Button entfernt)
 *
 * Wirkung:
 *  - Nur Desktop (#admin-rail existiert nur auf Desktop-Admin)
 *  - Idempotent: laeuft mehrfach ohne Schaden
 *  - Defensiv: blendet aus statt zu entfernen
 */
(function(){
'use strict';

/* Eindeutiges Path-Fragment des Community-Icons (Chat-Bubble) */
var COMMUNITY_PATH = 'M21 15a2 2 0 01-2 2H7l-4 4V5';

function cleanup(){
    var rail = document.getElementById('admin-rail');
    if(!rail) return;

    /* v1.1: v1.0-Fehler ruecksetzen — Support-Button wieder anzeigen */
    var supportBtn = rail.querySelector('.ar-btn[data-path="/admin/support"]');
    if(supportBtn && supportBtn.style.display === 'none'){
        supportBtn.style.display = '';
    }

    /* Alle Buttons mit Community-SVG sammeln */
    var communityBtns = [];
    rail.querySelectorAll('.ar-btn').forEach(function(btn){
        var svg = btn.querySelector('svg');
        if(!svg) return;
        if(svg.innerHTML.indexOf(COMMUNITY_PATH) >= 0){
            communityBtns.push(btn);
        }
    });

    /* Erstes Vorkommen behalten (= oberes NAV-Icon).
       Alle weiteren (= Duplikate, z.B. im .ar-bot) ausblenden. */
    for(var i = 1; i < communityBtns.length; i++){
        if(communityBtns[i].style.display !== 'none'){
            communityBtns[i].style.display = 'none';
        }
    }
}

function scheduleCleanup(){
    setTimeout(cleanup, 50);
    setTimeout(cleanup, 300);
    setTimeout(cleanup, 800);
}

/* MutationObserver: reagiert wenn admin-rail (neu) gerendert wird */
var _obs = new MutationObserver(function(mutations){
    for(var i = 0; i < mutations.length; i++){
        var nodes = mutations[i].addedNodes;
        for(var j = 0; j < nodes.length; j++){
            var node = nodes[j];
            if(!node || node.nodeType !== 1) continue;
            if(node.id === 'admin-rail' || (node.querySelector && node.querySelector('#admin-rail'))){
                cleanup();
                return;
            }
        }
    }
});
_obs.observe(document.body, { childList: true, subtree: true });

/* Router-Hook fuer Single-Page-Navigation */
function hookRouter(){
    if(typeof Router === 'undefined' || !Router.resolve){
        setTimeout(hookRouter, 100);
        return;
    }
    if(Router._railBotCleanupHooked) return;
    Router._railBotCleanupHooked = true;
    var _orig = Router.resolve.bind(Router);
    Router.resolve = async function(){
        var res = await _orig();
        scheduleCleanup();
        return res;
    };
}

hookRouter();
scheduleCleanup();
window.addEventListener('popstate', scheduleCleanup);

console.log('[AdminRailBotCleanup] v1.1 active');
})();
