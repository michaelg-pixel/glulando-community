/**
 * admin-product-catalog.js v2.2 — Produktkatalog + Inline Revenue Chart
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
    product:     { label: 'Produkt',      icon: '🏷️', color: '#3B82F6', hint: 'Kurse, eBooks, Templates, Memberships...' },
    coaching:    { label: 'Coaching',      icon: '🎯', color: '#EC4899', hint: '1:1 oder Gruppen-Coaching' },
    credit_pack: { label: 'Credit-Paket', icon: '💎', color: '#8B5CF6', hint: 'Credits für KI-Features' },
    affiliate:   { label: 'Affiliate',    icon: '🤝', color: '#F59E0B', hint: 'Fremdes Produkt, du verdienst Provision' },
};

// ═══ REVENUE CHART ═══
function pcRenderChart(container, rows) {
    if (!rows.length) {
        container.innerHTML = `<div style="text-align:center;padding:24px 16px;color:var(--text-muted);font-size:13px;">Noch keine Conversion-Daten</div>`;
        return;
    }
    const sorted = [...rows].filter(r => parseFloat(r.revenue||0) > 0 || parseInt(r.conversions||0) > 0)
        .sort((a,b) => parseFloat(b.revenue||0) - parseFloat(a.revenue||0)).slice(0, 8);
    if (!sorted.length) {
        container.innerHTML = `<div style="text-align:center;padding:24px 16px;color:var(--text-muted);font-size:13px;">Noch keine Umsätze</div>`;
        return;
    }
    const maxRev = Math.max(...sorted.map(r => parseFloat(r.revenue||0)), 1);
    const totalRev = sorted.reduce((s,r) => s + parseFloat(r.revenue||0), 0);
    const totalSales = sorted.reduce((s,r) => s + parseInt(r.conversions||0), 0);
    const totalRecs = sorted.reduce((s,r) => s + parseInt(r.recommendations||0), 0);

    container.innerHTML = `
    <div style="display:flex;gap:12px;margin-bottom:12px;flex-wrap:wrap;">
        <div style="flex:1;min-width:90px;padding:10px 14px;background:var(--bg-secondary);border-radius:10px;text-align:center;">
            <div style="font-size:20px;font-weight:700;color:var(--success);">${totalRev.toFixed(2).replace('.',',')} €</div>
            <div style="font-size:11px;color:var(--text-muted);margin-top:2px;">Umsatz</div>
        </div>
        <div style="flex:1;min-width:90px;padding:10px 14px;background:var(--bg-secondary);border-radius:10px;text-align:center;">
            <div style="font-size:20px;font-weight:700;">${totalSales}</div>
            <div style="font-size:11px;color:var(--text-muted);margin-top:2px;">Sales</div>
        </div>
        <div style="flex:1;min-width:90px;padding:10px 14px;background:var(--bg-secondary);border-radius:10px;text-align:center;">
            <div style="font-size:20px;font-weight:700;">${totalRecs}</div>
            <div style="font-size:11px;color:var(--text-muted);margin-top:2px;">Empfehlungen</div>
        </div>
    </div>
    <div id="pc-bars">${sorted.map(r => {
        const rev = parseFloat(r.revenue||0);
        const pct = (rev / maxRev * 100).toFixed(1);
        const name = (r.name||'').length > 22 ? r.name.substring(0,20) + '…' : r.name;
        return `<div style="margin-bottom:8px;">
            <div style="display:flex;justify-content:space-between;font-size:12px;margin-bottom:3px;">
                <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:60%;">${H.esc(name)}</span>
                <span style="font-weight:600;white-space:nowrap;">${rev.toFixed(2).replace('.',',')} € · ${r.conversions} Sales</span>
            </div>
            <div style="height:10px;background:var(--bg-secondary);border-radius:5px;overflow:hidden;">
                <div style="height:100%;width:${pct}%;background:linear-gradient(90deg,#3B82F6,#8B5CF6);border-radius:5px;transition:width .4s;"></div>
            </div>
        </div>`;
    }).join('')}</div>`;
}

// ═══ HAUPTSEITE ═══
async function PageAdminProductCatalog(_, el) {
    Layout.setTitle('Produktkatalog');
    await Promise.all([
        API.post('/admin/product-catalog/import', { source: 'stripe' }),
        API.post('/admin/product-catalog/import', { source: 'courses' }),
    ]);

    el.innerHTML = `
    <div class="flex justify-between items-center mb-4" style="flex-wrap:wrap;gap:12px;">
        <h1 class="page-title" style="margin:0">📦 Produktkatalog</h1>
        <button class="btn btn-primary" id="pc-add-btn">＋ Produkt</button>
    </div>
    <div class="card mb-4" style="border-radius:12px;">
        <div class="card-body" style="padding:16px;">
            <div class="flex justify-between items-center mb-3" style="flex-wrap:wrap;gap:8px;">
                <span class="font-semibold" style="font-size:14px;">📊 Umsatz & Conversions (30 Tage)</span>
            </div>
            <div id="pc-chart"><div class="skeleton" style="height:120px;border-radius:8px;"></div></div>
        </div>
    </div>
    <div class="flex gap-2 mb-4 flex-wrap" id="pc-filters">
        <button class="btn btn-ghost btn-sm pc-filter active" data-cat="">Alle</button>
        ${Object.entries(PC_CATS).map(([k,v]) => `<button class="btn btn-ghost btn-sm pc-filter" data-cat="${k}">${v.icon} ${v.label}</button>`).join('')}
    </div>
    <div id="pc-list"><div class="skeleton" style="height:300px"></div></div>`;

    let curFilter = '';

    // Load chart
    API.get('/admin/product-catalog/conversions?days=30').then(d => {
        pcRenderChart(document.getElementById('pc-chart'), d?.report || []);
    }).catch(() => {});

    async function load() {
        const url = '/admin/product-catalog' + (curFilter ? `?category=${curFilter}` : '');
        const data = await API.get(url);
        const area = document.getElementById('pc-list');
        const products = data?.products || [];

        if (!products.length) {
            area.innerHTML = `<div class="empty-state"><div class="icon">📦</div><h3>Keine Produkte</h3>
                <p class="text-muted">Erstelle dein erstes Produkt.</p></div>`;
            return;
        }

        area.innerHTML = products.map(p => {
            const cat = PC_CATS[p.category] || { label: p.category, icon: '📦', color: '#666' };
            const price = parseFloat(p.price_eur) > 0
                ? `${parseFloat(p.price_eur).toFixed(2).replace('.',',')} €${p.billing_type === 'recurring' ? `/${p.billing_interval === 'month' ? 'Mo' : 'J'}` : ''}`
                : 'Kostenlos';
            const thumb = p.image_url
                ? `<img src="${H.esc(p.image_url)}" style="width:48px;height:48px;border-radius:8px;object-fit:cover;flex-shrink:0;">`
                : `<div style="width:48px;height:48px;border-radius:8px;background:var(--bg-secondary);display:flex;align-items:center;justify-content:center;font-size:22px;flex-shrink:0;">${cat.icon}</div>`;

            return `<div class="card mb-3" style="border-left:3px solid ${p.active == 1 ? cat.color : '#666'};${p.active != 1 ? 'opacity:0.6;' : ''}">
                <div class="card-body" style="padding:12px 16px;">
                    <div class="flex items-center" style="gap:12px;">
                        ${thumb}
                        <div style="flex:1;min-width:0;">
                            <div class="flex items-center gap-2 mb-1" style="flex-wrap:wrap;">
                                <span class="font-semibold">${H.esc(p.name)}</span>
                                <span class="badge badge-neutral" style="font-size:11px;">${price}</span>
                            </div>
                            <div class="flex gap-2 flex-wrap" style="margin-top:4px;">
                                <span class="badge" style="font-size:11px;background:${cat.color}22;color:${cat.color};">${cat.label}</span>
                                ${p.points_redeemable == 1 ? `<span class="badge badge-warning" style="font-size:11px;">🏆 ${p.points_cost} Pkt</span>` : ''}
                                ${p.total_conversions > 0 ? `<span class="badge badge-success" style="font-size:11px;">✅ ${p.total_conversions} Sales</span>` : ''}
                                ${p.ai_pitch_hint ? '<span class="badge badge-info" style="font-size:11px;">🤖 KI</span>' : ''}
                            </div>
                        </div>
                        <div class="flex gap-1" style="flex-shrink:0;">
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
    document.getElementById('pc-add-btn').addEventListener('click', () => pcOpenEditor(null, load));
    load();
}

// ═══ DYNAMISCHER EDITOR ═══
async function pcOpenEditor(id, onSave) {
    let p = {};
    if (id) { const d = await API.get(`/admin/product-catalog/${id}`); p = d?.product || {}; }

    let courses = [], coachings = [];
    try { const c = await API.get('/admin/courses'); courses = c?.courses || []; } catch(e) {}
    try { const g = await API.get('/admin/group-coaching'); coachings = g?.rooms || []; } catch(e) {}

    const v = (f, def = '') => p[f] ?? def;
    const cat = v('category', 'product');

    const { overlay, close } = createModal(
        `${id ? '✏️ Produkt bearbeiten' : '📦 Neues Produkt'}`, '560px',
        `<div id="pc-editor-body"></div>
        <div class="flex justify-end gap-2 mt-4 pt-3" style="border-top:1px solid var(--border);">
            <button class="btn btn-ghost pc-cancel-btn">Abbrechen</button>
            <button class="btn btn-primary" id="pc-save-btn">💾 ${id ? 'Speichern' : 'Erstellen'}</button>
        </div>`
    );

    function renderEditor(category) {
        const c = PC_CATS[category] || PC_CATS.product;
        const body = document.getElementById('pc-editor-body');
        body.innerHTML = `
        <div style="max-height:62vh;overflow-y:auto;padding-right:4px;">
            <div class="flex gap-2 mb-4 flex-wrap">
                ${Object.entries(PC_CATS).map(([k,v]) => `
                    <button class="btn btn-sm pc-cat-btn ${k === category ? 'btn-primary' : 'btn-ghost'}" data-cat="${k}" 
                        style="${k === category ? `background:${v.color};border-color:${v.color};` : ''}">
                        ${v.icon} ${v.label}
                    </button>`).join('')}
            </div>
            <div class="text-sm text-muted mb-4" style="padding:8px 12px;background:var(--bg-secondary);border-radius:8px;">
                ${c.icon} <strong>${c.label}</strong> — ${c.hint}
            </div>

            <label class="form-label">Name *</label>
            <input class="form-input mb-3" id="pc-name" value="${H.esc(v('name'))}" placeholder="Produktname">

            <label class="form-label">Beschreibung</label>
            <textarea class="form-input mb-3" id="pc-desc" rows="2">${H.esc(v('description'))}</textarea>

            ${category === 'credit_pack' ? `
                <div class="grid-2 gap-3 mb-3">
                    <div><label class="form-label">Preis €</label>
                        <input class="form-input" id="pc-price" type="number" step="0.01" value="${v('price_eur',0)}"></div>
                    <div><label class="form-label">Credits</label>
                        <input class="form-input" id="pc-credits-amount" type="number" value="${v('credits_amount','')}" placeholder="500"></div>
                </div>
            ` : category === 'affiliate' ? `
                <div class="grid-2 gap-3 mb-3">
                    <div><label class="form-label">Preis € (ca.)</label>
                        <input class="form-input" id="pc-price" type="number" step="0.01" value="${v('price_eur',0)}"></div>
                    <div><label class="form-label">Provision %</label>
                        <input class="form-input" id="pc-commission" type="number" step="0.1" value="${v('commission_percent','')}"></div>
                </div>
            ` : `
                <div class="grid-3 gap-3 mb-3" style="grid-template-columns:1fr auto auto;">
                    <div><label class="form-label">Preis €</label>
                        <input class="form-input" id="pc-price" type="number" step="0.01" value="${v('price_eur',0)}"></div>
                    <div><label class="form-label">Typ</label>
                        <select class="form-select" id="pc-billing">
                            <option value="one_time" ${v('billing_type')==='one_time'?'selected':''}>Einmalig</option>
                            <option value="recurring" ${v('billing_type')==='recurring'?'selected':''}>Abo</option>
                            <option value="free" ${v('billing_type')==='free'?'selected':''}>Kostenlos</option></select></div>
                    <div><label class="form-label">Intervall</label>
                        <select class="form-select" id="pc-interval">
                            <option value="">—</option>
                            <option value="month" ${v('billing_interval')==='month'?'selected':''}>Monat</option>
                            <option value="year" ${v('billing_interval')==='year'?'selected':''}>Jahr</option></select></div>
                </div>
            `}

            <label class="form-label">${category === 'affiliate' ? '🔗 Affiliate-Link *' : '🔗 Produkt-Link'}</label>
            <input class="form-input mb-3" id="pc-link" value="${H.esc(v('purchase_url') || v('affiliate_promo_url'))}" 
                placeholder="${category === 'affiliate' ? 'https://digistore24.com/redir/...' : 'Checkout-Link (optional)'}">

            ${category === 'product' && courses.length ? `
                <label class="form-label">📚 Mit Kurs verknüpfen</label>
                <select class="form-select mb-3" id="pc-course">
                    <option value="">— Kein Kurs —</option>
                    ${courses.map(c => `<option value="${c.id}" ${v('ref_course_id')==c.id?'selected':''}>${H.esc(c.title)}</option>`).join('')}
                </select>` : ''}

            ${category === 'coaching' && coachings.length ? `
                <label class="form-label">🎯 Mit Coaching-Raum verknüpfen</label>
                <select class="form-select mb-3" id="pc-coaching-room">
                    <option value="">— Kein Raum —</option>
                    ${coachings.map(c => `<option value="${c.id}">${H.esc(c.title)}</option>`).join('')}
                </select>` : ''}

            <div class="card mb-3" style="border:1px solid var(--border);border-radius:10px;">
                <div class="card-body" style="padding:12px 16px;">
                    <div class="font-semibold mb-2" style="font-size:14px;">🤖 KI-Agent Kontext</div>

                    <label class="form-label">Zielgruppe</label>
                    <input class="form-input mb-2" id="pc-audience" value="${H.esc(v('target_audience'))}" placeholder="Für wen?">

                    <label class="form-label">Pain Points</label>
                    <textarea class="form-input mb-2" id="pc-pain" rows="2" placeholder="Welches Problem?">${H.esc(v('pain_points'))}</textarea>

                    <label class="form-label">Benefits</label>
                    <textarea class="form-input mb-2" id="pc-benefits" rows="2" placeholder="Was bekommt der Kunde?">${H.esc(v('benefits'))}</textarea>

                    <label class="form-label">Empfehlungs-Hinweis</label>
                    <textarea class="form-input mb-2" id="pc-hint" rows="2" placeholder="Wann soll der Agent empfehlen?">${H.esc(v('ai_pitch_hint'))}</textarea>

                    <div class="grid-2 gap-3">
                        <div><label class="form-label">Priorität (1-10)</label>
                            <input class="form-input" id="pc-priority" type="number" min="1" max="10" value="${v('priority',5)}"></div>
                        <div style="display:flex;align-items:end;padding-bottom:4px;">
                            <label class="flex items-center gap-2" style="cursor:pointer;">
                                <input type="checkbox" id="pc-redeemable" ${v('points_redeemable')==1?'checked':''} style="width:18px;height:18px;">
                                <span class="text-sm">Mit Punkten einlösbar</span>
                            </label>
                        </div>
                    </div>
                    <div id="pc-points-row" class="${v('points_redeemable')==1?'':'hidden'}" style="margin-top:8px;">
                        <label class="form-label">Punktekosten</label>
                        <input class="form-input" id="pc-points" type="number" value="${v('points_cost','')}">
                    </div>
                </div>
            </div>
        </div>`;

        body.querySelectorAll('.pc-cat-btn').forEach(b => b.addEventListener('click', () => renderEditor(b.dataset.cat)));
        document.getElementById('pc-redeemable')?.addEventListener('change', e => {
            document.getElementById('pc-points-row').classList.toggle('hidden', !e.target.checked);
        });
    }

    renderEditor(cat);

    overlay.querySelector('.pc-cancel-btn').addEventListener('click', close);
    overlay.querySelector('#pc-save-btn').addEventListener('click', async () => {
        const name = document.getElementById('pc-name')?.value.trim();
        if (!name) { Toast.error('Name ist erforderlich'); return; }

        const activeCat = overlay.querySelector('.pc-cat-btn.btn-primary')?.dataset.cat || 'product';
        const link = document.getElementById('pc-link')?.value.trim() || null;

        const payload = {
            name, category: activeCat, source: v('source', 'manual'),
            description: document.getElementById('pc-desc')?.value.trim() || null,
            price_eur: parseFloat(document.getElementById('pc-price')?.value) || 0,
            billing_type: document.getElementById('pc-billing')?.value || 'one_time',
            billing_interval: document.getElementById('pc-interval')?.value || null,
            purchase_url: activeCat !== 'affiliate' ? link : null,
            affiliate_promo_url: activeCat === 'affiliate' ? link : null,
            commission_percent: document.getElementById('pc-commission')?.value || null,
            target_audience: document.getElementById('pc-audience')?.value.trim() || null,
            pain_points: document.getElementById('pc-pain')?.value.trim() || null,
            benefits: document.getElementById('pc-benefits')?.value.trim() || null,
            ai_pitch_hint: document.getElementById('pc-hint')?.value.trim() || null,
            priority: parseInt(document.getElementById('pc-priority')?.value) || 5,
            points_redeemable: document.getElementById('pc-redeemable')?.checked ? 1 : 0,
            points_cost: parseInt(document.getElementById('pc-points')?.value) || null,
            ref_course_id: document.getElementById('pc-course')?.value || null,
        };

        const btn = document.getElementById('pc-save-btn');
        btn.disabled = true; btn.textContent = '⏳...';
        if (id) await API.patch(`/admin/product-catalog/${id}`, payload);
        else await API.post('/admin/product-catalog', payload);
        Toast.success(id ? 'Aktualisiert!' : 'Erstellt!');
        close(); if (onSave) onSave();
    });
}

Router.add('/admin/product-catalog', PageAdminProductCatalog, { auth: true, admin: true });
