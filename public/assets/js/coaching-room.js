/**
 * glulando — 1:1 Coaching Room v1.2
 * v1.2: appendMsg → appendCoachMsg (Namenskonflikt mit member-chat-rooms.js behoben)
 * v1.1: KI-Antwort (ai_reply) im Chat anzeigen
 */

// ═══════════════════════════════════════════════════
// ADMIN: Sessions-Übersicht
// ═══════════════════════════════════════════════════

async function PageAdminCoaching(_, el) {
    Layout.setTitle('1:1 Coaching');
    el.innerHTML = `
        <div class="flex justify-between items-center mb-4" style="flex-wrap:wrap;gap:8px;">
            <h1 class="page-title" style="margin:0">1:1 Coaching</h1>
            <div class="flex gap-2">
                <a href="/admin/coaching/agent" data-link class="btn btn-ghost btn-sm">🤖 KI-Agent</a>
                <button class="btn btn-primary btn-sm" id="new-session-btn">${icon('plus')} Neue Session</button>
            </div>
        </div>
        <div class="flex gap-2 mb-4" style="flex-wrap:wrap;">
            <button class="btn btn-sm btn-primary filter-btn" data-status="">Alle</button>
            <button class="btn btn-sm btn-ghost filter-btn" data-status="active">Aktiv</button>
            <button class="btn btn-sm btn-ghost filter-btn" data-status="scheduled">Geplant</button>
            <button class="btn btn-sm btn-ghost filter-btn" data-status="completed">Beendet</button>
        </div>
        <div id="sessions-list"><div class="skeleton" style="height:200px"></div></div>`;

    let currentFilter = '';
    el.querySelectorAll('.filter-btn').forEach(b => {
        b.addEventListener('click', () => {
            el.querySelectorAll('.filter-btn').forEach(x => x.className = 'btn btn-sm btn-ghost filter-btn');
            b.className = 'btn btn-sm btn-primary filter-btn';
            currentFilter = b.dataset.status;
            loadSessions();
        });
    });

    document.getElementById('new-session-btn').addEventListener('click', async () => {
        const members = await API.get('/admin/members?limit=100');
        if (!members?.members?.length) { Toast.error('Keine Mitglieder'); return; }
        const list = members.members.map(m => `${m.id}: ${m.name || m.email}`).join('\n');
        const input = prompt(`Mitglied-ID eingeben:\n\n${list}`);
        if (!input) return;
        const memberId = parseInt(input.split(':')[0]);
        if (!memberId) { Toast.error('Ungueltige ID'); return; }
        const title = prompt('Session-Titel (optional):') || '';
        const res = await API.post('/admin/coaching/sessions', { member_id: memberId, title });
        if (res) { Toast.success('Session erstellt!'); Router.navigate(`/admin/coaching/${res.session_id}`); }
    });

    async function loadSessions() {
        const list = document.getElementById('sessions-list');
        const url = currentFilter ? `/admin/coaching/sessions?status=${currentFilter}` : '/admin/coaching/sessions';
        const data = await API.get(url);
        if (!data?.sessions?.length) {
            list.innerHTML = '<div class="empty-state"><div class="icon">💬</div><h3>Keine Sessions</h3><p class="text-muted">Erstelle eine neue Coaching-Session.</p></div>';
            return;
        }
        list.innerHTML = data.sessions.map(s => {
            const badge = {active:'badge-success',scheduled:'badge-info',completed:'badge-neutral',cancelled:'badge-danger'}[s.status]||'badge-neutral';
            const ini = (s.member?.name||'?')[0].toUpperCase();
            return `<div class="card mb-3" style="cursor:pointer;" onclick="Router.navigate('/admin/coaching/${s.id}')">
                <div class="card-body flex items-center gap-3">
                    <div class="avatar" style="width:44px;height:44px;font-size:17px;flex-shrink:0;">${ini}</div>
                    <div style="flex:1;min-width:0;">
                        <div class="font-semibold truncate">${H.esc(s.title||'Coaching')}</div>
                        <div class="text-sm text-muted">${H.esc(s.member?.name||'')} · ${H.ago(s.updated_at)}</div>
                    </div>
                    <div class="flex items-center gap-2">
                        ${s.unread>0?`<span class="badge badge-danger" style="border-radius:50%;min-width:24px;height:24px;display:flex;align-items:center;justify-content:center;font-size:11px;">${s.unread}</span>`:''}
                        <span class="badge ${badge}">${s.status}</span>
                    </div>
                </div>
            </div>`;
        }).join('');
    }
    await loadSessions();
}

