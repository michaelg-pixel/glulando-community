/**
 * glulando SPA — Admin Referral v2.2
 * v2.2 15.08.2026: CREDITS ENTFERNT. Die KPI-Karte "Credit-Pool" und das
 *      Eingabefeld "Bonus-Credits pro Einladung" stammten aus dem alten
 *      Credit-Modell, das es nicht mehr gibt. Beide waren irrefuehrend:
 *      reward_credits steht bei allen Communities laengst auf 0, es wurde
 *      also ohnehin nichts vergeben — die Oberflaeche suggerierte aber eine
 *      aktive Funktion und einen Pool, aus dem etwas abflisst.
 *      Beim Speichern wird reward_credits jetzt fest mit 0 uebergeben, damit
 *      der Standardwert des Controllers (10) nicht versehentlich greift und
 *      Credit-Vergaben reaktiviert.
 *      Die KPI "Punkte vergeben" bleibt: dort zaehlt affiliate_rewards
 *      .credits_granted heute die tatsaechlich gutgeschriebenen PUNKTE
 *      (siehe ReferralFraudService::grantReward).
 * v2.1: Cross-Link zu Rewards-Shop, KPI "Eingelöste Rewards", Wording "XP" -> "Punkte"
 * v2.0: + Leaderboard Tab mit KI-Tipp
 */

