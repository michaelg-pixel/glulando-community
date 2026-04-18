/**
 * glulando — SuperAdmin Features Catalog + Launches v1.0
 *
 * Erweitert superadmin-features.js um:
 *  - Katalog-Tab: Feature-Definitionen editieren (Preis, Digistore-Produkt-ID)
 *  - Launches-Tab: Launch-Cohorts mit Preview + Rollout-Button
 */

function renderCatalogTab(catalog) {
    const c = document.getElementById('feat-content');
    const byCat = {};
    catalog.forEach(f => { (byCat[f.category] = byCat[f.category] || []).push(f); });

    c.innerHTML = `<div class="card mb-3" style="padding:12px 16px;border-left:4px solid #0F6E56;">
        <div style="font-size:13px;color:var(--text-secondary);">
            Pflege hier Preise und Digistore24-Produkt-IDs. Wenn die Produkte in Digistore24 angelegt sind, trägst du die IDs hier ein — der Webhook schaltet dann automatisch frei.
        </div>
    </div>
    <div id="catalog-list">${Object.entries(FEAT_CAT).map(([catKey, catMeta]) => {
        const items = byCat[catKey];
        if (!items || !items.length) return '';
        return `<div style="margin-bottom:16px;">
            <div style="display:flex;align-items:center;gap:8px;padding:8px 0;margin-bottom:6px;">
                <span style="width:8px;height:8px;border-radius:50%;background:${catMeta.color};"></span>
                <span style="font-size:14px;font-weight:500;">${catMeta.icon} ${catMeta.label}</span>
                <span style="color:var(--text-tertiary);font-size:12px;">${items.length}</span>
            </div>
            ${items.map(f => _renderCatalogRow(f)).join('')}
        </div>`;
    }).join('')}</div>`;

    c.querySelectorAll('.cat-row').forEach(row => {
        const saveBtn = row.querySelector('.cat-save');
        saveBtn.addEventListener('click', async () => {
            const key = row.dataset.key;
            const pid = row.querySelector('.cat-pid').value.trim();
            const price = row.querySelector('.cat-price').value.trim();
            saveBtn.disabled = true; saveBtn.textContent = '⏳';
            const payload = { feature_key: key };
            payload.digistore_product_id = pid || null;
            payload.price_eur = price ? parseFloat(price) : null;
            const res = await API.patch('/superadmin/features/catalog', payload);
            saveBtn.disabled = false; saveBtn.textContent = '💾';
            if (res) Toast.success('Gespeichert');
        });
    });
}

function _renderCatalogRow(f) {
    const today = new Date().toISOString().slice(0,10);
    const future = f.available_from && f.available_from > today;
    const statusBadge = future
        ? `<span class="badge badge-info" style="font-size:10px;">📅 ab ${H.esc(f.available_from)}</span>`
        : '<span class="badge badge-success" style="font-size:10px;">✓ verfügbar</span>';
    const coreBadge = Number(f.is_core)===1 ? '<span class="badge badge-warning" style="font-size:10px;margin-left:4px;">Basis</span>' : '';
    const metaBadge = Number(f.is_meta)===1 ? '<span class="badge badge-premium" style="font-size:10px;margin-left:4px;">Meta</span>' : '';
    return `<div class="card cat-row mb-2" data-key="${f.feature_key}" style="padding:10px 12px;">
        <div style="display:flex;align-items:center;gap:8px;margin-bottom:8px;flex-wrap:wrap;">
            <span style="font-size:14px;font-weight:500;flex:1;min-width:180px;">${f.icon||''} ${H.esc(f.label)}</span>
            ${statusBadge}${coreBadge}${metaBadge}
        </div>
        <div style="font-size:11px;color:var(--text-tertiary);font-family:monospace;margin-bottom:8px;">${f.feature_key} · ${f.launch_cohort||'—'}</div>
        <div style="display:grid;grid-template-columns:1fr 1fr auto;gap:8px;align-items:end;">
            <div><label style="font-size:11px;color:var(--text-secondary);display:block;margin-bottom:2px;">Digistore24-Produkt-ID</label>
                <input class="form-input cat-pid" type="text" value="${H.esc(f.digistore_product_id||'')}" placeholder="z.B. 123456" style="width:100%;font-size:12px;padding:6px 8px;"></div>
            <div><label style="font-size:11px;color:var(--text-secondary);display:block;margin-bottom:2px;">Preis (EUR)</label>
                <input class="form-input cat-price" type="number" step="0.01" value="${f.price_eur||''}" placeholder="49.00" style="width:100%;font-size:12px;padding:6px 8px;"></div>
            <button class="btn btn-primary btn-sm cat-save" title="Speichern" style="padding:6px 12px;">💾</button>
        </div>
    </div>`;
}

