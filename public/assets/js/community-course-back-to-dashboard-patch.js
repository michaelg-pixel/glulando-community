/**
 * community-course-back-to-dashboard-patch.js v1.0
 *
 * Problem: Auf /courses/{slug}/learn und /courses/{slug} fuehrt der
 * "← Kurs"/"← Kurse"-Back-Button zur Detail-Seite bzw. zur alten /courses-
 * Uebersicht, aber NICHT zur Dashboard-Kursuebersicht (Space "Kurse"),
 * von der der User typischerweise kommt.
 *
 * Loesung: Per Event-Delegation alle Klicks auf "←"-Buttons abfangen, die
 * auf Course-Routes liegen, und stattdessen zu /dashboard?openSpace={id}
 * navigieren. Die Space-ID des Kurs-Spaces wird einmalig pro Session
 * via /api/v1/spaces ermittelt und in sessionStorage gecacht.
 *
 * Nutzt das bestehende /dashboard?openSpace=NN-Pattern aus
 * community-wa-open-space-from-url.js v2.0.
 *
 * Greift nur:
 *   - Aktueller Pfad: /courses/{slug} oder /courses/{slug}/learn
 *   - Link-Text beginnt mit "←"  (= echter Back-Button, nicht z.B. Cards)
 *   - Link-Ziel: /courses oder /courses/{slug} (KEIN /learn)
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
        try { sessionStorage.setItem(CACHE_KEY, String(id)); } catch (e) {}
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

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', preload);
    } else {
        preload();
    }
})();
