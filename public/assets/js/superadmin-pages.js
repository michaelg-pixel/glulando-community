/**
 * glulando SPA — SuperAdmin Pages
 * UPDATE 28.02.2026 #4: Affiliates, Custom Domains, DSGVO/Compliance hinzugefuegt
 * 
 * API-Mapping:
 * - /superadmin/tenants       → GET /api/v1/superadmin/tenants
 * - /superadmin/revenue       → GET /api/v1/superadmin/billing/revenue
 * - /superadmin/audit         → GET /api/v1/superadmin/audit-log
 * - /superadmin/affiliates    → GET /api/v1/superadmin/affiliates
 * - /superadmin/domains       → GET /api/v1/superadmin/domains
 * - /superadmin/compliance    → GET /api/v1/superadmin/compliance/*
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
        <a href="/superadmin/settings" data-link class="card" style="text-decoration:none;">
            <div class="card-body flex items-center gap-3">${icon('settings')} <div><div class="font-semibold">System-Settings</div><div class="text-sm text-muted">Preise, Maintenance</div></div></div></a>
        <a href="/superadmin/compliance" data-link class="card" style="text-decoration:none;">
            <div class="card-body flex items-center gap-3">${icon('admin')} <div><div class="font-semibold">DSGVO/Compliance</div><div class="text-sm text-muted">Loeschanfragen, Consent</div></div></div></a>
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

    area.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <input class="form-input" id="tenant-search" placeholder="Suche nach Name, Email..." style="max-width:300px;">
        <span class="text-sm text-muted">${tenants.length} Kunden</span>
    </div>
    <div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Name</th><th>E-Mail</th><th>Subdomain</th><th>Plan</th><th>Status</th><th>Members</th><th>Credits</th><th>Erstellt</th><th>Aktionen</th></tr></thead>
        <tbody id="tenant-tbody">
            ${tenants.map(t => `
                <tr data-search="${((t.name||'') + (t.subdomain||'') + (t.email||'')).toLowerCase()}">
                    <td class="font-semibold">${H.esc(t.first_name || t.name || '')} ${H.esc(t.last_name || '')}</td>
                    <td class="text-sm">${H.esc(t.email || '')}</td>
                    <td><span class="badge badge-info">${H.esc(t.subdomain || '')}</span></td>
                    <td><span class="badge badge-${t.plan === 'enterprise' ? 'warning' : t.plan === 'professional' ? 'info' : 'neutral'}">${t.plan || 'starter'}</span></td>
                    <td><span class="badge badge-${t.status === 'active' ? 'success' : 'danger'}">${t.status || 'active'}</span></td>
                    <td class="text-sm">${t.member_count ?? 0}</td>
                    <td class="text-sm">${t.total_credits ?? 0}</td>
                    <td class="text-sm text-muted">${t.created_at ? new Date(t.created_at).toLocaleDateString('de-DE') : '-'}</td>
                    <td>
                        <button class="btn btn-ghost btn-sm impersonate-btn" data-id="${t.id}" title="Impersonieren">👤</button>
                        <button class="btn btn-ghost btn-sm toggle-btn" data-id="${t.id}" data-status="${t.status}" title="${t.status === 'active' ? 'Sperren' : 'Aktivieren'}">
                            ${t.status === 'active' ? '🔒' : '🔓'}
                        </button>
                    </td>
                </tr>
            `).join('') || '<tr><td colspan="9" class="text-muted" style="text-align:center;padding:32px;">Keine Kunden</td></tr>'}
        </tbody>
    </table></div></div>`;

    document.getElementById('tenant-search')?.addEventListener('input', (e) => {
        const q = e.target.value.toLowerCase();
        document.querySelectorAll('#tenant-tbody tr').forEach(row => {
            row.style.display = !q || (row.dataset.search || '').includes(q) ? '' : 'none';
        });
    });

    el.querySelectorAll('.impersonate-btn').forEach(b => {
        b.addEventListener('click', async () => {
            if (!confirm('Als dieser Kunde einloggen?')) return;
            const res = await API.post(`/superadmin/tenants/${b.dataset.id}/impersonate`);
            if (res?.token) {
                localStorage.setItem('gl_sa_backup', State.token);
                State.token = res.token;
                localStorage.setItem('gl_token', res.token);
                Toast.success('Impersonierung aktiv!');
                Router.navigate('/admin');
            }
        });
    });

    el.querySelectorAll('.toggle-btn').forEach(b => {
        b.addEventListener('click', async () => {
            const newStatus = b.dataset.status === 'active' ? 'suspended' : 'active';
            if (!confirm(`Kunde wirklich ${newStatus === 'active' ? 'aktivieren' : 'sperren'}?`)) return;
            await API.patch(`/superadmin/tenants/${b.dataset.id}`, { status: newStatus });
            Toast.success('Status geaendert!');
            Router.navigate('/superadmin/tenants');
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
            ${webapps.map(w => `
                <tr>
                    <td class="font-semibold">${H.esc(w.name || '')}</td>
                    <td class="text-sm">${H.esc(w.tenant_name || '')}</td>
                    <td><span class="badge badge-info">${H.esc(w.subdomain || w.slug || '')}</span></td>
                    <td><span class="badge badge-${w.status === 'active' ? 'success' : 'danger'}">${w.status}</span></td>
                    <td class="text-sm">${w.member_count ?? 0}</td>
                    <td class="text-sm">${w.credit_balance ?? 0}</td>
                    <td class="text-sm">${w.feature_count ?? 0}</td>
                </tr>
            `).join('') || '<tr><td colspan="7" class="text-muted" style="text-align:center;padding:32px;">Keine WebApps</td></tr>'}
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
    ${unsigned.length ? `
    <div class="card mb-4" style="border-left:4px solid #F59E0B;">
        <div class="card-header"><h3>⚠️ Kunden ohne Vertrag</h3></div>
        <div class="card-body">
            ${unsigned.map(u => `<div class="flex justify-between items-center mb-2">
                <span>${H.esc(u.name)} — ${H.esc(u.owner_email || '')}</span>
                <span class="badge badge-warning">${u.status}</span>
            </div>`).join('')}
        </div>
    </div>` : ''}
    <div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Kunde</th><th>Typ</th><th>Status</th><th>Unterschrieben von</th><th>Erstellt</th></tr></thead>
        <tbody>
            ${contracts.map(c => `
                <tr>
                    <td class="font-semibold">${H.esc(c.tenant_name || '')}</td>
                    <td><span class="badge badge-neutral">${c.type || '-'}</span></td>
                    <td><span class="badge badge-${c.signed_at ? 'success' : 'warning'}">${c.signed_at ? 'Unterschrieben' : 'Offen'}</span></td>
                    <td class="text-sm">${H.esc(c.first_name || c.signed_by_email || '-')}</td>
                    <td class="text-sm text-muted">${c.created_at ? new Date(c.created_at).toLocaleDateString('de-DE') : '-'}</td>
                </tr>
            `).join('') || '<tr><td colspan="5" class="text-muted" style="text-align:center;padding:32px;">Keine Vertraege</td></tr>'}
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
        <div class="card kpi-card"><div class="kpi-label">Credits gesamt</div><div class="kpi-value">${stats.total_balance ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">WebApps</div><div class="kpi-value">${stats.total_webapps ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Unter 50 Credits</div><div class="kpi-value" style="color:#F59E0B;">${stats.low_count ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Leer (0)</div><div class="kpi-value" style="color:#EF4444;">${stats.zero_count ?? 0}</div></div>
    </div>
    <div class="card"><div class="table-wrap"><table>
        <thead><tr><th>WebApp</th><th>Tenant</th><th>Balance</th><th>Verbrauch (30d)</th><th>Gekauft (30d)</th><th>Aktion</th></tr></thead>
        <tbody>
            ${credits.map(w => `
                <tr>
                    <td class="font-semibold">${H.esc(w.webapp_name || w.slug || '')}</td>
                    <td class="text-sm">${H.esc(w.tenant_name || '')}</td>
                    <td><span class="badge badge-${(w.balance??0) > 100 ? 'success' : (w.balance??0) > 0 ? 'warning' : 'danger'}">${w.balance ?? 0}</span></td>
                    <td class="text-muted">${w.usage_30d ?? 0}</td>
                    <td class="text-muted">${w.purchased_30d ?? 0}</td>
                    <td><button class="btn btn-ghost btn-sm adjust-credits" data-id="${w.webapp_id}">+/-</button></td>
                </tr>
            `).join('') || '<tr><td colspan="6" class="text-muted" style="text-align:center;padding:32px;">Keine Daten</td></tr>'}
        </tbody>
    </table></div></div>`;

    el.querySelectorAll('.adjust-credits').forEach(b => {
        b.addEventListener('click', async () => {
            const amount = prompt('Credits anpassen (positiv = hinzufuegen, negativ = abziehen):');
            if (!amount || isNaN(amount)) return;
            const reason = prompt('Grund:', 'Manuelle Anpassung');
            if (!reason) return;
            await API.post('/superadmin/credits/adjust', { webapp_id: parseInt(b.dataset.id), amount: parseInt(amount), reason });
            Toast.success('Credits angepasst!');
            Router.navigate('/superadmin/credits');
        });
    });
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: REVENUE — API: /superadmin/billing/revenue
// ═══════════════════════════════════════════════════
async function PageSARevenue(_, el) {
    Layout.setTitle('Revenue');
    el.innerHTML = '<h1 class="page-title">💵 Revenue Dashboard</h1><div id="sa-revenue"><div class="skeleton" style="height:400px"></div></div>';

    const data = await API.get('/superadmin/billing/revenue');
    const area = document.getElementById('sa-revenue');

    if (!data) {
        area.innerHTML = '<div class="empty-state"><div class="icon">💵</div><h3>Revenue-Daten nicht verfuegbar</h3><p class="text-muted">Wird nach den ersten Zahlungen angezeigt.</p></div>';
        return;
    }

    area.innerHTML = `
    <div class="kpi-grid mb-4">
        <div class="card kpi-card"><div class="kpi-label">MRR</div><div class="kpi-value">${H.formatEur(data.mrr ?? 0)}</div></div>
        <div class="card kpi-card"><div class="kpi-label">ARR</div><div class="kpi-value">${H.formatEur(data.arr ?? 0)}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Lifetime-Umsatz</div><div class="kpi-value">${H.formatEur(data.lifetime_revenue ?? data.lifetime_total ?? 0)}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Kunden</div><div class="kpi-value">${data.total_customers ?? data.paying_customers ?? 0}</div></div>
    </div>
    <h2 class="font-semibold mb-3">Letzte Transaktionen</h2>
    <div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Datum</th><th>Kunde</th><th>Typ</th><th>Betrag</th><th>Status</th></tr></thead>
        <tbody>
            ${(data.transactions || data.recent_transactions || []).map(t => `
                <tr>
                    <td class="text-sm">${t.created_at ? new Date(t.created_at).toLocaleDateString('de-DE') : '-'}</td>
                    <td class="font-semibold">${H.esc(t.tenant_name || t.email || '')}</td>
                    <td><span class="badge badge-neutral">${t.type || '-'}</span></td>
                    <td class="font-semibold">${H.formatEur(t.amount ?? t.amount_eur ?? 0)}</td>
                    <td><span class="badge badge-${t.status === 'completed' ? 'success' : t.status === 'pending' ? 'warning' : 'neutral'}">${t.status || '-'}</span></td>
                </tr>
            `).join('') || '<tr><td colspan="5" class="text-muted" style="text-align:center;padding:32px;">Keine Transaktionen</td></tr>'}
        </tbody>
    </table></div></div>`;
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
        <div class="card">
            <div class="card-header"><h3>Plattform</h3></div>
            <div class="card-body">
                <div class="form-group"><label class="form-label">Plattform-Name</label>
                    <input class="form-input" id="ss-name" value="${H.esc(s.platform_name || 'glulando')}"></div>
                <div class="form-group"><label class="form-label">Support-E-Mail</label>
                    <input class="form-input" type="email" id="ss-email" value="${H.esc(s.support_email || '')}"></div>
                <div class="form-group"><label class="form-label">Maintenance Mode</label>
                    <label style="display:flex;align-items:center;gap:8px;">
                        <input type="checkbox" id="ss-maint" ${s.maintenance_mode === 'true' ? 'checked' : ''}> Aktiv
                    </label></div>
                <button class="btn btn-primary" id="save-sa-settings">Speichern</button>
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h3>Credit-Preise</h3></div>
            <div class="card-body">
                <div class="form-group"><label class="form-label">Preis pro Credit (EUR)</label>
                    <input class="form-input" type="number" step="0.01" id="ss-credit-price" value="${s.credit_price_eur ?? '0.09'}"></div>
                <div class="form-group"><label class="form-label">Gratis-Credits bei Registrierung</label>
                    <input class="form-input" type="number" id="ss-free-credits" value="${s.signup_credits ?? s.free_credits_on_signup ?? '10'}"></div>
                <button class="btn btn-primary" id="save-credit-prices">Preise speichern</button>
            </div>
        </div>
    </div>`;

    document.getElementById('save-sa-settings')?.addEventListener('click', async () => {
        await API.patch('/superadmin/settings', {
            platform_name: document.getElementById('ss-name').value,
            support_email: document.getElementById('ss-email').value,
            maintenance_mode: document.getElementById('ss-maint').checked ? 'true' : 'false',
        });
        Toast.success('Einstellungen gespeichert!');
    });

    document.getElementById('save-credit-prices')?.addEventListener('click', async () => {
        await API.patch('/superadmin/settings', {
            credit_price_eur: document.getElementById('ss-credit-price').value,
            signup_credits: document.getElementById('ss-free-credits').value,
        });
        Toast.success('Credit-Preise gespeichert!');
    });
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: AUDIT-LOG — API: /superadmin/audit-log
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
            <span class="text-sm text-muted">Seite ${page} | ${pagination.total ?? logs.length} Eintraege</span>
            <div class="flex gap-2">
                <button class="btn btn-secondary btn-sm" id="audit-prev" ${page <= 1 ? 'disabled' : ''}>← Zurueck</button>
                <button class="btn btn-secondary btn-sm" id="audit-next" ${logs.length < 50 ? 'disabled' : ''}>Weiter →</button>
            </div>
        </div>
        <div class="card"><div class="table-wrap"><table>
            <thead><tr><th>Datum</th><th>Admin</th><th>Aktion</th><th>Entity</th><th>Details</th></tr></thead>
            <tbody>
                ${logs.map(e => `
                    <tr>
                        <td class="text-sm">${e.created_at ? new Date(e.created_at).toLocaleString('de-DE') : '-'}</td>
                        <td class="text-sm">${H.esc(e.admin_email || e.admin_name || 'System')}</td>
                        <td><span class="badge badge-neutral">${H.esc(e.action || '')}</span></td>
                        <td class="text-sm">${H.esc(e.entity_type || '')} ${e.entity_id ? '#' + e.entity_id : ''}</td>
                        <td class="text-sm text-muted">${H.truncate(typeof e.new_value === 'string' ? e.new_value : JSON.stringify(e.new_value || ''), 60)}</td>
                    </tr>
                `).join('') || '<tr><td colspan="5" class="text-muted" style="text-align:center;padding:32px;">Keine Log-Eintraege</td></tr>'}
            </tbody>
        </table></div></div>`;

        document.getElementById('audit-prev')?.addEventListener('click', () => { page = Math.max(1, page - 1); loadAudit(); });
        document.getElementById('audit-next')?.addEventListener('click', () => { page++; loadAudit(); });
    }
    loadAudit();
}

// ═══════════════════════════════════════════════════
// #12 SUPERADMIN: AFFILIATES
// ═══════════════════════════════════════════════════
async function PageSAAffiliates(_, el) {
    Layout.setTitle('Affiliates');
    el.innerHTML = '<h1 class="page-title">🤝 Affiliate-Verwaltung</h1><div id="sa-affiliates"><div class="skeleton" style="height:400px"></div></div>';

    const [data, topData] = await Promise.all([
        API.get('/superadmin/affiliates'),
        API.get('/superadmin/affiliates/top'),
    ]);

    const area = document.getElementById('sa-affiliates');
    const affiliates = data?.affiliates || [];
    const topAffiliates = topData?.affiliates || topData?.top || [];

    area.innerHTML = `
    ${topAffiliates.length ? `
    <div class="card mb-4">
        <div class="card-header"><h3>🏆 Top-10 Affiliates</h3></div>
        <div class="card-body">
            ${topAffiliates.slice(0, 10).map((a, i) => `
                <div class="flex justify-between items-center mb-2" style="padding:6px 0;${i < topAffiliates.length - 1 ? 'border-bottom:1px solid var(--border);' : ''}">
                    <div class="flex items-center gap-3">
                        <span class="font-semibold" style="width:24px;text-align:center;">${i < 3 ? ['🥇','🥈','🥉'][i] : (i+1) + '.'}</span>
                        <span>${H.esc(a.name || a.email || '')}</span>
                        <span class="badge badge-info text-sm">${H.esc(a.code || '')}</span>
                    </div>
                    <div class="flex gap-4 text-sm">
                        <span>${a.clicks ?? 0} Clicks</span>
                        <span>${a.conversions ?? 0} Conv.</span>
                        <span class="font-semibold">${H.formatEur(a.earnings ?? 0)}</span>
                    </div>
                </div>
            `).join('')}
        </div>
    </div>` : ''}

    <div class="flex justify-between items-center mb-4">
        <span class="text-sm text-muted">${affiliates.length} Affiliates</span>
        <button class="btn btn-secondary btn-sm" id="upload-assets-btn">📁 Werbematerial hochladen</button>
    </div>

    <div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Name</th><th>E-Mail</th><th>Code</th><th>Clicks</th><th>Conversions</th><th>Earnings</th><th>Status</th><th>Aktion</th></tr></thead>
        <tbody>
            ${affiliates.map(a => `
                <tr>
                    <td class="font-semibold">${H.esc(a.name || '')}</td>
                    <td class="text-sm">${H.esc(a.email || '')}</td>
                    <td><span class="badge badge-info">${H.esc(a.code || a.affiliate_code || '')}</span></td>
                    <td class="text-sm">${a.clicks ?? a.total_clicks ?? 0}</td>
                    <td class="text-sm">${a.conversions ?? a.total_conversions ?? 0}</td>
                    <td class="font-semibold">${H.formatEur(a.earnings ?? a.total_earnings ?? 0)}</td>
                    <td><span class="badge badge-${a.status === 'active' ? 'success' : a.status === 'pending' ? 'warning' : 'danger'}">${a.status || 'pending'}</span></td>
                    <td>
                        <button class="btn btn-ghost btn-sm toggle-affiliate" data-id="${a.id}" data-status="${a.status}" title="${a.status === 'active' ? 'Deaktivieren' : 'Aktivieren'}">
                            ${a.status === 'active' ? '🔒' : '✅'}
                        </button>
                    </td>
                </tr>
            `).join('') || '<tr><td colspan="8" class="text-muted" style="text-align:center;padding:32px;">Keine Affiliates</td></tr>'}
        </tbody>
    </table></div></div>`;

    el.querySelectorAll('.toggle-affiliate').forEach(b => {
        b.addEventListener('click', async () => {
            const newStatus = b.dataset.status === 'active' ? 'inactive' : 'active';
            await API.patch(`/superadmin/affiliates/${b.dataset.id}`, { status: newStatus });
            Toast.success('Affiliate-Status geaendert!');
            Router.navigate('/superadmin/affiliates');
        });
    });

    document.getElementById('upload-assets-btn')?.addEventListener('click', () => {
        Toast.info('Werbematerial-Upload wird spaeter integriert.');
    });
}

// ═══════════════════════════════════════════════════
// #13 SUPERADMIN: CUSTOM DOMAINS
// ═══════════════════════════════════════════════════
async function PageSADomains(_, el) {
    Layout.setTitle('Domains');
    el.innerHTML = '<h1 class="page-title">🌍 Custom Domains</h1><div id="sa-domains"><div class="skeleton" style="height:400px"></div></div>';

    const data = await API.get('/superadmin/domains');
    const area = document.getElementById('sa-domains');
    const domains = data?.domains || [];

    const statusColors = { active: 'success', pending: 'warning', failed: 'danger', provisioning: 'info' };

    area.innerHTML = `
    <div class="kpi-grid mb-4">
        <div class="card kpi-card"><div class="kpi-label">Domains gesamt</div><div class="kpi-value">${domains.length}</div></div>
        <div class="card kpi-card"><div class="kpi-label">SSL aktiv</div><div class="kpi-value" style="color:#10B981;">${domains.filter(d => d.ssl_status === 'active').length}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Pending</div><div class="kpi-value" style="color:#F59E0B;">${domains.filter(d => d.ssl_status === 'pending' || d.ssl_status === 'provisioning').length}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Fehlgeschlagen</div><div class="kpi-value" style="color:#EF4444;">${domains.filter(d => d.ssl_status === 'failed').length}</div></div>
    </div>

    <div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Domain</th><th>WebApp</th><th>Slot</th><th>DNS verifiziert</th><th>SSL-Status</th><th>Aktion</th></tr></thead>
        <tbody>
            ${domains.map(d => `
                <tr>
                    <td class="font-semibold">${H.esc(d.domain || '')}</td>
                    <td class="text-sm">${H.esc(d.webapp_name || d.webapp_slug || '')}</td>
                    <td><span class="badge badge-neutral">${d.slot || d.domain_slot || '-'}</span></td>
                    <td>${d.dns_verified || d.verified ? '<span class="badge badge-success">✓ Verifiziert</span>' : '<span class="badge badge-warning">Ausstehend</span>'}</td>
                    <td><span class="badge badge-${statusColors[d.ssl_status] || 'neutral'}">${d.ssl_status || 'unbekannt'}</span></td>
                    <td>
                        ${d.ssl_status === 'failed' || d.ssl_status === 'pending' ?
                            `<button class="btn btn-ghost btn-sm retry-ssl" data-id="${d.id}" title="SSL erneut versuchen">🔄</button>` : '—'}
                    </td>
                </tr>
            `).join('') || '<tr><td colspan="6" class="text-muted" style="text-align:center;padding:32px;">Keine Custom Domains</td></tr>'}
        </tbody>
    </table></div></div>`;

    el.querySelectorAll('.retry-ssl').forEach(b => {
        b.addEventListener('click', async () => {
            b.disabled = true;
            const res = await API.post(`/superadmin/domains/${b.dataset.id}/retry-ssl`);
            if (res) Toast.success('SSL-Erneuerung gestartet!');
            else Toast.error('Fehlgeschlagen');
            setTimeout(() => Router.navigate('/superadmin/domains'), 1500);
        });
    });
}

// ═══════════════════════════════════════════════════
// #14 SUPERADMIN: DSGVO/COMPLIANCE
// ═══════════════════════════════════════════════════
async function PageSACompliance(_, el) {
    Layout.setTitle('DSGVO & Compliance');
    el.innerHTML = '<h1 class="page-title">🛡️ DSGVO & Compliance</h1><div id="sa-compliance"><div class="skeleton" style="height:400px"></div></div>';

    const [deletions, consents] = await Promise.all([
        API.get('/superadmin/compliance/deletions'),
        API.get('/superadmin/compliance/consent-stats'),
    ]);

    const area = document.getElementById('sa-compliance');
    const delList = deletions?.requests || deletions?.deletions || [];
    const consentStats = consents?.stats || consents || {};

    area.innerHTML = `
    <div class="kpi-grid mb-4">
        <div class="card kpi-card"><div class="kpi-label">Offene Loeschanfragen</div><div class="kpi-value" style="color:${delList.filter(d => d.status === 'pending').length > 0 ? '#EF4444' : '#10B981'};">${delList.filter(d => d.status === 'pending').length}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Bearbeitete Anfragen</div><div class="kpi-value">${delList.filter(d => d.status !== 'pending').length}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Consent-Rate TOS</div><div class="kpi-value">${consentStats.tos_accepted_pct ?? consentStats.tos_rate ?? '-'}%</div></div>
        <div class="card kpi-card"><div class="kpi-label">Consent-Rate AVV</div><div class="kpi-value">${consentStats.avv_accepted_pct ?? consentStats.avv_rate ?? '-'}%</div></div>
    </div>

    <h2 class="font-semibold mb-3">Offene Loeschanfragen</h2>
    <div class="card mb-4"><div class="table-wrap"><table>
        <thead><tr><th>User</th><th>E-Mail</th><th>Angefragt am</th><th>Status</th><th>Aktion</th></tr></thead>
        <tbody>
            ${delList.map(d => `
                <tr>
                    <td class="font-semibold">${H.esc(d.user_name || d.name || '')}</td>
                    <td class="text-sm">${H.esc(d.email || d.user_email || '')}</td>
                    <td class="text-sm text-muted">${d.created_at ? new Date(d.created_at).toLocaleDateString('de-DE') : '-'}</td>
                    <td><span class="badge badge-${d.status === 'pending' ? 'warning' : d.status === 'completed' ? 'success' : 'neutral'}">${d.status}</span></td>
                    <td>
                        ${d.status === 'pending' ? `
                            <button class="btn btn-success btn-sm approve-del" data-id="${d.id}" title="Loeschung durchfuehren">✓ Loeschen</button>
                            <button class="btn btn-ghost btn-sm reject-del" data-id="${d.id}" title="Ablehnen">✕</button>
                        ` : '—'}
                        <button class="btn btn-ghost btn-sm export-data" data-uid="${d.user_id}" title="Daten exportieren">📥</button>
                    </td>
                </tr>
            `).join('') || '<tr><td colspan="5" class="text-muted" style="text-align:center;padding:32px;">Keine offenen Loeschanfragen 🎉</td></tr>'}
        </tbody>
    </table></div></div>

    <h2 class="font-semibold mb-3">Consent-Uebersicht</h2>
    <div class="card">
        <div class="card-body">
            <div class="flex justify-between items-center mb-3" style="padding:8px 0;border-bottom:1px solid var(--border);">
                <span>Terms of Service (TOS)</span>
                <span class="font-semibold">${consentStats.tos_accepted ?? '-'} / ${consentStats.total_users ?? '-'} User</span>
            </div>
            <div class="flex justify-between items-center mb-3" style="padding:8px 0;border-bottom:1px solid var(--border);">
                <span>Auftragsverarbeitungsvertrag (AVV)</span>
                <span class="font-semibold">${consentStats.avv_accepted ?? '-'} / ${consentStats.total_users ?? '-'} User</span>
            </div>
            <div class="flex justify-between items-center" style="padding:8px 0;">
                <span>Marketing-Opt-In</span>
                <span class="font-semibold">${consentStats.marketing_optin ?? '-'} / ${consentStats.total_users ?? '-'} User</span>
            </div>
        </div>
    </div>`;

    el.querySelectorAll('.approve-del').forEach(b => {
        b.addEventListener('click', async () => {
            if (!confirm('ACHTUNG: Alle Daten dieses Users werden unwiderruflich geloescht. Fortfahren?')) return;
            await API.patch(`/superadmin/compliance/deletions/${b.dataset.id}`, { status: 'approved' });
            Toast.success('Loeschung wird durchgefuehrt!');
            Router.navigate('/superadmin/compliance');
        });
    });

    el.querySelectorAll('.reject-del').forEach(b => {
        b.addEventListener('click', async () => {
            const reason = prompt('Ablehnungsgrund:');
            if (!reason) return;
            await API.patch(`/superadmin/compliance/deletions/${b.dataset.id}`, { status: 'rejected', reason });
            Toast.success('Anfrage abgelehnt.');
            Router.navigate('/superadmin/compliance');
        });
    });

    el.querySelectorAll('.export-data').forEach(b => {
        b.addEventListener('click', async () => {
            Toast.info('Exportiere Daten...');
            const res = await API.post(`/superadmin/compliance/data-export/${b.dataset.uid}`);
            if (res?.download_url) { window.open(res.download_url, '_blank'); }
            else if (res) { Toast.success('Export wird per E-Mail zugestellt.'); }
        });
    });
}

// ═══════════════════════════════════════════════════
// REGISTER SUPERADMIN ROUTES
// ═══════════════════════════════════════════════════
Router.add('/superadmin', PageSADashboard, { auth: true, superadmin: true });
Router.add('/superadmin/tenants', PageSATenants, { auth: true, superadmin: true });
Router.add('/superadmin/webapps', PageSAWebApps, { auth: true, superadmin: true });
Router.add('/superadmin/contracts', PageSAContracts, { auth: true, superadmin: true });
Router.add('/superadmin/credits', PageSACredits, { auth: true, superadmin: true });
Router.add('/superadmin/revenue', PageSARevenue, { auth: true, superadmin: true });
Router.add('/superadmin/settings', PageSASettings, { auth: true, superadmin: true });
Router.add('/superadmin/audit', PageSAAudit, { auth: true, superadmin: true });
Router.add('/superadmin/affiliates', PageSAAffiliates, { auth: true, superadmin: true });
Router.add('/superadmin/domains', PageSADomains, { auth: true, superadmin: true });
Router.add('/superadmin/compliance', PageSACompliance, { auth: true, superadmin: true });
