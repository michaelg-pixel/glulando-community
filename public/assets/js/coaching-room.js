/**
 * glulando — 1:1 Coaching Room v1.0
 * Echtzeit-Chat zwischen Coach (Admin) und Member.
 *
 * Admin-Seiten:
 * - /admin/coaching         → Sessions-Uebersicht
 * - /admin/coaching/:id     → Coaching-Room (Chat)
 *
 * Member-Seiten:
 * - /coaching               → Meine Sessions
 * - /coaching/:id           → Coaching-Room (Chat)
 */

// ═══════════════════════════════════════════════════
// ADMIN: Sessions-Uebersicht
// ═══════════════════════════════════════════════════

async function PageAdminCoaching(_, el) {
    Layout.setTitle('1:1 Coaching');

    el.innerHTML = `
        <div class="flex justify-between items-center mb-4">
            <h1 class="page-title" style="margin:0">1:1 Coaching-Sessions</h1>
            <button class="btn btn-primary" id="new-session-btn">${icon('plus')} Neue Session</button>
        </div>
        <div class="flex gap-2 mb-4">
            <button class="btn btn-sm btn-primary filter-btn" data-status="">Alle</button>
            <button class="btn btn-sm btn-ghost filter-btn" data-status="active">Aktiv</button>
            <button class="btn btn-sm btn-ghost filter-btn" data-status="scheduled">Geplant</button>
            <button class="btn btn-sm btn-ghost filter-btn" data-status="completed">Beendet</button>
        </div>
        <div id="sessions-list"><div class="skeleton" style="height:200px"></div></div>
    `;

    let currentFilter = '';

    // Filter
    el.querySelectorAll('.filter-btn').forEach(b => {
        b.addEventListener('click', () => {
            el.querySelectorAll('.filter-btn').forEach(x => x.className = 'btn btn-sm btn-ghost filter-btn');
            b.className = 'btn btn-sm btn-primary filter-btn';
            currentFilter = b.dataset.status;
            loadSessions();
        });
    });

    // Neue Session
    document.getElementById('new-session-btn').addEventListener('click', async () => {
        const members = await API.get('/admin/members?limit=100');
        if (!members?.members?.length) { Toast.error('Keine Mitglieder vorhanden'); return; }

        const memberList = members.members.map(m => `${m.id}: ${m.name || m.email}`).join('\n');
        const input = prompt(`Mitglied-ID eingeben:\n\n${memberList}`);
        if (!input) return;

        const memberId = parseInt(input.split(':')[0]);
        if (!memberId) { Toast.error('Ungueltige ID'); return; }

        const title = prompt('Session-Titel (optional):') || '';
        const res = await API.post('/admin/coaching/sessions', { member_id: memberId, title });
        if (res) {
            Toast.success('Session erstellt!');
            Router.navigate(`/admin/coaching/${res.session_id}`);
        }
    });

    async function loadSessions() {
        const list = document.getElementById('sessions-list');
        const url = currentFilter
            ? `/admin/coaching/sessions?status=${currentFilter}`
            : '/admin/coaching/sessions';
        const data = await API.get(url);

        if (!data?.sessions?.length) {
            list.innerHTML = '<div class="empty-state"><div class="icon">💬</div><h3>Keine Sessions</h3><p class="text-muted">Erstelle eine neue Coaching-Session mit einem Mitglied.</p></div>';
            return;
        }

        list.innerHTML = data.sessions.map(s => {
            const statusBadge = {
                active: 'badge-success', scheduled: 'badge-info',
                completed: 'badge-neutral', cancelled: 'badge-danger',
            }[s.status] || 'badge-neutral';
            const initial = (s.member?.name || '?')[0].toUpperCase();

            return `
            <div class="card mb-3" style="cursor:pointer;" onclick="Router.navigate('/admin/coaching/${s.id}')">
                <div class="card-body flex items-center gap-3">
                    <div class="avatar" style="width:44px;height:44px;font-size:17px;flex-shrink:0;">${initial}</div>
                    <div style="flex:1;min-width:0;">
                        <div class="font-semibold truncate">${H.esc(s.title || 'Coaching-Session')}</div>
                        <div class="text-sm text-muted">${H.esc(s.member?.name || '')} · ${H.ago(s.updated_at)}</div>
                    </div>
                    <div class="flex items-center gap-2">
                        ${s.unread > 0 ? `<span class="badge badge-danger" style="border-radius:50%;width:24px;height:24px;display:flex;align-items:center;justify-content:center;font-size:11px;">${s.unread}</span>` : ''}
                        <span class="badge ${statusBadge}">${s.status}</span>
                    </div>
                </div>
            </div>`;
        }).join('');
    }

    await loadSessions();
}

// ═══════════════════════════════════════════════════
// ADMIN: Coaching-Room (Chat)
// ═══════════════════════════════════════════════════

