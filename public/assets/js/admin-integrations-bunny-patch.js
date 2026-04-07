/**
 * admin-integrations-bunny-patch.js — Bunny.net Provider-spezifische Felder
 * v2: Non-destructive patch — original edit buttons bleiben intakt
 * Nur Bunny-Aktivierung wird überschrieben, Edit nutzt Event Delegation
 * UPD 07.04.2026
 */
(function () {
    const BUNNY_PID = '19';

    // ═══ 1. Katalog: Bunny-Aktivierung mit extra Feldern ═══
    const _origToggle = window.toggleActivateForm;
    window.toggleActivateForm = function (providerId, providerName, area) {
        if (String(providerId) !== BUNNY_PID) {
            return _origToggle(providerId, providerName, area);
        }
        const formEl = document.getElementById('cat-form-' + providerId);
        if (!formEl) return;
        if (formEl.style.display !== 'none') { formEl.style.display = 'none'; return; }
        area.querySelectorAll('.cat-inline-form').forEach(f => f.style.display = 'none');
        formEl.style.display = 'block';
        formEl.innerHTML = buildBunnyForm(providerId, {}, true);
        bindBunnySave(providerId, formEl, true);
    };

    // ═══ 2. Active-Tab: Bunny-Edit mit config_json Feldern ═══
    // Event delegation auf den Tab-Content — kein Button-Cloning nötig
    document.addEventListener('click', async (e) => {
        const editBtn = e.target.closest('.edit-int');
        if (!editBtn) return;

        // Prüfe ob die Card "Bunny.net" oder "🐰" enthält
        const card = editBtn.closest('.card');
        if (!card) return;
        const cardText = card.textContent || '';
        if (!cardText.includes('Bunny.net') && !cardText.includes('🐰')) return;

        // Bunny erkannt — eigenes Edit-Formular
        e.stopImmediatePropagation();
        const id = editBtn.dataset.id;
        const formEl = document.getElementById('int-edit-' + id);
        if (!formEl) return;

        if (formEl.style.display !== 'none') {
            formEl.style.display = 'none'; return;
        }
        document.querySelectorAll('.int-inline-form').forEach(f => f.style.display = 'none');

        // config_json laden (einmaliger API-Call)
        formEl.style.display = 'block';
        formEl.innerHTML = '<div class="text-center py-2"><span class="spinner-sm"></span></div>';
        const data = await API.get('/admin/integrations');
        const item = (data?.integrations || []).find(i => String(i.id) === String(id));
        const cfg = item?.config_json || {};

        formEl.innerHTML = buildBunnyForm(id, cfg, false);
        bindBunnySave(id, formEl, false, cfg);
    }, true); // useCapture = true → fängt Event VOR dem Original-Handler

    // ═══ Formular-Builder ═══
    function buildBunnyForm(id, cfg, isNew) {
        const keyLabel = isNew ? 'API-Key *' : 'Neuer API-Key';
        const keyPlaceholder = isNew ? 'Bunny Stream API Key' : 'Leer lassen = unverändert';
        const saveLabel = isNew ? '🐰 Aktivieren' : '🔒 Speichern';
        return `
        <div style="margin-top:12px;padding-top:12px;border-top:1px solid var(--border);">
            <div class="card mb-3" style="background:var(--bg-secondary);border-radius:8px;">
                <div class="card-body" style="padding:10px 14px;">
                    <div class="text-sm">🐰 <strong>Bunny.net Stream</strong> — Daten findest du unter
                    <a href="https://dash.bunny.net" target="_blank" style="color:var(--primary);">dash.bunny.net</a>
                    → Library → API</div>
                </div>
            </div>
            <div class="form-group mb-2">
                <label class="form-label text-sm">${keyLabel}</label>
                <input type="password" class="form-input" id="bf-key-${id}" placeholder="${keyPlaceholder}">
            </div>
            <div class="form-group mb-2">
                <label class="form-label text-sm">Library ID *</label>
                <input class="form-input" id="bf-lib-${id}" value="${H.esc(cfg.library_id || '')}" placeholder="z.B. 632700" inputmode="numeric">
            </div>
            <div class="form-group mb-2">
                <label class="form-label text-sm">CDN Hostname *</label>
                <input class="form-input" id="bf-cdn-${id}" value="${H.esc(cfg.cdn_hostname || '')}" placeholder="z.B. vz-xxxxx.b-cdn.net">
            </div>
            <div class="form-group mb-2">
                <label class="form-label text-sm">Collection ID (optional)</label>
                <input class="form-input" id="bf-col-${id}" value="${H.esc(cfg.collection_id || '')}" placeholder="Video-Kategorie UUID">
            </div>
            <div class="flex gap-2 flex-wrap">
                <button class="btn btn-primary btn-sm" id="bf-save-${id}">${saveLabel}</button>
                <button class="btn btn-ghost btn-sm bf-cancel" data-id="${id}">Abbrechen</button>
            </div>
        </div>`;
    }

    // ═══ Save-Handler ═══
    function bindBunnySave(id, formEl, isNew, existingCfg) {
        formEl.querySelector('.bf-cancel')?.addEventListener('click', () => {
            const target = isNew
                ? document.getElementById('cat-form-' + id)
                : document.getElementById('int-edit-' + id);
            if (target) target.style.display = 'none';
        });

        document.getElementById('bf-save-' + id)?.addEventListener('click', async () => {
            const key = document.getElementById('bf-key-' + id).value.trim();
            const libId = document.getElementById('bf-lib-' + id).value.trim();
            const cdn = document.getElementById('bf-cdn-' + id).value.trim();
            const colId = document.getElementById('bf-col-' + id).value.trim();

            if (isNew && !key) { Toast.error('API-Key erforderlich.'); return; }
            if (!libId) { Toast.error('Library ID erforderlich.'); return; }
            if (!cdn) { Toast.error('CDN Hostname erforderlich.'); return; }

            const btn = document.getElementById('bf-save-' + id);
            btn.disabled = true; btn.textContent = '⏳...';

            const configJson = { library_id: libId, cdn_hostname: cdn };
            if (colId) configJson.collection_id = colId;

            if (isNew) {
                const res = await API.post('/admin/integrations', {
                    provider_id: parseInt(id), api_key: key, config_json: configJson,
                });
                if (res) {
                    Toast.success('Bunny.net aktiviert!');
                    document.querySelector('#int-tabs .tab[data-tab="active"]')?.click();
                } else { btn.disabled = false; btn.textContent = '🐰 Aktivieren'; }
            } else {
                const payload = { config_json: { ...(existingCfg || {}), ...configJson } };
                if (key) payload.api_key = key;
                await API.patch('/admin/integrations/' + id, payload);
                Toast.success('Bunny.net aktualisiert!');
                if (typeof loadIntTab === 'function') loadIntTab('active');
            }
        });
    }
})();
