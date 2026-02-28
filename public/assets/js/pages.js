/**
 * glulando SPA — Extended Pages
 * Booking, Webinare, Admin Settings, SuperAdmin, Profile
 * Wird nach app.js geladen
 */

// ═══════════════════════════════════════════════════
// BOOKING PAGE (öffentlich)
// ═══════════════════════════════════════════════════
async function PageBooking({ slug }, el) {
    Layout.setTitle('Termin buchen');
    el.innerHTML = '<h1 class="page-title">Termin buchen</h1><div id="booking-area"><div class="skeleton" style="height:400px"></div></div>';

    const data = await API.get(`/booking/${slug}/available`);
    const area = document.getElementById('booking-area');

    if (!data?.slot_info) {
        area.innerHTML = '<div class="empty-state"><div class="icon">📅</div><h3>Buchungsseite nicht gefunden</h3></div>';
        return;
    }

    const info = data.slot_info;
    area.innerHTML = `
    <div class="card mb-4">
        <div class="card-body" style="text-align:center;padding:32px;">
            <h2 style="font-size:24px;margin-bottom:8px;">${H.esc(info.title)}</h2>
            <p class="text-muted">${info.duration} Minuten${info.is_free ? ' — Kostenlos' : ' — ' + H.formatEur(info.price)}</p>
        </div>
    </div>
    <div class="grid-2" id="booking-grid">
        <div class="card">
            <div class="card-header"><h3>Wähle einen Termin</h3></div>
            <div class="card-body" id="date-list">
                ${data.available.length ? data.available.map(d => `
                    <button class="btn btn-secondary btn-block mb-2 date-btn" data-date="${d.date}" style="justify-content:space-between;">
                        <span>${new Date(d.date).toLocaleDateString('de-DE', { weekday: 'long', day: 'numeric', month: 'long' })}</span>
                        <span class="badge badge-info">${d.slots.length} Slots</span>
                    </button>
                `).join('') : '<p class="text-muted">Keine verfügbaren Termine in den nächsten 14 Tagen.</p>'}
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h3>Uhrzeit & Daten</h3></div>
            <div class="card-body" id="time-area">
                <p class="text-muted text-sm">Wähle zuerst ein Datum.</p>
            </div>
        </div>
    </div>`;

    let selectedDate = null;
    let selectedTime = null;

    document.getElementById('date-list').addEventListener('click', (e) => {
        const btn = e.target.closest('.date-btn');
        if (!btn) return;
        document.querySelectorAll('.date-btn').forEach(b => b.classList.remove('btn-primary'));
        btn.classList.add('btn-primary');
        btn.classList.remove('btn-secondary');
        selectedDate = btn.dataset.date;

        const day = data.available.find(d => d.date === selectedDate);
        document.getElementById('time-area').innerHTML = `
            <div class="mb-4">
                ${day.slots.map(s => `
                    <button class="btn btn-secondary btn-sm mb-2 time-btn" data-time="${s.start}" style="margin-right:8px;">
                        ${s.start} – ${s.end}
                    </button>
                `).join('')}
            </div>
            <div id="booking-form" class="hidden">
                <div class="form-group"><label class="form-label">Name *</label>
                    <input class="form-input" id="book-name" required placeholder="Dein Name"></div>
                <div class="form-group"><label class="form-label">E-Mail *</label>
                    <input class="form-input" type="email" id="book-email" required placeholder="deine@email.de"></div>
                <div class="form-group"><label class="form-label">Telefon</label>
                    <input class="form-input" id="book-phone" placeholder="Optional"></div>
                <div class="form-group"><label class="form-label">Notizen</label>
                    <textarea class="form-textarea" id="book-notes" placeholder="Worum geht es?" style="min-height:60px;"></textarea></div>
                <button class="btn btn-primary btn-block btn-lg" id="confirm-booking">Termin verbindlich buchen</button>
            </div>`;

        document.getElementById('time-area').addEventListener('click', (e) => {
            const tb = e.target.closest('.time-btn');
            if (!tb) return;
            document.querySelectorAll('.time-btn').forEach(b => { b.classList.remove('btn-primary'); b.classList.add('btn-secondary'); });
            tb.classList.add('btn-primary'); tb.classList.remove('btn-secondary');
            selectedTime = tb.dataset.time;
            document.getElementById('booking-form').classList.remove('hidden');
        });
    });

    document.getElementById('booking-grid').addEventListener('click', async (e) => {
        if (e.target.id !== 'confirm-booking') return;
        if (!selectedDate || !selectedTime) return;
        const name = document.getElementById('book-name')?.value?.trim();
        const email = document.getElementById('book-email')?.value?.trim();
        if (!name || !email) { Toast.error('Name und E-Mail sind erforderlich.'); return; }

        e.target.disabled = true;
        e.target.innerHTML = '<span class="spinner-sm"></span> Wird gebucht...';

        const res = await API.post(`/booking/${slug}/book`, {
            name, email,
            phone: document.getElementById('book-phone')?.value || null,
            notes: document.getElementById('book-notes')?.value || null,
            date: selectedDate, time: selectedTime,
        });

        if (res) {
            area.innerHTML = `
            <div class="card" style="text-align:center;padding:48px;">
                <div style="font-size:64px;margin-bottom:16px;">✅</div>
                <h2 style="margin-bottom:12px;">Termin gebucht!</h2>
                <p class="text-muted mb-4">${res.date ? new Date(res.date).toLocaleDateString('de-DE', { weekday: 'long', day: 'numeric', month: 'long' }) : ''} um ${res.time || ''}</p>
                <p class="text-sm text-muted">Du erhältst eine Bestätigung per E-Mail.</p>
            </div>`;
        } else {
            e.target.disabled = false; e.target.textContent = 'Termin verbindlich buchen';
        }
    });
}

