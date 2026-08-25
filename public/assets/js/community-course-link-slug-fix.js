/**
 * glulando — Community Course Link Slug Fix v1.6
 *
 * v1.6: BUTTON DARF NIE TOT SEIN.
 *       v1.5 hat den Klick abgefangen (preventDefault) und erst DANACH per
 *       API aufgeloest. Scheiterte diese Kette still (API wirft synchron,
 *       Antwortformat unerwartet, Token noch nicht da), passierte gar
 *       nichts — schlimmer als der falsche Zielort, weil die KI einen Kurs
 *       empfiehlt und der Button nicht reagiert.
 *       Jetzt umgekehrt:
 *         1) Space-ID wird nach dem Laden EINMAL aufgeloest und in
 *            localStorage gecached (6 h).
 *         2) Beim Klick wird NUR der Cache gelesen — kein await, kein
 *            Netzwerk. Cache da -> sofort in den Kurse-Space.
 *            Cache leer -> Klick bleibt UNANGETASTET (Link laeuft nativ wie
 *            frueher). Nie ein toter Button.
 *
 * v1.5: Auf API-Bereitschaft warten. v1.4: .gl-spcta + Wrapper-Formate.
 * v1.3: Ziel = Space vom Typ 'course'. v1.2: garantierte Navigation.
 *
 * Mobile-optimiert, kein UI-Eingriff, kein MutationObserver.
 */
(function () {
    if (window.__glCourseSlugFix) return;
    window.__glCourseSlugFix = true;

    var LS_KEY = 'gl_course_space_id';
    var TTL_MS = 6 * 3600 * 1000;

    /* ---------- Cache ---------- */

    function cachedSpaceId() {
        try {
            var raw = localStorage.getItem(LS_KEY);
            if (!raw) return 0;
            var o = JSON.parse(raw);
            if (!o || !o.id || !o.ts) return 0;
            if (Date.now() - o.ts > TTL_MS) return 0;
            if (o.host !== location.host) return 0;
            return parseInt(o.id, 10) || 0;
        } catch (e) { return 0; }
    }

    function storeSpaceId(id) {
        try {
            localStorage.setItem(LS_KEY, JSON.stringify({
                id: id, ts: Date.now(), host: location.host
            }));
        } catch (e) {}
    }

    /* ---------- Aufloesung (nur im Hintergrund) ---------- */

    function pick(r, key) {
        if (r && Array.isArray(r[key])) return r[key];
        if (r && r.data && Array.isArray(r.data[key])) return r.data[key];
        return [];
    }

    function findCourseSpace(list) {
        var i, n;
        for (i = 0; i < list.length; i++) {
            if (list[i] && String(list[i].space_type) === 'course') return list[i];
        }
        for (i = 0; i < list.length; i++) {
            n = String((list[i] && list[i].slug) || '') + ' ' + String((list[i] && list[i].name) || '');
            if (/kurs|course/i.test(n)) return list[i];
        }
        return null;
    }

    /** Einmal pro Sitzung im Hintergrund aufloesen. Fehler = still. */
    function prefetchSpaceId(attempt) {
        attempt = attempt || 0;
        if (cachedSpaceId() > 0) return;
        if (attempt > 20) return;                       // ~20 * 700ms
        if (!window.API || !API.get) {
            setTimeout(function () { prefetchSpaceId(attempt + 1); }, 700);
            return;
        }
        var p;
        try { p = Promise.resolve(API.get('/spaces')); }
        catch (e) { setTimeout(function () { prefetchSpaceId(attempt + 1); }, 700); return; }

        p.then(function (r) {
            var hit = findCourseSpace(pick(r, 'spaces'));
            var id = hit ? (parseInt(hit.id, 10) || 0) : 0;
            if (id > 0) storeSpaceId(id);
        }).catch(function () {
            setTimeout(function () { prefetchSpaceId(attempt + 1); }, 1500);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { prefetchSpaceId(0); });
    } else {
        prefetchSpaceId(0);
    }

    /* ---------- Navigation ---------- */

    function gotoSpace(sid) {
        // In der Feed-Shell ohne Reload, sonst harte Navigation.
        if (location.pathname === '/dashboard'
            && typeof WaDash !== 'undefined' && WaDash.switchSection) {
            var ok = true;
            try { WaDash.switchSection('channels'); } catch (e) { ok = false; }
            if (ok) {
                var tries = 0;
                var iv = setInterval(function () {
                    var item = document.querySelector('.wa-it[data-id="sp-' + sid + '"]');
                    if (item) {
                        clearInterval(iv);
                        item.click();
                        try { window.scrollTo({ top: 0, behavior: 'smooth' }); } catch (e) {}
                        return;
                    }
                    if (++tries > 10) {                  // ~2s -> harter Weg
                        clearInterval(iv);
                        location.assign('/dashboard?openSpace=' + sid);
                    }
                }, 200);
                return;
            }
        }
        location.assign('/dashboard?openSpace=' + sid);
    }

    /* ---------- Initial-Load: /courses/{ID} im neuen Tab ---------- */

    function initialRedirect(attempt) {
        attempt = attempt || 0;
        if (!/^\/courses\/\d+\/?$/.test(location.pathname || '')) return;
        var sid = cachedSpaceId();
        if (sid > 0) { location.assign('/dashboard?openSpace=' + sid); return; }
        if (attempt > 12) return;                        // ~9s, dann Seite so lassen
        setTimeout(function () { initialRedirect(attempt + 1); }, 700);
    }
    setTimeout(function () { initialRedirect(0); }, 400);

    /* ---------- Klick: NUR Cache, kein Warten ---------- */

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

    function isCourseLink(a) {
        try {
            var u = new URL(a.getAttribute('href') || '', location.origin);
            if (!/(^|\.)glulando\.de$/i.test(u.hostname) && u.origin !== location.origin) return false;
            var m = u.pathname.match(/^\/courses\/([^\/]+)\/?$/);
            return !!m && RESERVED.indexOf(decodeURIComponent(m[1])) < 0;
        } catch (e) { return false; }
    }

    document.addEventListener('click', function (e) {
        try {
            if (e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
            var a = (e.target && e.target.closest) ? e.target.closest('a[href]') : null;
            if (!a || !isCourseLink(a) || !isFeedContentLink(a)) return;

            var sid = cachedSpaceId();
            if (sid <= 0) { prefetchSpaceId(0); return; }   // Link bleibt nativ -> nie tot

            e.preventDefault();
            e.stopPropagation();
            gotoSpace(sid);
        } catch (err) { /* niemals den Klick blockieren */ }
    }, true);
})();
