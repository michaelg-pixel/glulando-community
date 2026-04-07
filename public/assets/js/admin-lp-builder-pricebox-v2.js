/**
 * glulando.de — Price Box V2 Patch v1.3
 * v1.3: Dark Mode Fix — dynamic color defaults, context-aware secondary text/borders
 * v1.2: Colors, highlight animation, layout hint, toggle-support
 */
(function() {
    var E = window.LPBuilderElements, S = window.LPBuilderSettings;
    if (!E || !S) return;

    // ─── Helper: detect dark background ──────────────────────────────────────
    function isDark(hex) {
        var h = (hex || '#fff').replace('#', '');
        if (h.length === 3) h = h[0]+h[0]+h[1]+h[1]+h[2]+h[2];
        if (h.length < 6) return false;
        var r = parseInt(h.substr(0,2),16), g = parseInt(h.substr(2,2),16), b = parseInt(h.substr(4,2),16);
        return (r*0.299 + g*0.587 + b*0.114) < 128;
    }

    // ─── Read current global styles from builder ──────────────────────────────
    function getGlobalStyles() {
        try {
            var d = window.LPBuilder && LPBuilder.getData && LPBuilder.getData();
            return (d && d.globalStyles) || {};
        } catch(e) { return {}; }
    }

    var _create = E.create;
    E.create = function(type) {
        if (type !== 'price_box') return _create(type);
        var gs = getGlobalStyles();
        var defBg  = gs.bgColor   || '#ffffff';
        var defTxt = gs.textColor || '#1f2937';
        return {
            id: 'e_' + Math.random().toString(36).substr(2, 6), type: 'price_box',
            content: {
                title: 'Premium', price: '47', original_price: '', currency: '\u20AC',
                period: '/Monat', badge: 'Empfohlen', label: '',
                button_text: 'Jetzt kaufen', button_url: '#',
                features: ['Feature 1', 'Feature 2', 'Feature 3'],
                guarantee: '30 Tage Geld-zurueck-Garantie', highlight: true,
                price_monthly: '47', price_yearly: '39',
                original_price_monthly: '', original_price_yearly: '',
                period_monthly: '/Monat', period_yearly: '/Monat',
                hl_animation: 'none'
            },
            styles: { bgColor: defBg, textColor: defTxt, priceColor: '', btnColor: '', btnTextColor: '#ffffff', badgeColor: '', borderColor: '' }
        };
    };

    function migrate(c, s) {
        var gs = getGlobalStyles();
        if (typeof c.highlight === 'undefined') c.highlight = !!c.badge;
        c.original_price = c.original_price || '';
        c.period = c.period || c.label || 'einmalig';
        c.guarantee = c.guarantee || '';
        c.button_url = c.button_url || '#';
        c.title = c.title || '';
        c.price_monthly = c.price_monthly || c.price || '0';
        c.price_yearly = c.price_yearly || c.price || '0';
        c.original_price_monthly = c.original_price_monthly || '';
        c.original_price_yearly = c.original_price_yearly || '';
        c.period_monthly = c.period_monthly || '/Monat';
        c.period_yearly = c.period_yearly || '/Monat';
        c.hl_animation = c.hl_animation || 'none';
        // Use global styles as fallback (not hardcoded white/dark)
        s.bgColor   = s.bgColor   || gs.bgColor   || '#ffffff';
        s.textColor = s.textColor || gs.textColor || '#1f2937';
        return c;
    }

    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

    var ANIMS = { none:'', pulse:'animation:pb-pulse 2s infinite', glow:'animation:pb-glow 2s infinite', float:'animation:pb-float 3s ease-in-out infinite', bounce:'animation:pb-bounce 2s infinite' };
    var ANIM_CSS = '<style>@keyframes pb-pulse{0%,100%{transform:scale(1)}50%{transform:scale(1.03)}}@keyframes pb-glow{0%,100%{box-shadow:0 0 8px rgba(139,92,246,.3)}50%{box-shadow:0 0 30px rgba(139,92,246,.6),0 0 60px rgba(139,92,246,.2)}}@keyframes pb-float{0%,100%{transform:translateY(0)}50%{transform:translateY(-8px)}}@keyframes pb-bounce{0%,100%{transform:translateY(0)}40%{transform:translateY(-10px)}60%{transform:translateY(-5px)}}</style>';

    var _render = E.render;
    E.render = function(el) {
        if (el.type !== 'price_box') return _render(el);
        var c = migrate(el.content || {}, el.styles || {}), s = el.styles || {}, hl = c.highlight;
        var bg = s.bgColor || '#fff', txt = s.textColor || '#1f2937';

        // Context-aware colors based on bg darkness
        var dark = isDark(bg);
        var featureBorder = dark ? 'rgba(255,255,255,.12)' : 'rgba(0,0,0,.06)';
        var txtSecondary  = dark ? 'rgba(255,255,255,.55)' : '#64748b';
        var txtMuted      = dark ? 'rgba(255,255,255,.4)'  : '#94a3b8';

        var priceCol = s.priceColor || (hl ? 'var(--primary,#8b5cf6)' : txt);
        var btnCol   = s.btnColor   || (hl ? 'var(--primary,#8b5cf6)' : (dark ? '#38bdf8' : '#1e293b'));
        var btnTxt   = s.btnTextColor || '#fff';
        var badgeCol = s.badgeColor || (hl ? 'var(--primary,#8b5cf6)' : (dark ? '#38bdf8' : '#1e293b'));
        var borderCol = s.borderColor || (hl ? 'var(--primary,#8b5cf6)' : (dark ? 'rgba(255,255,255,.15)' : '#e2e8f0'));
        var checkCol  = s.priceColor || (hl ? 'var(--primary,#8b5cf6)' : '#10b981');

        var anim   = (hl && c.hl_animation !== 'none') ? ANIMS[c.hl_animation] || '' : '';
        var shadow = hl ? '0 8px 40px rgba(139,92,246,.15)' : (dark ? '0 1px 8px rgba(0,0,0,.3)' : '0 1px 8px rgba(0,0,0,.06)');
        var scale  = hl ? 'transform:scale(1.04);z-index:2;' : '';

        var features = (c.features || []).map(function(f) {
            var t = typeof f === 'string' ? f : (f.text || '');
            return '<div style="display:flex;align-items:center;gap:8px;padding:8px 0;border-bottom:1px solid '+ featureBorder +';font-size:14px;color:' + txt + '">'
                + '<span style="width:20px;height:20px;border-radius:50%;background:' + checkCol + ';color:#fff;display:flex;align-items:center;justify-content:center;font-size:11px;flex-shrink:0">\u2713</span>'
                + '<span>' + esc(t) + '</span></div>';
        }).join('');

        var da = ' data-price-monthly="' + esc(c.price_monthly) + '" data-price-yearly="' + esc(c.price_yearly) + '"'
            + ' data-orig-monthly="' + esc(c.original_price_monthly) + '" data-orig-yearly="' + esc(c.original_price_yearly) + '"'
            + ' data-period-monthly="' + esc(c.period_monthly) + '" data-period-yearly="' + esc(c.period_yearly) + '"'
            + ' data-currency="' + esc(c.currency || '\u20AC') + '"';

        var html = ANIM_CSS + '<div class="pb-card"' + da + ' style="background:' + bg + ';border-radius:20px;overflow:hidden;box-shadow:' + shadow + ';border:2px solid ' + borderCol + ';position:relative;' + scale + anim + '">';

        if (c.badge) html += '<div style="background:' + badgeCol + ';color:#fff;text-align:center;padding:8px;font-size:12px;font-weight:700;letter-spacing:1px;text-transform:uppercase">' + esc(c.badge) + '</div>';

        html += '<div style="padding:28px 24px;text-align:center">';
        if (c.title) html += '<div style="font-size:18px;font-weight:700;color:' + txt + ';margin-bottom:12px">' + esc(c.title) + '</div>';

        if (c.original_price) html += '<div class="pb-orig" style="font-size:16px;color:' + txtMuted + ';text-decoration:line-through;margin-bottom:2px">' + esc(c.original_price) + esc(c.currency || '\u20AC') + '</div>';

        html += '<span class="pb-price" style="font-size:48px;font-weight:800;color:' + priceCol + ';line-height:1">'
            + esc(c.price || '0') + '<span style="font-size:20px;font-weight:600">' + esc(c.currency || '\u20AC') + '</span></span>';
        html += '<div class="pb-period" style="font-size:13px;color:' + txtSecondary + ';margin:4px 0 20px">' + esc(c.period || '') + '</div>';
        html += '<div style="text-align:left;margin-bottom:20px">' + features + '</div>';
        html += '<span style="display:block;background:' + btnCol + ';color:' + btnTxt + ';padding:14px 28px;border-radius:12px;font-weight:700;font-size:16px;text-align:center">' + esc(c.button_text || 'Kaufen') + '</span>';

        if (c.guarantee) html += '<div style="display:flex;align-items:center;justify-content:center;gap:6px;margin-top:12px;font-size:12px;color:' + txtMuted + '"><i class="fas fa-shield-alt" style="color:#10b981"></i> ' + esc(c.guarantee) + '</div>';

        html += '</div></div>';
        return html;
    };

    // ─── Settings ───
    var _show = S.showElement;
    S.showElement = function(el, si, ci, ei) {
        if (el.type !== 'price_box') return _show(el, si, ci, ei);
        var c = migrate(el.content || {}, el.styles || {}), s = el.styles || {};
        S._cur = { si: si, ci: ci, ei: ei, el: el };
        var panel = document.querySelector('#builder-settings .b-set-body');
        var hdr = document.querySelector('#builder-settings .b-set-header');
        if (hdr) hdr.innerHTML = '<i class="fas fa-tag"></i> Preis-Box <button onclick="document.getElementById(\'builder-settings\').classList.remove(\'open\')"><i class="fas fa-times"></i></button>';
        if (!panel) return;
        var h = '';

        // Highlight + animation
        h += cb('Hervorgehoben (skaliert + Akzent)', c.highlight, 'highlight');
        if (c.highlight) {
            h += '<div class="b-set-group"><label>Highlight-Animation</label><select onchange="PriceBoxV2.upd(\'hl_animation\',this.value)">'
                + [['none','Keine'],['pulse','Pulsieren'],['glow','Leuchten'],['float','Schweben'],['bounce','Bouncen']].map(function(o) {
                    return '<option value="' + o[0] + '"' + (c.hl_animation === o[0] ? ' selected' : '') + '>' + o[1] + '</option>';
                }).join('') + '</select></div>';
        }

        h += tf('Badge', c.badge || '', 'badge') + tf('Titel', c.title || '', 'title');

        // Colors
        h += '<div style="border:1px solid #e2e8f0;border-radius:10px;padding:10px;margin:8px 0"><div style="font-size:12px;font-weight:700;color:#64748b;margin-bottom:6px">\uD83C\uDFA8 Farben</div>';
        h += cf('Hintergrund', s.bgColor || '#ffffff', 'bgColor')
            + cf('Textfarbe', s.textColor || '#1f2937', 'textColor')
            + cf('Preisfarbe', s.priceColor || '', 'priceColor')
            + cf('Button-Farbe', s.btnColor || '', 'btnColor')
            + cf('Button-Text', s.btnTextColor || '#ffffff', 'btnTextColor')
            + cf('Badge-Farbe', s.badgeColor || '', 'badgeColor')
            + cf('Rahmenfarbe', s.borderColor || '', 'borderColor')
            + '</div>';

        // Price
        h += '<div class="b-set-group"><label>Preis</label><div style="display:flex;gap:4px">'
            + '<input type="text" value="' + esc(c.price || '') + '" placeholder="47" style="flex:1" onchange="PriceBoxV2.upd(\'price\',this.value)">'
            + '<input type="text" value="' + esc(c.currency || '\u20AC') + '" style="width:40px" onchange="PriceBoxV2.upd(\'currency\',this.value)"></div></div>';
        h += tf('Originalpreis', c.original_price || '', 'original_price');
        h += '<div class="b-set-group"><label>Zeitraum</label><select onchange="PriceBoxV2.upd(\'period\',this.value)">'
            + ['einmalig', '/Monat', '/Jahr', '/Woche', 'pro Quartal'].map(function(p) { return '<option value="' + p + '"' + (c.period === p ? ' selected' : '') + '>' + p + '</option>'; }).join('') + '</select></div>';

        // Toggle prices
        h += '<div style="border:1px solid #e2e8f0;border-radius:10px;padding:10px;margin:8px 0"><div style="font-size:12px;font-weight:700;color:#64748b;margin-bottom:6px">\u21C4 Toggle-Preise</div>'
            + '<div class="b-set-group"><label>Monatlich</label><div style="display:flex;gap:4px"><input type="text" value="' + esc(c.price_monthly || '') + '" placeholder="47" style="flex:1" onchange="PriceBoxV2.upd(\'price_monthly\',this.value)"><input type="text" value="' + esc(c.original_price_monthly || '') + '" placeholder="Orig." style="width:60px" onchange="PriceBoxV2.upd(\'original_price_monthly\',this.value)"></div></div>'
            + '<div class="b-set-group"><label>Jaehrlich</label><div style="display:flex;gap:4px"><input type="text" value="' + esc(c.price_yearly || '') + '" placeholder="39" style="flex:1" onchange="PriceBoxV2.upd(\'price_yearly\',this.value)"><input type="text" value="' + esc(c.original_price_yearly || '') + '" placeholder="Orig." style="width:60px" onchange="PriceBoxV2.upd(\'original_price_yearly\',this.value)"></div></div></div>';

        h += tf('Button-Text', c.button_text || '', 'button_text') + tf('Button-URL', c.button_url || '#', 'button_url');

        // Features
        var items = c.features || [];
        h += '<div class="b-set-group"><label>Features (' + items.length + ')</label>';
        items.forEach(function(f, i) {
            var t = typeof f === 'string' ? f : (f.text || '');
            h += '<div class="b-list-row"><input type="text" value="' + esc(t) + '" onchange="PriceBoxV2.updFeature(' + i + ',this.value)"><button onclick="PriceBoxV2.removeFeature(' + i + ')"><i class="fas fa-times"></i></button></div>';
        });
        h += '<button class="b-set-btn-sm" onclick="PriceBoxV2.addFeature()"><i class="fas fa-plus"></i> Feature</button></div>';
        h += tf('Garantie', c.guarantee || '', 'guarantee');

        h += '<div style="background:#f0f9ff;border-radius:8px;padding:10px;margin-top:8px;font-size:12px;color:#0369a1">'
            + '<i class="fas fa-info-circle"></i> Tipp: Nutze ein <strong>2- oder 3-Spalten Layout</strong> in der Section, um Preis-Boxen nebeneinander anzuzeigen.</div>';

        panel.innerHTML = h;
    };

    function tf(l, v, k) { return '<div class="b-set-group"><label>' + l + '</label><input type="text" value="' + esc(v) + '" onchange="PriceBoxV2.upd(\'' + k + '\',this.value)"></div>'; }
    function cb(l, v, k) { return '<div class="b-set-group"><label style="display:flex;align-items:center;gap:8px"><input type="checkbox" ' + (v ? 'checked' : '') + ' onchange="PriceBoxV2.upd(\'' + k + '\',this.checked)"> ' + l + '</label></div>'; }
    function cf(l, v, k) {
        var cv = (v || '#8b5cf6'); if (cv.length === 9 && cv[0] === '#') cv = cv.substring(0, 7);
        return '<div class="b-set-group"><label>' + l + '</label><div style="display:flex;gap:4px"><input type="color" value="' + cv + '" style="width:36px;height:30px;flex-shrink:0" onchange="PriceBoxV2.updStyle(\'' + k + '\',this.value)"><input type="text" value="' + esc(v || '') + '" style="flex:1" onchange="PriceBoxV2.updStyle(\'' + k + '\',this.value)"></div></div>';
    }

    function getEl() { var c = S._cur; if (!c) return null; var d = LPBuilder.getData(); return d.sections[c.si] && d.sections[c.si].columns[c.ci] && d.sections[c.si].columns[c.ci].elements[c.ei]; }
    function refresh() { var c = S._cur; if (c) S.showElement(c.el, c.si, c.ci, c.ei); LPBuilder.render(); }

    window.PriceBoxV2 = {
        upd: function(k, v) { var el = getEl(); if (el) { el.content[k] = v; refresh(); } },
        updStyle: function(k, v) { var el = getEl(); if (el) { el.styles = el.styles || {}; el.styles[k] = v; refresh(); } },
        updFeature: function(i, v) { var el = getEl(); if (el) { el.content.features[i] = v; LPBuilder.render(); } },
        addFeature: function() { var el = getEl(); if (el) { el.content.features = el.content.features || []; el.content.features.push('Neues Feature'); refresh(); } },
        removeFeature: function(i) { var el = getEl(); if (el) { el.content.features.splice(i, 1); refresh(); } }
    };
})();
