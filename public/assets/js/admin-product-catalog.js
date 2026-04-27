/**
 * admin-product-catalog.js v2.4 — Bessere KI-Hilfetexte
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
    product:     { label: 'Produkt',      icon: '\u{1F3F7}\u{FE0F}', color: '#3B82F6', hint: 'Kurse, eBooks, Templates, Memberships...' },
    coaching:    { label: 'Coaching',      icon: '\u{1F3AF}', color: '#EC4899', hint: '1:1 oder Gruppen-Coaching' },
    credit_pack: { label: 'Credit-Paket', icon: '\u{1F48E}', color: '#8B5CF6', hint: 'Credits f\u00fcr KI-Features' },
    affiliate:   { label: 'Affiliate',    icon: '\u{1F91D}', color: '#F59E0B', hint: 'Fremdes Produkt, du verdienst Provision' },
};

// ═══ CANVAS LINE CHART ═══
function pcDrawChart(canvas, dailyData) {
    const dpr = window.devicePixelRatio || 1;
    const rect = canvas.parentElement.getBoundingClientRect();
    const W = rect.width; const H = 220;
    canvas.width = W * dpr; canvas.height = H * dpr;
    canvas.style.width = W + 'px'; canvas.style.height = H + 'px';
    const ctx = canvas.getContext('2d');
    ctx.scale(dpr, dpr);

    const pad = { top: 20, right: 16, bottom: 36, left: 50 };
    const cW = W - pad.left - pad.right;
    const cH = H - pad.top - pad.bottom;

    const dates = [];
    const now = new Date();
    for (let i = 29; i >= 0; i--) {
        const d = new Date(now); d.setDate(d.getDate() - i);
        dates.push(d.toISOString().split('T')[0]);
    }

    const series = {};
    Object.keys(PC_CATS).forEach(cat => { series[cat] = dates.map(() => 0); });
    (dailyData || []).forEach(r => {
        const idx = dates.indexOf(r.day);
        if (idx >= 0 && series[r.category]) {
            series[r.category][idx] += parseFloat(r.revenue || 0);
        }
    });

    let maxVal = 0;
    dates.forEach((_, i) => {
        Object.keys(series).forEach(cat => { maxVal = Math.max(maxVal, series[cat][i]); });
    });
    if (maxVal === 0) maxVal = 10;
    maxVal = Math.ceil(maxVal * 1.15);

    const style = getComputedStyle(document.documentElement);
    const textMuted = style.getPropertyValue('--text-muted').trim() || '#888';
    const borderColor = style.getPropertyValue('--border').trim() || '#333';

    ctx.strokeStyle = borderColor; ctx.lineWidth = 0.5;
    const gridSteps = 5;
    for (let i = 0; i <= gridSteps; i++) {
        const y = pad.top + (cH / gridSteps) * i;
        ctx.beginPath(); ctx.moveTo(pad.left, y); ctx.lineTo(W - pad.right, y); ctx.stroke();
        const val = maxVal - (maxVal / gridSteps) * i;
        ctx.fillStyle = textMuted; ctx.font = '11px system-ui';
        ctx.textAlign = 'right'; ctx.textBaseline = 'middle';
        ctx.fillText(val % 1 === 0 ? val.toString() : val.toFixed(1), pad.left - 8, y);
    }

    ctx.fillStyle = textMuted; ctx.font = '11px system-ui'; ctx.textAlign = 'center';
    const labelEvery = Math.max(1, Math.floor(dates.length / 6));
    dates.forEach((d, i) => {
        if (i % labelEvery === 0 || i === dates.length - 1) {
            const x = pad.left + (cW / (dates.length - 1)) * i;
            const parts = d.split('-');
            ctx.fillText(`${parts[2]}.${parts[1]}.`, x, H - pad.bottom + 16);
        }
    });

    const activeCats = Object.keys(series).filter(cat => series[cat].some(v => v > 0));
    activeCats.forEach(cat => {
        const points = series[cat].map((val, i) => ({
            x: pad.left + (cW / (dates.length - 1)) * i,
            y: pad.top + cH - (val / maxVal) * cH
        }));

        ctx.beginPath(); ctx.strokeStyle = PC_CATS[cat].color; ctx.lineWidth = 2.5;
        ctx.lineJoin = 'round'; ctx.lineCap = 'round';
        points.forEach((p, i) => {
            if (i === 0) { ctx.moveTo(p.x, p.y); return; }
            const prev = points[i - 1];
            const cpx = (prev.x + p.x) / 2;
            ctx.bezierCurveTo(cpx, prev.y, cpx, p.y, p.x, p.y);
        });
        ctx.stroke();

        const grad = ctx.createLinearGradient(0, pad.top, 0, pad.top + cH);
        grad.addColorStop(0, PC_CATS[cat].color + '30');
        grad.addColorStop(1, PC_CATS[cat].color + '05');
        ctx.lineTo(points[points.length - 1].x, pad.top + cH);
        ctx.lineTo(points[0].x, pad.top + cH);
        ctx.closePath(); ctx.fillStyle = grad; ctx.fill();
    });

    const allCats = Object.keys(PC_CATS);
    let legendX = pad.left;
    ctx.font = '11px system-ui'; ctx.textBaseline = 'middle';
    allCats.forEach(cat => {
        const c = PC_CATS[cat];
        const hasData = activeCats.includes(cat);
        ctx.globalAlpha = hasData ? 1 : 0.35;
        ctx.fillStyle = c.color;
        ctx.beginPath(); ctx.arc(legendX + 5, 10, 4, 0, Math.PI * 2); ctx.fill();
        ctx.fillStyle = textMuted; ctx.textAlign = 'left';
        ctx.fillText(c.label, legendX + 13, 10);
        legendX += ctx.measureText(c.label).width + 28;
    });
    ctx.globalAlpha = 1;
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
        <h1 class="page-title" style="margin:0">\u{1F4E6} Produktkatalog</h1>
        <button class="btn btn-primary" id="pc-add-btn">＋ Produkt</button>
    </div>
    <div class="card mb-4" style="border-radius:12px;">
        <div class="card-body" style="padding:16px;">
            <div class="flex justify-between items-center mb-2" style="flex-wrap:wrap;gap:8px;">
                <span class="font-semibold" style="font-size:14px;">\u{1F4CA} Umsatz (30 Tage)</span>
                <div id="pc-chart-totals" style="font-size:12px;color:var(--text-muted);"></div>
            </div>
            <div id="pc-chart-wrap" style="width:100%;position:relative;">
                <canvas id="pc-chart-canvas" style="width:100%;"></canvas>
            </div>
        </div>
    </div>
    <div class="flex gap-2 mb-4 flex-wrap" id="pc-filters">
        <button class="btn btn-ghost btn-sm pc-filter active" data-cat="">Alle</button>
        ${Object.entries(PC_CATS).map(([k,v]) => `<button class="btn btn-ghost btn-sm pc-filter" data-cat="${k}">${v.icon} ${v.label}</button>`).join('')}
    </div>
    <div id="pc-list"><div class="skeleton" style="height:300px"></div></div>`;

    let curFilter = '';

    API.get('/admin/product-catalog/chart-data?days=30').then(d => {
        const canvas = document.getElementById('pc-chart-canvas');
        if (!canvas) return;
        pcDrawChart(canvas, d?.daily || []);
        const t = d?.totals || {};
        const totalsEl = document.getElementById('pc-chart-totals');
        if (totalsEl) {
            const rev = parseFloat(t.revenue || 0);
            totalsEl.innerHTML = `<strong style="color:var(--success);">${rev.toFixed(2).replace('.',',')} \u20AC</strong> \u00B7 ${t.sales || 0} Sales`;
        }
        let resizeTimer;
        window.addEventListener('resize', () => {
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(() => {
                const c = document.getElementById('pc-chart-canvas');
                if (c) pcDrawChart(c, d?.daily || []);
            }, 200);
        });
    }).catch(() => {});

    async function load() {
        const url = '/admin/product-catalog' + (curFilter ? `?category=${curFilter}` : '');
        const data = await API.get(url);
        const area = document.getElementById('pc-list');
        const products = data?.products || [];

        if (!products.length) {
            area.innerHTML = `<div class="empty-state"><div class="icon">\u{1F4E6}</div><h3>Keine Produkte</h3>
                <p class="text-muted">Erstelle dein erstes Produkt.</p></div>`;
            return;
        }

        area.innerHTML = products.map(p => {
            const cat = PC_CATS[p.category] || { label: p.category, icon: '\u{1F4E6}', color: '#666' };
            const price = parseFloat(p.price_eur) > 0
                ? `${parseFloat(p.price_eur).toFixed(2).replace('.',',')} \u20AC${p.billing_type === 'recurring' ? `/${p.billing_interval === 'month' ? 'Mo' : 'J'}` : ''}`
                : 'Kostenlos';
            const thumb = p.image_url
                ? `<img src="${H.esc(p.image_url)}" style="width:48px;height:48px;border-radius:8px;object-fit:cover;flex-shrink:0;">`
                : `<div style="width:48px;height:48px;border-radius:8px;background:var(--bg-secondary);display:flex;align-items:center;justify-content:center;font-size:22px;flex-shrink:0;">${cat.icon}</div>`;

            const aiReady = p.ai_pitch_hint && p.benefits && p.pain_points;
            const aiBadge = aiReady
                ? '<span class="badge badge-success" style="font-size:11px;">\u{1F916} KI-Ready</span>'
                : (p.ai_pitch_hint || p.benefits || p.pain_points
                    ? '<span class="badge badge-warning" style="font-size:11px;">\u{1F916} Teil-KI</span>'
                    : '');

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
                                ${p.points_redeemable == 1 ? `<span class="badge badge-warning" style="font-size:11px;">\u{1F3C6} ${p.points_cost} Pkt</span>` : ''}
                                ${p.total_conversions > 0 ? `<span class="badge badge-success" style="font-size:11px;">\u2705 ${p.total_conversions} Sales</span>` : ''}
                                ${aiBadge}
                            </div>
                        </div>
                        <div class="flex gap-1" style="flex-shrink:0;">
                            <button class="btn btn-secondary btn-sm pc-edit" data-id="${p.id}">\u270F\uFE0F</button>
                            <button class="btn btn-ghost btn-sm pc-toggle" data-id="${p.id}" data-active="${p.active}">${p.active == 1 ? '\u{1F4F4}' : '\u{1F4E1}'}</button>
                            <button class="btn btn-danger btn-sm pc-del" data-id="${p.id}">\u2715</button>
                        </div>
                    </div>
                </div>
            </div>`;
        }).join('');

        area.querySelectorAll('.pc-edit').forEach(b => b.addEventListener('click', () => pcOpenEditor(b.dataset.id, load)));
        area.querySelectorAll('.pc-toggle').forEach(b => b.addEventListener('click', async () => {
            await API.patch(`/admin/product-catalog/${b.dataset.id}`, { active: b.dataset.active == 1 ? 0 : 1 });
            Toast.success('Status ge\u00e4ndert'); load();
        }));
        area.querySelectorAll('.pc-del').forEach(b => b.addEventListener('click', async () => {
            if (!confirm('Produkt l\u00f6schen?')) return;
            await API.del(`/admin/product-catalog/${b.dataset.id}`); Toast.success('Gel\u00f6scht'); load();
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
        `${id ? '\u270F\uFE0F Produkt bearbeiten' : '\u{1F4E6} Neues Produkt'}`, '560px',
        `<div id="pc-editor-body"></div>
        <div class="flex justify-end gap-2 mt-4 pt-3" style="border-top:1px solid var(--border);">
            <button class="btn btn-ghost pc-cancel-btn">Abbrechen</button>
            <button class="btn btn-primary" id="pc-save-btn">\u{1F4BE} ${id ? 'Speichern' : 'Erstellen'}</button>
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
                ${c.icon} <strong>${c.label}</strong> \u2014 ${c.hint}
            </div>

            <label class="form-label">Name *</label>
            <input class="form-input mb-3" id="pc-name" value="${H.esc(v('name'))}" placeholder="Produktname">

            <label class="form-label">Beschreibung</label>
            <textarea class="form-input mb-3" id="pc-desc" rows="2">${H.esc(v('description'))}</textarea>

            ${category === 'credit_pack' ? `
                <div class="grid-2 gap-3 mb-3">
                    <div><label class="form-label">Preis \u20AC</label>
                        <input class="form-input" id="pc-price" type="number" step="0.01" value="${v('price_eur',0)}"></div>
                    <div><label class="form-label">Credits</label>
                        <input class="form-input" id="pc-credits-amount" type="number" value="${v('credits_amount','')}" placeholder="500"></div>
                </div>
            ` : category === 'affiliate' ? `
                <div class="grid-2 gap-3 mb-3">
                    <div><label class="form-label">Preis \u20AC (ca.)</label>
                        <input class="form-input" id="pc-price" type="number" step="0.01" value="${v('price_eur',0)}"></div>
                    <div><label class="form-label">Provision %</label>
                        <input class="form-input" id="pc-commission" type="number" step="0.1" value="${v('commission_percent','')}"></div>
                </div>
            ` : `
                <div class="grid-3 gap-3 mb-3" style="grid-template-columns:1fr auto auto;">
                    <div><label class="form-label">Preis \u20AC</label>
                        <input class="form-input" id="pc-price" type="number" step="0.01" value="${v('price_eur',0)}"></div>
                    <div><label class="form-label">Typ</label>
                        <select class="form-select" id="pc-billing">
                            <option value="one_time" ${v('billing_type')==='one_time'?'selected':''}>Einmalig</option>
                            <option value="recurring" ${v('billing_type')==='recurring'?'selected':''}>Abo</option>
                            <option value="free" ${v('billing_type')==='free'?'selected':''}>Kostenlos</option></select></div>
                    <div><label class="form-label">Intervall</label>
                        <select class="form-select" id="pc-interval">
                            <option value="">\u2014</option>
                            <option value="month" ${v('billing_interval')==='month'?'selected':''}>Monat</option>
                            <option value="year" ${v('billing_interval')==='year'?'selected':''}>Jahr</option></select></div>
                </div>
            `}

            <label class="form-label">${category === 'affiliate' ? '\u{1F517} Affiliate-Link *' : '\u{1F517} Produkt-Link'}</label>
            <input class="form-input mb-3" id="pc-link" value="${H.esc(v('purchase_url') || v('affiliate_promo_url'))}" 
                placeholder="${category === 'affiliate' ? 'https://digistore24.com/redir/...' : 'Checkout-Link (optional)'}">

            ${category === 'product' && courses.length ? `
                <label class="form-label">\u{1F4DA} Mit Kurs verkn\u00fcpfen</label>
                <select class="form-select mb-3" id="pc-course">
                    <option value="">\u2014 Kein Kurs \u2014</option>
                    ${courses.map(c => `<option value="${c.id}" ${v('ref_course_id')==c.id?'selected':''}>${H.esc(c.title)}</option>`).join('')}
                </select>` : ''}

            ${category === 'coaching' && coachings.length ? `
                <label class="form-label">\u{1F3AF} Mit Coaching-Raum verkn\u00fcpfen</label>
                <select class="form-select mb-3" id="pc-coaching-room">
                    <option value="">\u2014 Kein Raum \u2014</option>
                    ${coachings.map(c => `<option value="${c.id}">${H.esc(c.title)}</option>`).join('')}
                </select>` : ''}

            <div class="card mb-3" style="border:1px solid var(--border);border-radius:10px;">
                <div class="card-body" style="padding:12px 16px;">
                    <div class="font-semibold mb-1" style="font-size:14px;">\u{1F916} KI-Agent Kontext</div>
                    <div class="text-muted mb-3" style="font-size:12px;line-height:1.4;">
                        Diese Felder helfen dem KI-Coach <strong>wann</strong> und <strong>warum</strong> er dieses Produkt empfehlen soll \u2014 z.B. am Ende einer Gruppen-Coaching-Session. Je konkreter, desto besser.
                    </div>
                    <label class="form-label">Zielgruppe</label>
                    <input class="form-input mb-2" id="pc-audience" value="${H.esc(v('target_audience'))}" placeholder="z.B. Coaches die ihre ersten 1.000\u20AC machen wollen">
                    <label class="form-label">Pain Points</label>
                    <textarea class="form-input mb-2" id="pc-pain" rows="2" placeholder="z.B. Keine Kunden, kein klares Angebot, Angst vor Verkauf">${H.esc(v('pain_points'))}</textarea>
                    <label class="form-label">Benefits</label>
                    <textarea class="form-input mb-2" id="pc-benefits" rows="2" placeholder="z.B. Fertiges Funnel-System, Schritt-f\u00fcr-Schritt, Vorlagen">${H.esc(v('benefits'))}</textarea>
                    <label class="form-label">Empfehlungs-Hinweis (direkt an KI)</label>
                    <textarea class="form-input mb-2" id="pc-hint" rows="2" placeholder="z.B. Empfehle wenn jemand fragt wie man ohne Werbebudget Kunden gewinnt">${H.esc(v('ai_pitch_hint'))}</textarea>
                    <div class="grid-2 gap-3">
                        <div>
                            <label class="form-label">Priorit\u00e4t (1-10)</label>
                            <input class="form-input" id="pc-priority" type="number" min="1" max="10" value="${v('priority',5)}" title="H\u00f6her = wird bei Gleichstand bevorzugt empfohlen">
                        </div>
                        <div style="display:flex;align-items:end;padding-bottom:4px;">
                            <label class="flex items-center gap-2" style="cursor:pointer;">
                                <input type="checkbox" id="pc-redeemable" ${v('points_redeemable')==1?'checked':''} style="width:18px;height:18px;">
                                <span class="text-sm">Mit Punkten einl\u00f6sbar</span>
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
        btn.disabled = true; btn.textContent = '\u23F3...';
        if (id) await API.patch(`/admin/product-catalog/${id}`, payload);
        else await API.post('/admin/product-catalog', payload);
        Toast.success(id ? 'Aktualisiert!' : 'Erstellt!');
        close(); if (onSave) onSave();
    });
}

Router.add('/admin/product-catalog', PageAdminProductCatalog, { auth: true, admin: true });
