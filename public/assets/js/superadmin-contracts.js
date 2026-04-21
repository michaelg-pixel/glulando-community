/**
 * glulando — SuperAdmin Contracts v2.0
 *
 * v2.0: Kompaktes Design (2 KPIs), integrierte PDF-Spalte pro Vertrag,
 *       "Ohne Vertrag"-Warnung nur wenn relevant, DSGVO-konforme
 *       Anzeige (IP, Zeitstempel, UA) via PDF-Export.
 *       ERSETZT v1.0 + superadmin-contracts-pdf-patch.js
 */

async function PageSAContracts(_, el) {
    Layout.setTitle('Vertraege');
    el.innerHTML = `<h1 class="page-title">📄 Vertraege & Compliance</h1>
        <div id="contract-stats" class="kpi-grid mb-4"></div>
        <div id="unsigned-section"></div>
        <div id="contracts-list"><div class="skeleton" style="height:300px"></div></div>`;

    const data = await API.get('/superadmin/contracts');
    if (!data) return;

    const contracts = data.contracts || [];
    const unsigned = data.unsigned_tenants || [];

    // KPIs: Kompakt — 2 Kacheln wie im aktuellen Design
    document.getElementById('contract-stats').innerHTML = `
        <div class="card kpi-card"><div class="kpi-label">Vertraege</div><div class="kpi-value">${contracts.length}</div></div>
        <div class="card kpi-card"><div class="kpi-label" style="color:${unsigned.length > 0 ? '#ef4444' : '#64748b'}">Ohne Vertrag</div>
            <div class="kpi-value" style="color:${unsigned.length > 0 ? '#ef4444' : '#0f172a'}">${unsigned.length}</div></div>`;

    // Ohne-Vertrag-Warnung nur rendern wenn es welche gibt
    const uSec = document.getElementById('unsigned-section');
    if (unsigned.length > 0) {
        uSec.innerHTML = `<div class="card mb-4" style="border-left:4px solid #ef4444;">
            <div class="card-header flex justify-between items-center" style="flex-wrap:wrap;gap:8px;">
                <h3 style="margin:0;">⚠️ Kunden ohne Vertrag (${unsigned.length})</h3>
                <button class="btn btn-sm btn-primary" id="remind-all-btn">Alle erinnern</button>
            </div>
            <div class="card-body" style="padding:0;"><div class="table-wrap"><table>
                <thead><tr><th>Kunde</th><th>E-Mail</th><th>Status</th></tr></thead>
                <tbody>${unsigned.map(u => `<tr>
                    <td class="font-semibold">${H.esc(u.name)}</td>
                    <td>${H.esc(u.owner_email || '-')}</td>
                    <td><span class="badge ${u.status === 'active' ? 'badge-success' : 'badge-danger'}">${u.status}</span></td>
                </tr>`).join('')}</tbody>
            </table></div></div>
        </div>`;
        document.getElementById('remind-all-btn')?.addEventListener('click', async () => {
            const res = await API.post('/superadmin/contracts/remind', { tenant_ids: unsigned.map(u => u.id) });
            if (res) Toast.success(res.message || 'Erinnerungen gesendet');
        });
    }

    // Vertragstabelle
    const list = document.getElementById('contracts-list');
    if (!contracts.length) {
        list.innerHTML = `<div class="empty-state"><div class="icon">📄</div>
            <h3>Noch keine Vertraege</h3>
            <p class="text-muted">Vertraege werden automatisch erstellt, wenn Admins ueber /signup registrieren.</p>
        </div>`;
        return;
    }

    const typeLabels = { tos: 'tos', data_processing: 'data_processing', service_agreement: 'service_agreement' };
    list.innerHTML = `<div class="card"><div class="card-body" style="padding:0;"><div class="table-wrap"><table>
        <thead><tr>
            <th>KUNDE</th>
            <th>TYP</th>
            <th>STATUS</th>
            <th>VON</th>
            <th class="hide-mobile">IP</th>
            <th>ERSTELLT</th>
            <th style="width:90px;text-align:right;">PDF</th>
        </tr></thead>
        <tbody>${contracts.map(c => {
            const signer = c.first_name ? (c.first_name + ' ' + (c.last_name || '')).trim() : (c.signed_by_email || '-');
            const date = c.signed_at ? new Date(c.signed_at).toLocaleDateString('de-DE') : '-';
            const ip = c.ip_address || '-';
            return `<tr>
                <td class="font-semibold">${H.esc(c.tenant_name || '-')}</td>
                <td><span class="badge badge-neutral">${H.esc(typeLabels[c.type] || c.type)}</span></td>
                <td><span class="badge badge-success">Signed</span></td>
                <td>${H.esc(signer)}</td>
                <td class="text-muted text-sm hide-mobile" style="font-family:monospace;">${H.esc(ip)}</td>
                <td class="text-sm">${date}</td>
                <td style="text-align:right;">
                    <button class="btn btn-sm pdf-btn" data-cid="${c.id}" title="DSGVO-Nachweis als PDF"
                        style="padding:4px 10px;font-size:12px;white-space:nowrap;">📄 PDF</button>
                </td>
            </tr>`;
        }).join('')}</tbody>
    </table></div></div></div>`;

    // PDF-Button Handler
    list.querySelectorAll('.pdf-btn').forEach(btn => {
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            openContractPdf(btn.dataset.cid);
        });
    });
}

