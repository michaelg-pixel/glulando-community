/**
 * admin-course-editor-enhance.js v1.2
 * v1.2: Drip-Patch entfernt — nativ in Editor v2.0
 *       Nur noch: Video-Upload + Vorschau + Mobile-UX
 * v1.1: Auto-Transkription nach Upload
 * v1.0: Video-Upload, Drip Content, Vorschau
 * Laedt NACH admin-course-editor-v2.js
 */
(function() {
    const _origOpen = window.openCourseEditor;
    if (!_origOpen) return;

    window.openCourseEditor = function(courseId, courseData, onSave) {
        _origOpen(courseId, courseData, onSave);
        setTimeout(() => patchModuleTab(), 200);
        setTimeout(() => patchFooter(courseId), 250);

        const observer = new MutationObserver(() => {
            const modList = document.getElementById('ce2-mod-list');
            if (modList && !modList.dataset.enhanced) patchModuleTab();
        });
        const tc = document.getElementById('ce2-tab-content');
        if (tc) observer.observe(tc, { childList: true, subtree: false });
    };

    /** Vorschau-Button in Footer einfuegen */
    function patchFooter(courseId) {
        const saveBtn = document.getElementById('ce2-save');
        if (!saveBtn) return;
        const footer = saveBtn.closest('.flex');
        if (!footer || footer.querySelector('#ce2-preview-btn')) return;

        const previewBtn = document.createElement('button');
        previewBtn.id = 'ce2-preview-btn';
        previewBtn.className = 'btn btn-secondary';
        previewBtn.innerHTML = '👁 Vorschau';
        previewBtn.addEventListener('click', () => showPreview());
        footer.querySelector('.flex.gap-2')?.prepend(previewBtn);
    }

    /** Kurs-Vorschau als Modal */
    function showPreview() {
        const s = window._ce2State;
        if (!s) return;
        const totalLessons = s.modules.reduce((n, m) => n + m.lessons.length, 0);
        const dripInfo = m => {
            if (!m.drip_type || m.drip_type === 'immediate') return '';
            const label = m.drip_type === 'days_after_enrollment' ? 'nach Anmeldung' : 'nach vorigem Modul';
            return `<span style="font-size:11px;color:#f59e0b;margin-left:6px;">🔒 ${m.drip_days} Tage ${label}</span>`;
        };

        const overlay = document.createElement('div');
        overlay.className = 'modal-overlay';
        overlay.style.zIndex = '1020';
        overlay.innerHTML = `
        <div class="modal" style="max-width:600px;max-height:85vh;overflow-y:auto;">
            <div class="modal-header">
                <h3>👁 Kurs-Vorschau</h3>
                <button class="btn btn-ghost btn-sm modal-close">✕</button>
            </div>
            <div class="modal-body" style="padding:0;">
                <div style="background:linear-gradient(135deg,#8b5cf6,#3b82f6);padding:24px 20px;color:#fff;">
                    ${s.thumbnail_url ? `<img src="${H.esc(s.thumbnail_url)}" style="width:100%;max-height:160px;object-fit:cover;border-radius:10px;margin-bottom:12px;">` : ''}
                    <div style="font-size:20px;font-weight:700;">${H.esc(s.title || 'Ohne Titel')}</div>
                    ${s.description ? `<div style="font-size:13px;opacity:.85;margin-top:6px;">${H.esc(s.description)}</div>` : ''}
                    <div style="display:flex;gap:12px;margin-top:12px;font-size:12px;opacity:.8;">
                        <span>📦 ${s.modules.length} Module</span>
                        <span>🎬 ${totalLessons} Lektionen</span>
                        ${s.price ? `<span>💰 ${s.price} €</span>` : '<span>🆓 Kostenlos</span>'}
                        ${s.gamification_points ? `<span>🏆 ${s.gamification_points} Punkte</span>` : ''}
                    </div>
                </div>
                <div style="padding:16px 20px;">
                    ${s.modules.map((m, mi) => `
                        <div style="margin-bottom:16px;">
                            <div style="font-weight:700;font-size:14px;color:var(--text);margin-bottom:6px;">
                                <span style="color:#8b5cf6;">M${mi+1}</span> ${H.esc(m.title)}
                                ${dripInfo(m)}
                            </div>
                            ${m.lessons.map((l, li) => `
                                <div style="display:flex;align-items:center;gap:8px;padding:8px 12px;margin-bottom:4px;background:var(--bg-input);border-radius:8px;font-size:13px;">
                                    <span style="color:var(--text-secondary);min-width:20px;">${li+1}.</span>
                                    <span style="flex:1;color:var(--text);">${H.esc(l.title)}</span>
                                    ${l.is_free_preview ? '<span style="font-size:10px;background:#10b98122;color:#10b981;padding:2px 6px;border-radius:4px;">Gratis</span>' : ''}
                                    ${l.video_url ? '<span style="font-size:12px;">🎬</span>' : '<span style="font-size:12px;opacity:.4;">—</span>'}
                                    ${l.transcript ? '<span style="font-size:12px;" title="Transkript vorhanden">📝</span>' : ''}
                                </div>
                            `).join('')}
                            ${!m.lessons.length ? '<div style="font-size:12px;color:var(--text-secondary);padding:8px 12px;">Noch keine Lektionen</div>' : ''}
                        </div>
                    `).join('')}
                    ${s.payment_provider !== 'none' ? `
                    <div style="margin-top:12px;padding:12px;background:var(--bg-secondary);border-radius:10px;border:1px solid var(--border);">
                        <div style="font-size:12px;font-weight:600;color:var(--text);">💳 Zahlung</div>
                        <div style="font-size:12px;color:var(--text-secondary);margin-top:4px;">
                            ${s.payment_provider === 'stripe' ? '💳 Stripe' : '🛒 Digistore24'}
                            ${s.price ? ` · ${s.price} €` : ''}
                        </div>
                    </div>` : ''}
                </div>
            </div>
            <div class="modal-footer"><button class="btn btn-secondary modal-close">Schliessen</button></div>
        </div>`;
        document.body.appendChild(overlay);
        const close = () => overlay.remove();
        overlay.querySelectorAll('.modal-close').forEach(b => b.addEventListener('click', close));
        overlay.addEventListener('click', e => { if (e.target === overlay) close(); });
    }

    function patchModuleTab() {
        const modList = document.getElementById('ce2-mod-list');
        if (!modList) return;
        modList.dataset.enhanced = '1';
        const state = window._ce2State;
        if (!state) return;

        // Upload-Buttons pro Lektion
        modList.querySelectorAll('[data-field="les-url"]').forEach(inp => {
            if (inp.parentNode.querySelector('.les-upload-btn')) return;
            const btn = document.createElement('label');
            btn.className = 'btn btn-secondary btn-sm les-upload-btn';
            btn.style.cssText = 'cursor:pointer;white-space:nowrap;padding:6px 10px;font-size:12px;flex-shrink:0;';
            btn.innerHTML = '📁 Upload<input type="file" accept="video/*" style="display:none;">';
            btn.querySelector('input').addEventListener('change', async (e) => {
                const file = e.target.files[0];
                if (!file) return;
                await uploadVideo(file, inp, parseInt(inp.dataset.mi), parseInt(inp.dataset.li), state);
            });
            inp.insertAdjacentElement('afterend', btn);
        });

        // Mobile
        modList.querySelectorAll('[data-field="les-url"]').forEach(inp => inp.style.minWidth = '80px');
        modList.querySelectorAll('[data-field="les-title"]').forEach(inp => inp.style.minWidth = '80px');
    }

    async function uploadVideo(file, urlInput, mi, li, state) {
        if (file.size > 500 * 1024 * 1024) { Toast.error('Max. 500 MB pro Video.'); return; }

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
                urlInput.dispatchEvent(new Event('input', { bubbles: true }));
                urlInput.dispatchEvent(new Event('blur', { bubbles: true }));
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
