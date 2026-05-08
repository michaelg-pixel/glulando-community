/**
 * glulando — Admin Own Offers v1.0 (Lite)
 *
 * Verwaltung eigener Angebote (Coachings, eigene Produkte).
 * Schreibt in product_catalog mit category='product'/'coaching', source='manual'.
 * Die KI nutzt diese Liste automatisch in Replies (OfferContextHelper).
 *
 * Route: /admin/own-offers
 * Mobile-optimiert
 */

Router.add('/admin/own-offers', async function PageAdminOwnOffers(_, el) {
    Layout.setTitle('Eigene Angebote');

    const render = async () => {
        el.innerHTML = '<div class="skeleton" style="height:400px"></div>';
        const res = await API.get('/admin/own-offers');
        const items = res?.items || [];

        el.innerHTML = `
        <div style="max-width:880px;margin:0 auto;padding:0 16px;">
            <div class="flex justify-between items-center mb-3" style="flex-wrap:wrap;gap:8px;">
                <div>
                    <h1 class="page-title" style="margin:0">💼 Eigene Angebote</h1>
                    <p class="text-sm text-muted" style="margin:4px 0 0">Coachings, eigene Produkte, Kurse — KI empfiehlt sie automatisch im Feed</p>
                </div>
                <div style="display:flex;gap:8px;flex-wrap:wrap">
                    <a href="/admin/affiliate-products" class="btn btn-ghost" style="font-size:13px;padding:8px 12px">🔗 Affiliate-Produkte</a>
                    <button class="btn btn-primary" id="oo-add" style="padding:10px 16px">＋ Neues Angebot</button>
                </div>
            </div>

            <div class="card mb-4" style="border-left:4px solid var(--primary)"><div class="card-body" style="padding:12px 16px">
                <p class="text-sm" style="margin:0">💡 Trage hier deine eigenen Coaching-Angebote oder Produkte ein. Die KI-Experten und der KI-Coach empfehlen sie automatisch wenn passende Fragen kommen.</p>
            </div></div>

            <div id="oo-list">
                ${items.length === 0 ? `
                    <div class="card"><div class="card-body" style="text-align:center;padding:40px 20px">
                        <div style="font-size:42px;margin-bottom:8px">💼</div>
                        <h3 style="margin:0 0 6px">Noch keine Angebote</h3>
                        <p class="text-sm text-muted" style="margin:0 0 16px">Lege dein erstes Coaching oder Produkt an — die KI empfiehlt es ab dann automatisch.</p>
                        <button class="btn btn-primary" id="oo-add-empty">＋ Erstes Angebot anlegen</button>
                    </div></div>
                ` : items.map(renderCard).join('')}
            </div>
        </div>`;

        const addBtn = document.getElementById('oo-add');
        const addEmpty = document.getElementById('oo-add-empty');
        if (addBtn) addBtn.onclick = () => openModal();
        if (addEmpty) addEmpty.onclick = () => openModal();

        el.querySelectorAll('.oo-edit').forEach(b => b.onclick = e => {
            const id = parseInt(e.currentTarget.dataset.id);
            const item = items.find(i => i.id === id);
            if (item) openModal(item);
        });
        el.querySelectorAll('.oo-del').forEach(b => b.onclick = async e => {
            if (!confirm('Wirklich löschen?')) return;
            const id = parseInt(e.currentTarget.dataset.id);
            await API.delete(`/admin/own-offers/${id}`);
            Toast.success('Gelöscht');
            render();
        });
        el.querySelectorAll('.oo-toggle').forEach(t => t.onchange = async e => {
            const id = parseInt(e.currentTarget.dataset.id);
            await API.patch(`/admin/own-offers/${id}`, { active: e.currentTarget.checked ? 1 : 0 });
            Toast.success(e.currentTarget.checked ? 'Aktiviert' : 'Deaktiviert');
        });
    };

    function renderCard(p) {
        const priceStr = p.billing_type === 'free'
            ? '<span style="color:var(--success);font-weight:600">kostenlos</span>'
            : `<strong>${formatPrice(p.price_eur, p.currency)}</strong>` +
              (p.billing_type === 'recurring' && p.billing_interval
                  ? ` <span class="text-xs text-muted">/ ${intervalLabel(p.billing_interval)}</span>`
                  : (p.billing_type === 'one_time' ? ' <span class="text-xs text-muted">einmalig</span>' : ''));

        const catIcon = p.category === 'coaching' ? '🎯' : '📦';
        const catLabel = p.category === 'coaching' ? 'Coaching' : 'Produkt';

        return `
        <div class="card mb-2" style="${p.active == 0 ? 'opacity:.55' : ''}"><div class="card-body" style="padding:14px 16px">
            <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap">
                <div style="flex:1;min-width:200px">
                    <div style="display:flex;align-items:center;gap:8px;margin-bottom:4px;flex-wrap:wrap">
                        <span style="font-size:18px">${catIcon}</span>
                        <strong style="font-size:15px">${H.esc(p.name)}</strong>
                        <span class="text-xs" style="background:var(--bg-secondary);padding:2px 8px;border-radius:10px">${catLabel}</span>
                    </div>
                    <div style="font-size:14px;margin-bottom:6px">${priceStr}</div>
                    ${p.description ? `<p class="text-xs text-muted" style="margin:0 0 6px;line-height:1.4">${H.esc(p.description.slice(0, 140))}${p.description.length > 140 ? '…' : ''}</p>` : ''}
                    ${p.purchase_url ? `<div class="text-xs text-muted" style="word-break:break-all">🔗 ${H.esc(p.purchase_url.slice(0, 60))}${p.purchase_url.length > 60 ? '…' : ''}</div>` : ''}
                </div>
                <div style="display:flex;gap:6px;align-items:center;flex-shrink:0">
                    <label class="switch" title="Aktiv?"><input type="checkbox" class="oo-toggle" data-id="${p.id}" ${p.active == 1 ? 'checked' : ''}><span class="slider round"></span></label>
                    <button class="btn btn-ghost oo-edit" data-id="${p.id}" style="padding:6px 10px" title="Bearbeiten">✏️</button>
                    <button class="btn btn-ghost oo-del" data-id="${p.id}" style="padding:6px 10px" title="Löschen">🗑️</button>
                </div>
            </div>
        </div></div>`;
    }

    function openModal(item = null) {
        const isEdit = !!item;
        const m = document.createElement('div');
        m.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9999;display:flex;align-items:center;justify-content:center;padding:16px;overflow-y:auto';
        m.innerHTML = `
        <div style="background:var(--bg);border-radius:12px;max-width:560px;width:100%;max-height:90vh;overflow-y:auto;padding:20px">
            <h3 style="margin:0 0 12px">${isEdit ? '✏️ Angebot bearbeiten' : '＋ Neues Angebot'}</h3>
            <div class="form-group">
                <label class="form-label">Kategorie</label>
                <div style="display:flex;gap:8px">
                    <label style="flex:1;padding:10px 12px;border:2px solid var(--border);border-radius:8px;cursor:pointer;text-align:center" class="oo-cat-pick">
                        <input type="radio" name="oo-cat" value="coaching" ${(item?.category || 'coaching') === 'coaching' ? 'checked' : ''} style="display:none">
                        🎯 Coaching
                    </label>
                    <label style="flex:1;padding:10px 12px;border:2px solid var(--border);border-radius:8px;cursor:pointer;text-align:center" class="oo-cat-pick">
                        <input type="radio" name="oo-cat" value="product" ${item?.category === 'product' ? 'checked' : ''} style="display:none">
                        📦 Produkt
                    </label>
                </div>
            </div>
            <div class="form-group"><label class="form-label">Name *</label>
                <input class="form-input" id="oo-name" value="${H.esc(item?.name || '')}" placeholder="z.B. 1:1 Strategie-Call (60 Min.)" maxlength="255"></div>
            <div class="form-group"><label class="form-label">Kurzbeschreibung</label>
                <textarea class="form-textarea" id="oo-desc" rows="2" placeholder="Was ist das Angebot? 1-2 Sätze." maxlength="500">${H.esc(item?.description || '')}</textarea></div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
                <div class="form-group"><label class="form-label">Preis (€)</label>
                    <input class="form-input" type="number" step="0.01" min="0" id="oo-price" value="${item?.price_eur || ''}" placeholder="0.00"></div>
                <div class="form-group"><label class="form-label">Abrechnung</label>
                    <select class="form-input" id="oo-billing">
                        <option value="one_time" ${(item?.billing_type || 'one_time') === 'one_time' ? 'selected' : ''}>Einmalig</option>
                        <option value="recurring" ${item?.billing_type === 'recurring' ? 'selected' : ''}>Abo</option>
                        <option value="free" ${item?.billing_type === 'free' ? 'selected' : ''}>Kostenlos</option>
                    </select></div>
            </div>
            <div class="form-group" id="oo-interval-group" style="display:${item?.billing_type === 'recurring' ? 'block' : 'none'}">
                <label class="form-label">Abo-Intervall</label>
                <select class="form-input" id="oo-interval">
                    <option value="month" ${(item?.billing_interval || 'month') === 'month' ? 'selected' : ''}>pro Monat</option>
                    <option value="year" ${item?.billing_interval === 'year' ? 'selected' : ''}>pro Jahr</option>
                    <option value="week" ${item?.billing_interval === 'week' ? 'selected' : ''}>pro Woche</option>
                </select>
            </div>
            <div class="form-group"><label class="form-label">Kauf-Link</label>
                <input class="form-input" id="oo-url" value="${H.esc(item?.purchase_url || '')}" placeholder="https://..." maxlength="1000"></div>
            <div class="form-group"><label class="form-label">Zielgruppe</label>
                <input class="form-input" id="oo-audience" value="${H.esc(item?.target_audience || '')}" placeholder="z.B. Online-Coaches die starten wollen" maxlength="500"></div>
            <div class="form-group"><label class="form-label">Was bringt es? (Benefits)</label>
                <input class="form-input" id="oo-benefits" value="${H.esc(item?.benefits || '')}" placeholder="z.B. Klarheit in 60 Min, Action-Plan" maxlength="500"></div>
            <div class="form-group"><label class="form-label">KI-Pitch-Hinweis</label>
                <textarea class="form-textarea" id="oo-pitch" rows="2" placeholder="Wann soll die KI das empfehlen? z.B. 'Bei Fragen nach individueller Hilfe'">${H.esc(item?.ai_pitch_hint || '')}</textarea></div>
            <div style="display:flex;gap:8px;margin-top:16px;flex-wrap:wrap">
                <button class="btn btn-primary" id="oo-save" style="flex:1;min-width:140px">💾 Speichern</button>
                <button class="btn btn-ghost" id="oo-cancel" style="flex:1;min-width:100px">Abbrechen</button>
            </div>
        </div>`;
        document.body.appendChild(m);

        const updateCatStyle = () => {
            m.querySelectorAll('.oo-cat-pick').forEach(l => {
                const checked = l.querySelector('input').checked;
                l.style.borderColor = checked ? 'var(--primary)' : 'var(--border)';
                l.style.background = checked ? 'var(--primary-bg)' : 'transparent';
            });
        };
        updateCatStyle();
        m.querySelectorAll('.oo-cat-pick input').forEach(i => i.onchange = updateCatStyle);
        m.querySelectorAll('.oo-cat-pick').forEach(l => l.onclick = e => {
            l.querySelector('input').checked = true;
            updateCatStyle();
        });

        document.getElementById('oo-billing').onchange = e => {
            document.getElementById('oo-interval-group').style.display = e.target.value === 'recurring' ? 'block' : 'none';
        };

        document.getElementById('oo-cancel').onclick = () => m.remove();
        m.onclick = e => { if (e.target === m) m.remove(); };

        document.getElementById('oo-save').onclick = async () => {
            const cat = m.querySelector('input[name="oo-cat"]:checked')?.value || 'coaching';
            const payload = {
                category: cat,
                name: document.getElementById('oo-name').value.trim(),
                description: document.getElementById('oo-desc').value.trim(),
                price_eur: parseFloat(document.getElementById('oo-price').value) || 0,
                billing_type: document.getElementById('oo-billing').value,
                billing_interval: document.getElementById('oo-billing').value === 'recurring' ? document.getElementById('oo-interval').value : null,
                purchase_url: document.getElementById('oo-url').value.trim(),
                target_audience: document.getElementById('oo-audience').value.trim(),
                benefits: document.getElementById('oo-benefits').value.trim(),
                ai_pitch_hint: document.getElementById('oo-pitch').value.trim(),
            };
            if (!payload.name) { Toast.error('Name erforderlich'); return; }
            const btn = document.getElementById('oo-save');
            btn.disabled = true; btn.textContent = '⏳ Speichern...';
            const res = isEdit
                ? await API.patch(`/admin/own-offers/${item.id}`, payload)
                : await API.post('/admin/own-offers', payload);
            if (res) {
                Toast.success(isEdit ? 'Aktualisiert' : 'Angelegt');
                m.remove();
                render();
            } else {
                btn.disabled = false; btn.textContent = '💾 Speichern';
            }
        };
    }

    function formatPrice(eur, cur) {
        const n = parseFloat(eur) || 0;
        return n.toLocaleString('de-DE', { style: 'currency', currency: (cur || 'EUR').toUpperCase() });
    }
    function intervalLabel(i) {
        return { month: 'Monat', year: 'Jahr', week: 'Woche' }[i] || i;
    }

    render();
}, { auth: true, admin: true });
