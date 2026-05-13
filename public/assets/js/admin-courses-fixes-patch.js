/**
 * glulando — admin-courses-fixes-patch.js v1.0 (Mai 2026)
 *
 * Behebt 3 Probleme auf /admin/courses ohne admin-courses.js zu touchen:
 *
 * FIX 1 (Crop):  Course-Card-Thumbnails zeigen das ganze 4:5-Cover (3D-Box)
 *                statt cover-cropped. object-fit:cover → contain via CSS-Override.
 *                Höhe erhöht auf 180px mit hellem Background.
 *
 * FIX 2 (Inhalte-Button): Wenn Router.go() aus irgendeinem Grund nicht
 *                triggert (Race-Condition, Patch-Konflikt), übernimmt ein
 *                Click-Capture-Listener die Navigation direkt via location.hash.
 *
 * FIX 3 (Cover-Gen):  Bessere Fehlermeldung wenn API-Key fehlt für KI-Cover.
 *                Klick auf "🎁 3D-Box" zeigt klar dass kein API-Key nötig ist.
 *
 * Mobile-optimiert. Erfordert: admin-courses.js, admin-course-editor.js,
 *                              admin-courses-cover-gen-patch.js
 */
(function () {
    'use strict';
    if (window.__glAdminCoursesFixes) return;
    window.__glAdminCoursesFixes = true;

    // ───────────────────────────────────────────────────────────────
    // FIX 1: CSS-Override für Course-Card Thumbnails (Crop verhindern)
    // ───────────────────────────────────────────────────────────────
    function injectCss() {
        if (document.getElementById('gl-courses-fixes-css')) return;
        const s = document.createElement('style');
        s.id = 'gl-courses-fixes-css';
        s.textContent = `
/* admin-courses: Cover-Bilder ungecropped anzeigen (4:5 3D-Boxen) */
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
/* Placeholder-Gradient (kein Thumbnail) auch höher */
#main-content .card > div[style*="height:120px"][style*="linear-gradient"] {
    height: 180px !important;
}
/* Mobile: leicht reduzieren */
@media (max-width: 480px) {
    #main-content .card > img[style*="height:120px"],
    #main-content .card > img[style*="height: 120px"] {
        height: 160px !important;
    }
    #main-content .card > div[style*="height:120px"][style*="linear-gradient"] {
        height: 160px !important;
    }
}
/* Cover-Preview im Modal (3D-Box) auch ohne Crop */
#cg-preview img {
    object-fit: contain !important;
    background: #f8fafc !important;
}`;
        document.head.appendChild(s);
    }

    // ───────────────────────────────────────────────────────────────
    // FIX 2: Defensiver Click-Handler für "Inhalte"-Button
    // ───────────────────────────────────────────────────────────────
    // Capture-Phase, damit es VOR dem normalen onclick triggert wenn
    // Router.go aus irgendeinem Grund nicht arbeitet.
    function bindInhalteFallback() {
        if (window.__glInhalteFallback) return;
        window.__glInhalteFallback = true;

        document.addEventListener('click', function (e) {
            const btn = e.target?.closest?.('.c-edit');
            if (!btn) return;
            if (location.pathname.indexOf('/admin/courses') !== 0) return;

            const id = parseInt(btn.dataset.id, 10);
            if (!id) return;

            // Watchdog: prüfen ob nach 250ms tatsächlich navigiert wurde.
            // Falls nicht → Fallback via location.hash.
            const before = location.pathname + location.hash;
            setTimeout(function () {
                const after = location.pathname + location.hash;
                if (before === after) {
                    // Router.go hat nicht navigiert → Fallback
                    console.warn('[courses-fix] Router.go hängt, Fallback auf hash-Navigation');
                    location.hash = '#/admin/courses/' + id + '/edit';
                }
            }, 250);
        }, false); // Bubble-Phase: NACH dem normalen onclick
    }

    // ───────────────────────────────────────────────────────────────
    // FIX 3: Cover-Gen — Hinweis-Verbesserung + besseres Error-Handling
    // ───────────────────────────────────────────────────────────────
    // Wir wrappen API.post für /admin/courses/cover-generate um
    // bessere Fehlermeldungen für den User zu produzieren.
    function wrapCoverApi() {
        if (window.__glCoverApiWrap) return;
        if (typeof API === 'undefined' || !API?.post) {
            // API noch nicht da → später versuchen
            setTimeout(wrapCoverApi, 500);
            return;
        }
        window.__glCoverApiWrap = true;

        const origPost = API.post.bind(API);
        API.post = async function (path, payload) {
            const isCover = typeof path === 'string' && path.indexOf('/admin/courses/cover-generate') !== -1;
            try {
                const res = await origPost(path, payload);
                if (isCover && (!res || (!res.data?.url && !res.url))) {
                    // Server hat ok geantwortet aber keine URL → mode-spezifischer Hinweis
                    const msg = payload?.mode === 'ai'
                        ? 'KI-Cover fehlgeschlagen. Hinterlege einen Gemini-, OpenAI- oder fal.ai-Key unter „Integrationen".'
                        : '3D-Box-Generierung fehlgeschlagen. Server-Logs prüfen (GD-Bibliothek / Schreibrechte /uploads/covers).';
                    (typeof Toast !== 'undefined') && Toast.error?.(msg);
                }
                return res;
            } catch (err) {
                if (isCover) {
                    const msg = payload?.mode === 'ai'
                        ? 'KI-Cover-Server-Fehler: ' + (err?.message || 'unbekannt') + '. Prüfe API-Key in Integrationen.'
                        : '3D-Box-Server-Fehler: ' + (err?.message || 'unbekannt');
                    (typeof Toast !== 'undefined') && Toast.error?.(msg);
                }
                throw err;
            }
        };
    }

    // ───────────────────────────────────────────────────────────────
    // FIX 3b: Bessere Info-Texte im Cover-Modal (sobald injiziert)
    // ───────────────────────────────────────────────────────────────
    function improveCoverHints() {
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
    // Init
    // ───────────────────────────────────────────────────────────────
    function init() {
        injectCss();
        bindInhalteFallback();
        wrapCoverApi();
        improveCoverHints();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
