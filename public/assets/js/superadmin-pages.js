/**
 * glulando SPA — SuperAdmin Pages
 * UPDATE 28.02.2026 #6:
 * - PageSALaunch: Launch-Readiness Checklist (#15)
 * 
 * UPDATE 28.02.2026 #5:
 * - PageSAAffiliates: Affiliate-Verwaltung (#12)
 * - PageSADomains: Custom-Domain-Verwaltung (#13)
 * - PageSACompliance: DSGVO-Verwaltung (#14)
 * 
 * UPDATE 28.02.2026 #4:
 * - PageSATenants: Kunden manuell anlegen (Modal)
 * - PageSATenants: Spalten WebApps, Vertrag, Letzter Login
 * - PageSATenants: Upgrade-Warnung ab 400 Kunden, Limit ab 500
 * - PageSATenants: Subdomain klickbar (Link zur WebApp)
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
        <a href="/superadmin/launch" data-link class="card" style="text-decoration:none;">
            <div class="card-body flex items-center gap-3">${icon('zap')} <div><div class="font-semibold">Launch-Check</div><div class="text-sm text-muted">Go-Live Readiness</div></div></div></a>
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
    const top = topData?.top || topData?.affiliates || [];

    const totalClicks = affiliates.reduce((s, a) => s + (a.total_clicks || 0), 0);
    const totalConversions = affiliates.reduce((s, a) => s + (a.total_conversions || 0), 0);
    const totalEarnings = affiliates.reduce((s, a) => s + (a.total_earnings || 0), 0);
    const activeCount = affiliates.filter(a => a.status === 'active').length;

    area.innerHTML = `
    <div class="kpi-grid mb-4">
        <div class="card kpi-card"><div class="kpi-label">Affiliates</div><div class="kpi-value">${affiliates.length}</div>
            <div class="text-sm text-muted">${activeCount} aktiv</div></div>
        <div class="card kpi-card"><div class="kpi-label">Clicks gesamt</div><div class="kpi-value">${totalClicks}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Conversions</div><div class="kpi-value">${totalConversions}</div>
            <div class="text-sm text-muted">${totalClicks > 0 ? Math.round((totalConversions / totalClicks) * 100) : 0}% Rate</div></div>
        <div class="card kpi-card"><div class="kpi-label">Auszahlungen</div><div class="kpi-value">${H.formatEur(totalEarnings)}</div></div>
    </div>

    ${top.length ? `
    <div class="card mb-4">
        <div class="card-header"><h3>🏆 Top-10 Affiliates</h3></div>
        <div class="card-body" style="padding:0;">
            ${top.slice(0, 10).map((a, i) => `
                <div class="flex items-center gap-3" style="padding:12px 16px;border-bottom:1px solid var(--border);">
                    <span style="width:28px;height:28px;border-radius:50%;background:${i < 3 ? 'var(--warning)' : 'var(--bg-secondary)'};display:flex;align-items:center;justify-content:center;font-weight:700;font-size:13px;color:${i < 3 ? '#fff' : 'inherit'};">${i + 1}</span>
                    <div style="flex:1;"><span class="font-semibold text-sm">${H.esc(a.name || a.email || '')}</span></div>
                    <span class="text-sm text-muted">${a.total_conversions || 0} Conversions</span>
                    <span class="font-semibold text-sm">${H.formatEur(a.total_earnings || 0)}</span>
                </div>
            `).join('')}
        </div>
    </div>` : ''}

    <div class="flex justify-between items-center mb-4">
        <div class="flex gap-2">
            <input class="form-input" id="aff-search" placeholder="Suche..." style="max-width:250px;">
            <select class="form-select" id="aff-filter" style="max-width:140px;">
                <option value="">Alle Status</option><option value="active">Aktiv</option><option value="inactive">Inaktiv</option><option value="pending">Ausstehend</option>
            </select>
        </div>
        <button class="btn btn-secondary btn-sm" id="upload-assets-btn">📎 Werbematerial hochladen</button>
    </div>

    <div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Name</th><th>E-Mail</th><th>Code</th><th>Clicks</th><th>Conversions</th><th>Verdienst</th><th>Status</th><th>Aktion</th></tr></thead>
        <tbody id="aff-tbody">
            ${affiliates.map(a => `
                <tr data-search="${((a.name||'')+(a.email||'')+(a.affiliate_code||'')).toLowerCase()}" data-status="${a.status||''}">
                    <td class="font-semibold">${H.esc(a.name||'')}</td>
                    <td class="text-sm">${H.esc(a.email||'')}</td>
                    <td><code style="font-size:12px;background:var(--bg-secondary);padding:2px 6px;border-radius:4px;">${H.esc(a.affiliate_code||a.code||'')}</code></td>
                    <td class="text-sm">${a.total_clicks||0}</td>
                    <td class="text-sm">${a.total_conversions||0}</td>
                    <td class="text-sm font-semibold">${H.formatEur(a.total_earnings||0)}</td>
                    <td><span class="badge badge-${a.status==='active'?'success':a.status==='pending'?'warning':'danger'}">${a.status||'-'}</span></td>
                    <td>
                        <select class="form-select" style="width:auto;padding:4px 8px;font-size:12px;" data-id="${a.id}" onchange="(async()=>{await API.patch('/superadmin/affiliates/${a.id}',{status:this.value});Toast.success('Status geaendert!');})()">
                            <option value="active" ${a.status==='active'?'selected':''}>Aktiv</option>
                            <option value="inactive" ${a.status==='inactive'?'selected':''}>Inaktiv</option>
                            <option value="pending" ${a.status==='pending'?'selected':''}>Ausstehend</option>
                        </select>
                    </td>
                </tr>
            `).join('')||'<tr><td colspan="8" class="text-muted" style="text-align:center;padding:32px;">Keine Affiliates registriert</td></tr>'}
        </tbody>
    </table></div></div>`;

    function filterAff() {
        const q = document.getElementById('aff-search').value.toLowerCase();
        const status = document.getElementById('aff-filter').value;
        document.querySelectorAll('#aff-tbody tr').forEach(row => {
            const matchQ = !q || (row.dataset.search||'').includes(q);
            const matchS = !status || row.dataset.status === status;
            row.style.display = matchQ && matchS ? '' : 'none';
        });
    }
    document.getElementById('aff-search')?.addEventListener('input', filterAff);
    document.getElementById('aff-filter')?.addEventListener('change', filterAff);

    document.getElementById('upload-assets-btn')?.addEventListener('click', () => {
        Toast.info('Werbematerial-Upload kommt in der naechsten Version. Nutze vorerst den Datei-Upload im Admin-Panel.');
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

    const activeSSL = domains.filter(d => d.ssl_status === 'active').length;
    const pendingSSL = domains.filter(d => d.ssl_status === 'pending' || d.ssl_status === 'provisioning').length;
    const failedSSL = domains.filter(d => d.ssl_status === 'failed').length;
    const verified = domains.filter(d => d.dns_verified || d.verified).length;

    area.innerHTML = `
    <div class="kpi-grid mb-4">
        <div class="card kpi-card"><div class="kpi-label">Domains gesamt</div><div class="kpi-value">${domains.length}</div></div>
        <div class="card kpi-card"><div class="kpi-label">DNS verifiziert</div><div class="kpi-value" style="color:var(--success);">${verified}</div></div>
        <div class="card kpi-card"><div class="kpi-label">SSL aktiv</div><div class="kpi-value" style="color:var(--success);">${activeSSL}</div></div>
        <div class="card kpi-card"><div class="kpi-label">SSL fehlgeschlagen</div><div class="kpi-value" style="color:${failedSSL > 0 ? 'var(--danger)' : 'var(--text-muted)'};">${failedSSL}</div></div>
    </div>

    ${failedSSL > 0 ? `
    <div class="card mb-4" style="border-left:4px solid #EF4444;">
        <div class="card-body">
            <div class="text-sm" style="color:#EF4444;"><strong>⚠️ ${failedSSL} Domain(s) mit fehlgeschlagenem SSL.</strong> Bitte DNS-Eintraege pruefen und SSL-Retry starten.</div>
        </div>
    </div>` : ''}

    <div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Domain</th><th>WebApp</th><th>Slot</th><th>DNS</th><th>SSL-Status</th><th>Tenant</th><th>Erstellt</th><th>Aktion</th></tr></thead>
        <tbody>
            ${domains.map(d => `
                <tr>
                    <td class="font-semibold">${H.esc(d.domain||'')}</td>
                    <td class="text-sm">${H.esc(d.webapp_name||d.webapp_slug||'')}</td>
                    <td class="text-sm">${H.esc(d.slot||d.domain_slot||'primary')}</td>
                    <td><span class="badge badge-${d.dns_verified||d.verified?'success':'warning'}">${d.dns_verified||d.verified?'✓ Verifiziert':'⏳ Ausstehend'}</span></td>
                    <td><span class="badge badge-${d.ssl_status==='active'?'success':d.ssl_status==='failed'?'danger':'info'}">
                        ${d.ssl_status==='active'?'🔒 Aktiv':d.ssl_status==='failed'?'⚠️ Fehlgeschlagen':'⏳ '+(d.ssl_status||'Ausstehend')}
                    </span></td>
                    <td class="text-sm text-muted">${H.esc(d.tenant_name||'')}</td>
                    <td class="text-sm text-muted">${d.created_at?new Date(d.created_at).toLocaleDateString('de-DE'):'-'}</td>
                    <td>
                        <button class="btn btn-secondary btn-sm retry-ssl" data-id="${d.id}" ${d.ssl_status==='active'?'disabled':''}>🔄 SSL Retry</button>
                    </td>
                </tr>
            `).join('')||'<tr><td colspan="8" class="text-muted" style="text-align:center;padding:32px;">Keine Custom Domains registriert</td></tr>'}
        </tbody>
    </table></div></div>`;

    el.querySelectorAll('.retry-ssl').forEach(b => {
        b.addEventListener('click', async () => {
            b.disabled = true; b.textContent = '⏳ Wird versucht...';
            const res = await API.post(`/superadmin/domains/${b.dataset.id}/retry-ssl`);
            if (res) Toast.success('SSL-Provisioning gestartet! Kann einige Minuten dauern.');
            else Toast.error('SSL-Retry fehlgeschlagen.');
            setTimeout(() => Router.navigate('/superadmin/domains'), 2000);
        });
    });
}

// ═══════════════════════════════════════════════════
// #14 SUPERADMIN: DSGVO/COMPLIANCE
// ═══════════════════════════════════════════════════
async function PageSACompliance(_, el) {
    Layout.setTitle('DSGVO');
    el.innerHTML = '<h1 class="page-title">🛡️ DSGVO & Datenschutz</h1><div id="sa-compliance"><div class="skeleton" style="height:400px"></div></div>';

    const [deletions, consentStats] = await Promise.all([
        API.get('/superadmin/compliance/deletions'),
        API.get('/superadmin/compliance/consent-stats'),
    ]);

    const area = document.getElementById('sa-compliance');
    const requests = deletions?.requests || deletions?.deletions || [];
    const stats = consentStats?.stats || consentStats || {};
    const pendingCount = requests.filter(r => r.status === 'pending').length;

    area.innerHTML = `
    <div class="kpi-grid mb-4">
        <div class="card kpi-card"><div class="kpi-label">Loeschanfragen</div><div class="kpi-value">${requests.length}</div>
            <div class="text-sm text-muted">${pendingCount} offen</div></div>
        <div class="card kpi-card"><div class="kpi-label">TOS akzeptiert</div><div class="kpi-value">${stats.tos_accepted ?? stats.total_consents ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Datenschutz akz.</div><div class="kpi-value">${stats.privacy_accepted ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Marketing Opt-In</div><div class="kpi-value">${stats.marketing_optin ?? 0}</div></div>
    </div>

    <div class="tabs mb-4" id="compliance-tabs">
        <button class="tab active" data-tab="deletions">🗑️ Loeschanfragen${pendingCount > 0 ? ` <span class="badge badge-danger" style="font-size:11px;margin-left:4px;">${pendingCount}</span>` : ''}</button>
        <button class="tab" data-tab="consents">📊 Consent-Statistiken</button>
        <button class="tab" data-tab="export">📥 Datenexport</button>
    </div>
    <div id="compliance-content"></div>`;

    function renderTab(tab) {
        const tc = document.getElementById('compliance-content');
        switch(tab) {
            case 'deletions':
                tc.innerHTML = `
                ${pendingCount > 0 ? `<div class="card mb-4" style="border-left:4px solid #EF4444;"><div class="card-body"><div class="text-sm" style="color:#EF4444;"><strong>⚠️ ${pendingCount} offene Loeschanfragen</strong> — Muessen laut DSGVO innerhalb von 30 Tagen bearbeitet werden.</div></div></div>` : ''}
                <div class="card"><div class="table-wrap"><table>
                    <thead><tr><th>User</th><th>E-Mail</th><th>Tenant</th><th>Angefragt am</th><th>Status</th><th>Aktion</th></tr></thead>
                    <tbody>
                        ${requests.map(r => `
                            <tr>
                                <td class="font-semibold">${H.esc(r.user_name||r.name||'')}</td>
                                <td class="text-sm">${H.esc(r.email||'')}</td>
                                <td class="text-sm text-muted">${H.esc(r.tenant_name||'')}</td>
                                <td class="text-sm">${r.created_at?new Date(r.created_at).toLocaleDateString('de-DE'):'-'}</td>
                                <td><span class="badge badge-${r.status==='pending'?'warning':r.status==='completed'?'success':r.status==='rejected'?'danger':'neutral'}">${r.status==='pending'?'Offen':r.status==='completed'?'Geloescht':r.status==='rejected'?'Abgelehnt':r.status}</span></td>
                                <td>
                                    ${r.status === 'pending' ? `<div class="flex gap-2"><button class="btn btn-success btn-sm approve-del" data-id="${r.id}" title="Loeschung durchfuehren">✓ Loeschen</button><button class="btn btn-danger btn-sm reject-del" data-id="${r.id}" title="Ablehnen">✕</button></div>` : '<span class="text-muted text-sm">—</span>'}
                                </td>
                            </tr>
                        `).join('')||'<tr><td colspan="6" class="text-muted" style="text-align:center;padding:32px;">Keine Loeschanfragen</td></tr>'}
                    </tbody>
                </table></div></div>`;
                tc.querySelectorAll('.approve-del').forEach(b => { b.addEventListener('click', async () => { if (!confirm('ACHTUNG: Alle Daten dieses Users werden unwiderruflich geloescht. Fortfahren?')) return; b.disabled = true; await API.patch(`/superadmin/compliance/deletions/${b.dataset.id}`, { status: 'completed' }); Toast.success('Daten geloescht.'); Router.navigate('/superadmin/compliance'); }); });
                tc.querySelectorAll('.reject-del').forEach(b => { b.addEventListener('click', async () => { const reason = prompt('Grund fuer Ablehnung:'); if (!reason) return; await API.patch(`/superadmin/compliance/deletions/${b.dataset.id}`, { status: 'rejected', reason }); Toast.success('Anfrage abgelehnt.'); Router.navigate('/superadmin/compliance'); }); });
                break;
            case 'consents':
                tc.innerHTML = `
                <div class="grid-2 mb-4">
                    <div class="card"><div class="card-header"><h3>Consent-Verteilung</h3></div><div class="card-body">
                        <div class="flex justify-between items-center mb-3"><span class="text-sm">Nutzungsbedingungen (TOS)</span><span class="font-semibold">${stats.tos_accepted ?? 0} / ${stats.total_users ?? 0}</span></div>
                        <div style="background:var(--border);height:8px;border-radius:4px;overflow:hidden;margin-bottom:16px;"><div style="background:var(--success);height:100%;width:${stats.total_users ? Math.round(((stats.tos_accepted||0)/stats.total_users)*100) : 0}%;border-radius:4px;"></div></div>
                        <div class="flex justify-between items-center mb-3"><span class="text-sm">Datenschutzerklaerung</span><span class="font-semibold">${stats.privacy_accepted ?? 0} / ${stats.total_users ?? 0}</span></div>
                        <div style="background:var(--border);height:8px;border-radius:4px;overflow:hidden;margin-bottom:16px;"><div style="background:var(--primary);height:100%;width:${stats.total_users ? Math.round(((stats.privacy_accepted||0)/stats.total_users)*100) : 0}%;border-radius:4px;"></div></div>
                        <div class="flex justify-between items-center mb-3"><span class="text-sm">Marketing-Einwilligung</span><span class="font-semibold">${stats.marketing_optin ?? 0} / ${stats.total_users ?? 0}</span></div>
                        <div style="background:var(--border);height:8px;border-radius:4px;overflow:hidden;"><div style="background:var(--warning);height:100%;width:${stats.total_users ? Math.round(((stats.marketing_optin||0)/stats.total_users)*100) : 0}%;border-radius:4px;"></div></div>
                    </div></div>
                    <div class="card"><div class="card-header"><h3>DSGVO-Uebersicht</h3></div><div class="card-body">
                        <div class="flex justify-between items-center mb-3 pb-3" style="border-bottom:1px solid var(--border);"><span class="text-sm">Registrierte Nutzer</span><span class="font-semibold">${stats.total_users ?? 0}</span></div>
                        <div class="flex justify-between items-center mb-3 pb-3" style="border-bottom:1px solid var(--border);"><span class="text-sm">AVV-Vertraege (Tenants)</span><span class="font-semibold">${stats.avv_signed ?? '—'}</span></div>
                        <div class="flex justify-between items-center mb-3 pb-3" style="border-bottom:1px solid var(--border);"><span class="text-sm">Offene Loeschanfragen</span><span class="font-semibold" style="color:${pendingCount > 0 ? 'var(--danger)' : 'inherit'};">${pendingCount}</span></div>
                        <div class="flex justify-between items-center"><span class="text-sm">Letzte Datenschutz-Aktualisierung</span><span class="text-sm text-muted">${stats.last_privacy_update || '—'}</span></div>
                    </div></div>
                </div>`;
                break;
            case 'export':
                tc.innerHTML = `
                <div class="card"><div class="card-header"><h3>📥 Datenexport fuer einen User</h3></div><div class="card-body">
                    <p class="text-sm text-muted mb-4">Gemaess Art. 20 DSGVO hat jeder Nutzer das Recht auf Datenportabilitaet.</p>
                    <div class="form-group"><label class="form-label">User-ID</label><div class="flex gap-2"><input class="form-input" id="export-uid" type="number" placeholder="User-ID eingeben" style="max-width:200px;"><button class="btn btn-primary" id="trigger-export">📥 Export starten</button></div></div>
                    <div id="export-result"></div>
                </div></div>`;
                document.getElementById('trigger-export')?.addEventListener('click', async () => {
                    const uid = document.getElementById('export-uid')?.value?.trim();
                    if (!uid) { Toast.error('Bitte User-ID eingeben'); return; }
                    const btn = document.getElementById('trigger-export');
                    btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> Exportiere...';
                    const res = await API.post(`/superadmin/compliance/data-export/${uid}`);
                    btn.disabled = false; btn.textContent = '📥 Export starten';
                    if (res?.data || res?.export_data) {
                        const exportData = res.data || res.export_data;
                        const blob = new Blob([JSON.stringify(exportData, null, 2)], { type: 'application/json' });
                        const url = URL.createObjectURL(blob);
                        const a = document.createElement('a'); a.href = url; a.download = `user-${uid}-export.json`; a.click();
                        Toast.success('Daten exportiert!');
                    } else if (res) { Toast.success('Export angefordert — wird per E-Mail zugestellt.'); }
                });
                break;
        }
    }

    document.getElementById('compliance-tabs').addEventListener('click', (e) => {
        if (!e.target.classList.contains('tab')) return;
        document.querySelectorAll('#compliance-tabs .tab').forEach(t => t.classList.remove('active'));
        e.target.classList.add('active');
        renderTab(e.target.dataset.tab);
    });

    renderTab('deletions');
}

// ═══════════════════════════════════════════════════
// #15 SUPERADMIN: LAUNCH-CHECK
// API: GET /superadmin/launch/checklist, GET /superadmin/launch/readiness
// ═══════════════════════════════════════════════════
async function PageSALaunch(_, el) {
    Layout.setTitle('Launch-Check');
    el.innerHTML = '<h1 class="page-title">🚀 Launch-Readiness</h1><div id="sa-launch"><div class="skeleton" style="height:400px"></div></div>';

    const [checklist, readiness] = await Promise.all([
        API.get('/superadmin/launch/checklist'),
        API.get('/superadmin/launch/readiness'),
    ]);

    const area = document.getElementById('sa-launch');
    const items = checklist?.items || checklist?.checklist || [];
    const score = readiness?.score ?? readiness?.readiness_score ?? null;
    const issues = readiness?.issues || readiness?.warnings || [];

    // Fallback: client-seitige Checkliste wenn API noch keine Daten liefert
    const defaultChecklist = [
        { category: 'Infrastruktur', label: 'Server laeuft (Health-Check OK)', check: 'health', key: 'server_health' },
        { category: 'Infrastruktur', label: 'SSL-Zertifikat aktiv', check: 'ssl', key: 'ssl_active' },
        { category: 'Infrastruktur', label: 'MCP Bridge erreichbar', check: 'mcp', key: 'mcp_bridge' },
        { category: 'Infrastruktur', label: 'Cronjobs eingerichtet', check: 'cron', key: 'cronjobs' },
        { category: 'Payment', label: 'Stripe-Keys konfiguriert', check: 'stripe', key: 'stripe_keys' },
        { category: 'Payment', label: 'Stripe-Webhook registriert', check: 'stripe_wh', key: 'stripe_webhook' },
        { category: 'Payment', label: 'Digistore24-Produkte angelegt', check: 'digi', key: 'digistore_products' },
        { category: 'Payment', label: 'Digistore24-IPN konfiguriert', check: 'digi_ipn', key: 'digistore_ipn' },
        { category: 'Content', label: 'Credit-Pakete vorhanden', check: 'credits', key: 'credit_packages' },
        { category: 'Content', label: 'Credit-Kosten definiert', check: 'costs', key: 'credit_costs' },
        { category: 'Content', label: 'Legal Pages vorhanden (Impressum, AGB, Datenschutz)', check: 'legal', key: 'legal_pages' },
        { category: 'Sicherheit', label: 'APP_DEBUG=false', check: 'debug', key: 'debug_off' },
        { category: 'Sicherheit', label: 'SuperAdmin-Account existiert', check: 'sa', key: 'superadmin_exists' },
        { category: 'Monitoring', label: 'UptimeRobot konfiguriert', check: 'uptime', key: 'uptime_monitor' },
        { category: 'Monitoring', label: 'Error-Logging aktiv', check: 'logging', key: 'error_logging' },
    ];

    const checkItems = items.length ? items : defaultChecklist;

    // Score berechnen (Fallback: aus Readiness-Daten)
    const passedItems = checkItems.filter(i => i.passed || i.status === 'ok' || i.status === true);
    const displayScore = score !== null ? score : Math.round((passedItems.length / checkItems.length) * 100);
    const scoreColor = displayScore >= 90 ? '#22C55E' : displayScore >= 70 ? '#F59E0B' : '#EF4444';
    const scoreEmoji = displayScore >= 90 ? '🟢' : displayScore >= 70 ? '🟡' : '🔴';

    // Nach Kategorie gruppieren
    const categories = {};
    checkItems.forEach(item => {
        const cat = item.category || 'Allgemein';
        if (!categories[cat]) categories[cat] = [];
        categories[cat].push(item);
    });

    area.innerHTML = `
    <div class="kpi-grid mb-4">
        <div class="card kpi-card" style="text-align:center;">
            <div class="kpi-label">Readiness-Score</div>
            <div class="kpi-value" style="font-size:48px;color:${scoreColor};">${scoreEmoji} ${displayScore}%</div>
            <div class="text-sm text-muted">${passedItems.length} / ${checkItems.length} Checks bestanden</div>
        </div>
        <div class="card kpi-card"><div class="kpi-label">Status</div>
            <div class="kpi-value" style="font-size:24px;">${displayScore >= 90 ? '✅ Launch-Ready' : displayScore >= 70 ? '⚠️ Fast fertig' : '🚧 In Arbeit'}</div>
            <div class="text-sm text-muted">${displayScore >= 90 ? 'Plattform ist bereit fuer Go-Live!' : 'Offene Punkte muessen noch erledigt werden.'}</div>
        </div>
    </div>

    ${issues.length ? `
    <div class="card mb-4" style="border-left:4px solid #F59E0B;">
        <div class="card-header"><h3>⚠️ Offene Punkte</h3></div>
        <div class="card-body">
            ${issues.map(i => `<div class="flex items-center gap-2 mb-2"><span style="color:#F59E0B;">⚠️</span><span class="text-sm">${H.esc(typeof i === 'string' ? i : i.message || i.label || '')}</span></div>`).join('')}
        </div>
    </div>` : ''}

    ${Object.entries(categories).map(([cat, catItems]) => `
    <div class="card mb-4">
        <div class="card-header"><h3>${cat}</h3></div>
        <div class="card-body" style="padding:0;">
            ${catItems.map(item => {
                const passed = item.passed || item.status === 'ok' || item.status === true;
                return `
                <div class="flex items-center gap-3" style="padding:12px 16px;border-bottom:1px solid var(--border);">
                    <span style="font-size:18px;">${passed ? '✅' : '❌'}</span>
                    <span class="text-sm" style="flex:1;${passed ? '' : 'color:var(--danger);font-weight:500;'}">${H.esc(item.label || item.name || item.check || '')}</span>
                    ${item.hint && !passed ? `<span class="text-sm text-muted">${H.esc(item.hint)}</span>` : ''}
                </div>`;
            }).join('')}
        </div>
    </div>`).join('')}

    <div class="card" style="text-align:center;padding:32px;">
        <h3 class="mb-3">Bereit fuer den Launch?</h3>
        <p class="text-sm text-muted mb-4">Stelle sicher, dass alle Checks bestanden sind, bevor du live gehst.</p>
        <div class="flex gap-3 justify-center">
            <button class="btn btn-secondary" onclick="Router.navigate('/superadmin/launch');">🔄 Erneut pruefen</button>
            ${displayScore >= 90 ? `<button class="btn btn-primary btn-lg" id="go-live-btn">🚀 Go Live!</button>` : ''}
        </div>
    </div>`;

    document.getElementById('go-live-btn')?.addEventListener('click', async () => {
        if (!confirm('Plattform wirklich live schalten? Maintenance Mode wird deaktiviert und die Plattform ist oeffentlich zugaenglich.')) return;
        await API.patch('/superadmin/settings', { maintenance_mode: 'false' });
        Toast.success('🎉 Plattform ist LIVE! Herzlichen Glueckwunsch!');
    });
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
Router.add('/superadmin/settings', PageSASettings, { auth: true, superadmin: true });
Router.add('/superadmin/audit', PageSAAudit, { auth: true, superadmin: true });
Router.add('/superadmin/affiliates', PageSAAffiliates, { auth: true, superadmin: true });
Router.add('/superadmin/domains', PageSADomains, { auth: true, superadmin: true });
Router.add('/superadmin/compliance', PageSACompliance, { auth: true, superadmin: true });
Router.add('/superadmin/launch', PageSALaunch, { auth: true, superadmin: true });