/**
 * glulando — SuperAdmin Credit-Kosten-Konfigurator v2
 * v2: Marge-Anzeige, API-Kosten, Farbcodierung, Provider-Info
 * API: GET/PATCH /superadmin/credit-costs
 */

const COST_CATEGORIES = {
    admin:'🛠️ Admin', affiliate:'🤝 Affiliate', analysis:'📊 Analyse',
    business:'💼 Business', chat:'💬 Chat', coaching:'🎯 Coaching',
    community:'👥 Community', content:'📝 Content', course:'📚 Videokurs',
    crm:'🤝 CRM', image:'🖼️ Bilder', media:'🎬 Media',
    streaming:'📡 Streaming', telephony:'📞 Telefonie', voice:'🎤 Voice',
    vsl:'🎬 VSL', web:'🌐 Web', webinar:'🎥 Webinar', other:'🔌 Sonstige',
};
const CV = 0.09;

function marginColor(pct) {
    if (pct >= 70) return 'var(--success,#22C55E)';
    if (pct >= 40) return 'var(--primary,#3B82F6)';
    if (pct >= 15) return 'var(--warning,#EAB308)';
    return 'var(--danger,#EF4444)';
}
function marginBadge(pct) {
    const col = marginColor(pct);
    return `<span style="display:inline-block;padding:1px 7px;border-radius:6px;font-size:11px;font-weight:600;background:${col}22;color:${col};">${pct}%</span>`;
}

