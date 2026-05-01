/**
 * admin-settings-lite-patch.js v2.0 (01.05.2026)
 *
 * v2.0: E-Mail-Tab raus (Mailjet ist SuperAdmin-only laut Lite-Plan §6).
 *       Tab-Bar entfernt - bei 2 Sektionen unnoetig. 2 Cards untereinander.
 * v1.0: Erstversion mit 3 Tabs.
 *
 * Inhalt:
 * - Allgemein: Community-Name + Beschreibung
 * - KI-Coach: Name + Persoenlichkeit + Basis-Prompt
 * - Banner: Verweise auf /admin/integrations (API-Keys) + /admin/branding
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

        el.innerHTML =
            '<div class="flex items-center justify-between mb-4" style="flex-wrap:wrap;gap:8px">' +
            '<h1 class="page-title" style="margin:0">Einstellungen</h1>' +
            '<a href="/admin" data-link class="btn btn-ghost btn-sm">&larr; Admin-Panel</a>' +
            '</div>' +
            '<div id="settings-area"><div class="skeleton" style="height:400px"></div></div>';

        var general, ai;
        try {
            var results = await Promise.all([
                API.get('/admin/settings/general').catch(function () { return {}; }),
                API.get('/admin/settings/ai').catch(function () { return {}; })
            ]);
            general = results[0]; ai = results[1];
        } catch (e) {
            document.getElementById('settings-area').innerHTML =
                '<div class="card"><div class="card-body" style="color:#ef4444">Fehler beim Laden: ' + H.esc(e.message || '') + '</div></div>';
            return;
        }

        var g = (general && general.general) || general || {};
        var aiS = (ai && ai.ai_settings) || ai || {};

        document.getElementById('settings-area').innerHTML =
            // Banner
            '<div class="card mb-4" style="border-left:3px solid var(--primary);background:var(--bg-secondary);border-radius:8px">' +
            '<div class="card-body" style="padding:12px 16px">' +
            '<div class="text-sm" style="line-height:1.7">' +
            '<strong>&#128279; Verwaltung an anderen Orten:</strong><br>' +
            '&#128273; <a href="/admin/integrations" data-link style="font-weight:600">API-Keys</a> (KI-Provider, Digistore24) &middot; ' +
            '&#127912; <a href="/admin/branding" data-link style="font-weight:600">Branding</a> (Logo, Farben)' +
            '</div></div></div>' +

            // Allgemein
            '<div class="card mb-4">' +
            '<div class="card-header"><h3 style="margin:0">&#127968; Allgemein</h3></div>' +
            '<div class="card-body">' +
            '<div class="form-group"><label class="form-label">Community-Name</label>' +
            '<input class="form-input" id="s-name" value="' + H.esc(g.name || '') + '"></div>' +
            '<div class="form-group"><label class="form-label">Kurzbeschreibung</label>' +
            '<textarea class="form-textarea" id="s-desc" rows="3" placeholder="Worum geht es in deiner Community?">' + H.esc(g.description || '') + '</textarea></div>' +
            '<button class="btn btn-primary" id="save-general">&#128190; Speichern</button>' +
            '</div></div>' +

            // KI-Coach
            '<div class="card">' +
            '<div class="card-header" style="background:linear-gradient(135deg,#1E40AF,#3B82F6);color:#fff;border-radius:12px 12px 0 0">' +
            '<h3 style="color:#fff;margin:0">&#129302; KI-Coach</h3>' +
            '</div>' +
            '<div class="card-body">' +
            '<div style="background:rgba(59,130,246,0.06);border:1px solid rgba(59,130,246,0.15);border-radius:10px;padding:12px 14px;font-size:12px;color:#475569;margin-bottom:16px;line-height:1.5">' +
            '&#9432; Der KI-Provider ergibt sich aus deinem hinterlegten API-Key in <a href="/admin/integrations" data-link style="font-weight:600">Integrationen</a>. ' +
            'Die 10 KI-Experten verwaltest du unter <a href="/admin/community-autopost" data-link style="font-weight:600">AutoPost</a>.' +
            '</div>' +
            '<div class="form-group"><label class="form-label">Coach-Name</label>' +
            '<input class="form-input" id="s-agent-name" value="' + H.esc(aiS.agent_name || 'KI Business Coach') + '"></div>' +
            '<div class="form-group"><label class="form-label">Coach-Pers&ouml;nlichkeit</label>' +
            '<textarea class="form-textarea" id="s-persona" rows="4" placeholder="z.B. motivierend, direkt, fokussiert auf Umsetzung">' + H.esc(aiS.agent_persona || '') + '</textarea></div>' +
            '<div class="form-group"><label class="form-label">Basis-Prompt</label>' +
            '<textarea class="form-textarea" id="s-baseprompt" rows="5" placeholder="Wie soll der KI-Coach auf Mitglieder reagieren?">' + H.esc(aiS.base_prompt || '') + '</textarea></div>' +
            '<button class="btn btn-primary" id="save-ai">&#129302; KI-Coach speichern</button>' +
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

    waitFor(function () {
        Router.add('/admin/settings', PageAdminSettingsLite, { auth: true, admin: true });
        console.log('[Settings-Lite] v2.0 - 2 Cards, kein Tab-Bar, kein E-Mail');
    });
})();
