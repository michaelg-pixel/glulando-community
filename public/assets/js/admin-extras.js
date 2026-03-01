/**
 * glulando — Admin Extras v1.0
 * Seiten: /admin/domains (#19), /admin/support (#20),
 *         /admin/legal (#21), Digistore24 in Settings (#22)
 */

// ═══════════════════════════════════════════════════
// #19 — Custom Domains (/admin/domains)
// ═══════════════════════════════════════════════════
async function PageAdminDomains(_, el) {
    Layout.setTitle('Custom Domains');
    el.innerHTML = `<div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">Custom Domains</h1>
        <button class="btn btn-primary" id="add-domain-btn">${icon('plus')} Domain hinzufuegen</button>
    </div><div id="domains-list"><div class="skeleton" style="height:200px"></div></div>`;

    const data = await API.get('/admin/domains') || await API.get('/domains');
    const list = document.getElementById('domains-list');
    const domains = data?.domains || data || [];

    if (!domains.length) {
        list.innerHTML = `<div class="card"><div class="card-body" style="padding:32px;text-align:center;">
            <h3>White-Label Domains</h3>
            <p class="text-muted mb-4">Verbinde bis zu 2 eigene Domains mit deiner WebApp.</p>
            <div class="card" style="background:var(--bg-secondary);text-align:left;padding:16px;max-width:480px;margin:0 auto;">
                <p class="text-sm font-semibold mb-2">So geht's:</p>
                <p class="text-sm text-muted">1. Trage deine Domain ein (z.B. community.deinbusiness.de)</p>
                <p class="text-sm text-muted">2. Erstelle einen CNAME-Eintrag → <code>cname.glulando.de</code></p>
                <p class="text-sm text-muted">3. Klicke "DNS prüfen" — SSL wird automatisch erstellt</p>
            </div></div></div>`;
    } else {
        const sslBadge = (s) => ({ active: 'badge-success', pending: 'badge-warning', failed: 'badge-danger' }[s] || 'badge-neutral');
        list.innerHTML = `<div class="card"><div class="table-wrap"><table>
            <thead><tr><th>Domain</th><th>Slot</th><th>DNS</th><th>SSL</th><th>Aktionen</th></tr></thead>
            <tbody>${domains.map(d => `<tr>
                <td class="font-semibold">${H.esc(d.domain)}</td>
                <td><span class="badge badge-neutral">${d.slot || d.domain_slot || 'primary'}</span></td>
                <td><span class="badge ${d.dns_verified ? 'badge-success' : 'badge-warning'}">${d.dns_verified ? '✅ Verifiziert' : '⏳ Ausstehend'}</span></td>
                <td><span class="badge ${sslBadge(d.ssl_status)}">${d.ssl_status || 'pending'}</span></td>
                <td class="flex gap-2">
                    ${!d.dns_verified ? `<button class="btn btn-primary btn-sm verify-domain" data-id="${d.id}">DNS pruefen</button>` : ''}
                    <button class="btn btn-ghost btn-sm del-domain" data-id="${d.id}" style="color:var(--danger)">✕</button>
                </td>
            </tr>`).join('')}</tbody></table></div></div>`;

        list.querySelectorAll('.verify-domain').forEach(b => b.addEventListener('click', async () => {
            b.disabled = true; b.textContent = 'Pruefe...';
            const res = await API.post(`/admin/domains/${b.dataset.id}/verify`);
            if (res) Toast.success(res.dns_verified ? 'DNS verifiziert!' : 'DNS noch nicht korrekt. Bitte CNAME prüfen.');
            Router.navigate('/admin/domains');
        }));
        list.querySelectorAll('.del-domain').forEach(b => b.addEventListener('click', async () => {
            if (confirm('Domain entfernen?')) { await API.del(`/admin/domains/${b.dataset.id}`); Toast.success('Entfernt'); Router.navigate('/admin/domains'); }
        }));
    }

    document.getElementById('add-domain-btn').addEventListener('click', () => {
        const domain = prompt('Domain eingeben (z.B. community.deinbusiness.de):');
        if (!domain) return;
        API.post('/admin/domains', { domain, slot: 'primary' }).then(res => {
            if (res) { Toast.success('Domain hinzugefuegt! Erstelle jetzt den CNAME-Eintrag.'); Router.navigate('/admin/domains'); }
        });
    });
}

