/**
 * admin-course-editor-cover-modules-patch.js v1.0
 * FIX 1: 3D-Cover Download-Button im Info-Tab
 * FIX 2: Lektionen-Tab laedt Module aus API falls state.modules leer
 * Laedt NACH admin-course-editor-v2.js + admin-course-editor-enhance.js
 */
(function () {
    const _origOpen = window.openCourseEditor;
    if (!_origOpen) return;

    window.openCourseEditor = function (courseId, courseData, onSave) {
        _origOpen(courseId, courseData, onSave);
        if (!courseId) return;

        setTimeout(() => {
            injectCoverDownload(courseId);
            fixLektionenTab(courseId);
            patchTabCounts();
        }, 350);
    };

    /** FIX 1: 3D-Cover Download im Info-Tab anzeigen */
    function injectCoverDownload(courseId) {
        const thumbPreview = document.getElementById('ce2-thumb-preview');
        if (!thumbPreview || thumbPreview.querySelector('.ce2-cover-dl')) return;

        const state = window._ce2State;
        const thumbUrl = state?.thumbnail_url || '';
        if (!thumbUrl) return;

        const dlWrap = document.createElement('div');
        dlWrap.className = 'ce2-cover-dl';
        dlWrap.style.cssText = 'margin-top:10px;display:flex;gap:8px;align-items:center;flex-wrap:wrap;';

        // Vorschau-Bild groesser machen
        const img = thumbPreview.querySelector('img');
        if (img) { img.style.maxHeight = '140px'; img.style.borderRadius = '10px'; img.style.boxShadow = '0 4px 16px rgba(0,0,0,.15)'; }

        dlWrap.innerHTML = `
            <a href="${H.esc(thumbUrl)}" download="kurs-cover-${courseId}.png"
               class="btn btn-secondary btn-sm" style="text-decoration:none;display:inline-flex;align-items:center;gap:4px;">
                📥 Cover herunterladen
            </a>
            <button class="btn btn-sm ce2-cover-regen" style="background:linear-gradient(135deg,#8b5cf6,#3b82f6);color:#fff;border:none;display:inline-flex;align-items:center;gap:4px;">
                🎨 Neues 3D-Cover generieren
            </button>`;

        thumbPreview.appendChild(dlWrap);

        // 3D-Cover Regeneration
        dlWrap.querySelector('.ce2-cover-regen')?.addEventListener('click', async () => {
            const btn = dlWrap.querySelector('.ce2-cover-regen');
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-sm"></span> Generiere...';
            try {
                const token = localStorage.getItem('gl_token');
                const resp = await fetch(`/api/v1/admin/courses/${courseId}/regenerate-cover`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token }
                });
                const json = await resp.json();
                if (json.success && json.data?.url) {
                    state.thumbnail_url = json.data.url;
                    const urlInput = document.getElementById('ce2-thumb-url');
                    if (urlInput) urlInput.value = json.data.url;
                    if (img) img.src = json.data.url;
                    const dlLink = dlWrap.querySelector('a');
                    if (dlLink) dlLink.href = json.data.url;
                    Toast.success('Neues 3D-Cover generiert!');
                } else {
                    Toast.error(json.message || 'Cover-Generierung fehlgeschlagen');
                }
            } catch (e) { Toast.error('Fehler: ' + e.message); }
            btn.disabled = false;
            btn.innerHTML = '🎨 Neues 3D-Cover generieren';
        });
    }

    /** FIX 2: Beim Klick auf Lektionen-Tab Module aus API nachladen falls leer */
    function fixLektionenTab(courseId) {
        const tabs = document.getElementById('ce2-tabs');
        if (!tabs) return;

        tabs.addEventListener('click', async (e) => {
            const btn = e.target.closest('[data-tab="modules"]');
            if (!btn) return;

            const state = window._ce2State;
            if (!state) return;

            // Pruefen ob Module leer oder alle ohne Lektionen
            const totalLessons = state.modules.reduce((s, m) => s + (m.lessons || []).length, 0);
            if (totalLessons > 0) return; // Alles OK

            // Module per API nachladen
            try {
                const token = localStorage.getItem('gl_token');
                const resp = await fetch(`/api/v1/admin/courses/${courseId}`, {
                    headers: { 'Authorization': 'Bearer ' + token }
                });
                const json = await resp.json();
                const data = json.data || json;
                const apiModules = data.modules || [];

                if (apiModules.length > 0) {
                    const hasLessons = apiModules.some(m => (m.lessons || []).length > 0);
                    if (hasLessons) {
                        state.modules = apiModules.map(m => ({
                            id: m.id || null,
                            title: m.title,
                            description: m.description || '',
                            sort_order: m.sort_order || 0,
                            drip_type: m.drip_type || 'immediate',
                            drip_days: m.drip_days || 0,
                            lessons: (m.lessons || []).map(l => ({
                                id: l.id || null,
                                title: l.title,
                                video_url: l.video_url || '',
                                is_free_preview: !!l.is_free_preview,
                                summary: l.summary || '',
                                transcript: l.transcript || '',
                                drip_days: l.drip_days || 0
                            }))
                        }));
                        // Tab-Content sofort neu rendern — kleiner Delay fuer Tab-Switch
                        setTimeout(() => {
                            const tc = document.getElementById('ce2-tab-content');
                            if (tc) {
                                const newTotal = state.modules.reduce((s, m) => s + m.lessons.length, 0);
                                Toast.success(`${newTotal} Lektionen geladen`);
                            }
                            patchTabCounts();
                        }, 100);
                    }
                }
            } catch (e) {
                console.warn('Module reload failed:', e);
            }
        });
    }

    /** Tab-Counts dynamisch aktualisieren */
    function patchTabCounts() {
        const state = window._ce2State;
        if (!state) return;
        const total = state.modules.reduce((s, m) => s + (m.lessons || []).length, 0);
        const modTab = document.querySelector('#ce2-tabs [data-tab="modules"]');
        if (modTab) {
            const countBadge = modTab.querySelector('.tab-count');
            if (countBadge) {
                countBadge.textContent = total;
            } else {
                modTab.innerHTML = modTab.innerHTML.replace(/\d+\s*$/, '').trim();
                const badge = document.createElement('span');
                badge.className = 'tab-count';
                badge.style.cssText = 'background:var(--primary);color:#fff;font-size:11px;padding:1px 7px;border-radius:10px;margin-left:6px;';
                badge.textContent = total;
                modTab.appendChild(badge);
            }
        }
    }
})();
