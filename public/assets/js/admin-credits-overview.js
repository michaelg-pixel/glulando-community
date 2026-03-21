/**
 * glulando — Admin Credits-Übersicht v1.3
 * v1.3: Mobile-Optimierung komplett - kein Overflow, kein Button-Cutoff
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
.ac-kpi-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin-bottom:20px}
.ac-kpi{border-radius:10px;padding:16px;background:var(--card-bg,var(--bg-secondary));border:1px solid var(--border)}
.ac-kpi-label{font-size:13px;color:var(--text-secondary);margin-bottom:6px}
.ac-kpi-val{font-size:28px;font-weight:700}
.ac-kpi-sub{font-size:12px;color:var(--text-secondary);margin-top:2px}
.ac-pkg-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:14px;margin-bottom:24px}
.ac-pkg-card{border-radius:10px;padding:20px;background:var(--card-bg,var(--bg-secondary));border:1px solid var(--border);display:flex;flex-direction:column}
.ac-pkg-name{font-size:15px;font-weight:700;margin-bottom:6px}
.ac-pkg-credits{font-size:28px;font-weight:700;margin-bottom:4px}
.ac-pkg-price{font-size:17px;font-weight:600;color:var(--text-secondary)}
.ac-pkg-per{font-size:12px;color:var(--text-secondary);margin-bottom:12px}
.ac-pkg-card .btn{margin-top:auto;width:100%;padding:10px;font-size:14px;border-radius:8px}
.ac-pkg-badge{display:inline-block;background:var(--warning,#F59E0B);color:#000;font-size:10px;font-weight:600;padding:2px 8px;border-radius:10px;margin-left:6px;vertical-align:middle}
@media(max-width:768px){
  .ac-kpi-grid{grid-template-columns:repeat(2,1fr);gap:8px}
  .ac-kpi{padding:12px}
  .ac-kpi-val{font-size:22px}
  .ac-kpi-label{font-size:12px}
  .ac-pkg-grid{grid-template-columns:repeat(2,1fr);gap:10px}
  .ac-pkg-card{padding:14px}
  .ac-pkg-credits{font-size:22px}
  .ac-pkg-price{font-size:15px}
  .ac-pkg-card .btn{font-size:13px;padding:8px}
}
@media(max-width:480px){
  .ac-kpi-grid{grid-template-columns:1fr 1fr;gap:8px}
  .ac-kpi{padding:10px 12px}
  .ac-kpi-val{font-size:20px}
  .ac-kpi-label{font-size:11px}
  .ac-pkg-grid{grid-template-columns:1fr;gap:10px}
  .ac-pkg-card{flex-direction:row;align-items:center;padding:12px 14px;gap:10px}
  .ac-pkg-left{flex:1;min-width:0}
  .ac-pkg-name{font-size:13px;margin-bottom:2px}
  .ac-pkg-credits{font-size:20px;margin-bottom:2px}
  .ac-pkg-price{font-size:14px}
  .ac-pkg-per{font-size:11px;margin-bottom:0}
  .ac-pkg-card .btn{width:auto;flex-shrink:0;padding:10px 18px;margin-top:0;font-size:13px;font-weight:600}
  .ac-pkg-badge{font-size:9px;padding:1px 6px;margin-left:4px}
  .ac-hist-table th,.ac-hist-table td{padding:6px 8px!important;font-size:12px!important}
  .ac-hist-table .ac-hist-desc{max-width:100px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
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
        <div class="ac-kpi-grid">
            <div class="ac-kpi" style="border-left:3px solid #3B82F6;">
                <div class="ac-kpi-label">Verfuegbar</div>
                <div class="ac-kpi-val">${bal} &#x1F48E;</div>
            </div>
            <div class="ac-kpi">
                <div class="ac-kpi-label">Monatlich</div>
                <div class="ac-kpi-val">+${monthly}</div>
                <div class="ac-kpi-sub">${planData ? H.esc(planData.label) : plan || '&#8212;'}</div>
            </div>
            <div class="ac-kpi">
                <div class="ac-kpi-label">Verbraucht gesamt</div>
                <div class="ac-kpi-val">${totalUsed}</div>
            </div>
            <div class="ac-kpi">
                <div class="ac-kpi-label">Naechste Gutschrift</div>
                <div class="ac-kpi-val" style="font-size:inherit">${nextGrant ? new Date(nextGrant).toLocaleDateString('de-DE') : '1. des Monats'}</div>
            </div>
        </div>

        <h2 style="font-size:16px;font-weight:600;margin-bottom:12px;">Credits nachkaufen</h2>
        <div class="ac-pkg-grid" id="ac-packages"></div>

        <h2 style="font-size:16px;font-weight:600;margin-bottom:12px;">Transaktions-Historie</h2>
        <div class="card" id="ac-history"></div>`;

        // Pakete rendern
        const pkgs = packages?.packages || [];
        const pkgArea = document.getElementById('ac-packages');
        if (pkgs.length) {
            pkgArea.innerHTML = pkgs.map(p => {
                const perCredit = p.credits > 0 ? (p.price_eur / p.credits).toFixed(3) : '0';
                const badge = p.badge_text ? `<span class="ac-pkg-badge">${H.esc(p.badge_text)}</span>` : '';
                return `<div class="ac-pkg-card">
                    <div class="ac-pkg-left">
                        <div class="ac-pkg-name">${H.esc(p.name)}${badge}</div>
                        <div class="ac-pkg-credits">${p.credits} &#x1F48E;</div>
                        <div class="ac-pkg-price">&euro;${Number(p.price_eur).toFixed(2)}</div>
                        <div class="ac-pkg-per">&euro;${perCredit} / Credit</div>
                    </div>
                    <button class="btn btn-primary buy-pkg" data-id="${p.id}">Jetzt kaufen</button>
                </div>`;
            }).join('');
        } else {
            pkgArea.innerHTML = '<div class="card" style="text-align:center;padding:32px;"><p class="text-muted">Keine Pakete verfuegbar.</p></div>';
        }

        // Kauf-Handler
        pkgArea.querySelectorAll('.buy-pkg').forEach(btn => {
            btn.addEventListener('click', async () => {
                btn.disabled = true;
                btn.innerHTML = '<span class="spinner-sm"></span>';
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
            histArea.innerHTML = `<div class="table-wrap"><table class="ac-hist-table">
                <thead><tr><th>Datum</th><th>Typ</th><th>Beschreibung</th><th style="text-align:right">Credits</th><th style="text-align:right">Saldo</th></tr></thead>
                <tbody>${hist.map(h => `<tr>
                    <td class="text-sm">${h.created_at ? new Date(h.created_at).toLocaleDateString('de-DE') : '&#8212;'}</td>
                    <td class="text-sm">${typLabels[h.type] || h.type || '&#8212;'}</td>
                    <td class="text-sm ac-hist-desc">${H.esc(h.description || h.feature_key || '')}</td>
                    <td class="text-sm font-semibold" style="text-align:right;color:${h.amount > 0 ? '#22C55E' : '#EF4444'}">${h.amount > 0 ? '+' : ''}${h.amount}</td>
                    <td class="text-sm text-muted" style="text-align:right">${h.balance_after ?? '&#8212;'}</td>
                </tr>`).join('')}</tbody>
            </table></div>`;
        } else {
            histArea.innerHTML = '<div style="padding:24px;text-align:center" class="text-muted text-sm">Noch keine Transaktionen.</div>';
        }

    }, { auth: true, admin: true });
}
