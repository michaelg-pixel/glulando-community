/**
 * glulando SPA — Admin API-Integrationen v4
 * + Payment-Tab für Stripe & Digistore24
 */

const CAT_LABELS = {
    text: '💬 Text/Chat', image: '🖼️ Bild', video: '🎬 Video',
    voice: '🎤 Voice/TTS', audio: '🎵 Audio', transcription: '📝 Transkription', other: '🔌 Sonstige',
};
const TEST_BADGE = { untested: '⏳ Nicht getestet', success: '✅ Verbunden', failed: '❌ Fehlgeschlagen' };
const TEST_COLOR = { untested: 'neutral', success: 'success', failed: 'danger' };

async function PageAdminIntegrations(_, el) {
    Layout.setTitle('API-Integrationen');
    el.innerHTML = `
    <h1 class="page-title">🔌 Integrationen</h1>
    <div class="tabs mb-4" id="int-tabs">
        <button class="tab active" data-tab="active">Meine KI-Provider</button>
        <button class="tab" data-tab="catalog">KI-Katalog</button>
        <button class="tab" data-tab="payment">💳 Payment</button>
    </div>
    <div id="int-tab-content"><div class="skeleton" style="height:400px"></div></div>`;
    document.getElementById('int-tabs').addEventListener('click', (e) => {
        if (!e.target.classList.contains('tab')) return;
        document.querySelectorAll('#int-tabs .tab').forEach(t => t.classList.remove('active'));
        e.target.classList.add('active');
        loadIntTab(e.target.dataset.tab);
    });
    // Check hash for direct tab
    if (location.hash === '#payment') {
        document.querySelectorAll('#int-tabs .tab').forEach(t => t.classList.remove('active'));
        document.querySelector('#int-tabs .tab[data-tab="payment"]')?.classList.add('active');
        loadIntTab('payment');
    } else {
        loadIntTab('active');
    }
}

async function loadIntTab(tab) {
    const area = document.getElementById('int-tab-content');
    area.innerHTML = '<div class="skeleton" style="height:300px"></div>';
    if (tab === 'active') await renderActiveIntegrations(area);
    else if (tab === 'catalog') await renderCatalog(area);
    else if (tab === 'payment') await renderPaymentTab(area);
}

