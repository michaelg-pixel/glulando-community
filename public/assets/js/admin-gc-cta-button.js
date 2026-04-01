/**
 * admin-gc-cta-button.js v1.1
 * v1.1: FIX loadCtaData uses cached rooms (no missing GET endpoint),
 *       FIX fetch monkey-patch always restores, remove dead code
 * v1.0: CTA-Button Konfiguration im Group-Coaching Formular.
 * Laden NACH admin-group-coaching.js + admin-group-coaching-v2.js
 */
(function() {

    // ★ Cache: Room-Daten aus List-Response abfangen
    var _roomCache = {};
    var _realFetch = window.fetch;
    window.fetch = async function(...args) {
        var response = await _realFetch.apply(this, args);
        try {
            var url = typeof args[0] === 'string' ? args[0] : args[0]?.url || '';
            // Admin-List-Response cachen fuer CTA-Daten
            if (url.includes('/admin/group-coaching') && !url.includes('/status')
                && !url.includes('/participants') && !url.includes('/hand-raises')
                && !url.includes('/pre-questions') && !url.includes('/credit-preview')
                && (!args[1] || args[1].method === 'GET' || !args[1].method)) {
                var clone = response.clone();
                var data = await clone.json();
                var rooms = data?.data?.rooms || data?.rooms || [];
                rooms.forEach(function(r) { if (r.id) _roomCache[r.id] = r; });
            }
        } catch(e) { /* silent */ }
        return response;
    };

    // ★ Hook: showCreateForm / showEditForm erweitern
    var _origCreate = window.showCreateForm;
    var _origEdit   = window.showEditForm;

    window.showCreateForm = function() {
        _origCreate();
        setTimeout(function() { injectCtaSection(null); }, 80);
    };

    window.showEditForm = function(roomId) {
        _origEdit(roomId);
        setTimeout(function() { injectCtaSection(roomId); }, 80);
    };

    function injectCtaSection(roomId) {
        var body = document.querySelector('.modal-body');
        if (!body || body.querySelector('#gc-cta-section')) return;

        var hrs = body.querySelectorAll('hr');
        var insertBefore = hrs.length >= 3 ? hrs[hrs.length - 1] : null;

        var section = document.createElement('div');
        section.id = 'gc-cta-section';
        section.innerHTML = buildCtaHtml();

        if (insertBefore) {
            insertBefore.parentNode.insertBefore(section, insertBefore);
        } else {
            body.appendChild(section);
        }

        var toggle = document.getElementById('gc-cta-enabled');
        var opts   = document.getElementById('gc-cta-options');
        if (toggle && opts) {
            toggle.addEventListener('change', function() {
                opts.style.display = toggle.checked ? 'block' : 'none';
            });
        }

        setupCtaPreview();

        // FIX v1.1: Daten aus Cache lesen statt API-Call
        if (roomId && _roomCache[roomId]) {
            populateCtaFields(_roomCache[roomId]);
        }
    }

    function populateCtaFields(room) {
        if (!room) return;
        if (parseInt(room.cta_enabled)) {
            document.getElementById('gc-cta-enabled').checked = true;
            document.getElementById('gc-cta-options').style.display = 'block';
        }
        if (room.cta_text)  document.getElementById('gc-cta-text').value  = room.cta_text;
        if (room.cta_url)   document.getElementById('gc-cta-url').value   = room.cta_url;
        if (room.cta_delay_minutes != null) document.getElementById('gc-cta-delay').value = room.cta_delay_minutes;
        if (room.cta_duration_minutes != null) document.getElementById('gc-cta-duration').value = room.cta_duration_minutes;
        if (room.cta_style) document.getElementById('gc-cta-style').value = room.cta_style;
        if (room.cta_bg_color) document.getElementById('gc-cta-color').value = room.cta_bg_color;
        updatePreview();
    }

    function buildCtaHtml() {
        return '<hr style="margin:16px 0;border-color:var(--border,#E5E7EB)">'
            + '<h3 style="margin-bottom:4px">\ud83d\udea8 CTA-Button (Checkout)</h3>'
            + '<p class="text-sm text-muted mb-3">Zeigt einen Kauf-Button nach einer bestimmten Zeit in der Session.</p>'
            + '<div class="form-group"><label><input type="checkbox" id="gc-cta-enabled"> CTA-Button aktivieren</label></div>'
            + '<div id="gc-cta-options" style="display:none">'
            + '<div class="flex gap-3">'
            + '<div class="form-group" style="flex:1"><label>Button-Text</label>'
            + '<input class="form-input" type="text" id="gc-cta-text" value="Jetzt buchen \u2192" placeholder="z.B. Jetzt buchen"></div>'
            + '<div class="form-group" style="flex:1"><label>Checkout-URL *</label>'
            + '<input class="form-input" type="url" id="gc-cta-url" placeholder="https://..."></div></div>'
            + '<div class="flex gap-3">'
            + '<div class="form-group" style="flex:1"><label>Einblenden nach (Min.)</label>'
            + '<input class="form-input" type="number" id="gc-cta-delay" value="10" min="0" max="180">'
            + '<span class="text-sm text-muted">0 = sofort sichtbar</span></div>'
            + '<div class="form-group" style="flex:1"><label>Sichtbar f\u00fcr (Min.)</label>'
            + '<input class="form-input" type="number" id="gc-cta-duration" value="0" min="0" max="180">'
            + '<span class="text-sm text-muted">0 = bis Session-Ende</span></div></div>'
            + '<div class="flex gap-3">'
            + '<div class="form-group" style="flex:1"><label>Darstellung</label>'
            + '<select class="form-input" id="gc-cta-style">'
            + '<option value="sticky_bottom">Sticky am unteren Rand</option>'
            + '<option value="overlay">\u00dcberlagerndes Banner</option>'
            + '<option value="inline">Inline im Chat</option></select></div>'
            + '<div class="form-group" style="flex:1"><label>Button-Farbe</label>'
            + '<div style="display:flex;gap:6px;align-items:center">'
            + '<input type="color" id="gc-cta-color" value="#EF4444" style="width:40px;height:34px;padding:2px;border:1px solid var(--border);border-radius:6px;cursor:pointer">'
            + '<div id="gc-cta-color-presets" style="display:flex;gap:4px"></div>'
            + '</div></div></div>'
            + '<div class="form-group"><label>Vorschau</label>'
            + '<div id="gc-cta-preview" style="background:var(--bg-secondary,#F9FAFB);border-radius:12px;padding:16px;text-align:center"></div></div>'
            + '</div>';
    }

    function setupCtaPreview() {
        var presets = document.getElementById('gc-cta-color-presets');
        if (presets) {
            ['#EF4444','#10B981','#6366F1','#F59E0B','#EC4899'].forEach(function(c) {
                var dot = document.createElement('span');
                dot.style.cssText = 'width:24px;height:24px;border-radius:50%;cursor:pointer;display:inline-block;background:' + c;
                dot.onclick = function() {
                    document.getElementById('gc-cta-color').value = c;
                    updatePreview();
                };
                presets.appendChild(dot);
            });
        }
        ['gc-cta-text','gc-cta-url','gc-cta-delay','gc-cta-color','gc-cta-style'].forEach(function(id) {
            var el = document.getElementById(id);
            if (el) el.addEventListener('input', updatePreview);
        });
        updatePreview();
    }

    function updatePreview() {
        var prev = document.getElementById('gc-cta-preview');
        if (!prev) return;
        var text  = (document.getElementById('gc-cta-text').value || 'Jetzt buchen').trim();
        var color = document.getElementById('gc-cta-color').value || '#EF4444';
        var delay = document.getElementById('gc-cta-delay').value || '10';
        var style = document.getElementById('gc-cta-style').value;
        var txtCol = luminance(color) > 0.4 ? '#111' : '#FFF';
        var info = style === 'sticky_bottom' ? 'Sticky unten' : style === 'overlay' ? '\u00dcberlagernd' : 'Im Chat';
        prev.innerHTML = '<div style="font-size:12px;color:var(--text-muted);margin-bottom:8px">'
            + '\u23f1 Erscheint nach ' + delay + ' Min. \u00b7 ' + info + '</div>'
            + '<button style="background:' + color + ';color:' + txtCol
            + ';border:none;border-radius:10px;padding:12px 28px;font-size:15px;font-weight:700'
            + ';cursor:pointer;box-shadow:0 4px 14px ' + color + '66;transition:transform .15s"'
            + ' onmouseover="this.style.transform=\'scale(1.04)\'"'
            + ' onmouseout="this.style.transform=\'scale(1)\'">' + escH(text) + '</button>';
    }

    function luminance(hex) {
        var r = parseInt(hex.slice(1,3),16)/255;
        var g = parseInt(hex.slice(3,5),16)/255;
        var b = parseInt(hex.slice(5,7),16)/255;
        r = r <= 0.03928 ? r/12.92 : Math.pow((r+0.055)/1.055,2.4);
        g = g <= 0.03928 ? g/12.92 : Math.pow((g+0.055)/1.055,2.4);
        b = b <= 0.03928 ? b/12.92 : Math.pow((b+0.055)/1.055,2.4);
        return 0.2126*r + 0.7152*g + 0.0722*b;
    }

    // ★ saveRoom erweitern: CTA-Daten mitsenden
    // FIX v1.1: Kein fetch monkey-patch mehr, stattdessen direkt Daten injizieren
    var _origSave = window.saveRoom;
    window.saveRoom = async function(existingId) {
        var ctaEnabled = document.getElementById('gc-cta-enabled');
        if (!ctaEnabled) return _origSave(existingId);

        // Daten direkt ins API-Objekt injizieren via API.patch/post Interceptor
        var _apiPatch = typeof API !== 'undefined' ? API.patch : null;
        var _apiPost  = typeof API !== 'undefined' ? API.post : null;

        function injectCta(origFn) {
            return function(url, data) {
                if (url && url.includes('/admin/group-coaching') && data && typeof data === 'object') {
                    data.cta_enabled          = ctaEnabled.checked ? 1 : 0;
                    data.cta_text             = (document.getElementById('gc-cta-text')?.value || '').trim();
                    data.cta_url              = (document.getElementById('gc-cta-url')?.value || '').trim();
                    data.cta_delay_minutes    = parseInt(document.getElementById('gc-cta-delay')?.value) || 0;
                    data.cta_duration_minutes = parseInt(document.getElementById('gc-cta-duration')?.value) || 0;
                    data.cta_style            = document.getElementById('gc-cta-style')?.value || 'sticky_bottom';
                    data.cta_bg_color         = document.getElementById('gc-cta-color')?.value || '#EF4444';
                }
                // Immer sofort restore
                if (_apiPatch) API.patch = _apiPatch;
                if (_apiPost) API.post = _apiPost;
                return origFn.call(API, url, data);
            };
        }

        if (_apiPatch) API.patch = injectCta(_apiPatch);
        if (_apiPost)  API.post  = injectCta(_apiPost);

        return _origSave(existingId);
    };

    function escH(s) { return s ? s.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;') : ''; }

})();
