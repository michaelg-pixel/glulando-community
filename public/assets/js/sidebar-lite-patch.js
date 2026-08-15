/**
 * glulando — Sidebar Lite Patch v2.23 (15.08.2026)
 * v2.23: + Admin-Link "Empfehlungen" (/admin/referral) direkt unter
 *        "Punkte & Rewards". Die Seite existierte (admin-referral.js), war
 *        aber nirgends verlinkt. Dieser Patch baut die .sidebar-nav komplett
 *        neu (last-write-wins), daher MUSS der Link hier stehen — ein
 *        separater Inject-Patch wuerde beim naechsten Rebuild verworfen.
 *        Hash-Praefix v222->v223 + BUILT_FLAG fuer sauberen Rebuild.
 * v2.22: SuperAdmin-Sidebar VOLLSTAENDIG fest verdrahtet. Bisher wurden
 *        Webinare, WP-Plugins, WP-Lizenzen, Mitglieder-Kurse, Testimonials,
 *        SEO-Rankings und Mailjet-Kampagnen NUR von einzelnen MutationObserver-
 *        Patches nachtraeglich angehaengt — die verloren aber das Timing-Rennen
 *        gegen den innerHTML-Rebuild dieses Patches (v.a. auf Mobile), sodass
 *        Menue-Kategorien fehlten. Jetzt stehen alle SuperAdmin-Links direkt in
 *        der festen Liste -> immer vollstaendig, Desktop wie Mobile, kein Race.
 *        Die Einzelpatches bleiben (harmlos, ueberspringen per Existenz-Check).
 *        Hash-Praefix v221->v222 fuer sauberen Rebuild.
 * v2.21: REVERT Admin-Link "Webinare" wieder entfernt (Webinar-Funktion bleibt
 *        SuperAdmin-only). Hash-Praefix v220->v221 fuer sauberen Rebuild.
 * v2.19: + Admin-Link "Termine" (/admin/booking, Calendly-Clone). Dieser Patch
 *        baut die .sidebar-nav komplett neu (last-write-wins ueber app.js +
 *        admin-booking.js Interval), daher MUSS der Link hier stehen, sonst
 *        erscheint er nur im Mobile-Drawer (#ams-nav), nicht auf Desktop.
 * v2.18: + Admin-Link "KI-Wissensbasis" (/admin/knowledge). Dieser Patch baut
 *        die .sidebar-nav komplett neu (last-write-wins), daher MUSS der Link
 *        hier stehen. Seite: admin-knowledge.js (RAG-Quellen verwalten).
 * v2.17: + Admin-Link "Funnels & Seiten" (/admin/builder). Dieser Patch baut
 *        die .sidebar-nav komplett neu (last-write-wins), daher MUSS der Link
 *        hier stehen — admin-builder-sidebar-patch.js wurde entfernt.
 * v2.16: + Widerruf-Link in RECHTLICHES-Sektion (Member). War hardcoded nur
 *        Impressum/Datenschutz/AGB — Widerrufsbelehrung fehlte trotz
 *        published=1. + /legal/widerrufsbelehrung in LITE_MEMBER_HREFS, sonst
 *        entfernt cleanupMemberLeaks den Link wieder.
 * v2.15: + SuperAdmin-Link "Login-Nachweis" (/superadmin/member-logins) nach
 *        "Kunden". Dieser Patch baut die .sidebar-nav komplett neu (last-write-
 *        wins ueber app.js), daher MUSS der Link hier stehen, sonst erscheint
 *        er weder Desktop noch im Mobile-Drawer (superadmin-mobile-sidebar-fix
 *        nutzt dieselbe native Nav).
 * v2.14: cleanupMemberLeaks entfernte die injizierten Spaces-Links (/spaces/:id
 *        aus community-spaces-sidebar-icons.js) → "SPACES"-Sektion blieb leer im
 *        Burger-Drawer. Jetzt: /spaces + /spaces/:id + alle Links innerhalb einer
 *        .csi-section sind geschuetzt und werden nie entfernt. /spaces in
 *        LITE_MEMBER_HREFS aufgenommen.
 * v2.13: Videokurse-Link feature-gegated (PlanCheck video_courses).
 * v2.12: + SuperAdmin-Link "SEO-Ratgeber" (Mobile-Parity)
 * v2.11: + SuperAdmin-Link "Angebote / Features"
 * v2.10: BUGFIX icon('video') → Emoji
 * v2.9: + Admin: Link "Videokurse"
 * v2.8: + Admin & Member: Punkte/Rewards-Links
 */