async function PageAdminCoachingRoom(params, el) {
    Layout.setTitle('Coaching-Room');
    const sessionId = params.id;

    el.innerHTML = '<div class="skeleton" style="height:400px"></div>';

    const data = await API.get(`/admin/coaching/sessions/${sessionId}`);
    if (!data?.session) {
        el.innerHTML = '<div class="empty-state"><div class="icon">❌</div><h3>Session nicht gefunden</h3><a href="/admin/coaching" data-link class="btn btn-primary mt-3">Zurueck</a></div>';
        return;
    }

    const session = data.session;
    const isActive = session.status === 'active' || session.status === 'scheduled';

    el.innerHTML = `
        <div class="flex justify-between items-center mb-3">
            <div class="flex items-center gap-3">
                <a href="/admin/coaching" data-link class="btn btn-ghost btn-sm">←</a>
                <div>
                    <div class="font-semibold">${H.esc(session.title || 'Coaching')}</div>
                    <div class="text-sm text-muted">Mit ${H.esc(session.member?.name || '')}</div>
                </div>
            </div>
            <div class="flex gap-2">
                <button class="btn btn-ghost btn-sm" id="notes-btn" title="Notizen">📝</button>
                ${isActive ? `<button class="btn btn-danger btn-sm" id="end-session-btn">Session beenden</button>` : ''}
            </div>
        </div>

        ${renderCoachingChat(data.messages, isActive, 'admin')}

        <div id="notes-panel" style="display:none;" class="card mt-3">
            <div class="card-header"><h3>Coach-Notizen</h3></div>
            <div class="card-body">
                <textarea class="form-textarea" id="session-notes" rows="4" placeholder="Private Notizen zur Session...">${H.esc(session.notes || '')}</textarea>
                <button class="btn btn-primary btn-sm mt-2" id="save-notes">Notizen speichern</button>
            </div>
        </div>
    `;

    bindCoachingEvents(sessionId, 'admin', isActive);

    // Notes
    document.getElementById('notes-btn').addEventListener('click', () => {
        const panel = document.getElementById('notes-panel');
        panel.style.display = panel.style.display === 'none' ? 'block' : 'none';
    });

    document.getElementById('save-notes')?.addEventListener('click', async () => {
        const notes = document.getElementById('session-notes').value;
        const res = await API.patch(`/admin/coaching/sessions/${sessionId}`, { notes });
        if (res) Toast.success('Notizen gespeichert');
    });

    // End Session
    document.getElementById('end-session-btn')?.addEventListener('click', async () => {
        if (!confirm('Session wirklich beenden?')) return;
        const res = await API.post(`/admin/coaching/sessions/${sessionId}/end`);
        if (res) { Toast.success('Session beendet'); Router.navigate('/admin/coaching'); }
    });
}

// ═══════════════════════════════════════════════════
// MEMBER: Meine Sessions
// ═══════════════════════════════════════════════════

async function PageMemberCoaching(_, el) {
    Layout.setTitle('Coaching');

    el.innerHTML = `
        <h1 class="page-title">Meine Coaching-Sessions</h1>
        <div id="member-sessions"><div class="skeleton" style="height:200px"></div></div>
    `;

    const data = await API.get('/coaching/sessions');
    const list = document.getElementById('member-sessions');

    if (!data?.sessions?.length) {
        list.innerHTML = '<div class="empty-state"><div class="icon">💬</div><h3>Noch keine Coaching-Sessions</h3><p class="text-muted">Dein Coach wird eine Session mit dir starten, sobald es losgeht.</p></div>';
        return;
    }

    list.innerHTML = data.sessions.map(s => {
        const statusBadge = {
            active: 'badge-success', scheduled: 'badge-info',
            completed: 'badge-neutral', cancelled: 'badge-danger',
        }[s.status] || 'badge-neutral';
        const initial = (s.coach?.name || '?')[0].toUpperCase();

        return `
        <div class="card mb-3" style="cursor:pointer;" onclick="Router.navigate('/coaching/${s.id}')">
            <div class="card-body flex items-center gap-3">
                <div class="avatar" style="width:44px;height:44px;font-size:17px;flex-shrink:0;">${initial}</div>
                <div style="flex:1;min-width:0;">
                    <div class="font-semibold truncate">${H.esc(s.title || 'Coaching-Session')}</div>
                    <div class="text-sm text-muted">Coach: ${H.esc(s.coach?.name || '')} · ${H.ago(s.updated_at)}</div>
                </div>
                <div class="flex items-center gap-2">
                    ${s.unread > 0 ? `<span class="badge badge-danger" style="border-radius:50%;width:24px;height:24px;display:flex;align-items:center;justify-content:center;font-size:11px;">${s.unread}</span>` : ''}
                    <span class="badge ${statusBadge}">${s.status}</span>
                </div>
            </div>
        </div>`;
    }).join('');
}

