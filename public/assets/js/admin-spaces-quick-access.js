/**
 * admin-spaces-quick-access.js — Spaces & Widgets Schnellzugriff v2.1
 * v2.1: + "Widgets"-Button (fuehrt zu /admin/widgets)
 *       + Bar erscheint auch auf /admin/spaces selbst (ohne den "Spaces oeffnen"-Button dort)
 * v2.0: Inline "+ Neuer Space" Button (oeffnet Space-Modal direkt)
 * v1.0: Bar mit "Spaces verwalten" Button auf /admin/community-calendar + /admin/members
 */
(function () {
    'use strict';

    var TARGET_ROUTES = [
        '/admin/members',
        '/admin/community-autopost',
        '/admin/community-calendar',
        '/admin/spaces',
        '/admin/widgets',
        '/dashboard'
    ];

    var BAR_ID = 'asqa-bar';

    function injectCSS() {
        if (document.getElementById('asqa-css')) return;
        var s = document.createElement('style');
        s.id = 'asqa-css';
        s.textContent = [
            '#asqa-bar{display:flex;align-items:center;justify-content:space-between;padding:10px 16px;margin:0 0 12px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;font-size:13px;color:#334155;flex-wrap:wrap;gap:8px}',
            '#asqa-bar .asqa-label{display:flex;align-items:center;gap:8px;font-weight:500;flex:1;min-width:140px}',
            '#asqa-bar .asqa-icon{width:18px;height:18px;flex-shrink:0;color:#64748b}',
            '#asqa-bar .asqa-actions{display:flex;gap:6px;flex-shrink:0;flex-wrap:wrap}',
            '#asqa-bar .asqa-btn{display:inline-flex;align-items:center;gap:6px;padding:6px 12px;background:#fff;color:#1e293b;border:1px solid #cbd5e1;border-radius:8px;font-size:12px;font-weight:600;cursor:pointer;text-decoration:none;transition:all .15s;white-space:nowrap}',
            '#asqa-bar .asqa-btn:hover{background:#1e293b;color:#fff;border-color:#1e293b}',
            '#asqa-bar .asqa-btn.asqa-primary{background:#3b82f6;color:#fff;border-color:#3b82f6}',
            '#asqa-bar .asqa-btn.asqa-primary:hover{background:#2563eb;border-color:#2563eb}',
            '#asqa-bar .asqa-btn.active{background:#1e293b;color:#fff;border-color:#1e293b}',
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

        if (typeof State === 'undefined' || !State.user) return;
        var role = State.user.role;
        if (role !== 'admin' && role !== 'superadmin') return;

        var pc = document.querySelector('.page-content') || document.querySelector('#page-content') || document.querySelector('main');
        if (!pc) return;

        var path = location.pathname;
        var bar = document.createElement('div');
        bar.id = BAR_ID;

        var actions = '';
        // "+ Neuer Space" — wenn nicht /admin/widgets
        if(path !== '/admin/widgets'){
            actions += '<button class="asqa-btn asqa-primary" data-act="new-space" type="button">+ Neuer Space</button>';
        }
        // Spaces-Tab
        actions += '<button class="asqa-btn'+(path === '/admin/spaces' ? ' active' : '')+'" data-act="goto-spaces" type="button">\uD83C\uDFA8 Spaces</button>';
        // Widgets-Tab
        actions += '<button class="asqa-btn'+(path === '/admin/widgets' ? ' active' : '')+'" data-act="goto-widgets" type="button">\u2699 Widgets</button>';

        bar.innerHTML =
            '<div class="asqa-label">' +
                '<span class="asqa-icon-wrap"><svg class="asqa-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M3 9h18"/><path d="M9 9v12"/></svg></span>' +
                '<span>Spaces &amp; Widgets verwalten</span>' +
            '</div>' +
            '<div class="asqa-actions">' + actions + '</div>';

        pc.prepend(bar);

        var newBtn = bar.querySelector('[data-act="new-space"]');
        if(newBtn) newBtn.addEventListener('click', function(){ navigate('/admin/spaces#new'); });
        bar.querySelector('[data-act="goto-spaces"]').addEventListener('click', function(){ navigate('/admin/spaces'); });
        bar.querySelector('[data-act="goto-widgets"]').addEventListener('click', function(){ navigate('/admin/widgets'); });
    }

    function navigate(target){
        var hash = '';
        if(target.indexOf('#') >= 0){
            hash = target.substring(target.indexOf('#'));
            target = target.substring(0, target.indexOf('#'));
        }
        if (typeof Router !== 'undefined') {
            Router.navigate(target);
            if(hash) setTimeout(function(){ location.hash = hash; tryAutoOpen(); }, 250);
        } else {
            location.href = target + hash;
        }
    }

    /** Wenn /admin/spaces mit #new geladen wird, "+ Neuer Space"-Button automatisch klicken */
    function tryAutoOpen(){
        if(location.pathname !== '/admin/spaces') return;
        if(location.hash !== '#new') return;
        var attempts = 0;
        var iv = setInterval(function(){
            attempts++;
            var btn = document.getElementById('add-space-btn');
            if(btn){
                clearInterval(iv);
                btn.click();
                history.replaceState(null, '', '/admin/spaces');
            } else if(attempts > 30){ clearInterval(iv); }
        }, 100);
    }

    injectCSS();

    if(location.pathname === '/admin/spaces' && location.hash === '#new'){
        setTimeout(tryAutoOpen, 300);
    }

    var _boot = setInterval(function () {
        if (typeof Router === 'undefined') return;
        clearInterval(_boot);
        var _orig = Router.resolve.bind(Router);
        Router.resolve = async function () {
            await _orig.apply(Router, arguments);
            var old = document.getElementById(BAR_ID);
            if (old) old.remove();
            setTimeout(injectBar, 200);
            setTimeout(tryAutoOpen, 300);
        };
        setTimeout(injectBar, 300);
    }, 80);
})();