// ═══ PAYMENT TAB ═══
async function renderPaymentTab(area) {
    const [stripeData, dsData] = await Promise.all([
        API.get('/admin/settings/api-keys'),
        API.get('/admin/settings/digistore'),
    ]);
    const sk = stripeData?.keys || stripeData || {};
    const ds = dsData?.digistore || dsData || {};

    const mask = (val) => val ? '••••••' + String(val).slice(-4) : '';
    const webhookUrl = `${location.origin}/api/webhooks/stripe`;
    const ipnUrl = `${location.origin}/api/webhooks/digistore`;

    area.innerHTML = `
    <div class="grid-2" style="gap:20px;">
        <!-- STRIPE -->
        <div class="card" style="border-left:3px solid #635BFF;">
            <div class="card-body">
                <div class="flex items-center gap-3 mb-3">
                    <span style="font-size:28px;">💳</span>
                    <div><div class="font-semibold" style="font-size:16px;">Stripe</div>
                        <div class="text-sm text-muted">Zahlungsabwicklung & Abos</div></div>
                    <span class="badge badge-${sk.stripe_secret_key ? 'success' : 'warning'}" style="margin-left:auto;">
                        ${sk.stripe_secret_key ? '✅ Konfiguriert' : '⚠️ Nicht eingerichtet'}</span>
                </div>

                <label class="form-label">Secret Key</label>
                <input class="form-input mb-2" id="pay-stripe-sk" type="password" 
                    value="${H.esc(mask(sk.stripe_secret_key))}" placeholder="sk_live_...">

                <label class="form-label">Publishable Key</label>
                <input class="form-input mb-2" id="pay-stripe-pk" type="password" 
                    value="${H.esc(mask(sk.stripe_publishable_key))}" placeholder="pk_live_...">

                <label class="form-label">Webhook Secret</label>
                <input class="form-input mb-2" id="pay-stripe-wh" type="password" 
                    value="${H.esc(mask(sk.stripe_webhook_secret))}" placeholder="whsec_...">

                <div class="card mt-3" style="background:var(--bg-secondary);border-radius:8px;">
                    <div class="card-body" style="padding:10px 14px;">
                        <div class="text-sm font-semibold mb-1">📋 Webhook-URL (in Stripe Dashboard eintragen)</div>
                        <div class="flex items-center gap-2">
                            <code class="text-sm" style="flex:1;word-break:break-all;">${webhookUrl}</code>
                            <button class="btn btn-ghost btn-sm" onclick="navigator.clipboard.writeText('${webhookUrl}');Toast.success('Kopiert!')">📋</button>
                        </div>
                    </div>
                </div>

                <div class="flex gap-2 mt-3">
                    <button class="btn btn-primary btn-sm" id="pay-stripe-save">💾 Speichern</button>
                    <a href="https://dashboard.stripe.com/webhooks" target="_blank" class="btn btn-ghost btn-sm">↗ Stripe Dashboard</a>
                </div>
            </div>
        </div>

        <!-- DIGISTORE24 -->
        <div class="card" style="border-left:3px solid #00B67A;">
            <div class="card-body">
                <div class="flex items-center gap-3 mb-3">
                    <span style="font-size:28px;">🛒</span>
                    <div><div class="font-semibold" style="font-size:16px;">Digistore24</div>
                        <div class="text-sm text-muted">Verkauf & Affiliate-Tracking</div></div>
                    <span class="badge badge-${ds.digistore_vendor_id ? 'success' : 'warning'}" style="margin-left:auto;">
                        ${ds.digistore_vendor_id ? '✅ Konfiguriert' : '⚠️ Nicht eingerichtet'}</span>
                </div>

                <label class="form-label">Vendor ID</label>
                <input class="form-input mb-2" id="pay-ds-vendor" 
                    value="${H.esc(ds.digistore_vendor_id || '')}" placeholder="Deine Digistore24 Vendor-ID">

                <label class="form-label">API-Key</label>
                <input class="form-input mb-2" id="pay-ds-key" type="password" 
                    value="${H.esc(mask(ds.digistore_api_key))}" placeholder="Dein API-Key">

                <label class="form-label">IPN-Passwort</label>
                <input class="form-input mb-2" id="pay-ds-ipn" type="password" 
                    value="${H.esc(mask(ds.digistore_ipn_password))}" placeholder="IPN-Benachrichtigungs-Passwort">

                <div class="card mt-3" style="background:var(--bg-secondary);border-radius:8px;">
                    <div class="card-body" style="padding:10px 14px;">
                        <div class="text-sm font-semibold mb-1">📋 IPN-URL (in Digistore24 eintragen)</div>
                        <div class="flex items-center gap-2">
                            <code class="text-sm" style="flex:1;word-break:break-all;">${ipnUrl}</code>
                            <button class="btn btn-ghost btn-sm" onclick="navigator.clipboard.writeText('${ipnUrl}');Toast.success('Kopiert!')">📋</button>
                        </div>
                    </div>
                </div>

                <div class="flex gap-2 mt-3">
                    <button class="btn btn-primary btn-sm" id="pay-ds-save">💾 Speichern</button>
                    <a href="https://www.digistore24.com/vendor/settings/api" target="_blank" class="btn btn-ghost btn-sm">↗ Digistore24</a>
                </div>
            </div>
        </div>
    </div>

    <div class="card mt-4" style="border-left:3px solid var(--primary);">
        <div class="card-body" style="padding:12px 16px;">
            <div class="text-sm">💡 <strong>So funktioniert's:</strong> Stripe und Digistore24 senden bei jedem Kauf automatisch eine Benachrichtigung an deine Webhook-URL. Damit wird der Kauf im Produktkatalog getrackt und der Member bekommt automatisch Zugang.</div>
        </div>
    </div>`;

    // Stripe Save
    document.getElementById('pay-stripe-save').addEventListener('click', async () => {
        const payload = {};
        const skVal = document.getElementById('pay-stripe-sk').value;
        const pkVal = document.getElementById('pay-stripe-pk').value;
        const whVal = document.getElementById('pay-stripe-wh').value;
        if (skVal && !skVal.startsWith('••')) payload.stripe_secret_key = skVal;
        if (pkVal && !pkVal.startsWith('••')) payload.stripe_publishable_key = pkVal;
        if (whVal && !whVal.startsWith('••')) payload.stripe_webhook_secret = whVal;
        if (!Object.keys(payload).length) { Toast.info('Keine Änderungen'); return; }
        const btn = document.getElementById('pay-stripe-save');
        btn.disabled = true; btn.textContent = '⏳...';
        await API.patch('/admin/settings/api-keys', payload);
        Toast.success('Stripe gespeichert!');
        btn.disabled = false; btn.textContent = '💾 Speichern';
    });

    // Digistore Save
    document.getElementById('pay-ds-save').addEventListener('click', async () => {
        const payload = {};
        const vendor = document.getElementById('pay-ds-vendor').value.trim();
        const key = document.getElementById('pay-ds-key').value;
        const ipn = document.getElementById('pay-ds-ipn').value;
        if (vendor) payload.digistore_vendor_id = vendor;
        if (key && !key.startsWith('••')) payload.digistore_api_key = key;
        if (ipn && !ipn.startsWith('••')) payload.digistore_ipn_password = ipn;
        if (!Object.keys(payload).length) { Toast.info('Keine Änderungen'); return; }
        const btn = document.getElementById('pay-ds-save');
        btn.disabled = true; btn.textContent = '⏳...';
        await API.patch('/admin/settings/digistore', payload);
        Toast.success('Digistore24 gespeichert!');
        btn.disabled = false; btn.textContent = '💾 Speichern';
    });
}

