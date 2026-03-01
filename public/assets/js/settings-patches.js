/**
 * glulando SPA — Settings Patches v1
 * Erweitert die Settings-Seite OHNE admin-pages.js zu vergroessern.
 * 
 * Patches:
 * 1. Branding-Tab: Logo-Upload Button statt nur URL
 * 2. API-Keys Tab: Bunny Library-ID, CDN-URL, Stripe Webhook Secret
 * 3. API-Keys Tab: Zahlungsanbieter-Sektion (Stripe + Digistore komplett)
 *
 * Laedt NACH admin-pages.js, patcht die renderSettingsTab Funktion.
 * 
 * REGEL: Dateien unter 300 Zeilen halten!
 */

// Warten bis Settings-Seite gerendert wird, dann patchen
const _settingsObserver = new MutationObserver(() => {
    patchBrandingTab();
    patchApiKeysTab();
});

// Observer auf #settings-content starten wenn vorhanden
function initSettingsPatches() {
    const sc = document.getElementById('settings-content');
    if (sc) {
        _settingsObserver.observe(sc, { childList: true });
        patchBrandingTab();
        patchApiKeysTab();
    }
}

// Bei jeder Navigation pruefen
if (typeof Router !== 'undefined') {
    const _origNavigate = Router.navigate?.bind(Router);
    // Fallback: einfach periodic check
    setInterval(() => {
        if (location.pathname === '/admin/settings') initSettingsPatches();
    }, 500);
}

// ═══════════════════════════════════════════════════
// PATCH 1: Branding-Tab — Logo Upload Button
// ═══════════════════════════════════════════════════
function patchBrandingTab() {
    const logoInput = document.getElementById('brand-logo');
    if (!logoInput || logoInput.dataset.patched) return;
    logoInput.dataset.patched = '1';

    // Upload-Button neben URL-Input einfuegen
    const wrapper = logoInput.parentElement;
    if (!wrapper) return;

    // Input in Flex-Container wrappen
    logoInput.style.flex = '1';
    const flexDiv = document.createElement('div');
    flexDiv.className = 'flex gap-2 items-center';
    wrapper.insertBefore(flexDiv, logoInput);
    flexDiv.appendChild(logoInput);

    // Upload-Button
    const uploadLabel = document.createElement('label');
    uploadLabel.className = 'btn btn-secondary btn-sm';
    uploadLabel.style.cssText = 'cursor:pointer;white-space:nowrap;';
    uploadLabel.innerHTML = '📁 Logo hochladen';
    const fileInput = document.createElement('input');
    fileInput.type = 'file';
    fileInput.accept = 'image/*';
    fileInput.style.display = 'none';
    uploadLabel.appendChild(fileInput);
    flexDiv.appendChild(uploadLabel);

    // Preview
    const preview = document.createElement('div');
    preview.id = 'logo-upload-preview';
    preview.style.marginTop = '8px';
    if (logoInput.value) {
        preview.innerHTML = `<img src="${logoInput.value}" style="max-height:60px;border-radius:8px;">`;
    }
    wrapper.appendChild(preview);

    // Upload-Handler
    fileInput.addEventListener('change', async (e) => {
        const file = e.target.files[0];
        if (!file) return;
        preview.innerHTML = '<span class="text-sm text-muted">⏳ Hochladen...</span>';
        try {
            const result = await AdminUpload.image(file, 'logo');
            logoInput.value = result.url;
            preview.innerHTML = `<img src="${result.url}" style="max-height:60px;border-radius:8px;">`;
            // Vorschau aktualisieren
            const previewImg = document.querySelector('#preview-name')?.parentElement?.querySelector('img');
            if (previewImg) previewImg.src = result.url;
            Toast.success('Logo hochgeladen!');
        } catch (err) {
            preview.innerHTML = `<span class="text-sm" style="color:var(--danger);">❌ ${err.message}</span>`;
        }
    });
}

// ═══════════════════════════════════════════════════
// PATCH 2: API-Keys Tab — Fehlende Felder
// ═══════════════════════════════════════════════════
function patchApiKeysTab() {
    const saveBtn = document.getElementById('save-api-keys');
    if (!saveBtn || saveBtn.dataset.patched) return;
    saveBtn.dataset.patched = '1';

    // Bunny-Felder nach bunny_api_key einfuegen
    const bunnyKeyInput = document.getElementById('key-bunny_api_key');
    if (bunnyKeyInput) {
        const bunnyGroup = bunnyKeyInput.closest('.form-group');
        if (bunnyGroup && !document.getElementById('key-bunny_library_id')) {
            // Library ID
            const libDiv = document.createElement('div');
            libDiv.className = 'form-group';
            libDiv.innerHTML = `
                <label class="form-label">Bunny.net Library ID</label>
                <input class="form-input" id="key-bunny_library_id" type="text" placeholder="z.B. 123456">
                <div class="form-hint">Unter Bunny → Stream → Library → ID</div>`;
            bunnyGroup.after(libDiv);

            // CDN URL
            const cdnDiv = document.createElement('div');
            cdnDiv.className = 'form-group';
            cdnDiv.innerHTML = `
                <label class="form-label">Bunny CDN URL</label>
                <input class="form-input" id="key-bunny_cdn_url" type="text" placeholder="https://dein-name.b-cdn.net">
                <div class="form-hint">Deine CDN Pull Zone URL</div>`;
            libDiv.after(cdnDiv);
        }
    }

    // Stripe Webhook Secret nach stripe_secret_key
    const stripeKeyInput = document.getElementById('key-stripe_secret_key');
    if (stripeKeyInput) {
        const stripeGroup = stripeKeyInput.closest('.form-group');
        if (stripeGroup && !document.getElementById('key-stripe_publishable_key')) {
            const pubDiv = document.createElement('div');
            pubDiv.className = 'form-group';
            pubDiv.innerHTML = `
                <label class="form-label">Stripe Publishable Key</label>
                <input class="form-input" id="key-stripe_publishable_key" type="text" placeholder="pk_live_...">
                <div class="form-hint">Fuer das Checkout-Formular (oeffentlicher Key)</div>`;
            stripeGroup.after(pubDiv);

            const whDiv = document.createElement('div');
            whDiv.className = 'form-group';
            whDiv.innerHTML = `
                <label class="form-label">Stripe Webhook Secret</label>
                <input class="form-input" id="key-stripe_webhook_secret" type="password" placeholder="whsec_...">
                <div class="form-hint">Webhook URL: https://deinedomain.de/api/webhooks/stripe</div>`;
            pubDiv.after(whDiv);
        }
    }

    // Save-Handler erweitern: Neue Felder mitsenden
    const origClick = saveBtn.onclick;
    const newBtn = saveBtn.cloneNode(true);
    saveBtn.parentNode.replaceChild(newBtn, saveBtn);

    newBtn.addEventListener('click', async () => {
        const payload = {};
        // Alle key- Felder sammeln
        document.querySelectorAll('[id^="key-"]').forEach(inp => {
            const val = inp.value?.trim();
            if (val) {
                const fieldName = inp.id.replace('key-', '');
                payload[fieldName] = val;
            }
        });

        if (Object.keys(payload).length === 0) {
            Toast.info('Keine neuen Keys eingegeben.');
            return;
        }

        newBtn.disabled = true;
        newBtn.innerHTML = '<span class="spinner-sm"></span> Speichern...';
        const res = await API.patch('/admin/settings/api-keys', payload);
        newBtn.disabled = false;
        newBtn.textContent = '🔑 API-Keys speichern';
        if (res) Toast.success('API-Keys gespeichert!');
    });
}
