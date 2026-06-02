/**
 * glulando — Course Auto-Login Token Pickup v1.1
 *
 * Nimmt den Auto-Login-JWT auf, den CourseThankYouController in den Player-Link
 * schreibt:  https://community.glulando.de/courses/{slug}/learn?token=JWT
 *
 * Ohne dieses Skript landet der frisch eingeloggte Kaeufer auf /login, weil der
 * Router-Guard { auth:true } keinen Token in localStorage findet.
 *
 * Ablauf (synchron, VOR app.js):
 *   1. liest token= aus location.search
 *   2. speichert ihn synchron als gl_token (app.js Auth.init() liest das + laedt
 *      den User selbst via /users/me)
 *   3. entfernt token= aus der URL (clean), Pfad/Route bleibt erhalten
 *
 * Muss in scripts.json VOR app.js stehen.
 * Mobile-first, keine UI — reiner Boot-Hook.
 */
(function () {
    'use strict';

    var params;
    try { params = new URLSearchParams(window.location.search); } catch (e) { return; }

    var token = params.get('token');
    if (!token || token.length < 20) return;

    // 1. + 2. Token synchron speichern, damit app.js Auth.init() ihn findet.
    try {
        localStorage.setItem('gl_token', token);
    } catch (e) { return; }

    // 3. token= aus URL entfernen (clean), restliche Query + Pfad + Hash behalten.
    try {
        params.delete('token');
        var rest = params.toString();
        var newUrl = window.location.pathname + (rest ? '?' + rest : '') + (window.location.hash || '');
        window.history.replaceState(null, '', newUrl);
    } catch (e) { /* unkritisch */ }

    console.log('[CourseTokenPickup] Auto-Login-Token aufgenommen');
})();
