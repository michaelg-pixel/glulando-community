/**
 * admin-spaces-quick-access.js — Spaces Schnellzugriff v1.0
 * Platziert "Spaces verwalten" Button auf Community-relevanten Admin-Seiten,
 * da /admin/spaces nicht in der Auto-Pin-Sidebar erscheint.
 */
(function () {
    'use strict';

    var TARGET_ROUTES = [
        '/admin/members',
        '/admin/community-autopost',
        '/admin/community-calendar',
        '/dashboard'
    ];

    var BAR_ID = 'asqa-bar';

    function injectCSS() {
        if (document.getElementById('asqa-css')) return;
        var s = document.createElement('style');
        s.id = 'asqa-css';
        s.textContent = [
            '#asqa-bar{display:flex;align-items:center;justify-content:space-between;padding:10px 16px;margin:0 0 12px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;font-size:13px;color:#334155}',
            '#asqa-bar .asqa-label{display:flex;align-items:center;gap:8px;font-weight:500}',
            '#asqa-bar .asqa-icon{width:18px;height:18px;flex-shrink:0;color:#64748b}',
            '#asqa-bar .asqa-btn{display:inline-flex;align-items:center;gap:6px;padding:6px 12px;background:#fff;color:#1e293b;border:1px solid #cbd5e1;border-radius:8px;font-size:12px;font-weight:600;cursor:pointer;text-decoration:none;transition:all .15s}',
            '#asqa-bar .asqa-btn:hover{background:#1e293b;color:#fff;border-color:#1e293b}',
            '@media(max-width:640px){#asqa-bar{padding:9px 12px;font-size:12px}#asqa-bar .asqa-btn{padding:5px 10px;font-size:11px}#asqa-bar .asqa-label span:not(.asqa-icon-wrap){display:none}}'
        ].join('\n');
        document.head.appendChild(s);
    }

    function injectBar() {
        if (TARGET_ROUTES.indexOf(location.pathname) === -1) {
            var old = document.getElementById(BAR_ID);
            if (old) old.remove();
            return;
        }
        if (document.getElementById(BAR_ID)) return;

        // Nur für Admin/SuperAdmin
        if (typeof State === 'undefined' || !State.user) return;
        var role = State.user.role;
        if (role !== 'admin' && role !== 'superadmin') return;

        var pc = document.querySelector('.page-content') || document.querySelector('#page-content') || document.querySelector('main');
        if (!pc) return;

        var bar = document.createElement('div');
        bar.id = BAR_ID;
        bar.innerHTML =
            '<div class="asqa-label">' +
                '<span class="asqa-icon-wrap"><svg class="asqa-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18"/><path d="M9 9v12"/></svg></span>' +
                '<span>Community-Spaces verwalten</span>' +
            '</div>' +
            '<button class="asqa-btn" type="button">\u00d6ffnen \u2192</button>';

        pc.prepend(bar);
        bar.querySelector('.asqa-btn').addEventListener('click', function () {
            if (typeof Router !== 'undefined') Router.navigate('/admin/spaces');
            else location.href = '/admin/spaces';
        });
    }

    injectCSS();

    // Bei Route-Wechsel neu prüfen
    var _boot = setInterval(function () {
        if (typeof Router === 'undefined') return;
        clearInterval(_boot);
        var _orig = Router.resolve.bind(Router);
        Router.resolve = async function () {
            await _orig.apply(Router, arguments);
            var old = document.getElementById(BAR_ID);
            if (old) old.remove();
            setTimeout(injectBar, 200);
        };
        setTimeout(injectBar, 300);
    }, 80);
})();
