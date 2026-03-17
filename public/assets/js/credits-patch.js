/**
 * glulando — Credits Page Patch v2
 * v2: History-Fix + Digistore24-Support
 * - Members sehen Credits NUR wenn Admin member_credits aktiviert hat
 * - Pakete: Stripe ODER Digistore24 je nach Konfiguration
 * - Transaktions-History wird immer angezeigt
 */

if (typeof Router !== 'undefined') {
    Router.add('/credits', async function PageCreditsPatch(_, el) {
        Layout.setTitle('Credits');
        const role = State.user?.role || 'member';
        const isSA = role === 'superadmin';
        const isAdmin = role === 'admin' || isSA;

        if (!isAdmin) {
            const features = State.features || {};
            if (!features.member_credits) {
                el.innerHTML = `<div class="empty-state" style="padding:60px 24px;">
                    <div class="icon" style="font-size:48px;">&#x1f48e;</div>
                    <h3>Credits nicht verfuegbar</h3>
                    <p class="text-muted">Der Betreiber hat das Credit-System fuer Members nicht aktiviert.</p>
                    <a href="/dashboard" data-link class="btn btn-primary mt-4">Zum Dashboard</a>
                </div>`;
                return;
            }
        }

        el.innerHTML = '<h1 class="page-title">Credits</h1><div id="credits-area"><div class="skeleton" style="height:300px"></div></div>';

        const [balance, packages, history] = await Promise.all([
            API.get('/credits/balance'),
            API.get('/credits/packages'),
            API.get('/credits/history?limit=20')
        ]);

        const bal = balance?.balance ?? 0;
        const pkgs = packages?.packages || [];
        const stripeOk = packages?.stripe_enabled || false;

        // Pakete rendern
        let pkgHtml = '';
        if (pkgs.length) {
            pkgHtml = '<h2 class="font-semibold mb-3">Credit-Pakete</h2><div class="kpi-grid mb-6">' + pkgs.map(p => {
                const hasDs24 = !!p.digistore_product_id;
                const hasStripe = stripeOk && !hasDs24;
                const btnAttr = hasDs24
                    ? `class="btn btn-primary btn-block buy-ds24" data-url="https://www.digistore24.com/product/${H.esc(p.digistore_product_id)}"`
                    : `class="btn btn-primary btn-block buy-credits" data-id="${p.id}"`;
                return `<div class="card" style="text-align:center;padding:20px;">
                    ${p.badge ? '<span class="badge badge-warning mb-2">' + H.esc(p.badge) + '</span>' : ''}
                    <h3>${H.esc(p.name)}</h3>
                    <div style="font-size:28px;font-weight:700;margin:8px 0;">${p.credits}</div>
                    <div class="text-muted mb-3">${H.formatEur(p.price_eur)}</div>
                    <button ${btnAttr}>Kaufen</button>
                </div>`;
            }).join('') + '</div>';
        }

        // History rendern
        const hist = history?.transactions || [];
        let histHtml = '';
        if (hist.length) {
            histHtml = '<h2 class="font-semibold mb-3">Letzte Transaktionen</h2><div class="card"><div class="table-wrap"><table>'
                + '<thead><tr><th>Datum</th><th>Beschreibung</th><th style="text-align:right">Credits</th><th style="text-align:right">Saldo</th></tr></thead><tbody>'
                + hist.slice(0, 15).map(h => {
                    const d = h.created_at ? new Date(h.created_at).toLocaleDateString('de-DE') : '--';
                    const color = h.amount > 0 ? '#22C55E' : '#EF4444';
                    const sign = h.amount > 0 ? '+' : '';
                    return `<tr>
                        <td class="text-sm">${d}</td>
                        <td class="text-sm">${H.esc(h.description || h.type || '')}</td>
                        <td class="text-sm font-semibold" style="color:${color};text-align:right">${sign}${h.amount}</td>
                        <td class="text-sm text-muted" style="text-align:right">${h.balance_after ?? '--'}</td>
                    </tr>`;
                }).join('')
                + '</tbody></table></div></div>';
        }

        document.getElementById('credits-area').innerHTML = `
            <div class="card kpi-card mb-6" style="text-align:center;padding:28px;">
                <div class="kpi-label">Dein Guthaben</div>
                <div class="kpi-value" style="font-size:44px;">${bal} Credits</div>
            </div>
            ${pkgHtml}
            ${histHtml}`;

        // Stripe Kauf-Buttons
        el.querySelectorAll('.buy-credits').forEach(b => {
            b.addEventListener('click', async () => {
                b.disabled = true;
                b.innerHTML = '<span class="spinner-sm"></span>';
                const res = await API.post('/credits/purchase', { package_id: parseInt(b.dataset.id) });
                if (res?.checkout_url) window.location.href = res.checkout_url;
                else { b.disabled = false; b.textContent = 'Kaufen'; }
            });
        });

        // Digistore24 Kauf-Buttons
        el.querySelectorAll('.buy-ds24').forEach(b => {
            b.addEventListener('click', () => {
                const url = b.dataset.url;
                const email = State.user?.email || '';
                const sep = url.includes('?') ? '&' : '?';
                window.open(url + sep + 'email=' + encodeURIComponent(email), '_blank');
            });
        });

    }, { auth: true });
}
