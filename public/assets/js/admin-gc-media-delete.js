/**
 * admin-gc-media-delete.js v1.0
 *
 * Erweitert das Group-Coaching-Modal um:
 *  - Bild-Upload (thumbnail_url) — Cover-Bild für den Raum
 *  - Video-Upload (evergreen_video_url) — kurzes Promo-/Evergreen-Video
 *  - Lösch-Button für ended/archived Räume
 *
 * Hängt sich an die Modal-Render-Pipeline von admin-group-coaching-v2.js.
 * Mobil-optimiert (single column unter 480px).
 */

(function() {

    // ═══ Hilfsfunktionen ═══
    function escH(s) {
        return s ? String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;') : '';
    }

    // ═══ Upload-Handler ═══
    async function uploadFile(file, kind /* 'image' | 'video' */) {
        if (kind === 'image' && file.size > 5 * 1024 * 1024) {
            Toast.error('Max 5 MB für Bilder');
            return null;
        }
        if (kind === 'video' && file.size > 50 * 1024 * 1024) {
            Toast.error('Max 50 MB für Videos — nutze ein kurzes Promo-Video');
            return null;
        }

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
        } catch (e) {
            Toast.error(e.message || 'Upload-Fehler');
            return null;
        }
    }

    // ═══ Media-Felder ins Modal injizieren ═══
    function injectMediaFields(currentRoom) {
        const body = document.querySelector('.modal-body');
        if (!body || body.querySelector('#gc-media-section')) return;

        const thumb = currentRoom?.thumbnail_url || '';
        const video = currentRoom?.evergreen_video_url || '';

        const html = `
        <div id="gc-media-section" style="margin-top:16px">
            <hr style="margin:12px 0;border-color:var(--border,#E5E7EB)">
            <h3 style="margin-bottom:8px">🖼️ Cover-Medien</h3>
            <p class="text-sm text-muted mb-3">Bild + optional kurzes Video (max. 50 MB) für den Raum-Banner.</p>
            
            <div class="gc-media-grid" style="display:grid;grid-template-columns:1fr 1fr;gap:12px">

                <div>
                    <label class="text-sm font-semibold" style="display:block;margin-bottom:6px">Cover-Bild</label>
                    <div id="gc-thumb-preview" style="width:100%;aspect-ratio:16/9;background:var(--bg-secondary,#F3F4F6);border:1.5px dashed var(--border,#D1D5DB);border-radius:10px;display:flex;align-items:center;justify-content:center;overflow:hidden;cursor:pointer;position:relative">
                        ${thumb ? `<img src="${escH(thumb)}" style="width:100%;height:100%;object-fit:cover">` : '<span class="text-sm text-muted">Bild auswählen</span>'}
                    </div>
                    <input type="hidden" id="gc-thumbnail-url" value="${escH(thumb)}">
                    <input type="file" id="gc-thumb-file" accept="image/*" style="display:none">
                    ${thumb ? '<button type="button" class="btn btn-ghost btn-sm" id="gc-thumb-remove" style="margin-top:6px;font-size:12px">✕ Bild entfernen</button>' : ''}
                </div>

                <div>
                    <label class="text-sm font-semibold" style="display:block;margin-bottom:6px">Promo-Video <span class="text-muted">(optional)</span></label>
                    <div id="gc-video-preview" style="width:100%;aspect-ratio:16/9;background:var(--bg-secondary,#F3F4F6);border:1.5px dashed var(--border,#D1D5DB);border-radius:10px;display:flex;align-items:center;justify-content:center;overflow:hidden;cursor:pointer;position:relative">
                        ${video ? `<video src="${escH(video)}" style="width:100%;height:100%;object-fit:cover" muted></video>` : '<span class="text-sm text-muted">Video auswählen</span>'}
                    </div>
                    <input type="hidden" id="gc-evergreen-video-url" value="${escH(video)}">
                    <input type="file" id="gc-video-file" accept="video/*" style="display:none">
                    ${video ? '<button type="button" class="btn btn-ghost btn-sm" id="gc-video-remove" style="margin-top:6px;font-size:12px">✕ Video entfernen</button>' : ''}
                </div>

            </div>

            <style>
                @media (max-width: 480px) {
                    #gc-media-section .gc-media-grid { grid-template-columns: 1fr !important; }
                }
            </style>
        </div>`;

        // Vor dem KI-Agent-Block einfügen (oder am Ende)
        const ki = body.querySelector('h3');
        const allHrs = body.querySelectorAll('hr');
        const target = allHrs.length > 0 ? allHrs[0] : ki;
        if (target) target.insertAdjacentHTML('beforebegin', html);
        else body.insertAdjacentHTML('beforeend', html);

        bindMediaHandlers();
    }

    function bindMediaHandlers() {
        // Thumbnail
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
                if (url) {
                    thumbUrl.value = url;
                    thumbBox.innerHTML = `<img src="${escH(url)}" style="width:100%;height:100%;object-fit:cover">`;
                    Toast.success('Bild hochgeladen');
                } else {
                    thumbBox.innerHTML = '<span class="text-sm text-muted">Bild auswählen</span>';
                }
            };
        }
        if (thumbRm) {
            thumbRm.onclick = () => {
                thumbUrl.value = '';
                thumbBox.innerHTML = '<span class="text-sm text-muted">Bild auswählen</span>';
                thumbRm.remove();
            };
        }

        // Video
        const vidBox = document.getElementById('gc-video-preview');
        const vidInp = document.getElementById('gc-video-file');
        const vidUrl = document.getElementById('gc-evergreen-video-url');
        const vidRm  = document.getElementById('gc-video-remove');

        if (vidBox && vidInp) {
            vidBox.onclick = () => vidInp.click();
            vidInp.onchange = async (e) => {
                const f = e.target.files[0]; if (!f) return;
                vidBox.innerHTML = '<div class="spinner"></div>';
                const url = await uploadFile(f, 'video');
                if (url) {
                    vidUrl.value = url;
                    vidBox.innerHTML = `<video src="${escH(url)}" style="width:100%;height:100%;object-fit:cover" muted></video>`;
                    Toast.success('Video hochgeladen');
                } else {
                    vidBox.innerHTML = '<span class="text-sm text-muted">Video auswählen</span>';
                }
            };
        }
        if (vidRm) {
            vidRm.onclick = () => {
                vidUrl.value = '';
                vidBox.innerHTML = '<span class="text-sm text-muted">Video auswählen</span>';
                vidRm.remove();
            };
        }
    }

    // ═══ saveRoom erweitern: Media-Felder mitsenden ═══
    const _origSaveRoom = window.saveRoom;
    if (typeof _origSaveRoom === 'function') {
        window.saveRoom = async function(existingId) {
            const tu = document.getElementById('gc-thumbnail-url')?.value || null;
            const vu = document.getElementById('gc-evergreen-video-url')?.value || null;

            // Hook: Wir warten bis _origSaveRoom payload aufbaut, fügen unsere Felder über patch ein.
            // Da _origSaveRoom selbst API-Aufruf macht, wrappen wir mit eigenem Update.
            const titleEl = document.getElementById('gc-title');
            if (!titleEl || !titleEl.value.trim()) { Toast.error('Titel ist erforderlich'); return; }

            // Original ausführen — danach erstellte/aktualisierte Räume bekommen Media via PATCH
            await _origSaveRoom(existingId);

            // Falls existingId → wir patchen die Media-Felder direkt (frischer fetch wäre overkill)
            // Falls neu erstellt: leider gibt _origSaveRoom keine ID zurück. Workaround:
            // Beim Bearbeiten: existingId vorhanden, wir machen extra PATCH
            if (existingId && (tu || vu)) {
                try {
                    await API.patch('/admin/group-coaching/' + existingId, {
                        thumbnail_url: tu,
                        evergreen_video_url: vu,
                        evergreen_enabled: vu ? 1 : 0
                    });
                } catch (e) { /* silent — Hauptdaten wurden schon gespeichert */ }
            } else if (!existingId && (tu || vu)) {
                // Neuer Raum: kurz das letzte Element der Liste als unseren neuen Raum holen
                try {
                    const list = await API.get('/admin/group-coaching');
                    const newest = list?.rooms?.[0];
                    if (newest && newest.id && newest.title === titleEl.value.trim()) {
                        await API.patch('/admin/group-coaching/' + newest.id, {
                            thumbnail_url: tu,
                            evergreen_video_url: vu,
                            evergreen_enabled: vu ? 1 : 0
                        });
                        if (typeof loadRooms === 'function') loadRooms();
                    }
                } catch (e) {}
            }
        };
    }

    // ═══ Modal-Open hooks: Media-Felder injizieren ═══
    const _origShowCreateForm = window.showCreateForm;
    if (typeof _origShowCreateForm === 'function') {
        window.showCreateForm = async function() {
            await _origShowCreateForm.apply(this, arguments);
            setTimeout(() => injectMediaFields(null), 80);
        };
    }

    const _origEditRoom = window.editRoom;
    if (typeof _origEditRoom === 'function') {
        window.editRoom = async function(roomId) {
            await _origEditRoom.apply(this, arguments);
            // editRoom lädt Raum-Daten, wir holen sie auch um Preview zu füllen
            try {
                const list = await API.get('/admin/group-coaching');
                const r = (list?.rooms || []).find(x => x.id == roomId);
                setTimeout(() => injectMediaFields(r), 80);
            } catch (e) {
                setTimeout(() => injectMediaFields(null), 80);
            }
        };
    }

    // ═══ DELETE-Funktion ═══
    window.deleteCoachingRoom = async function(roomId, title) {
        if (!confirm(`Raum "${title || '#' + roomId}" wirklich löschen?\n\nAlle Nachrichten, Teilnehmer und der Community-Post werden mit gelöscht.`)) return;
        try {
            await API.del('/admin/group-coaching/' + roomId);
            Toast.success('Raum gelöscht');
            if (typeof loadRooms === 'function') loadRooms();
            else location.reload();
        } catch (e) {
            Toast.error(e.message || 'Löschen fehlgeschlagen');
        }
    };

    // ═══ Lösch-Button bei ended/archived Räumen einblenden ═══
    function injectDeleteButtons() {
        // Suche Room-Cards in Listen — Pattern abhängig vom Page-HTML
        document.querySelectorAll('[data-gc-room-id]').forEach(card => {
            if (card.dataset.gcDeleteInjected) return;
            const status = card.dataset.gcStatus;
            if (status !== 'ended' && status !== 'archived' && status !== 'draft') return;

            const id = card.dataset.gcRoomId;
            const title = card.dataset.gcTitle || '';
            const actions = card.querySelector('.gc-room-actions, .actions, .card-footer');
            if (!actions) return;

            const btn = document.createElement('button');
            btn.className = 'btn btn-ghost btn-sm';
            btn.style.cssText = 'color:#DC2626;font-size:13px';
            btn.innerHTML = '🗑️ Löschen';
            btn.onclick = () => deleteCoachingRoom(id, title);
            actions.appendChild(btn);

            card.dataset.gcDeleteInjected = '1';
        });
    }

    // Fallback: Wenn der bestehende Code keine data-Attribute setzt, suchen wir Buttons mit "Archivieren"
    function injectFallbackDeleteButtons() {
        document.querySelectorAll('button').forEach(b => {
            const txt = (b.textContent || '').trim();
            if (txt !== 'Archivieren' && txt !== 'Beenden') return;
            if (b.dataset.gcDelInjected) return;

            // Finde Raum-ID aus onclick oder Parent
            let roomId = null;
            const onclick = b.getAttribute('onclick') || '';
            const m = onclick.match(/(\d+)/);
            if (m) roomId = m[1];

            if (!roomId) return;

            const delBtn = document.createElement('button');
            delBtn.className = b.className;
            delBtn.style.cssText = (b.getAttribute('style') || '') + ';color:#DC2626;margin-left:6px';
            delBtn.innerHTML = '🗑️ Löschen';
            delBtn.onclick = (e) => { e.preventDefault(); e.stopPropagation(); deleteCoachingRoom(roomId, ''); };
            b.parentNode.insertBefore(delBtn, b.nextSibling);
            b.dataset.gcDelInjected = '1';
        });
    }

    // Beim Laden der GC-Admin-Page Lösch-Buttons einblenden
    const obs = new MutationObserver(() => {
        if (location.pathname.includes('/admin/group-coaching')) {
            injectDeleteButtons();
            injectFallbackDeleteButtons();
        }
    });
    obs.observe(document.body, { childList: true, subtree: true });

    if (typeof Router !== 'undefined' && Router.afterEach) {
        Router.afterEach(() => {
            if (location.pathname.includes('/admin/group-coaching')) {
                setTimeout(() => { injectDeleteButtons(); injectFallbackDeleteButtons(); }, 400);
            }
        });
    }

})();
