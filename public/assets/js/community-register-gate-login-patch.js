/**
 * glulando - Registration Gate LOGIN Patch v1.0
 *
 * Problem: registration-gate-router-patch.js + reg-gate-boot-patch.js blockieren
 * Router.navigate('/login'), wodurch der "Anmelden"-Link im Registration-Gate
 * fuer bereits registrierte Member nicht funktioniert.
 *
 * Fix: Zeigt ein Inline-Login-Formular direkt im Gate-Overlay an.
 * Kein Page-Reload noetig, umgeht die Router-Blockade komplett,
 * nutzt die bestehenden Gate-Styles fuer konsistentes Look & Feel.
 *
 * 20260417-v001
 */
(function() {
'use strict';

var host = location.hostname;
var isGateable = host === 'glulando.de' ||
    (host.includes('.glulando.de') && !['www','app','bridge'].includes(host.split('.')[0]));
if (!isGateable) return;

function esc(s) {
    var d = document.createElement('div');
    d.textContent = s || '';
    return d.innerHTML;
}

function renderLoginForm(card) {
    var formBody = card.querySelector('#rg-form-body');
    var header = card.querySelector('.rg-header');
    if (!formBody) return;

    // Header-Text anpassen
    var h2 = header ? header.querySelector('h2') : null;
    var hp = header ? header.querySelector('p') : null;
    if (h2) h2.textContent = 'Willkommen zur\u00fcck';
    if (hp) hp.textContent = 'Melde dich mit deinem Konto an';

    // Login-Formular HTML (nutzt bestehende Gate-CSS-Klassen)
    var html = '' +
        '<div class="rg-err" id="gl-login-err"></div>' +
        '<div style="margin-bottom:12px">' +
          '<input class="rg-input" type="email" id="gl-login-email" ' +
          'placeholder="E-Mail-Adresse" autocomplete="email" inputmode="email">' +
        '</div>' +
        '<div style="margin-bottom:14px">' +
          '<input class="rg-input" type="password" id="gl-login-pw" ' +
          'placeholder="Passwort" autocomplete="current-password">' +
        '</div>' +
        '<label class="rg-chk" style="margin-bottom:14px;padding:0 2px">' +
          '<input type="checkbox" id="gl-login-remember" checked>' +
          '<span>Angemeldet bleiben (60 Tage)</span>' +
        '</label>' +
        '<button class="rg-btn" id="gl-login-submit">Anmelden</button>' +
        '<div style="text-align:center;margin-top:14px;display:flex;' +
        'justify-content:space-between;flex-wrap:wrap;gap:8px;font-size:13px">' +
          '<a href="#" id="gl-login-back" style="color:#6b7280;text-decoration:none">' +
          '&larr; Zur\u00fcck</a>' +
          '<a href="#" id="gl-login-forgot" style="color:#6b7280;text-decoration:none">' +
          'Passwort vergessen?</a>' +
        '</div>';

    formBody.innerHTML = html;

    // Focus nach kurzer Verzoegerung (fuer Animation)
    setTimeout(function() {
        var emailEl = document.getElementById('gl-login-email');
        if (emailEl) emailEl.focus();
    }, 100);

    attachLoginHandlers(card);
}

function attachLoginHandlers(card) {
    var submitBtn = document.getElementById('gl-login-submit');
    var backLink = document.getElementById('gl-login-back');
    var forgotLink = document.getElementById('gl-login-forgot');
    var emailEl = document.getElementById('gl-login-email');
    var pwEl = document.getElementById('gl-login-pw');
    var errEl = document.getElementById('gl-login-err');

    function showErr(msg) {
        if (!errEl) return;
        errEl.textContent = msg;
        errEl.style.display = 'block';
    }

    function clearErr() {
        if (errEl) errEl.style.display = 'none';
    }

    async function doLogin() {
        clearErr();
        var email = (emailEl.value || '').trim();
        var pw = pwEl.value || '';
        var remember = document.getElementById('gl-login-remember').checked;

        if (!email || !email.includes('@')) {
            showErr('Bitte gib eine g\u00fcltige E-Mail-Adresse ein');
            return;
        }
        if (!pw) {
            showErr('Bitte gib dein Passwort ein');
            return;
        }

        submitBtn.disabled = true;
        submitBtn.textContent = 'Anmeldung l\u00e4uft\u2026';

        try {
            var res = await fetch('/api/v1/auth/login', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'include',
                body: JSON.stringify({
                    email: email,
                    password: pw,
                    remember_me: !!remember
                })
            });
            var data = await res.json();

            if (!res.ok || !data.data || !data.data.access_token) {
                var msg = (data && data.message) ? data.message : 'Anmeldung fehlgeschlagen';
                // Bei Email-Verify-Required: spezielle UX
                if (data && data.errors && data.errors.requires_verification) {
                    msg = 'Bitte best\u00e4tige zuerst deine E-Mail-Adresse. ' +
                          'Pr\u00fcfe dein Postfach (auch Spam).';
                }
                showErr(msg);
                submitBtn.disabled = false;
                submitBtn.textContent = 'Anmelden';
                return;
            }

            // Token speichern (Keys passend zu auth-cross-subdomain.js)
            localStorage.setItem('gl_token', data.data.access_token);
            if (data.data.user) {
                localStorage.setItem('gl_user', JSON.stringify(data.data.user));
            }
            if (data.data.refresh_token) {
                localStorage.setItem('gl_refresh', data.data.refresh_token);
            }
            // Reg-Gate markiert als erledigt (verhindert erneute Anzeige)
            localStorage.setItem('gl_reg_gate_done', '1');

            submitBtn.textContent = '\u2713 Erfolgreich!';

            // Kurzer Success-State, dann reload zum Ziel
            setTimeout(function() {
                var role = (data.data.user && data.data.user.role) || 'member';
                var target = '/dashboard';
                if (role === 'admin' || role === 'superadmin') {
                    target = '/admin/home';
                }
                // Hard reload fuer sauberen SPA-Boot mit Token
                location.href = target;
            }, 400);

        } catch (e) {
            showErr('Netzwerkfehler \u2014 bitte erneut versuchen');
            submitBtn.disabled = false;
            submitBtn.textContent = 'Anmelden';
        }
    }

    if (submitBtn) submitBtn.addEventListener('click', doLogin);

    // Enter-Taste triggert Login
    [emailEl, pwEl].forEach(function(el) {
        if (!el) return;
        el.addEventListener('keydown', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                doLogin();
            }
        });
    });

    // Zurueck zur Registrierung: Seite neu laden (einfachste, robusteste Loesung)
    if (backLink) {
        backLink.addEventListener('click', function(e) {
            e.preventDefault();
            location.reload();
        });
    }

    // Passwort vergessen: direkt zur /reset-password Seite (Hard-Reload umgeht Blockade)
    if (forgotLink) {
        forgotLink.addEventListener('click', function(e) {
            e.preventDefault();
            location.href = '/forgot-password';
        });
    }
}

