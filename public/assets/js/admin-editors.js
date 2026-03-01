/**
 * glulando SPA — Admin Content Editors v3
 * UPDATE 01.03.2026 #10:
 * - Webinar-Editor: ALLE EverWebinar-Felder (Offer, FakeViewers, Chat, CTA, Exit-Popup)
 * - VSL-Editor: Alle Conversion-Felder + Live-Vorschau
 * - Kurs-Editor: course_videos Tabelle, Drag & Drop
 * - NEU: Landing Page Editor (Salespage, Opt-in, Funnel)
 * - Upload-Helper wiederverwendbar
 */

// ═══════════════════════════════════════════════════
// UPLOAD HELPER
// ═══════════════════════════════════════════════════
const AdminUpload = {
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
    createUploadField(id, label, accept, hint) {
        return `<div class="form-group"><label class="form-label">${label}</label><div class="flex gap-2 items-center"><input class="form-input" id="${id}-url" placeholder="URL eingeben oder Datei hochladen" style="flex:1;"><label class="btn btn-secondary btn-sm" style="cursor:pointer;white-space:nowrap;">📁 Datei<input type="file" id="${id}-file" accept="${accept}" style="display:none;"></label></div><div id="${id}-preview" style="margin-top:8px;"></div>${hint ? `<div class="form-hint">${hint}</div>` : ''}</div>`;
    },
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
                const result = isMedia ? await AdminUpload.media(file, purpose) : await AdminUpload.image(file, purpose);
                urlInput.value = result.url;
                preview.innerHTML = file.type.startsWith('image/')
                    ? `<img src="${result.url}" style="max-height:80px;border-radius:8px;">`
                    : `<span class="badge badge-success">✓ ${result.filename || 'Hochgeladen'}</span>`;
                Toast.success('Hochgeladen!');
            } catch (err) {
                preview.innerHTML = `<span class="text-sm" style="color:var(--danger);">❌ ${err.message}</span>`;
            }
        });
    }
};

// ═══════════════════════════════════════════════════
// MODAL HELPER
// ═══════════════════════════════════════════════════
function createModal(title, maxWidth, bodyHtml) {
    const overlay = document.createElement('div');
    overlay.className = 'modal-overlay';
    overlay.innerHTML = `
    <div class="modal" style="max-width:${maxWidth};max-height:90vh;overflow-y:auto;">
        <div class="modal-header flex justify-between items-center" style="position:sticky;top:0;background:var(--bg);z-index:10;padding:16px;border-bottom:1px solid var(--border);">
            <h2 style="margin:0;">${title}</h2>
            <button class="btn btn-ghost modal-close-btn">✕</button>
        </div>
        <div class="modal-body" style="padding:20px;">
            ${bodyHtml}
        </div>
    </div>`;
    document.body.appendChild(overlay);
    const close = () => overlay.remove();
    overlay.querySelector('.modal-close-btn').addEventListener('click', close);
    overlay.addEventListener('click', (e) => { if (e.target === overlay) close(); });
    return { overlay, close };
}

function sectionCard(title, icon, content) {
    return `<div class="card mb-4"><div class="card-header" style="background:var(--bg-secondary);"><h3 style="margin:0;">${icon} ${title}</h3></div><div class="card-body">${content}</div></div>`;
}

function toggleField(id, label, checked, hint) {
    return `<div class="form-group"><label style="display:flex;align-items:center;gap:10px;cursor:pointer;padding:8px 0;"><input type="checkbox" id="${id}" ${checked ? 'checked' : ''} style="width:18px;height:18px;"><div><div class="text-sm font-semibold">${label}</div>${hint ? `<div class="text-sm text-muted">${hint}</div>` : ''}</div></label></div>`;
}


