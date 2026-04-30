/**
 * glulando — Sidebar Lite Patch v1.0 (30.04.2026)
 * Ersetzt das alte Sidebar-Menue (Funnel/Course/Webinar/VSL/Booking/Credits)
 * mit der schlanken Lite-Version.
 *
 * Strategie: Hook auf Router.resolve() + erste Initialisierung.
 * Tauscht .sidebar-nav innerHTML aus, ohne app.js anzufassen.
 */
(function () {
    'use strict';

    function rebuildSidebar() {
        var nav = document.querySelector('.sidebar-nav');
        if (!nav) return;
        if (typeof State === 'undefined' || !State.user) return;
        if (typeof icon !== 'function') return;

        var role = State.user.role || 'member';
        var isSuperAdmin = role === 'superadmin';
        var isAdmin = role === 'admin' || isSuperAdmin;
        var cur = (window.Router && Router.current) || location.pathname;

        function lnk(href, ico, label) {
            var active = cur === href || (href.length > 1 && cur.indexOf(href) === 0 && cur.charAt(href.length) === '/');
            return '<a href="' + href + '" data-link class="' + (active ? 'active' : '') + '">' + icon(ico) + ' ' + label + '</a>';
        }

        var html = '';

        if (isSuperAdmin) {
            // === SUPERADMIN: 7 Tabs (laut GLULANDO_LITE_PLAN.md) ===
            html =
                '<div class="sidebar-section"><span>' + icon('zap') + ' PLATTFORM</span></div>' +
                lnk('/superadmin/tenants', 'users', 'Kunden') +
                lnk('/superadmin/finance', 'dollar', 'Plans & Billing') +
                lnk('/superadmin/providers', 'plug', 'AI-Fallback') +
                lnk('/superadmin/partners', 'share', 'Affiliate-Pool') +
                '<div class="sidebar-section"><span>' + icon('video') + ' INHALT</span></div>' +
                lnk('/superadmin/tutorial-videos', 'video', 'Tutorials') +
                lnk('/superadmin/support', 'headset', 'Support-Inbox') +
                '<div class="sidebar-section"><span>' + icon('settings') + ' SYSTEM</span></div>' +
                lnk('/superadmin/settings', 'settings', 'System');
        } else if (isAdmin) {
            // === ADMIN (Tenant / Lite-Kunde) ===
            html =
                '<div class="sidebar-section"><span>' + icon('admin') + ' ADMIN</span></div>' +
                lnk('/admin', 'chart', 'Dashboard') +
                lnk('/admin/members', 'users', 'Mitglieder') +
                lnk('/admin/community/calendar', 'calendar', 'Auto-Post-Kalender') +
                lnk('/admin/fake-members', 'robot', 'KI-Experten') +
                lnk('/admin/branding', 'target', 'Branding') +
                lnk('/admin/integrations', 'plug', 'Integrationen (AI-Key)') +
                lnk('/admin/partners', 'share', 'Affiliate-Produkte') +
                lnk('/admin/support', 'support', 'Support') +
                lnk('/admin/legal', 'shield', 'Legal/DSGVO') +
                lnk('/admin/settings', 'settings', 'Einstellungen') +
                '<div class="sidebar-section"><span>' + icon('home') + ' COMMUNITY</span></div>' +
                lnk('/dashboard', 'home', 'Dashboard') +
                lnk('/feed', 'users', 'Feed');
        } else {
            // === MEMBER (Lite — schlanker als vorher) ===
            html =
                lnk('/dashboard', 'home', 'Dashboard') +
                lnk('/feed', 'users', 'Community') +
                lnk('/support', 'support', 'Support') +
                lnk('/profile', 'settings', 'Profil');
        }

        nav.innerHTML = html;
    }

    // Hook auf Router.resolve — nach jedem Page-Wechsel rebuilden
    function hookRouter() {
        if (typeof Router === 'undefined' || !Router.resolve) {
            setTimeout(hookRouter, 50);
            return;
        }
        var origResolve = Router.resolve.bind(Router);
        Router.resolve = async function () {
            var result = await origResolve();
            // Kleines Delay damit Layout.shell() durch ist
            setTimeout(rebuildSidebar, 30);
            return result;
        };
    }

    // Initial-Setup
    function init() {
        hookRouter();
        // Erstes Rebuild + ein Fallback nach 500ms (falls Layout.shell spaeter rendert)
        setTimeout(rebuildSidebar, 100);
        setTimeout(rebuildSidebar, 500);
        setTimeout(rebuildSidebar, 1500);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    // Re-Build bei popstate (Browser-Back/Forward)
    window.addEventListener('popstate', function () {
        setTimeout(rebuildSidebar, 30);
    });

    console.log('[Sidebar-Lite] v1.0 geladen');
})();
