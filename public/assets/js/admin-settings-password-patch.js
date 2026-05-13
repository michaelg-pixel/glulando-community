/**
 * admin-settings-password-patch.js v1.0 (13.05.2026)
 *
 * Fuegt eine 3. Karte "Passwort & Sicherheit" auf /admin/settings ein.
 *
 * Zwei Aktionen:
 *  1) Passwort direkt aendern: PATCH /api/v1/users/me
 *     (current_password + new_password)
 *  2) Reset-Link per E-Mail: POST /api/v1/auth/forgot-password
 *     -> nutzt Mailjet via MailService::sendPasswordReset()
 *        Template-Type 'password_reset' liegt in email_templates.
 *
 * Mobile-optimiert: nutzt vorhandene .card / .form-input / .btn-primary.
 * Hooked sich per MutationObserver an #settings-area (Lite-Settings-Page).
 * Laeuft NACH admin-settings-lite-patch.js.
 */
(function () {
    'use strict';

    var INJECTED_ID = 'pw-security-card';
    var _hookedPath = '';

    function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; }

    function buildCardHtml() {
        return '' +
            '<div class="card mt-4" id="' + INJECTED_ID + '">' +
              '<div class="card-header"><h3 style="margin:0">&#128274; Passwort &amp; Sicherheit</h3></div>' +
              '<div class="card-body">' +

                // Direkt aendern
                '<div style="margin-bottom:24px">' +
                  '<div style="font-weight:600;font-size:14px;margin-bottom:10px">Passwort jetzt &auml;ndern</div>' +
                  '<div class="form-group"><label class="form-label">Aktuelles Passwort</label>' +
                    '<input class="form-input" type="password" id="pw-current" autocomplete="current-password" placeholder="Aktuelles Passwort"></div>' +
                  '<div class="form-group"><label class="form-label">Neues Passwort</label>' +
                    '<input class="form-input" type="password" id="pw-new" autocomplete="new-password" placeholder="Mind. 8 Zeichen" minlength="8"></div>' +
                  '<div class="form-group"><label class="form-label">Neues Passwort best&auml;tigen</label>' +
                    '<input class="form-input" type="password" id="pw-new2" autocomplete="new-password" placeholder="Nochmal eingeben" minlength="8"></div>' +
                  '<button class="btn btn-primary" id="pw-save-btn" style="width:100%;max-width:280px">&#128190; Passwort speichern</button>' +
                '</div>' +

                // Trennlinie
                '<div style="border-top:1px solid var(--border-color,#e2e8f0);margin:20px 0"></div>' +

                // Reset per Mail
                '<div>' +
                  '<div style="font-weight:600;font-size:14px;margin-bottom:6px">Passwort vergessen?</div>' +
                  '<div style="font-size:13px;color:#64748b;line-height:1.5;margin-bottom:12px">' +
                    'Wir schicken dir per E-Mail einen sicheren Link zum Zur&uuml;cksetzen ' +
                    '(g&uuml;ltig 1 Stunde, max. 3 Anfragen pro Stunde).' +
                  '</div>' +
                  '<div id="pw-reset-email" style="font-size:12px;color:#64748b;margin-bottom:10px"></div>' +
                  '<button class="btn btn-secondary" id="pw-reset-btn" style="width:100%;max-width:280px">&#128231; Reset-Link an meine E-Mail senden</button>' +
                '</div>' +

              '</div>' +
            '</div>';
    }

    function bindHandlers() {
        // Eigene E-Mail anzeigen
        try {
            var me = (window.Store && Store.user) || (window.App && App.user) || null;
            var email = me && me.email ? me.email : '';
            var el = document.getElementById('pw-reset-email');
            if (el && email) el.textContent = 'E-Mail: ' + email;
        } catch (e) {}

        // Passwort direkt aendern
        var saveBtn = document.getElementById('pw-save-btn');
        if (saveBtn) {
            saveBtn.addEventListener('click', async function () {
                var cur = document.getElementById('pw-current').value;
                var nw = document.getElementById('pw-new').value;
                var nw2 = document.getElementById('pw-new2').value;
                if (!cur) { Toast.error('Bitte aktuelles Passwort eingeben'); return; }
                if (!nw || nw.length < 8) { Toast.error('Neues Passwort: mindestens 8 Zeichen'); return; }
                if (nw !== nw2) { Toast.error('Passw\u00F6rter stimmen nicht \u00FCberein'); return; }
                saveBtn.disabled = true;
                try {
                    await API.patch('/users/me', { current_password: cur, new_password: nw });
                    Toast.success('Passwort erfolgreich ge\u00E4ndert');
                    document.getElementById('pw-current').value = '';
                    document.getElementById('pw-new').value = '';
                    document.getElementById('pw-new2').value = '';
                } catch (e) {
                    Toast.error(e && e.message ? e.message : 'Fehler beim Speichern');
                }
                saveBtn.disabled = false;
            });
        }

        // Reset-Link per Mail
        var resetBtn = document.getElementById('pw-reset-btn');
        if (resetBtn) {
            resetBtn.addEventListener('click', async function () {
                var me = (window.Store && Store.user) || (window.App && App.user) || null;
                var email = me && me.email ? me.email : '';
                if (!email) { Toast.error('E-Mail konnte nicht ermittelt werden'); return; }
                if (!confirm('Reset-Link an ' + email + ' senden?')) return;
                resetBtn.disabled = true;
                try {
                    var base = (window.API && API.base) ? API.base : '/api/v1';
                    var res = await fetch(base + '/auth/forgot-password', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ email: email })
                    });
                    var data = {};
                    try { data = await res.json(); } catch (e) {}
                    if (res.status === 429) {
                        Toast.error(data.message || 'Zu viele Anfragen. Bitte sp\u00E4ter erneut versuchen.');
                    } else {
                        Toast.success('Falls dein Konto existiert, wurde dir eine E-Mail gesendet. Pr\u00FCfe auch deinen Spam-Ordner.');
                    }
                } catch (e) {
                    Toast.error('Netzwerkfehler \u2014 bitte erneut versuchen');
                }
                setTimeout(function () { resetBtn.disabled = false; }, 4000);
            });
        }
    }

    function injectIfReady() {
        if (location.pathname !== '/admin/settings') return;
        if (document.getElementById(INJECTED_ID)) return;
        var area = document.getElementById('settings-area');
        if (!area) return;
        // Warten bis die 2 Karten der Lite-Settings gerendert sind
        var cards = area.querySelectorAll(':scope > .card');
        if (cards.length < 2) return;
        // Karte anhaengen
        area.insertAdjacentHTML('beforeend', buildCardHtml());
        bindHandlers();
    }

    // MutationObserver: reagiert wenn Settings-Bereich gerendert wird
    var _obs = new MutationObserver(function () { injectIfReady(); });
    _obs.observe(document.body, { childList: true, subtree: true });

    // Path-Tracking fuer SPA-Navigation
    setInterval(function () {
        var p = location.pathname;
        if (p === _hookedPath) return;
        _hookedPath = p;
        if (p === '/admin/settings') setTimeout(injectIfReady, 300);
    }, 400);

    if (location.pathname === '/admin/settings') setTimeout(injectIfReady, 400);
})();
