/**
 * glulando — Community Course Link Slug Fix v1.3
 *
 * v1.3: KURS-CTA BLEIBT IM FEED. Ein Kurs-Link aus einem Beitrag oder
 *       Kommentar (Sales-CTA der KI-Antwort) fuehrte auf die Standalone-Seite
 *       /courses/{slug} — dort steht die alte Shell mit dem kaputten linken
 *       Menue. Jetzt oeffnet ein solcher Link den Community-Space vom Typ
 *       'course' ("Kurse") direkt in der Feed-Shell:
 *         - bereits im /dashboard -> Space in-app oeffnen (kein Reload)
 *         - sonst -> /dashboard?openSpace={id}
 *       Greift NUR bei Links in Beitrags-/Kommentar-Inhalten und CTA-Buttons,
 *       damit Kurskacheln IM Space weiterhin normal in den Kurs fuehren.
 *       Kein Kurs-Space vorhanden -> altes Verhalten (Slug-Aufloesung).
 *
 * v1.2: Garantierte Navigation (Router.go -> Pfad-Check -> location.assign).
 * v1.1: + Initial-Load + Hashchange-Handler (Push oeffnet URL direkt).
 * v1.0: Klick-Capture: greift VOR dem SPA-Router.
 *
 * Mobile-optimiert, unsichtbar fuer User, kein UI-Eingriff.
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

    function loadSlugs() {
        if (slugCache) return Promise.resolve(slugCache);
        if (slugPending) return slugPending;
        slugPending = apiGet('/courses').then(function (r) {
            var map = {};
            ((r && r.courses) || []).forEach(function (c) {
                if (c && c.id && c.slug) map[c.id] = c.slug;
            });
            slugCache = map; slugPending = null;
            return slugCache;
        }).catch(function () {
            slugCache = null; slugPending = null;   // Fehler nicht cachen
            return {};
        });
        return slugPending;
    }

    /** v1.3: ID des Community-Space vom Typ 'course'. 0 = keiner vorhanden. */
    function loadCourseSpaceId() {
        if (spaceCache !== null) return Promise.resolve(spaceCache);
        if (spacePending) return spacePending;
        spacePending = apiGet('/spaces').then(function (r) {
            var list = (r && r.spaces) || [];
            var hit = null;
            for (var i = 0; i < list.length; i++) {
                if (list[i] && String(list[i].space_type) === 'course') { hit = list[i]; break; }
            }
            if (!hit) {
                for (var j = 0; j < list.length; j++) {
                    var n = String((list[j] && list[j].slug) || '') + ' ' + String((list[j] && list[j].name) || '');
                    if (/kurs/i.test(n)) { hit = list[j]; break; }
                }
            }
            spaceCache = hit ? parseInt(hit.id, 10) || 0 : 0;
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

    /** v1.3: Space in der Feed-Shell oeffnen, sonst harte Navigation. */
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

    /** Fallback: numerische ID -> Slug -> Standalone-Kursseite. */
    function openCoursePage(seg) {
        if (!/^\d+$/.test(seg)) { navigate('/courses/' + seg); return; }
        var id = parseInt(seg, 10);
        loadSlugs().then(function (map) {
            var slug = map[id];
            if (slug) { navigate('/courses/' + encodeURIComponent(slug)); return; }
            if (window.Toast && Toast.info) Toast.info('Kurs nicht mehr verf\u00fcgbar');
            navigate('/courses');
        });
    }

    /* ---------- Initial-Load (Push oeffnet /courses/{ID} direkt) ---------- */

    function checkAndRedirect() {
        var m = (window.location.pathname || '').match(/^\/courses\/(\d+)\/?$/);
        if (m) openCoursePage(m[1]);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', checkAndRedirect);
    } else {
        setTimeout(checkAndRedirect, 300);
    }

    /* ---------- Klick-Capture ---------- */

    var CONTENT_SEL = '.comment-text, .comment-body, .cn-text, .post-text, .wa-msg-text, .cf-card-text, .ccr-wrap';
    var RESERVED = ['platform', 'my', 'lessons'];

    /**
     * Nur Links AUS Beitrags-/Kommentar-Inhalten bzw. CTA-Buttons umleiten.
     * Kurskacheln im Space selbst muessen weiterhin in den Kurs fuehren.
     */
    function isFeedContentLink(a) {
        if (a.classList.contains('sales-cta-btn') || a.classList.contains('ccr-btn')) return true;
        return !!(a.closest && a.closest(CONTENT_SEL));
    }

    /** Kurs-Segment aus dem Anchor (nur eigene Origin, genau /courses/{seg}). */
    function courseSegment(a) {
        var href = a.getAttribute('href') || '';
        var path = '';
        try {
            var u = new URL(href, window.location.origin);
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

        if (!fromFeed) { openCoursePage(seg); return; }

        // v1.3: aus dem Feed heraus -> Kurse-Space oeffnen, Feed bleibt stehen.
        loadCourseSpaceId().then(function (sid) {
            if (sid > 0) openSpace(sid);
            else openCoursePage(seg);
        });
    }, true);
})();
