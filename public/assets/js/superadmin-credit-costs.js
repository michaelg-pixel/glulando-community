/**
 * glulando — SuperAdmin Credit-Kosten-Konfigurator v1
 * Pflegt die credit_costs Tabelle: Feature → Credits Mapping
 * Tab innerhalb /superadmin/credits (wird als eigene Route geladen)
 * API: GET/PATCH /superadmin/credit-costs
 */

const COST_CATEGORIES = {
    web: '🌐 Web-Generierung',
    webinar: '🎥 Webinar',
    course: '📚 Videokurs',
    vsl: '🎬 VSL',
    content: '📝 Content',
    image: '🖼️ Bilder',
    voice: '🎤 Voice & Audio',
    analysis: '📊 Analyse',
    crm: '🤝 CRM & Affiliate',
    other: '🔌 Sonstige',
};

async function PageSACreditCosts(_, el) {
    Layout.setTitle('Credit-Kosten');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4" style="flex-wrap:wrap;gap:8px;">
        <h1 class="page-title" style="margin:0">💎 Feature-Kosten (Credits)</h1>
        <div class="flex gap-2">
            <button class="btn btn-secondary btn-sm" id="cc-add">+ Feature</button>
            <button class="btn btn-primary btn-sm" id="cc-save" disabled>💾 Änderungen speichern</button>
        </div>
    </div>
    <div class="card mb-4" style="border-left:4px solid #8B5CF6;">
        <div class="card-body text-sm">
            <strong>Credit-Kosten-Konfigurator:</strong> Hier legst du fest, wie viele Credits jede KI-Generierung kostet.
            Änderungen gelten sofort plattformweit für alle Admins.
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

    function render() {
        const area = document.getElementById('cc-area');
        const grouped = {};
        costs.forEach(c => {
            const cat = c.category || 'other';
            if (!grouped[cat]) grouped[cat] = [];
            grouped[cat].push(c);
        });

        const totalFeatures = costs.length;
        const activeFeatures = costs.filter(c => c.active !== false && c.active !== 0).length;
        const avgCredits = totalFeatures ? Math.round(costs.reduce((s, c) => s + (c.credits_required || 0), 0) / totalFeatures) : 0;

        area.innerHTML = `
        <div class="kpi-grid mb-4">
            <div class="card kpi-card"><div class="kpi-label">Features</div><div class="kpi-value">${totalFeatures}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Aktiv</div><div class="kpi-value">${activeFeatures}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Ø Credits</div><div class="kpi-value">${avgCredits}</div></div>
            <div class="card kpi-card"><div class="kpi-label">Kategorien</div><div class="kpi-value">${Object.keys(grouped).length}</div></div>
        </div>
        ${Object.entries(grouped).sort(([a],[b])=>a.localeCompare(b)).map(([cat, items]) => `
        <div class="card mb-4">
            <div class="card-header"><h3>${COST_CATEGORIES[cat] || cat} (${items.length})</h3></div>
            <div class="card-body" style="padding:0;overflow-x:auto;"><table style="width:100%;">
                <thead><tr style="background:var(--bg-secondary);">
                    <th style="padding:8px 12px;text-align:left;font-size:12px;">Feature-Key</th>
                    <th style="padding:8px 12px;text-align:left;font-size:12px;">Beschreibung</th>
                    <th style="padding:8px 12px;text-align:center;font-size:12px;width:80px;">Credits</th>
                    <th style="padding:8px 12px;text-align:center;font-size:12px;width:60px;">Aktiv</th>
                </tr></thead>
                <tbody>${items.map(c => `<tr style="border-bottom:1px solid var(--border);" data-key="${H.esc(c.feature_key)}">
                    <td style="padding:6px 12px;"><code class="text-xs" style="background:var(--bg-secondary);padding:2px 6px;border-radius:4px;">${H.esc(c.feature_key)}</code>
                        ${c.api_providers ? `<div class="text-xs text-muted" style="margin-top:2px;">${H.esc(c.api_providers)}</div>` : ''}
                    </td>
                    <td style="padding:6px 12px;" class="text-sm">${H.esc(c.description || '')}</td>
                    <td style="padding:6px 12px;text-align:center;"><input type="number" min="0" max="999" value="${c.credits_required||0}" class="form-input cc-credits" data-key="${H.esc(c.feature_key)}" style="width:64px;text-align:center;padding:4px;font-weight:600;"></td>
                    <td style="padding:6px 12px;text-align:center;"><input type="checkbox" class="cc-active" data-key="${H.esc(c.feature_key)}" ${c.active!==false&&c.active!==0?'checked':''}></td>
                </tr>`).join('')}</tbody>
            </table></div>
        </div>`).join('')}`;

        // Inline edits
        area.querySelectorAll('.cc-credits').forEach(inp => {
            inp.addEventListener('change', () => {
                const key = inp.dataset.key;
                const c = costs.find(x => x.feature_key === key);
                if (c) { c.credits_required = parseInt(inp.value) || 0; markDirty(); }
            });
        });
        area.querySelectorAll('.cc-active').forEach(cb => {
            cb.addEventListener('change', () => {
                const key = cb.dataset.key;
                const c = costs.find(x => x.feature_key === key);
                if (c) { c.active = cb.checked; markDirty(); }
            });
        });
    }

    // Save all changes
    document.getElementById('cc-save')?.addEventListener('click', async () => {
        const btn = document.getElementById('cc-save');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span> Speichern...';
        const payload = costs.map(c => ({
            feature_key: c.feature_key, credits_required: c.credits_required, active: c.active !== false && c.active !== 0,
        }));
        const res = await API.patch('/superadmin/credit-costs', { costs: payload });
        if (res) { Toast.success(`${payload.length} Feature-Kosten gespeichert!`); dirty = false; }
        btn.disabled = false; btn.innerHTML = '💾 Änderungen speichern';
        btn.classList.remove('btn-warning'); btn.classList.add('btn-primary');
    });

    // Add new feature
    document.getElementById('cc-add')?.addEventListener('click', () => {
        const ov = document.createElement('div'); ov.className = 'modal-overlay';
        ov.innerHTML = `<div class="modal" style="max-width:440px;">
            <div class="modal-header"><h3>Neues Feature</h3><button class="btn btn-ghost" id="nf-close">✕</button></div>
            <div class="modal-body">
                <div class="form-group mb-3"><label class="form-label">Feature-Key *</label><input class="form-input" id="nf-key" placeholder="z.B. avatar_video_30s" style="font-family:monospace;"></div>
                <div class="form-group mb-3"><label class="form-label">Kategorie</label><select class="form-select" id="nf-cat">${Object.entries(COST_CATEGORIES).map(([k,v])=>`<option value="${k}">${v}</option>`).join('')}</select></div>
                <div class="form-group mb-3"><label class="form-label">Beschreibung</label><input class="form-input" id="nf-desc" placeholder="Avatar-Video 30 Sek."></div>
                <div class="form-row"><div class="form-group mb-3"><label class="form-label">Credits *</label><input class="form-input" type="number" id="nf-credits" value="1" min="0"></div>
                <div class="form-group mb-3"><label class="form-label">API-Provider</label><input class="form-input" id="nf-apis" placeholder="heygen,claude"></div></div>
            </div>
            <div class="modal-footer"><button class="btn btn-secondary" id="nf-cancel">Abbrechen</button><button class="btn btn-primary" id="nf-save">Hinzufügen</button></div></div>`;
        document.body.appendChild(ov);
        const close = () => ov.remove();
        document.getElementById('nf-close').addEventListener('click', close);
        document.getElementById('nf-cancel').addEventListener('click', close);
        ov.addEventListener('click', (e) => { if (e.target === ov) close(); });

        document.getElementById('nf-save').addEventListener('click', async () => {
            const key = document.getElementById('nf-key').value.trim();
            const credits = parseInt(document.getElementById('nf-credits').value) || 1;
            if (!key) { Toast.error('Feature-Key erforderlich.'); return; }
            if (costs.find(c => c.feature_key === key)) { Toast.error('Key existiert bereits.'); return; }
            const btn = document.getElementById('nf-save'); btn.disabled = true;
            const res = await API.post('/superadmin/credit-costs', {
                feature_key: key, category: document.getElementById('nf-cat').value,
                credits_required: credits, description: document.getElementById('nf-desc').value.trim(),
                api_providers: document.getElementById('nf-apis').value.trim(), active: true,
            });
            if (res) { Toast.success(`Feature "${key}" hinzugefügt!`); close(); load(); }
            else { btn.disabled = false; }
        });
    });

    // Warn before leaving with unsaved changes
    window.addEventListener('beforeunload', (e) => { if (dirty) { e.preventDefault(); e.returnValue = ''; } });

    load();
}

Router.add('/superadmin/credit-costs', PageSACreditCosts, { auth: true, superadmin: true });