// ═══════════════════════════════════════════════════
// ★ WEBINAR EDITOR — VOLLSTÄNDIG (EverWebinar-Style)
// ═══════════════════════════════════════════════════
function openWebinarEditor(webinarId, data, onSave) {
    const d = data || {};
    const isEdit = !!webinarId;

    const { overlay, close } = createModal(
        `🎥 ${isEdit ? 'Webinar bearbeiten' : 'Neues Webinar erstellen'}`,
        '800px',
        `
        <!-- TABS -->
        <div class="tabs mb-4" id="we-tabs">
            <button class="tab active" data-tab="basic">📝 Grundlagen</button>
            <button class="tab" data-tab="video">🎬 Video & Design</button>
            <button class="tab" data-tab="cta">🎯 CTA & Angebot</button>
            <button class="tab" data-tab="chat">💬 Chat & Zuschauer</button>
            <button class="tab" data-tab="advanced">⚙️ Erweitert</button>
        </div>
        <div id="we-tab-content"></div>

        <div class="flex justify-between items-center mt-4 pt-4" style="border-top:1px solid var(--border);">
            <div class="flex gap-2">
                ${isEdit ? `<a href="/webinars/${webinarId}" target="_blank" class="btn btn-ghost btn-sm">👁 Vorschau</a>` : ''}
            </div>
            <div class="flex gap-2">
                <button class="btn btn-ghost" id="we-cancel">Abbrechen</button>
                <button class="btn btn-primary btn-lg" id="we-save">💾 ${isEdit ? 'Aktualisieren' : 'Webinar erstellen'}</button>
            </div>
        </div>
    `);

    // State
    const state = {
        title: d.title || '',
        description: d.description || '',
        video_url: d.video_url || '',
        thumbnail_url: d.thumbnail_url || '',
        type: d.type || 'evergreen',
        duration_minutes: d.duration_minutes || 60,
        status: d.status || 'upcoming',
        scheduled_at: d.scheduled_at ? d.scheduled_at.slice(0, 16) : '',
        // CTA
        cta_text: d.cta_text || 'Jetzt Platz sichern!',
        cta_button_text: d.cta_button_text || 'Jetzt kaufen',
        cta_url: d.cta_url || '',
        cta_timestamp: d.cta_timestamp || 120,
        // Offer
        offer_timestamp: d.offer_timestamp || 300,
        offer_title: d.offer_title || '',
        offer_price: d.offer_price || '',
        offer_url: d.offer_url || '',
        // Chat & Viewers
        chat_enabled: d.chat_enabled !== false && d.chat_enabled !== 0,
        fake_viewer_count: d.fake_viewer_count || 87,
        // Advanced
        exit_popup_enabled: !!d.exit_popup_enabled,
        exit_popup_text: d.exit_popup_text || 'Warte! Das Webinar laeuft noch...',
        replay_available: d.replay_available !== false && d.replay_available !== 0,
        registration_required: !!d.registration_required,
    };

    function renderTab(tab) {
        const tc = document.getElementById('we-tab-content');
        switch (tab) {
            case 'basic':
                tc.innerHTML = `
                    <div class="form-group"><label class="form-label">Webinar-Titel *</label>
                        <input class="form-input" id="we-title" value="${H.esc(state.title)}" placeholder="z.B. Wie du mit KI dein Business automatisierst"></div>
                    <div class="form-group"><label class="form-label">Beschreibung</label>
                        <textarea class="form-textarea" id="we-desc" rows="4" placeholder="Worum geht es? Was lernen die Teilnehmer?">${H.esc(state.description)}</textarea></div>
                    <div class="grid-2">
                        <div class="form-group"><label class="form-label">Typ</label>
                            <select class="form-select" id="we-type">
                                <option value="evergreen" ${state.type === 'evergreen' ? 'selected' : ''}>🔄 Evergreen (immer verfuegbar)</option>
                                <option value="live" ${state.type === 'live' ? 'selected' : ''}>🔴 Live (einmalig)</option>
                                <option value="replay" ${state.type === 'replay' ? 'selected' : ''}>📼 Replay</option>
                            </select></div>
                        <div class="form-group"><label class="form-label">Dauer (Minuten)</label>
                            <input class="form-input" type="number" id="we-duration" value="${state.duration_minutes}" min="5" max="300"></div>
                    </div>
                    <div class="form-group" id="we-schedule-group" ${state.type !== 'live' ? 'style="display:none;"' : ''}>
                        <label class="form-label">Geplanter Start</label>
                        <input class="form-input" type="datetime-local" id="we-scheduled" value="${state.scheduled_at}">
                    </div>
                    <div class="form-group"><label class="form-label">Status</label>
                        <select class="form-select" id="we-status">
                            <option value="upcoming" ${state.status === 'upcoming' ? 'selected' : ''}>📅 Geplant (Entwurf)</option>
                            <option value="live" ${state.status === 'live' ? 'selected' : ''}>🔴 Live / Aktiv</option>
                            <option value="ended" ${state.status === 'ended' ? 'selected' : ''}>✅ Beendet</option>
                        </select></div>
                `;
                document.getElementById('we-type')?.addEventListener('change', (e) => {
                    document.getElementById('we-schedule-group').style.display = e.target.value === 'live' ? '' : 'none';
                });
                break;

            case 'video':
                tc.innerHTML = `
                    <div class="form-group"><label class="form-label">🎬 Video-URL *</label>
                        <input class="form-input" id="we-video" value="${H.esc(state.video_url)}" placeholder="https://iframe.mediadelivery.net/embed/... oder MP4-URL">
                        <div class="form-hint">Bunny.net Stream empfohlen. YouTube, Vimeo oder direkter MP4-Link funktionieren auch.</div></div>
                    ${AdminUpload.createUploadField('we-thumb', '🖼️ Thumbnail (Vorschaubild)', 'image/*', 'Wird in der Webinar-Liste und Social-Shares angezeigt')}
                    <div class="card mt-4" style="background:var(--bg-secondary);border-radius:12px;">
                        <div class="card-body" style="text-align:center;padding:24px;">
                            <div class="text-sm text-muted mb-2">Vorschau</div>
                            <div id="we-video-preview" style="background:#000;border-radius:8px;overflow:hidden;max-width:400px;margin:0 auto;">
                                ${state.video_url ? `<video src="${H.esc(state.video_url)}" style="width:100%;max-height:250px;" controls></video>` :
                                '<div style="height:200px;display:flex;align-items:center;justify-content:center;color:#666;">Noch kein Video</div>'}
                            </div>
                        </div>
                    </div>
                `;
                if (state.thumbnail_url) document.getElementById('we-thumb-url').value = state.thumbnail_url;
                AdminUpload.bindUpload('we-thumb', 'webinar_thumbnail');
                document.getElementById('we-video')?.addEventListener('input', (e) => {
                    const preview = document.getElementById('we-video-preview');
                    if (e.target.value) preview.innerHTML = `<video src="${H.esc(e.target.value)}" style="width:100%;max-height:250px;" controls></video>`;
                });
                break;

            case 'cta':
                tc.innerHTML = `
                    ${sectionCard('Call-to-Action', '🎯', `
                        <div class="form-group"><label class="form-label">CTA-Text (ueber dem Button)</label>
                            <input class="form-input" id="we-cta-text" value="${H.esc(state.cta_text)}" placeholder="Jetzt Platz sichern!"></div>
                        <div class="form-group"><label class="form-label">Button-Text</label>
                            <input class="form-input" id="we-cta-btn" value="${H.esc(state.cta_button_text)}" placeholder="Jetzt kaufen"></div>
                        <div class="form-group"><label class="form-label">CTA-Link (Ziel-URL)</label>
                            <input class="form-input" id="we-cta-url" value="${H.esc(state.cta_url)}" placeholder="https://www.digistore24.com/product/..."></div>
                        <div class="form-group"><label class="form-label">Erscheint nach (Sekunden)</label>
                            <input class="form-input" type="number" id="we-cta-ts" value="${state.cta_timestamp}" min="0">
                            <div class="form-hint">0 = sofort sichtbar. 120 = nach 2 Minuten. Empfehlung: 60-180 Sekunden</div></div>
                    `)}
                    ${sectionCard('Angebots-Box (optional)', '💰', `
                        <p class="text-sm text-muted mb-3">Eine auffaellige Angebotsbox, die nach X Sekunden erscheint. Ideal fuer Preisanzeige + Countdown.</p>
                        <div class="form-group"><label class="form-label">Angebots-Titel</label>
                            <input class="form-input" id="we-offer-title" value="${H.esc(state.offer_title)}" placeholder="Exklusives Webinar-Angebot"></div>
                        <div class="grid-2">
                            <div class="form-group"><label class="form-label">Preis (EUR)</label>
                                <input class="form-input" type="number" id="we-offer-price" value="${state.offer_price}" step="0.01" placeholder="97.00"></div>
                            <div class="form-group"><label class="form-label">Erscheint nach (Sek.)</label>
                                <input class="form-input" type="number" id="we-offer-ts" value="${state.offer_timestamp}" min="0"></div>
                        </div>
                        <div class="form-group"><label class="form-label">Angebots-URL</label>
                            <input class="form-input" id="we-offer-url" value="${H.esc(state.offer_url)}" placeholder="https://... (leer = nutzt CTA-URL)"></div>
                    `)}
                `;
                break;

            case 'chat':
                tc.innerHTML = `
                    ${sectionCard('Live-Chat', '💬', `
                        ${toggleField('we-chat', 'Chat aktivieren', state.chat_enabled, 'Simulierter Live-Chat erhoet Engagement und Conversion')}
                        <div class="card mt-3" style="background:var(--bg-secondary);">
                            <div class="card-body"><div class="text-sm text-muted">💡 <strong>Tipp:</strong> Der Chat zeigt automatisch simulierte Nachrichten (z.B. "Super Webinar! 🔥"). Echte User-Nachrichten werden dazwischen angezeigt. In einem spaeteren Update kannst du eigene zeitgesteuerte Chat-Nachrichten definieren.</div></div>
                        </div>
                    `)}
                    ${sectionCard('Zuschauer-Zaehler', '👥', `
                        <div class="form-group"><label class="form-label">Basis-Zuschauerzahl</label>
                            <input class="form-input" type="number" id="we-viewers" value="${state.fake_viewer_count}" min="0" max="5000">
                            <div class="form-hint">Startzahl. Schwankt automatisch ±5 alle paar Sekunden fuer Realismus. 0 = Zaehler ausblenden.</div></div>
                        <div class="grid-2">
                            <div class="card" style="background:var(--bg-secondary);text-align:center;padding:16px;">
                                <div class="text-sm text-muted">Wenig Zuschauer</div>
                                <div class="font-semibold" style="font-size:24px;">👥 23</div>
                                <div class="text-sm text-muted">Fuer 1:1 Feeling</div>
                            </div>
                            <div class="card" style="background:var(--bg-secondary);text-align:center;padding:16px;">
                                <div class="text-sm text-muted">Viele Zuschauer</div>
                                <div class="font-semibold" style="font-size:24px;">👥 347</div>
                                <div class="text-sm text-muted">Social Proof Effekt</div>
                            </div>
                        </div>
                    `)}
                `;
                break;

            case 'advanced':
                tc.innerHTML = `
                    ${sectionCard('Exit-Popup', '🚪', `
                        ${toggleField('we-exit', 'Exit-Popup aktivieren', state.exit_popup_enabled, 'Zeigt eine Warnung wenn der User die Seite verlassen will')}
                        <div class="form-group"><label class="form-label">Popup-Text</label>
                            <textarea class="form-textarea" id="we-exit-text" rows="2">${H.esc(state.exit_popup_text)}</textarea></div>
                    `)}
                    ${sectionCard('Zugangs-Optionen', '🔒', `
                        ${toggleField('we-registration', 'Registrierung erforderlich', state.registration_required, 'User muss sich anmelden bevor er das Webinar sehen kann')}
                        ${toggleField('we-replay', 'Replay verfuegbar', state.replay_available, 'Webinar-Aufzeichnung bleibt nach Ende verfuegbar')}
                    `)}
                `;
                break;
        }
    }

    // Tab-Navigation
    overlay.querySelector('#we-tabs').addEventListener('click', (e) => {
        if (!e.target.classList.contains('tab')) return;
        // Save current tab state first
        syncState();
        overlay.querySelectorAll('#we-tabs .tab').forEach(t => t.classList.remove('active'));
        e.target.classList.add('active');
        renderTab(e.target.dataset.tab);
    });

    function syncState() {
        const get = (id) => document.getElementById(id);
        if (get('we-title')) state.title = get('we-title').value;
        if (get('we-desc')) state.description = get('we-desc').value;
        if (get('we-type')) state.type = get('we-type').value;
        if (get('we-duration')) state.duration_minutes = parseInt(get('we-duration').value) || 60;
        if (get('we-scheduled')) state.scheduled_at = get('we-scheduled').value;
        if (get('we-status')) state.status = get('we-status').value;
        if (get('we-video')) state.video_url = get('we-video').value;
        if (get('we-thumb-url')) state.thumbnail_url = get('we-thumb-url').value;
        if (get('we-cta-text')) state.cta_text = get('we-cta-text').value;
        if (get('we-cta-btn')) state.cta_button_text = get('we-cta-btn').value;
        if (get('we-cta-url')) state.cta_url = get('we-cta-url').value;
        if (get('we-cta-ts')) state.cta_timestamp = parseInt(get('we-cta-ts').value) || 0;
        if (get('we-offer-title')) state.offer_title = get('we-offer-title').value;
        if (get('we-offer-price')) state.offer_price = parseFloat(get('we-offer-price').value) || null;
        if (get('we-offer-ts')) state.offer_timestamp = parseInt(get('we-offer-ts').value) || 0;
        if (get('we-offer-url')) state.offer_url = get('we-offer-url').value;
        if (get('we-chat')) state.chat_enabled = get('we-chat').checked;
        if (get('we-viewers')) state.fake_viewer_count = parseInt(get('we-viewers').value) || 0;
        if (get('we-exit')) state.exit_popup_enabled = get('we-exit').checked;
        if (get('we-exit-text')) state.exit_popup_text = get('we-exit-text').value;
        if (get('we-registration')) state.registration_required = get('we-registration').checked;
        if (get('we-replay')) state.replay_available = get('we-replay').checked;
    }

    // Save
    document.getElementById('we-save').addEventListener('click', async () => {
        syncState();
        if (!state.title) { Toast.error('Bitte Titel eingeben!'); return; }
        const payload = { ...state };
        if (payload.scheduled_at) payload.scheduled_at = new Date(payload.scheduled_at).toISOString();
        else delete payload.scheduled_at;

        const btn = document.getElementById('we-save');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> Speichern...';
        const res = isEdit
            ? await API.patch(`/admin/webinars/${webinarId}`, payload)
            : await API.post('/admin/webinars', payload);
        btn.disabled = false; btn.innerHTML = '💾 ' + (isEdit ? 'Aktualisieren' : 'Webinar erstellen');
        if (res) { Toast.success(isEdit ? 'Webinar aktualisiert!' : 'Webinar erstellt!'); close(); if (onSave) onSave(); }
    });

    document.getElementById('we-cancel').addEventListener('click', close);
    renderTab('basic');
}


