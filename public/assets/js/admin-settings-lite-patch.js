/**
 * admin-settings-lite-patch.js v3.1 (18.07.2026)
 *
 * v3.1: KI-Coach-Tab um zwei frei waehlbare Chat-Anzeigenamen erweitert:
 *       - Coach-Name (agent_name)          -> Name des KI-Coachs im Chat
 *       - Dein Admin-Name (community_admin_name) -> Name deiner eigenen Posts
 *       Beide werden ueber /admin/settings/ai geladen + gespeichert. Leer =
 *       Standard (Klarname bzw. "KI-Coach"). Kein neuer Tab; alle Namen an
 *       einem Ort im bestehenden KI-Coach-Tab.
 * v3.0: FIX "Tabs erst nach Refresh sichtbar" + doppelte E-Mail-Tabs.
 *       Komplett neue, eigenstaendige Tab-Seite mit 4 echten Tabs, die
 *       SOFORT beim Rendern existieren (keine MutationObserver/Intervalle
 *       mehr, die zeitabhaengig injizieren -> war die Race-Condition).
 *         - Allgemein   : Community-Name + Beschreibung (+ #settings-area
 *                         fuer admin-settings-access-mode.js Zugangsmodell-Card)
 *         - KI-Coach    : Name + Persoenlichkeit + Basis-Prompt
 *         - E-Mail      : ruft globale loadEmailTab() aus admin-email-settings.js
 *         - Payment     : ruft window.GLRenderPaymentTab() aus admin-settings-payment.js
 *       Tab-Bar = #settings-tabs, Content = #tab-content (Standard-IDs, damit
 *       die Payment-/DS-Load-Patches ihr Panel weiter andocken koennen).
 * v2.0/1.0: alt (2 Cards bzw. 3 Tabs) - ersetzt.
 *
 * Router ist last-write-wins -> diese Datei MUSS nach pages.js,
 * admin-email-settings.js und admin-settings-payment.js geladen werden.
 */