async function PageAdminReferral(_, el) {
    Layout.setTitle('Referral-Programm');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">&#x1F517; Referral-Programm</h1>
    </div>
    <div id="ref-stats" class="kpi-grid mb-4">${'<div class="card kpi-card skeleton" style="height:80px"></div>'.repeat(4)}</div>
    <div class="tabs mb-4" id="ref-tabs">
        <button class="tab active" data-tab="settings">&#x2699;&#xFE0F; Einstellungen</button>
        <button class="tab" data-tab="members">&#x1F465; Werber</button>
        <button class="tab" data-tab="leaderboard">&#x1F3C6; Leaderboard</button>
    </div>
    <div id="ref-content"><div class="skeleton" style="height:300px"></div></div>`;

    // Parallel laden: Referral-Settings + Gamification-Stats (für "Eingelöste Rewards")
    const [data, gamiStats] = await Promise.all([
        API.get('/admin/referral/settings'),
        API.get('/admin/gamification/stats').catch(() => null),
    ]);
    if (!data) return;
    const s = data.settings;
    const st = data.stats || {};
    const rs = data.reward_stats || {};
    const redemptions = gamiStats?.total_redemptions ?? 0;

    // v2.2: Credit-Pool-Karte entfernt (Funktion existiert nicht mehr).
    document.getElementById('ref-stats').innerHTML = `
        <div class="card kpi-card"><div class="kpi-label">Aktive Werber</div><div class="kpi-value">${st.active ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Gesamt-Klicks</div><div class="kpi-value">${st.total_clicks ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Punkte vergeben</div><div class="kpi-value">&#x2B50; ${rs.credits_granted ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Eingel&ouml;ste Rewards</div><div class="kpi-value">&#x1F381; ${redemptions}</div></div>`;

    async function renderTab(tab) {
        document.querySelectorAll('#ref-tabs .tab').forEach(t => t.classList.toggle('active', t.dataset.tab === tab));
        const area = document.getElementById('ref-content');
        if (tab === 'settings') renderSettings(area, s);
        else if (tab === 'members') await renderMembers(area);
        else if (tab === 'leaderboard') await renderLeaderboard(area);
    }

    function renderSettings(area, s) {
        area.innerHTML = `
        <div class="card"><div class="card-body" style="max-width:600px;">
            <div class="flex items-center gap-3 mb-4">
                <label class="switch"><input type="checkbox" id="ref-enabled" ${s.enabled ? 'checked' : ''}><span class="slider"></span></label>
                <span class="font-semibold">Referral-Programm aktivieren</span>
            </div>
            <p class="text-sm text-muted mb-4">Wenn aktiv, k&ouml;nnen deine Mitglieder einen pers&ouml;nlichen Einladungslink teilen. Sobald ein geworbener User der Community beitritt, erh&auml;lt der Werber Punkte &mdash; einl&ouml;sbar im Rewards-Shop.</p>
            <div class="form-group"><label class="form-label">Punkte pro Einladung</label>
                <input class="form-input" id="ref-xp" type="number" min="0" max="5000" value="${s.reward_xp}" style="max-width:160px;">
                <span class="text-xs text-muted">Einl&ouml;sbar im Rewards-Shop (Kurse u. a.)</span></div>
            <div class="form-group"><label class="form-label">Max. Belohnungen pro Tag pro Werber</label>
                <input class="form-input" id="ref-max" type="number" min="1" max="100" value="${s.max_rewards_per_day}" style="max-width:120px;"></div>
            <div class="form-group"><label class="form-label">Willkommenstext (auf der Einladungsseite)</label>
                <textarea class="form-textarea" id="ref-text" rows="3" maxlength="500" placeholder="z.B. Lade Freunde ein und sammle Punkte!">${H.esc(s.welcome_text || '')}</textarea></div>
            <button class="btn btn-primary" id="ref-save">${icon('save')} Speichern</button>
        </div></div>

        <div class="card mt-4" style="border-left:3px solid var(--primary);background:var(--bg-secondary);">
            <div class="card-body" style="padding:16px;">
                <div class="flex items-start gap-3" style="flex-wrap:wrap;">
                    <span style="font-size:24px;flex-shrink:0;">&#x1F381;</span>
                    <div style="flex:1;min-width:200px;">
                        <div class="font-semibold mb-1">Wof&uuml;r geben Member ihre Punkte aus?</div>
                        <p class="text-sm text-muted mb-0">Punkte werden im <strong>Rewards-Shop</strong> gegen Kurse, Webinare oder Custom-Belohnungen eingel&ouml;st. Lege dort fest, was Member freischalten k&ouml;nnen.</p>
                    </div>
                    <button class="btn btn-primary btn-sm" id="ref-goto-rewards" style="white-space:nowrap;flex-shrink:0;">Rewards-Shop &rarr;</button>
                </div>
            </div>
        </div>`;

        document.getElementById('ref-save').addEventListener('click', async () => {
            const btn = document.getElementById('ref-save');
            btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>';
            const res = await API.patch('/admin/referral/settings', {
                enabled: document.getElementById('ref-enabled').checked,
                // v2.2: Credits gibt es nicht mehr. Fest 0 senden, sonst greift
                // der Controller-Default (10) und reaktiviert die Vergabe.
                reward_credits: 0,
                reward_xp: parseInt(document.getElementById('ref-xp').value) || 50,
                max_rewards_per_day: parseInt(document.getElementById('ref-max').value) || 5,
                welcome_text: document.getElementById('ref-text').value.trim(),
            });
            if (res) Toast.success('Einstellungen gespeichert!');
            btn.disabled = false; btn.innerHTML = `${icon('save')} Speichern`;
        });

        document.getElementById('ref-goto-rewards').addEventListener('click', () => {
            Router.navigate('/admin/gamification');
        });
    }

    async function renderMembers(area) {
        area.innerHTML = '<div class="skeleton" style="height:200px"></div>';
        const data = await API.get('/admin/referral/members');
        const members = data?.members || [];
        if (!members.length) { area.innerHTML = '<div class="empty-state"><div class="icon">&#x1F465;</div><h3>Noch keine Mitglieder</h3></div>'; return; }
        area.innerHTML = `<div class="card"><div class="table-wrap"><table>
            <thead><tr><th>Name</th><th>E-Mail</th><th>Code</th><th style="text-align:right;">Klicks</th><th style="text-align:right;">Einladungen</th><th style="text-align:right;">Punkte</th><th>Status</th></tr></thead>
            <tbody>${members.map(m => `<tr>
                <td class="font-semibold">${H.esc(m.name || '-')}</td>
                <td class="text-sm text-muted">${H.esc(m.email)}</td>
                <td>${m.promo_code ? `<code style="font-size:12px;background:var(--bg-secondary);padding:2px 6px;border-radius:4px;">${H.esc(m.promo_code)}</code>` : '<span class="text-muted">&mdash;</span>'}</td>
                <td style="text-align:right;">${m.total_clicks ?? 0}</td>
                <td style="text-align:right;">${m.total_sales ?? 0}</td>
                <td style="text-align:right;font-weight:700;">&#x2B50; ${m.credits_earned ?? 0}</td>
                <td>${m.affiliate_id ? `<span class="badge badge-${m.aff_status === 'active' ? 'success' : 'neutral'}">${m.aff_status}</span>` : '<span class="text-muted text-sm">Kein Werber</span>'}</td>
            </tr>`).join('')}</tbody></table></div></div>`;
    }

    async function renderLeaderboard(area) {
        area.innerHTML = '<div class="skeleton" style="height:200px"></div>';
        const data = await API.get('/admin/referral/leaderboard');
        const leaders = data?.leaders || [];

        const tipHtml = data?.ai_tip ? `
        <div class="card mb-4" style="border-left:3px solid var(--primary);background:var(--bg-secondary);">
            <div class="card-body" style="padding:14px 16px;">
                <div class="flex items-start gap-2">
                    <span style="font-size:20px;">&#x1F916;</span>
                    <div><div class="text-xs text-muted mb-1">KI-Analyse</div><div class="text-sm">${H.esc(data.ai_tip)}</div></div>
                </div>
            </div>
        </div>` : '';

        if (!leaders.length) {
            area.innerHTML = tipHtml + '<div class="empty-state"><div class="icon">&#x1F3C6;</div><h3>Noch keine Werber-Daten</h3><p class="text-muted">Aktiviere das Referral-Programm und informiere deine Member.</p></div>';
            return;
        }

        const rows = leaders.map((l, i) => {
            const medal = i === 0 ? '&#x1F947;' : i === 1 ? '&#x1F948;' : i === 2 ? '&#x1F949;' : `${i + 1}.`;
            const rate = l.total_clicks > 0 ? Math.round(l.total_sales / l.total_clicks * 100) + '%' : '—';
            return `<tr>
                <td style="text-align:center;font-size:18px;">${medal}</td>
                <td class="font-semibold">${H.esc(l.name || '-')}</td>
                <td><code style="font-size:11px;background:var(--bg-secondary);padding:2px 5px;border-radius:4px;">${H.esc(l.promo_code)}</code></td>
                <td style="text-align:right;">${l.total_clicks ?? 0}</td>
                <td style="text-align:right;font-weight:700;color:var(--success);">${l.total_sales ?? 0}</td>
                <td style="text-align:right;">${rate}</td>
                <td style="text-align:right;font-weight:700;">&#x2B50; ${l.credits_earned ?? 0}</td>
            </tr>`;
        }).join('');

        area.innerHTML = tipHtml + `<div class="card"><div class="table-wrap"><table>
            <thead><tr><th style="text-align:center;">#</th><th>Name</th><th>Code</th><th style="text-align:right;">Klicks</th><th style="text-align:right;">Einladungen</th><th style="text-align:right;">Conv.</th><th style="text-align:right;">Punkte</th></tr></thead>
            <tbody>${rows}</tbody></table></div></div>`;
    }

    document.getElementById('ref-tabs').addEventListener('click', (e) => {
        if (!e.target.classList.contains('tab')) return;
        renderTab(e.target.dataset.tab);
    });

    renderTab('settings');
}

Router.add('/admin/referral', PageAdminReferral, { auth: true, admin: true });
