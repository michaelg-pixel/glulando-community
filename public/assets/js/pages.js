/**
 * glulando SPA — Extended Pages v1.5.1
 * Booking, Webinare, Admin Settings (+Digistore24), Profile
 * Wird nach app.js geladen
 * 
 * UPDATE 28.02.2026 #5: SuperAdmin-Duplikate entfernt (→ superadmin-pages.js)
 */

// ═══════════════════════════════════════════════════
// BOOKING PAGE (öffentlich, für Besucher)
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
// MEMBER BOOKING (eingeloggt — eigene Termine sehen)
// ═══════════════════════════════════════════════════
async function PageMemberBooking(_, el) {
    Layout.setTitle('Meine Termine');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">Meine Termine</h1>
    </div>
    <div id="my-bookings"><div class="skeleton" style="height:200px"></div></div>`;

    const data = await API.get('/booking/my-appointments');
    const list = document.getElementById('my-bookings');

    if (!data?.appointments?.length) {
        list.innerHTML = `
        <div class="empty-state">
            <div class="icon">📅</div>
            <h3>Noch keine Termine</h3>
            <p class="text-muted">Wenn dein Coach Buchungsseiten anbietet, findest du deine Termine hier.</p>
        </div>`;
        return;
    }

    list.innerHTML = data.appointments.map(a => `
        <div class="card mb-3">
            <div class="card-body flex justify-between items-center">
                <div>
                    <div class="font-semibold">${H.esc(a.slot_title || 'Termin')}</div>
                    <div class="text-sm text-muted">
                        ${a.booked_date ? new Date(a.booked_date).toLocaleDateString('de-DE', { weekday: 'long', day: 'numeric', month: 'long' }) : ''}
                        ${a.booked_time_start ? `um ${a.booked_time_start}` : ''}
                    </div>
                    ${a.notes ? `<div class="text-sm text-muted mt-1">${H.truncate(a.notes, 80)}</div>` : ''}
                </div>
                <div class="flex items-center gap-2">
                    <span class="badge ${a.status === 'confirmed' ? 'badge-success' : a.status === 'completed' ? 'badge-info' : a.status === 'cancelled' ? 'badge-danger' : 'badge-warning'}">${a.status}</span>
                    ${a.status === 'confirmed' ? `<button class="btn btn-danger btn-sm cancel-appt" data-id="${a.id}">Absagen</button>` : ''}
                </div>
            </div>
        </div>
    `).join('');

    list.querySelectorAll('.cancel-appt').forEach(b => {
        b.addEventListener('click', async () => {
            if (!confirm('Termin wirklich absagen?')) return;
            await API.patch(`/booking/appointments/${b.dataset.id}/cancel`);
            Toast.success('Termin abgesagt');
            Router.navigate('/booking');
        });
    });
}

// ═══════════════════════════════════════════════════
// WEBINARE (Member-Liste)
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
                    ${w.status === 'live' ? 'Jetzt teilnehmen' : w.status === 'replay' ? 'Replay ansehen' : 'Registrieren'}
                </button>
            </div>
        </div>
    `).join('') + '</div>';

    list.querySelectorAll('.register-webinar').forEach(b => {
        b.addEventListener('click', async () => {
            const w = data.webinars.find(x => x.id == b.dataset.id);
            if (w?.status === 'live' || w?.status === 'replay') {
                Router.navigate(`/webinars/${b.dataset.id}`);
                return;
            }
            b.disabled = true;
            const res = await API.post(`/webinars/${b.dataset.id}/register`);
            if (res) Toast.success('Erfolgreich registriert!');
            else b.disabled = false;
        });
    });
}

