/**
 * superadmin-tutorial-videos-upload-patch.js — v1.0
 * Erweitert das Tutorial-Video-Modal um einen Bunny-Direkt-Upload.
 * Laedt NACH superadmin-tutorial-videos.js, monkey-patched das Modal per MutationObserver.
 * Upload geht an POST /api/v1/superadmin/tutorial-videos/upload (Platform-Bunny, webapp_id=1).
 */
(function () {
    'use strict';

    const MODAL_ID   = 'tv-modal';
    const URL_INPUT  = 'tv-url';
    const TITLE_INPT = 'tv-title';
    const TYPE_BUNNY = 'tv-type-bunny';
    const INJ_FLAG   = 'data-upload-injected';

    function injectUploadUI(modal) {
        if (modal.getAttribute(INJ_FLAG)) return;
        modal.setAttribute(INJ_FLAG, '1');

        const urlInput = modal.querySelector('#' + URL_INPUT);
        if (!urlInput) return;
        const urlGroup = urlInput.closest('.form-group');
        if (!urlGroup) return;

        const box = document.createElement('div');
        box.id = 'tv-upload-box';
        box.style.cssText = `
            margin-top:10px;padding:12px;border:2px dashed var(--border,#E5E7EB);
            border-radius:10px;background:rgba(30,64,175,0.04);
            display:none;flex-direction:column;gap:8px;
        `;
        box.innerHTML = `
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                <span style="font-size:13px;font-weight:600;color:#1E40AF;">🐰 Oder direkt hochladen:</span>
                <span style="font-size:11px;color:var(--text-muted,#6B7280);">MP4/WebM/MOV · max 500 MB</span>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                <input type="file" id="tv-upload-file" accept="video/mp4,video/webm,video/quicktime,video/x-msvideo,video/x-matroska,.mp4,.webm,.mov,.avi,.mkv" style="flex:1;min-width:180px;font-size:13px;">
                <button type="button" class="btn btn-primary btn-sm" id="tv-upload-btn" style="white-space:nowrap;">⬆ Zu Bunny hochladen</button>
            </div>
            <div id="tv-upload-progress" style="display:none;font-size:12px;color:#1E40AF;">
                <div style="height:6px;background:#E5E7EB;border-radius:3px;overflow:hidden;margin-bottom:4px;">
                    <div id="tv-upload-bar" style="height:100%;width:0%;background:linear-gradient(90deg,#1E40AF,#3B82F6);transition:width 0.2s;"></div>
                </div>
                <span id="tv-upload-txt">Wird hochgeladen...</span>
            </div>
        `;
        urlGroup.appendChild(box);

        function toggleBoxVisibility() {
            const bunny = modal.querySelector('#' + TYPE_BUNNY);
            box.style.display = bunny?.checked ? 'flex' : 'none';
        }

        modal.querySelectorAll('input[name="tv-type"]').forEach(r => {
            r.addEventListener('change', toggleBoxVisibility);
        });
        toggleBoxVisibility();

        // Upload-Handler
        modal.querySelector('#tv-upload-btn').addEventListener('click', async () => {
            const fileInput = modal.querySelector('#tv-upload-file');
            const file = fileInput?.files?.[0];
            if (!file) { Toast.error('Bitte eine Video-Datei auswählen'); return; }
            if (file.size > 500 * 1024 * 1024) { Toast.error('Max 500 MB'); return; }

            const btn     = modal.querySelector('#tv-upload-btn');
            const prog    = modal.querySelector('#tv-upload-progress');
            const bar     = modal.querySelector('#tv-upload-bar');
            const txt     = modal.querySelector('#tv-upload-txt');
            const titleEl = modal.querySelector('#' + TITLE_INPT);
            const urlEl   = modal.querySelector('#' + URL_INPUT);

            btn.disabled = true; btn.textContent = 'Lade hoch...';
            prog.style.display = 'block';
            bar.style.width = '0%';
            txt.textContent = 'Upload startet...';

            try {
                const fd = new FormData();
                fd.append('file', file);

                // XHR fuer Progress-Events (fetch hat keinen native upload-progress)
                const result = await new Promise((resolve, reject) => {
                    const xhr = new XMLHttpRequest();
                    xhr.open('POST', API.base + '/superadmin/tutorial-videos/upload');
                    const tok = (typeof State !== 'undefined' && State.token) ? State.token : null;
                    if (tok) xhr.setRequestHeader('Authorization', 'Bearer ' + tok);
                    xhr.withCredentials = true;

                    xhr.upload.addEventListener('progress', (e) => {
                        if (!e.lengthComputable) return;
                        const pct = Math.round((e.loaded / e.total) * 100);
                        bar.style.width = pct + '%';
                        txt.textContent = `Upload: ${pct}% (${(e.loaded/1024/1024).toFixed(1)} / ${(e.total/1024/1024).toFixed(1)} MB)`;
                    });
                    xhr.addEventListener('load', () => {
                        try {
                            const d = JSON.parse(xhr.responseText || '{}');
                            if (xhr.status >= 200 && xhr.status < 300) resolve(d);
                            else reject(new Error(d?.message || d?.error || `HTTP ${xhr.status}`));
                        } catch (e) { reject(e); }
                    });
                    xhr.addEventListener('error', () => reject(new Error('Netzwerk-Fehler')));
                    xhr.send(fd);
                });

                const data = result?.data || result;
                if (!data?.embed_url) throw new Error('Keine Embed-URL zurueckgegeben');

                // URL-Feld + Titel automatisch befuellen
                urlEl.value = data.embed_url;
                if (titleEl && !titleEl.value && data.title) titleEl.value = data.title;

                txt.textContent = '✓ Upload erfolgreich — Video wird verarbeitet (1-3 Min)';
                bar.style.background = '#10B981';
                Toast.success('Video hochgeladen! Jetzt speichern.');
                fileInput.value = '';
            } catch (err) {
                txt.textContent = '✗ ' + (err.message || 'Upload fehlgeschlagen');
                bar.style.background = '#EF4444';
                Toast.error(err.message || 'Upload fehlgeschlagen');
            } finally {
                btn.disabled = false;
                btn.textContent = '⬆ Zu Bunny hochladen';
                setTimeout(() => {
                    if (prog) prog.style.display = 'none';
                    bar.style.width = '0%';
                    bar.style.background = 'linear-gradient(90deg,#1E40AF,#3B82F6)';
                }, 6000);
            }
        });
    }

    // MutationObserver: erkennt wenn das Modal ins DOM kommt
    const obs = new MutationObserver(() => {
        const modal = document.getElementById(MODAL_ID);
        if (modal) injectUploadUI(modal);
    });
    obs.observe(document.body, { childList: true, subtree: true });

    // Initial-Check (falls Modal schon existiert)
    const existing = document.getElementById(MODAL_ID);
    if (existing) injectUploadUI(existing);
})();