(function () {
    'use strict';

    function waitFor(cb, tries) {
        tries = tries || 0;
        if (typeof Router !== 'undefined' && Router.add && typeof API !== 'undefined') return cb();
        if (tries > 80) return;
        setTimeout(function () { waitFor(cb, tries + 1); }, 50);
    }

    var TABS = [
        { key: 'general', label: '\uD83C\uDFE0 Allgemein' },
        { key: 'ai',      label: '\uD83E\uDD16 KI-Coach' },
        { key: 'email',   label: '\uD83D\uDCE7 E-Mail' },
        { key: 'payment', label: '\uD83D\uDCB3 Payment' }
    ];

    function PageAdminSettingsLite(_, el) {
        Layout.setTitle('Einstellungen');

        var tabsHtml = TABS.map(function (t) {
            return '<button class="tab" data-tab="' + t.key + '">' + t.label + '</button>';
        }).join('');

        el.innerHTML =
            '<style>' +
            '.set-tabs{display:flex;gap:4px;overflow-x:auto;-webkit-overflow-scrolling:touch;' +
            'scrollbar-width:none;padding-bottom:2px;margin-bottom:16px;border-bottom:1px solid var(--border,#e2e8f0)}' +
            '.set-tabs::-webkit-scrollbar{display:none}' +
            '.set-tabs .tab{white-space:nowrap;flex-shrink:0;font-size:13px;padding:9px 14px;border:0;' +
            'background:transparent;cursor:pointer;color:var(--text-muted,#64748b);font-weight:600;' +
            'border-bottom:2px solid transparent;border-radius:0}' +
            '.set-tabs .tab.active{color:var(--primary,#1E40AF);border-bottom-color:var(--primary,#1E40AF)}' +
            '@media(max-width:600px){.set-tabs .tab{font-size:12px;padding:8px 11px}}' +
            '</style>' +
            '<div class="flex items-center justify-between mb-4" style="flex-wrap:wrap;gap:8px">' +
            '<h1 class="page-title" style="margin:0">Einstellungen</h1>' +
            '<a href="/admin" data-link class="btn btn-ghost btn-sm">&larr; Admin-Panel</a>' +
            '</div>' +
            '<div class="set-tabs tabs" id="settings-tabs">' + tabsHtml + '</div>' +
            '<div id="tab-content"><div class="skeleton" style="height:300px"></div></div>';

        var tabsBar = document.getElementById('settings-tabs');
        tabsBar.addEventListener('click', function (e) {
            var btn = e.target.closest('.tab');
            if (!btn) return;
            activate(btn.dataset.tab);
        });

        // Initial: aus Hash, sonst general
        var initial = (location.hash || '').replace('#', '');
        if (!TABS.some(function (t) { return t.key === initial; })) initial = 'general';
        activate(initial);
    }

    function activate(key) {
        var bar = document.getElementById('settings-tabs');
        if (!bar) return;
        bar.querySelectorAll('.tab').forEach(function (t) {
            t.classList.toggle('active', t.dataset.tab === key);
        });
        try { history.replaceState(null, '', location.pathname + '#' + key); } catch (e) {}
        renderTab(key);
    }

    function renderTab(key) {
        var tc = document.getElementById('tab-content');
        if (!tc) return;
        if (key === 'general') return renderGeneral(tc);
        if (key === 'ai') return renderAi(tc);
        if (key === 'email') return renderEmail(tc);
        if (key === 'payment') return renderPayment(tc);
    }

    // ── Tab: Allgemein ────────────────────────────────
    async function renderGeneral(tc) {
        tc.innerHTML = '<div class="skeleton" style="height:240px"></div>';
        var general = await API.get('/admin/settings/general').catch(function () { return {}; });
        var g = (general && general.general) || general || {};

        // #settings-area: Andockpunkt fuer admin-settings-access-mode.js (Zugangsmodell-Card)
        tc.innerHTML =
            '<div id="settings-area">' +
            '<div class="card">' +
            '<div class="card-header"><h3 style="margin:0">&#127968; Allgemein</h3></div>' +
            '<div class="card-body">' +
            '<div class="form-group"><label class="form-label">Community-Name</label>' +
            '<input class="form-input" id="s-name" value="' + H.esc(g.name || '') + '"></div>' +
            '<div class="form-group"><label class="form-label">Kurzbeschreibung</label>' +
            '<textarea class="form-textarea" id="s-desc" rows="3" placeholder="Worum geht es in deiner Community?">' + H.esc(g.description || '') + '</textarea></div>' +
            '<button class="btn btn-primary" id="save-general">&#128190; Speichern</button>' +
            '</div></div></div>';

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

    // ── Tab: KI-Coach ─────────────────────────────────
    async function renderAi(tc) {
        tc.innerHTML = '<div class="skeleton" style="height:300px"></div>';
        var ai = await API.get('/admin/settings/ai').catch(function () { return {}; });
        var aiS = (ai && ai.ai_settings) || ai || {};

        tc.innerHTML =
            '<div class="card">' +
            '<div class="card-header" style="background:linear-gradient(135deg,#1E40AF,#3B82F6);color:#fff;border-radius:12px 12px 0 0">' +
            '<h3 style="color:#fff;margin:0">&#129302; KI-Coach</h3></div>' +
            '<div class="card-body">' +
            '<div style="background:rgba(59,130,246,0.06);border:1px solid rgba(59,130,246,0.15);border-radius:10px;padding:12px 14px;font-size:12px;color:#475569;margin-bottom:16px;line-height:1.5">' +
            '&#9432; Der KI-Provider ergibt sich aus deinem API-Key in <a href="/admin/integrations" data-link style="font-weight:600">Integrationen</a>. ' +
            'Die 10 KI-Experten verwaltest du unter <a href="/admin/community-autopost" data-link style="font-weight:600">AutoPost</a>. ' +
            'Wie die KI automatisch auf Kommentare reagiert, stellst du unter <a href="/admin/community-ai" data-link style="font-weight:600">Community KI</a> ein.' +
            '</div>' +
            '<div class="form-group"><label class="form-label">Coach-Name</label>' +
            '<input class="form-input" id="s-agent-name" value="' + H.esc(aiS.agent_name || 'KI Business Coach') + '"></div>' +
            '<p class="text-xs text-muted" style="margin:-8px 0 14px">Name, unter dem der KI-Coach im Community-Chat postet und kommentiert.</p>' +
            '<div class="form-group"><label class="form-label">Dein Admin-Name im Chat</label>' +
            '<input class="form-input" id="s-admin-name" maxlength="100" placeholder="z.B. Team Glulando" value="' + H.esc(aiS.community_admin_name || '') + '"></div>' +
            '<p class="text-xs text-muted" style="margin:-8px 0 14px">Name, unter dem deine eigenen Beitr&auml;ge erscheinen. Leer = dein Klarname.</p>' +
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
                    community_admin_name: document.getElementById('s-admin-name').value.trim(),
                    agent_persona: document.getElementById('s-persona').value.trim(),
                    base_prompt: document.getElementById('s-baseprompt').value.trim()
                });
                Toast.success('KI-Coach gespeichert!');
            } catch (e) { Toast.error(e.message || 'Fehler'); }
            btn.disabled = false;
        });
    }

    // ── Tab: E-Mail ───────────────────────────────────
    // Nutzt die globale Logik aus admin-email-settings.js (loadEmailTab),
    // gerendert in eine eigene Sub-Tab-Struktur (Autoresponder / KI-Mail).
    function renderEmail(tc) {
        if (typeof loadEmailTab !== 'function') {
            tc.innerHTML = '<div class="card"><div class="card-body" style="color:#ef4444">E-Mail-Modul nicht geladen.</div></div>';
            return;
        }
        tc.innerHTML =
            '<div class="tabs mb-4" id="email-tabs" style="display:flex;gap:4px">' +
            '<button class="tab active" data-tab="autoresponder">&#128203; Autoresponder</button>' +
            '<button class="tab" data-tab="ki">&#129302; KI-Mail</button>' +
            '</div>' +
            '<div id="email-tab-content"><div class="skeleton" style="height:300px"></div></div>';

        document.getElementById('email-tabs').addEventListener('click', function (e) {
            if (!e.target.classList.contains('tab')) return;
            document.querySelectorAll('#email-tabs .tab').forEach(function (t) { t.classList.remove('active'); });
            e.target.classList.add('active');
            loadEmailTab(e.target.dataset.tab);
        });
        loadEmailTab('autoresponder');
    }

    // ── Tab: Payment ──────────────────────────────────
    // Nutzt window.GLRenderPaymentTab aus admin-settings-payment.js.
    function renderPayment(tc) {
        if (typeof window.GLRenderPaymentTab !== 'function') {
            tc.innerHTML = '<div class="card"><div class="card-body" style="color:#ef4444">Payment-Modul nicht geladen.</div></div>';
            return;
        }
        // GLRenderPaymentTab rendert in #tab-content selbst.
        window.GLRenderPaymentTab();
    }

    waitFor(function () {
        Router.add('/admin/settings', PageAdminSettingsLite, { auth: true, admin: true });
        console.log('[Settings-Lite] v3.1 - KI-Coach-Tab mit Chat-Anzeigenamen (Coach + Admin)');
    });
})();
