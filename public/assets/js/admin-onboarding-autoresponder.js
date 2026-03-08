/**
 * glulando — Admin Onboarding Config + Autoresponder v1.0
 * Routes: /admin/onboarding-config, /admin/autoresponder
 */

// ═══════════════════════════════════════════════════
// ADMIN: ONBOARDING-KONFIGURATION
// ═══════════════════════════════════════════════════
async function PageAdminOnboardingConfig(_, el) {
    Layout.setTitle('Onboarding');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">🚀 Onboarding-Konfiguration</h1>
        <a href="/admin/settings" data-link class="btn btn-ghost btn-sm">← Settings</a>
    </div>
    <div id="ob-config"><div class="skeleton" style="height:400px"></div></div>`;

    const data = await API.get('/admin/onboarding/config');
    const cfg = data?.config || {};
    const area = document.getElementById('ob-config');

    area.innerHTML = `
    <div class="card mb-4">
        <div class="card-header"><h3>Allgemein</h3></div>
        <div class="card-body">
            <label class="flex items-center gap-3 mb-3" style="cursor:pointer;">
                <input type="checkbox" id="ob-enabled" ${cfg.enabled !== false ? 'checked' : ''} style="width:20px;height:20px;accent-color:#1E40AF;">
                <span>Onboarding für neue Mitglieder aktiv</span>
            </label>
            <div class="form-group">
                <label class="form-label">Willkommensnachricht</label>
                <textarea class="form-textarea" id="ob-welcome" rows="3">${H.esc(cfg.welcome_message || 'Willkommen! Lass uns in 3 Schritten dein Business einrichten.')}</textarea>
            </div>
            <div class="form-group">
                <label class="form-label">Gratis-Credits bei Registrierung</label>
                <input class="form-input" type="number" id="ob-credits" value="${cfg.signup_credits ?? 10}" min="0" style="max-width:120px;">
            </div>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header"><h3>Quick-Win Optionen</h3></div>
        <div class="card-body">
            <p class="text-sm text-muted mb-3">Welche Quick-Win-Aktionen sollen Mitglieder im Onboarding wählen können?</p>
            <div class="flex flex-col gap-2">
                ${['content:📝 Content-Plan', 'funnel:🎯 Funnel planen', 'audience:👥 Zielgruppe definieren', 'offer:💰 Angebot erstellen', 'branding:🎨 Branding', 'automation:⚡ Automatisierung'].map(item => {
                    const [key, label] = item.split(':');
                    const active = cfg.quick_wins ? cfg.quick_wins.includes(key) : ['content','funnel','audience','offer'].includes(key);
                    return `<label class="flex items-center gap-2" style="cursor:pointer;">
                        <input type="checkbox" class="ob-qw-check" value="${key}" ${active ? 'checked' : ''} style="width:18px;height:18px;accent-color:#1E40AF;">
                        <span class="text-sm">${label}</span>
                    </label>`;
                }).join('')}
            </div>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header"><h3>Erfahrungs-Stufen</h3></div>
        <div class="card-body">
            <div class="flex flex-col gap-2">
                ${['beginner:🌱 Anfänger', 'intermediate:📈 Fortgeschritten', 'advanced:🚀 Profi'].map(item => {
                    const [key, label] = item.split(':');
                    const active = cfg.levels ? cfg.levels.includes(key) : true;
                    return `<label class="flex items-center gap-2" style="cursor:pointer;">
                        <input type="checkbox" class="ob-level-check" value="${key}" ${active ? 'checked' : ''} style="width:18px;height:18px;accent-color:#1E40AF;">
                        <span class="text-sm">${label}</span>
                    </label>`;
                }).join('')}
            </div>
        </div>
    </div>

    <button class="btn btn-primary" id="ob-save">💾 Konfiguration speichern</button>`;

    document.getElementById('ob-save')?.addEventListener('click', async () => {
        const quickWins = [...document.querySelectorAll('.ob-qw-check:checked')].map(c => c.value);
        const levels = [...document.querySelectorAll('.ob-level-check:checked')].map(c => c.value);
        const payload = {
            enabled: document.getElementById('ob-enabled').checked,
            welcome_message: document.getElementById('ob-welcome').value.trim(),
            signup_credits: parseInt(document.getElementById('ob-credits').value) || 10,
            quick_wins: quickWins,
            levels: levels,
        };
        await API.patch('/admin/onboarding/config', payload);
        Toast.success('Onboarding-Konfiguration gespeichert!');
    });
}

// ═══════════════════════════════════════════════════
// ADMIN: AUTORESPONDER
// ═══════════════════════════════════════════════════
const AR_PROVIDERS = {
    klicktipp:       { label: 'KlickTipp',       icon: '📬' },
    activecampaign:  { label: 'ActiveCampaign',   icon: '📧' },
    getresponse:     { label: 'GetResponse',      icon: '✉️' },
    mailchimp:       { label: 'Mailchimp',        icon: '🐵' },
    brevo:           { label: 'Brevo (Sendinblue)',icon: '💙' },
    mailgun:         { label: 'Mailgun',          icon: '📮' },
    custom_webhook:  { label: 'Custom Webhook',   icon: '🔗' },
};

async function PageAdminAutoresponder(_, el) {
    Layout.setTitle('Autoresponder');
    el.innerHTML = `
    <div class="flex justify-between items-center mb-4">
        <h1 class="page-title" style="margin:0">📬 Autoresponder</h1>
        <a href="/admin/settings#email" data-link class="btn btn-ghost btn-sm">← E-Mail-Settings</a>
    </div>
    <p class="text-sm text-muted mb-4">Verbinde deinen Autoresponder, damit neue Mitglieder automatisch in deine E-Mail-Liste eingetragen werden.</p>
    <div id="ar-area"><div class="skeleton" style="height:300px"></div></div>`;

    const data = await API.get('/admin/autoresponder/config');
    const cfg = data?.config || {};
    const area = document.getElementById('ar-area');
    const activeProvider = cfg.provider || '';

    area.innerHTML = `
    <div class="card mb-4">
        <div class="card-header"><h3>Provider wählen</h3></div>
        <div class="card-body">
            <div class="kpi-grid" style="grid-template-columns:repeat(auto-fill,minmax(160px,1fr));">
                ${Object.entries(AR_PROVIDERS).map(([key, p]) => `
                    <div class="card ar-provider-card" data-provider="${key}" 
                         style="cursor:pointer;text-align:center;padding:16px;transition:all .15s;${activeProvider === key ? 'border-color:#3B82F6;box-shadow:0 0 0 2px rgba(59,130,246,0.3);' : ''}">
                        <div style="font-size:28px;margin-bottom:4px;">${p.icon}</div>
                        <div class="text-sm font-semibold">${p.label}</div>
                        ${activeProvider === key ? '<span class="badge badge-success mt-2" style="font-size:10px;">Aktiv</span>' : ''}
                    </div>`).join('')}
            </div>
        </div>
    </div>

    <div class="card mb-4" id="ar-config-card" ${!activeProvider ? 'style="display:none;"' : ''}>
        <div class="card-header"><h3 id="ar-provider-title">${activeProvider ? (AR_PROVIDERS[activeProvider]?.icon || '') + ' ' + (AR_PROVIDERS[activeProvider]?.label || activeProvider) : 'Provider-Konfiguration'}</h3></div>
        <div class="card-body" id="ar-config-body">
            ${renderProviderConfig(activeProvider, cfg)}
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header"><h3>Sync-Einstellungen</h3></div>
        <div class="card-body">
            <label class="flex items-center gap-3 mb-3" style="cursor:pointer;">
                <input type="checkbox" id="ar-sync-register" ${cfg.sync_on_register !== false ? 'checked' : ''} style="width:18px;height:18px;accent-color:#1E40AF;">
                <span class="text-sm">Bei Registrierung automatisch eintragen</span>
            </label>
            <label class="flex items-center gap-3 mb-3" style="cursor:pointer;">
                <input type="checkbox" id="ar-sync-purchase" ${cfg.sync_on_purchase ? 'checked' : ''} style="width:18px;height:18px;accent-color:#1E40AF;">
                <span class="text-sm">Bei Credit-Kauf Tag hinzufügen</span>
            </label>
            <div class="form-group">
                <label class="form-label">Standard-Liste / Tag</label>
                <input class="form-input" id="ar-default-list" value="${H.esc(cfg.default_list || '')}" placeholder="z.B. Community-Members" style="max-width:300px;">
            </div>
        </div>
    </div>

    <div class="flex gap-2">
        <button class="btn btn-primary" id="ar-save">💾 Speichern</button>
        <button class="btn btn-secondary" id="ar-test">🔍 Verbindung testen</button>
    </div>
    <div id="ar-test-result" class="mt-2"></div>`;

    // Provider auswählen
    area.querySelectorAll('.ar-provider-card').forEach(card => {
        card.addEventListener('click', () => {
            area.querySelectorAll('.ar-provider-card').forEach(c => {
                c.style.borderColor = ''; c.style.boxShadow = '';
                const badge = c.querySelector('.badge'); if (badge) badge.remove();
            });
            card.style.borderColor = '#3B82F6';
            card.style.boxShadow = '0 0 0 2px rgba(59,130,246,0.3)';
            const provider = card.dataset.provider;
            const p = AR_PROVIDERS[provider];
            document.getElementById('ar-provider-title').textContent = (p?.icon || '') + ' ' + (p?.label || provider);
            document.getElementById('ar-config-body').innerHTML = renderProviderConfig(provider, {});
            document.getElementById('ar-config-card').style.display = '';
        });
    });

    // Speichern
    document.getElementById('ar-save')?.addEventListener('click', async () => {
        const selected = area.querySelector('.ar-provider-card[style*="border-color"]');
        const provider = selected?.dataset.provider || activeProvider;
        if (!provider) { Toast.error('Bitte Provider wählen'); return; }

        const payload = {
            provider,
            api_key: document.getElementById('ar-api-key')?.value?.trim() || '',
            api_secret: document.getElementById('ar-api-secret')?.value?.trim() || '',
            list_id: document.getElementById('ar-list-id')?.value?.trim() || '',
            webhook_url: document.getElementById('ar-webhook-url')?.value?.trim() || '',
            sync_on_register: document.getElementById('ar-sync-register')?.checked,
            sync_on_purchase: document.getElementById('ar-sync-purchase')?.checked,
            default_list: document.getElementById('ar-default-list')?.value?.trim() || '',
        };
        await API.patch('/admin/autoresponder/config', payload);
        Toast.success('Autoresponder gespeichert!');
    });

    // Testen
    document.getElementById('ar-test')?.addEventListener('click', async () => {
        const result = document.getElementById('ar-test-result');
        result.innerHTML = '<span class="text-sm text-muted">Teste...</span>';
        const res = await API.post('/admin/autoresponder/test');
        if (res?.success) {
            result.innerHTML = '<span class="badge badge-success">✅ Verbindung OK</span>';
        } else {
            result.innerHTML = `<span class="badge badge-danger">❌ ${H.esc(res?.error || 'Fehler')}</span>`;
        }
    });
}

function renderProviderConfig(provider, cfg) {
    if (!provider) return '<p class="text-sm text-muted">Wähle oben einen Provider.</p>';

    const isWebhook = provider === 'custom_webhook';
    const mask = (v) => v && v.length > 4 ? '●'.repeat(v.length - 4) + v.slice(-4) : v || '';

    if (isWebhook) {
        return `
            <div class="form-group">
                <label class="form-label">Webhook-URL</label>
                <input class="form-input" id="ar-webhook-url" value="${H.esc(cfg.webhook_url || '')}" placeholder="https://your-service.com/webhook">
                <div class="form-hint">POST mit JSON: {"email", "name", "event"}</div>
            </div>`;
    }

    return `
        <div class="form-group">
            <label class="form-label">API Key</label>
            <input class="form-input" id="ar-api-key" type="password" value="${H.esc(mask(cfg.api_key))}" placeholder="Dein API-Key">
        </div>
        ${['activecampaign', 'mailgun'].includes(provider) ? `
        <div class="form-group">
            <label class="form-label">${provider === 'activecampaign' ? 'Account-URL' : 'Domain'}</label>
            <input class="form-input" id="ar-api-secret" value="${H.esc(cfg.api_secret || '')}" placeholder="${provider === 'activecampaign' ? 'https://account.api-us1.com' : 'mg.yourdomain.com'}">
        </div>` : ''}
        <div class="form-group">
            <label class="form-label">Listen-ID / Tag-ID</label>
            <input class="form-input" id="ar-list-id" value="${H.esc(cfg.list_id || '')}" placeholder="z.B. 12345">
        </div>`;
}

// Routes
Router.add('/admin/onboarding-config', PageAdminOnboardingConfig, { auth: true, admin: true });
Router.add('/admin/autoresponder', PageAdminAutoresponder, { auth: true, admin: true });
