/**
 * glulando — Admin Support-Center v1.0
 * Zwei Bereiche:
 * 1. Member-Tickets verwalten (KI-Antworten, Voice, Eskalation)
 * 2. Anfrage an glulando (Admin → SuperAdmin)
 * Abhängig von: superadmin-core.js (uploadVoiceBlob)
 */

// ═══════════════════════════════════════════════════
// ADMIN: SUPPORT-CENTER
// ═══════════════════════════════════════════════════
async function PageAdminSupport(_, el) {
    Layout.setTitle('Support');

    let activeTab = 'tickets';
    let currentFilter = 'all', currentPriority = '', searchQuery = '';
    let selectedTicket = null, isRecording = false, mediaRecorder = null, audioChunks = [];

    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">${icon('support')} Support-Center</h1>
    </div>
    <div class="tabs mb-4" id="support-main-tabs">
        <button class="tab active" data-tab="tickets">${icon('headset')} Member-Tickets</button>
        <button class="tab" data-tab="glulando">${icon('send')} Anfrage an glulando</button>
    </div>
    <div id="support-content"><div class="skeleton" style="height:500px"></div></div>`;

    await initAdminTutorialBanner(el);

    document.getElementById('support-main-tabs')?.addEventListener('click', (e) => {
        const tab = e.target.closest('.tab');
        if (!tab) return;
        document.querySelectorAll('#support-main-tabs .tab').forEach(t => t.classList.remove('active'));
        tab.classList.add('active');
        activeTab = tab.dataset.tab;
        if (activeTab === 'tickets') renderTicketsView();
        else renderGlulandoView();
    });

    // ─── HELPERS ───
    const priBadge = (p) => { const m={urgent:['🔴 Dringend','danger'],high:['🟠 Hoch','warning'],normal:['Normal','info'],low:['🟢 Niedrig','success']}; const [l,c]=m[p]||['—','neutral']; return `<span class="badge badge-${c}">${l}</span>`; };
    const stsBadge = (s) => { const m={open:['Offen','warning'],in_progress:['In Arbeit','info'],waiting:['Wartet','neutral'],resolved:['Gelöst','success'],closed:['Geschlossen','neutral']}; const [l,c]=m[s]||[s||'—','neutral']; return `<span class="badge badge-${c}">${l}</span>`; };
    const assignBadge = (t) => t.assigned_to==='human'?'<span class="badge badge-info" style="font-size:11px;">🛡️ Mensch</span>':'<span class="badge badge-neutral" style="font-size:11px;">🤖 KI</span>';

    // ═══════════════════════════════════════════════
    // TAB 1: MEMBER-TICKETS
    // ═══════════════════════════════════════════════
    async function renderTicketsView() {
        const area = document.getElementById('support-content');
        area.innerHTML = '<div class="skeleton" style="height:400px"></div>';

        const [data, statsData] = await Promise.all([
            API.get('/admin/support/tickets'),
            API.get('/admin/support/stats')
        ]);
        const tickets = data?.tickets || [];
        const stats = statsData?.overview || {};

        area.innerHTML = `
        <div class="kpi-grid mb-4">
            <div class="card kpi-card" style="border-left:4px solid #F59E0B;"><div class="kpi-label">Offen</div><div class="kpi-value" style="color:#F59E0B;">${stats.open_count || 0}</div></div>
            <div class="card kpi-card" style="border-left:4px solid #3B82F6;"><div class="kpi-label">In Bearbeitung</div><div class="kpi-value" style="color:#3B82F6;">${stats.in_progress || 0}</div></div>
            <div class="card kpi-card" style="border-left:4px solid #22C55E;"><div class="kpi-label">Gelöst</div><div class="kpi-value" style="color:#22C55E;">${stats.resolved || 0}</div></div>
            <div class="card kpi-card" style="border-left:4px solid #8B5CF6;"><div class="kpi-label">Mensch nötig</div><div class="kpi-value" style="color:#8B5CF6;">${stats.needs_human || 0}</div></div>
        </div>
        <div class="flex gap-3 mb-4 flex-wrap items-center">
            <input class="form-input" id="ticket-search" placeholder="Suche Betreff, E-Mail..." style="max-width:280px;" value="${H.esc(searchQuery)}">
            <div class="tabs" id="ticket-tabs" style="margin:0;">
                <button class="tab ${currentFilter==='all'?'active':''}" data-filter="all">Alle</button>
                <button class="tab ${currentFilter==='open'?'active':''}" data-filter="open">Offen</button>
                <button class="tab ${currentFilter==='in_progress'?'active':''}" data-filter="in_progress">In Arbeit</button>
                <button class="tab ${currentFilter==='resolved'?'active':''}" data-filter="resolved">Erledigt</button>
            </div>
            <select class="form-select" id="ticket-priority-filter" style="max-width:150px;">
                <option value="">Alle Prioritäten</option>
                <option value="urgent" ${currentPriority==='urgent'?'selected':''}>🔴 Dringend</option>
                <option value="high" ${currentPriority==='high'?'selected':''}>🟠 Hoch</option>
                <option value="normal" ${currentPriority==='normal'?'selected':''}>🟡 Normal</option>
                <option value="low" ${currentPriority==='low'?'selected':''}>🟢 Niedrig</option>
            </select>
        </div>
        <div style="display:grid;grid-template-columns:360px 1fr;gap:16px;" id="support-layout">
            <div id="ticket-list" style="max-height:560px;overflow-y:auto;"></div>
            <div id="ticket-detail">
                <div class="card" style="text-align:center;padding:60px 24px;">
                    <div style="font-size:48px;margin-bottom:16px;opacity:.4;">${icon('support')}</div>
                    <h3 style="color:var(--text-muted);">Ticket auswählen</h3>
                    <p class="text-sm text-muted">Klicke links auf ein Ticket um Details zu sehen.</p>
                </div>
            </div>
        </div>`;

        // Responsive: auf Mobil einspaltig
        if (window.innerWidth <= 768) {
            document.getElementById('support-layout').style.gridTemplateColumns = '1fr';
        }

        function renderTicketList() {
            const list = document.getElementById('ticket-list');
            if (!list) return;
            const filtered = tickets.filter(t => {
                const mf = currentFilter==='all'||t.status===currentFilter||(currentFilter==='resolved'&&(t.status==='resolved'||t.status==='closed'));
                const mp = !currentPriority||t.priority===currentPriority;
                const ms = !searchQuery||(t.subject||'').toLowerCase().includes(searchQuery)||(t.email||'').toLowerCase().includes(searchQuery)||String(t.id).includes(searchQuery);
                return mf&&mp&&ms;
            });
            if (!filtered.length) { list.innerHTML = '<div class="card" style="text-align:center;padding:40px;"><p class="text-muted">Keine Tickets</p></div>'; return; }
            list.innerHTML = filtered.map(t => {
                const sel = selectedTicket?.id===t.id;
                const unread = !t.is_read_by_admin;
                return `<div class="card mb-2 ticket-card" data-id="${t.id}" style="cursor:pointer;transition:all .15s;${sel?'border-color:#3B82F6;box-shadow:0 0 0 2px rgba(59,130,246,0.25);':''}${unread?'border-left:3px solid #3B82F6;':''}">
                <div style="padding:10px 14px;">
                    <div class="flex justify-between items-start gap-2 mb-1">
                        <div style="min-width:0;flex:1;">
                            <div class="font-semibold text-sm" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${unread?'● ':''}${H.esc(t.subject||'Kein Betreff')}</div>
                            <div class="text-sm text-muted" style="margin-top:2px;">${H.esc(t.first_name||'')} ${H.esc(t.last_name||'')} · ${H.esc(t.email||'')}</div>
                        </div>
                        <span class="text-sm text-muted" style="white-space:nowrap;">#${t.id}</span>
                    </div>
                    <div class="flex gap-2 items-center flex-wrap">
                        ${stsBadge(t.status)} ${priBadge(t.priority||'normal')} ${assignBadge(t)}
                        <span class="text-sm text-muted" style="margin-left:auto;">${H.ago(t.last_message_at||t.updated_at)}</span>
                    </div>
                </div></div>`;
            }).join('');
            list.querySelectorAll('.ticket-card').forEach(card => {
                card.addEventListener('click', () => {
                    const id = parseInt(card.dataset.id);
                    selectedTicket = tickets.find(t => t.id===id)||null;
                    renderTicketList();
                    loadTicketDetail(id);
                });
            });
        }

        async function loadTicketDetail(ticketId) {
            const detail = document.getElementById('ticket-detail');
            if (!detail) return;
            detail.innerHTML = '<div class="card" style="padding:40px;text-align:center;"><span class="spinner-sm"></span> Lade...</div>';
            const res = await API.get(`/admin/support/tickets/${ticketId}`);
            if (!res) { detail.innerHTML = '<div class="card" style="padding:24px;"><p class="text-muted">Fehler.</p></div>'; return; }
            const t = res.ticket; const messages = res.messages || [];
            if (selectedTicket) Object.assign(selectedTicket, { is_read_by_admin: true });

            detail.innerHTML = `<div class="card" style="display:flex;flex-direction:column;height:560px;">
            <div style="padding:14px 16px;border-bottom:1px solid var(--border);flex-shrink:0;">
                <div class="flex justify-between items-start gap-3 mb-2">
                    <div style="min-width:0;flex:1;">
                        <h3 style="margin:0 0 2px 0;font-size:15px;">#${t.id} — ${H.esc(t.subject||'Kein Betreff')}</h3>
                        <div class="text-sm text-muted">${H.esc(t.first_name||t.email||'')} ${H.esc(t.last_name||'')} · ${H.esc(t.email||'')}</div>
                    </div>
                    <span class="text-sm text-muted">${t.created_at?new Date(t.created_at).toLocaleString('de-DE'):''}</span>
                </div>
                <div class="flex gap-2 flex-wrap items-center">
                    <select class="form-select" id="td-status" style="width:auto;padding:3px 8px;font-size:12px;">
                        ${['open','in_progress','waiting','resolved','closed'].map(s=>`<option value="${s}" ${t.status===s?'selected':''}>${{open:'Offen',in_progress:'In Arbeit',waiting:'Wartet',resolved:'Gelöst',closed:'Geschlossen'}[s]}</option>`).join('')}
                    </select>
                    <select class="form-select" id="td-priority" style="width:auto;padding:3px 8px;font-size:12px;">
                        ${['low','normal','high','urgent'].map(p=>`<option value="${p}" ${t.priority===p?'selected':''}>${{low:'🟢 Niedrig',normal:'🟡 Normal',high:'🟠 Hoch',urgent:'🔴 Dringend'}[p]}</option>`).join('')}
                    </select>
                    <select class="form-select" id="td-assigned" style="width:auto;padding:3px 8px;font-size:12px;">
                        <option value="ai" ${t.assigned_to==='ai'?'selected':''}>🤖 KI</option>
                        <option value="human" ${t.assigned_to==='human'?'selected':''}>🛡️ Mensch</option>
                    </select>
                    <button class="btn btn-primary btn-sm" id="save-meta-btn" style="padding:3px 10px;font-size:12px;">Speichern</button>
                    <button class="btn btn-sm" id="escalate-btn" style="padding:3px 10px;font-size:12px;background:#7C3AED;color:#fff;" title="An glulando SuperAdmin eskalieren">⬆ Eskalieren</button>
                </div>
            </div>
            <div id="msg-area" style="flex:1;overflow-y:auto;padding:16px;">
                ${messages.length ? messages.map(m => {
                    const isAgent = m.sender_type==='human_agent';
                    const isAI = m.sender_type==='ai';
                    const bgColor = isAgent?'#EFF6FF':isAI?'#F0FDF4':'var(--bg-secondary)';
                    const borderColor = isAgent?'#3B82F6':isAI?'#22C55E':'var(--border)';
                    const senderLabel = isAgent?'🛡️ Admin':isAI?'🤖 KI':'👤 Kunde';
                    return `<div style="padding:10px 12px;background:${bgColor};border-radius:8px;margin-bottom:8px;border-left:3px solid ${borderColor};">
                        <div class="flex justify-between items-center mb-1">
                            <span class="text-sm font-semibold">${senderLabel}</span>
                            <span class="text-sm text-muted">${H.ago(m.created_at)}</span>
                        </div>
                        <div class="text-sm" style="line-height:1.6;white-space:pre-wrap;">${H.esc(m.message||'')}</div>
                        ${m.media_url && m.media_type==='voice'?`<div style="margin-top:6px;"><audio controls src="${H.esc(m.media_url)}" style="height:32px;width:100%;"></audio></div>`:''}
                        ${m.is_internal?'<div class="text-sm" style="color:#F59E0B;margin-top:4px;">🔒 Intern</div>':''}
                    </div>`;
                }).join('') : '<div class="text-sm text-muted" style="text-align:center;padding:24px;">Noch keine Nachrichten</div>'}
            </div>
            <div style="padding:12px 16px;border-top:1px solid var(--border);flex-shrink:0;">
                <textarea class="form-textarea" id="reply-text" placeholder="Antwort schreiben..." style="min-height:60px;resize:none;width:100%;margin-bottom:8px;"></textarea>
                <div class="flex justify-between items-center">
                    <div class="flex gap-2 items-center">
                        <button class="btn btn-secondary btn-sm" id="voice-btn" title="Sprachnachricht aufnehmen">🎤 Sprache</button>
                        <span id="rec-status" class="text-sm" style="display:none;color:#EF4444;">● Aufnahme...</span>
                        <div id="voice-prev" style="display:none;" class="flex gap-2 items-center">
                            <audio id="voice-aud" controls style="height:28px;"></audio>
                            <button class="btn btn-ghost btn-sm" id="voice-del">✕</button>
                        </div>
                        <label style="display:flex;align-items:center;gap:4px;font-size:12px;color:var(--text-muted);cursor:pointer;">
                            <input type="checkbox" id="is-internal"> Intern
                        </label>
                    </div>
                    <button class="btn btn-primary btn-sm" id="send-btn">${icon('send')} Senden</button>
                </div>
            </div></div>`;

            const msgArea = document.getElementById('msg-area');
            if (msgArea) msgArea.scrollTop = msgArea.scrollHeight;

            // Meta-Speichern
            document.getElementById('save-meta-btn')?.addEventListener('click', async () => {
                const payload = { status: document.getElementById('td-status').value, priority: document.getElementById('td-priority').value, assigned_to: document.getElementById('td-assigned').value };
                const r = await API.patch(`/admin/support/tickets/${ticketId}`, payload);
                if (r) { if (selectedTicket) Object.assign(selectedTicket, payload); Toast.success('Ticket aktualisiert!'); renderTicketList(); }
            });

            // Eskalieren
            document.getElementById('escalate-btn')?.addEventListener('click', async () => {
                const reason = prompt('Eskalationsgrund (optional):') || 'Manuelle Eskalation durch Admin';
                const r = await API.post(`/admin/support/tickets/${ticketId}/escalate`, { reason });
                if (r) { Toast.success('Ticket an glulando eskaliert!'); loadTicketDetail(ticketId); }
            });

            // Voice Recording
            document.getElementById('voice-btn')?.addEventListener('click', async () => {
                if (isRecording) {
                    mediaRecorder?.stop(); isRecording = false;
                    document.getElementById('voice-btn').innerHTML = '🎤 Sprache';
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
                            const url = URL.createObjectURL(blob);
                            const aud = document.getElementById('voice-aud');
                            if (aud) aud.src = url;
                            document.getElementById('voice-prev').style.display = 'flex';
                            window.__voiceBlob = blob;
                        };
                        mediaRecorder.start();
                        isRecording = true;
                        document.getElementById('voice-btn').innerHTML = '⏹ Stopp';
                        document.getElementById('voice-btn').className = 'btn btn-danger btn-sm';
                        document.getElementById('rec-status').style.display = 'inline';
                    } catch (err) { Toast.error('Mikrofon-Zugriff verweigert.'); }
                }
            });

            document.getElementById('voice-del')?.addEventListener('click', () => {
                document.getElementById('voice-prev').style.display = 'none';
                window.__voiceBlob = null;
            });

            // Nachricht senden
            document.getElementById('send-btn')?.addEventListener('click', async () => {
                const text = document.getElementById('reply-text')?.value?.trim();
                const hasVoice = !!window.__voiceBlob;
                const isInternal = document.getElementById('is-internal')?.checked || false;
                if (!text && !hasVoice) { Toast.error('Bitte Nachricht eingeben oder Sprache aufnehmen.'); return; }

                const btn = document.getElementById('send-btn');
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-sm"></span>';

                const payload = { message: text || '[Sprachnachricht]', media_type: hasVoice ? 'voice' : 'text', is_internal: isInternal };

                if (hasVoice) {
                    btn.innerHTML = '<span class="spinner-sm"></span> Upload...';
                    const uploadResult = await uploadVoiceBlob(window.__voiceBlob, ticketId);
                    if (uploadResult?.url) {
                        payload.media_url = uploadResult.url;
                    } else {
                        Toast.error('Voice-Upload fehlgeschlagen.');
                        btn.disabled = false;
                        btn.innerHTML = `${icon('send')} Senden`;
                        return;
                    }
                }

                const result = await API.post(`/admin/support/tickets/${ticketId}/messages`, payload);
                if (result) {
                    Toast.success('Nachricht gesendet!');
                    document.getElementById('reply-text').value = '';
                    document.getElementById('voice-prev').style.display = 'none';
                    window.__voiceBlob = null;
                    loadTicketDetail(ticketId);
                    if (selectedTicket?.status === 'open') { selectedTicket.status = 'in_progress'; renderTicketList(); }
                }
                btn.disabled = false;
                btn.innerHTML = `${icon('send')} Senden`;
            });
        }

        // Filter Events
        document.getElementById('ticket-tabs')?.addEventListener('click', (e) => {
            if (!e.target.classList.contains('tab')) return;
            document.querySelectorAll('#ticket-tabs .tab').forEach(t => t.classList.remove('active'));
            e.target.classList.add('active'); currentFilter = e.target.dataset.filter; renderTicketList();
        });
        document.getElementById('ticket-priority-filter')?.addEventListener('change', (e) => { currentPriority = e.target.value; renderTicketList(); });
        document.getElementById('ticket-search')?.addEventListener('input', (e) => { searchQuery = e.target.value.toLowerCase(); renderTicketList(); });

        renderTicketList();
    }

    // ═══════════════════════════════════════════════
    // TAB 2: ANFRAGE AN GLULANDO
    // ═══════════════════════════════════════════════
    async function renderGlulandoView() {
        const area = document.getElementById('support-content');
        area.innerHTML = '<div class="skeleton" style="height:300px"></div>';

        // Eigene Tickets laden (Member-Endpoint = eigene Tickets des eingeloggten Users)
        const data = await API.get('/support/tickets');
        const myTickets = data?.tickets || [];

        area.innerHTML = `
        <div class="card mb-4" style="border-left:4px solid #7C3AED;">
            <div class="card-body">
                <h3 style="margin:0 0 8px;display:flex;align-items:center;gap:8px;">${icon('headset')} Anfrage an glulando Support</h3>
                <p class="text-sm text-muted mb-4">Hast du technische Probleme, Fragen zur Abrechnung oder Feedback? Schreib uns direkt.</p>
                <div class="form-group">
                    <label class="form-label">Betreff *</label>
                    <input class="form-input" id="gl-subject" placeholder="Kurze Beschreibung deines Anliegens">
                </div>
                <div class="form-group">
                    <label class="form-label">Nachricht *</label>
                    <textarea class="form-textarea" id="gl-message" placeholder="Beschreibe dein Anliegen ausführlich..." style="min-height:100px;"></textarea>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Kategorie</label>
                        <select class="form-select" id="gl-category">
                            <option value="technical">🔧 Technisch</option>
                            <option value="billing">💳 Abrechnung</option>
                            <option value="content">📝 Inhalte</option>
                            <option value="account">👤 Account</option>
                            <option value="general" selected>💬 Allgemein</option>
                        </select>
                    </div>
                    <div class="form-group" style="display:flex;align-items:flex-end;">
                        <button class="btn btn-primary" id="gl-submit" style="background:#7C3AED;border-color:#7C3AED;">${icon('send')} Absenden</button>
                    </div>
                </div>
            </div>
        </div>

        <h3 class="font-semibold mb-3">Meine bisherigen Anfragen</h3>
        <div id="gl-tickets-list">
            ${myTickets.length ? myTickets.map(t => `
                <div class="card mb-2 gl-ticket-card" data-id="${t.id}" style="cursor:pointer;">
                    <div style="padding:10px 14px;">
                        <div class="flex justify-between items-center mb-1">
                            <div class="font-semibold text-sm">${H.esc(t.subject||'Kein Betreff')}</div>
                            <span class="text-sm text-muted">#${t.id} · ${H.ago(t.created_at)}</span>
                        </div>
                        <div class="flex gap-2">${stsBadge(t.status)} ${priBadge(t.priority||'normal')} ${!t.is_read_by_user ? '<span class="badge badge-info" style="font-size:11px;">Neue Antwort</span>' : ''}</div>
                    </div>
                </div>
            `).join('') : '<div class="card" style="text-align:center;padding:32px;"><p class="text-muted">Noch keine Anfragen</p></div>'}
        </div>
        <div id="gl-ticket-detail" style="margin-top:16px;"></div>`;

        // Ticket erstellen
        document.getElementById('gl-submit')?.addEventListener('click', async () => {
            const subject = document.getElementById('gl-subject')?.value?.trim();
            const message = document.getElementById('gl-message')?.value?.trim();
            const category = document.getElementById('gl-category')?.value;
            if (!subject || !message) { Toast.error('Betreff und Nachricht erforderlich.'); return; }
            const btn = document.getElementById('gl-submit');
            btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>';
            const res = await API.post('/support/tickets', { subject, message, category });
            if (res) {
                Toast.success('Anfrage gesendet! Die KI wird dir sofort antworten.');
                renderGlulandoView();
            } else {
                btn.disabled = false; btn.innerHTML = `${icon('send')} Absenden`;
            }
        });

        // Ticket-Detail anzeigen
        document.querySelectorAll('.gl-ticket-card').forEach(card => {
            card.addEventListener('click', async () => {
                const id = parseInt(card.dataset.id);
                const detail = document.getElementById('gl-ticket-detail');
                detail.innerHTML = '<div class="card" style="padding:24px;text-align:center;"><span class="spinner-sm"></span> Lade...</div>';
                const res = await API.get(`/support/tickets/${id}`);
                if (!res) { detail.innerHTML = ''; return; }
                const t = res.ticket; const messages = res.messages || [];

                detail.innerHTML = `<div class="card">
                    <div style="padding:14px 16px;border-bottom:1px solid var(--border);">
                        <h3 style="margin:0 0 4px;font-size:15px;">#${t.id} — ${H.esc(t.subject||'')}</h3>
                        <div class="flex gap-2">${stsBadge(t.status)} ${priBadge(t.priority||'normal')}</div>
                    </div>
                    <div style="max-height:400px;overflow-y:auto;padding:16px;" id="gl-msg-area">
                        ${messages.map(m => {
                            const isUser = m.sender_type==='user';
                            const isAI = m.sender_type==='ai';
                            const bgColor = isUser?'var(--bg-secondary)':isAI?'#F0FDF4':'#EFF6FF';
                            const borderColor = isUser?'var(--border)':isAI?'#22C55E':'#3B82F6';
                            const label = isUser?'👤 Du':isAI?'🤖 KI-Support':'🛡️ glulando Team';
                            return `<div style="padding:10px 12px;background:${bgColor};border-radius:8px;margin-bottom:8px;border-left:3px solid ${borderColor};">
                                <div class="flex justify-between items-center mb-1"><span class="text-sm font-semibold">${label}</span><span class="text-sm text-muted">${H.ago(m.created_at)}</span></div>
                                <div class="text-sm" style="line-height:1.6;white-space:pre-wrap;">${H.esc(m.message||'')}</div>
                                ${m.media_url && m.media_type==='voice'?`<audio controls src="${H.esc(m.media_url)}" style="height:32px;width:100%;margin-top:6px;"></audio>`:''}
                            </div>`;
                        }).join('')}
                    </div>
                    ${t.status !== 'closed' ? `<div style="padding:12px 16px;border-top:1px solid var(--border);">
                        <div class="flex gap-2">
                            <input class="form-input" id="gl-reply-input" placeholder="Antwort schreiben..." style="flex:1;">
                            <button class="btn btn-primary btn-sm" id="gl-reply-btn">${icon('send')}</button>
                        </div>
                    </div>` : '<div style="padding:12px 16px;text-align:center;"><span class="badge badge-neutral">Ticket geschlossen</span></div>'}
                </div>`;

                const msgArea = document.getElementById('gl-msg-area');
                if (msgArea) msgArea.scrollTop = msgArea.scrollHeight;

                document.getElementById('gl-reply-btn')?.addEventListener('click', async () => {
                    const msg = document.getElementById('gl-reply-input')?.value?.trim();
                    if (!msg) return;
                    const btn = document.getElementById('gl-reply-btn');
                    btn.disabled = true;
                    const r = await API.post(`/support/tickets/${id}/messages`, { message: msg });
                    if (r) {
                        Toast.success('Nachricht gesendet!');
                        // Reload detail
                        card.click();
                    }
                    btn.disabled = false;
                });
            });
        });
    }

    // Initial render
    renderTicketsView();
}

// Route
Router.add('/admin/support', PageAdminSupport, { auth: true, admin: true });
