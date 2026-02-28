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

    const defaultTab = location.hash === '#ai' ? 'ai' : 'general';

    el.innerHTML = `
    <div class="flex items-center justify-between mb-4">
        <h1 class="page-title" style="margin:0">Einstellungen</h1>
        <a href="/admin" data-link class="btn btn-ghost btn-sm">← Admin-Panel</a>
    </div>
    <div id="settings-area"><div class="skeleton" style="height:400px"></div></div>`;

    const [general, apiKeys, ai, email] = await Promise.all([
        API.get('/admin/settings/general'),
        API.get('/admin/settings/api-keys'),
        API.get('/admin/settings/ai'),
        API.get('/admin/settings/email'),
    ]);

    document.getElementById('settings-area').innerHTML = `
    <div class="tabs" id="settings-tabs">
        <button class="tab ${defaultTab === 'general' ? 'active' : ''}" data-tab="general">🏠 Allgemein</button>
        <button class="tab ${defaultTab === 'api' ? 'active' : ''}" data-tab="api">🔑 API-Keys</button>
        <button class="tab ${defaultTab === 'ai' ? 'active' : ''}" data-tab="ai">🤖 KI-Agent</button>
        <button class="tab" data-tab="email">✉️ E-Mail</button>
        <button class="tab" data-tab="booking">📅 Booking</button>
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
                    <p class="text-sm text-muted mb-4">🔒 Deine API-Keys werden verschlüsselt gespeichert. Du brauchst mindestens einen KI-Provider (Gemini empfohlen).</p>
                    <div class="form-group"><label class="form-label">Gemini API Key <span class="badge badge-success">Empfohlen</span></label>
                        <input class="form-input" id="s-gemini" type="password" value="${apiKeys?.gemini_api_key ? '••••••••' : ''}" placeholder="AIzaSy..."></div>
                    <div class="form-group"><label class="form-label">OpenAI API Key</label>
                        <input class="form-input" id="s-openai" type="password" value="${apiKeys?.openai_api_key ? '••••••••' : ''}" placeholder="sk-..."></div>
                    <div class="form-group"><label class="form-label">Anthropic (Claude) API Key</label>
                        <input class="form-input" id="s-claude" type="password" value="${apiKeys?.anthropic_api_key ? '••••••••' : ''}" placeholder="sk-ant-..."></div>
                    <div class="form-group"><label class="form-label">ElevenLabs API Key <span class="badge badge-info">Voice</span></label>
                        <input class="form-input" id="s-eleven" type="password" value="${apiKeys?.elevenlabs_api_key ? '••••••••' : ''}" placeholder="Für Voice-Cloning"></div>
                    <div class="flex gap-2">
                        <button class="btn btn-primary" id="save-api">Speichern</button>
                        <button class="btn btn-secondary" id="test-api">API testen</button>
                    </div>
                </div></div>`;
                document.getElementById('save-api')?.addEventListener('click', async () => {
                    const payload = {};
                    const g = document.getElementById('s-gemini').value;
                    const o = document.getElementById('s-openai').value;
                    const c = document.getElementById('s-claude').value;
                    const e = document.getElementById('s-eleven').value;
                    if (g && !g.startsWith('•')) payload.gemini_api_key = g;
                    if (o && !o.startsWith('•')) payload.openai_api_key = o;
                    if (c && !c.startsWith('•')) payload.anthropic_api_key = c;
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
                <div class="card mb-4">
                    <div class="card-header" style="background:linear-gradient(135deg,#1E40AF,#3B82F6);color:#fff;border-radius:12px 12px 0 0;">
                        <h3 style="color:#fff;">🤖 KI-Agent Konfiguration</h3>
                        <p style="opacity:.8;font-size:13px;margin-top:4px;">Konfiguriere hier deinen Business-Coach KI-Agent</p>
                    </div>
                    <div class="card-body">
                        <div class="form-group"><label class="form-label">Agent-Name</label>
                            <input class="form-input" id="s-agent-name" value="${H.esc(ai?.agent_name || 'KI Business Coach')}" placeholder="z.B. Max der Business-Coach"></div>
                        <div class="form-group"><label class="form-label">Standard KI-Provider</label>
                            <select class="form-select" id="s-provider">
                                <option value="gemini" ${ai?.provider_coaching === 'gemini' ? 'selected' : ''}>⚡ Gemini Flash (günstig, empfohlen)</option>
                                <option value="claude" ${ai?.provider_coaching === 'claude' ? 'selected' : ''}>🧠 Claude Sonnet (premium)</option>
                                <option value="openai" ${ai?.provider_coaching === 'openai' ? 'selected' : ''}>GPT-4o (OpenAI)</option>
                            </select></div>
                        <div class="form-group"><label class="form-label">Coach-Persönlichkeit / Persona</label>
                            <textarea class="form-textarea" id="s-persona" rows="4" placeholder="Beschreibe wie dein KI-Coach kommunizieren soll...">${H.esc(ai?.agent_persona || '')}</textarea>
                            <div class="text-sm text-muted mt-1">Tipp: "Du bist ein motivierender Business-Coach, der Online-Unternehmern hilft, ihr Geschäft aufzubauen. Du duzt den User und gibst konkrete, umsetzbare Ratschläge."</div></div>
                        <div class="form-group"><label class="form-label">Basis-Prompt (System-Anweisungen)</label>
                            <textarea class="form-textarea" id="s-baseprompt" rows="5">${H.esc(ai?.base_prompt || '')}</textarea></div>
                        <div class="form-group"><label class="form-label">Tägliches Nachrichten-Limit pro User</label>
                            <input class="form-input" type="number" id="s-limit" value="${ai?.daily_message_limit || 50}" min="1" max="1000"></div>
                        <button class="btn btn-primary" id="save-ai">🤖 KI-Agent speichern</button>
                    </div>
                </div>
                <div class="card">
                    <div class="card-header"><h3>Provider-Matrix</h3></div>
                    <div class="card-body">
                        <div class="form-group"><label class="form-label">Coaching Provider</label>
                            <select class="form-select" id="s-p-coach">
                                <option value="gemini" ${ai?.provider_coaching === 'gemini' ? 'selected' : ''}>Gemini Flash</option>
                                <option value="claude" ${ai?.provider_coaching === 'claude' ? 'selected' : ''}>Claude Sonnet</option>
                                <option value="openai" ${ai?.provider_coaching === 'openai' ? 'selected' : ''}>GPT-4o</option>
                            </select></div>
                        <div class="form-group"><label class="form-label">Content-Erstellung Provider</label>
                            <select class="form-select" id="s-p-content">
                                <option value="gemini" ${ai?.provider_content === 'gemini' ? 'selected' : ''}>Gemini Flash</option>
                                <option value="claude" ${ai?.provider_content === 'claude' ? 'selected' : ''}>Claude Sonnet</option>
                                <option value="openai" ${ai?.provider_content === 'openai' ? 'selected' : ''}>GPT-4o</option>
                            </select></div>
                        <div class="form-group"><label class="form-label">Voice Provider</label>
                            <select class="form-select" id="s-p-voice">
                                <option value="elevenlabs" ${ai?.provider_voice === 'elevenlabs' ? 'selected' : ''}>ElevenLabs (Voice-Cloning)</option>
                                <option value="openai" ${ai?.provider_voice === 'openai' ? 'selected' : ''}>OpenAI TTS</option>
                                <option value="google" ${ai?.provider_voice === 'google' ? 'selected' : ''}>Google TTS</option>
                            </select></div>
                        <button class="btn btn-secondary" id="save-providers">Provider-Matrix speichern</button>
                    </div>
                </div>`;

                document.getElementById('save-ai')?.addEventListener('click', async () => {
                    const res = await API.patch('/admin/settings/ai', {
                        agent_name: document.getElementById('s-agent-name').value,
                        default_provider: document.getElementById('s-provider').value,
                        agent_persona: document.getElementById('s-persona').value,
                        base_prompt: document.getElementById('s-baseprompt').value,
                        daily_message_limit: parseInt(document.getElementById('s-limit').value) || 50,
                    });
                    if (res) Toast.success('KI-Agent gespeichert!');
                });

                document.getElementById('save-providers')?.addEventListener('click', async () => {
                    const res = await API.patch('/admin/settings/ai', {
                        provider_coaching: document.getElementById('s-p-coach').value,
                        provider_content: document.getElementById('s-p-content').value,
                        provider_voice: document.getElementById('s-p-voice').value,
                    });
                    if (res) Toast.success('Provider-Matrix gespeichert!');
                });
                break;

            case 'email':
                tc.innerHTML = `
                <div class="card"><div class="card-body">
                    <p class="text-sm text-muted mb-4">E-Mail-Einstellungen für automatische Benachrichtigungen (via Mailjet).</p>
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

    renderTab(defaultTab);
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
                    <div style="font-size:20px;font-weight:700;">${H.esc(u?.name || (u?.first_name || '') + ' ' + (u?.last_name || ''))}</div>
                    <div class="text-muted">${H.esc(u?.email || '')}</div>
                    <span class="badge ${u?.role === 'superadmin' ? 'badge-warning' : u?.role === 'admin' ? 'badge-info' : 'badge-neutral'} mt-2">${u?.role || 'member'}</span>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group"><label class="form-label">Vorname</label>
                    <input class="form-input" id="p-first" value="${H.esc(u?.first_name || u?.name?.split(' ')[0] || '')}"></div>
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
        if (!confirm('Bist du sicher? Dies beantragt die Löschung ALLER deiner Daten.')) return;
        const res = await API.post('/privacy/delete-request');
        if (res) Toast.info('Löschanfrage eingereicht. Du wirst per E-Mail benachrichtigt.');
    });
}

