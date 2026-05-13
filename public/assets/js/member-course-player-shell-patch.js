/**
 * member-course-player-shell-patch.js v1.0
 *
 * Zwei Fixes fuer die Lern-Seite /courses/{slug}/learn:
 *
 * 1) Layout: Player nutzt die volle Breite. Globale Sidebar +
 *    Topbar werden ausgeblendet (Layout.hideShell), die Lektionen-
 *    Liste sitzt damit konsistent rechts vom Videoplayer.
 *    Beim Verlassen der /learn-Route -> Layout.showShell + Cleanup.
 *
 * 2) Race-Condition: Wenn der Router beim Cold-Start aufloest,
 *    bevor member-course-player.js die Route registriert hat,
 *    zeigt die App kurz die rote "Seite nicht gefunden"-Page.
 *    Pattern analog zu boot-final-resolve.js v2.4 (admin/home):
 *    one-shot Router.resolve() retry nach Navigation auf /learn,
 *    wenn 404-Marker im DOM steht.
 *
 * Wird NACH member-course-player.js geladen, vor boot-final-resolve.js.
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

    function hide() {
        document.body.classList.add(BODY_CLASS);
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
        try {
            Router.resolve();
        } catch (e) {}
        setTimeout(function () { _retryGuard = false; }, 1500);
    }

    function applyForCurrentPath() {
        var now = isLearn();
        if (now && !_wasLearn) hide();
        else if (!now && _wasLearn) show();
        _wasLearn = now;
    }

    /* Router.navigate hooken (analog boot-final-resolve v2.4) */
    function hookRouter() {
        if (typeof Router === 'undefined' || typeof Router.navigate !== 'function') {
            return setTimeout(hookRouter, 100);
        }
        if (Router._learnShellHooked) return;
        Router._learnShellHooked = true;

        var origNav = Router.navigate.bind(Router);
        Router.navigate = function (path, replace) {
            var result = origNav(path, replace);
            try {
                Promise.resolve(result).then(function () {
                    setTimeout(function () {
                        applyForCurrentPath();
                        maybeRetry();
                    }, 80);
                    /* Zweiter Check nach Async-Render (Player laedt via API) */
                    setTimeout(maybeRetry, 600);
                });
            } catch (e) {}
            return result;
        };
    }

    /* popstate fuer Browser-Back/Forward */
    window.addEventListener('popstate', function () {
        setTimeout(function () {
            applyForCurrentPath();
            maybeRetry();
        }, 50);
    });

    /* Initial-Check beim Boot (deckt direkten Reload auf /learn ab) */
    function bootInit() {
        applyForCurrentPath();
        /* Falls Player noch nicht registriert war und 404 sichtbar ist */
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

    /* gl-ready Event (von boot-final-resolve.js dispatched) */
    document.addEventListener('gl-ready', function () {
        applyForCurrentPath();
        setTimeout(maybeRetry, 100);
    });

    /* CSS fuer Body-Class: page-content randlos + KI-Werbehinweis-Footer aus */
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
            'body.' + BODY_CLASS + ' .main-content{margin-left:0 !important;padding:0 !important}' +
            'body.' + BODY_CLASS + ' #page-content{padding:0 !important;max-width:none !important}' +
            '@media(max-width:768px){body.' + BODY_CLASS + ' #page-content{padding:0 !important}}';
        document.head.appendChild(s);
    })();

})();