// ═══════════════════════════════════════════════════
// #20 — Support-Verwaltung (/admin/support)
// ═══════════════════════════════════════════════════
async function PageAdminSupport(_, el) {
    Layout.setTitle('Support-Verwaltung');
    el.innerHTML = `<h1 class="page-title">Support-Tickets</h1>
        <div class="flex gap-2 mb-4">
            <button class="btn btn-sm filter-status active" data-status="all">Alle</button>
            <button class="btn btn-sm filter-status" data-status="open">Offen</button>
            <button class="btn btn-sm filter-status" data-status="in_progress">In Bearbeitung</button>
            <button class="btn btn-sm filter-status" data-status="resolved">Geloest</button>
        </div>
        <div id="admin-tickets"><div class="skeleton" style="height:300px"></div></div>`;

    let currentFilter = 'all';
    el.querySelectorAll('.filter-status').forEach(b => b.addEventListener('click', () => {
        el.querySelectorAll('.filter-status').forEach(x => x.classList.remove('active', 'btn-primary'));
        b.classList.add('active', 'btn-primary');
        currentFilter = b.dataset.status;
        renderTickets();
    }));

    let allTickets = [];
    const data = await API.get('/admin/support/tickets');
    allTickets = data?.tickets || data || [];

    function renderTickets() {
        const filtered = currentFilter === 'all' ? allTickets : allTickets.filter(t => t.status === currentFilter);
        const list = document.getElementById('admin-tickets');
        if (!filtered.length) { list.innerHTML = '<div class="empty-state"><div class="icon">✅</div><h3>Keine Tickets</h3></div>'; return; }

        const statusBadge = (s) => ({ open: 'badge-warning', in_progress: 'badge-info', resolved: 'badge-success', closed: 'badge-neutral' }[s] || 'badge-neutral');
        const priorityIcon = (p) => ({ high: '🔴', medium: '🟡', low: '🟢' }[p] || '⚪');

        list.innerHTML = filtered.map(t => `<div class="card mb-3">
            <div class="card-body flex justify-between items-start">
                <div style="min-width:0;flex:1;">
                    <div class="flex items-center gap-2 mb-1">
                        <span>${priorityIcon(t.priority)}</span>
                        <span class="font-semibold">${H.esc(t.subject)}</span>
                        <span class="badge ${statusBadge(t.status)}">${t.status}</span>
                    </div>
                    <div class="text-sm text-muted">${H.esc(t.user_name || t.user_email || 'User #' + t.user_id)} · ${H.ago(t.created_at)}${t.messages_count ? ' · ' + t.messages_count + ' Nachrichten' : ''}</div>
                </div>
                <div class="flex gap-2">
                    ${t.status === 'open' ? `<button class="btn btn-primary btn-sm assign-ticket" data-id="${t.id}">Annehmen</button>` : ''}
                    ${t.status !== 'resolved' && t.status !== 'closed' ? `<button class="btn btn-secondary btn-sm resolve-ticket" data-id="${t.id}">Loesen</button>` : ''}
                </div>
            </div>
        </div>`).join('');

        list.querySelectorAll('.assign-ticket').forEach(b => b.addEventListener('click', async () => {
            await API.patch(`/admin/support/tickets/${b.dataset.id}`, { status: 'in_progress' });
            Toast.success('Ticket angenommen');
            allTickets = (await API.get('/admin/support/tickets'))?.tickets || [];
            renderTickets();
        }));
        list.querySelectorAll('.resolve-ticket').forEach(b => b.addEventListener('click', async () => {
            await API.patch(`/admin/support/tickets/${b.dataset.id}`, { status: 'resolved' });
            Toast.success('Ticket geloest');
            allTickets = (await API.get('/admin/support/tickets'))?.tickets || [];
            renderTickets();
        }));
    }
    renderTickets();
}

