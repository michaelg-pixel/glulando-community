/**
 * glulando — SuperAdmin DSGVO / Compliance v1
 * Datenexport-Requests, Löschanträge, Consent-Übersicht
 */

async function PageSACompliance(_, el) {
    Layout.setTitle('DSGVO & Compliance');
    el.innerHTML = `
    <h1 class="page-title">🛡️ DSGVO & Datenschutz</h1>
    <div class="tabs mb-4" id="dsgvo-tabs">
        <button class="tab active" data-tab="requests">Löschanträge</button>
        <button class="tab" data-tab="exports">Datenexporte</button>
        <button class="tab" data-tab="consents">Consent-Übersicht</button>
    </div>
    <div id="dsgvo-area"><div class="skeleton" style="height:300px"></div></div>`;

    async function renderTab(tab) {
        const area = document.getElementById('dsgvo-area');
        area.innerHTML = '<div class="skeleton" style="height:200px"></div>';

        if (tab === 'requests') {
            const data = await API.get('/superadmin/compliance/delete-requests');
            const reqs = data?.requests || [];
            const pending = reqs.filter(r => r.status === 'pending').length;

            area.innerHTML = `
            <div class="kpi-grid mb-4">
                <div class="card kpi-card"><div class="kpi-label">Gesamt</div><div class="kpi-value">${reqs.length}</div></div>
                <div class="card kpi-card" style="border-left:4px solid #F59E0B;"><div class="kpi-label">Ausstehend</div><div class="kpi-value" style="color:#F59E0B;">${pending}</div></div>
                <div class="card kpi-card"><div class="kpi-label">Erledigt</div><div class="kpi-value">${reqs.length - pending}</div></div>
            </div>
            ${reqs.length ? `<div class="card"><div class="table-wrap"><table>
                <thead><tr><th>Datum</th><th>User</th><th>E-Mail</th><th>Tenant</th><th>Status</th><th>Aktion</th></tr></thead>
                <tbody>${reqs.map(r => `<tr>
                    <td class="text-sm">${r.created_at ? new Date(r.created_at).toLocaleDateString('de-DE') : '—'}</td>
                    <td class="text-sm font-semibold">${H.esc(r.user_name || '')}</td>
                    <td class="text-sm">${H.esc(r.email || '')}</td>
                    <td class="text-sm">${H.esc(r.tenant_name || '—')}</td>
                    <td><span class="badge badge-${r.status==='pending'?'warning':r.status==='completed'?'success':'neutral'}">${r.status==='pending'?'Ausstehend':r.status==='completed'?'Erledigt':r.status}</span></td>
                    <td>${r.status==='pending'?`<button class="btn btn-danger btn-sm exec-del" data-id="${r.id}">Löschen ausführen</button><button class="btn btn-ghost btn-sm reject-del ml-1" data-id="${r.id}">Ablehnen</button>`:''}</td>
                </tr>`).join('')}</tbody>
            </table></div></div>` : '<div class="empty-state"><div class="icon">✅</div><h3>Keine Löschanträge</h3></div>'}`;

            area.querySelectorAll('.exec-del').forEach(b => {
                b.addEventListener('click', async () => {
                    if (!confirm('ACHTUNG: Alle User-Daten werden unwiderruflich gelöscht. Fortfahren?')) return;
                    b.disabled = true;
                    const res = await API.post(`/superadmin/compliance/delete-requests/${b.dataset.id}/execute`);
                    if (res) { Toast.success('Daten gelöscht.'); renderTab('requests'); }
                    else b.disabled = false;
                });
            });
            area.querySelectorAll('.reject-del').forEach(b => {
                b.addEventListener('click', async () => {
                    await API.patch(`/superadmin/compliance/delete-requests/${b.dataset.id}`, { status: 'rejected' });
                    Toast.info('Antrag abgelehnt.'); renderTab('requests');
                });
            });
        }

        if (tab === 'exports') {
            const data = await API.get('/superadmin/compliance/export-logs');
            const logs = data?.logs || [];
            area.innerHTML = `
            <div class="flex justify-between items-center mb-4">
                <h3>Datenexport-Protokoll</h3>
                <button class="btn btn-primary btn-sm" id="trigger-export">${icon('download')} Plattform-Export auslösen</button>
            </div>
            ${logs.length ? `<div class="card"><div class="table-wrap"><table>
                <thead><tr><th>Datum</th><th>Typ</th><th>User/Tenant</th><th>Status</th><th>Download</th></tr></thead>
                <tbody>${logs.map(l => `<tr>
                    <td class="text-sm">${l.created_at ? new Date(l.created_at).toLocaleDateString('de-DE') : '—'}</td>
                    <td class="text-sm">${H.esc(l.type || 'user_export')}</td>
                    <td class="text-sm">${H.esc(l.target_name || '')}</td>
                    <td><span class="badge badge-${l.status==='ready'?'success':'warning'}">${l.status==='ready'?'Bereit':l.status}</span></td>
                    <td>${l.download_url?`<a href="${l.download_url}" class="btn btn-ghost btn-sm" download>📥</a>`:'—'}</td>
                </tr>`).join('')}</tbody>
            </table></div></div>` : '<div class="empty-state"><div class="icon">📥</div><h3>Keine Exporte</h3></div>'}`;

            document.getElementById('trigger-export')?.addEventListener('click', async () => {
                Toast.info('Export wird erstellt...');
                const res = await API.post('/superadmin/compliance/export');
                if (res) Toast.success('Export gestartet! Kann einige Minuten dauern.');
            });
        }

        if (tab === 'consents') {
            const data = await API.get('/superadmin/compliance/consent-stats');
            const stats = data?.stats || {};
            area.innerHTML = `
            <div class="kpi-grid mb-4">
                <div class="card kpi-card"><div class="kpi-label">Cookie-Consent</div><div class="kpi-value">${stats.cookie_accepted || 0} / ${stats.cookie_total || 0}</div></div>
                <div class="card kpi-card"><div class="kpi-label">Marketing-Consent</div><div class="kpi-value">${stats.marketing_accepted || 0}</div></div>
                <div class="card kpi-card"><div class="kpi-label">Telefonie-Consent</div><div class="kpi-value">${stats.telephony_accepted || 0}</div></div>
            </div>
            <div class="card">
                <div class="card-body text-sm">
                    <p><strong>Rechtsgrundlagen aktiv:</strong></p>
                    <ul style="margin:8px 0 0 20px;list-style:disc;">
                        <li>Art. 6(1)(a) DSGVO — Einwilligung (Cookie-Banner, Marketing)</li>
                        <li>Art. 6(1)(b) DSGVO — Vertragserfüllung (Account, Credits)</li>
                        <li>Art. 6(1)(f) DSGVO — Berechtigtes Interesse (Analytics, Security)</li>
                    </ul>
                </div>
            </div>`;
        }
    }

    document.getElementById('dsgvo-tabs')?.addEventListener('click', (e) => {
        if (!e.target.classList.contains('tab')) return;
        document.querySelectorAll('#dsgvo-tabs .tab').forEach(t => t.classList.remove('active'));
        e.target.classList.add('active');
        renderTab(e.target.dataset.tab);
    });

    renderTab('requests');
}

Router.add('/superadmin/compliance', PageSACompliance, { auth: true, superadmin: true });
