/**
 * glulando — Register Boot Re-Resolve Patch v1.1
 *
 * Problem: app.js definiert eine minimalistische Default-PageRegister (blau) und
 * registriert /register SOFORT beim Boot. Router.resolve() laeuft dann mit
 * dieser blauen Default-Version, BEVOR spaetere Patches (member-register-consent.js
 * mit KI-Consent) /register ueberschreiben.
 * Resultat: Auf /register bleibt die blaue Default-Seite sichtbar.
 *
 * Fix: Nach allen Scripts (muss nach member-register-consent.js laden!) triggern
 * wir Router.resolve() MEHRFACH (mit zunehmenden Delays) wenn User auf /register
 * ist und nicht eingeloggt. Stellt sicher dass die finale Route gerendert wird.
 *
 * v1.1 (20260421): Multiple retries + nach window.load, robuster gegen Race-Conditions.
 */
(function() {
    'use strict';
    if (typeof Router === 'undefined' || !Router.resolve) return;
    if (location.pathname !== '/register') return;
    if (localStorage.getItem('gl_token')) return; // eingeloggt -> kein Re-Render noetig

    var tries = 0;
    function forceResolve() {
        tries++;
        try { Router.resolve(); } catch(e) {}
    }

    // Gleich re-resolven (sofort nach Scripts geladen)
    setTimeout(forceResolve, 0);
    // Nach 150ms nochmal (falls der erste Resolve zu frueh war)
    setTimeout(forceResolve, 150);
    // Nach window.load (alle Ressourcen fertig)
    if (document.readyState === 'complete') {
        setTimeout(forceResolve, 500);
    } else {
        window.addEventListener('load', function() { setTimeout(forceResolve, 100); });
    }
})();
