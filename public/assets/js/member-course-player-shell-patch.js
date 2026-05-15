/**
 * member-course-player-shell-patch.js v1.1
 *
 * v1.1: Fix "Gruener Button erst nach Refresh sichtbar" bei In-App-Navigation
 *       (z.B. aus Space "Kurse" in der Community).
 *       Ursache: hide() lief erst 80ms NACH Router.navigate -> waehrend
 *       PageCoursePlayer schon "Lade Kurs..." anzeigte und kurz darauf
 *       rendert, springt Sidebar/Topbar erst danach weg -> Layout-Sprung
 *       laesst den unteren Button-Bereich aus dem Viewport rutschen.
 *       Bei F5 lief hide() in bootInit() synchron VOR dem Player-Render
 *       -> kein Sprung. Fix: wenn navigate-Ziel /learn ist, hide() jetzt
 *       SYNCHRON vor dem Original-navigate, plus harter scrollTo(0,0)
 *       nach navigate.
 *
 * v1.0: Layout-Shell-Hide + Race-Condition-Retry (siehe unten).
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

    /* v1.1: harter Scroll-Reset (instant), gegen Browser/Router-Restoration */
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
            /* v1.1: Wenn Ziel /learn -> hide() SYNCHRON VOR navigate,
               damit das Layout schon stimmt wenn PageCoursePlayer rendert.
               Verhindert Layout-Sprung nach Render. */
            var willBeLearn = typeof path === 'string' && LEARN_RE.test(path);
            if (willBeLearn && !_wasLearn) {
                try { hide(); _wasLearn = true; } catch (e) {}
                hardScrollTop();
            }

            var result = origNav(path, replace);
            try {
                Promise.resolve(result).then(function () {
                    setTimeout(function () {
                        applyForCurrentPath();
                        if (isLearn()) hardScrollTop();
                        maybeRetry();
                    }, 80);
                    /* Zweiter Check nach Async-Render (Player laedt via API) */
                    setTimeout(function () {
                        if (isLearn()) hardScrollTop();
                        maybeRetry();
                    }, 600);
                });
            } catch (e) {}
            return result;
        };
    }

    /* popstate fuer Browser-Back/Forward */
    window.addEventListener('popstate', function () {
        setTimeout(function () {
            applyForCurrentPath();
            if (isLearn()) hardScrollTop();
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
