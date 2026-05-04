/**
 * boot-final-resolve.js v2.3
 * MUSS das LETZTE Script in scripts.json sein!
 * Re-resolved wenn:
 * 1. 404-Seite gezeigt (Route noch nicht registriert)
 * 2. Altes Dashboard gerendert wegen Race Condition
 * v2.3: + dispatch 'gl-ready' Event nach finalem Render-State.
 *       Versteckt das Loading-Overlay in app.php → kein Flash mehr
 *       von alten Login-Seiten beim ersten Page-Load.
 * v2.2: FIX Vorschau im neuen Tab (/courses/:id, /webinars/:id, /vsl/:id, /quiz/:id)
 *       Async-Pages werden jetzt doch geprueft, aber nur auf den
 *       Standard-Router-404 ("Zum Dashboard" + "Seite nicht gefunden").
 *       Controller-eigene 404-Texte ("Kurs nicht gefunden",
 *       "Webinar nicht gefunden" etc.) bleiben unangetastet.
 * v2.1: FIX Race Condition auf Kurs/Webinar/VSL-Seiten
 * v2.0: Re-resolve fuer veraltetes Dashboard
 */
(function(){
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
            return html.indexOf('Zum Dashboard') !== -1
                && html.indexOf('Seite nicht gefunden') !== -1;
        }
        return html.indexOf('nicht gefunden') !== -1;
    }

    function isOldDashboard(){
        if(location.pathname !== '/dashboard') return false;
        var pc = document.getElementById('page-content');
        if(!pc) return false;
        var hasOld = pc.querySelector('.kpi-grid') !== null || pc.querySelector('.kpi-card') !== null;
        var hasNew = !!document.getElementById('wa-shell');
        return hasOld && !hasNew;
    }

    function shouldResolve(){
        return (is404() || isOldDashboard()) && !!State.token;
    }

    function signalReady(){
        try { document.dispatchEvent(new Event('gl-ready')); } catch(e){}
    }

    if (shouldResolve()) {
        Router.resolve().finally(signalReady);
        return;
    }

    // Final state OK — direkt signalisieren
    signalReady();

    // Safety: nochmal nach window.load (alle Ressourcen fertig)
    window.addEventListener('load', function(){
        if (shouldResolve()) {
            Router.resolve().finally(signalReady);
        } else {
            signalReady();
        }
    });
})();
