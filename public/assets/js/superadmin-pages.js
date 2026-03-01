/**
 * glulando SPA — SuperAdmin Pages v2.2
 * UPDATE 01.03.2026 #8:
 * - PageSASupport: Modernes Support-Center mit Spracheingabe, Ticket-Zuordnung
 * - Version bump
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
// SUPERADMIN: KUNDEN (TENANTS)
// ═══════════════════════════════════════════════════
async function PageSATenants(_, el) {
    Layout.setTitle('Kunden');
    el.innerHTML = '<h1 class="page-title">👥 Kunden-Verwaltung</h1><div id="sa-tenants"><div class="skeleton" style="height:400px"></div></div>';

    const data = await API.get('/superadmin/tenants');
    const area = document.getElementById('sa-tenants');
    const tenants = data?.tenants || [];

    const memberBadge = (count) => {
        const n = count ?? 0;
        if (n >= 500) return `<span class="badge badge-danger" title="Upgrade erforderlich!">🔴 ${n} — Upgrade!</span>`;
        if (n >= 400) return `<span class="badge badge-warning" title="Bald Upgrade noetig">⚠️ ${n} / 500</span>`;
        return `<span class="text-sm">${n} <span class="text-muted">/ 500</span></span>`;
    };
    const contractBadge = (t) => {
        if (t.contract_signed_at) return `<span class="badge badge-success">✓ Signed</span>`;
        if (t.tos_accepted_at) return `<span class="badge badge-warning">AVV offen</span>`;
        return `<span class="badge badge-danger">Fehlt</span>`;
    };
    const rowClass = (count) => {
        const n = count ?? 0;
        if (n >= 500) return 'upgrade-limit';
        if (n >= 400) return 'upgrade-warn';
        return '';
    };

    area.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <div class="flex gap-2 items-center">
            <input class="form-input" id="tenant-search" placeholder="Suche Name, E-Mail, Subdomain…" style="max-width:280px;">
            <select class="form-select" id="tenant-filter-plan" style="max-width:160px;">
                <option value="">Alle Plaene</option><option value="starter">Starter</option><option value="professional">Professional</option><option value="enterprise">Enterprise</option>
            </select>
            <select class="form-select" id="tenant-filter-status" style="max-width:140px;">
                <option value="">Alle Status</option><option value="active">Aktiv</option><option value="suspended">Gesperrt</option>
            </select>
        </div>
        <div class="flex items-center gap-3">
            <span class="text-sm text-muted">${tenants.length} Kunden</span>
            <button class="btn btn-primary btn-sm" id="add-tenant-btn">+ Kunden anlegen</button>
        </div>
    </div>
    <div class="card mb-4" style="padding:12px 16px;background:#EFF6FF;border-color:#BFDBFE;">
        <div class="text-sm" style="color:#1E40AF;"><strong>Upgrade-Grenzen:</strong> Ab <strong>400</strong> ⚠️ Vorwarnung — ab <strong>500</strong> 🔴 Upgrade erforderlich.</div>
    </div>
    <div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Kunde</th><th>Subdomain</th><th>Plan</th><th>Status</th><th>WebApps</th><th>Mitglieder</th><th>Vertrag</th><th>Letzter Login</th><th>Credits</th><th>Registriert</th><th>Aktionen</th></tr></thead>
        <tbody id="tenant-tbody">
            ${tenants.map(t => `
                <tr class="${rowClass(t.member_count)}" data-search="${((t.name||'')+(t.subdomain||'')+(t.email||'')).toLowerCase()}" data-plan="${t.plan||''}" data-status="${t.status||''}">
                    <td><div class="font-semibold">${H.esc(t.first_name||t.name||'')} ${H.esc(t.last_name||'')}</div><div class="text-sm text-muted">${H.esc(t.email||'')}</div></td>
                    <td>${t.subdomain ? `<a href="https://${H.esc(t.subdomain)}.glulando.de" target="_blank" class="badge badge-info" style="text-decoration:none;">${H.esc(t.subdomain)}.glulando.de ↗</a>` : '<span class="text-muted text-sm">—</span>'}</td>
                    <td><span class="badge badge-${t.plan==='enterprise'?'warning':t.plan==='professional'?'info':'neutral'}">${t.plan||'starter'}</span></td>
                    <td><span class="badge badge-${t.status==='active'?'success':'danger'}">${t.status==='active'?'Aktiv':'Gesperrt'}</span></td>
                    <td class="text-sm" style="text-align:center;">${t.webapp_count??t.webapps_count??'—'}</td>
                    <td>${memberBadge(t.member_count)}</td>
                    <td>${contractBadge(t)}</td>
                    <td class="text-sm text-muted">${t.last_login_at?H.ago(t.last_login_at):'—'}</td>
                    <td class="text-sm">${t.total_credits??0}</td>
                    <td class="text-sm text-muted">${t.created_at?new Date(t.created_at).toLocaleDateString('de-DE'):'—'}</td>
                    <td><div class="flex gap-2">
                        <button class="btn btn-ghost btn-sm impersonate-btn" data-id="${t.id}" title="Als Kunde einloggen">👤</button>
                        <button class="btn btn-ghost btn-sm toggle-btn" data-id="${t.id}" data-status="${t.status}" title="${t.status==='active'?'Sperren':'Aktivieren'}">${t.status==='active'?'🔒':'🔓'}</button>
                    </div></td>
                </tr>
            `).join('')||'<tr><td colspan="11" class="text-muted" style="text-align:center;padding:32px;">Keine Kunden</td></tr>'}
        </tbody>
    </table></div></div>`;

    function applyFilter() {
        const q = document.getElementById('tenant-search').value.toLowerCase();
        const plan = document.getElementById('tenant-filter-plan').value;
        const status = document.getElementById('tenant-filter-status').value;
        document.querySelectorAll('#tenant-tbody tr').forEach(row => {
            const matchQ = !q || (row.dataset.search||'').includes(q);
            const matchPlan = !plan || row.dataset.plan === plan;
            const matchStatus = !status || row.dataset.status === status;
            row.style.display = matchQ && matchPlan && matchStatus ? '' : 'none';
        });
    }
    document.getElementById('tenant-search')?.addEventListener('input', applyFilter);
    document.getElementById('tenant-filter-plan')?.addEventListener('change', applyFilter);
    document.getElementById('tenant-filter-status')?.addEventListener('change', applyFilter);

    el.querySelectorAll('.impersonate-btn').forEach(b => {
        b.addEventListener('click', async () => {
            if (!confirm('Als dieser Kunde einloggen?')) return;
            const res = await API.post(`/superadmin/tenants/${b.dataset.id}/impersonate`);
            if (res?.token) { localStorage.setItem('gl_sa_backup', State.token); State.token = res.token; localStorage.setItem('gl_token', res.token); Toast.success('Impersonierung aktiv!'); Router.navigate('/admin'); }
        });
    });
    el.querySelectorAll('.toggle-btn').forEach(b => {
        b.addEventListener('click', async () => {
            const newStatus = b.dataset.status === 'active' ? 'suspended' : 'active';
            if (!confirm(`Kunde wirklich ${newStatus === 'active' ? 'aktivieren' : 'sperren'}?`)) return;
            const res = await API.patch(`/superadmin/tenants/${b.dataset.id}`, { status: newStatus });
            if (res) { Toast.success('Status geaendert!'); Router.navigate('/superadmin/tenants'); }
        });
    });

    document.getElementById('add-tenant-btn')?.addEventListener('click', () => {
        const modal = document.createElement('div');
        modal.className = 'modal-overlay';
        modal.innerHTML = `
        <div class="modal">
            <div class="modal-header"><h3>Kunden anlegen</h3><button class="btn btn-ghost btn-sm" id="close-modal">✕</button></div>
            <div class="modal-body">
                <div class="form-row">
                    <div class="form-group"><label class="form-label">Vorname *</label><input class="form-input" id="nt-firstname" placeholder="Max" required></div>
                    <div class="form-group"><label class="form-label">Nachname *</label><input class="form-input" id="nt-lastname" placeholder="Mustermann"></div>
                </div>
                <div class="form-group"><label class="form-label">E-Mail *</label><input class="form-input" type="email" id="nt-email" placeholder="max@beispiel.de" required></div>
                <div class="form-group"><label class="form-label">Subdomain * <span class="text-muted" style="font-weight:400;"> → [subdomain].glulando.de</span></label>
                    <input class="form-input" id="nt-subdomain" placeholder="max-mustermann" required>
                    <div class="form-hint">Nur Kleinbuchstaben, Zahlen und Bindestriche.</div></div>
                <div class="form-row">
                    <div class="form-group"><label class="form-label">Plan</label><select class="form-select" id="nt-plan"><option value="starter">Starter</option><option value="professional">Professional</option><option value="enterprise">Enterprise</option></select></div>
                    <div class="form-group"><label class="form-label">Abrechnung</label><select class="form-select" id="nt-billing"><option value="lifetime">Lifetime-Deal</option><option value="monthly">Monatlich</option></select></div>
                </div>
                <div class="form-group"><label class="form-label">Passwort <span class="text-muted" style="font-weight:400;">(leer = auto)</span></label><input class="form-input" type="password" id="nt-password" placeholder="Mind. 8 Zeichen"></div>
                <div class="form-group" style="background:#F0FDF4;padding:12px;border-radius:8px;border:1px solid #BBF7D0;">
                    <label style="display:flex;align-items:center;gap:8px;cursor:pointer;font-size:14px;"><input type="checkbox" id="nt-send-email" checked> Willkommens-E-Mail senden</label>
                </div>
            </div>
            <div class="modal-footer"><button class="btn btn-secondary" id="cancel-modal">Abbrechen</button><button class="btn btn-primary" id="submit-new-tenant">Kunden anlegen</button></div>
        </div>`;
        document.body.appendChild(modal);
        document.getElementById('nt-email').addEventListener('blur', () => {
            const email = document.getElementById('nt-email').value;
            const subInput = document.getElementById('nt-subdomain');
            if (email && !subInput.value) subInput.value = email.split('@')[0].toLowerCase().replace(/[^a-z0-9]/g,'-').replace(/-+/g,'-').replace(/^-|-$/g,'');
        });
        const closeModal = () => document.body.removeChild(modal);
        document.getElementById('close-modal').addEventListener('click', closeModal);
        document.getElementById('cancel-modal').addEventListener('click', closeModal);
        modal.addEventListener('click', (e) => { if (e.target === modal) closeModal(); });
        document.getElementById('submit-new-tenant').addEventListener('click', async () => {
            const firstName = document.getElementById('nt-firstname').value.trim();
            const lastName = document.getElementById('nt-lastname').value.trim();
            const email = document.getElementById('nt-email').value.trim();
            const subdomain = document.getElementById('nt-subdomain').value.trim().toLowerCase();
            if (!firstName || !email || !subdomain) { Toast.error('Bitte Vorname, E-Mail und Subdomain ausfuellen.'); return; }
            if (!/^[a-z0-9][a-z0-9-]*[a-z0-9]$/.test(subdomain)) { Toast.error('Subdomain ungueltig.'); return; }
            const btn = document.getElementById('submit-new-tenant');
            btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> Wird angelegt…';
            const payload = { first_name: firstName, last_name: lastName, email, subdomain, plan: document.getElementById('nt-plan').value, billing_type: document.getElementById('nt-billing').value, send_welcome_email: document.getElementById('nt-send-email').checked };
            const pw = document.getElementById('nt-password').value;
            if (pw) payload.password = pw;
            const res = await API.post('/superadmin/tenants', payload);
            if (res) { Toast.success(`Kunde ${firstName} ${lastName} angelegt!`); closeModal(); Router.navigate('/superadmin/tenants'); }
            else { btn.disabled = false; btn.textContent = 'Kunden anlegen'; }
        });
    });
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: WEBAPPS
// ═══════════════════════════════════════════════════
async function PageSAWebApps(_, el) {
    Layout.setTitle('WebApps');
    el.innerHTML = '<h1 class="page-title">🌐 WebApp-Verwaltung</h1><div id="sa-webapps"><div class="skeleton" style="height:400px"></div></div>';
    const data = await API.get('/superadmin/webapps');
    const area = document.getElementById('sa-webapps');
    const webapps = data?.webapps || [];
    area.innerHTML = `
    <div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Name</th><th>Tenant</th><th>Subdomain</th><th>Status</th><th>Members</th><th>Credits</th><th>Features</th></tr></thead>
        <tbody>
            ${webapps.map(w => `<tr>
                <td class="font-semibold">${H.esc(w.name||'')}</td>
                <td class="text-sm">${H.esc(w.tenant_name||'')}</td>
                <td>${w.subdomain||w.slug ? `<a href="https://${H.esc(w.subdomain||w.slug)}.glulando.de" target="_blank" class="badge badge-info" style="text-decoration:none;">${H.esc(w.subdomain||w.slug)} ↗</a>` : '—'}</td>
                <td><span class="badge badge-${w.status==='active'?'success':'danger'}">${w.status}</span></td>
                <td class="text-sm">${w.member_count??0}</td>
                <td class="text-sm">${w.credit_balance??0}</td>
                <td class="text-sm">${w.feature_count??0}</td>
            </tr>`).join('')||'<tr><td colspan="7" class="text-muted" style="text-align:center;padding:32px;">Keine WebApps</td></tr>'}
        </tbody>
    </table></div></div>`;
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: VERTRAEGE
// ═══════════════════════════════════════════════════
async function PageSAContracts(_, el) {
    Layout.setTitle('Vertraege');
    el.innerHTML = '<h1 class="page-title">📄 Vertraege & Compliance</h1><div id="sa-contracts"><div class="skeleton" style="height:400px"></div></div>';
    const data = await API.get('/superadmin/contracts');
    const area = document.getElementById('sa-contracts');
    const contracts = data?.contracts || [];
    const unsigned = data?.unsigned_tenants || [];
    area.innerHTML = `
    <div class="kpi-grid mb-4">
        <div class="card kpi-card"><div class="kpi-label">Vertraege</div><div class="kpi-value">${contracts.length}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Ohne Vertrag</div><div class="kpi-value" style="color:#EF4444;">${unsigned.length}</div></div>
    </div>
    ${unsigned.length ? `<div class="card mb-4" style="border-left:4px solid #F59E0B;"><div class="card-header"><h3>⚠️ Kunden ohne Vertrag</h3></div><div class="card-body">${unsigned.map(u => `<div class="flex justify-between items-center mb-2"><span>${H.esc(u.name)} — ${H.esc(u.owner_email||'')}</span><span class="badge badge-warning">${u.status}</span></div>`).join('')}</div></div>` : ''}
    <div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Kunde</th><th>Typ</th><th>Status</th><th>Unterschrieben von</th><th>Erstellt</th></tr></thead>
        <tbody>
            ${contracts.map(c => `<tr><td class="font-semibold">${H.esc(c.tenant_name||'')}</td><td><span class="badge badge-neutral">${c.type||'-'}</span></td><td><span class="badge badge-${c.signed_at?'success':'warning'}">${c.signed_at?'Unterschrieben':'Offen'}</span></td><td class="text-sm">${H.esc(c.first_name||c.signed_by_email||'-')}</td><td class="text-sm text-muted">${c.created_at?new Date(c.created_at).toLocaleDateString('de-DE'):'-'}</td></tr>`).join('')||'<tr><td colspan="5" class="text-muted" style="text-align:center;padding:32px;">Keine Vertraege</td></tr>'}
        </tbody>
    </table></div></div>`;
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: CREDITS
// ═══════════════════════════════════════════════════
async function PageSACredits(_, el) {
    Layout.setTitle('Credits');
    el.innerHTML = '<h1 class="page-title">💰 Credit-Verwaltung</h1><div id="sa-credits"><div class="skeleton" style="height:400px"></div></div>';
    const data = await API.get('/superadmin/credits');
    const area = document.getElementById('sa-credits');
    const stats = data?.stats || {};
    const credits = data?.credits || [];
    area.innerHTML = `
    <div class="kpi-grid mb-4">
        <div class="card kpi-card"><div class="kpi-label">Credits gesamt</div><div class="kpi-value">${stats.total_balance??0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">WebApps</div><div class="kpi-value">${stats.total_webapps??0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Unter 50</div><div class="kpi-value" style="color:#F59E0B;">${stats.low_count??0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Leer (0)</div><div class="kpi-value" style="color:#EF4444;">${stats.zero_count??0}</div></div>
    </div>
    <div class="card"><div class="table-wrap"><table>
        <thead><tr><th>WebApp</th><th>Tenant</th><th>Balance</th><th>Verbrauch (30d)</th><th>Gekauft (30d)</th><th>Aktion</th></tr></thead>
        <tbody>
            ${credits.map(w => `<tr><td class="font-semibold">${H.esc(w.webapp_name||w.slug||'')}</td><td class="text-sm">${H.esc(w.tenant_name||'')}</td><td><span class="badge badge-${(w.balance??0)>100?'success':(w.balance??0)>0?'warning':'danger'}">${w.balance??0}</span></td><td class="text-muted">${w.usage_30d??0}</td><td class="text-muted">${w.purchased_30d??0}</td><td><button class="btn btn-ghost btn-sm adjust-credits" data-id="${w.webapp_id}">+/-</button></td></tr>`).join('')||'<tr><td colspan="6" class="text-muted" style="text-align:center;padding:32px;">Keine Daten</td></tr>'}
        </tbody>
    </table></div></div>`;
    el.querySelectorAll('.adjust-credits').forEach(b => {
        b.addEventListener('click', async () => {
            const amount = prompt('Credits anpassen (positiv = hinzufuegen, negativ = abziehen):');
            if (!amount || isNaN(amount)) return;
            const reason = prompt('Grund:', 'Manuelle Anpassung');
            if (!reason) return;
            await API.post('/superadmin/credits/adjust', { webapp_id: parseInt(b.dataset.id), amount: parseInt(amount), reason });
            Toast.success('Credits angepasst!'); Router.navigate('/superadmin/credits');
        });
    });
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: REVENUE
// ═══════════════════════════════════════════════════
async function PageSARevenue(_, el) {
    Layout.setTitle('Revenue');
    el.innerHTML = '<h1 class="page-title">💵 Revenue Dashboard</h1><div id="sa-revenue"><div class="skeleton" style="height:400px"></div></div>';
    const data = await API.get('/superadmin/billing/revenue');
    const area = document.getElementById('sa-revenue');
    if (!data) { area.innerHTML = '<div class="empty-state"><div class="icon">💵</div><h3>Revenue-Daten nicht verfuegbar</h3><p class="text-muted">Wird nach den ersten Zahlungen angezeigt.</p></div>'; return; }
    area.innerHTML = `
    <div class="kpi-grid mb-4">
        <div class="card kpi-card"><div class="kpi-label">MRR</div><div class="kpi-value">${H.formatEur(data.mrr??0)}</div></div>
        <div class="card kpi-card"><div class="kpi-label">ARR</div><div class="kpi-value">${H.formatEur(data.arr??0)}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Lifetime-Umsatz</div><div class="kpi-value">${H.formatEur(data.lifetime_revenue??data.lifetime_total??0)}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Kunden</div><div class="kpi-value">${data.total_customers??data.paying_customers??0}</div></div>
    </div>
    <h2 class="font-semibold mb-3">Letzte Transaktionen</h2>
    <div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Datum</th><th>Kunde</th><th>Typ</th><th>Betrag</th><th>Status</th></tr></thead>
        <tbody>
            ${(data.transactions||data.recent_transactions||[]).map(t => `<tr><td class="text-sm">${t.created_at?new Date(t.created_at).toLocaleDateString('de-DE'):'-'}</td><td class="font-semibold">${H.esc(t.tenant_name||t.email||'')}</td><td><span class="badge badge-neutral">${t.type||'-'}</span></td><td class="font-semibold">${H.formatEur(t.amount??t.amount_eur??0)}</td><td><span class="badge badge-${t.status==='completed'?'success':t.status==='pending'?'warning':'neutral'}">${t.status||'-'}</span></td></tr>`).join('')||'<tr><td colspan="5" class="text-muted" style="text-align:center;padding:32px;">Keine Transaktionen</td></tr>'}
        </tbody>
    </table></div></div>`;
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: SUPPORT-CENTER (NEU)
// Modernes Ticket-System mit Spracheingabe + Zuordnung
// ═══════════════════════════════════════════════════
async function PageSASupport(_, el) {
    Layout.setTitle('Support-Center');

    // State
    let currentFilter = 'all';
    let currentPriority = '';
    let searchQuery = '';
    let selectedTicket = null;
    let isRecording = false;
    let mediaRecorder = null;
    let audioChunks = [];

    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">🎧 Support-Center</h1>
        <button class="btn btn-primary" id="new-ticket-btn">${icon('plus')} Neues Ticket</button>
    </div>
    <div id="sa-support-area"><div class="skeleton" style="height:500px"></div></div>`;

    const data = await API.get('/superadmin/support/tickets') || await API.get('/support/tickets');
    const tenantData = await API.get('/superadmin/tenants');
    const tickets = data?.tickets || [];
    const tenants = tenantData?.tenants || [];

    const openCount = tickets.filter(t => t.status === 'open').length;
    const inProgressCount = tickets.filter(t => t.status === 'in_progress').length;
    const resolvedCount = tickets.filter(t => t.status === 'resolved' || t.status === 'closed').length;
    const highPriority = tickets.filter(t => t.priority === 'high' || t.priority === 'urgent').length;

    const area = document.getElementById('sa-support-area');
    area.innerHTML = `
    <div class="kpi-grid mb-4">
        <div class="card kpi-card" style="border-left:4px solid #F59E0B;">
            <div class="kpi-label">Offen</div><div class="kpi-value" style="color:#F59E0B;">${openCount}</div></div>
        <div class="card kpi-card" style="border-left:4px solid #3B82F6;">
            <div class="kpi-label">In Bearbeitung</div><div class="kpi-value" style="color:#3B82F6;">${inProgressCount}</div></div>
        <div class="card kpi-card" style="border-left:4px solid #22C55E;">
            <div class="kpi-label">Geloest</div><div class="kpi-value" style="color:#22C55E;">${resolvedCount}</div></div>
        <div class="card kpi-card" style="border-left:4px solid #EF4444;">
            <div class="kpi-label">Dringend</div><div class="kpi-value" style="color:#EF4444;">${highPriority}</div></div>
    </div>

    <div class="flex gap-3 mb-4 flex-wrap items-center">
        <input class="form-input" id="ticket-search" placeholder="Suche Betreff, E-Mail, Ticket-ID..." style="max-width:300px;">
        <div class="tabs" id="ticket-tabs" style="margin:0;">
            <button class="tab active" data-filter="all">Alle (${tickets.length})</button>
            <button class="tab" data-filter="open">Offen (${openCount})</button>
            <button class="tab" data-filter="in_progress">In Arbeit (${inProgressCount})</button>
            <button class="tab" data-filter="resolved">Geloest (${resolvedCount})</button>
        </div>
        <select class="form-select" id="ticket-priority-filter" style="max-width:140px;">
            <option value="">Alle Prioritaeten</option>
            <option value="urgent">🔴 Dringend</option>
            <option value="high">🟠 Hoch</option>
            <option value="normal">🟡 Normal</option>
            <option value="low">🟢 Niedrig</option>
        </select>
    </div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;" id="support-layout">
        <div id="ticket-list" style="max-height:600px;overflow-y:auto;"></div>
        <div id="ticket-detail" style="position:sticky;top:16px;">
            <div class="card" style="text-align:center;padding:48px;">
                <div style="font-size:48px;margin-bottom:16px;">🎧</div>
                <h3>Ticket auswaehlen</h3>
                <p class="text-sm text-muted">Klicke auf ein Ticket, um Details zu sehen und zu antworten.</p>
            </div>
        </div>
    </div>`;

    function getPriorityBadge(p) {
        const map = { urgent: ['🔴 Dringend','danger'], high: ['🟠 Hoch','warning'], normal: ['🟡 Normal','info'], low: ['🟢 Niedrig','success'] };
        const [label, cls] = map[p] || ['—','neutral'];
        return `<span class="badge badge-${cls}">${label}</span>`;
    }

    function getStatusBadge(s) {
        const map = { open: ['Offen','warning'], in_progress: ['In Arbeit','info'], resolved: ['Geloest','success'], closed: ['Geschlossen','neutral'] };
        const [label, cls] = map[s] || [s || '—','neutral'];
        return `<span class="badge badge-${cls}">${label}</span>`;
    }

    function renderTicketList() {
        const list = document.getElementById('ticket-list');
        const filtered = tickets.filter(t => {
            const matchFilter = currentFilter === 'all' || t.status === currentFilter;
            const matchPriority = !currentPriority || t.priority === currentPriority;
            const matchSearch = !searchQuery ||
                (t.subject||'').toLowerCase().includes(searchQuery) ||
                (t.email||t.user_email||'').toLowerCase().includes(searchQuery) ||
                String(t.id).includes(searchQuery);
            return matchFilter && matchPriority && matchSearch;
        });

        if (!filtered.length) {
            list.innerHTML = '<div class="card" style="text-align:center;padding:32px;"><div style="font-size:32px;margin-bottom:8px;">📭</div><p class="text-muted">Keine Tickets gefunden</p></div>';
            return;
        }

        list.innerHTML = filtered.map(t => `
            <div class="card mb-3 ticket-card ${selectedTicket?.id === t.id ? 'ring' : ''}" data-id="${t.id}" style="cursor:pointer;transition:all .15s;${selectedTicket?.id === t.id ? 'border-color:#3B82F6;box-shadow:0 0 0 2px rgba(59,130,246,0.3);' : ''}">
                <div class="card-body" style="padding:12px 16px;">
                    <div class="flex justify-between items-start gap-2 mb-2">
                        <div style="min-width:0;flex:1;">
                            <div class="font-semibold text-sm truncate">${H.esc(t.subject||'Kein Betreff')}</div>
                            <div class="text-sm text-muted" style="margin-top:2px;">${H.esc(t.user_name||t.name||t.email||t.user_email||'Unbekannt')}</div>
                        </div>
                        <span class="text-sm text-muted" style="white-space:nowrap;">#${t.id}</span>
                    </div>
                    <div class="flex gap-2 items-center flex-wrap">
                        ${getStatusBadge(t.status)}
                        ${getPriorityBadge(t.priority||'normal')}
                        ${t.assigned_to ? `<span class="badge badge-neutral" style="font-size:11px;">→ ${H.esc(t.assigned_to_name||t.assigned_to||'')}</span>` : ''}
                        <span class="text-sm text-muted" style="margin-left:auto;">${H.ago(t.updated_at||t.created_at)}</span>
                    </div>
                    ${t.has_voice ? '<div class="text-sm" style="margin-top:4px;">🎤 Sprachnachricht</div>' : ''}
                </div>
            </div>
        `).join('');

        list.querySelectorAll('.ticket-card').forEach(card => {
            card.addEventListener('click', () => {
                const id = parseInt(card.dataset.id);
                selectedTicket = tickets.find(t => t.id === id) || null;
                renderTicketList();
                renderTicketDetail();
            });
        });
    }

    function renderTicketDetail() {
        const detail = document.getElementById('ticket-detail');
        if (!selectedTicket) {
            detail.innerHTML = '<div class="card" style="text-align:center;padding:48px;"><div style="font-size:48px;margin-bottom:16px;">🎧</div><h3>Ticket auswaehlen</h3><p class="text-sm text-muted">Klicke auf ein Ticket links.</p></div>';
            return;
        }
        const t = selectedTicket;
        detail.innerHTML = `
        <div class="card">
            <div style="padding:16px;border-bottom:1px solid var(--border);">
                <div class="flex justify-between items-start gap-3">
                    <div style="min-width:0;flex:1;">
                        <h3 style="margin:0 0 4px 0;font-size:16px;">${H.esc(t.subject||'Kein Betreff')}</h3>
                        <div class="text-sm text-muted">${H.esc(t.user_name||t.name||'')} · ${H.esc(t.email||t.user_email||'')} · #${t.id}</div>
                    </div>
                    <span class="text-sm text-muted">${t.created_at ? new Date(t.created_at).toLocaleString('de-DE') : ''}</span>
                </div>
                <div class="flex gap-2 mt-3 flex-wrap items-center">
                    <select class="form-select" id="ticket-status" style="width:auto;padding:4px 8px;font-size:12px;">
                        <option value="open" ${t.status==='open'?'selected':''}>Offen</option>
                        <option value="in_progress" ${t.status==='in_progress'?'selected':''}>In Arbeit</option>
                        <option value="resolved" ${t.status==='resolved'?'selected':''}>Geloest</option>
                        <option value="closed" ${t.status==='closed'?'selected':''}>Geschlossen</option>
                    </select>
                    <select class="form-select" id="ticket-priority" style="width:auto;padding:4px 8px;font-size:12px;">
                        <option value="low" ${t.priority==='low'?'selected':''}>🟢 Niedrig</option>
                        <option value="normal" ${(t.priority==='normal'||!t.priority)?'selected':''}>🟡 Normal</option>
                        <option value="high" ${t.priority==='high'?'selected':''}>🟠 Hoch</option>
                        <option value="urgent" ${t.priority==='urgent'?'selected':''}>🔴 Dringend</option>
                    </select>
                    <select class="form-select" id="ticket-assign" style="width:auto;padding:4px 8px;font-size:12px;">
                        <option value="">— Nicht zugeordnet —</option>
                        <option value="superadmin" ${t.assigned_to==='superadmin'?'selected':''}>SuperAdmin (Ich)</option>
                        ${tenants.map(tn => `<option value="${tn.id}" ${t.assigned_to==tn.id?'selected':''}>${H.esc(tn.first_name||tn.name||tn.email||'')}</option>`).join('')}
                    </select>
                    <button class="btn btn-primary btn-sm" id="save-ticket-meta">Speichern</button>
                </div>
                ${t.tenant_name ? `<div class="text-sm text-muted mt-2">Tenant: <strong>${H.esc(t.tenant_name)}</strong></div>` : ''}
            </div>

            <div id="ticket-messages" style="max-height:280px;overflow-y:auto;padding:16px;">
                <div class="text-sm" style="padding:12px;background:var(--bg-secondary);border-radius:8px;margin-bottom:12px;line-height:1.6;">
                    ${H.esc(t.message||t.content||t.description||'Keine Nachricht')}
                </div>
                <div id="ticket-replies"></div>
            </div>

            <div style="padding:16px;border-top:1px solid var(--border);">
                <div class="flex gap-2 mb-2">
                    <textarea class="form-textarea" id="reply-text" placeholder="Antwort schreiben..." style="min-height:80px;resize:vertical;flex:1;"></textarea>
                </div>
                <div class="flex justify-between items-center">
                    <div class="flex gap-2 items-center">
                        <button class="btn ${isRecording ? 'btn-danger' : 'btn-secondary'} btn-sm" id="voice-record-btn" title="Sprachnachricht aufnehmen">
                            ${isRecording ? '⏹ Stopp' : '🎤 Sprache'}
                        </button>
                        <span id="recording-status" class="text-sm text-muted" style="display:${isRecording ? 'inline' : 'none'};">🔴 Aufnahme laeuft...</span>
                        <div id="voice-preview" style="display:none;" class="flex gap-2 items-center">
                            <audio id="voice-audio" controls style="height:32px;"></audio>
                            <button class="btn btn-ghost btn-sm" id="voice-discard" title="Verwerfen">✕</button>
                        </div>
                    </div>
                    <button class="btn btn-primary btn-sm" id="send-reply-btn">${icon('send')} Antworten</button>
                </div>
            </div>
        </div>`;

        // Load replies
        loadReplies(t.id);

        // Save meta
        document.getElementById('save-ticket-meta')?.addEventListener('click', async () => {
            const payload = {
                status: document.getElementById('ticket-status').value,
                priority: document.getElementById('ticket-priority').value,
                assigned_to: document.getElementById('ticket-assign').value || null,
            };
            const res = await API.patch(`/superadmin/support/tickets/${t.id}`, payload) || await API.patch(`/support/tickets/${t.id}`, payload);
            if (res) {
                Object.assign(t, payload);
                Toast.success('Ticket aktualisiert!');
                renderTicketList();
            }
        });

        // Voice recording
        document.getElementById('voice-record-btn')?.addEventListener('click', async () => {
            if (isRecording) {
                // Stop recording
                mediaRecorder?.stop();
                isRecording = false;
                document.getElementById('voice-record-btn').className = 'btn btn-secondary btn-sm';
                document.getElementById('voice-record-btn').innerHTML = '🎤 Sprache';
                document.getElementById('recording-status').style.display = 'none';
            } else {
                // Start recording
                try {
                    const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
                    audioChunks = [];
                    mediaRecorder = new MediaRecorder(stream);
                    mediaRecorder.ondataavailable = (e) => { if (e.data.size > 0) audioChunks.push(e.data); };
                    mediaRecorder.onstop = () => {
                        stream.getTracks().forEach(track => track.stop());
                        const blob = new Blob(audioChunks, { type: 'audio/webm' });
                        const url = URL.createObjectURL(blob);
                        const audio = document.getElementById('voice-audio');
                        if (audio) { audio.src = url; }
                        document.getElementById('voice-preview').style.display = 'flex';
                        // Store blob for sending
                        document.getElementById('voice-preview').dataset.hasAudio = 'true';
                        window.__voiceBlob = blob;
                    };
                    mediaRecorder.start();
                    isRecording = true;
                    document.getElementById('voice-record-btn').className = 'btn btn-danger btn-sm';
                    document.getElementById('voice-record-btn').innerHTML = '⏹ Stopp';
                    document.getElementById('recording-status').style.display = 'inline';
                } catch (err) {
                    Toast.error('Mikrofon-Zugriff verweigert. Bitte erlaube den Zugriff in den Browser-Einstellungen.');
                }
            }
        });

        // Discard voice
        document.getElementById('voice-discard')?.addEventListener('click', () => {
            document.getElementById('voice-preview').style.display = 'none';
            document.getElementById('voice-preview').dataset.hasAudio = '';
            window.__voiceBlob = null;
        });

        // Send reply
        document.getElementById('send-reply-btn')?.addEventListener('click', async () => {
            const text = document.getElementById('reply-text')?.value?.trim();
            const hasVoice = document.getElementById('voice-preview')?.dataset?.hasAudio === 'true';

            if (!text && !hasVoice) { Toast.error('Bitte Nachricht eingeben oder Sprache aufnehmen.'); return; }

            const btn = document.getElementById('send-reply-btn');
            btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>';

            let voiceUrl = null;
            if (hasVoice && window.__voiceBlob) {
                // Convert to base64 for API
                const reader = new FileReader();
                voiceUrl = await new Promise(resolve => {
                    reader.onloadend = () => resolve(reader.result);
                    reader.readAsDataURL(window.__voiceBlob);
                });
            }

            const payload = { message: text || '[Sprachnachricht]', is_admin: true };
            if (voiceUrl) payload.voice_data = voiceUrl;

            const res = await API.post(`/superadmin/support/tickets/${t.id}/reply`, payload) || await API.post(`/support/tickets/${t.id}/reply`, payload);
            if (res) {
                Toast.success('Antwort gesendet!');
                document.getElementById('reply-text').value = '';
                document.getElementById('voice-preview').style.display = 'none';
                window.__voiceBlob = null;
                // Auto-set to in_progress if open
                if (t.status === 'open') {
                    t.status = 'in_progress';
                    await API.patch(`/superadmin/support/tickets/${t.id}`, { status: 'in_progress' }).catch(() => {});
                    renderTicketList();
                }
                loadReplies(t.id);
            }
            btn.disabled = false; btn.innerHTML = `${icon('send')} Antworten`;
        });
    }

    async function loadReplies(ticketId) {
        const container = document.getElementById('ticket-replies');
        if (!container) return;
        const data = await API.get(`/superadmin/support/tickets/${ticketId}/replies`) || await API.get(`/support/tickets/${ticketId}/replies`);
        const replies = data?.replies || data?.messages || [];
        if (!replies.length) { container.innerHTML = ''; return; }
        container.innerHTML = replies.map(r => `
            <div style="padding:10px 12px;background:${r.is_admin||r.role==='admin'?'#EFF6FF':'var(--bg-secondary)'};border-radius:8px;margin-bottom:8px;border-left:3px solid ${r.is_admin||r.role==='admin'?'#3B82F6':'var(--border)'};">
                <div class="flex justify-between items-center mb-1">
                    <span class="text-sm font-semibold">${r.is_admin||r.role==='admin'?'🛡️ Support':'👤 Kunde'} ${H.esc(r.user_name||r.name||'')}</span>
                    <span class="text-sm text-muted">${H.ago(r.created_at)}</span>
                </div>
                <div class="text-sm" style="line-height:1.5;">${H.esc(r.message||r.content||'')}</div>
                ${r.voice_url||r.voice_data ? `<div style="margin-top:6px;"><audio controls src="${H.esc(r.voice_url||r.voice_data)}" style="height:32px;"></audio></div>` : ''}
            </div>
        `).join('');
    }

    // Event Listeners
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

    // New Ticket
    document.getElementById('new-ticket-btn')?.addEventListener('click', () => {
        const modal = document.createElement('div');
        modal.className = 'modal-overlay';
        modal.innerHTML = `
        <div class="modal">
            <div class="modal-header"><h3>🎧 Neues Support-Ticket</h3><button class="btn btn-ghost btn-sm" id="close-ticket-modal">✕</button></div>
            <div class="modal-body">
                <div class="form-group"><label class="form-label">Betreff *</label><input class="form-input" id="nt-subject" placeholder="Kurze Beschreibung des Problems" required></div>
                <div class="form-group"><label class="form-label">Nachricht *</label><textarea class="form-textarea" id="nt-message" placeholder="Beschreibe das Problem ausfuehrlich..." style="min-height:120px;" required></textarea></div>
                <div class="form-row">
                    <div class="form-group"><label class="form-label">Prioritaet</label>
                        <select class="form-select" id="nt-priority">
                            <option value="normal">🟡 Normal</option>
                            <option value="low">🟢 Niedrig</option>
                            <option value="high">🟠 Hoch</option>
                            <option value="urgent">🔴 Dringend</option>
                        </select>
                    </div>
                    <div class="form-group"><label class="form-label">Zuordnung</label>
                        <select class="form-select" id="nt-assign">
                            <option value="">— Nicht zugeordnet —</option>
                            <option value="superadmin">SuperAdmin (Ich)</option>
                            ${tenants.map(tn => `<option value="${tn.id}">${H.esc(tn.first_name||tn.name||tn.email||'')}</option>`).join('')}
                        </select>
                    </div>
                </div>
                <div class="form-group"><label class="form-label">Fuer Kunden (optional)</label>
                    <select class="form-select" id="nt-tenant">
                        <option value="">— Internes Ticket —</option>
                        ${tenants.map(tn => `<option value="${tn.id}">${H.esc(tn.first_name||tn.name||'')} — ${H.esc(tn.email||'')}</option>`).join('')}
                    </select>
                </div>
            </div>
            <div class="modal-footer"><button class="btn btn-secondary" id="cancel-ticket-modal">Abbrechen</button><button class="btn btn-primary" id="submit-ticket">Ticket erstellen</button></div>
        </div>`;
        document.body.appendChild(modal);
        const closeModal = () => document.body.removeChild(modal);
        document.getElementById('close-ticket-modal').addEventListener('click', closeModal);
        document.getElementById('cancel-ticket-modal').addEventListener('click', closeModal);
        modal.addEventListener('click', (e) => { if (e.target === modal) closeModal(); });
        document.getElementById('submit-ticket').addEventListener('click', async () => {
            const subject = document.getElementById('nt-subject').value.trim();
            const message = document.getElementById('nt-message').value.trim();
            if (!subject || !message) { Toast.error('Bitte Betreff und Nachricht ausfuellen.'); return; }
            const btn = document.getElementById('submit-ticket');
            btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> Wird erstellt...';
            const payload = {
                subject, message,
                priority: document.getElementById('nt-priority').value,
                assigned_to: document.getElementById('nt-assign').value || null,
                tenant_id: document.getElementById('nt-tenant').value || null,
            };
            const res = await API.post('/superadmin/support/tickets', payload) || await API.post('/support/tickets', payload);
            if (res) { Toast.success('Ticket erstellt!'); closeModal(); Router.navigate('/superadmin/support'); }
            else { btn.disabled = false; btn.textContent = 'Ticket erstellen'; }
        });
    });

    renderTicketList();
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: SYSTEM-EINSTELLUNGEN
// ═══════════════════════════════════════════════════
async function PageSASettings(_, el) {
    Layout.setTitle('System');
    el.innerHTML = '<h1 class="page-title">⚙️ System-Einstellungen</h1><div id="sa-settings"><div class="skeleton" style="height:400px"></div></div>';
    const data = await API.get('/superadmin/settings');
    const area = document.getElementById('sa-settings');
    const s = data?.settings || {};
    area.innerHTML = `
    <div class="grid-2 mb-4">
        <div class="card"><div class="card-header"><h3>Plattform</h3></div><div class="card-body">
            <div class="form-group"><label class="form-label">Plattform-Name</label><input class="form-input" id="ss-name" value="${H.esc(s.platform_name||'glulando')}"></div>
            <div class="form-group"><label class="form-label">Support-E-Mail</label><input class="form-input" type="email" id="ss-email" value="${H.esc(s.support_email||'')}"></div>
            <div class="form-group"><label class="form-label">Maintenance Mode</label><label style="display:flex;align-items:center;gap:8px;"><input type="checkbox" id="ss-maint" ${s.maintenance_mode==='true'?'checked':''}> Aktiv</label></div>
            <button class="btn btn-primary" id="save-sa-settings">Speichern</button>
        </div></div>
        <div class="card"><div class="card-header"><h3>Credit-Preise</h3></div><div class="card-body">
            <div class="form-group"><label class="form-label">Preis pro Credit (EUR)</label><input class="form-input" type="number" step="0.01" id="ss-credit-price" value="${s.credit_price_eur??'0.09'}"></div>
            <div class="form-group"><label class="form-label">Gratis-Credits bei Registrierung</label><input class="form-input" type="number" id="ss-free-credits" value="${s.signup_credits??s.free_credits_on_signup??'10'}"></div>
            <button class="btn btn-primary" id="save-credit-prices">Preise speichern</button>
        </div></div>
    </div>`;
    document.getElementById('save-sa-settings')?.addEventListener('click', async () => {
        await API.patch('/superadmin/settings', { platform_name: document.getElementById('ss-name').value, support_email: document.getElementById('ss-email').value, maintenance_mode: document.getElementById('ss-maint').checked ? 'true' : 'false' });
        Toast.success('Einstellungen gespeichert!');
    });
    document.getElementById('save-credit-prices')?.addEventListener('click', async () => {
        await API.patch('/superadmin/settings', { credit_price_eur: document.getElementById('ss-credit-price').value, signup_credits: document.getElementById('ss-free-credits').value });
        Toast.success('Credit-Preise gespeichert!');
    });
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: AUDIT-LOG
// ═══════════════════════════════════════════════════
async function PageSAAudit(_, el) {
    Layout.setTitle('Audit-Log');
    el.innerHTML = '<h1 class="page-title">📋 Audit-Log</h1><div id="sa-audit"><div class="skeleton" style="height:400px"></div></div>';
    let page = 1;
    async function loadAudit() {
        const data = await API.get(`/superadmin/audit-log?page=${page}&limit=50`);
        const area = document.getElementById('sa-audit');
        const logs = data?.logs || [];
        const pagination = data?.pagination || {};
        area.innerHTML = `
        <div class="flex justify-between items-center mb-4">
            <span class="text-sm text-muted">Seite ${page} | ${pagination.total??logs.length} Eintraege</span>
            <div class="flex gap-2">
                <button class="btn btn-secondary btn-sm" id="audit-prev" ${page<=1?'disabled':''}>← Zurueck</button>
                <button class="btn btn-secondary btn-sm" id="audit-next" ${logs.length<50?'disabled':''}>Weiter →</button>
            </div>
        </div>
        <div class="card"><div class="table-wrap"><table>
            <thead><tr><th>Datum</th><th>Admin</th><th>Aktion</th><th>Entity</th><th>Details</th></tr></thead>
            <tbody>
                ${logs.map(e => `<tr><td class="text-sm">${e.created_at?new Date(e.created_at).toLocaleString('de-DE'):'-'}</td><td class="text-sm">${H.esc(e.admin_email||e.admin_name||'System')}</td><td><span class="badge badge-neutral">${H.esc(e.action||'')}</span></td><td class="text-sm">${H.esc(e.entity_type||'')} ${e.entity_id?'#'+e.entity_id:''}</td><td class="text-sm text-muted">${H.truncate(typeof e.new_value==='string'?e.new_value:JSON.stringify(e.new_value||''),60)}</td></tr>`).join('')||'<tr><td colspan="5" class="text-muted" style="text-align:center;padding:32px;">Keine Log-Eintraege</td></tr>'}
            </tbody>
        </table></div></div>`;
        document.getElementById('audit-prev')?.addEventListener('click', () => { page = Math.max(1, page-1); loadAudit(); });
        document.getElementById('audit-next')?.addEventListener('click', () => { page++; loadAudit(); });
    }
    loadAudit();
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: AFFILIATES
// ═══════════════════════════════════════════════════
async function PageSAAffiliates(_, el) {
    Layout.setTitle('Affiliates');
    el.innerHTML = '<h1 class="page-title">🤝 Affiliate-Verwaltung</h1><div id="sa-affiliates"><div class="skeleton" style="height:400px"></div></div>';
    const [data, topData] = await Promise.all([API.get('/superadmin/affiliates'), API.get('/superadmin/affiliates/top')]);
    const area = document.getElementById('sa-affiliates');
    const affiliates = data?.affiliates || [];
    const top = topData?.top || topData?.affiliates || [];
    const totalClicks = affiliates.reduce((s, a) => s + (a.total_clicks || 0), 0);
    const totalConversions = affiliates.reduce((s, a) => s + (a.total_conversions || 0), 0);
    const totalEarnings = affiliates.reduce((s, a) => s + (a.total_earnings || 0), 0);
    const activeCount = affiliates.filter(a => a.status === 'active').length;
    area.innerHTML = `
    <div class="kpi-grid mb-4">
        <div class="card kpi-card"><div class="kpi-label">Affiliates</div><div class="kpi-value">${affiliates.length}</div><div class="text-sm text-muted">${activeCount} aktiv</div></div>
        <div class="card kpi-card"><div class="kpi-label">Clicks gesamt</div><div class="kpi-value">${totalClicks}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Conversions</div><div class="kpi-value">${totalConversions}</div><div class="text-sm text-muted">${totalClicks > 0 ? Math.round((totalConversions / totalClicks) * 100) : 0}% Rate</div></div>
        <div class="card kpi-card"><div class="kpi-label">Auszahlungen</div><div class="kpi-value">${H.formatEur(totalEarnings)}</div></div>
    </div>
    ${top.length ? `<div class="card mb-4"><div class="card-header"><h3>🏆 Top-10 Affiliates</h3></div><div class="card-body" style="padding:0;">${top.slice(0, 10).map((a, i) => `<div class="flex items-center gap-3" style="padding:12px 16px;border-bottom:1px solid var(--border);"><span style="width:28px;height:28px;border-radius:50%;background:${i < 3 ? 'var(--warning)' : 'var(--bg-secondary)'};display:flex;align-items:center;justify-content:center;font-weight:700;font-size:13px;color:${i < 3 ? '#fff' : 'inherit'};">${i + 1}</span><div style="flex:1;"><span class="font-semibold text-sm">${H.esc(a.name || a.email || '')}</span></div><span class="text-sm text-muted">${a.total_conversions || 0} Conversions</span><span class="font-semibold text-sm">${H.formatEur(a.total_earnings || 0)}</span></div>`).join('')}</div></div>` : ''}
    <div class="flex justify-between items-center mb-4">
        <div class="flex gap-2"><input class="form-input" id="aff-search" placeholder="Suche..." style="max-width:250px;"><select class="form-select" id="aff-filter" style="max-width:140px;"><option value="">Alle Status</option><option value="active">Aktiv</option><option value="inactive">Inaktiv</option><option value="pending">Ausstehend</option></select></div>
    </div>
    <div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Name</th><th>E-Mail</th><th>Code</th><th>Clicks</th><th>Conversions</th><th>Verdienst</th><th>Status</th></tr></thead>
        <tbody id="aff-tbody">${affiliates.map(a => `<tr data-search="${((a.name||'')+(a.email||'')+(a.affiliate_code||'')).toLowerCase()}" data-status="${a.status||''}"><td class="font-semibold">${H.esc(a.name||'')}</td><td class="text-sm">${H.esc(a.email||'')}</td><td><code style="font-size:12px;background:var(--bg-secondary);padding:2px 6px;border-radius:4px;">${H.esc(a.affiliate_code||a.code||'')}</code></td><td class="text-sm">${a.total_clicks||0}</td><td class="text-sm">${a.total_conversions||0}</td><td class="text-sm font-semibold">${H.formatEur(a.total_earnings||0)}</td><td><span class="badge badge-${a.status==='active'?'success':a.status==='pending'?'warning':'danger'}">${a.status||'-'}</span></td></tr>`).join('')||'<tr><td colspan="7" class="text-muted" style="text-align:center;padding:32px;">Keine Affiliates</td></tr>'}</tbody>
    </table></div></div>`;
    function filterAff() { const q = document.getElementById('aff-search').value.toLowerCase(); const status = document.getElementById('aff-filter').value; document.querySelectorAll('#aff-tbody tr').forEach(row => { row.style.display = (!q || (row.dataset.search||'').includes(q)) && (!status || row.dataset.status === status) ? '' : 'none'; }); }
    document.getElementById('aff-search')?.addEventListener('input', filterAff);
    document.getElementById('aff-filter')?.addEventListener('change', filterAff);
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: CUSTOM DOMAINS
// ═══════════════════════════════════════════════════
async function PageSADomains(_, el) {
    Layout.setTitle('Domains');
    el.innerHTML = '<h1 class="page-title">🌍 Custom Domains</h1><div id="sa-domains"><div class="skeleton" style="height:400px"></div></div>';
    const data = await API.get('/superadmin/domains');
    const area = document.getElementById('sa-domains');
    const domains = data?.domains || [];
    const activeSSL = domains.filter(d => d.ssl_status === 'active').length;
    const failedSSL = domains.filter(d => d.ssl_status === 'failed').length;
    const verified = domains.filter(d => d.dns_verified || d.verified).length;
    area.innerHTML = `
    <div class="kpi-grid mb-4">
        <div class="card kpi-card"><div class="kpi-label">Domains gesamt</div><div class="kpi-value">${domains.length}</div></div>
        <div class="card kpi-card"><div class="kpi-label">DNS verifiziert</div><div class="kpi-value" style="color:var(--success);">${verified}</div></div>
        <div class="card kpi-card"><div class="kpi-label">SSL aktiv</div><div class="kpi-value" style="color:var(--success);">${activeSSL}</div></div>
        <div class="card kpi-card"><div class="kpi-label">SSL fehlgeschlagen</div><div class="kpi-value" style="color:${failedSSL > 0 ? 'var(--danger)' : 'var(--text-muted)'};">${failedSSL}</div></div>
    </div>
    <div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Domain</th><th>WebApp</th><th>DNS</th><th>SSL</th><th>Tenant</th><th>Aktion</th></tr></thead>
        <tbody>${domains.map(d => `<tr><td class="font-semibold">${H.esc(d.domain||'')}</td><td class="text-sm">${H.esc(d.webapp_name||d.webapp_slug||'')}</td><td><span class="badge badge-${d.dns_verified||d.verified?'success':'warning'}">${d.dns_verified||d.verified?'✓':'⏳'}</span></td><td><span class="badge badge-${d.ssl_status==='active'?'success':d.ssl_status==='failed'?'danger':'info'}">${d.ssl_status||'—'}</span></td><td class="text-sm text-muted">${H.esc(d.tenant_name||'')}</td><td><button class="btn btn-secondary btn-sm retry-ssl" data-id="${d.id}" ${d.ssl_status==='active'?'disabled':''}>🔄 Retry</button></td></tr>`).join('')||'<tr><td colspan="6" class="text-muted" style="text-align:center;padding:32px;">Keine Domains</td></tr>'}</tbody>
    </table></div></div>`;
    el.querySelectorAll('.retry-ssl').forEach(b => { b.addEventListener('click', async () => { b.disabled = true; const res = await API.post(`/superadmin/domains/${b.dataset.id}/retry-ssl`); if (res) Toast.success('SSL-Retry gestartet!'); setTimeout(() => Router.navigate('/superadmin/domains'), 2000); }); });
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: DSGVO/COMPLIANCE
// ═══════════════════════════════════════════════════
async function PageSACompliance(_, el) {
    Layout.setTitle('DSGVO');
    el.innerHTML = '<h1 class="page-title">🛡️ DSGVO & Datenschutz</h1><div id="sa-compliance"><div class="skeleton" style="height:400px"></div></div>';
    const [deletions, consentStats] = await Promise.all([API.get('/superadmin/compliance/deletions'), API.get('/superadmin/compliance/consent-stats')]);
    const area = document.getElementById('sa-compliance');
    const requests = deletions?.requests || deletions?.deletions || [];
    const stats = consentStats?.stats || consentStats || {};
    const pendingCount = requests.filter(r => r.status === 'pending').length;
    area.innerHTML = `
    <div class="kpi-grid mb-4">
        <div class="card kpi-card"><div class="kpi-label">Loeschanfragen</div><div class="kpi-value">${requests.length}</div><div class="text-sm text-muted">${pendingCount} offen</div></div>
        <div class="card kpi-card"><div class="kpi-label">TOS akzeptiert</div><div class="kpi-value">${stats.tos_accepted ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Datenschutz akz.</div><div class="kpi-value">${stats.privacy_accepted ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Marketing Opt-In</div><div class="kpi-value">${stats.marketing_optin ?? 0}</div></div>
    </div>
    <div class="card"><div class="table-wrap"><table>
        <thead><tr><th>User</th><th>E-Mail</th><th>Tenant</th><th>Datum</th><th>Status</th><th>Aktion</th></tr></thead>
        <tbody>${requests.map(r => `<tr><td class="font-semibold">${H.esc(r.user_name||r.name||'')}</td><td class="text-sm">${H.esc(r.email||'')}</td><td class="text-sm text-muted">${H.esc(r.tenant_name||'')}</td><td class="text-sm">${r.created_at?new Date(r.created_at).toLocaleDateString('de-DE'):'-'}</td><td><span class="badge badge-${r.status==='pending'?'warning':r.status==='completed'?'success':'neutral'}">${r.status||'-'}</span></td><td>${r.status==='pending'?`<button class="btn btn-success btn-sm approve-del" data-id="${r.id}">✓</button>`:'-'}</td></tr>`).join('')||'<tr><td colspan="6" class="text-muted" style="text-align:center;padding:32px;">Keine Anfragen</td></tr>'}</tbody>
    </table></div></div>`;
    el.querySelectorAll('.approve-del').forEach(b => { b.addEventListener('click', async () => { if (!confirm('Daten unwiderruflich loeschen?')) return; await API.patch(`/superadmin/compliance/deletions/${b.dataset.id}`, { status: 'completed' }); Toast.success('Geloescht.'); Router.navigate('/superadmin/compliance'); }); });
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: LAUNCH-CHECK
// ═══════════════════════════════════════════════════
async function PageSALaunch(_, el) {
    Layout.setTitle('Launch-Check');
    el.innerHTML = '<h1 class="page-title">🚀 Launch-Readiness</h1><div id="sa-launch"><div class="skeleton" style="height:400px"></div></div>';
    const [checklist, readiness] = await Promise.all([API.get('/superadmin/launch/checklist'), API.get('/superadmin/launch/readiness')]);
    const area = document.getElementById('sa-launch');
    const items = checklist?.items || checklist?.checklist || [];
    const score = readiness?.score ?? readiness?.readiness_score ?? null;
    const issues = readiness?.issues || readiness?.warnings || [];
    const defaultChecklist = [
        { category: 'Infrastruktur', label: 'Server laeuft', key: 'server_health' },
        { category: 'Infrastruktur', label: 'SSL aktiv', key: 'ssl_active' },
        { category: 'Payment', label: 'Stripe-Keys konfiguriert', key: 'stripe_keys' },
        { category: 'Payment', label: 'Stripe-Webhook registriert', key: 'stripe_webhook' },
        { category: 'Content', label: 'Credit-Pakete vorhanden', key: 'credit_packages' },
        { category: 'Content', label: 'Legal Pages vorhanden', key: 'legal_pages' },
        { category: 'Sicherheit', label: 'APP_DEBUG=false', key: 'debug_off' },
        { category: 'Sicherheit', label: 'SuperAdmin existiert', key: 'superadmin_exists' },
    ];
    const checkItems = items.length ? items : defaultChecklist;
    const passedItems = checkItems.filter(i => i.passed || i.status === 'ok' || i.status === true);
    const displayScore = score !== null ? score : Math.round((passedItems.length / checkItems.length) * 100);
    const scoreColor = displayScore >= 90 ? '#22C55E' : displayScore >= 70 ? '#F59E0B' : '#EF4444';
    const categories = {};
    checkItems.forEach(item => { const cat = item.category || 'Allgemein'; if (!categories[cat]) categories[cat] = []; categories[cat].push(item); });
    area.innerHTML = `
    <div class="kpi-grid mb-4">
        <div class="card kpi-card" style="text-align:center;"><div class="kpi-label">Readiness-Score</div><div class="kpi-value" style="font-size:48px;color:${scoreColor};">${displayScore}%</div><div class="text-sm text-muted">${passedItems.length} / ${checkItems.length} bestanden</div></div>
        <div class="card kpi-card"><div class="kpi-label">Status</div><div class="kpi-value" style="font-size:24px;">${displayScore >= 90 ? '✅ Launch-Ready' : '🚧 In Arbeit'}</div></div>
    </div>
    ${Object.entries(categories).map(([cat, catItems]) => `<div class="card mb-4"><div class="card-header"><h3>${cat}</h3></div><div class="card-body" style="padding:0;">${catItems.map(item => { const passed = item.passed || item.status === 'ok' || item.status === true; return `<div class="flex items-center gap-3" style="padding:12px 16px;border-bottom:1px solid var(--border);"><span style="font-size:18px;">${passed ? '✅' : '❌'}</span><span class="text-sm" style="flex:1;">${H.esc(item.label||item.name||'')}</span></div>`; }).join('')}</div></div>`).join('')}
    <div class="card" style="text-align:center;padding:32px;">
        <div class="flex gap-3 justify-center">
            <button class="btn btn-secondary" onclick="Router.navigate('/superadmin/launch');">🔄 Erneut pruefen</button>
            ${displayScore >= 90 ? `<button class="btn btn-primary btn-lg" id="go-live-btn">🚀 Go Live!</button>` : ''}
        </div>
    </div>`;
    document.getElementById('go-live-btn')?.addEventListener('click', async () => { if (!confirm('Plattform live schalten?')) return; await API.patch('/superadmin/settings', { maintenance_mode: 'false' }); Toast.success('🎉 Plattform ist LIVE!'); });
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
