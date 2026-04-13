/**
 * glulando.de — Member Coach Card v1.3
 * v1.3: DEAKTIVIERT — lila Header-Banner komplett entfernt
 * v1.2: FIX — auch auf Community-Seite anzeigen, window.Router Bug gefixt
 * v1.1: Bugfix — nur auf Dashboard anzeigen, API-Response cachen
 * v1.0: Initial
 */

(function() {
    'use strict';

    // v1.3: Coach Card komplett deaktiviert
    function shouldShow() {
        return false;
    }

    // Bestehende Cards sofort entfernen
    var existing = document.getElementById('gl-coach-card');
    if (existing) existing.remove();

    // Cleanup bei SPA-Navigation
    if (typeof Router !== 'undefined' && !window._coachCardPatched) {
        window._coachCardPatched = true;
        var origResolve = Router.resolve.bind(Router);
        Router.resolve = async function() {
            var el = document.getElementById('gl-coach-card');
            if (el) el.remove();
            await origResolve();
        };
    }
})();
