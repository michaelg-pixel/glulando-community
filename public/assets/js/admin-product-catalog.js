/**
 * admin-product-catalog.js v1.1 — Produktkatalog
 * FIX: createModal statt Modal.open, Auto-Sync bei Seitenaufruf
 */

// ═══ SIDEBAR-LINK ═══
const _pcSI = setInterval(() => {
    const sb = document.querySelector('.sidebar-nav');
    if (!sb) return;
    const isAdmin = typeof State !== 'undefined' && (State.user?.role === 'admin' || State.user?.role === 'superadmin');
    if (!isAdmin || sb.querySelector('a[href="/admin/product-catalog"]')) { clearInterval(_pcSI); return; }
    const ref = sb.querySelector('a[href="/admin/stripe-products"]') || sb.querySelector('a[href="/admin/credits"]') || sb.querySelector('a[href="/admin/gamification"]');
    if (!ref) return;
    const a = document.createElement('a');
    a.href = '/admin/product-catalog'; a.setAttribute('data-link', '');
    a.innerHTML = `<span class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 01-8 0"/></svg></span> Produktkatalog`;
    ref.parentNode.insertBefore(a, ref.nextSibling);
    clearInterval(_pcSI);
}, 500);

const PC_CATS = {
    own_product: { label: 'Eigenes Produkt', icon: '🏷️', color: '#3B82F6' },
    affiliate: { label: 'Affiliate', icon: '🤝', color: '#F59E0B' },
    credit_pack: { label: 'Credit-Paket', icon: '💎', color: '#8B5CF6' },
    course: { label: 'Kurs', icon: '📚', color: '#10B981' },
    coaching: { label: 'Coaching', icon: '🎯', color: '#EC4899' },
    webinar: { label: 'Webinar', icon: '🎥', color: '#EF4444' },
    digital_product: { label: 'Digitales Produkt', icon: '📦', color: '#6366F1' },
};
const PC_SRC = { stripe: '💳 Stripe', digistore24: '🛒 Digistore24', manual: '✏️ Manuell', ai_generated: '🤖 KI' };

