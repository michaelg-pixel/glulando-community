/**
 * glulando SPA — Admin Content Editors
 * SEPARATE Datei um admin-pages.js kurz zu halten!
 * 
 * Enthaelt:
 * - Kurs-Editor Modal (Videos hinzufuegen/sortieren/loeschen)
 * - Webinar Create/Edit Modal (mit allen Feldern)
 * - VSL Create/Edit Modal (mit allen Feldern)
 * - Upload-Helper (Bild/Video Upload mit Fortschritt)
 *
 * REGEL: Dateien kurz halten (<400 Zeilen) damit sie bearbeitbar bleiben!
 */

// ═══════════════════════════════════════════════════
// UPLOAD HELPER — Wiederverwendbar
// ═══════════════════════════════════════════════════
const AdminUpload = {
    /**
     * Bild hochladen (Logo, Thumbnail)
     * @returns {Promise<{url, filename, storage}>}
     */
    async image(file, purpose = 'thumbnail') {
        const fd = new FormData();
        fd.append('file', file);
        fd.append('purpose', purpose);
        const res = await fetch('/api/v1/admin/upload/image', {
            method: 'POST',
            headers: { 'Authorization': 'Bearer ' + localStorage.getItem('gl_token') },
            body: fd,
        });
        const data = await res.json();
        if (!res.ok) throw new Error(data?.error || 'Upload fehlgeschlagen');
        return data?.data;
    },

    /**
     * Video/Audio hochladen
     * @returns {Promise<{url, filename, storage}>}
     */
    async media(file, purpose = 'course_video') {
        const fd = new FormData();
        fd.append('file', file);
        fd.append('purpose', purpose);
        const res = await fetch('/api/v1/admin/upload/media', {
            method: 'POST',
            headers: { 'Authorization': 'Bearer ' + localStorage.getItem('gl_token') },
            body: fd,
        });
        const data = await res.json();
        if (!res.ok) throw new Error(data?.error || 'Upload fehlgeschlagen');
        return data?.data;
    },

    /**
     * Upload-Button mit Preview generieren
     */
    createUploadField(id, label, accept, hint) {
        return `
        <div class="form-group">
            <label class="form-label">${label}</label>
            <div class="flex gap-2 items-center">
                <input class="form-input" id="${id}-url" placeholder="URL eingeben oder Datei hochladen" style="flex:1;">
                <label class="btn btn-secondary btn-sm" style="cursor:pointer;white-space:nowrap;">
                    📁 Datei
                    <input type="file" id="${id}-file" accept="${accept}" style="display:none;">
                </label>
            </div>
            <div id="${id}-preview" style="margin-top:8px;"></div>
            ${hint ? `<div class="form-hint">${hint}</div>` : ''}
        </div>`;
    },

    /**
     * File-Input mit Upload-Handler verbinden
     */
    bindUpload(id, purpose, isMedia = false) {
        const fileInput = document.getElementById(id + '-file');
        const urlInput = document.getElementById(id + '-url');
        const preview = document.getElementById(id + '-preview');
        if (!fileInput) return;

        fileInput.addEventListener('change', async (e) => {
            const file = e.target.files[0];
            if (!file) return;
            preview.innerHTML = '<span class="text-sm text-muted">⏳ Hochladen...</span>';
            try {
                const result = isMedia
                    ? await AdminUpload.media(file, purpose)
                    : await AdminUpload.image(file, purpose);
                urlInput.value = result.url;
                if (file.type.startsWith('image/')) {
                    preview.innerHTML = `<img src="${result.url}" style="max-height:80px;border-radius:8px;">`;
                } else {
                    preview.innerHTML = `<span class="badge badge-success">✓ ${result.filename} (${result.storage})</span>`;
                }
                Toast.success('Hochgeladen!');
            } catch (err) {
                preview.innerHTML = `<span class="text-sm" style="color:var(--danger);">❌ ${err.message}</span>`;
            }
        });
    }
};