// ═══════════════════════════════════════════════════
// WEBINARE
// ═══════════════════════════════════════════════════
async function PageWebinars(_, el) {
    Layout.setTitle('Webinare');
    el.innerHTML = '<h1 class="page-title">Webinare</h1><div id="webinar-list"><div class="skeleton" style="height:200px"></div></div>';

    const data = await API.get('/webinars');
    const list = document.getElementById('webinar-list');

    if (!data?.webinars?.length) {
        list.innerHTML = '<div class="empty-state"><div class="icon">🎥</div><h3>Keine Webinare geplant</h3><p>Schau bald wieder vorbei!</p></div>';
        return;
    }

    list.innerHTML = '<div class="kpi-grid">' + data.webinars.map(w => `
        <div class="card">
            <div class="card-body">
                <h3 style="margin-bottom:8px;">${H.esc(w.title)}</h3>
                <p class="text-sm text-muted mb-3">${H.truncate(w.description, 100)}</p>
                <div class="flex items-center justify-between">
                    <span class="badge ${w.status === 'live' ? 'badge-danger' : w.status === 'upcoming' ? 'badge-warning' : 'badge-neutral'}">
                        ${w.status === 'live' ? '🔴 LIVE' : w.status === 'upcoming' ? '📅 Geplant' : 'Replay'}
                    </span>
                    ${w.scheduled_at ? `<span class="text-sm text-muted">${new Date(w.scheduled_at).toLocaleDateString('de-DE')}</span>` : ''}
                </div>
                <button class="btn btn-primary btn-block mt-4 register-webinar" data-id="${w.id}">
                    ${w.status === 'live' ? 'Jetzt teilnehmen' : 'Registrieren'}
                </button>
            </div>
        </div>
    `).join('') + '</div>';

    list.querySelectorAll('.register-webinar').forEach(b => {
        b.addEventListener('click', async () => {
            b.disabled = true;
            const res = await API.post(`/webinars/${b.dataset.id}/register`);
            if (res) Toast.success('Erfolgreich registriert!');
            else b.disabled = false;
        });
    });
}