// ═══ HAUPTSEITE ═══
async function PageAdminProductCatalog(_, el) {
    Layout.setTitle('Produktkatalog');

    // Auto-Sync: Stripe + Kurse importieren (nur neue)
    await Promise.all([
        API.post('/admin/product-catalog/import', { source: 'stripe' }),
        API.post('/admin/product-catalog/import', { source: 'courses' }),
    ]);

    el.innerHTML = `
    <div class="flex justify-between items-center mb-4" style="flex-wrap:wrap;gap:12px;">
        <h1 class="page-title" style="margin:0">📦 Produktkatalog</h1>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
            <button class="btn btn-secondary btn-sm" id="pc-import-btn">📥 Import</button>
            <button class="btn btn-secondary btn-sm" id="pc-report-btn">📊 Report</button>
            <button class="btn btn-primary" id="pc-add-btn">＋ Produkt</button>
        </div>
    </div>
    <div class="flex gap-2 mb-4 flex-wrap" id="pc-filters">
        <button class="btn btn-ghost btn-sm pc-filter active" data-cat="">Alle</button>
        ${Object.entries(PC_CATS).map(([k,v]) => `<button class="btn btn-ghost btn-sm pc-filter" data-cat="${k}">${v.icon} ${v.label}</button>`).join('')}
    </div>
    <div id="pc-list"><div class="skeleton" style="height:300px"></div></div>`;

    let curFilter = '';

    async function load() {
        const url = '/admin/product-catalog' + (curFilter ? `?category=${curFilter}` : '');
        const data = await API.get(url);
        const area = document.getElementById('pc-list');
        const products = data?.products || [];

        if (!products.length) {
            area.innerHTML = `<div class="empty-state"><div class="icon">📦</div><h3>Keine Produkte</h3>
                <p class="text-muted">Klicke "＋ Produkt" oder "📥 Import".</p></div>`;
            return;
        }

        area.innerHTML = products.map(p => {
            const cat = PC_CATS[p.category] || { label: p.category, icon: '📦', color: '#666' };
            const price = parseFloat(p.price_eur) > 0
                ? `${parseFloat(p.price_eur).toFixed(2).replace('.',',')} €${p.billing_type === 'recurring' ? `/${p.billing_interval === 'month' ? 'Mo' : 'J'}` : ''}`
                : 'Kostenlos';
            const isExpired = p.valid_until && new Date(p.valid_until) < new Date();

            return `<div class="card mb-3" style="border-left:3px solid ${p.active == 1 && !isExpired ? cat.color : '#666'};${p.active != 1 || isExpired ? 'opacity:0.6;' : ''}">
                <div class="card-body">
                    <div class="flex justify-between items-center" style="gap:12px;">
                        <div style="flex:1;min-width:0;">
                            <div class="flex items-center gap-2 mb-1" style="flex-wrap:wrap;">
                                <span style="font-size:18px;">${cat.icon}</span>
                                <span class="font-semibold" style="font-size:15px;">${H.esc(p.name)}</span>
                                <span class="badge badge-neutral" style="font-size:11px;">${price}</span>
                            </div>
                            <div class="flex gap-2 flex-wrap">
                                <span class="badge" style="background:${cat.color}20;color:${cat.color};font-size:11px;">${cat.label}</span>
                                <span class="badge badge-neutral" style="font-size:11px;">${PC_SRC[p.source] || p.source}</span>
                                ${p.points_redeemable == 1 ? `<span class="badge badge-warning" style="font-size:11px;">🏆 ${p.points_cost} Pkt</span>` : ''}
                                ${p.upsell_product_id ? '<span class="badge badge-info" style="font-size:11px;">⬆ Upsell</span>' : ''}
                                ${p.total_conversions > 0 ? `<span class="badge badge-success" style="font-size:11px;">✅ ${p.total_conversions}</span>` : ''}
                            </div>
                        </div>
                        <div class="flex gap-2" style="flex-shrink:0;">
                            <button class="btn btn-secondary btn-sm pc-edit" data-id="${p.id}">✏️</button>
                            <button class="btn btn-ghost btn-sm pc-toggle" data-id="${p.id}" data-active="${p.active}">${p.active == 1 ? '📴' : '📡'}</button>
                            <button class="btn btn-danger btn-sm pc-del" data-id="${p.id}">✕</button>
                        </div>
                    </div>
                </div>
            </div>`;
        }).join('');

        area.querySelectorAll('.pc-edit').forEach(b => b.addEventListener('click', () => pcOpenEditor(b.dataset.id, load)));
        area.querySelectorAll('.pc-toggle').forEach(b => b.addEventListener('click', async () => {
            await API.patch(`/admin/product-catalog/${b.dataset.id}`, { active: b.dataset.active == 1 ? 0 : 1 });
            Toast.success('Status geändert'); load();
        }));
        area.querySelectorAll('.pc-del').forEach(b => b.addEventListener('click', async () => {
            if (!confirm('Produkt löschen?')) return;
            await API.del(`/admin/product-catalog/${b.dataset.id}`); Toast.success('Gelöscht'); load();
        }));
    }

    document.getElementById('pc-filters').addEventListener('click', e => {
        const btn = e.target.closest('.pc-filter'); if (!btn) return;
        document.querySelectorAll('.pc-filter').forEach(b => b.classList.remove('active'));
        btn.classList.add('active'); curFilter = btn.dataset.cat; load();
    });
    document.getElementById('pc-import-btn').addEventListener('click', () => pcOpenImport(load));
    document.getElementById('pc-report-btn').addEventListener('click', pcOpenReport);
    document.getElementById('pc-add-btn').addEventListener('click', () => pcOpenEditor(null, load));
    load();
}

