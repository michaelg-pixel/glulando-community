/**
 * member-course-player-shell-patch.js v1.2
 *
 * v1.2: FIX "Gruener Button + Weiter-Button erst nach Refresh sichtbar"
 *       (Navigation aus Community-Dashboard -> Space "Kurse" -> Kurs).
 *       Echte Ursache war NICHT Scroll, sondern dass vorherige Views
 *       (z.B. wa-feed / Spaces) inline-Styles auf #page-content, .main-content,
 *       body und/oder html hinterlassen (max-height, overflow:hidden,
 *       height:100vh). Der Router ersetzt nur innerHTML, nicht die Styles.
 *       Folge: Buttons sind im DOM, aber durch den abgeschnittenen Container
 *       NICHT sichtbar und auch nicht durch window.scrollTo erreichbar.
 *       F5 raeumt alles auf -> deshalb funktionierte Refresh.
 *       Fix:
 *         a) hide() raeumt jetzt aktiv die kritischen inline-Styles ab.
 *         b) Staerkere CSS-Overrides: overflow:visible/auto + height:auto
 *            + max-height:none auf body, html, #page-content, .main-content.
 *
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

    /* v1.2: kritische inline-Styles aus vorheriger View entfernen */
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
                /* v1.2: IMMER neu aufraeumen vor Navigation nach /learn,
                   nicht nur beim ersten Mal. Auch innerhalb von /learn kann
                   ein anderer Patch zwischendurch inline-Styles setzen. */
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

    /* CSS: Shell verstecken + Container OEFFNEN (overflow visible, height auto,
       max-height none) -- damit Buttons unter dem Video nicht abgeschnitten
       werden, falls eine vorherige View etwas darauf gesetzt hat. */
    (function injectCss() {
        if (document.getElementById('gl-course-learn-css')) return;
        var s = document.createElement('style');
        s.id = 'gl-course-learn-css';
        s.textContent =
            'body.' + BODY_CLASS + ' .sidebar,' +
            'body.' + BODY_CLASS + ' .topbar,' +
            'body.' + BODY_CLASS + ' #gl-community-footer,' +
            'body.' + BODY_CLASS + ' .ai-werbehinweis-pill,' +
            'body.' + BODY_CLASS + ' [data-legal-pill],' +
            'body.' + BODY_CLASS + ' .legal-footer{display:none !important}' +
            'html:has(body.' + BODY_CLASS + '),' +
            'body.' + BODY_CLASS + '{' +
              'height:auto !important;min-height:100% !important;max-height:none !important;' +
              'overflow:visible !important;overflow-y:auto !important;' +
            '}' +
            'body.' + BODY_CLASS + ' .main-content{' +
              'margin-left:0 !important;padding:0 !important;' +
              'height:auto !important;min-height:auto !important;max-height:none !important;' +
              'overflow:visible !important;overflow-y:visible !important;' +
            '}' +
            'body.' + BODY_CLASS + ' #page-content{' +
              'padding:0 !important;max-width:none !important;' +
              'height:auto !important;min-height:auto !important;max-height:none !important;' +
              'overflow:visible !important;overflow-y:visible !important;' +
            '}' +
            '@media(max-width:768px){body.' + BODY_CLASS + ' #page-content{padding:0 !important}}';
        document.head.appendChild(s);
    })();

})();
