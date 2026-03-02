/**
 * glulando SPA — Admin Credit-Pakete Verwaltung
 * CRUD für Credit-Pakete + Gebührenberechnung Stripe vs Digistore24.
 *
 * Features:
 * - Pakete anzeigen, bearbeiten, erstellen, löschen
 * - Live-Kalkulation: Stripe-Netto vs Digistore24-Netto
 * - Badge-Text und Produkt-ID Verwaltung
 *
 * REGEL: Dateien unter 300 Zeilen!
 */

// Gebühren-Konstanten
const FEES = {
    stripe:     { pct: 0.029, fixed: 0.25, label: 'Stripe (2,9% + €0,25)' },
    digistore:  { pct: 0.079, fixed: 1.00, label: 'Digistore24 (7,9% + €1,00)' },
};

function calcNet(price, provider) {
    const f = FEES[provider];
    return Math.max(0, price - (price * f.pct + f.fixed));
}

function calcFee(price, provider) {
    const f = FEES[provider];
    return price * f.pct + f.fixed;
}

// ═══════════════════════════════════════════════════
// PAKETE TAB RENDERN
// ═══════════════════════════════════════════════════
async function renderPackages(area) {
    const data = await API.get('/admin/credits/packages');
    if (!data) { area.innerHTML = '<div class="text-muted">Fehler beim Laden.</div>'; return; }
    const packages = data.packages || [];
    const isDefault = data.is_default || false;

    area.innerHTML = `
    ${isDefault ? `
    <div class="card mb-3" style="border-left:4px solid var(--warning);">
        <div class="card-body">
            <strong>ℹ️ Standard-Pakete</strong> — Diese Pakete sind die Plattform-Defaults. 
            Klicke "Eigene Pakete erstellen" um sie anzupassen.
            <button class="btn btn-sm btn-primary ml-3" id="btn-copy-defaults" style="margin-left:12px;">
                ✏️ Eigene Pakete erstellen
            </button>
        </div>
    </div>` : ''}

    <div class="flex justify-between items-center mb-3">
        <div class="text-sm text-muted">
            ${packages.length} Pakete${isDefault ? ' (Standard)' : ' (eigene)'}
        </div>
        <button class="btn btn-sm btn-primary" id="btn-add-package">+ Neues Paket</button>
    </div>

    <div class="card mb-4">
        <div class="card-body" style="padding:0;overflow-x:auto;">
            <table style="width:100%;border-collapse:collapse;min-width:900px;" id="packages-table">
                <thead><tr style="background:var(--bg-secondary);">
                    <th style="padding:8px 10px;text-align:left;font-size:12px;">Name</th>
                    <th style="padding:8px 10px;text-align:center;font-size:12px;">Credits</th>
                    <th style="padding:8px 10px;text-align:right;font-size:12px;">Preis (€)</th>
                    <th style="padding:8px 10px;text-align:right;font-size:12px;">€/Credit</th>
                    <th style="padding:8px 10px;text-align:right;font-size:12px;color:#6772e5;">Stripe Netto</th>
                    <th style="padding:8px 10px;text-align:right;font-size:12px;color:#f5a623;">DS24 Netto</th>
                    <th style="padding:8px 10px;text-align:center;font-size:12px;">Badge</th>
                    <th style="padding:8px 10px;text-align:center;font-size:12px;">Aktiv</th>
                    <th style="padding:8px 10px;text-align:center;font-size:12px;">Aktionen</th>
                </tr></thead>
                <tbody>
                    ${packages.map(p => renderPackageRow(p, isDefault)).join('')}
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h3>💡 Gebühren-Vergleich</h3></div>
        <div class="card-body">
            <div class="text-sm text-muted mb-2">Was bleibt dir nach Abzug der Zahlungsanbieter-Gebühren?</div>
            <table style="width:100%;border-collapse:collapse;">
                <thead><tr style="background:var(--bg-secondary);">
                    <th style="padding:6px 10px;text-align:left;font-size:12px;">Paket</th>
                    <th style="padding:6px 10px;text-align:right;font-size:12px;">Brutto</th>
                    <th style="padding:6px 10px;text-align:right;font-size:12px;color:#6772e5;">Stripe Gebuehr</th>
                    <th style="padding:6px 10px;text-align:right;font-size:12px;color:#6772e5;">Stripe Netto</th>
                    <th style="padding:6px 10px;text-align:right;font-size:12px;color:#f5a623;">DS24 Gebuehr</th>
                    <th style="padding:6px 10px;text-align:right;font-size:12px;color:#f5a623;">DS24 Netto</th>
                    <th style="padding:6px 10px;text-align:right;font-size:12px;">Differenz</th>
                </tr></thead>
                <tbody>
                    ${packages.map(p => {
                        const price = parseFloat(p.price_eur);
                        const sf = calcFee(price, 'stripe');
                        const df = calcFee(price, 'digistore');
                        const sn = calcNet(price, 'stripe');
                        const dn = calcNet(price, 'digistore');
                        return `<tr style="border-bottom:1px solid var(--border);">
                            <td style="padding:6px 10px;font-size:13px;font-weight:600;">${H.esc(p.name)}</td>
                            <td style="padding:6px 10px;text-align:right;font-size:13px;">€${price.toFixed(2)}</td>
                            <td style="padding:6px 10px;text-align:right;font-size:13px;color:#6772e5;">-€${sf.toFixed(2)}</td>
                            <td style="padding:6px 10px;text-align:right;font-size:13px;font-weight:600;color:#6772e5;">€${sn.toFixed(2)}</td>
                            <td style="padding:6px 10px;text-align:right;font-size:13px;color:#f5a623;">-€${df.toFixed(2)}</td>
                            <td style="padding:6px 10px;text-align:right;font-size:13px;font-weight:600;color:#f5a623;">€${dn.toFixed(2)}</td>
                            <td style="padding:6px 10px;text-align:right;font-size:13px;color:var(--success);font-weight:600;">
                                +€${(sn - dn).toFixed(2)} Stripe
                            </td>
                        </tr>`;
                    }).join('')}
                </tbody>
            </table>
        </div>
    </div>`;

    // Event Handlers
    attachPackageHandlers(isDefault, area);
}