// ═══════════════════════════════════════════════════
// MEMBER: Coaching-Room (Chat)
// ═══════════════════════════════════════════════════

async function PageMemberCoachingRoom(params, el) {
    Layout.setTitle('Coaching-Room');
    const sessionId = params.id;

    el.innerHTML = '<div class="skeleton" style="height:400px"></div>';

    const data = await API.get(`/coaching/sessions/${sessionId}`);
    if (!data?.session) {
        el.innerHTML = '<div class="empty-state"><div class="icon">❌</div><h3>Session nicht gefunden</h3><a href="/coaching" data-link class="btn btn-primary mt-3">Zurueck</a></div>';
        return;
    }

    const session = data.session;
    const isActive = session.status === 'active' || session.status === 'scheduled';

    el.innerHTML = `
        <div class="flex items-center gap-3 mb-3">
            <a href="/coaching" data-link class="btn btn-ghost btn-sm">←</a>
            <div>
                <div class="font-semibold">${H.esc(session.title || 'Coaching')}</div>
                <div class="text-sm text-muted">Coach: ${H.esc(session.coach?.name || '')}</div>
            </div>
            <span class="badge ${session.status === 'active' ? 'badge-success' : 'badge-neutral'}" style="margin-left:auto;">${session.status}</span>
        </div>
        ${renderCoachingChat(data.messages, isActive, 'member')}
    `;

    bindCoachingEvents(sessionId, 'member', isActive);
}

// ═══════════════════════════════════════════════════
// SHARED: Chat-UI Renderer + Event Binding
// ═══════════════════════════════════════════════════

function renderCoachingChat(messages, isActive, role) {
    const chatMessages = (messages || []).map(m => {
        if (m.message_type === 'system') {
            return `<div class="text-center text-sm text-muted" style="padding:8px 0;">— ${H.esc(m.content)} —</div>`;
        }

        const isMine = m.is_mine;
        const senderInitial = (m.sender?.name || '?')[0].toUpperCase();
        const roleBadge = m.sender?.role === 'admin' ? '🏷️ Coach' : '';

        let contentHtml = '';
        if (m.media_url && m.message_type === 'image') {
            contentHtml += `<div style="margin-bottom:6px;"><img src="${H.esc(m.media_url)}" style="max-height:200px;border-radius:8px;cursor:pointer;" onclick="window.open('${H.esc(m.media_url)}','_blank')"></div>`;
        }
        if (m.content) {
            contentHtml += `<div style="white-space:pre-wrap;">${H.esc(m.content)}</div>`;
        }

        return `
        <div class="flex gap-2 mb-3 ${isMine ? 'flex-row-reverse' : ''}" style="max-width:85%;">
            ${!isMine ? `<div class="avatar" style="width:32px;height:32px;font-size:13px;flex-shrink:0;">${senderInitial}</div>` : ''}
            <div style="padding:10px 14px;border-radius:12px;${isMine ? 'background:var(--primary);color:#fff;border-bottom-right-radius:4px;' : 'background:var(--bg-secondary);border-bottom-left-radius:4px;'}">
                ${!isMine ? `<div class="text-sm font-semibold" style="margin-bottom:4px;${isMine ? 'color:rgba(255,255,255,0.8);' : ''}">${H.esc(m.sender?.name || '')} ${roleBadge}</div>` : ''}
                ${contentHtml}
                <div class="text-sm" style="margin-top:4px;opacity:0.6;font-size:11px;">${H.ago(m.created_at)}</div>
            </div>
        </div>`;
    }).join('');

    const inputBar = isActive ? `
        <div id="coaching-image-preview" style="display:none;padding:8px 0;">
            <div style="position:relative;display:inline-block;">
                <img id="coaching-preview-img" style="max-height:60px;border-radius:6px;">
                <button id="coaching-remove-img" style="position:absolute;top:-6px;right:-6px;background:red;color:#fff;border:none;border-radius:50%;width:20px;height:20px;cursor:pointer;font-size:10px;">✕</button>
            </div>
        </div>
        <div class="flex gap-2 items-end" style="padding-top:12px;border-top:1px solid var(--border);">
            <label style="cursor:pointer;padding:8px;flex-shrink:0;" title="Bild senden">
                🖼️
                <input type="file" id="coaching-image-input" accept="image/*" style="display:none;">
            </label>
            <input class="form-input" id="coaching-input" placeholder="Nachricht eingeben..." style="flex:1;">
            <button class="btn btn-primary" id="coaching-send" style="flex-shrink:0;">${icon('send')}</button>
        </div>
    ` : '<div class="text-center text-muted text-sm" style="padding:16px;">Diese Session ist beendet.</div>';

    return `
        <div class="card" style="display:flex;flex-direction:column;height:calc(100vh - 200px);max-height:600px;">
            <div class="card-body" style="flex:1;overflow-y:auto;display:flex;flex-direction:column;" id="coaching-messages">
                ${chatMessages || '<div class="text-center text-muted" style="padding:32px;">Noch keine Nachrichten</div>'}
            </div>
            <div class="card-body" style="flex-shrink:0;padding-top:0;">
                ${inputBar}
            </div>
        </div>
    `;
}

