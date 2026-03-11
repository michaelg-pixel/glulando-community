/**
 * glulando.de — Price Box V2 Patch v1.1
 * Professional pricing card with badge, original price, guarantee, highlight, period
 * Toggle-Support: price_monthly/price_yearly + data-attributes for pricing_toggle
 */
(function() {
    var E = window.LPBuilderElements, S = window.LPBuilderSettings;
    if (!E || !S) return;

    var _create = E.create;
    E.create = function(type) {
        if (type !== 'price_box') return _create(type);
        return {
            id: 'e_' + Math.random().toString(36).substr(2, 6), type: 'price_box',
            content: {
                title: 'Premium', price: '47', original_price: '', currency: '€',
                period: '/Monat', label: '', badge: 'Empfohlen',
                button_text: 'Jetzt kaufen', button_url: '#',
                features: ['Feature 1', 'Feature 2', 'Feature 3'],
                guarantee: '30 Tage Geld-zurueck-Garantie', highlight: true,
                price_monthly: '47', price_yearly: '39',
                original_price_monthly: '', original_price_yearly: '',
                period_monthly: '/Monat', period_yearly: '/Monat'
            }, styles: {}
        };
    };

    function migrate(c) {
        if (typeof c.highlight === 'undefined') c.highlight = !!c.badge;
        if (!c.original_price) c.original_price = '';
        if (!c.period) c.period = c.label || 'einmalig';
        if (!c.guarantee) c.guarantee = '';
        if (!c.button_url) c.button_url = '#';
        if (!c.title) c.title = '';
        if (!c.price_monthly) c.price_monthly = c.price || '0';
        if (!c.price_yearly) c.price_yearly = c.price || '0';
        if (!c.original_price_monthly) c.original_price_monthly = '';
        if (!c.original_price_yearly) c.original_price_yearly = '';
        if (!c.period_monthly) c.period_monthly = '/Monat';
        if (!c.period_yearly) c.period_yearly = '/Monat';
        return c;
    }

    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

    var _render = E.render;
    E.render = function(el) {
        if (el.type !== 'price_box') return _render(el);
        var c = migrate(el.content || {}), hl = c.highlight;
        var accent = hl ? 'var(--primary,#8b5cf6)' : '#e2e8f0';
        var features = (c.features || []).map(function(f) {
            var txt = typeof f === 'string' ? f : (f.text || '');
            return '<div style="display:flex;align-items:center;gap:8px;padding:8px 0;border-bottom:1px solid #f1f5f9;font-size:14px">'
                + '<span style="width:20px;height:20px;border-radius:50%;background:' + (hl ? 'var(--primary,#8b5cf6)' : '#10b981') + ';color:#fff;display:flex;align-items:center;justify-content:center;font-size:11px;flex-shrink:0">\u2713</span>'
                + '<span>' + esc(txt) + '</span></div>';
        }).join('');

        // data-attributes for toggle
        var dataAttr = ' data-price-monthly="' + esc(c.price_monthly) + '"'
            + ' data-price-yearly="' + esc(c.price_yearly) + '"'
            + ' data-orig-monthly="' + esc(c.original_price_monthly) + '"'
            + ' data-orig-yearly="' + esc(c.original_price_yearly) + '"'
            + ' data-period-monthly="' + esc(c.period_monthly) + '"'
            + ' data-period-yearly="' + esc(c.period_yearly) + '"';

        var html = '<div class="pb-card" ' + dataAttr + ' style="background:#fff;border-radius:20px;overflow:hidden;'
            + 'box-shadow:' + (hl ? '0 8px 40px rgba(139,92,246,.15)' : '0 1px 8px rgba(0,0,0,.06)') + ';'
            + 'border:2px solid ' + accent + ';position:relative">';

        if (c.badge) {
            html += '<div style="background:' + (hl ? 'var(--primary,#8b5cf6)' : '#1e293b') + ';color:#fff;text-align:center;padding:8px;font-size:12px;font-weight:700;letter-spacing:1px;text-transform:uppercase">'
                + esc(c.badge) + '</div>';
        }

        html += '<div style="padding:28px 24px;text-align:center">';
        if (c.title) html += '<div style="font-size:18px;font-weight:700;color:#1f2937;margin-bottom:12px">' + esc(c.title) + '</div>';

        html += '<div style="margin-bottom:4px">';
        if (c.original_price) {
            html += '<div class="pb-orig" style="font-size:16px;color:#94a3b8;text-decoration:line-through;margin-bottom:2px">' + esc(c.original_price) + esc(c.currency || '\u20AC') + '</div>';
        }
        html += '<span class="pb-price" style="font-size:48px;font-weight:800;color:' + (hl ? 'var(--primary,#8b5cf6)' : '#1f2937') + ';line-height:1">'
            + esc(c.price || '0') + '<span style="font-size:20px;font-weight:600">' + esc(c.currency || '\u20AC') + '</span></span></div>';

        html += '<div class="pb-period" style="font-size:13px;color:#64748b;margin-bottom:20px">' + esc(c.period || '') + '</div>';
        html += '<div style="text-align:left;margin-bottom:20px">' + features + '</div>';
        html += '<span style="display:block;background:' + (hl ? 'var(--primary,#8b5cf6)' : '#1e293b') + ';color:#fff;padding:14px 28px;border-radius:12px;font-weight:700;font-size:16px;text-align:center">'
            + esc(c.button_text || 'Kaufen') + '</span>';

        if (c.guarantee) {
            html += '<div style="display:flex;align-items:center;justify-content:center;gap:6px;margin-top:12px;font-size:12px;color:#94a3b8">'
                + '<i class="fas fa-shield-alt" style="color:#10b981"></i> ' + esc(c.guarantee) + '</div>';
        }

        html += '</div></div>';
        return html;
    };

    var _show = S.showElement;
    S.showElement = function(el, si, ci, ei) {
        if (el.type !== 'price_box') return _show(el, si, ci, ei);
        var c = migrate(el.content || {});
        S._cur = { si: si, ci: ci, ei: ei, el: el };
        var panel = document.querySelector('#builder-settings .b-set-body');
        var h = document.querySelector('#builder-settings .b-set-header');
        if (h) h.innerHTML = '<i class="fas fa-tag"></i> Preis-Box <button onclick="document.getElementById(\'builder-settings\').classList.remove(\'open\')"><i class="fas fa-times"></i></button>';
        if (!panel) return;

        var html = '';
        html += cb('Hervorgehoben (Akzentfarbe)', c.highlight, 'highlight');
        html += tf('Badge-Text', c.badge || '', 'badge');
        html += tf('Titel', c.title || '', 'title');

        // Standard price
        html += '<div class="b-set-group"><label>Preis (Standard)</label><div style="display:flex;gap:4px">'
            + '<input type="text" value="' + esc(c.price || '') + '" placeholder="47" style="flex:1" onchange="PriceBoxV2.upd(\'price\',this.value)">'
            + '<input type="text" value="' + esc(c.currency || '\u20AC') + '" placeholder="\u20AC" style="width:40px" onchange="PriceBoxV2.upd(\'currency\',this.value)">'
            + '</div></div>';
        html += tf('Originalpreis (durchgestrichen)', c.original_price || '', 'original_price');
        html += '<div class="b-set-group"><label>Zeitraum</label><select onchange="PriceBoxV2.upd(\'period\',this.value)">'
            + ['einmalig', '/Monat', '/Jahr', '/Woche', 'pro Quartal'].map(function(p) {
                return '<option value="' + p + '"' + (c.period === p ? ' selected' : '') + '>' + p + '</option>';
            }).join('') + '</select></div>';

        // Toggle prices
        html += '<div style="border:1px solid #e2e8f0;border-radius:10px;padding:10px;margin:8px 0"><div style="font-size:12px;font-weight:700;color:#64748b;margin-bottom:6px">\u21C4 Pricing-Toggle Preise</div>';
        html += '<div class="b-set-group"><label>Monatlich</label><div style="display:flex;gap:4px">'
            + '<input type="text" value="' + esc(c.price_monthly || '') + '" placeholder="47" style="flex:1" onchange="PriceBoxV2.upd(\'price_monthly\',this.value)">'
            + '<input type="text" value="' + esc(c.original_price_monthly || '') + '" placeholder="Orig." style="width:60px" onchange="PriceBoxV2.upd(\'original_price_monthly\',this.value)">'
            + '</div></div>';
        html += '<div class="b-set-group"><label>Jaehrlich (pro Monat)</label><div style="display:flex;gap:4px">'
            + '<input type="text" value="' + esc(c.price_yearly || '') + '" placeholder="39" style="flex:1" onchange="PriceBoxV2.upd(\'price_yearly\',this.value)">'
            + '<input type="text" value="' + esc(c.original_price_yearly || '') + '" placeholder="Orig." style="width:60px" onchange="PriceBoxV2.upd(\'original_price_yearly\',this.value)">'
            + '</div></div></div>';

        html += tf('Button-Text', c.button_text || '', 'button_text');
        html += tf('Button-URL', c.button_url || '#', 'button_url');

        var items = c.features || [];
        html += '<div class="b-set-group"><label>Features (' + items.length + ')</label>';
        items.forEach(function(f, i) {
            var txt = typeof f === 'string' ? f : (f.text || '');
            html += '<div class="b-list-row"><input type="text" value="' + esc(txt) + '" onchange="PriceBoxV2.updFeature(' + i + ',this.value)">'
                + '<button onclick="PriceBoxV2.removeFeature(' + i + ')"><i class="fas fa-times"></i></button></div>';
        });
        html += '<button class="b-set-btn-sm" onclick="PriceBoxV2.addFeature()"><i class="fas fa-plus"></i> Feature</button></div>';
        html += tf('Garantie-Text', c.guarantee || '', 'guarantee');

        panel.innerHTML = html;
    };

    function tf(l, v, k) { return '<div class="b-set-group"><label>' + l + '</label><input type="text" value="' + esc(v) + '" onchange="PriceBoxV2.upd(\'' + k + '\',this.value)"></div>'; }
    function cb(l, v, k) { return '<div class="b-set-group"><label style="display:flex;align-items:center;gap:8px"><input type="checkbox" ' + (v ? 'checked' : '') + ' onchange="PriceBoxV2.upd(\'' + k + '\',this.checked)"> ' + l + '</label></div>'; }

    function getEl() { var c = S._cur; if (!c) return null; var d = LPBuilder.getData(); return d.sections[c.si] && d.sections[c.si].columns[c.ci] && d.sections[c.si].columns[c.ci].elements[c.ei]; }
    function refresh() { var c = S._cur; if (c) S.showElement(c.el, c.si, c.ci, c.ei); LPBuilder.render(); }

    window.PriceBoxV2 = {
        upd: function(k, v) { var el = getEl(); if (el) { el.content[k] = v; refresh(); } },
        updFeature: function(i, v) { var el = getEl(); if (el) { el.content.features[i] = v; LPBuilder.render(); } },
        addFeature: function() { var el = getEl(); if (el) { el.content.features = el.content.features || []; el.content.features.push('Neues Feature'); refresh(); } },
        removeFeature: function(i) { var el = getEl(); if (el) { el.content.features.splice(i, 1); refresh(); } }
    };
})();
