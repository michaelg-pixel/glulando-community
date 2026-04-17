/**
 * glulando - Community Registration Gate v4.0
 * v4.0: Komplett-Redesign - moderner Editorial-Style mit Desktop-Split-Layout.
 *       Weniger "AI-Style": keine Purple-Gradients, minimale Emojis, mehr Whitespace,
 *       klare Typographie. Mobile-first responsive.
 *       IDs/Klassen kompatibel zu community-register-gate-login-patch.js.
 * 20260417-v003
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
           path.startsWith('/signup') || path.startsWith('/register') ||
           path.startsWith('/reset-password') || path.startsWith('/verify-email') ||
           path.startsWith('/legal/') || path.startsWith('/login');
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

async function showRegisterGate() {
    if (document.getElementById('gl-reg-gate')) return;
    var brand = await loadBranding();
    var color = brand.primary_color || '#0a0a0a';
    var name = brand.webapp_name || 'glulando';
    var logo = brand.logo_url || '';
    var ref = getRefCode();
    var initial = (name.charAt(0) || 'G').toUpperCase();

    var overlay = document.createElement('div');
    overlay.id = 'gl-reg-gate';
    overlay.innerHTML = '<style>' +
        '#gl-reg-gate{position:fixed;inset:0;z-index:999999;display:flex;align-items:center;justify-content:center;padding:24px;overflow-y:auto;-webkit-overflow-scrolling:touch;font-family:Inter,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}' +
        '.rg-bg{position:fixed;inset:0;z-index:999998;background:rgba(10,10,10,0.55);backdrop-filter:blur(10px);-webkit-backdrop-filter:blur(10px)}' +
        '.rg-card{width:100%;max-width:960px;background:#fff;border-radius:16px;overflow:hidden;display:flex;box-shadow:0 30px 80px rgba(0,0,0,0.25);animation:rgSlide .35s cubic-bezier(.16,1,.3,1);position:relative;z-index:1000000;max-height:92vh}' +
        '@keyframes rgSlide{from{transform:translateY(20px);opacity:0}to{transform:none;opacity:1}}' +
        '.rg-brand{flex:0 0 42%;background:#0a0a0a;color:#fff;padding:40px 36px;display:flex;flex-direction:column;justify-content:space-between;position:relative}' +
        '.rg-brand::before{content:"";position:absolute;top:0;right:0;bottom:0;width:1px;background:rgba(255,255,255,0.06)}' +
        '.rg-brand-logo{width:44px;height:44px;border-radius:10px;object-fit:cover;margin-bottom:36px;background:rgba(255,255,255,0.06)}' +
        '.rg-brand-initial{width:44px;height:44px;border-radius:10px;background:rgba(255,255,255,0.08);display:flex;align-items:center;justify-content:center;font-weight:600;font-size:18px;margin-bottom:36px;letter-spacing:-0.02em}' +
        '.rg-brand h1{font-size:28px;font-weight:600;letter-spacing:-0.02em;line-height:1.2;margin:0 0 12px;color:#fff}' +
        '.rg-brand-sub{color:rgba(255,255,255,0.55);font-size:14px;line-height:1.6;margin:0 0 32px}' +
        '.rg-feat-list{display:flex;flex-direction:column;gap:14px;margin:0;padding:0;list-style:none}' +
        '.rg-feat{display:flex;align-items:flex-start;gap:12px;font-size:13px;color:rgba(255,255,255,0.75);line-height:1.5}' +
        '.rg-feat-dot{width:5px;height:5px;border-radius:50%;background:' + color + ';flex-shrink:0;margin-top:7px}' +
        '.rg-brand-foot{font-size:11px;color:rgba(255,255,255,0.35);letter-spacing:0.04em;text-transform:uppercase;margin-top:36px}' +
        '.rg-main{flex:1;padding:40px 40px;overflow-y:auto;-webkit-overflow-scrolling:touch}' +
        '.rg-header{margin-bottom:24px}' +
        '.rg-header h2{font-size:22px;font-weight:600;color:#0a0a0a;margin:0 0 6px;letter-spacing:-0.015em}' +
        '.rg-header p{color:#6b6b6b;font-size:14px;margin:0;line-height:1.5}' +
        '.rg-body{padding:0}' +
        '.rg-row{display:flex;gap:10px;margin-bottom:12px}' +
        '.rg-input{width:100%;padding:11px 14px;border:1px solid #e5e5e5;border-radius:8px;font-size:14px;background:#fff;color:#0a0a0a;box-sizing:border-box;transition:border-color .15s,box-shadow .15s;font-family:inherit}' +
        '.rg-input::placeholder{color:#a3a3a3}' +
        '.rg-input:focus{outline:none;border-color:#0a0a0a;box-shadow:0 0 0 3px rgba(10,10,10,0.05)}' +
        '.rg-row .rg-input{flex:1;min-width:0}' +
        '.rg-consent{border:1px solid #e5e5e5;border-radius:10px;padding:14px 16px;margin-bottom:16px;background:#fafafa}' +
        '.rg-consent-title{font-size:10px;font-weight:600;margin-bottom:12px;color:#737373;text-transform:uppercase;letter-spacing:0.06em}' +
        '.rg-chk{display:flex;align-items:flex-start;gap:10px;margin-bottom:10px;font-size:12.5px;line-height:1.5;cursor:pointer;color:#404040}' +
        '.rg-chk:last-child{margin-bottom:0}' +
        '.rg-chk input[type=checkbox]{width:15px;height:15px;margin-top:2px;flex-shrink:0;accent-color:#0a0a0a;cursor:pointer}' +
        '.rg-chk a{color:#0a0a0a;text-decoration:underline;text-underline-offset:2px;font-weight:500}' +
        '.rg-chk-opt{color:#a3a3a3;font-size:11.5px;margin-left:4px}' +
        '.rg-btn{width:100%;padding:13px;border:none;border-radius:8px;font-size:14.5px;font-weight:600;cursor:pointer;color:#fff;background:' + color + ';transition:filter .15s,transform .05s;font-family:inherit;letter-spacing:-0.005em;margin-top:4px}' +
        '.rg-btn:hover:not(:disabled){filter:brightness(1.1)}' +
        '.rg-btn:active:not(:disabled){transform:scale(0.99)}' +
        '.rg-btn:disabled{opacity:.5;cursor:not-allowed}' +
        '.rg-err{color:#b91c1c;font-size:13px;margin-bottom:14px;display:none;background:#fef2f2;border:1px solid #fee2e2;border-radius:8px;padding:10px 12px;line-height:1.4}' +
        '.rg-login-link{display:block;text-align:center;margin-top:16px;font-size:13px;color:#6b6b6b;text-decoration:none;padding:8px 0}' +
        '.rg-login-link:hover{color:#0a0a0a}' +
        '.rg-login-link strong{color:#0a0a0a;font-weight:600}' +
        '.rg-verify{text-align:center;padding:12px 0}' +
        '.rg-verify h3{font-size:20px;font-weight:600;color:#0a0a0a;margin:0 0 8px;letter-spacing:-0.015em}' +
        '.rg-verify p{color:#525252;font-size:14px;margin:0 0 12px;line-height:1.55}' +
        '.rg-verify-email{background:#fafafa;border:1px solid #e5e5e5;border-radius:8px;padding:12px;font-size:14px;font-weight:500;color:#0a0a0a;word-break:break-all;margin:16px 0}' +
        '.rg-verify-hint{font-size:12px;color:#737373;margin-bottom:18px}' +
        '.rg-resend{background:transparent;border:1px solid #e5e5e5;border-radius:8px;padding:10px 18px;font-size:13px;cursor:pointer;color:#0a0a0a;font-family:inherit;transition:background .15s}' +
        '.rg-resend:hover:not(:disabled){background:#fafafa}' +
        '.rg-resend:disabled{opacity:.6;cursor:not-allowed}' +
        '@media(max-width:767px){' +
          '#gl-reg-gate{padding:0;align-items:stretch}' +
          '.rg-card{flex-direction:column;max-width:100%;max-height:none;min-height:100vh;min-height:100dvh;border-radius:0}' +
          '.rg-brand{flex:0 0 auto;padding:22px 22px 20px}' +
          '.rg-brand::before{display:none}' +
          '.rg-brand-logo,.rg-brand-initial{width:36px;height:36px;font-size:16px;border-radius:8px;margin-bottom:14px}' +
          '.rg-brand h1{font-size:20px;margin-bottom:4px}' +
          '.rg-brand-sub{font-size:13px;margin-bottom:0}' +
          '.rg-feat-list,.rg-brand-foot{display:none}' +
          '.rg-main{padding:24px 22px 32px;overflow:visible}' +
          '.rg-header{margin-bottom:18px}' +
          '.rg-header h2{font-size:19px}' +
        '}' +
        '@media(min-width:768px) and (max-width:900px){' +
          '.rg-card{max-width:720px}.rg-brand{padding:32px 28px}.rg-main{padding:36px 32px}' +
        '}' +
        '</style>' +
        '<div class="rg-bg"></div>' +
        '<div class="rg-card">' +

        // BRAND SIDE (dark left panel on desktop, compact header on mobile)
        '<div class="rg-brand">' +
          '<div>' +
            (logo
              ? '<img class="rg-brand-logo" src="' + esc(logo) + '" alt="">'
              : '<div class="rg-brand-initial">' + esc(initial) + '</div>') +
            '<h1>Willkommen bei ' + esc(name) + '.</h1>' +
            '<p class="rg-brand-sub">Erstelle dein Konto und leg direkt los \u2014 kostenlos und in weniger als einer Minute.</p>' +
            '<ul class="rg-feat-list">' +
              '<li class="rg-feat"><span class="rg-feat-dot"></span>Voller Zugang zu Kursen und der Community</li>' +
              '<li class="rg-feat"><span class="rg-feat-dot"></span>Pers\u00f6nliche Empfehlungen, auf dein Ziel zugeschnitten</li>' +
              '<li class="rg-feat"><span class="rg-feat-dot"></span>Jederzeit k\u00fcndbar, ohne Fragen</li>' +
            '</ul>' +
          '</div>' +
          '<div class="rg-brand-foot">Sicher &middot; DSGVO-konform</div>' +
        '</div>' +

        // MAIN SIDE (form)
        '<div class="rg-main">' +

          // Header
          '<div class="rg-header">' +
            '<h2>Konto erstellen</h2>' +
            '<p>Deine Daten bleiben bei uns \u2014 keine Weitergabe, kein Spam.</p>' +
          '</div>' +

          // Form
          '<div id="rg-form-body" class="rg-body">' +
            '<div class="rg-err" id="rg-err"></div>' +
            '<div class="rg-row">' +
              '<input class="rg-input" id="rg-first" placeholder="Vorname" autocomplete="given-name">' +
              '<input class="rg-input" id="rg-last" placeholder="Nachname" autocomplete="family-name">' +
            '</div>' +
            '<div style="margin-bottom:12px"><input class="rg-input" type="email" id="rg-email" placeholder="E-Mail-Adresse" autocomplete="email" inputmode="email"></div>' +
            '<div style="margin-bottom:16px"><input class="rg-input" type="password" id="rg-pw" placeholder="Passwort (mind. 8 Zeichen)" autocomplete="new-password" minlength="8"></div>' +
            '<input type="hidden" id="rg-ref" value="' + esc(ref) + '">' +

            // Consent
            '<div class="rg-consent">' +
              '<div class="rg-consent-title">Einwilligungen</div>' +
              '<label class="rg-chk"><input type="checkbox" id="rg-tos"><span>Ich akzeptiere die <a href="/legal/tos" target="_blank">AGB</a>.</span></label>' +
              '<label class="rg-chk"><input type="checkbox" id="rg-privacy"><span>Ich stimme der <a href="/legal/privacy" target="_blank">Datenschutzerkl\u00e4rung</a> zu.</span></label>' +
              '<label class="rg-chk"><input type="checkbox" id="rg-ai"><span>Ich willige in die Analyse meines Nutzungsverhaltens f\u00fcr personalisierte Inhalte ein. <a href="/legal/privacy#ki-profiling" target="_blank">Details</a></span></label>' +
              '<label class="rg-chk"><input type="checkbox" id="rg-newsletter"><span>News und Updates per E-Mail<span class="rg-chk-opt">(optional)</span></span></label>' +
              '<label class="rg-chk"><input type="checkbox" id="rg-push"><span>Push-Benachrichtigungen<span class="rg-chk-opt">(optional)</span></span></label>' +
            '</div>' +

            '<button class="rg-btn" id="rg-submit">Konto erstellen</button>' +
            '<a href="/login" class="rg-login-link" data-link>Bereits ein Konto? <strong>Anmelden</strong></a>' +
          '</div>' +

          // Verify screen (hidden)
          '<div class="rg-verify" id="rg-verify-body" style="display:none">' +
            '<h3>Pr\u00fcfe dein Postfach</h3>' +
            '<p>Wir haben dir einen Best\u00e4tigungs-Link geschickt an:</p>' +
            '<div class="rg-verify-email" id="rg-verify-email"></div>' +
            '<div class="rg-verify-hint">Keine Mail erhalten? Schau auch im Spam-Ordner nach.</div>' +
            '<button class="rg-resend" id="rg-resend">Best\u00e4tigungs-Mail erneut senden</button>' +
          '</div>' +

        '</div>' +
        '</div>';

    document.body.appendChild(overlay);
    setTimeout(function() { document.getElementById('rg-first')?.focus(); }, 400);

    document.getElementById('rg-submit').addEventListener('click', async function() {
        var errEl = document.getElementById('rg-err');
        errEl.style.display = 'none';
        var first = (document.getElementById('rg-first').value || '').trim();
        var last = (document.getElementById('rg-last').value || '').trim();
        var email = (document.getElementById('rg-email').value || '').trim();
        var pw = document.getElementById('rg-pw').value || '';
        var tos = document.getElementById('rg-tos').checked;
        var privacy = document.getElementById('rg-privacy').checked;
        var ai = document.getElementById('rg-ai').checked;
        var newsletter = document.getElementById('rg-newsletter').checked;
        var push = document.getElementById('rg-push').checked;
        var refCode = document.getElementById('rg-ref').value || '';

        function showErr(msg) { errEl.textContent = msg; errEl.style.display = 'block'; }

        if (!first) { showErr('Bitte gib deinen Vornamen ein'); return; }
        if (!last) { showErr('Bitte gib deinen Nachnamen ein'); return; }
        if (!email || !email.includes('@')) { showErr('Bitte gib eine g\u00fcltige E-Mail ein'); return; }
        if (pw.length < 8) { showErr('Passwort: mind. 8 Zeichen'); return; }
        if (!tos) { showErr('Bitte akzeptiere die AGB'); return; }
        if (!privacy) { showErr('Bitte stimme der Datenschutzerkl\u00e4rung zu'); return; }
        if (!ai) { showErr('Bitte willige in die Analyse-Nutzung ein'); return; }

        var btn = this;
        btn.disabled = true; btn.textContent = 'Wird erstellt\u2026';

        try {
            var payload = {
                first_name: first, last_name: last, email: email, password: pw,
                tos_accepted: true, privacy_accepted: true,
                ai_consent: true, marketing_optin: newsletter, push_optin: push
            };
            if (refCode) payload.ref_code = refCode;

            var res = await fetch('/api/v1/auth/register', {
                method: 'POST', headers: { 'Content-Type': 'application/json' },
                credentials: 'include', body: JSON.stringify(payload)
            });
            var data = await res.json();

            if (data.data && data.data.status === 'pending_verification') { showVerifyScreen(email); return; }
            if (!res.ok) {
                showErr(data.message || 'Fehler bei der Registrierung');
                btn.disabled = false; btn.textContent = 'Konto erstellen';
                return;
            }
            showVerifyScreen(email);
        } catch (e) {
            showErr('Netzwerkfehler \u2014 bitte erneut versuchen');
            btn.disabled = false; btn.textContent = 'Konto erstellen';
        }
    });

    function showVerifyScreen(email) {
        document.getElementById('rg-form-body').style.display = 'none';
        document.getElementById('rg-verify-body').style.display = 'block';
        document.getElementById('rg-verify-email').textContent = email;
        document.getElementById('rg-resend')?.addEventListener('click', async function() {
            var btn = this;
            btn.disabled = true; btn.textContent = 'Wird gesendet\u2026';
            try {
                await fetch('/api/v1/auth/resend-verification', {
                    method: 'POST', headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ email: email })
                });
                btn.textContent = 'Gesendet';
                setTimeout(function() { btn.disabled = false; btn.textContent = 'Erneut senden'; }, 5000);
            } catch(e) {
                btn.textContent = 'Fehler';
                setTimeout(function() { btn.disabled = false; btn.textContent = 'Erneut senden'; }, 3000);
            }
        });
    }

    ['rg-first','rg-last','rg-email','rg-pw'].forEach(function(id) {
        var inp = document.getElementById(id);
        if (inp) inp.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') { e.preventDefault(); document.getElementById('rg-submit').click(); }
        });
    });

    overlay.querySelector('.rg-login-link')?.addEventListener('click', function(e) {
        e.preventDefault();
        overlay.remove();
        if (typeof Router !== 'undefined') Router.navigate('/login');
        else location.href = '/login';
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