function renderPackageRow(p, isDefault) {
    const price = parseFloat(p.price_eur);
    const credits = parseInt(p.credits);
    const perCredit = credits > 0 ? (price / credits).toFixed(3) : '0';
    const sn = calcNet(price, 'stripe');
    const dn = calcNet(price, 'digistore');

    return `
    <tr style="border-bottom:1px solid var(--border);" data-id="${p.id}">
        <td style="padding:8px 10px;">
            <input type="text" class="pkg-name" value="${H.esc(p.name)}" ${isDefault ? 'disabled' : ''}
                   style="width:100px;padding:4px;border:1px solid var(--border);border-radius:4px;font-size:13px;font-weight:600;">
        </td>
        <td style="padding:8px 10px;text-align:center;">
            <input type="number" class="pkg-credits" value="${credits}" min="1" ${isDefault ? 'disabled' : ''}
                   style="width:70px;text-align:center;padding:4px;border:1px solid var(--border);border-radius:4px;font-size:14px;font-weight:600;">
        </td>
        <td style="padding:8px 10px;text-align:right;">
            <input type="number" class="pkg-price" value="${price.toFixed(2)}" min="0.01" step="0.01" ${isDefault ? 'disabled' : ''}
                   style="width:80px;text-align:right;padding:4px;border:1px solid var(--border);border-radius:4px;font-size:13px;">
        </td>
        <td style="padding:8px 10px;text-align:right;font-size:12px;color:var(--text-secondary);" class="pkg-per-credit">€${perCredit}</td>
        <td style="padding:8px 10px;text-align:right;font-size:13px;color:#6772e5;font-weight:500;" class="pkg-stripe-net">€${sn.toFixed(2)}</td>
        <td style="padding:8px 10px;text-align:right;font-size:13px;color:#f5a623;font-weight:500;" class="pkg-ds24-net">€${dn.toFixed(2)}</td>
        <td style="padding:8px 10px;text-align:center;">
            <input type="text" class="pkg-badge" value="${H.esc(p.badge_text || '')}" placeholder="-" ${isDefault ? 'disabled' : ''}
                   style="width:100px;text-align:center;padding:4px;border:1px solid var(--border);border-radius:4px;font-size:11px;">
        </td>
        <td style="padding:8px 10px;text-align:center;">
            <span class="badge" style="background:${p.active ? 'var(--success)' : 'var(--danger)'};color:#fff;font-size:11px;">
                ${p.active ? 'Ja' : 'Nein'}
            </span>
        </td>
        <td style="padding:8px 10px;text-align:center;">
            ${isDefault ? '<span class="text-xs text-muted">Standard</span>' : `
                <button class="btn btn-ghost btn-sm pkg-save" data-id="${p.id}" style="font-size:12px;padding:2px 6px;" disabled>💾</button>
                <button class="btn btn-ghost btn-sm pkg-delete" data-id="${p.id}" style="font-size:12px;padding:2px 6px;">🗑️</button>
            `}
        </td>
    </tr>`;
}

