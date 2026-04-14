/**
 * glulando — Community Registration Gate v2.1
 * v2.1: Works on glulando.de (no subdomain needed), excludes /admin/* paths
 * Push-only Registrierung: Nur Name + AGB + Push.
 * Kein E-Mail, kein Passwort.
 * Hidden Field: Affiliate ref_code aus URL.
 * Tracking: IP, Zeitstempel, Affiliate-ID in /admin/members.
 *
 * Flow:
 * 1. Affiliate teilt: https://glulando.de?ref=PROMO_CODE
 *    oder: https://glulando.de/dashboard?ref=PROMO_CODE
 * 2. Besucher landet → Popup oeffnet sich
 * 3. Name eingeben, AGB akzeptieren, Push aktivieren
 * 4. Backend erstellt minimalen User → Push-Subscription
 * 5. Popup schliesst, alles getrackt unter /admin/members
 *
 * 20260414-v003
 */
(function() {
'use strict';

// Funktioniert auf glulando.de UND auf Subdomains
var host = location.hostname;
var isGlulando = host === 'glulando.de';
var isSub = host.includes('.glulando.de') && !['www','app','bridge'].includes(host.split('.')[0]);
if (!isGlulando && !isSub) return;

function isLoggedIn() {
    if (typeof State !== 'undefined' && State.user && State.user.id) return true;
    if (window.GL_USER && window.GL_USER.id) return true;
    return !!localStorage.getItem('gl_token');
}

function isAdminPath(path) {
    return path.startsWith('/admin') || path.startsWith('/superadmin') ||
           path.startsWith('/signup') || path.startsWith('/login') ||
           path.startsWith('/register') || path.startsWith('/reset-password') ||
           path.startsWith('/legal/');
}

function getRefFromUrl() {
    var p = new URLSearchParams(location.search);
    return p.get('ref') || p.get('affiliate') || p.get('aff') || '';
}

async function loadBranding() {
    try {
        var r = await fetch('/api/v1/platform/info');
        var d = await r.json();
        return d && d.data ? d.data : {};
    } catch (e) { return {}; }
}

function esc(s) { var d = document.createElement('div'); d.textContent = s || ''; return d.innerHTML; }

async function subscribePush(token) {
    if (!('serviceWorker' in navigator) || !('PushManager' in window)) return false;
    try {
        var perm = await Notification.requestPermission();
        if (perm !== 'granted') return false;
        var reg = await navigator.serviceWorker.register('/sw.js', { scope: '/' });
        var vr = await fetch('/api/v1/push/vapid-key');
        var vd = await vr.json();
        if (!vd.publicKey) return false;
        var pad = '='.repeat((4 - vd.publicKey.length % 4) % 4);
        var b64 = (vd.publicKey + pad).replace(/-/g, '+').replace(/_/g, '/');
        var raw = atob(b64);
        var arr = new Uint8Array(raw.length);
        for (var i = 0; i < raw.length; i++) arr[i] = raw.charCodeAt(i);
        var sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: arr });
        var json = sub.toJSON();
        await fetch('/api/v1/push/subscribe', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Authorization': 'Bearer ' + token },
            body: JSON.stringify({ endpoint: json.endpoint, keys: json.keys })
        });
        localStorage.setItem('gl_push_asked', 'yes');
        return true;
    } catch (e) { console.warn('[RegGate] push error', e); return false; }
}

