/**
 * glulando — Impersonate Token Pickup v2
 * v2: akzeptiert beide Parameter-Namen (gl_impersonate + imp_token) und leitet
 *     die tote Route /community auf /dashboard um (Lite-Refactor).
 * Liest Token aus URL, speichert in localStorage, entfernt Parameter.
 * Muss VOR app.js boot laufen (in scripts.json vor app.js).
 */
(function() {
    const params = new URLSearchParams(window.location.search);
    const token = params.get('gl_impersonate') || params.get('imp_token');
    if (!token) return;

    // Token speichern
    localStorage.setItem('gl_token', token);
    localStorage.setItem('gl_impersonate_active', '1');

    // Parameter aus URL entfernen (clean URL)
    params.delete('gl_impersonate');
    params.delete('imp_token');
    const clean = params.toString();

    // /community existiert seit Lite-Refactor nicht mehr -> Dashboard
    const path = window.location.pathname;
    const target = (path === '/community' || path === '/community/') ? '/dashboard' : path;

    const newUrl = target + (clean ? '?' + clean : '');

    if (target !== path) {
        window.location.replace(newUrl);
        return;
    }

    window.history.replaceState(null, '', newUrl);
    console.log('[glulando] Impersonate-Token aktiviert');
})();
