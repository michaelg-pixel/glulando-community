/**
 * glulando — SuperAdmin No-Bubble Patch v2.0
 * v2.0: Robuster Fix — patcht SOWOHL BubbleAgent.checkRoute
 *       ALS AUCH Router.resolve Wrapper. Verhindert Timing-Race
 *       mit admin-home.js setInterval-Patches.
 * Deaktiviert die KI-Bubble komplett auf /superadmin/* Seiten.
 */
(function(){
if(typeof BubbleAgent==='undefined') return;

/* ── 1) checkRoute patchen ── */
var _origCheckRoute = BubbleAgent.checkRoute.bind(BubbleAgent);
BubbleAgent.checkRoute = async function(){
    if(location.pathname.startsWith('/superadmin')){
        this.destroy();
        this._restoreChrome();
        return;
    }
    return _origCheckRoute();
};

/* ── 2) isHomePage: /superadmin ausschliessen ── */
var _origIsHome = BubbleAgent.isHomePage.bind(BubbleAgent);
BubbleAgent.isHomePage = function(){
    if(location.pathname.startsWith('/superadmin')) return false;
    return _origIsHome();
};

/* ── 3) Router.resolve Wrapper — letzte Verteidigungslinie ── */
var _wrappedResolve = Router.resolve.bind(Router);
Router.resolve = async function(){
    await _wrappedResolve();
    if(location.pathname.startsWith('/superadmin')){
        BubbleAgent.destroy();
        BubbleAgent._restoreChrome();
    }
};

/* ── 4) Spaete Patches abfangen (admin-home.js setInterval) ── */
var _guardInterval = setInterval(function(){
    if(typeof BubbleAgent === 'undefined') return;
    var iHP = BubbleAgent.isHomePage;
    if(iHP && iHP.toString().indexOf('superadmin') === -1){
        var _prev = iHP.bind(BubbleAgent);
        BubbleAgent.isHomePage = function(){
            if(location.pathname.startsWith('/superadmin')) return false;
            return _prev();
        };
    }
}, 200);
setTimeout(function(){ clearInterval(_guardInterval); }, 5000);

})();