function attachPackageHandlers(isDefault, area) {
    // Copy defaults → eigene Pakete
    const copyBtn = document.getElementById('btn-copy-defaults');
    if (copyBtn) {
        copyBtn.addEventListener('click', async () => {
            copyBtn.disabled = true; copyBtn.textContent = '⏳ Kopiere...';
            const data = await API.get('/admin/credits/packages');
            const defaults = data?.packages || [];
            let created = 0;
            for (const pkg of defaults) {
                const res = await API.post('/admin/credits/packages', {
                    name: pkg.name, credits: parseInt(pkg.credits), price_eur: parseFloat(pkg.price_eur),
                    badge_text: pkg.badge_text || null, stripe_price_id: pkg.stripe_price_id || null,
                });
                if (res) created++;
            }
            Toast.success(`${created} Pakete erstellt. Du kannst sie jetzt bearbeiten.`);
            renderPackages(area);
        });
    }

    // Add new package
    document.getElementById('btn-add-package')?.addEventListener('click', () => {
        showPackageModal(null, area);
    });

    if (isDefault) return; // Keine Edit-Handler für Defaults

    // Live update per-credit & net prices on input change
    document.querySelectorAll('.pkg-credits, .pkg-price').forEach(inp => {
        inp.addEventListener('input', () => {
            const row = inp.closest('tr');
            const credits = parseInt(row.querySelector('.pkg-credits').value) || 1;
            const price = parseFloat(row.querySelector('.pkg-price').value) || 0;
            row.querySelector('.pkg-per-credit').textContent = '€' + (price / credits).toFixed(3);
            row.querySelector('.pkg-stripe-net').textContent = '€' + calcNet(price, 'stripe').toFixed(2);
            row.querySelector('.pkg-ds24-net').textContent = '€' + calcNet(price, 'digistore').toFixed(2);
            row.querySelector('.pkg-save').disabled = false;
        });
    });

    // Enable save on any field change
    document.querySelectorAll('.pkg-name, .pkg-badge').forEach(inp => {
        inp.addEventListener('input', () => {
            const row = inp.closest('tr');
            row.querySelector('.pkg-save').disabled = false;
        });
    });

    // Save
    document.querySelectorAll('.pkg-save').forEach(btn => {
        btn.addEventListener('click', async () => {
            const id = btn.dataset.id;
            const row = btn.closest('tr');
            const payload = {
                name: row.querySelector('.pkg-name').value.trim(),
                credits: parseInt(row.querySelector('.pkg-credits').value),
                price_eur: parseFloat(row.querySelector('.pkg-price').value),
                badge_text: row.querySelector('.pkg-badge').value.trim() || null,
            };
            if (!payload.name || payload.credits < 1 || payload.price_eur <= 0) {
                Toast.error('Name, Credits (>0) und Preis (>0) erforderlich.'); return;
            }
            btn.disabled = true; btn.textContent = '⏳';
            const res = await API.patch(`/admin/credits/packages/${id}`, payload);
            if (res) Toast.success(`"${payload.name}" gespeichert!`);
            btn.textContent = '💾'; btn.disabled = true;
        });
    });

    // Delete
    document.querySelectorAll('.pkg-delete').forEach(btn => {
        btn.addEventListener('click', async () => {
            const id = btn.dataset.id;
            const name = btn.closest('tr').querySelector('.pkg-name').value;
            if (!confirm(`Paket "${name}" wirklich loeschen?`)) return;
            await API.del(`/admin/credits/packages/${id}`);
            Toast.success('Paket geloescht.');
            renderPackages(area);
        });
    });
}

