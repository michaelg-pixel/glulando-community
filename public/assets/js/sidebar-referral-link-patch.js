/**
 * sidebar-referral-link-patch.js v1.0  (15.08.2026)
 *
 * Haengt in der Admin-Sidebar unter "Rewards & Punkte" einen zweiten
 * Eintrag "Empfehlungen" (/admin/referral) an. Die Seite existierte im
 * Code (admin-referral.js), war aber nirgends verlinkt und nicht im
 * Script-Manifest -> praktisch nicht erreichbar.
 *
 * Laeuft NACH sidebar-gamification-section.js (700ms vs 600ms) und
 * setzt genau dann ein, wenn dessen Section-Markierung gesetzt ist.
 * Rein additiv, keine bestehende Datei veraendert.
 */
(function () {
    'use strict';

    var tries = 0;

    var iv = setInterval(function () {
        tries++;
        if (tries > 100) { clearInterval(iv); return; } // ~70s Sicherheitsstopp

        var sidebar = document.querySelector('.sidebar-nav');
        if (!sidebar) return;
        if (sidebar.dataset.refLink) { return; }

        // Erst wenn die Gamification-Section gerendert ist
        var gami = sidebar.querySelector('a[href="/admin/gamification"]');
        if (!gami) return;

        var isAdmin = typeof State !== 'undefined' &&
            (State.user && (State.user.role === 'admin' || State.user.role === 'superadmin'));
        if (!isAdmin) return;

        sidebar.dataset.refLink = '1';

        var cur = location.pathname;
        var link = document.createElement('a');
        link.href = '/admin/referral';
        link.setAttribute('data-link', '');
        link.className = (cur === '/admin/referral' || cur.indexOf('/admin/referral/') === 0) ? 'active' : '';
        link.innerHTML = '<span class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">' +
            '<path d="M10 13a5 5 0 007.54.54l3-3a5 5 0 00-7.07-7.07l-1.72 1.71"/>' +
            '<path d="M14 11a5 5 0 00-7.54-.54l-3 3a5 5 0 007.07 7.07l1.71-1.71"/>' +
            '</svg></span> Empfehlungen';

        // Direkt nach dem Gamification-Link einsortieren
        if (gami.nextSibling) gami.parentNode.insertBefore(link, gami.nextSibling);
        else gami.parentNode.appendChild(link);
    }, 700);
})();
