/**
 * glulando — Impersonate Token Pickup v1
 * Liest ?gl_impersonate=TOKEN aus URL, speichert in localStorage, entfernt Parameter.
 * Muss VOR app.js boot laufen (in scripts.json vor app.js).
 */
(function() {
    const params = new URLSearchParams(window.location.search);
    const token = params.get('gl_impersonate');
    if (!token) return;

    // Token speichern
    localStorage.setItem('gl_token', token);
    localStorage.setItem('gl_impersonate_active', '1');

    // Parameter aus URL entfernen (clean URL)
    params.delete('gl_impersonate');
    const clean = params.toString();
    const newUrl = window.location.pathname + (clean ? '?' + clean : '');
    window.history.replaceState(null, '', newUrl);

    console.log('[glulando] Impersonate-Token aktiviert');
})();
