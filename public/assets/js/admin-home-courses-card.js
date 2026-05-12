/**
 * glulando — Admin Home Courses Card v1.0
 *
 * Zeigt eine prominente "Videokurse"-Karte auf /admin (Dashboard).
 * Klick → /admin/courses. Funktioniert unabhängig von Sidebar-Patches.
 *
 * Mobile-optimiert
 */
(function () {
    'use strict';
    if (window.__glAdminHomeCoursesCard) return;
    window.__glAdminHomeCoursesCard = true;

    var FLAG = 'data-gl-courses-card';

    function isAdminHome() {
        var p = location.pathname;
        if (p !== '/admin' && p !== '/admin/' && p !== '/admin/home' && p !== '/admin/dashboard') return false;
        if (typeof State === 'undefined' || !State.user) return false;
        var r = State.user.role || 'member';
        return r === 'admin' || r === 'superadmin';
    }

    function findContainer() {
        // Versuche typische Admin-Home-Container in dieser Reihenfolge
        return document.querySelector('#admin-area .kpi-grid')
            || document.querySelector('#admin-area .grid')
            || document.querySelector('#admin-area')
            || document.querySelector('.admin-home')
            || document.querySelector('main .container')
            || document.querySelector('main');
    }

    function buildCard() {
        var a = document.createElement('a');
        a.href = '/admin/courses';
        a.setAttribute('data-link', '');
        a.setAttribute(FLAG, '1');
        a.style.cssText = 'display:block;text-decoration:none;color:inherit;background:linear-gradient(135deg,#4f46e5,#8b5cf6);border-radius:12px;padding:18px 20px;margin:0 0 16px;box-shadow:0 4px 12px rgba(79,70,229,.15);transition:transform .15s';
        a.onmouseover = function () { a.style.transform = 'translateY(-2px)'; };
        a.onmouseout = function () { a.style.transform = 'translateY(0)'; };
        a.innerHTML =
            '<div style="display:flex;align-items:center;gap:14px;color:#fff">' +
                '<div style="font-size:32px;line-height:1">\u{1F3AC}</div>' +
                '<div style="flex:1;min-width:0">' +
                    '<div style="font-weight:700;font-size:16px;margin-bottom:2px">Videokurse</div>' +
                    '<div style="font-size:13px;opacity:.9">Erstelle und verkaufe eigene Online-Kurse</div>' +
                '</div>' +
                '<div style="font-size:18px;opacity:.9">\u2192</div>' +
            '</div>';
        return a;
    }

    function inject() {
        if (!isAdminHome()) return;
        if (document.querySelector('a[' + FLAG + ']')) return;
        var container = findContainer();
        if (!container) return;
        var card = buildCard();
        // Ganz nach oben einfügen
        if (container.firstChild) container.insertBefore(card, container.firstChild);
        else container.appendChild(card);
    }

    function init() {
        inject();
        new MutationObserver(inject).observe(document.body, { childList: true, subtree: true });
        if (typeof Router !== 'undefined' && Router.resolve) {
            var orig = Router.resolve.bind(Router);
            Router.resolve = async function () {
                var r = await orig();
                setTimeout(inject, 100);
                setTimeout(inject, 400);
                return r;
            };
        }
        setInterval(inject, 2000);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
