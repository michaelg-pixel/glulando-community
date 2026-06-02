/**
 * onboarding-to-dashboard-redirect.js v2.0 (02.06.2026)
 *
 * /onboarding ist deprecated. Frueher: replaceState auf /dashboard + Router
 * weiterlaufen lassen — dadurch rendert in einem Edge-Case (initialer Pfad
 * /onboarding) der alte Onboarding-Handler aus member-onboarding-v2.js TROTZ
 * /dashboard-URL. Im Light-Mode (dark-mode-kill.js) ist dessen Dark-Theme-Text
 * unsichtbar -> "kaputte" Seite.
 *
 * v2.0 Fix:
 *  - Route-Handler macht HARTEN Redirect zu /courses (kein Render).
 *    Frisch registrierte Kaeufer landen direkt bei ihren Kursen.
 *  - Initialer Pfad /onboarding -> sofort Router.navigate('/courses', true),
 *    KEIN replaceState-Trick mehr (verhindert versehentliches Onboarding-Render).
 *
 * Muss NACH member-onboarding-v2.js + member-pages.js geladen werden
 * (vor boot-final-resolve.js).
 */
(function () {
    'use strict';
    if (typeof Router === 'undefined') return;

    function isOnboardingPath() {
        return location.pathname === '/onboarding' || location.pathname === '/onboarding/';
    }

    // Route-Handler ersetzen: kein Render, harter Redirect zu /courses.
    Router.add('/onboarding', function () {
        Router.navigate('/courses', true);
    }, { auth: true });

    // Wenn der initiale URL-Pfad bereits /onboarding ist (z.B. alter Link nach
    // Kauf), sofort umlenken — bevor irgendein anderer Code rendert.
    if (isOnboardingPath()) {
        try {
            Router.navigate('/courses', true);
        } catch (e) {
            // Fallback falls Router noch nicht bereit
            try { history.replaceState(null, '', '/courses'); } catch (e2) {}
        }
    }

    console.log('[OnboardingRedirect] v2.0 — /onboarding -> /courses (hart)');
})();
