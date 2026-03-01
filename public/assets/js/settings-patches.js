/**
 * glulando SPA — Settings Patches v2
 * Erweitert die Settings-Seite OHNE admin-pages.js zu vergroessern.
 * 
 * Patches:
 * 1. Branding-Tab: Logo-Upload Button statt nur URL
 * 2. API-Keys Tab: Bunny Library-ID, CDN-URL
 * 3. API-Keys Tab: Stripe Publishable + Webhook Secret
 * 4. API-Keys Tab: ElevenLabs Voice-ID
 * 5. API-Keys Tab: Digistore24 Vendor-ID, API-Key, IPN-Password
 * 6. API-Keys Tab: Mailjet Key + Secret
 *
 * REGEL: Dateien unter 300 Zeilen halten!
 */

// ═══════════════════════════════════════════════════
// AUTO-INIT: Patches aktivieren wenn Settings-Seite offen
// ═══════════════════════════════════════════════════
setInterval(() => {
    if (location.pathname === '/admin/settings') {
        patchBrandingTab();
        patchApiKeysTab();
    }
}, 500);

// ═══════════════════════════════════════════════════
// PATCH 1: Branding-Tab — Logo Upload Button
// ═══════════════════════════════════════════════════
function patchBrandingTab() {
    const logoInput = document.getElementById('brand-logo');
    if (!logoInput || logoInput.dataset.patched) return;
    logoInput.dataset.patched = '1';

    const wrapper = logoInput.parentElement;
    if (!wrapper) return;
    logoInput.style.flex = '1';
    const flexDiv = document.createElement('div');
    flexDiv.className = 'flex gap-2 items-center';
    wrapper.insertBefore(flexDiv, logoInput);
    flexDiv.appendChild(logoInput);

    const uploadLabel = document.createElement('label');
    uploadLabel.className = 'btn btn-secondary btn-sm';
    uploadLabel.style.cssText = 'cursor:pointer;white-space:nowrap;';
    uploadLabel.innerHTML = '📁 Hochladen';
    const fileInput = document.createElement('input');
    fileInput.type = 'file'; fileInput.accept = 'image/*'; fileInput.style.display = 'none';
    uploadLabel.appendChild(fileInput);
    flexDiv.appendChild(uploadLabel);

    const preview = document.createElement('div');
    preview.style.marginTop = '8px';
    if (logoInput.value) preview.innerHTML = `<img src="${logoInput.value}" style="max-height:60px;border-radius:8px;">`;
    wrapper.appendChild(preview);

    fileInput.addEventListener('change', async (e) => {
        const file = e.target.files[0];
        if (!file) return;
        preview.innerHTML = '<span class="text-sm text-muted">⏳ Hochladen...</span>';
        try {
            const result = await AdminUpload.image(file, 'logo');
            logoInput.value = result.url;
            preview.innerHTML = `<img src="${result.url}" style="max-height:60px;border-radius:8px;">`;
            Toast.success('Logo hochgeladen!');
        } catch (err) {
            preview.innerHTML = `<span class="text-sm" style="color:var(--danger);">❌ ${err.message}</span>`;
        }
    });
}

