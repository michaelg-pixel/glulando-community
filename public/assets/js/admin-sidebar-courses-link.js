/**
 * glulando — Admin Sidebar Courses Link v1.1
 * v1.1: BUGFIX innerHTML — Emoji statt icon('video') (icon-Fn returnt "flex"-Strings).
 *       + explizite Sichtbarkeits-Styles (display, color, padding).
 *       + Selbst-Reinjection wenn Element entfernt/überschrieben wird.
 * v1.0: Initial defensiver Inject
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

    function buildLink() {
        var cur = (window.Router && Router.current) || location.pathname;
        var href = '/admin/courses';
        var active = cur === href || cur.indexOf(href + '/') === 0;
        var a = document.createElement('a');
        a.setAttribute('href', href);
        a.setAttribute('data-link', '');
        a.setAttribute(INSERTED_FLAG, '1');
        if (active) a.className = 'active';
        // Explizite Sichtbarkeit (defensiv)
        a.style.display = 'flex';
        a.style.alignItems = 'center';
        a.style.gap = '10px';
        // Sauberes innerHTML mit Emoji — kein icon()-Call
        a.innerHTML = '<span style="font-size:16px;line-height:1;width:18px;text-align:center">\u{1F3AC}</span><span>Videokurse</span>';
        return a;
    }

    function inject() {
        if (!isAdminContext()) return;
        var nav = document.querySelector('.sidebar-nav') || document.querySelector('#sidebar .nav') || document.querySelector('#sidebar');
        if (!nav) return;

        // Existierenden defekten Link entfernen (von v1.0 oder anderer Quelle mit kaputtem innerHTML)
        var existing = nav.querySelector('a[href="/admin/courses"]');
        if (existing) {
            var text = (existing.textContent || '').trim();
            // Wenn vorhanden UND sauber → fertig
            if (text === 'Videokurse' || /^[\u{1F3AC}]?\s*Videokurse$/u.test(text)) {
                return;
            }
            // Sonst neu erstellen
            existing.parentNode.removeChild(existing);
        }

        // Anker suchen
        var anchor = nav.querySelector('a[href="/admin/push"]')
            || nav.querySelector('a[href="/admin/gamification"]')
            || nav.querySelector('a[href="/admin/community/calendar"]')
            || nav.querySelector('a[href="/admin/members"]')
            || nav.querySelector('a[href^="/admin"]');

        var link = buildLink();
        if (anchor && anchor.parentNode) {
            anchor.parentNode.insertBefore(link, anchor);
        } else {
            nav.appendChild(link);
        }
    }

    function init() {
        inject();

        var obs = new MutationObserver(function () { inject(); });
        var target = document.querySelector('#sidebar') || document.body;
        obs.observe(target, { childList: true, subtree: true });

        if (typeof Router !== 'undefined' && Router.resolve) {
            var orig = Router.resolve.bind(Router);
            Router.resolve = async function () {
                var r = await orig();
                setTimeout(inject, 50);
                setTimeout(inject, 250);
                return r;
            };
        }

        setInterval(inject, 1500);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
