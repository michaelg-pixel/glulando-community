/**
 * glulando SPA — Admin API-Integrationen v11
 * v11: Route zurueck auf /admin/integrations mit admin-Guard (nicht superadmin)
 * v10: Route verschoben nach /superadmin/integrations
 * v9: SuperAdmin-Guard — nur Superadmin hat Zugriff auf diese Seite
 * v8: Mobile-optimized card layouts with int-card-row/int-card-actions classes
 */

const CAT_LABELS = {
    text: '\ud83d\udcac Text/Chat', image: '\ud83d\uddbc\ufe0f Bild', video: '\ud83c\udfac Video',
    voice: '\ud83c\udfa4 Voice/TTS', audio: '\ud83c\udfb5 Audio', transcription: '\ud83d\udcdd Transkription', other: '\ud83d\udd0c Sonstige',
};
const TEST_BADGE = { untested: '\u23f3 Nicht getestet', success: '\u2705 Verbunden', failed: '\u274c Fehlgeschlagen' };
const TEST_COLOR = { untested: 'neutral', success: 'success', failed: 'danger' };

async function PageAdminIntegrations(_, el) {
    Layout.setTitle('API-Integrationen');

    const tabs = [
        { key: 'active', label: 'Meine KI-Provider' },
        { key: 'catalog', label: 'KI-Katalog' },
        { key: 'tools', label: '\ud83e\udd16 Agent-Tools' },
        { key: 'payment', label: '\ud83d\udcb3 Payment' },
    ];

    const hash = location.hash.replace('#', '') || 'active';
    const validTabs = tabs.map(t => t.key);
    const startTab = validTabs.includes(hash) ? hash : 'active';

    el.innerHTML = `
    <h1 class="page-title">\ud83d\udd0c Integrationen</h1>
    <div class="tabs mb-4" id="int-tabs">
        ${tabs.map(t => `<button class="tab ${t.key === startTab ? 'active' : ''}" data-tab="${t.key}">${t.label}</button>`).join('')}
    </div>
    <div id="int-tab-content"><div class="skeleton" style="height:400px"></div></div>`;

    document.getElementById('int-tabs').addEventListener('click', (e) => {
        if (!e.target.classList.contains('tab')) return;
        document.querySelectorAll('#int-tabs .tab').forEach(t => t.classList.remove('active'));
        e.target.classList.add('active');
        loadIntTab(e.target.dataset.tab);
    });
    loadIntTab(startTab);
}

async function loadIntTab(tab) {
    const area = document.getElementById('int-tab-content');
    area.innerHTML = '<div class="skeleton" style="height:300px"></div>';
    if (tab === 'active') await renderActiveIntegrations(area);
    else if (tab === 'catalog') await renderCatalog(area);
    else if (tab === 'tools') await renderAgentTools(area);
    else if (tab === 'payment') await renderPaymentTab(area);
}

// === AGENT-TOOLS TAB ===
async function renderAgentTools(area) {
    const data = await API.get('/admin/tools/overview');
    const tools = data?.tools || [];
    const stats = data?.agent_stats || {};

    let filterVal = '';
    const statsHtml = `<div class="kpi-grid mb-4">
        <div class="card kpi-card"><div class="kpi-label">Tools gesamt</div><div class="kpi-value">${data?.total ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Aktiv</div><div class="kpi-value" style="color:var(--success);">${data?.active ?? 0}</div></div>
        ${Object.entries(stats).map(([k, v]) => `<div class="card kpi-card"><div class="kpi-label">${AGENT_LABELS[k] || k}</div><div class="kpi-value">${v}</div></div>`).join('')}
    </div>`;

    if (!tools.length) {
        area.innerHTML = statsHtml + `<div class="empty-state"><div class="icon">\ud83e\udd16</div>
            <h3>Noch keine Agent-Tools</h3>
            <p class="text-muted">Wechsle zu "Meine KI-Provider", aktiviere einen Provider und klicke "\ud83e\udd16 KI" um Tools zu generieren.</p>
        </div>`;
        return;
    }

    area.innerHTML = `
    <div class="flex justify-between items-center mb-3">
        <div></div>
        <select class="form-select" id="at-agent-filter" style="width:auto;max-width:200px;font-size:13px;">
            <option value="">Alle Agents</option>
            ${Object.entries(AGENT_LABELS).map(([k, v]) => `<option value="${k}">${v}</option>`).join('')}
        </select>
    </div>
    ${statsHtml}
    <div id="at-tool-list"></div>`;

    document.getElementById('at-agent-filter').addEventListener('change', (e) => {
        filterVal = e.target.value;
        renderToolCards(tools, filterVal);
    });
    renderToolCards(tools, '');
}

