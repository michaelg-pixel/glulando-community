/**
 * glulando SPA — Settings Patches v4
 * Erweitert Settings OHNE admin-pages.js zu veraendern.
 * 
 * UPDATE 01.03.2026 #17:
 * - Verschlüsselungs-Badge im API-Tab
 * - Provider-spezifische Test-Buttons
 * - Stripe Test-Button
 *
 * REGEL: Dateien unter 300 Zeilen!
 */

// ═══════════════════════════════════════════════════
// AUTO-INIT: Patches aktivieren wenn Settings-Seite offen
// ═══════════════════════════════════════════════════
setInterval(() => {
    if (location.pathname === '/admin/settings') {
        patchBrandingTab();
        patchApiKeysTab();
        patchEncryptionBadge();
        patchNotificationsTab();
        patchCreditsTab();
    }
}, 500);

// ═══════════════════════════════════════════════════
// PATCH: Encryption Badge im API-Tab
// ═══════════════════════════════════════════════════
function patchEncryptionBadge() {
    const apiHint = document.querySelector('#tab-content .text-muted.mb-4');
    if (!apiHint || apiHint.dataset.encPatched) return;
    apiHint.dataset.encPatched = '1';
    apiHint.innerHTML = `<div class="flex items-center gap-2 mb-2">
        <span class="badge badge-success" style="font-size:12px;">🔒 AES-256-GCM</span>
        <span class="text-sm">Alle API-Keys werden verschluesselt in der Datenbank gespeichert.</span>
    </div>
    <div class="text-sm text-muted">Du brauchst mindestens einen KI-Provider (Gemini empfohlen). Keys werden niemals im Klartext angezeigt.</div>`;
}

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
        const file = e.target.files[0]; if (!file) return;
        preview.innerHTML = '<span class="text-sm text-muted">⏳ Hochladen...</span>';
        try {
            const result = await AdminUpload.image(file, 'logo');
            logoInput.value = result.url;
            preview.innerHTML = `<img src="${result.url}" style="max-height:60px;border-radius:8px;">`;
            Toast.success('Logo hochgeladen!');
        } catch (err) { preview.innerHTML = `<span class="text-sm" style="color:var(--danger);">❌ ${err.message}</span>`; }
    });
}