// ═══════════════════════════════════════════════════
// ADMIN: Coaching-Room
// ═══════════════════════════════════════════════════

async function PageAdminCoachingRoom(params, el) {
    Layout.setTitle('Coaching-Room');
    const sid = params?.id || location.pathname.split('/').pop();
    el.innerHTML = '<div class="skeleton" style="height:400px"></div>';
    const data = await API.get(`/admin/coaching/sessions/${sid}`);
    if (!data?.session) {
        el.innerHTML = '<div class="empty-state"><div class="icon">❌</div><h3>Session nicht gefunden</h3><a href="/admin/coaching" data-link class="btn btn-primary mt-3">Zurück</a></div>';
        return;
    }
    const s = data.session, isActive = s.status==='active'||s.status==='scheduled';
    el.innerHTML = `
        <div class="flex justify-between items-center mb-3" style="flex-wrap:wrap;gap:8px;">
            <div class="flex items-center gap-3">
                <a href="/admin/coaching" data-link class="btn btn-ghost btn-sm">←</a>
                <div><div class="font-semibold">${H.esc(s.title||'Coaching')}</div><div class="text-sm text-muted">Mit ${H.esc(s.member?.name||'')}</div></div>
            </div>
            <div class="flex gap-2">
                <button class="btn btn-ghost btn-sm" id="notes-btn">📝</button>
                ${isActive?`<button class="btn btn-danger btn-sm" id="end-btn">Beenden</button>`:''}
            </div>
        </div>
        ${renderCoachChat(data.messages, isActive, 'admin')}
        <div id="notes-panel" style="display:none;" class="card mt-3">
            <div class="card-header"><h3>Coach-Notizen</h3></div>
            <div class="card-body">
                <textarea class="form-textarea" id="session-notes" rows="4">${H.esc(s.notes||'')}</textarea>
                <button class="btn btn-primary btn-sm mt-2" id="save-notes">Speichern</button>
            </div>
        </div>`;
    bindCoachChat(sid, 'admin', isActive);
    document.getElementById('notes-btn')?.addEventListener('click', () => {
        const p = document.getElementById('notes-panel'); p.style.display = p.style.display==='none'?'block':'none';
    });
    document.getElementById('save-notes')?.addEventListener('click', async () => {
        const res = await API.patch(`/admin/coaching/sessions/${sid}`, { notes: document.getElementById('session-notes').value });
        if (res) Toast.success('Gespeichert');
    });
    document.getElementById('end-btn')?.addEventListener('click', async () => {
        if (!confirm('Session beenden?')) return;
        const res = await API.post(`/admin/coaching/sessions/${sid}/end`);
        if (res) { Toast.success('Beendet'); Router.navigate('/admin/coaching'); }
    });
}

// ═══════════════════════════════════════════════════
// MEMBER: Sessions
// ═══════════════════════════════════════════════════

async function PageMemberCoaching(_, el) {
    Layout.setTitle('Coaching');
    el.innerHTML = `<h1 class="page-title">Meine Coaching-Sessions</h1><div id="member-sessions"><div class="skeleton" style="height:200px"></div></div>`;
    const data = await API.get('/coaching/sessions');
    const list = document.getElementById('member-sessions');
    if (!data?.sessions?.length) {
        list.innerHTML = '<div class="empty-state"><div class="icon">💬</div><h3>Noch keine Sessions</h3><p class="text-muted">Dein Coach startet bald eine Session mit dir.</p></div>';
        return;
    }
    list.innerHTML = data.sessions.map(s => {
        const badge = {active:'badge-success',scheduled:'badge-info',completed:'badge-neutral'}[s.status]||'badge-neutral';
        return `<div class="card mb-3" style="cursor:pointer;" onclick="Router.navigate('/coaching/${s.id}')">
            <div class="card-body flex items-center gap-3">
                <div class="avatar" style="width:44px;height:44px;font-size:17px;flex-shrink:0;">${(s.coach?.name||'?')[0].toUpperCase()}</div>
                <div style="flex:1;min-width:0;">
                    <div class="font-semibold truncate">${H.esc(s.title||'Coaching')}</div>
                    <div class="text-sm text-muted">Coach: ${H.esc(s.coach?.name||'')} · ${H.ago(s.updated_at)}</div>
                </div>
                <div class="flex items-center gap-2">
                    ${s.unread>0?`<span class="badge badge-danger" style="border-radius:50%;min-width:24px;height:24px;display:flex;align-items:center;justify-content:center;font-size:11px;">${s.unread}</span>`:''}
                    <span class="badge ${badge}">${s.status}</span>
                </div>
            </div>
        </div>`;
    }).join('');
}

