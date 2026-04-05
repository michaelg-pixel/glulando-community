/**
 * admin-course-payment-providers.js v1.1
 * v1.1: Fetch-Intercept liest bestehende Werte aus API-Response
 * v1.0: Erweitert den Kurs-Editor Payment-Tab um LemonSqueezy + Razorpay
 */
(function(){
'use strict';

var PROVIDERS = [
    { value: 'lemonsqueezy', label: '\uD83C\uDF4B LemonSqueezy', field: 'lemonsqueezy_variant_id', placeholder: 'Variant-ID (z.B. 123456)', stateKey: 'lemonsqueezy_variant_id' },
    { value: 'razorpay',     label: '\uD83C\uDDEE\uD83C\uDDF3 Razorpay',      field: 'razorpay_plan_id',       placeholder: 'Plan-ID (z.B. plan_xxx)',  stateKey: 'razorpay_plan_id' }
];

/* ── Fetch-Intercept: Werte aus GET /admin/courses/{id} lesen ── */
var _origFetch = window.fetch;
window.fetch = function(url, opts) {
    var method = (opts && opts.method) ? opts.method.toUpperCase() : 'GET';

    // GET: Bestehende Kursdaten abfangen und in State schreiben
    if (typeof url === 'string' && url.match(/\/api\/v1\/admin\/courses\/\d+$/) && method === 'GET') {
        return _origFetch.apply(this, arguments).then(function(resp) {
            var clone = resp.clone();
            clone.json().then(function(json) {
                var course = (json.data && json.data.course) || json.course || json.data || {};
                setTimeout(function() {
                    var st = window._ce2State;
                    if (!st) return;
                    PROVIDERS.forEach(function(p) {
                        if (course[p.stateKey]) st[p.stateKey] = course[p.stateKey];
                    });
                }, 100);
            }).catch(function(){});
            return resp;
        });
    }

    // POST/PATCH: Neue Felder ins Payload einf\u00fcgen
    if (typeof url === 'string' && url.match(/\/api\/v1\/admin\/courses(\/\d+)?$/) && (method === 'POST' || method === 'PATCH') && opts && opts.body) {
        try {
            var body = JSON.parse(opts.body);
            var st = window._ce2State;
            if (st && body.payment_provider) {
                PROVIDERS.forEach(function(p) {
                    body[p.stateKey] = st[p.stateKey] || null;
                });
                opts = Object.assign({}, opts, { body: JSON.stringify(body) });
            }
        } catch(e) {}
    }

    return _origFetch.apply(this, arguments);
};

/* ── Optionen ins Dropdown einf\u00fcgen ── */
function patchSelect(sel) {
    var st = window._ce2State || {};
    PROVIDERS.forEach(function(p) {
        if (sel.querySelector('option[value="' + p.value + '"]')) return;
        var opt = document.createElement('option');
        opt.value = p.value;
        opt.textContent = p.label;
        if (st.payment_provider === p.value) opt.selected = true;
        sel.appendChild(opt);
    });
    // Falls Provider schon gesetzt, Select-Wert korrigieren
    if (PROVIDERS.some(function(p){ return p.value === st.payment_provider; })) {
        sel.value = st.payment_provider;
    }
}

/* ── Provider-Felder rendern ── */
function patchProviderFields(sel) {
    var val = sel.value;
    var container = document.getElementById('ce2-provider-fields');
    if (!container) return;
    var prov = PROVIDERS.find(function(p){ return p.value === val; });
    if (!prov) return;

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

/* ── Observer: Dropdown erkennen + patchen ── */
var _lastPatchedSel = null;
var obs = new MutationObserver(function() {
    var sel = document.getElementById('ce2-provider');
    if (!sel) { _lastPatchedSel = null; return; }
    if (sel === _lastPatchedSel) return;
    _lastPatchedSel = sel;

    ensureStateKeys();
    patchSelect(sel);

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
}, true);

})();
