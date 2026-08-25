/**
 * glulando — Community Course Link Slug Fix v1.4
 *
 * v1.4: ZWEI FEHLER AUS v1.3 BEHOBEN.
 *       1) Der CTA-Button im Kommentar traegt die Klasse .gl-spcta
 *          (community-salespage-cta-restyle.js) und sitzt in .cf-card /
 *          .feed-post — nicht in den in v1.3 geprueften Text-Containern.
 *          Der Link galt deshalb NICHT als Feed-Link und lief weiter auf
 *          die Standalone-Kursseite. Erkennung jetzt ueber CTA-Klassen +
 *          Feed-Karten-Container.
 *       2) Die API antwortet gewrappt ({success,message,data:{...}}). Je
 *          nach API-Wrapper kam der Kursbestand als r.data.courses an ->
 *          Slug-Map leer -> Fallback auf die Kursliste /courses. Beide
 *          Formen werden jetzt gelesen.
 *
 * v1.3: Kurs-CTA aus dem Feed oeffnet den Space vom Typ 'course'.
 * v1.2: Garantierte Navigation (Router.go -> Pfad-Check -> location.assign).
 * v1.1: + Initial-Load-Handler. v1.0: Klick-Capture vor dem SPA-Router.
 *
 * Mobile-optimiert, kein UI-Eingriff, kein MutationObserver.
 */
(function () {
    if (window.__glCourseSlugFix) return;
    window.__glCourseSlugFix = true;

    var slugCache = null, slugPending = null;
    var spaceCache = null, spacePending = null;

    /* ---------- Daten ---------- */

    function apiGet(path) {
        return (window.API && API.get)
            ? Promise.resolve(API.get(path))
            : Promise.reject('no-api');
    }

    /** v1.4: Liste aus r.KEY oder r.data.KEY lesen (API-Wrapper-sicher). */
    function pick(r, key) {
        if (r && Array.isArray(r[key])) return r[key];
        if (r && r.data && Array.isArray(r.data[key])) return r.data[key];
        return [];
    }

    function loadSlugs() {
        if (slugCache) return Promise.resolve(slugCache);
        if (slugPending) return slugPending;
        slugPending = apiGet('/courses').then(function (r) {
            var map = {};
            pick(r, 'courses').forEach(function (c) {
                if (c && c.id && c.slug) map[c.id] = c.slug;
            });
            slugCache = map; slugPending = null;
            return slugCache;
        }).catch(function () {
            slugCache = null; slugPending = null;
            return {};
        });
        return slugPending;
    }

    /** ID des Community-Space vom Typ 'course'. 0 = keiner vorhanden. */
    function loadCourseSpaceId() {
        if (spaceCache !== null) return Promise.resolve(spaceCache);
        if (spacePending) return spacePending;
        spacePending = apiGet('/spaces').then(function (r) {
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
            spaceCache = hit ? (parseInt(hit.id, 10) || 0) : 0;
            spacePending = null;
            return spaceCache;
        }).catch(function () {
            spaceCache = null; spacePending = null;
            return 0;
        });
        return spacePending;
    }

    /* ---------- Navigation ---------- */

    function navigate(target) {
        var moved = false;
        try {
            if (window.Router && typeof Router.go === 'function') { Router.go(target); moved = true; }
        } catch (e) { moved = false; }
        if (!moved) { window.location.assign(target); return; }
        setTimeout(function () {
            if ((window.location.pathname || '').indexOf(target) !== 0) window.location.assign(target);
        }, 350);
    }

    /** Space in der Feed-Shell oeffnen, sonst harte Navigation. */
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
            if (++tries > 15) { clearInterval(iv); hard(); }   // ~3s
        }, 200);
    }

    /** Kurse-Space oeffnen; kein Space -> Standalone-Kursseite. */
    function openCourseSpaceOr(seg) {
        loadCourseSpaceId().then(function (sid) {
            if (sid > 0) openSpace(sid); else openCoursePage(seg, true);
        });
    }

    /** Standalone-Kursseite (numerische ID -> Slug aufloesen). */
    function openCoursePage(seg, noSpaceFallback) {
        if (!/^\d+$/.test(seg)) { navigate('/courses/' + seg); return; }
        var id = parseInt(seg, 10);
        loadSlugs().then(function (map) {
            var slug = map[id];
            if (slug) { navigate('/courses/' + encodeURIComponent(slug)); return; }
            if (noSpaceFallback) { navigate('/courses'); return; }
            openCourseSpaceOr(seg);   // Slug unbekannt -> lieber in den Space
        });
    }

    /* ---------- Initial-Load (Push oeffnet /courses/{ID} direkt) ---------- */

    function checkAndRedirect() {
        var m = (window.location.pathname || '').match(/^\/courses\/(\d+)\/?$/);
        if (m) openCoursePage(m[1], false);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', checkAndRedirect);
    } else {
        setTimeout(checkAndRedirect, 300);
    }

    /* ---------- Klick-Capture ---------- */

    // v1.4: CTA-Buttons (restyled/gerendert) + Feed-Karten und Textcontainer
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

    /** Kurs-Segment aus dem Anchor (eigene Origin, genau /courses/{seg}). */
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
        // Slug-Link ausserhalb des Feeds funktioniert nativ -> nicht anfassen.
        if (!fromFeed && !/^\d+$/.test(seg)) return;

        e.preventDefault();
        e.stopPropagation();

        if (fromFeed) openCourseSpaceOr(seg);
        else openCoursePage(seg, false);
    }, true);
})();
