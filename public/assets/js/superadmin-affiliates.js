/**
 * glulando — SuperAdmin Affiliates v1
 * Affiliate-Verwaltung: Auflisten, Anlegen, Provision konfigurieren
 */

async function PageSAAffiliates(_, el) {
    Layout.setTitle('Affiliate-Programm');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4" style="flex-wrap:wrap;gap:8px;">
        <h1 class="page-title" style="margin:0">🤝 Affiliate-Programm</h1>
        <button class="btn btn-primary btn-sm" id="aff-add">${icon('plus')} Neuen Affiliate anlegen</button>
    </div>
    <div id="aff-area"><div class="skeleton" style="height:300px"></div></div>`;

    async function load() {
        const data = await API.get('/superadmin/affiliates');
        const affiliates = data?.affiliates || [];
        const area = document.getElementById('aff-area');
        const totalEarnings = affiliates.reduce((s, a) => s + (a.total_earnings || 0), 0);
        const activeCount = affiliates.filter(a => a.active).length;

        area.innerHTML = `
        <div class="kpi-grid mb-4">
            <div class="card kpi-card"><div class="kpi-label">Affiliates</div><div class="kpi-value">${affiliates.length}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Aktiv</div><div class="kpi-value">${activeCount}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Gesamtprovision</div><div class="kpi-value">€${totalEarnings.toFixed(0)}</div></div>
        </div>
        ${affiliates.length ? `<div class="card"><div class="table-wrap"><table>
            <thead><tr><th>Name</th><th>E-Mail</th><th>Code</th><th>Provision</th><th>Referrals</th><th>Verdient</th><th>Status</th><th>Aktion</th></tr></thead>
            <tbody>${affiliates.map(a => `<tr>
                <td class="font-semibold text-sm">${H.esc(a.name || '')}</td>
                <td class="text-sm">${H.esc(a.email || '')}</td>
                <td><code class="text-xs" style="background:var(--bg-secondary);padding:2px 6px;border-radius:4px;">${H.esc(a.code || '')}</code></td>
                <td class="text-sm">${a.commission_percent || 0}%</td>
                <td class="text-sm text-center">${a.referral_count || 0}</td>
                <td class="text-sm font-semibold">€${(a.total_earnings || 0).toFixed(2)}</td>
                <td><span class="badge badge-${a.active ? 'success' : 'neutral'}">${a.active ? 'Aktiv' : 'Inaktiv'}</span></td>
                <td><button class="btn btn-ghost btn-sm toggle-aff" data-id="${a.id}" data-active="${a.active ? '0' : '1'}">${a.active ? '⏸' : '▶'}</button></td>
            </tr>`).join('')}</tbody>
        </table></div></div>` : '<div class="empty-state"><div class="icon">🤝</div><h3>Noch keine Affiliates</h3><p class="text-muted">Erstelle deinen ersten Affiliate-Partner.</p></div>'}`;

        area.querySelectorAll('.toggle-aff').forEach(b => {
            b.addEventListener('click', async () => {
                await API.patch(`/superadmin/affiliates/${b.dataset.id}`, { active: b.dataset.active === '1' });
                Toast.success('Status geändert!'); load();
            });
        });
    }

    document.getElementById('aff-add')?.addEventListener('click', () => {
        const ov = document.createElement('div'); ov.className = 'modal-overlay';
        ov.innerHTML = `<div class="modal" style="max-width:440px;">
            <div class="modal-header"><h3>🤝 Neuer Affiliate</h3><button class="btn btn-ghost" id="na-close">✕</button></div>
            <div class="modal-body">
                <div class="form-group mb-3"><label class="form-label">Name *</label><input class="form-input" id="na-name" placeholder="Partner-Name"></div>
                <div class="form-group mb-3"><label class="form-label">E-Mail *</label><input class="form-input" type="email" id="na-email" placeholder="partner@email.de"></div>
                <div class="form-group mb-3"><label class="form-label">Affiliate-Code *</label><input class="form-input" id="na-code" placeholder="z.B. PARTNER2026" style="font-family:monospace;text-transform:uppercase;"></div>
                <div class="form-group mb-3"><label class="form-label">Provision (%)</label><input class="form-input" type="number" id="na-pct" value="20" min="1" max="50"></div>
            </div>
            <div class="modal-footer"><button class="btn btn-secondary" id="na-cancel">Abbrechen</button><button class="btn btn-primary" id="na-save">Anlegen</button></div></div>`;
        document.body.appendChild(ov);
        const close = () => ov.remove();
        document.getElementById('na-close').addEventListener('click', close);
        document.getElementById('na-cancel').addEventListener('click', close);
        ov.addEventListener('click', (e) => { if (e.target === ov) close(); });

        document.getElementById('na-name').addEventListener('input', () => {
            document.getElementById('na-code').value = document.getElementById('na-name').value.toUpperCase().replace(/[^A-Z0-9]/g, '').substring(0, 12);
        });

        document.getElementById('na-save').addEventListener('click', async () => {
            const name = document.getElementById('na-name').value.trim();
            const email = document.getElementById('na-email').value.trim();
            const code = document.getElementById('na-code').value.trim().toUpperCase();
            if (!name || !email || !code) { Toast.error('Alle Pflichtfelder ausfuellen.'); return; }
            const btn = document.getElementById('na-save'); btn.disabled = true;
            const res = await API.post('/superadmin/affiliates', {
                name, email, code, commission_percent: parseInt(document.getElementById('na-pct').value) || 20, active: true,
            });
            if (res) { Toast.success(`Affiliate "${name}" angelegt!`); close(); load(); }
            else btn.disabled = false;
        });
    });

    load();
}

Router.add('/superadmin/affiliates', PageSAAffiliates, { auth: true, superadmin: true });
