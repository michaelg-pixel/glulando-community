/**
 * glulando — Admin Agent-Tools v1
 * KI-Analyse, Tool-Übersicht, Prompt-Preview.
 * Abhängig von: admin-integrations.js (loadIntTab)
 *
 * REGEL: Dateien unter 300 Zeilen!
 */

const AGENT_LABELS = {
    coach: '🧑‍🏫 Coach', content: '✍️ Content', sales: '💰 Sales',
    support: '🎧 Support', navigator: '🧭 Navigator',
};

// ═══════════════════════════════════════════════════
// ADMIN: AGENT-TOOLS SEITE
// ═══════════════════════════════════════════════════
async function PageAdminAgentTools(_, el) {
    Layout.setTitle('Agent-Tools');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">🤖 Agent-Tools</h1>
        <div class="flex gap-2">
            <select class="form-select" id="at-agent-filter" style="width:auto;font-size:13px;">
                <option value="">Alle Agents</option>
                ${Object.entries(AGENT_LABELS).map(([k, v]) => `<option value="${k}">${v}</option>`).join('')}
            </select>
        </div>
    </div>
    <div class="card mb-4" style="border-left:4px solid #8B5CF6;">
        <div class="card-body text-sm">
            <strong>So funktioniert's:</strong> Gehe zu <a href="/admin/integrations" data-link>API-Integrationen</a>,
            aktiviere einen Provider und klicke "🤖 KI analysieren". Die KI erkennt automatisch welche Tools der Provider
            bietet und macht sie deinen Agents verfuegbar.
        </div>
    </div>
    <div id="at-stats"></div>
    <div id="at-list"><div class="skeleton" style="height:300px"></div></div>`;

    const filterEl = document.getElementById('at-agent-filter');
    filterEl.addEventListener('change', () => loadToolsList(filterEl.value));
    loadToolsList('');
}

async function loadToolsList(agentFilter) {
    const data = await API.get('/admin/tools/overview');
    const tools = data?.tools || [];
    const stats = data?.agent_stats || {};

    // Stats
    document.getElementById('at-stats').innerHTML = `
    <div class="kpi-grid mb-4">
        <div class="card kpi-card"><div class="kpi-label">Tools gesamt</div><div class="kpi-value">${data?.total ?? 0}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Aktiv</div><div class="kpi-value" style="color:var(--success);">${data?.active ?? 0}</div></div>
        ${Object.entries(stats).map(([k, v]) => `
            <div class="card kpi-card"><div class="kpi-label">${AGENT_LABELS[k] || k}</div><div class="kpi-value">${v}</div></div>
        `).join('')}
    </div>`;

    // Filter
    let filtered = tools;
    if (agentFilter) {
        filtered = tools.filter(t => t.agent_types.includes(agentFilter));
    }

    const list = document.getElementById('at-list');
    if (!filtered.length) {
        list.innerHTML = `<div class="empty-state"><div class="icon">🤖</div>
            <h3>Noch keine Tools</h3>
            <p class="text-muted">Aktiviere eine Integration und starte die KI-Analyse.</p>
            <a href="/admin/integrations" data-link class="btn btn-primary mt-3">→ Integrationen</a>
        </div>`;
        return;
    }

    list.innerHTML = filtered.map(t => `
    <div class="card mb-3" style="border-left:3px solid ${t.active ? 'var(--success)' : 'var(--border)'};">
        <div class="card-body">
            <div class="flex justify-between items-center gap-3">
                <div style="flex:1;min-width:0;">
                    <div class="flex items-center gap-2 mb-1">
                        <span style="font-size:20px;">${t.logo || '🔌'}</span>
                        <div class="font-semibold">${H.esc(t.tool_name)}</div>
                        ${!t.active ? '<span class="badge badge-neutral">Deaktiviert</span>' : ''}
                    </div>
                    <div class="text-sm text-muted mb-1">${H.esc(t.description || '')}</div>
                    <div class="flex gap-2 flex-wrap">
                        <span class="badge badge-info" style="font-size:10px;">📦 ${H.esc(t.provider)}</span>
                        <span class="badge badge-warning" style="font-size:10px;">💎 ${t.credits_per_use} Credits</span>
                        ${t.agent_types.map(a => `<span class="badge badge-neutral" style="font-size:10px;">${AGENT_LABELS[a] || a}</span>`).join('')}
                    </div>
                    ${t.trigger ? `<div class="text-xs text-muted mt-1">📍 ${H.esc(t.trigger)}</div>` : ''}
                </div>
                <div class="flex gap-2" style="flex-shrink:0;">
                    <button class="btn btn-ghost btn-sm toggle-tool" data-id="${t.id}" data-active="${t.active ? 1 : 0}" title="${t.active ? 'Deaktivieren' : 'Aktivieren'}">
                        ${t.active ? '⏸️' : '▶️'}
                    </button>
                    <button class="btn btn-danger btn-sm del-tool" data-id="${t.id}" title="Löschen">✕</button>
                </div>
            </div>
        </div>
    </div>`).join('');

    // Toggle active
    list.querySelectorAll('.toggle-tool').forEach(btn => {
        btn.addEventListener('click', async () => {
            const active = btn.dataset.active === '1' ? false : true;
            await API.patch(`/admin/tools/${btn.dataset.id}`, { active });
            Toast.success(active ? 'Tool aktiviert' : 'Tool deaktiviert');
            loadToolsList(document.getElementById('at-agent-filter').value);
        });
    });

    // Delete
    list.querySelectorAll('.del-tool').forEach(btn => {
        btn.addEventListener('click', async () => {
            if (!confirm('Tool wirklich entfernen?')) return;
            await API.del(`/admin/tools/${btn.dataset.id}`);
            Toast.success('Tool entfernt');
            loadToolsList(document.getElementById('at-agent-filter').value);
        });
    });
}

// ═══════════════════════════════════════════════════
// PROMPT-PREVIEW SEITE
// ═══════════════════════════════════════════════════
async function PageAdminPromptPreview(_, el) {
    Layout.setTitle('Prompt-Preview');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">🧠 Agent Prompt-Preview</h1>
        <select class="form-select" id="pp-agent" style="width:auto;">
            ${Object.entries(AGENT_LABELS).map(([k, v]) => `<option value="${k}">${v}</option>`).join('')}
        </select>
    </div>
    <div id="pp-content"><div class="skeleton" style="height:400px"></div></div>`;

    const sel = document.getElementById('pp-agent');
    sel.addEventListener('change', () => loadPromptPreview(sel.value));
    loadPromptPreview('coach');
}

