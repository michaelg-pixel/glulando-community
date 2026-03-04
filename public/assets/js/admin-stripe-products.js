/**
 * glulando — Admin Stripe Products v1.0
 * Produkte mit Preisen erstellen, Aktionen konfigurieren.
 * Route: /admin/stripe/products
 */

async function PageAdminStripeProducts(_, el) {
    Layout.setTitle('Stripe Produkte');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">💳 Stripe Produkte</h1>
        <button class="btn btn-primary" id="add-sp-btn">+ Neues Produkt</button>
    </div>
    <div class="card mb-4" style="border-left:4px solid #635BFF;">
        <div class="card-body">
            <div class="text-sm"><strong>So funktioniert's:</strong> Erstelle Produkte mit Preisen. Jedes Produkt löst nach Kauf eine Aktion aus (Zugangslevel, Credits, Coaching, Kurs/Webinar). Du erhältst einen Checkout-Link zum Teilen.</div>
        </div>
    </div>
    <div id="sp-list"><div class="skeleton" style="height:200px"></div></div>`;

    const actionLabels = {
        access_level: '🔓 Zugangslevel', credits: '💰 Credits',
        coaching: '🧠 Coaching-Session', course: '📚 Kurs', webinar: '🎥 Webinar'
    };

    async function load() {
        const data = await API.get('/admin/stripe/products');
        const list = document.getElementById('sp-list');
        const items = data?.products || [];
        if (!items.length) {
            list.innerHTML = `<div class="empty-state"><div class="icon">💳</div><h3>Noch keine Produkte</h3><p class="text-muted">Erstelle dein erstes Stripe-Produkt — Abos, Coaching, Credits & mehr.</p></div>`;
            return;
        }
        list.innerHTML = items.map(p => `
            <div class="card mb-3" style="border-left:3px solid ${p.active ? '#635BFF' : 'var(--border)'};">
                <div class="card-body">
                    <div class="flex justify-between items-center" style="flex-wrap:wrap;gap:12px;">
                        <div style="flex:1;min-width:200px;">
                            <div class="font-semibold" style="font-size:16px;">${H.esc(p.name)}</div>
                            ${p.description ? `<div class="text-sm text-muted">${H.truncate(p.description, 60)}</div>` : ''}
                            <div class="flex gap-2 flex-wrap mt-2">
                                <span class="badge badge-${p.active ? 'success' : 'neutral'}">${p.active ? 'Aktiv' : 'Inaktiv'}</span>
                                <span class="badge badge-info">${H.formatEur(p.price_eur)}${p.billing_type === 'recurring' ? '/' + (p.billing_interval === 'year' ? 'Jahr' : 'Mo') : ''}</span>
                                <span class="badge badge-neutral">${actionLabels[p.action_type] || p.action_type}</span>
                                ${p.action_value ? `<span class="badge badge-neutral" style="font-family:monospace;font-size:11px;">${H.esc(p.action_value)}</span>` : ''}
                                ${p.stripe_price_id ? '<span class="badge badge-success" style="font-size:10px;">✓ Stripe</span>' : '<span class="badge badge-warning" style="font-size:10px;">⏳ Nicht synced</span>'}
                            </div>
                        </div>
                        <div class="flex gap-2" style="flex-shrink:0;">
                            <button class="btn btn-secondary btn-sm sp-link" data-id="${p.id}" title="Checkout-Link">🔗</button>
                            <button class="btn btn-ghost btn-sm sp-toggle" data-id="${p.id}" data-active="${p.active}">${p.active ? '📴' : '📡'}</button>
                            <button class="btn btn-danger btn-sm sp-del" data-id="${p.id}">✕</button>
                        </div>
                    </div>
                </div>
            </div>
        `).join('');

        list.querySelectorAll('.sp-link').forEach(b => b.addEventListener('click', async () => {
            b.disabled = true; b.textContent = '⏳';
            const res = await API.post(`/admin/stripe/products/${b.dataset.id}/checkout-link`);
            b.disabled = false; b.textContent = '🔗';
            if (res?.checkout_url) {
                await navigator.clipboard?.writeText(res.checkout_url);
                Toast.success('Checkout-Link kopiert!');
            } else { Toast.error(res?.message || 'Stripe nicht konfiguriert'); }
        }));
        list.querySelectorAll('.sp-toggle').forEach(b => b.addEventListener('click', async () => {
            await API.patch(`/admin/stripe/products/${b.dataset.id}`, { active: b.dataset.active === '1' ? 0 : 1 });
            Toast.success('Status geändert'); load();
        }));
        list.querySelectorAll('.sp-del').forEach(b => b.addEventListener('click', async () => {
            if (!confirm('Produkt löschen?')) return;
            await API.del(`/admin/stripe/products/${b.dataset.id}`);
            Toast.success('Gelöscht'); load();
        }));
    }

    document.getElementById('add-sp-btn').addEventListener('click', () => openProductModal(null, load));
    load();
}

function openProductModal(existing, onSave) {
    const isEdit = !!existing;
    const m = document.createElement('div'); m.className = 'modal-overlay';
    m.innerHTML = `<div class="modal" style="max-width:540px;">
        <div class="modal-header"><h3>${isEdit ? '✏️ Produkt bearbeiten' : '💳 Neues Stripe-Produkt'}</h3><button class="btn btn-ghost btn-sm" id="sp-close">✕</button></div>
        <div class="modal-body">
            <div class="form-group"><label class="form-label">Produktname *</label>
                <input class="form-input" id="sp-name" value="${H.esc(existing?.name || '')}" placeholder="z.B. Premium Mitgliedschaft"></div>
            <div class="form-group"><label class="form-label">Beschreibung</label>
                <input class="form-input" id="sp-desc" value="${H.esc(existing?.description || '')}" placeholder="Kurze Beschreibung"></div>
            <div class="form-row">
                <div class="form-group"><label class="form-label">Preis (EUR) *</label>
                    <input class="form-input" type="number" id="sp-price" step="0.01" min="0.50" value="${existing?.price_eur || ''}" placeholder="49.00"></div>
                <div class="form-group"><label class="form-label">Zahlungsart</label>
                    <select class="form-select" id="sp-billing">
                        <option value="one_time" ${existing?.billing_type !== 'recurring' ? 'selected' : ''}>💶 Einmalig</option>
                        <option value="recurring" ${existing?.billing_type === 'recurring' ? 'selected' : ''}>🔄 Abo (wiederkehrend)</option>
                    </select></div>
            </div>
            <div class="form-group ${existing?.billing_type !== 'recurring' ? 'hidden' : ''}" id="sp-interval-wrap">
                <label class="form-label">Abo-Intervall</label>
                <select class="form-select" id="sp-interval">
                    <option value="month" ${existing?.billing_interval !== 'year' ? 'selected' : ''}>Monatlich</option>
                    <option value="year" ${existing?.billing_interval === 'year' ? 'selected' : ''}>Jährlich</option>
                </select></div>
            <div style="margin:16px 0 8px;padding-top:12px;border-top:2px solid var(--border,#E5E7EB);"><strong class="text-sm">⚡ Aktion nach Kauf</strong></div>
            <div class="form-group"><label class="form-label">Was passiert nach dem Kauf?</label>
                <select class="form-select" id="sp-action">
                    <option value="access_level" ${existing?.action_type === 'access_level' ? 'selected' : ''}>🔓 Zugangslevel ändern</option>
                    <option value="credits" ${existing?.action_type === 'credits' ? 'selected' : ''}>💰 Credits gutschreiben</option>
                    <option value="coaching" ${existing?.action_type === 'coaching' ? 'selected' : ''}>🧠 Coaching-Session erstellen</option>
                    <option value="course" ${existing?.action_type === 'course' ? 'selected' : ''}>📚 Kurs freischalten</option>
                    <option value="webinar" ${existing?.action_type === 'webinar' ? 'selected' : ''}>🎥 Webinar freischalten</option>
                </select></div>
            <div class="form-group" id="sp-value-wrap">
                <label class="form-label" id="sp-value-label">Wert</label>
                <input class="form-input" id="sp-value" value="${H.esc(existing?.action_value || '')}" placeholder="">
                <div class="form-hint" id="sp-value-hint"></div></div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" id="sp-cancel">Abbrechen</button>
            <button class="btn btn-primary" id="sp-save">${isEdit ? 'Speichern' : '💳 Produkt erstellen'}</button>
        </div>
    </div>`;
    document.body.appendChild(m);

    const close = () => document.body.removeChild(m);
    m.querySelector('#sp-close').onclick = close;
    m.querySelector('#sp-cancel').onclick = close;
    m.addEventListener('click', e => { if (e.target === m) close(); });

    // Billing toggle
    m.querySelector('#sp-billing').addEventListener('change', e => {
        m.querySelector('#sp-interval-wrap').classList.toggle('hidden', e.target.value !== 'recurring');
    });

    // Action-Wert Hints
    function updateHints() {
        const action = m.querySelector('#sp-action').value;
        const label = m.querySelector('#sp-value-label');
        const hint = m.querySelector('#sp-value-hint');
        const input = m.querySelector('#sp-value');
        switch (action) {
            case 'access_level':
                label.textContent = 'Neues Zugangslevel';
                input.placeholder = 'premium';
                hint.textContent = 'z.B. free, member, premium';
                break;
            case 'credits':
                label.textContent = 'Anzahl Credits';
                input.placeholder = '100';
                hint.textContent = 'Werden dem Konto gutgeschrieben';
                break;
            case 'coaching':
                label.textContent = 'Coach User-ID (optional)';
                input.placeholder = 'Leer = Admin';
                hint.textContent = 'Automatisch Coach-Session erstellen';
                break;
            case 'course':
                label.textContent = 'Kurs-ID';
                input.placeholder = '1';
                hint.textContent = 'ID des Kurses der freigeschaltet wird';
                break;
            case 'webinar':
                label.textContent = 'Webinar-ID';
                input.placeholder = '1';
                hint.textContent = 'ID des Webinars das freigeschaltet wird';
                break;
        }
    }
    m.querySelector('#sp-action').addEventListener('change', updateHints);
    updateHints();

    // Save
    m.querySelector('#sp-save').addEventListener('click', async () => {
        const name = m.querySelector('#sp-name').value.trim();
        const price = parseFloat(m.querySelector('#sp-price').value);
        if (!name || !price || price <= 0) { Toast.error('Name und Preis erforderlich'); return; }

        const payload = {
            name, price_eur: price,
            description: m.querySelector('#sp-desc').value.trim(),
            billing_type: m.querySelector('#sp-billing').value,
            billing_interval: m.querySelector('#sp-interval').value,
            action_type: m.querySelector('#sp-action').value,
            action_value: m.querySelector('#sp-value').value.trim(),
        };

        const btn = m.querySelector('#sp-save');
        btn.disabled = true; btn.innerHTML = '<span class="spinner-sm"></span>';

        let res;
        if (isEdit) {
            res = await API.patch(`/admin/stripe/products/${existing.id}`, payload);
        } else {
            res = await API.post('/admin/stripe/products', payload);
        }

        if (res) {
            Toast.success(isEdit ? 'Produkt aktualisiert!' : (res.stripe_synced ? 'Produkt erstellt & bei Stripe angelegt!' : 'Produkt erstellt! (Stripe-Sync ausstehend — Keys prüfen)'));
            close();
            onSave?.();
        } else {
            btn.disabled = false; btn.textContent = isEdit ? 'Speichern' : '💳 Produkt erstellen';
        }
    });
}

Router.add('/admin/stripe/products', PageAdminStripeProducts, { auth: true, admin: true });
