/**
 * admin-course-payment-providers.js v1.0
 * Erweitert den Kurs-Editor Payment-Tab um LemonSqueezy + Razorpay
 * Patcht das #ce2-provider Dropdown und die Provider-Felder
 */
(function(){
'use strict';

var PROVIDERS = [
    { value: 'lemonsqueezy', label: '\uD83C\uDF4B LemonSqueezy', field: 'lemonsqueezy_variant_id', placeholder: 'Variant-ID (z.B. 123456)', stateKey: 'lemonsqueezy_variant_id' },
    { value: 'razorpay',     label: '\uD83C\uDDEE\uD83C\uDDF3 Razorpay',      field: 'razorpay_plan_id',       placeholder: 'Plan-ID (z.B. plan_xxx)',  stateKey: 'razorpay_plan_id' }
];

/* ── Optionen ins Dropdown einf\u00fcgen ── */
function patchSelect(sel) {
    PROVIDERS.forEach(function(p) {
        if (sel.querySelector('option[value="' + p.value + '"]')) return;
        var opt = document.createElement('option');
        opt.value = p.value;
        opt.textContent = p.label;
        // Falls state schon den Provider hat
        if (window._ce2State && window._ce2State.payment_provider === p.value) opt.selected = true;
        sel.appendChild(opt);
    });
}

/* ── Provider-Felder rendern ── */
function patchProviderFields(sel) {
    var val = sel.value;
    var container = document.getElementById('ce2-provider-fields');
    if (!container) return;
    var prov = PROVIDERS.find(function(p){ return p.value === val; });
    if (!prov) return; // Stripe/Digistore handled by original code

    var st = window._ce2State || {};
    var currentVal = st[prov.stateKey] || '';
    container.innerHTML = '<div class="form-group" style="margin-top:12px;">' +
        '<label class="form-label">' + prov.label + ' Produkt-ID</label>' +
        '<input class="form-input" id="ce2-' + prov.value + '-id" value="' + H.esc(currentVal) + '" placeholder="' + prov.placeholder + '">' +
        '</div>';
}

/* ── State + Payload patchen ── */
function syncExtraFields() {
    var st = window._ce2State;
    if (!st) return;
    PROVIDERS.forEach(function(p) {
        var inp = document.getElementById('ce2-' + p.value + '-id');
        if (inp) st[p.stateKey] = inp.value;
    });
}

/* ── State-Initialisierung patchen ── */
function ensureStateKeys() {
    var st = window._ce2State;
    if (!st) return;
    PROVIDERS.forEach(function(p) {
        if (!(p.stateKey in st)) st[p.stateKey] = '';
    });
}

/* ── Save-Payload patchen (Intercept des fetch-Calls) ── */
var _origFetch = window.fetch;
window.fetch = function(url, opts) {
    if (typeof url === 'string' && opts && opts.method === 'POST' || opts && opts.method === 'PATCH') {
        if (url.match(/\/api\/v1\/admin\/courses(\/\d+)?$/) && opts.body) {
            try {
                var body = JSON.parse(opts.body);
                var st = window._ce2State;
                if (st && body.payment_provider) {
                    PROVIDERS.forEach(function(p) {
                        body[p.stateKey] = st[p.stateKey] || null;
                    });
                    opts.body = JSON.stringify(body);
                }
            } catch(e) {}
        }
    }
    return _origFetch.apply(this, arguments);
};

/* ── Observer: Dropdown erkennen + patchen ── */
var _lastPatchedSel = null;
var obs = new MutationObserver(function() {
    var sel = document.getElementById('ce2-provider');
    if (!sel) { _lastPatchedSel = null; return; }
    if (sel === _lastPatchedSel) return;
    _lastPatchedSel = sel;

    ensureStateKeys();
    patchSelect(sel);

    // Change-Handler erweitern
    sel.addEventListener('change', function() {
        var prov = PROVIDERS.find(function(p){ return p.value === sel.value; });
        if (prov) {
            patchProviderFields(sel);
            if (window._ce2State) window._ce2State.payment_provider = sel.value;
        }
    });

    // Falls bereits ein neuer Provider ausgew\u00e4hlt
    if (PROVIDERS.some(function(p){ return p.value === sel.value; })) {
        patchProviderFields(sel);
    }
});
obs.observe(document.body, { childList: true, subtree: true });

/* ── Save-Button: Extra-Felder syncen ── */
document.addEventListener('click', function(e) {
    if (e.target.id === 'ce2-save' || (e.target.closest && e.target.closest('#ce2-save'))) {
        syncExtraFields();
    }
}, true); // capture phase = vor dem original handler

})();
