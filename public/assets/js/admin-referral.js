/**
 * glulando SPA — Admin Referral v1.1
 * Referral-Programm konfigurieren + Member-\u00dcbersicht
 * Belohnung bei Community-Beitritt (nicht Kauf)
 */

async function PageAdminReferral(_, el) {
    Layout.setTitle('Referral-Programm');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">\u{1F517} Referral-Programm</h1>
    </div>
    <div id="ref-stats" class="kpi-grid mb-4">${'<div class="card kpi-card skeleton" style="height:80px"></div>'.repeat(4)}</div>
    <div class="tabs mb-4" id="ref-tabs">
        <button class="tab active" data-tab="settings">\u2699\uFE0F Einstellungen</button>
        <button class="tab" data-tab="members">\u{1F465} Werber</button>
    </div>
    <div id="ref-content"><div class="skeleton" style="height:300px"></div></div>`;

    const data = await API.get('/admin/referral/settings');
    if (!data) return;
    const s = data.settings;
    const st = data.stats || {};
    const rs = data.reward_stats || {};

    document.getElementById('ref-stats').innerHTML = `
        <div class="card kpi-card"><div class="kpi-label">Aktive Werber</div><div class="kpi-value">${st.active ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Gesamt-Klicks</div><div class="kpi-value">${st.total_clicks ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">XP vergeben</div><div class="kpi-value">\u{1FA99} ${rs.credits_granted ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Credit-Pool</div><div class="kpi-value">\u{1F48E} ${data.admin_credit_pool}</div></div>`;

    let currentTab = 'settings';

    async function renderTab(tab) {
        currentTab = tab;
        const area = document.getElementById('ref-content');
        if (tab === 'settings') renderSettings(area, s);
        else if (tab === 'members') await renderMembers(area);
    }

    function renderSettings(area, s) {
        area.innerHTML = `
        <div class="card"><div class="card-body" style="max-width:600px;">
            <div class="flex items-center gap-3 mb-4">
                <label class="switch"><input type="checkbox" id="ref-enabled" ${s.enabled ? 'checked' : ''}><span class="slider"></span></label>
                <span class="font-semibold">Referral-Programm aktivieren</span>
            </div>
            <p class="text-sm text-muted mb-4">Wenn aktiv, k\u00f6nnen deine Mitglieder einen pers\u00f6nlichen Einladungslink teilen. Sobald ein geworbener User der Community beitritt, erh\u00e4lt der Werber eine Belohnung.</p>
            <div class="form-row">
                <div class="form-group"><label class="form-label">Credits pro Einladung</label>
                    <input class="form-input" id="ref-credits" type="number" min="0" max="1000" value="${s.reward_credits}">
                    <span class="text-xs text-muted">Werden aus deinem Pool abgezogen</span></div>
                <div class="form-group"><label class="form-label">XP pro Einladung</label>
                    <input class="form-input" id="ref-xp" type="number" min="0" max="5000" value="${s.reward_xp}">
                    <span class="text-xs text-muted">Gamification-Punkte f\u00fcr den Werber</span></div>
            </div>
            <div class="form-group"><label class="form-label">Max. Belohnungen pro Tag pro Werber</label>
                <input class="form-input" id="ref-max" type="number" min="1" max="100" value="${s.max_rewards_per_day}" style="max-width:120px;"></div>
            <div class="form-group"><label class="form-label">Willkommenstext (auf der Einladungsseite)</label>
                <textarea class="form-textarea" id="ref-text" rows="3" maxlength="500" placeholder="z.B. Lade Freunde ein und sammle Punkte!">${H.esc(s.welcome_text || '')}</textarea></div>
            <button class="btn btn-primary" id="ref-save">${icon('save')} Speichern</button>
        </div></div>`;

        document.getElementById('ref-save').addEventListener('click', async () => {
            const btn = document.getElementById('ref-save');
            btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>';
            const res = await API.patch('/admin/referral/settings', {
                enabled: document.getElementById('ref-enabled').checked,
                reward_credits: parseInt(document.getElementById('ref-credits').value) || 10,
                reward_xp: parseInt(document.getElementById('ref-xp').value) || 50,
                max_rewards_per_day: parseInt(document.getElementById('ref-max').value) || 5,
                welcome_text: document.getElementById('ref-text').value.trim(),
            });
            if (res) Toast.success('Einstellungen gespeichert!');
            btn.disabled = false; btn.innerHTML = `${icon('save')} Speichern`;
        });
    }

    async function renderMembers(area) {
        area.innerHTML = '<div class="skeleton" style="height:200px"></div>';
        const data = await API.get('/admin/referral/members');
        const members = data?.members || [];
        if (!members.length) {
            area.innerHTML = '<div class="empty-state"><div class="icon">\u{1F465}</div><h3>Noch keine Mitglieder</h3></div>';
            return;
        }
        area.innerHTML = `<div class="card"><div class="table-wrap"><table>
            <thead><tr><th>Name</th><th>E-Mail</th><th>Code</th><th style="text-align:right;">Klicks</th><th style="text-align:right;">Einladungen</th><th style="text-align:right;">XP</th><th>Status</th></tr></thead>
            <tbody>${members.map(m => `<tr>
                <td class="font-semibold">${H.esc(m.name || '-')}</td>
                <td class="text-sm text-muted">${H.esc(m.email)}</td>
                <td>${m.promo_code ? `<code style="font-size:12px;background:var(--bg-secondary);padding:2px 6px;border-radius:4px;">${H.esc(m.promo_code)}</code>` : '<span class="text-muted">\u2014</span>'}</td>
                <td style="text-align:right;">${m.total_clicks ?? 0}</td>
                <td style="text-align:right;">${m.total_sales ?? 0}</td>
                <td style="text-align:right;font-weight:700;">\u{1FA99} ${m.credits_earned ?? 0}</td>
                <td>${m.affiliate_id ? `<span class="badge badge-${m.aff_status === 'active' ? 'success' : 'neutral'}">${m.aff_status}</span>` : '<span class="text-muted text-sm">Kein Werber</span>'}</td>
            </tr>`).join('')}</tbody></table></div></div>`;
    }

    document.getElementById('ref-tabs').addEventListener('click', (e) => {
        if (!e.target.classList.contains('tab')) return;
        document.querySelectorAll('#ref-tabs .tab').forEach(t => t.classList.remove('active'));
        e.target.classList.add('active');
        renderTab(e.target.dataset.tab);
    });

    renderTab('settings');
}

Router.add('/admin/referral', PageAdminReferral, { auth: true, admin: true });
