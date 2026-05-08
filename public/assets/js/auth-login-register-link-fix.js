/**
 * glulando — Login: Register-Link Tenant-Fix v1.0
 *
 * Bug: auth-pages-redesign-patch.js v1.3 setzt auf /login einen ABSOLUTEN
 * Registrieren-Link nach https://community.glulando.de/register.
 * Das ist falsch fuer Tenant-Subdomains: User auf z.B. meinecommunity.glulando.de
 * landet damit auf der zentralen Plattform-Community-Subdomain und registriert
 * sich dort statt fuer die eigentlich gewuenschte Tenant-Community.
 *
 * Fix: Link auf relative SPA-Route /register umbiegen, mit data-link fuer
 * SPA-Navigation. /register ist via member-register-consent.js auf jeder
 * Tenant-Subdomain registriert und laedt automatisch das Tenant-Branding.
 *
 * 20260508-v001
 */
(function() {
    'use strict';
    if (location.pathname !== '/login') return;

    function fixLink() {
        var links = document.querySelectorAll('.ap-page .ap-alt a[href*="/register"]');
        var fixed = false;
        links.forEach(function(a) {
            var href = a.getAttribute('href') || '';
            if (href.indexOf('http') === 0) {
                a.setAttribute('href', '/register');
                a.setAttribute('data-link', '');
                fixed = true;
            }
        });
        return fixed;
    }

    // PageLogin rendert async (loadBrand). Mehrere Versuche bis Link da ist.
    var tries = 0;
    function attempt() {
        if (fixLink() || ++tries >= 15) return;
        setTimeout(attempt, 150);
    }
    attempt();

    // SPA-Re-Renders abfangen
    try {
        var obs = new MutationObserver(function() {
            if (location.pathname === '/login') fixLink();
        });
        if (document.body) obs.observe(document.body, { childList: true, subtree: true });
        else document.addEventListener('DOMContentLoaded', function() {
            obs.observe(document.body, { childList: true, subtree: true });
        });
    } catch(e) {}
})();