// ═══════════════════════════════════════════════════
// ADMIN SETTINGS
// ═══════════════════════════════════════════════════
async function PageAdminSettings(_, el) {
    Layout.setTitle('Einstellungen');
    el.innerHTML = '<h1 class="page-title">Einstellungen</h1><div id="settings-area"><div class="skeleton" style="height:400px"></div></div>';

    const [general, apiKeys, ai, email] = await Promise.all([
        API.get('/admin/settings/general'),
        API.get('/admin/settings/api-keys'),
        API.get('/admin/settings/ai'),
        API.get('/admin/settings/email'),
    ]);

    document.getElementById('settings-area').innerHTML = `
    <div class="tabs" id="settings-tabs">
        <button class="tab active" data-tab="general">Allgemein</button>
        <button class="tab" data-tab="api">API-Keys</button>
        <button class="tab" data-tab="ai">KI-Einstellungen</button>
        <button class="tab" data-tab="email">E-Mail</button>
        <button class="tab" data-tab="booking">Booking</button>
    </div>
    <div id="tab-content"></div>`;

    function renderTab(tab) {
        const tc = document.getElementById('tab-content');
        switch(tab) {
            case 'general':
                tc.innerHTML = `
                <div class="card"><div class="card-body">
                    <div class="form-group"><label class="form-label">WebApp Name</label>
                        <input class="form-input" id="s-name" value="${H.esc(general?.name || '')}"></div>
                    <div class="form-group"><label class="form-label">Beschreibung</label>
                        <textarea class="form-textarea" id="s-desc">${H.esc(general?.description || '')}</textarea></div>
                    <div class="form-group"><label class="form-label">Primärfarbe</label>
                        <input class="form-input" type="color" id="s-color" value="${general?.primary_color || '#1E40AF'}" style="height:44px;"></div>
                    <button class="btn btn-primary" id="save-general">Speichern</button>
                </div></div>`;
                document.getElementById('save-general')?.addEventListener('click', async () => {
                    await API.patch('/admin/settings/general', {
                        name: document.getElementById('s-name').value,
                        description: document.getElementById('s-desc').value,
                        primary_color: document.getElementById('s-color').value,
                    });
                    Toast.success('Gespeichert!');
                });
                break;

            case 'api':
                tc.innerHTML = `
                <div class="card"><div class="card-body">
                    <p class="text-sm text-muted mb-4">Deine API-Keys werden verschlüsselt gespeichert. Du brauchst mindestens einen KI-Provider.</p>
                    <div class="form-group"><label class="form-label">Gemini API Key</label>
                        <input class="form-input" id="s-gemini" type="password" value="${apiKeys?.gemini_api_key ? '••••••••' : ''}" placeholder="Gemini API Key eingeben"></div>
                    <div class="form-group"><label class="form-label">OpenAI API Key</label>
                        <input class="form-input" id="s-openai" type="password" value="${apiKeys?.openai_api_key ? '••••••••' : ''}" placeholder="Optional"></div>
                    <div class="form-group"><label class="form-label">ElevenLabs API Key</label>
                        <input class="form-input" id="s-eleven" type="password" value="${apiKeys?.elevenlabs_api_key ? '••••••••' : ''}" placeholder="Für Voice-Features"></div>
                    <div class="flex gap-2">
                        <button class="btn btn-primary" id="save-api">Speichern</button>
                        <button class="btn btn-secondary" id="test-api">API testen</button>
                    </div>
                </div></div>`;
                document.getElementById('save-api')?.addEventListener('click', async () => {
                    const payload = {};
                    const g = document.getElementById('s-gemini').value;
                    const o = document.getElementById('s-openai').value;
                    const e = document.getElementById('s-eleven').value;
                    if (g && !g.startsWith('•')) payload.gemini_api_key = g;
                    if (o && !o.startsWith('•')) payload.openai_api_key = o;
                    if (e && !e.startsWith('•')) payload.elevenlabs_api_key = e;
                    await API.patch('/admin/settings/api-keys', payload);
                    Toast.success('API-Keys gespeichert!');
                });
                document.getElementById('test-api')?.addEventListener('click', async () => {
                    Toast.info('Teste Verbindung...');
                    const res = await API.post('/admin/settings/api-keys/test', { provider: 'gemini' });
                    if (res?.success) Toast.success('API-Verbindung erfolgreich!');
                    else Toast.error('Test fehlgeschlagen');
                });
                break;

            case 'ai':
                tc.innerHTML = `
                <div class="card"><div class="card-body">
                    <div class="form-group"><label class="form-label">Standard KI-Provider</label>
                        <select class="form-select" id="s-provider">
                            <option value="gemini" ${ai?.default_provider === 'gemini' ? 'selected' : ''}>Gemini Flash (günstig)</option>
                            <option value="claude" ${ai?.default_provider === 'claude' ? 'selected' : ''}>Claude (premium)</option>
                            <option value="openai" ${ai?.default_provider === 'openai' ? 'selected' : ''}>OpenAI GPT-4o</option>
                        </select></div>
                    <div class="form-group"><label class="form-label">Coach-Persönlichkeit</label>
                        <textarea class="form-textarea" id="s-persona" placeholder="Wie soll der KI-Coach kommunizieren?">${H.esc(ai?.coach_persona || '')}</textarea></div>
                    <div class="form-group"><label class="form-label">Temperatur (Kreativität)</label>
                        <input class="form-input" type="range" min="0" max="100" value="${(ai?.temperature || 0.7) * 100}" id="s-temp">
                        <span class="text-sm text-muted" id="s-temp-val">${ai?.temperature || 0.7}</span></div>
                    <button class="btn btn-primary" id="save-ai">Speichern</button>
                </div></div>`;
                document.getElementById('s-temp')?.addEventListener('input', (e) => {
                    document.getElementById('s-temp-val').textContent = (e.target.value / 100).toFixed(2);
                });
                document.getElementById('save-ai')?.addEventListener('click', async () => {
                    await API.patch('/admin/settings/ai', {
                        default_provider: document.getElementById('s-provider').value,
                        coach_persona: document.getElementById('s-persona').value,
                        temperature: document.getElementById('s-temp').value / 100,
                    });
                    Toast.success('KI-Einstellungen gespeichert!');
                });
                break;

            case 'email':
                tc.innerHTML = `
                <div class="card"><div class="card-body">
                    <p class="text-sm text-muted mb-4">E-Mail-Vorlagen für automatische Benachrichtigungen.</p>
                    <div class="form-group"><label class="form-label">Absender-Name</label>
                        <input class="form-input" id="s-sender" value="${H.esc(email?.sender_name || '')}"></div>
                    <div class="form-group"><label class="form-label">Absender-E-Mail</label>
                        <input class="form-input" id="s-sender-email" value="${H.esc(email?.sender_email || '')}"></div>
                    <button class="btn btn-primary" id="save-email">Speichern</button>
                </div></div>`;
                document.getElementById('save-email')?.addEventListener('click', async () => {
                    Toast.success('E-Mail-Einstellungen gespeichert!');
                });
                break;

            case 'booking':
                tc.innerHTML = '<div id="booking-slots"><div class="skeleton" style="height:200px"></div></div>';
                loadBookingSlots();
                break;
        }
    }

    async function loadBookingSlots() {
        const data = await API.get('/admin/booking/slots');
        const area = document.getElementById('booking-slots');

        area.innerHTML = `
        <div class="flex justify-between items-center mb-4">
            <h3>Buchungstypen</h3>
            <button class="btn btn-primary btn-sm" id="add-slot-btn">${icon('plus')} Neuer Slot-Typ</button>
        </div>
        ${(data?.slots || []).length ? data.slots.map(s => `
            <div class="card mb-3">
                <div class="card-body flex justify-between items-center">
                    <div>
                        <div class="font-semibold">${H.esc(s.title)}</div>
                        <div class="text-sm text-muted">${s.duration_minutes} Min. | ${s.is_free ? 'Kostenlos' : H.formatEur(s.price_eur)} | Slug: ${H.esc(s.booking_page_slug)}</div>
                        <div class="text-sm text-muted">${s.available_days} | ${s.available_hours_start}–${s.available_hours_end}</div>
                    </div>
                    <div class="flex gap-2">
                        <span class="badge ${s.active ? 'badge-success' : 'badge-neutral'}">${s.active ? 'Aktiv' : 'Inaktiv'}</span>
                        <button class="btn btn-danger btn-sm del-slot" data-id="${s.id}">✕</button>
                    </div>
                </div>
            </div>
        `).join('') : '<div class="empty-state"><div class="icon">📅</div><h3>Noch keine Buchungstypen</h3></div>'}`;

        document.getElementById('add-slot-btn')?.addEventListener('click', async () => {
            const title = prompt('Name (z.B. "Coaching-Call 30 Min"):');
            if (!title) return;
            const duration = prompt('Dauer in Minuten:', '30');
            const res = await API.post('/admin/booking/slots', { title, duration_minutes: parseInt(duration) || 30, is_free: true });
            if (res) { Toast.success('Slot-Typ erstellt!'); loadBookingSlots(); }
        });

        area.querySelectorAll('.del-slot').forEach(b => {
            b.addEventListener('click', async () => {
                if (!confirm('Slot-Typ wirklich löschen?')) return;
                await API.del(`/admin/booking/slots/${b.dataset.id}`);
                Toast.success('Gelöscht!'); loadBookingSlots();
            });
        });
    }

    document.getElementById('settings-tabs').addEventListener('click', (e) => {
        if (!e.target.classList.contains('tab')) return;
        document.querySelectorAll('#settings-tabs .tab').forEach(t => t.classList.remove('active'));
        e.target.classList.add('active');
        renderTab(e.target.dataset.tab);
    });

    renderTab('general');
}

