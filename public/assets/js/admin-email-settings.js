/**
 * glulando SPA — Admin E-Mail Einstellungen v2.5
 * v2.5: Auto-Sync-Hinweis praezisiert — nur Members MIT Newsletter-Opt-in
 *       werden exportiert (DSGVO-Fix in DoubleOptinService v1.3), und erst
 *       nach Bestaetigung der E-Mail (Double-Opt-in). Vorher stand dort
 *       faelschlich "jeder neue Member".
 * v2.4: System-Mail (Mailjet) entfernt - jetzt plattform-weit unter
 *       /superadmin/mailjet. Admins sehen nur noch Autoresponder + KI-Mail.
 * v2.3: bugfix — mailgun wieder rein, rapidmail api_secret im Payload,
 *       renderMailjetTab Kontext-Fix
 * v2.2: Mailjet aus Autoresponder-Liste entfernt, DACH-Provider oben,
 *       Standard-Tab = Autoresponder
 */

async function PageAdminEmailSettings(_, el) {
    Layout.setTitle('E-Mail-Einstellungen');
    el.innerHTML = `
    <style>
      .ems-tabs{display:flex;gap:4px;overflow-x:auto;-webkit-overflow-scrolling:touch;scrollbar-width:none;padding-bottom:2px}
      .ems-tabs::-webkit-scrollbar{display:none}
      .ems-tabs .tab{white-space:nowrap;flex-shrink:0;font-size:13px;padding:8px 14px}
      .ems-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}
      .ems-header{display:flex;align-items:center;gap:12px;margin-bottom:16px;flex-wrap:wrap}
      .ems-header-icon{font-size:28px;flex-shrink:0}
      .ems-header-text{flex:1;min-width:140px}
      .ems-header-badge{flex-shrink:0}
      .ems-btns{display:flex;gap:10px;flex-wrap:wrap}
      .ems-btns .btn{flex:1;min-width:120px;text-align:center}
      @media(max-width:600px){
        .ems-tabs .tab{font-size:12px;padding:7px 10px}
        .ems-grid{grid-template-columns:1fr}
        .ems-header-icon{font-size:24px}
        .ems-header-text .font-semibold{font-size:15px}
        .ems-header-text .text-sm{font-size:12px}
        .ems-header-badge{width:100%;text-align:left;margin-top:2px}
        .ems-btns .btn{flex:unset;width:100%}
      }
    </style>
    <h1 class="page-title">&#128231; E-Mail-Einstellungen</h1>
    <div class="ems-tabs tabs mb-4" id="email-tabs">
        <button class="tab active" data-tab="autoresponder">&#128203; Autoresponder</button>
        <button class="tab" data-tab="ki">&#129302; KI-Mail</button>
    </div>
    <div id="email-tab-content"><div class="skeleton" style="height:400px"></div></div>`;

    document.getElementById('email-tabs').addEventListener('click', (e) => {
        if (!e.target.classList.contains('tab')) return;
        document.querySelectorAll('#email-tabs .tab').forEach(t => t.classList.remove('active'));
        e.target.classList.add('active');
        loadEmailTab(e.target.dataset.tab);
    });
    loadEmailTab('autoresponder');
}

function getTabArea() {
    return document.getElementById('email-tab-content');
}

async function loadEmailTab(tab) {
    const area = getTabArea();
    if (!area) return;
    area.innerHTML = '<div class="skeleton" style="height:300px"></div>';
    if (tab === 'autoresponder') await renderAutoresponderTab(area);
    else if (tab === 'ki') await renderKiNotificationTab(area);
}

// ─── TAB 1: Autoresponder ────────────────────────────────────

// DACH-Provider zuerst, Mailjet bewusst NICHT drin (Plattform-intern)
const PROVIDER_INFO = {
    klicktipp:      { name: 'Klick-Tipp',           url_label: '',              url_hint: '',                                     list_hint: 'Tag-ID (optional)',        flag: 'DACH' },
    quentn:         { name: 'Quentn',                url_label: 'API-URL',       url_hint: 'https://app.quentn.com',               list_hint: 'Term-ID / Listen-ID',      flag: 'DACH' },
    cleverreach:    { name: 'CleverReach',           url_label: '',              url_hint: '',                                     list_hint: 'Gruppen-ID *',             flag: 'DACH' },
    rapidmail:      { name: 'rapidmail',             url_label: '',              url_hint: '',                                     list_hint: 'Empfaengerlisten-ID *',    flag: 'DACH', needs_secret: true },
    activecampaign: { name: 'ActiveCampaign',        url_label: 'API-URL *',     url_hint: 'https://youraccountname.api-us1.com',  list_hint: 'Listen-ID (optional)',      flag: '' },
    getresponse:    { name: 'GetResponse',           url_label: '',              url_hint: '',                                     list_hint: 'Kampagnen-ID (optional)',   flag: '' },
    mailchimp:      { name: 'Mailchimp',             url_label: '',              url_hint: '',                                     list_hint: 'Audience-ID *',            flag: '' },
    sendinblue:     { name: 'Brevo / Sendinblue',   url_label: '',              url_hint: '',                                     list_hint: 'Listen-ID (optional)',      flag: '' },
    mailgun:        { name: 'Mailgun',               url_label: 'Domain *',      url_hint: 'z.B. mg.deinedomain.de',               list_hint: 'Mailing-List Adresse',     flag: '' },
    custom:         { name: 'Custom API / Webhook', url_label: 'Webhook-URL *', url_hint: 'https://dein-anbieter.de/api/subscribe', list_hint: '',                        flag: '' },
};

