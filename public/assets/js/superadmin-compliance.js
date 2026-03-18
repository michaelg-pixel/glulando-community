/**
 * glulando — SuperAdmin DSGVO / Compliance v2
 * Löschanträge, Datenexport (per User), Consent-Übersicht
 * Endpoints aligned with ComplianceController
 */

async function PageSACompliance(_, el) {
    Layout.setTitle('DSGVO & Compliance');
    el.innerHTML = `
    <h1 class="page-title">🛡️ DSGVO & Datenschutz</h1>
    <div class="tabs mb-4" id="dsgvo-tabs">
        <button class="tab active" data-tab="requests">Löschanträge</button>
        <button class="tab" data-tab="exports">Datenexport</button>
        <button class="tab" data-tab="consents">Consent-Übersicht</button>
    </div>
    <div id="dsgvo-area"><div class="skeleton" style="height:300px"></div></div>`;

    async function renderTab(tab) {
        const area = document.getElementById('dsgvo-area');
        if (!area) return;
        area.innerHTML = '<div class="skeleton" style="height:200px"></div>';

        if (tab === 'requests') await renderDeletions(area);
        if (tab === 'exports') renderExports(area);
        if (tab === 'consents') await renderConsents(area);
    }

    async function renderDeletions(area) {
        const data = await API.get('/superadmin/compliance/deletions');
        const reqs = data?.deletion_requests || [];
        const pending = reqs.filter(r => r.status === 'pending').length;

        area.innerHTML = `
        <div class="kpi-grid mb-4">
            <div class="card kpi-card"><div class="kpi-label">Gesamt</div><div class="kpi-value">${reqs.length}</div></div>
            <div class="card kpi-card" style="border-left:4px solid var(--warning,#F59E0B)"><div class="kpi-label">Ausstehend</div><div class="kpi-value" style="color:var(--warning,#F59E0B)">${pending}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Erledigt</div><div class="kpi-value">${reqs.length - pending}</div></div>
        </div>
        ${reqs.length ? `<div class="card"><div class="table-wrap"><table>
            <thead><tr><th>Datum</th><th>User</th><th>E-Mail</th><th>Tenant</th><th>Status</th><th>Aktion</th></tr></thead>
            <tbody>${reqs.map(r => `<tr>
                <td class="text-sm">${r.requested_at ? new Date(r.requested_at).toLocaleDateString('de-DE') : '—'}</td>
                <td class="text-sm font-semibold">${H.esc((r.first_name||'') + ' ' + (r.last_name||''))}</td>
                <td class="text-sm">${H.esc(r.email || '')}</td>
                <td class="text-sm">${H.esc(r.tenant_name || '—')}</td>
                <td><span class="badge badge-${r.status==='pending'?'warning':r.status==='completed'?'success':'neutral'}">${
                    r.status==='pending'?'Ausstehend':r.status==='completed'?'Erledigt':r.status==='cancelled'?'Abgelehnt':r.status
                }</span></td>
                <td>${r.status==='pending'?`
                    <button class="btn btn-danger btn-sm exec-del" data-id="${r.id}">Löschen</button>
                    <button class="btn btn-ghost btn-sm reject-del ml-1" data-id="${r.id}">Ablehnen</button>
                `:'—'}</td>
            </tr>`).join('')}</tbody>
        </table></div></div>` : '<div class="empty-state"><div class="icon">✅</div><h3>Keine Löschanträge</h3></div>'}`;

        area.querySelectorAll('.exec-del').forEach(b => {
            b.onclick = async () => {
                if (!confirm('ACHTUNG: Alle User-Daten werden unwiderruflich gelöscht. Fortfahren?')) return;
                b.disabled = true;
                const res = await API.patch(`/superadmin/compliance/deletions/${b.dataset.id}`, { status: 'completed' });
                if (res) { Toast.success('Daten gelöscht.'); renderTab('requests'); }
                else b.disabled = false;
            };
        });
        area.querySelectorAll('.reject-del').forEach(b => {
            b.onclick = async () => {
                const res = await API.patch(`/superadmin/compliance/deletions/${b.dataset.id}`, { status: 'cancelled' });
                if (res) { Toast.info('Antrag abgelehnt.'); renderTab('requests'); }
            };
        });
    }

    function renderExports(area) {
        area.innerHTML = `
        <div class="card">
            <div class="card-body">
                <h3 class="mb-3">DSGVO-Datenexport (Art. 15 / Art. 20)</h3>
                <p class="text-sm mb-4" style="color:var(--text-muted)">Gib die User-ID ein, um alle personenbezogenen Daten als JSON zu exportieren.</p>
                <div class="flex gap-2 items-end" style="max-width:400px">
                    <div class="form-group" style="flex:1;margin-bottom:0">
                        <label class="form-label">User-ID</label>
                        <input type="number" id="export-uid" class="form-control" placeholder="z.B. 42" min="1">
                    </div>
                    <button class="btn btn-primary" id="run-export">${typeof icon==='function'?icon('download'):'📥'} Export</button>
                </div>
                <div id="export-result" class="mt-4"></div>
            </div>
        </div>`;

        document.getElementById('run-export')?.addEventListener('click', async () => {
            const uid = document.getElementById('export-uid')?.value;
            if (!uid) { Toast.error('Bitte User-ID eingeben.'); return; }
            const resEl = document.getElementById('export-result');
            resEl.innerHTML = '<div class="skeleton" style="height:100px"></div>';
            const data = await API.post(`/superadmin/compliance/data-export/${uid}`);
            if (data) {
                const json = JSON.stringify(data, null, 2);
                const blob = new Blob([json], { type: 'application/json' });
                const url = URL.createObjectURL(blob);
                resEl.innerHTML = `
                    <div class="alert alert-success">Export erfolgreich für User #${H.esc(uid)}</div>
                    <a href="${url}" download="dsgvo-export-user-${H.esc(uid)}.json" class="btn btn-primary btn-sm">📥 JSON herunterladen</a>
                    <details class="mt-3"><summary class="text-sm" style="cursor:pointer">Vorschau</summary>
                    <pre style="max-height:300px;overflow:auto;font-size:12px;padding:12px;background:var(--bg-card);border-radius:8px;margin-top:8px">${H.esc(json)}</pre></details>`;
            } else {
                resEl.innerHTML = '<div class="alert alert-danger">Export fehlgeschlagen — User nicht gefunden?</div>';
            }
        });
    }

    async function renderConsents(area) {
        const data = await API.get('/superadmin/compliance/consent-stats');
        const cs = data?.consent_stats || [];
        const cookie = data?.cookie_stats || {};
        const dels = data?.deletion_stats || [];

        const cookieTotal = parseInt(cookie.total) || 0;
        const analyticsYes = parseInt(cookie.analytics_yes) || 0;
        const marketingYes = parseInt(cookie.marketing_yes) || 0;

        const delPending = dels.find(d => d.status === 'pending')?.count || 0;
        const delDone = dels.find(d => d.status === 'completed')?.count || 0;

        area.innerHTML = `
        <div class="kpi-grid mb-4">
            <div class="card kpi-card"><div class="kpi-label">Cookie-Consents</div><div class="kpi-value">${cookieTotal}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Analytics akzeptiert</div><div class="kpi-value">${analyticsYes}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Marketing akzeptiert</div><div class="kpi-value">${marketingYes}</div></div>
        </div>
        ${cs.length ? `<div class="card mb-4"><div class="card-header"><h3>Consent-Typen</h3></div><div class="table-wrap"><table>
            <thead><tr><th>Typ</th><th>Aktion</th><th>User</th></tr></thead>
            <tbody>${cs.map(c => `<tr>
                <td class="text-sm">${H.esc(c.consent_type)}</td>
                <td><span class="badge badge-${c.action==='accepted'?'success':'warning'}">${c.action==='accepted'?'Akzeptiert':'Widerrufen'}</span></td>
                <td class="text-sm">${c.users}</td>
            </tr>`).join('')}</tbody>
        </table></div></div>` : ''}
        <div class="card">
            <div class="card-header"><h3>Löschanfragen-Übersicht</h3></div>
            <div class="card-body">
                <p class="text-sm">Ausstehend: <strong>${delPending}</strong> · Erledigt: <strong>${delDone}</strong></p>
            </div>
        </div>
        <div class="card mt-4">
            <div class="card-body text-sm">
                <p><strong>Aktive Rechtsgrundlagen:</strong></p>
                <ul style="margin:8px 0 0 20px;list-style:disc">
                    <li>Art. 6(1)(a) DSGVO — Einwilligung (Cookie-Banner, Marketing)</li>
                    <li>Art. 6(1)(b) DSGVO — Vertragserfüllung (Account, Credits)</li>
                    <li>Art. 6(1)(f) DSGVO — Berechtigtes Interesse (Analytics, Security)</li>
                </ul>
            </div>
        </div>`;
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