function interceptLoginLink(overlay) {
    var loginLink = overlay.querySelector('.rg-login-link');
    if (!loginLink || loginLink.dataset.glPatched) return;
    loginLink.dataset.glPatched = '1';

    // Clone-Replace entfernt alle bestehenden Event-Listener (inkl. den blockierten)
    var clone = loginLink.cloneNode(true);
    loginLink.parentNode.replaceChild(clone, loginLink);

    clone.addEventListener('click', function(e) {
        e.preventDefault();
        e.stopPropagation();
        var card = overlay.querySelector('.rg-card');
        if (card) renderLoginForm(card);
    });
}

// MutationObserver: wartet auf das Erscheinen des Registration-Gates
var observer = new MutationObserver(function() {
    var overlay = document.getElementById('gl-reg-gate');
    if (overlay && !overlay.dataset.glLoginPatched) {
        overlay.dataset.glLoginPatched = '1';
        // Kleines Delay, damit der Gate vollstaendig gerendert ist
        setTimeout(function() { interceptLoginLink(overlay); }, 50);
    }
});

function start() {
    // Falls Gate bereits existiert
    var existing = document.getElementById('gl-reg-gate');
    if (existing && !existing.dataset.glLoginPatched) {
        existing.dataset.glLoginPatched = '1';
        setTimeout(function() { interceptLoginLink(existing); }, 50);
    }
    observer.observe(document.body, { childList: true, subtree: false });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', start);
} else {
    start();
}
})();
