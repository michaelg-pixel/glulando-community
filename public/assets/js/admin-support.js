/**
 * glulando — Admin Support v2.7
 * v2.7: + Mülleimer-Button bei GESCHLOSSENEN Tickets (Desktop-Tabelle + Mobile-Karten)
 *       — löscht Ticket endgültig via DELETE /admin/support/tickets/{id}.
 * v2.6: + Deep-Link via ?ticket={id} oeffnet direkt Detail (z.B. aus Push-Nachricht)
 * v2.5: BUGFIX Filter — Filter-Querystring wurde verworfen, renderList lud
 *       immer alle Tickets. + Filter-State persistent (selected wiederherstellen).
 *       + Reset-Button.
 * v2.4: + KI-Antwort-Button — generiert sofortigen KI-Vorschlag (kein Cron-Delay)
 * v2.3: Mobile-optimized — responsive stats, filters, detail layout
 */

async function PageAdminSupport(_, el) {
    Layout.setTitle('Support-Tickets');
    let view = 'list', detailId = null;
    let currentQS = ''; // v2.5: persistenter Filter-State
    el.innerHTML = '<div id="support-root"><div class="skeleton" style="height:500px"></div></div>';
    await initAdminTutorialBanner(el);
    const root = () => document.getElementById('support-root');

    const stsBadge = (s) => {
        const m = { open:['Offen','#F59E0B'], in_progress:['In Arbeit','#3B82F6'], waiting:['Wartend','#F97316'], resolved:['Gelöst','#22C55E'], closed:['Geschlossen','#6B7280'] };
        const [l,c] = m[s] || [s||'—','#6B7280'];
        return `<span style="background:${c};color:#fff;padding:2px 10px;border-radius:4px;font-size:12px;font-weight:600;white-space:nowrap;">${l}</span>`;
    };
    const priDot = (p) => {
        const c = { urgent:'#EF4444', high:'#F97316', normal:'#3B82F6', low:'#22C55E' };
        const l = { urgent:'Dringend', high:'Hoch', normal:'Normal', low:'Niedrig' };
        return `<span style="display:inline-flex;align-items:center;gap:6px;white-space:nowrap;"><span style="width:10px;height:10px;border-radius:50%;background:${c[p]||c.normal};display:inline-block;flex-shrink:0;"></span>${l[p]||'Normal'}</span>`;
    };

    // v2.7: Ticket endgültig löschen (nur geschlossene Tickets)
    async function deleteTicket(ticketId) {
        if (!confirm('Dieses geschlossene Ticket endgültig löschen? Das kann nicht rückgängig gemacht werden.')) return;
        const res = await API.del(`/admin/support/tickets/${ticketId}`);
        if (res) { Toast.success('Ticket gelöscht.'); renderList(); }
        else Toast.error('Löschen fehlgeschlagen.');
    }

    async function renderList() {
        view = 'list'; detailId = null;
        const r = root(); r.innerHTML = '<div class="skeleton" style="height:400px"></div>';
        // v2.5: Filter-Querystring an URL anhängen falls gesetzt
        const ticketsUrl = '/admin/support/tickets' + (currentQS ? '?' + currentQS : '');
        const [data, statsData] = await Promise.all([API.get(ticketsUrl), API.get('/admin/support/stats')]);
        const tickets = data?.tickets || [];
        const s = statsData?.overview || {};

        // v2.5: aktuelle Filter-Werte für selected-Attribute extrahieren
        const fp = new URLSearchParams(currentQS);
        const fStatus = fp.get('status') || '';
        const fPriority = fp.get('priority') || '';
        const fCategory = fp.get('category') || '';
        const fSearch = fp.get('search') || '';
        const sel = (cur, val) => cur === val ? 'selected' : '';
        const hasFilter = !!currentQS;

        r.innerHTML = `
        <p class="text-muted mb-4">Kundenanfragen verwalten</p>
        <div class="kpi-grid mb-4">
            <div class="card kpi-card"><div class="kpi-label">💬 Offene Tickets</div><div class="kpi-value" style="color:var(--danger);">${s.open_count||0}</div></div>
            <div class="card kpi-card"><div class="kpi-label">⏳ Warte auf Kunde</div><div class="kpi-value" style="color:var(--warning);">${s.waiting||0}</div></div>
            <div class="card kpi-card"><div class="kpi-label">✅ Gelöst</div><div class="kpi-value" style="color:var(--success);">${s.resolved||0}</div></div>
            <div class="card kpi-card"><div class="kpi-label">🕐 Ø Antwortzeit</div><div class="kpi-value">—</div></div>
        </div>
        <div class="card mb-4">
            <div class="card-body">
                <div class="support-filter-grid">
                    <div><label class="form-label" style="font-size:12px;">Status</label><select class="form-select" id="f-status"><option value="" ${sel(fStatus,'')}>Alle</option><option value="open" ${sel(fStatus,'open')}>Offen</option><option value="in_progress" ${sel(fStatus,'in_progress')}>In Arbeit</option><option value="waiting" ${sel(fStatus,'waiting')}>Wartend</option><option value="resolved" ${sel(fStatus,'resolved')}>Gelöst</option><option value="closed" ${sel(fStatus,'closed')}>Geschlossen</option></select></div>
                    <div><label class="form-label" style="font-size:12px;">Priorität</label><select class="form-select" id="f-priority"><option value="" ${sel(fPriority,'')}>Alle</option><option value="urgent" ${sel(fPriority,'urgent')}>Dringend</option><option value="high" ${sel(fPriority,'high')}>Hoch</option><option value="normal" ${sel(fPriority,'normal')}>Normal</option><option value="low" ${sel(fPriority,'low')}>Niedrig</option></select></div>
                    <div><label class="form-label" style="font-size:12px;">Kategorie</label><select class="form-select" id="f-category"><option value="" ${sel(fCategory,'')}>Alle</option><option value="technical" ${sel(fCategory,'technical')}>Technisch</option><option value="billing" ${sel(fCategory,'billing')}>Abrechnung</option><option value="content" ${sel(fCategory,'content')}>Inhalte</option><option value="account" ${sel(fCategory,'account')}>Account</option><option value="general" ${sel(fCategory,'general')}>Allgemein</option></select></div>
                    <div><label class="form-label" style="font-size:12px;">Suche</label><input class="form-input" id="f-search" placeholder="Ticket, Betreff..." value="${H.esc(fSearch)}"></div>
                    <div style="display:flex;align-items:flex-end;gap:6px;flex-wrap:wrap;">
                        <button class="btn btn-primary" id="filter-btn" style="flex:1;min-width:90px;">🔍 Filtern</button>
                        ${hasFilter ? '<button class="btn btn-ghost" id="filter-reset-btn" title="Filter zurücksetzen" style="flex:0 0 auto;">✕</button>' : ''}
                    </div>
                </div>
                ${hasFilter ? `<div class="text-sm text-muted" style="margin-top:8px;">Aktive Filter: ${tickets.length} Ergebnis${tickets.length===1?'':'se'}</div>` : ''}
            </div>
        </div>

        <!-- Mobile: Card-Liste / Desktop: Tabelle -->
        <div class="desktop-only">
            <div class="card"><div class="table-wrap"><table style="width:100%;">
                <thead><tr><th>TICKET</th><th>BETREFF</th><th>KUNDE</th><th>PRIO</th><th>STATUS</th><th>ERSTELLT</th><th></th></tr></thead>
                <tbody id="ticket-tbody">
                    ${tickets.length ? tickets.map(t => {
                        const catLabel = {technical:'Technisch',billing:'Abrechnung',content:'Inhalte',account:'Account',general:'Allgemein'}[t.category]||'Allgemein';
                        const name = [t.first_name,t.last_name].filter(Boolean).join(' ') || t.email || '—';
                        const isClosed = t.status === 'closed';
                        return `<tr>
                            <td><a href="#" class="ticket-link" data-id="${t.id}" style="color:#3B82F6;font-weight:600;font-family:monospace;">TKT-${String(t.id).padStart(5,'0')}</a></td>
                            <td><div class="font-semibold text-sm">${H.esc(t.subject||'Kein Betreff')}</div><div class="text-sm text-muted">🏷 ${catLabel} · ${t.message_count||0} Antworten</div></td>
                            <td><div class="font-semibold text-sm">${H.esc(name)}</div></td>
                            <td>${priDot(t.priority)}</td>
                            <td>${stsBadge(t.status)}</td>
                            <td class="text-sm text-muted">${H.ago(t.created_at)}</td>
                            <td style="white-space:nowrap;"><button class="btn btn-ghost btn-sm ticket-link" data-id="${t.id}" title="Öffnen">👁</button>${isClosed?`<button class="btn btn-ghost btn-sm ticket-del" data-id="${t.id}" title="Ticket löschen" style="color:var(--danger);">🗑</button>`:''}</td>
                        </tr>`;
                    }).join('') : `<tr><td colspan="7" style="text-align:center;padding:40px;" class="text-muted">${hasFilter ? 'Keine Tickets mit diesen Filtern' : 'Keine Tickets'}</td></tr>`}
                </tbody>
            </table></div></div>
        </div>

        <div class="mobile-only" id="ticket-cards">
            ${tickets.length ? tickets.map(t => {
                const name = [t.first_name,t.last_name].filter(Boolean).join(' ') || t.email || '—';
                const isClosed = t.status === 'closed';
                return `<div class="card mb-3 ticket-link" data-id="${t.id}" style="cursor:pointer;">
                    <div class="card-body" style="padding:14px;">
                        <div class="flex justify-between items-center mb-2">
                            <span style="color:#3B82F6;font-weight:700;font-family:monospace;font-size:13px;">TKT-${String(t.id).padStart(5,'0')}</span>
                            <span style="display:inline-flex;align-items:center;gap:8px;">${stsBadge(t.status)}${isClosed?`<button class="btn btn-ghost btn-sm ticket-del" data-id="${t.id}" title="Ticket löschen" style="color:var(--danger);padding:2px 6px;">🗑</button>`:''}</span>
                        </div>
                        <div class="font-semibold mb-1">${H.esc(t.subject||'Kein Betreff')}</div>
                        <div class="flex justify-between items-center text-sm text-muted">
                            <span>👤 ${H.esc(name)}</span>
                            <span>${priDot(t.priority)}</span>
                        </div>
                        <div class="text-sm text-muted" style="margin-top:4px;">${H.ago(t.created_at)} · ${t.message_count||0} Antworten</div>
                    </div>
                </div>`;
            }).join('') : `<div class="empty-state"><div class="icon">💬</div><h3>${hasFilter ? 'Keine Tickets mit diesen Filtern' : 'Keine Tickets'}</h3></div>`}
        </div>`;

        // v2.7: Delete-Buttons ZUERST verdrahten + Klick stoppen (damit Karten-Klick nicht Detail öffnet)
        r.querySelectorAll('.ticket-del').forEach(b => b.addEventListener('click', e => {
            e.preventDefault(); e.stopPropagation();
            deleteTicket(parseInt(b.dataset.id));
        }));

        r.querySelectorAll('.ticket-link').forEach(a => a.addEventListener('click', e => { e.preventDefault(); renderDetail(parseInt(a.dataset.id)); }));

        // v2.5: Filter-Button — currentQS setzen + renderList neu
        document.getElementById('filter-btn')?.addEventListener('click', () => {
            const qs = new URLSearchParams();
            ['status','priority','category'].forEach(k => { const v = document.getElementById('f-'+k)?.value; if(v) qs.set(k,v); });
            const sq = document.getElementById('f-search')?.value?.trim(); if(sq) qs.set('search',sq);
            currentQS = qs.toString();
            renderList();
        });
        // v2.5: Reset-Button (nur sichtbar wenn Filter aktiv)
        document.getElementById('filter-reset-btn')?.addEventListener('click', () => {
            currentQS = '';
            renderList();
        });
        // Enter im Such-Feld triggert Filter
        document.getElementById('f-search')?.addEventListener('keydown', (e) => {
            if (e.key === 'Enter') document.getElementById('filter-btn')?.click();
        });
    }

    async function renderDetail(ticketId) {
        view = 'detail'; detailId = ticketId;
        const r = root(); r.innerHTML = '<div class="skeleton" style="height:500px"></div>';
        const res = await API.get(`/admin/support/tickets/${ticketId}`);
        if (!res) { r.innerHTML = '<div class="card" style="padding:24px;"><p class="text-muted">Ticket nicht gefunden.</p></div>'; return; }
        const t = res.ticket, messages = res.messages || [];
        const name = [t.first_name,t.last_name].filter(Boolean).join(' ') || t.email || '—';
        const catLabel = {technical:'Technisch',billing:'Abrechnung',content:'Inhalte',account:'Account',general:'Allgemein'}[t.category]||'Allgemein';

        r.innerHTML = `
        <a href="#" id="back-to-list" style="color:var(--text-muted);text-decoration:none;display:inline-flex;align-items:center;gap:4px;margin-bottom:12px;">← Zurück</a>
        <div class="support-detail-layout">
            <div class="support-detail-main">
                <div class="card mb-3" style="padding:16px;">
                    <div class="flex items-center gap-2 flex-wrap mb-1"><span style="color:#3B82F6;font-weight:700;font-family:monospace;">TKT-${String(t.id).padStart(5,'0')}</span> ${stsBadge(t.status)}</div>
                    <h2 style="margin:4px 0 8px;font-size:18px;">${H.esc(t.subject||'Kein Betreff')}</h2>
                    <div class="text-sm text-muted flex gap-2 flex-wrap">
                        <span>👤 ${H.esc(name)}</span><span>🏷 ${catLabel}</span><span>${priDot(t.priority)}</span>
                    </div>
                </div>
                <div id="msg-area" style="max-height:420px;overflow-y:auto;-webkit-overflow-scrolling:touch;margin-bottom:16px;">${messages.map(m=>renderMessage(m,name)).join('')}</div>
                <div class="card" style="padding:16px;">
                    <div class="flex justify-between items-center mb-3" style="flex-wrap:wrap;gap:8px;">
                        <h3 style="margin:0;font-size:14px;">💬 Antworten</h3>
                        <button class="btn btn-sm" id="ki-suggest-btn" style="background:linear-gradient(135deg,#6366f1,#8b5cf6);color:#fff;border-radius:20px;font-size:12px;padding:5px 14px;">🤖 KI-Antwort</button>
                    </div>
                    <div class="text-sm text-muted mb-3">✉ An: <strong>${H.esc(t.email||'')}</strong></div>
                    <textarea class="form-textarea" id="reply-text" placeholder="Ihre Antwort (oder KI-Vorschlag generieren) ..." style="min-height:80px;width:100%;resize:vertical;margin-bottom:10px;"></textarea>
                    <div class="mb-3"><strong class="text-sm">🎙 Sprachnachricht</strong><div style="margin-top:6px;"><button class="btn btn-sm" id="voice-btn" style="background:#EF4444;color:#fff;">🎤 Aufnahme</button></div><div id="voice-prev" style="display:none;margin-top:8px;align-items:center;gap:8px;"><audio id="voice-aud" controls style="height:32px;max-width:100%;"></audio><button class="btn btn-ghost btn-sm" id="voice-del">✕</button></div></div>
                    <div class="flex justify-between items-center flex-wrap gap-2">
                        <label style="display:flex;align-items:center;gap:6px;font-size:13px;color:var(--text-muted);cursor:pointer;"><input type="checkbox" id="is-internal"> 🔒 Intern</label>
                        <button class="btn btn-primary" id="send-btn">✈ Senden</button>
                    </div>
                </div>
            </div>
            <div class="support-detail-sidebar">
                <div class="card mb-3" style="padding:14px;"><h4 style="margin:0 0 8px;font-size:13px;">✏ Status</h4><select class="form-select" id="td-status">${['open','in_progress','waiting','resolved','closed'].map(s=>`<option value="${s}" ${t.status===s?'selected':''}>${{open:'Offen',in_progress:'In Arbeit',waiting:'Wartend',resolved:'Gelöst',closed:'Geschlossen'}[s]}</option>`).join('')}</select></div>
                <div class="card mb-3" style="padding:14px;"><h4 style="margin:0 0 8px;font-size:13px;">🎯 Priorität</h4><select class="form-select" id="td-priority">${['low','normal','high','urgent'].map(p=>`<option value="${p}" ${t.priority===p?'selected':''}>${{low:'🟢 Niedrig',normal:'🔵 Normal',high:'🟠 Hoch',urgent:'🔴 Dringend'}[p]}</option>`).join('')}</select></div>
                <div class="card mb-3" style="padding:14px;"><h4 style="margin:0 0 8px;font-size:13px;">👤 Zuweisen</h4><select class="form-select" id="td-assigned"><option value="ai" ${t.assigned_to==='ai'?'selected':''}>🤖 KI-Agent</option><option value="human" ${t.assigned_to==='human'?'selected':''}>🛡️ Mensch</option></select></div>
                <button class="btn btn-primary btn-block mb-3" id="save-meta-btn">💾 Speichern</button>
                ${t.status==='closed'?'<button class="btn btn-block mb-3" id="delete-ticket-btn" style="background:var(--danger);color:#fff;">🗑 Ticket löschen</button>':''}
                <div class="card mb-3" style="padding:14px;"><h4 style="margin:0 0 8px;font-size:13px;">📋 Details</h4><table style="width:100%;font-size:12px;"><tbody><tr><td class="text-muted" style="padding:3px 0;">Erstellt:</td><td style="text-align:right;padding:3px 0;">${t.created_at?new Date(t.created_at).toLocaleString('de-DE'):''}</td></tr><tr><td class="text-muted" style="padding:3px 0;">Aktualisiert:</td><td style="text-align:right;padding:3px 0;">${t.updated_at?new Date(t.updated_at).toLocaleString('de-DE'):''}</td></tr><tr><td class="text-muted" style="padding:3px 0;">Antworten:</td><td style="text-align:right;padding:3px 0;font-weight:700;">${t.message_count||0}</td></tr></tbody></table></div>
                <div class="card" style="padding:14px;"><h4 style="margin:0 0 8px;font-size:13px;">👤 Kunde</h4><table style="width:100%;font-size:12px;"><tbody><tr><td class="text-muted" style="padding:3px 0;">Name:</td><td style="text-align:right;padding:3px 0;">${H.esc(name)}</td></tr><tr><td class="text-muted" style="padding:3px 0;">E-Mail:</td><td style="text-align:right;padding:3px 0;word-break:break-all;">${H.esc(t.email||'')}</td></tr></tbody></table></div>
            </div>
        </div>`;

        const msgArea=document.getElementById('msg-area'); if(msgArea) msgArea.scrollTop=msgArea.scrollHeight;
        document.getElementById('back-to-list').addEventListener('click',e=>{e.preventDefault();renderList();});

        document.getElementById('save-meta-btn').addEventListener('click',async()=>{
            const payload={status:document.getElementById('td-status').value,priority:document.getElementById('td-priority').value,assigned_to:document.getElementById('td-assigned').value};
            const rs=await API.patch(`/admin/support/tickets/${ticketId}`,payload);
            if(rs)Toast.success('Ticket aktualisiert!');
        });

        // v2.7: Löschen direkt aus Detail-Ansicht (nur bei geschlossenem Ticket)
        document.getElementById('delete-ticket-btn')?.addEventListener('click', () => deleteTicket(ticketId));

        // 🤖 KI-Antwort-Vorschlag
        document.getElementById('ki-suggest-btn')?.addEventListener('click', async () => {
            const btn = document.getElementById('ki-suggest-btn');
            btn.disabled = true;
            btn.innerHTML = '<span class="spinner-sm"></span> Generiere...';
            const res = await API.post(`/admin/support/tickets/${ticketId}/ai-suggest`, {});
            if (res?.suggestion) {
                document.getElementById('reply-text').value = res.suggestion;
                Toast.success('KI-Vorschlag eingefügt — bitte prüfen!');
            } else {
                Toast.error('KI-Vorschlag nicht verfügbar.');
            }
            btn.disabled = false;
            btn.innerHTML = '🤖 KI-Antwort';
        });

        let isRec=false,mr=null,ac=[];
        document.getElementById('voice-btn').addEventListener('click',async()=>{
            if(isRec){mr?.stop();isRec=false;document.getElementById('voice-btn').innerHTML='🎤 Aufnahme';}else{
                try{const stream=await navigator.mediaDevices.getUserMedia({audio:true});ac=[];mr=new MediaRecorder(stream);
                mr.ondataavailable=e=>{if(e.data.size>0)ac.push(e.data);};
                mr.onstop=()=>{stream.getTracks().forEach(t=>t.stop());const blob=new Blob(ac,{type:'audio/webm'});document.getElementById('voice-aud').src=URL.createObjectURL(blob);document.getElementById('voice-prev').style.display='flex';window.__voiceBlob=blob;};
                mr.start();isRec=true;document.getElementById('voice-btn').innerHTML='⏹ Stopp';}catch{Toast.error('Mikrofon verweigert.');}
            }
        });
        document.getElementById('voice-del')?.addEventListener('click',()=>{document.getElementById('voice-prev').style.display='none';window.__voiceBlob=null;});

        document.getElementById('send-btn').addEventListener('click',async()=>{
            const text=document.getElementById('reply-text')?.value?.trim();
            const hasV=!!window.__voiceBlob;const isInt=document.getElementById('is-internal')?.checked||false;
            if(!text&&!hasV){Toast.error('Bitte Nachricht eingeben.');return;}
            const btn=document.getElementById('send-btn');btn.disabled=true;btn.innerHTML='<span class="spinner-sm"></span>';
            const payload={message:text||'[Sprachnachricht]',media_type:hasV?'voice':'text',is_internal:isInt};
            if(hasV&&typeof uploadVoiceBlob==='function'){const up=await uploadVoiceBlob(window.__voiceBlob,ticketId);if(up?.url)payload.media_url=up.url;}
            const result=await API.post(`/admin/support/tickets/${ticketId}/messages`,payload);
            if(result){Toast.success('Gesendet!');window.__voiceBlob=null;renderDetail(ticketId);}
            else{btn.disabled=false;btn.innerHTML='✈ Senden';}
        });
    }

    function renderMessage(m,customerName){
        const isA=m.sender_type==='human_agent',isAI=m.sender_type==='ai';
        const sN=isA?'Admin':isAI?'KI-Support':customerName;
        const sI=isA?'🛡️':isAI?'🤖':'👤';
        const bg=isA?'rgba(59,130,246,.1)':isAI?'rgba(34,197,94,.1)':'var(--bg-secondary)';
        const bd=isA?'#3B82F6':isAI?'#22C55E':'var(--border)';
        const tm=m.created_at?new Date(m.created_at).toLocaleString('de-DE'):'';
        return `<div class="card mb-2" style="padding:12px 16px;border-left:3px solid ${bd};background:${bg};">
            <div class="flex justify-between items-center flex-wrap gap-2" style="margin-bottom:4px;">
                <span class="font-semibold text-sm">${sI} ${H.esc(sN)}</span>
                <span class="text-sm text-muted">${tm}</span>
            </div>
            ${m.media_type==='voice'&&m.media_url?`<div class="text-sm text-muted mb-1">🔊 Sprachnachricht</div><audio controls src="${H.esc(m.media_url)}" style="width:100%;height:36px;"></audio>`:`<div class="text-sm" style="line-height:1.7;white-space:pre-wrap;">${H.esc(m.message||'')}</div>`}
            ${m.is_internal?'<div class="text-sm" style="color:#F59E0B;margin-top:4px;">🔒 Intern</div>':''}
        </div>`;
    }

    // v2.6: Deep-Link aus Push-Nachricht: ?ticket=X oeffnet direkt Ticket-Detail
    const __ticketMatch = (location.hash || '').match(/[?&]ticket=(\d+)/)
        || (location.search || '').match(/[?&]ticket=(\d+)/);
    if (__ticketMatch) {
        renderDetail(parseInt(__ticketMatch[1]));
    } else {
        renderList();
    }
}
Router.add('/admin/support',PageAdminSupport,{auth:true,admin:true});
