/**
 * glulando SPA — Admin Gamification v1.0
 * Rewards verwalten, Punkte vergeben, Leaderboard
 */

// ═══════════════════════════════════════════════════
// ADMIN: GAMIFICATION
// ═══════════════════════════════════════════════════
async function PageAdminGamification(_, el) {
    Layout.setTitle('Gamification');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">🏆 Gamification</h1>
        <button class="btn btn-primary" id="add-reward-btn">${icon('plus')} Neuer Reward</button>
    </div>
    <div id="gami-stats" class="kpi-grid mb-4">${'<div class="card kpi-card skeleton" style="height:80px"></div>'.repeat(4)}</div>
    <div class="tabs mb-4" id="gami-tabs">
        <button class="tab active" data-tab="rewards">🎁 Rewards</button>
        <button class="tab" data-tab="leaderboard">🏅 Leaderboard</button>
        <button class="tab" data-tab="award">➕ Punkte vergeben</button>
    </div>
    <div id="gami-content"><div class="skeleton" style="height:300px"></div></div>`;

    // Stats laden
    const stats = await API.get('/admin/gamification/stats');
    document.getElementById('gami-stats').innerHTML = `
        <div class="card kpi-card"><div class="kpi-label">Rewards</div><div class="kpi-value">${stats?.total_rewards ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Einlösungen</div><div class="kpi-value">${stats?.total_redemptions ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Punkte vergeben</div><div class="kpi-value">${stats?.total_points_given ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Aktive Mitglieder</div><div class="kpi-value">${stats?.active_members ?? 0}</div></div>`;

    let currentTab = 'rewards';

    async function renderTab(tab) {
        currentTab = tab;
        const area = document.getElementById('gami-content');
        area.innerHTML = '<div class="skeleton" style="height:200px"></div>';

        if (tab === 'rewards') await renderRewards(area);
        else if (tab === 'leaderboard') await renderLeaderboard(area);
        else if (tab === 'award') renderAwardForm(area);
    }

    async function renderRewards(area) {
        const data = await API.get('/admin/gamification/rewards');
        const rewards = data?.rewards || [];
        if (!rewards.length) {
            area.innerHTML = `<div class="empty-state"><div class="icon">🎁</div><h3>Noch keine Rewards</h3>
                <p class="text-muted">Erstelle Rewards, die deine Mitglieder mit Punkten freischalten können.</p></div>`;
            return;
        }
        const typeLabels = { course: '📚 Kurs', webinar: '🎥 Webinar', vsl: '🎬 VSL', asset: '📦 Asset', custom: '✨ Custom' };
        area.innerHTML = rewards.map(r => `
            <div class="card mb-3" style="border-left:3px solid ${r.status === 'active' ? 'var(--success)' : 'var(--border)'};">
                <div class="card-body">
                    <div class="flex justify-between items-center">
                        <div style="flex:1;min-width:0;">
                            <div class="flex items-center gap-3 mb-2">
                                ${r.image_url ? `<img src="${H.esc(r.image_url)}" style="width:48px;height:48px;border-radius:8px;object-fit:cover;">` : '<div style="width:48px;height:48px;border-radius:8px;background:var(--bg-secondary);display:flex;align-items:center;justify-content:center;font-size:20px;">🎁</div>'}
                                <div>
                                    <div class="font-semibold">${H.esc(r.title)}</div>
                                    <div class="text-sm text-muted">${H.truncate(r.description, 80)}</div>
                                </div>
                            </div>
                            <div class="flex gap-2 flex-wrap">
                                <span class="badge badge-warning" style="font-size:13px;font-weight:700;">🪙 ${r.points_cost} Punkte</span>
                                <span class="badge badge-info">${typeLabels[r.reward_type] || r.reward_type}</span>
                                <span class="badge badge-${r.status === 'active' ? 'success' : 'neutral'}">${r.status === 'active' ? '✅ Aktiv' : '⏸ Inaktiv'}</span>
                                <span class="badge badge-neutral">${r.current_redemptions}${r.max_redemptions ? '/' + r.max_redemptions : ''} eingelöst</span>
                            </div>
                        </div>
                        <div class="flex gap-2" style="flex-shrink:0;">
                            <button class="btn btn-secondary btn-sm edit-rw" data-id="${r.id}">✏️</button>
                            <button class="btn btn-ghost btn-sm toggle-rw" data-id="${r.id}" data-status="${r.status}">${r.status === 'active' ? '⏸' : '▶️'}</button>
                            <button class="btn btn-danger btn-sm del-rw" data-id="${r.id}">✕</button>
                        </div>
                    </div>
                </div>
            </div>`).join('');

        area.querySelectorAll('.edit-rw').forEach(b => b.addEventListener('click', () => {
            const rw = rewards.find(r => r.id == b.dataset.id);
            openRewardEditor(rw, () => renderTab('rewards'));
        }));
        area.querySelectorAll('.toggle-rw').forEach(b => b.addEventListener('click', async () => {
            const ns = b.dataset.status === 'active' ? 'inactive' : 'active';
            await API.patch(`/admin/gamification/rewards/${b.dataset.id}`, { status: ns });
            Toast.success(ns === 'active' ? 'Aktiviert!' : 'Deaktiviert!');
            renderTab('rewards');
        }));
        area.querySelectorAll('.del-rw').forEach(b => b.addEventListener('click', async () => {
            if (!confirm('Reward wirklich löschen?')) return;
            await API.del(`/admin/gamification/rewards/${b.dataset.id}`);
            Toast.success('Gelöscht!');
            renderTab('rewards');
        }));
    }

    async function renderLeaderboard(area) {
        const data = await API.get('/admin/gamification/leaderboard');
        const rows = data?.leaderboard || [];
        if (!rows.length) { area.innerHTML = '<div class="empty-state"><div class="icon">🏅</div><h3>Noch keine Punktedaten</h3></div>'; return; }
        area.innerHTML = `<div class="card"><div class="table-wrap"><table>
            <thead><tr><th>#</th><th>Mitglied</th><th>E-Mail</th><th style="text-align:right;">Punkte</th></tr></thead>
            <tbody>${rows.map((r, i) => `<tr>
                <td style="font-weight:700;color:${i < 3 ? '#F59E0B' : 'inherit'};">${i < 3 ? ['🥇','🥈','🥉'][i] : i + 1}</td>
                <td class="font-semibold">${H.esc(r.name || '-')}</td>
                <td class="text-muted text-sm">${H.esc(r.email || '')}</td>
                <td style="text-align:right;font-weight:700;font-size:16px;">${r.total_points}</td>
            </tr>`).join('')}</tbody></table></div></div>`;
    }

    function renderAwardForm(area) {
        area.innerHTML = `<div class="card"><div class="card-body" style="max-width:500px;">
            <h3 class="mb-4">➕ Punkte manuell vergeben</h3>
            <div class="form-group"><label class="form-label">Mitglied-ID</label>
                <input class="form-input" id="aw-user" type="number" placeholder="User-ID eingeben"></div>
            <div class="form-group"><label class="form-label">Punkte</label>
                <input class="form-input" id="aw-points" type="number" value="100" min="1"></div>
            <div class="form-group"><label class="form-label">Grund</label>
                <input class="form-input" id="aw-reason" placeholder="z.B. Bonus für Engagement"></div>
            <button class="btn btn-primary" id="aw-submit">Punkte vergeben</button>
        </div></div>`;
        document.getElementById('aw-submit').addEventListener('click', async () => {
            const userId = parseInt(document.getElementById('aw-user').value);
            const points = parseInt(document.getElementById('aw-points').value);
            const reason = document.getElementById('aw-reason').value.trim();
            if (!userId || !points) { Toast.error('User-ID und Punkte sind Pflicht.'); return; }
            const res = await API.post('/admin/gamification/award-points', { user_id: userId, points, reason });
            if (res) Toast.success(`${points} Punkte vergeben!`);
        });
    }

    // Tab-Handling
    document.getElementById('gami-tabs').addEventListener('click', (e) => {
        if (!e.target.classList.contains('tab')) return;
        document.querySelectorAll('#gami-tabs .tab').forEach(t => t.classList.remove('active'));
        e.target.classList.add('active');
        renderTab(e.target.dataset.tab);
    });

    // Reward-Editor Modal
    function openRewardEditor(existing, onSave) {
        const isEdit = !!existing;
        const modal = document.createElement('div');
        modal.className = 'modal-overlay';
        modal.innerHTML = `<div class="modal" style="max-width:560px;">
            <div class="modal-header"><h2>${isEdit ? '✏️ Reward bearbeiten' : '🎁 Neuer Reward'}</h2>
                <button class="btn btn-ghost btn-sm modal-close">${icon('close')}</button></div>
            <div class="modal-body">
                <div class="form-group"><label class="form-label">Titel *</label>
                    <input class="form-input" id="rw-title" value="${H.esc(existing?.title || '')}"></div>
                <div class="form-group"><label class="form-label">Beschreibung</label>
                    <textarea class="form-textarea" id="rw-desc" rows="2">${H.esc(existing?.description || '')}</textarea></div>
                <div class="form-row">
                    <div class="form-group"><label class="form-label">Punkte-Kosten *</label>
                        <input class="form-input" id="rw-cost" type="number" min="1" value="${existing?.points_cost || 100}"></div>
                    <div class="form-group"><label class="form-label">Typ</label>
                        <select class="form-select" id="rw-type">
                            <option value="course" ${existing?.reward_type === 'course' ? 'selected' : ''}>📚 Kurs</option>
                            <option value="webinar" ${existing?.reward_type === 'webinar' ? 'selected' : ''}>🎥 Webinar</option>
                            <option value="vsl" ${existing?.reward_type === 'vsl' ? 'selected' : ''}>🎬 VSL</option>
                            <option value="asset" ${existing?.reward_type === 'asset' ? 'selected' : ''}>📦 Asset</option>
                            <option value="custom" ${existing?.reward_type === 'custom' || !existing ? 'selected' : ''}>✨ Custom</option>
                        </select></div>
                </div>
                <div class="form-row">
                    <div class="form-group"><label class="form-label">Referenz-ID (optional)</label>
                        <input class="form-input" id="rw-ref" type="number" value="${existing?.reward_reference_id || ''}" placeholder="z.B. Kurs-ID"></div>
                    <div class="form-group"><label class="form-label">Max. Einlösungen</label>
                        <input class="form-input" id="rw-max" type="number" value="${existing?.max_redemptions || ''}" placeholder="leer = unbegrenzt"></div>
                </div>
                <div class="form-group"><label class="form-label">Bild-URL (optional)</label>
                    <input class="form-input" id="rw-img" value="${H.esc(existing?.image_url || '')}"></div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary modal-close">Abbrechen</button>
                <button class="btn btn-primary" id="rw-save">${isEdit ? 'Speichern' : 'Erstellen'}</button>
            </div></div>`;
        document.body.appendChild(modal);
        modal.querySelectorAll('.modal-close').forEach(b => b.addEventListener('click', () => modal.remove()));
        modal.addEventListener('click', (e) => { if (e.target === modal) modal.remove(); });

        document.getElementById('rw-save').addEventListener('click', async () => {
            const payload = {
                title: document.getElementById('rw-title').value.trim(),
                description: document.getElementById('rw-desc').value.trim(),
                points_cost: parseInt(document.getElementById('rw-cost').value) || 100,
                reward_type: document.getElementById('rw-type').value,
                reward_reference_id: document.getElementById('rw-ref').value ? parseInt(document.getElementById('rw-ref').value) : null,
                max_redemptions: document.getElementById('rw-max').value ? parseInt(document.getElementById('rw-max').value) : null,
                image_url: document.getElementById('rw-img').value.trim() || null,
            };
            if (!payload.title) { Toast.error('Titel ist Pflicht.'); return; }
            let res;
            if (isEdit) res = await API.patch(`/admin/gamification/rewards/${existing.id}`, payload);
            else res = await API.post('/admin/gamification/rewards', payload);
            if (res) { Toast.success(isEdit ? 'Gespeichert!' : 'Reward erstellt!'); modal.remove(); onSave(); }
        });
    }

    // Add-Button
    document.getElementById('add-reward-btn').addEventListener('click', () => {
        openRewardEditor(null, () => renderTab('rewards'));
    });

    renderTab('rewards');
}

// ═══════════════════════════════════════════════════
// MEMBER: GAMIFICATION / REWARDS EINLÖSEN
// ═══════════════════════════════════════════════════
async function PageMemberGamification(_, el) {
    Layout.setTitle('Rewards');
    el.innerHTML = '<div class="skeleton" style="height:400px"></div>';
    const data = await API.get('/gamification/rewards');
    const rewards = data?.rewards || [];
    const balance = data?.balance ?? 0;

    el.innerHTML = `
    <h1 class="page-title">🏆 Deine Rewards</h1>
    <div class="card kpi-card mb-4" style="text-align:center;padding:24px;">
        <div class="kpi-label">Dein Punktestand</div>
        <div class="kpi-value" style="font-size:42px;">🪙 ${balance}</div>
    </div>
    ${rewards.length ? `<div class="kpi-grid">${rewards.map(r => {
        const canRedeem = balance >= r.points_cost && !parseInt(r.already_redeemed);
        const redeemed = parseInt(r.already_redeemed) > 0;
        return `<div class="card" style="position:relative;${redeemed ? 'opacity:0.7;' : ''}">
            ${r.image_url ? `<img src="${H.esc(r.image_url)}" style="width:100%;height:120px;object-fit:cover;border-radius:8px 8px 0 0;">` : ''}
            <div class="card-body" style="text-align:center;">
                <h3 style="margin-bottom:8px;">${H.esc(r.title)}</h3>
                <p class="text-sm text-muted mb-3">${H.esc(r.description || '')}</p>
                <div class="badge badge-warning mb-3" style="font-size:15px;font-weight:700;">🪙 ${r.points_cost} Punkte</div>
                ${redeemed
                    ? '<div class="badge badge-success" style="font-size:14px;">✅ Freigeschaltet</div>'
                    : `<button class="btn ${canRedeem ? 'btn-primary' : 'btn-secondary'} btn-block redeem-btn" data-id="${r.id}" ${canRedeem ? '' : 'disabled'}>
                        ${canRedeem ? '🎉 Jetzt einlösen' : `Noch ${r.points_cost - balance} Punkte nötig`}
                    </button>`}
            </div>
        </div>`;
    }).join('')}</div>` : '<div class="empty-state"><div class="icon">🎁</div><h3>Keine Rewards verfügbar</h3></div>'}`;

    el.querySelectorAll('.redeem-btn').forEach(b => b.addEventListener('click', async () => {
        if (!confirm('Wirklich einlösen? Die Punkte werden abgezogen.')) return;
        b.disabled = true;
        b.innerHTML = '<span class="spinner-sm"></span>';
        const res = await API.post(`/gamification/redeem/${b.dataset.id}`);
        if (res) { Toast.success(res.message || 'Eingelöst!'); PageMemberGamification(_, el); }
        else { b.disabled = false; b.textContent = 'Erneut versuchen'; }
    }));
}

// ═══════════════════════════════════════════════════
// ROUTES REGISTRIEREN
// ═══════════════════════════════════════════════════
Router.add('/admin/gamification', PageAdminGamification, { auth: true, admin: true });
Router.add('/rewards', PageMemberGamification, { auth: true });
