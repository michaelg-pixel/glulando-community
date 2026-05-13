/**
 * glulando — admin-courses-fixes-patch.js v3.0 (Mai 2026)
 *
 * v3.0: FORCE-Setting für API.delete + Router.go (überschreibt immer,
 *       nicht nur wenn undefined). Plus Belt-and-Suspenders:
 *       Delegated Click-Handler für ALLE Delete-Buttons (.c-del, .b-del,
 *       .mod-del, .les-del) als Fallback wenn der Original-onclick
 *       aus irgendeinem Grund nicht greift.
 *
 * v2.0: Router.go + API.delete Alias, Route-Pattern {id}→:id, CSS-Crop-Fix
 *
 * Behebt:
 *   - Klick "📚 Inhalte" macht nichts (Router.go undefined)
 *   - Klick "🗑️ Löschen" macht nichts (API.delete undefined)
 *   - Cover-Bilder gecroppt
 *   - Route /admin/courses/{id}/edit matched nie
 */
(function () {
    'use strict';
    if (window.__glAdminCoursesFixesV3) return;
    window.__glAdminCoursesFixesV3 = true;

    // ───────────────────────────────────────────────────────────────
    // FIX 1: Router.go FORCE als Alias für Router.navigate
    // ───────────────────────────────────────────────────────────────
    function aliasRouterGo() {
        if (typeof Router === 'undefined' || typeof Router.navigate !== 'function') return false;
        Router.go = function (path, replace) { return Router.navigate(path, replace); };
        return true;
    }

    // ───────────────────────────────────────────────────────────────
    // FIX 2: Route-Schlüssel {id} → :id umbenennen
    // ───────────────────────────────────────────────────────────────
    function fixCourseEditorRoute() {
        if (typeof Router === 'undefined' || !Router.routes) return false;
        const oldKey = '/admin/courses/{id}/edit';
        const newKey = '/admin/courses/:id/edit';
        if (Router.routes[oldKey] && !Router.routes[newKey]) {
            Router.routes[newKey] = Router.routes[oldKey];
            delete Router.routes[oldKey];
            console.log('[courses-fix v3] Route umbenannt {id} → :id');
            return true;
        }
        return Router.routes[newKey] != null;
    }

    // ───────────────────────────────────────────────────────────────
    // FIX 3: API.delete FORCE-Setting (mit Fallback-Kette)
    // ───────────────────────────────────────────────────────────────
    function aliasApiDelete() {
        if (typeof API === 'undefined') return false;
        // Force: immer setzen, auch wenn API.delete bereits existiert
        API.delete = function (path) {
            if (typeof API.del === 'function')      return API.del(path);
            if (typeof API.request === 'function')  return API.request('DELETE', path);
            console.error('[courses-fix] API.del + API.request fehlen!');
            return Promise.resolve(null);
        };
        return true;
    }

    // ───────────────────────────────────────────────────────────────
    // BELT-AND-SUSPENDERS: Delegated Delete-Handler
    // Falls Original-onclick aus irgendeinem Grund nicht greift.
    // Läuft NUR wenn der Button noch nicht reagiert hat.
    // ───────────────────────────────────────────────────────────────
    function bindDelegatedDeletes() {
        if (window.__glDelegatedDeletes) return;
        window.__glDelegatedDeletes = true;

        document.addEventListener('click', async function (e) {
            const btn = e.target?.closest?.('.c-del, .b-del, .mod-del, .les-del');
            if (!btn) return;

            // Wenn Original-onclick existiert, lass den primär feuern.
            // Wir kommen nur dran wenn der originale Handler weg ist (z.B. nach Race-Condition).
            if (btn.dataset.glDelHandled === '1') return;
            if (typeof btn.onclick === 'function') return; // Original übernimmt

            btn.dataset.glDelHandled = '1';

            const id = parseInt(btn.dataset.id, 10);
            if (!id) return;

            let url, label;
            if (btn.classList.contains('c-del'))      { url = `/admin/courses/${id}`;          label = 'Kurs'; }
            else if (btn.classList.contains('b-del')) { url = `/admin/courses/bundles/${id}`; label = 'Bundle'; }
            else if (btn.classList.contains('mod-del')) { url = `/admin/courses/modules/${id}`; label = 'Modul'; }
            else if (btn.classList.contains('les-del')) { url = `/admin/courses/lessons/${id}`; label = 'Lektion'; }
            else return;

            if (!confirm(label + ' wirklich löschen?')) {
                btn.dataset.glDelHandled = '0';
                return;
            }

            try {
                if (typeof API !== 'undefined' && typeof API.del === 'function') {
                    await API.del(url);
                } else if (typeof API !== 'undefined' && typeof API.request === 'function') {
                    await API.request('DELETE', url);
                } else {
                    // Letzter Fallback: nacktes fetch
                    await fetch('/api/v1' + url, {
                        method: 'DELETE',
                        credentials: 'include',
                        headers: {
                            'Accept': 'application/json',
                            'Authorization': State.token ? 'Bearer ' + State.token : ''
                        }
                    });
                }
                if (typeof Toast !== 'undefined') Toast.success?.(label + ' gelöscht');
                // Liste neu laden
                if (typeof Router !== 'undefined' && typeof Router.resolve === 'function') {
                    Router.resolve();
                }
            } catch (err) {
                console.error('[courses-fix] Delete fehlgeschlagen:', err);
                if (typeof Toast !== 'undefined') Toast.error?.('Löschen fehlgeschlagen: ' + (err?.message || 'unbekannt'));
            }
        }, false);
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
    // Cover-Gen: Modal-Hinweis verbessern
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
    // Init mit Retry (max 20x à 100ms = 2 Sek)
    // ───────────────────────────────────────────────────────────────
    function applyAll() {
        const r1 = aliasRouterGo();
        const r2 = fixCourseEditorRoute();
        const r3 = aliasApiDelete();
        injectCss();
        improveCoverHints();
        bindDelegatedDeletes();
        return r1 && r2 && r3;
    }

    function init() {
        if (applyAll()) {
            console.log('[courses-fix v3.0] ✅ Alle Fixes angewendet');
            return;
        }
        let tries = 0;
        const iv = setInterval(function () {
            tries++;
            if (applyAll() || tries > 20) {
                clearInterval(iv);
                if (tries > 20) console.warn('[courses-fix v3.0] ⚠️ Einige Fixes konnten nicht angewendet werden');
                else console.log('[courses-fix v3.0] ✅ Alle Fixes nach', tries, 'Retries angewendet');
            }
        }, 100);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
