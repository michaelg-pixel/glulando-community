/**
 * glulando SPA — SuperAdmin + Admin Extended Pages
 * Wird nach pages.js geladen
 * 
 * SuperAdmin: Tenants, WebApps, Contracts, Credits, Revenue, Settings, Audit
 * Admin: Courses, Webinars, VSLs, Analytics, Support
 * 
 * UPDATE 28.02.2026: Komplett neu geschrieben mit korrektem KPI-Mapping
 */

// ═══════════════════════════════════════════════════
// SUPERADMIN: KUNDEN (TENANTS)
// ═══════════════════════════════════════════════════
async function PageSATenants(_, el) {
    Layout.setTitle('Kunden');
    el.innerHTML = '<h1 class="page-title">👥 Kunden-Verwaltung</h1><div id="sa-tenants"><div class="skeleton" style="height:400px"></div></div>';

    const data = await API.get('/superadmin/tenants');
    const area = document.getElementById('sa-tenants');

    area.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <input class="form-input" id="tenant-search" placeholder="Suche nach Name, Email..." style="max-width:300px;">
        <span class="text-sm text-muted">${data?.tenants?.length ?? 0} Kunden</span>
    </div>
    <div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Name</th><th>Subdomain</th><th>Plan</th><th>Status</th><th>Erstellt</th><th>Aktionen</th></tr></thead>
        <tbody id="tenant-tbody">
            ${(data?.tenants || []).map(t => `
                <tr data-search="${((t.name||'') + (t.subdomain||'') + (t.email||'')).toLowerCase()}">
                    <td><div class="font-semibold">${H.esc(t.name || '')}</div><div class="text-sm text-muted">${H.esc(t.email || '')}</div></td>
                    <td><span class="badge badge-info">${H.esc(t.subdomain || '')}.glulando.de</span></td>
                    <td><span class="badge badge-${t.plan === 'lifetime' ? 'warning' : t.plan === 'pro' ? 'info' : 'neutral'}">${t.plan || 'starter'}</span></td>
                    <td><span class="badge badge-${t.status === 'active' ? 'success' : 'danger'}">${t.status || 'active'}</span></td>
                    <td class="text-sm text-muted">${t.created_at ? new Date(t.created_at).toLocaleDateString('de-DE') : '-'}</td>
                    <td>
                        <button class="btn btn-ghost btn-sm impersonate-btn" data-id="${t.id}" title="Impersonieren">👤</button>
                        <button class="btn btn-ghost btn-sm toggle-btn" data-id="${t.id}" data-status="${t.status}" title="${t.status === 'active' ? 'Sperren' : 'Aktivieren'}">
                            ${t.status === 'active' ? '🔒' : '🔓'}
                        </button>
                    </td>
                </tr>
            `).join('') || '<tr><td colspan="6" class="text-muted" style="text-align:center;padding:32px;">Keine Kunden</td></tr>'}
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
                Router.navigate('/dashboard');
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

    area.innerHTML = `
    <div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Name</th><th>Subdomain</th><th>Nische</th><th>Status</th><th>Features</th><th>Aktionen</th></tr></thead>
        <tbody>
            ${(data?.webapps || []).map(w => `
                <tr>
                    <td class="font-semibold">${H.esc(w.name || '')}</td>
                    <td><span class="badge badge-info">${H.esc(w.subdomain || '')}</span></td>
                    <td>${H.esc(w.niche || '-')}</td>
                    <td><span class="badge badge-${w.status === 'active' ? 'success' : 'danger'}">${w.status}</span></td>
                    <td class="text-sm text-muted">${w.feature_count ?? 0} Features</td>
                    <td><button class="btn btn-ghost btn-sm edit-webapp" data-id="${w.id}">✏️</button></td>
                </tr>
            `).join('') || '<tr><td colspan="6" class="text-muted" style="text-align:center;padding:32px;">Keine WebApps</td></tr>'}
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

    area.innerHTML = `
    <div class="kpi-grid mb-4">
        <div class="card kpi-card"><div class="kpi-label">Gesamt</div><div class="kpi-value">${data?.total ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Aktiv</div><div class="kpi-value">${data?.active ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Auslaufend (30d)</div><div class="kpi-value">${data?.expiring_30d ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Gekuendigt</div><div class="kpi-value">${data?.cancelled ?? 0}</div></div>
    </div>
    <div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Kunde</th><th>Plan</th><th>Start</th><th>Ende</th><th>Status</th><th>Betrag</th></tr></thead>
        <tbody>
            ${(data?.contracts || []).map(c => `
                <tr>
                    <td class="font-semibold">${H.esc(c.tenant_name || '')}</td>
                    <td><span class="badge badge-info">${c.plan || '-'}</span></td>
                    <td class="text-sm">${c.start_date ? new Date(c.start_date).toLocaleDateString('de-DE') : '-'}</td>
                    <td class="text-sm">${c.end_date ? new Date(c.end_date).toLocaleDateString('de-DE') : 'Unbegrenzt'}</td>
                    <td><span class="badge badge-${c.status === 'active' ? 'success' : c.status === 'cancelled' ? 'danger' : 'warning'}">${c.status}</span></td>
                    <td>${H.formatEur(c.amount_eur ?? 0)}</td>
                </tr>
            `).join('') || '<tr><td colspan="6" class="text-muted" style="text-align:center;padding:32px;">Keine Vertraege</td></tr>'}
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

    area.innerHTML = `
    <div class="kpi-grid mb-4">
        <div class="card kpi-card"><div class="kpi-label">Credits im Umlauf</div><div class="kpi-value">${data?.total_balance ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Verbrauch (30d)</div><div class="kpi-value">${data?.usage_30d ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Umsatz (30d)</div><div class="kpi-value">${H.formatEur(data?.revenue_30d ?? 0)}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Durchschn./Tag</div><div class="kpi-value">${data?.avg_daily ?? 0}</div></div>
    </div>
    <h2 class="font-semibold mb-3">Credit-Balances pro WebApp</h2>
    <div class="card"><div class="table-wrap"><table>
        <thead><tr><th>WebApp</th><th>Balance</th><th>Gekauft</th><th>Verbraucht</th><th>Aktion</th></tr></thead>
        <tbody>
            ${(data?.webapp_credits || []).map(w => `
                <tr>
                    <td class="font-semibold">${H.esc(w.webapp_name || w.subdomain || '')}</td>
                    <td><span class="badge badge-${w.balance > 100 ? 'success' : w.balance > 0 ? 'warning' : 'danger'}">${w.balance ?? 0}</span></td>
                    <td class="text-muted">${w.total_purchased ?? 0}</td>
                    <td class="text-muted">${w.total_used ?? 0}</td>
                    <td><button class="btn btn-ghost btn-sm adjust-credits" data-id="${w.webapp_id}">+/-</button></td>
                </tr>
            `).join('') || '<tr><td colspan="5" class="text-muted" style="text-align:center;padding:32px;">Keine Daten</td></tr>'}
        </tbody>
    </table></div></div>`;

    el.querySelectorAll('.adjust-credits').forEach(b => {
        b.addEventListener('click', async () => {
            const amount = prompt('Credits anpassen (positiv = hinzufuegen, negativ = abziehen):');
            if (!amount || isNaN(amount)) return;
            const reason = prompt('Grund:', 'Manuelle Anpassung');
            await API.post('/superadmin/credits/adjust', {
                webapp_id: parseInt(b.dataset.id), amount: parseInt(amount), reason
            });
            Toast.success('Credits angepasst!');
            Router.navigate('/superadmin/credits');
        });
    });
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: REVENUE
// ═══════════════════════════════════════════════════
async function PageSARevenue(_, el) {
    Layout.setTitle('Revenue');
    el.innerHTML = '<h1 class="page-title">💵 Revenue Dashboard</h1><div id="sa-revenue"><div class="skeleton" style="height:400px"></div></div>';

    const data = await API.get('/superadmin/revenue');
    const area = document.getElementById('sa-revenue');

    area.innerHTML = `
    <div class="kpi-grid mb-4">
        <div class="card kpi-card"><div class="kpi-label">MRR</div><div class="kpi-value">${H.formatEur(data?.mrr ?? 0)}</div></div>
        <div class="card kpi-card"><div class="kpi-label">ARR</div><div class="kpi-value">${H.formatEur(data?.arr ?? 0)}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Lifetime-Umsatz</div><div class="kpi-value">${H.formatEur(data?.lifetime_revenue ?? 0)}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Durchschn./Kunde</div><div class="kpi-value">${H.formatEur(data?.avg_revenue_per_tenant ?? 0)}</div></div>
    </div>
    <h2 class="font-semibold mb-3">Letzte Transaktionen</h2>
    <div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Datum</th><th>Kunde</th><th>Typ</th><th>Betrag</th><th>Status</th></tr></thead>
        <tbody>
            ${(data?.transactions || []).map(t => `
                <tr>
                    <td class="text-sm">${t.created_at ? new Date(t.created_at).toLocaleDateString('de-DE') : '-'}</td>
                    <td class="font-semibold">${H.esc(t.tenant_name || t.email || '')}</td>
                    <td><span class="badge badge-neutral">${t.type || '-'}</span></td>
                    <td class="font-semibold">${H.formatEur(t.amount ?? 0)}</td>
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
    const s = data?.settings || data || {};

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
                        <input type="checkbox" id="ss-maint" ${s.maintenance_mode ? 'checked' : ''}> Aktiv
                    </label></div>
                <button class="btn btn-primary" id="save-sa-settings">Speichern</button>
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h3>Credit-Preise</h3></div>
            <div class="card-body">
                <div class="form-group"><label class="form-label">Preis pro Credit (EUR)</label>
                    <input class="form-input" type="number" step="0.01" id="ss-credit-price" value="${s.credit_price_eur ?? 0.09}"></div>
                <div class="form-group"><label class="form-label">Gratis-Credits bei Registrierung</label>
                    <input class="form-input" type="number" id="ss-free-credits" value="${s.free_credits_on_signup ?? 10}"></div>
                <button class="btn btn-primary" id="save-credit-prices">Preise speichern</button>
            </div>
        </div>
    </div>
    <div class="card">
        <div class="card-header"><h3>Systemstatus</h3></div>
        <div class="card-body">
            <div class="kpi-grid">
                <div class="card kpi-card"><div class="kpi-label">PHP</div><div class="kpi-value text-sm">${H.esc(s.php_version || '-')}</div></div>
                <div class="card kpi-card"><div class="kpi-label">DB-Tabellen</div><div class="kpi-value">${s.tables_count ?? 0}</div></div>
                <div class="card kpi-card"><div class="kpi-label">Disk</div><div class="kpi-value text-sm">${H.esc(s.disk_usage || '-')}</div></div>
                <div class="card kpi-card"><div class="kpi-label">Uptime</div><div class="kpi-value text-sm">${H.esc(s.uptime || '-')}</div></div>
            </div>
        </div>
    </div>`;

    document.getElementById('save-sa-settings')?.addEventListener('click', async () => {
        await API.patch('/superadmin/settings', {
            platform_name: document.getElementById('ss-name').value,
            support_email: document.getElementById('ss-email').value,
            maintenance_mode: document.getElementById('ss-maint').checked,
        });
        Toast.success('Einstellungen gespeichert!');
    });

    document.getElementById('save-credit-prices')?.addEventListener('click', async () => {
        await API.patch('/superadmin/settings/credits', {
            credit_price_eur: parseFloat(document.getElementById('ss-credit-price').value),
            free_credits_on_signup: parseInt(document.getElementById('ss-free-credits').value),
        });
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
        const data = await API.get(`/superadmin/audit?page=${page}&limit=50`);
        const area = document.getElementById('sa-audit');

        area.innerHTML = `
        <div class="flex justify-between items-center mb-4">
            <span class="text-sm text-muted">Seite ${page} | ${data?.pagination?.total ?? 0} Eintraege</span>
            <div class="flex gap-2">
                <button class="btn btn-secondary btn-sm" id="audit-prev" ${page <= 1 ? 'disabled' : ''}>← Zurueck</button>
                <button class="btn btn-secondary btn-sm" id="audit-next" ${(data?.entries?.length ?? 0) < 50 ? 'disabled' : ''}>Weiter →</button>
            </div>
        </div>
        <div class="card"><div class="table-wrap"><table>
            <thead><tr><th>Datum</th><th>User</th><th>Aktion</th><th>Entity</th><th>Details</th></tr></thead>
            <tbody>
                ${(data?.entries || []).map(e => `
                    <tr>
                        <td class="text-sm">${e.created_at ? new Date(e.created_at).toLocaleString('de-DE') : '-'}</td>
                        <td class="text-sm">${H.esc(e.user_email || e.user_name || 'System')}</td>
                        <td><span class="badge badge-neutral">${H.esc(e.action || '')}</span></td>
                        <td class="text-sm">${H.esc(e.entity_type || '')} ${e.entity_id ? '#' + e.entity_id : ''}</td>
                        <td class="text-sm text-muted">${H.truncate(e.details || e.new_value || '', 60)}</td>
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
// REGISTER SUPERADMIN ROUTES
// ═══════════════════════════════════════════════════
Router.add('/superadmin/tenants', PageSATenants, { auth: true, superadmin: true });
Router.add('/superadmin/webapps', PageSAWebApps, { auth: true, superadmin: true });
Router.add('/superadmin/contracts', PageSAContracts, { auth: true, superadmin: true });
Router.add('/superadmin/credits', PageSACredits, { auth: true, superadmin: true });
Router.add('/superadmin/revenue', PageSARevenue, { auth: true, superadmin: true });
Router.add('/superadmin/settings', PageSASettings, { auth: true, superadmin: true });
Router.add('/superadmin/audit', PageSAAudit, { auth: true, superadmin: true });
