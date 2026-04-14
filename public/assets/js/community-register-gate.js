/**
 * glulando — Community Registration Gate v1.0
 * Modal-Popup fuer Besucher auf Community-Subdomains.
 * Captures ?ref= affiliate code, optional Push opt-in.
 * Tracks: IP, Timestamp, Affiliate-ID in /admin/members.
 *
 * Flow:
 * 1. Affiliate teilt: https://community.glulando.de?ref=PROMO_CODE
 * 2. Besucher landet auf Community → Popup oeffnet sich
 * 3. Name, Email, Passwort, AGB (Pflicht), Push (optional)
 * 4. Hidden Field: ref_code aus URL
 * 5. Nach Registrierung: Popup schliesst, Push wird ggf. aktiviert
 *
 * 20260414-v001
 */
(function() {
'use strict';

// Nur auf Community-Subdomains, nicht auf glulando.de selbst
var host = location.hostname;
var isSub = host.includes('.glulando.de') && !['www','app','bridge'].includes(host.split('.')[0]);
if (!isSub && host !== 'glulando.de') return;

// Nicht wenn bereits eingeloggt
function isLoggedIn() {
    if (typeof State !== 'undefined' && State.user && State.user.id) return true;
    if (window.GL_USER && window.GL_USER.id) return true;
    return !!localStorage.getItem('gl_token');
}

// Ref-Code aus URL lesen
function getRefFromUrl() {
    var p = new URLSearchParams(location.search);
    return p.get('ref') || p.get('affiliate') || p.get('aff') || '';
}

// Branding laden
async function loadBranding() {
    try {
        var r = await fetch('/api/v1/platform/info');
        var d = await r.json();
        return d && d.data ? d.data : {};
    } catch (e) { return {}; }
}

// VAPID Push subscribe
async function subscribePush() {
    if (!('serviceWorker' in navigator) || !('PushManager' in window)) return;
    try {
        var perm = await Notification.requestPermission();
        if (perm !== 'granted') return;
        var reg = await navigator.serviceWorker.register('/sw.js', { scope: '/' });
        var vr = await fetch('/api/v1/push/vapid-key');
        var vd = await vr.json();
        if (!vd.publicKey) return;
        var pad = '='.repeat((4 - vd.publicKey.length % 4) % 4);
        var b64 = (vd.publicKey + pad).replace(/-/g, '+').replace(/_/g, '/');
        var raw = atob(b64);
        var arr = new Uint8Array(raw.length);
        for (var i = 0; i < raw.length; i++) arr[i] = raw.charCodeAt(i);
        var sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: arr });
        var json = sub.toJSON();
        var token = (typeof State !== 'undefined' && State.token) || localStorage.getItem('gl_token');
        await fetch('/api/v1/push/subscribe', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
            body: JSON.stringify({ endpoint: json.endpoint, keys: json.keys })
        });
        localStorage.setItem('gl_push_asked', 'yes');
    } catch (e) { console.warn('[RegGate] push error', e); }
}

function esc(s) { var d = document.createElement('div'); d.textContent = s || ''; return d.innerHTML; }