// ═══ EDITOR ═══
async function pcOpenEditor(id, onSave) {
    let product = {};
    if (id) { const d = await API.get(`/admin/product-catalog/${id}`); product = d?.product || {}; }

    const allData = await API.get('/admin/product-catalog');
    const others = (allData?.products || []).filter(p => p.id != id);
    let rewards = [];
    try { const r = await API.get('/admin/gamification/rewards'); rewards = r?.rewards || []; } catch(e) {}

    const v = (f, def = '') => product[f] ?? def;

    const { overlay, close } = createModal(
        `${id ? '✏️ Produkt bearbeiten' : '📦 Neues Produkt'}`, '600px',
        `<div style="max-height:65vh;overflow-y:auto;padding-right:8px;">
            <label class="form-label">Name *</label>
            <input class="form-input mb-3" id="pc-name" value="${H.esc(v('name'))}" placeholder="z.B. Premium Coaching Paket">
            <div class="grid-2 gap-3 mb-3">
                <div><label class="form-label">Kategorie</label>
                    <select class="form-select" id="pc-category">${Object.entries(PC_CATS).map(([k,c]) => `<option value="${k}" ${v('category') === k ? 'selected' : ''}>${c.icon} ${c.label}</option>`).join('')}</select></div>
                <div><label class="form-label">Quelle</label>
                    <select class="form-select" id="pc-source">${Object.entries(PC_SRC).map(([k,l]) => `<option value="${k}" ${v('source') === k ? 'selected' : ''}>${l}</option>`).join('')}</select></div>
            </div>
            <label class="form-label">Beschreibung</label>
            <textarea class="form-input mb-3" id="pc-desc" rows="2">${H.esc(v('description'))}</textarea>
            <div class="grid-3 gap-3 mb-3">
                <div><label class="form-label">Preis €</label><input class="form-input" id="pc-price" type="number" step="0.01" value="${v('price_eur',0)}"></div>
                <div><label class="form-label">Typ</label><select class="form-select" id="pc-billing">
                    <option value="one_time" ${v('billing_type')==='one_time'?'selected':''}>Einmalig</option>
                    <option value="recurring" ${v('billing_type')==='recurring'?'selected':''}>Abo</option>
                    <option value="free" ${v('billing_type')==='free'?'selected':''}>Kostenlos</option></select></div>
                <div><label class="form-label">Intervall</label><select class="form-select" id="pc-interval">
                    <option value="">—</option><option value="month" ${v('billing_interval')==='month'?'selected':''}>Monat</option>
                    <option value="year" ${v('billing_interval')==='year'?'selected':''}>Jahr</option></select></div>
            </div>
            <div class="grid-2 gap-3 mb-3">
                <div><label class="form-label">Kauf-URL</label><input class="form-input" id="pc-url" value="${H.esc(v('purchase_url'))}"></div>
                <div><label class="form-label">Affiliate-Link</label><input class="form-input" id="pc-affiliate" value="${H.esc(v('affiliate_promo_url'))}"></div>
            </div>
            <details class="mb-3"><summary class="form-label" style="cursor:pointer;">🤖 KI-Agent Kontext</summary><div style="padding-top:8px;">
                <label class="form-label">Zielgruppe</label><input class="form-input mb-2" id="pc-audience" value="${H.esc(v('target_audience'))}">
                <label class="form-label">Pain Points</label><textarea class="form-input mb-2" id="pc-pain" rows="2">${H.esc(v('pain_points'))}</textarea>
                <label class="form-label">Benefits</label><textarea class="form-input mb-2" id="pc-benefits" rows="2">${H.esc(v('benefits'))}</textarea>
                <label class="form-label">Empfehlungs-Hinweis</label><textarea class="form-input mb-2" id="pc-hint" rows="2">${H.esc(v('ai_pitch_hint'))}</textarea>
                <label class="form-label">Priorität (1-10)</label><input class="form-input" id="pc-priority" type="number" min="1" max="10" value="${v('priority',5)}">
            </div></details>
            <details class="mb-3"><summary class="form-label" style="cursor:pointer;">🏆 Gamification</summary><div style="padding-top:8px;">
                <label class="flex items-center gap-2 mb-2"><input type="checkbox" id="pc-redeemable" ${v('points_redeemable')==1?'checked':''}> Mit Punkten einlösbar</label>
                <label class="form-label">Punktekosten</label><input class="form-input mb-2" id="pc-points" type="number" value="${v('points_cost','')}">
                <label class="form-label">Reward</label><select class="form-select" id="pc-reward">
                    <option value="">—</option>${rewards.map(r => `<option value="${r.id}" ${v('ref_reward_id')==r.id?'selected':''}>${H.esc(r.title)}</option>`).join('')}</select>
            </div></details>
            <details class="mb-3"><summary class="form-label" style="cursor:pointer;">⬆ Upsell & Saisonal</summary><div style="padding-top:8px;">
                <label class="form-label">Upsell-Produkt</label><select class="form-select mb-2" id="pc-upsell">
                    <option value="">—</option>${others.map(p => `<option value="${p.id}" ${v('upsell_product_id')==p.id?'selected':''}>${H.esc(p.name)}</option>`).join('')}</select>
                <div class="grid-2 gap-3">
                    <div><label class="form-label">Gültig ab</label><input class="form-input" id="pc-from" type="datetime-local" value="${v('valid_from','').replace(' ','T').slice(0,16)}"></div>
                    <div><label class="form-label">Gültig bis</label><input class="form-input" id="pc-until" type="datetime-local" value="${v('valid_until','').replace(' ','T').slice(0,16)}"></div>
                </div>
            </div></details>
        </div>
        <div class="flex justify-end gap-2 mt-4 pt-3" style="border-top:1px solid var(--border);">
            <button class="btn btn-ghost pc-cancel-btn">Abbrechen</button>
            <button class="btn btn-primary" id="pc-save-btn">💾 ${id ? 'Speichern' : 'Erstellen'}</button>
        </div>`
    );

    overlay.querySelector('.pc-cancel-btn').addEventListener('click', close);
    overlay.querySelector('#pc-save-btn').addEventListener('click', async () => {
        const name = document.getElementById('pc-name').value.trim();
        if (!name) { Toast.error('Name ist erforderlich'); return; }
        const payload = {
            name, category: document.getElementById('pc-category').value,
            source: document.getElementById('pc-source').value,
            description: document.getElementById('pc-desc').value.trim(),
            price_eur: parseFloat(document.getElementById('pc-price').value) || 0,
            billing_type: document.getElementById('pc-billing').value,
            billing_interval: document.getElementById('pc-interval').value || null,
            purchase_url: document.getElementById('pc-url').value.trim() || null,
            affiliate_promo_url: document.getElementById('pc-affiliate').value.trim() || null,
            target_audience: document.getElementById('pc-audience').value.trim() || null,
            pain_points: document.getElementById('pc-pain').value.trim() || null,
            benefits: document.getElementById('pc-benefits').value.trim() || null,
            ai_pitch_hint: document.getElementById('pc-hint').value.trim() || null,
            priority: parseInt(document.getElementById('pc-priority').value) || 5,
            points_redeemable: document.getElementById('pc-redeemable').checked ? 1 : 0,
            points_cost: parseInt(document.getElementById('pc-points').value) || null,
            ref_reward_id: document.getElementById('pc-reward').value || null,
            upsell_product_id: document.getElementById('pc-upsell').value || null,
            valid_from: document.getElementById('pc-from').value ? document.getElementById('pc-from').value.replace('T',' ')+':00' : null,
            valid_until: document.getElementById('pc-until').value ? document.getElementById('pc-until').value.replace('T',' ')+':00' : null,
        };
        const btn = document.getElementById('pc-save-btn');
        btn.disabled = true; btn.textContent = '⏳...';
        if (id) await API.patch(`/admin/product-catalog/${id}`, payload);
        else await API.post('/admin/product-catalog', payload);
        Toast.success(id ? 'Aktualisiert!' : 'Erstellt!');
        close(); if (onSave) onSave();
    });
}

