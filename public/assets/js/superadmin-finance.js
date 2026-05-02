/**
 * glulando — SuperAdmin Finance v3.6
 * v3.6: FIX — API.delete existiert nicht, nur API.del → Löschen ging silent kaputt.
 * v3.5: + Route-Alias /superadmin/finance → PageSARevenue
 *       (Lite-Sidebar "Plans & Billing" verlinkt auf /finance, war 404)
 * v3.4: Delete-Button pro Transaktion (+ Bestätigung)
 * v3.3: lokale fmtEur() statt H.formatEur
 * v3.2: H als Höhe überschrieb globalen H-Helper
 * v3.1: Revenue Chart (30d Sparkline)
 */

const fmtEur = (n) => {
    const v = Number(n) || 0;
    try { return v.toLocaleString('de-DE', { style: 'currency', currency: 'EUR', maximumFractionDigits: 2 }); }
    catch (e) { return '€ ' + v.toFixed(2); }
};

// ═══ VERTRAEGE ═══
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

// ═══ CREDITS ═══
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

// ═══ REVENUE ═══
function renderRevenueChart(chart) {
    if (!Array.isArray(chart) || chart.length === 0) return '';
    const max = Math.max(1, ...chart.map(c => +c.amount || 0));
    const W = 600, CH = 120, P = 8;
    const step = (W - P * 2) / Math.max(1, chart.length - 1);
    const pts = chart.map((c, i) => {
        const x = P + i * step;
        const y = CH - P - ((+c.amount || 0) / max) * (CH - P * 2);
        return `${x.toFixed(1)},${y.toFixed(1)}`;
    }).join(' ');
    const polyArea = `${P},${CH - P} ${pts} ${(P + (chart.length - 1) * step).toFixed(1)},${CH - P}`;
    const total = chart.reduce((s, c) => s + (+c.amount || 0), 0);
    return `
    <div class="card mb-4">
      <div class="card-header flex justify-between items-center">
        <h3>Revenue letzte 30 Tage</h3>
        <span class="text-sm text-muted">${fmtEur(total)}</span>
      </div>
      <div class="card-body" style="padding:8px 12px 12px;">
        <svg viewBox="0 0 ${W} ${CH}" preserveAspectRatio="none" style="width:100%;height:120px;display:block;">
          <defs>
            <linearGradient id="rvGrad" x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" stop-color="#10B981" stop-opacity="0.35"/>
              <stop offset="100%" stop-color="#10B981" stop-opacity="0"/>
            </linearGradient>
          </defs>
          <polygon points="${polyArea}" fill="url(#rvGrad)"/>
          <polyline points="${pts}" fill="none" stroke="#10B981" stroke-width="2" stroke-linejoin="round" stroke-linecap="round"/>
        </svg>
      </div>
    </div>`;
}

async function PageSARevenue(_, el) {
    Layout.setTitle('Plans & Billing');
    el.innerHTML = '<h1 class="page-title">💵 Plans & Billing</h1><div id="sa-revenue"><div class="skeleton" style="height:400px"></div></div>';
    const area = document.getElementById('sa-revenue');

    async function load() {
        let data;
        try { data = await API.get('/superadmin/billing/revenue'); }
        catch (e) {
            area.innerHTML = `<div class="empty-state"><div class="icon">⚠️</div><h3>Revenue-Daten konnten nicht geladen werden</h3><p class="text-sm text-muted">${H.esc(e?.message || 'Fehler beim Abruf')}</p></div>`;
            return;
        }
        if (!data) { area.innerHTML = '<div class="empty-state"><div class="icon">💵</div><h3>Revenue-Daten nicht verfuegbar</h3></div>'; return; }

        const tx = data.transactions || data.recent_transactions || [];
        const chart = data.chart_30d || [];

        area.innerHTML = `
        <div class="kpi-grid mb-4">
            <div class="card kpi-card"><div class="kpi-label">MRR</div><div class="kpi-value">${fmtEur(data.mrr??0)}</div></div>
            <div class="card kpi-card"><div class="kpi-label">ARR</div><div class="kpi-value">${fmtEur(data.arr??0)}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Gesamtumsatz</div><div class="kpi-value">${fmtEur(data.lifetime_revenue??data.total??0)}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Kunden</div><div class="kpi-value">${data.total_customers??data.paying_customers??0}</div></div>
        </div>
        ${renderRevenueChart(chart)}
        <h2 class="font-semibold mb-3">Letzte Transaktionen</h2>
        <div class="card"><div class="table-wrap"><table>
            <thead><tr><th>Datum</th><th>Kunde</th><th>Produkt / Plan</th><th>Betrag</th><th>Status</th><th style="width:48px;"></th></tr></thead>
            <tbody>${tx.map(t=>`<tr>
                <td class="text-sm">${t.created_at?new Date(t.created_at).toLocaleDateString('de-DE'):'-'}</td>
                <td><div class="font-semibold">${H.esc(t.tenant_name||'—')}</div>${t.email?`<div class="text-sm text-muted">${H.esc(t.email)}</div>`:''}</td>
                <td class="text-sm">${H.esc(t.plan||'—')}</td>
                <td class="font-semibold">${fmtEur(t.amount??0)}</td>
                <td><span class="badge badge-${t.status==='completed'?'success':t.status==='pending'?'warning':t.status==='refunded'?'danger':'neutral'}">${t.status||'-'}</span></td>
                <td>${t.id?`<button class="btn btn-ghost btn-sm tx-delete" data-id="${t.id}" title="Transaktion löschen" style="color:#EF4444;padding:4px 8px;">🗑</button>`:''}</td>
            </tr>`).join('')||'<tr><td colspan="6" class="text-muted" style="text-align:center;padding:32px;">Keine Transaktionen</td></tr>'}</tbody>
        </table></div></div>`;

        area.querySelectorAll('.tx-delete').forEach(b => {
            b.addEventListener('click', async (e) => {
                e.preventDefault();
                const id = b.dataset.id;
                if (!id) return;
                if (!confirm('Diesen Eintrag unwiderruflich löschen?')) return;
                b.disabled = true;
                try {
                    const res = await API.del(`/superadmin/billing/transactions/${id}`);
                    if (res === null) { b.disabled = false; return; }
                    if (typeof Toast !== 'undefined') Toast.success('Eintrag gelöscht');
                    await load();
                } catch (err) {
                    if (typeof Toast !== 'undefined') Toast.error('Löschen fehlgeschlagen');
                    else alert('Löschen fehlgeschlagen: ' + (err?.message || ''));
                    b.disabled = false;
                }
            });
        });
    }
    await load();
}

Router.add('/superadmin/contracts', PageSAContracts, { auth: true, superadmin: true });
Router.add('/superadmin/credits', PageSACredits, { auth: true, superadmin: true });
Router.add('/superadmin/revenue', PageSARevenue, { auth: true, superadmin: true });
Router.add('/superadmin/finance', PageSARevenue, { auth: true, superadmin: true });
