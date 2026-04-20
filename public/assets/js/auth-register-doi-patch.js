/**
 * glulando SPA — Register Double-Opt-In + Partner-Ref Patch v1.2
 *
 * Fixt 2 Dinge auf einen Schlag:
 *  1) Nach Register-Submit kommt kein access_token (DOI aktiv) →
 *     alte Auth.register hielt das fuer einen Fehler und schickte auf /login.
 *     Dieser Patch erkennt status='pending_verification' und navigiert
 *     zu /check-email mit Resend-Option.
 *
 *  2) Injektiert den Partner-Referral (?ref=DIGISTORE_ID aus URL) in den
 *     Register-Payload als Feld 'ref' (cookie-frei, aus localStorage).
 *     Zusaetzlich: uebernimmt Legacy 'ref_code' aus sessionStorage
 *     (Promo-Code-Flow von registration-affiliate-ref.js, parallel aktiv).
 *
 * 20260420-v003 — Absender-Hinweis auf kontakt@glulando.de
 */
(function() {
'use strict';

// ─── 1. Partner-Ref aus URL in localStorage cachen (ueberlebt Reload) ───
var PARTNER_REF_KEY = 'gl_partner_ref';

function captureAndCachePartnerRef() {
    try {
        var url = new URLSearchParams(location.search);
        var ref = (url.get('ref') || '').trim().toLowerCase().replace(/\s+/g, '');
        if (ref && /^[a-z0-9_\-]{3,100}$/.test(ref)) {
            localStorage.setItem(PARTNER_REF_KEY, ref);
        }
    } catch (e) {}
}

function getPartnerRef() {
    try { return localStorage.getItem(PARTNER_REF_KEY) || null; } catch (e) { return null; }
}

function clearPartnerRef() {
    try { localStorage.removeItem(PARTNER_REF_KEY); } catch (e) {}
}

function getLegacyRefCode() {
    try { return sessionStorage.getItem('gl_ref_code') || null; } catch (e) { return null; }
}

captureAndCachePartnerRef();

// ─── 2. /check-email Route registrieren ───
function showCheckEmailPage(params, el) {
    var sp = new URLSearchParams(location.search);
    var email = sp.get('email') || '';
    var esc = (typeof H !== 'undefined' && H.esc) ? H.esc : function(s){return s;};

    el.innerHTML = ''
        + '<div class="auth-page"><div class="auth-card" style="max-width:460px;text-align:center;">'
        + '  <div class="logo"><span>glu</span>lando</div>'
        + '  <div style="font-size:56px;margin:16px 0 8px;">&#128231;</div>'
        + '  <h1 style="font-size:22px;margin-bottom:8px;">Pr&uuml;fe dein Postfach</h1>'
        + '  <p class="text-muted" style="margin-bottom:18px;line-height:1.55;">'
        + '    Wir haben dir eine Best&auml;tigungs-Mail geschickt'
        + (email ? ' an <strong>' + esc(email) + '</strong>' : '') + '.<br>'
        + '    Klicke den Link in der Mail, um deinen Zugang zu aktivieren.'
        + '  </p>'
        + '  <div style="background:#FEF3C7;border:1px solid #FCD34D;border-radius:8px;padding:12px 14px;font-size:13px;color:#92400E;margin-bottom:16px;text-align:left;">'
        + '    <strong>Keine Mail?</strong> Pr&uuml;fe deinen Spam-Ordner. Die Mail kommt von <em>kontakt@glulando.de</em>.'
        + '  </div>'
        + '  <button class="btn btn-secondary btn-block" id="doi-resend">Mail erneut senden</button>'
        + '  <div id="doi-resend-status" class="text-sm text-muted" style="margin-top:10px;min-height:18px;"></div>'
        + '  <p style="text-align:center;margin-top:20px;"><a href="/login" data-link>Zum Login</a></p>'
        + '</div></div>';

    var btn = document.getElementById('doi-resend');
    var status = document.getElementById('doi-resend-status');
    var cooldown = 0;

    btn.addEventListener('click', async function() {
        if (!email) { status.textContent = 'Keine E-Mail bekannt — bitte neu registrieren.'; return; }
        if (cooldown > 0) return;
        btn.disabled = true;
        status.textContent = 'Wird gesendet...';
        try {
            var res = await fetch((window.API ? API.base : '/api/v1') + '/auth/resend-verification', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'include',
                body: JSON.stringify({ email: email })
            });
            var data = await res.json();
            status.innerHTML = res.ok
                ? '<span style="color:#22C55E;">&#10003; Neue Mail unterwegs. Pr&uuml;fe dein Postfach.</span>'
                : '<span style="color:#EF4444;">' + esc(data.message || 'Fehler beim Senden.') + '</span>';
        } catch (e) {
            status.innerHTML = '<span style="color:#EF4444;">Netzwerkfehler.</span>';
        }
        cooldown = 30;
        var tick = setInterval(function() {
            cooldown--;
            btn.textContent = cooldown > 0 ? 'Erneut in ' + cooldown + 's' : 'Mail erneut senden';
            if (cooldown <= 0) { clearInterval(tick); btn.disabled = false; }
        }, 1000);
        btn.textContent = 'Erneut in 30s';
    });
}

if (typeof Router !== 'undefined' && Router.add) {
    Router.add('/check-email', showCheckEmailPage, { auth: false });
}

// ─── 3. Auth.register patchen ───
function patchAuthRegister() {
    if (typeof Auth === 'undefined' || !Auth.register) { return false; }
    if (Auth.__doiPatchApplied) return true;
    Auth.__doiPatchApplied = true;

    Auth.register = async function(formData) {
        try {
            var payload = Object.assign({}, formData);
            if (payload.first_name && !payload.name) {
                payload.name = (payload.first_name + ' ' + (payload.last_name || '')).trim();
            }
            // Partner-Ref aus localStorage (cookie-frei, ueberlebt Reload)
            var pref = getPartnerRef();
            if (pref && !payload.ref) payload.ref = pref;
            // Legacy ref_code aus sessionStorage (alter Promo-Code-Flow, parallel aktiv)
            var legacyRef = getLegacyRefCode();
            if (legacyRef && !payload.ref_code) payload.ref_code = legacyRef;

            var res = await fetch(API.base + '/auth/register', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'include',
                body: JSON.stringify(payload)
            });
            var data = await res.json();

            // DOI-Flow: Backend gibt status='pending_verification' zurueck
            if (res.ok && data && data.data && data.data.status === 'pending_verification') {
                clearPartnerRef();
                try { sessionStorage.removeItem('gl_ref_code'); } catch (e) {}
                var email = data.data.email || payload.email || '';
                Router.navigate('/check-email' + (email ? '?email=' + encodeURIComponent(email) : ''));
                return false;
            }

            if (!res.ok) {
                Toast.error((data && data.message) || 'Registrierung fehlgeschlagen');
                return false;
            }

            // Legacy-Flow: Token sofort erhalten (z.B. wenn DOI spaeter deaktiviert wird)
            if (data.data && data.data.access_token) {
                State.token = data.data.access_token;
                State.user = data.data.user;
                localStorage.setItem('gl_token', State.token);
                if (data.data.refresh_token) localStorage.setItem('gl_refresh', data.data.refresh_token);
                Auth.scheduleRefresh();
                clearPartnerRef();
                try { sessionStorage.removeItem('gl_ref_code'); } catch (e) {}
                return true;
            }

            // Safety-Fallback: Success ohne Token und ohne pending → zu /check-email
            clearPartnerRef();
            Router.navigate('/check-email' + (payload.email ? '?email=' + encodeURIComponent(payload.email) : ''));
            return false;
        } catch (e) {
            console.error('[DOI-Patch] Register error:', e);
            Toast.error('Serverfehler — bitte versuche es erneut');
            return false;
        }
    };
    return true;
}

function boot() {
    if (!patchAuthRegister()) { setTimeout(boot, 100); }
}
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot);
} else {
    boot();
}

})();
