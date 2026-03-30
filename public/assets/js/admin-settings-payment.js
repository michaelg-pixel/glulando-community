/**
 * admin-settings-payment.js v1.1
 * v1.1: Patchet auch den irrefuehrenden Integrationen-Banner
 * v1.0: Fuegt Payment-Tab (Stripe + Digistore24) in /admin/settings ein
 */
(function(){
'use strict';

var _injected = false;

function injectTab(){
    if(_injected) return;
    var tabs = document.getElementById('settings-tabs');
    if(!tabs) return;
    if(tabs.querySelector('[data-tab="payment"]')) return;
    _injected = true;

    /* v1.1: Alten "Integrationen"-Banner entfernen — Payment ist jetzt hier */
    var banner = tabs.previousElementSibling;
    if(banner && banner.classList.contains('card') && banner.textContent.indexOf('Integrationen') !== -1){
        banner.remove();
    }

    var btn = document.createElement('button');
    btn.className = 'tab';
    btn.dataset.tab = 'payment';
    btn.textContent = '\uD83D\uDCB3 Payment';
    tabs.appendChild(btn);

    if(location.hash === '#payment'){
        tabs.querySelectorAll('.tab').forEach(function(t){ t.classList.remove('active'); });
        btn.classList.add('active');
        setTimeout(function(){ renderPaymentTab(); }, 50);
    }

    btn.addEventListener('click', function(){
        tabs.querySelectorAll('.tab').forEach(function(t){ t.classList.remove('active'); });
        btn.classList.add('active');
        renderPaymentTab();
    });
}

async function renderPaymentTab(){
    var tc = document.getElementById('tab-content');
    if(!tc) return;
    tc.innerHTML = '<div class="skeleton" style="height:300px"></div>';

    var sk = {}, ds = {};
    try { var r1 = await API.get('/admin/settings/api-keys'); sk = r1?.api_keys || r1?.keys || r1 || {}; } catch(e){}
    try { var r2 = await API.get('/admin/settings/digistore'); ds = r2?.digistore || r2 || {}; } catch(e){}

    var products = ds.products || [];
    var webhookUrl = location.origin + '/api/webhooks/stripe';
    var ipnUrl = location.origin + '/api/webhooks/digistore24';
    var levelLabels = {free:'\uD83C\uDD93 Free', member:'\uD83D\uDC64 Member', premium:'\u2B50 Premium'};

    tc.innerHTML =
    '<div style="display:grid;grid-template-columns:1fr;gap:16px;">' +
    /* ── Stripe ── */
    '<div class="card" style="border-left:3px solid #635BFF"><div class="card-body">' +
    '<div style="display:flex;align-items:center;gap:10px;margin-bottom:14px;flex-wrap:wrap">' +
    '<span style="font-size:24px">\uD83D\uDCB3</span>' +
    '<div style="flex:1;min-width:120px"><div style="font-weight:700;font-size:15px">Stripe</div>' +
    '<div style="font-size:12px;color:var(--text-muted)">Zahlungen &amp; Abos</div></div>' +
    '<span class="badge badge-' + (sk.stripe_secret_key_configured ? 'success' : 'warning') + '">' +
    (sk.stripe_secret_key_configured ? '\u2705 Konfiguriert' : '\u26A0\uFE0F Nicht eingerichtet') + '</span></div>' +
    field('Publishable Key', 'sp-pk', 'pk_live_...', sk.stripe_publishable_key) +
    field('Secret Key', 'sp-sk', 'sk_live_...', sk.stripe_secret_key) +
    field('Webhook Secret', 'sp-wh', 'whsec_...', sk.stripe_webhook_secret) +
    webhookBox('Webhook-URL', webhookUrl) +
    '<div style="display:flex;gap:8px;margin-top:12px;flex-wrap:wrap">' +
    '<button class="btn btn-primary btn-sm" id="sp-save">\uD83D\uDD12 Stripe speichern</button>' +
    '<button class="btn btn-secondary btn-sm" id="sp-test">\uD83E\uDDEA Testen</button>' +
    '<a href="https://dashboard.stripe.com/webhooks" target="_blank" class="btn btn-ghost btn-sm">\u2197 Stripe Dashboard</a>' +
    '</div></div></div>' +
    /* ── Digistore24 ── */
    '<div class="card" style="border-left:3px solid #00B67A"><div class="card-body">' +
    '<div style="display:flex;align-items:center;gap:10px;margin-bottom:14px;flex-wrap:wrap">' +
    '<span style="font-size:24px">\uD83D\uDED2</span>' +
    '<div style="flex:1;min-width:120px"><div style="font-weight:700;font-size:15px">Digistore24</div>' +
    '<div style="font-size:12px;color:var(--text-muted)">Verkauf &amp; Affiliates</div></div>' +
    '<span class="badge badge-' + (ds.vendor_id ? 'success' : 'warning') + '">' +
    (ds.vendor_id ? '\u2705 Konfiguriert' : '\u26A0\uFE0F Nicht eingerichtet') + '</span></div>' +
    '<div class="form-group" style="margin-bottom:10px"><label class="form-label" style="font-size:13px">Vendor ID</label>' +
    '<input class="form-input" id="ds-vendor" placeholder="Deine Vendor-ID" value="' + H.esc(ds.vendor_id || '') + '"></div>' +
    field('API-Key', 'ds-key', 'API-Key', ds.api_key_configured ? '\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022' : '') +
    field('IPN-Passwort', 'ds-ipn', 'Optional, empfohlen', ds.ipn_password_set ? '\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022' : '') +
    webhookBox('IPN-URL', ipnUrl) +
    '<div style="display:flex;gap:8px;margin-top:12px;flex-wrap:wrap">' +
    '<button class="btn btn-primary btn-sm" id="ds-save">\uD83D\uDD12 Digistore speichern</button>' +
    '<a href="https://www.digistore24.com/vendor/settings/api" target="_blank" class="btn btn-ghost btn-sm">\u2197 Digistore24</a>' +
    '</div></div></div></div>' +
    /* ── Produkt-Mappings ── */
    '<div class="card" style="margin-top:16px">' +
    '<div style="display:flex;justify-content:space-between;align-items:center;padding:14px 16px;border-bottom:1px solid var(--border,#e2e8f0)">' +
    '<div style="font-weight:700;font-size:15px">\uD83D\uDCE6 Produkt-Mappings</div>' +
    '<button class="btn btn-primary btn-sm" id="pm-add">+ Produkt</button></div>' +
    '<div style="padding:12px 16px">' +
    '<div style="font-size:12px;color:var(--text-muted);margin-bottom:10px">Verkn\u00fcpfe Digistore24-Produkte mit Zugangsleveln deiner Community.</div>' +
    (products.length ? productTable(products, levelLabels) : emptyProducts()) +
    '</div></div>' +
    /* ── Info ── */
    '<div class="card" style="margin-top:12px;border-left:3px solid var(--primary,#3b82f6)">' +
    '<div style="padding:12px 16px;font-size:13px">' +
    '\uD83D\uDCA1 <strong>So funktioniert\u2019s:</strong> Stripe/Digistore24 senden bei Kauf einen Webhook. ' +
    'Der Kauf wird getrackt und der Member bekommt automatisch Zugang.' +
    '</div></div>';

    bindEvents();
}

function field(label, id, ph, val){
    return '<div class="form-group" style="margin-bottom:10px"><label class="form-label" style="font-size:13px">' + label + '</label>' +
        '<input class="form-input" id="' + id + '" type="password" placeholder="' + H.esc(ph) + '" value="' + H.esc(val || '') + '"></div>';
}

function webhookBox(label, url){
    return '<div style="padding:8px 12px;border-radius:8px;background:var(--bg-secondary,#f1f5f9);margin-top:8px">' +
        '<div style="font-size:11px;font-weight:600;margin-bottom:4px">\uD83D\uDCCB ' + label + '</div>' +
        '<div style="display:flex;align-items:center;gap:6px">' +
        '<code style="flex:1;font-size:11px;word-break:break-all">' + H.esc(url) + '</code>' +
        '<button class="btn btn-ghost btn-sm sp-copy" data-url="' + H.esc(url) + '" style="flex-shrink:0">\uD83D\uDCCB</button>' +
        '</div></div>';
}

function productTable(products, labels){
    return '<div style="overflow-x:auto"><table style="width:100%;font-size:13px;border-collapse:collapse">' +
        '<thead><tr style="border-bottom:1px solid var(--border,#e2e8f0)">' +
        '<th style="text-align:left;padding:8px 6px;font-size:12px">Produkt-ID</th>' +
        '<th style="text-align:left;padding:8px 6px;font-size:12px">Label</th>' +
        '<th style="text-align:left;padding:8px 6px;font-size:12px">Level</th>' +
        '<th style="padding:8px 6px;width:40px"></th></tr></thead><tbody>' +
        products.map(function(p){
            var pid = p.product_id || p.digistore_product_id || '';
            return '<tr style="border-bottom:1px solid var(--border,#e2e8f0)">' +
                '<td style="padding:8px 6px"><code style="background:var(--bg-secondary);padding:2px 6px;border-radius:4px;font-size:12px">' + H.esc(pid) + '</code></td>' +
                '<td style="padding:8px 6px">' + H.esc(p.label || '\u2014') + '</td>' +
                '<td style="padding:8px 6px">' + (labels[p.access_level] || p.access_level || '\u2014') + '</td>' +
                '<td style="padding:8px 6px"><button class="btn btn-danger btn-sm pm-del" data-id="' + H.esc(pid) + '">\u2715</button></td></tr>';
        }).join('') + '</tbody></table></div>';
}

function emptyProducts(){
    return '<div style="text-align:center;padding:24px 0">' +
        '<div style="font-size:28px;opacity:.3;margin-bottom:6px">\uD83D\uDCE6</div>' +
        '<div style="font-size:13px;color:var(--text-muted)">Noch keine Produkte verkn\u00fcpft.</div></div>';
}

function bindEvents(){
    document.querySelectorAll('.sp-copy').forEach(function(b){
        b.addEventListener('click', function(){ navigator.clipboard?.writeText(b.dataset.url); Toast.success('URL kopiert!'); });
    });

    document.getElementById('sp-save')?.addEventListener('click', async function(){
        var payload = {}, pk = document.getElementById('sp-pk').value, sk = document.getElementById('sp-sk').value, wh = document.getElementById('sp-wh').value;
        if(pk && !pk.startsWith('\u2022')) payload.stripe_publishable_key = pk;
        if(sk && !sk.startsWith('\u2022')) payload.stripe_secret_key = sk;
        if(wh && !wh.startsWith('\u2022')) payload.stripe_webhook_secret = wh;
        if(!Object.keys(payload).length){ Toast.info('Keine \u00C4nderungen'); return; }
        this.disabled = true; this.textContent = '\u23F3 Speichern...';
        await API.patch('/admin/settings/api-keys', payload);
        Toast.success('Stripe gespeichert!');
        this.disabled = false; this.textContent = '\uD83D\uDD12 Stripe speichern';
    });

    document.getElementById('sp-test')?.addEventListener('click', async function(){
        this.disabled = true; this.textContent = '\u23F3';
        var res = await API.post('/admin/settings/api-keys/test', {provider:'stripe'});
        this.disabled = false; this.textContent = '\uD83E\uDDEA Testen';
        if(res?.success) Toast.success('Stripe: Verbindung OK!');
        else Toast.error('Stripe: ' + (res?.message || 'Fehlgeschlagen'));
    });

    document.getElementById('ds-save')?.addEventListener('click', async function(){
        var payload = {}, v = document.getElementById('ds-vendor').value.trim(),
            k = document.getElementById('ds-key').value, i = document.getElementById('ds-ipn').value;
        if(v) payload.vendor_id = v;
        if(k && !k.startsWith('\u2022')) payload.api_key = k;
        if(i && !i.startsWith('\u2022')) payload.ipn_password = i;
        if(!Object.keys(payload).length){ Toast.info('Keine \u00C4nderungen'); return; }
        this.disabled = true; this.textContent = '\u23F3 Speichern...';
        await API.patch('/admin/settings/digistore', payload);
        Toast.success('Digistore24 gespeichert!');
        this.disabled = false; this.textContent = '\uD83D\uDD12 Digistore speichern';
    });

    document.getElementById('pm-add')?.addEventListener('click', function(){
        var ov = document.createElement('div'); ov.className = 'modal-overlay';
        ov.innerHTML = '<div class="modal" style="max-width:440px">' +
            '<div class="modal-header"><h3>\uD83D\uDCE6 Produkt-Mapping</h3>' +
            '<button class="btn btn-ghost btn-sm" id="pm-close">\u2715</button></div>' +
            '<div class="modal-body" style="padding:16px 20px">' +
            '<div class="form-group"><label class="form-label">Digistore24 Produkt-ID *</label>' +
            '<input class="form-input" id="pm-pid" placeholder="z.B. 123456"></div>' +
            '<div class="form-group"><label class="form-label">Bezeichnung</label>' +
            '<input class="form-input" id="pm-label" placeholder="z.B. Pro Monatsabo"></div>' +
            '<div class="form-group"><label class="form-label">Zugangslevel nach Kauf</label>' +
            '<select class="form-select" id="pm-level">' +
            '<option value="free">\uD83C\uDD93 Free</option>' +
            '<option value="member" selected>\uD83D\uDC64 Member</option>' +
            '<option value="premium">\u2B50 Premium</option></select></div></div>' +
            '<div style="padding:0 20px 16px;display:flex;gap:8px">' +
            '<button class="btn btn-secondary" id="pm-cancel" style="flex:1">Abbrechen</button>' +
            '<button class="btn btn-primary" id="pm-submit" style="flex:2">Mapping speichern</button></div></div>';
        document.body.appendChild(ov);
        var close = function(){ ov.remove(); };
        ov.addEventListener('click', function(e){ if(e.target===ov) close(); });
        document.getElementById('pm-close').addEventListener('click', close);
        document.getElementById('pm-cancel').addEventListener('click', close);
        document.getElementById('pm-submit').addEventListener('click', async function(){
            var pid = document.getElementById('pm-pid').value.trim();
            if(!pid){ Toast.error('Produkt-ID erforderlich'); return; }
            this.disabled = true; this.textContent = '\u23F3...';
            var res = await API.post('/admin/settings/digistore/products', {
                product_id: pid, label: document.getElementById('pm-label').value.trim(),
                access_level: document.getElementById('pm-level').value
            });
            if(res){ Toast.success('Mapping gespeichert!'); close(); renderPaymentTab(); }
            else { this.disabled = false; this.textContent = 'Mapping speichern'; }
        });
    });

    document.querySelectorAll('.pm-del').forEach(function(b){
        b.addEventListener('click', async function(){
            if(!confirm('Produkt-Mapping entfernen?')) return;
            await API.del('/admin/settings/digistore/products/' + b.dataset.id);
            Toast.success('Entfernt!'); renderPaymentTab();
        });
    });
}

/* ── Observer ── */
var _obs = new MutationObserver(function(){
    if(location.pathname !== '/admin/settings'){ _injected = false; return; }
    if(document.getElementById('settings-tabs') && !document.querySelector('[data-tab="payment"]')){
        _injected = false; injectTab();
    }
});
_obs.observe(document.body, {childList:true, subtree:true});

var _lp = '';
setInterval(function(){
    var p = location.pathname;
    if(p === _lp) return; _lp = p;
    if(p === '/admin/settings'){ _injected = false; setTimeout(injectTab, 200); }
}, 400);

if(location.pathname === '/admin/settings') setTimeout(injectTab, 300);
})();
