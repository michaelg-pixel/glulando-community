/**
 * admin-gc-media-delete.js v1.3
 *
 * v1.3: + URL-Embed Tab für Promo-Video (Vimeo / YouTube / Bunny / MP4-Link)
 *        — schreibt direkt in gc-evergreen-video-url Hidden-Input
 * v1.2: HOTFIX — Polling-basiertes Hook-Install (Original-Funktionen werden erst zur Page-Render-Zeit
 *       definiert, nicht beim Script-Load) + korrigiert showEditForm-Hook (war fälschlich editRoom)
 * v1.1: + "Beitreten"-Button für Admin auf LIVE-Räumen
 * v1.0: Bild + Video Upload + Lösch-Button für ended Räume
 */

(function() {

    function escH(s) {
        return s ? String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;') : '';
    }

    // Detect: ist URL Vimeo / YouTube / externe Embed-Source (kein lokaler Upload)?
    function isEmbedUrl(url) {
        if (!url) return false;
        return /^https?:\/\//.test(url) && (
            /vimeo\.com|youtube\.com|youtu\.be|bunnycdn|b-cdn\.net|mediadelivery\.net/i.test(url)
            || (!url.includes('/uploads/') && /^https?:\/\//.test(url))
        );
    }

    // ═══ Upload ═══
    async function uploadFile(file, kind) {
        if (kind === 'image' && file.size > 5 * 1024 * 1024) { Toast.error('Max 5 MB für Bilder'); return null; }
        if (kind === 'video' && file.size > 50 * 1024 * 1024) { Toast.error('Max 50 MB für Videos'); return null; }

        const fd = new FormData();
        fd.append('file', file);
        fd.append('purpose', 'coaching');
        const endpoint = kind === 'image' ? '/upload/image' : '/upload/media';
        try {
            const res = await fetch(API.base + endpoint, {
                method: 'POST',
                headers: { 'Authorization': 'Bearer ' + State.token },
                credentials: 'include',
                body: fd
            });
            const data = await res.json();
            if (!res.ok) throw new Error(data.message || 'Upload fehlgeschlagen');
            return data.data?.url || data.url || null;
        } catch (e) { Toast.error(e.message || 'Upload-Fehler'); return null; }
    }

    // ═══ Media-Felder ins offene Modal injizieren ═══
    function injectMediaFields(currentRoom) {
        const body = document.querySelector('#gc-modal .modal-body, .modal-body');
        if (!body || body.querySelector('#gc-media-section')) return;

        const thumb = currentRoom?.thumbnail_url || '';
        const video = currentRoom?.evergreen_video_url || '';
        const initialMode = isEmbedUrl(video) ? 'url' : 'upload';

        const html = `
        <div id="gc-media-section" style="margin-top:16px">
            <hr style="margin:12px 0;border-color:var(--border,#E5E7EB)">
            <h3 style="margin-bottom:8px">🖼️ Cover-Medien</h3>
            <p class="text-sm text-muted mb-3">Bild + optional kurzes Video (Datei oder Link). Erscheint im Community-Post.</p>
            <div class="gc-media-grid" style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
                <div>
                    <label class="text-sm font-semibold" style="display:block;margin-bottom:6px">Cover-Bild</label>
                    <div id="gc-thumb-preview" style="width:100%;aspect-ratio:16/9;background:var(--bg-secondary,#F3F4F6);border:1.5px dashed var(--border,#D1D5DB);border-radius:10px;display:flex;align-items:center;justify-content:center;overflow:hidden;cursor:pointer;position:relative">
                        ${thumb ? `<img src="${escH(thumb)}" style="width:100%;height:100%;object-fit:cover">` : '<span class="text-sm text-muted">Bild auswählen</span>'}
                    </div>
                    <input type="hidden" id="gc-thumbnail-url" value="${escH(thumb)}">
                    <input type="file" id="gc-thumb-file" accept="image/*" style="display:none">
                    ${thumb ? '<button type="button" class="btn btn-ghost btn-sm" id="gc-thumb-remove" style="margin-top:6px;font-size:12px">✕ entfernen</button>' : ''}
                </div>
                <div>
                    <label class="text-sm font-semibold" style="display:block;margin-bottom:6px">Promo-Video <span class="text-muted">(optional)</span></label>

                    <div id="gc-vid-tabs" style="display:flex;gap:4px;margin-bottom:6px;font-size:12px">
                        <button type="button" data-vmode="upload" class="gc-vmode-btn" style="flex:1;padding:6px 8px;border:1px solid var(--border,#E5E7EB);background:${initialMode==='upload'?'var(--primary,#6366F1)':'transparent'};color:${initialMode==='upload'?'#fff':'inherit'};border-radius:6px;cursor:pointer">📁 Datei</button>
                        <button type="button" data-vmode="url" class="gc-vmode-btn" style="flex:1;padding:6px 8px;border:1px solid var(--border,#E5E7EB);background:${initialMode==='url'?'var(--primary,#6366F1)':'transparent'};color:${initialMode==='url'?'#fff':'inherit'};border-radius:6px;cursor:pointer">🔗 URL</button>
                    </div>

                    <div id="gc-vid-upload-pane" style="${initialMode==='url'?'display:none':''}">
                        <div id="gc-video-preview" style="width:100%;aspect-ratio:16/9;background:var(--bg-secondary,#F3F4F6);border:1.5px dashed var(--border,#D1D5DB);border-radius:10px;display:flex;align-items:center;justify-content:center;overflow:hidden;cursor:pointer;position:relative">
                            ${video && initialMode==='upload' ? `<video src="${escH(video)}" style="width:100%;height:100%;object-fit:cover" muted></video>` : '<span class="text-sm text-muted">Video auswählen</span>'}
                        </div>
                        <input type="file" id="gc-video-file" accept="video/*" style="display:none">
                    </div>

                    <div id="gc-vid-url-pane" style="${initialMode==='upload'?'display:none':''}">
                        <input type="url" id="gc-video-url-input" class="form-input" placeholder="https://vimeo.com/… oder youtu.be/… oder bunny.net/…" value="${initialMode==='url'?escH(video):''}" style="font-size:13px;padding:8px 10px">
                        <small class="text-muted" style="display:block;margin-top:4px;font-size:11px">Vimeo · YouTube · Bunny · MP4-Link</small>
                    </div>

                    <input type="hidden" id="gc-evergreen-video-url" value="${escH(video)}">
                    ${video ? '<button type="button" class="btn btn-ghost btn-sm" id="gc-video-remove" style="margin-top:6px;font-size:12px">✕ entfernen</button>' : ''}
                </div>
            </div>
            <style>@media(max-width:480px){#gc-media-section .gc-media-grid{grid-template-columns:1fr !important}}</style>
        </div>`;

        const firstHr = body.querySelector('hr');
        if (firstHr) firstHr.insertAdjacentHTML('beforebegin', html);
        else body.insertAdjacentHTML('beforeend', html);

        bindMediaHandlers();
    }

    function bindMediaHandlers() {
        // ─── Cover-Bild ───
        const thumbBox = document.getElementById('gc-thumb-preview');
        const thumbInp = document.getElementById('gc-thumb-file');
        const thumbUrl = document.getElementById('gc-thumbnail-url');
        const thumbRm  = document.getElementById('gc-thumb-remove');

        if (thumbBox && thumbInp) {
            thumbBox.onclick = () => thumbInp.click();
            thumbInp.onchange = async (e) => {
                const f = e.target.files[0]; if (!f) return;
                thumbBox.innerHTML = '<div class="spinner"></div>';
                const url = await uploadFile(f, 'image');
                if (url) { thumbUrl.value = url; thumbBox.innerHTML = `<img src="${escH(url)}" style="width:100%;height:100%;object-fit:cover">`; Toast.success('Bild hochgeladen'); }
                else thumbBox.innerHTML = '<span class="text-sm text-muted">Bild auswählen</span>';
            };
        }
        if (thumbRm) thumbRm.onclick = () => { thumbUrl.value = ''; thumbBox.innerHTML = '<span class="text-sm text-muted">Bild auswählen</span>'; thumbRm.remove(); };

        // ─── Video Tabs ───
        const tabBtns = document.querySelectorAll('.gc-vmode-btn');
        const upPane = document.getElementById('gc-vid-upload-pane');
        const urlPane = document.getElementById('gc-vid-url-pane');
        tabBtns.forEach(b => {
            b.onclick = () => {
                const mode = b.dataset.vmode;
                tabBtns.forEach(x => {
                    const active = x.dataset.vmode === mode;
                    x.style.background = active ? 'var(--primary,#6366F1)' : 'transparent';
                    x.style.color = active ? '#fff' : '';
                });
                if (upPane) upPane.style.display = mode === 'upload' ? '' : 'none';
                if (urlPane) urlPane.style.display = mode === 'url' ? '' : 'none';
            };
        });

        // ─── Video Upload ───
        const vidBox = document.getElementById('gc-video-preview');
        const vidInp = document.getElementById('gc-video-file');
        const vidUrl = document.getElementById('gc-evergreen-video-url');
        const vidRm  = document.getElementById('gc-video-remove');
        const urlInp = document.getElementById('gc-video-url-input');

        if (vidBox && vidInp) {
            vidBox.onclick = () => vidInp.click();
            vidInp.onchange = async (e) => {
                const f = e.target.files[0]; if (!f) return;
                vidBox.innerHTML = '<div class="spinner"></div>';
                const url = await uploadFile(f, 'video');
                if (url) { vidUrl.value = url; vidBox.innerHTML = `<video src="${escH(url)}" style="width:100%;height:100%;object-fit:cover" muted></video>`; Toast.success('Video hochgeladen'); }
                else vidBox.innerHTML = '<span class="text-sm text-muted">Video auswählen</span>';
            };
        }

        // ─── URL-Eingabe → Hidden-Input synchron halten ───
        if (urlInp && vidUrl) {
            urlInp.oninput = () => { vidUrl.value = urlInp.value.trim(); };
            urlInp.onblur = () => {
                const v = urlInp.value.trim();
                if (v && !/^https?:\/\//.test(v)) { Toast.error('Bitte vollständige URL (https://…)'); return; }
                vidUrl.value = v;
            };
        }

        if (vidRm) vidRm.onclick = () => {
            vidUrl.value = '';
            if (urlInp) urlInp.value = '';
            if (vidBox) vidBox.innerHTML = '<span class="text-sm text-muted">Video auswählen</span>';
            vidRm.remove();
        };
    }

    // ═══ Admin-Lösch- + Beitreten-Funktionen (global verfügbar) ═══
    window.deleteCoachingRoom = async function(roomId, title) {
        if (!confirm(`Raum "${title || '#' + roomId}" wirklich löschen?\n\nAlle Nachrichten, Teilnehmer und der Community-Post werden mit gelöscht.`)) return;
        try {
            await API.del('/admin/group-coaching/' + roomId);
            Toast.success('Raum gelöscht');
            if (typeof loadRooms === 'function') loadRooms();
            else location.reload();
        } catch (e) { Toast.error(e.message || 'Löschen fehlgeschlagen'); }
    };

    window.adminJoinRoom = function(roomId) { Router.navigate('/group-coaching/' + roomId); };

    // ═══ MutationObserver auf #gc-modal — injiziert Felder wenn Modal offen ist ═══
    function watchModal() {
        const modal = document.getElementById('gc-modal');
        if (!modal) return;
        if (modal._gcMediaWatched) return;
        modal._gcMediaWatched = true;

        const mo = new MutationObserver(() => {
            const open = modal.className.includes('modal-backdrop') && !modal.className.includes('hidden');
            if (!open) return;
            if (!modal.querySelector('#gc-title')) return;
            if (modal.querySelector('#gc-media-section')) return;

            const saveBtn = modal.querySelector('.modal-footer button.btn-primary');
            const onclick = saveBtn?.getAttribute('onclick') || '';
            const m = onclick.match(/saveRoom\((\d+)\)/);
            const roomId = m ? parseInt(m[1]) : null;

            if (roomId) {
                API.get('/admin/group-coaching').then(list => {
                    const r = (list?.rooms || []).find(x => x.id === roomId);
                    injectMediaFields(r);
                }).catch(() => injectMediaFields(null));
            } else {
                injectMediaFields(null);
            }
        });
        mo.observe(modal, { attributes: true, attributeFilter: ['class'], childList: true, subtree: true });
    }

    // ═══ saveRoom-Hook via Click-Interception auf Speichern-Button ═══
    function watchSaveButton() {
        document.body.addEventListener('click', async function(e) {
            const btn = e.target.closest('#gc-modal .modal-footer button.btn-primary');
            if (!btn) return;
            const tu = document.getElementById('gc-thumbnail-url')?.value || null;
            const vu = document.getElementById('gc-evergreen-video-url')?.value || null;
            if (!tu && !vu) return;

            const onclick = btn.getAttribute('onclick') || '';
            const m = onclick.match(/saveRoom\((\d+|null)\)/);
            const existingId = m && m[1] !== 'null' ? parseInt(m[1]) : null;
            const titleVal = document.getElementById('gc-title')?.value?.trim();

            setTimeout(async () => {
                try {
                    let targetId = existingId;
                    if (!targetId && titleVal) {
                        const list = await API.get('/admin/group-coaching');
                        const newest = list?.rooms?.[0];
                        if (newest && newest.title === titleVal) targetId = newest.id;
                    }
                    if (targetId) {
                        await API.patch('/admin/group-coaching/' + targetId, {
                            thumbnail_url: tu,
                            evergreen_video_url: vu,
                            evergreen_enabled: vu ? 1 : 0
                        });
                        if (typeof loadRooms === 'function') loadRooms();
                    }
                } catch (err) {}
            }, 800);
        }, true);
    }

    // ═══ Admin-Buttons (Beitreten + Löschen) injizieren ═══
    function injectAdminButtons() {
        document.querySelectorAll('button').forEach(b => {
            if (b.dataset.gcAdminInjected) return;
            const txt = (b.textContent || '').trim();
            if (txt !== 'Moderieren') return;
            const onclick = b.getAttribute('onclick') || '';
            const m = onclick.match(/openModeration\((\d+)\)/);
            if (!m) return;
            const roomId = m[1];

            const joinBtn = document.createElement('button');
            joinBtn.className = b.className;
            joinBtn.style.cssText = 'background:linear-gradient(135deg,#10B981,#059669);color:#fff;border:0;padding:6px 12px;border-radius:8px;font-size:13px;cursor:pointer;margin-right:6px';
            joinBtn.innerHTML = '🚪 Beitreten';
            joinBtn.onclick = (e) => { e.preventDefault(); e.stopPropagation(); adminJoinRoom(roomId); };
            b.parentNode.insertBefore(joinBtn, b);
            b.dataset.gcAdminInjected = '1';
        });

        document.querySelectorAll('button').forEach(b => {
            const txt = (b.textContent || '').trim();
            if (txt !== 'Archivieren') return;
            if (b.dataset.gcDelInjected) return;
            const onclick = b.getAttribute('onclick') || '';
            const m = onclick.match(/setRoomStatus\((\d+),/);
            if (!m) return;
            const roomId = m[1];

            const delBtn = document.createElement('button');
            delBtn.className = b.className;
            delBtn.style.cssText = 'color:#DC2626;border:1px solid #DC2626;background:transparent;padding:6px 12px;border-radius:8px;font-size:13px;cursor:pointer;margin-left:6px';
            delBtn.innerHTML = '🗑️ Löschen';
            delBtn.onclick = (e) => { e.preventDefault(); e.stopPropagation(); deleteCoachingRoom(roomId, ''); };
            b.parentNode.insertBefore(delBtn, b.nextSibling);
            b.dataset.gcDelInjected = '1';
        });
    }

    function setup() {
        watchModal();
        watchSaveButton();
        injectAdminButtons();
    }

    const bodyObs = new MutationObserver(() => {
        if (location.pathname.includes('/admin/group-coaching')) {
            watchModal();
            injectAdminButtons();
        }
    });
    if (document.body) bodyObs.observe(document.body, { childList: true, subtree: true });

    if (document.readyState !== 'loading') setTimeout(setup, 500);
    else document.addEventListener('DOMContentLoaded', () => setTimeout(setup, 500));

    if (typeof Router !== 'undefined' && Router.afterEach) {
        Router.afterEach(() => {
            if (location.pathname.includes('/admin/group-coaching')) {
                setTimeout(setup, 400);
            }
        });
    }

    console.log('[GC Media+Delete] v1.3 ready');

})();
