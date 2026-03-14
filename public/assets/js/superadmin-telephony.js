/**
 * glulando SPA — SuperAdmin Telephony v1.0
 * Provider auswählen, API-Key, Agents verwalten, Test, Enable/Disable
 */

async function PageSATelephony(_, el) {
    Layout.setTitle('📞 Telefonie');
    el.innerHTML = '<h1 class="page-title">📞 KI-Telefonie — Plattform</h1><div id="sa-tel"><div class="skeleton" style="height:400px"></div></div>';

    const data = await API.get('/superadmin/telephony/config');
    const area = document.getElementById('sa-tel');
    if (!data) { area.innerHTML = '<div class="empty-state"><div class="icon">⚠️</div><h3>Fehler beim Laden</h3></div>'; return; }

    const provs = data.providers || [];
    const active = data.provider || 'retell';
    const agents = data.agents || [];
    const enabled = !!data.enabled;

    area.innerHTML = `
    <div class="card mb-4"><div class="card-body">
        <div class="flex justify-between items-center mb-3">
            <div><h3 style="margin:0;font-size:16px;">Telefonie-Status</h3>
                <p class="text-sm text-muted">Wenn deaktiviert, sehen Admins die Telefonie-Optionen nicht.</p></div>
            <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
                <input type="checkbox" id="sa-tel-enabled" ${enabled?'checked':''} style="accent-color:var(--primary);width:20px;height:20px;">
                <span class="font-semibold">${enabled?'Aktiv':'Deaktiviert'}</span>
            </label>
        </div>
    </div></div>

    <div class="card mb-4"><div class="card-body">
        <h3 style="margin:0 0 4px;font-size:16px;">Provider wählen</h3>
        <p class="text-sm text-muted mb-3">Der Provider wird plattformweit für alle WebApps verwendet.</p>
        <div id="sa-tel-provs" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;">
            ${provs.map(p => {
                const icons = {retell:'📞',vapi:'🤖',bland:'📱'};
                const colors = {retell:'#6366F1',vapi:'#8B5CF6',bland:'#EC4899'};
                const sel = active === p.key;
                return `<div class="sa-pcard" data-key="${p.key}" style="border:2px solid ${sel?colors[p.key]||'#6B7280':'var(--border)'};border-radius:12px;padding:16px;cursor:pointer;transition:all .2s;background:${sel?(colors[p.key]||'#6366F1')+'10':'var(--bg)'};">
                    <div style="font-size:24px;margin-bottom:6px;">${icons[p.key]||'📞'}</div>
                    <div style="font-weight:700;font-size:15px;">${p.name}</div>
                    ${sel?'<span class="badge badge-success mt-2" style="font-size:11px;">Aktiv</span>':''}
                </div>`;
            }).join('')}
        </div>
    </div></div>

    <div class="card mb-4"><div class="card-body">
        <h3 style="margin:0 0 12px;font-size:16px;">🔑 API-Key</h3>
        <div class="form-group">
            <input class="form-input" id="sa-tel-key" type="password" placeholder="API-Key eingeben..." value="${data.has_key?'••••••••':''}" autocomplete="new-password">
            <div class="form-hint">Wird AES-256 verschlüsselt in platform_settings gespeichert. Gilt für ALLE WebApps.</div>
        </div>
        <div class="flex gap-2">
            <button class="btn btn-primary" id="sa-tel-save">💾 Speichern</button>
            <button class="btn btn-secondary" id="sa-tel-test" ${!data.has_key?'disabled':''}>🔍 Verbindung testen</button>
        </div>
        <div id="sa-tel-status" class="mt-2"></div>
    </div></div>

    <div class="card mb-4"><div class="card-body">
        <div class="flex justify-between items-center mb-3">
            <div><h3 style="margin:0;font-size:16px;">🤖 Agent-Pool</h3>
                <p class="text-sm text-muted">Agents vom Provider laden. Admins wählen daraus ihren Agent.</p></div>
            <button class="btn btn-secondary btn-sm" id="sa-tel-load-ag" ${!data.has_key?'disabled':''}>Agents laden</button>
        </div>
        <div id="sa-tel-agents">
            ${agents.length ? agents.map(a => `
                <div class="flex items-center gap-3 mb-2" style="padding:8px 12px;background:var(--bg-secondary);border-radius:8px;">
                    <span style="font-size:18px;">🤖</span>
                    <div style="flex:1;min-width:0;">
                        <div class="font-semibold text-sm">${H.esc(a.name||a.id)}</div>
                        <div class="text-xs text-muted">${H.esc(a.id)}</div>
                    </div>
                </div>`).join('') : '<p class="text-sm text-muted">Noch keine Agents geladen. Klicke "Agents laden".</p>'}
        </div>
    </div></div>

    <div class="card"><div class="card-body">
        <h3 style="margin:0 0 8px;font-size:16px;">📊 Plattform-Statistik</h3>
        <p class="text-sm text-muted">Gesamte Telefonie-Nutzung über alle WebApps.</p>
        <div id="sa-tel-stats" class="mt-3"><div class="skeleton" style="height:60px"></div></div>
    </div></div>`;

    // ── Provider wählen ──
    let selectedProvider = active;
    document.getElementById('sa-tel-provs')?.addEventListener('click', e => {
        const c = e.target.closest('.sa-pcard');
        if (!c) return;
        selectedProvider = c.dataset.key;
        document.querySelectorAll('.sa-pcard').forEach(p => {
            const sel = p.dataset.key === selectedProvider;
            const colors = {retell:'#6366F1',vapi:'#8B5CF6',bland:'#EC4899'};
            p.style.borderColor = sel ? (colors[p.dataset.key]||'#6B7280') : 'var(--border)';
            p.style.background = sel ? (colors[p.dataset.key]||'#6366F1')+'10' : 'var(--bg)';
            const badge = p.querySelector('.badge');
            if (badge) badge.remove();
            if (sel) p.insertAdjacentHTML('beforeend', '<span class="badge badge-success mt-2" style="font-size:11px;">Aktiv</span>');
        });
    });

    // ── Enable/Disable Toggle ──
    document.getElementById('sa-tel-enabled')?.addEventListener('change', async (e) => {
        await API.post('/superadmin/telephony/config', { enabled: e.target.checked });
        e.target.nextElementSibling.textContent = e.target.checked ? 'Aktiv' : 'Deaktiviert';
        Toast.success(e.target.checked ? 'Telefonie aktiviert' : 'Telefonie deaktiviert');
    });

    // ── Save Provider + Key ──
    document.getElementById('sa-tel-save')?.addEventListener('click', async () => {
        const payload = { provider: selectedProvider };
        const key = document.getElementById('sa-tel-key')?.value;
        if (key && !key.startsWith('•')) payload.api_key = key;
        const b = document.getElementById('sa-tel-save');
        b.disabled = true; b.textContent = 'Speichere...';
        await API.post('/superadmin/telephony/config', payload);
        b.disabled = false; b.textContent = '💾 Speichern';
        Toast.success('Gespeichert!');
        setTimeout(() => Router.navigate('/superadmin/telephony'), 500);
    });

    // ── Test ──
    document.getElementById('sa-tel-test')?.addEventListener('click', async () => {
        const b = document.getElementById('sa-tel-test');
        b.disabled = true; b.innerHTML = '<span class="spinner-sm"></span>';
        const r = await API.post('/superadmin/telephony/test');
        b.disabled = false; b.textContent = '🔍 Verbindung testen';
        document.getElementById('sa-tel-status').innerHTML = r?.message?.includes('OK') || r?.info
            ? `<span class="badge badge-success">✅ ${r.message||'OK'}</span>`
            : `<span class="badge badge-danger">❌ ${r?.message||'Fehler'}</span>`;
    });

    // ── Load Agents ──
    document.getElementById('sa-tel-load-ag')?.addEventListener('click', async () => {
        const b = document.getElementById('sa-tel-load-ag');
        b.disabled = true; b.innerHTML = '<span class="spinner-sm"></span>';
        const r = await API.get('/superadmin/telephony/agents');
        b.disabled = false; b.textContent = 'Agents laden';
        const ag = r?.agents || [];
        if (!ag.length) { Toast.error('Keine Agents gefunden'); return; }

        // Speichern
        await API.post('/superadmin/telephony/agents/save', { agents: ag });
        Toast.success(ag.length + ' Agents geladen & gespeichert');

        document.getElementById('sa-tel-agents').innerHTML = ag.map(a => `
            <div class="flex items-center gap-3 mb-2" style="padding:8px 12px;background:var(--bg-secondary);border-radius:8px;">
                <span style="font-size:18px;">🤖</span>
                <div style="flex:1;min-width:0;">
                    <div class="font-semibold text-sm">${H.esc(a.name||a.id)}</div>
                    <div class="text-xs text-muted">${H.esc(a.id)}</div>
                </div>
            </div>`).join('');
    });

    // ── Stats laden ──
    loadSATelStats();
}

async function loadSATelStats() {
    const area = document.getElementById('sa-tel-stats');
    if (!area) return;
    const r = await API.get('/superadmin/telephony/stats');
    if (!r) { area.innerHTML = '<p class="text-sm text-muted">Keine Daten.</p>'; return; }
    area.innerHTML = `<div class="kpi-grid">
        <div class="card kpi-card"><div class="kpi-label">Anrufe (30T)</div><div class="kpi-value">${r.total_calls??0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Minuten</div><div class="kpi-value">${Math.round((r.total_duration??0)/60)}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Credits</div><div class="kpi-value">${r.total_credits??0}</div></div>
    </div>`;
}

Router.add('/superadmin/telephony', PageSATelephony, { auth: true, superadmin: true });
