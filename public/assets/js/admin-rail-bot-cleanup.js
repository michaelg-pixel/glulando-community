/**
 * admin-rail-bot-cleanup.js v1.0 (16.05.2026)
 *
 * Entfernt das redundante Chat-/Community-Icon im unteren Bereich
 * der Desktop-Admin-Sidebar (#admin-rail .ar-bot).
 *
 * Hintergrund: Der Support-Button in der unteren Sidebar verwendet ein
 * Icon, das optisch identisch mit dem oberen "Community"-Icon ist und
 * dadurch verwirrt. Wird per display:none ausgeblendet (nicht entfernt),
 * damit admin-layout-rail.js bei Re-Renders nichts wiederholen muss.
 *
 * Wirkung:
 *  - Nur Desktop (Mobile-Sidebar bleibt unangetastet)
 *  - Nur Admin/Superadmin-Seiten (#admin-rail existiert sonst nicht)
 *  - Profil-Avatar (#ar-prof) bleibt sichtbar
 */
(function(){
'use strict';

function cleanup(){
    var rail = document.getElementById('admin-rail');
    if(!rail) return;
    var bot = rail.querySelector('.ar-bot');
    if(!bot) return;
    /* Support-Button (data-path="/admin/support") ausblenden */
    var supportBtn = bot.querySelector('.ar-btn[data-path="/admin/support"]');
    if(supportBtn && supportBtn.style.display !== 'none'){
        supportBtn.style.display = 'none';
    }
}

/* Initial + nach Route-Wechseln */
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

console.log('[AdminRailBotCleanup] v1.0 active');
})();
