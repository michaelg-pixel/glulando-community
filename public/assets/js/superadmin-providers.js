/**
 * glulando — SuperAdmin API-Provider Verwaltung v1.2
 * v1.2: Link zu /admin/integrations entfernt (kein Cross-Area-Sprung mehr)
 * v1.1: "Neuer Provider" Save-Button ruft POST /superadmin/providers
 * Abhängig von: superadmin-core.js
 */

const SA_CAT_LABELS = {
    text: '💬 Text/Chat', image: '🖼️ Bild', video: '🎬 Video',
    voice: '🎤 Voice/TTS', audio: '🎵 Audio', transcription: '📝 Transkription', other: '🔌 Sonstige',
};

async function PageSAProviders(_, el) {
    Layout.setTitle('API-Provider Verwaltung');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">🔌 API-Provider (Plattform)</h1>
        <button class="btn btn-primary" id="sa-add-provider">${icon('plus')} Neuer Provider</button>
    </div>
    <div class="card mb-4" style="border-left:4px solid #8B5CF6;">
        <div class="card-body text-sm">
            <strong>Plattform-Katalog:</strong> Hier verwaltest du alle API-Provider, die Kunden-Admins aktivieren koennen.
            KI-Integrationen (API-Keys) verwaltest du unter <strong>Integrationen</strong> in der Sidebar.
        </div>
    </div>
    <div id="sa-providers"><div class="skeleton" style="height:400px"></div></div>`;

    async function loadProviders() {
        const data = await API.get('/admin/integrations/catalog');
        const catalog = data?.catalog || [];
        const area = document.getElementById('sa-providers');
        const grouped = {};
        catalog.forEach(p => { const cat = p.category || 'other'; if (!grouped[cat]) grouped[cat] = []; grouped[cat].push(p); });

        area.innerHTML = `
        <div class="kpi-grid mb-4">
            <div class="card kpi-card"><div class="kpi-label">Provider</div><div class="kpi-value">${catalog.length}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Core</div><div class="kpi-value">${catalog.filter(p=>p.is_platform).length}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Aktiviert</div><div class="kpi-value">${catalog.filter(p=>p.is_activated).length}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Kategorien</div><div class="kpi-value">${Object.keys(grouped).length}</div></div>
        </div>
        ${Object.entries(grouped).map(([cat, providers]) => `
            <div class="card mb-4"><div class="card-header"><h3>${SA_CAT_LABELS[cat]||cat} (${providers.length})</h3></div>
            <div class="card-body" style="padding:0;overflow-x:auto;"><table style="width:100%;">
                <thead><tr style="background:var(--bg-secondary);"><th style="padding:8px 12px;text-align:left;font-size:12px;">Provider</th><th style="padding:8px 12px;text-align:center;font-size:12px;">Typ</th><th style="padding:8px 12px;text-align:center;font-size:12px;">Funktionen</th><th style="padding:8px 12px;text-align:center;font-size:12px;">Status</th><th style="padding:8px 12px;text-align:center;font-size:12px;">Aktion</th></tr></thead>
                <tbody>${providers.map(p => `<tr style="border-bottom:1px solid var(--border);">
                    <td style="padding:8px 12px;"><div class="flex items-center gap-2"><span style="font-size:18px;">${p.logo}</span><div><div class="font-semibold text-sm">${H.esc(p.name)}</div><div class="text-xs text-muted">${H.esc(p.slug)}</div></div></div></td>
                    <td style="padding:8px 12px;text-align:center;">${p.is_platform?'<span class="badge badge-info" style="font-size:10px;">Core</span>':'<span class="badge badge-neutral" style="font-size:10px;">Add-On</span>'}</td>
                    <td style="padding:8px 12px;text-align:center;font-size:13px;">${p.functions?.length||0}</td>
                    <td style="padding:8px 12px;text-align:center;"><span class="badge badge-${p.is_activated?'success':'neutral'}">${p.is_activated?'✅':'—'}</span></td>
                    <td style="padding:8px 12px;text-align:center;"><button class="btn btn-ghost btn-sm view-funcs" data-id="${p.id}">📋</button>${p.docs?` <a href="${p.docs}" target="_blank" class="btn btn-ghost btn-sm">📖</a>`:''}</td>
                </tr>`).join('')}</tbody>
            </table></div></div>`).join('')}`;

        area.querySelectorAll('.view-funcs').forEach(btn => {
            btn.addEventListener('click', () => showFunctionsModal(catalog.find(p => p.id == btn.dataset.id)));
        });
    }

    function showFunctionsModal(provider) {
        if (!provider) return;
        const funcs = provider.functions || [];
        const ov = document.createElement('div'); ov.className = 'modal-overlay';
        ov.innerHTML = `<div class="modal" style="max-width:600px;max-height:80vh;overflow:auto;">
            <div class="modal-header"><h3>${provider.logo} ${H.esc(provider.name)} (${funcs.length})</h3><button class="btn btn-ghost" onclick="this.closest('.modal-overlay').remove()">✕</button></div>
            <div class="modal-body">${funcs.length?`<table style="width:100%;"><thead><tr style="background:var(--bg-secondary);"><th style="padding:6px 10px;text-align:left;font-size:11px;">Funktion</th><th style="padding:6px 10px;text-align:right;font-size:11px;">API-Kosten</th><th style="padding:6px 10px;text-align:center;font-size:11px;">Credits</th></tr></thead><tbody>${funcs.map(f=>`<tr style="border-bottom:1px solid var(--border);"><td style="padding:6px 10px;"><div class="text-sm font-semibold">${H.esc(f.name)}</div><div class="text-xs text-muted">${H.esc(f.description||'')}</div></td><td style="padding:6px 10px;text-align:right;font-size:12px;">€${Number(f.cost_eur).toFixed(4)}</td><td style="padding:6px 10px;text-align:center;font-weight:600;">${f.credits_suggested}</td></tr>`).join('')}</tbody></table>`:'<p class="text-muted text-sm">Keine Funktionen.</p>'}</div></div>`;
        document.body.appendChild(ov);
        ov.addEventListener('click', (e) => { if (e.target === ov) ov.remove(); });
    }

    // Neuer Provider Modal
    document.getElementById('sa-add-provider').addEventListener('click', () => {
        const ov = document.createElement('div'); ov.className = 'modal-overlay';
        ov.innerHTML = `<div class="modal" style="max-width:500px;">
            <div class="modal-header"><h3>🔌 Neuer Provider</h3><button class="btn btn-ghost" id="np-close">✕</button></div>
            <div class="modal-body">
                <div class="form-group mb-3"><label class="form-label">Name *</label><input class="form-input" id="np-name" placeholder="z.B. HeyGen"></div>
                <div class="form-group mb-3"><label class="form-label">Slug *</label><input class="form-input" id="np-slug" placeholder="heygen" style="font-family:monospace;"></div>
                <div class="form-row"><div class="form-group mb-3"><label class="form-label">Kategorie</label><select class="form-select" id="np-cat">${Object.entries(SA_CAT_LABELS).map(([k,v])=>`<option value="${k}">${v}</option>`).join('')}</select></div>
                <div class="form-group mb-3"><label class="form-label">Auth-Typ</label><select class="form-select" id="np-auth"><option value="api_key">API Key</option><option value="bearer">Bearer Token</option><option value="oauth2">OAuth2</option></select></div></div>
                <div class="form-group mb-3"><label class="form-label">Base URL</label><input class="form-input" id="np-url" placeholder="https://api.example.com/v1"></div>
                <div class="form-group mb-3"><label class="form-label">Docs URL</label><input class="form-input" id="np-docs" placeholder="https://docs.example.com"></div>
                <div class="form-group mb-3"><label class="form-label">Beschreibung</label><input class="form-input" id="np-desc" placeholder="Kurzbeschreibung"></div>
            </div>
            <div class="modal-footer"><button class="btn btn-secondary" id="np-cancel">Abbrechen</button><button class="btn btn-primary" id="np-save">Anlegen</button></div></div>`;
        document.body.appendChild(ov);
        const close = () => ov.remove();
        document.getElementById('np-close').addEventListener('click', close);
        document.getElementById('np-cancel').addEventListener('click', close);
        ov.addEventListener('click', (e) => { if (e.target === ov) close(); });

        document.getElementById('np-name').addEventListener('input', () => {
            document.getElementById('np-slug').value = document.getElementById('np-name').value.toLowerCase().replace(/[^a-z0-9]/g,'_').replace(/_+/g,'_');
        });

        document.getElementById('np-save').addEventListener('click', async () => {
            const name = document.getElementById('np-name').value.trim();
            const slug = document.getElementById('np-slug').value.trim();
            if (!name||!slug) { Toast.error('Name und Slug erforderlich.'); return; }
            const btn = document.getElementById('np-save'); btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>';
            const res = await API.post('/superadmin/providers', {
                name, slug, category: document.getElementById('np-cat').value,
                auth_type: document.getElementById('np-auth').value,
                base_url: document.getElementById('np-url').value.trim(),
                docs: document.getElementById('np-docs').value.trim(),
                description: document.getElementById('np-desc').value.trim(),
                is_platform: true,
            });
            if (res) { Toast.success(`Provider "${name}" angelegt!`); close(); loadProviders(); }
            else { btn.disabled = false; btn.textContent = 'Anlegen'; }
        });
    });

    loadProviders();
}

Router.add('/superadmin/providers', PageSAProviders, { auth: true, superadmin: true });