// ═══ IMPORT ═══
function pcOpenImport(onDone) {
    const { overlay, close } = createModal('📥 Produkte importieren', '400px',
        `<p class="text-sm text-muted mb-3">Importiere bestehende Produkte in den Katalog.</p>
        <div style="display:flex;flex-direction:column;gap:8px;">
            <button class="btn btn-secondary imp-btn" data-src="stripe">💳 Stripe-Produkte</button>
            <button class="btn btn-secondary imp-btn" data-src="digistore24">🛒 Digistore24</button>
            <button class="btn btn-secondary imp-btn" data-src="courses">📚 Kurse</button>
        </div>`);
    overlay.querySelectorAll('.imp-btn').forEach(b => b.addEventListener('click', async () => {
        b.disabled = true; b.textContent = '⏳...';
        const res = await API.post('/admin/product-catalog/import', { source: b.dataset.src });
        Toast.success(`${res?.imported || 0} importiert`);
        close(); if (onDone) onDone();
    }));
}

// ═══ REPORT ═══
async function pcOpenReport() {
    const data = await API.get('/admin/product-catalog/conversions?days=30');
    const rows = data?.report || [];
    createModal('📊 Conversion Report (30 Tage)', '700px',
        rows.length ? `<div style="max-height:60vh;overflow-y:auto;"><table style="width:100%;font-size:13px;">
            <thead><tr><th style="text-align:left;">Produkt</th><th>Empf.</th><th>Klicks</th><th>Sales</th><th>CTR</th><th>Conv.</th><th style="text-align:right;">Umsatz</th></tr></thead>
            <tbody>${rows.map(r => `<tr><td>${H.esc(r.name)}</td><td style="text-align:center;">${r.recommendations}</td>
                <td style="text-align:center;">${r.clicks}</td><td style="text-align:center;color:var(--success);font-weight:600;">${r.conversions}</td>
                <td style="text-align:center;">${r.click_rate||0}%</td><td style="text-align:center;">${r.conv_rate||0}%</td>
                <td style="text-align:right;font-weight:600;">${parseFloat(r.revenue||0).toFixed(2)} €</td></tr>`).join('')}</tbody></table></div>`
            : '<p class="text-muted" style="text-align:center;padding:32px;">Noch keine Daten</p>');
}

Router.add('/admin/product-catalog', PageAdminProductCatalog, { auth: true, admin: true });
