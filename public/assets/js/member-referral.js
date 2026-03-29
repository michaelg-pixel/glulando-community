/**
 * glulando SPA — Member Referral v1.1
 * Referral-Link anzeigen, kopieren, Stats sehen
 * Belohnung bei Community-Beitritt (nicht Kauf)
 */

async function PageMemberReferral(_, el) {
    Layout.setTitle('Weiterempfehlen');
    el.innerHTML = '<div class="skeleton" style="height:400px"></div>';

    const data = await API.get('/referral/my');
    if (!data) return;

    if (!data.enabled) {
        el.innerHTML = `<div class="empty-state" style="padding:60px 20px;">
            <div class="icon" style="font-size:48px;">🔗</div>
            <h3>Referral-Programm nicht verfügbar</h3>
            <p class="text-muted">${H.esc(data.message || 'Das Referral-Programm ist aktuell nicht aktiv.')}</p>
        </div>`;
        return;
    }

    const s = data.stats;
    const hasCredits = data.reward_per_referral > 0;
    const hasXp = data.xp_per_referral > 0;
    let rewardLabel = '';
    if (hasCredits && hasXp) rewardLabel = `<strong>\u{1F48E} ${data.reward_per_referral} Credits</strong> + <strong>\u{1FA99} ${data.xp_per_referral} XP</strong>`;
    else if (hasCredits) rewardLabel = `<strong>\u{1F48E} ${data.reward_per_referral} Credits</strong>`;
    else if (hasXp) rewardLabel = `<strong>\u{1FA99} ${data.xp_per_referral} XP</strong>`;

    el.innerHTML = `
    <h1 class="page-title">\u{1F517} Freunde einladen</h1>
    ${data.welcome_text ? `<p class="text-muted mb-4" style="max-width:600px;">${H.esc(data.welcome_text)}</p>` : ''}

    <div class="card mb-4" style="background:linear-gradient(135deg, var(--primary), var(--primary-dark, #5b21b6));color:#fff;border:none;">
        <div class="card-body" style="text-align:center;padding:32px 20px;">
            <div style="font-size:14px;opacity:0.85;margin-bottom:8px;">Dein pers\u00f6nlicher Einladungslink</div>
            <div style="display:flex;align-items:center;gap:8px;justify-content:center;flex-wrap:wrap;">
                <input id="ref-link" readonly value="${H.esc(data.referral_link)}" style="background:rgba(255,255,255,0.15);border:1px solid rgba(255,255,255,0.3);color:#fff;padding:10px 14px;border-radius:8px;font-size:14px;min-width:0;flex:1;max-width:400px;text-align:center;">
                <button class="btn" id="ref-copy" style="background:rgba(255,255,255,0.2);color:#fff;border:1px solid rgba(255,255,255,0.3);white-space:nowrap;">\u{1F4CB} Kopieren</button>
            </div>
            ${rewardLabel ? `<div style="font-size:13px;opacity:0.7;margin-top:12px;">Pro Einladung erh\u00e4ltst du ${rewardLabel}</div>` : ''}
        </div>
    </div>

    <div class="kpi-grid mb-4">
        <div class="card kpi-card"><div class="kpi-label">Klicks</div><div class="kpi-value">${s.total_clicks}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Einladungen</div><div class="kpi-value">${s.total_referrals}</div></div>
        <div class="card kpi-card"><div class="kpi-label">XP verdient</div><div class="kpi-value" style="color:var(--success);">\u{1FA99} ${s.credits_earned}</div></div>
    </div>

    <div class="card mb-4"><div class="card-body">
        <h3 class="mb-3">So funktioniert\u2019s</h3>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:16px;">
            <div style="text-align:center;padding:16px;">
                <div style="font-size:32px;margin-bottom:8px;">1\uFE0F\u20E3</div>
                <div class="font-semibold mb-1">Link teilen</div>
                <div class="text-sm text-muted">Kopiere deinen Link und teile ihn mit Freunden</div>
            </div>
            <div style="text-align:center;padding:16px;">
                <div style="font-size:32px;margin-bottom:8px;">2\uFE0F\u20E3</div>
                <div class="font-semibold mb-1">Freund registriert sich</div>
                <div class="text-sm text-muted">Dein Freund meldet sich \u00fcber deinen Link an</div>
            </div>
            <div style="text-align:center;padding:16px;">
                <div style="font-size:32px;margin-bottom:8px;">3\uFE0F\u20E3</div>
                <div class="font-semibold mb-1">Belohnung kassieren</div>
                <div class="text-sm text-muted">Sobald dein Freund der Community beitritt, bekommst du deine Belohnung</div>
            </div>
        </div>
    </div></div>

    ${data.recent_rewards?.length ? `
    <div class="card"><div class="card-body">
        <h3 class="mb-3">Letzte Einladungen</h3>
        <div class="table-wrap"><table>
            <thead><tr><th>Datum</th><th>Eingeladener</th><th style="text-align:right;">Belohnung</th><th>Status</th></tr></thead>
            <tbody>${data.recent_rewards.map(r => `<tr>
                <td class="text-sm">${H.formatDate(r.created_at)}</td>
                <td>${H.esc(r.referred_name || 'Unbekannt')}</td>
                <td style="text-align:right;font-weight:700;">\u{1FA99} ${r.credits_granted}</td>
                <td><span class="badge badge-${r.status === 'granted' ? 'success' : r.status === 'blocked' ? 'danger' : 'warning'}">${r.status === 'granted' ? '\u2705 Gutgeschrieben' : r.status === 'blocked' ? '\u274C Blockiert' : '\u23F3 Pr\u00fcfung'}</span></td>
            </tr>`).join('')}</tbody>
        </table></div>
    </div></div>` : ''}`;

    // Copy handler
    document.getElementById('ref-copy').addEventListener('click', () => {
        const input = document.getElementById('ref-link');
        input.select();
        navigator.clipboard.writeText(input.value).then(() => {
            Toast.success('Link kopiert!');
            const btn = document.getElementById('ref-copy');
            btn.textContent = '\u2705 Kopiert!';
            setTimeout(() => { btn.textContent = '\u{1F4CB} Kopieren'; }, 2000);
        }).catch(() => {
            document.execCommand('copy');
            Toast.success('Link kopiert!');
        });
    });
}

Router.add('/referral', PageMemberReferral, { auth: true });
