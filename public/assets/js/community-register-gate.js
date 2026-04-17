/**
 * glulando — Community Registration Gate v3.0
 * v3.0: FULL Double-Opt-in Registration mit Email+Passwort+5 DSGVO Checkboxen
 *       Nutzt /api/v1/auth/register (Mailjet Double-Opt-in)
 * 20260417-v002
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
    var color = brand.primary_color || '#6366f1';
    var name = brand.webapp_name || 'glulando';
    var logo = brand.logo_url || '';
    var ref = getRefCode();

    var overlay = document.createElement('div');
    overlay.id = 'gl-reg-gate';
    overlay.innerHTML = '<style>' +
        '#gl-reg-gate{position:fixed;inset:0;z-index:999999;display:flex;align-items:center;justify-content:center;padding:16px;overflow-y:auto;-webkit-overflow-scrolling:touch}' +
        '.rg-bg{position:fixed;inset:0;z-index:999998;background:linear-gradient(135deg,#0f172a 0%,#1e293b 100%)}' +
        '.rg-card{max-width:420px;width:100%;background:#fff;border-radius:20px;overflow:hidden;box-shadow:0 25px 60px rgba(0,0,0,.4);animation:rgSlide .4s cubic-bezier(.16,1,.3,1);position:relative;z-index:1000000}' +
        '@keyframes rgSlide{from{transform:translateY(30px) scale(.96);opacity:0}to{transform:none;opacity:1}}' +
        '.rg-header{background:linear-gradient(135deg,' + color + ',' + color + 'cc);padding:28px 24px 22px;text-align:center}' +
        '.rg-header h2{color:#fff;font-size:20px;font-weight:700;margin:0 0 4px}' +
        '.rg-header p{color:rgba(255,255,255,.8);font-size:13px;margin:0;line-height:1.4}' +
        '.rg-header-logo{width:52px;height:52px;border-radius:14px;object-fit:cover;border:2px solid rgba(255,255,255,.3);margin-bottom:12px}' +
        '.rg-body{padding:20px 24px}' +
        '.rg-row{display:flex;gap:10px;margin-bottom:12px}' +
        '.rg-input{width:100%;padding:11px 14px;border:1.5px solid #e2e8f0;border-radius:10px;font-size:15px;background:#f8fafc;color:#1e293b;box-sizing:border-box;transition:border-color .2s}' +
        '.rg-input:focus{outline:none;border-color:' + color + ';background:#fff;box-shadow:0 0 0 3px ' + color + '18}' +
        '.rg-row .rg-input{flex:1;min-width:0}' +
        '.rg-consent{border:1.5px solid #e2e8f0;border-radius:12px;padding:14px;margin-bottom:16px;background:#f8fafc}' +
        '.rg-consent-title{font-size:12px;font-weight:600;margin-bottom:10px;color:#374151}' +
        '.rg-chk{display:flex;align-items:flex-start;gap:9px;margin-bottom:10px;font-size:12px;line-height:1.5;cursor:pointer;color:#4b5563}' +
        '.rg-chk:last-child{margin-bottom:0}' +
        '.rg-chk input[type=checkbox]{width:17px;height:17px;margin-top:1px;flex-shrink:0;accent-color:' + color + '}' +
        '.rg-chk a{color:' + color + ';text-decoration:none;font-weight:500}' +
        '.rg-ai{background:linear-gradient(135deg,#faf5ff,#f5f3ff);border:1.5px solid #ddd6fe;border-radius:10px;padding:11px;margin-bottom:10px}' +
        '.rg-ai-t{font-size:11px;font-weight:600;color:#6d28d9;margin-bottom:5px}' +
        '.rg-ai-d{font-size:11px;color:#6b7280;line-height:1.5;margin-bottom:8px}' +
        '.rg-btn{width:100%;padding:14px;border:none;border-radius:12px;font-size:16px;font-weight:700;cursor:pointer;color:#fff;transition:all .25s;background:linear-gradient(135deg,' + color + ',' + color + 'cc)}' +
        '.rg-btn:hover{transform:translateY(-1px);box-shadow:0 8px 24px ' + color + '40}' +
        '.rg-btn:disabled{opacity:.5;cursor:not-allowed;transform:none;box-shadow:none}' +
        '.rg-err{color:#ef4444;font-size:12px;margin-bottom:10px;display:none;background:#fef2f2;border:1px solid #fecaca;border-radius:8px;padding:8px 12px}' +
        '.rg-footer{text-align:center;padding:0 24px 20px;font-size:12px;color:#94a3b8}' +
        '.rg-verify{text-align:center;padding:32px 24px}' +
        '.rg-verify-ico{font-size:48px;margin-bottom:16px}' +
        '.rg-verify h3{font-size:20px;margin-bottom:8px;color:#1e293b}' +
        '.rg-verify p{color:#6b7280;font-size:14px;margin-bottom:12px;line-height:1.5}' +
        '.rg-verify-email{background:#f1f5f9;border-radius:8px;padding:10px;font-size:14px;font-weight:600;color:#1e293b;word-break:break-all;margin-bottom:16px}' +
        '.rg-resend{background:none;border:1.5px solid #e2e8f0;border-radius:10px;padding:10px 20px;font-size:13px;cursor:pointer;color:#4b5563;transition:all .2s}' +
        '.rg-resend:hover{border-color:' + color + ';color:' + color + '}' +
        '.rg-login-link{display:block;text-align:center;margin-top:14px;font-size:13px;color:' + color + ';text-decoration:none}' +
        '@media(max-width:480px){.rg-card{max-width:100%;border-radius:16px}.rg-header{padding:24px 20px 18px}.rg-body{padding:16px 20px}.rg-header h2{font-size:18px}}' +
        '</style>' +
        '<div class="rg-bg"></div>' +
        '<div class="rg-card">' +

        // Header
        '<div class="rg-header">' +
        (logo ? '<img class="rg-header-logo" src="' + esc(logo) + '" alt="">' : '<div style="font-size:40px;margin-bottom:10px">\uD83D\uDE80</div>') +
        '<h2>Willkommen bei ' + esc(name) + '</h2>' +
        '<p>Erstelle dein kostenloses Konto</p></div>' +

        // Form
        '<div class="rg-body" id="rg-form-body">' +
        '<div class="rg-err" id="rg-err"></div>' +
        '<div class="rg-row">' +
        '<input class="rg-input" id="rg-first" placeholder="Vorname *" autocomplete="given-name">' +
        '<input class="rg-input" id="rg-last" placeholder="Nachname *" autocomplete="family-name"></div>' +
        '<div style="margin-bottom:12px"><input class="rg-input" type="email" id="rg-email" placeholder="E-Mail-Adresse *" autocomplete="email"></div>' +
        '<div style="margin-bottom:14px"><input class="rg-input" type="password" id="rg-pw" placeholder="Passwort (mind. 8 Zeichen) *" autocomplete="new-password" minlength="8"></div>' +
        '<input type="hidden" id="rg-ref" value="' + esc(ref) + '">' +

        // Consent block
        '<div class="rg-consent">' +
        '<div class="rg-consent-title">Einwilligungen</div>' +
        '<label class="rg-chk"><input type="checkbox" id="rg-tos"><span>Ich akzeptiere die <a href="/legal/tos" target="_blank">AGB</a>. *</span></label>' +
        '<label class="rg-chk"><input type="checkbox" id="rg-privacy"><span>Ich habe die <a href="/legal/privacy" target="_blank">Datenschutzerkl\u00e4rung</a> gelesen und stimme zu. *</span></label>' +

        '<div class="rg-ai">' +
        '<div class="rg-ai-t">\uD83E\uDD16 KI-gest\u00fctzte Community</div>' +
        '<div class="rg-ai-d">Diese Community nutzt KI. Dein Nutzungsverhalten und Interaktionen werden analysiert, um dir personalisierte Inhalte bereitzustellen. Widerruf jederzeit unter Einstellungen.</div>' +
        '<label class="rg-chk"><input type="checkbox" id="rg-ai"><span>Ich willige in die KI-Analyse und personalisierte Empfehlungen ein. <a href="/legal/privacy#ki-profiling" target="_blank">Mehr</a> *</span></label></div>' +

        '<label class="rg-chk"><input type="checkbox" id="rg-newsletter"><span>\uD83D\uDCE7 News, Updates und Angebote per E-Mail erhalten <span style="color:#9ca3af">(optional)</span></span></label>' +
        '<label class="rg-chk"><input type="checkbox" id="rg-push"><span>\uD83D\uDD14 Push-Benachrichtigungen aktivieren <span style="color:#9ca3af">(optional)</span></span></label>' +
        '</div>' +

        '<button class="rg-btn" id="rg-submit">Kostenlos registrieren</button>' +
        '<a href="/login" class="rg-login-link" data-link>Bereits ein Konto? Anmelden</a>' +
        '</div>' +

        // Verify screen (hidden)
        '<div class="rg-verify" id="rg-verify-body" style="display:none">' +
        '<div class="rg-verify-ico">\u2709\uFE0F</div>' +
        '<h3>Pr\u00fcfe dein Postfach!</h3>' +
        '<p>Wir haben dir eine Best\u00e4tigungs-E-Mail geschickt.<br>Klicke den Link in der Mail um dein Konto zu aktivieren.</p>' +
        '<div class="rg-verify-email" id="rg-verify-email"></div>' +
        '<div style="font-size:11px;color:#9ca3af;margin-bottom:14px">Schau auch im Spam-Ordner nach.</div>' +
        '<button class="rg-resend" id="rg-resend">Best\u00e4tigungs-Mail erneut senden</button>' +
        '</div>' +

        '<div class="rg-footer">\uD83D\uDD12 Deine Daten sind sicher &middot; Kein Spam</div></div>';

    document.body.appendChild(overlay);
    setTimeout(function() { document.getElementById('rg-first')?.focus(); }, 400);

    // Submit handler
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

        if (!first) { showErr('Bitte gib deinen Vornamen ein'); return; }
        if (!last) { showErr('Bitte gib deinen Nachnamen ein'); return; }
        if (!email || !email.includes('@')) { showErr('Bitte gib eine g\u00fcltige E-Mail ein'); return; }
        if (pw.length < 8) { showErr('Passwort: mind. 8 Zeichen'); return; }
        if (!tos) { showErr('Bitte akzeptiere die AGB'); return; }
        if (!privacy) { showErr('Bitte stimme der Datenschutzerkl\u00e4rung zu'); return; }
        if (!ai) { showErr('Bitte willige in die KI-Nutzung ein'); return; }

        function showErr(msg) { errEl.textContent = msg; errEl.style.display = 'block'; }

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

            if (data.data && data.data.status === 'pending_verification') {
                showVerifyScreen(email);
                return;
            }

            if (!res.ok) {
                showErr(data.message || 'Fehler bei der Registrierung');
                btn.disabled = false; btn.textContent = 'Kostenlos registrieren';
                return;
            }

            showVerifyScreen(email);
        } catch (e) {
            showErr('Netzwerkfehler \u2014 bitte erneut versuchen');
            btn.disabled = false; btn.textContent = 'Kostenlos registrieren';
        }
    });

    function showVerifyScreen(email) {
        document.getElementById('rg-form-body').style.display = 'none';
        var vb = document.getElementById('rg-verify-body');
        vb.style.display = 'block';
        document.getElementById('rg-verify-email').textContent = email;

        document.getElementById('rg-resend')?.addEventListener('click', async function() {
            var btn = this;
            btn.disabled = true; btn.textContent = 'Wird gesendet\u2026';
            try {
                await fetch('/api/v1/auth/resend-verification', {
                    method: 'POST', headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ email: email })
                });
                btn.textContent = '\u2705 Gesendet!';
                setTimeout(function() { btn.disabled = false; btn.textContent = 'Erneut senden'; }, 5000);
            } catch(e) {
                btn.textContent = 'Fehler';
                setTimeout(function() { btn.disabled = false; btn.textContent = 'Erneut senden'; }, 3000);
            }
        });
    }

    // Enter key on inputs
    ['rg-first','rg-last','rg-email','rg-pw'].forEach(function(id) {
        var inp = document.getElementById(id);
        if (inp) inp.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') { e.preventDefault(); document.getElementById('rg-submit').click(); }
        });
    });

    // Login link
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
