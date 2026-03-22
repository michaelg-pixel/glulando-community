/**
 * glulando — SuperAdmin No-Bubble Patch v1.0
 * Deaktiviert die KI-Bubble komplett auf /superadmin/* Seiten.
 * SuperAdmin bekommt stattdessen das normale Sidebar-Menue.
 * Muss NACH member-agent-bubble-v2.js geladen werden.
 */
(function(){
if(typeof BubbleAgent==='undefined') return;

var _origCheckRoute = BubbleAgent.checkRoute.bind(BubbleAgent);

BubbleAgent.checkRoute = async function(){
    var path = location.pathname;

    // SuperAdmin-Seiten: Bubble komplett deaktivieren
    if(path.startsWith('/superadmin')){
        this.destroy();
        // Chrome (Sidebar + Topbar) wiederherstellen
        this._restoreChrome();
        return;
    }

    // Alle anderen Seiten: Original-Logik
    return _origCheckRoute();
};

// isHomePage: /superadmin entfernen (Fallback-Sicherheit)
var _origIsHome = BubbleAgent.isHomePage;
BubbleAgent.isHomePage = function(){
    if(location.pathname === '/superadmin') return false;
    return _origIsHome.call(this);
};

console.log('[SA-NoBubble] v1.0 — Bubble auf /superadmin deaktiviert');
})();
