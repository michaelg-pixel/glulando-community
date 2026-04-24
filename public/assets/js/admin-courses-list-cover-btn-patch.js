/**
 * admin-courses-list-cover-btn-patch.js v1.0
 * Haengt einen "KI-Cover" Button DIREKT in jede Kurs-Karte auf /admin/courses
 * → kein Editor-Umweg noetig.
 *
 * Nutzt MutationObserver, weil loadCourses() die Liste bei jeder Aenderung rerendert.
 */
(function () {
    'use strict';
    const LIST_ID = 'admin-courses';
    let observer = null;

    // Periodisch pruefen, ob die Kurs-Liste im DOM ist (SPA-Navigation)
    const checker = setInterval(() => {
        const list = document.getElementById(LIST_ID);
        if (list && !list._glCoverListObs) {
            attach(list);
        } else if (!list && observer) {
            // Liste ist weg — Observer auf neuen Container warten
            observer = null;
        }
    }, 800);

    function attach(list) {
        injectButtons(list);
        const obs = new MutationObserver(() => injectButtons(list));
        obs.observe(list, { childList: true, subtree: true });
        list._glCoverListObs = obs;
        observer = obs;
    }

    function injectButtons(list) {
        // Finde alle Edit-Buttons (Stift) als Anker — daneben kommt unser Button
        list.querySelectorAll('.edit-course').forEach(editBtn => {
            const row = editBtn.closest('.card');
            if (!row || row._glCoverBtn) return;
            row._glCoverBtn = true;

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
                    return;
                }
                window.openGlCoverDialog(courseId, title, desc, (newUrl) => {
                    // Thumbnail in der Card sofort austauschen
                    updateCardThumb(row, newUrl);
                    // Wenn loadCourses verfuegbar, Liste komplett neu laden (Cache-Bust via URL-Param)
                    if (typeof loadCourses === 'function') {
                        setTimeout(() => loadCourses(), 400);
                    }
                });
            });

            // Vor dem Edit-Button einhaengen
            editBtn.parentElement.insertBefore(btn, editBtn);
        });
    }

    function updateCardThumb(row, url) {
        if (!url) return;
        // Cache-Bust, damit der Browser sofort das neue Bild zieht
        const bustUrl = url + (url.includes('?') ? '&' : '?') + 'v=' + Date.now();
        const img = row.querySelector('img');
        if (img) { img.src = bustUrl; return; }
        // Fallback-Icon durch img ersetzen
        const iconDiv = row.querySelector('div[style*="background:var(--bg-secondary)"]');
        if (iconDiv) {
            const newImg = document.createElement('img');
            newImg.src = bustUrl;
            newImg.style.cssText = 'width:64px;height:42px;border-radius:6px;object-fit:cover;';
            iconDiv.replaceWith(newImg);
        }
    }

    // Cleanup wenn Seite verlassen wird (nicht zwingend noetig, aber sauber)
    window.addEventListener('beforeunload', () => {
        clearInterval(checker);
        if (observer) observer.disconnect();
    });
})();
