/**
 * auth-register-paid-redirect.js v1.0 (05.05.2026)
 *
 * Auf /register pruefen ob Community kostenpflichtig ist.
 * Wenn ja → silent-redirect zu /join (dort rendert der Buy-Button mit DS24-Link).
 *
 * Verhindert dass Member sich erst durch das Form qualifizieren bevor sie
 * den Pay-First-Hint sehen. Pure UX — der Backend-Gate in
 * AuthController::register blockt parallel jeden Direktangriff.
 *
 * Backend: GET /api/v1/webapp/login-branding gibt jetzt paid_community + buy_url.
 */
(function () {
    'use strict';

    var checked = '';

    function isRegisterPath() {
        var p = location.pathname;
        return p === '/register' || p === '/register/';
    }

    function check() {
        if (!isRegisterPath()) return;
        if (checked === location.pathname) return;
        checked = location.pathname;

        // Native fetch — keine API-Wrapper-Dependency, laeuft auch wenn app.js noch nicht geladen ist
        fetch('/api/v1/webapp/login-branding', { credentials: 'same-origin' })
            .then(function (r) { return r.json(); })
            .then(function (res) {
                var data = (res && res.data) || res || {};
                if (data.paid_community === true) {
                    console.log('[PaidRegister] Community ist kostenpflichtig — Redirect zu /join');
                    // replace() statt assign() → kein Browser-History-Eintrag
                    location.replace('/join');
                }
            })
            .catch(function (e) {
                console.log('[PaidRegister] Branding-Check fehlgeschlagen, lasse Form weiterlaufen:', e);
            });
    }

    // Initial-Check
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', check);
    } else {
        check();
    }

    // SPA-Route-Wechsel (popstate + Polling als Fallback)
    window.addEventListener('popstate', check);

    var lastPath = location.pathname;
    setInterval(function () {
        if (location.pathname !== lastPath) {
            lastPath = location.pathname;
            check();
        }
    }, 500);

    console.log('[PaidRegister] v1.0 loaded');
})();