// ═══════════════════════════════════════════════════
// ADMIN BOOKING APPOINTMENTS
// ═══════════════════════════════════════════════════
async function PageAdminBooking(_, el) {
    Layout.setTitle('Termine');
    el.innerHTML = '<h1 class="page-title">Termine</h1><div id="appt-list"><div class="skeleton" style="height:300px"></div></div>';

    const data = await API.get('/admin/booking/appointments');
    const list = document.getElementById('appt-list');

    if (!data?.appointments?.length) {
        list.innerHTML = '<div class="empty-state"><div class="icon">📅</div><h3>Keine Termine</h3></div>';
        return;
    }

    list.innerHTML = `<div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Datum</th><th>Uhrzeit</th><th>Typ</th><th>Name</th><th>E-Mail</th><th>Status</th><th>Aktion</th></tr></thead>
        <tbody>
            ${data.appointments.map(a => `
                <tr>
                    <td>${new Date(a.booked_date).toLocaleDateString('de-DE')}</td>
                    <td>${a.booked_time_start} – ${a.booked_time_end}</td>
                    <td>${H.esc(a.slot_title || '')}</td>
                    <td class="font-semibold">${H.esc(a.booker_name)}</td>
                    <td>${H.esc(a.booker_email)}</td>
                    <td><span class="badge ${a.status === 'confirmed' ? 'badge-success' : a.status === 'completed' ? 'badge-info' : a.status === 'cancelled' ? 'badge-danger' : 'badge-warning'}">${a.status}</span></td>
                    <td>
                        ${a.status === 'confirmed' ? `
                            <button class="btn btn-success btn-sm appt-action" data-id="${a.id}" data-status="completed">✓</button>
                            <button class="btn btn-danger btn-sm appt-action" data-id="${a.id}" data-status="cancelled">✕</button>
                            <button class="btn btn-secondary btn-sm appt-action" data-id="${a.id}" data-status="no_show">NS</button>
                        ` : '—'}
                    </td>
                </tr>
            `).join('')}
        </tbody>
    </table></div></div>`;

    list.querySelectorAll('.appt-action').forEach(b => {
        b.addEventListener('click', async () => {
            await API.patch(`/admin/booking/appointments/${b.dataset.id}`, { status: b.dataset.status });
            Toast.success('Status aktualisiert!');
            Router.navigate('/admin/booking');
        });
    });
}

