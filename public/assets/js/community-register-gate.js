/**
 * glulando — Community Registration Gate v2.7
 * v2.7: DSGVO KI-Consent — Separate Einwilligung fuer KI-Tracking + Kaufempfehlungen
 * 20260414-v009
 */
(function() {
'use strict';

var host = location.hostname;
var isGlulando = host === 'glulando.de';
var isSub = host.includes('.glulando.de') && !['www','app','bridge'].includes(host.split('.')[0]);
if (!isGlulando && !isSub) return;

function isLoggedIn() {
    if (typeof State !== 'undefined' && State.user && State.user.id) return true;
    if (window.GL_USER && window.GL_USER.id) return true;
    return !!localStorage.getItem('gl_token');
}

function isBlockedPath(path) {
    return path.startsWith('/admin') || path.startsWith('/superadmin') ||
           path.startsWith('/signup') || path.startsWith('/reset-password') ||
           path.startsWith('/legal/');
}

function getRefCode() {
    var p = new URLSearchParams(location.search);
    var ref = p.get('ref') || p.get('affiliate') || p.get('aff') || '';
    if (!ref) ref = sessionStorage.getItem('gl_ref_code') || '';
    return ref;
}

async function loadBranding() {
    try { var r = await fetch('/api/v1/platform/info'); var d = await r.json(); return d && d.data ? d.data : {}; }
    catch (e) { return {}; }
}

function esc(s) { var d = document.createElement('div'); d.textContent = s || ''; return d.innerHTML; }

async function subscribePush(token) {
    if (!('serviceWorker' in navigator) || !('PushManager' in window)) return false;
    try {
        var perm = await Notification.requestPermission();
        if (perm !== 'granted') return false;
        var reg = await navigator.serviceWorker.register('/sw.js', { scope: '/' });
        var vr = await fetch('/api/v1/push/vapid-key'); var vd = await vr.json();
        if (!vd.publicKey) return false;
        var pad = '='.repeat((4 - vd.publicKey.length % 4) % 4);
        var b64 = (vd.publicKey + pad).replace(/-/g, '+').replace(/_/g, '/');
        var raw = atob(b64); var arr = new Uint8Array(raw.length);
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
    } catch (e) { return false; }
}

async function showRegisterGate() {
    if (document.getElementById('gl-reg-gate')) return;
    var brand = await loadBranding();
    var color = brand.primary_color || '#6366f1';
    var name = brand.webapp_name || 'glulando';
    var logo = brand.logo_url || '';
    var ref = getRefCode();

    var overlay = document.createElement('div');
    overlay.id = 'gl-reg-gate';
    overlay.innerHTML = '<style>' +
        '#gl-reg-gate{position:fixed;inset:0;z-index:999999;display:flex;align-items:center;justify-content:center;padding:16px;overflow-y:auto;-webkit-overflow-scrolling:touch}' +
        '.rg-bg{position:fixed;inset:0;z-index:999998;background:url(/assets/img/community-bg.jpg) center/cover no-repeat;filter:blur(4px) brightness(.65);transform:scale(1.08)}' +
        '.rg-card{max-width:400px;width:100%;background:rgba(255,255,255,.96);border-radius:20px;overflow:hidden;box-shadow:0 25px 60px rgba(0,0,0,.4);animation:rgSlide .4s cubic-bezier(.16,1,.3,1);position:relative;z-index:1000000}' +
        '.dark .rg-card{background:rgba(26,31,46,.96);color:#e2e8f0}' +
        '@keyframes rgSlide{from{transform:translateY(30px) scale(.96);opacity:0}to{transform:none;opacity:1}}' +
        '.rg-header{background:linear-gradient(135deg,' + color + ',' + color + 'dd);padding:28px 24px 22px;text-align:center;position:relative;overflow:hidden}' +
        '.rg-header h2{color:#fff;font-size:20px;font-weight:700;margin:0 0 4px;letter-spacing:-.3px}' +
        '.rg-header p{color:rgba(255,255,255,.8);font-size:13px;margin:0;line-height:1.4}' +
        '.rg-header-icon{font-size:40px;margin-bottom:10px;display:block}' +
        '.rg-header-logo{width:52px;height:52px;border-radius:14px;object-fit:cover;border:2px solid rgba(255,255,255,.3);margin-bottom:12px}' +
        '.rg-body{padding:24px}' +
        '.rg-row{display:flex;gap:10px;margin-bottom:14px}' +
        '.rg-input{width:100%;padding:12px 14px;border:1.5px solid #e2e8f0;border-radius:10px;font-size:15px;background:#f8fafc;color:#1e293b;box-sizing:border-box;transition:all .2s}' +
        '.dark .rg-input{background:#0f172a;border-color:#334155;color:#e2e8f0}' +
        '.rg-input:focus{outline:none;border-color:' + color + ';background:#fff;box-shadow:0 0 0 3px ' + color + '18}' +
        '.rg-row .rg-input{flex:1;min-width:0}' +
        '.rg-check{display:flex;align-items:flex-start;gap:10px;margin-bottom:14px;font-size:13px;line-height:1.5;cursor:pointer;color:#475569}' +
        '.dark .rg-check{color:#94a3b8}' +
        '.rg-check input[type=checkbox]{width:18px;height:18px;margin-top:1px;flex-shrink:0;accent-color:' + color + '}' +
        '.rg-check a{color:' + color + ';text-decoration:none;font-weight:500}' +
        '.rg-ai-info{background:linear-gradient(135deg,#faf5ff,#f5f3ff);border:1.5px solid #ddd6fe;border-radius:12px;padding:14px;margin-bottom:14px}' +
        '.dark .rg-ai-info{background:rgba(99,102,241,.08);border-color:rgba(99,102,241,.25)}' +
        '.rg-ai-info-title{font-size:13px;font-weight:600;color:#6d28d9;margin-bottom:6px;display:flex;align-items:center;gap:6px}' +
        '.dark .rg-ai-info-title{color:#a78bfa}' +
        '.rg-ai-info-text{font-size:12px;color:#6b7280;line-height:1.5;margin-bottom:10px}' +
        '.dark .rg-ai-info-text{color:#9ca3af}' +
        '.rg-ai-info .rg-check{margin:0;font-size:12px;color:#4b5563}' +
        '.dark .rg-ai-info .rg-check{color:#9ca3af}' +
        '.rg-push-opt{background:linear-gradient(135deg,#eff6ff,#f0f9ff);border:1.5px solid #bfdbfe;border-radius:12px;padding:12px 14px;margin-bottom:18px}' +
        '.dark .rg-push-opt{background:rgba(59,130,246,.08);border-color:rgba(59,130,246,.25)}' +
        '.rg-push-opt .rg-check{margin:0;color:#1e40af;font-weight:500}' +
        '.dark .rg-push-opt .rg-check{color:#60a5fa}' +
        '.rg-btn{width:100%;padding:14px;border:none;border-radius:12px;font-size:16px;font-weight:700;cursor:pointer;color:#fff;transition:all .25s;background:linear-gradient(135deg,' + color + ',' + color + 'cc)}' +
        '.rg-btn:hover{transform:translateY(-2px);box-shadow:0 8px 24px ' + color + '40}' +
        '.rg-btn:disabled{opacity:.5;cursor:not-allowed;transform:none;box-shadow:none}' +
        '.rg-err{color:#ef4444;font-size:13px;margin-bottom:12px;display:none;background:#fef2f2;border:1px solid #fecaca;border-radius:8px;padding:8px 12px}' +
        '.rg-footer{text-align:center;padding:0 24px 20px;font-size:12px;color:#94a3b8}' +
        '.rg-footer svg{vertical-align:middle;margin-right:4px}' +
        '@media(max-width:480px){.rg-card{max-width:100%;border-radius:16px}.rg-header{padding:24px 20px 18px}.rg-body{padding:20px}.rg-header h2{font-size:18px}}' +
        '</style>' +
        '<div class="rg-bg"></div>' +
        '<div class="rg-card">' +
        '<div class="rg-header">' +
        (logo ? '<img class="rg-header-logo" src="' + esc(logo) + '" alt="">' : '<span class="rg-header-icon">\uD83D\uDE80</span>') +
        '<h2>Willkommen bei ' + esc(name) + '</h2>' +
        '<p>Trag dich ein und erhalte exklusive Updates &amp; Launch-Angebote</p></div>' +
        '<div class="rg-body">' +
        '<div class="rg-err" id="rg-err"></div>' +
        '<div class="rg-row"><input class="rg-input" id="rg-first" placeholder="Vorname *" autocomplete="given-name"><input class="rg-input" id="rg-last" placeholder="Nachname" autocomplete="family-name"></div>' +
        '<input type="hidden" id="rg-ref" value="' + esc(ref) + '">' +
        '<label class="rg-check"><input type="checkbox" id="rg-tos"><span>Ich akzeptiere die <a href="/legal/tos" target="_blank">AGB</a> und <a href="/legal/privacy" target="_blank">Datenschutzerkl\u00e4rung</a>. *</span></label>' +
        '<div class="rg-ai-info">' +
        '<div class="rg-ai-info-title">\uD83E\uDD16 KI-gest\u00fctzte Plattform</div>' +
        '<div class="rg-ai-info-text">Diese Community nutzt k\u00fcnstliche Intelligenz, um dein Erlebnis zu personalisieren. Dabei werden dein Nutzungsverhalten, Kursfortschritt und Interaktionen ausgewertet, um dir passende Inhalte und Kaufempfehlungen bereitzustellen. Du kannst diese Einwilligung jederzeit unter Einstellungen \u2192 Datenschutz widerrufen.</div>' +
        '<label class="rg-check"><input type="checkbox" id="rg-ai-consent"><span>Ich willige in die KI-gest\u00fctzte Analyse meines Nutzungsverhaltens und personalisierte Empfehlungen (inkl. Kaufempfehlungen) ein. <a href="/legal/privacy#ki-profiling" target="_blank">Mehr erfahren</a> *</span></label>' +
        '</div>' +
        '<div class="rg-push-opt"><label class="rg-check"><input type="checkbox" id="rg-push"><span>\uD83D\uDD14 Push-Benachrichtigungen aktivieren</span></label></div>' +
        '<button class="rg-btn" id="rg-submit">Jetzt eintragen</button></div>' +
        '<div class="rg-footer"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0110 0v4"/></svg>Deine Daten sind sicher &middot; Kein Spam</div></div>';
    document.body.appendChild(overlay);

    setTimeout(function() { document.getElementById('rg-first')?.focus(); }, 400);

    document.getElementById('rg-submit').addEventListener('click', async function() {
        var errEl = document.getElementById('rg-err');
        errEl.style.display = 'none';
        var first = (document.getElementById('rg-first').value || '').trim();
        var last = (document.getElementById('rg-last').value || '').trim();
        var tos = document.getElementById('rg-tos').checked;
        var aiConsent = document.getElementById('rg-ai-consent').checked;
        var wantPush = document.getElementById('rg-push').checked;
        var refCode = document.getElementById('rg-ref').value || '';
        if (!first) { errEl.textContent = 'Bitte gib deinen Vornamen ein'; errEl.style.display = 'block'; return; }
        if (!tos) { errEl.textContent = 'Bitte akzeptiere die AGB'; errEl.style.display = 'block'; return; }
        if (!aiConsent) { errEl.textContent = 'Bitte willige in die KI-Nutzung ein, um fortzufahren'; errEl.style.display = 'block'; return; }
        var btn = this;
        btn.disabled = true; btn.textContent = 'Wird eingetragen\u2026';
        try {
            var payload = { first_name: first, last_name: last, ai_consent: true, ai_consent_text: 'KI-Analyse Nutzungsverhalten + personalisierte Kaufempfehlungen' };
            if (refCode) payload.ref_code = refCode;
            var res = await fetch('/api/v1/push/register', {
                method: 'POST', headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            });
            var data = await res.json();
            if (!res.ok) { errEl.textContent = data.message || 'Fehler'; errEl.style.display = 'block'; btn.disabled = false; btn.textContent = 'Jetzt eintragen'; return; }
            var token = data.data ? data.data.access_token : null;
            if (token) {
                localStorage.setItem('gl_token', token);
                if (typeof State !== 'undefined') { State.token = token; if (data.data) State.user = { id: data.data.user_id, name: data.data.name }; }
            }
            if (wantPush && token) { btn.textContent = 'Push wird aktiviert\u2026'; await subscribePush(token); }
            btn.textContent = '\u2705 Willkommen!';
            localStorage.setItem('gl_reg_gate_done', '1');
            setTimeout(function() { window.location.href = '/dashboard'; }, 600);
        } catch (e) { errEl.textContent = 'Netzwerkfehler'; errEl.style.display = 'block'; btn.disabled = false; btn.textContent = 'Jetzt eintragen'; }
    });

    ['rg-first','rg-last'].forEach(function(id) {
        var el = document.getElementById(id);
        if (el) el.addEventListener('keydown', function(e) { if (e.key === 'Enter') { e.preventDefault(); document.getElementById('rg-submit').click(); } });
    });
}

function init() {
    if (localStorage.getItem('gl_reg_gate_done')) return;
    var path = location.hash ? location.hash.replace('#', '') : location.pathname;
    if (isBlockedPath(path)) return;
    var attempts = 0;
    var check = function() {
        attempts++;
        if (isLoggedIn()) return;
        if (isBlockedPath(location.hash ? location.hash.replace('#', '') : location.pathname)) return;
        if (attempts < 8) { setTimeout(check, 500); return; }
        showRegisterGate();
    };
    setTimeout(check, 500);
}

window.addEventListener('hashchange', function() {
    var path = location.hash ? location.hash.replace('#', '') : location.pathname;
    if (!isBlockedPath(path) && !isLoggedIn() && !localStorage.getItem('gl_reg_gate_done'))
        setTimeout(function() { if (!isLoggedIn()) showRegisterGate(); }, 1000);
});

if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function() { setTimeout(init, 300); });
else setTimeout(init, 300);
})();
