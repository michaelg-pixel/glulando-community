/**
 * glulando — Community Course Link Slug Fix v1.1
 *
 * v1.1: + Initial-Load + Hashchange-Handler. Push-Notifications oeffnen
 *        URLs direkt via Service Worker (clients.openWindow), das umgeht
 *        den DOM-Klick-Capture komplett. Jetzt: bei Page-Load + Hash-Change
 *        wird Hash auf /courses/{numeric_id} geprueft und sofort zum Slug
 *        umgeleitet (oder zur Uebersicht wenn ID unbekannt).
 *
 * v1.0: Klick-Capture: greift VOR dem SPA-Router (data-link Handler).
 *
 * Behebt: Backend liefert bei Kursen ohne salespage_id Fallback "/courses/{ID}".
 * SPA-Route /courses/:slug erwartet aber den slug → API.get('/courses/47') 404.
 *
 * Mobile-optimiert, unsichtbar fuer User, kein UI-Eingriff.
 */
(function () {
    if (window.__glCourseSlugFix) return;
    window.__glCourseSlugFix = true;

    let cache = null;
    let pending = null;

    async function loadSlugs() {
        if (cache) return cache;
        if (pending) return pending;
        pending = (async () => {
            try {
                const r = await (window.API && API.get ? API.get('/courses') : Promise.reject('no-api'));
                const map = {};
                (r?.courses || []).forEach(c => {
                    if (c && c.id && c.slug) map[c.id] = c.slug;
                });
                cache = map;
            } catch (e) {
                cache = {};
            }
            pending = null;
            return cache;
        })();
        return pending;
    }

    // v1.1: Hash extrahieren (Hash-Router) ODER Pfad (History-Mode-Fallback)
    function currentCourseId() {
        const hash = window.location.hash || '';
        const path = window.location.pathname || '';
        // Hash-Match: #/courses/47  oder  #/courses/47/
        let m = hash.match(/^#\/courses\/(\d+)\/?$/);
        if (m) return parseInt(m[1], 10);
        // Pfad-Match (falls SPA ohne Hash laeuft): /courses/47
        m = path.match(/^\/courses\/(\d+)\/?$/);
        if (m) return parseInt(m[1], 10);
        return 0;
    }

    async function resolveAndRedirect(id) {
        const map = await loadSlugs();
        const slug = map[id];
        if (slug) {
            // Slug bekannt → Router.go (Hash-Mode) oder pathname-Replace
            if (window.Router && typeof Router.go === 'function') {
                Router.go('/courses/' + encodeURIComponent(slug));
            } else {
                window.location.hash = '#/courses/' + encodeURIComponent(slug);
            }
        } else {
            // Kurs nicht im Cache (geloescht?) → zur Uebersicht
            if (window.Router && typeof Router.go === 'function') Router.go('/courses');
            else window.location.hash = '#/courses';
            if (window.Toast && Toast.info) Toast.info('Kurs nicht mehr verfuegbar');
        }
    }

    // v1.1: Initial-Load (Push-Notification oeffnet URL direkt)
    function checkAndRedirect() {
        const id = currentCourseId();
        if (id > 0) resolveAndRedirect(id);
    }

    // Bei DOMReady + bei Hash-Aenderungen (z.B. PWA-Navigation aus Push)
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', checkAndRedirect);
    } else {
        // Boot bereits durch → kurz warten bis API + Router verfuegbar
        setTimeout(checkAndRedirect, 300);
    }
    window.addEventListener('hashchange', checkAndRedirect);

    // Klick-Capture (v1.0): greift VOR dem SPA-Router bei DOM-Klicks
    document.addEventListener('click', async function (e) {
        const a = e.target.closest('a[href]');
        if (!a) return;
        const href = a.getAttribute('href') || '';
        // Match: /courses/47, #/courses/47, optional Trailing /
        // v1.1: zusaetzlich absolute URLs auf eigene Domain
        let m = href.match(/(?:^|#)\/courses\/(\d+)\/?$/);
        if (!m) {
            // Absolute URL auf gleiche Origin?
            try {
                const u = new URL(href, window.location.origin);
                if (u.origin === window.location.origin) {
                    m = u.pathname.match(/^\/courses\/(\d+)\/?$/);
                }
            } catch (_) { /* invalid URL */ }
        }
        if (!m) return;

        const id = parseInt(m[1], 10);
        if (!id || id <= 0) return;

        e.preventDefault();
        e.stopPropagation();
        resolveAndRedirect(id);
    }, true);
})();
