/**
 * glulando — Register Boot Re-Resolve Patch v1.2
 *
 * Problem: app.js definiert eine minimalistische Default-PageRegister und
 * registriert /register beim Boot. Router.resolve() laeuft dann mit dieser
 * Default-Version, BEVOR member-register-consent.js (mit Consent-Block)
 * die Route ueberschreibt.
 * Resultat: User sieht altes Form ohne Consent → Submit ohne tos_accepted
 *           → Backend wirft 422 Validierungsfehler.
 *
 * Fix v1.2 (20260504):
 *  - gl_token-Skip ENTFERNT: Auth.init() laeuft async, ein invalider Token
 *    im localStorage darf den Re-Render NICHT blockieren wenn /register
 *    aufgerufen wird (User ist faktisch nicht eingeloggt).
 *  - DOM-Check: pruefe ob V2-Form (#reg-step-form) gerendert ist.
 *    Wenn nicht → force Router.resolve(). Retry bis V2 da ist (max 10x).
 *  - MutationObserver: faengt SPA-Re-Renders die V2 zerstoeren.
 */
(function() {
    'use strict';
    if (typeof Router === 'undefined' || !Router.resolve) return;
    if (location.pathname !== '/register') return;

    var maxTries = 10;
    var tries = 0;

    function v2Rendered() {
        return !!document.getElementById('reg-step-form');
    }

    function forceResolve() {
        tries++;
        if (v2Rendered()) return; // alles gut
        try { Router.resolve(); } catch(e) {}
        if (tries < maxTries && !v2Rendered()) {
            setTimeout(forceResolve, 200);
        }
    }

    // Sofort + nach window.load
    setTimeout(forceResolve, 0);
    setTimeout(forceResolve, 150);
    if (document.readyState === 'complete') {
        setTimeout(forceResolve, 500);
    } else {
        window.addEventListener('load', function() { setTimeout(forceResolve, 100); });
    }

    // DOM-Watcher: falls etwas V2 wieder zerstoert
    try {
        var obs = new MutationObserver(function() {
            if (location.pathname !== '/register') return;
            if (!v2Rendered() && tries < maxTries) {
                tries++;
                try { Router.resolve(); } catch(e) {}
            }
        });
        if (document.body) obs.observe(document.body, { childList: true, subtree: false });
        else document.addEventListener('DOMContentLoaded', function() {
            obs.observe(document.body, { childList: true, subtree: false });
        });
    } catch(e) {}
})();