// Popup anzeigen
async function showRegisterGate() {
    if (document.getElementById('gl-reg-gate')) return;
    var brand = await loadBranding();
    var color = brand.primary_color || '#6366f1';
    var name = brand.webapp_name || 'Community';
    var logo = brand.logo_url || '';
    var ref = getRefFromUrl();

    var overlay = document.createElement('div');
    overlay.id = 'gl-reg-gate';
    overlay.innerHTML = '<style>' +
        '#gl-reg-gate{position:fixed;inset:0;z-index:999999;background:rgba(0,0,0,.6);' +
        'display:flex;align-items:center;justify-content:center;padding:16px;overflow-y:auto;' +
        '-webkit-overflow-scrolling:touch;backdrop-filter:blur(4px)}' +
        '.rg-card{max-width:420px;width:100%;background:#fff;border-radius:16px;padding:28px 24px;' +
        'position:relative;animation:rgSlide .3s ease}' +
        '.dark .rg-card{background:#1e293b;color:#e2e8f0}' +
        '@keyframes rgSlide{from{transform:translateY(20px);opacity:0}to{transform:translateY(0);opacity:1}}' +
        '.rg-logo{text-align:center;margin-bottom:16px}' +
        '.rg-logo img{height:48px;border-radius:8px}' +
        '.rg-title{font-size:20px;font-weight:700;text-align:center;margin-bottom:4px}' +
        '.rg-sub{font-size:14px;color:#64748b;text-align:center;margin-bottom:20px}' +
        '.dark .rg-sub{color:#94a3b8}' +
        '.rg-input{width:100%;padding:10px 14px;border:1px solid #d1d5db;border-radius:8px;font-size:15px;' +
        'margin-bottom:12px;background:transparent;color:inherit;box-sizing:border-box}' +
        '.dark .rg-input{border-color:#475569}' +
        '.rg-input:focus{outline:none;border-color:' + color + ';box-shadow:0 0 0 3px ' + color + '22}' +
        '.rg-row{display:flex;gap:10px}' +
        '.rg-row .rg-input{flex:1;min-width:0}' +
        '.rg-check{display:flex;align-items:flex-start;gap:10px;margin-bottom:12px;font-size:13px;cursor:pointer}' +
        '.rg-check input{width:18px;height:18px;margin-top:2px;flex-shrink:0;accent-color:' + color + '}' +
        '.rg-btn{width:100%;padding:14px;border:none;border-radius:10px;font-size:16px;font-weight:700;' +
        'cursor:pointer;color:#fff;background:' + color + ';transition:all .2s;margin-top:4px}' +
        '.rg-btn:hover{filter:brightness(1.1);transform:translateY(-1px)}' +
        '.rg-btn:disabled{opacity:.5;cursor:not-allowed;transform:none}' +
        '.rg-err{color:#ef4444;font-size:13px;margin-bottom:10px;display:none}' +
        '.rg-push-row{background:#f0f9ff;border:1px solid #bae6fd;border-radius:8px;padding:10px 12px;margin-bottom:14px}' +
        '.dark .rg-push-row{background:#1e3a5f;border-color:#2563eb44}' +
        '@media(max-width:480px){.rg-card{padding:24px 18px;border-radius:12px}}' +
        '</style>' +
        '<div class="rg-card">' +
        (logo ? '<div class="rg-logo"><img src="' + esc(logo) + '" alt=""></div>' : '') +
        '<div class="rg-title">Willkommen bei ' + esc(name) + '</div>' +
        '<div class="rg-sub">Erstelle dein kostenloses Konto</div>' +
        '<div class="rg-err" id="rg-err"></div>' +
        '<div class="rg-row">' +
        '<input class="rg-input" id="rg-first" placeholder="Vorname *" autocomplete="given-name">' +
        '<input class="rg-input" id="rg-last" placeholder="Nachname" autocomplete="family-name">' +
        '</div>' +
        '<input class="rg-input" id="rg-email" type="email" placeholder="E-Mail *" autocomplete="email">' +
        '<input class="rg-input" id="rg-pw" type="password" placeholder="Passwort (mind. 8 Zeichen) *" autocomplete="new-password">' +
        '<input type="hidden" id="rg-ref" value="' + esc(ref) + '">' +
        '<label class="rg-check">' +
        '<input type="checkbox" id="rg-tos" required>' +
        '<span>Ich akzeptiere die <a href="/legal/tos" target="_blank" style="color:' + color + '">AGB</a> ' +
        'und <a href="/legal/privacy" target="_blank" style="color:' + color + '">Datenschutzerkl\u00e4rung</a>. *</span>' +
        '</label>' +
        '<div class="rg-push-row">' +
        '<label class="rg-check" style="margin-bottom:0">' +
        '<input type="checkbox" id="rg-push" checked>' +
        '<span>\uD83D\uDD14 Push-Benachrichtigungen aktivieren, um nichts zu verpassen</span>' +
        '</label>' +
        '</div>' +
        '<button class="rg-btn" id="rg-submit">\uD83D\uDE80 Kostenlos registrieren</button>' +
        '<div style="text-align:center;margin-top:14px;font-size:13px;">' +
        'Bereits ein Konto? <a href="/login" style="color:' + color + ';font-weight:600;">Anmelden</a>' +
        '</div>' +
        '</div>';
    document.body.appendChild(overlay);

    // Login-Link soll Popup schliessen und zur Login-Seite navigieren
    overlay.querySelector('a[href="/login"]').addEventListener('click', function(e) {
        e.preventDefault();
        overlay.remove();
        if (typeof Router !== 'undefined') Router.navigate('/login');
        else location.href = '/login';
    });

    // Submit
    document.getElementById('rg-submit').addEventListener('click', async function() {
        var errEl = document.getElementById('rg-err');
        errEl.style.display = 'none';
        var first = (document.getElementById('rg-first').value || '').trim();
        var last = (document.getElementById('rg-last').value || '').trim();
        var email = (document.getElementById('rg-email').value || '').trim();
        var pw = document.getElementById('rg-pw').value || '';
        var tos = document.getElementById('rg-tos').checked;
        var wantPush = document.getElementById('rg-push').checked;
        var refCode = document.getElementById('rg-ref').value || '';

        if (!first) { errEl.textContent = 'Vorname ist erforderlich'; errEl.style.display = 'block'; return; }
        if (!email || !email.includes('@')) { errEl.textContent = 'G\u00fcltige E-Mail eingeben'; errEl.style.display = 'block'; return; }
        if (pw.length < 8) { errEl.textContent = 'Passwort: mind. 8 Zeichen'; errEl.style.display = 'block'; return; }
        if (!tos) { errEl.textContent = 'Bitte AGB akzeptieren'; errEl.style.display = 'block'; return; }

        var btn = this;
        btn.disabled = true;
        btn.textContent = 'Wird erstellt...';

        try {
            var payload = {
                first_name: first, last_name: last,
                email: email, password: pw, tos: 'on'
            };
            if (refCode) payload.ref_code = refCode;

            var res = await fetch('/api/v1/register', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'include',
                body: JSON.stringify(payload)
            });
            var data = await res.json();

            if (!res.ok) {
                errEl.textContent = data.message || 'Registrierung fehlgeschlagen';
                errEl.style.display = 'block';
                btn.disabled = false;
                btn.textContent = '\uD83D\uDE80 Kostenlos registrieren';
                return;
            }

            // Token speichern
            var token = data.data ? data.data.access_token : data.access_token;
            var user = data.data ? data.data.user : data.user;
            if (typeof State !== 'undefined') { State.token = token; State.user = user; }
            localStorage.setItem('gl_token', token);
            if (data.data && data.data.refresh_token) localStorage.setItem('gl_refresh', data.data.refresh_token);

            // Push aktivieren wenn gewuenscht
            if (wantPush) {
                try { await subscribePush(); } catch (e) {}
            }

            // Popup schliessen + Seite neu laden
            btn.textContent = '\u2705 Willkommen!';
            setTimeout(function() {
                overlay.remove();
                location.reload();
            }, 800);

        } catch (e) {
            errEl.textContent = 'Netzwerkfehler — bitte erneut versuchen';
            errEl.style.display = 'block';
            btn.disabled = false;
            btn.textContent = '\uD83D\uDE80 Kostenlos registrieren';
        }
    });

    // Enter-Taste
    ['rg-first','rg-last','rg-email','rg-pw'].forEach(function(id) {
        var el = document.getElementById(id);
        if (el) el.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') { e.preventDefault(); document.getElementById('rg-submit').click(); }
        });
    });
}

// Init: Warten bis klar ist ob User eingeloggt oder nicht
function init() {
    // Nicht auf Login/Register-Seiten
    var path = location.hash ? location.hash.replace('#', '') : location.pathname;
    if (['/login','/register','/signup','/reset-password','/legal/tos','/legal/privacy'].includes(path)) return;

    var attempts = 0;
    var check = function() {
        attempts++;
        if (isLoggedIn()) return; // Eingeloggt → kein Popup
        if (attempts < 8) { setTimeout(check, 500); return; } // Warte auf Auth-Check
        // Nach 4 Sekunden: nicht eingeloggt → Popup zeigen
        showRegisterGate();
    };
    setTimeout(check, 500);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function() { setTimeout(init, 300); });
} else {
    setTimeout(init, 300);
}
})();
