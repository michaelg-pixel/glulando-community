/**
 * glulando.de — Pricing Table V2 v1.0
 * 3 Design-Varianten, Farben, Badge, Streichpreis, Garantie,
 * Feature-Editor, Button-URLs, Mobile-Responsive
 */
(function() {
    var E = window.LPBuilderElements, S = window.LPBuilderSettings;
    if (!E || !S) return;

    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

    // ─── Migrate old plan data ───
    function migratePlan(p) {
        p.btn_url = p.btn_url || '#';
        p.original_price = p.original_price || '';
        p.badge = p.badge || '';
        p.guarantee = p.guarantee || '';
        p.description = p.description || '';
        p.features = p.features || [];
        return p;
    }
    function migrateContent(c) {
        c.variant = c.variant || 'modern';
        c.accentColor = c.accentColor || '#8b5cf6';
        c.bgColor = c.bgColor || '#ffffff';
        c.textColor = c.textColor || '#1f2937';
        c.btnTextColor = c.btnTextColor || '#ffffff';
        (c.plans || []).forEach(migratePlan);
        return c;
    }

    // ─── Override Render ───
    var _render = E.render;
    E.render = function(el) {
        if (el.type !== 'pricing_table') return _render(el);
        var c = migrateContent(el.content || {});
        var plans = c.plans || [], v = c.variant || 'modern';
        var ac = c.accentColor || '#8b5cf6', bg = c.bgColor || '#fff', txt = c.textColor || '#1f2937', btnTxt = c.btnTextColor || '#fff';
        var css = '<style>.pt2-grid{display:grid;grid-template-columns:repeat(' + plans.length + ',1fr);gap:16px;align-items:stretch}'
            + '@media(max-width:768px){.pt2-grid{grid-template-columns:1fr!important}}</style>';

        return css + '<div class="pt2-grid">' + plans.map(function(p) {
            p = migratePlan(p);
            var hl = p.highlight;
            if (v === 'minimal') return renderMinimal(p, hl, ac, bg, txt, btnTxt);
            if (v === 'glass') return renderGlass(p, hl, ac, txt, btnTxt);
            return renderModern(p, hl, ac, bg, txt, btnTxt);
        }).join('') + '</div>';
    };

    function renderFeatures(feats, color, checkBg) {
        return feats.map(function(f) {
            var t = typeof f === 'string' ? f : (f.text || '');
            return '<div style="display:flex;align-items:center;gap:8px;padding:6px 0;font-size:13px;color:' + color + '">'
                + '<span style="width:18px;height:18px;border-radius:50%;background:' + checkBg + ';color:#fff;display:flex;align-items:center;justify-content:center;font-size:10px;flex-shrink:0">\u2713</span>'
                + '<span>' + esc(t) + '</span></div>';
        }).join('');
    }

    function renderModern(p, hl, ac, bg, txt, btnTxt) {
        var cardBg = hl ? 'linear-gradient(135deg,' + ac + ',' + ac + 'cc)' : bg;
        var cardTxt = hl ? '#fff' : txt;
        var btnBg = hl ? '#fff' : ac;
        var btnC = hl ? ac : btnTxt;
        var border = hl ? 'none' : '1px solid #e2e8f0';
        var shadow = hl ? '0 8px 30px ' + ac + '40' : '0 1px 6px rgba(0,0,0,.06)';
        var scale = hl ? 'transform:scale(1.03);z-index:2;' : '';
        var checkBg = hl ? 'rgba(255,255,255,.3)' : ac;

        var h = '<div style="background:' + cardBg + ';color:' + cardTxt + ';border-radius:20px;padding:0;overflow:hidden;border:' + border + ';box-shadow:' + shadow + ';' + scale + 'display:flex;flex-direction:column">';
        if (p.badge) h += '<div style="background:' + (hl ? 'rgba(255,255,255,.2)' : ac) + ';color:' + (hl ? '#fff' : btnTxt) + ';text-align:center;padding:8px;font-size:11px;font-weight:700;letter-spacing:1px;text-transform:uppercase">' + esc(p.badge) + '</div>';
        h += '<div style="padding:28px 24px;flex:1;display:flex;flex-direction:column">';
        h += '<div style="font-weight:700;font-size:17px;margin-bottom:4px">' + esc(p.name || '') + '</div>';
        if (p.description) h += '<div style="font-size:13px;opacity:.7;margin-bottom:12px">' + esc(p.description) + '</div>';
        if (p.original_price) h += '<div style="font-size:15px;text-decoration:line-through;opacity:.5">' + esc(p.original_price) + ' ' + esc(p.currency || '\u20ac') + '</div>';
        h += '<div style="font-size:40px;font-weight:800;line-height:1;margin:8px 0">' + esc(p.price || '0') + ' <span style="font-size:14px;font-weight:600;opacity:.7">' + esc((p.currency || '\u20ac') + (p.period || '')) + '</span></div>';
        h += '<div style="margin:16px 0;text-align:left;flex:1">' + renderFeatures(p.features, cardTxt, checkBg) + '</div>';
        h += '<span style="display:block;text-align:center;padding:12px 24px;border-radius:12px;font-weight:700;font-size:15px;background:' + btnBg + ';color:' + btnC + '">' + esc(p.btn_text || 'Waehlen') + '</span>';
        if (p.guarantee) h += '<div style="text-align:center;font-size:11px;opacity:.6;margin-top:8px"><i class="fas fa-shield-alt"></i> ' + esc(p.guarantee) + '</div>';
        h += '</div></div>';
        return h;
    }

    function renderMinimal(p, hl, ac, bg, txt, btnTxt) {
        var border = hl ? '2px solid ' + ac : '1px solid #e2e8f0';
        var h = '<div style="background:' + bg + ';color:' + txt + ';border-radius:16px;padding:0;overflow:hidden;border:' + border + ';display:flex;flex-direction:column">';
        if (p.badge) h += '<div style="background:' + ac + ';color:' + btnTxt + ';text-align:center;padding:6px;font-size:11px;font-weight:700;text-transform:uppercase">' + esc(p.badge) + '</div>';
        h += '<div style="padding:24px 20px;flex:1;display:flex;flex-direction:column">';
        h += '<div style="font-weight:700;font-size:16px">' + esc(p.name || '') + '</div>';
        if (p.description) h += '<div style="font-size:12px;color:#64748b;margin-top:2px">' + esc(p.description) + '</div>';
        if (p.original_price) h += '<div style="font-size:14px;text-decoration:line-through;color:#94a3b8;margin-top:8px">' + esc(p.original_price) + esc(p.currency || '\u20ac') + '</div>';
        h += '<div style="font-size:36px;font-weight:800;margin:10px 0;color:' + ac + '">' + esc(p.price || '0') + '<span style="font-size:13px;font-weight:500;color:#64748b"> ' + esc((p.currency || '\u20ac') + (p.period || '')) + '</span></div>';
        h += '<div style="margin:12px 0;flex:1;border-top:1px solid #f1f5f9;padding-top:12px">' + renderFeatures(p.features, txt, ac) + '</div>';
        h += '<span style="display:block;text-align:center;padding:11px 20px;border-radius:10px;font-weight:700;font-size:14px;background:' + (hl ? ac : 'transparent') + ';color:' + (hl ? btnTxt : ac) + ';border:2px solid ' + ac + '">' + esc(p.btn_text || 'Waehlen') + '</span>';
        if (p.guarantee) h += '<div style="text-align:center;font-size:11px;color:#94a3b8;margin-top:8px"><i class="fas fa-shield-alt" style="color:#10b981"></i> ' + esc(p.guarantee) + '</div>';
        h += '</div></div>';
        return h;
    }

    function renderGlass(p, hl, ac, txt, btnTxt) {
        var glassBg = hl ? 'linear-gradient(135deg,' + ac + '22,' + ac + '11)' : 'rgba(255,255,255,.6)';
        var border = '1px solid ' + (hl ? ac + '44' : 'rgba(255,255,255,.3)');
        var shadow = hl ? '0 8px 32px ' + ac + '20' : '0 4px 16px rgba(0,0,0,.04)';
        var backdrop = 'backdrop-filter:blur(12px);-webkit-backdrop-filter:blur(12px);';
        var h = '<div style="background:' + glassBg + ';color:' + txt + ';border-radius:20px;padding:0;overflow:hidden;border:' + border + ';box-shadow:' + shadow + ';' + backdrop + 'display:flex;flex-direction:column">';
        if (p.badge) h += '<div style="background:' + ac + '22;color:' + ac + ';text-align:center;padding:6px;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:1px">' + esc(p.badge) + '</div>';
        h += '<div style="padding:28px 24px;flex:1;display:flex;flex-direction:column">';
        h += '<div style="font-weight:700;font-size:17px">' + esc(p.name || '') + '</div>';
        if (p.description) h += '<div style="font-size:12px;opacity:.6;margin-top:2px">' + esc(p.description) + '</div>';
        if (p.original_price) h += '<div style="font-size:14px;text-decoration:line-through;opacity:.4;margin-top:8px">' + esc(p.original_price) + esc(p.currency || '\u20ac') + '</div>';
        h += '<div style="font-size:40px;font-weight:800;margin:8px 0;line-height:1">' + esc(p.price || '0') + '<span style="font-size:14px;font-weight:500;opacity:.6"> ' + esc((p.currency || '\u20ac') + (p.period || '')) + '</span></div>';
        h += '<div style="margin:16px 0;flex:1">' + renderFeatures(p.features, txt, ac) + '</div>';
        h += '<span style="display:block;text-align:center;padding:12px 24px;border-radius:12px;font-weight:700;font-size:15px;background:' + ac + ';color:' + btnTxt + '">' + esc(p.btn_text || 'Waehlen') + '</span>';
        if (p.guarantee) h += '<div style="text-align:center;font-size:11px;opacity:.5;margin-top:8px"><i class="fas fa-shield-alt"></i> ' + esc(p.guarantee) + '</div>';
        h += '</div></div>';
        return h;
    }

    // ─── Override Settings ───
    var _show = S.showElement;
    S.showElement = function(el, si, ci, ei) {
        if (el.type !== 'pricing_table') return _show(el, si, ci, ei);
        var c = migrateContent(el.content || {});
        S._cur = { si: si, ci: ci, ei: ei, el: el };
        var settings = document.getElementById('builder-settings');
        var panel = settings && settings.querySelector('.b-set-body');
        var hdr = settings && settings.querySelector('.b-set-header');
        if (hdr) hdr.innerHTML = '<i class="fas fa-table"></i> Preistabelle <button onclick="document.getElementById(\'builder-settings\').classList.remove(\'open\')"><i class="fas fa-times"></i></button>';
        if (!panel) return;
        if (settings) settings.classList.add('open');

        var h = '<div class="b-set-group"><label>Design-Variante</label><select onchange="PricingTableV2.updC(\'variant\',this.value)">'
            + [['modern','Modern (Gradient)'],['minimal','Minimal (Outline)'],['glass','Glassmorphism']].map(function(o) {
                return '<option value="'+o[0]+'"'+(c.variant===o[0]?' selected':'')+'>'+o[1]+'</option>';
            }).join('') + '</select></div>';

        // Global colors
        h += '<div style="border:1px solid #e2e8f0;border-radius:10px;padding:10px;margin:8px 0"><div style="font-size:12px;font-weight:700;color:#64748b;margin-bottom:6px">\uD83C\uDFA8 Farben</div>';
        h += colF('Akzentfarbe', c.accentColor, 'accentColor');
        h += colF('Hintergrund', c.bgColor, 'bgColor');
        h += colF('Textfarbe', c.textColor, 'textColor');
        h += colF('Button-Text', c.btnTextColor, 'btnTextColor');
        h += '</div>';

        // Plans
        var plans = c.plans || [];
        h += '<div class="b-set-group"><label>Pakete (' + plans.length + ')</label>';
        plans.forEach(function(p, i) {
            p = migratePlan(p);
            h += '<details style="border:1px solid #e2e8f0;border-radius:8px;padding:10px;margin-bottom:8px"' + (i === 0 ? ' open' : '') + '>'
                + '<summary style="font-weight:600;cursor:pointer;font-size:13px">' + esc(p.name || 'Plan ' + (i+1)) + (p.highlight ? ' \u2B50' : '') + '</summary>'
                + '<div style="margin-top:8px">'
                + inF('Name', p.name, i, 'name')
                + inF('Beschreibung', p.description, i, 'description')
                + '<div style="display:flex;gap:4px">' + inF2('Preis', p.price, i, 'price', '60px') + inF2('Streichpreis', p.original_price, i, 'original_price', '70px') + '</div>'
                + '<div style="display:flex;gap:4px">' + inF2('Waehrung', p.currency, i, 'currency', '40px') + inF2('Zeitraum', p.period, i, 'period', '60px') + '</div>'
                + inF('Badge', p.badge, i, 'badge')
                + inF('Button-Text', p.btn_text, i, 'btn_text')
                + inF('Button-URL', p.btn_url, i, 'btn_url')
                + inF('Garantie', p.guarantee, i, 'guarantee')
                + '<label style="font-size:12px;display:flex;gap:4px;margin:6px 0"><input type="checkbox" ' + (p.highlight ? 'checked' : '') + ' onchange="PricingTableV2.updP(' + i + ',\'highlight\',this.checked)"> Hervorgehoben</label>';
            // Feature editor
            h += '<div style="margin-top:6px"><label style="font-size:12px;font-weight:600">Features</label>';
            (p.features || []).forEach(function(f, fi) {
                var ft = typeof f === 'string' ? f : (f.text || '');
                h += '<div style="display:flex;gap:3px;margin:3px 0"><input type="text" value="' + esc(ft) + '" style="flex:1;font-size:12px;padding:4px 6px" onchange="PricingTableV2.updF(' + i + ',' + fi + ',this.value)">'
                    + '<button onclick="PricingTableV2.rmF(' + i + ',' + fi + ')" style="color:#ef4444;background:none;border:none;cursor:pointer;font-size:11px"><i class="fas fa-times"></i></button></div>';
            });
            h += '<button class="b-set-btn-sm" style="font-size:11px;margin-top:2px" onclick="PricingTableV2.addF(' + i + ')"><i class="fas fa-plus"></i> Feature</button></div>';
            h += '<button class="b-set-btn-sm" style="color:#ef4444;margin-top:6px" onclick="PricingTableV2.rmPlan(' + i + ')"><i class="fas fa-trash"></i> Entfernen</button>';
            h += '</div></details>';
        });
        h += '<button class="b-set-btn-sm" onclick="PricingTableV2.addPlan()"><i class="fas fa-plus"></i> Paket</button></div>';
        panel.innerHTML = h;
    };

    function colF(l, v, k) {
        var cv = (v || '#8b5cf6'); if (cv.length === 9) cv = cv.substring(0, 7);
        return '<div class="b-set-group"><label>' + l + '</label><div style="display:flex;gap:4px"><input type="color" value="' + cv + '" style="width:36px;height:28px;flex-shrink:0" onchange="PricingTableV2.updC(\'' + k + '\',this.value)"><input type="text" value="' + esc(v || '') + '" style="flex:1" onchange="PricingTableV2.updC(\'' + k + '\',this.value)"></div></div>';
    }
    function inF(l, v, i, k) { return '<input type="text" value="' + esc(v || '') + '" placeholder="' + l + '" style="margin-bottom:4px;font-size:12px;padding:5px 8px" onchange="PricingTableV2.updP(' + i + ',\'' + k + '\',this.value)">'; }
    function inF2(l, v, i, k, w) { return '<input type="text" value="' + esc(v || '') + '" placeholder="' + l + '" style="width:' + w + ';font-size:12px;padding:5px 8px;margin-bottom:4px" onchange="PricingTableV2.updP(' + i + ',\'' + k + '\',this.value)">'; }

    function getEl() { var c = S._cur; if (!c) return null; var d = LPBuilder.getData(); return d.sections[c.si] && d.sections[c.si].columns[c.ci] && d.sections[c.si].columns[c.ci].elements[c.ei]; }
    function refresh() { var c = S._cur; if (!c) return; LPBuilder.render(); S.showElement(c.el, c.si, c.ci, c.ei); }

    window.PricingTableV2 = {
        updC: function(k, v) { var el = getEl(); if (el) { el.content[k] = v; refresh(); } },
        updP: function(i, k, v) { var el = getEl(); if (el && el.content.plans[i]) { el.content.plans[i][k] = v; refresh(); } },
        addPlan: function() { var el = getEl(); if (el) { el.content.plans.push({ name: 'Neu', price: '0', currency: '\u20ac', period: '/Mo', features: ['Feature'], btn_text: 'Waehlen', btn_url: '#', highlight: false, badge: '', original_price: '', guarantee: '', description: '' }); refresh(); } },
        rmPlan: function(i) { var el = getEl(); if (el) { el.content.plans.splice(i, 1); refresh(); } },
        updF: function(pi, fi, v) { var el = getEl(); if (el && el.content.plans[pi]) { el.content.plans[pi].features[fi] = v; LPBuilder.render(); } },
        addF: function(pi) { var el = getEl(); if (el && el.content.plans[pi]) { el.content.plans[pi].features.push('Neues Feature'); refresh(); } },
        rmF: function(pi, fi) { var el = getEl(); if (el && el.content.plans[pi]) { el.content.plans[pi].features.splice(fi, 1); refresh(); } }
    };
})();