function renderToolCards(tools, agentFilter) {
    const filtered = agentFilter ? tools.filter(t => t.agent_types.includes(agentFilter)) : tools;
    const list = document.getElementById('at-tool-list');
    if (!list) return;

    if (!filtered.length) {
        list.innerHTML = `<div class="text-center text-muted py-4">Keine Tools fuer diesen Filter.</div>`;
        return;
    }

    list.innerHTML = filtered.map(t => `
    <div class="card mb-3" style="border-left:3px solid ${t.active ? 'var(--success)' : 'var(--border)'};">
        <div class="card-body">
            <div class="int-card-row">
                <div class="int-card-info">
                    <div class="flex items-center gap-2 mb-1">
                        <span style="font-size:20px;">${t.logo || '\ud83d\udd0c'}</span>
                        <div class="font-semibold">${H.esc(t.tool_name)}</div>
                        ${!t.active ? '<span class="badge badge-neutral">Deaktiviert</span>' : ''}
                    </div>
                    <div class="text-sm text-muted mb-1">${H.esc(t.description || '')}</div>
                    <div class="flex gap-2 flex-wrap">
                        <span class="badge badge-info" style="font-size:10px;">\ud83d\udce6 ${H.esc(t.provider)}</span>
                        <span class="badge badge-warning" style="font-size:10px;">\ud83d\udc8e ${t.credits_per_use} Credits</span>
                        ${t.agent_types.map(a => `<span class="badge badge-neutral" style="font-size:10px;">${AGENT_LABELS[a] || a}</span>`).join('')}
                    </div>
                    ${t.trigger ? `<div class="text-xs text-muted mt-1">\ud83d\udccd ${H.esc(t.trigger)}</div>` : ''}
                </div>
                <div class="int-card-actions">
                    <button class="btn btn-ghost btn-sm at-toggle" data-id="${t.id}" data-active="${t.active ? 1 : 0}" title="${t.active ? 'Deaktivieren' : 'Aktivieren'}">
                        ${t.active ? '\u23f8\ufe0f' : '\u25b6\ufe0f'}
                    </button>
                    <button class="btn btn-danger btn-sm at-del" data-id="${t.id}" title="Loeschen">\u2715</button>
                </div>
            </div>
        </div>
    </div>`).join('');

    list.querySelectorAll('.at-toggle').forEach(btn => {
        btn.addEventListener('click', async () => {
            const active = btn.dataset.active === '1' ? false : true;
            await API.patch(`/admin/tools/${btn.dataset.id}`, { active });
            Toast.success(active ? 'Tool aktiviert' : 'Tool deaktiviert');
            loadIntTab('tools');
        });
    });
    list.querySelectorAll('.at-del').forEach(btn => {
        btn.addEventListener('click', async () => {
            if (!confirm('Tool wirklich entfernen?')) return;
            await API.del(`/admin/tools/${btn.dataset.id}`);
            Toast.success('Tool entfernt');
            loadIntTab('tools');
        });
    });
}

