/**
 * glulando — Credits Page Patch v1
 * Überschreibt PageCredits aus app.js:
 * - Members sehen Credits NUR wenn Admin member_credits aktiviert hat
 * - Admins sehen immer ihre Credits + Pakete
 * - SuperAdmin sieht immer alles
 */

if (typeof Router !== 'undefined') {
    // Überschreibt die Route aus app.js
    Router.add('/credits', async function PageCreditsPatch(_, el) {
        Layout.setTitle('Credits');
        const role = State.user?.role || 'member';
        const isSA = role === 'superadmin';
        const isAdmin = role === 'admin' || isSA;

        // Members: prüfen ob Admin member_credits aktiviert hat
        if (!isAdmin) {
            const features = State.features || {};
            if (!features.member_credits) {
                el.innerHTML = `<div class="empty-state" style="padding:60px 24px;">
                    <div class="icon" style="font-size:48px;">💎</div>
                    <h3>Credits nicht verfuegbar</h3>
                    <p class="text-muted">Der Betreiber hat das Credit-System fuer Members nicht aktiviert.</p>
                    <a href="/dashboard" data-link class="btn btn-primary mt-4">Zum Dashboard</a>
                </div>`;
                return;
            }
        }

        // Credits laden
        el.innerHTML = '<h1 class="page-title">💎 Credits</h1><div id="credits-area"><div class="skeleton" style="height:300px"></div></div>';
        const [balance, packages, history] = await Promise.all([
            API.get('/credits/balance'),
            API.get('/credits/packages'),
            API.get('/credits/history?limit=20')
        ]);

        const bal = balance?.balance ?? 0;
        const plan = balance?.plan || State.user?.plan || '';
        const planData = typeof PLANS !== 'undefined' ? PLANS[plan] : null;
        const monthlyCredits = planData?.credits_monthly || balance?.monthly_credits || 0;

        // Pakete rendern
        const pkgs = packages?.packages || [];
        const pkgHtml = pkgs.length ? `<h2 class="font-semibold mb-3">Credit-Pakete</h2><div class="kpi-grid mb-6">${pkgs.map(p => `
            <div class="card" style="text-align:center;padding:20px;">
                ${p.badge_text ? `<span class="badge badge-warning mb-2">${H.esc(p.badge_text)}</span>` : ''}
                <h3>${H.esc(p.name)}</h3>
                <div style="font-size:28px;font-weight:700;margin:8px 0;">${p.credits}</div>
                <div class="text-muted mb-3">${H.formatEur(p.price_eur)}</div>
                <button class="btn btn-primary btn-block buy-credits" data-id="${p.id}">Kaufen</button>
            </div>`).join('')}</div>` : '';

        // History rendern
        const hist = history?.transactions || history?.history || [];
        const histHtml = hist.length ? `<h2 class="font-semibold mb-3">Letzte Transaktionen</h2><div class="card"><div class="table-wrap"><table>
            <thead><tr><th>Datum</th><th>Beschreibung</th><th>Credits</th><th>Saldo</th></tr></thead>
            <tbody>${hist.slice(0, 15).map(h => `<tr>
                <td class="text-sm">${h.created_at ? new Date(h.created_at).toLocaleDateString('de-DE') : '—'}</td>
                <td class="text-sm">${H.esc(h.description || h.type || '')}</td>
                <td class="text-sm font-semibold" style="color:${h.amount > 0 ? '#22C55E' : '#EF4444'};">${h.amount > 0 ? '+' : ''}${h.amount}</td>
                <td class="text-sm text-muted">${h.balance_after ?? '—'}</td>
            </tr>`).join('')}</tbody></table></div></div>` : '';

        document.getElementById('credits-area').innerHTML = `
            <div class="card kpi-card mb-6" style="text-align:center;padding:28px;">
                <div class="kpi-label">Dein Guthaben</div>
                <div class="kpi-value" style="font-size:44px;">${bal} 💎</div>
                ${monthlyCredits ? `<div class="text-sm text-muted mt-2">+${monthlyCredits} Credits/Monat${planData ? ' (' + planData.label + ')' : ''}</div>` : ''}
            </div>
            ${pkgHtml}
            ${histHtml}`;

        // Kauf-Buttons
        el.querySelectorAll('.buy-credits').forEach(b => {
            b.addEventListener('click', async () => {
                b.disabled = true; b.innerHTML = '<span class="spinner-sm"></span>';
                const res = await API.post('/credits/purchase', { package_id: parseInt(b.dataset.id) });
                if (res?.checkout_url) window.location.href = res.checkout_url;
                else { b.disabled = false; b.textContent = 'Kaufen'; }
            });
        });
    }, { auth: true });
}
