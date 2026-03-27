/**
 * glulando — Member Chat Rooms v1.4
 * v1.4: showGroupInfo — DELETE /chat-rooms/{id}/delete-group (kein Body noetig)
 *       Bugfix: res-Checks fuer leave() und delete corrected
 * v1.3: showGroupInfo — Owner sieht "Gruppe loeschen" statt "Verlassen"
 * v1.2: lastId nach Send aus Response updaten
 * v1.1: _crSending Flag mit finally verhindert Deadlock
 */

// ══ Routes ══
Router.add('/messages', PageChatRooms, { auth: true });
Router.add('/messages/:id', PageChatRoom, { auth: true });

// ══ Raum-Liste ══
async function PageChatRooms(_, el) {
    Layout.setTitle('Nachrichten');
    el.innerHTML = `<div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">Nachrichten</h1>
        <button class="btn btn-primary btn-sm" id="cr-new-group">${icon('plus')} Gruppe</button>
    </div>
    <div id="cr-search" class="mb-3"><input class="form-input" id="cr-filter" placeholder="Suche..." style="max-width:100%;"></div>
    <div id="cr-list"><div class="skeleton" style="height:200px"></div></div>`;

    document.getElementById('cr-new-group')?.addEventListener('click', showCreateGroupModal);
    document.getElementById('cr-filter')?.addEventListener('input', (e) => {
        const q = e.target.value.toLowerCase();
        document.querySelectorAll('.cr-room-item').forEach(el => {
            el.style.display = el.dataset.name?.toLowerCase().includes(q) ? '' : 'none';
        });
    });
    await loadRoomList();
}

async function loadRoomList() {
    const data = await API.get('/chat-rooms');
    const list = document.getElementById('cr-list');
    if (!list) return;
    const rooms = data?.rooms || [];
    if (!rooms.length) {
        list.innerHTML = `<div class="empty-state"><div class="icon">💬</div><h3>Noch keine Chats</h3>
            <p>Starte einen Chat im Community Feed oder erstelle eine Gruppe.</p></div>`;
        return;
    }
    list.innerHTML = rooms.map(r => {
        const name = r.type === 'dm' ? (r.partner?.name || 'Chat') : (r.emoji || '👥') + ' ' + r.name;
        const initials = r.type === 'dm' ? (r.partner?.name?.[0] || '?').toUpperCase() : (r.emoji || '👥');
        const preview = r.last_message ? (r.type === 'group' && r.last_sender ? r.last_sender.split(' ')[0] + ': ' : '') + H.truncate(r.last_message, 50) : 'Noch keine Nachrichten';
        const time = r.last_message_at ? H.ago(r.last_message_at) : '';
        const unread = r.unread > 0 ? `<span class="badge badge-danger" style="font-size:11px;min-width:20px;text-align:center;">${r.unread}</span>` : '';
        return `<div class="card mb-2 cr-room-item" data-name="${H.esc(name)}" style="cursor:pointer;" onclick="Router.navigate('/messages/${r.id}')">
            <div class="card-body" style="padding:12px 16px;">
                <div class="flex items-center gap-3">
                    <div class="avatar" style="width:42px;height:42px;font-size:${r.type === 'dm' ? '16px' : '20px'};flex-shrink:0;">${initials}</div>
                    <div style="flex:1;min-width:0;">
                        <div class="flex justify-between items-center">
                            <span class="font-semibold truncate" style="font-size:14px;">${H.esc(name)}</span>
                            <span class="text-sm text-muted" style="flex-shrink:0;margin-left:8px;">${time}</span>
                        </div>
                        <div class="flex justify-between items-center" style="margin-top:2px;">
                            <span class="text-sm text-muted truncate">${H.esc(preview)}</span>
                            ${unread}
                        </div>
                    </div>
                </div>
            </div>
        </div>`;
    }).join('');
}

// ══ Chat-Ansicht ══
let _crPoll = null;
let _crSending = false;

