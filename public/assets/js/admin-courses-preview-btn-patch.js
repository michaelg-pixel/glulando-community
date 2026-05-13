/**
 * admin-courses-preview-btn-patch.js v1.0
 *
 * Fuegt in /admin/courses pro Kurs-Card einen 👁 Vorschau-Button hinzu,
 * der den modernen Vollbild-Player /courses/{slug}/learn in neuem Tab oeffnet.
 *
 * Damit der Admin direkt nach Anlegen / Update sieht wie der Kurs
 * fuer Member aussieht — ohne extra zu /courses zu wechseln und zu suchen.
 *
 * UX: Reihenfolge in Card-Button-Leiste: 📚 Inhalte · 👁 · ⚙️ · 🗑️
 */
(function () {
    'use strict';

    var courseSlug = {}; // id -> slug
    var lastFetch = 0;

    function isAdminCoursesPage() {
        var p = location.pathname || '';
        var h = (location.hash || '').replace(/^#/, '');
        return p === '/admin/courses' || h === '/admin/courses'
            || p.indexOf('/admin/courses?') === 0 || h.indexOf('/admin/courses?') === 0;
    }

    async function loadSlugs() {
        if (typeof API === 'undefined' || !API.get) return;
        // Cache 30 Sek (vermeidet Mehrfach-Calls bei kurzen Re-Renders)
        if (Date.now() - lastFetch < 30000 && Object.keys(courseSlug).length > 0) return;
        try {
            var res = await API.get('/admin/courses');
            var courses = (res && res.courses) || [];
            courses.forEach(function (c) { courseSlug[c.id] = c.slug; });
            lastFetch = Date.now();
        } catch (e) {}
    }

    function inject() {
        if (!isAdminCoursesPage()) return;
        var btns = document.querySelectorAll('.c-edit:not([data-preview-injected])');
        if (!btns.length) return;

        btns.forEach(function (editBtn) {
            editBtn.setAttribute('data-preview-injected', '1');
            var id = parseInt(editBtn.dataset.id, 10);
            var slug = courseSlug[id];
            var parent = editBtn.parentElement;
            if (!parent || !slug) return;
            if (parent.querySelector('.c-preview')) return;

            var pv = document.createElement('button');
            pv.className = 'btn btn-ghost c-preview';
            pv.type = 'button';
            pv.title = 'Vorschau: So sieht der Kurs für Member aus (neuer Tab)';
            pv.style.cssText = 'padding:6px 8px;font-size:12px';
            pv.innerHTML = '👁';
            pv.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                window.open('/courses/' + encodeURIComponent(slug) + '/learn', '_blank', 'noopener,noreferrer');
            });
            // Position: direkt nach "📚 Inhalte"
            editBtn.insertAdjacentElement('afterend', pv);
        });
    }

    async function refresh() {
        if (!isAdminCoursesPage()) return;
        await loadSlugs();
        inject();
    }

    // Hook auf Router.navigate (initial-Load + Navigation zur Page)
    function hookRouter() {
        if (typeof Router === 'undefined' || !Router.navigate) return setTimeout(hookRouter, 100);
        if (Router._adminCoursesPreviewHooked) return;
        Router._adminCoursesPreviewHooked = true;

        var orig = Router.navigate.bind(Router);
        Router.navigate = function (path, replace) {
            var r = orig(path, replace);
            if (typeof path === 'string'
                && path.indexOf('/admin/courses') === 0
                && path.indexOf('/edit') === -1) {
                setTimeout(refresh, 500);
                setTimeout(refresh, 1400);
            }
            return r;
        };
    }

    // MutationObserver fuer In-Page Re-Renders (z.B. nach Loeschen, Bundle-Add)
    function observe() {
        if (!('MutationObserver' in window) || !document.body) return;
        var t = null;
        var obs = new MutationObserver(function () {
            if (!isAdminCoursesPage()) return;
            clearTimeout(t);
            t = setTimeout(function () {
                if (document.querySelector('.c-edit:not([data-preview-injected])')) {
                    refresh();
                }
            }, 200);
        });
        obs.observe(document.body, { childList: true, subtree: true });
    }

    function boot() {
        hookRouter();
        observe();
        if (isAdminCoursesPage()) {
            setTimeout(refresh, 800);
            setTimeout(refresh, 2000); // Fallback bei langsamem API
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
