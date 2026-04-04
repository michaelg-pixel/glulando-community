/**
 * glulando — SuperAdmin No-Bubble Patch v3.0
 * v3.0: NUCLEAR FIX — patcht renderHome() direkt!
 *       renderHome() ist die Funktion die page-content ueberschreibt.
 *       Alle vorherigen Ansaetze scheiterten weil destroy()
 *       NACH renderHome() lief und den Inhalt nicht wiederherstellt.
 */
(function(){
if(typeof BubbleAgent==='undefined') return;
var SA = '/superadmin';

function isSA(){ return location.pathname.startsWith(SA); }

/* ── 1) renderHome BLOCKIEREN — das ist der eigentliche Taeter ── */
var _origRenderHome = BubbleAgent.renderHome.bind(BubbleAgent);
BubbleAgent.renderHome = function(){
    if(isSA()) return;
    return _origRenderHome();
};

/* ── 2) renderFeature BLOCKIEREN ── */
var _origRenderFeature = BubbleAgent.renderFeature.bind(BubbleAgent);
BubbleAgent.renderFeature = function(){
    if(isSA()) return;
    return _origRenderFeature();
};

/* ── 3) checkRoute — frueh abbrechen ── */
var _origCheckRoute = BubbleAgent.checkRoute.bind(BubbleAgent);
BubbleAgent.checkRoute = async function(){
    if(isSA()){
        this.destroy();
        this._restoreChrome();
        return;
    }
    return _origCheckRoute();
};

/* ── 4) isHomePage — /superadmin ist NICHT home ── */
var _origIsHome = BubbleAgent.isHomePage.bind(BubbleAgent);
BubbleAgent.isHomePage = function(){
    if(isSA()) return false;
    return _origIsHome();
};

/* ── 5) Guard: spaete Patches (admin-home.js setInterval) abfangen ── */
var _guard = setInterval(function(){
    if(typeof BubbleAgent === 'undefined') return;
    /* renderHome wurde ueberschrieben? Nochmal patchen */
    if(BubbleAgent.renderHome.toString().indexOf(SA) === -1){
        var _p = BubbleAgent.renderHome.bind(BubbleAgent);
        BubbleAgent.renderHome = function(){
            if(isSA()) return;
            return _p();
        };
    }
    /* isHomePage wurde ueberschrieben? Nochmal patchen */
    if(BubbleAgent.isHomePage.toString().indexOf(SA) === -1){
        var _h = BubbleAgent.isHomePage.bind(BubbleAgent);
        BubbleAgent.isHomePage = function(){
            if(isSA()) return false;
            return _h();
        };
    }
}, 150);
setTimeout(function(){ clearInterval(_guard); }, 6000);

})();