// ═══════════════════════════════════════════════════
// MODAL: NEUES PAKET ERSTELLEN
// ═══════════════════════════════════════════════════
function showPackageModal(pkg, area) {
    const existing = document.getElementById('pkg-modal');
    if (existing) existing.remove();

    const modal = document.createElement('div');
    modal.id = 'pkg-modal';
    modal.className = 'modal-overlay';
    modal.innerHTML = `
    <div class="modal" style="max-width:420px;">
        <div class="modal-header"><h3>➕ Neues Credit-Paket</h3>
            <button class="modal-close" id="pkg-modal-close">&times;</button>
        </div>
        <div class="modal-body">
            <div class="form-group mb-3">
                <label class="form-label">Name</label>
                <input type="text" id="pkg-m-name" class="form-input" placeholder="z.B. Premium" value="${pkg?.name || ''}">
            </div>
            <div class="form-group mb-3">
                <label class="form-label">Credits</label>
                <input type="number" id="pkg-m-credits" class="form-input" min="1" value="${pkg?.credits || 500}" placeholder="500">
            </div>
            <div class="form-group mb-3">
                <label class="form-label">Preis (€)</label>
                <input type="number" id="pkg-m-price" class="form-input" min="0.01" step="0.01" value="${pkg?.price_eur || '39.00'}" placeholder="39.00">
            </div>
            <div class="form-group mb-3">
                <label class="form-label">Badge-Text (optional)</label>
                <input type="text" id="pkg-m-badge" class="form-input" placeholder="z.B. Beliebteste Wahl" value="${pkg?.badge_text || ''}">
            </div>
            <div id="pkg-m-preview" class="text-sm text-muted mb-3"></div>
            <button class="btn btn-primary w-full" id="pkg-m-save">Paket erstellen</button>
        </div>
    </div>`;
    document.body.appendChild(modal);

    const updatePreview = () => {
        const c = parseInt(document.getElementById('pkg-m-credits').value) || 0;
        const p = parseFloat(document.getElementById('pkg-m-price').value) || 0;
        const sn = calcNet(p, 'stripe');
        const dn = calcNet(p, 'digistore');
        document.getElementById('pkg-m-preview').innerHTML = c > 0 && p > 0
            ? `€${(p/c).toFixed(3)}/Credit | <span style="color:#6772e5;">Stripe: €${sn.toFixed(2)} netto</span> | <span style="color:#f5a623;">DS24: €${dn.toFixed(2)} netto</span>`
            : '';
    };
    document.getElementById('pkg-m-credits').addEventListener('input', updatePreview);
    document.getElementById('pkg-m-price').addEventListener('input', updatePreview);
    updatePreview();

    document.getElementById('pkg-modal-close').addEventListener('click', () => modal.remove());
    modal.addEventListener('click', (e) => { if (e.target === modal) modal.remove(); });

    document.getElementById('pkg-m-save').addEventListener('click', async () => {
        const payload = {
            name: document.getElementById('pkg-m-name').value.trim(),
            credits: parseInt(document.getElementById('pkg-m-credits').value),
            price_eur: parseFloat(document.getElementById('pkg-m-price').value),
            badge_text: document.getElementById('pkg-m-badge').value.trim() || null,
        };
        if (!payload.name || payload.credits < 1 || payload.price_eur <= 0) {
            Toast.error('Alle Felder ausfuellen.'); return;
        }
        const res = await API.post('/admin/credits/packages', payload);
        if (res) { Toast.success('Paket erstellt!'); modal.remove(); renderPackages(area); }
    });
}
