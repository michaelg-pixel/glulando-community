/**
 * glulando SPA — Settings Patches v5
 * Erweitert Settings OHNE admin-pages.js zu veraendern.
 * FIX 04.03.2026: Stripe-Felder werden jetzt korrekt eingefuegt
 *   (vorher: falsche Element-IDs, Patches griffen ins Leere)
 */

setInterval(() => {
    if (location.pathname === '/admin/settings') {
        patchApiKeysTab();
        patchEncryptionBadge();
    }
}, 500);

// ═══════════════════════════════════════════════════
// Encryption Badge
// ═══════════════════════════════════════════════════
function patchEncryptionBadge() {
    const apiHint = document.querySelector('#tab-content .text-muted.mb-4');
    if (!apiHint || apiHint.dataset.encPatched) return;
    apiHint.dataset.encPatched = '1';
    apiHint.innerHTML = `<div class="flex items-center gap-2 mb-2">
        <span class="badge badge-success" style="font-size:12px;">🔒 AES-256-GCM</span>
        <span class="text-sm">Alle API-Keys werden verschluesselt gespeichert.</span>
    </div>
    <div class="text-sm text-muted">Du brauchst mindestens einen KI-Provider (Gemini empfohlen).</div>`;
}

// ═══════════════════════════════════════════════════
// API-Keys Tab — Stripe + Bunny Felder einfuegen
// Sucht nach den ECHTEN IDs aus pages.js: s-eleven, save-api
// ═══════════════════════════════════════════════════
function patchApiKeysTab() {
    // Finde ElevenLabs-Feld (letztes Feld vor den Buttons)
    const elevenEl = document.getElementById('s-eleven');
    if (!elevenEl || elevenEl.dataset.stripePatched) return;
    elevenEl.dataset.stripePatched = '1';

    const elevenGroup = elevenEl.closest('.form-group');
    if (!elevenGroup) return;

    // Stripe Section einfuegen nach ElevenLabs
    const stripeHtml = `
        <div style="margin:20px 0 12px;padding-top:16px;border-top:2px solid var(--border,#E5E7EB);">
            <strong class="text-sm">💳 Stripe (Zahlungen)</strong>
        </div>
        <div class="form-group"><label class="form-label">Stripe Publishable Key</label>
            <input class="form-input" id="s-stripe-pk" type="text" placeholder="pk_live_... oder pk_test_...">
            <div class="form-hint">Fuer das Checkout-Formular im Frontend</div></div>
        <div class="form-group"><label class="form-label">Stripe Secret Key</label>
            <input class="form-input" id="s-stripe-sk" type="password" placeholder="sk_live_... oder sk_test_...">
            <div class="form-hint">Wird verschluesselt gespeichert</div></div>
        <div class="form-group"><label class="form-label">Stripe Webhook Secret</label>
            <input class="form-input" id="s-stripe-wh" type="password" placeholder="whsec_...">
            <div class="form-hint">Webhook-URL: <code style="background:var(--bg-secondary);padding:2px 6px;border-radius:4px;font-size:12px;">${location.origin}/api/webhooks/stripe</code></div></div>
    `;
    elevenGroup.insertAdjacentHTML('afterend', stripeHtml);

    // Save-Button erweitern: auch Stripe-Keys mitspeichern
    const saveBtn = document.getElementById('save-api');
    if (saveBtn && !saveBtn.dataset.stripePatched) {
        saveBtn.dataset.stripePatched = '1';
        const origClick = saveBtn.onclick;
        const newBtn = saveBtn.cloneNode(true);
        saveBtn.parentNode.replaceChild(newBtn, saveBtn);
        newBtn.textContent = '🔒 Alle Keys speichern';

        newBtn.addEventListener('click', async () => {
            const payload = {};
            // Original KI-Keys
            const fields = {
                's-gemini': 'gemini_api_key', 's-openai': 'openai_api_key',
                's-claude': 'claude_api_key', 's-eleven': 'elevenlabs_api_key',
                's-stripe-pk': 'stripe_publishable_key', 's-stripe-sk': 'stripe_secret_key',
                's-stripe-wh': 'stripe_webhook_secret',
            };
            Object.entries(fields).forEach(([id, key]) => {
                const v = document.getElementById(id)?.value?.trim();
                if (v && !v.startsWith('•')) payload[key] = v;
            });
            if (Object.keys(payload).length === 0) {
                Toast.info('Keine neuen Keys eingegeben.');
                return;
            }
            newBtn.disabled = true;
            newBtn.innerHTML = '<span class="spinner-sm"></span> Verschluesseln...';
            const res = await API.patch('/admin/settings/api-keys', payload);
            newBtn.disabled = false;
            newBtn.textContent = '🔒 Alle Keys speichern';
            if (res) Toast.success(Object.keys(payload).length + ' Key(s) gespeichert!');
        });
    }

    // Test-Button erweitern mit Provider-Auswahl
    const testBtn = document.getElementById('test-api');
    if (testBtn && !testBtn.dataset.stripePatched) {
        testBtn.dataset.stripePatched = '1';
        const selectHtml = `<select class="form-select" id="test-provider" style="width:auto;padding:4px 8px;font-size:13px;">
            <option value="gemini">Gemini</option><option value="openai">OpenAI</option>
            <option value="claude">Claude</option><option value="elevenlabs">ElevenLabs</option>
            <option value="stripe">Stripe</option>
        </select>`;
        testBtn.insertAdjacentHTML('beforebegin', selectHtml);
        const newTest = testBtn.cloneNode(true);
        testBtn.parentNode.replaceChild(newTest, testBtn);
        newTest.addEventListener('click', async () => {
            const provider = document.getElementById('test-provider')?.value || 'gemini';
            newTest.disabled = true;
            newTest.innerHTML = '<span class="spinner-sm"></span>';
            Toast.info('Teste ' + provider + '...');
            const res = await API.post('/admin/settings/api-keys/test', { provider });
            newTest.disabled = false;
            newTest.textContent = 'API testen';
            if (res?.success) Toast.success(provider + ': OK!');
            else Toast.error(provider + ': ' + (res?.message || 'Fehlgeschlagen'));
        });
    }
}
