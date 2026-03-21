/**
 * glulando — Admin Credits-Übersicht v1.2
 * v1.2: Mobile-Optimierung - Button-Overlap Fix
 * Zeigt Admins: Guthaben, monatliche Credits, Stripe-Nachkauf, Historie
 * SuperAdmin wird auf /superadmin/credits weitergeleitet (Marge-Kalkulator)
 */

if (typeof Router !== 'undefined') {
    Router.add('/admin/credits', async function PageAdminCreditsOverview(_, el) {
        if (State.user?.role === 'superadmin') { Router.navigate('/superadmin/credits'); return; }

        Layout.setTitle('Meine Credits');

        if (!document.getElementById('ac-mobile-style')) {
            const st = document.createElement('style'); st.id = 'ac-mobile-style';
            st.textContent = `
.ac-pkg-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:16px;margin-bottom:24px}
.ac-pkg-card{text-align:center;padding:24px;position:relative;display:flex;flex-direction:column}
.ac-pkg-credits{font-size:32px;font-weight:700;margin:8px 0}
.ac-pkg-price{font-size:20px;font-weight:600}
.ac-pkg-info{flex:1}
.ac-balance-value{font-size:36px}
.ac-pkg-card .btn{margin-top:auto}
@media(max-width:768px){
  .ac-pkg-grid{grid-template-columns:repeat(2,1fr);gap:10px}
  .ac-pkg-card{padding:16px}
  .ac-pkg-credits{font-size:24px;margin:4px 0}
  .ac-pkg-price{font-size:16px}
  .ac-pkg-card h3{font-size:14px}
  .ac-pkg-card .text-xs{font-size:10px}
  .ac-pkg-card .badge{font-size:9px!important;top:6px!important;right:6px!important;padding:2px 6px}
  .ac-pkg-card .btn{font-size:13px;padding:8px 12px;min-height:38px;width:100%}
  .ac-balance-value{font-size:28px}
  .kpi-grid{grid-template-columns:repeat(2,1fr)!important;gap:10px!important}
}
@media(max-width:480px){
  .ac-pkg-grid{grid-template-columns:1fr;gap:12px}
  .ac-pkg-card{flex-direction:row;align-items:center;gap:12px;text-align:left;padding:14px 16px}
  .ac-pkg-info{flex:1;min-width:0}
  .ac-pkg-card h3{margin:0;font-size:14px;display:inline-flex;align-items:center;gap:6px;flex-wrap:wrap}
  .ac-pkg-credits{font-size:22px;margin:2px 0}
  .ac-pkg-price{font-size:15px;margin:0}
  .ac-pkg-card .per-credit{font-size:11px;color:var(--text-secondary);margin-top:2px}
  .ac-pkg-card .btn{white-space:nowrap;flex-shrink:0;font-size:13px;padding:10px 16px;width:auto;margin-top:0;border-radius:8px}
  .ac-pkg-card .badge{position:static!important;font-size:9px;padding:2px 6px;vertical-align:middle}
  .kpi-grid{grid-template-columns:1fr 1fr!important;gap:8px!important}
  .kpi-card .kpi-value{font-size:18px!important}
  .kpi-card .kpi-label{font-size:12px!important}
  .kpi-card{padding:12px!important}
  .ac-balance-value{font-size:24px!important}
}`;
            document.head.appendChild(st);
        }

        el.innerHTML = '<h1 class="page-title">Meine Credits</h1><div id="ac-area"><div class="skeleton" style="height:400px"></div></div>';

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
                <div class="kpi-value ac-balance-value">${bal} 💎</div>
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
        <div class="ac-pkg-grid" id="ac-packages"></div>

        <h2 class="font-semibold mb-3" style="font-size:16px;">Transaktions-Historie</h2>
        <div class="card" id="ac-history"></div>`;

        // Pakete rendern
        const pkgs = packages?.packages || [];
        const pkgArea = document.getElementById('ac-packages');
        if (pkgs.length) {
            pkgArea.innerHTML = pkgs.map(p => {
                const perCredit = p.credits > 0 ? (p.price_eur / p.credits).toFixed(3) : '0';
                const badgeHtml = p.badge_text ? `<span class="badge badge-warning" style="position:absolute;top:12px;right:12px;font-size:11px;">${H.esc(p.badge_text)}</span>` : '';
                return `<div class="card ac-pkg-card">
                    <div class="ac-pkg-info">
                        <h3>${H.esc(p.name)}${badgeHtml}</h3>
                        <div class="ac-pkg-credits">${p.credits} 💎</div>
                        <div class="text-muted ac-pkg-price">&euro;${Number(p.price_eur).toFixed(2)}</div>
                        <div class="per-credit text-xs text-muted">&euro;${perCredit} / Credit</div>
                    </div>
                    <button class="btn btn-primary buy-pkg" data-id="${p.id}" data-name="${H.esc(p.name)}">Jetzt kaufen</button>
                </div>`;
            }).join('');
        } else {
            pkgArea.innerHTML = '<div class="card" style="text-align:center;padding:32px;"><p class="text-muted">Keine Pakete verfuegbar.</p></div>';
        }

        // Kauf-Handler
        pkgArea.querySelectorAll('.buy-pkg').forEach(btn => {
            btn.addEventListener('click', async () => {
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-sm"></span> Weiterleitung…';
                const res = await API.post('/credits/purchase', { package_id: parseInt(btn.dataset.id) });
                if (res?.checkout_url) {
                    window.location.href = res.checkout_url;
                } else {
                    Toast.error(res?.error || 'Stripe Checkout konnte nicht gestartet werden.');
                    btn.disabled = false; btn.textContent = 'Jetzt kaufen';
                }
            });
        });

        // Historie rendern
        const hist = history?.transactions || history?.history || [];
        const histArea = document.getElementById('ac-history');
        if (hist.length) {
            const typLabels = {
                monthly_grant: 'Monatlich', launch_bonus: 'Bonus',
                purchase: 'Zukauf', usage: 'Verbrauch',
                refund: 'Erstattung', admin_adjustment: 'Anpassung',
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
