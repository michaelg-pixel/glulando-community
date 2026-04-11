/**
 * admin-course-editor-cover-modules-patch.js v2.0
 * v2.0: Module werden SOFORT beim Oeffnen geladen (nicht erst bei Tab-Klick)
 *       + Retry-Logik fuer async Timing des v2-Editors
 * v1.0: Cover-Download + Lektionen-Tab Fix
 * Laedt NACH admin-course-editor-v2.js + admin-course-editor-enhance.js
 */
(function () {
    const _origOpen = window.openCourseEditor;
    if (!_origOpen) return;

    window.openCourseEditor = function (courseId, courseData, onSave) {
        _origOpen(courseId, courseData, onSave);
        if (!courseId) return;
        // Retry: Modal braucht Zeit wegen async fetch in v2
        waitForModal(courseId, 0);
    };

    function waitForModal(courseId, attempt) {
        if (attempt > 20) return; // max 4s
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

    /** Module sofort laden falls state leer */
    async function ensureModulesLoaded(courseId) {
        const state = window._ce2State;
        if (!state) return;
        const totalLessons = state.modules.reduce((s, m) => s + (m.lessons || []).length, 0);
        if (totalLessons > 0) { patchTabCounts(); return; }
        // Leer — aus API nachladen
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
                patchTabCounts();
                // Falls Modules-Tab gerade aktiv ist, neu rendern
                const activeTab = document.querySelector('#ce2-tabs .tab.active');
                if (activeTab && activeTab.dataset.tab === 'modules') {
                    activeTab.click();
                }
            }
        } catch (e) {
            console.warn('Module reload failed:', e);
        }
    }

    /** 3D-Cover Download im Info-Tab */
    function injectCoverDownload(courseId) {
        const thumbPreview = document.getElementById('ce2-thumb-preview');
        if (!thumbPreview || thumbPreview.querySelector('.ce2-cover-dl')) return;
        const state = window._ce2State;
        const thumbUrl = state?.thumbnail_url || '';
        if (!thumbUrl) return;
        const dlWrap = document.createElement('div');
        dlWrap.className = 'ce2-cover-dl';
        dlWrap.style.cssText = 'margin-top:10px;display:flex;gap:8px;align-items:center;flex-wrap:wrap;';
        const img = thumbPreview.querySelector('img');
        if (img) { img.style.maxHeight = '140px'; img.style.borderRadius = '10px'; img.style.boxShadow = '0 4px 16px rgba(0,0,0,.15)'; }
        dlWrap.innerHTML = `
            <a href="${H.esc(thumbUrl)}" download="kurs-cover-${courseId}.png"
               class="btn btn-secondary btn-sm" style="text-decoration:none;display:inline-flex;align-items:center;gap:4px;">
                \uD83D\uDCE5 Cover herunterladen
            </a>
            <button class="btn btn-sm ce2-cover-regen" style="background:linear-gradient(135deg,#8b5cf6,#3b82f6);color:#fff;border:none;display:inline-flex;align-items:center;gap:4px;">
                \uD83C\uDFA8 Neues 3D-Cover generieren
            </button>`;
        thumbPreview.appendChild(dlWrap);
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
            btn.innerHTML = '\uD83C\uDFA8 Neues 3D-Cover generieren';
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
                const badge = document.createElement('span');
                badge.className = 'tab-count';
                badge.style.cssText = 'background:var(--primary);color:#fff;font-size:11px;padding:1px 7px;border-radius:10px;margin-left:6px;';
                badge.textContent = total;
                modTab.appendChild(badge);
            }
        }
    }
})();