// === PAYMENT TAB ===
async function renderPaymentTab(area) {
    const [stripeData, dsData] = await Promise.all([
        API.get('/admin/settings/api-keys'),
        API.get('/admin/settings/digistore'),
    ]);
    const sk = stripeData?.keys || stripeData || {};
    const ds = dsData?.digistore || dsData || {};
    const products = ds.products || [];
    const ipnLog = ds.ipn_log || [];
    const mask = (val) => val ? '\u2022\u2022\u2022\u2022\u2022\u2022' + String(val).slice(-4) : '';
    const webhookUrl = `${location.origin}/api/webhooks/stripe`;
    const ipnUrl = `${location.origin}/api/webhooks/digistore24`;
    const levelLabels = { free: '\ud83c\udd93 Free', member: '\ud83d\udc64 Member', premium: '\u2b50 Premium' };

    area.innerHTML = `
    <div class="grid-2" style="gap:20px;">
        <div class="card" style="border-left:3px solid #635BFF;">
            <div class="card-body">
                <div class="flex items-center gap-3 mb-3 flex-wrap">
                    <span style="font-size:28px;">\ud83d\udcb3</span>
                    <div style="flex:1;min-width:120px;"><div class="font-semibold" style="font-size:16px;">Stripe</div>
                        <div class="text-sm text-muted">Zahlungsabwicklung & Abos</div></div>
                    <span class="badge badge-${sk.stripe_secret_key ? 'success' : 'warning'}">${sk.stripe_secret_key ? '\u2705 Konfiguriert' : '\u26a0\ufe0f Nicht eingerichtet'}</span>
                </div>
                <label class="form-label">Secret Key</label>
                <input class="form-input mb-2" id="pay-stripe-sk" type="password" value="${H.esc(mask(sk.stripe_secret_key))}" placeholder="sk_live_...">
                <label class="form-label">Publishable Key</label>
                <input class="form-input mb-2" id="pay-stripe-pk" type="password" value="${H.esc(mask(sk.stripe_publishable_key))}" placeholder="pk_live_...">
                <label class="form-label">Webhook Secret</label>
                <input class="form-input mb-2" id="pay-stripe-wh" type="password" value="${H.esc(mask(sk.stripe_webhook_secret))}" placeholder="whsec_...">
                <div class="card mt-3" style="background:var(--bg-secondary);border-radius:8px;">
                    <div class="card-body" style="padding:10px 14px;">
                        <div class="text-sm font-semibold mb-1">\ud83d\udccb Webhook-URL</div>
                        <div class="flex items-center gap-2">
                            <code class="text-sm" style="flex:1;word-break:break-all;">${webhookUrl}</code>
                            <button class="btn btn-ghost btn-sm copy-url" data-url="${webhookUrl}">\ud83d\udccb</button>
                        </div>
                    </div>
                </div>
                <div class="flex gap-2 mt-3 flex-wrap">
                    <button class="btn btn-primary btn-sm" id="pay-stripe-save">\ud83d\udcbe Speichern</button>
                    <a href="https://dashboard.stripe.com/webhooks" target="_blank" class="btn btn-ghost btn-sm">\u2197 Stripe</a>
                </div>
            </div>
        </div>
        <div class="card" style="border-left:3px solid #00B67A;">
            <div class="card-body">
                <div class="flex items-center gap-3 mb-3 flex-wrap">
                    <span style="font-size:28px;">\ud83d\uded2</span>
                    <div style="flex:1;min-width:120px;"><div class="font-semibold" style="font-size:16px;">Digistore24</div>
                        <div class="text-sm text-muted">Verkauf & Affiliate-Tracking</div></div>
                    <span class="badge badge-${ds.vendor_id ? 'success' : 'warning'}">${ds.vendor_id ? '\u2705 Konfiguriert' : '\u26a0\ufe0f Nicht eingerichtet'}</span>
                </div>
                <label class="form-label">Vendor ID</label>
                <input class="form-input mb-2" id="pay-ds-vendor" value="${H.esc(ds.vendor_id || '')}" placeholder="Deine Vendor-ID">
                <label class="form-label">API-Key</label>
                <input class="form-input mb-2" id="pay-ds-key" type="password" value="${ds.api_key_configured ? '\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022' : ''}" placeholder="API-Key">
                <label class="form-label">IPN-Passwort</label>
                <input class="form-input mb-2" id="pay-ds-ipn" type="password" value="${ds.ipn_password_set ? '\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022' : ''}" placeholder="Optional, empfohlen">
                <div class="card mt-3" style="background:var(--bg-secondary);border-radius:8px;">
                    <div class="card-body" style="padding:10px 14px;">
                        <div class="text-sm font-semibold mb-1">\ud83d\udccb IPN-URL</div>
                        <div class="flex items-center gap-2">
                            <code class="text-sm" style="flex:1;word-break:break-all;">${ipnUrl}</code>
                            <button class="btn btn-ghost btn-sm copy-url" data-url="${ipnUrl}">\ud83d\udccb</button>
                        </div>
                    </div>
                </div>
                <div class="flex gap-2 mt-3 flex-wrap">
                    <button class="btn btn-primary btn-sm" id="pay-ds-save">\ud83d\udcbe Speichern</button>
                    <a href="https://www.digistore24.com/vendor/settings/api" target="_blank" class="btn btn-ghost btn-sm">\u2197 Digistore24</a>
                </div>
            </div>
        </div>
    </div>
    <div class="card mt-4">
        <div class="card-header flex justify-between items-center">
            <h3 style="margin:0;">\ud83d\udce6 Produkt-Mappings</h3>
            <button class="btn btn-primary btn-sm" id="add-product-btn">+ Produkt</button>
        </div>
        <div class="card-body" style="padding:0;">
            <p class="text-sm text-muted" style="padding:12px 16px 0;">Verkn\u00fcpfe Digistore24-Produkte mit Zugangsleveln.</p>
            ${products.length ? `<div class="table-wrap" style="margin-top:12px;"><table>
                <thead><tr><th>Produkt-ID</th><th>Label</th><th>Level</th><th>Erstellt</th><th></th></tr></thead>
                <tbody>${products.map(p => `<tr>
                    <td><code style="background:var(--bg-secondary);padding:2px 8px;border-radius:4px;font-size:13px;">${H.esc(p.product_id || '')}</code></td>
                    <td class="font-semibold">${H.esc(p.label || '\u2014')}</td>
                    <td>${levelLabels[p.access_level] || p.access_level || '\u2014'}</td>
                    <td class="text-sm text-muted">${p.created_at ? new Date(p.created_at).toLocaleDateString('de-DE') : '\u2014'}</td>
                    <td><button class="btn btn-danger btn-sm del-product" data-id="${p.product_id}">\u2715</button></td>
                </tr>`).join('')}</tbody></table></div>`
            : '<div style="text-align:center;padding:32px;"><div style="font-size:32px;margin-bottom:8px;opacity:.4;">\ud83d\udce6</div><p class="text-sm text-muted">Noch keine Produkte verkn\u00fcpft.</p></div>'}
        </div>
    </div>
    <div class="card mt-4">
        <div class="card-header"><h3>\ud83d\udccb IPN-Log (letzte 10)</h3></div>
        <div class="card-body" style="padding:0;">
            ${ipnLog.length ? `<div class="table-wrap"><table>
                <thead><tr><th>Zeitpunkt</th><th>Event</th><th>Details</th></tr></thead>
                <tbody>${ipnLog.map(l => {
                    let details = '';
                    try { const v = typeof l.new_value === 'string' ? JSON.parse(l.new_value) : l.new_value; details = v?.product_id ? 'Produkt: ' + v.product_id + (v.email ? ' | ' + v.email : '') : H.truncate(JSON.stringify(v), 60); } catch(e) { details = H.truncate(l.new_value || l.old_value || '\u2014', 60); }
                    return `<tr><td class="text-sm">${l.created_at ? new Date(l.created_at).toLocaleString('de-DE') : '\u2014'}</td><td><span class="badge badge-info" style="font-size:11px;">${H.esc(l.entity_type || 'ipn')}</span></td><td class="text-sm text-muted">${H.esc(details)}</td></tr>`;
                }).join('')}</tbody></table></div>`
            : '<div style="text-align:center;padding:32px;"><div style="font-size:32px;margin-bottom:8px;opacity:.4;">\ud83d\udccb</div><p class="text-sm text-muted">Noch keine IPN-Events empfangen.</p></div>'}
        </div>
    </div>
    <div class="card mt-4" style="border-left:3px solid var(--primary);">
        <div class="card-body" style="padding:12px 16px;">
            <div class="text-sm">\ud83d\udca1 <strong>So funktioniert's:</strong> Stripe und Digistore24 senden bei jedem Kauf eine Benachrichtigung. Der Kauf wird getrackt und der Member bekommt automatisch Zugang.</div>
        </div>
    </div>`;

    area.querySelectorAll('.copy-url').forEach(b => {
        b.addEventListener('click', () => { navigator.clipboard?.writeText(b.dataset.url); Toast.success('URL kopiert!'); });
    });
    document.getElementById('pay-stripe-save').addEventListener('click', async () => {
        const payload = {};
        const skVal = document.getElementById('pay-stripe-sk').value;
        const pkVal = document.getElementById('pay-stripe-pk').value;
        const whVal = document.getElementById('pay-stripe-wh').value;
        if (skVal && !skVal.startsWith('\u2022\u2022')) payload.stripe_secret_key = skVal;
        if (pkVal && !pkVal.startsWith('\u2022\u2022')) payload.stripe_publishable_key = pkVal;
        if (whVal && !whVal.startsWith('\u2022\u2022')) payload.stripe_webhook_secret = whVal;
        if (!Object.keys(payload).length) { Toast.info('Keine \u00c4nderungen'); return; }
        const btn = document.getElementById('pay-stripe-save');
        btn.disabled = true; btn.textContent = '\u23f3...';
        await API.patch('/admin/settings/api-keys', payload);
        Toast.success('Stripe gespeichert!');
        btn.disabled = false; btn.textContent = '\ud83d\udcbe Speichern';
    });
    document.getElementById('pay-ds-save').addEventListener('click', async () => {
        const payload = {};
        const vendor = document.getElementById('pay-ds-vendor').value.trim();
        const key = document.getElementById('pay-ds-key').value;
        const ipn = document.getElementById('pay-ds-ipn').value;
        if (vendor) payload.vendor_id = vendor;
        if (key && !key.startsWith('\u2022\u2022')) payload.api_key = key;
        if (ipn && !ipn.startsWith('\u2022\u2022')) payload.ipn_password = ipn;
        if (!Object.keys(payload).length) { Toast.info('Keine \u00c4nderungen'); return; }
        const btn = document.getElementById('pay-ds-save');
        btn.disabled = true; btn.textContent = '\u23f3...';
        await API.patch('/admin/settings/digistore', payload);
        Toast.success('Digistore24 gespeichert!');
        btn.disabled = false; btn.textContent = '\ud83d\udcbe Speichern';
    });
    document.getElementById('add-product-btn').addEventListener('click', () => {
        const modal = document.createElement('div'); modal.className = 'modal-overlay';
        modal.innerHTML = `<div class="modal" style="max-width:480px;">
            <div class="modal-header"><h3>\ud83d\udce6 Produkt-Mapping</h3><button class="btn btn-ghost btn-sm" id="close-pm">\u2715</button></div>
            <div class="modal-body">
                <div class="form-group"><label class="form-label">Digistore24 Produkt-ID *</label><input class="form-input" id="pm-pid" placeholder="z.B. 123456"></div>
                <div class="form-group"><label class="form-label">Bezeichnung</label><input class="form-input" id="pm-label" placeholder="z.B. Pro Monatsabo"></div>
                <div class="form-group"><label class="form-label">Zugangslevel nach Kauf</label>
                    <select class="form-select" id="pm-level"><option value="free">\ud83c\udd93 Free</option><option value="member" selected>\ud83d\udc64 Member</option><option value="premium">\u2b50 Premium</option></select></div>
            </div>
            <div class="modal-footer"><button class="btn btn-secondary" id="cancel-pm">Abbrechen</button><button class="btn btn-primary" id="submit-pm">Mapping speichern</button></div>
        </div>`;
        document.body.appendChild(modal);
        const closeModal = () => document.body.removeChild(modal);
        document.getElementById('close-pm').addEventListener('click', closeModal);
        document.getElementById('cancel-pm').addEventListener('click', closeModal);
        modal.addEventListener('click', (e) => { if (e.target === modal) closeModal(); });
        document.getElementById('submit-pm').addEventListener('click', async () => {
            const pid = document.getElementById('pm-pid').value.trim();
            if (!pid) { Toast.error('Produkt-ID erforderlich.'); return; }
            const btn = document.getElementById('submit-pm');
            btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>';
            const res = await API.post('/admin/settings/digistore/products', {
                product_id: pid, label: document.getElementById('pm-label').value.trim(), access_level: document.getElementById('pm-level').value,
            });
            if (res) { Toast.success('Mapping gespeichert!'); closeModal(); loadIntTab('payment'); }
            else { btn.disabled = false; btn.textContent = 'Mapping speichern'; }
        });
    });
    area.querySelectorAll('.del-product').forEach(b => {
        b.addEventListener('click', async () => {
            if (!confirm('Produkt-Mapping entfernen?')) return;
            await API.del(`/admin/settings/digistore/products/${b.dataset.id}`);
            Toast.success('Mapping entfernt!'); loadIntTab('payment');
        });
    });
}

