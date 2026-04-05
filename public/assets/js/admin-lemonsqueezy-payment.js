/**
 * admin-lemonsqueezy-payment.js v1.0
 * Fuegt LemonSqueezy als Merchant of Record zum Payment-Tab hinzu
 * Patcht: /superadmin/integrations (Payment-Tab) + /admin/settings (Payment-Tab)
 */
(function () {
    'use strict';

    const LS_COLOR   = '#FFC107';
    const LS_WEBHOOK = '/api/webhooks/lemonsqueezy';

    function webhookUrl() { return location.origin + LS_WEBHOOK; }
    function mask(v)      { return v ? '\u2022\u2022\u2022\u2022\u2022\u2022' + String(v).slice(-4) : ''; }

    /* ── Card HTML ── */
    function cardHtml(ls) {
        const ok = !!(ls.ls_api_key);
        return '<div id="ls-payment-card" class="card" style="border-left:3px solid ' + LS_COLOR + ';margin-top:16px;">' +
        '<div class="card-body">' +

        /* Header */
        '<div style="display:flex;align-items:center;gap:10px;margin-bottom:12px;flex-wrap:wrap;">' +
        '<span style="font-size:26px;">\uD83C\uDF4B</span>' +
        '<div style="flex:1;min-width:120px;">' +
        '<div style="font-weight:700;font-size:15px;">LemonSqueezy</div>' +
        '<div style="font-size:12px;color:var(--text-muted);">Merchant of Record &middot; Globale Steuern automatisch</div>' +
        '</div>' +
        '<span class="badge badge-' + (ok ? 'success' : 'warning') + '">' + (ok ? '\u2705 Konfiguriert' : '\u26A0\uFE0F Nicht eingerichtet') + '</span>' +
        '<span class="badge badge-info" style="font-size:10px;">5% &middot; Kein Steueraufwand</span>' +
        '</div>' +

        /* Info-Box */
        '<div style="background:var(--bg-secondary);border-radius:8px;padding:10px 14px;margin-bottom:12px;">' +
        '<div style="font-size:12px;font-weight:600;margin-bottom:6px;">\u2705 Was LemonSqueezy automatisch erledigt:</div>' +
        '<div style="display:flex;flex-wrap:wrap;gap:6px;font-size:12px;color:var(--text-muted);">' +
        '<span>\uD83C\uDDEE\uD83C\uDDF3 Indien GST 18%</span><span>\uD83C\uDDF3\uD83C\uDDEC Nigeria</span>' +
        '<span>\uD83C\uDDF5\uD83C\uDDED Philippines VAT</span><span>\uD83C\uDDFA\uD83C\uDDF8 US Sales Tax</span>' +
        '<span>\uD83C\uDDEC\uD83C\uDDE7 UK VAT</span><span>\uD83C\uDDE6\uD83C\uDDFA Australia GST</span>' +
        '</div>' +
        '<div style="font-size:11px;color:var(--text-muted);margin-top:6px;">' +
        '\uD83D\uDCB6 Auszahlung 2&times;/Monat per Banküberweisung direkt in EUR auf dein Konto</div>' +
        '</div>' +

        /* Fields */
        '<div class="form-group" style="margin-bottom:10px;">' +
        '<label class="form-label" style="font-size:13px;">Store ID</label>' +
        '<input class="form-input" id="ls-store-id" placeholder="z.B. 12345" value="' + H.esc(ls.ls_store_id || '') + '"></div>' +

        '<div class="form-group" style="margin-bottom:10px;">' +
        '<label class="form-label" style="font-size:13px;">API Key</label>' +
        '<input class="form-input" id="ls-api-key" type="password" placeholder="eyJ0eXAi..." value="' + H.esc(mask(ls.ls_api_key)) + '"></div>' +

        '<div class="form-group" style="margin-bottom:10px;">' +
        '<label class="form-label" style="font-size:13px;">Webhook Secret</label>' +
        '<input class="form-input" id="ls-wh-secret" type="password" placeholder="Signing Secret" value="' + H.esc(mask(ls.ls_webhook_secret)) + '"></div>' +

        /* Webhook URL */
        '<div style="background:var(--bg-secondary);border-radius:8px;padding:8px 12px;margin-bottom:12px;">' +
        '<div style="font-size:11px;font-weight:600;margin-bottom:4px;">\uD83D\uDCCB Webhook-URL (in LemonSqueezy eintragen)</div>' +
        '<div style="display:flex;align-items:center;gap:6px;">' +
        '<code style="flex:1;font-size:11px;word-break:break-all;">' + H.esc(webhookUrl()) + '</code>' +
        '<button class="btn btn-ghost btn-sm" id="ls-copy-wh" data-url="' + H.esc(webhookUrl()) + '">\uD83D\uDCCB</button>' +
        '</div></div>' +

        /* Actions */
        '<div style="display:flex;gap:8px;flex-wrap:wrap;">' +
        '<button class="btn btn-primary btn-sm" id="ls-save">\uD83D\uDCBE Speichern</button>' +
        '<button class="btn btn-secondary btn-sm" id="ls-test">\uD83E\uDDEA Testen</button>' +
        '<a href="https://app.lemonsqueezy.com/settings/api" target="_blank" class="btn btn-ghost btn-sm">\u2197 LemonSqueezy</a>' +
        '<a href="https://docs.lemonsqueezy.com/help/getting-started/getting-paid" target="_blank" class="btn btn-ghost btn-sm" style="font-size:11px;">\uD83D\uDCB6 Auszahlungen</a>' +
        '</div>' +
        '</div></div>';
    }

    /* ── Events ── */
    function bindEvents() {
        document.getElementById('ls-copy-wh')?.addEventListener('click', function () {
            navigator.clipboard?.writeText(this.dataset.url);
            Toast.success('Webhook-URL kopiert!');
        });

        document.getElementById('ls-save')?.addEventListener('click', async function () {
            const payload  = {};
            const storeId  = (document.getElementById('ls-store-id')?.value  || '').trim();
            const apiKey   = (document.getElementById('ls-api-key')?.value   || '');
            const whSecret = (document.getElementById('ls-wh-secret')?.value || '');

            if (storeId)                           payload.ls_store_id      = storeId;
            if (apiKey   && !apiKey.startsWith('\u2022'))   payload.ls_api_key       = apiKey;
            if (whSecret && !whSecret.startsWith('\u2022')) payload.ls_webhook_secret = whSecret;

            if (!Object.keys(payload).length) { Toast.info('Keine \u00c4nderungen'); return; }

            this.disabled = true; this.textContent = '\u23F3...';
            await API.patch('/admin/settings/api-keys', payload);
            Toast.success('LemonSqueezy gespeichert! \uD83C\uDF4B');
            this.disabled = false; this.textContent = '\uD83D\uDCBE Speichern';
        });

        document.getElementById('ls-test')?.addEventListener('click', async function () {
            this.disabled = true; this.textContent = '\u23F3';
            const res = await API.post('/admin/settings/api-keys/test', { provider: 'lemonsqueezy' });
            this.disabled = false; this.textContent = '\uD83E\uDDEA Testen';
            if (res?.success) Toast.success('LemonSqueezy: Verbindung OK! \uD83C\uDF4B');
            else Toast.error('LemonSqueezy: ' + (res?.message || 'Fehlgeschlagen'));
        });
    }

    /* ── Inject ── */
    async function injectCard(container) {
        if (document.getElementById('ls-payment-card')) return;

        let ls = {};
        try {
            const r = await API.get('/admin/settings/api-keys');
            const k = r?.keys || r?.api_keys || r || {};
            ls = { ls_store_id: k.ls_store_id || '', ls_api_key: k.ls_api_key || '', ls_webhook_secret: k.ls_webhook_secret || '' };
        } catch (e) {}

        const wrap = document.createElement('div');
        wrap.innerHTML = cardHtml(ls);
        container.appendChild(wrap.firstElementChild);
        bindEvents();
    }

    /* ── Detect payment tab active ── */
    function isPaymentVisible(root) {
        if (!root) return false;
        return !!(root.querySelector('#pay-stripe-sk') || root.querySelector('#pay-ds-vendor') ||
                  root.querySelector('#sp-sk')         || root.querySelector('#ds-vendor'));
    }

    /* ── Single Observer ── */
    var _obs = new MutationObserver(function () {
        var areas = [
            document.getElementById('int-tab-content'),
            document.getElementById('tab-content'),
        ];
        areas.forEach(function (area) {
            if (!area) return;
            if (!isPaymentVisible(area)) return;
            if (area.querySelector('#ls-payment-card')) return;
            injectCard(area);
        });
    });
    _obs.observe(document.body, { childList: true, subtree: true });

})();
