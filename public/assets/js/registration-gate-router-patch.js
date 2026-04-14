/**
 * glulando — Registration Gate Router Patch v1.0
 * Verhindert den Auth-Redirect /dashboard → /login
 * wenn der User noch nicht registriert ist (kein gl_reg_gate_done).
 * Stattdessen bleibt der User auf der aktuellen Seite
 * und das Registration Gate Popup zeigt sich darueber.
 *
 * 20260414-v001
 */
(function() {
'use strict';

// Nur wenn Registration Gate aktiv sein soll
if (localStorage.getItem('gl_reg_gate_done')) return;
if (localStorage.getItem('gl_token')) return;

// Warte bis Router verfuegbar
var attempts = 0;
var patchInterval = setInterval(function() {
    attempts++;
    if (attempts > 30) { clearInterval(patchInterval); return; }

    if (typeof Router === 'undefined' || !Router.navigate) return;
    clearInterval(patchInterval);

    // Original navigate sichern
    var origNavigate = Router.navigate.bind(Router);

    Router.navigate = function(path, opts) {
        // Wenn Redirect nach /login und User hat Gate nicht abgeschlossen
        if (path === '/login' && !localStorage.getItem('gl_reg_gate_done') && !localStorage.getItem('gl_token')) {
            // Nicht redirecten — auf aktueller Seite bleiben
            // Das Registration Gate Popup zeigt sich automatisch
            console.log('[RegGatePatch] Auth-redirect zu /login blockiert — Gate zeigt sich');
            return;
        }
        return origNavigate(path, opts);
    };

    console.log('[RegGatePatch] Router.navigate gepatcht');
}, 200);
})();
