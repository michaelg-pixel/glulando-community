/**
 * member-course-player-shell-patch.js v1.3
 *
 * v1.3: STAERKER. v1.2 (clear inline styles + overflow:visible) hat nicht
 *       gereicht -- der Container blieb durch Parent-Constraints (oder
 *       eine CSS-Regel mit hoeherer Spezifitaet) auf Viewport-Hoehe
 *       gekappt, Buttons unsichtbar. Bei Zoom 90% sichtbar -> klassisches
 *       Fixed-Height-Symptom.
 *       Loesung: Page-Content selbst wird zum Fullscreen-Overlay
 *       (position:fixed; inset:0; overflow-y:auto). Damit ist der Player
 *       100% immun gegen alle Parent-Layouts. Gleicher Trick wie
 *       member-course-detail-redirect-to-learn-patch.js fuer die Sales-View.
 *       Beim Verlassen von /learn (show()) wird die position:fixed
 *       automatisch ueber die body-Class wieder entfernt.
 *
 * v1.2: clearStaleStyles + overflow:visible CSS.
 * v1.1: Layout-Shell SYNCHRON vor Router.navigate + Scroll-Reset.
 * v1.0: Layout-Shell-Hide + Race-Condition-Retry.
 *
 * Route: /courses/:slug/learn
 */
