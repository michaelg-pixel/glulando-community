/**
 * admin-razorpay-payment.js v1.0
 * Injects Razorpay payment card into /admin/settings Payment tab
 * and /superadmin/integrations Payment tab.
 * Ideal fuer Indien/international — UPI, Cards, Netbanking, Wallets.
 */
(function(){
'use strict';

var RAZORPAY_COLOR = '#072654';
var _lastCheck = '';

function buildRazorpayCard(sk) {
    var configured = sk.razorpay_key_id_configured || false;
    var webhookUrl = location.origin + '/api/webhooks/razorpay';

    return '<div class="card" id="razorpay-card" style="border-left:3px solid ' + RAZORPAY_COLOR + '">' +
    '<div class="card-body">' +
    '<div style="display:flex;align-items:center;gap:10px;margin-bottom:14px;flex-wrap:wrap">' +
    '<span style="font-size:24px">\uD83C\uDDEE\uD83C\uDDF3</span>' +
    '<div style="flex:1;min-width:120px">' +
    '<div style="font-weight:700;font-size:15px">Razorpay</div>' +
    '<div style="font-size:12px;color:var(--text-muted)">UPI, Cards, Wallets & Netbanking</div></div>' +
    '<span class="badge badge-' + (configured ? 'success' : 'warning') + '">' +
    (configured ? '\u2705 Konfiguriert' : '\u26A0\uFE0F Nicht eingerichtet') + '</span></div>' +

    '<div class="form-group" style="margin-bottom:10px">' +
    '<label class="form-label" style="font-size:13px">Key ID</label>' +
    '<input class="form-input" id="rp-kid" type="password" placeholder="rzp_live_..." ' +
    'value="' + H.esc(sk.razorpay_key_id || '') + '"></div>' +

    '<div class="form-group" style="margin-bottom:10px">' +
    '<label class="form-label" style="font-size:13px">Key Secret</label>' +
    '<input class="form-input" id="rp-ks" type="password" placeholder="Key Secret" ' +
    'value="' + H.esc(sk.razorpay_key_secret || '') + '"></div>' +

    '<div class="form-group" style="margin-bottom:10px">' +
    '<label class="form-label" style="font-size:13px">Webhook Secret</label>' +
    '<input class="form-input" id="rp-whs" type="password" placeholder="whsec_..." ' +
    'value="' + H.esc(sk.razorpay_webhook_secret || '') + '"></div>' +

    '<div style="padding:8px 12px;border-radius:8px;background:var(--bg-secondary,#f1f5f9);margin-top:8px">' +
    '<div style="font-size:11px;font-weight:600;margin-bottom:4px">\uD83D\uDCCB Webhook-URL</div>' +
    '<div style="display:flex;align-items:center;gap:6px">' +
    '<code style="flex:1;font-size:11px;word-break:break-all">' + H.esc(webhookUrl) + '</code>' +
    '<button class="btn btn-ghost btn-sm rp-copy" data-url="' + H.esc(webhookUrl) + '" style="flex-shrink:0">\uD83D\uDCCB</button>' +
    '</div></div>' +

    '<div style="display:flex;gap:8px;margin-top:12px;flex-wrap:wrap">' +
    '<button class="btn btn-primary btn-sm" id="rp-save">\uD83D\uDD12 Razorpay speichern</button>' +
    '<button class="btn btn-secondary btn-sm" id="rp-test">\uD83E\uDDEA Testen</button>' +
    '<a href="https://dashboard.razorpay.com/app/keys" target="_blank" class="btn btn-ghost btn-sm">\u2197 Razorpay Dashboard</a>' +
    '</div></div></div>';
}

function bindRazorpayEvents() {
    var card = document.getElementById('razorpay-card');
    if (!card) return;

    card.querySelectorAll('.rp-copy').forEach(function(b) {
        b.addEventListener('click', function() {
            navigator.clipboard?.writeText(b.dataset.url);
            Toast.success('URL kopiert!');
        });
    });

    var saveBtn = document.getElementById('rp-save');
    if (saveBtn) saveBtn.addEventListener('click', async function() {
        var payload = {};
        var kid = document.getElementById('rp-kid').value;
        var ks = document.getElementById('rp-ks').value;
        var whs = document.getElementById('rp-whs').value;
        if (kid && !kid.startsWith('\u2022')) payload.razorpay_key_id = kid;
        if (ks && !ks.startsWith('\u2022')) payload.razorpay_key_secret = ks;
        if (whs && !whs.startsWith('\u2022')) payload.razorpay_webhook_secret = whs;
        if (!Object.keys(payload).length) { Toast.info('Keine \u00C4nderungen'); return; }
        saveBtn.disabled = true; saveBtn.textContent = '\u23F3 Speichern...';
        await API.patch('/admin/settings/api-keys', payload);
        Toast.success('Razorpay gespeichert!');
        saveBtn.disabled = false; saveBtn.textContent = '\uD83D\uDD12 Razorpay speichern';
    });

    var testBtn = document.getElementById('rp-test');
    if (testBtn) testBtn.addEventListener('click', async function() {
        testBtn.disabled = true; testBtn.textContent = '\u23F3';
        var res = await API.post('/admin/settings/api-keys/test', { provider: 'razorpay' });
        testBtn.disabled = false; testBtn.textContent = '\uD83E\uDDEA Testen';
        if (res?.success) Toast.success('Razorpay: Verbindung OK!');
        else Toast.error('Razorpay: ' + (res?.message || 'Fehlgeschlagen'));
    });
}

async function tryInjectRazorpay() {
    // Detect payment tab in /admin/settings
    var tc = document.getElementById('tab-content');
    if (!tc) return;
    if (document.getElementById('razorpay-card')) return;

    // Payment tab must be active
    var activeTab = document.querySelector('[data-tab="payment"].active, [data-tab="payment"].tab.active');
    if (!activeTab) return;

    // Find the grid container (contains Stripe + Digistore cards)
    var grid = tc.querySelector('div[style*="grid"]');
    if (!grid) return;

    // Fetch current keys
    var sk = {};
    try {
        var r = await API.get('/admin/settings/api-keys');
        sk = r?.api_keys || r?.keys || r || {};
    } catch(e) {}

    // Insert Razorpay card at end of grid
    var temp = document.createElement('div');
    temp.innerHTML = buildRazorpayCard(sk);
    grid.appendChild(temp.firstElementChild);
    bindRazorpayEvents();
}

// Also handle SuperAdmin integrations Payment tab
async function tryInjectSuperAdmin() {
    var area = document.getElementById('int-tab-content');
    if (!area) return;
    if (document.getElementById('razorpay-card')) return;

    var activeTab = document.querySelector('#int-tabs .tab.active');
    if (!activeTab || activeTab.dataset.tab !== 'payment') return;

    var grid = area.querySelector('.grid-2');
    if (!grid) return;

    var sk = {};
    try {
        var r = await API.get('/admin/settings/api-keys');
        sk = r?.api_keys || r?.keys || r || {};
    } catch(e) {}

    var temp = document.createElement('div');
    temp.innerHTML = buildRazorpayCard(sk);
    grid.appendChild(temp.firstElementChild);
    bindRazorpayEvents();
}

// Poll for payment tab rendering
setInterval(function() {
    var p = location.pathname;
    if (p !== _lastCheck) { _lastCheck = p; }
    if (p === '/admin/settings') tryInjectRazorpay();
    else if (p === '/superadmin/integrations') tryInjectSuperAdmin();
}, 600);

// Listen for tab clicks
document.addEventListener('click', function(e) {
    var btn = e.target.closest('[data-tab="payment"]');
    if (!btn) return;
    setTimeout(function() {
        if (location.pathname === '/admin/settings') tryInjectRazorpay();
        else if (location.pathname === '/superadmin/integrations') tryInjectSuperAdmin();
    }, 400);
});

})();
