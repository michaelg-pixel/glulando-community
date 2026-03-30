/**
 * glulando SPA — Extended Pages v2.3
 * v2.3: E-Mail tab — Mailjet keys only visible for superadmin, admins see status only
 * v2.2: Fix test-email handler — show server message + loading state
 * v2.1: Removed PageAdminBooking (replaced by admin-booking.js SmartBooking v2.0)
 * v2.0: Bio-Feld in /profile (Textarea + Zeichenzaehler)
 * Booking public, Webinare, Admin Settings, Profile
 */

// ═══════════════════════════════════════════════════
// MEMBER BOOKING (eingeloggt)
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
        list.innerHTML = `<div class="empty-state"><div class="icon">&#128197;</div><h3>Noch keine Termine</h3><p class="text-muted">Wenn dein Coach Buchungsseiten anbietet, findest du deine Termine hier.</p></div>`;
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
        list.innerHTML = '<div class="empty-state"><div class="icon">&#127909;</div><h3>Keine Webinare geplant</h3><p>Schau bald wieder vorbei!</p></div>';
        return;
    }

    list.innerHTML = '<div class="kpi-grid">' + data.webinars.map(w => `
        <div class="card">
            <div class="card-body">
                <h3 style="margin-bottom:8px;">${H.esc(w.title)}</h3>
                <p class="text-sm text-muted mb-3">${H.truncate(w.description, 100)}</p>
                <div class="flex items-center justify-between">
                    <span class="badge ${w.status === 'live' ? 'badge-danger' : w.status === 'upcoming' ? 'badge-warning' : 'badge-neutral'}">
                        ${w.status === 'live' ? '&#128308; LIVE' : w.status === 'upcoming' ? '&#128197; Geplant' : 'Replay'}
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
// ADMIN SETTINGS
// ═══════════════════════════════════════════════════
async function PageAdminSettings(_, el) {
    Layout.setTitle('Einstellungen');
    const hash = location.hash.replace('#', '');
    const defaultTab = ['general','ai','email','booking'].includes(hash) ? hash : 'general';

    el.innerHTML = `
    <div class="flex items-center justify-between mb-4">
        <h1 class="page-title" style="margin:0">Einstellungen</h1>
        <a href="/admin" data-link class="btn btn-ghost btn-sm">&larr; Admin-Panel</a>
    </div>
    <div id="settings-area"><div class="skeleton" style="height:400px"></div></div>`;

    const [general, ai, email] = await Promise.all([
        API.get('/admin/settings/general'),
        API.get('/admin/settings/ai'),
        API.get('/admin/settings/email'),
    ]);

    document.getElementById('settings-area').innerHTML = `
    <div class="card mb-4" style="border-left:3px solid var(--primary);background:var(--bg-secondary);border-radius:8px;">
        <div class="card-body" style="padding:12px 16px;">
            <div class="text-sm">&#128273; <strong>API-Keys &amp; Zahlungsanbieter</strong> findest du jetzt unter
                <a href="/admin/integrations" data-link style="font-weight:600;">Integrationen</a>
                &mdash; dort mit Katalog, Test-Funktion und Produkt-Mappings.</div>
        </div>
    </div>
    <div class="tabs" id="settings-tabs" style="flex-wrap:wrap;">
        <button class="tab ${defaultTab === 'general' ? 'active' : ''}" data-tab="general">&#127968; Allgemein</button>
        <button class="tab ${defaultTab === 'ai' ? 'active' : ''}" data-tab="ai">&#129302; KI-Agent</button>
        <button class="tab ${defaultTab === 'email' ? 'active' : ''}" data-tab="email">&#9993;&#65039; E-Mail</button>
        <button class="tab ${defaultTab === 'booking' ? 'active' : ''}" data-tab="booking">&#128197; Booking</button>
    </div>
    <div id="tab-content"></div>`;

    const isSuperAdmin = State.user?.role === 'superadmin';

    function renderTab(tab) {
        const tc = document.getElementById('tab-content');
        switch(tab) {
            case 'general':
                const g = general?.general || general || {};
                tc.innerHTML = `<div class="card"><div class="card-body">
                    <div class="form-group"><label class="form-label">WebApp Name</label><input class="form-input" id="s-name" value="${H.esc(g.name || '')}"></div>
                    <div class="form-group"><label class="form-label">Beschreibung</label><textarea class="form-textarea" id="s-desc" rows="3">${H.esc(g.description || '')}</textarea></div>
                    <div class="form-group"><label class="form-label">Prim&auml;rfarbe</label><input class="form-input" type="color" id="s-color" value="${g.primary_color || '#1E40AF'}" style="height:44px;"></div>
                    <div class="form-group"><label class="form-label">Willkommensnachricht</label><textarea class="form-textarea" id="s-welcome" rows="2">${H.esc(g.welcome_message || '')}</textarea></div>
                    <button class="btn btn-primary" id="save-general">Speichern</button>
                </div></div>`;
                document.getElementById('save-general')?.addEventListener('click', async () => {
                    await API.patch('/admin/settings/general', { name: document.getElementById('s-name').value, description: document.getElementById('s-desc').value, primary_color: document.getElementById('s-color').value, welcome_message: document.getElementById('s-welcome').value });
                    Toast.success('Gespeichert!');
                });
                break;
            case 'ai':
                const aiS = ai?.ai_settings || ai || {};
                tc.innerHTML = `<div class="card mb-4"><div class="card-header" style="background:linear-gradient(135deg,#1E40AF,#3B82F6);color:#fff;border-radius:12px 12px 0 0;"><h3 style="color:#fff;">&#129302; KI-Agent Konfiguration</h3></div><div class="card-body">
                    <div class="form-group"><label class="form-label">Agent-Name</label><input class="form-input" id="s-agent-name" value="${H.esc(aiS.agent_name || 'KI Business Coach')}"></div>
                    <div class="form-group"><label class="form-label">Standard KI-Provider</label><select class="form-select" id="s-provider"><option value="gemini" ${aiS.provider_coaching === 'gemini' ? 'selected' : ''}>&#9889; Gemini Flash</option><option value="claude" ${aiS.provider_coaching === 'claude' ? 'selected' : ''}>&#129504; Claude Sonnet</option><option value="openai" ${aiS.provider_coaching === 'openai' ? 'selected' : ''}>GPT-4o</option></select></div>
                    <div class="form-group"><label class="form-label">Coach-Pers&ouml;nlichkeit</label><textarea class="form-textarea" id="s-persona" rows="4">${H.esc(aiS.agent_persona || '')}</textarea></div>
                    <div class="form-group"><label class="form-label">Basis-Prompt</label><textarea class="form-textarea" id="s-baseprompt" rows="5">${H.esc(aiS.base_prompt || '')}</textarea></div>
                    <div class="form-group"><label class="form-label">T&auml;gliches Nachrichten-Limit</label><input class="form-input" type="number" id="s-limit" value="${aiS.daily_message_limit || 50}" min="1" max="1000"></div>
                    <button class="btn btn-primary" id="save-ai">&#129302; KI-Agent speichern</button>
                </div></div>`;
                document.getElementById('save-ai')?.addEventListener('click', async () => {
                    await API.patch('/admin/settings/ai', { agent_name: document.getElementById('s-agent-name').value, provider_coaching: document.getElementById('s-provider').value, agent_persona: document.getElementById('s-persona').value, base_prompt: document.getElementById('s-baseprompt').value, daily_message_limit: parseInt(document.getElementById('s-limit').value) || 50 });
                    Toast.success('KI-Agent gespeichert!');
                });
                break;
            case 'email':
                const em = email?.email_settings || email || {};
                if (isSuperAdmin) {
                    // SuperAdmin: full Mailjet key management
                    tc.innerHTML = `<div class="card"><div class="card-body">
                        <div class="form-group"><label class="form-label">Absender-Name</label><input class="form-input" id="s-sender" value="${H.esc(em.sender_name || '')}"></div>
                        <div class="form-group"><label class="form-label">Absender-E-Mail</label><input class="form-input" id="s-sender-email" value="${H.esc(em.sender_email || '')}" placeholder="noreply@glulando.de"></div>
                        <div class="form-group"><label class="form-label">Mailjet API Key</label><input class="form-input" id="s-mj-key" type="password" value="${em.mailjet_configured ? '\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022' : ''}" placeholder="Mailjet API Key"></div>
                        <div class="form-group"><label class="form-label">Mailjet Secret</label><input class="form-input" id="s-mj-secret" type="password" value="${em.mailjet_configured ? '\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022' : ''}" placeholder="Mailjet Secret Key"></div>
                        <div class="flex gap-2 flex-wrap"><button class="btn btn-primary" id="save-email">Speichern</button><button class="btn btn-secondary" id="test-email">&#129514; Test-Mail senden</button></div>
                    </div></div>`;
                    document.getElementById('save-email')?.addEventListener('click', async () => {
                        const payload = { sender_name: document.getElementById('s-sender').value, sender_email: document.getElementById('s-sender-email').value };
                        const mk = document.getElementById('s-mj-key').value, ms = document.getElementById('s-mj-secret').value;
                        if (mk && !mk.startsWith('\u2022')) payload.mailjet_api_key = mk;
                        if (ms && !ms.startsWith('\u2022')) payload.mailjet_secret_key = ms;
                        await API.patch('/admin/settings/email', payload);
                        Toast.success('E-Mail-Einstellungen gespeichert!');
                    });
                } else {
                    // Admin: read-only status, no Mailjet key access
                    tc.innerHTML = `<div class="card"><div class="card-body">
                        <div style="display:flex;align-items:center;gap:12px;margin-bottom:20px;flex-wrap:wrap">
                            <span style="font-size:28px">&#128231;</span>
                            <div style="flex:1;min-width:140px">
                                <div class="font-semibold" style="font-size:16px">Transaktionale E-Mails</div>
                                <div class="text-sm text-muted">Registrierung, Double-Opt-In, Passwort-Reset</div>
                            </div>
                            <span class="badge badge-success">&#10004; Aktiv</span>
                        </div>
                        <div style="background:rgba(59,130,246,0.06);border:1px solid rgba(59,130,246,0.15);border-radius:10px;padding:14px 16px;font-size:13px;line-height:1.6;margin-bottom:16px">
                            &#128274; Der E-Mail-Versand (Double-Opt-In, Willkommensmails, Passwort-Reset) wird &uuml;ber die <strong>glulando-Plattform</strong> bereitgestellt und ist automatisch aktiv. Eine Konfiguration ist nicht erforderlich.
                        </div>
                        <div class="form-group"><label class="form-label">Absender-Name</label><input class="form-input" id="s-sender" value="${H.esc(em.sender_name || '')}"></div>
                        <button class="btn btn-primary" id="save-email">Absender-Name speichern</button>
                        <button class="btn btn-secondary" id="test-email" style="margin-left:8px">&#129514; Test-Mail</button>
                    </div></div>`;
                    document.getElementById('save-email')?.addEventListener('click', async () => {
                        await API.patch('/admin/settings/email', { sender_name: document.getElementById('s-sender').value });
                        Toast.success('Absender-Name gespeichert!');
                    });
                }
                document.getElementById('test-email')?.addEventListener('click', async () => {
                    const btn = document.getElementById('test-email');
                    btn.disabled = true; btn.textContent = 'Sende...';
                    Toast.info('Sende Test-Mail...');
                    const res = await API.post('/admin/settings/email/test');
                    btn.disabled = false; btn.innerHTML = '&#129514; Test-Mail';
                    if (res?.success) Toast.success(res.message || 'Test-Mail gesendet!');
                    else Toast.error(res?.message || res?.error || 'Test fehlgeschlagen');
                });
                break;
            case 'booking':
                tc.innerHTML = `<div style="text-align:center;padding:32px"><p style="margin-bottom:16px;color:var(--text-muted)">Buchungsslots werden jetzt unter SmartBooking verwaltet.</p><a href="/admin/booking" data-link class="btn btn-primary">&#128197; SmartBooking &ouml;ffnen</a></div>`;
                break;
        }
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
// PROFILE — v2.0: + Bio-Feld
// ═══════════════════════════════════════════════════
async function PageProfile(_, el) {
    Layout.setTitle('Profil');
    const u = State.user;
    const hasAvatar = !!(u?.avatar_url && u.avatar_url.length > 4);
    const bioVal = u?.bio || '';
    el.innerHTML = `<h1 class="page-title">&#128100; Mein Profil</h1><div class="card"><div class="card-body">
        <div style="display:flex;align-items:center;gap:20px;padding-bottom:20px;margin-bottom:20px;border-bottom:1px solid var(--border);flex-wrap:wrap;">
            <div style="position:relative;flex-shrink:0;">
                <div id="pp-av-wrap" style="width:80px;height:80px;border-radius:50%;overflow:hidden;background:var(--primary,#3b82f6);display:flex;align-items:center;justify-content:center;border:3px solid var(--border);">
                    ${hasAvatar ? `<img id="pp-av-img" src="${H.esc(u.avatar_url)}" style="width:100%;height:100%;object-fit:cover;">` : `<span id="pp-av-img" style="font-size:28px;font-weight:700;color:#fff;">${H.initials(u)}</span>`}
                </div>
                <label for="pp-av-file" style="position:absolute;bottom:0;right:0;width:26px;height:26px;border-radius:50%;background:var(--primary,#3b82f6);color:#fff;display:flex;align-items:center;justify-content:center;cursor:pointer;font-size:12px;border:2px solid #fff;">&#9999;&#65039;</label>
                <input type="file" id="pp-av-file" accept="image/jpeg,image/png,image/webp,image/gif" style="display:none;">
            </div>
            <div style="flex:1;min-width:150px;">
                <div style="font-weight:700;font-size:17px;margin-bottom:2px;">${H.esc(u?.first_name || '')} ${H.esc(u?.last_name || u?.name || '')}</div>
                <div style="font-size:13px;color:var(--text-muted);margin-bottom:6px;">${H.esc(u?.email || '')}</div>
                <span class="badge ${u?.role === 'superadmin' ? 'badge-warning' : u?.role === 'admin' ? 'badge-info' : 'badge-neutral'}">${u?.role || 'member'}</span>
                <div style="margin-top:10px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                    <label for="pp-av-file" class="btn btn-primary btn-sm" style="cursor:pointer;">&#128247; Foto hochladen</label>
                    <button id="pp-av-rm" class="btn btn-ghost btn-sm" style="${hasAvatar ? '' : 'display:none'}">Entfernen</button>
                </div>
                <div style="font-size:11px;color:var(--text-muted);margin-top:4px;">JPG, PNG, WebP &middot; Max 2 MB</div>
            </div>
        </div>
        <div class="form-row">
            <div class="form-group"><label class="form-label">Vorname</label><input class="form-input" id="p-first" value="${H.esc(u?.first_name || u?.name?.split(' ')[0] || '')}"></div>
            <div class="form-group"><label class="form-label">Nachname</label><input class="form-input" id="p-last" value="${H.esc(u?.last_name || '')}"></div>
        </div>
        <div class="form-group"><label class="form-label">E-Mail</label><input class="form-input" type="email" value="${H.esc(u?.email || '')}" disabled></div>
        <div class="form-group"><label class="form-label">Bio</label>
            <textarea class="form-textarea" id="p-bio" maxlength="500" rows="3" placeholder="Erz&auml;hle etwas &uuml;ber dich..." style="resize:vertical;">${H.esc(bioVal)}</textarea>
            <div style="text-align:right;font-size:12px;color:var(--text-muted);margin-top:4px;"><span id="p-bio-cnt">${bioVal.length}</span>/500</div></div>
        <button class="btn btn-primary" id="save-profile">&#128190; Speichern</button>
    </div></div>
    <div class="card mt-4"><div class="card-body">
        <h3 style="margin:0 0 16px;font-size:16px;">&#128274; Passwort &auml;ndern</h3>
        <div class="form-group"><label class="form-label">Aktuelles Passwort</label><input class="form-input" type="password" id="p-pw-old" placeholder="&middot;&middot;&middot;&middot;&middot;&middot;&middot;&middot;"></div>
        <div class="form-group"><label class="form-label">Neues Passwort</label><input class="form-input" type="password" id="p-pw" placeholder="Mind. 8 Zeichen"></div>
        <button class="btn btn-secondary" id="save-pw">&#128273; Passwort &auml;ndern</button>
    </div></div>
    <div class="card mt-4" id="telephony-consent-panel"></div>
    <div class="card mt-4"><div class="card-header"><h3>Datenschutz (DSGVO)</h3></div><div class="card-body">
        <div class="flex gap-3">
            <button class="btn btn-secondary" id="export-data">&#128229; Meine Daten exportieren</button>
            <button class="btn btn-danger" id="delete-data">&#128465;&#65039; Datenl&ouml;schung beantragen</button>
        </div>
    </div></div>`;

    document.getElementById('p-bio')?.addEventListener('input', function(){ document.getElementById('p-bio-cnt').textContent = this.value.length; });
    document.getElementById('pp-av-file').addEventListener('change', async function(e) {
        const file = e.target.files[0]; if (!file) return;
        if (file.size > 2*1024*1024) { Toast.error('Max 2 MB'); e.target.value = ''; return; }
        Toast.info('Wird hochgeladen...');
        const fd = new FormData(); fd.append('file', file);
        try { const res = await fetch(API.base + '/avatar/upload', { method: 'POST', headers: { 'Authorization': `Bearer ${State.token}` }, credentials: 'include', body: fd }); const d = await res.json(); const url = d?.data?.avatar_url || d?.avatar_url;
            if (res.ok && url) { document.getElementById('pp-av-wrap').innerHTML = `<img id="pp-av-img" src="${H.esc(url)}" style="width:100%;height:100%;object-fit:cover;">`; document.getElementById('pp-av-rm').style.display = 'inline-flex'; if (State.user) State.user.avatar_url = url; Toast.success('Profilbild gespeichert!'); }
            else Toast.error(d?.message || 'Upload fehlgeschlagen');
        } catch { Toast.error('Upload-Fehler'); } e.target.value = '';
    });
    document.getElementById('pp-av-rm')?.addEventListener('click', async function() {
        if (!confirm('Profilbild entfernen?')) return;
        await API.patch('/users/me', { avatar_url: '' }); document.getElementById('pp-av-wrap').innerHTML = `<span style="font-size:28px;font-weight:700;color:#fff;">${H.initials(State.user)}</span>`;
        this.style.display = 'none'; if (State.user) State.user.avatar_url = null; Toast.success('Profilbild entfernt');
    });
    document.getElementById('save-profile')?.addEventListener('click', async () => {
        const payload = { first_name: document.getElementById('p-first').value.trim(), last_name: document.getElementById('p-last').value.trim(), bio: document.getElementById('p-bio')?.value || '' };
        const res = await API.patch('/users/me', payload);
        if (res) { if (State.user) { State.user.first_name = payload.first_name; State.user.last_name = payload.last_name; State.user.bio = payload.bio; } Toast.success('Profil aktualisiert!'); }
    });
    document.getElementById('save-pw')?.addEventListener('click', async () => {
        const oldPw = document.getElementById('p-pw-old')?.value, newPw = document.getElementById('p-pw')?.value;
        if (!oldPw) { Toast.error('Bitte aktuelles Passwort eingeben'); return; }
        if (!newPw || newPw.length < 8) { Toast.error('Neues Passwort: mind. 8 Zeichen'); return; }
        const res = await API.patch('/users/me', { current_password: oldPw, new_password: newPw });
        if (res) { document.getElementById('p-pw-old').value = ''; document.getElementById('p-pw').value = ''; Toast.success('Passwort ge&auml;ndert!'); }
    });
    document.getElementById('export-data')?.addEventListener('click', async () => { const data = await API.get('/privacy/my-data'); if (data) { const blob = new Blob([JSON.stringify(data, null, 2)], { type: 'application/json' }); const url = URL.createObjectURL(blob); const a = document.createElement('a'); a.href = url; a.download = 'meine-daten-export.json'; a.click(); Toast.success('Daten exportiert!'); } });
    document.getElementById('delete-data')?.addEventListener('click', async () => { if (!confirm('Bist du sicher? Dies beantragt die L\u00f6schung ALLER deiner Daten.')) return; const res = await API.post('/privacy/delete-request'); if (res) Toast.info('L\u00f6schanfrage eingereicht.'); });
    if (typeof MemberTelephonyConsent !== 'undefined') { try { const check = await API.get('/member/telephony/consents'); if (check && !check.error) MemberTelephonyConsent.init('telephony-consent-panel'); else document.getElementById('telephony-consent-panel')?.remove(); } catch { document.getElementById('telephony-consent-panel')?.remove(); } } else document.getElementById('telephony-consent-panel')?.remove();
}

// ═══════════════════════════════════════════════════
// REGISTER ROUTES
// ═══════════════════════════════════════════════════
Router.add('/booking', PageMemberBooking, { auth: true });
Router.add('/webinars', PageWebinars, { auth: true });
Router.add('/admin/settings', PageAdminSettings, { auth: true, admin: true });
Router.add('/profile', PageProfile, { auth: true });
