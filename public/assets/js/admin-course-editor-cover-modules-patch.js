/**
 * admin-course-editor-cover-modules-patch.js v2.1
 * v2.1: BUG FIX — json.data.url → json.data.thumbnail_url (Controller-Antwort war falsch ausgewertet)
 *       + Cover-Button auch wenn noch kein Thumbnail vorhanden
 * v2.0: Module sofort beim Oeffnen laden + Retry-Logik
 * v1.0: Cover-Download + Lektionen-Tab Fix
 */
(function () {
    const _origOpen = window.openCourseEditor;
    if (!_origOpen) return;

    window.openCourseEditor = function (courseId, courseData, onSave) {
        _origOpen(courseId, courseData, onSave);
        if (!courseId) return;
        waitForModal(courseId, 0);
    };

    function waitForModal(courseId, attempt) {
        if (attempt > 20) return;
        const tabs = document.getElementById('ce2-tabs');
        const state = window._ce2State;
        if (!tabs || !state) {
            setTimeout(() => waitForModal(courseId, attempt + 1), 200);
            return;
        }
        injectCoverDownload(courseId);
        ensureModulesLoaded(courseId);
        patchTabCounts();
    }

    async function ensureModulesLoaded(courseId) {
        const state = window._ce2State;
        if (!state) return;
        const totalLessons = state.modules.reduce((s, m) => s + (m.lessons || []).length, 0);
        if (totalLessons > 0) { patchTabCounts(); return; }
        try {
            const token = localStorage.getItem('gl_token');
            const resp = await fetch(`/api/v1/admin/courses/${courseId}`, {
                headers: { 'Authorization': 'Bearer ' + token }
            });
            const json = await resp.json();
            const data = json.data || json;
            const apiModules = data.modules || [];
            if (apiModules.length > 0 && apiModules.some(m => (m.lessons || []).length > 0)) {
                state.modules = apiModules.map(m => ({
                    id: m.id || null, title: m.title, description: m.description || '',
                    sort_order: m.sort_order || 0, drip_type: m.drip_type || 'immediate',
                    drip_days: m.drip_days || 0,
                    lessons: (m.lessons || []).map(l => ({
                        id: l.id || null, title: l.title, video_url: l.video_url || '',
                        is_free_preview: !!l.is_free_preview, summary: l.summary || '',
                        transcript: l.transcript || '', drip_days: l.drip_days || 0
                    }))
                }));
                patchTabCounts();
                const activeTab = document.querySelector('#ce2-tabs .tab.active');
                if (activeTab && activeTab.dataset.tab === 'modules') activeTab.click();
            }
        } catch (e) { console.warn('Module reload failed:', e); }
    }

    /** Cover-Bereich im Info-Tab — auch ohne vorhandenes Thumbnail */
    function injectCoverDownload(courseId) {
        const thumbPreview = document.getElementById('ce2-thumb-preview');
        if (!thumbPreview || thumbPreview.querySelector('.ce2-cover-dl')) return;
        const state = window._ce2State;
        const thumbUrl = state?.thumbnail_url || '';

        const dlWrap = document.createElement('div');
        dlWrap.className = 'ce2-cover-dl';
        dlWrap.style.cssText = 'margin-top:10px;display:flex;gap:8px;align-items:center;flex-wrap:wrap;';

        const img = thumbPreview.querySelector('img');
        if (img) {
            img.style.maxHeight = '140px';
            img.style.borderRadius = '10px';
            img.style.boxShadow = '0 4px 16px rgba(0,0,0,.15)';
        }

        // Download-Link nur anzeigen wenn Thumbnail vorhanden
        const dlLink = thumbUrl
            ? `<a href="${H.esc(thumbUrl)}" download="kurs-cover-${courseId}.png"
                  class="btn btn-secondary btn-sm" style="text-decoration:none;display:inline-flex;align-items:center;gap:4px;">
                  \uD83D\uDCE5 Cover herunterladen
               </a>`
            : '';

        dlWrap.innerHTML = dlLink + `
            <button class="btn btn-sm ce2-cover-regen" style="background:linear-gradient(135deg,#8b5cf6,#3b82f6);color:#fff;border:none;display:inline-flex;align-items:center;gap:4px;">
                \uD83C\uDFA8 ${thumbUrl ? 'Neues 3D-Cover' : 'Cover generieren'}
            </button>`;

        thumbPreview.appendChild(dlWrap);

        dlWrap.querySelector('.ce2-cover-regen')?.addEventListener('click', async () => {
            const btn = dlWrap.querySelector('.ce2-cover-regen');
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-sm"></span> Generiere...';
            try {
                const token = localStorage.getItem('gl_token');
                const resp = await fetch(`/api/v1/admin/courses/${courseId}/generate-cover`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token }
                });
                const json = await resp.json();
                // FIX v2.1: Controller liefert thumbnail_url, nicht url
                const newUrl = json.data?.thumbnail_url;
                if (json.success && newUrl) {
                    state.thumbnail_url = newUrl;
                    const urlInput = document.getElementById('ce2-thumb-url');
                    if (urlInput) urlInput.value = newUrl;
                    // Bild aktualisieren oder neu erstellen
                    const existingImg = thumbPreview.querySelector('img');
                    if (existingImg) {
                        existingImg.src = newUrl;
                    } else {
                        const newImg = document.createElement('img');
                        newImg.src = newUrl;
                        newImg.style.cssText = 'max-height:140px;border-radius:10px;box-shadow:0 4px 16px rgba(0,0,0,.15);';
                        thumbPreview.insertBefore(newImg, dlWrap);
                    }
                    // Download-Link aktualisieren
                    const existingLink = dlWrap.querySelector('a');
                    if (existingLink) {
                        existingLink.href = newUrl;
                    } else {
                        const newLink = document.createElement('a');
                        newLink.href = newUrl;
                        newLink.download = `kurs-cover-${courseId}.png`;
                        newLink.className = 'btn btn-secondary btn-sm';
                        newLink.style.cssText = 'text-decoration:none;display:inline-flex;align-items:center;gap:4px;';
                        newLink.innerHTML = '\uD83D\uDCE5 Cover herunterladen';
                        dlWrap.insertBefore(newLink, btn);
                    }
                    btn.innerHTML = '\uD83C\uDFA8 Neues 3D-Cover';
                    Toast.success('Cover generiert!');
                } else {
                    Toast.error(json.message || 'Cover-Generierung fehlgeschlagen');
                    btn.innerHTML = '\uD83C\uDFA8 Erneut versuchen';
                }
            } catch (e) {
                Toast.error('Fehler: ' + e.message);
                btn.innerHTML = '\uD83C\uDFA8 Erneut versuchen';
            }
            btn.disabled = false;
        });
    }

    function patchTabCounts() {
        const state = window._ce2State;
        if (!state) return;
        const total = state.modules.reduce((s, m) => s + (m.lessons || []).length, 0);
        const modTab = document.querySelector('#ce2-tabs [data-tab="modules"]');
        if (!modTab) return;
        const countBadge = modTab.querySelector('.tab-count');
        if (countBadge) {
            countBadge.textContent = total;
        } else {
            const badge = document.createElement('span');
            badge.className = 'tab-count';
            badge.style.cssText = 'background:var(--primary);color:#fff;font-size:11px;padding:1px 7px;border-radius:10px;margin-left:6px;';
            badge.textContent = total;
            modTab.appendChild(badge);
        }
    }
})();
