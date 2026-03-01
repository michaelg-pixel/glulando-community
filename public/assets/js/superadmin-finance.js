/**
 * glulando — SuperAdmin Finance v3.0
 * Verträge, Credits, Revenue Dashboard.
 * Abhängig von: superadmin-core.js (PLANS, planBadge)
 */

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
    ${unsigned.length?`<div class="card mb-4" style="border-left:4px solid #F59E0B;"><div class="card-header"><h3>⚠️ Ohne Vertrag</h3></div><div class="card-body">${unsigned.map(u=>`<div class="flex justify-between items-center mb-2"><span>${H.esc(u.name)} — ${H.esc(u.owner_email||'')}</span><span class="badge badge-warning">${u.status}</span></div>`).join('')}</div></div>`:''}
    <div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Kunde</th><th>Typ</th><th>Status</th><th>Von</th><th>Erstellt</th></tr></thead>
        <tbody>${contracts.map(c=>`<tr>
            <td class="font-semibold">${H.esc(c.tenant_name||'')}</td>
            <td><span class="badge badge-neutral">${c.type||'-'}</span></td>
            <td><span class="badge badge-${c.signed_at?'success':'warning'}">${c.signed_at?'Signed':'Offen'}</span></td>
            <td class="text-sm">${H.esc(c.first_name||c.signed_by_email||'-')}</td>
            <td class="text-sm text-muted">${c.created_at?new Date(c.created_at).toLocaleDateString('de-DE'):'-'}</td>
        </tr>`).join('')||'<tr><td colspan="5" class="text-muted" style="text-align:center;padding:32px;">Keine Vertraege</td></tr>'}</tbody>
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
        <thead><tr><th>WebApp</th><th>Tenant</th><th>Balance</th><th>Verbrauch</th><th>Gekauft</th><th>Aktion</th></tr></thead>
        <tbody>${credits.map(w=>`<tr>
            <td class="font-semibold">${H.esc(w.webapp_name||w.slug||'')}</td>
            <td class="text-sm">${H.esc(w.tenant_name||'')}</td>
            <td><span class="badge badge-${(w.balance??0)>100?'success':(w.balance??0)>0?'warning':'danger'}">${w.balance??0}</span></td>
            <td class="text-muted">${w.usage_30d??0}</td>
            <td class="text-muted">${w.purchased_30d??0}</td>
            <td><button class="btn btn-ghost btn-sm adjust-credits" data-id="${w.webapp_id}">+/-</button></td>
        </tr>`).join('')||'<tr><td colspan="6" class="text-muted" style="text-align:center;padding:32px;">Keine Daten</td></tr>'}</tbody>
    </table></div></div>`;

    el.querySelectorAll('.adjust-credits').forEach(b => {
        b.addEventListener('click', async () => {
            const a = prompt('Credits (+/-)');
            if (!a || isNaN(a)) return;
            const r = prompt('Grund:', 'Manuelle Anpassung');
            if (!r) return;
            await API.post('/superadmin/credits/adjust', { webapp_id: parseInt(b.dataset.id), amount: parseInt(a), reason: r });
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
    const data = await API.get('/superadmin/billing/revenue');
    const area = document.getElementById('sa-revenue');

    if (!data) { area.innerHTML = '<div class="empty-state"><div class="icon">💵</div><h3>Revenue-Daten nicht verfuegbar</h3></div>'; return; }

    area.innerHTML = `
    <div class="kpi-grid mb-4">
        <div class="card kpi-card"><div class="kpi-label">MRR</div><div class="kpi-value">${H.formatEur(data.mrr??0)}</div></div>
        <div class="card kpi-card"><div class="kpi-label">ARR</div><div class="kpi-value">${H.formatEur(data.arr??0)}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Gesamtumsatz</div><div class="kpi-value">${H.formatEur(data.lifetime_revenue??data.lifetime_total??data.total??0)}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Kunden</div><div class="kpi-value">${data.total_customers??data.paying_customers??0}</div></div>
    </div>
    <h2 class="font-semibold mb-3">Letzte Transaktionen</h2>
    <div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Datum</th><th>Kunde</th><th>Plan</th><th>Betrag</th><th>Status</th></tr></thead>
        <tbody>${(data.transactions||data.recent_transactions||[]).map(t=>`<tr>
            <td class="text-sm">${t.created_at?new Date(t.created_at).toLocaleDateString('de-DE'):'-'}</td>
            <td class="font-semibold">${H.esc(t.tenant_name||t.email||'')}</td>
            <td>${planBadge(t.plan||t.type||'starter')}</td>
            <td class="font-semibold">${H.formatEur(t.amount??t.amount_eur??0)}</td>
            <td><span class="badge badge-${t.status==='completed'?'success':t.status==='pending'?'warning':'neutral'}">${t.status||'-'}</span></td>
        </tr>`).join('')||'<tr><td colspan="5" class="text-muted" style="text-align:center;padding:32px;">Keine Transaktionen</td></tr>'}</tbody>
    </table></div></div>`;
}

// Routes
Router.add('/superadmin/contracts', PageSAContracts, { auth: true, superadmin: true });
Router.add('/superadmin/credits', PageSACredits, { auth: true, superadmin: true });
Router.add('/superadmin/revenue', PageSARevenue, { auth: true, superadmin: true });