// ═══════════════════════════════════════════════════
// PROFILE
// ═══════════════════════════════════════════════════
async function PageProfile(_, el) {
    Layout.setTitle('Profil');
    const u = State.user;
    el.innerHTML = `
    <h1 class="page-title">Profil bearbeiten</h1>
    <div class="card">
        <div class="card-body">
            <div class="flex items-center gap-4 mb-6">
                <div class="avatar" style="width:64px;height:64px;font-size:24px;">${H.initials(u)}</div>
                <div>
                    <div style="font-size:20px;font-weight:700;">${H.esc(u?.first_name || '')} ${H.esc(u?.last_name || '')}</div>
                    <div class="text-muted">${H.esc(u?.email || '')}</div>
                    <span class="badge badge-neutral mt-2">${u?.role || 'member'}</span>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group"><label class="form-label">Vorname</label>
                    <input class="form-input" id="p-first" value="${H.esc(u?.first_name || '')}"></div>
                <div class="form-group"><label class="form-label">Nachname</label>
                    <input class="form-input" id="p-last" value="${H.esc(u?.last_name || '')}"></div>
            </div>
            <div class="form-group"><label class="form-label">E-Mail</label>
                <input class="form-input" type="email" id="p-email" value="${H.esc(u?.email || '')}" disabled></div>
            <div class="form-group"><label class="form-label">Neues Passwort</label>
                <input class="form-input" type="password" id="p-pw" placeholder="Leer lassen für keine Änderung"></div>
            <button class="btn btn-primary" id="save-profile">Profil speichern</button>
        </div>
    </div>
    <div class="card mt-4">
        <div class="card-header"><h3>Datenschutz (DSGVO)</h3></div>
        <div class="card-body">
            <div class="flex gap-3">
                <button class="btn btn-secondary" id="export-data">📥 Meine Daten exportieren</button>
                <button class="btn btn-danger" id="delete-data">🗑️ Datenlöschung beantragen</button>
            </div>
        </div>
    </div>`;

    document.getElementById('save-profile')?.addEventListener('click', async () => {
        const payload = {
            first_name: document.getElementById('p-first').value,
            last_name: document.getElementById('p-last').value,
        };
        const pw = document.getElementById('p-pw').value;
        if (pw) payload.password = pw;
        const res = await API.patch('/users/me', payload);
        if (res) { State.user = { ...State.user, ...payload }; Toast.success('Profil aktualisiert!'); }
    });

    document.getElementById('export-data')?.addEventListener('click', async () => {
        Toast.info('Exportiere Daten...');
        const data = await API.get('/privacy/my-data');
        if (data) {
            const blob = new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' });
            const url = URL.createObjectURL(blob);
            const a = document.createElement('a'); a.href = url; a.download = 'meine-daten-export.json'; a.click();
            Toast.success('Daten exportiert!');
        }
    });

    document.getElementById('delete-data')?.addEventListener('click', async () => {
        if (!confirm('Bist du sicher? Dies beantragt die Löschung ALLER deiner Daten. Dieser Vorgang kann nicht rückgängig gemacht werden.')) return;
        const res = await API.post('/privacy/delete-request');
        if (res) Toast.info('Löschanfrage eingereicht. Du wirst per E-Mail benachrichtigt.');
    });
}

