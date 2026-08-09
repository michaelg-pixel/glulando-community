/**
 * admin-settings-lite-patch.js v3.2 (09.08.2026)
 *
 * v3.2: KI-Coach-Tab ist jetzt MULTI-COMMUNITY-faehig. Ueber ein Dropdown
 *       waehlt der Admin, fuer WELCHE seiner Communities er Coach-Name,
 *       Persoenlichkeit und Basis-Prompt setzt. Daten kommen aus dem neuen
 *       Endpoint /admin/settings/ai-coach (webapp_id als Query-Param).
 *       Faellt automatisch auf den alten Endpoint /admin/settings/ai zurueck,
 *       falls das Backend noch nicht deployed ist (dann ohne Auswahl).
 * v3.1: KI-Coach-Tab um zwei frei waehlbare Chat-Anzeigenamen erweitert:
 *       - Coach-Name (agent_name)          -> Name des KI-Coachs im Chat
 *       - Dein Admin-Name (community_admin_name) -> Name deiner eigenen Posts
 * v3.0: FIX "Tabs erst nach Refresh sichtbar" + doppelte E-Mail-Tabs.
 *       Komplett neue, eigenstaendige Tab-Seite mit 4 echten Tabs:
 *         - Allgemein   : Community-Name + Beschreibung (+ #settings-area)
 *         - KI-Coach    : Name + Persoenlichkeit + Basis-Prompt
 *         - E-Mail      : ruft globale loadEmailTab() aus admin-email-settings.js
 *         - Payment     : ruft window.GLRenderPaymentTab()
 *       Tab-Bar = #settings-tabs, Content = #tab-content.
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

    // KI-Coach: gewaehlte Community + Liste (ueberlebt Tab-Wechsel)
    var _aiWid = 0;
    var _aiComs = [];
    var _aiLegacy = false;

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

    // ── Tab: KI-Coach (pro Community) ─────────────────
    function communitySelectHtml() {
        if (_aiLegacy || !_aiComs || _aiComs.length < 2) return '';
        var opts = _aiComs.map(function (c) {
            var label = ((c.emoji ? c.emoji + ' ' : '') + (c.name || ('Community ' + c.id)));
            return '<option value="' + c.id + '"' + (String(c.id) === String(_aiWid) ? ' selected' : '') + '>' +
                H.esc(label) + '</option>';
        }).join('');
        return '<div class="form-group"><label class="form-label">Community</label>' +
            '<select class="form-input" id="s-ai-wid" style="width:100%">' + opts + '</select></div>' +
            '<p class="text-xs text-muted" style="margin:-8px 0 16px">Jede Community hat ihren eigenen KI-Coach. ' +
            'W&auml;hle hier aus, f&uuml;r welche du die Einstellungen bearbeitest.</p>';
    }

    async function loadAiSettings() {
        if (!_aiLegacy) {
            try {
                var q = _aiWid ? ('?webapp_id=' + _aiWid) : '';
                var r = await API.get('/admin/settings/ai-coach' + q);
                _aiComs = (r && r.communities) || [];
                _aiWid = (r && r.webapp_id) || _aiWid;
                return (r && r.ai_settings) || {};
            } catch (e) {
                _aiLegacy = true; // Backend (noch) nicht verfuegbar -> Fallback
            }
        }
        var ai = await API.get('/admin/settings/ai').catch(function () { return {}; });
        return (ai && ai.ai_settings) || ai || {};
    }

    async function renderAi(tc) {
        tc.innerHTML = '<div class="skeleton" style="height:300px"></div>';
        var aiS = await loadAiSettings();

        tc.innerHTML =
            '<div class="card">' +
            '<div class="card-header" style="background:linear-gradient(135deg,#1E40AF,#3B82F6);color:#fff;border-radius:12px 12px 0 0">' +
            '<h3 style="color:#fff;margin:0">&#129302; KI-Coach</h3></div>' +
            '<div class="card-body">' +
            '<div style="background:rgba(59,130,246,0.06);border:1px solid rgba(59,130,246,0.15);border-radius:10px;padding:12px 14px;font-size:12px;color:#475569;margin-bottom:16px;line-height:1.5">' +
            '&#9432; Der KI-Provider ergibt sich aus deinem API-Key in <a href="/admin/integrations" data-link style="font-weight:600">Integrationen</a>. ' +
            'Die KI-Experten verwaltest du unter <a href="/admin/community-autopost" data-link style="font-weight:600">AutoPost</a>. ' +
            'Wie die KI automatisch auf Kommentare reagiert, stellst du unter <a href="/admin/community-ai" data-link style="font-weight:600">Community KI</a> ein.' +
            '</div>' +
            communitySelectHtml() +
            '<div class="form-group"><label class="form-label">Coach-Name</label>' +
            '<input class="form-input" id="s-agent-name" maxlength="100" value="' + H.esc(aiS.agent_name || 'KI-Coach') + '"></div>' +
            '<p class="text-xs text-muted" style="margin:-8px 0 14px">Name, unter dem der KI-Coach im Community-Chat postet und kommentiert.</p>' +
            '<div class="form-group"><label class="form-label">Dein Admin-Name im Chat</label>' +
            '<input class="form-input" id="s-admin-name" maxlength="100" placeholder="z.B. Team Glulando" value="' + H.esc(aiS.community_admin_name || '') + '"></div>' +
            '<p class="text-xs text-muted" style="margin:-8px 0 14px">Name, unter dem deine eigenen Beitr&auml;ge erscheinen. Leer = dein Klarname.</p>' +
            '<div class="form-group"><label class="form-label">Coach-Pers&ouml;nlichkeit</label>' +
            '<textarea class="form-textarea" id="s-persona" rows="4" placeholder="z.B. motivierend, direkt, fokussiert auf Umsetzung">' + H.esc(aiS.agent_persona || '') + '</textarea></div>' +
            '<div class="form-group"><label class="form-label">Basis-Prompt</label>' +
            '<textarea class="form-textarea" id="s-baseprompt" rows="5" placeholder="Wie soll der KI-Coach auf Mitglieder reagieren?">' + H.esc(aiS.base_prompt || '') + '</textarea></div>' +
            '<button class="btn btn-primary" id="save-ai" style="width:100%;max-width:280px">&#129302; KI-Coach speichern</button>' +
            '</div></div>';

        var sel = document.getElementById('s-ai-wid');
        if (sel) {
            sel.addEventListener('change', function () {
                _aiWid = parseInt(sel.value, 10) || 0;
                renderAi(tc);
            });
        }

        document.getElementById('save-ai').addEventListener('click', async function () {
            var btn = this; btn.disabled = true;
            var payload = {
                agent_name: document.getElementById('s-agent-name').value.trim(),
                community_admin_name: document.getElementById('s-admin-name').value.trim(),
                agent_persona: document.getElementById('s-persona').value.trim(),
                base_prompt: document.getElementById('s-baseprompt').value.trim()
            };
            try {
                if (_aiLegacy) {
                    await API.patch('/admin/settings/ai', payload);
                } else {
                    payload.webapp_id = _aiWid;
                    await API.patch('/admin/settings/ai-coach?webapp_id=' + _aiWid, payload);
                }
                Toast.success('KI-Coach gespeichert!');
            } catch (e) { Toast.error(e.message || 'Fehler'); }
            btn.disabled = false;
        });
    }

    // ── Tab: E-Mail ───────────────────────────────────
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
    function renderPayment(tc) {
        if (typeof window.GLRenderPaymentTab !== 'function') {
            tc.innerHTML = '<div class="card"><div class="card-body" style="color:#ef4444">Payment-Modul nicht geladen.</div></div>';
            return;
        }
        window.GLRenderPaymentTab();
    }

    waitFor(function () {
        Router.add('/admin/settings', PageAdminSettingsLite, { auth: true, admin: true });
        console.log('[Settings-Lite] v3.2 - KI-Coach pro Community');
    });
})();