// ═══════════════════════════════════════════════════
// PATCH 2: API-Keys Tab — Fehlende Felder + Test-Buttons
// ═══════════════════════════════════════════════════
function patchApiKeysTab() {
    const saveBtn = document.getElementById('save-api-keys');
    if (!saveBtn || saveBtn.dataset.patched) return;
    saveBtn.dataset.patched = '1';

    addFieldAfter('key-elevenlabs_api_key', 'key-elevenlabs_voice_id', { label: 'ElevenLabs Voice-ID', type: 'text', placeholder: 'z.B. 21m00Tcm4TlvDq8ikWAM', hint: 'Voice ID deiner geclonten Stimme' });
    addFieldAfter('key-bunny_api_key', 'key-bunny_library_id', { label: 'Bunny.net Library ID', type: 'text', placeholder: '123456', hint: 'Bunny → Stream → Library → ID' });
    addFieldAfter('key-bunny_library_id', 'key-bunny_cdn_url', { label: 'Bunny CDN URL', type: 'text', placeholder: 'https://name.b-cdn.net', hint: 'Pull Zone URL fuer Video-Auslieferung' });
    addFieldAfter('key-stripe_secret_key', 'key-stripe_publishable_key', { label: 'Stripe Publishable Key', type: 'text', placeholder: 'pk_live_...', hint: 'Fuer das Checkout-Formular' });
    addFieldAfter('key-stripe_publishable_key', 'key-stripe_webhook_secret', { label: 'Stripe Webhook Secret', type: 'password', placeholder: 'whsec_...', hint: 'Webhook: https://deinedomain.de/api/webhooks/stripe' });
    addSectionAfter('key-stripe_webhook_secret', '💳 Digistore24');
    addFieldAfter('key-stripe_webhook_secret', 'key-digistore_vendor_id', { label: 'Digistore24 Vendor-ID', type: 'text', placeholder: 'Verkaeufer-ID', hint: 'Digistore24 → Konto → Vendor-ID', sectionBreak: true });
    addFieldAfter('key-digistore_vendor_id', 'key-digistore_api_key', { label: 'Digistore24 API-Key', type: 'password', placeholder: 'API-Key', hint: 'Digistore24 → Einstellungen → API' });
    addFieldAfter('key-digistore_api_key', 'key-digistore_ipn_password', { label: 'Digistore24 IPN-Passwort', type: 'password', placeholder: 'IPN Passwort', hint: 'Webhook: /api/webhooks/digistore24' });
    addSectionAfter('key-digistore_ipn_password', '📧 E-Mail Provider');
    addFieldAfter('key-digistore_ipn_password', 'key-mailjet_api_key', { label: 'Mailjet API Key', type: 'password', placeholder: 'Public Key', hint: 'Fuer automatische E-Mails', sectionBreak: true });
    addFieldAfter('key-mailjet_api_key', 'key-mailjet_api_secret', { label: 'Mailjet Secret Key', type: 'password', placeholder: 'Secret', hint: 'Unter app.mailjet.com → API Keys' });

    // Provider-Test Buttons erweitern
    patchTestButtons();

    // Save: verschlüsselt speichern
    const newBtn = saveBtn.cloneNode(true);
    saveBtn.parentNode.replaceChild(newBtn, saveBtn);
    newBtn.addEventListener('click', async () => {
        const payload = {};
        document.querySelectorAll('[id^="key-"]').forEach(inp => {
            const val = inp.value?.trim();
            if (val && !val.startsWith('•') && !val.startsWith('*')) {
                payload[inp.id.replace('key-', '')] = val;
            }
        });
        if (Object.keys(payload).length === 0) { Toast.info('Keine neuen Keys eingegeben.'); return; }
        newBtn.disabled = true; newBtn.innerHTML = '<span class="spinner-sm"></span> Verschluesseln & speichern...';
        const res = await API.patch('/admin/settings/api-keys', payload);
        newBtn.disabled = false; newBtn.textContent = '🔒 API-Keys verschluesselt speichern';
        if (res) Toast.success(`${Object.keys(payload).length} Key(s) verschluesselt gespeichert!`);
    });
}

function patchTestButtons() {
    const testBtn = document.getElementById('test-api');
    if (!testBtn || testBtn.dataset.patched) return;
    testBtn.dataset.patched = '1';
    // Erweitere um Provider-Auswahl
    const wrapper = testBtn.parentElement;
    if (!wrapper) return;
    const selectHtml = `<select class="form-select" id="test-provider" style="width:auto;padding:4px 8px;font-size:13px;">
        <option value="gemini">Gemini</option><option value="openai">OpenAI</option>
        <option value="claude">Claude</option><option value="elevenlabs">ElevenLabs</option>
        <option value="bunny">Bunny</option><option value="mailjet">Mailjet</option>
        <option value="stripe">Stripe</option>
    </select>`;
    testBtn.insertAdjacentHTML('beforebegin', selectHtml);
    const newTest = testBtn.cloneNode(true);
    testBtn.parentNode.replaceChild(newTest, testBtn);
    newTest.addEventListener('click', async () => {
        const provider = document.getElementById('test-provider')?.value || 'gemini';
        newTest.disabled = true; newTest.innerHTML = '<span class="spinner-sm"></span>';
        Toast.info(`Teste ${provider}...`);
        const res = await API.post('/admin/settings/api-keys/test', { provider });
        newTest.disabled = false; newTest.textContent = 'API testen';
        if (res?.success) Toast.success(`${provider}: Verbindung OK!`);
        else Toast.error(`${provider}: ${res?.message || 'Test fehlgeschlagen'}`);
    });
}