async function renderLaunchesTab() {
    const c = document.getElementById('feat-content');
    c.innerHTML = '<div class="skeleton" style="height:300px;"></div>';
    const res = await API.get('/superadmin/features/launches');
    const cohorts = res?.cohorts || [];

    c.innerHTML = `<div class="card mb-3" style="padding:12px 16px;border-left:4px solid #BA7517;">
        <div style="font-size:13px;color:var(--text-secondary);">
            Klicke auf einen Launch für Preview (wer bekommt was?). Der Rollout-Button aktiviert Features für alle Käufer + Lifetime-Tenants in einem Schritt.
        </div>
    </div>
    <div id="launches-list">${cohorts.map(co => _renderLaunchCard(co)).join('')}</div>`;

    c.querySelectorAll('.launch-card').forEach(card => {
        const head = card.querySelector('.launch-head');
        head.addEventListener('click', async () => {
            const body = card.querySelector('.launch-body');
            const arrow = head.querySelector('.launch-arrow');
            if (body.dataset.loaded === '1') {
                const open = body.style.display !== 'none';
                body.style.display = open ? 'none' : 'block';
                arrow.textContent = open ? '+' : '−';
                return;
            }
            body.innerHTML = '<div class="skeleton" style="height:150px;margin:10px 0;"></div>';
            body.style.display = 'block';
            arrow.textContent = '−';
            const cohort = card.dataset.cohort;
            const preview = await API.get(`/superadmin/features/launch/${cohort}`);
            body.innerHTML = _renderLaunchPreview(preview, cohort);
            body.dataset.loaded = '1';
            _bindLaunchButton(body, cohort);
        });
    });
}

function _renderLaunchCard(co) {
    const readyCls = co.ready ? 'badge-success' : 'badge-warning';
    const readyTxt = co.ready ? '✓ bereit' : '⚠ unvollständig';
    const dateTxt = co.is_past ? `gelauncht am ${H.esc(co.launch_date)}`
        : co.is_today ? '🔴 HEUTE!'
        : co.days_until !== null ? `in ${co.days_until} Tagen (${H.esc(co.launch_date||'')})`
        : '—';
    return `<div class="card launch-card mb-2" data-cohort="${H.esc(co.launch_cohort)}" style="overflow:hidden;">
        <div class="launch-head" style="padding:12px 14px;display:flex;align-items:center;gap:12px;cursor:pointer;">
            <div style="flex:1;min-width:0;">
                <div style="font-size:14px;font-weight:500;">🚀 ${H.esc(co.launch_cohort)}</div>
                <div style="font-size:12px;color:var(--text-secondary);">${dateTxt} · ${co.feature_count} Features · ${co.with_product}/${co.feature_count} Produkt-IDs · ${co.with_price}/${co.feature_count} Preise</div>
            </div>
            <span class="badge ${readyCls}" style="font-size:10px;">${readyTxt}</span>
            <span class="launch-arrow" style="font-size:18px;color:var(--text-tertiary);width:16px;text-align:center;flex-shrink:0;">+</span>
        </div>
        <div class="launch-body" style="display:none;border-top:1px solid var(--border);padding:14px;"></div>
    </div>`;
}