// ═══════════════════════════════════════════════════
// ★ VSL EDITOR — VOLLSTÄNDIG MIT LIVE-VORSCHAU
// ═══════════════════════════════════════════════════
function openVslEditor(vslId, data, onSave) {
    const d = data || {};
    const isEdit = !!vslId;

    const { overlay, close } = createModal(
        `🎬 ${isEdit ? 'VSL bearbeiten' : 'Neue VSL erstellen'}`,
        '850px',
        `
        <div class="grid-2" style="grid-template-columns:1fr 340px;gap:20px;">
            <!-- FORMULAR -->
            <div>
                ${sectionCard('Inhalt', '📝', `
                    <div class="form-group"><label class="form-label">Interner Titel *</label>
                        <input class="form-input" id="ve-title" value="${H.esc(d.title || '')}" placeholder="z.B. VSL Coaching-Angebot Q1"></div>
                    <div class="form-group"><label class="form-label">Headline (gross, ueber dem Video)</label>
                        <input class="form-input" id="ve-headline" value="${H.esc(d.headline || '')}" placeholder="Die Headline die verkauft..." style="font-size:16px;font-weight:700;">
                        <div class="form-hint">Wird gross und fett ueber dem Video angezeigt</div></div>
                    <div class="form-group"><label class="form-label">Sub-Headline</label>
                        <input class="form-input" id="ve-sub" value="${H.esc(d.subheadline || '')}" placeholder="Untertitel oder Beschreibung"></div>
                    <div class="form-group"><label class="form-label">🎬 Video-URL *</label>
                        <input class="form-input" id="ve-video" value="${H.esc(d.video_url || '')}" placeholder="Bunny.net, YouTube, Vimeo oder MP4"></div>
                `)}

                ${sectionCard('Call-to-Action', '🎯', `
                    <div class="grid-2">
                        <div class="form-group"><label class="form-label">Button-Text</label>
                            <input class="form-input" id="ve-cta-text" value="${H.esc(d.cta_text || 'Jetzt sichern!')}" placeholder="Jetzt sichern!"></div>
                        <div class="form-group"><label class="form-label">Button-Link</label>
                            <input class="form-input" id="ve-cta-url" value="${H.esc(d.cta_url || '')}" placeholder="https://digistore24.com/..."></div>
                    </div>
                    <div class="form-group"><label class="form-label">CTA erscheint nach (Sekunden)</label>
                        <input class="form-input" type="number" id="ve-cta-ts" value="${d.cta_timestamp || 300}" min="0">
                        <div class="form-hint">Empfehlung: 180-600 Sek. So schaut der User erst das Video.</div></div>
                    ${toggleField('ve-cta-on', 'CTA-Button aktivieren', d.cta_enabled !== false && d.cta_enabled !== 0, '')}
                `)}

                ${sectionCard('Countdown & Dringlichkeit', '⏰', `
                    ${toggleField('ve-cd', 'Countdown aktivieren', !!d.countdown_enabled, 'Countdown startet wenn CTA sichtbar wird')}
                    <div class="form-group"><label class="form-label">Countdown (Minuten)</label>
                        <input class="form-input" type="number" id="ve-cd-min" value="${d.countdown_minutes || 15}" min="1" max="120"></div>
                `)}

                ${sectionCard('Exit-Popup', '🚪', `
                    ${toggleField('ve-exit', 'Exit-Intent Popup', !!d.exit_popup_enabled, 'Warnung wenn User die Seite verlassen will')}
                    <div class="form-group"><label class="form-label">Popup-Text</label>
                        <textarea class="form-textarea" id="ve-exit-text" rows="2">${H.esc(d.exit_popup_text || 'Warte! Du verpasst ein exklusives Angebot...')}</textarea></div>
                `)}

                ${sectionCard('Design', '🎨', `
                    <div class="grid-2">
                        <div class="form-group"><label class="form-label">Hintergrund</label>
                            <div class="flex items-center gap-2">
                                <input type="color" id="ve-bg" value="${d.background_color || '#000000'}" style="width:48px;height:36px;border:none;cursor:pointer;">
                                <input class="form-input" id="ve-bg-hex" value="${d.background_color || '#000000'}" style="max-width:100px;">
                            </div></div>
                        <div class="form-group"><label class="form-label">Textfarbe</label>
                            <div class="flex items-center gap-2">
                                <input type="color" id="ve-text" value="${d.text_color || '#FFFFFF'}" style="width:48px;height:36px;border:none;cursor:pointer;">
                                <input class="form-input" id="ve-text-hex" value="${d.text_color || '#FFFFFF'}" style="max-width:100px;">
                            </div></div>
                    </div>
                `)}
            </div>

            <!-- LIVE-VORSCHAU -->
            <div>
                <div style="position:sticky;top:80px;">
                    <div class="text-sm font-semibold mb-2 text-center">📱 Live-Vorschau</div>
                    <div id="ve-preview" style="border-radius:12px;overflow:hidden;box-shadow:0 4px 24px rgba(0,0,0,0.2);"></div>
                    ${isEdit ? `<a href="/vsl/${vslId}" target="_blank" class="btn btn-ghost btn-sm btn-block mt-3">🔗 VSL oeffnen</a>` : ''}
                </div>
            </div>
        </div>

        <div class="flex justify-end gap-2 mt-4 pt-4" style="border-top:1px solid var(--border);">
            <button class="btn btn-ghost" id="ve-cancel">Abbrechen</button>
            <button class="btn btn-primary btn-lg" id="ve-save">💾 ${isEdit ? 'Aktualisieren' : 'VSL erstellen'}</button>
        </div>
    `);

    // Live preview
    function updatePreview() {
        const bg = document.getElementById('ve-bg')?.value || '#000';
        const fg = document.getElementById('ve-text')?.value || '#fff';
        const hl = document.getElementById('ve-headline')?.value || '';
        const sub = document.getElementById('ve-sub')?.value || '';
        const cta = document.getElementById('ve-cta-text')?.value || 'Jetzt starten';
        document.getElementById('ve-preview').innerHTML = `
            <div style="background:${bg};padding:20px;min-height:300px;display:flex;flex-direction:column;align-items:center;justify-content:center;">
                ${hl ? `<div style="color:${fg};font-size:14px;font-weight:700;text-align:center;margin-bottom:4px;">${H.esc(hl)}</div>` : ''}
                ${sub ? `<div style="color:${fg};opacity:0.7;font-size:11px;text-align:center;margin-bottom:12px;">${H.esc(sub)}</div>` : ''}
                <div style="width:100%;height:140px;background:#111;border-radius:6px;display:flex;align-items:center;justify-content:center;margin-bottom:16px;"><span style="color:#555;font-size:32px;">▶</span></div>
                <button style="background:${fg};color:${bg};border:none;padding:8px 24px;border-radius:6px;font-weight:700;font-size:12px;cursor:default;">${H.esc(cta)}</button>
            </div>`;
    }
    updatePreview();

    // Bind live preview updates
    ['ve-headline', 've-sub', 've-cta-text'].forEach(id => {
        document.getElementById(id)?.addEventListener('input', updatePreview);
    });
    ['ve-bg', 've-text'].forEach(id => {
        document.getElementById(id)?.addEventListener('input', (e) => {
            document.getElementById(id + '-hex').value = e.target.value;
            updatePreview();
        });
        document.getElementById(id + '-hex')?.addEventListener('input', (e) => {
            if (/^#[0-9a-fA-F]{6}$/.test(e.target.value)) {
                document.getElementById(id).value = e.target.value;
                updatePreview();
            }
        });
    });

    // Save
    document.getElementById('ve-save').addEventListener('click', async () => {
        const title = document.getElementById('ve-title').value;
        if (!title) { Toast.error('Bitte Titel eingeben!'); return; }
        const payload = {
            title,
            headline: document.getElementById('ve-headline').value,
            subheadline: document.getElementById('ve-sub').value,
            video_url: document.getElementById('ve-video').value,
            cta_enabled: document.getElementById('ve-cta-on')?.checked ?? true,
            cta_text: document.getElementById('ve-cta-text').value,
            cta_url: document.getElementById('ve-cta-url').value,
            cta_timestamp: parseInt(document.getElementById('ve-cta-ts').value) || 0,
            countdown_enabled: document.getElementById('ve-cd')?.checked || false,
            countdown_minutes: parseInt(document.getElementById('ve-cd-min').value) || 0,
            exit_popup_enabled: document.getElementById('ve-exit')?.checked || false,
            exit_popup_text: document.getElementById('ve-exit-text').value,
            background_color: document.getElementById('ve-bg').value,
            text_color: document.getElementById('ve-text').value,
        };
        const btn = document.getElementById('ve-save');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>';
        const res = isEdit
            ? await API.patch(`/admin/vsls/${vslId}`, payload)
            : await API.post('/admin/vsls', payload);
        btn.disabled = false; btn.textContent = '💾 ' + (isEdit ? 'Aktualisieren' : 'VSL erstellen');
        if (res) { Toast.success('Gespeichert!'); close(); if (onSave) onSave(); }
    });
    document.getElementById('ve-cancel').addEventListener('click', close);
}