// ═══════════════════════════════════════════════════
// PATCH 3: Notifications Tab — Echtes Speichern
// ═══════════════════════════════════════════════════
function patchNotificationsTab() {
    const saveBtn = document.getElementById('save-notif');
    if (!saveBtn || saveBtn.dataset.patched) return;
    saveBtn.dataset.patched = '1';
    API.get('/admin/settings/notifications').then(data => {
        const n = data?.notifications || {};
        const setCheck = (id, val) => { const el = document.getElementById(id); if (el) el.checked = val; };
        setCheck('notif-new-member', n.notify_new_member !== false);
        setCheck('notif-new-ticket', n.notify_new_ticket !== false);
        setCheck('notif-low-credits', n.notify_low_credits !== false);
        setCheck('notif-weekly', n.notify_weekly_report === true);
    });
    const newBtn = saveBtn.cloneNode(true);
    saveBtn.parentNode.replaceChild(newBtn, saveBtn);
    newBtn.addEventListener('click', async () => {
        const payload = {
            notify_new_member:    document.getElementById('notif-new-member')?.checked ?? true,
            notify_new_ticket:    document.getElementById('notif-new-ticket')?.checked ?? true,
            notify_low_credits:   document.getElementById('notif-low-credits')?.checked ?? true,
            notify_weekly_report: document.getElementById('notif-weekly')?.checked ?? false,
        };
        newBtn.disabled = true; newBtn.innerHTML = '<span class="spinner-sm"></span>';
        const res = await API.patch('/admin/settings/notifications', payload);
        newBtn.disabled = false; newBtn.innerHTML = '🔔 Benachrichtigungen speichern';
        if (res) Toast.success('Benachrichtigungen gespeichert!');
    });
}

// ═══════════════════════════════════════════════════
// PATCH 4: Credits Tab — Preise laden + speichern
// ═══════════════════════════════════════════════════
function patchCreditsTab() {
    const saveBtn = document.getElementById('save-credit-pricing');
    if (!saveBtn || saveBtn.dataset.patched) return;
    saveBtn.dataset.patched = '1';
    API.get('/admin/settings/credits').then(data => {
        const p = data?.pricing || {};
        const priceEl = document.getElementById('credit-price');
        const freeEl = document.getElementById('credit-free');
        if (priceEl) priceEl.value = p.credit_price_per_unit ?? 0.15;
        if (freeEl) freeEl.value = p.free_credits_on_signup ?? 10;
    });
    const newBtn = saveBtn.cloneNode(true);
    saveBtn.parentNode.replaceChild(newBtn, saveBtn);
    newBtn.addEventListener('click', async () => {
        const payload = {
            credit_price_per_unit:  parseFloat(document.getElementById('credit-price')?.value) || 0.15,
            free_credits_on_signup: parseInt(document.getElementById('credit-free')?.value) || 10,
        };
        newBtn.disabled = true; newBtn.innerHTML = '<span class="spinner-sm"></span>';
        const res = await API.patch('/admin/settings/credits', payload);
        newBtn.disabled = false; newBtn.innerHTML = '💰 Preise speichern';
        if (res) Toast.success('Credit-Preise gespeichert!');
    });
}

// ═══════════════════════════════════════════════════
// HELPER
// ═══════════════════════════════════════════════════
function addFieldAfter(afterId, newId, opts) {
    if (document.getElementById(newId)) return;
    const afterEl = document.getElementById(afterId);
    if (!afterEl) return;
    const afterGroup = afterEl.closest('.form-group');
    if (!afterGroup) return;
    const div = document.createElement('div');
    div.className = 'form-group';
    div.innerHTML = `<label class="form-label">${opts.label}</label><input class="form-input" id="${newId}" type="${opts.type || 'text'}" placeholder="${opts.placeholder || ''}" value="">${opts.hint ? `<div class="form-hint">${opts.hint}</div>` : ''}`;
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
