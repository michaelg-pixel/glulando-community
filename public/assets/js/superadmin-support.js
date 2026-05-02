/**
 * glulando — SuperAdmin Support Center v3.2
 * v3.2: Tickets werden sortiert: ungelesen → offen → priorität → recency desc
 * v3.1: Responsive Layout (Mobile: stacked, Desktop: 2-col)
 * Voice-Nachrichten über /upload/voice auf Server gespeichert.
 * Abhängig von: superadmin-core.js (uploadVoiceBlob)
 */

async function PageSASupport(_, el) {
    Layout.setTitle('Support-Center');

    let currentFilter = 'all', currentPriority = '', searchQuery = '';
    let selectedTicket = null, isRecording = false, mediaRecorder = null, audioChunks = [];

    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">${icon('headset')} Support-Center</h1>
        <button class="btn btn-primary" id="new-ticket-btn">${icon('plus')} Neues Ticket</button>
    </div>
    <div id="sa-support-area"><div class="skeleton" style="height:500px"></div></div>`;

    const data = await API.get('/superadmin/support/tickets');
    const tickets = data?.tickets || [];

    // v3.2 — Sortierung: 1) ungelesen 2) Status (offen zuerst) 3) Priorität 4) letzte Aktivität desc
    const STATUS_RANK = { open: 1, in_progress: 2, waiting: 3, resolved: 4, closed: 5 };
    const PRIO_RANK = { urgent: 1, high: 2, normal: 3, low: 4 };
    function sortTickets() {
        tickets.sort((a, b) => {
            const aU = a.is_read_by_admin ? 1 : 0, bU = b.is_read_by_admin ? 1 : 0;
            if (aU !== bU) return aU - bU;
            const aS = STATUS_RANK[a.status] || 9, bS = STATUS_RANK[b.status] || 9;
            if (aS !== bS) return aS - bS;
            const aP = PRIO_RANK[a.priority] || 9, bP = PRIO_RANK[b.priority] || 9;
            if (aP !== bP) return aP - bP;
            const aT = new Date(a.last_message_at || a.updated_at || 0).getTime();
            const bT = new Date(b.last_message_at || b.updated_at || 0).getTime();
            return bT - aT;
        });
    }
    sortTickets();

    const openCount = tickets.filter(t => t.status === 'open').length;
    const inProgressCount = tickets.filter(t => t.status === 'in_progress').length;
    const resolvedCount = tickets.filter(t => t.status === 'resolved' || t.status === 'closed').length;
    const urgentCount = tickets.filter(t => t.priority === 'high' || t.priority === 'urgent').length;

    const area = document.getElementById('sa-support-area');
    area.innerHTML = `
    <style>
        #support-layout{display:grid;grid-template-columns:1fr;gap:16px;}
        @media(min-width:769px){#support-layout{grid-template-columns:340px 1fr;}}
        #ticket-list{max-height:500px;overflow-y:auto;}
        @media(min-width:769px){#ticket-list{max-height:620px;}}
    </style>
    <div class="kpi-grid mb-4">
        <div class="card kpi-card" style="border-left:4px solid #F59E0B;"><div class="kpi-label">Offen</div><div class="kpi-value" style="color:#F59E0B;">${openCount}</div></div>
        <div class="card kpi-card" style="border-left:4px solid #3B82F6;"><div class="kpi-label">In Bearbeitung</div><div class="kpi-value" style="color:#3B82F6;">${inProgressCount}</div></div>
        <div class="card kpi-card" style="border-left:4px solid #22C55E;"><div class="kpi-label">Erledigt</div><div class="kpi-value" style="color:#22C55E;">${resolvedCount}</div></div>
        <div class="card kpi-card" style="border-left:4px solid #EF4444;"><div class="kpi-label">Dringend</div><div class="kpi-value" style="color:#EF4444;">${urgentCount}</div></div>
    </div>
    <div class="flex gap-3 mb-4 flex-wrap items-center">
        <input class="form-input" id="ticket-search" placeholder="Suche Betreff, E-Mail, #ID…" style="max-width:260px;min-width:160px;">
        <div class="tabs" id="ticket-tabs" style="margin:0;overflow-x:auto;">
            <button class="tab active" data-filter="all">Alle (${tickets.length})</button>
            <button class="tab" data-filter="open">Offen (${openCount})</button>
            <button class="tab" data-filter="in_progress">In Arbeit</button>
            <button class="tab" data-filter="resolved">Erledigt</button>
        </div>
        <select class="form-select" id="ticket-priority-filter" style="max-width:150px;">
            <option value="">Alle Prio</option><option value="urgent">🔴 Dringend</option><option value="high">🟠 Hoch</option><option value="normal">🟡 Normal</option><option value="low">🟢 Niedrig</option>
        </select>
    </div>
    <div id="support-layout">
        <div id="ticket-list"></div>
        <div id="ticket-detail">
            <div class="card" style="text-align:center;padding:48px 24px;">
                <div style="font-size:40px;margin-bottom:12px;opacity:.4;">💬</div>
                <h3 style="color:var(--text-muted);">Ticket auswaehlen</h3>
                <p class="text-sm text-muted">Klicke auf ein Ticket um Details zu sehen.</p>
            </div>
        </div>
    </div>`;

    const priBadge = (p) => { const m={urgent:['🔴','danger'],high:['🟠','warning'],normal:['—','info'],low:['🟢','success']}; const [l,c]=m[p]||['—','neutral']; return `<span class="badge badge-${c}">${l}</span>`; };
    const stsBadge = (s) => { const m={open:['Offen','warning'],in_progress:['In Arbeit','info'],waiting:['Wartet','neutral'],resolved:['Geloest','success'],closed:['Geschlossen','neutral']}; const [l,c]=m[s]||[s||'—','neutral']; return `<span class="badge badge-${c}">${l}</span>`; };

    function renderTicketList() {
        const list = document.getElementById('ticket-list');
        const filtered = tickets.filter(t => {
            const mf = currentFilter==='all'||t.status===currentFilter||(currentFilter==='resolved'&&(t.status==='resolved'||t.status==='closed'));
            const mp = !currentPriority||t.priority===currentPriority;
            const ms = !searchQuery||(t.subject||'').toLowerCase().includes(searchQuery)||(t.user_email||'').toLowerCase().includes(searchQuery)||String(t.id).includes(searchQuery);
            return mf&&mp&&ms;
        });
        if (!filtered.length) { list.innerHTML = '<div class="card" style="text-align:center;padding:32px;"><p class="text-muted">Keine Tickets</p></div>'; return; }
        list.innerHTML = filtered.map(t => {
            const sel = selectedTicket?.id===t.id;
            const unread = !t.is_read_by_admin;
            return `<div class="card mb-2 ticket-card" data-id="${t.id}" style="cursor:pointer;transition:all .15s;${sel?'border-color:#3B82F6;box-shadow:0 0 0 2px rgba(59,130,246,0.2);':''}${unread?'border-left:3px solid #3B82F6;':''}"><div style="padding:10px 14px;"><div class="flex justify-between items-start gap-2 mb-1"><div style="min-width:0;flex:1;"><div class="font-semibold text-sm" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${unread?'● ':''}${H.esc(t.subject||'Kein Betreff')}</div><div class="text-sm text-muted" style="margin-top:2px;">${H.esc(t.user_first_name||'')} ${H.esc(t.user_last_name||'')}</div></div><span class="text-sm text-muted">#${t.id}</span></div><div class="flex gap-2 items-center flex-wrap">${stsBadge(t.status)} ${priBadge(t.priority||'normal')}<span class="text-sm text-muted" style="margin-left:auto;">${H.ago(t.last_message_at||t.updated_at)}</span></div></div></div>`;
        }).join('');
        list.querySelectorAll('.ticket-card').forEach(card => {
            card.addEventListener('click', () => {
                selectedTicket = tickets.find(t => t.id===parseInt(card.dataset.id))||null;
                renderTicketList();
                loadTicketDetail(parseInt(card.dataset.id));
            });
        });
    }

    async function loadTicketDetail(ticketId) {
        const detail = document.getElementById('ticket-detail');
        detail.innerHTML = '<div class="card" style="padding:32px;text-align:center;"><span class="spinner-sm"></span></div>';
        const res = await API.get(`/superadmin/support/tickets/${ticketId}`);
        if (!res) { detail.innerHTML = '<div class="card" style="padding:24px;"><p class="text-muted">Fehler.</p></div>'; return; }
        const t = res.ticket; const messages = res.messages || [];
        if (selectedTicket) Object.assign(selectedTicket, { is_read_by_admin: true });

        detail.innerHTML = `<div class="card" style="display:flex;flex-direction:column;max-height:620px;">
        <div style="padding:12px 14px;border-bottom:1px solid var(--border);flex-shrink:0;">
            <div class="flex justify-between items-start gap-2 mb-2"><div style="min-width:0;flex:1;"><h3 style="margin:0;font-size:14px;">#${t.id} — ${H.esc(t.subject||'')}</h3><div class="text-sm text-muted">${H.esc(t.user_email||'')}${t.tenant_name?' · '+H.esc(t.tenant_name):''}</div></div></div>
            <div class="flex gap-2 flex-wrap items-center">
                <select class="form-select" id="td-status" style="width:auto;padding:3px 8px;font-size:12px;">${['open','in_progress','waiting','resolved','closed'].map(s=>`<option value="${s}" ${t.status===s?'selected':''}>${{open:'Offen',in_progress:'In Arbeit',waiting:'Wartet',resolved:'Geloest',closed:'Geschlossen'}[s]}</option>`).join('')}</select>
                <select class="form-select" id="td-priority" style="width:auto;padding:3px 8px;font-size:12px;">${['low','normal','high','urgent'].map(p=>`<option value="${p}" ${t.priority===p?'selected':''}>${{low:'🟢',normal:'🟡',high:'🟠',urgent:'🔴'}[p]}</option>`).join('')}</select>
                <button class="btn btn-primary btn-sm" id="save-meta-btn" style="padding:3px 10px;font-size:12px;">💾</button>
            </div>
        </div>
        <div id="msg-area" style="flex:1;overflow-y:auto;padding:12px;">
            ${messages.length ? messages.map(m => {
                const isAgent=m.sender_type==='human_agent'; const isAI=m.sender_type==='ai';
                const bg=isAgent?'#EFF6FF':isAI?'#F0FDF4':'var(--bg-secondary)';
                const bc=isAgent?'#3B82F6':isAI?'#22C55E':'var(--border)';
                const lbl=isAgent?'🛡️ Support':isAI?'🤖 KI':'👤 Kunde';
                return `<div style="padding:8px 10px;background:${bg};border-radius:8px;margin-bottom:6px;border-left:3px solid ${bc};"><div class="flex justify-between items-center mb-1"><span class="text-sm font-semibold">${lbl}</span><span class="text-sm text-muted">${H.ago(m.created_at)}</span></div><div class="text-sm" style="line-height:1.5;white-space:pre-wrap;">${H.esc(m.message||'')}</div>${m.media_url&&m.media_type==='voice'?`<audio controls src="${H.esc(m.media_url)}" style="height:28px;width:100%;margin-top:4px;"></audio>`:''}</div>`;
            }).join('') : '<div class="text-sm text-muted" style="text-align:center;padding:24px;">Keine Nachrichten</div>'}
        </div>
        <div style="padding:10px 14px;border-top:1px solid var(--border);flex-shrink:0;">
            <textarea class="form-textarea" id="reply-text" placeholder="Antwort…" style="min-height:50px;resize:none;width:100%;margin-bottom:6px;"></textarea>
            <div class="flex justify-between items-center gap-2">
                <div class="flex gap-2 items-center">
                    <button class="btn btn-secondary btn-sm" id="voice-btn">🎤</button>
                    <span id="rec-status" class="text-sm" style="display:none;color:#EF4444;">● Rec</span>
                    <div id="voice-prev" style="display:none;" class="flex gap-2 items-center"><audio id="voice-aud" controls style="height:28px;max-width:160px;"></audio><button class="btn btn-ghost btn-sm" id="voice-del">✕</button></div>
                </div>
                <button class="btn btn-primary btn-sm" id="send-btn">${icon('send')} Senden</button>
            </div>
        </div></div>`;

        const msgArea = document.getElementById('msg-area');
        if (msgArea) msgArea.scrollTop = msgArea.scrollHeight;

        document.getElementById('save-meta-btn')?.addEventListener('click', async () => {
            const payload = { status: document.getElementById('td-status').value, priority: document.getElementById('td-priority').value };
            const r = await API.patch(`/superadmin/support/tickets/${ticketId}`, payload);
            if (r) { if (selectedTicket) Object.assign(selectedTicket, payload); Toast.success('Aktualisiert!'); sortTickets(); renderTicketList(); }
        });

        // Voice Recording
        document.getElementById('voice-btn')?.addEventListener('click', async () => {
            if (isRecording) {
                mediaRecorder?.stop(); isRecording = false;
                document.getElementById('voice-btn').innerHTML = '🎤';
                document.getElementById('voice-btn').className = 'btn btn-secondary btn-sm';
                document.getElementById('rec-status').style.display = 'none';
            } else {
                try {
                    const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
                    audioChunks = [];
                    mediaRecorder = new MediaRecorder(stream);
                    mediaRecorder.ondataavailable = (e) => { if (e.data.size > 0) audioChunks.push(e.data); };
                    mediaRecorder.onstop = () => {
                        stream.getTracks().forEach(tr => tr.stop());
                        const blob = new Blob(audioChunks, { type: 'audio/webm' });
                        document.getElementById('voice-aud').src = URL.createObjectURL(blob);
                        document.getElementById('voice-prev').style.display = 'flex';
                        window.__voiceBlob = blob;
                    };
                    mediaRecorder.start(); isRecording = true;
                    document.getElementById('voice-btn').innerHTML = '⏹';
                    document.getElementById('voice-btn').className = 'btn btn-danger btn-sm';
                    document.getElementById('rec-status').style.display = 'inline';
                } catch (err) { Toast.error('Mikrofon-Zugriff verweigert.'); }
            }
        });
        document.getElementById('voice-del')?.addEventListener('click', () => { document.getElementById('voice-prev').style.display = 'none'; window.__voiceBlob = null; });

        document.getElementById('send-btn')?.addEventListener('click', async () => {
            const text = document.getElementById('reply-text')?.value?.trim();
            const hasVoice = !!window.__voiceBlob;
            if (!text && !hasVoice) { Toast.error('Nachricht eingeben oder Sprache aufnehmen.'); return; }
            const btn = document.getElementById('send-btn'); btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>';
            const payload = { message: text || '[Sprachnachricht]', media_type: hasVoice ? 'voice' : 'text' };
            if (hasVoice) {
                const up = await uploadVoiceBlob(window.__voiceBlob, ticketId);
                if (up?.url) payload.media_url = up.url;
                else { Toast.error('Upload fehlgeschlagen.'); btn.disabled = false; btn.innerHTML = `${icon('send')} Senden`; return; }
            }
            const result = await API.post(`/superadmin/support/tickets/${ticketId}/messages`, payload);
            if (result) { Toast.success('Gesendet!'); document.getElementById('reply-text').value = ''; document.getElementById('voice-prev').style.display = 'none'; window.__voiceBlob = null; loadTicketDetail(ticketId); }
            btn.disabled = false; btn.innerHTML = `${icon('send')} Senden`;
        });
    }

    // Tabs + Filter
    document.getElementById('ticket-tabs')?.addEventListener('click', (e) => {
        if (!e.target.classList.contains('tab')) return;
        document.querySelectorAll('#ticket-tabs .tab').forEach(t => t.classList.remove('active'));
        e.target.classList.add('active'); currentFilter = e.target.dataset.filter; renderTicketList();
    });
    document.getElementById('ticket-priority-filter')?.addEventListener('change', (e) => { currentPriority = e.target.value; renderTicketList(); });
    document.getElementById('ticket-search')?.addEventListener('input', (e) => { searchQuery = e.target.value.toLowerCase(); renderTicketList(); });

    // Neues Ticket Modal
    document.getElementById('new-ticket-btn')?.addEventListener('click', () => {
        const modal = document.createElement('div'); modal.className = 'modal-overlay';
        modal.innerHTML = `<div class="modal"><div class="modal-header"><h3>Neues Ticket</h3><button class="btn btn-ghost btn-sm" id="close-tm">✕</button></div><div class="modal-body">
            <div class="form-group"><label class="form-label">Betreff *</label><input class="form-input" id="nt-subj" placeholder="Problembeschreibung"></div>
            <div class="form-group"><label class="form-label">Nachricht *</label><textarea class="form-textarea" id="nt-msg" placeholder="Details..." style="min-height:80px;"></textarea></div>
            <div class="form-row"><div class="form-group"><label class="form-label">Kategorie</label><select class="form-select" id="nt-cat"><option value="general">Allgemein</option><option value="technical">Technisch</option><option value="billing">Abrechnung</option></select></div>
            <div class="form-group"><label class="form-label">Prioritaet</label><select class="form-select" id="nt-pri"><option value="normal">🟡 Normal</option><option value="low">🟢 Niedrig</option><option value="high">🟠 Hoch</option><option value="urgent">🔴 Dringend</option></select></div></div>
        </div><div class="modal-footer"><button class="btn btn-secondary" id="cancel-tm">Abbrechen</button><button class="btn btn-primary" id="submit-tm">Erstellen</button></div></div>`;
        document.body.appendChild(modal);
        const close = () => document.body.removeChild(modal);
        document.getElementById('close-tm').addEventListener('click', close);
        document.getElementById('cancel-tm').addEventListener('click', close);
        modal.addEventListener('click', (e) => { if (e.target === modal) close(); });
        document.getElementById('submit-tm').addEventListener('click', async () => {
            const subj = document.getElementById('nt-subj').value.trim();
            const msg = document.getElementById('nt-msg').value.trim();
            if (!subj || !msg) { Toast.error('Pflichtfelder ausfuellen.'); return; }
            const btn = document.getElementById('submit-tm'); btn.disabled = true;
            const res = await API.post('/superadmin/support/tickets', { subject: subj, message: msg, category: document.getElementById('nt-cat').value, priority: document.getElementById('nt-pri').value });
            if (res) { Toast.success('Erstellt!'); close(); Router.navigate('/superadmin/support'); }
            else { btn.disabled = false; }
        });
    });

    renderTicketList();
}

Router.add('/superadmin/support', PageSASupport, { auth: true, superadmin: true });