// ═══════════════════════════════════════════════════
// KURS-EDITOR MODAL
// ═══════════════════════════════════════════════════
function openCourseEditor(courseId, courseData, onSave) {
    const videos = courseData?.video_ids ? (typeof courseData.video_ids === 'string' ? JSON.parse(courseData.video_ids) : courseData.video_ids) : [];

    const overlay = document.createElement('div');
    overlay.className = 'modal-overlay';
    overlay.innerHTML = `
    <div class="modal" style="max-width:700px;max-height:90vh;overflow-y:auto;">
        <div class="modal-header flex justify-between items-center">
            <h2 style="margin:0;">📚 Kurs bearbeiten</h2>
            <button class="btn btn-ghost" id="close-course-editor">✕</button>
        </div>
        <div class="modal-body" style="padding:16px;">
            <div class="form-group">
                <label class="form-label">Titel</label>
                <input class="form-input" id="ce-title" value="${H.esc(courseData?.title || '')}">
            </div>
            <div class="form-group">
                <label class="form-label">Beschreibung</label>
                <textarea class="form-textarea" id="ce-desc" rows="3">${H.esc(courseData?.description || '')}</textarea>
            </div>
            ${AdminUpload.createUploadField('ce-thumb', '🖼️ Thumbnail', 'image/*', 'JPG, PNG oder WebP')}
            <div class="form-group">
                <label class="form-label">Zugangslevel</label>
                <select class="form-select" id="ce-access">
                    <option value="free" ${courseData?.access_level === 'free' ? 'selected' : ''}>Kostenlos</option>
                    <option value="member" ${courseData?.access_level === 'member' || !courseData?.access_level ? 'selected' : ''}>Member</option>
                    <option value="premium" ${courseData?.access_level === 'premium' ? 'selected' : ''}>Premium</option>
                </select>
            </div>

            <hr style="margin:16px 0;">
            <h3>🎬 Lektionen / Videos</h3>
            <div id="ce-videos-list"></div>
            <button class="btn btn-secondary btn-sm mt-3" id="ce-add-video">${icon('plus')} Lektion hinzufuegen</button>

            <div class="flex justify-end gap-2 mt-4">
                <button class="btn btn-ghost" id="ce-cancel">Abbrechen</button>
                <button class="btn btn-primary" id="ce-save">💾 Speichern</button>
            </div>
        </div>
    </div>`;

    document.body.appendChild(overlay);

    // Thumbnail Upload binden
    if (courseData?.thumbnail_url) {
        document.getElementById('ce-thumb-url').value = courseData.thumbnail_url;
    }
    AdminUpload.bindUpload('ce-thumb', 'thumbnail');

    // Videos rendern
    function renderVideos() {
        const list = document.getElementById('ce-videos-list');
        if (!videos.length) {
            list.innerHTML = '<p class="text-sm text-muted" style="padding:12px 0;">Noch keine Lektionen. Klicke "Lektion hinzufuegen".</p>';
            return;
        }
        list.innerHTML = videos.map((v, i) => {
            const vid = typeof v === 'object' ? v : { title: `Lektion ${i + 1}`, url: v };
            return `
            <div class="card mb-2" style="padding:12px;">
                <div class="flex gap-2 items-center">
                    <span class="badge badge-neutral" style="min-width:28px;text-align:center;">${i + 1}</span>
                    <input class="form-input" value="${H.esc(vid.title || '')}" placeholder="Titel" data-idx="${i}" data-field="title" style="flex:1;">
                    <input class="form-input" value="${H.esc(vid.url || '')}" placeholder="Video-URL (Bunny, YouTube, Vimeo...)" data-idx="${i}" data-field="url" style="flex:2;">
                    <button class="btn btn-ghost btn-sm move-up" data-idx="${i}" ${i === 0 ? 'disabled' : ''}>⬆</button>
                    <button class="btn btn-ghost btn-sm move-down" data-idx="${i}" ${i === videos.length - 1 ? 'disabled' : ''}>⬇</button>
                    <button class="btn btn-danger btn-sm del-video" data-idx="${i}">✕</button>
                </div>
            </div>`;
        }).join('');

        // Input-Handler: Werte direkt in videos[] aktualisieren
        list.querySelectorAll('input[data-idx]').forEach(inp => {
            inp.addEventListener('input', () => {
                const idx = parseInt(inp.dataset.idx);
                const field = inp.dataset.field;
                if (typeof videos[idx] !== 'object') videos[idx] = { title: '', url: videos[idx] || '' };
                videos[idx][field] = inp.value;
            });
        });
        list.querySelectorAll('.move-up').forEach(b => {
            b.addEventListener('click', () => { const i = parseInt(b.dataset.idx); [videos[i - 1], videos[i]] = [videos[i], videos[i - 1]]; renderVideos(); });
        });
        list.querySelectorAll('.move-down').forEach(b => {
            b.addEventListener('click', () => { const i = parseInt(b.dataset.idx); [videos[i], videos[i + 1]] = [videos[i + 1], videos[i]]; renderVideos(); });
        });
        list.querySelectorAll('.del-video').forEach(b => {
            b.addEventListener('click', () => { videos.splice(parseInt(b.dataset.idx), 1); renderVideos(); });
        });
    }
    renderVideos();

    // Lektion hinzufuegen
    document.getElementById('ce-add-video').addEventListener('click', () => {
        videos.push({ title: `Lektion ${videos.length + 1}`, url: '' });
        renderVideos();
        // Scroll zum neuen Eintrag
        const list = document.getElementById('ce-videos-list');
        list.lastElementChild?.scrollIntoView({ behavior: 'smooth' });
    });

    // Speichern
    document.getElementById('ce-save').addEventListener('click', async () => {
        const payload = {
            title:         document.getElementById('ce-title').value,
            description:   document.getElementById('ce-desc').value,
            thumbnail_url: document.getElementById('ce-thumb-url').value,
            access_level:  document.getElementById('ce-access').value,
            video_ids:     videos,
        };
        const btn = document.getElementById('ce-save');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>';
        const res = courseId
            ? await API.patch(`/courses/${courseId}`, payload)
            : await API.post('/courses', payload);
        btn.disabled = false; btn.innerHTML = '💾 Speichern';
        if (res) {
            Toast.success(courseId ? 'Kurs aktualisiert!' : 'Kurs erstellt!');
            overlay.remove();
            if (onSave) onSave();
        }
    });

    // Schliessen
    const close = () => overlay.remove();
    document.getElementById('close-course-editor').addEventListener('click', close);
    document.getElementById('ce-cancel').addEventListener('click', close);
    overlay.addEventListener('click', (e) => { if (e.target === overlay) close(); });
}