// === ACTIVE INTEGRATIONS ===
async function renderActiveIntegrations(area) {
    const data = await API.get('/admin/integrations');
    const items = data?.integrations || [];
    if (!items.length) {
        area.innerHTML = `<div class="empty-state"><div class="icon">\ud83d\udd0c</div><h3>Noch keine KI-Integrationen</h3><p class="text-muted">Wechsle zum Katalog um API-Provider zu aktivieren.</p></div>`;
        return;
    }
    area.innerHTML = items.map(i => `
        <div class="card mb-3" style="border-left:3px solid ${i.active ? 'var(--success)' : 'var(--border)'};">
            <div class="card-body">
                <div class="int-card-row">
                    <div class="int-card-info">
                        <div class="flex items-center gap-3 mb-2">
                            <span style="font-size:28px;">${i.logo || '\ud83d\udd0c'}</span>
                            <div>
                                <div class="font-semibold" style="font-size:16px;">${H.esc(i.name)}</div>
                                <div class="flex gap-2 mt-1 flex-wrap">
                                    <span class="badge badge-neutral">${CAT_LABELS[i.category] || i.category}</span>
                                    <span class="badge badge-${TEST_COLOR[i.test_status] || 'neutral'}">${TEST_BADGE[i.test_status] || '\u23f3'}</span>
                                    <span class="badge badge-${i.has_key ? 'success' : 'warning'}">${i.has_key ? '\ud83d\udd11 Key' : '\u26a0\ufe0f Kein Key'}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="int-card-actions">
                        <button class="btn btn-primary btn-sm analyze-int" data-id="${i.id}" data-name="${H.esc(i.name)}" ${!i.has_key ? 'disabled' : ''}>\ud83e\udd16 KI</button>
                        <button class="btn btn-secondary btn-sm edit-int" data-id="${i.id}">\u270f\ufe0f Key</button>
                        <button class="btn btn-ghost btn-sm test-int" data-id="${i.id}" ${!i.has_key ? 'disabled' : ''}>\ud83e\uddea</button>
                        <button class="btn btn-danger btn-sm del-int" data-id="${i.id}">\u2715</button>
                    </div>
                </div>
                <div class="int-inline-form" id="int-edit-${i.id}" style="display:none;"></div>
            </div>
        </div>`).join('');

    area.querySelectorAll('.analyze-int').forEach(btn => {
        btn.addEventListener('click', async () => {
            btn.disabled = true; btn.innerHTML = '\u23f3...';
            const res = typeof runAiAnalysis === 'function'
                ? await runAiAnalysis(btn.dataset.id) : await API.post(`/admin/integrations/${btn.dataset.id}/analyze`);
            btn.disabled = false; btn.innerHTML = '\ud83e\udd16 KI';
            if (res?.tools_count) showAnalysisResult(res, btn.dataset.name);
        });
    });
    area.querySelectorAll('.edit-int').forEach(btn => {
        btn.addEventListener('click', () => {
            const id = btn.dataset.id;
            const formEl = document.getElementById('int-edit-' + id);
            if (formEl.style.display !== 'none') { formEl.style.display = 'none'; return; }
            area.querySelectorAll('.int-inline-form').forEach(f => f.style.display = 'none');
            formEl.style.display = 'block';
            formEl.innerHTML = `<div style="margin-top:12px;padding-top:12px;border-top:1px solid var(--border);">
                <div class="form-group mb-2"><label class="form-label text-sm">Neuer API-Key</label>
                    <input type="password" class="form-input" id="upd-key-${id}" placeholder="Neuen Key eingeben..."></div>
                <div class="flex gap-2 flex-wrap">
                    <button class="btn btn-primary btn-sm" id="upd-save-${id}">\ud83d\udd12 Speichern</button>
                    <button class="btn btn-ghost btn-sm" onclick="document.getElementById('int-edit-${id}').style.display='none'">Abbrechen</button>
                </div></div>`;
            document.getElementById('upd-save-' + id).addEventListener('click', async () => {
                const key = document.getElementById('upd-key-' + id).value.trim();
                if (!key) { formEl.style.display = 'none'; return; }
                const saveBtn = document.getElementById('upd-save-' + id);
                saveBtn.disabled = true; saveBtn.textContent = '\u23f3...';
                await API.patch('/admin/integrations/' + id, { api_key: key });
                Toast.success('Key gespeichert!'); loadIntTab('active');
            });
        });
    });
    area.querySelectorAll('.test-int').forEach(btn => {
        btn.addEventListener('click', async () => {
            btn.disabled = true; btn.textContent = '\u23f3';
            await API.post(`/admin/integrations/${btn.dataset.id}/test`);
            Toast.success('Test abgeschlossen!'); setTimeout(() => loadIntTab('active'), 800);
        });
    });
    area.querySelectorAll('.del-int').forEach(btn => {
        btn.addEventListener('click', async () => {
            if (!confirm('Integration entfernen?')) return;
            await API.del(`/admin/integrations/${btn.dataset.id}`); Toast.success('Entfernt!'); loadIntTab('active');
        });
    });
}

