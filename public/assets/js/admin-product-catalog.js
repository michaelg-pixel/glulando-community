/**
 * admin-product-catalog.js — Produktkatalog v1.0
 * Unified Product Catalog: Eigene, Affiliate, KI-Kurse, Punkte-Einlösung
 */

// ═══ SIDEBAR-LINK EINFÜGEN ═══
const _pcatSidebarInterval = setInterval(() => {
    const sidebar = document.querySelector('.sidebar-nav');
    if (!sidebar) return;
    const isAdmin = typeof State !== 'undefined' && (State.user?.role === 'admin' || State.user?.role === 'superadmin');
    if (!isAdmin) return;
    if (sidebar.querySelector('a[href="/admin/product-catalog"]')) { clearInterval(_pcatSidebarInterval); return; }
    const ref = sidebar.querySelector('a[href="/admin/stripe-products"]') || sidebar.querySelector('a[href="/admin/credits"]') || sidebar.querySelector('a[href="/admin/gamification"]');
    if (!ref) return;
    const a = document.createElement('a');
    a.href = '/admin/product-catalog'; a.setAttribute('data-link', '');
    a.innerHTML = `<span class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 01-8 0"/></svg></span> Produktkatalog`;
    ref.parentNode.insertBefore(a, ref.nextSibling);
    clearInterval(_pcatSidebarInterval);
}, 500);

// ═══ KATEGORIE-LABELS & ICONS ═══
const PC_CATS = {
    own_product: { label: 'Eigenes Produkt', icon: '🏷️', color: '#3B82F6' },
    affiliate: { label: 'Affiliate', icon: '🤝', color: '#F59E0B' },
    credit_pack: { label: 'Credit-Paket', icon: '💎', color: '#8B5CF6' },
    course: { label: 'Kurs', icon: '📚', color: '#10B981' },
    coaching: { label: 'Coaching', icon: '🎯', color: '#EC4899' },
    webinar: { label: 'Webinar', icon: '🎥', color: '#EF4444' },
    digital_product: { label: 'Digitales Produkt', icon: '📦', color: '#6366F1' },
};
const PC_SOURCES = { stripe: '💳 Stripe', digistore24: '🛒 Digistore24', manual: '✏️ Manuell', ai_generated: '🤖 KI-generiert' };

