/**
 * glulando — SuperAdmin No-Bubble v4.0
 * KOMPLETT NEUER ANSATZ: MutationObserver + DOM-Guard
 * Statt BubbleAgent Methoden zu patchen (Race Condition!),
 * ueberwachen wir den DOM und entfernen Bubble-Elemente sofort.
 */
(function(){
'use strict';

function isSA(){ return location.pathname.startsWith('/superadmin'); }

/* ── 1) DOM-Guard: MutationObserver killt Bubble-Elemente auf /superadmin ── */
var _obs = new MutationObserver(function(muts){
    if(!isSA()) return;
    for(var i = 0; i < muts.length; i++){
        var nodes = muts[i].addedNodes;
        for(var j = 0; j < nodes.length; j++){
            var n = nodes[j];
            if(!n || n.nodeType !== 1) continue;
            /* ba-home = Fullscreen Bubble Welcome */
            if(n.classList && n.classList.contains('ba-home')){
                n.remove();
                restoreSADashboard();
                return;
            }
            /* ba-feature-wrap = Sidebar Bubble */
            if(n.id === 'ba-feature-wrap'){
                n.remove();
                return;
            }
            /* ba-back-btn */
            if(n.id === 'ba-back-btn'){
                n.remove();
                return;
            }
            /* Check children */
            if(n.querySelector){
                var bh = n.querySelector('.ba-home');
                if(bh){ bh.remove(); restoreSADashboard(); return; }
                var fw = n.querySelector('#ba-feature-wrap');
                if(fw) fw.remove();
            }
        }
    }
});
_obs.observe(document.documentElement, {childList:true, subtree:true});

/* ── 2) Cleanup: Fullscreen + Dark-Mode Reset auf /superadmin ── */
function cleanupBubbleCSS(){
    if(!isSA()) return;
    document.querySelectorAll('.ba-fullscreen').forEach(function(e){
        e.classList.remove('ba-fullscreen');
    });
    document.querySelectorAll('.ba-hide').forEach(function(e){
        e.classList.remove('ba-hide');
    });
    var mc = document.querySelector('.main-content');
    if(mc){
        mc.style.marginLeft = '';
        mc.style.width = '';
        mc.style.maxWidth = '';
    }
    document.body.style.overflow = '';
    /* ba-feature-wrap entfernen */
    var fw = document.getElementById('ba-feature-wrap');
    if(fw) fw.remove();
    var bb = document.getElementById('ba-back-btn');
    if(bb) bb.remove();
}

/* ── 3) SA Dashboard neu rendern wenn Bubble es zerstoert hat ── */
function restoreSADashboard(){
    cleanupBubbleCSS();
    var pc = document.getElementById('page-content');
    if(!pc) return;
    /* Prüfe ob Dashboard schon da */
    if(pc.querySelector('#sa-dash')) return;
    /* Route neu auflösen */
    var route = Router.routes['/superadmin'];
    if(route && route.handler){
        route.handler({}, pc);
    }
}

/* ── 4) BubbleAgent Patches (Defense in Depth) ── */
function patchBubble(){
    if(typeof BubbleAgent === 'undefined') return false;

    if(!BubbleAgent._saPatched){
        BubbleAgent._saPatched = true;

        var _rh = BubbleAgent.renderHome;
        BubbleAgent.renderHome = function(){
            if(isSA()) return;
            return _rh.apply(this, arguments);
        };

        var _rf = BubbleAgent.renderFeature;
        BubbleAgent.renderFeature = function(){
            if(isSA()) return;
            return _rf.apply(this, arguments);
        };

        var _cr = BubbleAgent.checkRoute;
        BubbleAgent.checkRoute = async function(){
            if(isSA()){
                this.destroy();
                this._restoreChrome();
                return;
            }
            return _cr.apply(this, arguments);
        };

        var _ih = BubbleAgent.isHomePage;
        BubbleAgent.isHomePage = function(){
            if(isSA()) return false;
            return _ih.apply(this, arguments);
        };
    }
    return true;
}

/* Sofort patchen falls BubbleAgent schon da */
patchBubble();

/* Falls BubbleAgent spaeter kommt, nochmal versuchen */
var _patchRetry = setInterval(function(){
    if(patchBubble()) clearInterval(_patchRetry);
}, 100);
setTimeout(function(){ clearInterval(_patchRetry); }, 8000);

/* ── 5) Guard: spaete Patches von admin-home.js abfangen ── */
var _guardInt = setInterval(function(){
    if(typeof BubbleAgent === 'undefined') return;
    /* isHomePage re-patched? */
    if(BubbleAgent.isHomePage && !BubbleAgent._saPatched){
        patchBubble();
    }
    /* Cleanup falls auf SA-Seite */
    if(isSA()) cleanupBubbleCSS();
}, 500);
setTimeout(function(){ clearInterval(_guardInt); }, 10000);

/* ── 6) Initiales Cleanup bei Seitenwechsel ── */
var _lastPath = '';
setInterval(function(){
    var p = location.pathname;
    if(p !== _lastPath){
        _lastPath = p;
        if(isSA()){
            cleanupBubbleCSS();
            /* Kurz warten, dann nochmal cleanup */
            setTimeout(cleanupBubbleCSS, 200);
            setTimeout(cleanupBubbleCSS, 600);
        }
    }
}, 300);

})();
