/**
 * member-support-rail-patch.js v2.3 (03.06.2026)
 * Repliziert die WhatsApp-Rail aus /dashboard auf /support.
 * Versteckt die normale Layout-Sidebar+Topbar und rendert eine echte
 * .wa-rail (60px) links — identischer Look wie auf /dashboard.
 *
 * v2.2: Scroll-Versuch via overflow auf body/main-content (unzureichend).
 * v2.3: Echter Scroll-Fix — #page-content wird selbst zum scrollenden
 *       Container: feste height:100vh + overflow-y:auto. Unabhaengig davon,
 *       welcher aeussere Wrapper overflow:hidden setzt.
 *
 * Nur Member, nur Desktop (Mobile bleibt mit Hamburger).
 */
(function () {
    'use strict';

    if (window.__supportRailInit) return;
    window.__supportRailInit = true;

    // Sicherstellen, dass member-wa-desktop.css geladen ist (sonst kein .wa-rail-Style)
    function ensureCss() {
        if (document.querySelector('link[href*="member-wa-desktop.css"]')) return;
        var l = document.createElement('link');
        l.rel = 'stylesheet';
        l.href = '/assets/css/member-wa-desktop.css?v=20260502-v1';
        document.head.appendChild(l);
    }

    // Zusatz-CSS nur fuer den Support-Rail-Modus
    if (!document.getElementById('support-rail-extra-css')) {
        var s = document.createElement('style');
        s.id = 'support-rail-extra-css';
        s.textContent = [
            '@media (min-width: 769px) {',
            '  body.support-rail .sidebar { display: none !important; }',
            '  body.support-rail .topbar { display: none !important; }',
            '  body.support-rail { background: #f0f2f5 !important; }',
            '  body.support-rail.dark { background: #0b141a !important; }',
            '  body.support-rail .main-content {',
            '    margin-left: 0 !important;',
            '    width: 100% !important;',
            '    max-width: 100% !important;',
            '    left: 0 !important;',
            '    right: 0 !important;',
            '    height: 100vh !important;',
            '    overflow: hidden !important;',
            '  }',
            '  body.support-rail .page-content { padding: 0 !important; }',
            '  #support-rail {',
            '    position: fixed; left: 0; top: 0; bottom: 0;',
            '    height: 100vh; height: 100dvh; z-index: 80;',
            '    background: #fff; border-right: 1px solid #e2e8f0;',
            '  }',
            '  body.dark #support-rail { background: #111b21; border-right-color: #2a3942; }',
            '  body.support-rail .page-content > * { margin-left: 60px; }',
            /* #page-content ist der EIGENTLICHE Scroll-Container */
            '  body.support-rail #page-content {',
            '    background: #f0f2f5;',
            '    height: 100vh !important; height: 100dvh !important;',
            '    max-height: 100vh !important;',
            '    overflow-y: auto !important; overflow-x: hidden !important;',
            '    -webkit-overflow-scrolling: touch;',
            '    width: 100%; padding: 24px 24px 80px 84px !important;',
            '    box-sizing: border-box;',
            '  }',
            '  body.dark.support-rail #page-content { background: #0b141a; }',
            '}',
            '@media (max-width: 768px) {',
            '  #support-rail { display: none !important; }',
            '}'
        ].join('\n');
        document.head.appendChild(s);
    }

    var ICONS = {
        community: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 00-3-3.87"/><path d="M16 3.13a4 4 0 010 7.75"/></svg>',
        chat: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M21 15a2 2 0 01-2 2H7l-4 4V5a2 2 0 012-2h14a2 2 0 012 2z"/></svg>',
        globe: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15.3 15.3 0 014 10 15.3 15.3 0 01-4 10 15.3 15.3 0 01-4-10 15.3 15.3 0 014-10z"/></svg>',
        clock: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>',
        media: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>',
        gear: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 00.33 1.82l.06.06a2 2 0 010 2.83 2 2 0 01-2.83 0l-.06-.06a1.65 1.65 0 00-1.82-.33 1.65 1.65 0 00-1 1.51V21a2 2 0 01-4 0v-.09A1.65 1.65 0 009 19.4a1.65 1.65 0 00-1.82.33l-.06.06a2 2 0 01-2.83-2.83l.06-.06A1.65 1.65 0 004.68 15a1.65 1.65 0 00-1.51-1H3a2 2 0 010-4h.09A1.65 1.65 0 004.6 9a1.65 1.65 0 00-.33-1.82l-.06-.06a2 2 0 012.83-2.83l.06.06A1.65 1.65 0 009 4.68a1.65 1.65 0 001-1.51V3a2 2 0 014 0v.09a1.65 1.65 0 001 1.51 1.65 1.65 0 001.82-.33l.06-.06a2 2 0 012.83 2.83l-.06.06A1.65 1.65 0 0019.4 9a1.65 1.65 0 001.51 1H21a2 2 0 010 4h-.09a1.65 1.65 0 00-1.51 1z"/></svg>'
    };

    function buildRail() {
        if (document.getElementById('support-rail')) return;
        var u = (typeof State !== 'undefined' && State.user) || {};
        var ini = ((u.first_name || u.name || u.email || '?') + '')[0].toUpperCase();
        var av = u.avatar_url
            ? '<img class="wa-rb-av" src="' + u.avatar_url + '">'
            : '<span style="width:32px;height:32px;border-radius:50%;background:#dfe5e7;color:#54656f;display:inline-flex;align-items:center;justify-content:center;font-size:12px;font-weight:700">' + ini + '</span>';

        var nav = document.createElement('nav');
        nav.id = 'support-rail';
        nav.className = 'wa-rail';
        nav.innerHTML =
            '<div class="wa-rail-top">' +
            '<button class="wa-rb" data-go="community" title="Community">' + ICONS.community + '</button>' +
            '<button class="wa-rb" data-go="chats" title="Chats">' + ICONS.chat + '</button>' +
            '<button class="wa-rb" data-go="channels" title="Kan\u00e4le">' + ICONS.globe + '</button>' +
            '<button class="wa-rb" data-go="feed" title="Aktuelles">' + ICONS.clock + '</button>' +
            '<button class="wa-rb" data-go="media" title="Medien">' + ICONS.media + '</button>' +
            '</div>' +
            '<div class="wa-rail-bot">' +
            '<button class="wa-rb" data-go="settings" title="Einstellungen">' + ICONS.gear + '</button>' +
            '<button class="wa-rb" data-profile="1" title="Profil">' + av + '</button>' +
            '</div>';
        document.body.appendChild(nav);

        nav.addEventListener('click', function (e) {
            var btn = e.target.closest('button');
            if (!btn || typeof Router === 'undefined') return;
            if (btn.hasAttribute('data-profile')) { Router.navigate('/profile'); return; }
            var sec = btn.getAttribute('data-go');
            if (sec === 'settings') {
                try { localStorage.setItem('gl_wa_section', 'settings'); } catch (e) {}
                Router.navigate('/dashboard');
                return;
            }
            // Section-Hint fuer member-dashboard-wa.js
            try { localStorage.setItem('gl_wa_section', sec); } catch (e) {}
            Router.navigate('/dashboard');
        });
    }

    function removeRail() {
        var n = document.getElementById('support-rail');
        if (n) n.remove();
    }

    function sync() {
        if (typeof State === 'undefined' || !State.user) {
            document.body.classList.remove('support-rail');
            removeRail();
            return;
        }
        var role = State.user.role || 'member';
        var isMember = role !== 'admin' && role !== 'superadmin';
        var path = location.pathname;
        var isSupport = path === '/support' || path.indexOf('/support/') === 0;
        var on = isMember && isSupport && window.innerWidth >= 769;

        document.body.classList.toggle('support-rail', on);
        if (on) { ensureCss(); buildRail(); } else { removeRail(); }
    }

    setInterval(sync, 400);
    window.addEventListener('resize', sync);
    sync();
})();