// ═══════════════════════════════════════════════════
// ADMIN SETTINGS (+Digistore24 Tab #22)
// ═══════════════════════════════════════════════════
async function PageAdminSettings(_, el) {
    Layout.setTitle('Einstellungen');
    const hash = location.hash.replace('#', '');
    const defaultTab = ['general','api','ai','email','booking','digistore'].includes(hash) ? hash : 'general';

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
    <div class="tabs" id="settings-tabs" style="flex-wrap:wrap;">
        <button class="tab ${defaultTab === 'general' ? 'active' : ''}" data-tab="general">🏠 Allgemein</button>
        <button class="tab ${defaultTab === 'api' ? 'active' : ''}" data-tab="api">🔑 API-Keys</button>
        <button class="tab ${defaultTab === 'ai' ? 'active' : ''}" data-tab="ai">🤖 KI-Agent</button>
        <button class="tab ${defaultTab === 'email' ? 'active' : ''}" data-tab="email">✉️ E-Mail</button>
        <button class="tab ${defaultTab === 'booking' ? 'active' : ''}" data-tab="booking">📅 Booking</button>
        <button class="tab ${defaultTab === 'digistore' ? 'active' : ''}" data-tab="digistore">🛒 Digistore24</button>
    </div>
    <div id="tab-content"></div>`;

    function renderTab(tab) {
        const tc = document.getElementById('tab-content');
        switch(tab) {
            case 'general':
                const g = general?.general || general || {};
                tc.innerHTML = `
                <div class="card"><div class="card-body">
                    <div class="form-group"><label class="form-label">WebApp Name</label>
                        <input class="form-input" id="s-name" value="${H.esc(g.name || '')}"></div>
                    <div class="form-group"><label class="form-label">Beschreibung</label>
                        <textarea class="form-textarea" id="s-desc" rows="3">${H.esc(g.description || '')}</textarea></div>
                    <div class="form-group"><label class="form-label">Primärfarbe</label>
                        <input class="form-input" type="color" id="s-color" value="${g.primary_color || '#1E40AF'}" style="height:44px;"></div>
                    <div class="form-group"><label class="form-label">Willkommensnachricht</label>
                        <textarea class="form-textarea" id="s-welcome" rows="2">${H.esc(g.welcome_message || '')}</textarea></div>
                    <button class="btn btn-primary" id="save-general">Speichern</button>
                </div></div>`;
                document.getElementById('save-general')?.addEventListener('click', async () => {
                    await API.patch('/admin/settings/general', {
                        name: document.getElementById('s-name').value,
                        description: document.getElementById('s-desc').value,
                        primary_color: document.getElementById('s-color').value,
                        welcome_message: document.getElementById('s-welcome').value,
                    });
                    Toast.success('Gespeichert!');
                });
                break;

            case 'api':
                const ak = apiKeys?.api_keys || apiKeys || {};
                tc.innerHTML = `
                <div class="card"><div class="card-body">
                    <p class="text-sm text-muted mb-4">🔒 Deine API-Keys werden verschlüsselt gespeichert. Du brauchst mindestens einen KI-Provider (Gemini empfohlen).</p>
                    <div class="form-group"><label class="form-label">Gemini API Key <span class="badge badge-success">Empfohlen</span></label>
                        <input class="form-input" id="s-gemini" type="password" value="${ak.gemini_api_key_configured ? '••••••••' : ''}" placeholder="AIzaSy..."></div>
                    <div class="form-group"><label class="form-label">OpenAI API Key</label>
                        <input class="form-input" id="s-openai" type="password" value="${ak.openai_api_key_configured ? '••••••••' : ''}" placeholder="sk-..."></div>
                    <div class="form-group"><label class="form-label">Anthropic (Claude) API Key</label>
                        <input class="form-input" id="s-claude" type="password" value="${ak.claude_api_key_configured ? '••••••••' : ''}" placeholder="sk-ant-..."></div>
                    <div class="form-group"><label class="form-label">ElevenLabs API Key <span class="badge badge-info">Voice</span></label>
                        <input class="form-input" id="s-eleven" type="password" value="${ak.elevenlabs_api_key_configured ? '••••••••' : ''}" placeholder="Für Voice-Cloning"></div>
                    <div class="flex gap-2">
                        <button class="btn btn-primary" id="save-api">Speichern</button>
                        <button class="btn btn-secondary" id="test-api">API testen</button>
                    </div>
                </div></div>`;
                document.getElementById('save-api')?.addEventListener('click', async () => {
                    const payload = {};
                    const fields = { 's-gemini': 'gemini_api_key', 's-openai': 'openai_api_key', 's-claude': 'claude_api_key', 's-eleven': 'elevenlabs_api_key' };
                    Object.entries(fields).forEach(([id, key]) => {
                        const v = document.getElementById(id).value;
                        if (v && !v.startsWith('•')) payload[key] = v;
                    });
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
                const aiS = ai?.ai_settings || ai || {};
                tc.innerHTML = `
                <div class="card mb-4">
                    <div class="card-header" style="background:linear-gradient(135deg,#1E40AF,#3B82F6);color:#fff;border-radius:12px 12px 0 0;">
                        <h3 style="color:#fff;">🤖 KI-Agent Konfiguration</h3>
                    </div>
                    <div class="card-body">
                        <div class="form-group"><label class="form-label">Agent-Name</label>
                            <input class="form-input" id="s-agent-name" value="${H.esc(aiS.agent_name || 'KI Business Coach')}"></div>
                        <div class="form-group"><label class="form-label">Standard KI-Provider</label>
                            <select class="form-select" id="s-provider">
                                <option value="gemini" ${aiS.provider_coaching === 'gemini' ? 'selected' : ''}>⚡ Gemini Flash (günstig)</option>
                                <option value="claude" ${aiS.provider_coaching === 'claude' ? 'selected' : ''}>🧠 Claude Sonnet (premium)</option>
                                <option value="openai" ${aiS.provider_coaching === 'openai' ? 'selected' : ''}>GPT-4o (OpenAI)</option>
                            </select></div>
                        <div class="form-group"><label class="form-label">Coach-Persönlichkeit</label>
                            <textarea class="form-textarea" id="s-persona" rows="4">${H.esc(aiS.agent_persona || '')}</textarea></div>
                        <div class="form-group"><label class="form-label">Basis-Prompt</label>
                            <textarea class="form-textarea" id="s-baseprompt" rows="5">${H.esc(aiS.base_prompt || '')}</textarea></div>
                        <div class="form-group"><label class="form-label">Tägliches Nachrichten-Limit</label>
                            <input class="form-input" type="number" id="s-limit" value="${aiS.daily_message_limit || 50}" min="1" max="1000"></div>
                        <button class="btn btn-primary" id="save-ai">🤖 KI-Agent speichern</button>
                    </div>
                </div>`;
                document.getElementById('save-ai')?.addEventListener('click', async () => {
                    await API.patch('/admin/settings/ai', {
                        agent_name: document.getElementById('s-agent-name').value,
                        provider_coaching: document.getElementById('s-provider').value,
                        agent_persona: document.getElementById('s-persona').value,
                        base_prompt: document.getElementById('s-baseprompt').value,
                        daily_message_limit: parseInt(document.getElementById('s-limit').value) || 50,
                    });
                    Toast.success('KI-Agent gespeichert!');
                });
                break;

            case 'email':
                const em = email?.email_settings || email || {};
                tc.innerHTML = `
                <div class="card"><div class="card-body">
                    <div class="form-group"><label class="form-label">Absender-Name</label>
                        <input class="form-input" id="s-sender" value="${H.esc(em.sender_name || '')}"></div>
                    <div class="form-group"><label class="form-label">Absender-E-Mail</label>
                        <input class="form-input" id="s-sender-email" value="${H.esc(em.sender_email || '')}"></div>
                    <div class="form-group"><label class="form-label">Mailjet API Key</label>
                        <input class="form-input" id="s-mj-key" type="password" value="${em.mailjet_configured ? '••••••••' : ''}" placeholder="Mailjet API Key"></div>
                    <div class="form-group"><label class="form-label">Mailjet Secret</label>
                        <input class="form-input" id="s-mj-secret" type="password" value="${em.mailjet_configured ? '••••••••' : ''}" placeholder="Mailjet Secret Key"></div>
                    <div class="flex gap-2">
                        <button class="btn btn-primary" id="save-email">Speichern</button>
                        <button class="btn btn-secondary" id="test-email">Test-Mail senden</button>
                    </div>
                </div></div>`;
                document.getElementById('save-email')?.addEventListener('click', async () => {
                    const payload = { sender_name: document.getElementById('s-sender').value, sender_email: document.getElementById('s-sender-email').value };
                    const mk = document.getElementById('s-mj-key').value;
                    const ms = document.getElementById('s-mj-secret').value;
                    if (mk && !mk.startsWith('•')) payload.mailjet_api_key = mk;
                    if (ms && !ms.startsWith('•')) payload.mailjet_secret_key = ms;
                    await API.patch('/admin/settings/email', payload);
                    Toast.success('E-Mail-Einstellungen gespeichert!');
                });
                document.getElementById('test-email')?.addEventListener('click', async () => {
                    Toast.info('Sende Test-Mail...');
                    const res = await API.post('/admin/settings/email/test');
                    if (res?.success) Toast.success('Test-Mail gesendet!');
                    else Toast.error('Test fehlgeschlagen');
                });
                break;

            case 'booking':
                tc.innerHTML = '<div id="booking-slots"><div class="skeleton" style="height:200px"></div></div>';
                loadBookingSlots();
                break;

            case 'digistore':
                tc.innerHTML = '<div id="digi-area"><div class="skeleton" style="height:200px"></div></div>';
                loadDigistore();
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
            <div class="card mb-3"><div class="card-body flex justify-between items-center">
                <div>
                    <div class="font-semibold">${H.esc(s.title)}</div>
                    <div class="text-sm text-muted">${s.duration_minutes} Min. | ${s.is_free ? 'Kostenlos' : H.formatEur(s.price_eur)} | Slug: ${H.esc(s.booking_page_slug)}</div>
                </div>
                <div class="flex gap-2">
                    <span class="badge ${s.active ? 'badge-success' : 'badge-neutral'}">${s.active ? 'Aktiv' : 'Inaktiv'}</span>
                    <button class="btn btn-danger btn-sm del-slot" data-id="${s.id}">✕</button>
                </div>
            </div></div>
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

    async function loadDigistore() {
        const data = await API.get('/admin/settings/digistore');
        const area = document.getElementById('digi-area');
        const ds = data?.digistore || data || {};
        const connected = ds.connected || false;
        const products = ds.products || [];
        area.innerHTML = `
        <div class="card mb-4">
            <div class="card-header" style="background:linear-gradient(135deg,#FF6B00,#FF9500);color:#fff;border-radius:12px 12px 0 0;">
                <h3 style="color:#fff;">🛒 Digistore24 Integration</h3>
            </div>
            <div class="card-body">
                <div class="flex items-center gap-3 mb-4">
                    <span class="badge ${connected ? 'badge-success' : 'badge-danger'}">${connected ? '✅ Verbunden' : '❌ Nicht verbunden'}</span>
                </div>
                <div class="form-group"><label class="form-label">Digistore24 API Key</label>
                    <input class="form-input" id="ds-apikey" type="password" value="${ds.api_key_configured ? '••••••••' : ''}" placeholder="Dein Digistore24 API-Key"></div>
                <div class="form-group"><label class="form-label">IPN-URL (Webhook)</label>
                    <div class="flex gap-2">
                        <input class="form-input" id="ds-ipn" readonly value="${ds.ipn_url || (location.origin + '/api/webhooks/digistore24')}" style="background:var(--bg-secondary);">
                        <button class="btn btn-secondary btn-sm" id="copy-ipn">📋</button>
                    </div></div>
                <button class="btn btn-primary" id="save-digi">Speichern & Verbinden</button>
            </div>
        </div>`;
        document.getElementById('copy-ipn')?.addEventListener('click', () => {
            navigator.clipboard.writeText(document.getElementById('ds-ipn').value);
            Toast.success('IPN-URL kopiert!');
        });
        document.getElementById('save-digi')?.addEventListener('click', async () => {
            const apiKey = document.getElementById('ds-apikey').value;
            if (!apiKey || apiKey.startsWith('•')) { Toast.error('Bitte API-Key eingeben'); return; }
            const res = await API.patch('/admin/settings/digistore', { api_key: apiKey });
            if (res) { Toast.success('Digistore24 verbunden!'); loadDigistore(); }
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
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">Termine</h1>
        <a href="/admin/settings#booking" data-link class="btn btn-secondary btn-sm">${icon('settings')} Slot-Typen</a>
    </div>
    <div id="appt-list"><div class="skeleton" style="height:300px"></div></div>`;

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
                    <td><span class="badge badge-${a.status === 'confirmed' ? 'success' : a.status === 'completed' ? 'info' : a.status === 'cancelled' ? 'badge-danger' : 'warning'}">${a.status}</span></td>
                    <td>${a.status === 'confirmed' ? `
                        <button class="btn btn-success btn-sm appt-action" data-id="${a.id}" data-status="completed">✓</button>
                        <button class="btn btn-danger btn-sm appt-action" data-id="${a.id}" data-status="cancelled">✕</button>
                    ` : '—'}</td>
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
                    <div style="font-size:20px;font-weight:700;">${H.esc(u?.first_name || '')} ${H.esc(u?.last_name || u?.name || '')}</div>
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
        const payload = { first_name: document.getElementById('p-first').value, last_name: document.getElementById('p-last').value };
        const pw = document.getElementById('p-pw').value;
        if (pw) { payload.current_password = prompt('Aktuelles Passwort:'); payload.new_password = pw; }
        const res = await API.patch('/users/me', payload);
        if (res) { State.user = { ...State.user, first_name: payload.first_name, last_name: payload.last_name }; Toast.success('Profil aktualisiert!'); }
    });
    document.getElementById('export-data')?.addEventListener('click', async () => {
        const data = await API.get('/privacy/my-data');
        if (data) { const blob = new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' }); const url = URL.createObjectURL(blob); const a = document.createElement('a'); a.href = url; a.download = 'meine-daten-export.json'; a.click(); Toast.success('Daten exportiert!'); }
    });
    document.getElementById('delete-data')?.addEventListener('click', async () => {
        if (!confirm('Bist du sicher? Dies beantragt die Löschung ALLER deiner Daten.')) return;
        const res = await API.post('/privacy/delete-request');
        if (res) Toast.info('Löschanfrage eingereicht.');
    });
}

// ═══════════════════════════════════════════════════
// REGISTER ROUTES (ohne SuperAdmin — die sind in superadmin-pages.js)
// ═══════════════════════════════════════════════════
Router.add('/booking/:slug', PageBooking, { auth: false });
Router.add('/booking', PageMemberBooking, { auth: true });
Router.add('/webinars', PageWebinars, { auth: true });
Router.add('/admin/settings', PageAdminSettings, { auth: true, admin: true });
Router.add('/admin/booking', PageAdminBooking, { auth: true, admin: true });
Router.add('/profile', PageProfile, { auth: true });