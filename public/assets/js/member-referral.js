/**
 * glulando SPA — Member Referral v1.0
 * Referral-Link anzeigen, kopieren, Stats sehen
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
    el.innerHTML = `
    <h1 class="page-title">🔗 Weiterempfehlen & Credits kassieren</h1>
    ${data.welcome_text ? `<p class="text-muted mb-4" style="max-width:600px;">${H.esc(data.welcome_text)}</p>` : ''}

    <div class="card mb-4" style="background:linear-gradient(135deg, var(--primary), var(--primary-dark, #5b21b6));color:#fff;border:none;">
        <div class="card-body" style="text-align:center;padding:32px 20px;">
            <div style="font-size:14px;opacity:0.85;margin-bottom:8px;">Dein persönlicher Referral-Link</div>
            <div style="display:flex;align-items:center;gap:8px;justify-content:center;flex-wrap:wrap;">
                <input id="ref-link" readonly value="${H.esc(data.referral_link)}" style="background:rgba(255,255,255,0.15);border:1px solid rgba(255,255,255,0.3);color:#fff;padding:10px 14px;border-radius:8px;font-size:14px;min-width:0;flex:1;max-width:400px;text-align:center;">
                <button class="btn" id="ref-copy" style="background:rgba(255,255,255,0.2);color:#fff;border:1px solid rgba(255,255,255,0.3);white-space:nowrap;">📋 Kopieren</button>
            </div>
            <div style="font-size:13px;opacity:0.7;margin-top:12px;">Pro Referral erhältst du <strong>💎 ${data.reward_per_referral} Credits</strong>${data.xp_per_referral ? ` + <strong>🪙 ${data.xp_per_referral} XP</strong>` : ''}</div>
        </div>
    </div>

    <div class="kpi-grid mb-4">
        <div class="card kpi-card"><div class="kpi-label">Klicks</div><div class="kpi-value">${s.total_clicks}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Referrals</div><div class="kpi-value">${s.total_referrals}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Credits verdient</div><div class="kpi-value" style="color:var(--success);">💎 ${s.credits_earned}</div></div>
    </div>

    <div class="card mb-4"><div class="card-body">
        <h3 class="mb-3">So funktioniert's</h3>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:16px;">
            <div style="text-align:center;padding:16px;">
                <div style="font-size:32px;margin-bottom:8px;">1️⃣</div>
                <div class="font-semibold mb-1">Link teilen</div>
                <div class="text-sm text-muted">Kopiere deinen Link und teile ihn mit Freunden</div>
            </div>
            <div style="text-align:center;padding:16px;">
                <div style="font-size:32px;margin-bottom:8px;">2️⃣</div>
                <div class="font-semibold mb-1">Freund registriert sich</div>
                <div class="text-sm text-muted">Dein Freund meldet sich über deinen Link an</div>
            </div>
            <div style="text-align:center;padding:16px;">
                <div style="font-size:32px;margin-bottom:8px;">3️⃣</div>
                <div class="font-semibold mb-1">Erster Kauf</div>
                <div class="text-sm text-muted">Sobald dein Freund Credits kauft, bekommst du deine Belohnung</div>
            </div>
        </div>
    </div></div>

    ${data.recent_rewards?.length ? `
    <div class="card"><div class="card-body">
        <h3 class="mb-3">Letzte Referral-Rewards</h3>
        <div class="table-wrap"><table>
            <thead><tr><th>Datum</th><th>Geworbener</th><th style="text-align:right;">Credits</th><th>Status</th></tr></thead>
            <tbody>${data.recent_rewards.map(r => `<tr>
                <td class="text-sm">${H.formatDate(r.created_at)}</td>
                <td>${H.esc(r.referred_name || 'Unbekannt')}</td>
                <td style="text-align:right;font-weight:700;">💎 ${r.credits_granted}</td>
                <td><span class="badge badge-${r.status === 'granted' ? 'success' : r.status === 'blocked' ? 'danger' : 'warning'}">${r.status === 'granted' ? '✅ Gutgeschrieben' : r.status === 'blocked' ? '❌ Blockiert' : '⏳ Prüfung'}</span></td>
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
            btn.textContent = '✅ Kopiert!';
            setTimeout(() => { btn.textContent = '📋 Kopieren'; }, 2000);
        }).catch(() => {
            document.execCommand('copy');
            Toast.success('Link kopiert!');
        });
    });
}

Router.add('/referral', PageMemberReferral, { auth: true });