async function showRegisterGate() {
    if (document.getElementById('gl-reg-gate')) return;
    var brand = await loadBranding();
    var color = brand.primary_color || '#6366f1';
    var name = brand.webapp_name || 'glulando';
    var logo = brand.logo_url || '';
    var ref = getRefFromUrl();

    var overlay = document.createElement('div');
    overlay.id = 'gl-reg-gate';
    overlay.innerHTML = '<style>' +
        '#gl-reg-gate{position:fixed;inset:0;z-index:999999;background:rgba(0,0,0,.6);' +
        'display:flex;align-items:center;justify-content:center;padding:16px;overflow-y:auto;' +
        '-webkit-overflow-scrolling:touch;backdrop-filter:blur(4px)}' +
        '.rg-card{max-width:400px;width:100%;background:#fff;border-radius:16px;padding:28px 24px;' +
        'position:relative;animation:rgSlide .3s ease}' +
        '.dark .rg-card{background:#1e293b;color:#e2e8f0}' +
        '@keyframes rgSlide{from{transform:translateY(20px);opacity:0}to{transform:translateY(0);opacity:1}}' +
        '.rg-logo{text-align:center;margin-bottom:16px}' +
        '.rg-logo img{height:48px;border-radius:8px}' +
        '.rg-title{font-size:20px;font-weight:700;text-align:center;margin-bottom:4px}' +
        '.rg-sub{font-size:14px;color:#64748b;text-align:center;margin-bottom:20px;line-height:1.5}' +
        '.dark .rg-sub{color:#94a3b8}' +
        '.rg-input{width:100%;padding:12px 14px;border:1px solid #d1d5db;border-radius:10px;font-size:15px;' +
        'margin-bottom:12px;background:transparent;color:inherit;box-sizing:border-box}' +
        '.dark .rg-input{border-color:#475569}' +
        '.rg-input:focus{outline:none;border-color:' + color + ';box-shadow:0 0 0 3px ' + color + '22}' +
        '.rg-row{display:flex;gap:10px}' +
        '.rg-row .rg-input{flex:1;min-width:0}' +
        '.rg-check{display:flex;align-items:flex-start;gap:10px;margin-bottom:12px;font-size:13px;cursor:pointer}' +
        '.rg-check input{width:18px;height:18px;margin-top:1px;flex-shrink:0;accent-color:' + color + '}' +
        '.rg-btn{width:100%;padding:14px;border:none;border-radius:10px;font-size:16px;font-weight:700;' +
        'cursor:pointer;color:#fff;background:' + color + ';transition:all .2s;margin-top:4px}' +
        '.rg-btn:hover{filter:brightness(1.1);transform:translateY(-1px)}' +
        '.rg-btn:disabled{opacity:.5;cursor:not-allowed;transform:none}' +
        '.rg-err{color:#ef4444;font-size:13px;margin-bottom:10px;display:none}' +
        '.rg-push-box{background:#f0f9ff;border:1px solid #bae6fd;border-radius:10px;padding:12px 14px;margin-bottom:14px}' +
        '.dark .rg-push-box{background:#1e3a5f;border-color:#2563eb44}' +
        '@media(max-width:480px){.rg-card{padding:24px 18px;border-radius:12px}.rg-title{font-size:18px}}' +
        '</style>' +
        '<div class="rg-card">' +
        (logo ? '<div class="rg-logo"><img src="' + esc(logo) + '" alt=""></div>' : '') +
        '<div class="rg-title">Willkommen bei ' + esc(name) + '</div>' +
        '<div class="rg-sub">Trag dich ein und verpasse keine Updates, exklusive Inhalte und Launch-Angebote.</div>' +
        '<div class="rg-err" id="rg-err"></div>' +
        '<div class="rg-row">' +
        '<input class="rg-input" id="rg-first" placeholder="Vorname *" autocomplete="given-name">' +
        '<input class="rg-input" id="rg-last" placeholder="Nachname" autocomplete="family-name">' +
        '</div>' +
        '<input type="hidden" id="rg-ref" value="' + esc(ref) + '">' +
        '<label class="rg-check">' +
        '<input type="checkbox" id="rg-tos" required>' +
        '<span>Ich akzeptiere die <a href="/legal/tos" target="_blank" style="color:' + color + '">AGB</a> ' +
        'und <a href="/legal/privacy" target="_blank" style="color:' + color + '">Datenschutzerkl\u00e4rung</a>. *</span>' +
        '</label>' +
        '<div class="rg-push-box">' +
        '<label class="rg-check" style="margin-bottom:0">' +
        '<input type="checkbox" id="rg-push" checked>' +
        '<span>\uD83D\uDD14 Push-Benachrichtigungen aktivieren, um nichts zu verpassen</span>' +
        '</label>' +
        '</div>' +
        '<button class="rg-btn" id="rg-submit">\uD83D\uDE80 Jetzt eintragen</button>' +
        '</div>';
    document.body.appendChild(overlay);

    document.getElementById('rg-submit').addEventListener('click', async function() {
        var errEl = document.getElementById('rg-err');
        errEl.style.display = 'none';
        var first = (document.getElementById('rg-first').value || '').trim();
        var last = (document.getElementById('rg-last').value || '').trim();
        var tos = document.getElementById('rg-tos').checked;
        var wantPush = document.getElementById('rg-push').checked;
        var refCode = document.getElementById('rg-ref').value || '';

        if (!first) { errEl.textContent = 'Bitte gib deinen Vornamen ein'; errEl.style.display = 'block'; return; }
        if (!tos) { errEl.textContent = 'Bitte akzeptiere die AGB'; errEl.style.display = 'block'; return; }

        var btn = this;
        btn.disabled = true;
        btn.textContent = '\u23F3 Wird eingetragen...';

        try {
            var payload = { first_name: first, last_name: last };
            if (refCode) payload.ref_code = refCode;

            var res = await fetch('/api/v1/push/register', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            });
            var data = await res.json();

            if (!res.ok) {
                errEl.textContent = data.message || 'Fehler bei der Registrierung';
                errEl.style.display = 'block';
                btn.disabled = false;
                btn.textContent = '\uD83D\uDE80 Jetzt eintragen';
                return;
            }

            var token = data.data ? data.data.access_token : null;

            if (wantPush && token) {
                btn.textContent = '\uD83D\uDD14 Push wird aktiviert...';
                await subscribePush(token);
            }

            btn.textContent = '\u2705 Eingetragen!';
            localStorage.setItem('gl_reg_gate_done', '1');
            setTimeout(function() { overlay.remove(); }, 1000);

        } catch (e) {
            errEl.textContent = 'Netzwerkfehler \u2014 bitte erneut versuchen';
            errEl.style.display = 'block';
            btn.disabled = false;
            btn.textContent = '\uD83D\uDE80 Jetzt eintragen';
        }
    });

    ['rg-first','rg-last'].forEach(function(id) {
        var el = document.getElementById(id);
        if (el) el.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') { e.preventDefault(); document.getElementById('rg-submit').click(); }
        });
    });
}