// ═══════════════════════════════════════════════════
// ★ KURS-EDITOR — MIT VIDEO-MANAGEMENT
// ═══════════════════════════════════════════════════
function openCourseEditor(courseId, courseData, onSave) {
    const d = courseData || {};
    const isEdit = !!courseId;
    const videos = d.videos || (d.video_ids ? (typeof d.video_ids === 'string' ? JSON.parse(d.video_ids) : d.video_ids) : []);

    // Normalize videos to objects
    const videoList = videos.map((v, i) => {
        if (typeof v === 'string') return { title: `Lektion ${i + 1}`, video_url: v, sort_order: i };
        return { title: v.title || `Lektion ${i + 1}`, video_url: v.video_url || v.url || '', description: v.description || '', is_free_preview: !!v.is_free_preview, sort_order: i, id: v.id };
    });

    const { overlay, close } = createModal(
        `📚 ${isEdit ? 'Kurs bearbeiten' : 'Neuen Kurs erstellen'}`,
        '800px',
        `
        <div class="tabs mb-4" id="ce-tabs">
            <button class="tab active" data-tab="info">📝 Kurs-Info</button>
            <button class="tab" data-tab="videos">🎬 Lektionen <span class="badge badge-neutral" style="font-size:11px;" id="ce-vid-count">${videoList.length}</span></button>
        </div>
        <div id="ce-tab-content"></div>

        <div class="flex justify-between items-center mt-4 pt-4" style="border-top:1px solid var(--border);">
            <div>
                ${isEdit ? `<a href="/courses/${courseId}" target="_blank" class="btn btn-ghost btn-sm">👁 Kurs-Vorschau</a>` : ''}
            </div>
            <div class="flex gap-2">
                <button class="btn btn-ghost" id="ce-cancel">Abbrechen</button>
                <button class="btn btn-primary btn-lg" id="ce-save">💾 ${isEdit ? 'Aktualisieren' : 'Kurs erstellen'}</button>
            </div>
        </div>
    `);

    function renderTab(tab) {
        const tc = document.getElementById('ce-tab-content');
        if (tab === 'info') {
            tc.innerHTML = `
                <div class="form-group"><label class="form-label">Kurs-Titel *</label>
                    <input class="form-input" id="ce-title" value="${H.esc(d.title || '')}" placeholder="z.B. KI-Business Masterclass"></div>
                <div class="form-group"><label class="form-label">Beschreibung</label>
                    <textarea class="form-textarea" id="ce-desc" rows="4" placeholder="Was lernt man in diesem Kurs?">${H.esc(d.description || '')}</textarea></div>
                ${AdminUpload.createUploadField('ce-thumb', '🖼️ Kurs-Thumbnail', 'image/*', 'Wird in der Kurs-Uebersicht angezeigt')}
                <div class="grid-2">
                    <div class="form-group"><label class="form-label">Zugangslevel</label>
                        <select class="form-select" id="ce-access">
                            <option value="free" ${d.access_level === 'free' ? 'selected' : ''}>🆓 Kostenlos</option>
                            <option value="member" ${d.access_level === 'member' || !d.access_level ? 'selected' : ''}>👤 Member</option>
                            <option value="premium" ${d.access_level === 'premium' ? 'selected' : ''}>⭐ Premium</option>
                        </select></div>
                    <div class="form-group"><label class="form-label">Kategorie</label>
                        <input class="form-input" id="ce-category" value="${H.esc(d.category || '')}" placeholder="z.B. Marketing, KI, Mindset"></div>
                </div>
                <div class="form-group"><label class="form-label">Status</label>
                    <select class="form-select" id="ce-status">
                        <option value="draft" ${d.status === 'draft' || !d.status ? 'selected' : ''}>📝 Entwurf</option>
                        <option value="published" ${d.status === 'published' ? 'selected' : ''}>✅ Veroeffentlicht</option>
                    </select></div>
            `;
            if (d.thumbnail_url) document.getElementById('ce-thumb-url').value = d.thumbnail_url;
            AdminUpload.bindUpload('ce-thumb', 'course_thumbnail');
        } else {
            tc.innerHTML = `
                <div class="flex justify-between items-center mb-4">
                    <div class="text-sm text-muted">${videoList.length} Lektion${videoList.length !== 1 ? 'en' : ''}</div>
                    <button class="btn btn-primary btn-sm" id="ce-add-video">${icon('plus')} Lektion hinzufuegen</button>
                </div>
                <div id="ce-videos-list"></div>
            `;
            renderVideos();
            document.getElementById('ce-add-video').addEventListener('click', () => {
                videoList.push({ title: `Lektion ${videoList.length + 1}`, video_url: '', description: '', is_free_preview: false, sort_order: videoList.length });
                renderVideos();
                updateVideoCount();
            });
        }
    }

    function updateVideoCount() {
        const badge = document.getElementById('ce-vid-count');
        if (badge) badge.textContent = videoList.length;
    }

    function renderVideos() {
        const list = document.getElementById('ce-videos-list');
        if (!list) return;
        if (!videoList.length) {
            list.innerHTML = '<div class="empty-state" style="padding:32px;"><div class="icon">🎬</div><h3>Noch keine Lektionen</h3><p class="text-muted">Fuege deine erste Lektion hinzu.</p></div>';
            return;
        }
        list.innerHTML = videoList.map((v, i) => `
            <div class="card mb-3" style="border-left:3px solid ${v.is_free_preview ? 'var(--success)' : 'var(--primary)'};">
                <div class="card-body" style="padding:12px 16px;">
                    <div class="flex items-center gap-2 mb-2">
                        <span class="badge badge-neutral" style="min-width:28px;text-align:center;font-weight:700;">${i + 1}</span>
                        <input class="form-input" value="${H.esc(v.title)}" placeholder="Lektions-Titel" data-idx="${i}" data-field="title" style="flex:1;font-weight:600;">
                        <div class="flex gap-1">
                            <button class="btn btn-ghost btn-sm vid-move-up" data-idx="${i}" ${i === 0 ? 'disabled style="opacity:0.3;"' : ''} title="Nach oben">⬆</button>
                            <button class="btn btn-ghost btn-sm vid-move-down" data-idx="${i}" ${i === videoList.length - 1 ? 'disabled style="opacity:0.3;"' : ''} title="Nach unten">⬇</button>
                            <button class="btn btn-danger btn-sm vid-del" data-idx="${i}" title="Loeschen">✕</button>
                        </div>
                    </div>
                    <div class="flex gap-2">
                        <input class="form-input" value="${H.esc(v.video_url)}" placeholder="Video-URL (Bunny, YouTube, MP4...)" data-idx="${i}" data-field="video_url" style="flex:1;">
                        <label style="display:flex;align-items:center;gap:4px;cursor:pointer;white-space:nowrap;font-size:12px;padding:0 8px;">
                            <input type="checkbox" data-idx="${i}" data-field="is_free_preview" ${v.is_free_preview ? 'checked' : ''}> Gratis-Preview
                        </label>
                    </div>
                </div>
            </div>
        `).join('');

        // Bind events
        list.querySelectorAll('input[data-idx][data-field]').forEach(inp => {
            inp.addEventListener('input', () => {
                const idx = parseInt(inp.dataset.idx);
                if (inp.type === 'checkbox') videoList[idx][inp.dataset.field] = inp.checked;
                else videoList[idx][inp.dataset.field] = inp.value;
            });
            if (inp.type === 'checkbox') {
                inp.addEventListener('change', () => {
                    videoList[parseInt(inp.dataset.idx)][inp.dataset.field] = inp.checked;
                });
            }
        });
        list.querySelectorAll('.vid-move-up').forEach(b => {
            b.addEventListener('click', () => { const i = parseInt(b.dataset.idx); [videoList[i - 1], videoList[i]] = [videoList[i], videoList[i - 1]]; renderVideos(); });
        });
        list.querySelectorAll('.vid-move-down').forEach(b => {
            b.addEventListener('click', () => { const i = parseInt(b.dataset.idx); [videoList[i], videoList[i + 1]] = [videoList[i + 1], videoList[i]]; renderVideos(); });
        });
        list.querySelectorAll('.vid-del').forEach(b => {
            b.addEventListener('click', () => { if (!confirm('Lektion loeschen?')) return; videoList.splice(parseInt(b.dataset.idx), 1); renderVideos(); updateVideoCount(); });
        });
    }

    // Tab nav
    overlay.querySelector('#ce-tabs').addEventListener('click', (e) => {
        if (!e.target.classList.contains('tab')) return;
        overlay.querySelectorAll('#ce-tabs .tab').forEach(t => t.classList.remove('active'));
        e.target.classList.add('active');
        renderTab(e.target.dataset.tab);
    });

    // Save
    document.getElementById('ce-save').addEventListener('click', async () => {
        const title = document.getElementById('ce-title')?.value || d.title;
        if (!title) { Toast.error('Bitte Titel eingeben!'); return; }

        const payload = {
            title,
            description: document.getElementById('ce-desc')?.value || d.description || '',
            thumbnail_url: document.getElementById('ce-thumb-url')?.value || d.thumbnail_url || '',
            access_level: document.getElementById('ce-access')?.value || d.access_level || 'member',
            category: document.getElementById('ce-category')?.value || d.category || '',
            status: document.getElementById('ce-status')?.value || d.status || 'draft',
            video_ids: videoList,
        };

        const btn = document.getElementById('ce-save');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> Speichern...';
        const res = isEdit
            ? await API.patch(`/admin/courses/${courseId}`, payload)
            : await API.post('/admin/courses', payload);
        btn.disabled = false; btn.textContent = '💾 ' + (isEdit ? 'Aktualisieren' : 'Kurs erstellen');
        if (res) { Toast.success(isEdit ? 'Kurs aktualisiert!' : 'Kurs erstellt!'); close(); if (onSave) onSave(); }
    });

    document.getElementById('ce-cancel').addEventListener('click', close);
    renderTab('info');
}


