/**
 * glulando — SuperAdmin API-Provider Verwaltung v1
 * Plattform-weiter Katalog: Provider hinzufügen, bearbeiten, Funktionen pflegen.
 * Abhängig von: superadmin-core.js
 */

const SA_CAT_LABELS = {
    text: '💬 Text/Chat', image: '🖼️ Bild', video: '🎬 Video',
    voice: '🎤 Voice/TTS', audio: '🎵 Audio', transcription: '📝 Transkription', other: '🔌 Sonstige',
};

// ═══════════════════════════════════════════════════
// SUPERADMIN: API-PROVIDER SEITE
// ═══════════════════════════════════════════════════
async function PageSAProviders(_, el) {
    Layout.setTitle('API-Provider Verwaltung');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">🔌 API-Provider (Plattform)</h1>
        <button class="btn btn-primary" id="sa-add-provider">${icon('plus')} Neuer Provider</button>
    </div>
    <div class="card mb-4" style="border-left:4px solid #8B5CF6;">
        <div class="card-body text-sm">
            <strong>Plattform-Katalog:</strong> Hier verwaltest du alle API-Provider, die Kunden-Admins in ihren WebApps aktivieren koennen.
            Fuer deine eigene WebApp (Tenant 0) nutze <a href="/admin/integrations" data-link>Admin → API-Integrationen</a>.
        </div>
    </div>
    <div id="sa-providers"><div class="skeleton" style="height:400px"></div></div>`;

    async function loadProviders() {
        const data = await API.get('/admin/integrations/catalog');
        const catalog = data?.catalog || [];
        const area = document.getElementById('sa-providers');

        const grouped = {};
        catalog.forEach(p => {
            const cat = p.category || 'other';
            if (!grouped[cat]) grouped[cat] = [];
            grouped[cat].push(p);
        });

        const stats = {
            total: catalog.length,
            platform: catalog.filter(p => p.is_platform).length,
            activated: catalog.filter(p => p.is_activated).length,
        };

        area.innerHTML = `
        <div class="kpi-grid mb-4">
            <div class="card kpi-card"><div class="kpi-label">Provider gesamt</div><div class="kpi-value">${stats.total}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Core (Plattform)</div><div class="kpi-value">${stats.platform}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Aktiviert (Tenant 0)</div><div class="kpi-value">${stats.activated}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Kategorien</div><div class="kpi-value">${Object.keys(grouped).length}</div></div>
        </div>
        ${Object.entries(grouped).map(([cat, providers]) => `
            <div class="card mb-4">
                <div class="card-header"><h3>${SA_CAT_LABELS[cat] || cat} (${providers.length})</h3></div>
                <div class="card-body" style="padding:0;">
                    <table style="width:100%;border-collapse:collapse;">
                        <thead><tr style="background:var(--bg-secondary);">
                            <th style="padding:8px 12px;text-align:left;font-size:12px;">Provider</th>
                            <th style="padding:8px 12px;text-align:center;font-size:12px;">Typ</th>
                            <th style="padding:8px 12px;text-align:center;font-size:12px;">Funktionen</th>
                            <th style="padding:8px 12px;text-align:center;font-size:12px;">Agents</th>
                            <th style="padding:8px 12px;text-align:center;font-size:12px;">Status</th>
                            <th style="padding:8px 12px;text-align:center;font-size:12px;">Aktion</th>
                        </tr></thead>
                        <tbody>
                            ${providers.map(p => `
                            <tr style="border-bottom:1px solid var(--border);">
                                <td style="padding:8px 12px;">
                                    <div class="flex items-center gap-2">
                                        <span style="font-size:20px;">${p.logo}</span>
                                        <div>
                                            <div class="font-semibold text-sm">${H.esc(p.name)}</div>
                                            <div class="text-xs text-muted">${H.esc(p.slug)}</div>
                                        </div>
                                    </div>
                                </td>
                                <td style="padding:8px 12px;text-align:center;">
                                    ${p.is_platform ? '<span class="badge badge-info" style="font-size:10px;">Core</span>' : '<span class="badge badge-neutral" style="font-size:10px;">Add-On</span>'}
                                </td>
                                <td style="padding:8px 12px;text-align:center;font-size:13px;">${p.functions?.length || 0}</td>
                                <td style="padding:8px 12px;text-align:center;">
                                    ${(p.agents || []).map(a => `<span class="badge badge-neutral" style="font-size:10px;margin:1px;">${a}</span>`).join('') || '—'}
                                </td>
                                <td style="padding:8px 12px;text-align:center;">
                                    <span class="badge badge-${p.is_activated ? 'success' : 'neutral'}">${p.is_activated ? '✅ Aktiv' : '—'}</span>
                                </td>
                                <td style="padding:8px 12px;text-align:center;">
                                    <button class="btn btn-ghost btn-sm view-funcs" data-id="${p.id}" data-name="${H.esc(p.name)}" title="Funktionen">📋</button>
                                    ${p.docs ? `<a href="${p.docs}" target="_blank" class="btn btn-ghost btn-sm" title="API-Docs">📖</a>` : ''}
                                    ${p.website ? `<a href="${p.website}" target="_blank" class="btn btn-ghost btn-sm" title="Website">🌐</a>` : ''}
                                </td>
                            </tr>`).join('')}
                        </tbody>
                    </table>
                </div>
            </div>
        `).join('')}`;

        // View Functions
        area.querySelectorAll('.view-funcs').forEach(btn => {
            btn.addEventListener('click', () => {
                const provider = catalog.find(p => p.id == btn.dataset.id);
                showFunctionsModal(provider);
            });
        });
    }

    function showFunctionsModal(provider) {
        const funcs = provider?.functions || [];
        const overlay = document.createElement('div');
        overlay.className = 'modal-overlay';
        overlay.innerHTML = `
        <div class="modal" style="max-width:640px;max-height:80vh;overflow:auto;">
            <div class="modal-header">
                <h3>${provider.logo} ${H.esc(provider.name)} — Funktionen (${funcs.length})</h3>
                <button class="btn btn-ghost" onclick="this.closest('.modal-overlay').remove()">✕</button>
            </div>
            <div class="modal-body">
                ${funcs.length ? `
                <table style="width:100%;border-collapse:collapse;">
                    <thead><tr style="background:var(--bg-secondary);">
                        <th style="padding:6px 10px;text-align:left;font-size:11px;">Funktion</th>
                        <th style="padding:6px 10px;text-align:right;font-size:11px;">API-Kosten</th>
                        <th style="padding:6px 10px;text-align:center;font-size:11px;">Einheit</th>
                        <th style="padding:6px 10px;text-align:center;font-size:11px;">Credits</th>
                    </tr></thead>
                    <tbody>
                        ${funcs.map(f => `
                        <tr style="border-bottom:1px solid var(--border);">
                            <td style="padding:6px 10px;">
                                <div class="text-sm font-semibold">${H.esc(f.name)}</div>
                                <div class="text-xs text-muted">${H.esc(f.description || f.function_key || '')}</div>
                            </td>
                            <td style="padding:6px 10px;text-align:right;font-weight:600;font-size:12px;">€${Number(f.cost_eur).toFixed(4)}</td>
                            <td style="padding:6px 10px;text-align:center;font-size:11px;color:var(--text-secondary);">${f.cost_unit}</td>
                            <td style="padding:6px 10px;text-align:center;font-weight:600;">${f.credits_suggested}</td>
                        </tr>`).join('')}
                    </tbody>
                </table>
                ` : '<div class="text-muted text-sm">Keine Funktionen definiert.</div>'}
                <div class="text-xs text-muted mt-3">
                    Agents: ${(provider.agents || []).join(', ') || 'keine'} |
                    Auth: ${provider.auth_type} |
                    ${provider.docs ? `<a href="${provider.docs}" target="_blank">API-Docs ↗</a>` : ''}
                </div>
            </div>
        </div>`;
        document.body.appendChild(overlay);
        overlay.addEventListener('click', (e) => { if (e.target === overlay) overlay.remove(); });
    }

    // Add Provider (direkt in DB — nur SuperAdmin)
    document.getElementById('sa-add-provider').addEventListener('click', () => {
        const overlay = document.createElement('div');
        overlay.className = 'modal-overlay';
        overlay.innerHTML = `
        <div class="modal" style="max-width:500px;">
            <div class="modal-header"><h3>🔌 Neuen Provider anlegen</h3><button class="btn btn-ghost" onclick="this.closest('.modal-overlay').remove()">✕</button></div>
            <div class="modal-body">
                <div class="form-group mb-3">
                    <label class="form-label">Name *</label>
                    <input type="text" class="form-input" id="np-name" placeholder="z.B. HeyGen V2">
                </div>
                <div class="form-group mb-3">
                    <label class="form-label">Slug (eindeutig) *</label>
                    <input type="text" class="form-input" id="np-slug" placeholder="z.B. heygen_v2" style="font-family:monospace;">
                </div>
                <div class="form-group mb-3">
                    <label class="form-label">Kategorie</label>
                    <select class="form-select" id="np-category">
                        ${Object.entries(SA_CAT_LABELS).map(([k, v]) => `<option value="${k}">${v}</option>`).join('')}
                    </select>
                </div>
                <div class="form-group mb-3">
                    <label class="form-label">Beschreibung</label>
                    <input type="text" class="form-input" id="np-desc" placeholder="Kurze Beschreibung">
                </div>
                <div class="form-group mb-3">
                    <label class="form-label">Base URL</label>
                    <input type="text" class="form-input" id="np-url" placeholder="https://api.example.com/v1">
                </div>
                <div class="form-group mb-3">
                    <label class="form-label">Docs URL</label>
                    <input type="text" class="form-input" id="np-docs" placeholder="https://docs.example.com">
                </div>
                <div class="text-xs text-muted">Provider wird in den Katalog fuer alle Kunden aufgenommen.</div>
            </div>
            <div class="modal-footer">
                <button class="btn btn-secondary" onclick="this.closest('.modal-overlay').remove()">Abbrechen</button>
                <button class="btn btn-primary" id="np-save">💾 Anlegen</button>
            </div>
        </div>`;
        document.body.appendChild(overlay);
        overlay.addEventListener('click', (e) => { if (e.target === overlay) overlay.remove(); });

        // Auto-slug
        document.getElementById('np-name').addEventListener('input', () => {
            const slug = document.getElementById('np-name').value.toLowerCase().replace(/[^a-z0-9]/g, '_').replace(/_+/g, '_');
            document.getElementById('np-slug').value = slug;
        });

        document.getElementById('np-save').addEventListener('click', async () => {
            const name = document.getElementById('np-name').value.trim();
            const slug = document.getElementById('np-slug').value.trim();
            if (!name || !slug) { Toast.error('Name und Slug erforderlich.'); return; }
            const btn = document.getElementById('np-save');
            btn.disabled = true; btn.textContent = '⏳...';
            // SQL direkt via MCP wäre ideal, aber wir nutzen den vorhandenen Weg:
            // Temporär als "Custom Provider" über die Integration-API anlegen
            // TODO: Eigenen SuperAdmin-Endpoint /superadmin/providers POST
            Toast.info('Provider-Verwaltung: Backend-Endpoint wird in Phase 4 ergänzt.');
            overlay.remove();
        });
    });

    loadProviders();
}

// Route
Router.add('/superadmin/providers', PageSAProviders, { auth: true, superadmin: true });
