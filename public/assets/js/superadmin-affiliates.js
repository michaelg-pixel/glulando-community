/**
 * glulando — SuperAdmin Affiliates v3
 * Affiliate-Verwaltung + Credit-Reward (nur Kauf) + Fraud-Dashboard
 */

async function PageSAAffiliates(_, el) {
    Layout.setTitle('Affiliate-Programm');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4" style="flex-wrap:wrap;gap:8px;">
        <h1 class="page-title" style="margin:0">🤝 Affiliate-Programm</h1>
        <button class="btn btn-primary btn-sm" id="aff-add">${icon('plus')} Neuer Affiliate</button>
    </div>
    <div id="aff-rewards" class="mb-4"></div>
    <div id="aff-fraud" class="mb-4"></div>
    <div id="aff-area"><div class="skeleton" style="height:300px"></div></div>`;

    loadRewardSettings();
    loadFraudDashboard();
    loadAffiliates();
    document.getElementById('aff-add')?.addEventListener('click', showCreateModal);
}

async function loadRewardSettings() {
    const box = document.getElementById('aff-rewards');
    if (!box) return;
    const data = await API.get('/superadmin/affiliates/reward-settings');
    if (!data) return;
    const active = data.reward_active ?? 1;
    box.innerHTML = `
    <div class="card" style="border-left:3px solid var(--primary);">
        <div class="flex justify-between items-center mb-3" style="flex-wrap:wrap;gap:8px;">
            <h3 style="margin:0;font-size:0.95rem;">💎 Credit-Belohnung bei Referral-Kauf</h3>
            <label class="flex items-center gap-2" style="cursor:pointer;font-size:0.85rem;">
                <input type="checkbox" id="rw-active" ${active ? 'checked' : ''} style="accent-color:var(--primary);"> Aktiv
            </label>
        </div>
        <p class="text-xs text-muted mb-3">Der Werber erhält Credits, sobald der geworbene User seinen <strong>ersten Credit-Kauf</strong> tätigt. Inkl. 6 Anti-Fraud-Checks (IP, Rate-Limit, Aktivitäts-Check).</p>
        <div class="form-group">
            <label class="form-label" style="font-size:0.8rem;">Credits pro erfolgreichem Referral-Kauf</label>
            <input class="form-input" type="number" id="rw-purchase" value="${data.reward_purchase || 0}" min="0" max="1000" style="max-width:140px;">
        </div>
        <button class="btn btn-primary btn-sm mt-3" id="rw-save">${icon('save')} Speichern</button>
    </div>`;

    document.getElementById('rw-save')?.addEventListener('click', async () => {
        const btn = document.getElementById('rw-save'); btn.disabled = true;
        const res = await API.patch('/superadmin/affiliates/reward-settings', {
            reward_purchase: parseInt(document.getElementById('rw-purchase').value) || 0,
            reward_active: document.getElementById('rw-active').checked ? 1 : 0,
        });
        if (res) Toast.success('Reward-Einstellungen gespeichert!');
        btn.disabled = false;
    });
}

async function loadFraudDashboard() {
    const box = document.getElementById('aff-fraud');
    if (!box) return;
    const data = await API.get('/superadmin/affiliates/fraud-stats');
    if (!data) { box.innerHTML = ''; return; }
    const { total_rewards, blocked, pending_review, ip_matches, avg_score } = data;
    if (!total_rewards) { box.innerHTML = ''; return; }

    const hasIssues = blocked > 0 || pending_review > 0;
    box.innerHTML = `
    <div class="card" style="border-left:3px solid ${hasIssues ? 'var(--danger, #ef4444)' : 'var(--success, #22c55e)'};">
        <h3 style="margin:0 0 12px;font-size:0.95rem;">${hasIssues ? '⚠️' : '✅'} Fraud-Monitor</h3>
        <div class="grid gap-2" style="grid-template-columns:repeat(auto-fit,minmax(120px,1fr));">
            <div><div class="text-xs text-muted">Rewards gesamt</div><div class="font-semibold">${total_rewards}</div></div>
            <div><div class="text-xs text-muted">Blockiert</div><div class="font-semibold" style="color:var(--danger,#ef4444);">${blocked}</div></div>
            <div><div class="text-xs text-muted">Review nötig</div><div class="font-semibold" style="color:var(--warning,#f59e0b);">${pending_review}</div></div>
            <div><div class="text-xs text-muted">IP-Matches</div><div class="font-semibold">${ip_matches}</div></div>
            <div><div class="text-xs text-muted">Ø Fraud-Score</div><div class="font-semibold">${avg_score}</div></div>
        </div>
    </div>`;
}

async function loadAffiliates() {
    const area = document.getElementById('aff-area');
    if (!area) return;
    const data = await API.get('/superadmin/affiliates');
    const list = data?.affiliates || [];
    const s = data?.stats || {};

    area.innerHTML = `
    <div class="kpi-grid mb-4">
        <div class="card kpi-card"><div class="kpi-label">Gesamt</div><div class="kpi-value">${s.total_affiliates || 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Aktiv</div><div class="kpi-value">${s.active || 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Klicks</div><div class="kpi-value">${s.total_clicks || 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Verdient</div><div class="kpi-value">€${(parseFloat(s.total_earnings) || 0).toFixed(0)}</div></div>
    </div>
    ${list.length ? affRenderTable(list) : '<div class="empty-state"><div class="icon">🤝</div><h3>Noch keine Affiliates</h3><p class="text-muted">Lege deinen ersten Affiliate-Partner an.</p></div>'}`;

    area.querySelectorAll('.aff-toggle').forEach(b => {
        b.addEventListener('click', async () => {
            const newStatus = b.dataset.status === 'active' ? 'inactive' : 'active';
            await API.patch(`/superadmin/affiliates/${b.dataset.id}`, { status: newStatus });
            Toast.success('Status geändert!'); loadAffiliates();
        });
    });
    area.querySelectorAll('.aff-edit').forEach(b => {
        b.addEventListener('click', () => affShowEditModal(b.dataset.id, b.dataset.rate));
    });
}

function affRenderTable(list) {
    const isMobile = window.innerWidth < 768;
    if (isMobile) {
        return `<div class="flex flex-col gap-2">${list.map(a => {
            const name = [a.first_name, a.last_name].filter(Boolean).join(' ') || a.email;
            const isActive = a.status === 'active';
            return `<div class="card" style="padding:12px;">
                <div class="flex justify-between items-center mb-2">
                    <strong class="text-sm">${H.esc(name)}</strong>
                    <span class="badge badge-${isActive ? 'success' : 'neutral'}" style="font-size:0.7rem;">${a.status}</span>
                </div>
                <div class="text-xs text-muted mb-1">${H.esc(a.email)}</div>
                <div class="flex gap-3 text-xs mb-2">
                    <span>Code: <code style="background:var(--bg-secondary);padding:1px 4px;border-radius:3px;">${H.esc(a.promo_code)}</code></span>
                    <span>${parseFloat(a.commission_rate)}%</span>
                </div>
                <div class="flex gap-3 text-xs text-muted mb-2">
                    <span>${a.total_clicks} Klicks</span><span>${a.total_sales} Sales</span>
                    <span>€${(parseFloat(a.total_earnings) || 0).toFixed(2)}</span>
                </div>
                <div class="flex gap-2">
                    <button class="btn btn-ghost btn-sm aff-toggle" data-id="${a.id}" data-status="${a.status}" style="font-size:0.75rem;">${isActive ? '⏸ Pause' : '▶ Aktiv'}</button>
                    <button class="btn btn-ghost btn-sm aff-edit" data-id="${a.id}" data-rate="${a.commission_rate}" style="font-size:0.75rem;">✏️</button>
                </div>
            </div>`;
        }).join('')}</div>`;
    }

    return `<div class="card"><div class="table-wrap"><table>
        <thead><tr><th>Name</th><th>E-Mail</th><th>Code</th><th>Rate</th><th>Klicks</th><th>Sales</th><th>Verdient</th><th>Status</th><th></th></tr></thead>
        <tbody>${list.map(a => {
            const name = [a.first_name, a.last_name].filter(Boolean).join(' ') || '—';
            const isActive = a.status === 'active';
            return `<tr>
                <td class="font-semibold text-sm">${H.esc(name)}</td>
                <td class="text-sm">${H.esc(a.email)}</td>
                <td><code class="text-xs" style="background:var(--bg-secondary);padding:2px 6px;border-radius:4px;">${H.esc(a.promo_code)}</code></td>
                <td class="text-sm">${parseFloat(a.commission_rate)}%</td>
                <td class="text-sm text-center">${a.total_clicks}</td>
                <td class="text-sm text-center">${a.total_sales}</td>
                <td class="text-sm font-semibold">€${(parseFloat(a.total_earnings) || 0).toFixed(2)}</td>
                <td><span class="badge badge-${isActive ? 'success' : 'neutral'}">${a.status}</span></td>
                <td class="flex gap-1">
                    <button class="btn btn-ghost btn-sm aff-toggle" data-id="${a.id}" data-status="${a.status}">${isActive ? '⏸' : '▶'}</button>
                    <button class="btn btn-ghost btn-sm aff-edit" data-id="${a.id}" data-rate="${a.commission_rate}">✏️</button>
                </td>
            </tr>`;
        }).join('')}</tbody>
    </table></div></div>`;
}

function affShowEditModal(id, currentRate) {
    const ov = document.createElement('div'); ov.className = 'modal-overlay';
    ov.innerHTML = `<div class="modal" style="max-width:360px;">
        <div class="modal-header"><h3>✏️ Provision ändern</h3><button class="btn btn-ghost modal-x">✕</button></div>
        <div class="modal-body"><div class="form-group"><label class="form-label">Provision (%)</label>
        <input class="form-input" type="number" id="ed-rate" value="${currentRate}" min="1" max="100"></div></div>
        <div class="modal-footer"><button class="btn btn-secondary modal-x">Abbrechen</button><button class="btn btn-primary" id="ed-save">Speichern</button></div></div>`;
    document.body.appendChild(ov);
    const close = () => ov.remove();
    ov.querySelectorAll('.modal-x').forEach(b => b.addEventListener('click', close));
    ov.addEventListener('click', e => { if (e.target === ov) close(); });
    document.getElementById('ed-save')?.addEventListener('click', async () => {
        const rate = parseFloat(document.getElementById('ed-rate').value);
        if (!rate || rate < 1 || rate > 100) { Toast.error('Rate: 1-100%'); return; }
        await API.patch(`/superadmin/affiliates/${id}`, { commission_rate: rate });
        Toast.success('Provision aktualisiert!'); close(); loadAffiliates();
    });
}

function showCreateModal() {
    const ov = document.createElement('div'); ov.className = 'modal-overlay';
    ov.innerHTML = `<div class="modal" style="max-width:440px;">
        <div class="modal-header"><h3>🤝 Neuer Affiliate</h3><button class="btn btn-ghost modal-x">✕</button></div>
        <div class="modal-body">
            <div class="form-group mb-3"><label class="form-label">E-Mail des Users *</label>
            <input class="form-input" type="email" id="na-email" placeholder="user@email.de"></div>
            <div class="form-group mb-3"><label class="form-label">Affiliate-Code *</label>
            <input class="form-input" id="na-code" placeholder="z.B. PARTNER2026" style="font-family:monospace;text-transform:uppercase;"></div>
            <div class="form-group mb-3"><label class="form-label">Provision (%)</label>
            <input class="form-input" type="number" id="na-rate" value="30" min="1" max="100" style="max-width:100px;"></div>
            <p class="text-xs text-muted">User muss registriert sein. Link: glulando.de/ref/CODE</p>
        </div>
        <div class="modal-footer"><button class="btn btn-secondary modal-x">Abbrechen</button><button class="btn btn-primary" id="na-save">Anlegen</button></div></div>`;
    document.body.appendChild(ov);
    const close = () => ov.remove();
    ov.querySelectorAll('.modal-x').forEach(b => b.addEventListener('click', close));
    ov.addEventListener('click', e => { if (e.target === ov) close(); });
    document.getElementById('na-save')?.addEventListener('click', async () => {
        const email = document.getElementById('na-email').value.trim();
        const code = document.getElementById('na-code').value.trim().toUpperCase();
        const rate = parseFloat(document.getElementById('na-rate').value) || 30;
        if (!email || !code) { Toast.error('E-Mail und Code sind Pflicht.'); return; }
        const btn = document.getElementById('na-save'); btn.disabled = true;
        const res = await API.post('/superadmin/affiliates/create', { email, promo_code: code, commission_rate: rate });
        if (res) { Toast.success('Affiliate angelegt!'); close(); loadAffiliates(); }
        else btn.disabled = false;
    });
}

Router.add('/superadmin/affiliates', PageSAAffiliates, { auth: true, superadmin: true });
