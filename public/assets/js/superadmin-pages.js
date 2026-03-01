/**
 * glulando SPA — SuperAdmin Pages v2.3
 * UPDATE 01.03.2026 #9:
 * - PageSASupport: Korrekte API-Endpoints, Nachrichten-Laden, Spracheingabe
 * - Version bump
 * 
 * UPDATE 01.03.2026 #8:
 * - PageSASupport: Modernes Support-Center mit Spracheingabe, Ticket-Zuordnung
 * 
 * UPDATE 28.02.2026 #6:
 * - PageSALaunch: Launch-Readiness Checklist (#15)
 * 
 * UPDATE 28.02.2026 #5:
 * - PageSAAffiliates: Affiliate-Verwaltung (#12)
 * - PageSADomains: Custom-Domain-Verwaltung (#13)
 * - PageSACompliance: DSGVO-Verwaltung (#14)
 */

// ═══════════════════════════════════════════════════
// SUPERADMIN: DASHBOARD
// ═══════════════════════════════════════════════════
async function PageSADashboard(_, el) {
    Layout.setTitle('Plattform-Dashboard');
    el.innerHTML = '<h1 class="page-title">⚡ Plattform-Dashboard</h1><div id="sa-dash"><div class="skeleton" style="height:400px"></div></div>';

    const data = await API.get('/superadmin/dashboard');
    const area = document.getElementById('sa-dash');
    if (!data) { area.innerHTML = '<div class="empty-state"><div class="icon">⚠️</div><h3>Daten konnten nicht geladen werden</h3></div>'; return; }

    const t = data.tenants || {};
    const u = data.users || {};
    const r = data.revenue || {};
    const eng = data.engagement || {};
    const cr = data.credits || {};

    area.innerHTML = `
    <div class="kpi-grid mb-4">
        <div class="card kpi-card"><div class="kpi-label">Kunden (Tenants)</div><div class="kpi-value">${t.total ?? 0}</div>
            <div class="text-sm text-muted">${t.active ?? 0} aktiv / ${t.suspended ?? 0} gesperrt</div></div>
        <div class="card kpi-card"><div class="kpi-label">Nutzer gesamt</div><div class="kpi-value">${u.total ?? 0}</div>
            <div class="text-sm text-muted">${u.active_7d ?? 0} aktiv (7d)</div></div>
        <div class="card kpi-card"><div class="kpi-label">MRR</div><div class="kpi-value">${H.formatEur(r.mrr ?? 0)}</div>
            <div class="text-sm text-muted">ARR: ${H.formatEur(r.arr ?? 0)}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Lifetime-Umsatz</div><div class="kpi-value">${H.formatEur(r.lifetime_total ?? 0)}</div></div>
    </div>
    <div class="kpi-grid mb-4">
        <div class="card kpi-card"><div class="kpi-label">WebApps</div><div class="kpi-value">${data.webapps ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Chats (24h)</div><div class="kpi-value">${eng.messages_24h ?? 0}</div>
            <div class="text-sm text-muted">${eng.posts_24h ?? 0} Posts / ${eng.comments_24h ?? 0} Kommentare</div></div>
        <div class="card kpi-card"><div class="kpi-label">Credits im Umlauf</div><div class="kpi-value">${cr.total_balance ?? 0}</div>
            <div class="text-sm text-muted">${cr.low_credit_webapps ?? 0} WebApps unter 50</div></div>
        <div class="card kpi-card"><div class="kpi-label">Offene Tickets</div><div class="kpi-value">${data.open_tickets ?? 0}</div></div>
    </div>
    <h2 class="font-semibold mb-3">Schnellzugriff</h2>
    <div class="kpi-grid">
        <a href="/superadmin/tenants" data-link class="card" style="text-decoration:none;">
            <div class="card-body flex items-center gap-3">${icon('users')} <div><div class="font-semibold">Kunden verwalten</div><div class="text-sm text-muted">${t.total ?? 0} Tenants</div></div></div></a>
        <a href="/superadmin/credits" data-link class="card" style="text-decoration:none;">
            <div class="card-body flex items-center gap-3">${icon('credit')} <div><div class="font-semibold">Credit-Verwaltung</div><div class="text-sm text-muted">${cr.zero_credit_webapps ?? 0} ohne Credits</div></div></div></a>
        <a href="/superadmin/support" data-link class="card" style="text-decoration:none;">
            <div class="card-body flex items-center gap-3">${icon('headset')} <div><div class="font-semibold">Support-Center</div><div class="text-sm text-muted">${data.open_tickets ?? 0} offene Tickets</div></div></div></a>
        <a href="/superadmin/settings" data-link class="card" style="text-decoration:none;">
            <div class="card-body flex items-center gap-3">${icon('settings')} <div><div class="font-semibold">System-Settings</div><div class="text-sm text-muted">Preise, Maintenance</div></div></div></a>
    </div>`;
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: KUNDEN (TENANTS) — unchanged
// ═══════════════════════════════════════════════════
async function PageSATenants(_, el) {
    Layout.setTitle('Kunden');
    el.innerHTML = '<h1 class="page-title">👥 Kunden-Verwaltung</h1><div id="sa-tenants"><div class="skeleton" style="height:400px"></div></div>';
    const data = await API.get('/superadmin/tenants');
    const area = document.getElementById('sa-tenants');
    const tenants = data?.tenants || [];
    const memberBadge = (count) => { const n = count ?? 0; if (n >= 500) return `<span class="badge badge-danger">🔴 ${n}</span>`; if (n >= 400) return `<span class="badge badge-warning">⚠️ ${n}/500</span>`; return `<span class="text-sm">${n} <span class="text-muted">/500</span></span>`; };
    const contractBadge = (t) => { if (t.contract_signed_at) return '<span class="badge badge-success">✓ Signed</span>'; if (t.tos_accepted_at) return '<span class="badge badge-warning">AVV offen</span>'; return '<span class="badge badge-danger">Fehlt</span>'; };
    area.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <div class="flex gap-2 items-center">
            <input class="form-input" id="tenant-search" placeholder="Suche Name, E-Mail, Subdomain…" style="max-width:280px;">
            <select class="form-select" id="tenant-filter-plan" style="max-width:160px;"><option value="">Alle Plaene</option><option value="starter">Starter</option><option value="professional">Professional</option><option value="enterprise">Enterprise</option></select>
            <select class="form-select" id="tenant-filter-status" style="max-width:140px;"><option value="">Alle Status</option><option value="active">Aktiv</option><option value="suspended">Gesperrt</option></select>
        </div>
        <div class="flex items-center gap-3"><span class="text-sm text-muted">${tenants.length} Kunden</span><button class="btn btn-primary btn-sm" id="add-tenant-btn">+ Kunden anlegen</button></div>
    </div>
    <div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Kunde</th><th>Subdomain</th><th>Plan</th><th>Status</th><th>Mitglieder</th><th>Vertrag</th><th>Letzter Login</th><th>Credits</th><th>Aktionen</th></tr></thead>
        <tbody id="tenant-tbody">${tenants.map(t => `
            <tr data-search="${((t.name||'')+(t.subdomain||'')+(t.email||'')).toLowerCase()}" data-plan="${t.plan||''}" data-status="${t.status||''}">
                <td><div class="font-semibold">${H.esc(t.first_name||t.name||'')} ${H.esc(t.last_name||'')}</div><div class="text-sm text-muted">${H.esc(t.email||'')}</div></td>
                <td>${t.subdomain ? `<a href="https://${H.esc(t.subdomain)}.glulando.de" target="_blank" class="badge badge-info" style="text-decoration:none;">${H.esc(t.subdomain)} ↗</a>` : '—'}</td>
                <td><span class="badge badge-${t.plan==='enterprise'?'warning':t.plan==='professional'?'info':'neutral'}">${t.plan||'starter'}</span></td>
                <td><span class="badge badge-${t.status==='active'?'success':'danger'}">${t.status==='active'?'Aktiv':'Gesperrt'}</span></td>
                <td>${memberBadge(t.member_count)}</td><td>${contractBadge(t)}</td>
                <td class="text-sm text-muted">${t.last_login_at?H.ago(t.last_login_at):'—'}</td><td class="text-sm">${t.total_credits??0}</td>
                <td><div class="flex gap-2">
                    <button class="btn btn-ghost btn-sm impersonate-btn" data-id="${t.id}" title="Als Kunde einloggen">👤</button>
                    <button class="btn btn-ghost btn-sm toggle-btn" data-id="${t.id}" data-status="${t.status}">${t.status==='active'?'🔒':'🔓'}</button>
                </div></td>
            </tr>`).join('')||'<tr><td colspan="9" class="text-muted" style="text-align:center;padding:32px;">Keine Kunden</td></tr>'}</tbody>
    </table></div></div>`;
    function applyFilter() { const q = document.getElementById('tenant-search').value.toLowerCase(); const plan = document.getElementById('tenant-filter-plan').value; const status = document.getElementById('tenant-filter-status').value; document.querySelectorAll('#tenant-tbody tr').forEach(row => { row.style.display = (!q||(row.dataset.search||'').includes(q))&&(!plan||row.dataset.plan===plan)&&(!status||row.dataset.status===status)?'':'none'; }); }
    document.getElementById('tenant-search')?.addEventListener('input', applyFilter);
    document.getElementById('tenant-filter-plan')?.addEventListener('change', applyFilter);
    document.getElementById('tenant-filter-status')?.addEventListener('change', applyFilter);
    el.querySelectorAll('.impersonate-btn').forEach(b => { b.addEventListener('click', async () => { if (!confirm('Als dieser Kunde einloggen?')) return; const res = await API.post(`/superadmin/tenants/${b.dataset.id}/impersonate`); if (res?.token) { localStorage.setItem('gl_sa_backup', State.token); State.token = res.token; localStorage.setItem('gl_token', res.token); Toast.success('Impersonierung aktiv!'); Router.navigate('/admin'); } }); });
    el.querySelectorAll('.toggle-btn').forEach(b => { b.addEventListener('click', async () => { const ns = b.dataset.status==='active'?'suspended':'active'; if(!confirm(`Kunde ${ns==='active'?'aktivieren':'sperren'}?`)) return; const res=await API.patch(`/superadmin/tenants/${b.dataset.id}`,{status:ns}); if(res){Toast.success('Status geaendert!');Router.navigate('/superadmin/tenants');} }); });
    document.getElementById('add-tenant-btn')?.addEventListener('click', () => {
        const modal = document.createElement('div'); modal.className = 'modal-overlay';
        modal.innerHTML = `<div class="modal"><div class="modal-header"><h3>Kunden anlegen</h3><button class="btn btn-ghost btn-sm" id="close-modal">✕</button></div><div class="modal-body">
            <div class="form-row"><div class="form-group"><label class="form-label">Vorname *</label><input class="form-input" id="nt-firstname" placeholder="Max"></div><div class="form-group"><label class="form-label">Nachname</label><input class="form-input" id="nt-lastname" placeholder="Mustermann"></div></div>
            <div class="form-group"><label class="form-label">E-Mail *</label><input class="form-input" type="email" id="nt-email" placeholder="max@beispiel.de"></div>
            <div class="form-group"><label class="form-label">Subdomain *</label><input class="form-input" id="nt-subdomain" placeholder="max-mustermann"><div class="form-hint">Kleinbuchstaben, Zahlen, Bindestriche</div></div>
            <div class="form-row"><div class="form-group"><label class="form-label">Plan</label><select class="form-select" id="nt-plan"><option value="starter">Starter</option><option value="professional">Professional</option><option value="enterprise">Enterprise</option></select></div><div class="form-group"><label class="form-label">Abrechnung</label><select class="form-select" id="nt-billing"><option value="lifetime">Lifetime</option><option value="monthly">Monatlich</option></select></div></div>
            <div class="form-group"><label class="form-label">Passwort (leer=auto)</label><input class="form-input" type="password" id="nt-password"></div>
            <div class="form-group" style="background:#F0FDF4;padding:12px;border-radius:8px;border:1px solid #BBF7D0;"><label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-size:14px;"><input type="checkbox" id="nt-send-email" checked> Willkommens-E-Mail</label></div>
        </div><div class="modal-footer"><button class="btn btn-secondary" id="cancel-modal">Abbrechen</button><button class="btn btn-primary" id="submit-new-tenant">Anlegen</button></div></div>`;
        document.body.appendChild(modal);
        document.getElementById('nt-email').addEventListener('blur',()=>{const e=document.getElementById('nt-email').value;const s=document.getElementById('nt-subdomain');if(e&&!s.value)s.value=e.split('@')[0].toLowerCase().replace(/[^a-z0-9]/g,'-').replace(/-+/g,'-').replace(/^-|-$/g,'');});
        const closeModal=()=>document.body.removeChild(modal);
        document.getElementById('close-modal').addEventListener('click',closeModal);document.getElementById('cancel-modal').addEventListener('click',closeModal);modal.addEventListener('click',(e)=>{if(e.target===modal)closeModal();});
        document.getElementById('submit-new-tenant').addEventListener('click',async()=>{const fn=document.getElementById('nt-firstname').value.trim();const ln=document.getElementById('nt-lastname').value.trim();const em=document.getElementById('nt-email').value.trim();const sd=document.getElementById('nt-subdomain').value.trim().toLowerCase();if(!fn||!em||!sd){Toast.error('Pflichtfelder ausfuellen.');return;}const btn=document.getElementById('submit-new-tenant');btn.disabled=true;btn.innerHTML='<span class="spinner-sm"></span>';const pl={first_name:fn,last_name:ln,email:em,subdomain:sd,plan:document.getElementById('nt-plan').value,billing_type:document.getElementById('nt-billing').value,send_welcome_email:document.getElementById('nt-send-email').checked};const pw=document.getElementById('nt-password').value;if(pw)pl.password=pw;const res=await API.post('/superadmin/tenants',pl);if(res){Toast.success(`Kunde ${fn} angelegt!`);closeModal();Router.navigate('/superadmin/tenants');}else{btn.disabled=false;btn.textContent='Anlegen';}});
    });
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: WEBAPPS — unchanged
// ═══════════════════════════════════════════════════
async function PageSAWebApps(_, el) {
    Layout.setTitle('WebApps');
    el.innerHTML = '<h1 class="page-title">🌐 WebApp-Verwaltung</h1><div id="sa-webapps"><div class="skeleton" style="height:400px"></div></div>';
    const data = await API.get('/superadmin/webapps'); const area = document.getElementById('sa-webapps'); const webapps = data?.webapps || [];
    area.innerHTML = `<div class="card"><div class="table-wrap"><table><thead><tr><th>Name</th><th>Tenant</th><th>Subdomain</th><th>Status</th><th>Members</th><th>Credits</th></tr></thead><tbody>${webapps.map(w=>`<tr><td class="font-semibold">${H.esc(w.name||'')}</td><td class="text-sm">${H.esc(w.tenant_name||'')}</td><td>${w.subdomain||w.slug?`<a href="https://${H.esc(w.subdomain||w.slug)}.glulando.de" target="_blank" class="badge badge-info" style="text-decoration:none;">${H.esc(w.subdomain||w.slug)} ↗</a>`:'—'}</td><td><span class="badge badge-${w.status==='active'?'success':'danger'}">${w.status}</span></td><td class="text-sm">${w.member_count??0}</td><td class="text-sm">${w.credit_balance??0}</td></tr>`).join('')||'<tr><td colspan="6" class="text-muted" style="text-align:center;padding:32px;">Keine WebApps</td></tr>'}</tbody></table></div></div>`;
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: VERTRAEGE — unchanged
// ═══════════════════════════════════════════════════
async function PageSAContracts(_, el) {
    Layout.setTitle('Vertraege');
    el.innerHTML = '<h1 class="page-title">📄 Vertraege & Compliance</h1><div id="sa-contracts"><div class="skeleton" style="height:400px"></div></div>';
    const data = await API.get('/superadmin/contracts'); const area = document.getElementById('sa-contracts'); const contracts = data?.contracts || []; const unsigned = data?.unsigned_tenants || [];
    area.innerHTML = `<div class="kpi-grid mb-4"><div class="card kpi-card"><div class="kpi-label">Vertraege</div><div class="kpi-value">${contracts.length}</div></div><div class="card kpi-card"><div class="kpi-label">Ohne Vertrag</div><div class="kpi-value" style="color:#EF4444;">${unsigned.length}</div></div></div>
    ${unsigned.length?`<div class="card mb-4" style="border-left:4px solid #F59E0B;"><div class="card-header"><h3>⚠️ Ohne Vertrag</h3></div><div class="card-body">${unsigned.map(u=>`<div class="flex justify-between items-center mb-2"><span>${H.esc(u.name)} — ${H.esc(u.owner_email||'')}</span><span class="badge badge-warning">${u.status}</span></div>`).join('')}</div></div>`:''}
    <div class="card"><div class="table-wrap"><table><thead><tr><th>Kunde</th><th>Typ</th><th>Status</th><th>Von</th><th>Erstellt</th></tr></thead><tbody>${contracts.map(c=>`<tr><td class="font-semibold">${H.esc(c.tenant_name||'')}</td><td><span class="badge badge-neutral">${c.type||'-'}</span></td><td><span class="badge badge-${c.signed_at?'success':'warning'}">${c.signed_at?'Signed':'Offen'}</span></td><td class="text-sm">${H.esc(c.first_name||c.signed_by_email||'-')}</td><td class="text-sm text-muted">${c.created_at?new Date(c.created_at).toLocaleDateString('de-DE'):'-'}</td></tr>`).join('')||'<tr><td colspan="5" class="text-muted" style="text-align:center;padding:32px;">Keine Vertraege</td></tr>'}</tbody></table></div></div>`;
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: CREDITS — unchanged
// ═══════════════════════════════════════════════════
async function PageSACredits(_, el) {
    Layout.setTitle('Credits');
    el.innerHTML = '<h1 class="page-title">💰 Credit-Verwaltung</h1><div id="sa-credits"><div class="skeleton" style="height:400px"></div></div>';
    const data = await API.get('/superadmin/credits'); const area = document.getElementById('sa-credits'); const stats = data?.stats || {}; const credits = data?.credits || [];
    area.innerHTML = `<div class="kpi-grid mb-4"><div class="card kpi-card"><div class="kpi-label">Credits gesamt</div><div class="kpi-value">${stats.total_balance??0}</div></div><div class="card kpi-card"><div class="kpi-label">WebApps</div><div class="kpi-value">${stats.total_webapps??0}</div></div><div class="card kpi-card"><div class="kpi-label">Unter 50</div><div class="kpi-value" style="color:#F59E0B;">${stats.low_count??0}</div></div><div class="card kpi-card"><div class="kpi-label">Leer (0)</div><div class="kpi-value" style="color:#EF4444;">${stats.zero_count??0}</div></div></div>
    <div class="card"><div class="table-wrap"><table><thead><tr><th>WebApp</th><th>Tenant</th><th>Balance</th><th>Verbrauch</th><th>Gekauft</th><th>Aktion</th></tr></thead><tbody>${credits.map(w=>`<tr><td class="font-semibold">${H.esc(w.webapp_name||w.slug||'')}</td><td class="text-sm">${H.esc(w.tenant_name||'')}</td><td><span class="badge badge-${(w.balance??0)>100?'success':(w.balance??0)>0?'warning':'danger'}">${w.balance??0}</span></td><td class="text-muted">${w.usage_30d??0}</td><td class="text-muted">${w.purchased_30d??0}</td><td><button class="btn btn-ghost btn-sm adjust-credits" data-id="${w.webapp_id}">+/-</button></td></tr>`).join('')||'<tr><td colspan="6" class="text-muted" style="text-align:center;padding:32px;">Keine Daten</td></tr>'}</tbody></table></div></div>`;
    el.querySelectorAll('.adjust-credits').forEach(b=>{b.addEventListener('click',async()=>{const a=prompt('Credits (+/-)');if(!a||isNaN(a))return;const r=prompt('Grund:','Manuelle Anpassung');if(!r)return;await API.post('/superadmin/credits/adjust',{webapp_id:parseInt(b.dataset.id),amount:parseInt(a),reason:r});Toast.success('Credits angepasst!');Router.navigate('/superadmin/credits');});});
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: REVENUE — unchanged
// ═══════════════════════════════════════════════════
async function PageSARevenue(_, el) {
    Layout.setTitle('Revenue');
    el.innerHTML = '<h1 class="page-title">💵 Revenue Dashboard</h1><div id="sa-revenue"><div class="skeleton" style="height:400px"></div></div>';
    const data = await API.get('/superadmin/billing/revenue'); const area = document.getElementById('sa-revenue');
    if (!data) { area.innerHTML = '<div class="empty-state"><div class="icon">💵</div><h3>Revenue-Daten nicht verfuegbar</h3></div>'; return; }
    area.innerHTML = `<div class="kpi-grid mb-4"><div class="card kpi-card"><div class="kpi-label">MRR</div><div class="kpi-value">${H.formatEur(data.mrr??0)}</div></div><div class="card kpi-card"><div class="kpi-label">ARR</div><div class="kpi-value">${H.formatEur(data.arr??0)}</div></div><div class="card kpi-card"><div class="kpi-label">Lifetime</div><div class="kpi-value">${H.formatEur(data.lifetime_revenue??data.lifetime_total??0)}</div></div><div class="card kpi-card"><div class="kpi-label">Kunden</div><div class="kpi-value">${data.total_customers??data.paying_customers??0}</div></div></div>
    <h2 class="font-semibold mb-3">Letzte Transaktionen</h2>
    <div class="card"><div class="table-wrap"><table><thead><tr><th>Datum</th><th>Kunde</th><th>Typ</th><th>Betrag</th><th>Status</th></tr></thead><tbody>${(data.transactions||data.recent_transactions||[]).map(t=>`<tr><td class="text-sm">${t.created_at?new Date(t.created_at).toLocaleDateString('de-DE'):'-'}</td><td class="font-semibold">${H.esc(t.tenant_name||t.email||'')}</td><td><span class="badge badge-neutral">${t.type||'-'}</span></td><td class="font-semibold">${H.formatEur(t.amount??t.amount_eur??0)}</td><td><span class="badge badge-${t.status==='completed'?'success':t.status==='pending'?'warning':'neutral'}">${t.status||'-'}</span></td></tr>`).join('')||'<tr><td colspan="5" class="text-muted" style="text-align:center;padding:32px;">Keine Transaktionen</td></tr>'}</tbody></table></div></div>`;
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: SUPPORT-CENTER v2
// Korrekte API-Endpoints, Nachrichten, Spracheingabe
// ═══════════════════════════════════════════════════
async function PageSASupport(_, el) {
    Layout.setTitle('Support-Center');

    let currentFilter = 'all';
    let currentPriority = '';
    let searchQuery = '';
    let selectedTicket = null;
    let isRecording = false;
    let mediaRecorder = null;
    let audioChunks = [];

    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">${icon('headset')} Support-Center</h1>
        <button class="btn btn-primary" id="new-ticket-btn">${icon('plus')} Neues Ticket</button>
    </div>
    <div id="sa-support-area"><div class="skeleton" style="height:500px"></div></div>`;

    // Daten laden — korrekte SuperAdmin-Endpoints
    const data = await API.get('/superadmin/support/tickets');
    const tickets = data?.tickets || [];

    const openCount = tickets.filter(t => t.status === 'open').length;
    const inProgressCount = tickets.filter(t => t.status === 'in_progress').length;
    const resolvedCount = tickets.filter(t => t.status === 'resolved' || t.status === 'closed').length;
    const urgentCount = tickets.filter(t => t.priority === 'high' || t.priority === 'urgent').length;
    const unreadCount = data?.unread || 0;

    const area = document.getElementById('sa-support-area');
    area.innerHTML = `
    <div class="kpi-grid mb-4">
        <div class="card kpi-card" style="border-left:4px solid #F59E0B;">
            <div class="kpi-label">Offen</div><div class="kpi-value" style="color:#F59E0B;">${openCount}</div></div>
        <div class="card kpi-card" style="border-left:4px solid #3B82F6;">
            <div class="kpi-label">In Bearbeitung</div><div class="kpi-value" style="color:#3B82F6;">${inProgressCount}</div></div>
        <div class="card kpi-card" style="border-left:4px solid #22C55E;">
            <div class="kpi-label">Erledigt</div><div class="kpi-value" style="color:#22C55E;">${resolvedCount}</div></div>
        <div class="card kpi-card" style="border-left:4px solid #EF4444;">
            <div class="kpi-label">Dringend</div><div class="kpi-value" style="color:#EF4444;">${urgentCount}</div></div>
    </div>

    <div class="flex gap-3 mb-4 flex-wrap items-center">
        <input class="form-input" id="ticket-search" placeholder="Suche Betreff, E-Mail, #ID, Tenant..." style="max-width:300px;">
        <div class="tabs" id="ticket-tabs" style="margin:0;">
            <button class="tab active" data-filter="all">Alle (${tickets.length})</button>
            <button class="tab" data-filter="open">Offen (${openCount})</button>
            <button class="tab" data-filter="in_progress">In Arbeit (${inProgressCount})</button>
            <button class="tab" data-filter="resolved">Erledigt</button>
        </div>
        <select class="form-select" id="ticket-priority-filter" style="max-width:150px;">
            <option value="">Alle Prioritaeten</option>
            <option value="urgent">🔴 Dringend</option>
            <option value="high">🟠 Hoch</option>
            <option value="normal">🟡 Normal</option>
            <option value="low">🟢 Niedrig</option>
        </select>
    </div>

    <div style="display:grid;grid-template-columns:380px 1fr;gap:16px;" id="support-layout">
        <div id="ticket-list" style="max-height:620px;overflow-y:auto;"></div>
        <div id="ticket-detail">
            <div class="card" style="text-align:center;padding:60px 24px;">
                <div style="font-size:48px;margin-bottom:16px;opacity:.4;">${icon('headset')}</div>
                <h3 style="color:var(--text-muted);">Ticket auswaehlen</h3>
                <p class="text-sm text-muted">Klicke links auf ein Ticket um Details und Nachrichten zu sehen.</p>
            </div>
        </div>
    </div>`;

    // === Helper Badges ===
    const priBadge = (p) => { const m = {urgent:['🔴 Dringend','danger'],high:['🟠 Hoch','warning'],normal:['Normal','info'],low:['🟢 Niedrig','success']}; const [l,c]=m[p]||['—','neutral']; return `<span class="badge badge-${c}">${l}</span>`; };
    const stsBadge = (s) => { const m = {open:['Offen','warning'],in_progress:['In Arbeit','info'],waiting:['Wartet','neutral'],resolved:['Geloest','success'],closed:['Geschlossen','neutral']}; const [l,c]=m[s]||[s||'—','neutral']; return `<span class="badge badge-${c}">${l}</span>`; };
    const assignBadge = (t) => { if(t.assigned_to==='human') return '<span class="badge badge-info" style="font-size:11px;">🛡️ Mensch</span>'; if(t.assigned_to==='ai') return '<span class="badge badge-neutral" style="font-size:11px;">🤖 KI</span>'; return ''; };

    // === Ticket-Liste ===
    function renderTicketList() {
        const list = document.getElementById('ticket-list');
        const filtered = tickets.filter(t => {
            const mf = currentFilter === 'all' || t.status === currentFilter || (currentFilter === 'resolved' && (t.status === 'resolved' || t.status === 'closed'));
            const mp = !currentPriority || t.priority === currentPriority;
            const ms = !searchQuery || (t.subject||'').toLowerCase().includes(searchQuery) || (t.user_email||'').toLowerCase().includes(searchQuery) || (t.tenant_name||'').toLowerCase().includes(searchQuery) || String(t.id).includes(searchQuery);
            return mf && mp && ms;
        });

        if (!filtered.length) {
            list.innerHTML = '<div class="card" style="text-align:center;padding:40px;"><p class="text-muted">Keine Tickets gefunden</p></div>';
            return;
        }

        list.innerHTML = filtered.map(t => {
            const sel = selectedTicket?.id === t.id;
            const unread = !t.is_read_by_admin;
            return `
            <div class="card mb-2 ticket-card" data-id="${t.id}" style="cursor:pointer;transition:all .15s;${sel?'border-color:#3B82F6;box-shadow:0 0 0 2px rgba(59,130,246,0.25);':''}${unread?'border-left:3px solid #3B82F6;':''}">
                <div style="padding:10px 14px;">
                    <div class="flex justify-between items-start gap-2 mb-1">
                        <div style="min-width:0;flex:1;">
                            <div class="font-semibold text-sm" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">${unread?'● ':''}${H.esc(t.subject||'Kein Betreff')}</div>
                            <div class="text-sm text-muted" style="margin-top:2px;">
                                ${H.esc(t.user_first_name||'')} ${H.esc(t.user_last_name||'')}
                                ${t.tenant_name ? ` · <strong>${H.esc(t.tenant_name)}</strong>` : ''}
                            </div>
                        </div>
                        <span class="text-sm text-muted" style="white-space:nowrap;">#${t.id}</span>
                    </div>
                    <div class="flex gap-2 items-center flex-wrap">
                        ${stsBadge(t.status)} ${priBadge(t.priority||'normal')} ${assignBadge(t)}
                        <span class="text-sm text-muted" style="margin-left:auto;">${H.ago(t.last_message_at||t.updated_at||t.created_at)}</span>
                    </div>
                </div>
            </div>`;
        }).join('');

        list.querySelectorAll('.ticket-card').forEach(card => {
            card.addEventListener('click', () => {
                const id = parseInt(card.dataset.id);
                selectedTicket = tickets.find(t => t.id === id) || null;
                renderTicketList();
                loadTicketDetail(id);
            });
        });
    }

    // === Ticket-Detail laden (mit Nachrichten!) ===
    async function loadTicketDetail(ticketId) {
        const detail = document.getElementById('ticket-detail');
        detail.innerHTML = '<div class="card" style="padding:40px;text-align:center;"><span class="spinner-sm"></span> Lade Ticket...</div>';

        const res = await API.get(`/superadmin/support/tickets/${ticketId}`);
        if (!res) { detail.innerHTML = '<div class="card" style="padding:24px;"><p class="text-muted">Ticket konnte nicht geladen werden.</p></div>'; return; }

        const t = res.ticket;
        const messages = res.messages || [];

        // Lokales Ticket-Objekt aktualisieren
        if (selectedTicket) Object.assign(selectedTicket, { is_read_by_admin: true });

        detail.innerHTML = `
        <div class="card" style="display:flex;flex-direction:column;height:620px;">
            <!-- Header -->
            <div style="padding:14px 16px;border-bottom:1px solid var(--border);flex-shrink:0;">
                <div class="flex justify-between items-start gap-3 mb-2">
                    <div style="min-width:0;flex:1;">
                        <h3 style="margin:0 0 2px 0;font-size:15px;">#${t.id} — ${H.esc(t.subject||'Kein Betreff')}</h3>
                        <div class="text-sm text-muted">
                            ${H.esc(t.user_first_name||'')} ${H.esc(t.user_last_name||'')} · ${H.esc(t.user_email||'')}
                            ${t.tenant_name ? ` · ${H.esc(t.tenant_name)}` : ''}
                            ${t.webapp_name ? ` · ${H.esc(t.webapp_name)}` : ''}
                        </div>
                    </div>
                    <span class="text-sm text-muted">${t.created_at ? new Date(t.created_at).toLocaleString('de-DE') : ''}</span>
                </div>
                <div class="flex gap-2 flex-wrap items-center">
                    <select class="form-select" id="td-status" style="width:auto;padding:3px 8px;font-size:12px;">
                        ${['open','in_progress','waiting','resolved','closed'].map(s => `<option value="${s}" ${t.status===s?'selected':''}>${{open:'Offen',in_progress:'In Arbeit',waiting:'Wartet',resolved:'Geloest',closed:'Geschlossen'}[s]}</option>`).join('')}
                    </select>
                    <select class="form-select" id="td-priority" style="width:auto;padding:3px 8px;font-size:12px;">
                        ${['low','normal','high','urgent'].map(p => `<option value="${p}" ${t.priority===p?'selected':''}>${{low:'🟢 Niedrig',normal:'🟡 Normal',high:'🟠 Hoch',urgent:'🔴 Dringend'}[p]}</option>`).join('')}
                    </select>
                    <select class="form-select" id="td-assigned" style="width:auto;padding:3px 8px;font-size:12px;">
                        <option value="ai" ${t.assigned_to==='ai'?'selected':''}>🤖 KI</option>
                        <option value="human" ${t.assigned_to==='human'?'selected':''}>🛡️ Mensch</option>
                    </select>
                    <button class="btn btn-primary btn-sm" id="save-meta-btn" style="padding:3px 10px;font-size:12px;">Speichern</button>
                </div>
            </div>

            <!-- Nachrichten -->
            <div id="msg-area" style="flex:1;overflow-y:auto;padding:16px;">
                ${messages.length ? messages.map(m => {
                    const isAgent = m.sender_type === 'human_agent';
                    const isAI = m.sender_type === 'ai';
                    const isUser = m.sender_type === 'user';
                    const bgColor = isAgent ? '#EFF6FF' : isAI ? '#F0FDF4' : 'var(--bg-secondary)';
                    const borderColor = isAgent ? '#3B82F6' : isAI ? '#22C55E' : 'var(--border)';
                    const senderLabel = isAgent ? '🛡️ Support' : isAI ? '🤖 KI' : '👤 Kunde';
                    const senderName = m.sender_name || m.sender_email || '';
                    return `
                    <div style="padding:10px 12px;background:${bgColor};border-radius:8px;margin-bottom:8px;border-left:3px solid ${borderColor};">
                        <div class="flex justify-between items-center mb-1">
                            <span class="text-sm font-semibold">${senderLabel} ${H.esc(senderName)}</span>
                            <span class="text-sm text-muted">${H.ago(m.created_at)}</span>
                        </div>
                        <div class="text-sm" style="line-height:1.6;white-space:pre-wrap;">${H.esc(m.message||'')}</div>
                        ${m.media_url && m.media_type === 'voice' ? `<div style="margin-top:6px;"><audio controls src="${H.esc(m.media_url)}" style="height:32px;width:100%;"></audio></div>` : ''}
                        ${m.is_internal ? '<div class="text-sm text-muted" style="margin-top:4px;font-style:italic;">🔒 Interne Notiz</div>' : ''}
                    </div>`;
                }).join('') : '<div class="text-sm text-muted" style="text-align:center;padding:24px;">Noch keine Nachrichten</div>'}
            </div>

            <!-- Antwort-Bereich -->
            <div style="padding:12px 16px;border-top:1px solid var(--border);flex-shrink:0;">
                <textarea class="form-textarea" id="reply-text" placeholder="Antwort schreiben..." style="min-height:60px;resize:none;width:100%;margin-bottom:8px;"></textarea>
                <div class="flex justify-between items-center">
                    <div class="flex gap-2 items-center">
                        <button class="btn btn-secondary btn-sm" id="voice-btn" title="Sprachnachricht">🎤 Sprache</button>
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
            </div>
        </div>`;

        // Scroll to bottom
        const msgArea = document.getElementById('msg-area');
        if (msgArea) msgArea.scrollTop = msgArea.scrollHeight;

        // === Save Meta ===
        document.getElementById('save-meta-btn')?.addEventListener('click', async () => {
            const payload = {
                status: document.getElementById('td-status').value,
                priority: document.getElementById('td-priority').value,
                assigned_to: document.getElementById('td-assigned').value,
            };
            const r = await API.patch(`/superadmin/support/tickets/${ticketId}`, payload);
            if (r) {
                if (selectedTicket) Object.assign(selectedTicket, payload);
                Toast.success('Ticket aktualisiert!');
                renderTicketList();
            }
        });

        // === Voice Recording ===
        document.getElementById('voice-btn')?.addEventListener('click', async () => {
            if (isRecording) {
                mediaRecorder?.stop();
                isRecording = false;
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
                } catch (err) {
                    Toast.error('Mikrofon-Zugriff verweigert.');
                }
            }
        });

        document.getElementById('voice-del')?.addEventListener('click', () => {
            document.getElementById('voice-prev').style.display = 'none';
            window.__voiceBlob = null;
        });

        // === Send Reply — korrekter Endpoint: /messages ===
        document.getElementById('send-btn')?.addEventListener('click', async () => {
            const text = document.getElementById('reply-text')?.value?.trim();
            const hasVoice = !!window.__voiceBlob;
            const isInternal = document.getElementById('is-internal')?.checked || false;

            if (!text && !hasVoice) { Toast.error('Bitte Nachricht eingeben oder Sprache aufnehmen.'); return; }

            const btn = document.getElementById('send-btn');
            btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>';

            const payload = {
                message: text || '[Sprachnachricht]',
                media_type: hasVoice ? 'voice' : 'text',
                is_internal: isInternal,
            };

            // Voice als media_url senden (base64)
            if (hasVoice) {
                const reader = new FileReader();
                payload.media_url = await new Promise(resolve => {
                    reader.onloadend = () => resolve(reader.result);
                    reader.readAsDataURL(window.__voiceBlob);
                });
            }

            const res = await API.post(`/superadmin/support/tickets/${ticketId}/messages`, payload);
            if (res) {
                Toast.success('Nachricht gesendet!');
                document.getElementById('reply-text').value = '';
                document.getElementById('voice-prev').style.display = 'none';
                window.__voiceBlob = null;
                // Reload detail
                loadTicketDetail(ticketId);
                // Update list status
                if (selectedTicket?.status === 'open') {
                    selectedTicket.status = 'in_progress';
                    renderTicketList();
                }
            }
            btn.disabled = false; btn.innerHTML = `${icon('send')} Senden`;
        });
    }

    // === Filter Events ===
    document.getElementById('ticket-tabs')?.addEventListener('click', (e) => {
        if (!e.target.classList.contains('tab')) return;
        document.querySelectorAll('#ticket-tabs .tab').forEach(t => t.classList.remove('active'));
        e.target.classList.add('active');
        currentFilter = e.target.dataset.filter;
        renderTicketList();
    });

    document.getElementById('ticket-priority-filter')?.addEventListener('change', (e) => {
        currentPriority = e.target.value;
        renderTicketList();
    });

    document.getElementById('ticket-search')?.addEventListener('input', (e) => {
        searchQuery = e.target.value.toLowerCase();
        renderTicketList();
    });

    // === Neues Ticket ===
    document.getElementById('new-ticket-btn')?.addEventListener('click', () => {
        const modal = document.createElement('div');
        modal.className = 'modal-overlay';
        modal.innerHTML = `
        <div class="modal">
            <div class="modal-header"><h3>${icon('headset')} Neues Support-Ticket</h3><button class="btn btn-ghost btn-sm" id="close-tm">✕</button></div>
            <div class="modal-body">
                <div class="form-group"><label class="form-label">Betreff *</label><input class="form-input" id="nt-subj" placeholder="Kurze Problembeschreibung"></div>
                <div class="form-group"><label class="form-label">Nachricht *</label><textarea class="form-textarea" id="nt-msg" placeholder="Detaillierte Beschreibung..." style="min-height:100px;"></textarea></div>
                <div class="form-row">
                    <div class="form-group"><label class="form-label">Kategorie</label>
                        <select class="form-select" id="nt-cat"><option value="general">Allgemein</option><option value="technical">Technisch</option><option value="billing">Abrechnung</option><option value="content">Inhalt</option><option value="account">Account</option></select></div>
                    <div class="form-group"><label class="form-label">Prioritaet</label>
                        <select class="form-select" id="nt-pri"><option value="normal">🟡 Normal</option><option value="low">🟢 Niedrig</option><option value="high">🟠 Hoch</option><option value="urgent">🔴 Dringend</option></select></div>
                </div>
            </div>
            <div class="modal-footer"><button class="btn btn-secondary" id="cancel-tm">Abbrechen</button><button class="btn btn-primary" id="submit-tm">Ticket erstellen</button></div>
        </div>`;
        document.body.appendChild(modal);
        const close = () => document.body.removeChild(modal);
        document.getElementById('close-tm').addEventListener('click', close);
        document.getElementById('cancel-tm').addEventListener('click', close);
        modal.addEventListener('click', (e) => { if (e.target === modal) close(); });
        document.getElementById('submit-tm').addEventListener('click', async () => {
            const subj = document.getElementById('nt-subj').value.trim();
            const msg = document.getElementById('nt-msg').value.trim();
            if (!subj || !msg) { Toast.error('Betreff und Nachricht erforderlich.'); return; }
            const btn = document.getElementById('submit-tm');
            btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>';
            const res = await API.post('/superadmin/support/tickets', {
                subject: subj, message: msg,
                category: document.getElementById('nt-cat').value,
                priority: document.getElementById('nt-pri').value,
            });
            if (res) { Toast.success('Ticket erstellt!'); close(); Router.navigate('/superadmin/support'); }
            else { btn.disabled = false; btn.textContent = 'Ticket erstellen'; }
        });
    });

    renderTicketList();
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: SYSTEM-EINSTELLUNGEN — unchanged
// ═══════════════════════════════════════════════════
async function PageSASettings(_, el) {
    Layout.setTitle('System');
    el.innerHTML = '<h1 class="page-title">⚙️ System-Einstellungen</h1><div id="sa-settings"><div class="skeleton" style="height:400px"></div></div>';
    const data = await API.get('/superadmin/settings'); const area = document.getElementById('sa-settings'); const s = data?.settings || {};
    area.innerHTML = `<div class="grid-2 mb-4"><div class="card"><div class="card-header"><h3>Plattform</h3></div><div class="card-body">
        <div class="form-group"><label class="form-label">Plattform-Name</label><input class="form-input" id="ss-name" value="${H.esc(s.platform_name||'glulando')}"></div>
        <div class="form-group"><label class="form-label">Support-E-Mail</label><input class="form-input" type="email" id="ss-email" value="${H.esc(s.support_email||'')}"></div>
        <div class="form-group"><label class="form-label">Maintenance Mode</label><label style="display:flex;align-items:center;gap:8px;"><input type="checkbox" id="ss-maint" ${s.maintenance_mode==='true'?'checked':''}> Aktiv</label></div>
        <button class="btn btn-primary" id="save-sa-settings">Speichern</button></div></div>
        <div class="card"><div class="card-header"><h3>Credit-Preise</h3></div><div class="card-body">
        <div class="form-group"><label class="form-label">Preis pro Credit (EUR)</label><input class="form-input" type="number" step="0.01" id="ss-credit-price" value="${s.credit_price_eur??'0.09'}"></div>
        <div class="form-group"><label class="form-label">Gratis-Credits bei Registrierung</label><input class="form-input" type="number" id="ss-free-credits" value="${s.signup_credits??s.free_credits_on_signup??'10'}"></div>
        <button class="btn btn-primary" id="save-credit-prices">Preise speichern</button></div></div></div>`;
    document.getElementById('save-sa-settings')?.addEventListener('click',async()=>{await API.patch('/superadmin/settings',{platform_name:document.getElementById('ss-name').value,support_email:document.getElementById('ss-email').value,maintenance_mode:document.getElementById('ss-maint').checked?'true':'false'});Toast.success('Gespeichert!');});
    document.getElementById('save-credit-prices')?.addEventListener('click',async()=>{await API.patch('/superadmin/settings',{credit_price_eur:document.getElementById('ss-credit-price').value,signup_credits:document.getElementById('ss-free-credits').value});Toast.success('Preise gespeichert!');});
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: AUDIT-LOG — unchanged
// ═══════════════════════════════════════════════════
async function PageSAAudit(_, el) {
    Layout.setTitle('Audit-Log');
    el.innerHTML = '<h1 class="page-title">📋 Audit-Log</h1><div id="sa-audit"><div class="skeleton" style="height:400px"></div></div>';
    let page = 1;
    async function loadAudit() {
        const data = await API.get(`/superadmin/audit-log?page=${page}&limit=50`); const area = document.getElementById('sa-audit'); const logs = data?.logs || []; const pagination = data?.pagination || {};
        area.innerHTML = `<div class="flex justify-between items-center mb-4"><span class="text-sm text-muted">Seite ${page} | ${pagination.total??logs.length} Eintraege</span><div class="flex gap-2"><button class="btn btn-secondary btn-sm" id="audit-prev" ${page<=1?'disabled':''}>←</button><button class="btn btn-secondary btn-sm" id="audit-next" ${logs.length<50?'disabled':''}>→</button></div></div>
        <div class="card"><div class="table-wrap"><table><thead><tr><th>Datum</th><th>Admin</th><th>Aktion</th><th>Entity</th><th>Details</th></tr></thead><tbody>${logs.map(e=>`<tr><td class="text-sm">${e.created_at?new Date(e.created_at).toLocaleString('de-DE'):'-'}</td><td class="text-sm">${H.esc(e.admin_email||e.admin_name||'System')}</td><td><span class="badge badge-neutral">${H.esc(e.action||'')}</span></td><td class="text-sm">${H.esc(e.entity_type||'')} ${e.entity_id?'#'+e.entity_id:''}</td><td class="text-sm text-muted">${H.truncate(typeof e.new_value==='string'?e.new_value:JSON.stringify(e.new_value||''),60)}</td></tr>`).join('')||'<tr><td colspan="5" class="text-muted" style="text-align:center;padding:32px;">Keine Eintraege</td></tr>'}</tbody></table></div></div>`;
        document.getElementById('audit-prev')?.addEventListener('click',()=>{page=Math.max(1,page-1);loadAudit();});
        document.getElementById('audit-next')?.addEventListener('click',()=>{page++;loadAudit();});
    }
    loadAudit();
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: AFFILIATES — unchanged
// ═══════════════════════════════════════════════════
async function PageSAAffiliates(_, el) {
    Layout.setTitle('Affiliates');
    el.innerHTML = '<h1 class="page-title">🤝 Affiliate-Verwaltung</h1><div id="sa-affiliates"><div class="skeleton" style="height:400px"></div></div>';
    const [data, topData] = await Promise.all([API.get('/superadmin/affiliates'), API.get('/superadmin/affiliates/top')]);
    const area = document.getElementById('sa-affiliates'); const affiliates = data?.affiliates || []; const top = topData?.top || topData?.affiliates || [];
    const totalClicks = affiliates.reduce((s,a)=>s+(a.total_clicks||0),0); const totalConversions = affiliates.reduce((s,a)=>s+(a.total_conversions||0),0); const totalEarnings = affiliates.reduce((s,a)=>s+(a.total_earnings||0),0);
    area.innerHTML = `<div class="kpi-grid mb-4"><div class="card kpi-card"><div class="kpi-label">Affiliates</div><div class="kpi-value">${affiliates.length}</div></div><div class="card kpi-card"><div class="kpi-label">Clicks</div><div class="kpi-value">${totalClicks}</div></div><div class="card kpi-card"><div class="kpi-label">Conversions</div><div class="kpi-value">${totalConversions}</div></div><div class="card kpi-card"><div class="kpi-label">Auszahlungen</div><div class="kpi-value">${H.formatEur(totalEarnings)}</div></div></div>
    <div class="card"><div class="table-wrap"><table><thead><tr><th>Name</th><th>E-Mail</th><th>Code</th><th>Clicks</th><th>Conversions</th><th>Verdienst</th><th>Status</th></tr></thead><tbody>${affiliates.map(a=>`<tr><td class="font-semibold">${H.esc(a.name||'')}</td><td class="text-sm">${H.esc(a.email||'')}</td><td><code style="font-size:12px;background:var(--bg-secondary);padding:2px 6px;border-radius:4px;">${H.esc(a.affiliate_code||a.code||'')}</code></td><td class="text-sm">${a.total_clicks||0}</td><td class="text-sm">${a.total_conversions||0}</td><td class="text-sm font-semibold">${H.formatEur(a.total_earnings||0)}</td><td><span class="badge badge-${a.status==='active'?'success':'danger'}">${a.status||'-'}</span></td></tr>`).join('')||'<tr><td colspan="7" class="text-muted" style="text-align:center;padding:32px;">Keine Affiliates</td></tr>'}</tbody></table></div></div>`;
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: DOMAINS — unchanged
// ═══════════════════════════════════════════════════
async function PageSADomains(_, el) {
    Layout.setTitle('Domains');
    el.innerHTML = '<h1 class="page-title">🌍 Custom Domains</h1><div id="sa-domains"><div class="skeleton" style="height:400px"></div></div>';
    const data = await API.get('/superadmin/domains'); const area = document.getElementById('sa-domains'); const domains = data?.domains || [];
    area.innerHTML = `<div class="card"><div class="table-wrap"><table><thead><tr><th>Domain</th><th>WebApp</th><th>DNS</th><th>SSL</th><th>Tenant</th><th>Aktion</th></tr></thead><tbody>${domains.map(d=>`<tr><td class="font-semibold">${H.esc(d.domain||'')}</td><td class="text-sm">${H.esc(d.webapp_name||'')}</td><td><span class="badge badge-${d.dns_verified?'success':'warning'}">${d.dns_verified?'✓':'⏳'}</span></td><td><span class="badge badge-${d.ssl_status==='active'?'success':d.ssl_status==='failed'?'danger':'info'}">${d.ssl_status||'—'}</span></td><td class="text-sm text-muted">${H.esc(d.tenant_name||'')}</td><td><button class="btn btn-secondary btn-sm retry-ssl" data-id="${d.id}" ${d.ssl_status==='active'?'disabled':''}>🔄</button></td></tr>`).join('')||'<tr><td colspan="6" class="text-muted" style="text-align:center;padding:32px;">Keine Domains</td></tr>'}</tbody></table></div></div>`;
    el.querySelectorAll('.retry-ssl').forEach(b=>{b.addEventListener('click',async()=>{b.disabled=true;await API.post(`/superadmin/domains/${b.dataset.id}/retry-ssl`);Toast.success('SSL-Retry!');setTimeout(()=>Router.navigate('/superadmin/domains'),2000);});});
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: DSGVO — unchanged
// ═══════════════════════════════════════════════════
async function PageSACompliance(_, el) {
    Layout.setTitle('DSGVO');
    el.innerHTML = '<h1 class="page-title">🛡️ DSGVO & Datenschutz</h1><div id="sa-compliance"><div class="skeleton" style="height:400px"></div></div>';
    const [deletions, consentStats] = await Promise.all([API.get('/superadmin/compliance/deletions'), API.get('/superadmin/compliance/consent-stats')]);
    const area = document.getElementById('sa-compliance'); const requests = deletions?.requests || deletions?.deletions || []; const stats = consentStats?.stats || consentStats || {};
    area.innerHTML = `<div class="kpi-grid mb-4"><div class="card kpi-card"><div class="kpi-label">Loeschanfragen</div><div class="kpi-value">${requests.length}</div></div><div class="card kpi-card"><div class="kpi-label">TOS</div><div class="kpi-value">${stats.tos_accepted??0}</div></div><div class="card kpi-card"><div class="kpi-label">Datenschutz</div><div class="kpi-value">${stats.privacy_accepted??0}</div></div><div class="card kpi-card"><div class="kpi-label">Marketing</div><div class="kpi-value">${stats.marketing_optin??0}</div></div></div>
    <div class="card"><div class="table-wrap"><table><thead><tr><th>User</th><th>E-Mail</th><th>Tenant</th><th>Datum</th><th>Status</th><th>Aktion</th></tr></thead><tbody>${requests.map(r=>`<tr><td class="font-semibold">${H.esc(r.user_name||r.name||'')}</td><td class="text-sm">${H.esc(r.email||'')}</td><td class="text-sm text-muted">${H.esc(r.tenant_name||'')}</td><td class="text-sm">${r.created_at?new Date(r.created_at).toLocaleDateString('de-DE'):'-'}</td><td><span class="badge badge-${r.status==='pending'?'warning':r.status==='completed'?'success':'neutral'}">${r.status||'-'}</span></td><td>${r.status==='pending'?`<button class="btn btn-success btn-sm approve-del" data-id="${r.id}">✓</button>`:'-'}</td></tr>`).join('')||'<tr><td colspan="6" class="text-muted" style="text-align:center;padding:32px;">Keine Anfragen</td></tr>'}</tbody></table></div></div>`;
    el.querySelectorAll('.approve-del').forEach(b=>{b.addEventListener('click',async()=>{if(!confirm('Unwiderruflich loeschen?'))return;await API.patch(`/superadmin/compliance/deletions/${b.dataset.id}`,{status:'completed'});Toast.success('Geloescht.');Router.navigate('/superadmin/compliance');});});
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: LAUNCH-CHECK — unchanged
// ═══════════════════════════════════════════════════
async function PageSALaunch(_, el) {
    Layout.setTitle('Launch-Check');
    el.innerHTML = '<h1 class="page-title">🚀 Launch-Readiness</h1><div id="sa-launch"><div class="skeleton" style="height:400px"></div></div>';
    const [checklist, readiness] = await Promise.all([API.get('/superadmin/launch/checklist'), API.get('/superadmin/launch/readiness')]);
    const area = document.getElementById('sa-launch'); const items = checklist?.items || checklist?.checklist || [];
    const score = readiness?.score ?? readiness?.readiness_score ?? null;
    const defaultChecklist = [{category:'Infrastruktur',label:'Server laeuft'},{category:'Infrastruktur',label:'SSL aktiv'},{category:'Payment',label:'Stripe-Keys'},{category:'Payment',label:'Webhook'},{category:'Content',label:'Credit-Pakete'},{category:'Content',label:'Legal Pages'},{category:'Sicherheit',label:'APP_DEBUG=false'},{category:'Sicherheit',label:'SuperAdmin'}];
    const checkItems = items.length ? items : defaultChecklist;
    const passedItems = checkItems.filter(i => i.passed || i.status === 'ok' || i.status === true);
    const displayScore = score !== null ? score : Math.round((passedItems.length / checkItems.length) * 100);
    const scoreColor = displayScore >= 90 ? '#22C55E' : displayScore >= 70 ? '#F59E0B' : '#EF4444';
    const categories = {}; checkItems.forEach(item => { const cat = item.category || 'Allgemein'; if (!categories[cat]) categories[cat] = []; categories[cat].push(item); });
    area.innerHTML = `<div class="kpi-grid mb-4"><div class="card kpi-card" style="text-align:center;"><div class="kpi-label">Score</div><div class="kpi-value" style="font-size:48px;color:${scoreColor};">${displayScore}%</div><div class="text-sm text-muted">${passedItems.length}/${checkItems.length}</div></div><div class="card kpi-card"><div class="kpi-label">Status</div><div class="kpi-value" style="font-size:24px;">${displayScore>=90?'✅ Ready':'🚧 In Arbeit'}</div></div></div>
    ${Object.entries(categories).map(([cat,ci])=>`<div class="card mb-4"><div class="card-header"><h3>${cat}</h3></div><div class="card-body" style="padding:0;">${ci.map(i=>{const p=i.passed||i.status==='ok'||i.status===true;return `<div class="flex items-center gap-3" style="padding:12px 16px;border-bottom:1px solid var(--border);"><span style="font-size:18px;">${p?'✅':'❌'}</span><span class="text-sm" style="flex:1;">${H.esc(i.label||i.name||'')}</span></div>`;}).join('')}</div></div>`).join('')}
    <div class="card" style="text-align:center;padding:32px;"><button class="btn btn-secondary" onclick="Router.navigate('/superadmin/launch');">🔄 Pruefen</button> ${displayScore>=90?`<button class="btn btn-primary btn-lg" id="go-live-btn" style="margin-left:12px;">🚀 Go Live!</button>`:''}</div>`;
    document.getElementById('go-live-btn')?.addEventListener('click',async()=>{if(!confirm('Live schalten?'))return;await API.patch('/superadmin/settings',{maintenance_mode:'false'});Toast.success('🎉 LIVE!');});
}

// ═══════════════════════════════════════════════════
// REGISTER ALL SUPERADMIN ROUTES
// ═══════════════════════════════════════════════════
Router.add('/superadmin', PageSADashboard, { auth: true, superadmin: true });
Router.add('/superadmin/tenants', PageSATenants, { auth: true, superadmin: true });
Router.add('/superadmin/webapps', PageSAWebApps, { auth: true, superadmin: true });
Router.add('/superadmin/contracts', PageSAContracts, { auth: true, superadmin: true });
Router.add('/superadmin/credits', PageSACredits, { auth: true, superadmin: true });
Router.add('/superadmin/revenue', PageSARevenue, { auth: true, superadmin: true });
Router.add('/superadmin/support', PageSASupport, { auth: true, superadmin: true });
Router.add('/superadmin/settings', PageSASettings, { auth: true, superadmin: true });
Router.add('/superadmin/audit', PageSAAudit, { auth: true, superadmin: true });
Router.add('/superadmin/affiliates', PageSAAffiliates, { auth: true, superadmin: true });
Router.add('/superadmin/domains', PageSADomains, { auth: true, superadmin: true });
Router.add('/superadmin/compliance', PageSACompliance, { auth: true, superadmin: true });
Router.add('/superadmin/launch', PageSALaunch, { auth: true, superadmin: true });