function _renderLaunchPreview(p, cohort) {
    if (!p) return '<div class="text-muted">Keine Daten</div>';
    const features = p.features || [];
    const featsList = features.map(f => `<div style="padding:4px 0;font-size:12px;">${f.icon||''} ${H.esc(f.label)} <span style="color:var(--text-tertiary);font-family:monospace;font-size:11px;">${f.digistore_product_id||'—'}</span></div>`).join('');
    return `<div style="font-size:13px;margin-bottom:12px;">
        <div style="font-weight:500;margin-bottom:6px;">Features in dieser Cohort (${features.length})</div>
        ${featsList}
    </div>
    <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:8px;margin-bottom:12px;">
        <div style="background:var(--bg-secondary);padding:10px;border-radius:8px;text-align:center;">
            <div style="font-size:20px;font-weight:600;color:#0F6E56;">${p.buyers_count||0}</div>
            <div style="font-size:11px;color:var(--text-secondary);">💳 Käufer</div>
        </div>
        <div style="background:var(--bg-secondary);padding:10px;border-radius:8px;text-align:center;">
            <div style="font-size:20px;font-weight:600;color:#72243E;">${p.lifetime_count||0}</div>
            <div style="font-size:11px;color:var(--text-secondary);">♾️ Lifetime</div>
        </div>
        <div style="background:var(--bg-secondary);padding:10px;border-radius:8px;text-align:center;">
            <div style="font-size:20px;font-weight:600;color:var(--text-tertiary);">${p.pending_non_buyers||0}</div>
            <div style="font-size:11px;color:var(--text-secondary);">⏳ Ausstehend</div>
        </div>
    </div>
    <div style="display:flex;gap:8px;">
        <button class="btn btn-secondary launch-dryrun" data-cohort="${H.esc(cohort)}" style="flex:1;font-size:13px;">🧪 Dry-Run</button>
        <button class="btn btn-primary launch-rollout" data-cohort="${H.esc(cohort)}" style="flex:1;font-size:13px;">🚀 Jetzt launchen</button>
    </div>`;
}

function _bindLaunchButton(scope, cohort) {
    scope.querySelector('.launch-dryrun')?.addEventListener('click', async (e) => {
        const btn = e.target;
        btn.disabled = true; btn.textContent = '⏳...';
        const res = await API.post('/superadmin/features/launch', { launch_cohort: cohort, dry_run: true });
        btn.disabled = false; btn.textContent = '🧪 Dry-Run';
        if (res) {
            alert(`Dry-Run ${cohort}:\n\n${res.activated_buyers||0} Käufer würden aktiviert\n${res.activated_lifetime||0} Lifetime-Aktivierungen\n\nNichts wurde geändert.`);
        }
    });

    scope.querySelector('.launch-rollout')?.addEventListener('click', async (e) => {
        if (!confirm(`🚀 Launch "${cohort}" jetzt ausrollen?\n\nAlle Käufer + Lifetime-Tenants bekommen die Features aktiviert. Nicht-Käufer bleiben unberührt.\n\nFortfahren?`)) return;
        if (!confirm('Letzte Bestätigung — dieser Vorgang erzeugt Audit-Log-Einträge und kann nicht ungeschehen gemacht werden.')) return;
        const btn = e.target;
        btn.disabled = true; btn.textContent = '🚀 Launching...';
        const res = await API.post('/superadmin/features/launch', { launch_cohort: cohort });
        btn.disabled = false; btn.textContent = '🚀 Jetzt launchen';
        if (res) {
            Toast.success(`Launch erfolgreich: ${res.activated_buyers||0} Käufer + ${res.activated_lifetime||0} Lifetime aktiviert`);
            setTimeout(() => Router.navigate('/superadmin/features'), 1500);
        }
    });
}
