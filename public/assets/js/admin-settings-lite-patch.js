/**
 * admin-settings-lite-patch.js v1.0 (01.05.2026)
 *
 * Ueberschreibt PageAdminSettings aus pages.js mit der Lite-Version:
 * - Allgemein: Name + Beschreibung (Primaerfarbe -> /admin/branding, Welcome -> KI-Coach Post)
 * - KI-Coach: Name + Persoenlichkeit + Basis-Prompt (Provider+Limit raus, AI-Key via /admin/integrations)
 * - E-Mail: Absender-Name + Test (SA: Mailjet)
 *
 * Router ist last-write-wins -> diese Datei MUSS nach pages.js geladen werden.
 */
(function () {
    'use strict';

    function waitFor(cb, tries) {
        tries = tries || 0;
        if (typeof Router !== 'undefined' && Router.add && typeof API !== 'undefined') return cb();
        if (tries > 80) return;
        setTimeout(function () { waitFor(cb, tries + 1); }, 50);
    }

    async function PageAdminSettingsLite(_, el) {
        Layout.setTitle('Einstellungen');
        var hash = location.hash.replace('#', '');
        var defaultTab = ['general', 'ai', 'email'].indexOf(hash) !== -1 ? hash : 'general';
        var isSuperAdmin = State.user && State.user.role === 'superadmin';

        el.innerHTML =
            '<div class="flex items-center justify-between mb-4">' +
            '<h1 class="page-title" style="margin:0">Einstellungen</h1>' +
            '<a href="/admin" data-link class="btn btn-ghost btn-sm">&larr; Admin-Panel</a>' +
            '</div>' +
            '<div id="settings-area"><div class="skeleton" style="height:400px"></div></div>';

        var general, ai, email;
        try {
            var results = await Promise.all([
                API.get('/admin/settings/general').catch(function () { return {}; }),
                API.get('/admin/settings/ai').catch(function () { return {}; }),
                API.get('/admin/settings/email').catch(function () { return {}; })
            ]);
            general = results[0]; ai = results[1]; email = results[2];
        } catch (e) {
            document.getElementById('settings-area').innerHTML =
                '<div class="card"><div class="card-body" style="color:#ef4444">Fehler beim Laden: ' + H.esc(e.message || '') + '</div></div>';
            return;
        }

        document.getElementById('settings-area').innerHTML =
            '<div class="card mb-4" style="border-left:3px solid var(--primary);background:var(--bg-secondary);border-radius:8px">' +
            '<div class="card-body" style="padding:12px 16px">' +
            '<div class="text-sm" style="line-height:1.6">' +
            '<strong>&#128279; Verwaltung an anderen Orten:</strong><br>' +
            '&#128273; <a href="/admin/integrations" data-link style="font-weight:600">API-Keys</a> (KI-Provider, Digistore24) &middot; ' +
            '&#127912; <a href="/admin/branding" data-link style="font-weight:600">Branding</a> (Logo, Farben)' +
            '</div></div></div>' +
            '<div class="tabs" id="settings-tabs" style="flex-wrap:wrap">' +
            '<button class="tab ' + (defaultTab === 'general' ? 'active' : '') + '" data-tab="general">&#127968; Allgemein</button>' +
            '<button class="tab ' + (defaultTab === 'ai' ? 'active' : '') + '" data-tab="ai">&#129302; KI-Coach</button>' +
            '<button class="tab ' + (defaultTab === 'email' ? 'active' : '') + '" data-tab="email">&#9993;&#65039; E-Mail</button>' +
            '</div>' +
            '<div id="tab-content"></div>';

        function renderTab(tab) {
            var tc = document.getElementById('tab-content');
            if (tab === 'general') {
                var g = (general && general.general) || general || {};
                tc.innerHTML =
                    '<div class="card"><div class="card-body">' +
                    '<div class="form-group"><label class="form-label">Community-Name</label>' +
                    '<input class="form-input" id="s-name" value="' + H.esc(g.name || '') + '"></div>' +
                    '<div class="form-group"><label class="form-label">Kurzbeschreibung</label>' +
                    '<textarea class="form-textarea" id="s-desc" rows="3" placeholder="Worum geht es in deiner Community?">' + H.esc(g.description || '') + '</textarea></div>' +
                    '<button class="btn btn-primary" id="save-general">&#128190; Speichern</button>' +
                    '</div></div>';
                document.getElementById('save-general').addEventListener('click', async function () {
                    var btn = this; btn.disabled = true;
                    try {
                        await API.patch('/admin/settings/general', {
                            name: document.getElementById('s-name').value.trim(),
                            description: document.getElementById('s-desc').value.trim()
                        });
                        Toast.success('Gespeichert!');
                    } catch (e) { Toast.error(e.message || 'Fehler'); }
                    btn.disabled = false;
                });
            }
            else if (tab === 'ai') {
                var aiS = (ai && ai.ai_settings) || ai || {};
                tc.innerHTML =
                    '<div class="card"><div class="card-header" style="background:linear-gradient(135deg,#1E40AF,#3B82F6);color:#fff;border-radius:12px 12px 0 0">' +
                    '<h3 style="color:#fff;margin:0">&#129302; KI-Coach Konfiguration</h3>' +
                    '</div><div class="card-body">' +
                    '<div style="background:rgba(59,130,246,0.06);border:1px solid rgba(59,130,246,0.15);border-radius:10px;padding:12px 14px;font-size:12px;color:#475569;margin-bottom:16px;line-height:1.5">' +
                    '&#9432; Der KI-Provider ergibt sich aus deinem hinterlegten API-Key in <a href="/admin/integrations" data-link style="font-weight:600">Integrationen</a>.' +
                    '</div>' +
                    '<div class="form-group"><label class="form-label">Coach-Name</label>' +
                    '<input class="form-input" id="s-agent-name" value="' + H.esc(aiS.agent_name || 'KI Business Coach') + '"></div>' +
                    '<div class="form-group"><label class="form-label">Coach-Pers&ouml;nlichkeit</label>' +
                    '<textarea class="form-textarea" id="s-persona" rows="4" placeholder="z.B. motivierend, direkt, fokussiert auf Umsetzung">' + H.esc(aiS.agent_persona || '') + '</textarea></div>' +
                    '<div class="form-group"><label class="form-label">Basis-Prompt</label>' +
                    '<textarea class="form-textarea" id="s-baseprompt" rows="5" placeholder="Wie soll der KI-Coach auf Mitglieder reagieren?">' + H.esc(aiS.base_prompt || '') + '</textarea></div>' +
                    '<button class="btn btn-primary" id="save-ai">&#129302; KI-Coach speichern</button>' +
                    '</div></div>';
                document.getElementById('save-ai').addEventListener('click', async function () {
                    var btn = this; btn.disabled = true;
                    try {
                        await API.patch('/admin/settings/ai', {
                            agent_name: document.getElementById('s-agent-name').value.trim(),
                            agent_persona: document.getElementById('s-persona').value.trim(),
                            base_prompt: document.getElementById('s-baseprompt').value.trim()
                        });
                        Toast.success('KI-Coach gespeichert!');
                    } catch (e) { Toast.error(e.message || 'Fehler'); }
                    btn.disabled = false;
                });
            }
            else if (tab === 'email') {
                var em = (email && email.email_settings) || email || {};
                if (isSuperAdmin) {
                    tc.innerHTML =
                        '<div class="card"><div class="card-body">' +
                        '<div class="form-group"><label class="form-label">Absender-Name</label>' +
                        '<input class="form-input" id="s-sender" value="' + H.esc(em.sender_name || '') + '"></div>' +
                        '<div class="form-group"><label class="form-label">Absender-E-Mail</label>' +
                        '<input class="form-input" id="s-sender-email" value="' + H.esc(em.sender_email || '') + '" placeholder="noreply@glulando.de"></div>' +
                        '<div class="form-group"><label class="form-label">Mailjet API Key</label>' +
                        '<input class="form-input" id="s-mj-key" type="password" value="' + (em.mailjet_configured ? '\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022' : '') + '" placeholder="Mailjet API Key"></div>' +
                        '<div class="form-group"><label class="form-label">Mailjet Secret</label>' +
                        '<input class="form-input" id="s-mj-secret" type="password" value="' + (em.mailjet_configured ? '\u2022\u2022\u2022\u2022\u2022\u2022\u2022\u2022' : '') + '" placeholder="Mailjet Secret Key"></div>' +
                        '<div class="flex gap-2 flex-wrap"><button class="btn btn-primary" id="save-email">&#128190; Speichern</button>' +
                        '<button class="btn btn-secondary" id="test-email">&#129514; Test-Mail senden</button></div>' +
                        '</div></div>';
                    document.getElementById('save-email').addEventListener('click', async function () {
                        var btn = this; btn.disabled = true;
                        try {
                            var payload = {
                                sender_name: document.getElementById('s-sender').value,
                                sender_email: document.getElementById('s-sender-email').value
                            };
                            var mk = document.getElementById('s-mj-key').value;
                            var ms = document.getElementById('s-mj-secret').value;
                            if (mk && mk.indexOf('\u2022') !== 0) payload.mailjet_api_key = mk;
                            if (ms && ms.indexOf('\u2022') !== 0) payload.mailjet_secret_key = ms;
                            await API.patch('/admin/settings/email', payload);
                            Toast.success('E-Mail-Einstellungen gespeichert!');
                        } catch (e) { Toast.error(e.message || 'Fehler'); }
                        btn.disabled = false;
                    });
                } else {
                    tc.innerHTML =
                        '<div class="card"><div class="card-body">' +
                        '<div style="display:flex;align-items:center;gap:12px;margin-bottom:20px;flex-wrap:wrap">' +
                        '<span style="font-size:28px">&#128231;</span>' +
                        '<div style="flex:1;min-width:140px">' +
                        '<div class="font-semibold" style="font-size:16px">Transaktionale E-Mails</div>' +
                        '<div class="text-sm text-muted">Registrierung, Double-Opt-In, Passwort-Reset</div>' +
                        '</div><span class="badge badge-success">&#10004; Aktiv</span>' +
                        '</div>' +
                        '<div style="background:rgba(59,130,246,0.06);border:1px solid rgba(59,130,246,0.15);border-radius:10px;padding:14px 16px;font-size:13px;line-height:1.6;margin-bottom:16px">' +
                        '&#128274; Der E-Mail-Versand wird &uuml;ber die <strong>glulando-Plattform</strong> bereitgestellt und ist automatisch aktiv. Eine Konfiguration ist nicht erforderlich.' +
                        '</div>' +
                        '<div class="form-group"><label class="form-label">Absender-Name</label>' +
                        '<input class="form-input" id="s-sender" value="' + H.esc(em.sender_name || '') + '"></div>' +
                        '<button class="btn btn-primary" id="save-email">&#128190; Absender-Name speichern</button>' +
                        '<button class="btn btn-secondary" id="test-email" style="margin-left:8px">&#129514; Test-Mail</button>' +
                        '</div></div>';
                    document.getElementById('save-email').addEventListener('click', async function () {
                        var btn = this; btn.disabled = true;
                        try {
                            await API.patch('/admin/settings/email', { sender_name: document.getElementById('s-sender').value });
                            Toast.success('Absender-Name gespeichert!');
                        } catch (e) { Toast.error(e.message || 'Fehler'); }
                        btn.disabled = false;
                    });
                }
                document.getElementById('test-email').addEventListener('click', async function () {
                    var btn = this; btn.disabled = true; var orig = btn.innerHTML; btn.textContent = 'Sende...';
                    try {
                        var res = await API.post('/admin/settings/email/test');
                        if (res && res.success) Toast.success(res.message || 'Test-Mail gesendet!');
                        else Toast.error((res && (res.message || res.error)) || 'Test fehlgeschlagen');
                    } catch (e) { Toast.error(e.message || 'Fehler'); }
                    btn.disabled = false; btn.innerHTML = orig;
                });
            }
        }

        document.getElementById('settings-tabs').addEventListener('click', function (e) {
            if (!e.target.classList.contains('tab')) return;
            var tabs = document.querySelectorAll('#settings-tabs .tab');
            for (var i = 0; i < tabs.length; i++) tabs[i].classList.remove('active');
            e.target.classList.add('active');
            renderTab(e.target.dataset.tab);
        });
        renderTab(defaultTab);
    }

    waitFor(function () {
        Router.add('/admin/settings', PageAdminSettingsLite, { auth: true, admin: true });
        console.log('[Settings-Lite] v1.0 — Override aktiv');
    });
})();
