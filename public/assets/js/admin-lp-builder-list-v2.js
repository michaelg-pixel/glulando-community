/**
 * glulando.de — List Element V2 v1.0
 * Erweitert das List-Element um: per-item Icons, Highlight, Strikethrough,
 * Beschreibungen, Varianten (check/numbered/cards), 2-Spalten-Layout
 * Rückwärtskompatibel mit alten String-Items
 */
(function() {
    var orig = window.LPBuilderElements;
    if (!orig) return;
    var _create = orig.create;
    var _render = orig.render;

    // Normalize: String-Items → Objekte
    function norm(item, defIcon) {
        if (typeof item === 'string') return { text: item, icon: defIcon || '✓', desc: '', highlight: false, strikethrough: false };
        return {
            text: item.text || '',
            icon: item.icon || defIcon || '✓',
            desc: item.desc || '',
            highlight: !!item.highlight,
            strikethrough: !!item.strikethrough
        };
    }

    // Override create
    orig.create = function(type) {
        if (type === 'list') {
            return {
                id: 'e_' + Math.random().toString(36).substr(2, 6),
                type: 'list',
                content: {
                    items: [
                        { text: 'Vorteil 1', icon: '✓', desc: '', highlight: false, strikethrough: false },
                        { text: 'Vorteil 2', icon: '✓', desc: '', highlight: false, strikethrough: false },
                        { text: 'Vorteil 3', icon: '✓', desc: '', highlight: true, strikethrough: false }
                    ],
                    icon: '✓',
                    variant: 'check',
                    columns: 1
                },
                styles: { iconColor: '', fontSize: '16px' }
            };
        }
        return _create(type);
    };

    // Override render
    orig.render = function(el) {
        if (el.type === 'list') return renderList(el.content || {}, el.styles || {});
        return _render(el);
    };

    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

    function renderList(c, s) {
        var items = (c.items || []).map(function(i) { return norm(i, c.icon); });
        var variant = c.variant || 'check';
        var cols = c.columns || 1;
        var iconColor = s.iconColor || 'var(--primary,#8b5cf6)';
        var fs = s.fontSize || '16px';

        if (variant === 'cards') return renderCards(items, iconColor, fs, cols);
        if (variant === 'numbered') return renderNumbered(items, iconColor, fs, cols);
        return renderCheck(items, iconColor, fs, cols);
    }

    function renderCheck(items, iconColor, fs, cols) {
        var gridStyle = cols > 1 ? 'display:grid;grid-template-columns:1fr 1fr;gap:6px 24px' : '';
        var html = '<ul style="list-style:none;padding:0;margin:0;' + gridStyle + '">';
        items.forEach(function(it) {
            var textStyle = '';
            var textClass = '';
            if (it.strikethrough) textStyle = 'text-decoration:line-through;opacity:.5;';
            if (it.highlight) textStyle += 'font-weight:700;';
            var icon = it.strikethrough ? '✗' : esc(it.icon || '✓');
            var iColor = it.strikethrough ? '#ef4444' : iconColor;
            html += '<li style="display:flex;align-items:start;gap:10px;margin-bottom:' + (it.desc ? '14' : '10') + 'px;font-size:' + fs + '">'
                + '<span style="color:' + iColor + ';font-weight:700;flex-shrink:0;min-width:20px;text-align:center">' + icon + '</span>'
                + '<div style="' + textStyle + '">'
                + '<span>' + esc(it.text) + '</span>'
                + (it.highlight ? ' <span style="background:linear-gradient(135deg,#f59e0b,#f97316);color:#fff;font-size:10px;padding:1px 7px;border-radius:10px;font-weight:700;vertical-align:middle;margin-left:4px">NEU</span>' : '')
                + (it.desc ? '<div style="font-size:13px;color:#64748b;margin-top:2px;font-weight:400">' + esc(it.desc) + '</div>' : '')
                + '</div></li>';
        });
        return html + '</ul>';
    }

    function renderNumbered(items, iconColor, fs, cols) {
        var gridStyle = cols > 1 ? 'display:grid;grid-template-columns:1fr 1fr;gap:6px 24px' : '';
        var html = '<ol style="list-style:none;padding:0;margin:0;counter-reset:li;' + gridStyle + '">';
        items.forEach(function(it, i) {
            var textStyle = it.strikethrough ? 'text-decoration:line-through;opacity:.5;' : '';
            if (it.highlight) textStyle += 'font-weight:700;';
            html += '<li style="display:flex;align-items:start;gap:12px;margin-bottom:' + (it.desc ? '16' : '12') + 'px;font-size:' + fs + '">'
                + '<span style="background:' + iconColor + ';color:#fff;min-width:28px;height:28px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:13px;flex-shrink:0">' + (i + 1) + '</span>'
                + '<div style="' + textStyle + 'padding-top:3px">'
                + '<span>' + esc(it.text) + '</span>'
                + (it.desc ? '<div style="font-size:13px;color:#64748b;margin-top:2px;font-weight:400">' + esc(it.desc) + '</div>' : '')
                + '</div></li>';
        });
        return html + '</ol>';
    }

    function renderCards(items, iconColor, fs, cols) {
        var colCount = Math.min(cols > 1 ? cols : 2, 3);
        var html = '<div style="display:grid;grid-template-columns:repeat(' + colCount + ',1fr);gap:12px">';
        items.forEach(function(it) {
            var bg = it.highlight ? 'linear-gradient(135deg,rgba(139,92,246,.08),rgba(139,92,246,.04))' : '#f8fafc';
            var border = it.highlight ? '2px solid rgba(139,92,246,.3)' : '1px solid #e2e8f0';
            var opacity = it.strikethrough ? 'opacity:.45;' : '';
            html += '<div style="background:' + bg + ';border:' + border + ';border-radius:12px;padding:16px;text-align:center;' + opacity + '">'
                + '<div style="font-size:24px;margin-bottom:6px">' + esc(it.icon || '✓') + '</div>'
                + '<div style="font-weight:600;font-size:' + fs + ';' + (it.strikethrough ? 'text-decoration:line-through' : '') + '">' + esc(it.text) + '</div>'
                + (it.desc ? '<div style="font-size:12px;color:#64748b;margin-top:4px">' + esc(it.desc) + '</div>' : '')
                + '</div>';
        });
        return html + '</div>';
    }

    // ─── Settings-Panel Override ───
    var origShow = window.LPBuilderSettings.showElement;
    var origSettings = window.LPBuilderSettings;

    window.LPBuilderSettings._origShowElement = origShow;
    window.LPBuilderSettings.showElement = function(el, si, ci, ei) {
        if (el.type === 'list') {
            showListSettings(el, si, ci, ei);
            return;
        }
        origShow.call(origSettings, el, si, ci, ei);
    };

    function showListSettings(el, si, ci, ei) {
        origSettings._listCtx = { si: si, ci: ci, ei: ei };
        // Trigger original to set current context
        origSettings.showElement.__skipList = true;
        origSettings._origShowElement.call(origSettings, el, si, ci, ei);
        // Now override panel content
        var panel = document.querySelector('#builder-settings .b-set-body') || document.getElementById('builder-settings');
        if (!panel) return;
        var c = el.content || {};
        var s = el.styles || {};
        var items = (c.items || []).map(function(i) { return norm(i, c.icon); });
        var html = '';

        // Variant picker
        var variants = [['check', 'fa-check', 'Checks'], ['numbered', 'fa-list-ol', 'Nummeriert'], ['cards', 'fa-th-large', 'Cards']];
        html += '<div class="b-set-group"><label>Variante</label><div class="b-set-sizes">';
        variants.forEach(function(v) {
            html += '<button class="b-sz-btn' + ((c.variant || 'check') === v[0] ? ' active' : '') + '" onclick="LPListV2.setVariant(\'' + v[0] + '\')"><i class="fas ' + v[1] + '"></i> ' + v[2] + '</button>';
        });
        html += '</div></div>';

        // Columns
        html += '<div class="b-set-group"><label>Spalten</label><div class="b-set-sizes">';
        [1, 2].forEach(function(n) {
            html += '<button class="b-sz-btn' + ((c.columns || 1) === n ? ' active' : '') + '" onclick="LPListV2.setColumns(' + n + ')">' + n + '-spaltig</button>';
        });
        html += '</div></div>';

        // Default icon + color
        html += '<div class="b-set-group"><label>Standard-Icon</label>'
            + '<div style="display:flex;gap:6px">'
            + '<input type="text" value="' + esc(c.icon || '✓') + '" style="width:60px;text-align:center" onchange="LPListV2.setField(\'icon\',this.value)">'
            + '<div style="display:flex;gap:4px;flex-wrap:wrap">';
        ['✓', '✗', '★', '⚡', '🔥', '💡', '🎯', '→', '•'].forEach(function(ic) {
            html += '<button style="width:32px;height:32px;border:1px solid #e2e8f0;border-radius:6px;background:#f8fafc;cursor:pointer;font-size:14px" onclick="LPListV2.setField(\'icon\',\'' + ic + '\')">' + ic + '</button>';
        });
        html += '</div></div></div>';

        // Icon color
        var cv = s.iconColor || '#8b5cf6';
        html += '<div class="b-set-group"><label>Icon-Farbe</label>'
            + '<input type="color" value="' + cv + '" style="width:44px;height:32px" onchange="LPListV2.setStyle(\'iconColor\',this.value)"></div>';

        // Items
        html += '<div class="b-set-group"><label>Eintraege (' + items.length + ')</label><div id="b-list-v2-items">';
        items.forEach(function(it, i) {
            html += '<div class="b-faq-row" style="padding:8px;background:#f8fafc;border-radius:8px;margin-bottom:6px">'
                + '<div style="display:flex;gap:6px;align-items:center;margin-bottom:4px">'
                + '<input type="text" value="' + esc(it.icon) + '" style="width:36px;text-align:center;flex-shrink:0" onchange="LPListV2.updateItem(' + i + ',\'icon\',this.value)">'
                + '<input type="text" value="' + esc(it.text) + '" style="flex:1" placeholder="Text" onchange="LPListV2.updateItem(' + i + ',\'text\',this.value)">'
                + '<button style="flex-shrink:0" title="Loeschen" onclick="LPListV2.removeItem(' + i + ')"><i class="fas fa-times" style="color:#ef4444"></i></button>'
                + '</div>'
                + '<input type="text" value="' + esc(it.desc) + '" placeholder="Beschreibung (optional)" style="width:100%;font-size:12px;margin-bottom:4px" onchange="LPListV2.updateItem(' + i + ',\'desc\',this.value)">'
                + '<div style="display:flex;gap:8px;font-size:12px">'
                + '<label style="display:flex;align-items:center;gap:3px;cursor:pointer"><input type="checkbox" ' + (it.highlight ? 'checked' : '') + ' onchange="LPListV2.updateItem(' + i + ',\'highlight\',this.checked)"> <span style="color:#f59e0b">★ Highlight</span></label>'
                + '<label style="display:flex;align-items:center;gap:3px;cursor:pointer"><input type="checkbox" ' + (it.strikethrough ? 'checked' : '') + ' onchange="LPListV2.updateItem(' + i + ',\'strikethrough\',this.checked)"> <span style="color:#ef4444">✗ Durchgestrichen</span></label>'
                + '</div></div>';
        });
        html += '<button class="b-set-btn-sm" onclick="LPListV2.addItem()"><i class="fas fa-plus"></i> Eintrag hinzufuegen</button></div></div>';

        panel.innerHTML = html;
    }

    // ─── Public API ───
    window.LPListV2 = {
        _getEl: function() {
            var ctx = origSettings._listCtx;
            if (!ctx) return null;
            var d = LPBuilder.getData();
            return d.sections[ctx.si] && d.sections[ctx.si].columns[ctx.ci] && d.sections[ctx.si].columns[ctx.ci].elements[ctx.ei];
        },
        setVariant: function(v) {
            var el = this._getEl(); if (!el) return;
            el.content.variant = v;
            if (v === 'cards' && (el.content.columns || 1) < 2) el.content.columns = 2;
            LPBuilder.render();
            var ctx = origSettings._listCtx;
            showListSettings(el, ctx.si, ctx.ci, ctx.ei);
        },
        setColumns: function(n) {
            var el = this._getEl(); if (!el) return;
            el.content.columns = n;
            LPBuilder.render();
            var ctx = origSettings._listCtx;
            showListSettings(el, ctx.si, ctx.ci, ctx.ei);
        },
        setField: function(key, val) {
            var el = this._getEl(); if (!el) return;
            el.content[key] = val;
            // Apply default icon to items without custom icon
            if (key === 'icon') {
                (el.content.items || []).forEach(function(it) {
                    if (typeof it === 'object' && (!it.icon || it.icon === el.content._prevIcon)) it.icon = val;
                });
                el.content._prevIcon = val;
            }
            LPBuilder.render();
            var ctx = origSettings._listCtx;
            showListSettings(el, ctx.si, ctx.ci, ctx.ei);
        },
        setStyle: function(key, val) {
            var el = this._getEl(); if (!el) return;
            el.styles[key] = val;
            LPBuilder.render();
        },
        updateItem: function(i, key, val) {
            var el = this._getEl(); if (!el) return;
            var items = el.content.items || [];
            if (typeof items[i] === 'string') items[i] = norm(items[i], el.content.icon);
            items[i][key] = val;
            LPBuilder.render();
            if (key !== 'text' && key !== 'desc' && key !== 'icon') {
                var ctx = origSettings._listCtx;
                showListSettings(el, ctx.si, ctx.ci, ctx.ei);
            }
        },
        addItem: function() {
            var el = this._getEl(); if (!el) return;
            el.content.items = el.content.items || [];
            el.content.items.push({ text: 'Neuer Eintrag', icon: el.content.icon || '✓', desc: '', highlight: false, strikethrough: false });
            LPBuilder.render();
            var ctx = origSettings._listCtx;
            showListSettings(el, ctx.si, ctx.ci, ctx.ei);
        },
        removeItem: function(i) {
            var el = this._getEl(); if (!el) return;
            (el.content.items || []).splice(i, 1);
            LPBuilder.render();
            var ctx = origSettings._listCtx;
            showListSettings(el, ctx.si, ctx.ci, ctx.ei);
        }
    };
})();