// ═══ ACTIVE INTEGRATIONS ═══
async function renderActiveIntegrations(area) {
    const data = await API.get('/admin/integrations');
    const items = data?.integrations || [];
    if (!items.length) {
        area.innerHTML = `<div class="empty-state"><div class="icon">🔌</div><h3>Noch keine KI-Integrationen</h3><p class="text-muted">Wechsle zum Katalog um API-Provider zu aktivieren.</p></div>`;
        return;
    }
    area.innerHTML = items.map(i => `
        <div class="card mb-3" style="border-left:3px solid ${i.active ? 'var(--success)' : 'var(--border)'};">
            <div class="card-body">
                <div class="flex justify-between items-center">
                    <div style="flex:1;min-width:0;">
                        <div class="flex items-center gap-3 mb-2">
                            <span style="font-size:28px;">${i.logo || '🔌'}</span>
                            <div>
                                <div class="font-semibold" style="font-size:16px;">${H.esc(i.name)}</div>
                                <div class="flex gap-2 mt-1 flex-wrap">
                                    <span class="badge badge-neutral">${CAT_LABELS[i.category] || i.category}</span>
                                    <span class="badge badge-${TEST_COLOR[i.test_status] || 'neutral'}">${TEST_BADGE[i.test_status] || '⏳'}</span>
                                    <span class="badge badge-${i.has_key ? 'success' : 'warning'}">${i.has_key ? '🔑 Key' : '⚠️ Kein Key'}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="flex gap-2 flex-wrap" style="flex-shrink:0;">
                        <button class="btn btn-primary btn-sm analyze-int" data-id="${i.id}" data-name="${H.esc(i.name)}" ${!i.has_key ? 'disabled' : ''}>🤖 KI</button>
                        <button class="btn btn-secondary btn-sm edit-int" data-id="${i.id}">✏️ Key</button>
                        <button class="btn btn-ghost btn-sm test-int" data-id="${i.id}" ${!i.has_key ? 'disabled' : ''}>🧪</button>
                        <button class="btn btn-danger btn-sm del-int" data-id="${i.id}">✕</button>
                    </div>
                </div>
                <div class="int-inline-form" id="int-edit-${i.id}" style="display:none;"></div>
            </div>
        </div>`).join('');

    area.querySelectorAll('.analyze-int').forEach(btn => {
        btn.addEventListener('click', async () => {
            btn.disabled = true; btn.innerHTML = '⏳...';
            const res = typeof runAiAnalysis === 'function'
                ? await runAiAnalysis(btn.dataset.id) : await API.post(`/admin/integrations/${btn.dataset.id}/analyze`);
            btn.disabled = false; btn.innerHTML = '🤖 KI';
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
                <div id="upd-err-${id}" style="display:none;color:var(--danger);font-size:13px;margin-bottom:8px;padding:8px;background:rgba(239,68,68,0.08);border-radius:6px;"></div>
                <div class="flex gap-2">
                    <button class="btn btn-primary btn-sm" id="upd-save-${id}">🔒 Speichern</button>
                    <button class="btn btn-ghost btn-sm" onclick="document.getElementById('int-edit-${id}').style.display='none'">Abbrechen</button>
                </div></div>`;
            document.getElementById('upd-save-' + id).addEventListener('click', async () => {
                const key = document.getElementById('upd-key-' + id).value.trim();
                if (!key) { formEl.style.display = 'none'; return; }
                const saveBtn = document.getElementById('upd-save-' + id);
                saveBtn.disabled = true; saveBtn.textContent = '⏳...';
                await API.patch('/admin/integrations/' + id, { api_key: key });
                Toast.success('Key gespeichert!'); loadIntTab('active');
            });
        });
    });
    area.querySelectorAll('.test-int').forEach(btn => {
        btn.addEventListener('click', async () => {
            btn.disabled = true; btn.textContent = '⏳';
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
    const { close } = createModal(`🤖 KI-Analyse: ${H.esc(name)}`, '560px',
        `<div class="kpi-grid mb-3">
            <div class="card kpi-card"><div class="kpi-label">Tools</div><div class="kpi-value" style="color:var(--success);">${res.tools_count}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Agents</div><div class="kpi-value" style="font-size:14px;">${(res.agent_types||[]).join(', ')}</div></div>
        </div>
        ${(res.tools||[]).map(t => `<div class="flex items-center gap-2 mb-2" style="padding:6px 10px;background:var(--bg-secondary);border-radius:6px;">
            <span style="color:var(--success);">✅</span><span class="font-semibold text-sm">${H.esc(t.name)}</span>
            <span class="badge badge-neutral" style="font-size:10px;">${t.action}</span></div>`).join('')}
        <div class="flex justify-end mt-3"><a href="/admin/agent-tools" data-link class="btn btn-secondary" onclick="document.querySelector('.modal-overlay')?.remove()">→ Tools</a></div>`);
}

// ═══ CATALOG ═══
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
                <div class="flex items-center gap-3 mb-2">
                    <span style="font-size:24px;">${p.logo}</span>
                    <div style="flex:1;"><div class="font-semibold">${H.esc(p.name)}</div><div class="text-xs text-muted">${H.esc(p.description||'')}</div></div>
                    ${p.is_platform?'<span class="badge badge-info" style="font-size:10px;">Core</span>':''}
                </div>
                <div class="flex gap-2">
                    ${p.is_activated?'<span class="badge badge-success">✅ Aktiviert</span>'
                        :`<button class="btn btn-primary btn-sm activate-provider" data-id="${p.id}" data-name="${H.esc(p.name)}">${icon('plus')} Aktivieren</button>`}
                    ${p.website?`<a href="${p.website}" target="_blank" class="btn btn-ghost btn-sm" style="font-size:11px;">🌐</a>`:''}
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
            <div class="text-xs text-muted mt-1">🔒 AES-256 verschluesselt</div></div>
        <div class="form-group mb-2"><label class="form-label text-sm">Endpunkt (optional)</label>
            <input class="form-input" id="act-ep-${providerId}" placeholder="https://api..."></div>
        <div class="flex gap-2">
            <button class="btn btn-primary btn-sm" id="act-save-${providerId}">🔒 Aktivieren</button>
            <button class="btn btn-ghost btn-sm" onclick="document.getElementById('cat-form-${providerId}').style.display='none'">Abbrechen</button>
        </div></div>`;
    document.getElementById('act-save-' + providerId).addEventListener('click', async () => {
        const key = document.getElementById('act-key-' + providerId).value.trim();
        const endpoint = document.getElementById('act-ep-' + providerId).value.trim();
        const btn = document.getElementById('act-save-' + providerId);
        btn.disabled = true; btn.textContent = '⏳...';
        const res = await API.post('/admin/integrations', { provider_id: parseInt(providerId), api_key: key, api_endpoint: endpoint });
        if (res) { Toast.success(providerName + ' aktiviert!'); document.querySelector('#int-tabs .tab[data-tab="active"]')?.click(); }
        else { btn.disabled = false; btn.textContent = '🔒 Aktivieren'; }
    });
}

Router.add('/admin/integrations', PageAdminIntegrations, { auth: true, admin: true });
