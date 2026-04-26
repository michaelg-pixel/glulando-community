/**
 * boot-final-resolve.js v2.2
 * MUSS das LETZTE Script in scripts.json sein!
 * Re-resolved wenn:
 * 1. 404-Seite gezeigt (Route noch nicht registriert)
 * 2. Altes Dashboard gerendert wegen Race Condition
 * v2.2: FIX Vorschau im neuen Tab (/courses/:id, /webinars/:id, /vsl/:id, /quiz/:id)
 *       Async-Pages werden jetzt doch geprueft, aber nur auf den
 *       Standard-Router-404 ("Zum Dashboard" + "Seite nicht gefunden").
 *       Controller-eigene 404-Texte ("Kurs nicht gefunden",
 *       "Webinar nicht gefunden" etc.) bleiben unangetastet.
 * v2.1: FIX Race Condition auf Kurs/Webinar/VSL-Seiten
 * v2.0: Re-resolve fuer veraltetes Dashboard
 */
(function(){
    // Seiten die ihren eigenen Ladezustand managen.
    // Auf diesen Pfaden wird NUR der Standard-Router-404 als 404 gewertet,
    // nicht die Controller-eigenen "...nicht gefunden"-Texte.
    var ASYNC_PAGES = ['/courses/', '/webinars/', '/vsl/', '/quiz/'];

    function isAsyncPage(){
        var p = location.pathname;
        for(var i=0; i<ASYNC_PAGES.length; i++){
            if(p.indexOf(ASYNC_PAGES[i]) === 0) return true;
        }
        return false;
    }

    function getHtml(){
        var pc = document.getElementById('page-content');
        var app = document.getElementById('app');
        return (pc ? pc.innerHTML : '') + (app ? app.innerHTML : '');
    }

    function is404(){
        var html = getHtml();
        if(isAsyncPage()){
            // Async-Page: nur Standard-Router-404 erkennen (Lupe + "Zum Dashboard"-Button).
            // Controller-404 ("Kurs nicht gefunden" + "Zurueck zu Kursen") nicht anfassen.
            return html.indexOf('Zum Dashboard') !== -1
                && html.indexOf('Seite nicht gefunden') !== -1;
        }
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