// ═══════════════════════════════════════════════════
// ★ LANDING PAGE EDITOR
// ═══════════════════════════════════════════════════
function openLandingPageEditor(pageId, data, onSave) {
    const d = data || {};
    const isEdit = !!pageId;

    const { overlay, close } = createModal(
        `📄 ${isEdit ? 'Seite bearbeiten' : 'Neue Landing Page'}`,
        '900px',
        `
        <div class="tabs mb-4" id="lp-tabs">
            <button class="tab active" data-tab="content">📝 Inhalt</button>
            <button class="tab" data-tab="cta">🎯 CTA & Opt-in</button>
            <button class="tab" data-tab="design">🎨 Design</button>
            <button class="tab" data-tab="seo">🔍 SEO & Tracking</button>
        </div>
        <div id="lp-tab-content"></div>

        <div class="flex justify-between items-center mt-4 pt-4" style="border-top:1px solid var(--border);">
            <div class="flex gap-2">
                ${isEdit ? `<a href="/p/${d.slug || pageId}" target="_blank" class="btn btn-ghost btn-sm">👁 Vorschau</a>` : ''}
                <select class="form-select" id="lp-status" style="width:auto;">
                    <option value="draft" ${d.status !== 'published' ? 'selected' : ''}>📝 Entwurf</option>
                    <option value="published" ${d.status === 'published' ? 'selected' : ''}>✅ Live</option>
                </select>
            </div>
            <div class="flex gap-2">
                <button class="btn btn-ghost" id="lp-cancel">Abbrechen</button>
                <button class="btn btn-primary btn-lg" id="lp-save">💾 ${isEdit ? 'Aktualisieren' : 'Seite erstellen'}</button>
            </div>
        </div>
    `);

    const state = {
        title: d.title || '',
        slug: d.slug || '',
        page_type: d.page_type || 'salespage',
        headline: d.headline || '',
        subheadline: d.subheadline || '',
        body_html: d.body_html || '',
        hero_image_url: d.hero_image_url || '',
        cta_text: d.cta_text || 'Jetzt starten',
        cta_url: d.cta_url || '',
        cta_color: d.cta_color || '#1E40AF',
        optin_enabled: !!d.optin_enabled,
        optin_headline: d.optin_headline || '',
        optin_button_text: d.optin_button_text || 'Kostenlos eintragen',
        optin_redirect_url: d.optin_redirect_url || '',
        template: d.template || 'modern',
        primary_color: d.primary_color || '#1E40AF',
        background_color: d.background_color || '#FFFFFF',
        text_color: d.text_color || '#111111',
        custom_css: d.custom_css || '',
        meta_title: d.meta_title || '',
        meta_description: d.meta_description || '',
        tracking_pixel: d.tracking_pixel || '',
    };

    function renderTab(tab) {
        const tc = document.getElementById('lp-tab-content');
        switch (tab) {
            case 'content':
                tc.innerHTML = `
                    <div class="grid-2">
                        <div class="form-group"><label class="form-label">Seiten-Titel *</label>
                            <input class="form-input" id="lp-title" value="${H.esc(state.title)}" placeholder="z.B. Mein Coaching-Programm"></div>
                        <div class="form-group"><label class="form-label">Seitentyp</label>
                            <select class="form-select" id="lp-type">
                                <option value="salespage" ${state.page_type === 'salespage' ? 'selected' : ''}>💰 Salespage</option>
                                <option value="optin" ${state.page_type === 'optin' ? 'selected' : ''}>📧 Opt-in Seite</option>
                                <option value="thankyou" ${state.page_type === 'thankyou' ? 'selected' : ''}>🙏 Danke-Seite</option>
                                <option value="vsl_page" ${state.page_type === 'vsl_page' ? 'selected' : ''}>🎬 VSL-Seite</option>
                                <option value="funnel" ${state.page_type === 'funnel' ? 'selected' : ''}>🎯 Funnel-Seite</option>
                                <option value="custom" ${state.page_type === 'custom' ? 'selected' : ''}>✏️ Custom</option>
                            </select></div>
                    </div>
                    <div class="form-group"><label class="form-label">URL-Slug</label>
                        <div class="flex items-center gap-2">
                            <span class="text-sm text-muted">${location.origin}/p/</span>
                            <input class="form-input" id="lp-slug" value="${H.esc(state.slug)}" placeholder="mein-angebot" style="flex:1;">
                        </div>
                        <div class="form-hint">Wird automatisch generiert wenn leer</div></div>
                    <div class="form-group"><label class="form-label">Headline</label>
                        <input class="form-input" id="lp-headline" value="${H.esc(state.headline)}" placeholder="Die grosse Ueberschrift" style="font-size:18px;font-weight:700;"></div>
                    <div class="form-group"><label class="form-label">Sub-Headline</label>
                        <input class="form-input" id="lp-sub" value="${H.esc(state.subheadline)}" placeholder="Untertitel oder Benefit-Statement"></div>
                    ${AdminUpload.createUploadField('lp-hero', '🖼️ Hero-Bild', 'image/*', 'Grosses Bild im Header-Bereich')}
                    <div class="form-group"><label class="form-label">Seiten-Inhalt (HTML)</label>
                        <textarea class="form-textarea" id="lp-body" rows="12" placeholder="<h2>Warum dieses Programm?</h2>&#10;<p>Hier kommt dein Verkaufstext...</p>&#10;&#10;Tipp: Die KI kann diesen Inhalt fuer dich generieren!">${H.esc(state.body_html)}</textarea>
                        <div class="form-hint">HTML erlaubt. In Zukunft: KI-Generierung per Button.</div></div>
                `;
                if (state.hero_image_url) document.getElementById('lp-hero-url').value = state.hero_image_url;
                AdminUpload.bindUpload('lp-hero', 'hero_image');
                // Auto-slug
                document.getElementById('lp-title')?.addEventListener('input', (e) => {
                    const slugField = document.getElementById('lp-slug');
                    if (!slugField.dataset.manual) {
                        slugField.value = e.target.value.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
                    }
                });
                document.getElementById('lp-slug')?.addEventListener('input', function () { this.dataset.manual = '1'; });
                break;

            case 'cta':
                tc.innerHTML = `
                    ${sectionCard('Call-to-Action Button', '🎯', `
                        <div class="grid-2">
                            <div class="form-group"><label class="form-label">Button-Text</label>
                                <input class="form-input" id="lp-cta-text" value="${H.esc(state.cta_text)}" placeholder="Jetzt starten"></div>
                            <div class="form-group"><label class="form-label">Button-Farbe</label>
                                <div class="flex items-center gap-2">
                                    <input type="color" id="lp-cta-color" value="${state.cta_color}" style="width:48px;height:36px;border:none;">
                                    <div style="background:${state.cta_color};color:#fff;padding:8px 20px;border-radius:8px;font-weight:600;font-size:13px;">${H.esc(state.cta_text || 'Jetzt starten')}</div>
                                </div></div>
                        </div>
                        <div class="form-group"><label class="form-label">CTA-Link</label>
                            <input class="form-input" id="lp-cta-url" value="${H.esc(state.cta_url)}" placeholder="https://digistore24.com/... oder /checkout"></div>
                    `)}
                    ${sectionCard('E-Mail Opt-in (optional)', '📧', `
                        ${toggleField('lp-optin', 'Opt-in Formular aktivieren', state.optin_enabled, 'Zeigt ein E-Mail-Eingabefeld + Button')}
                        <div class="form-group"><label class="form-label">Opt-in Headline</label>
                            <input class="form-input" id="lp-optin-hl" value="${H.esc(state.optin_headline)}" placeholder="Sichere dir jetzt den kostenlosen Guide!"></div>
                        <div class="form-group"><label class="form-label">Button-Text</label>
                            <input class="form-input" id="lp-optin-btn" value="${H.esc(state.optin_button_text)}"></div>
                        <div class="form-group"><label class="form-label">Redirect nach Eintragung</label>
                            <input class="form-input" id="lp-optin-redirect" value="${H.esc(state.optin_redirect_url)}" placeholder="/p/danke oder https://..."></div>
                    `)}
                `;
                break;

            case 'design':
                tc.innerHTML = `
                    <div class="form-group"><label class="form-label">Template</label>
                        <select class="form-select" id="lp-template">
                            <option value="modern" ${state.template === 'modern' ? 'selected' : ''}>🎨 Modern (Clean, minimalistisch)</option>
                            <option value="bold" ${state.template === 'bold' ? 'selected' : ''}>🔥 Bold (Auffaellig, grosse Fonts)</option>
                            <option value="classic" ${state.template === 'classic' ? 'selected' : ''}>📰 Classic (Traditionell, Longform)</option>
                            <option value="dark" ${state.template === 'dark' ? 'selected' : ''}>🌙 Dark (Dunkler Hintergrund)</option>
                            <option value="minimal" ${state.template === 'minimal' ? 'selected' : ''}>✨ Minimal (Nur Text + CTA)</option>
                        </select></div>
                    <div class="grid-3" style="grid-template-columns:1fr 1fr 1fr;">
                        <div class="form-group"><label class="form-label">Primaerfarbe</label>
                            <input type="color" id="lp-primary" value="${state.primary_color}" style="width:100%;height:40px;border:none;cursor:pointer;"></div>
                        <div class="form-group"><label class="form-label">Hintergrund</label>
                            <input type="color" id="lp-bg" value="${state.background_color}" style="width:100%;height:40px;border:none;cursor:pointer;"></div>
                        <div class="form-group"><label class="form-label">Textfarbe</label>
                            <input type="color" id="lp-textcolor" value="${state.text_color}" style="width:100%;height:40px;border:none;cursor:pointer;"></div>
                    </div>
                    <div class="form-group"><label class="form-label">Font</label>
                        <select class="form-select" id="lp-font">
                            <option value="Inter" ${state.font_family === 'Inter' ? 'selected' : ''}>Inter (Modern)</option>
                            <option value="Georgia" ${state.font_family === 'Georgia' ? 'selected' : ''}>Georgia (Elegant)</option>
                            <option value="Montserrat" ${state.font_family === 'Montserrat' ? 'selected' : ''}>Montserrat (Bold)</option>
                            <option value="system-ui" ${state.font_family === 'system-ui' ? 'selected' : ''}>System (Schnell)</option>
                        </select></div>
                    <div class="form-group"><label class="form-label">Custom CSS (optional)</label>
                        <textarea class="form-textarea" id="lp-css" rows="4" placeholder=".hero { background: linear-gradient(...) }">${H.esc(state.custom_css)}</textarea></div>
                `;
                break;

            case 'seo':
                tc.innerHTML = `
                    ${sectionCard('SEO', '🔍', `
                        <div class="form-group"><label class="form-label">Meta-Titel</label>
                            <input class="form-input" id="lp-meta-title" value="${H.esc(state.meta_title)}" placeholder="Wird in Suchmaschinen angezeigt">
                            <div class="form-hint">Leer = nutzt Seiten-Titel</div></div>
                        <div class="form-group"><label class="form-label">Meta-Beschreibung</label>
                            <textarea class="form-textarea" id="lp-meta-desc" rows="2">${H.esc(state.meta_description)}</textarea></div>
                        ${AdminUpload.createUploadField('lp-og', 'OG-Image (Social Share)', 'image/*', 'Bild fuer Facebook/LinkedIn/Twitter Shares')}
                    `)}
                    ${sectionCard('Tracking', '📊', `
                        <div class="form-group"><label class="form-label">Tracking-Pixel / Code</label>
                            <textarea class="form-textarea" id="lp-tracking" rows="4" placeholder="Facebook Pixel, Google Analytics, etc.">${H.esc(state.tracking_pixel)}</textarea>
                            <div class="form-hint">Wird im &lt;head&gt; der Seite eingefuegt</div></div>
                    `)}
                `;
                if (state.og_image_url) {
                    setTimeout(() => {
                        const el = document.getElementById('lp-og-url');
                        if (el) el.value = state.og_image_url;
                    }, 50);
                }
                break;
        }
    }

    function syncState() {
        const get = (id) => document.getElementById(id);
        if (get('lp-title')) state.title = get('lp-title').value;
        if (get('lp-slug')) state.slug = get('lp-slug').value;
        if (get('lp-type')) state.page_type = get('lp-type').value;
        if (get('lp-headline')) state.headline = get('lp-headline').value;
        if (get('lp-sub')) state.subheadline = get('lp-sub').value;
        if (get('lp-hero-url')) state.hero_image_url = get('lp-hero-url').value;
        if (get('lp-body')) state.body_html = get('lp-body').value;
        if (get('lp-cta-text')) state.cta_text = get('lp-cta-text').value;
        if (get('lp-cta-url')) state.cta_url = get('lp-cta-url').value;
        if (get('lp-cta-color')) state.cta_color = get('lp-cta-color').value;
        if (get('lp-optin')) state.optin_enabled = get('lp-optin').checked;
        if (get('lp-optin-hl')) state.optin_headline = get('lp-optin-hl').value;
        if (get('lp-optin-btn')) state.optin_button_text = get('lp-optin-btn').value;
        if (get('lp-optin-redirect')) state.optin_redirect_url = get('lp-optin-redirect').value;
        if (get('lp-template')) state.template = get('lp-template').value;
        if (get('lp-primary')) state.primary_color = get('lp-primary').value;
        if (get('lp-bg')) state.background_color = get('lp-bg').value;
        if (get('lp-textcolor')) state.text_color = get('lp-textcolor').value;
        if (get('lp-font')) state.font_family = get('lp-font').value;
        if (get('lp-css')) state.custom_css = get('lp-css').value;
        if (get('lp-meta-title')) state.meta_title = get('lp-meta-title').value;
        if (get('lp-meta-desc')) state.meta_description = get('lp-meta-desc').value;
        if (get('lp-og-url')) state.og_image_url = get('lp-og-url').value;
        if (get('lp-tracking')) state.tracking_pixel = get('lp-tracking').value;
    }

    overlay.querySelector('#lp-tabs').addEventListener('click', (e) => {
        if (!e.target.classList.contains('tab')) return;
        syncState();
        overlay.querySelectorAll('#lp-tabs .tab').forEach(t => t.classList.remove('active'));
        e.target.classList.add('active');
        renderTab(e.target.dataset.tab);
    });

    // Save
    document.getElementById('lp-save').addEventListener('click', async () => {
        syncState();
        if (!state.title) { Toast.error('Bitte Titel eingeben!'); return; }
        const payload = { ...state, status: document.getElementById('lp-status')?.value || 'draft' };

        const btn = document.getElementById('lp-save');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>';
        const res = isEdit
            ? await API.patch(`/admin/landing-pages/${pageId}`, payload)
            : await API.post('/admin/landing-pages', payload);
        btn.disabled = false; btn.textContent = '💾 ' + (isEdit ? 'Aktualisieren' : 'Seite erstellen');
        if (res) { Toast.success('Gespeichert!'); close(); if (onSave) onSave(); }
    });

    document.getElementById('lp-cancel').addEventListener('click', close);
    renderTab('content');
}