// Init — pruefen ob Popup gezeigt werden soll
function init() {
    if (localStorage.getItem('gl_reg_gate_done')) return;

    // Aktuellen Pfad ermitteln (SPA hash oder pathname)
    var path = location.hash ? location.hash.replace('#', '') : location.pathname;

    // Admin/SuperAdmin/Auth-Seiten → kein Popup
    if (isAdminPath(path)) return;

    // Warten ob User eingeloggt ist (Auth-Check braucht kurz)
    var attempts = 0;
    var check = function() {
        attempts++;
        if (isLoggedIn()) return; // Eingeloggt → kein Popup
        // Pfad nochmal pruefen (SPA koennte navigiert haben)
        var currentPath = location.hash ? location.hash.replace('#', '') : location.pathname;
        if (isAdminPath(currentPath)) return;
        if (attempts < 8) { setTimeout(check, 500); return; }
        // Nach ~4s: nicht eingeloggt + kein Admin-Pfad → Popup zeigen
        showRegisterGate();
    };
    setTimeout(check, 500);
}

// Auch bei SPA-Navigation pruefen (Hash-Change)
window.addEventListener('hashchange', function() {
    var path = location.hash ? location.hash.replace('#', '') : location.pathname;
    if (!isAdminPath(path) && !isLoggedIn() && !localStorage.getItem('gl_reg_gate_done')) {
        setTimeout(function() {
            if (!isLoggedIn()) showRegisterGate();
        }, 1000);
    }
});

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function() { setTimeout(init, 300); });
} else {
    setTimeout(init, 300);
}
})();
