/**
 * glulando — Admin Sidebar Courses Link v1.0
 *
 * Defensiver Patch: Injiziert "Videokurse"-Link in die Admin-Sidebar,
 * egal welche Variante (Lite oder Voll) gerade gerendert wird.
 *
 * Hängt sich per MutationObserver an die Sidebar an und sucht nach
 * existierenden Admin-Links (z.B. /admin/push) als Anker, um den
 * Videokurse-Link daneben einzusetzen.
 *
 * Idempotent (mehrfache Calls schaden nicht).
 */
(function () {
    'use strict';
    if (window.__glAdminCoursesLink) return;
    window.__glAdminCoursesLink = true;

    var INSERTED_FLAG = 'data-gl-courses-link';

    function isAdminContext() {
        if (typeof State === 'undefined' || !State.user) return false;
        var role = State.user.role || 'member';
        return role === 'admin' || role === 'superadmin';
    }

    function getIconHtml(name) {
        if (typeof icon === 'function') return icon(name);
        return '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="23 7 16 12 23 17 23 7"></polygon><rect x="1" y="5" width="15" height="14" rx="2" ry="2"></rect></svg>';
    }

    function buildLink() {
        var cur = (window.Router && Router.current) || location.pathname;
        var href = '/admin/courses';
        var active = cur === href || cur.indexOf(href + '/') === 0;
        var a = document.createElement('a');
        a.setAttribute('href', href);
        a.setAttribute('data-link', '');
        a.setAttribute(INSERTED_FLAG, '1');
        if (active) a.className = 'active';
        a.innerHTML = getIconHtml('video') + ' Videokurse';
        return a;
    }

    function inject() {
        if (!isAdminContext()) return;
        var nav = document.querySelector('.sidebar-nav') || document.querySelector('#sidebar .nav') || document.querySelector('#sidebar');
        if (!nav) return;

        // Schon vorhanden?
        if (nav.querySelector('a[href="/admin/courses"]')) {
            return;
        }

        // Anker suchen: bevorzugt /admin/push, dann /admin/community/calendar, dann /admin
        var anchor = nav.querySelector('a[href="/admin/push"]')
            || nav.querySelector('a[href="/admin/gamification"]')
            || nav.querySelector('a[href="/admin/community/calendar"]')
            || nav.querySelector('a[href="/admin/members"]')
            || nav.querySelector('a[href^="/admin"]');

        var link = buildLink();
        if (anchor && anchor.parentNode) {
            anchor.parentNode.insertBefore(link, anchor);
        } else {
            // Letzter Fallback: einfach an Sidebar anhängen
            nav.appendChild(link);
        }
    }

    function init() {
        inject();

        // Observer für SPA-Rerender
        var obs = new MutationObserver(function () {
            inject();
        });
        var target = document.querySelector('#sidebar') || document.body;
        obs.observe(target, { childList: true, subtree: true });

        // Router-Hook für Active-State
        if (typeof Router !== 'undefined' && Router.resolve) {
            var orig = Router.resolve.bind(Router);
            Router.resolve = async function () {
                var r = await orig();
                setTimeout(inject, 50);
                setTimeout(inject, 250);
                return r;
            };
        }

        // Safety-Net
        setInterval(inject, 1500);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