// ═══════════════════════════════════════════════════
// PATCH 2: API-Keys Tab — Fehlende Felder einfuegen
// ═══════════════════════════════════════════════════
function patchApiKeysTab() {
    const saveBtn = document.getElementById('save-api-keys');
    if (!saveBtn || saveBtn.dataset.patched) return;
    saveBtn.dataset.patched = '1';

    // ── ElevenLabs: Voice-ID nach elevenlabs_api_key ──
    addFieldAfter('key-elevenlabs_api_key', 'key-elevenlabs_voice_id', {
        label: 'ElevenLabs Voice-ID',
        type: 'text',
        placeholder: 'z.B. 21m00Tcm4TlvDq8ikWAM',
        hint: 'Die ID deiner geclonten Stimme (ElevenLabs → Voices → Voice ID)',
    });

    // ── Bunny: Library-ID + CDN-URL nach bunny_api_key ──
    addFieldAfter('key-bunny_api_key', 'key-bunny_library_id', {
        label: 'Bunny.net Library ID',
        type: 'text',
        placeholder: 'z.B. 123456',
        hint: 'Unter Bunny → Stream → Library → ID',
    });
    addFieldAfter('key-bunny_library_id', 'key-bunny_cdn_url', {
        label: 'Bunny CDN URL',
        type: 'text',
        placeholder: 'https://dein-name.b-cdn.net',
        hint: 'Deine CDN Pull Zone URL fuer Video-Auslieferung',
    });

    // ── Stripe: Publishable + Webhook Secret ──
    addFieldAfter('key-stripe_secret_key', 'key-stripe_publishable_key', {
        label: 'Stripe Publishable Key',
        type: 'text',
        placeholder: 'pk_live_...',
        hint: 'Fuer das Checkout-Formular (oeffentlicher Key)',
    });
    addFieldAfter('key-stripe_publishable_key', 'key-stripe_webhook_secret', {
        label: 'Stripe Webhook Secret',
        type: 'password',
        placeholder: 'whsec_...',
        hint: 'Webhook: https://deinedomain.de/api/webhooks/stripe',
    });

    // ── Digistore24 Sektion nach Stripe ──
    addSectionAfter('key-stripe_webhook_secret', '💳 Digistore24');
    addFieldAfter('key-stripe_webhook_secret', 'key-digistore_vendor_id', {
        label: 'Digistore24 Vendor-ID',
        type: 'text',
        placeholder: 'Deine Verkaeufer-ID',
        hint: 'Unter Digistore24 → Konto → Vendor-ID',
        sectionBreak: true,
    });
    addFieldAfter('key-digistore_vendor_id', 'key-digistore_api_key', {
        label: 'Digistore24 API-Key',
        type: 'password',
        placeholder: 'API-Key fuer Automatisierung',
        hint: 'Unter Digistore24 → Einstellungen → API',
    });
    addFieldAfter('key-digistore_api_key', 'key-digistore_ipn_password', {
        label: 'Digistore24 IPN-Passwort',
        type: 'password',
        placeholder: 'IPN Passwort',
        hint: 'Webhook: https://deinedomain.de/api/webhooks/digistore24',
    });

    // ── Mailjet nach Digistore ──
    addSectionAfter('key-digistore_ipn_password', '📧 E-Mail Provider');
    addFieldAfter('key-digistore_ipn_password', 'key-mailjet_api_key', {
        label: 'Mailjet API Key',
        type: 'password',
        placeholder: 'Mailjet Public Key',
        hint: 'Fuer automatische E-Mails an deine Members',
        sectionBreak: true,
    });
    addFieldAfter('key-mailjet_api_key', 'key-mailjet_api_secret', {
        label: 'Mailjet Secret Key',
        type: 'password',
        placeholder: 'Mailjet Secret',
        hint: 'Unter app.mailjet.com → API Keys',
    });

    // ── Save-Handler: Alle key- Felder mitsenden ──
    const newBtn = saveBtn.cloneNode(true);
    saveBtn.parentNode.replaceChild(newBtn, saveBtn);
    newBtn.addEventListener('click', async () => {
        const payload = {};
        document.querySelectorAll('[id^="key-"]').forEach(inp => {
            const val = inp.value?.trim();
            if (val) payload[inp.id.replace('key-', '')] = val;
        });
        if (Object.keys(payload).length === 0) { Toast.info('Keine Keys eingegeben.'); return; }
        newBtn.disabled = true; newBtn.innerHTML = '<span class="spinner-sm"></span> Speichern...';
        const res = await API.patch('/admin/settings/api-keys', payload);
        newBtn.disabled = false; newBtn.textContent = '🔑 API-Keys speichern';
        if (res) Toast.success(`${Object.keys(payload).length} Key(s) gespeichert!`);
    });
}

// ═══════════════════════════════════════════════════
// HELPER: Feld nach bestehendem Element einfuegen
// ═══════════════════════════════════════════════════
function addFieldAfter(afterId, newId, opts) {
    if (document.getElementById(newId)) return; // Schon da
    const afterEl = document.getElementById(afterId);
    if (!afterEl) return;
    const afterGroup = afterEl.closest('.form-group');
    if (!afterGroup) return;

    const div = document.createElement('div');
    div.className = 'form-group';
    div.innerHTML = `
        <label class="form-label">${opts.label}</label>
        <input class="form-input" id="${newId}" type="${opts.type || 'text'}"
               placeholder="${opts.placeholder || ''}" value="">
        ${opts.hint ? `<div class="form-hint">${opts.hint}</div>` : ''}`;
    afterGroup.after(div);
}

function addSectionAfter(afterId, title) {
    const afterEl = document.getElementById(afterId);
    if (!afterEl) return;
    const afterGroup = afterEl.closest('.form-group');
    if (!afterGroup || afterGroup.nextElementSibling?.classList?.contains('section-break')) return;

    const hr = document.createElement('div');
    hr.className = 'section-break';
    hr.style.cssText = 'margin:20px 0 12px;padding-top:16px;border-top:2px solid var(--border,#E5E7EB);';
    hr.innerHTML = `<strong class="text-sm">${title}</strong>`;
    afterGroup.after(hr);
}
