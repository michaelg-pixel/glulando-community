/**
 * glulando — SuperAdmin Provider Routing v1.1
 * v1.1: FIX API.del statt API.delete, Kostenfilter per cost_unit
 * KI-Provider-Routing Dashboard mit Kostenvergleich
 * Abhängig von: superadmin-core.js
 */

const FUNC_LABELS = {
    coach_chat: '\uD83D\uDCAC Coach Chat', content_gen: '\uD83D\uDCDD Content', auto_reply: '\uD83D\uDD04 Auto-Reply',
    summarize: '\uD83D\uDCCA Zusammenfassung', autopilot: '\uD83E\uDD16 Autopilot', briefing: '\uD83D\uDCCB Briefing',
    course_gen: '\uD83C\uDF93 Kurs-Generator', funnel_copy: '\uD83D\uDD27 Funnel-Copy',
};
const REGION_LABELS = { global: '\uD83C\uDF0D Global', eu: '\uD83C\uDDEA\uD83C\uDDFA EU (DSGVO)', us: '\uD83C\uDDFA\uD83C\uDDF8 US', asia: '\uD83C\uDF0F Asien' };
const REGION_COLORS = { global: '#3B82F6', eu: '#10B981', us: '#8B5CF6', asia: '#F59E0B' };

async function PageSAProviderRouting(_, el) {
    Layout.setTitle('Provider Routing');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4" style="flex-wrap:wrap;gap:8px;">
        <h1 class="page-title" style="margin:0">\u26A1 Provider Routing</h1>
        <button class="btn btn-primary btn-sm" id="pr-add">${icon('plus')} Neue Regel</button>
    </div>
    <div id="pr-costs-compare" class="mb-4"></div>
    <div id="pr-routes"><div class="skeleton" style="height:300px"></div></div>`;

    let routeData = null;

    async function load() {
        const res = await API.get('/superadmin/provider-routing');
        if (!res) return;
        routeData = res;
        renderCostCompare(res.costs, res.providers);
        renderRoutes(res.routes, res.providers);
    }

    function renderCostCompare(costs, providers) {
        const textCosts = (costs || []).filter(c =>
            c.cost_unit === 'per_1k_tokens'
        ).sort((a,b) => Number(a.cost_eur) - Number(b.cost_eur));

        const provMap = {};
        (providers||[]).forEach(p => provMap[p.slug] = p);

        document.getElementById('pr-costs-compare').innerHTML = `
        <div class="card"><div class="card-header" style="cursor:pointer" id="pr-toggle-costs">
            <h3 style="margin:0;font-size:14px;">\uD83D\uDCB0 Kostenvergleich Text/Chat Provider
            <span class="text-muted text-xs" style="margin-left:8px;">(\u2193 aufklappen)</span></h3>
        </div>
        <div class="card-body" id="pr-costs-body" style="display:none;padding:0;overflow-x:auto;">
            <table style="width:100%;font-size:12px;">
            <thead><tr style="background:var(--bg-secondary);">
                <th style="padding:6px 10px;text-align:left;">Provider</th>
                <th style="padding:6px 10px;text-align:left;">Modell</th>
                <th style="padding:6px 10px;text-align:right;">\u20AC/1K Tokens</th>
                <th style="padding:6px 10px;text-align:right;">\u20AC/1M Tokens</th>
                <th style="padding:6px 10px;text-align:center;">Faktor</th>
            </tr></thead>
            <tbody>${textCosts.map((c, i) => {
                const p = provMap[c.provider] || {};
                const costNum = Number(c.cost_eur);
                const eur1m = (costNum * 1000).toFixed(2);
                const cheapest = Number(textCosts[0]?.cost_eur) || 1;
                const factor = (costNum / cheapest).toFixed(1);
                const maxCost = Number(textCosts[textCosts.length-1]?.cost_eur) || 1;
                const barW = Math.min(100, (costNum / maxCost) * 100);
                return `<tr style="border-bottom:1px solid var(--border);">
                    <td style="padding:6px 10px;"><span style="font-size:14px;">${p.logo_emoji||'\uD83D\uDD0C'}</span> ${H.esc(p.name||c.provider)}</td>
                    <td style="padding:6px 10px;font-family:monospace;font-size:11px;">${H.esc(c.description)}</td>
                    <td style="padding:6px 10px;text-align:right;font-weight:600;">\u20AC${costNum.toFixed(6)}</td>
                    <td style="padding:6px 10px;text-align:right;">\u20AC${eur1m}</td>
                    <td style="padding:6px 10px;text-align:center;">
                        <div style="display:flex;align-items:center;gap:4px;">
                            <div style="flex:1;height:6px;background:var(--border);border-radius:3px;">
                                <div style="width:${barW}%;height:100%;background:${i===0?'#10B981':barW>60?'#EF4444':'#F59E0B'};border-radius:3px;"></div>
                            </div>
                            <span class="text-xs">${factor}x</span>
                        </div>
                    </td>
                </tr>`;
            }).join('')}</tbody></table>
        </div></div>`;

        document.getElementById('pr-toggle-costs').onclick = () => {
            const b = document.getElementById('pr-costs-body');
            b.style.display = b.style.display === 'none' ? '' : 'none';
        };
    }

    function renderRoutes(routes, providers) {
        const grouped = {};
        routes.forEach(r => {
            if (!grouped[r.function_key]) grouped[r.function_key] = [];
            grouped[r.function_key].push(r);
        });

        const provMap = {};
        (providers||[]).forEach(p => provMap[p.slug] = p);

        document.getElementById('pr-routes').innerHTML = Object.entries(grouped).map(([fk, items]) => `
        <div class="card mb-3">
            <div class="card-header" style="padding:10px 14px;">
                <h3 style="margin:0;font-size:14px;">${FUNC_LABELS[fk] || fk}</h3>
            </div>
            <div class="card-body" style="padding:0;">
            ${items.sort((a,b) => a.region.localeCompare(b.region) || a.priority - b.priority).map(r => {
                const p = provMap[r.provider_slug] || {};
                const costEst = ((r.cost_input + r.cost_output) * 500).toFixed(4);
                return `<div class="flex items-center gap-2" style="padding:8px 14px;border-bottom:1px solid var(--border);flex-wrap:wrap;">
                    <span style="font-size:10px;padding:2px 6px;border-radius:4px;background:${REGION_COLORS[r.region]||'#666'};color:#fff;">${REGION_LABELS[r.region]||r.region}</span>
                    <span class="text-xs text-muted">P${r.priority}</span>
                    <span style="font-size:14px;">${p.logo_emoji||'\uD83D\uDD0C'}</span>
                    <span class="text-sm font-semibold" style="flex:1;min-width:80px;">${H.esc(p.name||r.provider_slug)}</span>
                    <span class="text-xs" style="font-family:monospace;color:var(--text-muted);min-width:90px;">${H.esc(r.model)}</span>
                    <span class="text-xs" style="min-width:60px;text-align:right;">~\u20AC${costEst}/1K</span>
                    <label class="toggle-switch" style="margin:0;transform:scale(0.8);">
                        <input type="checkbox" ${r.active?'checked':''} data-id="${r.id}" class="pr-toggle">
                        <span class="toggle-slider"></span>
                    </label>
                    <button class="btn btn-ghost btn-xs pr-edit" data-id="${r.id}" title="Bearbeiten">\u270F\uFE0F</button>
                    <button class="btn btn-ghost btn-xs pr-del" data-id="${r.id}" title="L\u00f6schen">\uD83D\uDDD1\uFE0F</button>
                </div>`;
            }).join('')}
            </div>
        </div>`).join('') || '<div class="card"><div class="card-body text-muted text-sm">Keine Routing-Regeln vorhanden.</div></div>';

        document.querySelectorAll('.pr-toggle').forEach(cb => {
            cb.onchange = async () => {
                await API.patch('/superadmin/provider-routing', { id: +cb.dataset.id, active: cb.checked ? 1 : 0 });
                Toast.success(cb.checked ? 'Aktiviert' : 'Deaktiviert');
            };
        });

        document.querySelectorAll('.pr-edit').forEach(btn => {
            btn.onclick = () => {
                const r = routes.find(x => x.id === +btn.dataset.id);
                if (r) showEditModal(r, providers);
            };
        });

        document.querySelectorAll('.pr-del').forEach(btn => {
            btn.onclick = async () => {
                if (!confirm('Routing-Regel wirklich l\u00f6schen?')) return;
                await API.del('/superadmin/provider-routing/' + btn.dataset.id);
                Toast.success('Gel\u00f6scht'); load();
            };
        });
    }

    function showEditModal(route, providers) {
        const ov = document.createElement('div'); ov.className = 'modal-overlay';
        ov.innerHTML = `<div class="modal" style="max-width:480px;">
            <div class="modal-header"><h3>\u270F\uFE0F Routing bearbeiten</h3><button class="btn btn-ghost" id="pre-close">\u2715</button></div>
            <div class="modal-body">
                <div class="form-group mb-3"><label class="form-label">Funktion</label>
                    <input class="form-input" value="${H.esc(route.function_key)}" disabled></div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
                    <div class="form-group mb-3"><label class="form-label">Region</label>
                        <select class="form-select" id="pre-region">${Object.entries(REGION_LABELS).map(([k,v]) =>
                            `<option value="${k}" ${route.region===k?'selected':''}>${v}</option>`).join('')}
                        </select></div>
                    <div class="form-group mb-3"><label class="form-label">Priorit\u00e4t</label>
                        <select class="form-select" id="pre-prio">${[1,2,3,4,5].map(n =>
                            `<option value="${n}" ${route.priority===n?'selected':''}>${n} ${n===1?'(Prim\u00e4r)':n===2?'(Fallback)':''}</option>`).join('')}
                        </select></div>
                </div>
                <div class="form-group mb-3"><label class="form-label">Provider</label>
                    <select class="form-select" id="pre-prov">${(providers||[]).map(p =>
                        `<option value="${p.slug}" ${route.provider_slug===p.slug?'selected':''}>${p.logo_emoji} ${H.esc(p.name)}</option>`).join('')}
                    </select></div>
                <div class="form-group mb-3"><label class="form-label">Modell</label>
                    <input class="form-input" id="pre-model" value="${H.esc(route.model)}" style="font-family:monospace;font-size:12px;"></div>
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
                    <div class="form-group mb-3"><label class="form-label">Input \u20AC/1M</label>
                        <input class="form-input" id="pre-cin" type="number" step="0.01" value="${(route.cost_input*1000000).toFixed(2)}"></div>
                    <div class="form-group mb-3"><label class="form-label">Output \u20AC/1M</label>
                        <input class="form-input" id="pre-cout" type="number" step="0.01" value="${(route.cost_output*1000000).toFixed(2)}"></div>
                </div>
                <div class="form-group mb-3"><label class="form-label">Notizen</label>
                    <input class="form-input" id="pre-notes" value="${H.esc(route.notes||'')}"></div>
            </div>
            <div class="modal-footer"><button class="btn btn-secondary" id="pre-cancel">Abbrechen</button>
                <button class="btn btn-primary" id="pre-save">Speichern</button></div></div>`;
        document.body.appendChild(ov);
        const close = () => ov.remove();
        ov.querySelector('#pre-close').onclick = close;
        ov.querySelector('#pre-cancel').onclick = close;
        ov.addEventListener('click', e => { if (e.target === ov) close(); });

        ov.querySelector('#pre-save').onclick = async () => {
            const cinM = parseFloat(document.getElementById('pre-cin').value) || 0;
            const coutM = parseFloat(document.getElementById('pre-cout').value) || 0;
            const res = await API.patch('/superadmin/provider-routing', {
                id: route.id,
                region: document.getElementById('pre-region').value,
                priority: +document.getElementById('pre-prio').value,
                provider_slug: document.getElementById('pre-prov').value,
                model: document.getElementById('pre-model').value.trim(),
                cost_per_1k_input: cinM / 1000000,
                cost_per_1k_output: coutM / 1000000,
                notes: document.getElementById('pre-notes').value.trim(),
            });
            if (res) { Toast.success('Routing gespeichert!'); close(); load(); }
        };
    }

    document.getElementById('pr-add').onclick = () => {
        showEditModal({
            id: 0, function_key: 'coach_chat', region: 'global', priority: 1,
            provider_slug: 'gemini', model: 'gemini-2.0-flash',
            cost_input: 0.0001, cost_output: 0.0004, notes: '', active: true,
        }, routeData?.providers || []);

        setTimeout(() => {
            const saveBtn = document.getElementById('pre-save');
            if (!saveBtn) return;
            const funcInput = saveBtn.closest('.modal').querySelector('.form-input');
            funcInput.disabled = false;
            funcInput.outerHTML = `<select class="form-select" id="pre-fk">${
                Object.entries(FUNC_LABELS).map(([k,v]) => `<option value="${k}">${v}</option>`).join('')
            }<option value="__custom">+ Eigene...</option></select>`;

            saveBtn.onclick = async () => {
                let fk = document.getElementById('pre-fk').value;
                if (fk === '__custom') fk = prompt('Function Key (z.B. seo_analysis):');
                if (!fk) return;
                const cinM = parseFloat(document.getElementById('pre-cin').value) || 0;
                const coutM = parseFloat(document.getElementById('pre-cout').value) || 0;
                const res = await API.post('/superadmin/provider-routing', {
                    function_key: fk,
                    region: document.getElementById('pre-region').value,
                    priority: +document.getElementById('pre-prio').value,
                    provider_slug: document.getElementById('pre-prov').value,
                    model: document.getElementById('pre-model').value.trim(),
                    cost_per_1k_input: cinM / 1000000,
                    cost_per_1k_output: coutM / 1000000,
                    notes: document.getElementById('pre-notes').value.trim(),
                });
                if (res) { Toast.success('Routing-Regel erstellt!'); document.querySelector('.modal-overlay')?.remove(); load(); }
            };
        }, 50);
    };

    load();
}

Router.add('/superadmin/provider-routing', PageSAProviderRouting, { auth: true, superadmin: true });