(function () {
    'use strict';

    var LEARN_RE = /^\/courses\/[^\/]+\/learn$/;
    var BODY_CLASS = 'gl-course-learn';
    var _wasLearn = false;
    var _retryGuard = false;

    function isLearn(path) {
        return LEARN_RE.test(path || location.pathname);
    }

    function clearStaleStyles() {
        var nodes = [
            document.getElementById('page-content'),
            document.querySelector('.main-content'),
            document.body,
            document.documentElement
        ];
        var props = ['height','minHeight','maxHeight','overflow','overflowY','overflowX'];
        nodes.forEach(function (n) {
            if (!n || !n.style) return;
            props.forEach(function (p) { try { n.style[p] = ''; } catch (e) {} });
        });
    }

    function hide() {
        document.body.classList.add(BODY_CLASS);
        clearStaleStyles();
        try {
            if (typeof Layout !== 'undefined' && Layout.hideShell) Layout.hideShell();
        } catch (e) {}
    }

    function show() {
        document.body.classList.remove(BODY_CLASS);
        clearStaleStyles();
        try {
            if (typeof Layout !== 'undefined' && Layout.showShell) Layout.showShell();
        } catch (e) {}
    }

    function hardScrollTop() {
        try { window.scrollTo({ top: 0, left: 0, behavior: 'auto' }); } catch (e) {
            try { window.scrollTo(0, 0); } catch (e2) {}
        }
        try { if (document.documentElement) document.documentElement.scrollTop = 0; } catch (e) {}
        try { if (document.body) document.body.scrollTop = 0; } catch (e) {}
        /* v1.3: Page-Content ist jetzt selbst scrollbar */
        var pc = document.getElementById('page-content');
        if (pc) { try { pc.scrollTop = 0; } catch (e) {} }
    }

    function pageHtml() {
        var pc = document.getElementById('page-content');
        var app = document.getElementById('app');
        return (pc ? pc.innerHTML : '') + (app ? app.innerHTML : '');
    }

    function is404() {
        var h = pageHtml();
        return h.indexOf('Zum Dashboard') !== -1 && h.indexOf('Seite nicht gefunden') !== -1;
    }

    function maybeRetry() {
        if (_retryGuard) return;
        if (!isLearn()) return;
        if (!is404()) return;
        if (typeof Router === 'undefined' || !Router.resolve) return;
        if (typeof State !== 'undefined' && !State.token) return;
        _retryGuard = true;
        try { Router.resolve(); } catch (e) {}
        setTimeout(function () { _retryGuard = false; }, 1500);
    }

    function applyForCurrentPath() {
        var now = isLearn();
        if (now && !_wasLearn) hide();
        else if (!now && _wasLearn) show();
        _wasLearn = now;
    }

    function hookRouter() {
        if (typeof Router === 'undefined' || typeof Router.navigate !== 'function') {
            return setTimeout(hookRouter, 100);
        }
        if (Router._learnShellHooked) return;
        Router._learnShellHooked = true;

        var origNav = Router.navigate.bind(Router);
        Router.navigate = function (path, replace) {
            var willBeLearn = typeof path === 'string' && LEARN_RE.test(path);
            if (willBeLearn) {
                try { hide(); _wasLearn = true; } catch (e) {}
                hardScrollTop();
            }

            var result = origNav(path, replace);
            try {
                Promise.resolve(result).then(function () {
                    setTimeout(function () {
                        applyForCurrentPath();
                        if (isLearn()) { clearStaleStyles(); hardScrollTop(); }
                        maybeRetry();
                    }, 80);
                    setTimeout(function () {
                        if (isLearn()) { clearStaleStyles(); hardScrollTop(); }
                        maybeRetry();
                    }, 600);
                });
            } catch (e) {}
            return result;
        };
    }

    window.addEventListener('popstate', function () {
        setTimeout(function () {
            applyForCurrentPath();
            if (isLearn()) { clearStaleStyles(); hardScrollTop(); }
            maybeRetry();
        }, 50);
    });

    function bootInit() {
        applyForCurrentPath();
        setTimeout(maybeRetry, 200);
        setTimeout(maybeRetry, 800);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            bootInit();
            hookRouter();
        });
    } else {
        bootInit();
        hookRouter();
    }

    document.addEventListener('gl-ready', function () {
        applyForCurrentPath();
        setTimeout(maybeRetry, 100);
    });

    /* v1.3: Page-Content als Fullscreen-Overlay (position:fixed; inset:0).
       Damit hat der Player IMMER seinen eigenen Scroll-Kontext und ist
       komplett immun gegen jeden Parent-Constraint (max-height, overflow:hidden,
       height:100vh etc). Gleicher Mechanismus wie die Sales-Overlay-View. */
    (function injectCss() {
        if (document.getElementById('gl-course-learn-css')) return;
        var s = document.createElement('style');
        s.id = 'gl-course-learn-css';
        s.textContent =
            /* Shell verstecken */
            'body.' + BODY_CLASS + ' .sidebar,' +
            'body.' + BODY_CLASS + ' .topbar,' +
            'body.' + BODY_CLASS + ' #gl-community-footer,' +
            'body.' + BODY_CLASS + ' .ai-werbehinweis-pill,' +
            'body.' + BODY_CLASS + ' [data-legal-pill],' +
            'body.' + BODY_CLASS + ' .legal-footer{display:none !important}' +

            /* Body/HTML: kein eigener Scroll, kein Bounce */
            'body.' + BODY_CLASS + '{margin:0 !important;padding:0 !important;overflow:hidden !important;height:100vh !important;height:100dvh !important;width:100vw !important}' +
            'html:has(body.' + BODY_CLASS + '){overflow:hidden !important;height:100% !important}' +

            /* main-content: aus dem Weg */
            'body.' + BODY_CLASS + ' .main-content{margin:0 !important;padding:0 !important;width:auto !important}' +

            /* PAGE-CONTENT als Fullscreen-Overlay mit eigenem Scroll-Kontext */
            'body.' + BODY_CLASS + ' #page-content{' +
              'position:fixed !important;' +
              'inset:0 !important;' +
              'top:0 !important;left:0 !important;right:0 !important;bottom:0 !important;' +
              'width:100vw !important;width:100dvw !important;' +
              'height:100vh !important;height:100dvh !important;' +
              'max-width:none !important;max-height:none !important;' +
              'margin:0 !important;padding:0 !important;' +
              'overflow-y:auto !important;overflow-x:hidden !important;' +
              '-webkit-overflow-scrolling:touch !important;' +
              'z-index:9990 !important;' +
              'background:#f9fafb !important;' +
            '}';
        document.head.appendChild(s);
    })();

})();