async function loadPromptPreview(agentType) {
    const area = document.getElementById('pp-content');
    area.innerHTML = '<div class="skeleton" style="height:300px"></div>';
    const data = await API.get(`/admin/agent-prompt-preview/${agentType}`);

    if (!data) {
        area.innerHTML = '<div class="empty-state"><div class="icon">⚠️</div><h3>Fehler</h3></div>';
        return;
    }

    area.innerHTML = `
    <div class="kpi-grid mb-4">
        <div class="card kpi-card"><div class="kpi-label">Agent</div><div class="kpi-value" style="font-size:16px;">${AGENT_LABELS[data.agent_type] || data.agent_type}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Prompt-Laenge</div><div class="kpi-value">${data.prompt_length?.toLocaleString('de-DE')}</div><div class="text-xs text-muted">Zeichen</div></div>
        <div class="card kpi-card"><div class="kpi-label">Aktive Tools</div><div class="kpi-value">${data.tools_count}</div></div>
        <div class="card kpi-card"><div class="kpi-label">Tool-Definitionen</div><div class="kpi-value">${data.tool_definitions?.length || 0}</div></div>
    </div>
    <div class="card mb-4">
        <div class="card-header"><h3>System-Prompt</h3></div>
        <div class="card-body">
            <pre style="white-space:pre-wrap;font-size:12px;max-height:500px;overflow:auto;background:var(--bg-secondary);padding:16px;border-radius:8px;">${H.esc(data.system_prompt || '')}</pre>
        </div>
    </div>
    ${data.tool_definitions?.length ? `
    <div class="card">
        <div class="card-header"><h3>Tool-Definitionen (${data.tool_definitions.length})</h3></div>
        <div class="card-body">
            <pre style="white-space:pre-wrap;font-size:11px;max-height:400px;overflow:auto;background:var(--bg-secondary);padding:16px;border-radius:8px;">${H.esc(JSON.stringify(data.tool_definitions, null, 2))}</pre>
        </div>
    </div>` : ''}`;
}

// ═══════════════════════════════════════════════════
// KI-ANALYSE HELPER (aufgerufen von admin-integrations)
// ═══════════════════════════════════════════════════
async function runAiAnalysis(integrationId) {
    Toast.info('🤖 KI analysiert Provider... Das kann 10-20 Sekunden dauern.');
    const res = await API.post(`/admin/integrations/${integrationId}/analyze`);
    if (res?.success) {
        Toast.success(`✅ ${res.tools_count} Tools generiert fuer ${res.provider}!`);
        return res;
    } else {
        Toast.error(res?.error || 'Analyse fehlgeschlagen.');
        return null;
    }
}

// ═══════════════════════════════════════════════════
// ROUTES
// ═══════════════════════════════════════════════════
Router.add('/admin/agent-tools', PageAdminAgentTools, { auth: true, admin: true });
Router.add('/admin/prompt-preview', PageAdminPromptPreview, { auth: true, admin: true });