async function PageChatRoom(params, el) {
    clearInterval(_crPoll);
    _crSending = false;
    const roomId = params.id;
    el.innerHTML = `<div class="cr-chat-wrap">
        <div class="cr-header" id="cr-header"><span class="spinner-sm"></span></div>
        <div class="cr-messages" id="cr-msgs"></div>
        <div class="cr-input-bar">
            <input class="form-input" id="cr-input" placeholder="Nachricht..." autocomplete="off" style="border-radius:20px;">
            <button class="btn btn-primary" id="cr-send" style="border-radius:50%;width:42px;height:42px;padding:0;">${icon('send')}</button>
        </div>
    </div>`;
    injectChatRoomCSS();

    const data = await API.get(`/chat-rooms/${roomId}/messages`);
    if (!data) { Toast.error('Chat nicht gefunden'); Router.navigate('/messages'); return; }

    const room = data.room;
    const rName = room.type === 'dm' ? (room.partner?.name || 'Chat') : (room.emoji || '👥') + ' ' + room.name;
    Layout.setTitle(rName);

    document.getElementById('cr-header').innerHTML = `
        <div class="flex items-center gap-3" style="flex:1;min-width:0;">
            <button class="btn btn-ghost btn-sm" onclick="Router.navigate('/messages')" style="padding:6px;">${icon('close')}</button>
            <span class="font-semibold truncate">${H.esc(rName)}</span>
            ${room.type === 'group' ? `<span class="text-sm text-muted">${room.member_count} Mitglieder</span>` : ''}
        </div>
        ${room.type === 'group' ? `<button class="btn btn-ghost btn-sm" id="cr-info-btn" title="Info">⋮</button>` : ''}`;

    renderMessages(data.messages || []);
    await API.post(`/chat-rooms/${roomId}/read`);

    let lastId = (data.messages || []).length ? data.messages[data.messages.length - 1].id : 0;
    window.__crUpdateLastId = function(id) { if (id > lastId) lastId = id; };

    const sendMsg = async () => {
        if (_crSending) return;
        const inp = document.getElementById('cr-input');
        const btn = document.getElementById('cr-send');
        const text = inp?.value?.trim();
        if (!text) return;
        _crSending = true;
        inp.value = '';
        if (btn) { btn.disabled = true; btn.style.opacity = '0.5'; }
        appendMsg({ content: text, is_mine: true, message_type: 'text', sender: { name: H.userName(State.user) }, created_at: new Date().toISOString() });
        try {
            const res = await API.post(`/chat-rooms/${roomId}/messages`, { content: text });
            if (!res) {
                inp.value = text;
            } else if (res.message?.id) {
                lastId = Math.max(lastId, res.message.id);
            }
        } finally {
            _crSending = false;
            if (btn) { btn.disabled = false; btn.style.opacity = ''; }
        }
    };
    document.getElementById('cr-send')?.addEventListener('click', sendMsg);
    document.getElementById('cr-input')?.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); sendMsg(); } });
    document.getElementById('cr-input')?.focus();

    _crPoll = setInterval(async () => {
        const fresh = await API.get(`/chat-rooms/${roomId}/messages?limit=20`);
        if (!fresh?.messages?.length) return;
        const newMsgs = fresh.messages.filter(m => m.id > lastId);
        newMsgs.forEach(m => appendMsg(m));
        if (newMsgs.length) {
            lastId = newMsgs[newMsgs.length - 1].id;
            API.post(`/chat-rooms/${roomId}/read`);
        }
    }, 3000);

    document.getElementById('cr-info-btn')?.addEventListener('click', () => showGroupInfo(room));
}

function renderMessages(msgs) {
    const el = document.getElementById('cr-msgs');
    if (!el) return;
    el.innerHTML = msgs.map(m => msgHtml(m)).join('');
    el.scrollTop = el.scrollHeight;
}