async function PageSACreditCosts(_, el) {
    Layout.setTitle('Credit-Kosten & Margen');

    if (!document.getElementById('cc-v2-style')) {
        const st = document.createElement('style'); st.id = 'cc-v2-style';
        st.textContent = `
.cc-tbl{width:100%;border-collapse:collapse;font-size:13px}
.cc-tbl th{padding:7px 10px;text-align:left;font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.3px;background:var(--bg-secondary);position:sticky;top:0}
.cc-tbl td{padding:5px 10px;border-bottom:1px solid var(--border)}
.cc-tbl .r{text-align:right}.cc-tbl .c{text-align:center}
@media(max-width:768px){
  .cc-tbl .hide-m{display:none}
  .cc-tbl td,.cc-tbl th{padding:4px 6px;font-size:12px}
}`;
        document.head.appendChild(st);
    }

    el.innerHTML = `
    <div class="flex justify-between items-center mb-4" style="flex-wrap:wrap;gap:8px;">
        <h1 class="page-title" style="margin:0">💎 Credit-Kosten & Margen</h1>
        <div class="flex gap-2">
            <button class="btn btn-secondary btn-sm" id="cc-add">+ Feature</button>
            <button class="btn btn-primary btn-sm" id="cc-save" disabled>💾 Speichern</button>
        </div>
    </div>
    <div id="cc-kpis"><div class="skeleton" style="height:80px"></div></div>
    <div class="card mb-4" style="border-left:4px solid #8B5CF6;">
        <div class="card-body text-sm">
            <strong>Marge-Konfigurator:</strong> API-Kosten aus DB. Marge = (Credits × €0,09) − API-Kosten.
            <span style="color:var(--danger)">Rot</span> &lt;15% |
            <span style="color:var(--warning)">Gelb</span> 15-40% |
            <span style="color:var(--primary)">Blau</span> 40-70% |
            <span style="color:var(--success)">Grün</span> 70%+
        </div>
    </div>
    <div id="cc-area"><div class="skeleton" style="height:400px"></div></div>`;

    let costs = [];
    let dirty = false;

    async function load() {
        const data = await API.get('/superadmin/credit-costs');
        costs = data?.costs || data || [];
        render();
    }

    function markDirty() {
        dirty = true;
        const btn = document.getElementById('cc-save');
        if (btn) { btn.disabled = false; btn.classList.add('btn-warning'); btn.classList.remove('btn-primary'); }
    }

    function calcM(cr, apiCost) {
        const rev = cr * CV, margin = rev - apiCost;
        const pct = rev > 0 ? Math.round((margin / rev) * 100) : (apiCost === 0 ? 100 : 0);
        return { rev: rev.toFixed(2), margin: margin.toFixed(2), pct };
    }

    function render() {
        const area = document.getElementById('cc-area');
        const kpiArea = document.getElementById('cc-kpis');
        const grouped = {};
        costs.forEach(c => { const cat = c.category || 'other'; if (!grouped[cat]) grouped[cat] = []; grouped[cat].push(c); });

        const active = costs.filter(c => c.active !== false && c.active !== 0);
        const totalRev = active.reduce((s, c) => s + (c.credits_required || 0) * CV, 0);
        const totalCost = active.reduce((s, c) => s + parseFloat(c.api_cost_eur || 0), 0);
        const avgPct = totalRev > 0 ? Math.round(((totalRev - totalCost) / totalRev) * 100) : 0;
        const warnings = active.filter(c => {
            const m = calcM(c.credits_required, parseFloat(c.api_cost_eur||0));
            return m.pct < 15 && parseFloat(c.api_cost_eur||0) > 0;
        }).length;

        kpiArea.innerHTML = `<div class="kpi-grid mb-4">
            <div class="card kpi-card"><div class="kpi-label">Features</div><div class="kpi-value">${costs.length} <span class="text-sm text-muted">(${active.length} aktiv)</span></div></div>
            <div class="card kpi-card"><div class="kpi-label">Ø Rev/Feature</div><div class="kpi-value">€${(totalRev/Math.max(active.length,1)).toFixed(2)}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Ø Marge</div><div class="kpi-value" style="color:${marginColor(avgPct)}">${avgPct}%</div></div>
            <div class="card kpi-card"><div class="kpi-label">⚠️ Warnungen</div><div class="kpi-value" style="color:${warnings?'var(--danger)':'var(--success)'}">${warnings}</div></div>
        </div>`;

        area.innerHTML = Object.entries(grouped).sort(([a],[b])=>a.localeCompare(b)).map(([cat, items]) => {
            const cR = items.reduce((s,c) => s + (c.credits_required||0)*CV, 0);
            const cC = items.reduce((s,c) => s + parseFloat(c.api_cost_eur||0), 0);
            const cP = cR > 0 ? Math.round(((cR-cC)/cR)*100) : 100;
            return `<div class="card mb-4">
            <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:4px;">
                <h3 style="margin:0;">${COST_CATEGORIES[cat]||cat} (${items.length})</h3>
                <span style="font-size:12px;">€${cR.toFixed(2)} Rev | €${cC.toFixed(2)} Cost | ${marginBadge(cP)}</span>
            </div>
            <div class="card-body" style="padding:0;overflow-x:auto;"><table class="cc-tbl">
                <thead><tr>
                    <th>Feature</th>
                    <th class="hide-m">Provider</th>
                    <th class="c" style="width:60px">Credits</th>
                    <th class="r hide-m" style="width:65px">API €</th>
                    <th class="r" style="width:60px">Rev €</th>
                    <th class="c" style="width:65px">Marge</th>
                    <th class="c" style="width:40px">An</th>
                </tr></thead>
                <tbody>${items.map(c => {
                    const cost = parseFloat(c.api_cost_eur || 0);
                    const m = calcM(c.credits_required || 0, cost);
                    return `<tr data-key="${H.esc(c.feature_key)}">
                    <td><code class="text-xs" style="background:var(--bg-secondary);padding:1px 5px;border-radius:3px;">${H.esc(c.feature_key)}</code>
                        <div class="text-xs text-muted">${H.esc(c.description||'')}</div></td>
                    <td class="hide-m text-xs text-muted">${H.esc(c.api_providers||'—')}</td>
                    <td class="c"><input type="number" min="0" max="999" value="${c.credits_required||0}" class="form-input cc-cr" data-key="${H.esc(c.feature_key)}" style="width:52px;text-align:center;padding:3px;font-weight:600;font-size:13px;"></td>
                    <td class="r hide-m text-sm">${cost > 0 ? '€'+cost.toFixed(3) : '<span class="text-muted">—</span>'}</td>
                    <td class="r text-sm font-semibold">€${m.rev}</td>
                    <td class="c">${marginBadge(m.pct)}</td>
                    <td class="c"><input type="checkbox" class="cc-act" data-key="${H.esc(c.feature_key)}" ${c.active!==false&&c.active!==0?'checked':''}></td>
                </tr>`}).join('')}</tbody>
            </table></div></div>`}).join('');

        area.querySelectorAll('.cc-cr').forEach(inp => {
            inp.addEventListener('change', () => {
                const c = costs.find(x => x.feature_key === inp.dataset.key);
                if (c) { c.credits_required = parseInt(inp.value) || 0; markDirty(); render(); }
            });
        });
        area.querySelectorAll('.cc-act').forEach(cb => {
            cb.addEventListener('change', () => {
                const c = costs.find(x => x.feature_key === cb.dataset.key);
                if (c) { c.active = cb.checked; markDirty(); }
            });
        });
    }

    document.getElementById('cc-save')?.addEventListener('click', async () => {
        const btn = document.getElementById('cc-save');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>';
        const payload = costs.map(c => ({
            feature_key: c.feature_key, credits_required: c.credits_required,
            active: c.active !== false && c.active !== 0,
        }));
        const res = await API.patch('/superadmin/credit-costs', { costs: payload });
        if (res) { Toast.success(`${payload.length} Features gespeichert!`); dirty = false; }
        btn.disabled = false; btn.innerHTML = '💾 Speichern';
        btn.classList.remove('btn-warning'); btn.classList.add('btn-primary');
    });

    document.getElementById('cc-add')?.addEventListener('click', () => {
        const ov = document.createElement('div'); ov.className = 'modal-overlay';
        ov.innerHTML = `<div class="modal" style="max-width:440px;">
            <div class="modal-header"><h3>Neues Feature</h3><button class="btn btn-ghost" id="nf-close">✕</button></div>
            <div class="modal-body">
                <div class="form-group mb-3"><label class="form-label">Feature-Key *</label><input class="form-input" id="nf-key" placeholder="z.B. funnel_create" style="font-family:monospace;"></div>
                <div class="form-group mb-3"><label class="form-label">Kategorie</label><select class="form-select" id="nf-cat">${Object.entries(COST_CATEGORIES).map(([k,v])=>`<option value="${k}">${v}</option>`).join('')}</select></div>
                <div class="form-group mb-3"><label class="form-label">Beschreibung</label><input class="form-input" id="nf-desc"></div>
                <div class="form-row">
                    <div class="form-group mb-3"><label class="form-label">Credits *</label><input class="form-input" type="number" id="nf-credits" value="1" min="0"></div>
                    <div class="form-group mb-3"><label class="form-label">API-Kosten €</label><input class="form-input" type="number" id="nf-cost" value="0" min="0" step="0.001"></div>
                </div>
                <div class="form-group mb-3"><label class="form-label">API-Provider</label><input class="form-input" id="nf-apis" placeholder="gemini,claude"></div>
            </div>
            <div class="modal-footer"><button class="btn btn-secondary" id="nf-cancel">Abbrechen</button><button class="btn btn-primary" id="nf-save">Hinzufügen</button></div></div>`;
        document.body.appendChild(ov);
        const close = () => ov.remove();
        document.getElementById('nf-close').addEventListener('click', close);
        document.getElementById('nf-cancel').addEventListener('click', close);
        ov.addEventListener('click', (e) => { if (e.target === ov) close(); });
        document.getElementById('nf-save').addEventListener('click', async () => {
            const key = document.getElementById('nf-key').value.trim();
            if (!key) { Toast.error('Feature-Key erforderlich.'); return; }
            if (costs.find(c => c.feature_key === key)) { Toast.error('Existiert bereits.'); return; }
            const btn = document.getElementById('nf-save'); btn.disabled = true;
            const res = await API.post('/superadmin/credit-costs', {
                feature_key: key, category: document.getElementById('nf-cat').value,
                credits_required: parseInt(document.getElementById('nf-credits').value) || 1,
                api_cost_eur: parseFloat(document.getElementById('nf-cost').value) || 0,
                description: document.getElementById('nf-desc').value.trim(),
                api_providers: document.getElementById('nf-apis').value.trim(), active: true,
            });
            if (res) { Toast.success(`"${key}" hinzugefügt!`); close(); load(); }
            else { btn.disabled = false; }
        });
    });

    window.addEventListener('beforeunload', (e) => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });
    load();
}

Router.add('/superadmin/credit-costs', PageSACreditCosts, { auth: true, superadmin: true });
