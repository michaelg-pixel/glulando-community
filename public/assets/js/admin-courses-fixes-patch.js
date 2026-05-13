/**
 * glulando — admin-courses-fixes-patch.js v2.0 (Mai 2026)
 *
 * Behebt 4 Probleme auf /admin/courses ohne admin-courses.js zu touchen:
 *
 * FIX 1 (Router.go fehlt):
 *   admin-courses.js + admin-course-editor.js rufen `Router.go()` auf,
 *   das es in app.js nicht gibt — nur `Router.navigate()`.
 *   → TypeError, Click auf "📚 Inhalte" macht NICHTS.
 *   FIX: `Router.go = Router.navigate` als Alias setzen.
 *
 * FIX 2 ({id} statt :id):
 *   admin-course-editor.js registriert Route mit `{id}`-Syntax,
 *   aber Router-Regex (app.js) versteht nur `:id` (Pattern: /:(\w+)/g).
 *   → Route /admin/courses/{id}/edit matched NIE.
 *   FIX: Route-Eintrag im Router-Registry umschlüsseln auf /admin/courses/:id/edit.
 *
 * FIX 3 (API.delete fehlt):
 *   admin-courses.js + admin-course-editor.js rufen `API.delete()`,
 *   in app.js heißt es `API.del()`. Löschen würde TypeError werfen.
 *   FIX: `API.delete = API.del` als Alias.
 *
 * FIX 4 (Crop bei Course-Card-Thumbnails):
 *   `object-fit:cover` bei height:120px croppt 4:5-Boxen oben/unten.
 *   FIX: CSS-Override → contain + 180px + heller Hintergrund.
 *
 * Mobile-optimiert.
 */
(function () {
    'use strict';
    if (window.__glAdminCoursesFixes) return;
    window.__glAdminCoursesFixes = true;

    // ───────────────────────────────────────────────────────────────
    // FIX 1: Router.go als Alias für Router.navigate
    // ───────────────────────────────────────────────────────────────
    function aliasRouterGo() {
        if (typeof Router === 'undefined') return false;
        if (typeof Router.go !== 'function' && typeof Router.navigate === 'function') {
            Router.go = function (path, replace) { return Router.navigate(path, replace); };
        }
        return true;
    }

    // ───────────────────────────────────────────────────────────────
    // FIX 2: Route-Schlüssel /admin/courses/{id}/edit → /admin/courses/:id/edit
    // Router.add() registriert den Pattern als Key im routes-Objekt.
    // Wir benennen den Key um (Handler/Opts bleiben unverändert).
    // ───────────────────────────────────────────────────────────────
    function fixCourseEditorRoute() {
        if (typeof Router === 'undefined' || !Router.routes) return false;
        const oldKey = '/admin/courses/{id}/edit';
        const newKey = '/admin/courses/:id/edit';
        if (Router.routes[oldKey] && !Router.routes[newKey]) {
            Router.routes[newKey] = Router.routes[oldKey];
            delete Router.routes[oldKey];
            return true;
        }
        return Router.routes[newKey] != null;
    }

    // ───────────────────────────────────────────────────────────────
    // FIX 3: API.delete als Alias für API.del
    // ───────────────────────────────────────────────────────────────
    function aliasApiDelete() {
        if (typeof API === 'undefined') return false;
        if (typeof API.delete !== 'function' && typeof API.del === 'function') {
            API.delete = function (path) { return API.del(path); };
        }
        return true;
    }

    // ───────────────────────────────────────────────────────────────
    // FIX 4: CSS für ungecroppte 4:5-Cover
    // ───────────────────────────────────────────────────────────────
    function injectCss() {
        if (document.getElementById('gl-courses-fixes-css')) return;
        const s = document.createElement('style');
        s.id = 'gl-courses-fixes-css';
        s.textContent = `
#main-content .card > img[style*="height:120px"],
#main-content .card > img[style*="height: 120px"] {
    height: 180px !important;
    object-fit: contain !important;
    background: linear-gradient(180deg, #f8fafc 0%, #eef2f7 100%) !important;
    padding: 6px !important;
    box-sizing: border-box !important;
}
[data-theme="dark"] #main-content .card > img[style*="height:120px"],
[data-theme="dark"] #main-content .card > img[style*="height: 120px"] {
    background: linear-gradient(180deg, #1e293b 0%, #0f172a 100%) !important;
}
#main-content .card > div[style*="height:120px"][style*="linear-gradient"] {
    height: 180px !important;
}
@media (max-width: 480px) {
    #main-content .card > img[style*="height:120px"],
    #main-content .card > img[style*="height: 120px"] {
        height: 160px !important;
    }
    #main-content .card > div[style*="height:120px"][style*="linear-gradient"] {
        height: 160px !important;
    }
}
#cg-preview img {
    object-fit: contain !important;
    background: #f8fafc !important;
}`;
        document.head.appendChild(s);
    }

    // ───────────────────────────────────────────────────────────────
    // Bessere Cover-Gen Fehler-Meldungen + Modal-Hinweis
    // ───────────────────────────────────────────────────────────────
    function improveCoverHints() {
        if (window.__glCoverHints) return;
        window.__glCoverHints = true;
        const obs = new MutationObserver(function (muts) {
            for (const m of muts) {
                for (const node of m.addedNodes) {
                    if (node.nodeType !== 1) continue;
                    const wrap = node.id === 'cm-cover-gen' ? node : node.querySelector?.('#cm-cover-gen');
                    if (wrap && !wrap.dataset.hintsImproved) {
                        wrap.dataset.hintsImproved = '1';
                        const hint = wrap.querySelector('p.text-xs');
                        if (hint) {
                            hint.innerHTML =
                                '<strong>🎁 3D-Box:</strong> sofort fertig, kein API-Key nötig. ' +
                                '<strong>🎨 KI-Cover:</strong> braucht Gemini-, OpenAI- oder fal.ai-Key (~30 Sek).';
                        }
                    }
                }
            }
        });
        obs.observe(document.body, { childList: true, subtree: true });
    }

    // ───────────────────────────────────────────────────────────────
    // Init mit Retry (Scripts können später laden als wir)
    // ───────────────────────────────────────────────────────────────
    function applyAll() {
        const r1 = aliasRouterGo();
        const r2 = fixCourseEditorRoute();
        const r3 = aliasApiDelete();
        injectCss();
        improveCoverHints();
        return r1 && r2 && r3;
    }

    function init() {
        if (applyAll()) {
            console.log('[courses-fix v2.0] Alle Fixes angewendet');
            return;
        }
        // Retry-Loop: admin-course-editor.js wird evtl. später geladen
        let tries = 0;
        const iv = setInterval(function () {
            tries++;
            if (applyAll() || tries > 20) {
                clearInterval(iv);
                if (tries > 20) console.warn('[courses-fix] Einige Fixes konnten nicht angewendet werden');
                else console.log('[courses-fix v2.0] Alle Fixes nach', tries, 'Retries angewendet');
            }
        }, 100);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