function appendMsg(m) {
    const el = document.getElementById('cr-msgs');
    if (!el) return;
    el.insertAdjacentHTML('beforeend', msgHtml(m));
    el.scrollTop = el.scrollHeight;
}

function msgHtml(m) {
    if (m.message_type === 'system') {
        return `<div class="cr-msg-system">${H.esc(m.content)}</div>`;
    }
    const cls = m.is_mine ? 'cr-msg-mine' : 'cr-msg-other';
    const name = !m.is_mine ? `<div class="cr-msg-name">${H.esc(m.sender?.name || '')}</div>` : '';
    const edited = m.is_edited ? ' <span style="opacity:.4;font-size:11px;">(bearbeitet)</span>' : '';
    const time = m.created_at ? new Date(m.created_at).toLocaleTimeString('de-DE', { hour: '2-digit', minute: '2-digit' }) : '';
    return `<div class="cr-msg ${cls}">
        ${name}<div class="cr-msg-bubble">${H.esc(m.content || '')}${edited}</div>
        <div class="cr-msg-time">${time}</div>
    </div>`;
}

// ══ Gruppe erstellen (wird durch member-chat-rooms-create.js ueberschrieben) ══
async function showCreateGroupModal() {
    const members = await API.get('/users?limit=50');
    const users = (members?.users || members?.data || []).filter(u => u.id !== State.user?.id);

    const overlay = document.createElement('div');
    overlay.className = 'modal-overlay';
    overlay.id = 'cr-modal';
    overlay.innerHTML = `<div class="modal" style="max-width:480px;">
        <div class="modal-header"><h3>Neue Gruppe (5 Credits)</h3><button class="btn btn-ghost btn-sm" onclick="document.getElementById('cr-modal')?.remove()">&#10005;</button></div>
        <div class="modal-body">
            <div class="form-group"><label class="form-label">Name</label><input class="form-input" id="cg-name" placeholder="z.B. Mastermind Q2" maxlength="100"></div>
            <div class="form-group"><label class="form-label">Emoji</label>
                <div class="flex gap-2" id="cg-emojis">${['💬','🚀','💡','🎯','🔥','👥','💎','📚'].map(e => `<button class="btn btn-secondary btn-sm cg-emoji" data-e="${e}" style="font-size:18px;padding:6px 10px;">${e}</button>`).join('')}</div>
            </div>
            <div class="form-group"><label class="form-label">Mitglieder einladen</label>
                <div id="cg-members" style="max-height:200px;overflow-y:auto;">
                ${users.map(u => `<label style="display:flex;align-items:center;gap:8px;padding:6px 0;cursor:pointer;">
                    <input type="checkbox" class="cg-check" value="${u.id}" style="width:18px;height:18px;">
                    <span>${H.esc((u.first_name || u.name || u.email))}</span>
                </label>`).join('') || '<p class="text-muted">Keine Mitglieder gefunden.</p>'}
                </div>
            </div>
        </div>
        <div class="modal-footer"><button class="btn btn-secondary" onclick="document.getElementById('cr-modal')?.remove()">Abbrechen</button>
            <button class="btn btn-primary" id="cg-submit">Gruppe erstellen</button></div>
    </div>`;
    document.body.appendChild(overlay);

    let selectedEmoji = null;
    overlay.querySelectorAll('.cg-emoji').forEach(b => b.addEventListener('click', () => {
        overlay.querySelectorAll('.cg-emoji').forEach(x => x.style.outline = 'none');
        b.style.outline = '2px solid var(--primary)';
        selectedEmoji = b.dataset.e;
    }));

    document.getElementById('cg-submit')?.addEventListener('click', async () => {
        const name = document.getElementById('cg-name')?.value?.trim();
        if (!name) { Toast.error('Name eingeben'); return; }
        const ids = [...overlay.querySelectorAll('.cg-check:checked')].map(c => parseInt(c.value));
        const btn = document.getElementById('cg-submit');
        btn.disabled = true; btn.textContent = 'Wird erstellt...';
        const res = await API.post('/chat-rooms', { type: 'group', name, emoji: selectedEmoji, member_ids: ids });
        if (res?.room_id) {
            overlay.remove();
            Toast.success('Gruppe erstellt!');
            Router.navigate('/messages/' + res.room_id);
        } else { btn.disabled = false; btn.textContent = 'Gruppe erstellen'; }
    });
}

