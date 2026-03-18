/**
 * glulando — SuperAdmin Contracts v1.0
 * AV-Verträge & TOS Übersicht für SuperAdmin
 */

async function PageSAContracts(_, el) {
    Layout.setTitle('Vertraege');
    el.innerHTML = `<div class="flex justify-between items-center mb-4" style="flex-wrap:wrap;gap:12px;">
        <h1 class="page-title" style="margin:0">Vertraege</h1>
        <div class="flex gap-2" id="contract-actions"></div>
    </div>
    <div id="contract-stats" class="kpi-grid mb-4"></div>
    <div id="unsigned-section"></div>
    <div id="contracts-list"><div class="skeleton" style="height:300px"></div></div>`;

    const data = await API.get('/superadmin/contracts');
    if (!data) return;

    const contracts = data.contracts || [];
    const unsigned = data.unsigned_tenants || [];

    // Stats
    const tos = contracts.filter(c => c.type === 'tos').length;
    const avv = contracts.filter(c => c.type === 'data_processing').length;
    const sa = contracts.filter(c => c.type === 'service_agreement').length;

    document.getElementById('contract-stats').innerHTML = `
        <div class="card kpi-card"><div class="kpi-label">AGB / TOS</div><div class="kpi-value">${tos}</div></div>
        <div class="card kpi-card"><div class="kpi-label">AV-Vertraege (AVV)</div><div class="kpi-value">${avv}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Service Agreements</div><div class="kpi-value">${sa}</div></div>
        <div class="card kpi-card"><div class="kpi-label" style="color:var(--danger,#ef4444);">Ohne Vertrag</div><div class="kpi-value" style="color:var(--danger,#ef4444);">${unsigned.length}</div></div>`;

    // Unsigned tenants warning
    const uSec = document.getElementById('unsigned-section');
    if (unsigned.length > 0) {
        uSec.innerHTML = `<div class="card mb-4" style="border-left:4px solid var(--danger,#ef4444);">
            <div class="card-header flex justify-between items-center" style="flex-wrap:wrap;gap:8px;">
                <h3 style="margin:0;">⚠️ Kunden ohne Vertrag (${unsigned.length})</h3>
                <button class="btn btn-sm btn-primary" id="remind-all-btn">Alle erinnern</button>
            </div>
            <div class="card-body">
                <div class="table-wrap"><table>
                    <thead><tr><th>Kunde</th><th>E-Mail</th><th>Status</th></tr></thead>
                    <tbody>${unsigned.map(u => `<tr>
                        <td class="font-semibold">${H.esc(u.name)}</td>
                        <td>${H.esc(u.owner_email || '-')}</td>
                        <td><span class="badge ${u.status === 'active' ? 'badge-success' : 'badge-danger'}">${u.status}</span></td>
                    </tr>`).join('')}</tbody>
                </table></div>
            </div>
        </div>`;
        document.getElementById('remind-all-btn')?.addEventListener('click', async () => {
            const ids = unsigned.map(u => u.id);
            const res = await API.post('/superadmin/contracts/remind', { tenant_ids: ids });
            if (res) Toast.success(res.message || 'Erinnerungen gesendet');
        });
    }

    // Contracts table
    const list = document.getElementById('contracts-list');
    if (!contracts.length) {
        list.innerHTML = `<div class="empty-state"><div class="icon">📄</div>
            <h3>Noch keine Vertraege</h3>
            <p class="text-muted">Vertraege werden automatisch erstellt, wenn sich Admins ueber /signup registrieren.</p>
        </div>`;
        return;
    }

    const typeLabels = { tos: 'AGB', data_processing: 'AVV', service_agreement: 'Service' };
    const typeColors = { tos: 'info', data_processing: 'success', service_agreement: 'warning' };

    list.innerHTML = `<div class="card"><div class="card-header"><h3 style="margin:0;">Alle Vertraege (${contracts.length})</h3></div>
        <div class="card-body" style="padding:0;"><div class="table-wrap"><table>
            <thead><tr>
                <th>Kunde</th>
                <th>Typ</th>
                <th>Version</th>
                <th>Unterzeichnet von</th>
                <th>IP</th>
                <th>Datum</th>
            </tr></thead>
            <tbody>${contracts.map(c => {
                const type = typeLabels[c.type] || c.type;
                const color = typeColors[c.type] || 'neutral';
                const signer = c.first_name ? (c.first_name + ' ' + (c.last_name || '')).trim() : (c.signed_by_email || '-');
                const date = c.signed_at ? new Date(c.signed_at).toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '-';
                return `<tr>
                    <td class="font-semibold">${H.esc(c.tenant_name || '-')}</td>
                    <td><span class="badge badge-${color}">${type}</span></td>
                    <td class="text-muted">${H.esc(c.version || '-')}</td>
                    <td>${H.esc(signer)}</td>
                    <td class="text-muted text-sm" style="font-family:monospace;">${H.esc(c.ip_address || '-')}</td>
                    <td class="text-sm">${date}</td>
                </tr>`;
            }).join('')}</tbody>
        </table></div></div>
    </div>`;
}

// Route registrieren
Router.add('/superadmin/contracts', PageSAContracts, { auth: true, superadmin: true });