// ═══════════════════════════════════════════════════
// WEBINAR CREATE/EDIT MODAL
// ═══════════════════════════════════════════════════
function openWebinarEditor(webinarId, data, onSave) {
    const d = data || {};
    const overlay = document.createElement('div');
    overlay.className = 'modal-overlay';
    overlay.innerHTML = `
    <div class="modal" style="max-width:600px;max-height:90vh;overflow-y:auto;">
        <div class="modal-header flex justify-between items-center">
            <h2 style="margin:0;">🎥 ${webinarId ? 'Webinar bearbeiten' : 'Neues Webinar'}</h2>
            <button class="btn btn-ghost" id="close-webinar-editor">✕</button>
        </div>
        <div class="modal-body" style="padding:16px;">
            <div class="form-group"><label class="form-label">Titel</label><input class="form-input" id="we-title" value="${H.esc(d.title || '')}"></div>
            <div class="form-group"><label class="form-label">Beschreibung</label><textarea class="form-textarea" id="we-desc" rows="3">${H.esc(d.description || '')}</textarea></div>
            <div class="form-group"><label class="form-label">Video-URL</label><input class="form-input" id="we-video" value="${H.esc(d.video_url || '')}" placeholder="Bunny, YouTube, Vimeo oder MP4-Link"><div class="form-hint">Tipp: Bunny.net fuer eigenes Hosting. Dafuer unter API-Keys den Bunny-Key eintragen.</div></div>
            ${AdminUpload.createUploadField('we-thumb', '🖼️ Thumbnail', 'image/*', '')}
            <div class="grid-2">
                <div class="form-group"><label class="form-label">Typ</label><select class="form-select" id="we-type"><option value="evergreen" ${d.type === 'evergreen' ? 'selected' : ''}>Evergreen</option><option value="live" ${d.type === 'live' ? 'selected' : ''}>Live</option><option value="replay" ${d.type === 'replay' ? 'selected' : ''}>Replay</option></select></div>
                <div class="form-group"><label class="form-label">Dauer (Min)</label><input class="form-input" id="we-duration" type="number" value="${d.duration_minutes || 60}"></div>
            </div>
            <div class="grid-2">
                <div class="form-group"><label class="form-label">CTA-Text</label><input class="form-input" id="we-cta-text" value="${H.esc(d.cta_text || '')}" placeholder="Jetzt kaufen!"></div>
                <div class="form-group"><label class="form-label">CTA-URL</label><input class="form-input" id="we-cta-url" value="${H.esc(d.cta_url || '')}" placeholder="https://..."></div>
            </div>
            <div class="form-group"><label class="form-label">CTA erscheint nach (Sekunden)</label><input class="form-input" id="we-cta-ts" type="number" value="${d.cta_timestamp || 0}"><div class="form-hint">0 = sofort sichtbar</div></div>
            <div class="flex justify-end gap-2 mt-4">
                <button class="btn btn-ghost" id="we-cancel">Abbrechen</button>
                <button class="btn btn-primary" id="we-save">💾 Speichern</button>
            </div>
        </div>
    </div>`;

    document.body.appendChild(overlay);
    if (d.thumbnail_url) document.getElementById('we-thumb-url').value = d.thumbnail_url;
    AdminUpload.bindUpload('we-thumb', 'thumbnail');

    document.getElementById('we-save').addEventListener('click', async () => {
        const payload = {
            title: document.getElementById('we-title').value,
            description: document.getElementById('we-desc').value,
            video_url: document.getElementById('we-video').value,
            thumbnail_url: document.getElementById('we-thumb-url').value,
            type: document.getElementById('we-type').value,
            duration_minutes: parseInt(document.getElementById('we-duration').value) || 60,
            cta_text: document.getElementById('we-cta-text').value,
            cta_url: document.getElementById('we-cta-url').value,
            cta_timestamp: parseInt(document.getElementById('we-cta-ts').value) || 0,
        };
        const res = webinarId ? await API.patch(`/webinars/${webinarId}`, payload) : await API.post('/webinars', payload);
        if (res) { Toast.success('Gespeichert!'); overlay.remove(); if (onSave) onSave(); }
    });

    const close = () => overlay.remove();
    document.getElementById('close-webinar-editor').addEventListener('click', close);
    document.getElementById('we-cancel').addEventListener('click', close);
    overlay.addEventListener('click', (e) => { if (e.target === overlay) close(); });
}

