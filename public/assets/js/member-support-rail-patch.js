/**
 * member-support-rail-patch.js v1.0 (02.05.2026)
 * Wandelt auf /support (nur Member, nur Desktop ab 769px) die normale
 * Layout-Sidebar in eine schmale Icon-Rail um — analog zum WA-Layout
 * auf /dashboard. Mobile bleibt unverändert (Hamburger-Menü).
 *
 * CSS-only Patch + Body-Class-Toggle. Kein Eingriff in bestehende Files.
 */
(function () {
    'use strict';

    if (document.getElementById('member-support-rail-css')) return;

    var css = [
        '@media (min-width: 769px) {',
        '  body.support-rail .sidebar {',
        '    width: 64px !important;',
        '    overflow-x: hidden;',
        '  }',
        '  body.support-rail .sidebar-logo { display: none !important; }',
        '  body.support-rail .sidebar-section { display: none !important; }',
        '  body.support-rail .sidebar-nav {',
        '    padding: 12px 0 !important;',
        '    display: flex; flex-direction: column; gap: 2px;',
        '  }',
        '  body.support-rail .sidebar-nav a {',
        '    justify-content: center !important;',
        '    padding: 12px 0 !important;',
        '    margin: 2px 8px !important;',
        '    font-size: 0 !important;',
        '    border-radius: 10px;',
        '    line-height: 0;',
        '  }',
        '  body.support-rail .sidebar-nav a .icon,',
        '  body.support-rail .sidebar-nav a > svg {',
        '    width: 22px !important;',
        '    height: 22px !important;',
        '    margin: 0 !important;',
        '    flex-shrink: 0;',
        '  }',
        '  body.support-rail .sidebar-nav a[href="/dashboard"],',
        '  body.support-rail .sidebar-nav a[href="/feed"],',
        '  body.support-rail .sidebar-nav a[href="/support"],',
        '  body.support-rail .sidebar-nav a[href="/profile"] {',
        '    display: flex !important;',
        '  }',
        '  body.support-rail .sidebar-footer {',
        '    padding: 12px 8px !important;',
        '    display: flex; justify-content: center;',
        '  }',
        '  body.support-rail .sidebar-footer .truncate,',
        '  body.support-rail .sidebar-footer .badge,',
        '  body.support-rail .sidebar-footer .text-sm { display: none !important; }',
        '  body.support-rail .sidebar-footer a > .flex {',
        '    justify-content: center !important;',
        '    gap: 0 !important;',
        '  }',
        '  body.support-rail .sidebar-footer .avatar {',
        '    width: 36px !important; height: 36px !important; font-size: 14px !important;',
        '  }',
        '  body.support-rail .main-content { margin-left: 64px !important; }',
        '}'
    ].join('\n');

    var style = document.createElement('style');
    style.id = 'member-support-rail-css';
    style.textContent = css;
    document.head.appendChild(style);

    function sync() {
        if (typeof State === 'undefined' || !State.user) {
            document.body.classList.remove('support-rail');
            return;
        }
        var role = State.user.role || 'member';
        var isMember = role !== 'admin' && role !== 'superadmin';
        var path = location.pathname;
        var isSupport = path === '/support' || path.indexOf('/support/') === 0;
        document.body.classList.toggle('support-rail', isMember && isSupport);
    }

    setInterval(sync, 400);
    sync();
})();