// ══ Gruppen-Info Modal — v1.4: Eigener delete-group Endpoint ══
function showGroupInfo(room) {
    if (!room || !room.members) return;
    document.getElementById('cr-info-modal')?.remove();

    // Pruefen ob aktueller User Owner ist
    const myId = State.user?.id;
    const myMembership = room.members.find(function(m) {
        return String(m.id) === String(myId);
    });
    const isOwner = (myMembership?.role === 'owner');

    const overlay = document.createElement('div');
    overlay.className = 'modal-overlay';
    overlay.id = 'cr-info-modal';
    overlay.innerHTML = `<div class="modal" style="max-width:400px;">
        <div class="modal-header">
            <h3>${H.esc((room.emoji || '') + ' ' + (room.name || 'Gruppe'))}</h3>
            <button class="btn btn-ghost btn-sm" onclick="document.getElementById('cr-info-modal')?.remove()">&#10005;</button>
        </div>
        <div class="modal-body">
            <h4 class="text-sm font-semibold mb-2">${room.member_count} Mitglieder</h4>
            ${room.members.map(m => `
                <div class="flex items-center gap-2 mb-2">
                    <div class="avatar" style="width:28px;height:28px;font-size:12px;">${(m.name?.[0] || '?').toUpperCase()}</div>
                    <span class="text-sm">${H.esc(m.name || '')}</span>
                    ${m.role === 'owner' ? '<span class="badge badge-warning" style="font-size:10px;">Owner</span>' : ''}
                </div>`).join('')}
        </div>
        <div class="modal-footer" style="gap:8px;">
            ${isOwner
                ? `<button class="btn btn-danger btn-sm" id="cr-delete-btn">&#128465; Gruppe l&ouml;schen</button>`
                : `<button class="btn btn-secondary btn-sm" id="cr-leave-btn">Verlassen</button>`
            }
            <button class="btn btn-ghost btn-sm" onclick="document.getElementById('cr-info-modal')?.remove()">Schlie&szlig;en</button>
        </div>
    </div>`;
    document.body.appendChild(overlay);

    // ── Owner: Gruppe loeschen via dediziertem Endpoint (kein Body noetig) ──
    document.getElementById('cr-delete-btn')?.addEventListener('click', async function() {
        var roomName = room.name || 'Gruppe';
        if (!confirm('Gruppe "' + roomName + '" wirklich f\u00fcr alle Mitglieder l\u00f6schen?\n\nDies kann nicht r\u00fcckg\u00e4ngig gemacht werden.')) return;

        var btn = document.getElementById('cr-delete-btn');
        if (!btn) return;
        btn.disabled = true;
        btn.textContent = 'Wird gel\u00f6scht...';

        try {
            // Eigener Endpoint: kein Body, kein php://input Problem
            var res = await fetch(API.base + '/chat-rooms/' + room.id + '/delete-group', {
                method: 'DELETE',
                headers: {
                    'Authorization': 'Bearer ' + State.token,
                    'Content-Type': 'application/json'
                },
                credentials: 'include'
            });
            var d = await res.json();
            if (res.ok) {
                overlay.remove();
                clearInterval(_crPoll);
                Toast.success('Gruppe gel\u00f6scht');
                Router.navigate('/messages');
            } else {
                btn.disabled = false;
                btn.textContent = '\uD83D\uDDD1\uFE0F Gruppe l\u00f6schen';
                Toast.error(d?.message || 'Fehler beim L\u00f6schen');
            }
        } catch (ex) {
            btn.disabled = false;
            btn.textContent = '\uD83D\uDDD1\uFE0F Gruppe l\u00f6schen';
            Toast.error('Verbindungsfehler');
        }
    });

    // ── Nicht-Owner: Verlassen ──
    document.getElementById('cr-leave-btn')?.addEventListener('click', async function() {
        if (!confirm('Gruppe wirklich verlassen?')) return;
        var btn = document.getElementById('cr-leave-btn');
        if (btn) { btn.disabled = true; btn.textContent = 'Verlasse...'; }
        try {
            var res = await fetch(API.base + '/chat-rooms/' + room.id, {
                method: 'DELETE',
                headers: { 'Authorization': 'Bearer ' + State.token },
                credentials: 'include'
            });
            if (res.ok) {
                overlay.remove();
                clearInterval(_crPoll);
                Toast.info('Verlassen');
                Router.navigate('/messages');
            } else {
                var d = await res.json().catch(function(){return {};});
                if (btn) { btn.disabled = false; btn.textContent = 'Verlassen'; }
                Toast.error(d?.message || 'Fehler');
            }
        } catch (ex) {
            if (btn) { btn.disabled = false; btn.textContent = 'Verlassen'; }
            Toast.error('Verbindungsfehler');
        }
    });
}

// ══ DM-Button im Feed ══
document.addEventListener('click', (e) => {
    const btn = e.target.closest('.cr-dm-btn');
    if (!btn) return;
    e.preventDefault();
    const uid = btn.dataset.uid;
    if (uid) {
        API.post('/chat-rooms/dm/' + uid).then(res => {
            if (res?.room_id) Router.navigate('/messages/' + res.room_id);
        });
    }
});

// ══ CSS ══
function injectChatRoomCSS() {
    if (document.getElementById('cr-css')) return;
    const s = document.createElement('style');
    s.id = 'cr-css';
    s.textContent = `