(function () {
    'use strict';

    var REBUILD_GUARD = false;
    var BUILT_HASH = '';
    var BUILT_FLAG = 'data-lite-built-v223';

    // Feature-Gate Videokurse: null=unbekannt, true/false=aufgeloest
    var COURSES_ACCESS = null;
    var COURSES_RESOLVING = false;

    var LITE_MEMBER_HREFS = [
        '/dashboard', '/feed', '/spaces', '/support', '/profile', '/rewards', '/courses',
        '/legal/impressum', '/legal/datenschutz', '/legal/agb', '/legal/widerrufsbelehrung'
    ];

    function resolveCoursesAccess() {
        if (COURSES_ACCESS !== null || COURSES_RESOLVING) return;
        if (typeof State !== 'undefined' && State.user && State.user.role === 'superadmin') {
            COURSES_ACCESS = true; return;
        }
        if (!window.PlanCheck || !PlanCheck.isEnabled) return; // admin-plan.js noch nicht da
        COURSES_RESOLVING = true;
        PlanCheck.isEnabled('video_courses').then(function (ok) {
            COURSES_ACCESS = !!ok;
            COURSES_RESOLVING = false;
            BUILT_HASH = ''; // Rebuild erzwingen
            rebuildSidebar();
        }).catch(function () { COURSES_RESOLVING = false; });
    }

    function emoji(e) {
        return '<span style="font-size:16px;line-height:1;width:18px;display:inline-block;text-align:center">' + e + '</span>';
    }

    function buildHtml() {
        if (typeof State === 'undefined' || !State.user) return '';
        if (typeof icon !== 'function') return '';

        resolveCoursesAccess();

        var role = State.user.role || 'member';
        var isSuperAdmin = role === 'superadmin';
        var isAdmin = role === 'admin' || isSuperAdmin;
        var cur = (window.Router && Router.current) || location.pathname;
        var showCourses = COURSES_ACCESS === true; // nur bei bestaetigtem Zugriff

        var isOnAdminPath = cur.indexOf('/admin') === 0 && cur.indexOf('/superadmin') !== 0;

        function lnk(href, ico, label) {
            var active = cur === href || (href.length > 1 && cur.indexOf(href) === 0 && (cur.length === href.length || cur.charAt(href.length) === '/'));
            return '<a href="' + href + '" data-link class="' + (active ? 'active' : '') + '">' + icon(ico) + ' ' + label + '</a>';
        }

        function lnkEmoji(href, e, label) {
            var active = cur === href || (href.length > 1 && cur.indexOf(href) === 0 && (cur.length === href.length || cur.charAt(href.length) === '/'));
            return '<a href="' + href + '" data-link class="' + (active ? 'active' : '') + '" style="display:flex;align-items:center;gap:10px">' + emoji(e) + '<span>' + label + '</span></a>';
        }

        var legalSection = '<div class="sidebar-section"><span>' + icon('shield') + ' RECHTLICHES</span></div>' +
            lnk('/legal/impressum', 'shield', 'Impressum') +
            lnk('/legal/datenschutz', 'shield', 'Datenschutz') +
            lnk('/legal/agb', 'shield', 'AGB') +
            lnk('/legal/widerrufsbelehrung', 'shield', 'Widerruf');

        if (isSuperAdmin && !isOnAdminPath) {
            return '<div class="sidebar-section"><span>' + icon('zap') + ' PLATTFORM</span></div>' +
                lnk('/superadmin', 'chart', 'Dashboard') +
                lnk('/superadmin/tenants', 'users', 'Kunden') +
                lnk('/superadmin/member-logins', 'eye', 'Login-Nachweis') +
                lnk('/superadmin/finance', 'dollar', 'Plans & Billing') +
                lnk('/superadmin/features', 'settings', 'Angebote / Features') +
                lnk('/superadmin/providers', 'plug', 'AI-Fallback') +
                lnk('/superadmin/partners', 'share', 'Affiliate-Pool') +
                '<div class="sidebar-section"><span>' + icon('video') + ' INHALT</span></div>' +
                lnk('/superadmin/tutorial-videos', 'video', 'Tutorials') +
                lnkEmoji('/superadmin/webinars', '\u{1F3A5}', 'Webinare') +
                lnkEmoji('/superadmin/member-courses', '\u{1F393}', 'Mitglieder-Kurse') +
                lnkEmoji('/superadmin/wp-plugins', '\u{1F50C}', 'WP-Plugins') +
                lnkEmoji('/superadmin/wp-plugin-licenses', '\u{1F511}', 'WP-Lizenzen') +
                '<div class="sidebar-section"><span>' + emoji('\u{1F4C8}') + ' MARKETING</span></div>' +
                lnkEmoji('/superadmin/seo', '\u{1F4DD}', 'SEO-Ratgeber') +
                lnkEmoji('/superadmin/seo-rankings', '\u{1F4CA}', 'SEO-Rankings') +
                lnkEmoji('/superadmin/mail-campaigns', '\u{1F4E7}', 'Mailjet-Kampagnen') +
                lnkEmoji('/superadmin/testimonials', '\u{2B50}', 'Testimonials') +
                '<div class="sidebar-section"><span>' + icon('settings') + ' SYSTEM</span></div>' +
                lnk('/superadmin/support', 'headset', 'Support-Inbox') +
                lnk('/superadmin/settings', 'settings', 'System');
        }
        if (isAdmin) {
            return '<div class="sidebar-section"><span>' + icon('admin') + ' ADMIN</span></div>' +
                lnk('/admin', 'chart', 'Dashboard') +
                lnk('/admin/members', 'users', 'Mitglieder') +
                lnk('/admin/community/calendar', 'calendar', 'Auto-Post-Kalender') +
                lnkEmoji('/admin/builder', '\u{1F9E9}', 'Funnels & Seiten') +
                (showCourses ? lnkEmoji('/admin/courses', '\u{1F3AC}', 'Videokurse') : '') +
                lnkEmoji('/admin/knowledge', '\u{1F9E0}', 'KI-Wissensbasis') +
                lnk('/admin/booking', 'calendar', 'Termine') +
                lnk('/admin/push', 'bell', 'Push-Nachrichten') +
                lnk('/admin/gamification', 'star', 'Punkte & Rewards') +
                lnk('/admin/referral', 'share', 'Empfehlungen') +
                lnk('/admin/branding', 'target', 'Branding') +
                lnk('/admin/integrations', 'plug', 'Integrationen (AI-Key)') +
                lnk('/admin/partners', 'share', 'Affiliate-Produkte') +
                lnk('/admin/support', 'support', 'Support') +
                lnk('/admin/legal', 'shield', 'Legal/DSGVO') +
                lnk('/admin/settings', 'settings', 'Einstellungen') +
                (isSuperAdmin ? '<div class="sidebar-section"><span>' + icon('zap') + ' PLATTFORM</span></div>' +
                    lnk('/superadmin/tenants', 'users', 'Zur\u00fcck zur Plattform') : '');
        }
        return lnk('/dashboard', 'home', 'Dashboard') +
            lnk('/feed', 'users', 'Community') +
            (showCourses ? lnkEmoji('/courses', '\u{1F3AC}', 'Kurse') : '') +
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
        var allowed = LITE_MEMBER_HREFS.slice();
        if (COURSES_ACCESS !== true) {
            // /courses nur erlaubt wenn Zugriff bestaetigt
            allowed = allowed.filter(function (h) { return h !== '/courses'; });
        }
        var links = nav.querySelectorAll('a[data-link]');
        for (var i = 0; i < links.length; i++) {
            var href = links[i].getAttribute('href');
            if (!href) continue;
            // Injizierte Spaces-Links (community-spaces-sidebar-icons.js) schuetzen
            if (href === '/spaces' || href.indexOf('/spaces/') === 0) continue;
            if (links[i].closest && links[i].closest('.csi-section')) continue;
            if (allowed.indexOf(href) === -1) {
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
        var hash = 'v223_' + (COURSES_ACCESS === true ? 'c1' : 'c0') + '_' + html.length;
        if (BUILT_HASH === hash && nav.getAttribute(BUILT_FLAG) === '1') {
            cleanupMemberLeaks();
            return;
        }
        REBUILD_GUARD = true;
        try {
            nav.innerHTML = html;
            ['data-lite-built','data-lite-built-v23','data-lite-built-v24',
             'data-lite-built-v25','data-lite-built-v26','data-lite-built-v27',
             'data-lite-built-v28','data-lite-built-v29','data-lite-built-v210',
             'data-lite-built-v211','data-lite-built-v212','data-lite-built-v213',
             'data-lite-built-v222']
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

    function clearBuiltFlags(nav) {
        if (!nav) return;
        ['data-lite-built-v223','data-lite-built-v222','data-lite-built-v213','data-lite-built-v212','data-lite-built-v211','data-lite-built-v210','data-lite-built-v29','data-lite-built-v28',
         'data-lite-built','data-lite-built-v23','data-lite-built-v24',
         'data-lite-built-v25','data-lite-built-v26','data-lite-built-v27']
            .forEach(function(a){ nav.removeAttribute(a); });
    }

    function hookRouter() {
        if (typeof Router === 'undefined' || !Router.resolve) {
            setTimeout(hookRouter, 50);
            return;
        }
        var origResolve = Router.resolve.bind(Router);
        Router.resolve = async function () {
            clearBuiltFlags(document.querySelector('.sidebar-nav'));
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
        clearBuiltFlags(document.querySelector('.sidebar-nav'));
        BUILT_HASH = '';
        setTimeout(rebuildSidebar, 50);
    });

    console.log('[Sidebar-Lite] v2.23 \u2014 + Admin-Link Empfehlungen');
})();
