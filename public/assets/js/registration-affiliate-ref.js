/**
 * glulando — Registration Affiliate Ref Patch v1.0
 * Reads ?ref=XYZ from URL, stores in sessionStorage,
 * and injects ref_code into registration payloads.
 * Also sets gl_ref cookie as backup for server-side tracking.
 *
 * 20260414-v001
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

// 3. Patch Auth.register to include ref_code
function patchAuthRegister() {
    if (typeof Auth === 'undefined') return;
    var origRegister = Auth.register;
    if (!origRegister) return;

    Auth.register = async function(data) {
        var ref = getRefCode();
        if (ref && !data.ref_code) {
            data.ref_code = ref;
        }
        var result = await origRegister.call(Auth, data);
        // Clear ref after successful registration
        if (result) {
            sessionStorage.removeItem(REF_KEY);
        }
        return result;
    };
}

// 4. Patch admin signup form submit to include ref_code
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
                    if (!body.ref_code) {
                        body.ref_code = ref;
                        opts.body = JSON.stringify(body);
                    }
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