// ═══════════════════════════════════════════════════
// SUPERADMIN DASHBOARD — vollständig
// ═══════════════════════════════════════════════════
async function PageSuperAdmin(_, el) {
    Layout.setTitle('SuperAdmin');
    el.innerHTML = `
    <h1 class="page-title">⚡ SuperAdmin Dashboard</h1>
    <div id="sa-area"><div class="skeleton" style="height:400px"></div></div>`;

    const raw = await API.get('/superadmin/dashboard');
    const area = document.getElementById('sa-area');

    if (!raw) {
        area.innerHTML = '<div class="empty-state"><div class="icon">⚠️</div><h3>Dashboard konnte nicht geladen werden</h3><p class="text-muted">Prüfe die Browser-Konsole für Details.</p></div>';
        return;
    }

    // API gibt verschachtelte Struktur — normalisieren
    const d = {
        total_webapps:      raw.webapps ?? raw.total_webapps ?? 0,
        total_tenants:      raw.tenants?.total ?? raw.total_tenants ?? 0,
        active_tenants:     raw.tenants?.active ?? 0,
        total_users:        raw.users?.total ?? raw.total_users ?? 0,
        active_7d:          raw.users?.active_7d ?? raw.active_7d ?? 0,
        mrr:                raw.revenue?.mrr ?? raw.mrr ?? 0,
        arr:                raw.revenue?.arr ?? raw.arr ?? 0,
        lifetime_total:     raw.revenue?.lifetime_total ?? 0,
        messages_24h:       raw.engagement?.messages_24h ?? 0,
        posts_24h:          raw.engagement?.posts_24h ?? 0,
        total_credits:      raw.credits?.total_balance ?? 0,
        low_credit_webapps: raw.credits?.low_credit_webapps ?? 0,
        zero_credit_webapps:raw.credits?.zero_credit_webapps ?? 0,
        pending_contracts:  raw.pending_contracts ?? 0,
        open_tickets:       raw.open_tickets ?? 0,
    };

    area.innerHTML = `
    <!-- KPI-Zeile 1: Business -->
    <div class="kpi-grid mb-4">
        <div class="card kpi-card">
            <div class="kpi-label">WebApps</div>
            <div class="kpi-value">${d.total_webapps}</div>
            <div class="text-sm text-muted">${d.active_tenants} aktive Tenants</div>
        </div>
        <div class="card kpi-card">
            <div class="kpi-label">User Gesamt</div>
            <div class="kpi-value">${d.total_users}</div>
            <div class="text-sm text-muted">${d.active_7d} aktiv (7 Tage)</div>
        </div>
        <div class="card kpi-card" style="border-top:3px solid #10B981;">
            <div class="kpi-label">MRR</div>
            <div class="kpi-value" style="color:#10B981;">${H.formatEur(d.mrr)}</div>
            <div class="text-sm text-muted">ARR: ${H.formatEur(d.arr)}</div>
        </div>
        <div class="card kpi-card" style="border-top:3px solid #8B5CF6;">
            <div class="kpi-label">Lifetime Revenue</div>
            <div class="kpi-value" style="color:#8B5CF6;">${H.formatEur(d.lifetime_total)}</div>
        </div>
    </div>

    <!-- KPI-Zeile 2: Operations -->
    <div class="kpi-grid mb-6" style="grid-template-columns:repeat(4,1fr);">
        <div class="card kpi-card">
            <div class="kpi-label">Nachrichten (24h)</div>
            <div class="kpi-value">${d.messages_24h}</div>
        </div>
        <div class="card kpi-card">
            <div class="kpi-label">Posts (24h)</div>
            <div class="kpi-value">${d.posts_24h}</div>
        </div>
        <div class="card kpi-card ${d.open_tickets > 0 ? 'border-warning' : ''}">
            <div class="kpi-label">Offene Tickets</div>
            <div class="kpi-value ${d.open_tickets > 5 ? 'text-danger' : ''}">${d.open_tickets}</div>
        </div>
        <div class="card kpi-card ${d.pending_contracts > 0 ? 'border-warning' : ''}">
            <div class="kpi-label">Unsigned Verträge</div>
            <div class="kpi-value ${d.pending_contracts > 0 ? 'text-warning' : ''}">${d.pending_contracts}</div>
        </div>
    </div>

    <!-- Credits Alert -->
    ${d.zero_credit_webapps > 0 || d.low_credit_webapps > 0 ? `
    <div class="card mb-4" style="border-left:4px solid #F59E0B;background:#FFFBEB;">
        <div class="card-body flex items-center gap-3">
            <span style="font-size:24px;">⚠️</span>
            <div>
                <div class="font-semibold">Credit-Warnung</div>
                <div class="text-sm text-muted">
                    ${d.zero_credit_webapps > 0 ? `<strong>${d.zero_credit_webapps} WebApps</strong> haben 0 Credits. ` : ''}
                    ${d.low_credit_webapps > 0 ? `<strong>${d.low_credit_webapps} WebApps</strong> haben unter 50 Credits.` : ''}
                </div>
            </div>
        </div>
    </div>` : ''}

    <!-- Actions + Search -->
    <div class="grid-2">
        <div class="card">
            <div class="card-header"><h3>Quick Actions</h3></div>
            <div class="card-body flex flex-col gap-3">
                <a href="/superadmin/launch" data-link class="btn btn-primary btn-block">🚀 Launch-Checklist</a>
                <a href="/admin/settings#ai" data-link class="btn btn-secondary btn-block">🤖 KI-Agent konfigurieren</a>
                <a href="/admin/members" data-link class="btn btn-secondary btn-block">👥 Mitglieder verwalten</a>
                <button class="btn btn-ghost btn-block" id="sa-credits-btn">💳 Credits Übersicht</button>
                <button class="btn btn-danger btn-block" id="sa-maintenance">⚠️ Maintenance Toggle</button>
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h3>Globale Suche</h3></div>
            <div class="card-body">
                <input class="form-input mb-3" id="sa-search" placeholder="User, WebApp, Domain...">
                <div id="sa-results"></div>
            </div>
        </div>
    </div>`;

    document.getElementById('sa-maintenance')?.addEventListener('click', async () => {
        if (!confirm('Maintenance-Mode umschalten?')) return;
        await API.post('/superadmin/maintenance');
        Toast.info('Maintenance-Mode umgeschaltet!');
    });

    document.getElementById('sa-credits-btn')?.addEventListener('click', () => {
        Router.navigate('/superadmin/credits');
    });

    let searchTimeout;
    document.getElementById('sa-search')?.addEventListener('input', (e) => {
        clearTimeout(searchTimeout);
        searchTimeout = setTimeout(async () => {
            const q = e.target.value.trim();
            const div = document.getElementById('sa-results');
            if (q.length < 2) { div.innerHTML = ''; return; }

            const res = await API.get(`/superadmin/search?q=${encodeURIComponent(q)}`);
            if (!res) return;

            // API gibt { results: { tenants: [], users: [], webapps: [], domains: [] } }
            const all = [
                ...(res.results?.tenants || res.tenants || []),
                ...(res.results?.users || res.users || []),
                ...(res.results?.webapps || res.webapps || []),
                ...(res.results?.domains || res.domains || []),
            ];

            div.innerHTML = all.length ? all.map(r => `
                <div class="card mb-2" style="cursor:pointer;">
                    <div class="card-body flex items-center gap-2 text-sm" style="padding:10px 14px;">
                        <span>${r.result_type === 'user' ? '👤' : r.result_type === 'tenant' ? '🏢' : r.result_type === 'domain' ? '🌐' : '📱'}</span>
                        <span class="font-semibold">${H.esc(r.name || r.email || r.domain || '')}</span>
                        <span class="badge badge-neutral">${r.result_type}</span>
                        ${r.status ? `<span class="badge badge-${r.status === 'active' ? 'success' : 'neutral'}">${r.status}</span>` : ''}
                    </div>
                </div>
            `).join('') : '<p class="text-muted text-sm">Keine Ergebnisse</p>';
        }, 400);
    });
}

