/**
 * glulando — SuperAdmin Contracts Final Override v1.0
 *
 * MUSS direkt vor boot-final-resolve.js geladen werden!
 *
 * Hintergrund: Es gibt mehrere Definitionen von PageSAContracts
 * (v1.0 und eine v2-Variante die irgendwo im Bundle nach
 * superadmin-contracts.js lädt). Da Router.add() "last-wins" ist,
 * registriert dieser File die finale v2.0-Version mit PDF-Export
 * als allerletzte Definition.
 *
 * Features:
 * - Kompakte KPIs (Vertraege / Ohne Vertrag)
 * - DSGVO-konforme Tabelle (IP, Signer, Timestamp)
 * - PDF-Download-Button pro Vertrag (DSGVO-Nachweis)
 */
(function () {
    'use strict';

    async function PageSAContractsV2(_, el) {
        Layout.setTitle('Vertraege');
        el.innerHTML = `<h1 class="page-title">📄 Vertraege & Compliance</h1>
            <div id="contract-stats-v2" class="kpi-grid mb-4"></div>
            <div id="unsigned-section-v2"></div>
            <div id="contracts-list-v2"><div class="skeleton" style="height:300px"></div></div>`;

        const data = await API.get('/superadmin/contracts');
        if (!data) return;

        const contracts = data.contracts || [];
        const unsigned = data.unsigned_tenants || [];

        document.getElementById('contract-stats-v2').innerHTML = `
            <div class="card kpi-card"><div class="kpi-label">Vertraege</div>
                <div class="kpi-value">${contracts.length}</div></div>
            <div class="card kpi-card">
                <div class="kpi-label" style="color:${unsigned.length > 0 ? '#ef4444' : '#64748b'}">Ohne Vertrag</div>
                <div class="kpi-value" style="color:${unsigned.length > 0 ? '#ef4444' : '#0f172a'}">${unsigned.length}</div></div>`;

        const uSec = document.getElementById('unsigned-section-v2');
        if (unsigned.length > 0) {
            uSec.innerHTML = `<div class="card mb-4" style="border-left:4px solid #ef4444;">
                <div class="card-header flex justify-between items-center" style="flex-wrap:wrap;gap:8px;">
                    <h3 style="margin:0;">⚠️ Kunden ohne Vertrag (${unsigned.length})</h3>
                    <button class="btn btn-sm btn-primary" id="remind-all-btn-v2">Alle erinnern</button>
                </div>
                <div class="card-body" style="padding:0;"><div class="table-wrap"><table>
                    <thead><tr><th>Kunde</th><th>E-Mail</th><th>Status</th></tr></thead>
                    <tbody>${unsigned.map(u => `<tr>
                        <td class="font-semibold">${H.esc(u.name)}</td>
                        <td>${H.esc(u.owner_email || '-')}</td>
                        <td><span class="badge ${u.status === 'active' ? 'badge-success' : 'badge-danger'}">${u.status}</span></td>
                    </tr>`).join('')}</tbody></table></div></div></div>`;
            document.getElementById('remind-all-btn-v2')?.addEventListener('click', async () => {
                const res = await API.post('/superadmin/contracts/remind', { tenant_ids: unsigned.map(u => u.id) });
                if (res) Toast.success(res.message || 'Erinnerungen gesendet');
            });
        }

        const list = document.getElementById('contracts-list-v2');
        if (!contracts.length) {
            list.innerHTML = `<div class="empty-state"><div class="icon">📄</div>
                <h3>Noch keine Vertraege</h3>
                <p class="text-muted">Vertraege werden automatisch erstellt, wenn Admins ueber /signup registrieren.</p></div>`;
            return;
        }

        list.innerHTML = `<div class="card"><div class="card-body" style="padding:0;"><div class="table-wrap"><table>
            <thead><tr>
                <th>KUNDE</th><th>TYP</th><th>STATUS</th><th>VON</th>
                <th class="hide-mobile-v2">IP</th><th>ERSTELLT</th>
                <th style="width:90px;text-align:right;">PDF</th>
            </tr></thead>
            <tbody>${contracts.map(c => {
                const signer = c.first_name ? (c.first_name + ' ' + (c.last_name || '')).trim() : (c.signed_by_email || '-');
                const date = c.signed_at ? new Date(c.signed_at).toLocaleDateString('de-DE') : '-';
                return `<tr>
                    <td class="font-semibold">${H.esc(c.tenant_name || '-')}</td>
                    <td><span class="badge badge-neutral">${H.esc(c.type)}</span></td>
                    <td><span class="badge badge-success">Signed</span></td>
                    <td>${H.esc(signer)}</td>
                    <td class="text-muted text-sm hide-mobile-v2" style="font-family:monospace;">${H.esc(c.ip_address || '-')}</td>
                    <td class="text-sm">${date}</td>
                    <td style="text-align:right;">
                        <button class="btn btn-sm pdf-btn-v2" data-cid="${c.id}" title="DSGVO-Nachweis als PDF"
                            style="padding:4px 10px;font-size:12px;white-space:nowrap;">📄 PDF</button>
                    </td>
                </tr>`;
            }).join('')}</tbody>
        </table></div></div></div>`;

        list.querySelectorAll('.pdf-btn-v2').forEach(btn => {
            btn.addEventListener('click', (e) => {
                e.preventDefault();
                openContractPdfV2(btn.dataset.cid);
            });
        });
    }

    /**
     * Oeffnet PDF in neuem Tab — user-gesture preserve via sofortigem window.open.
     */
    function openContractPdfV2(contractId) {
        const token = (window.State && State.token) || localStorage.getItem('gl_token');
        if (!token) { Toast.error('Nicht eingeloggt'); return; }

        const tab = window.open('about:blank', '_blank');
        if (!tab) { Toast.error('Popup blockiert — bitte Popups fuer glulando.de erlauben'); return; }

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
            console.error('[contracts-pdf-v2] failed', err);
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

    // FINAL REGISTRATION — ueberschreibt alle vorherigen Definitionen via last-wins
    function register() {
        if (typeof Router === 'undefined' || !Router.add) {
            setTimeout(register, 100);
            return;
        }
        Router.add('/superadmin/contracts', PageSAContractsV2, { auth: true, superadmin: true });
        // Expose als global (fuer Debug)
        window.PageSAContractsV2 = PageSAContractsV2;
        console.log('[contracts-final v1.0] Route registered as final override');
    }

    // CSS fuer hide-mobile einmalig
    (function(){
        if (document.getElementById('sa-contracts-v2-css')) return;
        const s = document.createElement('style');
        s.id = 'sa-contracts-v2-css';
        s.textContent = '@media(max-width:640px){.hide-mobile-v2{display:none!important;}}';
        document.head.appendChild(s);
    })();

    register();
})();
