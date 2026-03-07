/**
 * admin-product-catalog.js v2.0 — Produktkatalog
 * Vereinfacht: 4 Kategorien, dynamischer Editor, 1 Link-Feld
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

// ═══ HAUPTSEITE ═══
async function PageAdminProductCatalog(_, el) {
    Layout.setTitle('Produktkatalog');
    // Auto-Sync
    await Promise.all([
        API.post('/admin/product-catalog/import', { source: 'stripe' }),
        API.post('/admin/product-catalog/import', { source: 'courses' }),
    ]);

    el.innerHTML = `
    <div class="flex justify-between items-center mb-4" style="flex-wrap:wrap;gap:12px;">
        <h1 class="page-title" style="margin:0">📦 Produktkatalog</h1>
        <div style="display:flex;gap:8px;flex-wrap:wrap;">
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
                <p class="text-muted">Erstelle dein erstes Produkt.</p></div>`;
            return;
        }

        area.innerHTML = products.map(p => {
            const cat = PC_CATS[p.category] || { label: p.category, icon: '📦', color: '#666' };
            const price = parseFloat(p.price_eur) > 0
                ? `${parseFloat(p.price_eur).toFixed(2).replace('.',',')} €${p.billing_type === 'recurring' ? `/${p.billing_interval === 'month' ? 'Mo' : 'J'}` : ''}`
                : 'Kostenlos';

            return `<div class="card mb-3" style="border-left:3px solid ${p.active == 1 ? cat.color : '#666'};${p.active != 1 ? 'opacity:0.6;' : ''}">
                <div class="card-body" style="padding:12px 16px;">
                    <div class="flex justify-between items-center" style="gap:12px;">
                        <div style="flex:1;min-width:0;">
                            <div class="flex items-center gap-2 mb-1" style="flex-wrap:wrap;">
                                <span style="font-size:16px;">${cat.icon}</span>
                                <span class="font-semibold">${H.esc(p.name)}</span>
                                <span class="badge badge-neutral" style="font-size:11px;">${price}</span>
                            </div>
                            <div class="flex gap-2 flex-wrap" style="margin-top:4px;">
                                ${p.points_redeemable == 1 ? `<span class="badge badge-warning" style="font-size:11px;">🏆 ${p.points_cost} Pkt</span>` : ''}
                                ${p.total_conversions > 0 ? `<span class="badge badge-success" style="font-size:11px;">✅ ${p.total_conversions} Sales</span>` : ''}
                                ${p.ai_pitch_hint ? '<span class="badge badge-info" style="font-size:11px;">🤖 KI-Kontext</span>' : ''}
                            </div>
                        </div>
                        <div class="flex gap-1" style="flex-shrink:0;">
                            <button class="btn btn-secondary btn-sm pc-edit" data-id="${p.id}">✏️</button>
                            <button class="btn btn-ghost btn-sm pc-toggle" data-id="${p.id}" data-active="${p.active}" title="${p.active == 1 ? 'Deaktivieren' : 'Aktivieren'}">${p.active == 1 ? '📴' : '📡'}</button>
                            <button class="btn btn-danger btn-sm pc-del" data-id="${p.id}" title="Löschen">✕</button>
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
    document.getElementById('pc-report-btn').addEventListener('click', pcOpenReport);
    document.getElementById('pc-add-btn').addEventListener('click', () => pcOpenEditor(null, load));
    load();
}

// ═══ DYNAMISCHER EDITOR ═══
async function pcOpenEditor(id, onSave) {
    let p = {};
    if (id) { const d = await API.get(`/admin/product-catalog/${id}`); p = d?.product || {}; }

    // Kurse + Coachings laden für Verknüpfung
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
            <!-- Kategorie-Auswahl -->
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

            <!-- Basis -->
            <label class="form-label">Name *</label>
            <input class="form-input mb-3" id="pc-name" value="${H.esc(v('name'))}" placeholder="${category === 'affiliate' ? 'z.B. ClickFunnels Empfehlung' : category === 'credit_pack' ? 'z.B. 500 Credits Paket' : 'z.B. Premium Coaching Paket'}">

            <label class="form-label">Beschreibung</label>
            <textarea class="form-input mb-3" id="pc-desc" rows="2" placeholder="Kurze Beschreibung für den KI-Agent">${H.esc(v('description'))}</textarea>

            <!-- Preis — je nach Kategorie -->
            ${category === 'credit_pack' ? `
                <div class="grid-2 gap-3 mb-3">
                    <div><label class="form-label">Preis €</label>
                        <input class="form-input" id="pc-price" type="number" step="0.01" value="${v('price_eur',0)}"></div>
                    <div><label class="form-label">Credits (Anzahl)</label>
                        <input class="form-input" id="pc-credits-amount" type="number" value="${v('credits_amount','')}" placeholder="z.B. 500"></div>
                </div>
            ` : category === 'affiliate' ? `
                <div class="grid-2 gap-3 mb-3">
                    <div><label class="form-label">Preis € (ca.)</label>
                        <input class="form-input" id="pc-price" type="number" step="0.01" value="${v('price_eur',0)}" placeholder="Ungefährer Preis"></div>
                    <div><label class="form-label">Provision %</label>
                        <input class="form-input" id="pc-commission" type="number" step="0.1" value="${v('commission_percent','')}" placeholder="z.B. 30"></div>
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

            <!-- Link (ein Feld!) -->
            <label class="form-label">${category === 'affiliate' ? '🔗 Affiliate-Link *' : '🔗 Produkt-Link'}</label>
            <input class="form-input mb-3" id="pc-link" value="${H.esc(v('purchase_url') || v('affiliate_promo_url'))}" 
                placeholder="${category === 'affiliate' ? 'https://www.digistore24.com/redir/...' : 'Stripe Checkout / Digistore24 Link (optional)'}">
            ${category !== 'affiliate' ? '<div class="form-hint mb-3">Leer = wird über Stripe/Digistore abgewickelt</div>' : ''}

            <!-- Verknüpfung — nur bei Produkt/Coaching -->
            ${category === 'product' && courses.length ? `
                <label class="form-label">📚 Mit Kurs verknüpfen (optional)</label>
                <select class="form-select mb-3" id="pc-course">
                    <option value="">— Kein Kurs —</option>
                    ${courses.map(c => `<option value="${c.id}" ${v('ref_course_id')==c.id?'selected':''}>${H.esc(c.title)}</option>`).join('')}
                </select>` : ''}

            ${category === 'coaching' && coachings.length ? `
                <label class="form-label">🎯 Mit Coaching-Raum verknüpfen (optional)</label>
                <select class="form-select mb-3" id="pc-coaching-room">
                    <option value="">— Kein Raum —</option>
                    ${coachings.map(c => `<option value="${c.id}">${H.esc(c.title)}</option>`).join('')}
                </select>` : ''}

            <!-- KI-Agent Kontext -->
            <div class="card mb-3" style="border:1px solid var(--border);border-radius:10px;">
                <div class="card-body" style="padding:12px 16px;">
                    <div class="font-semibold mb-2" style="font-size:14px;">🤖 KI-Agent Kontext</div>
                    <div class="text-sm text-muted mb-3">So erkennt der KI-Agent, wann er dieses Produkt empfehlen soll.</div>

                    <label class="form-label">Für wen ist das? (Zielgruppe)</label>
                    <input class="form-input mb-2" id="pc-audience" value="${H.esc(v('target_audience'))}" 
                        placeholder="${category === 'affiliate' ? 'z.B. Online-Marketer die Funnels bauen wollen' : 'z.B. Anfänger die ihr erstes Business starten'}">

                    <label class="form-label">Welches Problem löst es? (Pain Points)</label>
                    <textarea class="form-input mb-2" id="pc-pain" rows="2" 
                        placeholder="z.B. Keine Struktur, überfordert mit Technik, braucht Anleitung">${H.esc(v('pain_points'))}</textarea>

                    <label class="form-label">Was bekommt der Kunde? (Benefits)</label>
                    <textarea class="form-input mb-2" id="pc-benefits" rows="2" 
                        placeholder="z.B. Schritt-für-Schritt Plan, persönliche Betreuung, sofortiger Zugang">${H.esc(v('benefits'))}</textarea>

                    <label class="form-label">Empfehlungs-Hinweis für den Agent</label>
                    <textarea class="form-input mb-2" id="pc-hint" rows="2" 
                        placeholder="z.B. Empfehle wenn User sagt er kommt nicht voran. Betone die persönliche Betreuung.">${H.esc(v('ai_pitch_hint'))}</textarea>

                    <div class="grid-2 gap-3">
                        <div><label class="form-label">Priorität (1-10)</label>
                            <input class="form-input" id="pc-priority" type="number" min="1" max="10" value="${v('priority',5)}">
                            <div class="form-hint">10 = wird bevorzugt empfohlen</div></div>
                        <div style="display:flex;align-items:end;padding-bottom:22px;">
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

        // Kategorie-Buttons
        body.querySelectorAll('.pc-cat-btn').forEach(b => {
            b.addEventListener('click', () => renderEditor(b.dataset.cat));
        });

        // Punkte toggle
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
            name,
            category: activeCat,
            source: v('source', 'manual'),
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