// ═══════════════════════════════════════════════════
// #21 — Legal/DSGVO (/admin/legal)
// ═══════════════════════════════════════════════════
async function PageAdminLegal(_, el) {
    Layout.setTitle('Legal & DSGVO');
    el.innerHTML = `<h1 class="page-title">Legal & DSGVO</h1>
        <div class="flex gap-2 mb-4">
            <button class="btn btn-sm btn-primary tab-legal active" data-tab="pages">Rechtstexte</button>
            <button class="btn btn-sm tab-legal" data-tab="consent">Consent-Status</button>
            <button class="btn btn-sm tab-legal" data-tab="digistore">Digistore24</button>
        </div>
        <div id="legal-content"><div class="skeleton" style="height:300px"></div></div>`;

    el.querySelectorAll('.tab-legal').forEach(b => b.addEventListener('click', () => {
        el.querySelectorAll('.tab-legal').forEach(x => x.classList.remove('active', 'btn-primary'));
        b.classList.add('active', 'btn-primary');
        if (b.dataset.tab === 'pages') loadLegalPages();
        else if (b.dataset.tab === 'consent') loadConsentStats();
        else loadDigistore();
    }));

    async function loadLegalPages() {
        const data = await API.get('/admin/legal');
        const pages = data?.pages || data || [];
        const area = document.getElementById('legal-content');
        const types = ['impressum', 'datenschutz', 'agb', 'widerruf'];

        area.innerHTML = types.map(type => {
            const page = pages.find(p => p.type === type);
            return `<div class="card mb-3"><div class="card-body">
                <div class="flex justify-between items-center mb-2">
                    <h3>${type.charAt(0).toUpperCase() + type.slice(1)}</h3>
                    <span class="badge ${page?.status === 'published' ? 'badge-success' : 'badge-warning'}">${page?.status || 'Nicht erstellt'}</span>
                </div>
                <textarea class="form-textarea" id="legal-${type}" rows="6" placeholder="HTML oder Markdown...">${H.esc(page?.content || '')}</textarea>
                <div class="flex gap-2 mt-2">
                    <button class="btn btn-primary btn-sm save-legal" data-type="${type}">Speichern</button>
                    ${page ? `<button class="btn btn-secondary btn-sm publish-legal" data-id="${page.id}" data-status="${page.status === 'published' ? 'draft' : 'published'}">${page.status === 'published' ? 'Deaktivieren' : 'Veroeffentlichen'}</button>` : ''}
                </div>
            </div></div>`;
        }).join('');

        area.querySelectorAll('.save-legal').forEach(b => b.addEventListener('click', async () => {
            const content = document.getElementById(`legal-${b.dataset.type}`).value;
            await API.post('/admin/legal', { type: b.dataset.type, content });
            Toast.success('Gespeichert');
        }));
        area.querySelectorAll('.publish-legal').forEach(b => b.addEventListener('click', async () => {
            await API.patch(`/admin/legal/${b.dataset.id}/publish`, { status: b.dataset.status });
            Toast.success('Status aktualisiert'); loadLegalPages();
        }));
    }

    async function loadConsentStats() {
        const data = await API.get('/admin/compliance/consents');
        const area = document.getElementById('legal-content');
        const stats = data?.stats || data || {};
        area.innerHTML = `<div class="card"><div class="card-body">
            <h3 class="mb-4">Cookie-Consent Statistiken</h3>
            <div class="kpi-grid">
                <div class="card kpi-card"><div class="kpi-label">Akzeptiert</div><div class="kpi-value">${stats.accepted || 0}</div></div>
                <div class="card kpi-card"><div class="kpi-label">Abgelehnt</div><div class="kpi-value">${stats.rejected || 0}</div></div>
                <div class="card kpi-card"><div class="kpi-label">Opt-In Rate</div><div class="kpi-value">${stats.total ? Math.round((stats.accepted / stats.total) * 100) : 0}%</div></div>
                <div class="card kpi-card"><div class="kpi-label">Gesamt</div><div class="kpi-value">${stats.total || 0}</div></div>
            </div>
        </div></div>`;
    }

    // #22 — Digistore24 Tab
    async function loadDigistore() {
        const data = await API.get('/admin/settings/digistore');
        const area = document.getElementById('legal-content');
        const ds = data || {};
        area.innerHTML = `<div class="card"><div class="card-body">
            <h3 class="mb-4">Digistore24 Integration</h3>
            <div class="form-group"><label class="form-label">API-Key</label><input class="form-input" id="ds-api" type="password" value="${H.esc(ds.api_key || '')}" placeholder="Dein Digistore24 API-Key"></div>
            <div class="form-group"><label class="form-label">Vendor-ID</label><input class="form-input" id="ds-vendor" value="${H.esc(ds.vendor_id || '')}"></div>
            <div class="form-group"><label class="form-label">IPN-Passwort</label><input class="form-input" id="ds-ipn" type="password" value="${H.esc(ds.ipn_passphrase || '')}" placeholder="Fuer Webhook-Verifizierung"></div>
            <div class="card" style="background:var(--bg-secondary);padding:12px;margin:12px 0;">
                <p class="text-sm font-semibold">Webhook-URL (in Digistore24 eintragen):</p>
                <code class="text-sm" style="word-break:break-all;">https://${location.hostname}/api/v1/webhooks/digistore24</code>
            </div>
            <h4 class="font-semibold mt-4 mb-2">Produkte</h4>
            <div id="ds-products">${(ds.products || []).map(p => `<div class="flex items-center gap-2 mb-2">
                <span class="badge badge-neutral">${H.esc(p.product_id)}</span>
                <span class="text-sm">${H.esc(p.name || '')} → ${p.plan || 'free'}</span>
                <button class="btn btn-ghost btn-sm del-ds-product" data-id="${p.id}" style="color:var(--danger)">✕</button>
            </div>`).join('') || '<p class="text-muted text-sm">Keine Produkte verknuepft.</p>'}</div>
            <div class="flex gap-2 mt-4">
                <button class="btn btn-primary" id="ds-save">Speichern</button>
                <button class="btn btn-secondary" id="ds-add-product">+ Produkt</button>
            </div>
        </div></div>`;

        document.getElementById('ds-save')?.addEventListener('click', async () => {
            await API.patch('/admin/settings/digistore', { api_key: document.getElementById('ds-api').value, vendor_id: document.getElementById('ds-vendor').value, ipn_passphrase: document.getElementById('ds-ipn').value });
            Toast.success('Gespeichert');
        });
        document.getElementById('ds-add-product')?.addEventListener('click', async () => {
            const productId = prompt('Digistore24 Produkt-ID:');
            if (!productId) return;
            const plan = prompt('Zuordnung zu Plan (starter/pro/enterprise):') || 'starter';
            await API.post('/admin/settings/digistore/products', { product_id: productId, plan });
            Toast.success('Produkt verknuepft'); loadDigistore();
        });
        area.querySelectorAll('.del-ds-product').forEach(b => b.addEventListener('click', async () => {
            await API.del(`/admin/settings/digistore/products/${b.dataset.id}`);
            Toast.success('Entfernt'); loadDigistore();
        }));
    }

    loadLegalPages();
}

// Routes registrieren
if (typeof Router !== 'undefined') {
    Router.add('/admin/domains', PageAdminDomains, { auth: true, admin: true });
    Router.add('/admin/support', PageAdminSupport, { auth: true, admin: true });
    Router.add('/admin/legal', PageAdminLegal, { auth: true, admin: true });
}
