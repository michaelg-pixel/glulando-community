/**
 * glulando — Community Course Link Slug Fix v1.0
 *
 * Behebt: Backend liefert in PostController::resolveSalespageUrls() bei Kursen
 * ohne salespage_id den Fallback "/courses/{ID}" (numerisch). Die SPA-Route
 * /courses/:slug erwartet aber den slug → API.get('/courses/47') 404.
 *
 * Loesung: Klick auf "Zum Kurs"-Buttons (renderSalespageBadge, feed-course-card)
 * abfangen → ID auf Slug aufloesen via /courses Cache → Router.go zum Slug.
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
                const r = await API.get('/courses');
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

    // Klick-Capture: greift VOR dem SPA-Router (data-link Handler)
    document.addEventListener('click', async function (e) {
        const a = e.target.closest('a[href]');
        if (!a) return;
        const href = a.getAttribute('href') || '';
        // Match: /courses/47, #/courses/47, optional Trailing /
        const m = href.match(/(?:^|#)\/courses\/(\d+)\/?$/);
        if (!m) return;

        const id = parseInt(m[1], 10);
        if (!id || id <= 0) return;

        e.preventDefault();
        e.stopPropagation();

        const map = await loadSlugs();
        const slug = map[id];

        if (slug && window.Router && typeof Router.go === 'function') {
            Router.go('/courses/' + encodeURIComponent(slug));
        } else if (slug) {
            window.location.hash = '#/courses/' + encodeURIComponent(slug);
        } else {
            // Fallback: Kurs nicht im Cache → zur Uebersicht
            if (window.Router && typeof Router.go === 'function') Router.go('/courses');
            else window.location.hash = '#/courses';
            if (window.Toast && Toast.info) Toast.info('Kurs wird geladen…');
        }
    }, true);
})();