// ═══════════════════════════════════════════════════
// VSL CREATE/EDIT MODAL
// ═══════════════════════════════════════════════════
function openVslEditor(vslId, data, onSave) {
    const d = data || {};
    const overlay = document.createElement('div');
    overlay.className = 'modal-overlay';
    overlay.innerHTML = `
    <div class="modal" style="max-width:600px;max-height:90vh;overflow-y:auto;">
        <div class="modal-header flex justify-between items-center">
            <h2 style="margin:0;">🎬 ${vslId ? 'VSL bearbeiten' : 'Neue VSL'}</h2>
            <button class="btn btn-ghost" id="close-vsl-editor">✕</button>
        </div>
        <div class="modal-body" style="padding:16px;">
            <div class="form-group"><label class="form-label">Titel</label><input class="form-input" id="ve-title" value="${H.esc(d.title || '')}"></div>
            <div class="form-group"><label class="form-label">Headline</label><input class="form-input" id="ve-headline" value="${H.esc(d.headline || '')}" placeholder="Die grosse Ueberschrift"></div>
            <div class="form-group"><label class="form-label">Sub-Headline</label><input class="form-input" id="ve-subheadline" value="${H.esc(d.subheadline || '')}"></div>
            <div class="form-group"><label class="form-label">Video-URL</label><input class="form-input" id="ve-video" value="${H.esc(d.video_url || '')}" placeholder="Bunny, YouTube, Vimeo oder MP4-Link"></div>
            <div class="grid-2">
                <div class="form-group"><label class="form-label">CTA-Text</label><input class="form-input" id="ve-cta-text" value="${H.esc(d.cta_text || '')}" placeholder="Jetzt sichern!"></div>
                <div class="form-group"><label class="form-label">CTA-URL</label><input class="form-input" id="ve-cta-url" value="${H.esc(d.cta_url || '')}" placeholder="https://..."></div>
            </div>
            <div class="grid-2">
                <div class="form-group"><label class="form-label">CTA nach (Sek.)</label><input class="form-input" id="ve-cta-ts" type="number" value="${d.cta_timestamp || 300}"><div class="form-hint">Wann der Button erscheint</div></div>
                <div class="form-group"><label class="form-label">Countdown (Min)</label><input class="form-input" id="ve-countdown" type="number" value="${d.countdown_minutes || 0}"><div class="form-hint">0 = kein Countdown</div></div>
            </div>
            <div class="grid-2">
                <div class="form-group"><label class="form-label">Hintergrundfarbe</label><input type="color" id="ve-bg" value="${d.background_color || '#000000'}" style="width:48px;height:36px;border:none;"></div>
                <div class="form-group"><label class="form-label">Textfarbe</label><input type="color" id="ve-text" value="${d.text_color || '#FFFFFF'}" style="width:48px;height:36px;border:none;"></div>
            </div>
            <div class="form-group"><label style="display:flex;align-items:center;gap:8px;cursor:pointer;"><input type="checkbox" id="ve-exit-popup" ${d.exit_popup_enabled ? 'checked' : ''}> Exit-Popup aktivieren</label></div>
            <div class="flex justify-end gap-2 mt-4">
                <button class="btn btn-ghost" id="ve-cancel">Abbrechen</button>
                <button class="btn btn-primary" id="ve-save">💾 Speichern</button>
            </div>
        </div>
    </div>`;

    document.body.appendChild(overlay);

    document.getElementById('ve-save').addEventListener('click', async () => {
        const payload = {
            title: document.getElementById('ve-title').value,
            headline: document.getElementById('ve-headline').value,
            subheadline: document.getElementById('ve-subheadline').value,
            video_url: document.getElementById('ve-video').value,
            cta_text: document.getElementById('ve-cta-text').value,
            cta_url: document.getElementById('ve-cta-url').value,
            cta_timestamp: parseInt(document.getElementById('ve-cta-ts').value) || 300,
            countdown_minutes: parseInt(document.getElementById('ve-countdown').value) || 0,
            background_color: document.getElementById('ve-bg').value,
            text_color: document.getElementById('ve-text').value,
            exit_popup_enabled: document.getElementById('ve-exit-popup').checked,
        };
        const res = vslId ? await API.patch(`/vsls/${vslId}`, payload) : await API.post('/vsls', payload);
        if (res) { Toast.success('Gespeichert!'); overlay.remove(); if (onSave) onSave(); }
    });

    const close = () => overlay.remove();
    document.getElementById('close-vsl-editor').addEventListener('click', close);
    document.getElementById('ve-cancel').addEventListener('click', close);
    overlay.addEventListener('click', (e) => { if (e.target === overlay) close(); });
}
