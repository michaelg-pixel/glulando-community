/**
 * admin-courses-mobile.js v2.0
 * v2.0: + ✨ KI-Cover Button direkt in der Kurs-Liste (MutationObserver fuer SPA-Rerenders)
 *        Bleibt permanent in scripts.json registriert → kein Patch-File-Drift
 * v1.1: Guard + IIFE
 * v1.0: Cover-Generierung + Delete Bindings
 */
(function(){
'use strict';

// ─── Startet auf /admin/courses Seite und re-bindet bei jedem Re-Render ───
const checker = setInterval(() => {
    const list = document.getElementById('admin-courses');
    if (!list) return;
    if (!list._glObsReady) {
        list._glObsReady = true;
        bindAll(list);
        const obs = new MutationObserver(() => bindAll(list));
        obs.observe(list, { childList: true, subtree: true });
    }
}, 600);
// Nach 2 min aufhoeren zu pollen wenn nie geladen (SPA-Cleanup)
setTimeout(() => clearInterval(checker), 120000);

function bindAll(list) {
    // Legacy: gen-cover, course-no-cover, del-course (falls vorhanden)
    list.querySelectorAll('.gen-cover').forEach(b => {
        if (b._glBound) return; b._glBound = true;
        b.addEventListener('click', async function() {
            if (typeof _generateCover !== 'function') return;
            const url = await _generateCover(b.dataset.id, b);
            if (url && typeof loadCourses === 'function') loadCourses();
        });
    });
    list.querySelectorAll('.course-no-cover').forEach(d => {
        if (d._glBound) return; d._glBound = true;
        d.addEventListener('click', async function() {
            if (typeof _generateCover !== 'function') return;
            const url = await _generateCover(d.dataset.id, null);
            if (url && typeof loadCourses === 'function') loadCourses();
        });
    });

    // NEU: ✨ KI-Cover Button pro Kurs
    injectAiCoverBtns(list);
}

function injectAiCoverBtns(list) {
    list.querySelectorAll('.edit-course').forEach(editBtn => {
        const row = editBtn.closest('.card');
        if (!row || row._glCovBtn) return;
        row._glCovBtn = true;

        const courseId = editBtn.dataset.id;
        if (!courseId) return;

        // Titel + Desc aus der Card extrahieren
        const titleEl = row.querySelector('.font-semibold');
        const descEl  = row.querySelector('.text-sm.text-muted');
        const title = (titleEl?.textContent || '').trim();
        let desc = (descEl?.textContent || '').trim();
        if (desc === 'Keine Beschreibung') desc = '';

        const btn = document.createElement('button');
        btn.className = 'btn btn-sm gl-list-cover-btn';
        btn.title = 'KI-Cover erstellen';
        btn.innerHTML = '\u2728';
        btn.style.cssText = 'background:linear-gradient(135deg,#8b5cf6,#3b82f6);color:#fff;border:none;padding:6px 10px;border-radius:6px;cursor:pointer;font-size:14px;line-height:1;';
        btn.addEventListener('click', (e) => {
            e.preventDefault(); e.stopPropagation();
            if (typeof window.openGlCoverDialog !== 'function') {
                if (window.Toast) Toast.error('Cover-Dialog nicht geladen. Seite neu laden.');
                else alert('Cover-Dialog nicht geladen. Seite neu laden.');
                return;
            }
            window.openGlCoverDialog(courseId, title, desc, (newUrl) => {
                updateCardThumb(row, newUrl);
                if (typeof loadCourses === 'function') {
                    setTimeout(() => loadCourses(), 400);
                }
            });
        });

        // Vor dem Edit-Button einhaengen
        if (editBtn.parentElement) {
            editBtn.parentElement.insertBefore(btn, editBtn);
        }
    });
}

function updateCardThumb(row, url) {
    if (!url) return;
    const bustUrl = url + (url.includes('?') ? '&' : '?') + 'v=' + Date.now();
    const img = row.querySelector('img');
    if (img) { img.src = bustUrl; return; }
    const iconDiv = row.querySelector('div[style*="background:var(--bg-secondary)"]');
    if (iconDiv) {
        const newImg = document.createElement('img');
        newImg.src = bustUrl;
        newImg.style.cssText = 'width:64px;height:42px;border-radius:6px;object-fit:cover;';
        iconDiv.replaceWith(newImg);
    }
}

console.log('[AdminCoursesMobile] v2.0 — KI-Cover Button aktiv');
})();
