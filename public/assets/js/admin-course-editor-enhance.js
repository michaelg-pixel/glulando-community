/**
 * admin-course-editor-enhance.js v1.0
 * Erweitert den Kurs-Editor um:
 * - Video-Upload Button pro Lektion (Bunny/Local via /api/v1/admin/upload/media)
 * - Drip Content pro Modul (Freischaltung nach X Tagen)
 * - Bessere Mobile-UX
 * Laedt NACH admin-course-editor-v2.js
 */
(function() {
    const _origOpen = window.openCourseEditor;
    if (!_origOpen) return;

    window.openCourseEditor = function(courseId, courseData, onSave) {
        // Drip-Daten in courseData.modules injizieren falls vorhanden
        if (courseData?.modules) {
            courseData.modules.forEach(m => {
                m.drip_days = m.drip_days || 0;
                m.drip_type = m.drip_type || 'immediate';
            });
        }
        _origOpen(courseId, courseData, onSave);

        // Nach dem Rendern: Patch die Module-Ansicht
        setTimeout(() => patchModuleTab(), 200);

        // Auch bei Tab-Wechsel patchen
        const observer = new MutationObserver(() => {
            const modList = document.getElementById('ce2-mod-list');
            if (modList && !modList.dataset.enhanced) {
                patchModuleTab();
            }
        });
        const tc = document.getElementById('ce2-tab-content');
        if (tc) observer.observe(tc, { childList: true, subtree: false });
    };

    function patchModuleTab() {
        const modList = document.getElementById('ce2-mod-list');
        if (!modList) return;
        modList.dataset.enhanced = '1';

        const state = window._ce2State;
        if (!state) return;

        // 1) Upload-Buttons neben jede Video-URL einfuegen
        modList.querySelectorAll('[data-field="les-url"]').forEach(inp => {
            if (inp.parentNode.querySelector('.les-upload-btn')) return;
            const btn = document.createElement('label');
            btn.className = 'btn btn-secondary btn-sm les-upload-btn';
            btn.style.cssText = 'cursor:pointer;white-space:nowrap;padding:6px 10px;font-size:12px;flex-shrink:0;';
            btn.innerHTML = '📁 Upload<input type="file" accept="video/*" style="display:none;">';
            btn.querySelector('input').addEventListener('change', async (e) => {
                const file = e.target.files[0];
                if (!file) return;
                const mi = parseInt(inp.dataset.mi);
                const li = parseInt(inp.dataset.li);
                await uploadVideo(file, inp, mi, li, state);
            });
            inp.insertAdjacentElement('afterend', btn);
        });

        // 2) Drip-Content Zeile unter jeden Modul-Header
        modList.querySelectorAll('.card.mb-3').forEach((card, mi) => {
            if (card.querySelector('.drip-row')) return;
            const header = card.querySelector('[style*="background:var(--bg-secondary)"]');
            if (!header) return;

            const mod = state.modules[mi];
            if (!mod) return;
            mod.drip_days = mod.drip_days || 0;

            const row = document.createElement('div');
            row.className = 'drip-row';
            row.style.cssText = 'padding:8px 16px;background:var(--bg-secondary);border-bottom:1px solid var(--border);display:flex;align-items:center;gap:8px;flex-wrap:wrap;';
            row.innerHTML = `
                <span style="font-size:12px;color:var(--text-secondary);white-space:nowrap;">⏰ Freischaltung:</span>
                <select class="form-select drip-type-sel" data-mi="${mi}" style="width:auto;font-size:12px;padding:4px 8px;height:auto;">
                    <option value="immediate" ${mod.drip_type === 'immediate' ? 'selected' : ''}>Sofort</option>
                    <option value="days_after_enrollment" ${mod.drip_type === 'days_after_enrollment' ? 'selected' : ''}>Tage nach Anmeldung</option>
                    <option value="days_after_previous" ${mod.drip_type === 'days_after_previous' ? 'selected' : ''}>Tage nach vorigem Modul</option>
                </select>
                <div class="drip-days-wrap" style="display:${mod.drip_type === 'immediate' ? 'none' : 'flex'};align-items:center;gap:4px;">
                    <input class="form-input drip-days-inp" type="number" data-mi="${mi}" value="${mod.drip_days}" min="0" max="365" 
                        style="width:60px;font-size:12px;padding:4px 8px;height:auto;text-align:center;">
                    <span style="font-size:12px;color:var(--text-secondary);">Tage</span>
                </div>`;
            header.insertAdjacentElement('afterend', row);

            row.querySelector('.drip-type-sel').addEventListener('change', (e) => {
                mod.drip_type = e.target.value;
                const wrap = row.querySelector('.drip-days-wrap');
                wrap.style.display = e.target.value === 'immediate' ? 'none' : 'flex';
                if (e.target.value === 'immediate') mod.drip_days = 0;
            });
            row.querySelector('.drip-days-inp').addEventListener('input', (e) => {
                mod.drip_days = parseInt(e.target.value) || 0;
            });
        });

        // 3) Mobile-Optimierung: Video-URL Inputs responsive
        modList.querySelectorAll('[data-field="les-url"]').forEach(inp => {
            inp.style.minWidth = '80px';
        });
        modList.querySelectorAll('[data-field="les-title"]').forEach(inp => {
            inp.style.minWidth = '80px';
        });
    }

    async function uploadVideo(file, urlInput, mi, li, state) {
        if (file.size > 500 * 1024 * 1024) {
            Toast.error('Max. 500 MB pro Video.');
            return;
        }

        const btn = urlInput.parentNode.querySelector('.les-upload-btn');
        const origHtml = btn.innerHTML;
        btn.innerHTML = '<span class="spinner-sm"></span> Upload...';
        btn.style.pointerEvents = 'none';
        btn.style.opacity = '0.6';

        try {
            const token = localStorage.getItem('gl_token');
            const fd = new FormData();
            fd.append('file', file);
            fd.append('purpose', 'course_video');

            const resp = await fetch('/api/v1/admin/upload/media', {
                method: 'POST',
                headers: { 'Authorization': 'Bearer ' + token },
                body: fd
            });
            const json = await resp.json();

            if (json.success && json.data?.url) {
                urlInput.value = json.data.url;
                state.modules[mi].lessons[li].video_url = json.data.url;
                const storage = json.data.storage === 'bunny' ? '☁️ Bunny' : '💾 Lokal';
                const sizeMB = (json.data.size / 1024 / 1024).toFixed(1);
                Toast.success(`Video hochgeladen (${sizeMB} MB, ${storage})`);
            } else {
                Toast.error(json.message || 'Upload fehlgeschlagen');
            }
        } catch (e) {
            Toast.error('Upload-Fehler: ' + e.message);
        }

        btn.innerHTML = origHtml;
        btn.style.pointerEvents = '';
        btn.style.opacity = '';
    }
})();
