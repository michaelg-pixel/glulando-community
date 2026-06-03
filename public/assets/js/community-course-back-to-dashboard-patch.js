/**
 * community-course-back-to-dashboard-patch.js v1.2
 *
 * Problem: Auf /courses/{slug}/learn und /courses/{slug} fuehrt der
 * "← Kurs"/"← Kurse"/"← Zurück"-Back-Button zur Detail-Seite bzw. zur alten
 * /courses-Uebersicht, aber NICHT zur Dashboard-Kursuebersicht (Space
 * "Kurse"), von der der User typischerweise kommt.
 *
 * Loesung: Per Event-Delegation alle Klicks auf "←"-Buttons abfangen, die
 * auf Course-Routes liegen, und stattdessen zu /dashboard?openSpace={id}
 * navigieren. Die Space-ID des Kurs-Spaces wird ermittelt aus (in dieser
 * Prioritaet):
 *   1) Live-Cache: zuletzt geoeffneter course-Space (WaContent.open-Hook) –
 *      garantiert korrekt, wenn der User aus der Kurse-Uebersicht kam.
 *   2) sessionStorage-Cache aus frueherem API-Lookup.
 *   3) Einmaliger /api/v1/spaces-Lookup (space_type==='course').
 *
 * Nutzt das bestehende /dashboard?openSpace=NN-Pattern aus
 * community-wa-open-space-from-url.js v2.0.
 *
 * v1.2: Faengt zusaetzlich den Sales-View Back-Button (button#cr-back) ab,
 *       der kein <a> ist und daher vom href-Delegator nicht erfasst wurde.
 *       Vorher landete "← Zurück" auf der alten /courses-Standalone-Seite.
 * v1.1: WaContent.open-Hook cacht die course-Space-ID beim Oeffnen.
 *
 * Greift:
 *   - Aktueller Pfad: /courses/{slug} oder /courses/{slug}/learn
 *   - button#cr-back (Sales-View), ODER
 *   - <a> dessen Text mit "←" beginnt und auf /courses bzw. /courses/{slug}
 *     (KEIN /learn) zeigt.
 *
 * Falls keine Course-Space-ID auffindbar → Fallback /dashboard ohne Param.
 */
(function () {
    'use strict';

    var CACHE_KEY = 'gl_course_space_id';
    var _fetchPromise = null;

    function getCachedId() {
        try {
            var v = sessionStorage.getItem(CACHE_KEY);
            if (v && /^\d+$/.test(v)) return v;
        } catch (e) {}
        return null;
    }

    function setCachedId(id) {
        if (!id || !/^\d+$/.test(String(id))) return;
        try { sessionStorage.setItem(CACHE_KEY, String(id)); } catch (e) {}
    }

    /* --- v1.1: Live-Cache via WaContent.open-Hook --------------------------- */
    function hookWaContent() {
        if (typeof WaContent === 'undefined' || !WaContent.open) {
            return setTimeout(hookWaContent, 300);
        }
        if (WaContent.__glCourseBackHooked) return;
        WaContent.__glCourseBackHooked = true;
        var _prev = WaContent.open;
        WaContent.open = function (item) {
            try {
                if (item && item.type === 'space') {
                    var raw = item.raw || {};
                    var t = raw.space_type || raw.type || '';
                    if (t === 'course' && raw.id) setCachedId(raw.id);
                }
            } catch (e) {}
            return _prev.apply(WaContent, arguments);
        };
    }

    function fetchCourseSpaceId() {
        if (_fetchPromise) return _fetchPromise;
        if (getCachedId()) return Promise.resolve(getCachedId());

        var token = (window.State && window.State.token) || '';
        if (!token) return Promise.resolve(null);

        var apiBase = (window.API && window.API.base) ? window.API.base : '/api/v1';
        _fetchPromise = fetch(apiBase + '/spaces', {
            method: 'GET',
            headers: {
                'Accept': 'application/json',
                'Authorization': 'Bearer ' + token
            },
            credentials: 'include'
        })
            .then(function (r) { return r.ok ? r.json() : null; })
            .then(function (data) {
                if (!data) return null;
                var list = data.spaces || data.data || data || [];
                if (!Array.isArray(list)) return null;
                var c = list.find(function (s) {
                    return s && (s.space_type === 'course' || s.type === 'course');
                });
                if (c && c.id) { setCachedId(c.id); return String(c.id); }
                return null;
            })
            .catch(function () { return null; });

        return _fetchPromise;
    }

    function isOnCourseRoute() {
        return /^\/courses\/[^\/]+(\/learn)?$/.test(location.pathname);
    }

    function isBackTarget(href) {
        if (!href) return false;
        /* /courses oder /courses/{slug} — aber NICHT /learn */
        return href === '/courses'
            || (/^\/courses\/[^\/]+$/.test(href) && href.indexOf('/learn') === -1);
    }

    function navigateToDashboard() {
        function go(id) {
            var url = '/dashboard' + (id ? '?openSpace=' + id : '');
            try {
                if (window.Router && Router.go) Router.go(url);
                else location.href = url;
            } catch (e) { location.href = url; }
        }
        var cached = getCachedId();
        if (cached) { go(cached); return; }
        fetchCourseSpaceId().then(go);
    }

    /* Vorab beim Boot die ID holen, damit der Klick spaeter ohne Verzoegerung navigiert */
    function preload() {
        if (getCachedId()) return;
        if (window.State && window.State.token) {
            fetchCourseSpaceId();
        } else {
            setTimeout(preload, 600);
        }
    }

    /* Event-Delegation: Capture-Phase, damit wir VOR Router.navigate greifen */
    document.addEventListener('click', function (e) {
        if (!isOnCourseRoute()) return;

        /* Sales-View Back-Button (button#cr-back, kein <a>) abfangen */
        var crBack = e.target.closest && e.target.closest('#cr-back');
        if (crBack) {
            e.preventDefault();
            e.stopPropagation();
            try { document.body.classList.remove('gl-course-sales'); } catch (er) {}
            navigateToDashboard();
            return;
        }

        var a = e.target.closest && e.target.closest('a[data-link],a[href^="/courses"]');
        if (!a) return;

        var href = a.getAttribute('href') || '';
        if (!isBackTarget(href)) return;

        var txt = (a.textContent || '').trim();
        /* Nur Back-Buttons (Text beginnt mit ← oder Pfeil-Variante) */
        if (!/^[←\u2190]/.test(txt)) return;

        e.preventDefault();
        e.stopPropagation();
        navigateToDashboard();
    }, true);

    hookWaContent();

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', preload);
    } else {
        preload();
    }
})();