async function renderAutoresponderTab(area) {
    const data = await API.get('/admin/settings/autoresponder');
    const ar = data?.autoresponder || {};
    const currentProvider = ar.provider || '';
    const providerName = PROVIDER_INFO[currentProvider]?.name || currentProvider;

    area.innerHTML = `
    <div class="card mb-4"><div class="card-body">
        <div class="ems-header">
            <span class="ems-header-icon">&#128203;</span>
            <div class="ems-header-text">
                <div class="font-semibold text-lg">Marketing-Autoresponder</div>
                <div class="text-sm text-muted">Members automatisch in deine E-Mail-Liste eintragen</div>
            </div>
            <span class="ems-header-badge badge badge-${ar.api_key_set ? 'success' : 'neutral'}">${ar.api_key_set ? '&#10004; ' + H.esc(providerName) : '&#9711; Nicht konfiguriert'}</span>
        </div>
        <div class="alert mb-4" style="background:rgba(16,185,129,0.08);border:1px solid rgba(16,185,129,0.2);border-radius:8px;padding:12px 16px;font-size:13px;line-height:1.5">
            &#128260; <strong>Auto-Sync:</strong> Neue Members werden automatisch in deine Liste eingetragen &#8211; aber nur, wenn sie bei der Anmeldung den Newsletter abonniert <strong>und</strong> ihre E-Mail best&auml;tigt haben (Double-Opt-in).<br>
            <span class="text-muted">DSGVO: Members ohne Newsletter-H&auml;kchen werden nicht &uuml;bertragen.</span>
        </div>
        <div class="form-group mb-3">
            <label class="form-label">Dein E-Mail-Anbieter *</label>
            <select class="form-select" id="ar-provider">
                <option value="">-- Anbieter waehlen --</option>
                ${Object.entries(PROVIDER_INFO).map(([k, v]) => `<option value="${k}" ${k === currentProvider ? 'selected' : ''}>${v.name}${v.flag ? ' \u2022 ' + v.flag : ''}</option>`).join('')}
            </select>
        </div>
        <div id="ar-fields">${renderArFields(currentProvider, ar)}</div>
        <div class="ems-btns mt-4">
            <button class="btn btn-primary" id="ar-save-btn">&#128190; Speichern</button>
            <button class="btn btn-secondary" id="ar-test-btn" ${!ar.api_key_set ? 'disabled' : ''}>&#129514; Verbindung testen</button>
        </div>
    </div></div>`;

    document.getElementById('ar-provider').addEventListener('change', (e) => {
        document.getElementById('ar-fields').innerHTML = renderArFields(e.target.value, ar);
    });

    document.getElementById('ar-save-btn').addEventListener('click', async () => {
        const provider = document.getElementById('ar-provider').value;
        if (!provider) { Toast.error('Bitte Anbieter waehlen.'); return; }
        const btn = document.getElementById('ar-save-btn');
        btn.disabled = true; btn.textContent = 'Speichert...';
        // Bug fix: api_secret für rapidmail mitschicken
        const payload = {
            provider,
            api_key:    document.getElementById('ar-api-key')?.value?.trim()    || '',
            api_url:    document.getElementById('ar-api-url')?.value?.trim()    || '',
            list_id:    document.getElementById('ar-list-id')?.value?.trim()    || '',
            api_secret: document.getElementById('ar-api-secret')?.value?.trim() || '',
        };
        const res = await API.patch('/admin/settings/autoresponder', payload);
        btn.disabled = false; btn.innerHTML = '&#128190; Speichern';
        if (res) { Toast.success('Autoresponder gespeichert!'); renderAutoresponderTab(getTabArea()); }
    });

    document.getElementById('ar-test-btn')?.addEventListener('click', async () => {
        const btn = document.getElementById('ar-test-btn');
        btn.disabled = true; btn.textContent = 'Testet...';
        const res = await API.post('/admin/settings/autoresponder/test', {});
        btn.disabled = false; btn.innerHTML = '&#129514; Verbindung testen';
        if (res?.success) Toast.success(res.message);
        else Toast.error(res?.message || 'Verbindung fehlgeschlagen.');
    });
}