function showAnalysisResult(res, name) {
    const { close } = createModal(`\ud83e\udd16 KI-Analyse: ${H.esc(name)}`, '560px',
        `<div class="kpi-grid mb-3">
            <div class="card kpi-card"><div class="kpi-label">Tools</div><div class="kpi-value" style="color:var(--success);">${res.tools_count}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Agents</div><div class="kpi-value" style="font-size:14px;">${(res.agent_types||[]).join(', ')}</div></div>
        </div>
        ${(res.tools||[]).map(t => `<div class="flex items-center gap-2 mb-2" style="padding:6px 10px;background:var(--bg-secondary);border-radius:6px;">
            <span style="color:var(--success);">\u2705</span><span class="font-semibold text-sm">${H.esc(t.name)}</span>
            <span class="badge badge-neutral" style="font-size:10px;">${t.action}</span></div>`).join('')}
        <div class="flex justify-end mt-3"><button class="btn btn-secondary" onclick="document.querySelector('.modal-overlay')?.remove();document.querySelector('#int-tabs .tab[data-tab=\\'tools\\']')?.click();">\u2192 Agent-Tools</button></div>`);
}

// === CATALOG ===
async function renderCatalog(area) {
    const data = await API.get('/admin/integrations/catalog');
    const catalog = data?.catalog || [];
    const grouped = {};
    catalog.forEach(p => { const c = p.category || 'other'; if (!grouped[c]) grouped[c] = []; grouped[c].push(p); });
    area.innerHTML = `<div class="text-sm text-muted mb-3">${catalog.length} Provider | ${catalog.filter(p => p.is_activated).length} aktiviert</div>
    ${Object.entries(grouped).map(([cat, providers]) => `
        <div class="mb-4"><h3 style="font-size:15px;margin-bottom:8px;">${CAT_LABELS[cat] || cat}</h3><div class="grid-2">
        ${providers.map(p => `<div class="card" style="border-left:3px solid ${p.is_activated ? 'var(--success)' : 'var(--border)'};">
            <div class="card-body" style="padding:12px 16px;">
                <div class="flex items-center gap-3 mb-2 flex-wrap">
                    <span style="font-size:24px;">${p.logo}</span>
                    <div style="flex:1;min-width:0;"><div class="font-semibold">${H.esc(p.name)}</div><div class="text-xs text-muted">${H.esc(p.description||'')}</div></div>
                    ${p.is_platform?'<span class="badge badge-info" style="font-size:10px;">Core</span>':''}
                </div>
                <div class="flex gap-2 flex-wrap">
                    ${p.is_activated?'<span class="badge badge-success">\u2705 Aktiviert</span>'
                        :`<button class="btn btn-primary btn-sm activate-provider" data-id="${p.id}" data-name="${H.esc(p.name)}">${icon('plus')} Aktivieren</button>`}
                    ${p.website?`<a href="${p.website}" target="_blank" class="btn btn-ghost btn-sm" style="font-size:11px;">\ud83c\udf10</a>`:''}
                </div>
                <div class="cat-inline-form" id="cat-form-${p.id}" style="display:none;"></div>
            </div></div>`).join('')}
        </div></div>`).join('')}`;

    area.querySelectorAll('.activate-provider').forEach(btn => {
        btn.addEventListener('click', () => toggleActivateForm(btn.dataset.id, btn.dataset.name, area));
    });
}

