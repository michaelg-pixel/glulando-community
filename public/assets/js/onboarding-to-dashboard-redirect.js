/**
 * onboarding-to-dashboard-redirect.js v2.1 (02.06.2026)
 *
 * /onboarding ist deprecated. Frueher: replaceState auf /dashboard + Router
 * weiterlaufen lassen — dadurch rendert in einem Edge-Case (initialer Pfad
 * /onboarding) der alte Onboarding-Handler aus member-onboarding-v2.js TROTZ
 * /dashboard-URL. Im Light-Mode (dark-mode-kill.js) ist dessen Dark-Theme-Text
 * unsichtbar -> "kaputte" Seite (das verwaschene Willkommens-Dashboard).
 *
 * v2.1 Fix:
 *  - Route-Handler macht HARTEN Redirect zu /dashboard (kein Render mehr).
 *  - Initialer Pfad /onboarding -> sofort Router.navigate('/dashboard', true),
 *    KEIN replaceState-Trick mehr (verhindert versehentliches Onboarding-Render).
 *  - Hinweis: Frisch registrierte Kaeufer werden NICHT hierueber geleitet,
 *    sondern direkt aus verify-email.js in den gekauften Kurs-Player
 *    (/courses/:slug/learn). Dieser Patch ist nur das Sicherheitsnetz gegen
 *    Direktaufrufe von /onboarding.
 *  - v2.0 nutzte /courses als Ziel — das rendert ohne Community-Shell und
 *    sah "kaputt" aus. Zurueck auf /dashboard.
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

    // Route-Handler ersetzen: kein Render, harter Redirect zu /dashboard.
    Router.add('/onboarding', function () {
        Router.navigate('/dashboard', true);
    }, { auth: true });

    // Wenn der initiale URL-Pfad bereits /onboarding ist, sofort umlenken —
    // bevor irgendein anderer Code rendert.
    if (isOnboardingPath()) {
        try {
            Router.navigate('/dashboard', true);
        } catch (e) {
            try { history.replaceState(null, '', '/dashboard'); } catch (e2) {}
        }
    }

    console.log('[OnboardingRedirect] v2.1 — /onboarding -> /dashboard (hart)');
})();
