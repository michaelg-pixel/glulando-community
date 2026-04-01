/**
 * glulando.de — Page Builder VSL Player Element + Payment Provider v1.1
 * v1.1: Bugfix — cta_provider wird korrekt gespeichert, checkbox change-Event
 * v1.0: Initial
 */

(function() {
    // ═══════════════════════════════════════════════════
    // 1. VSL-Player Element im Page Builder registrieren
    // ═══════════════════════════════════════════════════
    var origCreate = window.LPBuilderElements?.create;
    var origRender = window.LPBuilderElements?.render;
    if (!origCreate || !origRender) return;

    window.LPBuilderElements.create = function(type) {
        if (type === 'vsl_player') {
            return {
                id: 'e_' + Math.random().toString(36).substr(2, 6),
                type: 'vsl_player',
                content: {
                    video_url: '',
                    cta_text: 'Jetzt sichern!',
                    cta_url: '',
                    cta_provider: 'custom',
                    cta_delay_seconds: 300,
                    countdown_enabled: false,
                    countdown_minutes: 15,
                    bg_color: '#000000',
                    text_color: '#FFFFFF'
                },
                styles: {}
            };
        }
        return origCreate(type);
    };

    window.LPBuilderElements.render = function(el) {
        if (el.type === 'vsl_player') return renderVslPlayer(el);
        return origRender(el);
    };

    function renderVslPlayer(el) {
        var c = el.content || {};
        var bg = c.bg_color || '#000';
        var fg = c.text_color || '#fff';
        var delay = c.cta_delay_seconds || 0;
        var provider = c.cta_provider || 'custom';
        var provLabel = provider === 'digistore24' ? 'Digistore24' : provider === 'stripe' ? 'Stripe' : 'Custom';

        return '<div style="background:' + esc(bg) + ';border-radius:12px;padding:20px;text-align:center;">'
            + '<div style="position:relative;padding-bottom:56.25%;background:#111;border-radius:8px;overflow:hidden;margin-bottom:16px;">'
            + (c.video_url
                ? '<div style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;color:#555;font-size:14px;">\u25b6 ' + esc(c.video_url).substring(0,40) + '...</div>'
                : '<div style="position:absolute;inset:0;display:flex;align-items:center;justify-content:center;color:#555;font-size:32px;">\u25b6</div>')
            + '</div>'
            + '<div style="opacity:.6;margin-bottom:8px;">'
            + '<span style="background:rgba(255,255,255,.1);color:' + esc(fg) + ';padding:3px 10px;border-radius:12px;font-size:11px;">\u23f0 CTA nach ' + delay + 's</span>'
            + '<span style="background:rgba(255,255,255,.1);color:' + esc(fg) + ';padding:3px 10px;border-radius:12px;font-size:11px;margin-left:4px;">\ud83d\udcb3 ' + provLabel + '</span>'
            + '</div>'
            + (c.cta_text ? '<div style="display:inline-block;background:' + esc(fg) + ';color:' + esc(bg) + ';padding:10px 28px;border-radius:8px;font-weight:700;font-size:14px;">' + esc(c.cta_text) + '</div>' : '')
            + (c.countdown_enabled ? '<div style="color:' + esc(fg) + ';opacity:.5;font-size:12px;margin-top:6px;">\u23f0 Countdown: ' + (c.countdown_minutes || 15) + ' Min</div>' : '')
            + '</div>';
    }

    // ═══════════════════════════════════════════════════
    // 2. Element zum "Hinzufuegen"-Modal registrieren
    // ═══════════════════════════════════════════════════
    var origAddModal = window.LPBuilderSidebar?.showAddElementModal;
    if (origAddModal) {
        window.LPBuilderSidebar.showAddElementModal = function(secIdx, colIdx) {
            origAddModal.call(this, secIdx, colIdx);
            setTimeout(function() {
                var grid = document.querySelector('.el-type-grid, .lp-el-grid');
                if (!grid || grid.querySelector('[data-type="vsl_player"]')) return;
                var btn = document.createElement('button');
                btn.className = 'el-type-btn';
                btn.dataset.type = 'vsl_player';
                btn.innerHTML = '<span style="font-size:24px;">\ud83c\udfac</span><span style="font-size:12px;">VSL Player</span>';
                btn.style.cssText = 'display:flex;flex-direction:column;align-items:center;gap:4px;padding:12px 8px;background:linear-gradient(135deg,#7c3aed,#4f46e5);color:#fff;border:none;border-radius:10px;cursor:pointer;';
                grid.appendChild(btn);
            }, 100);
        };
    }

    // ═══════════════════════════════════════════════════
    // 3. Settings Panel fuer vsl_player
    // ═══════════════════════════════════════════════════
    var origSettings = window.LPBuilderSettings?.renderSettings;
    if (origSettings) {
        window.LPBuilderSettings.renderSettings = function(el, secIdx, colIdx, elIdx) {
            if (el.type === 'vsl_player') return renderVslSettings(el, secIdx, colIdx, elIdx);
            return origSettings.call(this, el, secIdx, colIdx, elIdx);
        };
    }

    function renderVslSettings(el, si, ci, ei) {
        var c = el.content || {};
        var panel = document.getElementById('lp-settings-content') || document.querySelector('.lp-settings-body');
        if (!panel) return;

        panel.innerHTML =
            '<h3 style="margin:0 0 16px;">\ud83c\udfac VSL Player</h3>'
            + '<div class="form-group"><label class="form-label">\ud83c\udfac Video-URL</label>'
            + '<input class="form-input" id="vs-video" value="' + esc(c.video_url || '') + '" placeholder="Bunny.net, YouTube, MP4..."></div>'
            + '<hr style="border:none;border-top:1px solid var(--border);margin:16px 0;">'
            + '<h4>\ud83c\udfaf Call-to-Action</h4>'
            + '<div class="form-group"><label class="form-label">Button-Text</label>'
            + '<input class="form-input" id="vs-cta-text" value="' + esc(c.cta_text || '') + '"></div>'
            + '<div class="form-group"><label class="form-label">\ud83d\udcb3 Zahlungsanbieter</label>'
            + '<select class="form-select" id="vs-provider">'
            + '<option value="custom"' + (c.cta_provider === 'custom' ? ' selected' : '') + '>Eigener Link</option>'
            + '<option value="digistore24"' + (c.cta_provider === 'digistore24' ? ' selected' : '') + '>Digistore24</option>'
            + '<option value="stripe"' + (c.cta_provider === 'stripe' ? ' selected' : '') + '>Stripe</option>'
            + '</select></div>'
            + '<div class="form-group"><label class="form-label" id="vs-url-label">CTA-Link</label>'
            + '<input class="form-input" id="vs-cta-url" value="' + esc(c.cta_url || '') + '" placeholder="https://...">'
            + '<div class="form-hint" id="vs-url-hint"></div></div>'
            + '<div class="form-group"><label class="form-label">\u23f0 CTA erscheint nach (Sekunden)</label>'
            + '<input class="form-input" type="number" id="vs-delay" value="' + (c.cta_delay_seconds || 300) + '" min="0">'
            + '<div class="form-hint">0 = sofort. 300 = nach 5 Min.</div></div>'
            + '<hr style="border:none;border-top:1px solid var(--border);margin:16px 0;">'
            + '<h4>\u23f1\ufe0f Countdown</h4>'
            + '<label style="display:flex;align-items:center;gap:8px;cursor:pointer;margin-bottom:8px;">'
            + '<input type="checkbox" id="vs-cd"' + (c.countdown_enabled ? ' checked' : '') + '> Countdown aktivieren</label>'
            + '<div class="form-group"><label class="form-label">Minuten</label>'
            + '<input class="form-input" type="number" id="vs-cd-min" value="' + (c.countdown_minutes || 15) + '" min="1"></div>'
            + '<hr style="border:none;border-top:1px solid var(--border);margin:16px 0;">'
            + '<h4>\ud83c\udfa8 Design</h4>'
            + '<div style="display:flex;gap:12px;">'
            + '<div class="form-group" style="flex:1;"><label class="form-label">Hintergrund</label>'
            + '<input type="color" id="vs-bg" value="' + (c.bg_color || '#000000') + '" style="width:100%;height:36px;border:none;cursor:pointer;"></div>'
            + '<div class="form-group" style="flex:1;"><label class="form-label">Textfarbe</label>'
            + '<input type="color" id="vs-fg" value="' + (c.text_color || '#FFFFFF') + '" style="width:100%;height:36px;border:none;cursor:pointer;"></div></div>';

        updateProviderHint();

        // Bind: input fuer Text/Number, change fuer Checkbox+Select
        function bindInput(id, field) {
            var inp = document.getElementById(id);
            if (!inp) return;
            var evt = (inp.type === 'checkbox' || inp.tagName === 'SELECT') ? 'change' : 'input';
            inp.addEventListener(evt, function() {
                var val = inp.type === 'checkbox' ? inp.checked : inp.type === 'number' ? (parseInt(inp.value) || 0) : inp.value;
                if (window.LPBuilder?.updateElement) LPBuilder.updateElement(si, ci, ei, { content: { [field]: val } });
            });
        }
        bindInput('vs-video', 'video_url');
        bindInput('vs-cta-text', 'cta_text');
        bindInput('vs-cta-url', 'cta_url');
        bindInput('vs-provider', 'cta_provider');
        bindInput('vs-delay', 'cta_delay_seconds');
        bindInput('vs-cd', 'countdown_enabled');
        bindInput('vs-cd-min', 'countdown_minutes');
        bindInput('vs-bg', 'bg_color');
        bindInput('vs-fg', 'text_color');

        document.getElementById('vs-provider')?.addEventListener('change', updateProviderHint);
    }

    function updateProviderHint() {
        var prov = document.getElementById('vs-provider')?.value;
        var label = document.getElementById('vs-url-label');
        var hint = document.getElementById('vs-url-hint');
        var input = document.getElementById('vs-cta-url');
        if (!label || !hint) return;
        if (prov === 'digistore24') {
            label.textContent = 'Digistore24 Produkt-URL';
            hint.textContent = 'Format: https://www.digistore24.com/product/DEIN_PRODUKT_ID';
            if (input) input.placeholder = 'https://www.digistore24.com/product/123456';
        } else if (prov === 'stripe') {
            label.textContent = 'Stripe Payment Link';
            hint.textContent = 'Format: https://buy.stripe.com/DEIN_LINK';
            if (input) input.placeholder = 'https://buy.stripe.com/abc123';
        } else {
            label.textContent = 'CTA-Link';
            hint.textContent = '';
            if (input) input.placeholder = 'https://...';
        }
    }

    // ═══════════════════════════════════════════════════
    // 4. Patch: cta_provider im VSL-Editor mitspeichern
    //    Intercepte fetch fuer /admin/vsls Calls
    // ═══════════════════════════════════════════════════
    var origOpenVslEditor = window.openVslEditor;
    if (origOpenVslEditor) {
        window.openVslEditor = function(vslId, data, onSave) {
            origOpenVslEditor(vslId, data, onSave);

            // Provider-Dropdown injizieren
            setTimeout(function() {
                var ctaUrl = document.getElementById('ve-cta-url');
                if (!ctaUrl || document.getElementById('ve-provider')) return;
                var d = data || {};
                var wrap = document.createElement('div');
                wrap.className = 'form-group';
                wrap.style.marginBottom = '12px';
                wrap.innerHTML = '<label class="form-label">\ud83d\udcb3 Zahlungsanbieter</label>'
                    + '<select class="form-select" id="ve-provider">'
                    + '<option value="custom"' + ((d.cta_provider || 'custom') === 'custom' ? ' selected' : '') + '>Eigener Link</option>'
                    + '<option value="digistore24"' + (d.cta_provider === 'digistore24' ? ' selected' : '') + '>Digistore24</option>'
                    + '<option value="stripe"' + (d.cta_provider === 'stripe' ? ' selected' : '') + '>Stripe</option>'
                    + '</select>'
                    + '<div class="form-hint" id="ve-prov-hint" style="margin-top:4px;"></div>';
                ctaUrl.closest('.form-group')?.before(wrap);

                var updateHint = function() {
                    var v = document.getElementById('ve-provider')?.value;
                    var h = document.getElementById('ve-prov-hint');
                    if (!h) return;
                    if (v === 'digistore24') h.textContent = 'Produkt-URL: digistore24.com/product/ID';
                    else if (v === 'stripe') h.textContent = 'Payment-Link: buy.stripe.com/LINK';
                    else h.textContent = '';
                };
                updateHint();
                document.getElementById('ve-provider')?.addEventListener('change', updateHint);
            }, 200);

            // Fetch-Intercept: cta_provider in /admin/vsls Requests injizieren
            setTimeout(function() {
                if (window._vslFetchPatched) return;
                window._vslFetchPatched = true;
                var origFetch = window.fetch;
                window.fetch = function(url, opts) {
                    // Nur VSL-API-Calls abfangen (POST/PATCH)
                    if (typeof url === 'string' && url.includes('/admin/vsls') && opts?.body) {
                        var provEl = document.getElementById('ve-provider');
                        if (provEl) {
                            try {
                                var body = JSON.parse(opts.body);
                                body.cta_provider = provEl.value || 'custom';
                                opts = Object.assign({}, opts, { body: JSON.stringify(body) });
                            } catch (e) {}
                        }
                    }
                    return origFetch.call(this, url, opts);
                };
                // Restore nach Modal-Close
                var checkRestore = setInterval(function() {
                    if (!document.getElementById('ve-provider')) {
                        window.fetch = origFetch;
                        window._vslFetchPatched = false;
                        clearInterval(checkRestore);
                    }
                }, 500);
            }, 300);
        };
    }

    // ═══════════════════════════════════════════════════
    // 5. Live-Page: Zeitgesteuerter CTA
    // ═══════════════════════════════════════════════════
    document.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('[data-vsl-cta-delay]').forEach(function(el) {
            var delay = parseInt(el.dataset.vslCtaDelay) || 0;
            var ctaEl = el.querySelector('.vsl-cta-live');
            if (!ctaEl) return;
            ctaEl.style.cssText = 'opacity:0;transform:translateY(12px);transition:opacity .6s ease,transform .6s ease;pointer-events:none;';
            setTimeout(function() {
                ctaEl.style.opacity = '1';
                ctaEl.style.transform = 'translateY(0)';
                ctaEl.style.pointerEvents = 'auto';
            }, delay * 1000);
        });
    });

    function esc(s) { if (!s) return ''; var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }
})();
