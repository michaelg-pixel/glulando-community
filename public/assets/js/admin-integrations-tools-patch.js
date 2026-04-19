/**
 * glulando — Admin Integrations Agent-Tools Patch v1.1
 *
 * v1.1: Unterstuetzt is_future/available_from fuer Launch-Preview (Coming Soon)
 * v1.0: 3-Bereiche-Layout: Plattform-Tools / Add-Ons / Deine Tools
 *       Credit-Badges entfernt (Flat-Abo).
 *
 * Ueberschreibt renderAgentTools aus admin-integrations.js.
 */
(function () {
    'use strict';

    const LABELS = {
        coach: '\ud83e\uddd1\u200d\ud83c\udfeb Coach',
        content: '\u270d\ufe0f Content',
        sales: '\ud83d\udcb0 Sales',
        support: '\ud83c\udfa7 Support',
        navigator: '\ud83e\udded Navigator',
    };

    function patch() {
        if (typeof API === 'undefined' || typeof H === 'undefined') {
            setTimeout(patch, 150);
            return;
        }

        window.renderAgentTools = async function (area) {
            const data = await API.get('/admin/tools/overview');
            const platformTools = data?.platform_tools || [];
            const userTools = data?.user_tools || [];
            const addons = data?.addons || [];
            const stats = data?.agent_stats || {};
            const total = data?.total ?? 0;
            const active = data?.active ?? 0;

            area.innerHTML =
                renderStats(total, active, stats) +
                renderAddonsSection(addons) +
                renderPlatformSection(platformTools) +
                renderUserSection(userTools);

            bindActions(area);
        };
    }

    function renderStats(total, active, stats) {
        const agentChips = Object.entries(stats)
            .map(([k, v]) => `
                <div class="card kpi-card">
                    <div class="kpi-label">${LABELS[k] || k}</div>
                    <div class="kpi-value">${v}</div>
                </div>`).join('');
        return `
        <div class="kpi-grid mb-4">
            <div class="card kpi-card">
                <div class="kpi-label">Tools gesamt</div>
                <div class="kpi-value">${total}</div>
            </div>
            <div class="card kpi-card">
                <div class="kpi-label">Aktiv</div>
                <div class="kpi-value" style="color:var(--success);">${active}</div>
            </div>
            ${agentChips}
        </div>`;
    }

    // ====== ADD-ONS ======
    function renderAddonsSection(addons) {
        if (!addons.length) return '';
        return `
        <div class="mb-4">
            <div class="flex items-center gap-2 mb-2 flex-wrap">
                <span style="font-size:18px;">\ud83d\uded2</span>
                <h3 style="font-size:15px;margin:0;">Add-On-Agenten</h3>
            </div>
            <div class="text-xs text-muted mb-3">
                Zusaetzliche KI-Agenten als Upsell &mdash; beim Launch freischaltbar.
            </div>
            ${addons.map(a => addonCard(a)).join('')}
        </div>`;
    }

    function formatDate(iso) {
        if (!iso) return '';
        const d = new Date(iso + 'T00:00:00');
        if (isNaN(d)) return iso;
        return d.toLocaleDateString('de-DE', { day: '2-digit', month: '2-digit', year: 'numeric' });
    }

    function addonCard(a) {
        const isFuture = !!a.is_future;
        const enabled  = !!a.enabled;
        const priceText = a.price_eur ? ` \u20ac${parseFloat(a.price_eur).toFixed(0)}` : '';

        // Border + Badge + Button abhaengig vom Status
        let border, statusBadge, button;
        if (enabled) {
            border = 'var(--success)';
            statusBadge = '';
            button = '<span class="badge badge-success">\u2705 Freigeschaltet</span>';
        } else if (isFuture) {
            border = 'var(--info, #2563eb)';
            const dateStr = formatDate(a.available_from);
            statusBadge = `<span class="badge badge-info" style="font-size:10px;">\ud83d\udcc5 Launch ${dateStr}</span>`;
            button = `<span class="badge badge-info" style="font-size:12px;padding:6px 10px;">Verfuegbar ab ${dateStr}</span>`;
        } else {
            border = 'var(--warning)';
            statusBadge = '<span class="badge badge-warning" style="font-size:10px;">Add-On</span>';
            button = a.checkout_url
                ? `<a href="${H.esc(a.checkout_url)}" target="_blank" rel="noopener" class="btn btn-primary btn-sm">\ud83d\udd13 Freischalten${priceText}</a>`
                : '<span class="badge badge-warning">Demnaechst</span>';
        }

        // Tools-Preview mit visuellem Lock-Status
        const lockIcon = enabled ? '\u2705' : '\ud83d\udd12';
        const preview = (a.tools_preview || []).map(t => `
            <div class="flex items-start gap-2 mb-1">
                <span style="font-size:11px;margin-top:2px;">${lockIcon}</span>
                <code style="font-size:11px;background:var(--bg-secondary);padding:1px 6px;border-radius:3px;white-space:nowrap;">${H.esc(t.name)}</code>
                <span class="text-xs text-muted" style="flex:1;">${H.esc(t.desc)}</span>
            </div>`).join('');

        // Launch-Hint bei Future-Features
        const launchHint = isFuture
            ? `<div class="text-xs" style="margin-top:6px;padding:6px 10px;background:var(--bg-secondary);border-radius:6px;color:var(--text-secondary);">
                \ud83d\udca1 Sei dabei beim Launch &mdash; dieses Add-On geht am <b>${formatDate(a.available_from)}</b> live.
               </div>`
            : '';

        return `
        <div class="card mb-3" style="border-left:3px solid ${border};">
            <div class="card-body">
                <div class="int-card-row">
                    <div class="int-card-info">
                        <div class="flex items-center gap-2 mb-1 flex-wrap">
                            <span style="font-size:22px;">${a.icon || '\ud83d\uded2'}</span>
                            <div class="font-semibold" style="font-size:15px;">${H.esc(a.label)}</div>
                            ${statusBadge}
                        </div>
                        <div class="text-sm text-muted">${H.esc(a.description || '')}</div>
                        ${launchHint}
                    </div>
                    <div class="int-card-actions">${button}</div>
                </div>
                ${preview ? `
                <div class="mt-3" style="border-top:1px dashed var(--border);padding-top:10px;">
                    <div class="text-xs font-semibold mb-2">\ud83d\udd27 Enthaltene Tools (${(a.tools_preview || []).length}):</div>
                    ${preview}
                </div>` : ''}
            </div>
        </div>`;
    }

    // ====== PLATTFORM ======
    function renderPlatformSection(tools) {
        if (!tools.length) return '';
        return `
        <div class="mb-4">
            <div class="flex items-center gap-2 mb-2 flex-wrap">
                <span style="font-size:16px;">\ud83d\udd12</span>
                <h3 style="font-size:14px;margin:0;">Plattform-Tools</h3>
                <span class="badge badge-info" style="font-size:10px;">Automatisch aktiv</span>
            </div>
            <div class="text-xs text-muted mb-3">
                Diese Tools werden von Glulando bereitgestellt und sind Teil deines Abos.
                Sie koennen nicht geaendert oder geloescht werden.
            </div>
            ${tools.map(t => readonlyCard(t)).join('')}
        </div>`;
    }

    function readonlyCard(t) {
        const agentChips = (t.agent_types || [])
            .map(a => `<span class="badge badge-neutral" style="font-size:10px;">${LABELS[a] || a}</span>`).join('');
        return `
        <div class="card mb-2" style="background:var(--bg-secondary);opacity:.92;">
            <div class="card-body" style="padding:10px 14px;">
                <div class="flex items-center gap-2 flex-wrap mb-1">
                    <span style="font-size:16px;">${t.logo || '\ud83d\udd0c'}</span>
                    <div class="font-semibold" style="font-size:13px;">${H.esc(t.tool_name)}</div>
                    <span class="badge badge-info" style="font-size:10px;">Plattform</span>
                    ${agentChips}
                </div>
                <div class="text-xs text-muted">${H.esc(t.description || '')}</div>
            </div>
        </div>`;
    }

    // ====== USER ======
    function renderUserSection(tools) {
        if (!tools.length) {
            return `
            <div class="mb-4">
                <div class="flex items-center gap-2 mb-2 flex-wrap">
                    <span style="font-size:16px;">\ud83d\udd27</span>
                    <h3 style="font-size:14px;margin:0;">Deine eigenen Tools</h3>
                </div>
                <div class="empty-state" style="padding:20px;">
                    <p class="text-sm text-muted" style="margin:0;">
                        Noch keine eigenen Tools. Aktiviere einen Provider unter
                        <b>&laquo;Meine KI-Provider&raquo;</b> und klicke dort auf
                        <b>\ud83e\udd16 KI</b>, um automatisch passende Tools generieren zu lassen.
                    </p>
                </div>
            </div>`;
        }
        return `
        <div class="mb-4">
            <div class="flex items-center gap-2 mb-2 flex-wrap">
                <span style="font-size:16px;">\ud83d\udd27</span>
                <h3 style="font-size:14px;margin:0;">Deine eigenen Tools</h3>
                <span class="badge badge-neutral" style="font-size:10px;">${tools.length}</span>
            </div>
            ${tools.map(t => userCard(t)).join('')}
        </div>`;
    }

    function userCard(t) {
        const agentChips = (t.agent_types || [])
            .map(a => `<span class="badge badge-neutral" style="font-size:10px;">${LABELS[a] || a}</span>`).join('');
        return `
        <div class="card mb-2" style="border-left:3px solid ${t.active ? 'var(--success)' : 'var(--border)'};">
            <div class="card-body">
                <div class="int-card-row">
                    <div class="int-card-info">
                        <div class="flex items-center gap-2 mb-1 flex-wrap">
                            <span style="font-size:16px;">${t.logo || '\ud83d\udd0c'}</span>
                            <div class="font-semibold" style="font-size:13px;">${H.esc(t.tool_name)}</div>
                            ${!t.active ? '<span class="badge badge-neutral" style="font-size:10px;">Pausiert</span>' : ''}
                            <span class="badge badge-info" style="font-size:10px;">${H.esc(t.provider)}</span>
                            ${agentChips}
                        </div>
                        <div class="text-xs text-muted">${H.esc(t.description || '')}</div>
                        ${t.trigger ? `<div class="text-xs text-muted mt-1">\ud83d\udccd ${H.esc(t.trigger)}</div>` : ''}
                    </div>
                    <div class="int-card-actions">
                        <button class="btn btn-ghost btn-sm at-toggle" data-id="${t.id}" data-active="${t.active ? 1 : 0}"
                                title="${t.active ? 'Pausieren' : 'Aktivieren'}">${t.active ? '\u23f8\ufe0f' : '\u25b6\ufe0f'}</button>
                        <button class="btn btn-danger btn-sm at-del" data-id="${t.id}" title="Loeschen">\u2715</button>
                    </div>
                </div>
            </div>
        </div>`;
    }

    function bindActions(area) {
        area.querySelectorAll('.at-toggle').forEach(btn => {
            btn.addEventListener('click', async () => {
                const active = btn.dataset.active === '1' ? false : true;
                const res = await API.patch(`/admin/tools/${btn.dataset.id}`, { active });
                if (res) {
                    Toast.success(active ? 'Tool aktiviert' : 'Tool pausiert');
                    if (typeof loadIntTab === 'function') loadIntTab('tools');
                }
            });
        });
        area.querySelectorAll('.at-del').forEach(btn => {
            btn.addEventListener('click', async () => {
                if (!confirm('Tool wirklich entfernen?')) return;
                const res = await API.del(`/admin/tools/${btn.dataset.id}`);
                if (res) {
                    Toast.success('Tool entfernt');
                    if (typeof loadIntTab === 'function') loadIntTab('tools');
                }
            });
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => setTimeout(patch, 100));
    } else {
        setTimeout(patch, 100);
    }
})();
