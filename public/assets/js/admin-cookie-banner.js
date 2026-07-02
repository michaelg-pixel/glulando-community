/**
 * glulando — Admin Cookie-Banner UI v1.0 (02.07.2026)
 *
 * Haengt eine "Cookie-Banner"-Karte in die bestehende /admin/legal-Seite
 * (nach #legal-cards) und oeffnet einen Editor mit zwei Modi:
 *   - builtin: Glulando-Banner (Text + Position waehlbar)
 *   - custom:  eigener HTML/Script-Code (z.B. PrivacyBee)
 * Kein Eingriff in admin-legal-wizard.js — rein additiv per DOM.
 * Nutzt vorhandene Helper: API, Toast, createModal, H.esc.
 */
(function () {
    'use strict';

    var POSITIONS = [
        { id: 'bottom',       label: 'Unten (Leiste)' },
        { id: 'bottom-left',  label: 'Unten links (Box)' },
        { id: 'bottom-right', label: 'Unten rechts (Box)' },
        { id: 'popup',        label: 'Pop-up (mittig)' }
    ];

    function esc(s) {
        if (typeof H !== 'undefined' && H.esc) return H.esc(s);
        var d = document.createElement('span'); d.textContent = s == null ? '' : String(s); return d.innerHTML;
    }

    function renderCard(cfg) {
        if (document.getElementById('cookie-banner-card')) return;
        var cards = document.getElementById('legal-cards');
        if (!cards) return;

        var active = cfg && cfg.mode && cfg.mode !== 'off';
        var badge = active
            ? '<span class="badge badge-success">✅ Aktiv (' + esc(cfg.mode === 'custom' ? 'Eigener Code' : 'Glulando') + ')</span>'
            : '<span class="badge badge-neutral">Inaktiv</span>';

        var card = document.createElement('div');
        card.className = 'card';
        card.id = 'cookie-banner-card';
        card.style.cssText = 'border-left:3px solid ' + (active ? 'var(--success)' : 'var(--border)') + ';';
        card.innerHTML =
            '<div class="card-body">' +
                '<div class="flex items-center gap-3 mb-3">' +
                    '<span style="font-size:28px;">🍪</span>' +
                    '<div><div class="font-semibold">Cookie-Banner</div>' +
                    '<div class="text-sm text-muted">Eigener Code oder Glulando-Banner</div></div>' +
                '</div>' +
                '<div class="flex gap-2 flex-wrap mb-3">' + badge + '</div>' +
                '<div class="flex gap-2">' +
                    '<button class="btn btn-secondary btn-sm flex-1" id="cookie-banner-edit">⚙️ Einrichten</button>' +
                '</div>' +
            '</div>';
        cards.appendChild(card);

        document.getElementById('cookie-banner-edit').addEventListener('click', function () { openEditor(cfg); });
    }

    function openEditor(cfg) {
        cfg = cfg || {};
        var mode = cfg.mode || 'off';
        var position = cfg.position || 'bottom';

        var modal = createModal('🍪 Cookie-Banner', '640px',
            '<div class="form-group"><label class="form-label">Modus</label>' +
                '<select class="form-input" id="cb-mode">' +
                    '<option value="off">Deaktiviert</option>' +
                    '<option value="builtin">Glulando-Banner (einfach)</option>' +
                    '<option value="custom">Eigener Code (z.B. PrivacyBee)</option>' +
                '</select></div>' +

            '<div id="cb-builtin">' +
                '<div class="form-group"><label class="form-label">Position</label>' +
                    '<select class="form-input" id="cb-position">' +
                        POSITIONS.map(function (p) { return '<option value="' + p.id + '">' + p.label + '</option>'; }).join('') +
                    '</select></div>' +
                '<div class="form-group"><label class="form-label">Banner-Text</label>' +
                    '<textarea class="form-input" id="cb-text" rows="3">' + esc(cfg.text || '') + '</textarea></div>' +
                '<div class="form-group"><label class="form-label">Button-Text</label>' +
                    '<input class="form-input" id="cb-accept" value="' + esc(cfg.accept_text || 'Akzeptieren') + '"></div>' +
            '</div>' +

            '<div id="cb-custom">' +
                '<div class="form-group"><label class="form-label">Eigener HTML-/Script-Code</label>' +
                    '<textarea class="form-input" id="cb-html" rows="8" style="font-family:monospace;font-size:12px;" ' +
                    'placeholder="&lt;script&gt;...&lt;/script&gt; oder Embed-Code deines Cookie-Tools">' + esc(cfg.custom_html || '') + '</textarea></div>' +
                '<div class="text-xs text-muted" style="margin-top:-6px;margin-bottom:10px">' +
                    'Fuege hier den Einbettungs-Code deines Cookie-Tools ein (z.B. PrivacyBee, Cookiebot, Usercentrics). ' +
                    'Der Code wird in deiner Community geladen.</div>' +
            '</div>' +

            '<div class="flex gap-2 mt-4">' +
                '<button class="btn btn-primary flex-1" id="cb-save">💾 Speichern</button>' +
            '</div>'
        );

        var sel = document.getElementById('cb-mode');
        sel.value = mode;
        document.getElementById('cb-position').value = position;

        function syncMode() {
            var m = sel.value;
            document.getElementById('cb-builtin').style.display = (m === 'builtin') ? '' : 'none';
            document.getElementById('cb-custom').style.display = (m === 'custom') ? '' : 'none';
        }
        sel.addEventListener('change', syncMode);
        syncMode();

        document.getElementById('cb-save').addEventListener('click', async function () {
            var payload = {
                mode: sel.value,
                position: document.getElementById('cb-position').value,
                text: document.getElementById('cb-text').value,
                accept_text: document.getElementById('cb-accept').value,
                custom_html: document.getElementById('cb-html').value
            };
            var res = await API.post('/admin/legal/cookie-banner', payload).catch(function () { return null; });
            if (res) {
                Toast.success('Cookie-Banner gespeichert!');
                modal.close();
                Router.navigate('/admin/legal');
            } else {
                Toast.error('Speichern fehlgeschlagen');
            }
        });
    }

    // Auf /admin/legal warten und Karte anfuegen
    function tryRender() {
        if (location.pathname !== '/admin/legal') return;
        if (document.getElementById('cookie-banner-card')) return;
        if (!document.getElementById('legal-cards')) return;
        API.get('/admin/legal/cookie-banner')
            .then(function (r) { renderCard((r && r.config) || {}); })
            .catch(function () { renderCard({}); });
    }

    var iv = setInterval(tryRender, 600);
    if (window.Router && Router.afterEach) {
        Router.afterEach(function () { setTimeout(tryRender, 300); });
    }
    setTimeout(tryRender, 800);
})();
