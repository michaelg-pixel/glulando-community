/**
 * glulando — SuperAdmin Features v1.1 (12.05.2026)
 *
 * v1.1: + DS24 Thank-You-URL pro Feature mit Copy-Button + Vorschau-Link
 * v1.0: Initial — Verwaltung des platform_features-Katalogs
 *
 * Route: /superadmin/features
 * Mobile-optimiert. Backend: PlatformFeatureController + FeatureThankYouController.
 */

Router.add('/superadmin/features', async function PageSAFeatures(_, el) {
    if (typeof Layout !== 'undefined') Layout.setTitle('Angebote / Features');

    const CATEGORIES = {
        basis: '🧱 Basis', builder: '🏗️ Builder', sales: '💰 Sales',
        coaching: '🎯 Coaching', ai_automation: '🤖 KI-Automation',
        knowledge: '📚 Knowledge', engagement: '🔥 Engagement', scaling: '🚀 Scaling',
    };

    const THANKS_BASE = 'https://glulando.de/danke/feature/';

    let currentFilter = 'all';
    let cache = [];

    el.innerHTML = '<div class="skeleton" style="height:420px"></div>';

    async function load() {
        el.innerHTML = '<div class="skeleton" style="height:420px"></div>';
        const res = await API.get('/superadmin/features/catalog');
        cache = res?.features || [];
        render();
    }

    function thanksUrl(featureKey) {
        return THANKS_BASE + encodeURIComponent(featureKey);
    }

    async function copyText(text, btn) {
        try {
            await navigator.clipboard.writeText(text);
            const old = btn.innerHTML;
            btn.innerHTML = '✓ Kopiert';
            btn.disabled = true;
            setTimeout(() => { btn.innerHTML = old; btn.disabled = false; }, 1500);
            if (typeof Toast !== 'undefined') Toast.success('In Zwischenablage kopiert');
        } catch (e) {
            if (typeof Toast !== 'undefined') Toast.error('Kopieren fehlgeschlagen');
        }
    }

    function render() {
        const filtered = currentFilter === 'all' ? cache : cache.filter(f => f.category === currentFilter);
        const totalRev = cache.reduce((s, f) => s + (parseFloat(f.revenue_eur) || 0), 0);
        const totalPaid = cache.reduce((s, f) => s + (parseInt(f.purchases_paid) || 0), 0);

        el.innerHTML = `
        <div style="max-width:1100px;margin:0 auto;padding:0 12px">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:12px">
                <div>
                    <h1 class="page-title" style="margin:0">⚙️ Angebote / Features</h1>
                    <p class="text-sm text-muted" style="margin:4px 0 0">
                        ${cache.length} Features · ${totalPaid} Kaeufe · ${fmtEur(totalRev)} Umsatz
                    </p>
                </div>
            </div>
            <div id="f-filter" style="display:flex;gap:6px;overflow-x:auto;padding-bottom:8px;margin-bottom:12px;-webkit-overflow-scrolling:touch">
                ${renderChip('all', `Alle (${cache.length})`)}
                ${Object.entries(CATEGORIES).map(([k, lbl]) => {
                    const n = cache.filter(f => f.category === k).length;
                    return n > 0 ? renderChip(k, `${lbl} (${n})`) : '';
                }).join('')}
            </div>
            <div id="f-grid" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:10px">
                ${filtered.length === 0
                    ? '<div class="card"><div class="card-body" style="text-align:center;padding:32px">Keine Features in dieser Kategorie.</div></div>'
                    : filtered.map(renderCard).join('')}
            </div>
        </div>`;

        document.querySelectorAll('.f-chip').forEach(c => c.onclick = () => { currentFilter = c.dataset.k; render(); });
        document.querySelectorAll('.f-edit').forEach(b => b.onclick = e => {
            const f = cache.find(x => x.id === parseInt(e.currentTarget.dataset.id));
            if (f) openEditModal(f);
        });
        document.querySelectorAll('.f-copy-url').forEach(b => b.onclick = e => {
            e.stopPropagation();
            copyText(thanksUrl(e.currentTarget.dataset.key), e.currentTarget);
        });
    }

    function renderChip(k, label) {
        const active = currentFilter === k;
        return `<button class="f-chip" data-k="${k}" style="white-space:nowrap;padding:6px 12px;border-radius:16px;font-size:13px;cursor:pointer;border:1px solid var(--border);background:${active ? 'var(--primary)' : 'var(--bg-secondary)'};color:${active ? '#fff' : 'var(--text)'}">${label}</button>`;
    }

    function renderCard(f) {
        const priceTxt = f.price_eur != null && parseFloat(f.price_eur) > 0
            ? `<strong>${fmtEur(f.price_eur)}</strong>` : '<span class="text-muted">kein Preis</span>';
        const ds24 = f.digistore_product_id
            ? `<span style="font-family:monospace;font-size:11px">DS24: ${H.esc(f.digistore_product_id)}</span>`
            : '<span class="text-muted" style="font-size:11px">keine DS24-ID</span>';
        const avail = f.available_from ? new Date(f.available_from).toLocaleDateString('de-DE') : '—';
        const catBadge = CATEGORIES[f.category] || f.category;
        const coreBadge = f.is_core ? '<span style="background:#10b981;color:#fff;padding:1px 6px;border-radius:8px;font-size:10px">CORE</span>' : '';
        const metaBadge = f.is_meta ? '<span style="background:#f59e0b;color:#fff;padding:1px 6px;border-radius:8px;font-size:10px">META</span>' : '';
        const purchases = parseInt(f.purchases_paid) || 0;

        return `<div class="card" style="overflow:hidden">
            <div class="card-body" style="padding:12px">
                <div style="display:flex;justify-content:space-between;gap:8px;margin-bottom:6px">
                    <div style="font-size:14px;font-weight:600;line-height:1.3">${f.icon || ''} ${H.esc(f.label)}</div>
                    <div style="display:flex;gap:4px;align-items:flex-start">${coreBadge}${metaBadge}</div>
                </div>
                <div style="font-size:11px;color:var(--text-muted);margin-bottom:8px">
                    <code style="background:var(--bg-secondary);padding:1px 5px;border-radius:4px">${H.esc(f.feature_key)}</code> · ${catBadge}
                </div>
                <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:8px;font-size:13px">
                    <div>${priceTxt}</div><div>${ds24}</div>
                </div>
                <div style="font-size:11px;color:var(--text-muted);margin-bottom:10px;display:flex;justify-content:space-between">
                    <span>📅 ab ${avail}</span><span>${purchases} Kaeufe · ${fmtEur(f.revenue_eur || 0)}</span>
                </div>
                <div style="display:flex;gap:4px">
                    <button class="btn btn-primary f-edit" data-id="${f.id}" style="flex:1;padding:8px;font-size:13px">✏️ Bearbeiten</button>
                    <button class="btn btn-ghost f-copy-url" data-key="${H.esc(f.feature_key)}" style="padding:8px 10px;font-size:13px" title="DS24 Thank-You-URL kopieren">📋</button>
                </div>
            </div>
        </div>`;
    }

    function openEditModal(f) {
        const availIso = f.available_from ? new Date(f.available_from).toISOString().slice(0, 10) : '';
        const ty = thanksUrl(f.feature_key);
        const m = makeModal(`
            <h3 style="margin:0 0 4px">${f.icon || ''} ${H.esc(f.label)}</h3>
            <p class="text-xs text-muted" style="margin:0 0 14px">
                <code style="background:var(--bg-secondary);padding:1px 5px;border-radius:4px">${H.esc(f.feature_key)}</code>
            </p>

            <div style="background:#eef2ff;border:1px solid #c7d2fe;border-radius:8px;padding:10px 12px;margin:0 0 16px">
                <div style="font-size:11px;color:#4338ca;font-weight:700;text-transform:uppercase;letter-spacing:.4px;margin-bottom:6px">
                    📦 DS24 Thank-You-URL (in Digistore24-Produkt eintragen)
                </div>
                <div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap">
                    <input class="form-input" id="fe-ty-url" value="${H.esc(ty)}" readonly style="flex:1;min-width:200px;font-family:monospace;font-size:12px;padding:6px 8px;background:#fff">
                    <button type="button" class="btn btn-ghost" id="fe-ty-copy" style="padding:6px 10px;font-size:12px;background:#fff" title="URL kopieren">📋 Kopieren</button>
                    <a href="${H.esc(ty)}" target="_blank" rel="noopener" class="btn btn-ghost" style="padding:6px 10px;font-size:12px;background:#fff" title="Vorschau in neuem Tab">👁️ Vorschau</a>
                </div>
            </div>

            <div class="form-group"><label class="form-label">Label *</label>
                <input class="form-input" id="fe-label" value="${H.esc(f.label || '')}" maxlength="100"></div>

            <div style="display:grid;grid-template-columns:80px 1fr;gap:10px">
                <div class="form-group"><label class="form-label">Icon</label>
                    <input class="form-input" id="fe-icon" value="${H.esc(f.icon || '')}" maxlength="20" style="text-align:center;font-size:20px"></div>
                <div class="form-group"><label class="form-label">Kategorie</label>
                    <select class="form-input" id="fe-category">
                        ${Object.entries(CATEGORIES).map(([k, v]) => `<option value="${k}" ${f.category === k ? 'selected' : ''}>${v}</option>`).join('')}
                    </select></div>
            </div>

            <div class="form-group"><label class="form-label">Beschreibung</label>
                <textarea class="form-textarea" id="fe-desc" rows="2" maxlength="500">${H.esc(f.description || '')}</textarea></div>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
                <div class="form-group"><label class="form-label">Preis (€)</label>
                    <input class="form-input" type="number" step="0.01" min="0" id="fe-price" value="${f.price_eur ?? ''}" placeholder="z.B. 777.00"></div>
                <div class="form-group"><label class="form-label">DS24-Produkt-ID</label>
                    <input class="form-input" id="fe-ds24" value="${H.esc(f.digistore_product_id || '')}" placeholder="z.B. 75457"></div>
            </div>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
                <div class="form-group"><label class="form-label">Upgrade-Preis (€)</label>
                    <input class="form-input" type="number" step="0.01" min="0" id="fe-price-u" value="${f.price_eur_upgrade ?? ''}" placeholder="optional"></div>
                <div class="form-group"><label class="form-label">DS24-Upgrade-ID</label>
                    <input class="form-input" id="fe-ds24-u" value="${H.esc(f.digistore_product_id_upgrade || '')}" placeholder="optional"></div>
            </div>

            <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
                <div class="form-group"><label class="form-label">Verfuegbar ab</label>
                    <input class="form-input" type="date" id="fe-avail" value="${availIso}"></div>
                <div class="form-group"><label class="form-label">Sortierung</label>
                    <input class="form-input" type="number" id="fe-sort" value="${f.sort_order || 0}"></div>
            </div>

            <div style="display:flex;gap:14px;margin:8px 0 16px">
                <label style="display:flex;align-items:center;gap:6px;font-size:13px;cursor:pointer">
                    <input type="checkbox" id="fe-core" ${f.is_core ? 'checked' : ''}> Core</label>
                <label style="display:flex;align-items:center;gap:6px;font-size:13px;cursor:pointer">
                    <input type="checkbox" id="fe-meta" ${f.is_meta ? 'checked' : ''}> Meta</label>
            </div>

            <div style="display:flex;gap:8px;flex-wrap:wrap">
                <button class="btn btn-primary" id="fe-save" style="flex:1;min-width:140px">💾 Speichern</button>
                <button class="btn btn-ghost" id="fe-cancel" style="flex:1;min-width:100px">Abbrechen</button>
            </div>
        `);

        document.getElementById('fe-ty-copy').onclick = e => copyText(ty, e.currentTarget);
        document.getElementById('fe-ty-url').onclick = e => e.currentTarget.select();
        document.getElementById('fe-cancel').onclick = () => m.remove();
        document.getElementById('fe-save').onclick = async () => {
            const payload = {
                id: f.id,
                label: document.getElementById('fe-label').value.trim(),
                icon: document.getElementById('fe-icon').value.trim(),
                category: document.getElementById('fe-category').value,
                description: document.getElementById('fe-desc').value.trim(),
                price_eur: document.getElementById('fe-price').value || null,
                digistore_product_id: document.getElementById('fe-ds24').value.trim(),
                price_eur_upgrade: document.getElementById('fe-price-u').value || null,
                digistore_product_id_upgrade: document.getElementById('fe-ds24-u').value.trim(),
                available_from: document.getElementById('fe-avail').value || null,
                sort_order: parseInt(document.getElementById('fe-sort').value) || 0,
                is_core: document.getElementById('fe-core').checked ? 1 : 0,
                is_meta: document.getElementById('fe-meta').checked ? 1 : 0,
            };
            if (!payload.label) { Toast.error('Label erforderlich'); return; }
            const btn = document.getElementById('fe-save');
            btn.disabled = true; btn.textContent = '⏳ Speichern...';
            const res = await API.patch('/superadmin/features/catalog', payload);
            if (res) { Toast.success('Aktualisiert'); m.remove(); load(); }
            else { btn.disabled = false; btn.textContent = '💾 Speichern'; }
        };
    }

    function makeModal(html) {
        const m = document.createElement('div');
        m.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;display:flex;align-items:flex-start;justify-content:center;padding:12px;overflow-y:auto';
        m.innerHTML = `<div style="background:var(--bg);border-radius:12px;max-width:600px;width:100%;margin:20px 0;padding:18px">${html}</div>`;
        document.body.appendChild(m);
        m.onclick = e => { if (e.target === m) m.remove(); };
        return m;
    }

    function fmtEur(n) {
        const v = parseFloat(n) || 0;
        return v.toLocaleString('de-DE', { style: 'currency', currency: 'EUR', maximumFractionDigits: 2 });
    }

    load();
}, { auth: true, superadmin: true });
