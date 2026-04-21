/**
 * glulando — Registration Affiliate Ref Patch v1.1
 * v1.1 (21.04.2026): CONVERSION-FIX — setzt JETZT BEIDE Felder:
 *   - `ref_code` → altes Affiliate-System (User-Opt-In Promo-Codes)
 *   - `ref`      → neues Partner-System (PartnerReferralService, digistore_id)
 *   Vorher wurde nur `ref_code` gesendet, aber der Backend-Hook fuer
 *   Partner-Referrals liest `$input['ref']` — dadurch wurden Signups
 *   nie im Partner-System gezaehlt (total_signups blieb 0).
 * v1.0: Reads ?ref=XYZ from URL, stores in sessionStorage + gl_ref cookie,
 *       patches Auth.register to include ref_code.
 */
(function() {
'use strict';

var REF_KEY = 'gl_ref_code';

// 1. On page load: capture ?ref= from URL into sessionStorage + cookie
function captureRef() {
    var params = new URLSearchParams(location.search);
    var ref = params.get('ref') || params.get('affiliate') || params.get('aff');
    if (!ref) return;
    ref = ref.trim().substring(0, 100);
    if (!ref) return;
    sessionStorage.setItem(REF_KEY, ref);
    // Set cookie as backup (30 days, cross-subdomain)
    var exp = new Date(Date.now() + 30 * 86400000).toUTCString();
    document.cookie = 'gl_ref=' + encodeURIComponent(ref) + ';expires=' + exp + ';path=/;domain=.glulando.de;secure;samesite=lax';
}

// 2. Get stored ref code
function getRefCode() {
    return sessionStorage.getItem(REF_KEY) || null;
}

// 3. Patch Auth.register to include BOTH ref_code (old affiliate system) + ref (new partner system)
function patchAuthRegister() {
    if (typeof Auth === 'undefined') return;
    var origRegister = Auth.register;
    if (!origRegister) return;

    Auth.register = async function(data) {
        var ref = getRefCode();
        if (ref) {
            // v1.1: BOTH fields — backend reads ref_code (old) OR ref (new partner system)
            if (!data.ref_code) data.ref_code = ref;
            if (!data.ref) data.ref = ref;
        }
        var result = await origRegister.call(Auth, data);
        // Clear ref after successful registration
        if (result) {
            sessionStorage.removeItem(REF_KEY);
        }
        return result;
    };
}

// 4. Patch admin signup form submit to include BOTH ref_code + ref
function patchAdminSignup() {
    document.addEventListener('click', function(e) {
        var btn = e.target;
        if (!btn || btn.id !== 'su-submit') return;
        var ref = getRefCode();
        if (!ref) return;
        // Intercept the fetch call by patching the payload
        var origFetch = window.fetch;
        var patched = false;
        window.fetch = function(url, opts) {
            if (!patched && typeof url === 'string' && url.includes('/auth/signup-admin') && opts && opts.body) {
                patched = true;
                try {
                    var body = JSON.parse(opts.body);
                    // v1.1: BOTH fields
                    if (!body.ref_code) body.ref_code = ref;
                    if (!body.ref) body.ref = ref;
                    opts.body = JSON.stringify(body);
                } catch (ex) {}
            }
            // Restore original fetch after use
            if (patched) window.fetch = origFetch;
            return origFetch.apply(this, arguments);
        };
        // Restore after timeout in case the click didn't trigger fetch
        setTimeout(function() { window.fetch = origFetch; }, 3000);
    }, true);
}

// Init
captureRef();
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function() {
        setTimeout(function() { patchAuthRegister(); patchAdminSignup(); }, 500);
    });
} else {
    setTimeout(function() { patchAuthRegister(); patchAdminSignup(); }, 500);
}
})();
