/**
 * glulando — Admin Credits-Übersicht v1
 * Zeigt Admins: Guthaben, monatliche Credits, Stripe-Nachkauf, Historie
 * SuperAdmin wird auf /superadmin/credits weitergeleitet (Marge-Kalkulator)
 */

if (typeof Router !== 'undefined') {
    Router.add('/admin/credits', async function PageAdminCreditsOverview(_, el) {
        // SuperAdmin → redirect zum Marge-Kalkulator
        if (State.user?.role === 'superadmin') {
            Router.navigate('/superadmin/credits');
            return;
        }

        Layout.setTitle('Meine Credits');
        el.innerHTML = '<h1 class="page-title">💎 Meine Credits</h1><div id="ac-area"><div class="skeleton" style="height:400px"></div></div>';

        const [balance, packages, history] = await Promise.all([
            API.get('/credits/balance'),
            API.get('/credits/packages'),
            API.get('/credits/history?limit=30'),
        ]);

        const bal = balance?.balance ?? 0;
        const plan = balance?.plan || State.user?.plan || '';
        const planData = typeof PLANS !== 'undefined' ? PLANS[plan] : null;
        const monthly = planData?.credits_monthly || balance?.monthly_credits || 0;
        const totalUsed = balance?.total_used || 0;
        const nextGrant = balance?.next_grant_date || null;

        const area = document.getElementById('ac-area');
        area.innerHTML = `
        <div class="kpi-grid mb-4">
            <div class="card kpi-card" style="border-left:4px solid #3B82F6;">
                <div class="kpi-label">Verfuegbar</div>
                <div class="kpi-value" style="font-size:36px;">${bal} 💎</div>
            </div>
            <div class="card kpi-card">
                <div class="kpi-label">Monatlich</div>
                <div class="kpi-value">+${monthly}</div>
                <div class="kpi-sub">${planData ? planData.label : plan || '—'}</div>
            </div>
            <div class="card kpi-card">
                <div class="kpi-label">Verbraucht gesamt</div>
                <div class="kpi-value">${totalUsed}</div>
            </div>
            <div class="card kpi-card">
                <div class="kpi-label">Naechste Gutschrift</div>
                <div class="kpi-value text-sm">${nextGrant ? new Date(nextGrant).toLocaleDateString('de-DE') : '1. des Monats'}</div>
            </div>
        </div>

        <h2 class="font-semibold mb-3" style="font-size:16px;">Credits nachkaufen</h2>
        <div class="kpi-grid mb-6" id="ac-packages"></div>

        <h2 class="font-semibold mb-3" style="font-size:16px;">Transaktions-Historie</h2>
        <div class="card" id="ac-history"></div>`;

        // Pakete rendern
        const pkgs = packages?.packages || [];
        const pkgArea = document.getElementById('ac-packages');
        if (pkgs.length) {
            pkgArea.innerHTML = pkgs.map(p => {
                const perCredit = p.credits > 0 ? (p.price_eur / p.credits).toFixed(3) : '0';
                return `<div class="card" style="text-align:center;padding:24px;position:relative;">
                    ${p.badge_text ? `<span class="badge badge-warning" style="position:absolute;top:12px;right:12px;font-size:11px;">${H.esc(p.badge_text)}</span>` : ''}
                    <h3 style="margin-bottom:4px;">${H.esc(p.name)}</h3>
                    <div style="font-size:32px;font-weight:700;margin:8px 0;">${p.credits} 💎</div>
                    <div class="text-muted mb-1" style="font-size:20px;font-weight:600;">€${Number(p.price_eur).toFixed(2)}</div>
                    <div class="text-xs text-muted mb-4">€${perCredit} pro Credit</div>
                    <button class="btn btn-primary btn-block buy-pkg" data-id="${p.id}" data-name="${H.esc(p.name)}">Jetzt kaufen</button>
                </div>`;
            }).join('');
        } else {
            pkgArea.innerHTML = '<div class="card" style="text-align:center;padding:32px;"><p class="text-muted">Keine Pakete verfuegbar.</p></div>';
        }

        // Kauf-Handler (Stripe Checkout)
        pkgArea.querySelectorAll('.buy-pkg').forEach(btn => {
            btn.addEventListener('click', async () => {
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-sm"></span> Weiterleitung…';
                const res = await API.post('/credits/purchase', { package_id: parseInt(btn.dataset.id) });
                if (res?.checkout_url) {
                    window.location.href = res.checkout_url;
                } else if (res?.error) {
                    Toast.error(res.error);
                    btn.disabled = false; btn.textContent = 'Jetzt kaufen';
                } else {
                    Toast.error('Stripe Checkout konnte nicht gestartet werden.');
                    btn.disabled = false; btn.textContent = 'Jetzt kaufen';
                }
            });
        });

        // Historie rendern
        const hist = history?.transactions || history?.history || [];
        const histArea = document.getElementById('ac-history');
        if (hist.length) {
            const typLabels = {
                monthly_grant: '📅 Monatlich', launch_bonus: '🚀 Launch-Bonus',
                purchase: '💳 Zukauf', usage: '⚡ Verbrauch',
                refund: '↩️ Erstattung', admin_adjustment: '🔧 Anpassung',
            };
            histArea.innerHTML = `<div class="table-wrap"><table>
                <thead><tr><th>Datum</th><th>Typ</th><th>Beschreibung</th><th style="text-align:right;">Credits</th><th style="text-align:right;">Saldo</th></tr></thead>
                <tbody>${hist.map(h => `<tr>
                    <td class="text-sm">${h.created_at ? new Date(h.created_at).toLocaleDateString('de-DE') : '—'}</td>
                    <td class="text-sm">${typLabels[h.type] || h.type || '—'}</td>
                    <td class="text-sm">${H.esc(h.description || h.feature_key || '')}</td>
                    <td class="text-sm font-semibold" style="text-align:right;color:${h.amount > 0 ? '#22C55E' : '#EF4444'};">${h.amount > 0 ? '+' : ''}${h.amount}</td>
                    <td class="text-sm text-muted" style="text-align:right;">${h.balance_after ?? '—'}</td>
                </tr>`).join('')}</tbody>
            </table></div>`;
        } else {
            histArea.innerHTML = '<div style="padding:24px;text-align:center;" class="text-muted text-sm">Noch keine Transaktionen.</div>';
        }

    }, { auth: true, admin: true });
}
