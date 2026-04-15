/**
 * boot-final-resolve.js v2.0
 * MUSS das LETZTE Script in scripts.json sein!
 * Re-resolved wenn:
 * 1. 404-Seite gezeigt (Route noch nicht registriert)
 * 2. Altes Dashboard gerendert wegen Race Condition
 */
(function(){
    function is404(){
        var pc = document.getElementById('page-content');
        var app = document.getElementById('app');
        var html = (pc ? pc.innerHTML : '') + (app ? app.innerHTML : '');
        return html.indexOf('nicht gefunden') !== -1;
    }

    function isOldDashboard(){
        if(location.pathname !== '/dashboard') return false;
        var pc = document.getElementById('page-content');
        if(!pc) return false;
        // Altes Dashboard hat kpi-grid/kpi-card, WA-Dashboard hat wa-shell
        var hasOld = pc.querySelector('.kpi-grid') !== null || pc.querySelector('.kpi-card') !== null;
        var hasNew = !!document.getElementById('wa-shell');
        return hasOld && !hasNew;
    }

    function shouldResolve(){
        return (is404() || isOldDashboard()) && !!State.token;
    }

    // Sofort pruefen — alle Scripts sind jetzt geladen
    if (shouldResolve()) {
        Router.resolve();
        return;
    }

    // Safety: nochmal nach window.load (alle Ressourcen fertig)
    window.addEventListener('load', function(){
        if (shouldResolve()) {
            Router.resolve();
        }
    });
})();
