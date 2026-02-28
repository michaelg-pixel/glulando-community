/**
 * glulando SPA — SuperAdmin Pages
 * Alle fehlenden SuperAdmin-Seiten (Tenants, WebApps, Contracts, Credits, Revenue, Settings, Audit)
 * Wird nach pages.js geladen
 */

// ═══════════════════════════════════════════════════
// SUPERADMIN: KUNDEN (Tenants)
// ═══════════════════════════════════════════════════
async function PageSATenants(_, el) {
    Layout.setTitle('Kunden');
    el.innerHTML = '<h1 class="page-title">👥 Kunden-Verwaltung</h1><div id="sa-tenants"><div class="skeleton" style="height:400px"></div></div>';

    const data = await API.get('/superadmin/tenants');
    const area = document.getElementById('sa-tenants');

    area.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <div class="flex gap-2">
            <input class="form-input" id="tenant-search" placeholder="Suche..." style="width:260px;">
        </div>
        <span class="text-muted text-sm">${(data?.tenants || []).length} Kunden</span>
    </div>
    <div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Firma</th><th>Subdomain</th><th>Plan</th><th>Status</th><th>Erstellt</th><th>Aktionen</th></tr></thead>
        <tbody id="tenant-tbody">
            ${(data?.tenants || []).map(t => `
                <tr data-search="${(t.name + ' ' + t.subdomain + ' ' + t.email).toLowerCase()}">
                    <td><div class="font-semibold">${H.esc(t.name || '')}</div><div class="text-sm text-muted">${H.esc(t.email || '')}</div></td>
                    <td><code>${H.esc(t.subdomain || '')}.glulando.de</code></td>
                    <td><span class="badge badge-info">${t.plan || 'starter'}</span></td>
                    <td><span class="badge ${t.status === 'active' ? 'badge-success' : t.status === 'suspended' ? 'badge-warning' : 'badge-danger'}">${t.status}</span></td>
                    <td class="text-sm text-muted">${t.created_at ? new Date(t.created_at).toLocaleDateString('de-DE') : '—'}</td>
                    <td>
                        <div class="flex gap-1">
                            ${t.status === 'active' ? `<button class="btn btn-danger btn-sm sa-tenant-action" data-id="${t.id}" data-action="suspend" title="Sperren">⏸</button>` : ''}
                            ${t.status === 'suspended' ? `<button class="btn btn-success btn-sm sa-tenant-action" data-id="${t.id}" data-action="activate" title="Aktivieren">▶</button>` : ''}
                            <button class="btn btn-secondary btn-sm sa-tenant-action" data-id="${t.id}" data-action="impersonate" title="Impersonieren">👤</button>
                        </div>
                    </td>
                </tr>
            `).join('') || '<tr><td colspan="6" class="text-muted" style="text-align:center;padding:32px;">Keine Kunden</td></tr>'}
        </tbody>
    </table></div></div>`;

    // Suche
    document.getElementById('tenant-search')?.addEventListener('input', (e) => {
        const q = e.target.value.toLowerCase();
        document.querySelectorAll('#tenant-tbody tr').forEach(r => {
            r.style.display = !q || (r.dataset.search || '').includes(q) ? '' : 'none';
        });
    });

    // Aktionen
    area.querySelectorAll('.sa-tenant-action').forEach(b => {
        b.addEventListener('click', async () => {
            const { id, action } = b.dataset;
            if (action === 'suspend' && !confirm('Kunde wirklich sperren?')) return;
            if (action === 'impersonate') {
                const res = await API.post(`/superadmin/tenants/${id}/impersonate`);
                if (res?.token) { localStorage.setItem('gl_token', res.token); location.reload(); }
                return;
            }
            const res = await API.patch(`/superadmin/tenants/${id}`, { status: action === 'suspend' ? 'suspended' : 'active' });
            if (res) { Toast.success('Status aktualisiert!'); Router.navigate('/superadmin/tenants'); }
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
        <thead><tr><th>Name</th><th>Subdomain</th><th>Nische</th><th>Tenant</th><th>Status</th><th>Features</th></tr></thead>
        <tbody>
            ${(data?.webapps || []).map(w => `
                <tr>
                    <td class="font-semibold">${H.esc(w.name || '')}</td>
                    <td><code>${H.esc(w.subdomain || '')}</code></td>
                    <td>${H.esc(w.niche || '—')}</td>
                    <td class="text-sm text-muted">${H.esc(w.tenant_name || '')}</td>
                    <td><span class="badge ${w.status === 'active' ? 'badge-success' : 'badge-warning'}">${w.status}</span></td>
                    <td>
                        <button class="btn btn-secondary btn-sm toggle-features" data-id="${w.id}">⚙️ Features</button>
                    </td>
                </tr>
            `).join('') || '<tr><td colspan="6" class="text-muted" style="text-align:center;padding:32px;">Keine WebApps</td></tr>'}
        </tbody>
    </table></div></div>`;

    area.querySelectorAll('.toggle-features').forEach(b => {
        b.addEventListener('click', async () => {
            const res = await API.get(`/superadmin/webapps/${b.dataset.id}/features`);
            if (!res?.features) return;
            const features = Object.entries(res.features).map(([k, v]) => `${k}: ${v ? '✅' : '❌'}`).join('\n');
            alert('Feature-Flags:\n\n' + features);
        });
    });
}

