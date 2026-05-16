/**
 * onboarding-to-dashboard-redirect.js v1.0 (16.05.2026)
 * /onboarding ist deprecated — leitet immer auf /dashboard weiter.
 * Ueberschreibt member-onboarding-v2.js + member-pages.js Routes.
 * Muss NACH diesen Dateien geladen werden (vor boot-final-resolve.js).
 */
(function () {
    'use strict';
    if (typeof Router === 'undefined') return;

    // Route-Handler ersetzen: kein Render, sofortiger Redirect.
    Router.add('/onboarding', function () {
        Router.navigate('/dashboard', true);
    }, { auth: true });

    // Wenn der initiale URL-Pfad bereits /onboarding ist (z.B. nach Login-Redirect
    // aus altem Hook), gleich umlenken — bevor irgendein anderer Code rendert.
    if (location.pathname === '/onboarding' || location.pathname === '/onboarding/') {
        try {
            history.replaceState(null, '', '/dashboard');
        } catch (e) {}
        // Router.resolve() laeuft regulaer; durch replaceState sieht er jetzt /dashboard.
    }

    console.log('[OnboardingRedirect] v1.0 — /onboarding -> /dashboard');
})();
