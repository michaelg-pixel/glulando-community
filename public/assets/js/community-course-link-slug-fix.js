/**
 * glulando — Community Course Link Slug Fix v1.2
 *
 * v1.2: GARANTIERTE NAVIGATION. Der Fix hat den Klick zwar abgefangen
 *       (preventDefault), die anschliessende Navigation lief aber ueber
 *       window.location.hash — die App ist jedoch History-Mode (Pfad, kein
 *       Hash). Stand Router.go im Moment des Klicks noch nicht bereit
 *       (Sales-CTA-Button im Kommentar wird sehr frueh gerendert), passierte
 *       schlicht GAR NICHTS: der Button war tot. Jetzt:
 *         1) Router.go versuchen
 *         2) nach 350 ms pruefen, ob der Pfad wirklich gewechselt hat
 *         3) sonst harte Navigation via location.assign (funktioniert immer)
 *       Unbekannter Kurs -> Kursuebersicht statt stiller Abbruch.
 *
 * v1.1: + Initial-Load + Hashchange-Handler (Push oeffnet URL direkt).
 * v1.0: Klick-Capture: greift VOR dem SPA-Router (data-link Handler).
 *
 * Behebt: Backend liefert bei Kursen ohne salespage_id Fallback "/courses/{ID}".
 * API-Route /courses/{slug} loest AUSSCHLIESSLICH ueber den Slug auf
 * (MemberCourseController::getCourse) -> numerische ID = 404.
 *
 * Mobile-optimiert, unsichtbar fuer User, kein UI-Eingriff.
 */
(function () {
    if (window.__glCourseSlugFix) return;
    window.__glCourseSlugFix = true;

    var cache = null;
    var pending = null;

    function loadSlugs() {
        if (cache) return Promise.resolve(cache);
        if (pending) return pending;
        pending = (function () {
            var req = (window.API && API.get)
                ? Promise.resolve(API.get('/courses'))
                : Promise.reject('no-api');
            return req.then(function (r) {
                var map = {};
                ((r && r.courses) || []).forEach(function (c) {
                    if (c && c.id && c.slug) map[c.id] = c.slug;
                });
                cache = map;
                pending = null;
                return cache;
            }).catch(function () {
                cache = null;      // v1.2: Fehler NICHT cachen -> naechster Klick darf erneut
                pending = null;
                return {};
            });
        })();
        return pending;
    }

    // Kurs-ID aus Pfad (History-Mode) ODER Hash (Fallback alter Links)
    function currentCourseId() {
        var path = window.location.pathname || '';
        var m = path.match(/^\/courses\/(\d+)\/?$/);
        if (m) return parseInt(m[1], 10);
        m = (window.location.hash || '').match(/^#\/courses\/(\d+)\/?$/);
        return m ? parseInt(m[1], 10) : 0;
    }

    /**
     * v1.2: Navigation, die nicht scheitern kann.
     * Router.go zuerst (SPA, kein Reload) — schlaegt sie fehl oder ist der
     * Router noch nicht da, uebernimmt die harte Navigation.
     */
    function navigate(target) {
        var moved = false;
        try {
            if (window.Router && typeof Router.go === 'function') {
                Router.go(target);
                moved = true;
            }
        } catch (e) { moved = false; }

        if (!moved) { window.location.assign(target); return; }

        setTimeout(function () {
            var now = window.location.pathname || '';
            if (now.indexOf(target) !== 0) window.location.assign(target);
        }, 350);
    }

    function resolveAndRedirect(id) {
        loadSlugs().then(function (map) {
            var slug = map[id];
            if (slug) {
                navigate('/courses/' + encodeURIComponent(slug));
            } else {
                if (window.Toast && Toast.info) Toast.info('Kurs nicht mehr verf\u00fcgbar');
                navigate('/courses');
            }
        });
    }

    // Initial-Load (Push-Notification / neuer Tab oeffnet URL direkt)
    function checkAndRedirect() {
        var id = currentCourseId();
        if (id > 0) resolveAndRedirect(id);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', checkAndRedirect);
    } else {
        setTimeout(checkAndRedirect, 300);
    }
    window.addEventListener('hashchange', checkAndRedirect);

    // Klick-Capture: greift VOR dem SPA-Router
    document.addEventListener('click', function (e) {
        var a = e.target.closest ? e.target.closest('a[href]') : null;
        if (!a) return;
        var href = a.getAttribute('href') || '';

        var m = href.match(/(?:^|#)\/courses\/(\d+)\/?$/);
        if (!m) {
            // Absolute URL auf denselben Host? Fremde Hosts NICHT abfangen —
            // dort liegt ein anderer Kursbestand, der Ziel-Host loest die ID
            // beim Laden selbst auf (checkAndRedirect).
            try {
                var u = new URL(href, window.location.origin);
                if (u.origin === window.location.origin) {
                    m = u.pathname.match(/^\/courses\/(\d+)\/?$/);
                }
            } catch (_) { /* invalid URL */ }
        }
        if (!m) return;

        var id = parseInt(m[1], 10);
        if (!id || id <= 0) return;

        e.preventDefault();
        e.stopPropagation();
        resolveAndRedirect(id);
    }, true);
})();
