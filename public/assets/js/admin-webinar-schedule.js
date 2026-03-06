/**
 * admin-webinar-schedule.js — Evergreen Zeitplan-Verwaltung
 * Überschreibt openWebinarEditor aus admin-editors.js
 * FIX: --bg-secondary → --bg-input (Light Mode kompatibel)
 * v1.1 — 2026-03-06
 */

const ALL_DAYS = ['mon','tue','wed','thu','fri','sat','sun'];
const DAY_LABELS = {mon:'Mo',tue:'Di',wed:'Mi',thu:'Do',fri:'Fr',sat:'Sa',sun:'So'};

function openWebinarEditor(webinarId, data, onSave) {
    const d = data || {};
    const isEdit = !!webinarId;

    let schedule = { days: [...ALL_DAYS], times: ['10:00','14:00','18:00'] };
    if (d.evergreen_schedule) {
        try {
            const s = typeof d.evergreen_schedule === 'string'
                ? JSON.parse(d.evergreen_schedule) : d.evergreen_schedule;
            if (s && s.days && s.times) schedule = s;
        } catch(e) {}
    }

    const { overlay, close } = createModal(
        `🎥 ${isEdit ? 'Webinar bearbeiten' : 'Neues Evergreen-Webinar'}`,
        '800px',
        `<div class="tabs mb-4" id="we-tabs">
            <button class="tab active" data-tab="basic">📝 Grundlagen</button>
            <button class="tab" data-tab="schedule">📅 Zeitplan</button>
            <button class="tab" data-tab="cta">🎯 CTA & Angebot</button>
            <button class="tab" data-tab="chat">💬 Chat & Zuschauer</button>
        </div>
        <div id="we-tab-content"></div>
        <div class="flex justify-between items-center mt-4 pt-4" style="border-top:1px solid var(--border);">
            <div>${isEdit ? `<a href="/webinars/${webinarId}" target="_blank" class="btn btn-ghost btn-sm">👁 Vorschau</a>` : ''}</div>
            <div class="flex gap-2">
                <button class="btn btn-ghost" id="we-cancel">Abbrechen</button>
                <button class="btn btn-primary btn-lg" id="we-save">💾 ${isEdit ? 'Speichern' : 'Webinar erstellen'}</button>
            </div>
        </div>`
    );

    const state = {
        title: d.title || '',
        description: d.description || '',
        video_url: d.video_url || '',
        thumbnail_url: d.thumbnail_url || '',
        duration_minutes: d.duration_minutes || 60,
        status: d.status || 'upcoming',
        type: 'evergreen',
        cta_text: d.cta_text || 'Jetzt Platz sichern!',
        cta_button_text: d.cta_button_text || 'Jetzt kaufen',
        cta_url: d.cta_url || '',
        cta_timestamp: d.cta_timestamp || 120,
        offer_timestamp: d.offer_timestamp || 300,
        offer_title: d.offer_title || '',
        offer_price: d.offer_price || '',
        offer_url: d.offer_url || '',
        chat_enabled: d.chat_enabled !== false && d.chat_enabled !== 0,
        fake_viewer_count: d.fake_viewer_count || 87,
        exit_popup_enabled: !!d.exit_popup_enabled,
        exit_popup_text: d.exit_popup_text || 'Warte! Das Webinar läuft noch...',
        replay_available: d.replay_available !== false && d.replay_available !== 0,
        registration_required: !!d.registration_required,
    };

    // Hilfsfunktion: Section Card mit korrekten CSS-Variablen
    function _card(title, emoji, body) {
        return `<div class="card mb-4">
            <div class="card-header" style="background:var(--bg-input);">
                <h3 style="margin:0;color:var(--text);">${emoji} ${title}</h3>
            </div>
            <div class="card-body">${body}</div>
        </div>`;
    }

    function _toggle(id, label, checked, hint) {
        return `<div class="form-group">
            <label style="display:flex;align-items:center;gap:10px;cursor:pointer;padding:8px 0;">
                <input type="checkbox" id="${id}" ${checked ? 'checked' : ''} style="width:18px;height:18px;flex-shrink:0;">
                <div>
                    <div class="text-sm font-semibold" style="color:var(--text);">${label}</div>
                    ${hint ? `<div class="text-sm" style="color:var(--text-secondary);">${hint}</div>` : ''}
                </div>
            </label>
        </div>`;
    }

    function renderTimeChips() {
        const c = document.getElementById('we-times-chips');
        if (!c) return;
        c.innerHTML = schedule.times.map(t => `
            <span style="display:inline-flex;align-items:center;gap:6px;background:var(--primary);color:#fff;padding:5px 14px;border-radius:20px;font-size:14px;font-weight:600;">
                🕐 ${t}
                <button type="button" data-time="${t}" class="we-rm-time" style="background:none;border:none;color:#fff;cursor:pointer;font-size:18px;line-height:1;padding:0;margin-left:2px;opacity:0.8;">×</button>
            </span>`).join('');
        c.querySelectorAll('.we-rm-time').forEach(b => {
            b.addEventListener('click', () => {
                schedule.times = schedule.times.filter(t => t !== b.dataset.time);
                renderTimeChips();
            });
        });
    }

    async function startInstant(minutes) {
        const btnId = `we-instant-${minutes}`;
        const btn = document.getElementById(btnId);
        if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>'; }
        const scheduledAt = new Date(Date.now() + minutes * 60000).toISOString();
        const res = await API.patch(`/admin/webinars/${webinarId}`, {
            scheduled_at: scheduledAt, status: 'upcoming'
        });
        if (res) {
            Toast.success(`⚡ Webinar startet in ${minutes} Minuten!`);
            if (btn) { btn.disabled = false; btn.innerHTML = `⚡ In ${minutes} Min starten`; }
        }
    }

    function renderTab(tab) {
        const tc = document.getElementById('we-tab-content');
        switch(tab) {
            case 'basic':
                tc.innerHTML = `
                    <div class="form-group"><label class="form-label">Webinar-Titel *</label>
                        <input class="form-input" id="we-title" value="${H.esc(state.title)}" placeholder="z.B. Wie du mit KI dein Business automatisierst"></div>
                    <div class="form-group"><label class="form-label">Beschreibung</label>
                        <textarea class="form-textarea" id="we-desc" rows="3" placeholder="Worum geht es? Was lernen die Teilnehmer?">${H.esc(state.description)}</textarea></div>
                    <div class="form-group"><label class="form-label">🎬 Video-URL *</label>
                        <input class="form-input" id="we-video" value="${H.esc(state.video_url)}" placeholder="Bunny.net Stream, YouTube oder MP4-Link">
                        <div class="form-hint">Bunny.net Stream empfohlen für beste Performance</div></div>
                    ${AdminUpload.createUploadField('we-thumb','🖼️ Thumbnail','image/*','Vorschaubild in der Webinar-Liste')}
                    <div class="grid-2">
                        <div class="form-group"><label class="form-label">Dauer (Minuten)</label>
                            <input class="form-input" type="number" id="we-duration" value="${state.duration_minutes}" min="5" max="300"></div>
                        <div class="form-group"><label class="form-label">Status</label>
                            <select class="form-select" id="we-status">
                                <option value="upcoming" ${state.status === 'upcoming' ? 'selected' : ''}>🟢 Aktiv</option>
                                <option value="ended" ${state.status === 'ended' ? 'selected' : ''}>⏸️ Pausiert</option>
                            </select></div>
                    </div>`;
                setTimeout(() => {
                    if (state.thumbnail_url) {
                        const el = document.getElementById('we-thumb-url');
                        if (el) el.value = state.thumbnail_url;
                    }
                    AdminUpload.bindUpload('we-thumb', 'webinar_thumbnail');
                }, 50);
                break;

            case 'schedule':
                tc.innerHTML = `
                    <div class="card mb-4" style="border-left:4px solid #8B5CF6;background:var(--bg-input);">
                        <div class="card-body">
                            <p class="text-sm" style="color:var(--text);"><strong>💡 Evergreen-Zeitplan:</strong> Das Webinar startet automatisch zu den gewählten Zeiten — Member sehen stets die nächste verfügbare Session.</p>
                        </div>
                    </div>
                    ${_card('Wochentage', '📆', `
                        <div class="flex gap-2 flex-wrap mb-3" id="we-days">
                            ${ALL_DAYS.map(day => `<button type="button" class="btn we-day-btn ${schedule.days.includes(day) ? 'btn-primary' : 'btn-secondary'}" data-day="${day}" style="min-width:48px;">${DAY_LABELS[day]}</button>`).join('')}
                        </div>
                        <div class="flex gap-2">
                            <button type="button" class="btn btn-ghost btn-sm" id="we-days-all">Alle</button>
                            <button type="button" class="btn btn-ghost btn-sm" id="we-days-work">Mo–Fr</button>
                            <button type="button" class="btn btn-ghost btn-sm" id="we-days-none">Keine</button>
                        </div>
                    `)}
                    ${_card('Startzeiten', '🕐', `
                        <div id="we-times-chips" class="flex flex-wrap gap-2 mb-4" style="min-height:36px;"></div>
                        <div class="flex gap-2 items-center flex-wrap">
                            <input type="time" class="form-input" id="we-new-time" value="10:00" style="max-width:130px;">
                            <button type="button" class="btn btn-secondary" id="we-add-time">+ Zeit hinzufügen</button>
                        </div>
                        <div class="form-hint mt-2">Tipp: 3–4 Zeiten täglich für maximale Erreichbarkeit (z.B. 10:00, 13:00, 18:00, 21:00)</div>
                    `)}
                    ${isEdit ? _card('Spontan starten', '⚡', `
                        <p class="text-sm mb-3" style="color:var(--text-secondary);">Starte sofort eine Session — ideal für kurzfristige Aktionen ohne Zeitplan.</p>
                        <div class="flex gap-3 flex-wrap">
                            <button type="button" class="btn btn-primary" id="we-instant-15" style="flex:1;min-width:140px;">⚡ In 15 Min starten</button>
                            <button type="button" class="btn btn-primary" id="we-instant-30" style="flex:1;min-width:140px;">⚡ In 30 Min starten</button>
                        </div>
                        <div class="form-hint mt-2">Setzt den nächsten Start auf jetzt + X Minuten. Der Zeitplan bleibt erhalten.</div>
                    `) : `<div class="card" style="background:var(--bg-input);"><div class="card-body"><p class="text-sm" style="color:var(--text-secondary);">⚡ Spontan-Starten ist nach dem Erstellen des Webinars verfügbar.</p></div></div>`}
                `;
                renderTimeChips();

                document.getElementById('we-days').querySelectorAll('.we-day-btn').forEach(b => {
                    b.addEventListener('click', () => {
                        const idx = schedule.days.indexOf(b.dataset.day);
                        if (idx > -1) { schedule.days.splice(idx, 1); b.className = 'btn we-day-btn btn-secondary'; b.style.minWidth = '48px'; }
                        else { schedule.days.push(b.dataset.day); b.className = 'btn we-day-btn btn-primary'; b.style.minWidth = '48px'; }
                    });
                });
                document.getElementById('we-days-all')?.addEventListener('click', () => {
                    schedule.days = [...ALL_DAYS];
                    document.getElementById('we-days').querySelectorAll('.we-day-btn').forEach(b => { b.className = 'btn we-day-btn btn-primary'; b.style.minWidth='48px'; });
                });
                document.getElementById('we-days-work')?.addEventListener('click', () => {
                    schedule.days = ['mon','tue','wed','thu','fri'];
                    document.getElementById('we-days').querySelectorAll('.we-day-btn').forEach(b => {
                        b.className = 'btn we-day-btn ' + (['mon','tue','wed','thu','fri'].includes(b.dataset.day) ? 'btn-primary' : 'btn-secondary');
                        b.style.minWidth='48px';
                    });
                });
                document.getElementById('we-days-none')?.addEventListener('click', () => {
                    schedule.days = [];
                    document.getElementById('we-days').querySelectorAll('.we-day-btn').forEach(b => { b.className = 'btn we-day-btn btn-secondary'; b.style.minWidth='48px'; });
                });
                document.getElementById('we-add-time')?.addEventListener('click', () => {
                    const t = document.getElementById('we-new-time').value;
                    if (t && !schedule.times.includes(t)) {
                        schedule.times.push(t);
                        schedule.times.sort();
                        renderTimeChips();
                    }
                });
                document.getElementById('we-instant-15')?.addEventListener('click', () => startInstant(15));
                document.getElementById('we-instant-30')?.addEventListener('click', () => startInstant(30));
                break;

            case 'cta':
                tc.innerHTML = `
                    ${_card('Call-to-Action', '🎯', `
                        <div class="form-group"><label class="form-label">CTA-Text</label>
                            <input class="form-input" id="we-cta-text" value="${H.esc(state.cta_text)}"></div>
                        <div class="form-group"><label class="form-label">Button-Text</label>
                            <input class="form-input" id="we-cta-btn" value="${H.esc(state.cta_button_text)}"></div>
                        <div class="form-group"><label class="form-label">CTA-Link</label>
                            <input class="form-input" id="we-cta-url" value="${H.esc(state.cta_url)}" placeholder="https://..."></div>
                        <div class="form-group"><label class="form-label">Erscheint nach (Sekunden)</label>
                            <input class="form-input" type="number" id="we-cta-ts" value="${state.cta_timestamp}" min="0">
                            <div class="form-hint">0 = sofort. 120 = nach 2 Minuten.</div></div>
                    `)}
                    ${_card('Angebots-Box (optional)', '💰', `
                        <div class="form-group"><label class="form-label">Angebots-Titel</label>
                            <input class="form-input" id="we-offer-title" value="${H.esc(state.offer_title)}"></div>
                        <div class="grid-2">
                            <div class="form-group"><label class="form-label">Preis (EUR)</label>
                                <input class="form-input" type="number" id="we-offer-price" value="${state.offer_price}" step="0.01"></div>
                            <div class="form-group"><label class="form-label">Erscheint nach (Sek.)</label>
                                <input class="form-input" type="number" id="we-offer-ts" value="${state.offer_timestamp}"></div>
                        </div>
                        <div class="form-group"><label class="form-label">Angebots-URL</label>
                            <input class="form-input" id="we-offer-url" value="${H.esc(state.offer_url)}"></div>
                    `)}`;
                break;

            case 'chat':
                tc.innerHTML = `
                    ${_card('Live-Chat', '💬', _toggle('we-chat','Chat aktivieren',state.chat_enabled,'Simulierter Live-Chat erhöht Engagement & Conversion'))}
                    ${_card('Zuschauer-Zähler', '👥', `
                        <div class="form-group"><label class="form-label">Basis-Zuschauerzahl</label>
                            <input class="form-input" type="number" id="we-viewers" value="${state.fake_viewer_count}" min="0" max="5000">
                            <div class="form-hint">0 = ausblenden. Schwankt automatisch ±5 für Realismus.</div></div>
                    `)}
                    ${_card('Erweitert', '⚙️', `
                        ${_toggle('we-exit','Exit-Popup aktivieren',state.exit_popup_enabled,'Warnt User beim Verlassen der Seite')}
                        ${_toggle('we-registration','Registrierung erforderlich',state.registration_required,'')}
                        ${_toggle('we-replay','Replay verfügbar',state.replay_available,'')}
                    `)}`;
                break;
        }
    }

    function syncState() {
        const g = id => document.getElementById(id);
        if (g('we-title'))        state.title = g('we-title').value;
        if (g('we-desc'))         state.description = g('we-desc').value;
        if (g('we-video'))        state.video_url = g('we-video').value;
        if (g('we-thumb-url'))    state.thumbnail_url = g('we-thumb-url').value;
        if (g('we-duration'))     state.duration_minutes = parseInt(g('we-duration').value) || 60;
        if (g('we-status'))       state.status = g('we-status').value;
        if (g('we-cta-text'))     state.cta_text = g('we-cta-text').value;
        if (g('we-cta-btn'))      state.cta_button_text = g('we-cta-btn').value;
        if (g('we-cta-url'))      state.cta_url = g('we-cta-url').value;
        if (g('we-cta-ts'))       state.cta_timestamp = parseInt(g('we-cta-ts').value) || 0;
        if (g('we-offer-title'))  state.offer_title = g('we-offer-title').value;
        if (g('we-offer-price'))  state.offer_price = parseFloat(g('we-offer-price').value) || null;
        if (g('we-offer-ts'))     state.offer_timestamp = parseInt(g('we-offer-ts').value) || 0;
        if (g('we-offer-url'))    state.offer_url = g('we-offer-url').value;
        if (g('we-chat'))         state.chat_enabled = g('we-chat').checked;
        if (g('we-viewers'))      state.fake_viewer_count = parseInt(g('we-viewers').value) || 0;
        if (g('we-exit'))         state.exit_popup_enabled = g('we-exit').checked;
        if (g('we-registration')) state.registration_required = g('we-registration').checked;
        if (g('we-replay'))       state.replay_available = g('we-replay').checked;
    }

    overlay.querySelector('#we-tabs').addEventListener('click', e => {
        if (!e.target.classList.contains('tab')) return;
        syncState();
        overlay.querySelectorAll('#we-tabs .tab').forEach(t => t.classList.remove('active'));
        e.target.classList.add('active');
        renderTab(e.target.dataset.tab);
    });

    document.getElementById('we-save').addEventListener('click', async () => {
        syncState();
        if (!state.title.trim()) { Toast.error('Bitte Titel eingeben!'); return; }
        if (!schedule.times.length) { Toast.error('Mindestens eine Startzeit erforderlich!'); return; }
        if (!schedule.days.length) { Toast.error('Mindestens einen Wochentag auswählen!'); return; }

        const payload = { ...state, evergreen_schedule: JSON.stringify(schedule) };
        const btn = document.getElementById('we-save');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> Speichern...';
        const res = isEdit
            ? await API.patch(`/admin/webinars/${webinarId}`, payload)
            : await API.post('/admin/webinars', payload);
        btn.disabled = false;
        btn.innerHTML = '💾 ' + (isEdit ? 'Speichern' : 'Webinar erstellen');
        if (res) { Toast.success(isEdit ? 'Webinar aktualisiert!' : 'Webinar erstellt!'); close(); if (onSave) onSave(); }
    });

    document.getElementById('we-cancel').addEventListener('click', close);
    renderTab('basic');
}