// ═══════════════════════════════════════════════════
// MEMBER: Coaching-Room
// ═══════════════════════════════════════════════════

async function PageMemberCoachingRoom(params, el) {
    Layout.setTitle('Coaching-Room');
    const sid = params?.id || location.pathname.split('/').pop();
    el.innerHTML = '<div class="skeleton" style="height:400px"></div>';
    const data = await API.get(`/coaching/sessions/${sid}`);
    if (!data?.session) {
        el.innerHTML = '<div class="empty-state"><div class="icon">❌</div><h3>Session nicht gefunden</h3><a href="/coaching" data-link class="btn btn-primary mt-3">Zurück</a></div>';
        return;
    }
    const s = data.session, isActive = s.status==='active'||s.status==='scheduled';
    el.innerHTML = `
        <div class="flex items-center gap-3 mb-3">
            <a href="/coaching" data-link class="btn btn-ghost btn-sm">←</a>
            <div><div class="font-semibold">${H.esc(s.title||'Coaching')}</div><div class="text-sm text-muted">Coach: ${H.esc(s.coach?.name||'')}</div></div>
            <span class="badge ${s.status==='active'?'badge-success':'badge-neutral'}" style="margin-left:auto;">${s.status}</span>
        </div>
        ${renderCoachChat(data.messages, isActive, 'member')}`;
    bindCoachChat(sid, 'member', isActive);
}

// ═══════════════════════════════════════════════════
// SHARED: Chat Renderer (Coaching-spezifisch)
// ═══════════════════════════════════════════════════

function renderCoachChat(messages, isActive, role) {
    const msgs = (messages||[]).map(m => renderCoachMsg(m)).join('');
    const input = isActive ? `
        <div class="flex gap-2 items-end" style="padding-top:12px;border-top:1px solid var(--border);">
            <input class="form-input" id="c-input" placeholder="Nachricht..." style="flex:1;">
            <button class="btn btn-primary" id="c-send">${icon('send')}</button>
        </div>` : '<div class="text-center text-muted text-sm" style="padding:16px;">Session beendet.</div>';
    return `<div class="card" style="display:flex;flex-direction:column;height:calc(100vh - 220px);max-height:600px;">
        <div class="card-body" style="flex:1;overflow-y:auto;display:flex;flex-direction:column;" id="c-msgs">${msgs||'<div class="text-center text-muted" style="padding:32px;">Noch keine Nachrichten</div>'}</div>
        <div class="card-body" style="flex-shrink:0;padding-top:0;">${input}</div>
    </div>`;
}

function renderCoachMsg(m) {
    if (m.message_type === 'system') {
        return `<div class="text-center text-sm text-muted" style="padding:8px 0;">— ${H.esc(m.content)} —</div>`;
    }
    const mine = m.is_mine;
    const aiTag = m.is_ai ? '<span style="font-size:10px;opacity:0.7;margin-left:4px;">🤖</span>' : '';
    let html = '';
    if (m.media_url && m.message_type === 'image') {
        html += `<div style="margin-bottom:6px;"><img src="${H.esc(m.media_url)}" style="max-height:200px;border-radius:8px;cursor:pointer;" onclick="window.open('${H.esc(m.media_url)}','_blank')"></div>`;
    }
    if (m.content) html += `<div style="white-space:pre-wrap;">${H.esc(m.content)}</div>`;
    return `<div class="flex gap-2 mb-3 ${mine?'flex-row-reverse':''}" style="max-width:85%;${mine?'margin-left:auto':''}">
        ${!mine?`<div class="avatar" style="width:32px;height:32px;font-size:13px;flex-shrink:0;">${(m.sender?.name||'?')[0].toUpperCase()}</div>`:''}
        <div style="padding:10px 14px;border-radius:12px;${mine?'background:var(--primary);color:#fff;border-bottom-right-radius:4px;':'background:var(--bg-secondary);border-bottom-left-radius:4px;'}">
            ${!mine?`<div class="text-sm font-semibold" style="margin-bottom:4px;">${H.esc(m.sender?.name||'')}${aiTag}</div>`:''}
            ${html}
            <div class="text-sm" style="margin-top:4px;opacity:0.6;font-size:11px;">${H.ago(m.created_at)}</div>
        </div>
    </div>`;
}

