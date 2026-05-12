/**
 * glulando — Sidebar Lite Patch v2.9 (12.05.2026)
 * v2.9: + Admin: Link "Videokurse" (/admin/courses) in ADMIN-Section
 *       BUILT_FLAG bumped auf v29.
 * v2.8: + Admin: Link "Punkte & Rewards" (/admin/gamification)
 *       + Member: Link "Meine Punkte" (/rewards)
 * v2.7: SuperAdmin: Dashboard-Link als erster Eintrag in PLATTFORM-Section.
 * v2.6: Admin-Sidebar: COMMUNITY-Section am Ende entfernt.
 * v2.5: + LITE_MEMBER_HREFS Whitelist-Cleanup gegen Coaching/Spaces-Leaks
 * v2.4: + RECHTLICHES-Section im Member-Bereich
 * v2.3: SuperAdmin auf /admin/* Pfaden zeigt Admin-Sidebar
 * v2.2: + Push-Nachrichten-Link unter ADMIN
 * v2.1: KI-Experten-Link entfernt
 */
(function () {
    'use strict';

    var REBUILD_GUARD = false;
    var BUILT_HASH = '';
    var BUILT_FLAG = 'data-lite-built-v29';

    var LITE_MEMBER_HREFS = [
        '/dashboard', '/feed', '/support', '/profile', '/rewards', '/courses',
        '/legal/impressum', '/legal/datenschutz', '/legal/agb'
    ];

    function buildHtml() {
        if (typeof State === 'undefined' || !State.user) return '';
        if (typeof icon !== 'function') return '';

        var role = State.user.role || 'member';
        var isSuperAdmin = role === 'superadmin';
        var isAdmin = role === 'admin' || isSuperAdmin;
        var cur = (window.Router && Router.current) || location.pathname;

        var isOnAdminPath = cur.indexOf('/admin') === 0 && cur.indexOf('/superadmin') !== 0;

        function lnk(href, ico, label) {
            var active = cur === href || (href.length > 1 && cur.indexOf(href) === 0 && (cur.length === href.length || cur.charAt(href.length) === '/'));
            return '<a href="' + href + '" data-link class="' + (active ? 'active' : '') + '">' + icon(ico) + ' ' + label + '</a>';
        }

        var legalSection = '<div class="sidebar-section"><span>' + icon('shield') + ' RECHTLICHES</span></div>' +
            lnk('/legal/impressum', 'shield', 'Impressum') +
            lnk('/legal/datenschutz', 'shield', 'Datenschutz') +
            lnk('/legal/agb', 'shield', 'AGB');

        if (isSuperAdmin && !isOnAdminPath) {
            return '<div class="sidebar-section"><span>' + icon('zap') + ' PLATTFORM</span></div>' +
                lnk('/superadmin', 'chart', 'Dashboard') +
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
            // v2.9: + Videokurse-Link in ADMIN-Section (nach Auto-Post-Kalender)
            return '<div class="sidebar-section"><span>' + icon('admin') + ' ADMIN</span></div>' +
                lnk('/admin', 'chart', 'Dashboard') +
                lnk('/admin/members', 'users', 'Mitglieder') +
                lnk('/admin/community/calendar', 'calendar', 'Auto-Post-Kalender') +
                lnk('/admin/courses', 'video', 'Videokurse') +
                lnk('/admin/push', 'bell', 'Push-Nachrichten') +
                lnk('/admin/gamification', 'star', 'Punkte & Rewards') +
                lnk('/admin/branding', 'target', 'Branding') +
                lnk('/admin/integrations', 'plug', 'Integrationen (AI-Key)') +
                lnk('/admin/partners', 'share', 'Affiliate-Produkte') +
                lnk('/admin/support', 'support', 'Support') +
                lnk('/admin/legal', 'shield', 'Legal/DSGVO') +
                lnk('/admin/settings', 'settings', 'Einstellungen') +
                (isSuperAdmin ? '<div class="sidebar-section"><span>' + icon('zap') + ' PLATTFORM</span></div>' +
                    lnk('/superadmin/tenants', 'users', 'Zur\u00fcck zur Plattform') : '');
        }
        // v2.9: Member-Bereich + "/courses" in Whitelist
        return lnk('/dashboard', 'home', 'Dashboard') +
            lnk('/feed', 'users', 'Community') +
            lnk('/courses', 'video', 'Kurse') +
            lnk('/rewards', 'star', 'Meine Punkte') +
            lnk('/support', 'support', 'Support') +
            lnk('/profile', 'settings', 'Profil') +
            legalSection;
    }

    function cleanupMemberLeaks() {
        if (typeof State === 'undefined' || !State.user) return;
        var role = State.user.role || 'member';
        if (role === 'admin' || role === 'superadmin') return;
        var nav = document.querySelector('.sidebar-nav');
        if (!nav) return;
        var links = nav.querySelectorAll('a[data-link]');
        for (var i = 0; i < links.length; i++) {
            var href = links[i].getAttribute('href');
            if (!href) continue;
            if (LITE_MEMBER_HREFS.indexOf(href) === -1) {
                links[i].parentNode && links[i].parentNode.removeChild(links[i]);
            }
        }
    }

    function rebuildSidebar() {
        if (REBUILD_GUARD) return;
        var nav = document.querySelector('.sidebar-nav');
        if (!nav) return;
        var html = buildHtml();
        if (!html) return;
        var hash = 'v29_' + html.length;
        if (BUILT_HASH === hash && nav.getAttribute(BUILT_FLAG) === '1') {
            cleanupMemberLeaks();
            return;
        }
        REBUILD_GUARD = true;
        try {
            nav.innerHTML = html;
            ['data-lite-built','data-lite-built-v23','data-lite-built-v24',
             'data-lite-built-v25','data-lite-built-v26','data-lite-built-v27','data-lite-built-v28']
                .forEach(function(a){ nav.removeAttribute(a); });
            nav.setAttribute(BUILT_FLAG, '1');
            BUILT_HASH = hash;
        } finally {
            REBUILD_GUARD = false;
        }
    }

    var bodyObserver = null;
    function startObserver() {
        if (bodyObserver || !document.body) return;
        bodyObserver = new MutationObserver(function (mutations) {
            for (var i = 0; i < mutations.length; i++) {
                var m = mutations[i];
                if (m.target && (m.target.classList && m.target.classList.contains('sidebar-nav') ||
                    m.target.querySelector && m.target.querySelector('.sidebar-nav'))) {
                    var nav = document.querySelector('.sidebar-nav');
                    if (nav && nav.getAttribute(BUILT_FLAG) !== '1') {
                        rebuildSidebar();
                        return;
                    }
                    cleanupMemberLeaks();
                    return;
                }
            }
        });
        bodyObserver.observe(document.body, { childList: true, subtree: true });
    }

    function hookRouter() {
        if (typeof Router === 'undefined' || !Router.resolve) {
            setTimeout(hookRouter, 50);
            return;
        }
        var origResolve = Router.resolve.bind(Router);
        Router.resolve = async function () {
            var nav = document.querySelector('.sidebar-nav');
            if (nav) {
                ['data-lite-built-v29','data-lite-built-v28','data-lite-built','data-lite-built-v23',
                 'data-lite-built-v24','data-lite-built-v25','data-lite-built-v26','data-lite-built-v27']
                    .forEach(function(a){ nav.removeAttribute(a); });
            }
            BUILT_HASH = '';
            var result = await origResolve();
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
        setInterval(cleanupMemberLeaks, 700);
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
        if (nav) {
            ['data-lite-built-v29','data-lite-built-v28','data-lite-built','data-lite-built-v23',
             'data-lite-built-v24','data-lite-built-v25','data-lite-built-v26','data-lite-built-v27']
                .forEach(function(a){ nav.removeAttribute(a); });
        }
        BUILT_HASH = '';
        setTimeout(rebuildSidebar, 50);
    });

    console.log('[Sidebar-Lite] v2.9 geladen \u2014 + Videokurse-Link');
})();
