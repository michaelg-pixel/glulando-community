/**
 * glulando — Sidebar Lite Patch v2.1 (01.05.2026)
 * v2.1: KI-Experten-Link entfernt (redundant — wird in /admin/community-autopost verwaltet)
 * v2.0: MutationObserver — reagiert IMMER wenn .sidebar-nav neu gerendert wird
 * v1.0: Hook auf Router.resolve (zu schwach, Layout.shell rendert nach unserem Hook neu)
 *
 * Ersetzt das alte Sidebar-Menue (Funnel/Course/Webinar/VSL/Booking/Credits)
 * mit der schlanken Lite-Version.
 */
(function () {
    'use strict';

    var REBUILD_GUARD = false;
    var BUILT_HASH = '';

    function buildHtml() {
        if (typeof State === 'undefined' || !State.user) return '';
        if (typeof icon !== 'function') return '';

        var role = State.user.role || 'member';
        var isSuperAdmin = role === 'superadmin';
        var isAdmin = role === 'admin' || isSuperAdmin;
        var cur = (window.Router && Router.current) || location.pathname;

        function lnk(href, ico, label) {
            var active = cur === href || (href.length > 1 && cur.indexOf(href) === 0 && (cur.length === href.length || cur.charAt(href.length) === '/'));
            return '<a href="' + href + '" data-link class="' + (active ? 'active' : '') + '">' + icon(ico) + ' ' + label + '</a>';
        }

        if (isSuperAdmin) {
            return '<div class="sidebar-section"><span>' + icon('zap') + ' PLATTFORM</span></div>' +
                lnk('/superadmin/tenants', 'users', 'Kunden') +
                lnk('/superadmin/finance', 'dollar', 'Plans & Billing') +
                lnk('/superadmin/providers', 'plug', 'AI-Fallback') +
                lnk('/superadmin/partners', 'share', 'Affiliate-Pool') +
                '<div class="sidebar-section"><span>' + icon('video') + ' INHALT</span></div>' +
                lnk('/superadmin/tutorial-videos', 'video', 'Tutorials') +
                lnk('/superadmin/support', 'headset', 'Support-Inbox') +
                '<div class="sidebar-section"><span>' + icon('settings') + ' SYSTEM</span></div>' +
                lnk('/superadmin/settings', 'settings', 'System');
        }
        if (isAdmin) {
            return '<div class="sidebar-section"><span>' + icon('admin') + ' ADMIN</span></div>' +
                lnk('/admin', 'chart', 'Dashboard') +
                lnk('/admin/members', 'users', 'Mitglieder') +
                lnk('/admin/community/calendar', 'calendar', 'Auto-Post-Kalender') +
                lnk('/admin/branding', 'target', 'Branding') +
                lnk('/admin/integrations', 'plug', 'Integrationen (AI-Key)') +
                lnk('/admin/partners', 'share', 'Affiliate-Produkte') +
                lnk('/admin/support', 'support', 'Support') +
                lnk('/admin/legal', 'shield', 'Legal/DSGVO') +
                lnk('/admin/settings', 'settings', 'Einstellungen') +
                '<div class="sidebar-section"><span>' + icon('home') + ' COMMUNITY</span></div>' +
                lnk('/dashboard', 'home', 'Dashboard') +
                lnk('/feed', 'users', 'Feed');
        }
        return lnk('/dashboard', 'home', 'Dashboard') +
            lnk('/feed', 'users', 'Community') +
            lnk('/support', 'support', 'Support') +
            lnk('/profile', 'settings', 'Profil');
    }

    function rebuildSidebar() {
        if (REBUILD_GUARD) return;
        var nav = document.querySelector('.sidebar-nav');
        if (!nav) return;
        var html = buildHtml();
        if (!html) return;
        // Hash zur Erkennung ob bereits unsere Version drin ist
        var hash = html.length + '_' + (html.indexOf('Auto-Post-Kalender') > -1 ? 'A' : 'M');
        if (BUILT_HASH === hash && nav.getAttribute('data-lite-built') === '1') return;
        REBUILD_GUARD = true;
        try {
            nav.innerHTML = html;
            nav.setAttribute('data-lite-built', '1');
            BUILT_HASH = hash;
        } finally {
            REBUILD_GUARD = false;
        }
    }

    // === MutationObserver auf body — reagiert sobald Sidebar im DOM auftaucht/sich aendert ===
    var bodyObserver = null;
    function startObserver() {
        if (bodyObserver || !document.body) return;
        bodyObserver = new MutationObserver(function (mutations) {
            for (var i = 0; i < mutations.length; i++) {
                var m = mutations[i];
                // Reagiere wenn .sidebar-nav neu gerendert wird oder Inhalte sich aendern
                if (m.target && (m.target.classList && m.target.classList.contains('sidebar-nav') ||
                    m.target.querySelector && m.target.querySelector('.sidebar-nav'))) {
                    var nav = document.querySelector('.sidebar-nav');
                    if (nav && nav.getAttribute('data-lite-built') !== '1') {
                        rebuildSidebar();
                        return;
                    }
                }
            }
        });
        bodyObserver.observe(document.body, { childList: true, subtree: true });
    }

    // === Reset des "data-lite-built"-Flags bei jedem Page-Wechsel ===
    function hookRouter() {
        if (typeof Router === 'undefined' || !Router.resolve) {
            setTimeout(hookRouter, 50);
            return;
        }
        var origResolve = Router.resolve.bind(Router);
        Router.resolve = async function () {
            var nav = document.querySelector('.sidebar-nav');
            if (nav) nav.removeAttribute('data-lite-built');
            BUILT_HASH = '';
            var result = await origResolve();
            // Nach Resolve: rebuild — Layout.shell hat neu gerendert
            setTimeout(rebuildSidebar, 0);
            setTimeout(rebuildSidebar, 50);
            setTimeout(rebuildSidebar, 200);
            return result;
        };
    }

    function init() {
        startObserver();
        hookRouter();
        rebuildSidebar();
        // Sicherheits-Fallbacks
        setTimeout(rebuildSidebar, 100);
        setTimeout(rebuildSidebar, 500);
        setTimeout(rebuildSidebar, 1500);
        setTimeout(rebuildSidebar, 3000);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    window.addEventListener('popstate', function () {
        var nav = document.querySelector('.sidebar-nav');
        if (nav) nav.removeAttribute('data-lite-built');
        BUILT_HASH = '';
        setTimeout(rebuildSidebar, 50);
    });

    console.log('[Sidebar-Lite] v2.1 geladen — MutationObserver aktiv');
})();
