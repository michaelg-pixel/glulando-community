/**
 * glulando — SuperAdmin Plans & Billing Tabs v2.0 (Lite-Redesign)
 *
 * v2.0 05.05.2026: Komplettes Lite-Redesign
 *   - Course-Refunds entfernt (Lite hat keine Kurse aktiv)
 *   - + Stripe-Tab (Setup-Status + Anleitung, frontend-only)
 *   - Refunds-Tab nur noch Feature-Refunds (DS24)
 *   - Klarere Tab-Reihenfolge
 *   - Mobile-optimiert (Tabs scrollbar)
 *
 * Tabs:
 *   1. 💵 Revenue          (MRR/ARR + Transaktionen)
 *   2. 🛒 DS24-Mapping     (Produkt-Mappings)
 *   3. 📡 IPN-Logs         (DS24-Webhook-History + Pending)
 *   4. ↩️ Refunds          (DS24-Feature-Refunds in Grace-Period)
 *   5. 💳 Stripe           (Setup-Status + Webhook-URL)
 *   (6.🎁 Upsells          → wird von finance-upsells-tab.js angehängt)
 */
(function () {
    'use strict';

    const fmtEurLocal = (n) => {
        const v = Number(n) || 0;
        try { return v.toLocaleString('de-DE', { style: 'currency', currency: 'EUR', maximumFractionDigits: 2 }); }
        catch (e) { return '€ ' + v.toFixed(2); }
    };
    const fmtDate = (d) => d ? new Date(d).toLocaleString('de-DE', { day:'2-digit', month:'2-digit', year:'numeric', hour:'2-digit', minute:'2-digit' }) : '-';
    const esc = (s) => (typeof H !== 'undefined' && H.esc) ? H.esc(s) : String(s ?? '');

    const TAB_KEY = 'gl_finance_tab';
    const getTab = () => localStorage.getItem(TAB_KEY) || 'revenue';
    const setTab = (t) => { try { localStorage.setItem(TAB_KEY, t); } catch(_){} };

    function renderTabs(active) {
        const tabs = [
            { id: 'revenue',  label: '💵 Revenue' },
            { id: 'mappings', label: '🛒 DS24-Mapping' },
            { id: 'ipn',      label: '📡 IPN-Logs' },
            { id: 'refunds',  label: '↩️ Refunds' },
            { id: 'stripe',   label: '💳 Stripe' },
        ];
        return `<div class="gl-fin-tabs" style="display:flex;gap:8px;overflow-x:auto;padding:4px 0 12px;border-bottom:1px solid var(--border,#1F2937);margin-bottom:16px;-webkit-overflow-scrolling:touch;">
            ${tabs.map(t => `<button class="btn ${t.id===active?'btn-primary':'btn-ghost'} btn-sm gl-fin-tab" data-tab="${t.id}" style="white-space:nowrap;">${t.label}</button>`).join('')}
        </div>`;
    }

    function bindDeleteButtons(host, reload) {
        host.querySelectorAll('.tx-delete').forEach(b => {
            b.addEventListener('click', async (e) => {
                e.preventDefault();
                const id = b.dataset.id;
                if (!id) return;
                if (!confirm('Diesen Eintrag unwiderruflich löschen?')) return;
                b.disabled = true;
                try {
                    await API.del(`/superadmin/billing/transactions/${id}`);
                    if (typeof Toast !== 'undefined') Toast.success('Eintrag gelöscht');
                    await reload();
                } catch (err) {
                    if (typeof Toast !== 'undefined') Toast.error('Löschen fehlgeschlagen');
                    b.disabled = false;
                }
            });
        });
    }

    /* ════════ Tab 1: Revenue ════════ */
    async function renderRevenue(host) {
        host.innerHTML = '<div class="skeleton" style="height:300px"></div>';
        let data;
        try { data = await API.get('/superadmin/billing/revenue'); }
        catch (e) { host.innerHTML = '<div class="empty-state"><div class="icon">⚠️</div><h3>Revenue-Daten nicht ladbar</h3></div>'; return; }
        if (!data) { host.innerHTML = '<div class="empty-state"><div class="icon">💵</div><h3>Keine Daten</h3></div>'; return; }

        const tx = data.transactions || data.recent_transactions || [];
        host.innerHTML = `
        <div class="kpi-grid mb-4">
            <div class="card kpi-card"><div class="kpi-label">MRR</div><div class="kpi-value">${fmtEurLocal(data.mrr??0)}</div></div>
            <div class="card kpi-card"><div class="kpi-label">ARR</div><div class="kpi-value">${fmtEurLocal(data.arr??0)}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Gesamtumsatz</div><div class="kpi-value">${fmtEurLocal(data.lifetime_revenue??data.total??0)}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Kunden</div><div class="kpi-value">${data.total_customers??data.paying_customers??0}</div></div>
        </div>
        <h2 class="font-semibold mb-3">Letzte Transaktionen</h2>
        <div class="card"><div class="table-wrap"><table>
            <thead><tr><th>Datum</th><th>Kunde</th><th>Plan</th><th>Betrag</th><th>Status</th><th style="width:48px;"></th></tr></thead>
            <tbody>${tx.map(t=>`<tr>
                <td class="text-sm">${fmtDate(t.created_at)}</td>
                <td><div class="font-semibold">${esc(t.tenant_name||'—')}</div>${t.email?`<div class="text-sm text-muted">${esc(t.email)}</div>`:''}</td>
                <td class="text-sm">${esc(t.plan||'—')}</td>
                <td class="font-semibold">${fmtEurLocal(t.amount??0)}</td>
                <td><span class="badge badge-${t.status==='completed'?'success':t.status==='pending'?'warning':t.status==='refunded'?'danger':'neutral'}">${t.status||'-'}</span></td>
                <td>${t.id?`<button class="btn btn-ghost btn-sm tx-delete" data-id="${t.id}" title="Eintrag löschen" style="color:#EF4444;padding:4px 8px;">🗑</button>`:''}</td>
            </tr>`).join('')||'<tr><td colspan="6" class="text-muted" style="text-align:center;padding:32px;">Keine Transaktionen</td></tr>'}</tbody>
        </table></div></div>`;

        bindDeleteButtons(host, () => renderRevenue(host));
    }

    /* ════════ Tab 2: DS24-Mappings ════════ */
    async function renderMappings(host) {
        host.innerHTML = '<div class="skeleton" style="height:300px"></div>';
        const data = await API.get('/superadmin/billing/product-mappings');
        if (!data) { host.innerHTML = '<div class="empty-state"><div class="icon">⚠️</div><h3>Keine Mapping-Daten</h3></div>'; return; }

        const m = data.mappings || [];
        const ps = data.platform_settings || [];

        host.innerHTML = `
        <div class="card mb-4"><div class="card-header"><h3>🛒 DS24 Produkt-Mappings</h3></div>
        <div class="card-body" style="padding:0;"><div class="table-wrap"><table>
            <thead><tr><th>DS24 Produkt-ID</th><th>Label</th><th>Plan</th><th>Billing</th><th>Access</th><th>WebApp</th><th>Status</th></tr></thead>
            <tbody>${m.map(r=>`<tr>
                <td class="font-semibold" style="font-family:monospace;">${esc(r.digistore_product_id||'-')}</td>
                <td>${esc(r.label||'-')}</td>
                <td><span class="badge badge-info">${esc(r.plan||'-')}</span></td>
                <td class="text-sm">${esc(r.billing_type||'-')}</td>
                <td class="text-sm">${esc(r.access_level||'-')}</td>
                <td class="text-sm text-muted">${esc(r.webapp_name||('#'+r.webapp_id))}</td>
                <td><span class="badge badge-${r.active?'success':'neutral'}">${r.active?'Aktiv':'Inaktiv'}</span></td>
            </tr>`).join('')||'<tr><td colspan="7" class="text-muted" style="text-align:center;padding:32px;">Keine Mappings</td></tr>'}</tbody>
        </table></div></div></div>

        ${ps.length ? `<div class="card"><div class="card-header"><h3>⚙️ platform_settings (Legacy)</h3></div>
        <div class="card-body" style="padding:0;"><div class="table-wrap"><table>
            <thead><tr><th>Setting-Key</th><th>DS24 Produkt-ID</th></tr></thead>
            <tbody>${ps.map(s=>`<tr>
                <td style="font-family:monospace;">${esc(s.key)}</td>
                <td style="font-family:monospace;" class="font-semibold">${esc(s.product_id)}</td>
            </tr>`).join('')}</tbody>
        </table></div></div></div>` : ''}`;
    }

    /* ════════ Tab 3: IPN-Logs ════════ */
    async function renderIpnLogs(host) {
        host.innerHTML = '<div class="skeleton" style="height:300px"></div>';
        const data = await API.get('/superadmin/billing/ipn-logs?limit=100');
        if (!data) { host.innerHTML = '<div class="empty-state"><div class="icon">⚠️</div><h3>Keine IPN-Daten</h3></div>'; return; }

        const s = data.stats || {};
        const logs = data.logs || [];
        const pending = data.pending || [];

        host.innerHTML = `
        <div class="kpi-grid mb-4">
            <div class="card kpi-card"><div class="kpi-label">IPNs gesamt</div><div class="kpi-value">${s.total_ipn??0}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Payments</div><div class="kpi-value" style="color:#10B981;">${s.payments??0}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Refunds</div><div class="kpi-value" style="color:#EF4444;">${s.refunds??0}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Pending offen</div><div class="kpi-value" style="color:#F59E0B;">${s.pending_unused??0}</div></div>
        </div>

        ${pending.length ? `<div class="card mb-4"><div class="card-header"><h3>⏳ Pending Purchases (Setup-Token offen)</h3></div>
        <div class="card-body" style="padding:0;"><div class="table-wrap"><table>
            <thead><tr><th>Datum</th><th>Email</th><th>Plan</th><th>Betrag</th><th>Order-ID</th><th>Status</th></tr></thead>
            <tbody>${pending.map(p=>`<tr>
                <td class="text-sm">${fmtDate(p.created_at)}</td>
                <td>${esc(p.email)}${p.is_test?' <span class="badge badge-warning" style="font-size:10px;">TEST</span>':''}</td>
                <td><span class="badge badge-info">${esc(p.plan||'-')}</span></td>
                <td class="font-semibold">${fmtEurLocal(p.amount)}</td>
                <td class="text-sm" style="font-family:monospace;">${esc(p.order_id||'-')}</td>
                <td><span class="badge badge-${p.used_at?'success':'warning'}">${p.used_at?'Aktiviert':'Wartet auf Setup'}</span></td>
            </tr>`).join('')}</tbody>
        </table></div></div></div>` : ''}

        <div class="card"><div class="card-header"><h3>📡 Webhook-History (audit_log)</h3></div>
        <div class="card-body" style="padding:0;"><div class="table-wrap"><table>
            <thead><tr><th>Datum</th><th>Quelle</th><th>Event</th><th>Email</th><th>Produkt</th><th>Betrag</th><th style="width:48px;"></th></tr></thead>
            <tbody>${logs.map(l=>`<tr>
                <td class="text-sm">${fmtDate(l.created_at)}</td>
                <td><span class="badge badge-neutral" style="font-size:10px;">${esc(l.source)}</span></td>
                <td><span class="badge badge-${l.event==='refund'?'danger':l.event==='payment'?'success':'info'}">${esc(l.event||'-')}</span></td>
                <td class="text-sm">${esc(l.email||'-')}</td>
                <td class="text-sm" style="font-family:monospace;">${esc(l.product_id||'-')}</td>
                <td class="font-semibold">${l.amount?fmtEurLocal(l.amount):'-'}</td>
                <td>${l.id?`<button class="btn btn-ghost btn-sm tx-delete" data-id="${l.id}" title="IPN-Log löschen" style="color:#EF4444;padding:4px 8px;">🗑</button>`:''}</td>
            </tr>`).join('')||'<tr><td colspan="7" class="text-muted" style="text-align:center;padding:32px;">Keine IPN-Logs</td></tr>'}</tbody>
        </table></div></div></div>`;

        bindDeleteButtons(host, () => renderIpnLogs(host));
    }

    /* ════════ Tab 4: Refunds (nur Feature-Refunds, Course-Refunds raus für Lite) ════════ */
    async function renderRefunds(host) {
        host.innerHTML = '<div class="skeleton" style="height:300px"></div>';
        const data = await API.get('/superadmin/billing/refund-disputes');
        if (!data) { host.innerHTML = '<div class="empty-state"><div class="icon">⚠️</div><h3>Keine Refund-Daten</h3></div>'; return; }

        const s = data.stats || {};
        const featR = data.feature_refunds || [];

        host.innerHTML = `
        <div class="kpi-grid mb-4">
            <div class="card kpi-card"><div class="kpi-label">Feature-Refunds</div><div class="kpi-value">${s.feature_refunds??0}</div></div>
            <div class="card kpi-card"><div class="kpi-label">In Grace-Period</div><div class="kpi-value" style="color:#3B82F6;">${s.in_grace??0}</div></div>
        </div>

        <div class="card"><div class="card-header"><h3>🛡️ Plattform-Feature-Refunds (DS24)</h3></div>
        <div class="card-body" style="padding:0;"><div class="table-wrap"><table>
            <thead><tr><th>Refunded am</th><th>Feature</th><th>Order-ID</th><th>Email</th><th>Betrag</th><th>Grace bis</th></tr></thead>
            <tbody>${featR.map(f=>{
                const inGrace = f.grace_until && new Date(f.grace_until) > new Date();
                return `<tr>
                <td class="text-sm">${fmtDate(f.refunded_at)}</td>
                <td><span class="badge badge-info">${esc(f.feature_key)}</span></td>
                <td class="text-sm" style="font-family:monospace;">${esc(f.digistore_order_id||'-')}</td>
                <td class="text-sm">${esc(f.pending_email||'-')}</td>
                <td class="font-semibold">${fmtEurLocal(f.amount_eur)}</td>
                <td><span class="badge badge-${inGrace?'warning':'neutral'}">${inGrace?fmtDate(f.grace_until):'abgelaufen'}</span></td>
            </tr>`;}).join('')||'<tr><td colspan="6" class="text-muted" style="text-align:center;padding:32px;">Keine Feature-Refunds</td></tr>'}</tbody>
        </table></div></div></div>`;
    }

    /* ════════ Tab 5: Stripe (Setup-Status, frontend-only) ════════ */
    async function renderStripe(host) {
        const webhookUrl = 'https://glulando.de/api/webhooks/stripe';

        host.innerHTML = `
        <div class="card mb-4" style="border-left:4px solid #635BFF;">
            <div class="card-body">
                <div style="display:flex;align-items:center;gap:12px;margin-bottom:8px;">
                    <div style="font-size:28px;">💳</div>
                    <div>
                        <h3 style="margin:0;">Stripe-Integration</h3>
                        <p class="text-sm text-muted" style="margin:4px 0 0;">Status: <span class="badge badge-warning">⏳ Setup ausstehend</span></p>
                    </div>
                </div>
                <p class="text-sm" style="margin:12px 0 0;line-height:1.55;">
                    Aktuell laufen alle Plan-Käufe ausschließlich über Digistore24. Stripe ist als
                    zusätzlicher Payment-Provider vorgesehen für Kurs-Einmalkäufe und Recurring-Subscriptions.
                </p>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header"><h3>🔧 Setup-Schritte</h3></div>
            <div class="card-body">
                <ol style="margin:0;padding-left:20px;line-height:1.8;">
                    <li><strong>Stripe-Account anlegen</strong> auf <a href="https://dashboard.stripe.com" target="_blank" rel="noopener" style="color:#635BFF;">dashboard.stripe.com</a></li>
                    <li><strong>API-Keys holen:</strong> Developers → API keys → <code style="background:rgba(99,91,255,0.1);padding:2px 6px;border-radius:4px;">sk_live_...</code></li>
                    <li><strong>Webhook erstellen:</strong> Developers → Webhooks → Add endpoint</li>
                    <li><strong>Events abonnieren:</strong> <code>checkout.session.completed</code>, <code>invoice.paid</code>, <code>customer.subscription.deleted</code></li>
                    <li><strong>.env aktualisieren</strong> auf dem Server (siehe unten)</li>
                    <li><strong>PHP-FPM neu starten:</strong> <code>sudo systemctl restart php8.5-fpm</code></li>
                </ol>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header"><h3>🔗 Webhook-URL</h3></div>
            <div class="card-body">
                <p class="text-sm text-muted" style="margin:0 0 8px;">Diese URL bei Stripe als Endpoint eintragen:</p>
                <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                    <code id="gl-stripe-wh" style="flex:1;min-width:240px;background:rgba(99,91,255,0.08);padding:10px 12px;border-radius:6px;font-family:monospace;font-size:13px;word-break:break-all;">${webhookUrl}</code>
                    <button class="btn btn-secondary btn-sm" id="gl-stripe-copy">📋 Kopieren</button>
                </div>
            </div>
        </div>

        <div class="card mb-4">
            <div class="card-header"><h3>📝 Erforderliche .env-Variablen</h3></div>
            <div class="card-body">
                <pre style="background:#0F172A;color:#E2E8F0;padding:14px;border-radius:8px;overflow-x:auto;margin:0;font-size:13px;line-height:1.6;"># Stripe
STRIPE_SECRET_KEY=sk_live_xxxxxxxxxxxx
STRIPE_WEBHOOK_SECRET=whsec_xxxxxxxxxxxx
STRIPE_PUBLISHABLE_KEY=pk_live_xxxxxxxxxxxx</pre>
                <p class="text-sm text-muted" style="margin:10px 0 0;">
                    💡 Tipp: Erst <code>sk_test_...</code> und <code>whsec_test_...</code> nutzen, dann auf Live umstellen.
                </p>
            </div>
        </div>

        <div class="card" style="border:1px dashed var(--border,#1F2937);">
            <div class="card-body" style="text-align:center;padding:24px;">
                <p class="text-sm text-muted" style="margin:0;">
                    📊 Stripe-Transactions, Subscriptions und Failed-Payments<br>
                    werden hier angezeigt sobald die Integration aktiv ist.
                </p>
            </div>
        </div>`;

        host.querySelector('#gl-stripe-copy')?.addEventListener('click', async () => {
            try {
                await navigator.clipboard.writeText(webhookUrl);
                if (typeof Toast !== 'undefined') Toast.success('Webhook-URL kopiert');
            } catch (e) {
                const r = document.createRange();
                r.selectNode(host.querySelector('#gl-stripe-wh'));
                window.getSelection().removeAllRanges();
                window.getSelection().addRange(r);
            }
        });
    }

    /* ════════ Hauptseite mit Tab-Switching ════════ */
    async function PageSAFinanceTabs(_, el) {
        if (typeof Layout !== 'undefined') Layout.setTitle('Plans & Billing');
        let active = getTab();
        // Falls localStorage einen entfernten Tab hat (z.B. alten "course"), fallback
        const validTabs = ['revenue','mappings','ipn','refunds','stripe','upsells'];
        if (!validTabs.includes(active)) active = 'revenue';

        el.innerHTML = `<h1 class="page-title">💵 Plans & Billing</h1>
            ${renderTabs(active)}
            <div id="gl-fin-content"></div>`;

        const content = document.getElementById('gl-fin-content');
        const renderers = {
            revenue:  renderRevenue,
            mappings: renderMappings,
            ipn:      renderIpnLogs,
            refunds:  renderRefunds,
            stripe:   renderStripe,
        };

        async function load(t) {
            active = t;
            setTab(t);
            el.querySelectorAll('.gl-fin-tab').forEach(b => {
                const isActive = b.dataset.tab === t;
                b.classList.toggle('btn-primary', isActive);
                b.classList.toggle('btn-ghost', !isActive);
            });
            const fn = renderers[t];
            if (fn) await fn(content);
        }

        el.querySelectorAll('.gl-fin-tab').forEach(b => {
            b.addEventListener('click', () => load(b.dataset.tab));
        });

        // Falls "upsells" gespeichert ist, lädt der upsells-tab.js Patch das selbst
        if (active === 'upsells') {
            await load('revenue');
        } else {
            await load(active);
        }
    }

    function patchRoutes() {
        if (typeof Router === 'undefined' || !Router.add) {
            setTimeout(patchRoutes, 100);
            return;
        }
        Router.add('/superadmin/finance', PageSAFinanceTabs, { auth: true, superadmin: true });
        Router.add('/superadmin/revenue', PageSAFinanceTabs, { auth: true, superadmin: true });
        console.log('[Finance-Tabs] v2.0 — Lite-Redesign + Stripe-Tab');
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', patchRoutes);
    } else {
        patchRoutes();
    }
})();
