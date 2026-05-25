/**
 * glulando — Admin Sidebar Courses Link v2.0
 * v2.0: Feature-Gate. Link wird nur injiziert, wenn der Admin Zugriff auf
 *       'video_courses' hat (PlanCheck → /api/v1/admin/plan/features, das
 *       serverseitig SuperAdmin/Free/Lifetime/Flags/Purchases beruecksichtigt).
 *       Kein Anspruch → Link wird entfernt statt gezeigt (keine 403-Falle).
 *       SuperAdmin: PlanCheck liefert enabled=true → Link sichtbar.
 * v1.1: BUGFIX innerHTML, Sichtbarkeits-Styles, Selbst-Reinjection
 * v1.0: Initial defensiver Inject
 */
(function () {
    'use strict';
    if (window.__glAdminCoursesLink) return;
    window.__glAdminCoursesLink = true;

    var INSERTED_FLAG = 'data-gl-courses-link';
    var FEATURE = 'video_courses';
    var _access = null; // null=unbekannt, true/false=aufgeloest

    function isAdminContext() {
        if (typeof State === 'undefined' || !State.user) return false;
        var role = State.user.role || 'member';
        return role === 'admin' || role === 'superadmin';
    }

    // Zugriff aufloesen (gecacht via PlanCheck). Bei Unsicherheit: NICHT zeigen.
    function resolveAccess() {
        if (_access !== null) return;
        if (typeof State !== 'undefined' && State.user && State.user.role === 'superadmin') {
            _access = true; inject(); return;
        }
        if (!window.PlanCheck || !PlanCheck.isEnabled) return; // noch nicht geladen
        PlanCheck.isEnabled(FEATURE).then(function (ok) {
            _access = !!ok;
            inject();
        }).catch(function () { /* still unbekannt → kein Link */ });
    }

    function removeLink(nav) {
        var ex = nav.querySelector('a[href="/admin/courses"][' + INSERTED_FLAG + ']');
        if (ex && ex.parentNode) ex.parentNode.removeChild(ex);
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
        a.style.display = 'flex';
        a.style.alignItems = 'center';
        a.style.gap = '10px';
        a.innerHTML = '<span style="font-size:16px;line-height:1;width:18px;text-align:center">\u{1F3AC}</span><span>Videokurse</span>';
        return a;
    }

    function inject() {
        if (!isAdminContext()) return;
        var nav = document.querySelector('.sidebar-nav') || document.querySelector('#sidebar .nav') || document.querySelector('#sidebar');
        if (!nav) return;

        // Kein Anspruch → sicherstellen dass kein Link da ist
        if (_access === false) { removeLink(nav); return; }
        // Noch unbekannt → Aufloesung anstossen, vorerst nichts injizieren
        if (_access !== true) { resolveAccess(); return; }

        var existing = nav.querySelector('a[href="/admin/courses"]');
        if (existing) {
            var text = (existing.textContent || '').trim();
            if (text === 'Videokurse' || /^[\u{1F3AC}]?\s*Videokurse$/u.test(text)) {
                return;
            }
            existing.parentNode.removeChild(existing);
        }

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
        resolveAccess();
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

        setInterval(function () { resolveAccess(); inject(); }, 1500);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