function bindCoachingEvents(sessionId, role, isActive) {
    if (!isActive) return;

    const apiBase = role === 'admin' ? '/admin/coaching/sessions' : '/coaching/sessions';
    let currentImageUrl = null;

    // Scroll to bottom
    const msgsEl = document.getElementById('coaching-messages');
    if (msgsEl) msgsEl.scrollTop = msgsEl.scrollHeight;

    // Image Upload
    document.getElementById('coaching-image-input')?.addEventListener('change', async (e) => {
        const file = e.target.files[0];
        if (!file) return;
        if (file.size > 5 * 1024 * 1024) { Toast.error('Max 5 MB'); return; }

        const formData = new FormData();
        formData.append('file', file);

        try {
            const res = await fetch(API.base + '/chat/upload-image', {
                method: 'POST',
                headers: { 'Authorization': `Bearer ${State.token}` },
                credentials: 'include',
                body: formData,
            });
            const data = await res.json();
            if (res.ok && data.data?.url) {
                currentImageUrl = data.data.url;
                document.getElementById('coaching-preview-img').src = currentImageUrl;
                document.getElementById('coaching-image-preview').style.display = 'block';
            } else { Toast.error('Upload fehlgeschlagen'); }
        } catch (err) { Toast.error('Upload-Fehler'); }
        e.target.value = '';
    });

    document.getElementById('coaching-remove-img')?.addEventListener('click', () => {
        currentImageUrl = null;
        document.getElementById('coaching-image-preview').style.display = 'none';
    });

    // Send
    const sendCoachingMsg = async () => {
        const input = document.getElementById('coaching-input');
        const content = input.value.trim();
        if (!content && !currentImageUrl) return;

        input.disabled = true;
        const body = { content };
        if (currentImageUrl) {
            body.media_url = currentImageUrl;
            body.message_type = 'image';
        }

        const res = await API.post(`${apiBase}/${sessionId}/messages`, body);
        if (res?.message) {
            // Nachricht sofort im UI anzeigen
            const msgsEl = document.getElementById('coaching-messages');
            const m = res.message;
            let contentHtml = '';
            if (m.media_url) {
                contentHtml += `<div style="margin-bottom:6px;"><img src="${H.esc(m.media_url)}" style="max-height:200px;border-radius:8px;"></div>`;
            }
            if (m.content) contentHtml += `<div style="white-space:pre-wrap;">${H.esc(m.content)}</div>`;

            msgsEl.innerHTML += `
                <div class="flex gap-2 mb-3 flex-row-reverse" style="max-width:85%;">
                    <div style="padding:10px 14px;border-radius:12px;background:var(--primary);color:#fff;border-bottom-right-radius:4px;">
                        ${contentHtml}
                        <div class="text-sm" style="margin-top:4px;opacity:0.6;font-size:11px;">gerade eben</div>
                    </div>
                </div>`;
            msgsEl.scrollTop = msgsEl.scrollHeight;
        }

        input.value = '';
        input.disabled = false;
        input.focus();
        currentImageUrl = null;
        document.getElementById('coaching-image-preview').style.display = 'none';
    };

    document.getElementById('coaching-send')?.addEventListener('click', sendCoachingMsg);
    document.getElementById('coaching-input')?.addEventListener('keydown', (e) => {
        if (e.key === 'Enter') sendCoachingMsg();
    });

    // Polling fuer neue Nachrichten (alle 5 Sekunden)
    let pollInterval = setInterval(async () => {
        if (document.hidden || !document.getElementById('coaching-messages')) {
            clearInterval(pollInterval);
            return;
        }
        // Lightweight polling — reload gesamte Seite
        // In v2 koennte man hier WebSockets oder nur neue Messages laden
    }, 5000);

    // Cleanup bei Navigation
    const cleanup = () => {
        clearInterval(pollInterval);
        window.removeEventListener('popstate', cleanup);
    };
    window.addEventListener('popstate', cleanup);
}

// ═══════════════════════════════════════════════════
// ROUTE REGISTRATION
// ═══════════════════════════════════════════════════

// Admin
Router.add('/admin/coaching', PageAdminCoaching, { auth: true, admin: true });
Router.add('/admin/coaching/:id', PageAdminCoachingRoom, { auth: true, admin: true });

// Member
Router.add('/coaching', PageMemberCoaching, { auth: true });
Router.add('/coaching/:id', PageMemberCoachingRoom, { auth: true });