function renderArFields(provider, ar) {
    if (!provider) return '<div class="text-sm text-muted" style="padding:8px 0">Bitte erst Anbieter waehlen.</div>';
    const info = PROVIDER_INFO[provider] || {};
    const saved = ar.api_key_set ? '\u25CF\u25CF\u25CF\u25CF\u25CF\u25CF (gespeichert)' : 'API-Key eingeben...';
    return `
        <div class="form-group mb-3">
            <label class="form-label">API-Key *</label>
            <input type="password" class="form-input" id="ar-api-key" placeholder="${saved}">
        </div>
        ${info.needs_secret ? `<div class="form-group mb-3"><label class="form-label">API-Secret *</label>
            <input type="password" class="form-input" id="ar-api-secret" placeholder="Secret eingeben..."></div>` : ''}
        ${info.url_label ? `<div class="form-group mb-3"><label class="form-label">${H.esc(info.url_label)}</label>
            <input type="text" class="form-input" id="ar-api-url" value="${H.esc(ar.api_url || '')}" placeholder="${H.esc(info.url_hint)}"></div>` : '<input type="hidden" id="ar-api-url">'}
        ${info.list_hint ? `<div class="form-group mb-3"><label class="form-label">${H.esc(info.list_hint)}</label>
            <input type="text" class="form-input" id="ar-list-id" value="${H.esc(ar.list_id || '')}" placeholder="z.B. 123456"></div>` : '<input type="hidden" id="ar-list-id">'}`;
}

// ─── TAB 2: KI-Benachrichtigung ──────────────────────────────

async function renderKiNotificationTab(area) {
    const membersData = await API.get('/admin/members?limit=50');
    const members = membersData?.members || [];
    area.innerHTML = `
    <div class="card mb-4"><div class="card-body">
        <div class="ems-header">
            <span class="ems-header-icon">&#129302;</span>
            <div class="ems-header-text">
                <div class="font-semibold text-lg">KI-Benachrichtigungs-E-Mail</div>
                <div class="text-sm text-muted">Personalisierte Mail an einzelne Members senden</div>
            </div>
        </div>
        <div class="ems-grid mb-3">
            <div class="form-group"><label class="form-label">Empfaenger</label>
                <select class="form-select" id="ki-user-id">
                    <option value="">-- Member waehlen --</option>
                    ${members.map(m => `<option value="${m.id}">${H.esc(m.name || m.email)} (${H.esc(m.email)})</option>`).join('')}
                </select></div>
            <div class="form-group"><label class="form-label">Betreff</label>
                <input type="text" class="form-input" id="ki-subject" placeholder="z.B. Dein Coach hat eine Idee!"></div>
        </div>
        <div class="form-group mb-3"><label class="form-label">Nachricht</label>
            <textarea class="form-input" id="ki-message" rows="4" placeholder="Die personalisierte Nachricht..." style="resize:vertical"></textarea></div>
        <div class="ems-grid mb-4">
            <div class="form-group"><label class="form-label">CTA-Text (optional)</label>
                <input type="text" class="form-input" id="ki-cta-text" placeholder="z.B. Jetzt ansehen"></div>
            <div class="form-group"><label class="form-label">CTA-URL (optional)</label>
                <input type="text" class="form-input" id="ki-cta-url" placeholder="/chat"></div>
        </div>
        <button class="btn btn-primary" id="ki-send-btn" style="width:100%">&#128228; Benachrichtigung senden</button>
    </div></div>`;

    document.getElementById('ki-send-btn').addEventListener('click', async () => {
        const userId  = document.getElementById('ki-user-id').value;
        const subject = document.getElementById('ki-subject').value.trim();
        const message = document.getElementById('ki-message').value.trim();
        if (!userId || !subject || !message) { Toast.error('Member, Betreff und Nachricht sind erforderlich.'); return; }
        const btn = document.getElementById('ki-send-btn');
        btn.disabled = true; btn.textContent = 'Sendet...';
        const res = await API.post('/admin/mail/ki-notification', {
            user_id:  parseInt(userId),
            subject,
            message,
            cta_text: document.getElementById('ki-cta-text').value.trim(),
            cta_url:  document.getElementById('ki-cta-url').value.trim(),
        });
        btn.disabled = false; btn.innerHTML = '&#128228; Benachrichtigung senden';
        if (res?.sent) Toast.success('KI-Benachrichtigung gesendet!');
        else Toast.error(res?.error || 'Senden fehlgeschlagen.');
    });
}

Router.add('/admin/settings/email', PageAdminEmailSettings, { auth: true, admin: true });