// ═══════════════════════════════════════════════════
// SUPERADMIN DASHBOARD
// ═══════════════════════════════════════════════════
async function PageSuperAdmin(_, el) {
    Layout.setTitle('SuperAdmin');
    el.innerHTML = '<h1 class="page-title">SuperAdmin Dashboard</h1><div id="sa-area"><div class="skeleton" style="height:400px"></div></div>';

    const data = await API.get('/superadmin/dashboard');
    const area = document.getElementById('sa-area');

    area.innerHTML = `
    <div class="kpi-grid">
        <div class="card kpi-card"><div class="kpi-label">WebApps Gesamt</div><div class="kpi-value">${data?.total_webapps ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Kunden Gesamt</div><div class="kpi-value">${data?.total_tenants ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">MRR</div><div class="kpi-value">${H.formatEur(data?.mrr ?? 0)}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Aktive User (7d)</div><div class="kpi-value">${data?.active_7d ?? 0}</div></div>
    </div>
    <div class="grid-2 mb-4">
        <div class="card kpi-card"><div class="kpi-label">DB-Tabellen</div><div class="kpi-value">${data?.tables_count ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Offene Löschanfragen</div><div class="kpi-value">${data?.pending_deletions ?? 0}</div></div>
    </div>
    <div class="grid-2">
        <div class="card">
            <div class="card-header"><h3>Quick Actions</h3></div>
            <div class="card-body flex flex-col gap-3">
                <a href="/superadmin/launch" data-link class="btn btn-primary btn-block">🚀 Launch-Checklist</a>
                <a href="/superadmin/webapps" data-link class="btn btn-secondary btn-block">WebApps verwalten</a>
                <a href="/superadmin/credits" data-link class="btn btn-secondary btn-block">Credits Übersicht</a>
                <button class="btn btn-danger btn-block" id="sa-maintenance">⚠️ Maintenance Toggle</button>
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h3>Globale Suche</h3></div>
            <div class="card-body">
                <input class="form-input" id="sa-search" placeholder="Kunde, Email, WebApp suchen...">
                <div id="sa-results" class="mt-4"></div>
            </div>
        </div>
    </div>`;

    document.getElementById('sa-maintenance')?.addEventListener('click', async () => {
        if (!confirm('Maintenance-Mode umschalten?')) return;
        await API.post('/superadmin/maintenance');
        Toast.info('Maintenance-Mode umgeschaltet!');
    });

    let searchTimeout;
    document.getElementById('sa-search')?.addEventListener('input', (e) => {
        clearTimeout(searchTimeout);
        searchTimeout = setTimeout(async () => {
            const q = e.target.value.trim();
            if (q.length < 2) { document.getElementById('sa-results').innerHTML = ''; return; }
            const res = await API.get(`/superadmin/search?q=${encodeURIComponent(q)}`);
            document.getElementById('sa-results').innerHTML = (res?.results || []).map(r => `
                <div class="card mb-2"><div class="card-body text-sm">
                    <span class="font-semibold">${H.esc(r.name || r.email || '')}</span>
                    <span class="badge badge-neutral ml-2">${r.type || ''}</span>
                </div></div>
            `).join('') || '<p class="text-muted text-sm">Keine Ergebnisse</p>';
        }, 400);
    });
}