function toggleActivateForm(providerId, providerName, area) {
    const formEl = document.getElementById('cat-form-' + providerId);
    if (formEl.style.display !== 'none') { formEl.style.display = 'none'; return; }
    area.querySelectorAll('.cat-inline-form').forEach(f => f.style.display = 'none');
    formEl.style.display = 'block';
    formEl.innerHTML = `<div style="margin-top:12px;padding-top:12px;border-top:1px solid var(--border);">
        <div class="form-group mb-2"><label class="form-label text-sm">API-Key</label>
            <input type="password" class="form-input" id="act-key-${providerId}" placeholder="sk-...">
            <div class="text-xs text-muted mt-1">\ud83d\udd12 AES-256 verschl\u00fcsselt</div></div>
        <div class="form-group mb-2"><label class="form-label text-sm">Endpunkt (optional)</label>
            <input class="form-input" id="act-ep-${providerId}" placeholder="https://api..."></div>
        <div class="flex gap-2 flex-wrap">
            <button class="btn btn-primary btn-sm" id="act-save-${providerId}">\ud83d\udd12 Aktivieren</button>
            <button class="btn btn-ghost btn-sm" onclick="document.getElementById('cat-form-${providerId}').style.display='none'">Abbrechen</button>
        </div></div>`;
    document.getElementById('act-save-' + providerId).addEventListener('click', async () => {
        const key = document.getElementById('act-key-' + providerId).value.trim();
        const endpoint = document.getElementById('act-ep-' + providerId).value.trim();
        const btn = document.getElementById('act-save-' + providerId);
        btn.disabled = true; btn.textContent = '\u23f3...';
        const res = await API.post('/admin/integrations', { provider_id: parseInt(providerId), api_key: key, api_endpoint: endpoint });
        if (res) { Toast.success(providerName + ' aktiviert!'); document.querySelector('#int-tabs .tab[data-tab="active"]')?.click(); }
        else { btn.disabled = false; btn.textContent = '\ud83d\udd12 Aktivieren'; }
    });
}

// Route: /admin/integrations (fuer alle Admins)
Router.add('/admin/integrations', PageAdminIntegrations, { auth: true, admin: true });
