/**
 * member-bundle-shell-fix.js v1.0
 *
 * BUG: Nach Besuch einer Kurs-Sales-Seite (/courses/:slug) bleibt der von
 *      member-course-detail-redesign.js gesetzte Sales-Shell-State aktiv:
 *      - body.gl-course-sales
 *      - <style id="cr-sales-style">  (.page-content{margin:0!important;
 *        max-width:none!important} + Sidebar display:none)
 *      removeSalesShell() wird nur innerhalb der /courses/*-Route aufgerufen.
 *      Wechselt der Nutzer per SPA auf /bundles/:slug, rendert die Bundle-
 *      Seite mit dem Sales-CSS -> Content klebt links unter der Sidebar,
 *      Text wird abgeschnitten (Desktop).
 *
 * FIX: Auf jeder Nicht-/courses-Route den Sales-Shell-State entfernen.
 *      Rein additiv, kein Eingriff in bestehende Dateien.
 *
 * Mobile-optimiert (kein Layout-Eingriff, nur Cleanup).
 */
(function () {
    'use strict';

    var CLS = 'gl-course-sales';
    var STYLE_ID = 'cr-sales-style';

    function isCourseRoute() {
        var p = location.pathname || '';
        // Nur Kurs-Detail/Sales-Routen duerfen die Shell behalten
        return /^\/courses\/[^\/]+/.test(p);
    }

    function cleanup() {
        if (isCourseRoute()) return;
        var dirty = document.body.classList.contains(CLS)
                 || !!document.getElementById(STYLE_ID);
        if (!dirty) return;

        document.body.classList.remove(CLS);
        var st = document.getElementById(STYLE_ID);
        if (st && st.parentNode) st.parentNode.removeChild(st);
        try { if (window.Layout && Layout.showShell) Layout.showShell(); } catch (e) {}
    }

    function boot() {
        cleanup();
        window.addEventListener('popstate', function () {
            setTimeout(cleanup, 0);
        });

        // SPA-Navigation via pushState abfangen (Router nutzt history.pushState)
        try {
            var _ps = history.pushState;
            history.pushState = function () {
                var r = _ps.apply(this, arguments);
                setTimeout(cleanup, 0);
                return r;
            };
            var _rs = history.replaceState;
            history.replaceState = function () {
                var r = _rs.apply(this, arguments);
                setTimeout(cleanup, 0);
                return r;
            };
        } catch (e) {}
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
