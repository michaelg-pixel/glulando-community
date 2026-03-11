/**
 * glulando.de — List Element V2 v1.2
 * FIX: Defer settings override until showElement exists
 */
(function() {
    var orig = window.LPBuilderElements;
    if (!orig) return;
    var _create = orig.create;
    var _render = orig.render;

    function norm(item, defIcon) {
        if (typeof item === 'string') return { text: item, icon: defIcon || '✓', desc: '', highlight: false, strikethrough: false };
        return { text: item.text || '', icon: item.icon || defIcon || '✓', desc: item.desc || '', highlight: !!item.highlight, strikethrough: !!item.strikethrough };
    }
    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

    orig.create = function(type) {
        if (type === 'list') {
            return { id: 'e_' + Math.random().toString(36).substr(2, 6), type: 'list',
                content: { items: [
                    { text: 'Vorteil 1', icon: '✓', desc: '', highlight: false, strikethrough: false },
                    { text: 'Vorteil 2', icon: '✓', desc: '', highlight: false, strikethrough: false },
                    { text: 'Vorteil 3', icon: '✓', desc: '', highlight: true, strikethrough: false }
                ], icon: '✓', variant: 'check', columns: 1 },
                styles: { iconColor: '', fontSize: '16px' }
            };
        }
        return _create(type);
    };

    orig.render = function(el) {
        if (el.type === 'list') return renderList(el.content || {}, el.styles || {});
        return _render(el);
    };

    function renderList(c, s, primaryOverride) {
        var items = (c.items || []).map(function(i) { return norm(i, c.icon); });
        var v = c.variant || 'check', cols = c.columns || 1;
        var ic = s.iconColor || primaryOverride || 'var(--primary,#8b5cf6)', fs = s.fontSize || '16px';
        if (v === 'cards') return renderCards(items, ic, fs, cols);
        if (v === 'numbered') return renderNumbered(items, ic, fs, cols);
        return renderCheck(items, ic, fs, cols);
    }

    function renderCheck(items, iconColor, fs, cols) {
        var gs = cols > 1 ? 'display:grid;grid-template-columns:1fr 1fr;gap:6px 24px' : '';
        var html = '<ul style="list-style:none;padding:0;margin:0;' + gs + '">';
        items.forEach(function(it) {
            var ts = it.strikethrough ? 'text-decoration:line-through;opacity:.5;' : '';
            if (it.highlight) ts += 'font-weight:700;';
            var icon = it.strikethrough ? '✗' : esc(it.icon || '✓');
            var iCol = it.strikethrough ? '#ef4444' : iconColor;
            html += '<li style="display:flex;align-items:start;gap:10px;margin-bottom:' + (it.desc ? '14' : '10') + 'px;font-size:' + fs + '">'
                + '<span style="color:' + iCol + ';font-weight:700;flex-shrink:0;min-width:20px;text-align:center">' + icon + '</span>'
                + '<div style="' + ts + '"><span>' + esc(it.text) + '</span>'
                + (it.highlight ? ' <span style="background:linear-gradient(135deg,#f59e0b,#f97316);color:#fff;font-size:10px;padding:1px 7px;border-radius:10px;font-weight:700;vertical-align:middle;margin-left:4px">NEU</span>' : '')
                + (it.desc ? '<div style="font-size:13px;color:#64748b;margin-top:2px;font-weight:400">' + esc(it.desc) + '</div>' : '')
                + '</div></li>';
        });
        return html + '</ul>';
    }

    function renderNumbered(items, iconColor, fs, cols) {
        var gs = cols > 1 ? 'display:grid;grid-template-columns:1fr 1fr;gap:6px 24px' : '';
        var html = '<ol style="list-style:none;padding:0;margin:0;' + gs + '">';
        items.forEach(function(it, i) {
            var ts = it.strikethrough ? 'text-decoration:line-through;opacity:.5;' : '';
            if (it.highlight) ts += 'font-weight:700;';
            html += '<li style="display:flex;align-items:start;gap:12px;margin-bottom:' + (it.desc ? '16' : '12') + 'px;font-size:' + fs + '">'
                + '<span style="background:' + iconColor + ';color:#fff;min-width:28px;height:28px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:13px;flex-shrink:0">' + (i + 1) + '</span>'
                + '<div style="' + ts + 'padding-top:3px"><span>' + esc(it.text) + '</span>'
                + (it.desc ? '<div style="font-size:13px;color:#64748b;margin-top:2px;font-weight:400">' + esc(it.desc) + '</div>' : '')
                + '</div></li>';
        });
        return html + '</ol>';
    }

    function renderCards(items, iconColor, fs, cols) {
        var cc = Math.min(cols > 1 ? cols : 2, 3);
        var html = '<div style="display:grid;grid-template-columns:repeat(' + cc + ',1fr);gap:12px">';
        items.forEach(function(it) {
            var bg = it.highlight ? 'linear-gradient(135deg,rgba(139,92,246,.08),rgba(139,92,246,.04))' : '#f8fafc';
            var bd = it.highlight ? '2px solid rgba(139,92,246,.3)' : '1px solid #e2e8f0';
            html += '<div style="background:' + bg + ';border:' + bd + ';border-radius:12px;padding:16px;text-align:center;' + (it.strikethrough ? 'opacity:.45;' : '') + '">'
                + '<div style="font-size:24px;margin-bottom:6px">' + esc(it.icon || '✓') + '</div>'
                + '<div style="font-weight:600;font-size:' + fs + ';' + (it.strikethrough ? 'text-decoration:line-through' : '') + '">' + esc(it.text) + '</div>'
                + (it.desc ? '<div style="font-size:12px;color:#64748b;margin-top:4px">' + esc(it.desc) + '</div>' : '')
                + '</div>';
        });
        return html + '</div>';
    }

    window.__lpListV2Render = function(c, s, p) {
        return renderList(c, s, p);
    };

    // ─── Settings Override (deferred until ready) ───
    function patchSettings() {
        var settings = window.LPBuilderSettings;
        if (!settings || !settings.showElement) return false;
        if (settings._listV2Patched) return true;
        var origShow = settings.showElement;
        settings._origShowElement = origShow;
        settings.showElement = function(el, si, ci, ei) {
            if (el.type === 'list') { showListSettings(el, si, ci, ei); return; }
            origShow.call(settings, el, si, ci, ei);
        };
        settings._listV2Patched = true;
        return true;
    }

    // Try now, retry after short delay if not ready
    if (!patchSettings()) {
        setTimeout(patchSettings, 500);
        setTimeout(patchSettings, 1500);
    }

    function isDark() { return document.body.classList.contains('dark'); }
    function cardBg() { return isDark() ? '#1e293b' : '#f1f5f9'; }
    function cardBorder() { return isDark() ? '1px solid #334155' : '1px solid #e2e8f0'; }
    function inputStyle() { return 'color:' + (isDark() ? '#e2e8f0' : '#1f2937') + ';background:' + (isDark() ? '#0f172a' : '#ffffff') + ';border:1px solid ' + (isDark() ? '#475569' : '#d1d5db'); }
    function labelColor() { return isDark() ? '#94a3b8' : '#374151'; }
    function iconBtnBg() { return isDark() ? '#334155' : '#f8fafc'; }
    function iconBtnBorder() { return isDark() ? '#475569' : '#e2e8f0'; }

    function showListSettings(el, si, ci, ei) {
        patchSettings(); // ensure patched
        var origSettings = window.LPBuilderSettings;
        origSettings._listCtx = { si: si, ci: ci, ei: ei };
        origSettings._origShowElement.call(origSettings, el, si, ci, ei);
        var panel = document.querySelector('#builder-settings .b-set-body') || document.getElementById('builder-settings');
        if (!panel) return;
        var c = el.content || {}, s = el.styles || {};
        var items = (c.items || []).map(function(i) { return norm(i, c.icon); });
        var html = '';
        var iSt = inputStyle();

        var variants = [['check','fa-check','Checks'],['numbered','fa-list-ol','Nummeriert'],['cards','fa-th-large','Cards']];
        html += '<div class="b-set-group"><label>Variante</label><div class="b-set-sizes">';
        variants.forEach(function(v) {
            html += '<button class="b-sz-btn' + ((c.variant || 'check') === v[0] ? ' active' : '') + '" onclick="LPListV2.setVariant(\'' + v[0] + '\')"><i class="fas ' + v[1] + '"></i> ' + v[2] + '</button>';
        });
        html += '</div></div>';

        html += '<div class="b-set-group"><label>Spalten</label><div class="b-set-sizes">';
        [1, 2].forEach(function(n) {
            html += '<button class="b-sz-btn' + ((c.columns || 1) === n ? ' active' : '') + '" onclick="LPListV2.setColumns(' + n + ')">' + n + '-spaltig</button>';
        });
        html += '</div></div>';

        html += '<div class="b-set-group"><label>Standard-Icon</label><div style="display:flex;gap:6px;align-items:center">'
            + '<input type="text" value="' + esc(c.icon || '✓') + '" style="width:52px;text-align:center;' + iSt + '" onchange="LPListV2.setField(\'icon\',this.value)">'
            + '<div style="display:flex;gap:3px;flex-wrap:wrap">';
        ['✓','✗','★','⚡','🔥','💡','🎯','→','•'].forEach(function(ic) {
            html += '<button style="width:30px;height:30px;border:1px solid ' + iconBtnBorder() + ';border-radius:6px;background:' + iconBtnBg() + ';cursor:pointer;font-size:13px" onclick="LPListV2.setField(\'icon\',\'' + ic + '\')">' + ic + '</button>';
        });
        html += '</div></div></div>';

        html += '<div class="b-set-group"><label>Icon-Farbe</label>'
            + '<input type="color" value="' + (s.iconColor || '#8b5cf6') + '" style="width:44px;height:32px" onchange="LPListV2.setStyle(\'iconColor\',this.value)"></div>';

        html += '<div class="b-set-group"><label style="color:' + labelColor() + '">Eintraege (' + items.length + ')</label><div id="b-list-v2-items">';
        items.forEach(function(it, i) {
            html += '<div style="padding:8px;background:' + cardBg() + ';border:' + cardBorder() + ';border-radius:8px;margin-bottom:6px">'
                + '<div style="display:flex;gap:6px;align-items:center;margin-bottom:4px">'
                + '<input type="text" value="' + esc(it.icon) + '" style="width:36px;text-align:center;flex-shrink:0;' + iSt + '" onchange="LPListV2.updateItem(' + i + ',\'icon\',this.value)">'
                + '<input type="text" value="' + esc(it.text) + '" style="flex:1;' + iSt + '" placeholder="Text" onchange="LPListV2.updateItem(' + i + ',\'text\',this.value)">'
                + '<button style="flex-shrink:0;background:none;border:none;cursor:pointer;padding:4px" onclick="LPListV2.removeItem(' + i + ')"><i class="fas fa-times" style="color:#ef4444"></i></button>'
                + '</div>'
                + '<input type="text" value="' + esc(it.desc) + '" placeholder="Beschreibung (optional)" style="width:100%;font-size:12px;margin-bottom:4px;' + iSt + '" onchange="LPListV2.updateItem(' + i + ',\'desc\',this.value)">'
                + '<div style="display:flex;gap:8px;font-size:12px">'
                + '<label style="display:flex;align-items:center;gap:3px;cursor:pointer"><input type="checkbox" ' + (it.highlight ? 'checked' : '') + ' onchange="LPListV2.updateItem(' + i + ',\'highlight\',this.checked)"> <span style="color:#f59e0b">★ Highlight</span></label>'
                + '<label style="display:flex;align-items:center;gap:3px;cursor:pointer"><input type="checkbox" ' + (it.strikethrough ? 'checked' : '') + ' onchange="LPListV2.updateItem(' + i + ',\'strikethrough\',this.checked)"> <span style="color:#ef4444">✗ Durchgestrichen</span></label>'
                + '</div></div>';
        });
        html += '<button class="b-set-btn-sm" onclick="LPListV2.addItem()"><i class="fas fa-plus"></i> Eintrag hinzufuegen</button></div></div>';
        panel.innerHTML = html;
    }

    window.LPListV2 = {
        _getEl: function() {
            var ctx = (window.LPBuilderSettings || {})._listCtx; if (!ctx) return null;
            var d = LPBuilder.getData();
            return d.sections[ctx.si] && d.sections[ctx.si].columns[ctx.ci] && d.sections[ctx.si].columns[ctx.ci].elements[ctx.ei];
        },
        _refresh: function(el) { LPBuilder.render(); var ctx = (window.LPBuilderSettings || {})._listCtx; if (ctx) showListSettings(el, ctx.si, ctx.ci, ctx.ei); },
        setVariant: function(v) {
            var el = this._getEl(); if (!el) return;
            el.content.variant = v;
            if (v === 'cards' && (el.content.columns || 1) < 2) el.content.columns = 2;
            this._refresh(el);
        },
        setColumns: function(n) { var el = this._getEl(); if (!el) return; el.content.columns = n; this._refresh(el); },
        setField: function(key, val) {
            var el = this._getEl(); if (!el) return;
            el.content[key] = val;
            if (key === 'icon') { (el.content.items || []).forEach(function(it) { if (typeof it === 'object' && (!it.icon || it.icon === el.content._prevIcon)) it.icon = val; }); el.content._prevIcon = val; }
            this._refresh(el);
        },
        setStyle: function(key, val) { var el = this._getEl(); if (!el) return; el.styles[key] = val; LPBuilder.render(); },
        updateItem: function(i, key, val) {
            var el = this._getEl(); if (!el) return;
            var items = el.content.items || [];
            if (typeof items[i] === 'string') items[i] = norm(items[i], el.content.icon);
            items[i][key] = val; LPBuilder.render();
            if (key !== 'text' && key !== 'desc' && key !== 'icon') this._refresh(el);
        },
        addItem: function() {
            var el = this._getEl(); if (!el) return;
            el.content.items = el.content.items || [];
            el.content.items.push({ text: 'Neuer Eintrag', icon: el.content.icon || '✓', desc: '', highlight: false, strikethrough: false });
            this._refresh(el);
        },
        removeItem: function(i) { var el = this._getEl(); if (!el) return; (el.content.items || []).splice(i, 1); this._refresh(el); }
    };
})();
