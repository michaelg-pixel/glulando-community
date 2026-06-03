/**
 * admin-courses-preview-btn-patch.js v2.1
 *
 * Fuegt in /admin/courses pro Kurs-Card einen 👁 Vorschau-Button hinzu,
 * der den modernen Vollbild-Player /courses/{slug}/learn oeffnet.
 *
 * v2.1: Bugfixes - Zurueck-Link nur bei Pfeil "←" matchen (nicht den
 *       404-Link "Zur Kurs-Seite"); Flag wird beim Verlassen der
 *       Learn-Page aufgeraeumt (verhindert falsches Zurueck-Ziel bei
 *       spaeterem Member-Player-Aufruf).
 * v2.0: Vorschau oeffnet im SELBEN Tab + Flag; Zurueck fuehrt nach
 *       /admin/courses statt zur Member-Sales-Seite.
 * v1.0: 👁-Button, oeffnet /learn in neuem Tab.
 *
 * UX: Reihenfolge in Card-Button-Leiste: 📚 Inhalte · 👁 · ⚙️ · 🗑️
 */
(function () {
    'use strict';

    var PREVIEW_FLAG = 'gl_admin_course_preview';
    var courseSlug = {}; // id -> slug
    var lastFetch = 0;

    function isAdminCoursesPage() {
        var p = location.pathname || '';
        var h = (location.hash || '').replace(/^#/, '');
        return p === '/admin/courses' || h === '/admin/courses'
            || p.indexOf('/admin/courses?') === 0 || h.indexOf('/admin/courses?') === 0;
    }

    function isLearnPage() {
        return /^\/courses\/[^\/]+\/learn$/.test(location.pathname || '');
    }

    function clearFlag() {
        try { sessionStorage.removeItem(PREVIEW_FLAG); } catch (e) {}
    }

    async function loadSlugs() {
        if (typeof API === 'undefined' || !API.get) return;
        if (Date.now() - lastFetch < 30000 && Object.keys(courseSlug).length > 0) return;
        try {
            var res = await API.get('/admin/courses');
            var courses = (res && res.courses) || [];
            courses.forEach(function (c) { courseSlug[c.id] = c.slug; });
            lastFetch = Date.now();
        } catch (e) {}
    }

    function openPreview(slug) {
        try { sessionStorage.setItem(PREVIEW_FLAG, '1'); } catch (e) {}
        var target = '/courses/' + encodeURIComponent(slug) + '/learn';
        if (typeof Router !== 'undefined' && Router.navigate) {
            Router.navigate(target);
        } else {
            location.href = target;
        }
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
            pv.title = 'Vorschau: So sieht der Kurs für Member aus';
            pv.style.cssText = 'padding:6px 8px;font-size:12px';
            pv.innerHTML = '👁';
            pv.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                openPreview(slug);
            });
            editBtn.insertAdjacentElement('afterend', pv);
        });
    }

    async function refresh() {
        if (!isAdminCoursesPage()) return;
        await loadSlugs();
        inject();
    }

    /* --- Player: Zurueck-Button umlenken, wenn aus Admin-Vorschau geoeffnet --- */
    function patchBackButton() {
        if (!isLearnPage()) { clearFlag(); return; }
        var fromAdmin = false;
        try { fromAdmin = sessionStorage.getItem(PREVIEW_FLAG) === '1'; } catch (e) {}
        if (!fromAdmin) return;

        var links = document.querySelectorAll('a[data-link]');
        links.forEach(function (a) {
            if (a.dataset.adminBackPatched) return;
            var txt = (a.textContent || '').trim();
            var href = a.getAttribute('href') || '';
            // Nur der Pfeil-Zurueck-Link "← Kurs" (NICHT der 404-Link "Zur Kurs-Seite")
            if (txt.charAt(0) !== '←') return;
            if (!/^\/courses\/[^\/]+$/.test(href)) return;
            a.dataset.adminBackPatched = '1';
            a.setAttribute('href', '/admin/courses');
            a.textContent = '← Kurse';
            a.addEventListener('click', function () { clearFlag(); });
        });
    }

    function hookRouter() {
        if (typeof Router === 'undefined' || !Router.navigate) return setTimeout(hookRouter, 100);
        if (Router._adminCoursesPreviewHooked) return;
        Router._adminCoursesPreviewHooked = true;

        var orig = Router.navigate.bind(Router);
        Router.navigate = function (path, replace) {
            // Verlassen der Learn-Page (zu etwas anderem) -> Flag aufraeumen
            if (typeof path === 'string'
                && !/^\/courses\/[^\/]+\/learn$/.test(path)
                && isLearnPage()) {
                clearFlag();
            }
            var r = orig(path, replace);
            if (typeof path === 'string'
                && path.indexOf('/admin/courses') === 0
                && path.indexOf('/edit') === -1) {
                setTimeout(refresh, 500);
                setTimeout(refresh, 1400);
            }
            if (typeof path === 'string' && /^\/courses\/[^\/]+\/learn$/.test(path)) {
                setTimeout(patchBackButton, 400);
                setTimeout(patchBackButton, 1200);
            }
            return r;
        };
    }

    function observe() {
        if (!('MutationObserver' in window) || !document.body) return;
        var t = null;
        var obs = new MutationObserver(function () {
            clearTimeout(t);
            t = setTimeout(function () {
                if (isAdminCoursesPage() && document.querySelector('.c-edit:not([data-preview-injected])')) {
                    refresh();
                }
                if (isLearnPage()) patchBackButton();
            }, 200);
        });
        obs.observe(document.body, { childList: true, subtree: true });
    }

    function boot() {
        hookRouter();
        observe();
        if (isAdminCoursesPage()) {
            setTimeout(refresh, 800);
            setTimeout(refresh, 2000);
        }
        if (isLearnPage()) {
            setTimeout(patchBackButton, 600);
            setTimeout(patchBackButton, 1500);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
