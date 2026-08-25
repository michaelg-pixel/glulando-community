/**
 * glulando — Community Course Link Slug Fix v1.5
 *
 * v1.5: WARTEN AUF DIE API (echte Ursache).
 *       Der CTA-Button oeffnet einen NEUEN TAB auf /courses/{ID}. Dort lief
 *       der Handler 300 ms nach dem Laden — window.API existiert zu dem
 *       Zeitpunkt noch nicht. Beide Lookups (Kurse + Spaces) scheiterten
 *       still, der Fallback landete auf der Kursliste /courses. Genau die
 *       Seite mit der kaputten linken Navigation.
 *       Jetzt: auf API-Bereitschaft warten (Polling bis ~12 s), erst dann
 *       aufloesen. Ziel ist IMMER der Kurse-Space; die Standalone-Kursseite
 *       ist nur noch Notnagel, wenn kein Space vom Typ 'course' existiert.
 *
 * v1.4: .gl-spcta erkannt + API-Wrapper-sichere Auswertung (r.data.*).
 * v1.3: Kurs-CTA aus dem Feed oeffnet den Space vom Typ 'course'.
 * v1.2: Garantierte Navigation. v1.1: Initial-Load. v1.0: Klick-Capture.
 *
 * Mobile-optimiert, kein UI-Eingriff, kein MutationObserver.
 */
(function () {
    if (window.__glCourseSlugFix) return;
    window.__glCourseSlugFix = true;

    var slugCache = null, spaceCache = null;

    /* ---------- API-Bereitschaft ---------- */

    /** v1.5: wartet bis API.get verfuegbar ist (max ~12 s). */
    function whenApiReady() {
        return new Promise(function (resolve) {
            if (window.API && API.get) { resolve(true); return; }
            var tries = 0;
            var iv = setInterval(function () {
                if (window.API && API.get) { clearInterval(iv); resolve(true); return; }
                if (++tries > 60) { clearInterval(iv); resolve(false); }   // 60 * 200ms
            }, 200);
        });
    }

    function apiGet(path) {
        return whenApiReady().then(function (ok) {
            if (!ok) return null;
            return Promise.resolve(API.get(path)).catch(function () { return null; });
        });
    }

    /** Liste aus r.KEY oder r.data.KEY lesen (Wrapper-sicher). */
    function pick(r, key) {
        if (r && Array.isArray(r[key])) return r[key];
        if (r && r.data && Array.isArray(r.data[key])) return r.data[key];
        return [];
    }

    function loadSlugs() {
        if (slugCache) return Promise.resolve(slugCache);
        return apiGet('/courses').then(function (r) {
            var map = {};
            pick(r, 'courses').forEach(function (c) {
                if (c && c.id && c.slug) map[c.id] = c.slug;
            });
            if (Object.keys(map).length) slugCache = map;   // Leeres Ergebnis nicht cachen
            return map;
        });
    }

    /** ID des Community-Space vom Typ 'course'. 0 = keiner. */
    function loadCourseSpaceId() {
        if (spaceCache) return Promise.resolve(spaceCache);
        return apiGet('/spaces').then(function (r) {
            var list = pick(r, 'spaces'), hit = null, i;
            for (i = 0; i < list.length; i++) {
                if (list[i] && String(list[i].space_type) === 'course') { hit = list[i]; break; }
            }
            if (!hit) {
                for (i = 0; i < list.length; i++) {
                    var n = String((list[i] && list[i].slug) || '') + ' ' + String((list[i] && list[i].name) || '');
                    if (/kurs/i.test(n)) { hit = list[i]; break; }
                }
            }
            var id = hit ? (parseInt(hit.id, 10) || 0) : 0;
            if (id) spaceCache = id;
            return id;
        });
    }

    /* ---------- Navigation ---------- */

    function navigate(target) {
        var moved = false;
        try {
            if (window.Router && typeof Router.go === 'function') { Router.go(target); moved = true; }
        } catch (e) { moved = false; }
        if (!moved) { window.location.assign(target); return; }
        setTimeout(function () {
            if ((window.location.pathname || '').indexOf(target.split('?')[0]) !== 0) {
                window.location.assign(target);
            }
        }, 350);
    }

    /** Kurse-Space in der Feed-Shell oeffnen. */
    function openSpace(sid) {
        var hard = function () { window.location.assign('/dashboard?openSpace=' + sid); };
        if (window.location.pathname !== '/dashboard'
            || typeof WaDash === 'undefined' || !WaDash.switchSection) { hard(); return; }
        try { WaDash.switchSection('channels'); } catch (e) { hard(); return; }

        var tries = 0;
        var iv = setInterval(function () {
            var item = document.querySelector('.wa-it[data-id="sp-' + sid + '"]');
            if (item) {
                clearInterval(iv);
                item.click();
                try { window.scrollTo({ top: 0, behavior: 'smooth' }); } catch (e) {}
                return;
            }
            if (++tries > 15) { clearInterval(iv); hard(); }
        }, 200);
    }

    /** Notnagel: Standalone-Kursseite (numerische ID -> Slug). */
    function openCoursePage(seg) {
        if (!/^\d+$/.test(seg)) { navigate('/courses/' + seg); return; }
        loadSlugs().then(function (map) {
            var slug = map[parseInt(seg, 10)];
            navigate(slug ? '/courses/' + encodeURIComponent(slug) : '/courses');
        });
    }

    /** Hauptweg: immer in den Kurse-Space. */
    function openCourseTarget(seg) {
        loadCourseSpaceId().then(function (sid) {
            if (sid > 0) openSpace(sid); else openCoursePage(seg);
        });
    }

    /* ---------- Initial-Load (neuer Tab / Push) ---------- */

    function checkAndRedirect() {
        var m = (window.location.pathname || '').match(/^\/courses\/(\d+)\/?$/);
        if (m) openCourseTarget(m[1]);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', checkAndRedirect);
    } else {
        checkAndRedirect();
    }

    /* ---------- Klick-Capture ---------- */

    var CTA_CLASSES = ['gl-spcta', 'sales-cta-btn', 'ccr-btn'];
    var CONTENT_SEL = '.cf-card, .feed-post, .wfc-card, .wfc-body, .post-content, '
                    + '.comment-text, .comment-body, .cn-text, .post-text, .wa-msg-text, .ccr-wrap';
    var RESERVED = ['platform', 'my', 'lessons'];

    function isFeedContentLink(a) {
        for (var i = 0; i < CTA_CLASSES.length; i++) {
            if (a.classList.contains(CTA_CLASSES[i])) return true;
        }
        return !!(a.closest && a.closest(CONTENT_SEL));
    }

    function courseSegment(a) {
        var path = '';
        try {
            var u = new URL(a.getAttribute('href') || '', window.location.origin);
            if (u.origin !== window.location.origin) return '';
            path = u.pathname;
        } catch (_) { return ''; }
        var m = path.match(/^\/courses\/([^\/]+)\/?$/);
        if (!m) return '';
        var seg = decodeURIComponent(m[1]);
        return RESERVED.indexOf(seg) >= 0 ? '' : seg;
    }

    document.addEventListener('click', function (e) {
        if (e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
        var t = e.target;
        var a = (t && t.closest) ? t.closest('a[href]') : null;
        if (!a) return;

        var seg = courseSegment(a);
        if (!seg) return;

        var fromFeed = isFeedContentLink(a);
        if (!fromFeed && !/^\d+$/.test(seg)) return;   // Slug-Link ausserhalb: nativ

        e.preventDefault();
        e.stopPropagation();

        if (fromFeed) openCourseTarget(seg);
        else openCoursePage(seg);
    }, true);
})();