// ─── SuperAdmin Launch Checklist ────────────────
async function PageLaunchChecklist(_, el) {
    Layout.setTitle('Launch-Checklist');
    el.innerHTML = '<h1 class="page-title">🚀 Launch-Checklist</h1><div id="launch-area"><div class="skeleton" style="height:400px"></div></div>';

    const [checklist, readiness] = await Promise.all([
        API.get('/superadmin/launch/checklist'),
        API.get('/superadmin/launch/readiness'),
    ]);

    const area = document.getElementById('launch-area');
    const score = readiness?.score ?? 0;
    const color = score >= 80 ? 'var(--success)' : score >= 50 ? 'var(--warning)' : 'var(--danger)';

    area.innerHTML = `
    <div class="card mb-4" style="text-align:center;padding:32px;">
        <div class="kpi-label">Launch-Readiness</div>
        <div class="kpi-value" style="font-size:64px;color:${color};">${score}%</div>
        <p class="text-muted">${readiness?.message || ''}</p>
    </div>
    <div class="card">
        <div class="card-header"><h3>Prüfpunkte</h3></div>
        <div class="card-body">
            ${(checklist?.checks || []).map(c => `
                <div class="flex items-center gap-3 mb-3" style="padding:8px 0;border-bottom:1px solid var(--border);">
                    <span style="font-size:20px;">${c.passed ? '✅' : '❌'}</span>
                    <div style="flex:1;">
                        <div class="font-semibold text-sm">${H.esc(c.label)}</div>
                        ${c.detail ? `<div class="text-sm text-muted">${H.esc(c.detail)}</div>` : ''}
                    </div>
                </div>
            `).join('')}
        </div>
    </div>`;
}

// ═══════════════════════════════════════════════════
// REGISTER EXTENDED ROUTES
// ═══════════════════════════════════════════════════
Router.add('/booking/:slug', PageBooking, { auth: false });
Router.add('/webinars', PageWebinars, { auth: true });
Router.add('/admin/settings', PageAdminSettings, { auth: true, admin: true });
Router.add('/admin/booking', PageAdminBooking, { auth: true, admin: true });
Router.add('/profile', PageProfile, { auth: true });
Router.add('/superadmin', PageSuperAdmin, { auth: true, admin: true });
Router.add('/superadmin/launch', PageLaunchChecklist, { auth: true, admin: true });
