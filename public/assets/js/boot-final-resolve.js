/**
 * boot-final-resolve.js v2.5
 * MUSS das LETZTE Script in scripts.json sein!
 * Re-resolved wenn:
 * 1. 404-Seite gezeigt (Route noch nicht registriert)
 * 2. Altes Dashboard gerendert (/dashboard) wegen Race Condition
 * 3. Altes Admin-Dashboard gerendert (/admin/home) wegen Race Condition
 * 4. Frischer Token-Login (gl_token in localStorage) aber State.token noch
 *    nicht gesetzt -> warten bis Auth.init durch ist, dann resolve  ← v2.5
 *
 * v2.5: + waitForTokenAndResolve(). Beim Auto-Login per ?token= (Kurs-Kauf
 *       -> course-token-pickup.js schreibt gl_token in localStorage) setzt
 *       app.js State.token erst ASYNCHRON (nach /users/me). Lief
 *       boot-final-resolve frueher, war State.token noch leer -> shouldResolve()
 *       false -> die initial gerenderte Seite (404 einer noch nicht
 *       registrierten Route wie /courses, oder altes /dashboard) blieb stehen,
 *       korrekte Ansicht erst nach manuellem Refresh. Jetzt: liegt ein Token im
 *       localStorage, aber State.token fehlt und die Seite ist im Fehlzustand,
 *       pollt das Script kurz (bis ~4s) auf State.token und resolved dann einmal.
 * v2.4: + isOldAdminHome() + One-Shot Retry nach Navigation.
 * v2.3: + dispatch 'gl-ready' Event nach finalem Render-State.
 * v2.2: FIX Vorschau im neuen Tab (Async-Pages nur auf Standard-Router-404).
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

    /* v2.5: "Seite ist im Fehlzustand" — egal ob Token schon da ist oder nicht. */
    function isBadState(){
        return is404() || isOldDashboard() || isOldAdminHome();
    }

    function shouldResolve(){
        return isBadState() && !!State.token;
    }

    function signalReady(){
        try { document.dispatchEvent(new Event('gl-ready')); } catch(e){}
    }

    /* v2.5: Frischer Token-Login? Token liegt in localStorage (von
       course-token-pickup.js), aber State.token ist noch nicht gesetzt, weil
       app.js Auth.init() den User erst asynchron via /users/me laedt. Wir warten
       kurz (Polling) bis State.token gesetzt ist und resolven dann genau einmal.
       Greift nur, wenn die Seite tatsaechlich im Fehlzustand ist. */
    function hasStoredToken(){
        try {
            var t = localStorage.getItem('gl_token');
            return !!(t && t.length > 20);
        } catch(e){ return false; }
    }

    function waitForTokenAndResolve(){
        if (typeof State === 'undefined' || typeof Router === 'undefined' || !Router.resolve) {
            signalReady();
            return;
        }
        var tries = 0;
        var MAX = 20;        // 20 x 200ms = ~4s
        var INTERVAL = 200;
        (function poll(){
            // Zustand kann sich zwischenzeitlich von selbst korrigiert haben.
            if (!isBadState()) { signalReady(); return; }
            if (State.token) {
                Router.resolve().finally(signalReady);
                return;
            }
            if (++tries >= MAX) { signalReady(); return; }
            setTimeout(poll, INTERVAL);
        })();
    }

    // --- Initialer Lauf ---
    if (shouldResolve()) {
        // Token schon da -> sofort resolven.
        Router.resolve().finally(signalReady);
    } else if (isBadState() && hasStoredToken()) {
        // v2.5: Token im localStorage, aber State.token noch nicht gesetzt
        // (asynchroner Auth.init beim Auto-Login). Auf Token warten, dann resolve.
        waitForTokenAndResolve();
    } else {
        // Final state OK — direkt signalisieren.
        signalReady();
    }

    // Safety: nochmal nach window.load (alle Ressourcen fertig)
    window.addEventListener('load', function(){
        if (shouldResolve()) {
            Router.resolve().finally(signalReady);
        } else if (isBadState() && hasStoredToken() && !State.token) {
            waitForTokenAndResolve();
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
