/**
 * boot-final-resolve.js v2.4
 * MUSS das LETZTE Script in scripts.json sein!
 * Re-resolved wenn:
 * 1. 404-Seite gezeigt (Route noch nicht registriert)
 * 2. Altes Dashboard gerendert (/dashboard) wegen Race Condition
 * 3. Altes Admin-Dashboard gerendert (/admin/home) wegen Race Condition  ← v2.4
 *
 * v2.4: + isOldAdminHome() — auf /admin/home wird manchmal das alte
 *       PageAdmin aus app.js gerendert (h1 "Admin Dashboard" + .kpi-grid).
 *       Erkennen + re-resolve, damit admin-home.js Handler die neue
 *       Chat-First UI rendert. Zusaetzlich: nach jeder Router.navigate
 *       eine kurze Nachpruefung (One-Shot Retry).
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

    /* v2.4: Erkennt alte PageAdmin auf /admin/home
       Alt: <h1 class="page-title">Admin Dashboard</h1> + <div id="admin-area"> + .kpi-grid
       Neu: <div id="ah-wrap"> mit .ask-feed / .ask-side */
    function isOldAdminHome(){
        if(location.pathname !== '/admin/home') return false;
        var pc = document.getElementById('page-content');
        if(!pc) return false;
        var hasOld = pc.querySelector('#admin-area') !== null
            || (pc.querySelector('.kpi-grid') !== null && !pc.querySelector('#ah-wrap'));
        var hasNew = pc.querySelector('#ah-wrap') !== null;
        return hasOld && !hasNew;
    }

    function shouldResolve(){
        return (is404() || isOldDashboard() || isOldAdminHome()) && !!State.token;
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

    /* v2.4: One-Shot Retry nach jeder Navigation auf /admin/home.
       Wenn nach der Navigation die alte PageAdmin gerendert ist,
       einmal re-resolve (max 1x pro Navigation, kein Endlos-Loop). */
    if (typeof Router !== 'undefined' && typeof Router.navigate === 'function' && !Router._oldHomeNavHooked) {
        Router._oldHomeNavHooked = true;
        var origNav = Router.navigate.bind(Router);
        Router.navigate = function(path, replace){
            var result = origNav(path, replace);
            try {
                Promise.resolve(result).then(function(){
                    setTimeout(function(){
                        if (isOldAdminHome() && State.token && !window._oldAdminHomeRetried) {
                            window._oldAdminHomeRetried = true;
                            Router.resolve().finally(function(){
                                /* Reset nach kurzer Wartezeit, damit naechste Navigation
                                   wieder pruefen darf (aber nicht in Infinite-Loop) */
                                setTimeout(function(){ window._oldAdminHomeRetried = false; }, 1500);
                            });
                        }
                    }, 250);
                });
            } catch(e) {}
            return result;
        };
    }
})();