// ═══ HAUPTSEITE ═══
async function PageAdminProductCatalog(_, el) {
    Layout.setTitle('Produktkatalog');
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

    let currentFilter = '';

    async function load() {
        const url = '/admin/product-catalog' + (currentFilter ? `?category=${currentFilter}` : '');
        const data = await API.get(url);
        const area = document.getElementById('pc-list');
        const products = data?.products || [];

        if (!products.length) {
            area.innerHTML = `<div class="empty-state"><div class="icon">📦</div><h3>Keine Produkte</h3>
                <p class="text-muted">Importiere bestehende Stripe/Digistore-Produkte oder erstelle neue.</p></div>`;
            return;
        }

        area.innerHTML = products.map(p => {
            const cat = PC_CATS[p.category] || { label: p.category, icon: '📦', color: '#666' };
            const price = parseFloat(p.price_eur) > 0
                ? `${parseFloat(p.price_eur).toFixed(2).replace('.', ',')} €${p.billing_type === 'recurring' ? `/${p.billing_interval === 'month' ? 'Mo' : p.billing_interval === 'year' ? 'Jahr' : 'Wo'}` : ''}`
                : 'Kostenlos';
            const src = PC_SOURCES[p.source] || p.source;
            const now = new Date();
            const validFrom = p.valid_from ? new Date(p.valid_from) : null;
            const validUntil = p.valid_until ? new Date(p.valid_until) : null;
            const isSeasonal = validFrom || validUntil;
            const isExpired = validUntil && validUntil < now;

            return `<div class="card mb-3" style="border-left:3px solid ${p.active == 1 && !isExpired ? cat.color : '#666'};${p.active != 1 || isExpired ? 'opacity:0.6;' : ''}">
                <div class="card-body">
                    <div class="flex justify-between items-center" style="gap:12px;">
                        <div style="flex:1;min-width:0;">
                            <div class="flex items-center gap-2 mb-2" style="flex-wrap:wrap;">
                                <span style="font-size:20px;">${cat.icon}</span>
                                <span class="font-semibold" style="font-size:15px;">${H.esc(p.name)}</span>
                                <span class="badge badge-neutral" style="font-size:11px;">${price}</span>
                            </div>
                            <div class="flex gap-2 flex-wrap" style="margin-top:4px;">
                                <span class="badge" style="background:${cat.color}20;color:${cat.color};font-size:11px;">${cat.label}</span>
                                <span class="badge badge-neutral" style="font-size:11px;">${src}</span>
                                ${p.points_redeemable == 1 ? `<span class="badge badge-warning" style="font-size:11px;">🏆 ${p.points_cost} Pkt</span>` : ''}
                                ${p.upsell_product_id ? '<span class="badge badge-info" style="font-size:11px;">⬆ Upsell</span>' : ''}
                                ${isSeasonal ? `<span class="badge ${isExpired ? 'badge-danger' : 'badge-success'}" style="font-size:11px;">📅 ${isExpired ? 'Abgelaufen' : 'Saisonal'}</span>` : ''}
                                ${p.total_conversions > 0 ? `<span class="badge badge-success" style="font-size:11px;">✅ ${p.total_conversions} Sales</span>` : ''}
                            </div>
                            ${p.description ? `<div class="text-sm text-muted mt-1" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:400px;">${H.esc(p.description)}</div>` : ''}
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

        area.querySelectorAll('.pc-edit').forEach(b => b.addEventListener('click', () => openProductEditor(b.dataset.id, load)));
        area.querySelectorAll('.pc-toggle').forEach(b => b.addEventListener('click', async () => {
            await API.patch(`/admin/product-catalog/${b.dataset.id}`, { active: b.dataset.active == 1 ? 0 : 1 });
            Toast.success('Status geändert'); load();
        }));
        area.querySelectorAll('.pc-del').forEach(b => b.addEventListener('click', async () => {
            if (!confirm('Produkt löschen?')) return;
            await API.del(`/admin/product-catalog/${b.dataset.id}`); Toast.success('Gelöscht'); load();
        }));
    }

    // Filter
    document.getElementById('pc-filters').addEventListener('click', e => {
        const btn = e.target.closest('.pc-filter');
        if (!btn) return;
        document.querySelectorAll('.pc-filter').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
        currentFilter = btn.dataset.cat;
        load();
    });

    // Import
    document.getElementById('pc-import-btn').addEventListener('click', () => openImportModal(load));
    // Report
    document.getElementById('pc-report-btn').addEventListener('click', () => openConversionReport());
    // Neues Produkt
    document.getElementById('pc-add-btn').addEventListener('click', () => openProductEditor(null, load));

    load();
}

// ═══ PRODUKT-EDITOR MODAL ═══
async function openProductEditor(id, onSave) {
    let product = {};
    if (id) {
        const data = await API.get(`/admin/product-catalog/${id}`);
        product = data?.product || {};
    }

    // Produkte für Upsell-Dropdown laden
    const allData = await API.get('/admin/product-catalog');
    const allProducts = (allData?.products || []).filter(p => p.id != id);

    // Gamification-Rewards für Verknüpfung laden
    let rewards = [];
    try { const rData = await API.get('/admin/gamification/rewards'); rewards = rData?.rewards || []; } catch(e) {}

    const v = (f, def = '') => product[f] ?? def;

    Modal.open(`${id ? '✏️ Produkt bearbeiten' : '📦 Neues Produkt'}`, `
    <div style="max-height:70vh;overflow-y:auto;padding-right:8px;">
        <label class="form-label">Name *</label>
        <input class="form-input mb-3" id="pc-name" value="${H.esc(v('name'))}" placeholder="z.B. Premium Coaching Paket">

        <div class="grid-2 gap-3 mb-3">
            <div><label class="form-label">Kategorie</label>
                <select class="form-select" id="pc-category">
                    ${Object.entries(PC_CATS).map(([k,c]) => `<option value="${k}" ${v('category') === k ? 'selected' : ''}>${c.icon} ${c.label}</option>`).join('')}
                </select></div>
            <div><label class="form-label">Quelle</label>
                <select class="form-select" id="pc-source">
                    ${Object.entries(PC_SOURCES).map(([k,l]) => `<option value="${k}" ${v('source') === k ? 'selected' : ''}>${l}</option>`).join('')}
                </select></div>
        </div>

        <label class="form-label">Beschreibung</label>
        <textarea class="form-input mb-3" id="pc-desc" rows="2" placeholder="Kurze Beschreibung...">${H.esc(v('description'))}</textarea>

        <div class="grid-3 gap-3 mb-3">
            <div><label class="form-label">Preis (EUR)</label>
                <input class="form-input" id="pc-price" type="number" step="0.01" value="${v('price_eur', 0)}"></div>
            <div><label class="form-label">Abrechnungstyp</label>
                <select class="form-select" id="pc-billing">
                    <option value="one_time" ${v('billing_type') === 'one_time' ? 'selected' : ''}>Einmalig</option>
                    <option value="recurring" ${v('billing_type') === 'recurring' ? 'selected' : ''}>Abo</option>
                    <option value="free" ${v('billing_type') === 'free' ? 'selected' : ''}>Kostenlos</option>
                </select></div>
            <div><label class="form-label">Intervall</label>
                <select class="form-select" id="pc-interval">
                    <option value="">—</option>
                    <option value="month" ${v('billing_interval') === 'month' ? 'selected' : ''}>Monat</option>
                    <option value="year" ${v('billing_interval') === 'year' ? 'selected' : ''}>Jahr</option>
                    <option value="week" ${v('billing_interval') === 'week' ? 'selected' : ''}>Woche</option>
                </select></div>
        </div>

        <div class="grid-2 gap-3 mb-3">
            <div><label class="form-label">Kauf-URL / Checkout</label>
                <input class="form-input" id="pc-url" value="${H.esc(v('purchase_url'))}" placeholder="https://..."></div>
            <div><label class="form-label">Affiliate Promo-Link</label>
                <input class="form-input" id="pc-affiliate" value="${H.esc(v('affiliate_promo_url'))}" placeholder="https://..."></div>
        </div>

        <details class="mb-3"><summary class="form-label" style="cursor:pointer;">🤖 KI-Agent Kontext</summary>
            <div style="padding-top:8px;">
                <label class="form-label">Zielgruppe</label>
                <input class="form-input mb-2" id="pc-audience" value="${H.esc(v('target_audience'))}" placeholder="z.B. Anfänger im Fitness-Bereich">
                <label class="form-label">Schmerzpunkte (Pain Points)</label>
                <textarea class="form-input mb-2" id="pc-pain" rows="2" placeholder="z.B. Keine Motivation, kein Plan...">${H.esc(v('pain_points'))}</textarea>
                <label class="form-label">Nutzen / Benefits</label>
                <textarea class="form-input mb-2" id="pc-benefits" rows="2" placeholder="z.B. 90-Tage-Plan, persönliche Betreuung...">${H.esc(v('benefits'))}</textarea>
                <label class="form-label">Empfehlungs-Hinweis (wann soll Agent empfehlen?)</label>
                <textarea class="form-input mb-2" id="pc-hint" rows="2" placeholder="z.B. Empfehle wenn User frustriert ist oder nach Plan fragt">${H.esc(v('ai_pitch_hint'))}</textarea>
                <label class="form-label">Priorität (1=niedrig, 10=hoch)</label>
                <input class="form-input" id="pc-priority" type="number" min="1" max="10" value="${v('priority', 5)}">
            </div>
        </details>

        <details class="mb-3"><summary class="form-label" style="cursor:pointer;">🏆 Gamification & Punkte</summary>
            <div style="padding-top:8px;">
                <label class="flex items-center gap-2 mb-2">
                    <input type="checkbox" id="pc-redeemable" ${v('points_redeemable') == 1 ? 'checked' : ''}>
                    <span>Mit Punkten einlösbar</span>
                </label>
                <label class="form-label">Punktekosten</label>
                <input class="form-input mb-2" id="pc-points-cost" type="number" value="${v('points_cost', '')}">
                <label class="form-label">Verknüpfter Reward</label>
                <select class="form-select" id="pc-reward">
                    <option value="">— Kein Reward —</option>
                    ${rewards.map(r => `<option value="${r.id}" ${v('ref_reward_id') == r.id ? 'selected' : ''}>${H.esc(r.title)} (${r.points_cost} Pkt)</option>`).join('')}
                </select>
            </div>
        </details>

        <details class="mb-3"><summary class="form-label" style="cursor:pointer;">⬆ Upsell & Saisonal</summary>
            <div style="padding-top:8px;">
                <label class="form-label">Upsell → nach Kauf empfehlen:</label>
                <select class="form-select mb-2" id="pc-upsell">
                    <option value="">— Kein Upsell —</option>
                    ${allProducts.map(p => `<option value="${p.id}" ${v('upsell_product_id') == p.id ? 'selected' : ''}>${H.esc(p.name)} (${parseFloat(p.price_eur).toFixed(2)}€)</option>`).join('')}
                </select>
                <div class="grid-2 gap-3">
                    <div><label class="form-label">Gültig ab</label>
                        <input class="form-input" id="pc-from" type="datetime-local" value="${v('valid_from', '').replace(' ', 'T').slice(0,16)}"></div>
                    <div><label class="form-label">Gültig bis</label>
                        <input class="form-input" id="pc-until" type="datetime-local" value="${v('valid_until', '').replace(' ', 'T').slice(0,16)}"></div>
                </div>
            </div>
        </details>
    </div>`, async () => {
        const name = document.getElementById('pc-name').value.trim();
        if (!name) { Toast.error('Name ist erforderlich'); return; }

        const payload = {
            name,
            category: document.getElementById('pc-category').value,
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
            points_cost: parseInt(document.getElementById('pc-points-cost').value) || null,
            ref_reward_id: document.getElementById('pc-reward').value || null,
            upsell_product_id: document.getElementById('pc-upsell').value || null,
            valid_from: document.getElementById('pc-from').value ? document.getElementById('pc-from').value.replace('T', ' ') + ':00' : null,
            valid_until: document.getElementById('pc-until').value ? document.getElementById('pc-until').value.replace('T', ' ') + ':00' : null,
        };

        if (id) await API.patch(`/admin/product-catalog/${id}`, payload);
        else await API.post('/admin/product-catalog', payload);
        Toast.success(id ? 'Aktualisiert!' : 'Erstellt!');
        Modal.close();
        if (onSave) onSave();
    });
}

// ═══ IMPORT MODAL ═══
function openImportModal(onDone) {
    Modal.open('📥 Produkte importieren', `
        <p class="text-sm text-muted mb-3">Importiere bestehende Produkte automatisch in den Katalog.</p>
        <div style="display:flex;flex-direction:column;gap:8px;">
            <button class="btn btn-secondary" id="imp-stripe">💳 Stripe-Produkte importieren</button>
            <button class="btn btn-secondary" id="imp-digi">🛒 Digistore24-Produkte importieren</button>
            <button class="btn btn-secondary" id="imp-courses">📚 KI-Kurse importieren</button>
        </div>
    `, null);

    const doImport = async (source) => {
        const res = await API.post('/admin/product-catalog/import', { source });
        Toast.success(`${res?.imported || 0} Produkte importiert`);
        Modal.close(); if (onDone) onDone();
    };
    setTimeout(() => {
        document.getElementById('imp-stripe')?.addEventListener('click', () => doImport('stripe'));
        document.getElementById('imp-digi')?.addEventListener('click', () => doImport('digistore24'));
        document.getElementById('imp-courses')?.addEventListener('click', () => doImport('courses'));
    }, 100);
}

// ═══ CONVERSION REPORT ═══
async function openConversionReport() {
    const data = await API.get('/admin/product-catalog/conversions?days=30');
    const rows = data?.report || [];
    Modal.open('📊 Conversion Report (30 Tage)', `
        <div style="max-height:60vh;overflow-y:auto;">
        ${rows.length ? `<table style="width:100%;"><thead><tr>
            <th style="text-align:left;">Produkt</th><th>Empf.</th><th>Klicks</th><th>Sales</th><th>CTR</th><th>Conv.</th><th>Umsatz</th>
        </tr></thead><tbody>${rows.map(r => `<tr>
            <td><div class="font-semibold text-sm">${H.esc(r.name)}</div><div class="text-xs text-muted">${(PC_CATS[r.category]||{}).label || r.category}</div></td>
            <td style="text-align:center;">${r.recommendations}</td>
            <td style="text-align:center;">${r.clicks}</td>
            <td style="text-align:center;font-weight:600;color:var(--success);">${r.conversions}</td>
            <td style="text-align:center;">${r.click_rate || 0}%</td>
            <td style="text-align:center;">${r.conv_rate || 0}%</td>
            <td style="text-align:right;font-weight:600;">${parseFloat(r.revenue || 0).toFixed(2)} €</td>
        </tr>`).join('')}</tbody></table>` : '<p class="text-muted" style="text-align:center;padding:32px;">Noch keine Daten</p>'}
        </div>`, null);
}

// ═══ ROUTE REGISTRIEREN ═══
Router.add('/admin/product-catalog', PageAdminProductCatalog, { auth: true, admin: true });
