/**
 * glulando — Admin Courses FAB (Floating Action Button) v1.0
 *
 * Schwebender Button rechts unten, der auf JEDER Admin-Seite den
 * Zugriff auf Videokurse ermoeglicht. Bewusst unabhaengig von Sidebar,
 * Container, Cache. Nutzt fixed-position + maximum z-index.
 *
 * Mobile-optimiert (kompakt, nur Icon)
 */
(function () {
    'use strict';
    if (window.__glAdminCoursesFab) return;
    window.__glAdminCoursesFab = true;

    var BTN_ID = 'gl-courses-fab';

    function isAdminContext() {
        var p = location.pathname;
        if (p.indexOf('/admin') !== 0) return false;
        // Auf /admin/courses selbst nicht zeigen
        if (p === '/admin/courses' || p.indexOf('/admin/courses/') === 0) return false;
        if (typeof State === 'undefined' || !State.user) return false;
        var r = State.user.role || 'member';
        return r === 'admin' || r === 'superadmin';
    }

    function inject() {
        var existing = document.getElementById(BTN_ID);
        if (!isAdminContext()) {
            if (existing) existing.remove();
            return;
        }
        if (existing) return;

        var isMobile = window.innerWidth < 640;

        var btn = document.createElement('a');
        btn.id = BTN_ID;
        btn.href = '/admin/courses';
        btn.setAttribute('data-link', '');
        btn.title = 'Videokurse';
        btn.style.cssText = [
            'position:fixed',
            'bottom:' + (isMobile ? '80px' : '24px'),
            'right:' + (isMobile ? '16px' : '24px'),
            'background:linear-gradient(135deg,#4f46e5,#8b5cf6)',
            'color:#fff',
            'border-radius:' + (isMobile ? '50%' : '28px'),
            'padding:' + (isMobile ? '16px' : '14px 22px'),
            'box-shadow:0 6px 20px rgba(79,70,229,.45)',
            'z-index:99999',
            'text-decoration:none',
            'font-weight:600',
            'font-size:14px',
            'display:flex',
            'align-items:center',
            'gap:10px',
            'cursor:pointer',
            'transition:transform .15s, box-shadow .15s',
            isMobile ? 'width:56px;height:56px;justify-content:center' : ''
        ].join(';');

        btn.innerHTML = isMobile
            ? '<span style="font-size:22px;line-height:1">\u{1F3AC}</span>'
            : '<span style="font-size:20px;line-height:1">\u{1F3AC}</span><span>Videokurse</span>';

        btn.onmouseover = function () {
            btn.style.transform = 'translateY(-2px)';
            btn.style.boxShadow = '0 8px 24px rgba(79,70,229,.55)';
        };
        btn.onmouseout = function () {
            btn.style.transform = 'translateY(0)';
            btn.style.boxShadow = '0 6px 20px rgba(79,70,229,.45)';
        };

        document.body.appendChild(btn);
    }

    function init() {
        inject();
        new MutationObserver(inject).observe(document.body, { childList: true, subtree: true });
        if (typeof Router !== 'undefined' && Router.resolve) {
            var orig = Router.resolve.bind(Router);
            Router.resolve = async function () {
                var r = await orig();
                setTimeout(inject, 100);
                return r;
            };
        }
        window.addEventListener('popstate', function () { setTimeout(inject, 100); });
        window.addEventListener('resize', function () {
            var b = document.getElementById(BTN_ID);
            if (b) { b.remove(); inject(); }
        });
        setInterval(inject, 2000);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
