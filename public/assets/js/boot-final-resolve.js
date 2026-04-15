/**
 * boot-final-resolve.js v2.1
 * MUSS das LETZTE Script in scripts.json sein!
 * Re-resolved wenn:
 * 1. 404-Seite gezeigt (Route noch nicht registriert)
 * 2. Altes Dashboard gerendert wegen Race Condition
 * v2.1: FIX Race Condition auf Kurs/Webinar/VSL-Seiten
 *       "Kurs nicht gefunden" darf kein Re-Resolve ausloesen
 *       waehrend der API-Call noch laeuft
 */
(function(){
    // Seiten die ihren eigenen Ladezustand managen — kein Re-Resolve!
    var ASYNC_PAGES = ['/courses/', '/webinars/', '/vsl/', '/quiz/'];

    function isAsyncPage(){
        var p = location.pathname;
        for(var i=0; i<ASYNC_PAGES.length; i++){
            if(p.indexOf(ASYNC_PAGES[i]) === 0) return true;
        }
        return false;
    }

    function is404(){
        // Kurs/Webinar/VSL-Detail: "nicht gefunden" kommt vom Controller,
        // NICHT von einer fehlenden Route — kein Re-Resolve noetig
        if(isAsyncPage()) return false;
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
