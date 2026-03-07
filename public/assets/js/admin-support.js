/**
 * glulando — Admin Support v2.0
 * Redesign: Ticket-Liste (Tabelle) + Ticket-Detail (eigene Ansicht mit Sidebar)
 * Referenz: empfehlungen.cloud Ticket-System
 */

async function PageAdminSupport(_, el) {
    Layout.setTitle('Support-Tickets');
    let view = 'list';
    let detailId = null;

    el.innerHTML = '<div id="support-root"><div class="skeleton" style="height:500px"></div></div>';
    await initAdminTutorialBanner(el);

    const root = () => document.getElementById('support-root');

    // ── HELPERS ──
    const stsBadge = (s) => {
        const m = { open:['Offen','#F59E0B'], in_progress:['In Arbeit','#3B82F6'], waiting:['Warte auf Kunde','#F97316'], resolved:['Gelöst','#22C55E'], closed:['Geschlossen','#6B7280'] };
        const [l,c] = m[s] || [s||'—','#6B7280'];
        return `<span style="background:${c};color:#fff;padding:2px 10px;border-radius:4px;font-size:12px;font-weight:600;">${l}</span>`;
    };
    const priDot = (p) => {
        const c = { urgent:'#EF4444', high:'#F97316', normal:'#3B82F6', low:'#22C55E' };
        const l = { urgent:'Dringend', high:'Hoch', normal:'Normal', low:'Niedrig' };
        return `<span style="display:flex;align-items:center;gap:6px;"><span style="width:10px;height:10px;border-radius:50%;background:${c[p]||c.normal};display:inline-block;"></span> ${l[p]||'Normal'}</span>`;
    };

    // ══════════════════════════════════════════════
    //  TICKET-LISTE
    // ══════════════════════════════════════════════
    async function renderList() {
        view = 'list'; detailId = null;
        const r = root(); r.innerHTML = '<div class="skeleton" style="height:400px"></div>';

        const [data, statsData] = await Promise.all([API.get('/admin/support/tickets'), API.get('/admin/support/stats')]);
        const tickets = data?.tickets || [];
        const s = statsData?.overview || {};

        r.innerHTML = `
        <p class="text-muted mb-4">Kundenanfragen verwalten</p>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;" class="mb-4">
            <div class="card" style="padding:16px;display:flex;align-items:center;gap:14px;">
                <div style="width:44px;height:44px;border-radius:10px;background:rgba(239,68,68,.15);display:flex;align-items:center;justify-content:center;font-size:20px;">💬</div>
                <div><div style="font-size:24px;font-weight:700;">${s.open_count||0}</div><div class="text-sm text-muted">Offene Tickets</div></div>
            </div>
            <div class="card" style="padding:16px;display:flex;align-items:center;gap:14px;">
                <div style="width:44px;height:44px;border-radius:10px;background:rgba(249,115,22,.15);display:flex;align-items:center;justify-content:center;font-size:20px;">⏳</div>
                <div><div style="font-size:24px;font-weight:700;">${s.waiting||0}</div><div class="text-sm text-muted">Warte auf Kunde</div></div>
            </div>
            <div class="card" style="padding:16px;display:flex;align-items:center;gap:14px;">
                <div style="width:44px;height:44px;border-radius:10px;background:rgba(34,197,94,.15);display:flex;align-items:center;justify-content:center;font-size:20px;">✅</div>
                <div><div style="font-size:24px;font-weight:700;">${s.resolved||0}</div><div class="text-sm text-muted">Gelöst</div></div>
            </div>
            <div class="card" style="padding:16px;display:flex;align-items:center;gap:14px;">
                <div style="width:44px;height:44px;border-radius:10px;background:rgba(59,130,246,.15);display:flex;align-items:center;justify-content:center;font-size:20px;">🕐</div>
                <div><div style="font-size:24px;font-weight:700;">—</div><div class="text-sm text-muted">Ø Antwortzeit</div></div>
            </div>
        </div>
        <div class="card mb-4" style="padding:16px;">
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr)) auto;gap:12px;align-items:end;">
                <div><label class="form-label" style="font-size:12px;">Status</label><select class="form-select" id="f-status"><option value="">Alle Status</option><option value="open">Offen</option><option value="in_progress">In Arbeit</option><option value="waiting">Warte auf Kunde</option><option value="resolved">Gelöst</option><option value="closed">Geschlossen</option></select></div>
                <div><label class="form-label" style="font-size:12px;">Priorität</label><select class="form-select" id="f-priority"><option value="">Alle</option><option value="urgent">Dringend</option><option value="high">Hoch</option><option value="normal">Normal</option><option value="low">Niedrig</option></select></div>
                <div><label class="form-label" style="font-size:12px;">Kategorie</label><select class="form-select" id="f-category"><option value="">Alle</option><option value="technical">Technisch</option><option value="billing">Abrechnung</option><option value="content">Inhalte</option><option value="account">Account</option><option value="general">Allgemein</option></select></div>
                <div><label class="form-label" style="font-size:12px;">Suche</label><input class="form-input" id="f-search" placeholder="Ticket-Nr., Betreff, Kunde..."></div>
                <button class="btn btn-primary" id="filter-btn" style="height:40px;">🔍 Filtern</button>
            </div>
        </div>
        <div class="card" style="overflow-x:auto;">
            <table class="data-table" style="width:100%;">
                <thead><tr>
                    <th style="width:110px;">TICKET</th><th>BETREFF</th><th>KUNDE</th><th style="width:100px;">PRIORITÄT</th><th style="width:120px;">STATUS</th><th style="width:100px;">ZUGEWIESEN</th><th style="width:100px;">ERSTELLT</th><th style="width:80px;">AKTIONEN</th>
                </tr></thead>
                <tbody id="ticket-tbody">
                    ${tickets.length ? tickets.map(t => {
                        const catLabel = {technical:'Technisch',billing:'Abrechnung',content:'Inhalte',account:'Account',general:'Allgemein'}[t.category]||'Allgemein';
                        const name = [t.first_name,t.last_name].filter(Boolean).join(' ') || t.email || '—';
                        return `<tr>
                            <td><a href="#" class="ticket-link" data-id="${t.id}" style="color:#3B82F6;font-weight:600;font-family:monospace;">TKT-${String(t.id).padStart(5,'0')}</a></td>
                            <td><div class="font-semibold text-sm">${H.esc(t.subject||'Kein Betreff')}</div><div class="text-sm text-muted">🏷 ${catLabel} · ${t.message_count||0} Antworten</div></td>
                            <td><div class="font-semibold text-sm">${H.esc(name)}</div><div class="text-sm text-muted">${H.esc(t.email||'')}</div></td>
                            <td>${priDot(t.priority)}</td>
                            <td>${stsBadge(t.status)}</td>
                            <td style="text-align:center;">—</td>
                            <td class="text-sm text-muted">${H.ago(t.created_at)}</td>
                            <td><div class="flex gap-1"><button class="btn btn-ghost btn-sm ticket-link" data-id="${t.id}" title="Ansehen">👁</button><button class="btn btn-ghost btn-sm text-danger del-ticket" data-id="${t.id}" title="Löschen">🗑</button></div></td>
                        </tr>`;
                    }).join('') : '<tr><td colspan="8" style="text-align:center;padding:40px;" class="text-muted">Keine Tickets vorhanden</td></tr>'}
                </tbody>
            </table>
        </div>`;

        r.querySelectorAll('.ticket-link').forEach(a => a.addEventListener('click', e => { e.preventDefault(); renderDetail(parseInt(a.dataset.id)); }));
        document.getElementById('filter-btn')?.addEventListener('click', async () => {
            const qs = new URLSearchParams();
            const sv = document.getElementById('f-status').value; if (sv) qs.set('status', sv);
            const pv = document.getElementById('f-priority').value; if (pv) qs.set('priority', pv);
            const cv = document.getElementById('f-category').value; if (cv) qs.set('category', cv);  
            const sq = document.getElementById('f-search').value.trim(); if (sq) qs.set('search', sq);
            const fd = await API.get('/admin/support/tickets?' + qs.toString());
            // Re-render with filtered data — simplified: just reload
            renderList();
        });
    }

    // ══════════════════════════════════════════════
    //  TICKET-DETAIL
    // ══════════════════════════════════════════════
    async function renderDetail(ticketId) {
        view = 'detail'; detailId = ticketId;
        const r = root(); r.innerHTML = '<div class="skeleton" style="height:500px"></div>';

        const res = await API.get(`/admin/support/tickets/${ticketId}`);
        if (!res) { r.innerHTML = '<div class="card" style="padding:24px;"><p class="text-muted">Ticket nicht gefunden.</p></div>'; return; }
        const t = res.ticket; const messages = res.messages || [];
        const name = [t.first_name,t.last_name].filter(Boolean).join(' ') || t.email || '—';
        const catLabel = {technical:'Feature-Anfrage',billing:'Abrechnung',content:'Inhalte',account:'Account',general:'Allgemein'}[t.category]||'Allgemein';

        r.innerHTML = `
        <a href="#" id="back-to-list" style="color:var(--text-muted);text-decoration:none;display:inline-flex;align-items:center;gap:4px;margin-bottom:12px;">← Zurück zu allen Tickets</a>
        <div style="display:grid;grid-template-columns:1fr 280px;gap:16px;" id="detail-layout">
            <div>
                <div class="card mb-3" style="padding:16px;">
                    <div class="flex justify-between items-start flex-wrap gap-2 mb-1">
                        <div><span style="color:#3B82F6;font-weight:700;font-family:monospace;">TKT-${String(t.id).padStart(5,'0')}</span> ${stsBadge(t.status)}</div>
                        <div class="text-sm text-muted">⋮</div>
                    </div>
                    <h2 style="margin:4px 0 8px;font-size:18px;">${H.esc(t.subject||'Kein Betreff')}</h2>
                    <div class="text-sm text-muted">👤 ${H.esc(name)} · 🏷 ${catLabel} · ${priDot(t.priority)} · 📅 ${t.created_at?new Date(t.created_at).toLocaleString('de-DE'):''}</div>
                </div>
                <div id="msg-area" style="max-height:420px;overflow-y:auto;margin-bottom:16px;">
                    ${messages.map(m => renderMessage(m, name)).join('')}
                </div>
                <div class="card" style="padding:16px;">
                    <h3 style="margin:0 0 8px;font-size:14px;">💬 Antworten</h3>
                    <div class="text-sm text-muted mb-3">✉ Antwort wird gesendet an: <strong>${H.esc(t.email||'')}</strong></div>
                    <textarea class="form-textarea" id="reply-text" placeholder="Ihre Antwort..." style="min-height:80px;width:100%;resize:vertical;margin-bottom:10px;"></textarea>
                    <div class="mb-3"><strong class="text-sm">🎙 Sprachnachricht aufnehmen</strong><div style="margin-top:6px;"><button class="btn btn-sm" id="voice-btn" style="background:#EF4444;color:#fff;">🎤 Aufnahme starten</button></div><div id="voice-prev" style="display:none;margin-top:8px;" class="flex gap-2 items-center"><audio id="voice-aud" controls style="height:32px;"></audio><button class="btn btn-ghost btn-sm" id="voice-del">✕</button></div></div>
                    <div class="flex justify-between items-center flex-wrap gap-3">
                        <label style="display:flex;align-items:center;gap:6px;font-size:13px;color:var(--text-muted);cursor:pointer;"><input type="checkbox" id="is-internal"> 🔒 Interne Notiz (keine E-Mail an Kunden)</label>
                        <button class="btn btn-primary" id="send-btn">✈ Antwort senden</button>
                    </div>
                </div>
            </div>
            <div id="detail-sidebar">
                <div class="card mb-3" style="padding:14px;">
                    <h4 style="margin:0 0 8px;font-size:13px;">✏ Status ändern</h4>
                    <select class="form-select" id="td-status">${['open','in_progress','waiting','resolved','closed'].map(s=>`<option value="${s}" ${t.status===s?'selected':''}>${{open:'Offen',in_progress:'In Arbeit',waiting:'Warte auf Kunde',resolved:'Gelöst',closed:'Geschlossen'}[s]}</option>`).join('')}</select>
                </div>
                <div class="card mb-3" style="padding:14px;">
                    <h4 style="margin:0 0 8px;font-size:13px;">🎯 Priorität</h4>
                    <select class="form-select" id="td-priority">${['low','normal','high','urgent'].map(p=>`<option value="${p}" ${t.priority===p?'selected':''}>${{low:'🟢 Niedrig',normal:'🔵 Normal',high:'🟠 Hoch',urgent:'🔴 Dringend'}[p]}</option>`).join('')}</select>
                </div>
                <div class="card mb-3" style="padding:14px;">
                    <h4 style="margin:0 0 8px;font-size:13px;">👤 Zuweisen</h4>
                    <select class="form-select" id="td-assigned"><option value="ai" ${t.assigned_to==='ai'?'selected':''}>🤖 KI-Agent</option><option value="human" ${t.assigned_to==='human'?'selected':''}>🛡️ Mensch</option></select>
                </div>
                <button class="btn btn-primary btn-block mb-3" id="save-meta-btn">💾 Änderungen speichern</button>
                <div class="card mb-3" style="padding:14px;">
                    <h4 style="margin:0 0 8px;font-size:13px;">📋 Details</h4>
                    <table style="width:100%;font-size:12px;"><tbody>
                        <tr><td class="text-muted" style="padding:3px 0;">Erstellt:</td><td style="text-align:right;padding:3px 0;">${t.created_at?new Date(t.created_at).toLocaleString('de-DE'):''}</td></tr>
                        <tr><td class="text-muted" style="padding:3px 0;">Aktualisiert:</td><td style="text-align:right;padding:3px 0;">${t.updated_at?new Date(t.updated_at).toLocaleString('de-DE'):''}</td></tr>
                        <tr><td class="text-muted" style="padding:3px 0;">Antworten:</td><td style="text-align:right;padding:3px 0;font-weight:700;">${t.message_count||0}</td></tr>
                    </tbody></table>
                </div>
                <div class="card" style="padding:14px;">
                    <h4 style="margin:0 0 8px;font-size:13px;">👤 Kunde</h4>
                    <table style="width:100%;font-size:12px;"><tbody>
                        <tr><td class="text-muted" style="padding:3px 0;">Name:</td><td style="text-align:right;padding:3px 0;">${H.esc(name)}</td></tr>
                        <tr><td class="text-muted" style="padding:3px 0;">E-Mail:</td><td style="text-align:right;padding:3px 0;word-break:break-all;">${H.esc(t.email||'')}</td></tr>
                    </tbody></table>
                </div>
            </div>
        </div>`;

        // Responsive
        if (window.innerWidth <= 768) document.getElementById('detail-layout').style.gridTemplateColumns = '1fr';

        const msgArea = document.getElementById('msg-area');
        if (msgArea) msgArea.scrollTop = msgArea.scrollHeight;

        // Back
        document.getElementById('back-to-list').addEventListener('click', e => { e.preventDefault(); renderList(); });

        // Save Meta
        document.getElementById('save-meta-btn').addEventListener('click', async () => {
            const payload = { status: document.getElementById('td-status').value, priority: document.getElementById('td-priority').value, assigned_to: document.getElementById('td-assigned').value };
            const rs = await API.patch(`/admin/support/tickets/${ticketId}`, payload);
            if (rs) Toast.success('Ticket aktualisiert!');
        });

        // Voice
        let isRecording = false, mediaRecorder = null, audioChunks = [];
        document.getElementById('voice-btn').addEventListener('click', async () => {
            if (isRecording) {
                mediaRecorder?.stop(); isRecording = false;
                document.getElementById('voice-btn').innerHTML = '🎤 Aufnahme starten';
            } else {
                try {
                    const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
                    audioChunks = [];
                    mediaRecorder = new MediaRecorder(stream);
                    mediaRecorder.ondataavailable = e => { if (e.data.size > 0) audioChunks.push(e.data); };
                    mediaRecorder.onstop = () => {
                        stream.getTracks().forEach(tr => tr.stop());
                        const blob = new Blob(audioChunks, { type: 'audio/webm' });
                        document.getElementById('voice-aud').src = URL.createObjectURL(blob);
                        document.getElementById('voice-prev').style.display = 'flex';
                        window.__voiceBlob = blob;
                    };
                    mediaRecorder.start(); isRecording = true;
                    document.getElementById('voice-btn').innerHTML = '⏹ Stopp';
                } catch { Toast.error('Mikrofon-Zugriff verweigert.'); }
            }
        });
        document.getElementById('voice-del')?.addEventListener('click', () => { document.getElementById('voice-prev').style.display = 'none'; window.__voiceBlob = null; });

        // Send
        document.getElementById('send-btn').addEventListener('click', async () => {
            const text = document.getElementById('reply-text')?.value?.trim();
            const hasVoice = !!window.__voiceBlob;
            const isInternal = document.getElementById('is-internal')?.checked || false;
            if (!text && !hasVoice) { Toast.error('Bitte Nachricht eingeben.'); return; }

            const btn = document.getElementById('send-btn');
            btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>';

            const payload = { message: text || '[Sprachnachricht]', media_type: hasVoice ? 'voice' : 'text', is_internal: isInternal };
            if (hasVoice && typeof uploadVoiceBlob === 'function') {
                const up = await uploadVoiceBlob(window.__voiceBlob, ticketId);
                if (up?.url) payload.media_url = up.url;
            }

            const result = await API.post(`/admin/support/tickets/${ticketId}/messages`, payload);
            if (result) { Toast.success('Nachricht gesendet!'); window.__voiceBlob = null; renderDetail(ticketId); }
            else { btn.disabled = false; btn.innerHTML = '✈ Antwort senden'; }
        });
    }

    function renderMessage(m, customerName) {
        const isAgent = m.sender_type === 'human_agent';
        const isAI = m.sender_type === 'ai';
        const senderName = isAgent ? 'Admin' : isAI ? 'KI-Support' : customerName;
        const senderIcon = isAgent ? '🛡️' : isAI ? '🤖' : '👤';
        const align = isAgent || isAI ? 'right' : 'left';
        const bg = isAgent ? 'rgba(59,130,246,.1)' : isAI ? 'rgba(34,197,94,.1)' : 'var(--bg-secondary)';
        const border = isAgent ? '#3B82F6' : isAI ? '#22C55E' : 'var(--border)';
        const time = m.created_at ? new Date(m.created_at).toLocaleString('de-DE') : '';

        return `<div class="card mb-2" style="padding:12px 16px;border-left:3px solid ${border};background:${bg};">
            <div class="flex justify-between items-center mb-1">
                <span class="font-semibold text-sm">${senderIcon} ${H.esc(senderName)}</span>
                <span class="text-sm text-muted">${time}</span>
            </div>
            ${m.media_type === 'voice' && m.media_url ? `<div class="text-sm text-muted mb-1">🔊 Sprachnachricht</div><audio controls src="${H.esc(m.media_url)}" style="width:100%;height:36px;"></audio>` : `<div class="text-sm" style="line-height:1.7;white-space:pre-wrap;">${H.esc(m.message||'')}</div>`}
            ${m.is_internal ? '<div class="text-sm" style="color:#F59E0B;margin-top:4px;">🔒 Interne Notiz</div>' : ''}
        </div>`;
    }

    renderList();
}

Router.add('/admin/support', PageAdminSupport, { auth: true, admin: true });