.cr-chat-wrap{display:flex;flex-direction:column;height:calc(100vh - var(--header-h,64px) - 48px);height:calc(100dvh - var(--header-h,64px) - 48px)}
.cr-header{display:flex;align-items:center;justify-content:space-between;padding:10px 16px;border-bottom:1px solid var(--border);flex-shrink:0;gap:8px}
.cr-messages{flex:1;overflow-y:auto;padding:12px 16px;display:flex;flex-direction:column;gap:6px}
.cr-input-bar{display:flex;gap:8px;padding:12px 16px;border-top:1px solid var(--border);flex-shrink:0;padding-bottom:calc(12px + env(safe-area-inset-bottom,0px))}
.cr-msg{display:flex;flex-direction:column;max-width:80%}
.cr-msg-mine{align-self:flex-end;align-items:flex-end}
.cr-msg-other{align-self:flex-start;align-items:flex-start}
.cr-msg-bubble{padding:8px 14px;border-radius:16px;font-size:14px;line-height:1.5;word-break:break-word}
.cr-msg-mine .cr-msg-bubble{background:var(--primary);color:#fff;border-bottom-right-radius:4px}
.cr-msg-other .cr-msg-bubble{background:var(--bg-card);border:1px solid var(--border);border-bottom-left-radius:4px}
.cr-msg-name{font-size:11px;font-weight:600;color:var(--text-muted);margin-bottom:2px}
.cr-msg-time{font-size:10px;color:var(--text-muted);margin-top:1px}
.cr-msg-system{text-align:center;font-size:12px;color:var(--text-muted);font-style:italic;padding:4px 0}
@media(max-width:768px){.cr-chat-wrap{height:calc(100dvh - 56px - 16px)}.cr-msg{max-width:90%}}`;
    document.head.appendChild(s);
}

// ══ Cleanup bei Navigation ══
const _origCRResolve = Router.resolve;
Router.resolve = async function() {
    if (!location.pathname.startsWith('/messages/')) clearInterval(_crPoll);
    return _origCRResolve.apply(this, arguments);
};