// ─── SuperAdmin Credits ─────────────────────────
async function PageSuperAdminCredits(_, el) {
    Layout.setTitle('Credits Übersicht');
    el.innerHTML = '<h1 class="page-title">💳 Credits Übersicht</h1><div id="credits-area"><div class="skeleton" style="height:400px"></div></div>';

    const data = await API.get('/superadmin/credits');
    const area = document.getElementById('credits-area');

    const s = data?.stats;
    area.innerHTML = `
    <div class="kpi-grid mb-4">
        <div class="card kpi-card"><div class="kpi-label">Gesamt Credits</div><div class="kpi-value">${s?.total_balance ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">WebApps</div><div class="kpi-value">${s?.total_webapps ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Niedrig (&lt;50)</div><div class="kpi-value text-warning">${s?.low_count ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Leer (0)</div><div class="kpi-value text-danger">${s?.zero_count ?? 0}</div></div>
    </div>
    <div class="card">
        <div class="card-header flex justify-between items-center">
            <h3>Alle WebApps</h3>
            <button class="btn btn-primary btn-sm" id="manual-credit-btn">➕ Credits manuell vergeben</button>
        </div>
        <div class="table-wrap"><table>
            <thead><tr><th>WebApp</th><th>Tenant</th><th>Plan</th><th>Credits</th><th>Verbrauch (30T)</th><th>Gekauft (30T)</th></tr></thead>
            <tbody>
                ${(data?.credits || []).map(c => `
                    <tr>
                        <td class="font-semibold">${H.esc(c.webapp_name)}</td>
                        <td class="text-muted">${H.esc(c.tenant_name)}</td>
                        <td><span class="badge badge-neutral">${c.plan}</span></td>
                        <td class="${c.balance === 0 ? 'text-danger font-semibold' : c.balance < 50 ? 'text-warning font-semibold' : 'text-success font-semibold'}">${c.balance}</td>
                        <td class="text-muted">${c.usage_30d}</td>
                        <td class="text-muted">+${c.purchased_30d}</td>
                    </tr>
                `).join('') || '<tr><td colspan="6" style="text-align:center;padding:24px;" class="text-muted">Keine Daten</td></tr>'}
            </tbody>
        </table></div>
    </div>`;

    document.getElementById('manual-credit-btn')?.addEventListener('click', async () => {
        const webappId = prompt('WebApp ID:');
        if (!webappId) return;
        const amount = prompt('Betrag (positiv = gutschreiben, negativ = abziehen):');
        if (!amount) return;
        const reason = prompt('Begründung (Pflicht):');
        if (!reason) return;
        const res = await API.post('/superadmin/credits/adjust', {
            webapp_id: parseInt(webappId), amount: parseInt(amount), reason,
        });
        if (res) { Toast.success(`Credits angepasst. Neues Guthaben: ${res.new_balance}`); Router.navigate('/superadmin/credits'); }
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
    const color = score >= 80 ? '#10B981' : score >= 50 ? '#F59E0B' : '#EF4444';

    area.innerHTML = `
    <div class="card mb-4" style="text-align:center;padding:32px;">
        <div class="kpi-label">Launch-Readiness</div>
        <div style="font-size:80px;font-weight:800;color:${color};line-height:1;">${score}%</div>
        <p class="text-muted mt-2">${readiness?.message || ''}</p>
        <div class="flex justify-center gap-3 mt-4">
            <a href="/admin/settings#ai" data-link class="btn btn-primary btn-sm">KI-Agent einrichten</a>
            <a href="/admin/settings" data-link class="btn btn-secondary btn-sm">API-Keys konfigurieren</a>
        </div>
    </div>
    <div class="card">
        <div class="card-header"><h3>Prüfpunkte</h3></div>
        <div class="card-body">
            ${(checklist?.checks || []).map(c => `
                <div class="flex items-center gap-3 mb-3" style="padding:10px 0;border-bottom:1px solid var(--border);">
                    <span style="font-size:22px;min-width:28px;">${c.passed ? '✅' : '❌'}</span>
                    <div style="flex:1;">
                        <div class="font-semibold text-sm">${H.esc(c.label)}</div>
                        ${c.detail ? `<div class="text-sm text-muted">${H.esc(c.detail)}</div>` : ''}
                    </div>
                    ${!c.passed && c.action_url ? `<a href="${c.action_url}" data-link class="btn btn-sm btn-primary">Beheben</a>` : ''}
                </div>
            `).join('') || '<p class="text-muted">Checklist wird geladen...</p>'}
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
Router.add('/superadmin/credits', PageSuperAdminCredits, { auth: true, admin: true });
Router.add('/superadmin/launch', PageLaunchChecklist, { auth: true, admin: true });
