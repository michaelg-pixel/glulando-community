/**
 * admin-webinar-schedule.js — Evergreen Webinar Step-Wizard
 * v2.0 — Multi-Step Flow mit Weiter/Zur\u00fcck + Zwischenspeicherung
 * \u00dcberschreibt openWebinarEditor aus admin-editors.js
 */

const ALL_DAYS = ['mon','tue','wed','thu','fri','sat','sun'];
const DAY_LABELS = {mon:'Mo',tue:'Di',wed:'Mi',thu:'Do',fri:'Fr',sat:'Sa',sun:'So'};
const WE_STEPS = [
    { id:'basic', label:'Grundlagen', icon:'\ud83d\udcdd' },
    { id:'schedule', label:'Zeitplan', icon:'\ud83d\udcc5' },
    { id:'cta', label:'CTA & Angebot', icon:'\ud83c\udfaf' },
    { id:'chat', label:'Chat & Extras', icon:'\ud83d\udcac' }
];

function openWebinarEditor(webinarId, data, onSave) {
    const d = data || {};
    const isEdit = !!webinarId;
    let currentStep = 0;

    let schedule = { days: [...ALL_DAYS], times: ['10:00','14:00','18:00'] };
    if (d.evergreen_schedule) {
        try {
            const s = typeof d.evergreen_schedule === 'string' ? JSON.parse(d.evergreen_schedule) : d.evergreen_schedule;
            if (s && s.days && s.times) schedule = s;
        } catch(e) {}
    }

    const { overlay, close } = createModal(
        `\ud83c\udfac ${isEdit ? 'Webinar bearbeiten' : 'Neues Evergreen-Webinar'}`,
        '800px',
        `<div id="we-progress" style="display:flex;gap:4px;margin-bottom:20px;"></div>
        <div id="we-tab-content"></div>
        <div style="border-top:1px solid var(--border);padding-top:16px;margin-top:20px;display:flex;justify-content:space-between;align-items:center;">
            <button class="btn btn-ghost" id="we-cancel">Abbrechen</button>
            <div class="flex gap-2">
                <button class="btn btn-secondary" id="we-back" style="display:none;">\u2190 Zur\u00fcck</button>
                <button class="btn btn-primary btn-lg" id="we-next">Weiter \u2192</button>
            </div>
        </div>`
    );

    const state = {
        title: d.title || '', description: d.description || '',
        video_url: d.video_url || '', thumbnail_url: d.thumbnail_url || '',
        duration_minutes: d.duration_minutes || 60, status: d.status || 'upcoming',
        type: 'evergreen',
        cta_text: d.cta_text || 'Jetzt Platz sichern!',
        cta_button_text: d.cta_button_text || 'Jetzt kaufen',
        cta_url: d.cta_url || '', cta_timestamp: d.cta_timestamp || 120,
        offer_timestamp: d.offer_timestamp || 300, offer_title: d.offer_title || '',
        offer_price: d.offer_price || '', offer_url: d.offer_url || '',
        chat_enabled: d.chat_enabled !== false && d.chat_enabled !== 0,
        fake_viewer_count: d.fake_viewer_count || 87,
        exit_popup_enabled: !!d.exit_popup_enabled,
        exit_popup_text: d.exit_popup_text || 'Warte! Das Webinar l\u00e4uft noch...',
        replay_available: d.replay_available !== false && d.replay_available !== 0,
        registration_required: !!d.registration_required,
    };

    function _card(title, emoji, body) {
        return `<div class="card mb-4"><div class="card-header" style="background:var(--bg-input);"><h3 style="margin:0;color:var(--text);">${emoji} ${title}</h3></div><div class="card-body">${body}</div></div>`;
    }
    function _toggle(id, label, checked, hint) {
        return `<div class="form-group"><label style="display:flex;align-items:center;gap:10px;cursor:pointer;padding:8px 0;"><input type="checkbox" id="${id}" ${checked?'checked':''} style="width:18px;height:18px;flex-shrink:0;"><div><div class="text-sm font-semibold" style="color:var(--text);">${label}</div>${hint?`<div class="text-sm" style="color:var(--text-secondary);">${hint}</div>`:''}</div></label></div>`;
    }

    function renderProgress() {
        const wrap = document.getElementById('we-progress');
        if (!wrap) return;
        wrap.innerHTML = WE_STEPS.map((s, i) => {
            const done = i < currentStep, active = i === currentStep;
            const bg = done ? 'var(--primary)' : active ? 'var(--primary)' : 'var(--bg-input)';
            const color = done || active ? '#fff' : 'var(--text-secondary)';
            const opacity = done ? '0.7' : '1';
            return `<div style="flex:1;text-align:center;opacity:${opacity};">
                <div style="height:4px;border-radius:2px;background:${bg};margin-bottom:6px;"></div>
                <div style="font-size:11px;color:${active?'var(--primary)':'var(--text-secondary)'};font-weight:${active?'700':'400'};">${s.icon} ${s.label}</div>
            </div>`;
        }).join('');
    }

    function renderTimeChips() {
        const c = document.getElementById('we-times-chips');
        if (!c) return;
        c.innerHTML = schedule.times.map(t => `
            <span style="display:inline-flex;align-items:center;gap:6px;background:var(--primary);color:#fff;padding:5px 14px;border-radius:20px;font-size:14px;font-weight:600;">
                \ud83d\udd50 ${t}
                <button type="button" data-time="${t}" class="we-rm-time" style="background:none;border:none;color:#fff;cursor:pointer;font-size:18px;line-height:1;padding:0;margin-left:2px;opacity:0.8;">\u00d7</button>
            </span>`).join('');
        c.querySelectorAll('.we-rm-time').forEach(b => {
            b.addEventListener('click', () => { schedule.times = schedule.times.filter(t => t !== b.dataset.time); renderTimeChips(); });
        });
    }

    function renderStep() {
        const tc = document.getElementById('we-tab-content');
        if (!tc) return;
        renderProgress();

        const backBtn = document.getElementById('we-back');
        const nextBtn = document.getElementById('we-next');
        backBtn.style.display = currentStep > 0 ? '' : 'none';
        const isLast = currentStep === WE_STEPS.length - 1;
        nextBtn.textContent = isLast ? `\ud83d\udcbe ${isEdit ? 'Speichern' : 'Webinar erstellen'}` : 'Weiter \u2192';
        nextBtn.className = isLast ? 'btn btn-primary btn-lg' : 'btn btn-primary';

        switch(WE_STEPS[currentStep].id) {
            case 'basic':
                tc.innerHTML = `
                    <div class="form-group"><label class="form-label">Webinar-Titel *</label>
                        <input class="form-input" id="we-title" value="${H.esc(state.title)}" placeholder="z.B. Wie du mit KI dein Business automatisierst"></div>
                    <div class="form-group"><label class="form-label">Beschreibung</label>
                        <textarea class="form-textarea" id="we-desc" rows="3" placeholder="Worum geht es?">${H.esc(state.description)}</textarea></div>
                    <div class="form-group"><label class="form-label">\ud83c\udfac Video-URL *</label>
                        <input class="form-input" id="we-video" value="${H.esc(state.video_url)}" placeholder="Bunny.net Stream, YouTube oder MP4-Link">
                        <div class="form-hint">Bunny.net Stream empfohlen f\u00fcr beste Performance</div></div>
                    ${AdminUpload.createUploadField('we-thumb','\ud83d\uddbc\ufe0f Thumbnail','image/*','Vorschaubild in der Webinar-Liste')}
                    <div class="grid-2">
                        <div class="form-group"><label class="form-label">Dauer (Minuten)</label>
                            <input class="form-input" type="number" id="we-duration" value="${state.duration_minutes}" min="5" max="300"></div>
                        <div class="form-group"><label class="form-label">Status</label>
                            <select class="form-select" id="we-status">
                                <option value="upcoming" ${state.status==='upcoming'?'selected':''}>🟢 Aktiv</option>
                                <option value="ended" ${state.status==='ended'?'selected':''}>⏸️ Pausiert</option>
                            </select></div>
                    </div>`;
                setTimeout(() => {
                    if (state.thumbnail_url) { const el = document.getElementById('we-thumb-url'); if (el) el.value = state.thumbnail_url; }
                    AdminUpload.bindUpload('we-thumb', 'webinar_thumbnail');
                }, 50);
                break;

            case 'schedule':
                tc.innerHTML = `
                    <div class="card mb-4" style="border-left:4px solid #8B5CF6;background:var(--bg-input);">
                        <div class="card-body"><p class="text-sm" style="color:var(--text);"><strong>\ud83d\udca1 Evergreen-Zeitplan:</strong> Das Webinar startet automatisch zu den gew\u00e4hlten Zeiten.</p></div>
                    </div>
                    ${_card('Wochentage', '\ud83d\udcc6', `
                        <div class="flex gap-2 flex-wrap mb-3" id="we-days">
                            ${ALL_DAYS.map(day => `<button type="button" class="btn we-day-btn ${schedule.days.includes(day)?'btn-primary':'btn-secondary'}" data-day="${day}" style="min-width:48px;">${DAY_LABELS[day]}</button>`).join('')}
                        </div>
                        <div class="flex gap-2">
                            <button type="button" class="btn btn-ghost btn-sm" id="we-days-all">Alle</button>
                            <button type="button" class="btn btn-ghost btn-sm" id="we-days-work">Mo\u2013Fr</button>
                            <button type="button" class="btn btn-ghost btn-sm" id="we-days-none">Keine</button>
                        </div>
                    `)}
                    ${_card('Startzeiten', '\ud83d\udd50', `
                        <div id="we-times-chips" class="flex flex-wrap gap-2 mb-4" style="min-height:36px;"></div>
                        <div class="flex gap-2 items-center flex-wrap">
                            <input type="time" class="form-input" id="we-new-time" value="10:00" style="max-width:130px;">
                            <button type="button" class="btn btn-secondary" id="we-add-time">+ Zeit hinzuf\u00fcgen</button>
                        </div>
                        <div class="form-hint mt-2">Tipp: 3\u20134 Zeiten t\u00e4glich f\u00fcr maximale Erreichbarkeit</div>
                    `)}`;
                renderTimeChips();
                document.getElementById('we-days')?.querySelectorAll('.we-day-btn').forEach(b => {
                    b.addEventListener('click', () => {
                        const idx = schedule.days.indexOf(b.dataset.day);
                        if (idx > -1) { schedule.days.splice(idx,1); b.className='btn we-day-btn btn-secondary'; }
                        else { schedule.days.push(b.dataset.day); b.className='btn we-day-btn btn-primary'; }
                        b.style.minWidth='48px';
                    });
                });
                const setDays = (days) => { schedule.days=[...days]; document.getElementById('we-days')?.querySelectorAll('.we-day-btn').forEach(b => { b.className='btn we-day-btn '+(days.includes(b.dataset.day)?'btn-primary':'btn-secondary'); b.style.minWidth='48px'; }); };
                document.getElementById('we-days-all')?.addEventListener('click', () => setDays(ALL_DAYS));
                document.getElementById('we-days-work')?.addEventListener('click', () => setDays(['mon','tue','wed','thu','fri']));
                document.getElementById('we-days-none')?.addEventListener('click', () => setDays([]));
                document.getElementById('we-add-time')?.addEventListener('click', () => {
                    const t = document.getElementById('we-new-time')?.value;
                    if (t && !schedule.times.includes(t)) { schedule.times.push(t); schedule.times.sort(); renderTimeChips(); }
                });
                break;

            case 'cta':
                tc.innerHTML = `
                    ${_card('Call-to-Action', '\ud83c\udfaf', `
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
                    ${_card('Angebots-Box (optional)', '\ud83d\udcb0', `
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
                    ${_card('Live-Chat', '\ud83d\udcac', _toggle('we-chat','Chat aktivieren',state.chat_enabled,'Simulierter Live-Chat erh\u00f6ht Engagement & Conversion'))}
                    ${_card('Zuschauer-Z\u00e4hler', '\ud83d\udc65', `
                        <div class="form-group"><label class="form-label">Basis-Zuschauerzahl</label>
                            <input class="form-input" type="number" id="we-viewers" value="${state.fake_viewer_count}" min="0" max="5000">
                            <div class="form-hint">0 = ausblenden. Schwankt automatisch \u00b15 f\u00fcr Realismus.</div></div>
                    `)}
                    ${_card('Erweitert', '\u2699\ufe0f', `
                        ${_toggle('we-exit','Exit-Popup aktivieren',state.exit_popup_enabled,'Warnt User beim Verlassen der Seite')}
                        ${_toggle('we-registration','Registrierung erforderlich',state.registration_required,'')}
                        ${_toggle('we-replay','Replay verf\u00fcgbar',state.replay_available,'')}
                    `)}`;
                break;
        }
        // Scroll to top of modal
        tc.scrollIntoView({ behavior: 'smooth', block: 'start' });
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

    function validateStep() {
        if (currentStep === 0) {
            if (!state.title.trim()) { Toast.error('Bitte Titel eingeben!'); return false; }
        }
        if (currentStep === 1) {
            if (!schedule.times.length) { Toast.error('Mindestens eine Startzeit!'); return false; }
            if (!schedule.days.length) { Toast.error('Mindestens einen Wochentag!'); return false; }
        }
        return true;
    }

    async function saveWebinar() {
        const payload = { ...state, evergreen_schedule: JSON.stringify(schedule) };
        const btn = document.getElementById('we-next');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> Speichern...';
        const res = isEdit
            ? await API.patch(`/admin/webinars/${webinarId}`, payload)
            : await API.post('/admin/webinars', payload);
        btn.disabled = false;
        btn.textContent = `\ud83d\udcbe ${isEdit ? 'Speichern' : 'Webinar erstellen'}`;
        if (res) { Toast.success(isEdit ? 'Webinar aktualisiert!' : 'Webinar erstellt!'); close(); if (onSave) onSave(); }
    }

    document.getElementById('we-next').addEventListener('click', () => {
        syncState();
        if (!validateStep()) return;
        if (currentStep === WE_STEPS.length - 1) { saveWebinar(); return; }
        currentStep++;
        renderStep();
    });

    document.getElementById('we-back').addEventListener('click', () => {
        if (currentStep <= 0) return;
        syncState();
        currentStep--;
        renderStep();
    });

    document.getElementById('we-cancel').addEventListener('click', close);
    renderStep();
}