// ═══════════════════════════════════════════════════
// SUPERADMIN: VERTRÄGE
// ═══════════════════════════════════════════════════
async function PageSAContracts(_, el) {
    Layout.setTitle('Verträge');
    el.innerHTML = '<h1 class="page-title">📄 Verträge & Compliance</h1><div id="sa-contracts"><div class="skeleton" style="height:400px"></div></div>';

    const data = await API.get('/superadmin/contracts');
    const area = document.getElementById('sa-contracts');

    area.innerHTML = `
    <div class="kpi-grid mb-4">
        <div class="card kpi-card"><div class="kpi-label">Aktiv</div><div class="kpi-value">${data?.stats?.active ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Ausstehend</div><div class="kpi-value">${data?.stats?.pending ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Gekündigt</div><div class="kpi-value">${data?.stats?.cancelled ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Gesamt-Wert</div><div class="kpi-value">${H.formatEur(data?.stats?.total_value ?? 0)}</div></div>
    </div>
    <div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Kunde</th><th>Plan</th><th>Betrag</th><th>Status</th><th>Laufzeit</th><th>Nächste Zahlung</th></tr></thead>
        <tbody>
            ${(data?.contracts || []).map(c => `
                <tr>
                    <td class="font-semibold">${H.esc(c.tenant_name || '')}</td>
                    <td><span class="badge badge-info">${c.plan || 'starter'}</span></td>
                    <td>${H.formatEur(c.amount_eur || 0)} / ${c.billing_cycle || 'monatl.'}</td>
                    <td><span class="badge ${c.status === 'active' ? 'badge-success' : c.status === 'pending' ? 'badge-warning' : 'badge-danger'}">${c.status}</span></td>
                    <td class="text-sm text-muted">${c.start_date ? new Date(c.start_date).toLocaleDateString('de-DE') : '—'}</td>
                    <td class="text-sm text-muted">${c.next_payment ? new Date(c.next_payment).toLocaleDateString('de-DE') : '—'}</td>
                </tr>
            `).join('') || '<tr><td colspan="6" class="text-muted" style="text-align:center;padding:32px;">Keine Verträge</td></tr>'}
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
        <div class="card kpi-card"><div class="kpi-label">Verbraucht (30d)</div><div class="kpi-value">${data?.usage_30d ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Umsatz (Credits)</div><div class="kpi-value">${H.formatEur(data?.revenue_30d ?? 0)}</div></div>
        <div class="card kpi-card"><div class="kpi-label">API-Kosten (30d)</div><div class="kpi-value">${H.formatEur(data?.costs_30d ?? 0)}</div></div>
    </div>
    <div class="grid-2">
        <div class="card">
            <div class="card-header"><h3>Credit-Balances pro WebApp</h3></div>
            <div class="card-body">
                ${(data?.webapp_balances || []).map(w => `
                    <div class="flex justify-between items-center mb-3" style="padding:8px 0;border-bottom:1px solid var(--border);">
                        <div>
                            <div class="font-semibold text-sm">${H.esc(w.webapp_name || w.tenant_name || '')}</div>
                            <div class="text-sm text-muted">${w.user_count || 0} User</div>
                        </div>
                        <div class="font-semibold">${w.balance ?? 0} Credits</div>
                    </div>
                `).join('') || '<p class="text-muted text-sm">Keine Daten</p>'}
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h3>Manuell Credits anpassen</h3></div>
            <div class="card-body">
                <div class="form-group"><label class="form-label">WebApp ID</label>
                    <input class="form-input" type="number" id="credit-webapp" placeholder="WebApp ID"></div>
                <div class="form-group"><label class="form-label">Betrag (+ oder -)</label>
                    <input class="form-input" type="number" id="credit-amount" placeholder="z.B. 100 oder -50"></div>
                <div class="form-group"><label class="form-label">Grund</label>
                    <input class="form-input" id="credit-reason" placeholder="z.B. Manueller Bonus"></div>
                <button class="btn btn-primary" id="credit-adjust">Anpassen</button>
            </div>
        </div>
    </div>`;

    document.getElementById('credit-adjust')?.addEventListener('click', async () => {
        const webappId = document.getElementById('credit-webapp').value;
        const amount = parseInt(document.getElementById('credit-amount').value);
        const reason = document.getElementById('credit-reason').value;
        if (!webappId || !amount) { Toast.error('WebApp ID und Betrag erforderlich'); return; }
        const res = await API.post('/superadmin/credits/adjust', { webapp_id: parseInt(webappId), amount, reason });
        if (res) { Toast.success('Credits angepasst!'); Router.navigate('/superadmin/credits'); }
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
        <div class="card kpi-card"><div class="kpi-label">MRR</div><div class="kpi-value" style="color:var(--success);">${H.formatEur(data?.mrr ?? 0)}</div></div>
        <div class="card kpi-card"><div class="kpi-label">ARR</div><div class="kpi-value">${H.formatEur(data?.arr ?? 0)}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Umsatz (30d)</div><div class="kpi-value">${H.formatEur(data?.revenue_30d ?? 0)}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Churn-Rate</div><div class="kpi-value">${data?.churn_rate ?? 0}%</div></div>
    </div>
    <div class="card mb-4">
        <div class="card-header"><h3>Letzte Transaktionen</h3></div>
        <div class="card-body"><div class="table-wrap"><table>
            <thead><tr><th>Datum</th><th>Kunde</th><th>Typ</th><th>Betrag</th><th>Status</th></tr></thead>
            <tbody>
                ${(data?.transactions || []).map(t => `
                    <tr>
                        <td class="text-sm">${t.created_at ? new Date(t.created_at).toLocaleDateString('de-DE') : '—'}</td>
                        <td class="font-semibold text-sm">${H.esc(t.tenant_name || t.email || '')}</td>
                        <td><span class="badge badge-neutral">${t.type || ''}</span></td>
                        <td class="font-semibold">${H.formatEur(t.amount_eur || 0)}</td>
                        <td><span class="badge ${t.status === 'completed' ? 'badge-success' : 'badge-warning'}">${t.status}</span></td>
                    </tr>
                `).join('') || '<tr><td colspan="5" class="text-muted" style="text-align:center;padding:32px;">Keine Transaktionen</td></tr>'}
            </tbody>
        </table></div></div>
    </div>`;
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
    <div class="grid-2">
        <div class="card">
            <div class="card-header"><h3>Plattform</h3></div>
            <div class="card-body">
                <div class="form-group"><label class="form-label">Plattform-Name</label>
                    <input class="form-input" id="sys-name" value="${H.esc(s.platform_name || 'glulando')}"></div>
                <div class="form-group"><label class="form-label">Support-Email</label>
                    <input class="form-input" id="sys-email" value="${H.esc(s.support_email || '')}"></div>
                <div class="form-group"><label class="form-label">Maintenance-Mode</label>
                    <select class="form-select" id="sys-maintenance">
                        <option value="0" ${!s.maintenance_mode ? 'selected' : ''}>Aus</option>
                        <option value="1" ${s.maintenance_mode ? 'selected' : ''}>An</option>
                    </select></div>
                <button class="btn btn-primary" id="save-sys">Speichern</button>
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h3>Credit-Preise</h3></div>
            <div class="card-body">
                <div class="form-group"><label class="form-label">Preis pro Credit (EUR)</label>
                    <input class="form-input" type="number" step="0.01" id="sys-credit-price" value="${s.credit_price_eur || 0.09}"></div>
                <div class="form-group"><label class="form-label">Mindestmarge (%)</label>
                    <input class="form-input" type="number" id="sys-margin" value="${s.min_margin_pct || 30}"></div>
                <button class="btn btn-primary" id="save-credits">Speichern</button>
            </div>
        </div>
    </div>
    <div class="card mt-4">
        <div class="card-header"><h3>Danger Zone</h3></div>
        <div class="card-body">
            <div class="flex gap-3">
                <button class="btn btn-danger" id="flush-cache">🗑️ Cache leeren</button>
                <button class="btn btn-danger" id="run-cleanup">🧹 Cleanup starten</button>
            </div>
        </div>
    </div>`;

    document.getElementById('save-sys')?.addEventListener('click', async () => {
        const res = await API.patch('/superadmin/settings', {
            platform_name: document.getElementById('sys-name').value,
            support_email: document.getElementById('sys-email').value,
            maintenance_mode: document.getElementById('sys-maintenance').value === '1',
        });
        if (res) Toast.success('Gespeichert!');
    });

    document.getElementById('save-credits')?.addEventListener('click', async () => {
        const res = await API.patch('/superadmin/settings/credits', {
            credit_price_eur: parseFloat(document.getElementById('sys-credit-price').value),
            min_margin_pct: parseInt(document.getElementById('sys-margin').value),
        });
        if (res) Toast.success('Credit-Preise gespeichert!');
    });

    document.getElementById('flush-cache')?.addEventListener('click', async () => {
        if (!confirm('Cache wirklich leeren?')) return;
        await API.post('/superadmin/cache/flush');
        Toast.success('Cache geleert!');
    });

    document.getElementById('run-cleanup')?.addEventListener('click', async () => {
        if (!confirm('Cleanup starten?')) return;
        await API.post('/superadmin/cleanup');
        Toast.info('Cleanup gestartet...');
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
            <div class="flex gap-2">
                <input class="form-input" id="audit-filter" placeholder="Filter (Action, User...)" style="width:260px;">
            </div>
            <div class="flex gap-2">
                <button class="btn btn-secondary btn-sm" ${page <= 1 ? 'disabled' : ''} id="audit-prev">← Zurück</button>
                <span class="text-sm text-muted" style="line-height:32px;">Seite ${page}</span>
                <button class="btn btn-secondary btn-sm" id="audit-next">Weiter →</button>
            </div>
        </div>
        <div class="card"><div class="table-wrap"><table>
            <thead><tr><th>Zeitpunkt</th><th>User</th><th>Aktion</th><th>Entity</th><th>Details</th></tr></thead>
            <tbody>
                ${(data?.logs || []).map(l => `
                    <tr>
                        <td class="text-sm text-muted">${l.created_at ? new Date(l.created_at).toLocaleString('de-DE') : '—'}</td>
                        <td class="text-sm">${H.esc(l.user_email || l.user_name || 'System')}</td>
                        <td><span class="badge badge-neutral">${H.esc(l.action || '')}</span></td>
                        <td class="text-sm">${H.esc(l.entity_type || '')} #${l.entity_id || ''}</td>
                        <td class="text-sm text-muted">${H.truncate(l.details || l.new_value || '', 60)}</td>
                    </tr>
                `).join('') || '<tr><td colspan="5" class="text-muted" style="text-align:center;padding:32px;">Keine Einträge</td></tr>'}
            </tbody>
        </table></div></div>`;

        document.getElementById('audit-prev')?.addEventListener('click', () => { if (page > 1) { page--; loadAudit(); } });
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
