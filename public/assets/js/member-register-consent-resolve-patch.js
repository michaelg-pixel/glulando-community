/**
 * glulando — Register Boot Re-Resolve Patch v1.0
 *
 * Problem: app.js definiert eine minimalistische Default-PageRegister und
 * registriert /register SOFORT beim Boot. Router.resolve() laeuft dann mit
 * dieser blauen Default-Version, BEVOR spaetere Patches (member-register-consent.js
 * mit KI-Consent) /register ueberschreiben.
 * Resultat: In Firefox/langsameren Browsern bleibt die blaue Default-Seite sichtbar.
 *
 * Fix: Nach allen Scripts (muss nach member-register-consent.js laden!) triggern
 * wir Router.resolve() NUR wenn der User gerade auf /register ist und nicht
 * eingeloggt. Dann rendert die aktuelle (korrekte) /register-Route mit KI-Consent.
 *
 * 20260421-v001
 */
(function() {
    'use strict';
    if (typeof Router === 'undefined' || !Router.resolve) return;
    if (location.pathname !== '/register') return;
    if (localStorage.getItem('gl_token')) return; // eingeloggt -> kein Re-Render noetig

    // Sofort re-resolven, damit die finale /register-Route (mit KI-Consent) gerendert wird
    setTimeout(function() {
        try { Router.resolve(); } catch(e) {}
    }, 0);
})();
