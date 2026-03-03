/**
 * glulando SPA — Admin API-Integrationen v3
 * Inline-Formulare statt Popups fuer bessere Fehleranzeige.
 * REGEL: < 300 Zeilen!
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
        <div class="card mb-3" id="int-card-${i.id}" style="border-left:3px solid ${i.active ? 'var(--success)' : 'var(--border)'};">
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
                <div class="int-inline-form" id="int-edit-${i.id}" style="display:none;"></div>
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
            if (res?.success || res?.tools_count) showAnalysisResult(res, btn.dataset.name);
        });
    });
    // Edit Key — inline
    area.querySelectorAll('.edit-int').forEach(btn => {
        btn.addEventListener('click', () => {
            const id = btn.dataset.id;
            const formEl = document.getElementById('int-edit-' + id);
            if (formEl.style.display !== 'none') { formEl.style.display = 'none'; return; }
            // Alle anderen schliessen
            area.querySelectorAll('.int-inline-form').forEach(f => f.style.display = 'none');
            formEl.style.display = 'block';
            formEl.innerHTML = `
                <div style="margin-top:12px;padding-top:12px;border-top:1px solid var(--border);">
                    <div class="form-group mb-2"><label class="form-label text-sm">Neuer API-Key</label>
                        <input type="password" class="form-input" id="upd-key-${id}" placeholder="Neuen Key eingeben...">
                    </div>
                    <div class="int-error" id="upd-err-${id}" style="display:none;color:var(--danger);font-size:13px;margin-bottom:8px;padding:8px 12px;background:rgba(239,68,68,0.08);border-radius:6px;"></div>
                    <div class="flex gap-2">
                        <button class="btn btn-primary btn-sm" id="upd-save-${id}">🔒 Speichern</button>
                        <button class="btn btn-ghost btn-sm" onclick="document.getElementById('int-edit-${id}').style.display='none'">Abbrechen</button>
                    </div>
                </div>`;
            document.getElementById('upd-save-' + id).addEventListener('click', async () => {
                const key = document.getElementById('upd-key-' + id).value.trim();
                if (!key) { formEl.style.display = 'none'; return; }
                const saveBtn = document.getElementById('upd-save-' + id);
                const errEl = document.getElementById('upd-err-' + id);
                errEl.style.display = 'none';
                saveBtn.disabled = true; saveBtn.textContent = '⏳...';
                try {
                    const res = await API.patch('/admin/integrations/' + id, { api_key: key });
                    if (res?.success === false) { errEl.textContent = '❌ ' + (res.message || 'Fehler'); errEl.style.display = 'block'; saveBtn.disabled = false; saveBtn.textContent = '🔒 Speichern'; return; }
                    Toast.success('Key gespeichert!'); loadIntTab('active');
                } catch (e) { errEl.textContent = '❌ ' + e.message; errEl.style.display = 'block'; saveBtn.disabled = false; saveBtn.textContent = '🔒 Speichern'; }
            });
        });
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
                </div>`).join('')}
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
        ${providers.map(p => `<div class="card" id="cat-card-${p.id}" style="border-left:3px solid ${p.is_activated ? 'var(--success)' : 'var(--border)'};">
            <div class="card-body" style="padding:12px 16px;">
                <div class="flex items-center gap-3 mb-2">
                    <span style="font-size:24px;">${p.logo}</span>
                    <div style="flex:1;min-width:0;"><div class="font-semibold">${H.esc(p.name)}</div><div class="text-xs text-muted">${H.esc(p.description || '')}</div></div>
                    ${p.is_platform ? '<span class="badge badge-info" style="font-size:10px;">Core</span>' : ''}
                </div>
                <div class="flex gap-2 mb-0">
                    ${p.is_activated ? '<span class="badge badge-success">✅ Aktiviert</span>'
                        : `<button class="btn btn-primary btn-sm activate-provider" data-id="${p.id}" data-name="${H.esc(p.name)}">${icon('plus')} Aktivieren</button>`}
                    ${p.website ? `<a href="${p.website}" target="_blank" class="btn btn-ghost btn-sm" style="font-size:11px;">🌐</a>` : ''}
                    ${p.docs ? `<a href="${p.docs}" target="_blank" class="btn btn-ghost btn-sm" style="font-size:11px;">📖</a>` : ''}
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
    // Alle anderen schliessen
    area.querySelectorAll('.cat-inline-form').forEach(f => f.style.display = 'none');
    formEl.style.display = 'block';
    formEl.innerHTML = `
        <div style="margin-top:12px;padding-top:12px;border-top:1px solid var(--border);">
            <div class="form-group mb-2"><label class="form-label text-sm">API-Key</label>
                <input type="password" class="form-input" id="act-key-${providerId}" placeholder="sk-...">
                <div class="text-xs text-muted mt-1">🔒 AES-256-GCM verschluesselt</div>
            </div>
            <div class="form-group mb-2"><label class="form-label text-sm">Endpunkt (optional)</label>
                <input type="text" class="form-input" id="act-ep-${providerId}" placeholder="https://api.example.com/v1">
            </div>
            <div class="act-error" id="act-err-${providerId}" style="display:none;color:var(--danger);font-size:13px;margin-bottom:8px;padding:8px 12px;background:rgba(239,68,68,0.08);border-radius:6px;"></div>
            <div class="flex gap-2">
                <button class="btn btn-primary btn-sm" id="act-save-${providerId}">🔒 Aktivieren</button>
                <button class="btn btn-ghost btn-sm" onclick="document.getElementById('cat-form-${providerId}').style.display='none'">Abbrechen</button>
            </div>
        </div>`;

    document.getElementById('act-save-' + providerId).addEventListener('click', async () => {
        const key = document.getElementById('act-key-' + providerId).value.trim();
        const endpoint = document.getElementById('act-ep-' + providerId).value.trim();
        const saveBtn = document.getElementById('act-save-' + providerId);
        const errEl = document.getElementById('act-err-' + providerId);
        errEl.style.display = 'none';
        saveBtn.disabled = true; saveBtn.textContent = '⏳...';
        try {
            const res = await API.post('/admin/integrations', { provider_id: parseInt(providerId), api_key: key, api_endpoint: endpoint });
            if (res?.success === false) {
                errEl.textContent = '❌ ' + (res.message || 'Aktivierung fehlgeschlagen');
                errEl.style.display = 'block';
                saveBtn.disabled = false; saveBtn.textContent = '🔒 Aktivieren';
                return;
            }
            Toast.success(providerName + ' aktiviert!');
            document.querySelector('#int-tabs .tab[data-tab="active"]')?.click();
        } catch (e) {
            errEl.textContent = '❌ ' + (e.message || 'Netzwerk-Fehler');
            errEl.style.display = 'block';
            saveBtn.disabled = false; saveBtn.textContent = '🔒 Aktivieren';
        }
    });
}

Router.add('/admin/integrations', PageAdminIntegrations, { auth: true, admin: true });