/**
 * Oeffnet PDF-Endpoint in neuem Tab.
 * WICHTIG: window.open() synchron im Click-Handler (user-gesture),
 * sonst blockt der Popup-Blocker. Danach async HTML nachladen.
 */
function openContractPdf(contractId) {
    const token = State?.token || localStorage.getItem('gl_token');
    if (!token) { Toast.error('Nicht eingeloggt'); return; }

    const tab = window.open('about:blank', '_blank');
    if (!tab) { Toast.error('Popup blockiert — bitte Popups fuer glulando.de erlauben'); return; }

    // Loading-Placeholder
    tab.document.open();
    tab.document.write(
        '<!DOCTYPE html><html><head><title>Vertrag wird geladen...</title>' +
        '<meta charset="utf-8"><style>body{font-family:-apple-system,sans-serif;' +
        'display:flex;align-items:center;justify-content:center;height:100vh;' +
        'margin:0;color:#64748b;background:#f4f4f5;font-size:14px;}</style></head>' +
        '<body>Vertrag wird geladen ...</body></html>'
    );
    tab.document.close();

    fetch(`/api/v1/superadmin/contracts/${contractId}/pdf`, {
        headers: { 'Authorization': `Bearer ${token}` },
        credentials: 'same-origin'
    })
    .then(res => {
        if (!res.ok) throw new Error(res.status === 404 ? 'Vertrag nicht gefunden' : `Fehler ${res.status}`);
        return res.text();
    })
    .then(html => {
        tab.document.open();
        tab.document.write(html);
        tab.document.close();
    })
    .catch(err => {
        console.error('[contracts-pdf] failed', err);
        tab.document.open();
        tab.document.write(
            '<!DOCTYPE html><html><body style="font-family:sans-serif;padding:40px;color:#b91c1c;">' +
            '<h2>Fehler beim Laden</h2><p>' + (err.message || 'Unbekannt') + '</p>' +
            '<button onclick="window.close()">Schliessen</button></body></html>'
        );
        tab.document.close();
        Toast.error(err.message || 'PDF konnte nicht geladen werden');
    });
}

// Route registrieren (last-wins — ueberschreibt alle aelteren Versionen)
Router.add('/superadmin/contracts', PageSAContracts, { auth: true, superadmin: true });

// hide-mobile CSS einmalig (falls nicht global vorhanden)
(function(){
    if (document.getElementById('sa-contracts-css')) return;
    const s = document.createElement('style');
    s.id = 'sa-contracts-css';
    s.textContent = '@media(max-width:640px){.hide-mobile{display:none!important;}}';
    document.head.appendChild(s);
})();
