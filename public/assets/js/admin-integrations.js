/**
 * glulando SPA — Admin API-Integrationen v2
 * Flexibles Provider-System + KI-Analyse Button.
 *
 * REGEL: Dateien unter 300 Zeilen!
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
    <h1 class="page-title">🔌 API-Integrationen</h1>
    <div class="tabs mb-4" id="int-tabs">
        <button class="tab active" data-tab="active">Meine Integrationen</button>
        <button class="tab" data-tab="catalog">Katalog</button>
    </div>
    <div id="int-tab-content"><div class="skeleton" style="height:400px"></div></div>`;
    document.getElementById('int-tabs').addEventListener('click', (e) => {
        if (!e.target.classList.contains('tab')) return;
        document.querySelectorAll('#int-tabs .tab').forEach(t => t.classList.remove('active'));
        e.target.classList.add('active');
        loadIntTab(e.target.dataset.tab);
    });
    loadIntTab('active');
}

async function loadIntTab(tab) {
    const area = document.getElementById('int-tab-content');
    area.innerHTML = '<div class="skeleton" style="height:300px"></div>';
    if (tab === 'active') await renderActiveIntegrations(area);
    else await renderCatalog(area);
}

async function renderActiveIntegrations(area) {
    const data = await API.get('/admin/integrations');
    const items = data?.integrations || [];
    if (!items.length) {
        area.innerHTML = `<div class="empty-state"><div class="icon">🔌</div><h3>Noch keine Integrationen</h3><p class="text-muted">Wechsle zum Katalog um API-Provider zu aktivieren.</p></div>`;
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
                        <button class="btn btn-primary btn-sm analyze-int" data-id="${i.id}" data-name="${H.esc(i.name)}" ${!i.has_key ? 'disabled title="Erst Key eintragen"' : ''}>🤖 KI</button>
                        <button class="btn btn-secondary btn-sm edit-int" data-id="${i.id}" data-name="${H.esc(i.name)}">✏️ Key</button>
                        <button class="btn btn-ghost btn-sm test-int" data-id="${i.id}" ${!i.has_key ? 'disabled' : ''}>🧪</button>
                        ${i.docs_url ? `<a href="${i.docs_url}" target="_blank" class="btn btn-ghost btn-sm">📖</a>` : ''}
                        <button class="btn btn-danger btn-sm del-int" data-id="${i.id}">✕</button>
                    </div>
                </div>
            </div>
        </div>`).join('');

    // Analyze
    area.querySelectorAll('.analyze-int').forEach(btn => {
        btn.addEventListener('click', async () => {
            btn.disabled = true; btn.innerHTML = '⏳ Analysiert...';
            const res = typeof runAiAnalysis === 'function'
                ? await runAiAnalysis(btn.dataset.id)
                : await API.post(`/admin/integrations/${btn.dataset.id}/analyze`);
            btn.disabled = false; btn.innerHTML = '🤖 KI';
            if (res?.success || res?.tools_count) {
                showAnalysisResult(res, btn.dataset.name);
            }
        });
    });
    // Edit Key
    area.querySelectorAll('.edit-int').forEach(btn => {
        btn.addEventListener('click', () => openKeyModal(btn.dataset.id, btn.dataset.name));
    });
    // Test
    area.querySelectorAll('.test-int').forEach(btn => {
        btn.addEventListener('click', async () => {
            btn.disabled = true; btn.textContent = '⏳';
            await API.post(`/admin/integrations/${btn.dataset.id}/test`);
            Toast.success('Test abgeschlossen!');
            setTimeout(() => loadIntTab('active'), 800);
        });
    });
    // Delete
    area.querySelectorAll('.del-int').forEach(btn => {
        btn.addEventListener('click', async () => {
            if (!confirm('Integration wirklich entfernen?')) return;
            await API.del(`/admin/integrations/${btn.dataset.id}`);
            Toast.success('Entfernt!'); loadIntTab('active');
        });
    });
}

function showAnalysisResult(res, name) {
    const overlay = document.createElement('div');
    overlay.className = 'modal-overlay';
    overlay.innerHTML = `
    <div class="modal" style="max-width:560px;max-height:80vh;overflow:auto;">
        <div class="modal-header"><h3>🤖 KI-Analyse: ${H.esc(name || res.provider)}</h3><button class="btn btn-ghost" onclick="this.closest('.modal-overlay').remove()">✕</button></div>
        <div class="modal-body">
            <div class="kpi-grid mb-3">
                <div class="card kpi-card"><div class="kpi-label">Tools generiert</div><div class="kpi-value" style="color:var(--success);">${res.tools_count}</div></div>
                <div class="card kpi-card"><div class="kpi-label">Agents</div><div class="kpi-value" style="font-size:14px;">${(res.agent_types || []).join(', ')}</div></div>
            </div>
            ${(res.tools || []).map(t => `
                <div class="flex items-center gap-2 mb-2" style="padding:6px 10px;background:var(--bg-secondary);border-radius:6px;">
                    <span style="color:var(--success);">✅</span>
                    <span class="font-semibold text-sm">${H.esc(t.name)}</span>
                    <span class="badge badge-neutral" style="font-size:10px;">${t.action}</span>
                </div>
            `).join('')}
            ${res.prompt_preview ? `<div class="mt-3"><div class="text-xs text-muted mb-1">Prompt-Erweiterung:</div><pre style="font-size:11px;background:var(--bg-secondary);padding:10px;border-radius:6px;white-space:pre-wrap;max-height:200px;overflow:auto;">${H.esc(res.prompt_preview)}</pre></div>` : ''}
        </div>
        <div class="modal-footer">
            <a href="/admin/agent-tools" data-link class="btn btn-secondary" onclick="this.closest('.modal-overlay').remove()">→ Tools verwalten</a>
            <button class="btn btn-primary" onclick="this.closest('.modal-overlay').remove()">Fertig</button>
        </div>
    </div>`;
    document.body.appendChild(overlay);
    overlay.addEventListener('click', (e) => { if (e.target === overlay) overlay.remove(); });
}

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
                    <div style="flex:1;min-width:0;"><div class="font-semibold">${H.esc(p.name)}</div><div class="text-xs text-muted">${H.esc(p.description || '')}</div></div>
                    ${p.is_platform ? '<span class="badge badge-info" style="font-size:10px;">Core</span>' : ''}
                </div>
                ${p.functions?.length ? `<div class="text-xs text-muted mb-2">${p.functions.length} Funktionen | Agents: ${(p.agents || []).join(', ')}</div>` : ''}
                <div class="flex gap-2">
                    ${p.is_activated ? '<span class="badge badge-success">✅ Aktiviert</span>'
                        : `<button class="btn btn-primary btn-sm activate-provider" data-id="${p.id}" data-name="${H.esc(p.name)}">${icon('plus')} Aktivieren</button>`}
                    ${p.website ? `<a href="${p.website}" target="_blank" class="btn btn-ghost btn-sm" style="font-size:11px;">🌐</a>` : ''}
                    ${p.docs ? `<a href="${p.docs}" target="_blank" class="btn btn-ghost btn-sm" style="font-size:11px;">📖</a>` : ''}
                </div>
            </div></div>`).join('')}
        </div></div>`).join('')}`;
    area.querySelectorAll('.activate-provider').forEach(btn => {
        btn.addEventListener('click', () => openActivateModal(btn.dataset.id, btn.dataset.name));
    });
}

function openActivateModal(providerId, providerName) {
    const overlay = document.createElement('div');
    overlay.className = 'modal-overlay';
    overlay.innerHTML = `<div class="modal" style="max-width:480px;">
        <div class="modal-header"><h3>🔌 ${H.esc(providerName)} aktivieren</h3><button class="btn btn-ghost" onclick="this.closest('.modal-overlay').remove()">✕</button></div>
        <div class="modal-body">
            <div class="form-group mb-3"><label class="form-label">API-Key</label><input type="password" class="form-input" id="activate-key" placeholder="sk-..."><div class="text-xs text-muted mt-1">🔒 AES-256-GCM verschluesselt.</div></div>
            <div class="form-group mb-3"><label class="form-label">Endpunkt (optional)</label><input type="text" class="form-input" id="activate-endpoint" placeholder="https://api.example.com/v1"></div>
        </div>
        <div class="modal-footer"><button class="btn btn-secondary" onclick="this.closest('.modal-overlay').remove()">Abbrechen</button><button class="btn btn-primary" id="activate-save-btn">🔒 Aktivieren</button></div>
    </div>`;
    document.body.appendChild(overlay);
    overlay.addEventListener('click', (e) => { if (e.target === overlay) overlay.remove(); });
    document.getElementById('activate-save-btn').addEventListener('click', async () => {
        const key = document.getElementById('activate-key').value.trim();
        const endpoint = document.getElementById('activate-endpoint').value.trim();
        const btn = document.getElementById('activate-save-btn');
        btn.disabled = true; btn.textContent = '⏳...';
        const res = await API.post('/admin/integrations', { provider_id: parseInt(providerId), api_key: key, api_endpoint: endpoint });
        if (res) { Toast.success('Aktiviert!'); overlay.remove(); document.querySelector('#int-tabs .tab[data-tab="active"]')?.click(); }
        else { btn.disabled = false; btn.textContent = '🔒 Aktivieren'; }
    });
}

function openKeyModal(integrationId, name) {
    const overlay = document.createElement('div');
    overlay.className = 'modal-overlay';
    overlay.innerHTML = `<div class="modal" style="max-width:440px;">
        <div class="modal-header"><h3>🔑 Key: ${H.esc(name)}</h3><button class="btn btn-ghost" onclick="this.closest('.modal-overlay').remove()">✕</button></div>
        <div class="modal-body"><div class="form-group"><label class="form-label">Neuer API-Key</label><input type="password" class="form-input" id="update-key" placeholder="Neuen Key eingeben..."><div class="text-xs text-muted mt-1">Leer = bleibt unverändert.</div></div></div>
        <div class="modal-footer"><button class="btn btn-secondary" onclick="this.closest('.modal-overlay').remove()">Abbrechen</button><button class="btn btn-primary" id="update-key-btn">🔒 Speichern</button></div>
    </div>`;
    document.body.appendChild(overlay);
    overlay.addEventListener('click', (e) => { if (e.target === overlay) overlay.remove(); });
    document.getElementById('update-key-btn').addEventListener('click', async () => {
        const key = document.getElementById('update-key').value.trim();
        if (!key) { overlay.remove(); return; }
        const btn = document.getElementById('update-key-btn');
        btn.disabled = true; btn.textContent = '⏳...';
        await API.patch(`/admin/integrations/${integrationId}`, { api_key: key });
        Toast.success('Key gespeichert!'); overlay.remove(); loadIntTab('active');
    });
}

Router.add('/admin/integrations', PageAdminIntegrations, { auth: true, admin: true });
