/**
 * admin-integrations-bunny-patch.js — Bunny.net Provider-spezifische Felder
 * Erweitert das Aktivierungsformular um Library ID, CDN Hostname, Collection ID
 * UPD 07.04.2026: Initial
 */
(function () {
    const BUNNY_PROVIDER_ID = 19;
    const BUNNY_NAME = 'Bunny.net';

    // ═══ Override toggleActivateForm für Bunny-spezifische Felder ═══
    const _origToggle = window.toggleActivateForm;

    window.toggleActivateForm = function (providerId, providerName, area) {
        const pid = parseInt(providerId);

        // Nicht-Bunny → Original aufrufen
        if (pid !== BUNNY_PROVIDER_ID && providerName !== BUNNY_NAME) {
            return _origToggle(providerId, providerName, area);
        }

        // Bunny-spezifisches Formular
        const formEl = document.getElementById('cat-form-' + providerId);
        if (formEl.style.display !== 'none') { formEl.style.display = 'none'; return; }
        area.querySelectorAll('.cat-inline-form').forEach(f => f.style.display = 'none');
        formEl.style.display = 'block';

        formEl.innerHTML = `
        <div style="margin-top:12px;padding-top:12px;border-top:1px solid var(--border);">
            <div class="card mb-3" style="background:var(--bg-secondary);border-radius:8px;">
                <div class="card-body" style="padding:10px 14px;">
                    <div class="text-sm">🐰 <strong>Bunny.net Stream</strong> — Die Daten findest du unter
                    <a href="https://dash.bunny.net" target="_blank" style="color:var(--primary);">dash.bunny.net</a>
                    → Deine Library → API</div>
                </div>
            </div>
            <div class="form-group mb-2">
                <label class="form-label text-sm">API-Key *</label>
                <input type="password" class="form-input" id="bunny-key-${providerId}" placeholder="Bunny Stream API Key">
                <div class="text-xs text-muted mt-1">🔒 AES-256 verschlüsselt</div>
            </div>
            <div class="form-group mb-2">
                <label class="form-label text-sm">Library ID *</label>
                <input class="form-input" id="bunny-lib-${providerId}" placeholder="z.B. 632700" inputmode="numeric">
                <div class="text-xs text-muted mt-1">Videobibliothek-ID aus dem Bunny Dashboard</div>
            </div>
            <div class="form-group mb-2">
                <label class="form-label text-sm">CDN Hostname *</label>
                <input class="form-input" id="bunny-cdn-${providerId}" placeholder="z.B. vz-xxxxx.b-cdn.net">
                <div class="text-xs text-muted mt-1">Dein CDN-Hostname für Video-Streaming</div>
            </div>
            <div class="form-group mb-2">
                <label class="form-label text-sm">Collection ID (optional)</label>
                <input class="form-input" id="bunny-col-${providerId}" placeholder="Video-Kategorie UUID">
                <div class="text-xs text-muted mt-1">Gruppiert hochgeladene Videos in einer Kategorie</div>
            </div>
            <div class="flex gap-2 flex-wrap">
                <button class="btn btn-primary btn-sm" id="bunny-save-${providerId}">🐰 Aktivieren</button>
                <button class="btn btn-ghost btn-sm" onclick="document.getElementById('cat-form-${providerId}').style.display='none'">Abbrechen</button>
            </div>
        </div>`;

        document.getElementById('bunny-save-' + providerId).addEventListener('click', async () => {
            const key = document.getElementById('bunny-key-' + providerId).value.trim();
            const libId = document.getElementById('bunny-lib-' + providerId).value.trim();
            const cdn = document.getElementById('bunny-cdn-' + providerId).value.trim();
            const colId = document.getElementById('bunny-col-' + providerId).value.trim();

            if (!key) { Toast.error('API-Key ist erforderlich.'); return; }
            if (!libId) { Toast.error('Library ID ist erforderlich.'); return; }
            if (!cdn) { Toast.error('CDN Hostname ist erforderlich.'); return; }

            const btn = document.getElementById('bunny-save-' + providerId);
            btn.disabled = true; btn.textContent = '⏳...';

            const configJson = { library_id: libId, cdn_hostname: cdn };
            if (colId) configJson.collection_id = colId;

            const res = await API.post('/admin/integrations', {
                provider_id: parseInt(providerId),
                api_key: key,
                config_json: configJson,
            });

            if (res) {
                Toast.success('Bunny.net aktiviert!');
                document.querySelector('#int-tabs .tab[data-tab="active"]')?.click();
            } else {
                btn.disabled = false; btn.textContent = '🐰 Aktivieren';
            }
        });
    };

    // ═══ Patch: Bunny-Config in Edit-Form anzeigen ═══
    const _origLoadTab = window.loadIntTab;
    if (_origLoadTab) {
        window.loadIntTab = async function (tab) {
            await _origLoadTab(tab);
            if (tab === 'active') patchBunnyEditButtons();
        };
    }

    function patchBunnyEditButtons() {
        // Warten bis DOM fertig
        setTimeout(() => {
            document.querySelectorAll('.edit-int').forEach(btn => {
                const clone = btn.cloneNode(true);
                btn.replaceWith(clone);
                clone.addEventListener('click', () => handleEditClick(clone));
            });
        }, 100);
    }

    async function handleEditClick(btn) {
        const id = btn.dataset.id;
        const formEl = document.getElementById('int-edit-' + id);
        if (!formEl) return;
        if (formEl.style.display !== 'none') { formEl.style.display = 'none'; return; }
        document.querySelectorAll('.int-inline-form').forEach(f => f.style.display = 'none');

        // Integration-Details laden
        const data = await API.get('/admin/integrations');
        const items = data?.integrations || [];
        const item = items.find(i => String(i.id) === String(id));
        const isBunny = item?.slug === 'bunny' || item?.name === 'Bunny.net';
        const cfg = item?.config_json || {};

        formEl.style.display = 'block';

        if (isBunny) {
            formEl.innerHTML = `
            <div style="margin-top:12px;padding-top:12px;border-top:1px solid var(--border);">
                <div class="form-group mb-2">
                    <label class="form-label text-sm">Neuer API-Key</label>
                    <input type="password" class="form-input" id="upd-key-${id}" placeholder="Neuen Key eingeben...">
                </div>
                <div class="form-group mb-2">
                    <label class="form-label text-sm">Library ID *</label>
                    <input class="form-input" id="upd-lib-${id}" value="${H.esc(cfg.library_id || '')}" placeholder="z.B. 632700">
                </div>
                <div class="form-group mb-2">
                    <label class="form-label text-sm">CDN Hostname *</label>
                    <input class="form-input" id="upd-cdn-${id}" value="${H.esc(cfg.cdn_hostname || '')}" placeholder="z.B. vz-xxxxx.b-cdn.net">
                </div>
                <div class="form-group mb-2">
                    <label class="form-label text-sm">Collection ID</label>
                    <input class="form-input" id="upd-col-${id}" value="${H.esc(cfg.collection_id || '')}" placeholder="Optional">
                </div>
                <div class="flex gap-2 flex-wrap">
                    <button class="btn btn-primary btn-sm" id="upd-save-${id}">🔒 Speichern</button>
                    <button class="btn btn-ghost btn-sm" onclick="document.getElementById('int-edit-${id}').style.display='none'">Abbrechen</button>
                </div>
            </div>`;

            document.getElementById('upd-save-' + id).addEventListener('click', async () => {
                const payload = {};
                const key = document.getElementById('upd-key-' + id).value.trim();
                const libId = document.getElementById('upd-lib-' + id).value.trim();
                const cdnHost = document.getElementById('upd-cdn-' + id).value.trim();
                const colId = document.getElementById('upd-col-' + id).value.trim();

                if (key) payload.api_key = key;

                const newConfig = { ...cfg };
                if (libId) newConfig.library_id = libId;
                if (cdnHost) newConfig.cdn_hostname = cdnHost;
                newConfig.collection_id = colId || null;
                payload.config_json = newConfig;

                if (!Object.keys(payload).length) { formEl.style.display = 'none'; return; }
                const btn = document.getElementById('upd-save-' + id);
                btn.disabled = true; btn.textContent = '⏳...';
                await API.patch('/admin/integrations/' + id, payload);
                Toast.success('Bunny.net aktualisiert!');
                loadIntTab('active');
            });
        } else {
            // Standard-Edit (wie Original)
            formEl.innerHTML = `
            <div style="margin-top:12px;padding-top:12px;border-top:1px solid var(--border);">
                <div class="form-group mb-2">
                    <label class="form-label text-sm">Neuer API-Key</label>
                    <input type="password" class="form-input" id="upd-key-${id}" placeholder="Neuen Key eingeben...">
                </div>
                <div class="flex gap-2 flex-wrap">
                    <button class="btn btn-primary btn-sm" id="upd-save-${id}">🔒 Speichern</button>
                    <button class="btn btn-ghost btn-sm" onclick="document.getElementById('int-edit-${id}').style.display='none'">Abbrechen</button>
                </div>
            </div>`;
            document.getElementById('upd-save-' + id).addEventListener('click', async () => {
                const key = document.getElementById('upd-key-' + id).value.trim();
                if (!key) { formEl.style.display = 'none'; return; }
                const btn = document.getElementById('upd-save-' + id);
                btn.disabled = true; btn.textContent = '⏳...';
                await API.patch('/admin/integrations/' + id, { api_key: key });
                Toast.success('Key gespeichert!'); loadIntTab('active');
            });
        }
    }
})();
