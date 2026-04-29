/**
 * glulando — Admin Legal Builder Gate Patch v1.0
 *
 * Schließt einen Feature-Gate-Bypass auf /admin/legal:
 *  - Der 🎨-Button (.builder-legal) öffnet die Legal-Seite im Page Builder
 *    via Router.navigate('/admin/page-builder/{id}').
 *  - Diese Route fehlt in der ROUTE_MAP von admin-feature-gate-fix.js
 *    (dort sind nur /admin/landing-pages, /admin/lp-builder, /admin/landing-editor
 *    gemappt) → Klick umging die Sperre.
 *  - Im Sidebar-Menü ist Page Builder bei Launch 1 noch gesperrt.
 *
 * Lösung: Click-Listener im Capture-Phase auf .builder-legal Buttons.
 * Wenn AdminFeatures.has('page_builder') false → preventDefault +
 * AdminFeatures.showUpgrade('page_builder') statt Navigation.
 *
 * Nur Admins (nicht SuperAdmin), Patch ist ein reiner Frontend-Guard.
 * Der Server-Endpoint /admin/page-builder/* sollte zusätzlich serverseitig
 * geschützt sein — dieser Patch verbessert die UX, ist aber kein
 * Sicherheits-Ersatz.
 */
(function () {
    'use strict';

    const FEATURE_KEY = 'page_builder';

    function isSuperAdmin() {
        try {
            return typeof State !== 'undefined' && State.user && State.user.role === 'superadmin';
        } catch (_) { return false; }
    }

    function featureUnlocked() {
        try {
            if (!window.AdminFeatures) return true; // noch nicht geladen → nicht blockieren
            if (!window.AdminFeatures.isLoaded()) return true;
            return !!window.AdminFeatures.has(FEATURE_KEY);
        } catch (_) { return true; }
    }

    function blockClick(e, btn) {
        e.preventDefault();
        e.stopPropagation();
        e.stopImmediatePropagation();

        try {
            if (window.AdminFeatures && window.AdminFeatures.showUpgrade) {
                window.AdminFeatures.showUpgrade(FEATURE_KEY);
            } else if (typeof Toast !== 'undefined') {
                Toast.error('Page Builder noch nicht freigeschaltet');
            }
        } catch (err) {
            console.warn('[legal-builder-gate] showUpgrade error:', err);
        }

        // Button-State zurücksetzen falls bereits in "lädt..." Mode
        if (btn) {
            try { btn.disabled = false; btn.innerHTML = '🎨'; } catch (_) {}
        }
    }

    function onClick(e) {
        const btn = e.target && e.target.closest && e.target.closest('.builder-legal');
        if (!btn) return;
        if (isSuperAdmin()) return;
        if (featureUnlocked()) return;
        blockClick(e, btn);
    }

    // Capture-Phase: läuft VOR dem Listener in admin-legal-wizard.js
    document.addEventListener('click', onClick, true);
})();