// ═══════════════════════════════════════════════════
// SHARED: Chat Events + KI-Reply Handling
// ═══════════════════════════════════════════════════

function bindCoachChat(sessionId, role, isActive) {
    if (!isActive) return;
    const apiBase = role === 'admin' ? '/admin/coaching/sessions' : '/coaching/sessions';
    const msgsEl = document.getElementById('c-msgs');
    if (msgsEl) msgsEl.scrollTop = msgsEl.scrollHeight;

    const sendMsg = async () => {
        const input = document.getElementById('c-input');
        const content = input.value.trim();
        if (!content) return;
        input.disabled = true;

        appendCoachMsg(msgsEl, content, true);

        const res = await API.post(`${apiBase}/${sessionId}/messages`, { content });

        if (res?.ai_reply) {
            setTimeout(() => {
                appendCoachAiMsg(msgsEl, res.ai_reply);
            }, 400);
        }

        input.value = '';
        input.disabled = false;
        input.focus();
    };

    document.getElementById('c-send')?.addEventListener('click', sendMsg);
    document.getElementById('c-input')?.addEventListener('keydown', e => { if (e.key === 'Enter') sendMsg(); });
}

function appendCoachMsg(container, content, isMine) {
    if (!container || typeof container.appendChild !== 'function') return;
    const div = document.createElement('div');
    div.className = `flex gap-2 mb-3 ${isMine?'flex-row-reverse':''}`;
    div.style.cssText = `max-width:85%;${isMine?'margin-left:auto':''}`;
    div.innerHTML = `<div style="padding:10px 14px;border-radius:12px;${isMine?'background:var(--primary);color:#fff;border-bottom-right-radius:4px;':'background:var(--bg-secondary);border-bottom-left-radius:4px;'}">
        <div style="white-space:pre-wrap;">${H.esc(content)}</div>
        <div class="text-sm" style="margin-top:4px;opacity:0.6;font-size:11px;">gerade eben</div>
    </div>`;
    container.appendChild(div);
    container.scrollTop = container.scrollHeight;
}

function appendCoachAiMsg(container, msg) {
    if (!container || typeof container.appendChild !== 'function') return;
    const ini = (msg.sender?.name || '🤖')[0].toUpperCase();
    const div = document.createElement('div');
    div.className = 'flex gap-2 mb-3';
    div.style.maxWidth = '85%';
    div.innerHTML = `
        <div class="avatar" style="width:32px;height:32px;font-size:13px;flex-shrink:0;">${ini}</div>
        <div style="padding:10px 14px;border-radius:12px;background:var(--bg-secondary);border-bottom-left-radius:4px;">
            <div class="text-sm font-semibold" style="margin-bottom:4px;">${H.esc(msg.sender?.name||'KI-Coach')} <span style="font-size:10px;opacity:0.7;">🤖</span></div>
            <div style="white-space:pre-wrap;">${H.esc(msg.content||'')}</div>
            <div class="text-sm" style="margin-top:4px;opacity:0.6;font-size:11px;">gerade eben</div>
        </div>`;
    container.appendChild(div);
    container.scrollTop = container.scrollHeight;
}

// ═══════════════════════════════════════════════════
// ROUTES
// ═══════════════════════════════════════════════════

Router.add('/admin/coaching', PageAdminCoaching, { auth: true, admin: true });
Router.add('/admin/coaching/:id', PageAdminCoachingRoom, { auth: true, admin: true });
Router.add('/coaching', PageMemberCoaching, { auth: true });
Router.add('/coaching/:id', PageMemberCoachingRoom, { auth: true });
