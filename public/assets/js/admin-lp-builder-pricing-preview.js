/**
 * glulando.de — Pricing Toggle + PriceBox + PricingTable Preview Patch v1.2
 * Renders working toggle, price_box, pricing_table in preview
 */
(function() {
    if (typeof LPBuilder === 'undefined') return;
    var _open = LPBuilder.openPreview;
    if (!_open) return;

    LPBuilder.openPreview = function() {
        _open.call(this);
        setTimeout(function() {
            var frame = document.getElementById('builder-preview-frame');
            if (!frame) return;
            var doc = frame.contentDocument || (frame.contentWindow && frame.contentWindow.document);
            if (!doc) return;
            var d = LPBuilder.getData();
            if (!d || !d.sections) return;

            var ewDivs = doc.querySelectorAll('.ew');
            var idx = 0, hasToggle = false;
            d.sections.forEach(function(sec) {
                (sec.columns || []).forEach(function(col) {
                    (col.elements || []).forEach(function(el) {
                        if (el.type === 'pricing_toggle' && ewDivs[idx]) {
                            ewDivs[idx].innerHTML = renderToggle(el.content || {});
                            hasToggle = true;
                        }
                        if (el.type === 'price_box' && ewDivs[idx]) {
                            ewDivs[idx].innerHTML = renderPB(el.content || {}, el.styles || {});
                        }
                        if (el.type === 'pricing_table' && ewDivs[idx]) {
                            ewDivs[idx].innerHTML = renderPT(el.content || {});
                        }
                        idx++;
                    });
                });
            });
            if (hasToggle) injectToggleJS(doc);
            injectAnimCSS(doc);
        }, 300);
    };

    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

    // ─── Pricing Table V2 ───
    function renderPT(c) {
        var plans = c.plans || [], v = c.variant || 'modern';
        var ac = c.accentColor || '#8b5cf6', bg = c.bgColor || '#fff', txt = c.textColor || '#1f2937', btnTxt = c.btnTextColor || '#fff';
        var css = '<style>.pt2-pv{display:grid;grid-template-columns:repeat(' + plans.length + ',1fr);gap:16px;align-items:stretch}'
            + '@media(max-width:768px){.pt2-pv{grid-template-columns:1fr!important}}</style>';
        return css + '<div class="pt2-pv">' + plans.map(function(p) {
            if (v === 'minimal') return ptMinimal(p, ac, bg, txt, btnTxt);
            if (v === 'glass') return ptGlass(p, ac, txt, btnTxt);
            return ptModern(p, ac, bg, txt, btnTxt);
        }).join('') + '</div>';
    }
    function ptFeats(feats, color, checkBg) {
        return (feats || []).map(function(f) {
            var t = typeof f === 'string' ? f : (f.text || '');
            return '<div style="display:flex;align-items:center;gap:8px;padding:6px 0;font-size:13px;color:' + color + '">'
                + '<span style="width:18px;height:18px;border-radius:50%;background:' + checkBg + ';color:#fff;display:flex;align-items:center;justify-content:center;font-size:10px;flex-shrink:0">\u2713</span>'
                + '<span>' + esc(t) + '</span></div>';
        }).join('');
    }
    function ptModern(p, ac, bg, txt, btnTxt) {
        var hl = p.highlight;
        var cBg = hl ? 'linear-gradient(135deg,' + ac + ',' + ac + 'cc)' : bg;
        var cTxt = hl ? '#fff' : txt, bBg = hl ? '#fff' : ac, bC = hl ? ac : btnTxt;
        var border = hl ? 'none' : '1px solid #e2e8f0', shadow = hl ? '0 8px 30px ' + ac + '40' : '0 1px 6px rgba(0,0,0,.06)';
        var scale = hl ? 'transform:scale(1.03);z-index:2;' : '';
        var h = '<div style="background:' + cBg + ';color:' + cTxt + ';border-radius:20px;overflow:hidden;border:' + border + ';box-shadow:' + shadow + ';' + scale + 'display:flex;flex-direction:column">';
        if (p.badge) h += '<div style="background:' + (hl ? 'rgba(255,255,255,.2)' : ac) + ';color:' + (hl ? '#fff' : btnTxt) + ';text-align:center;padding:8px;font-size:11px;font-weight:700;letter-spacing:1px;text-transform:uppercase">' + esc(p.badge) + '</div>';
        h += '<div style="padding:28px 24px;flex:1;display:flex;flex-direction:column">';
        h += '<div style="font-weight:700;font-size:17px;margin-bottom:4px">' + esc(p.name || '') + '</div>';
        if (p.description) h += '<div style="font-size:13px;opacity:.7;margin-bottom:12px">' + esc(p.description) + '</div>';
        if (p.original_price) h += '<div style="font-size:15px;text-decoration:line-through;opacity:.5">' + esc(p.original_price) + ' ' + esc(p.currency || '\u20ac') + '</div>';
        h += '<div style="font-size:40px;font-weight:800;line-height:1;margin:8px 0">' + esc(p.price || '0') + ' <span style="font-size:14px;font-weight:600;opacity:.7">' + esc((p.currency || '\u20ac') + (p.period || '')) + '</span></div>';
        h += '<div style="margin:16px 0;text-align:left;flex:1">' + ptFeats(p.features, cTxt, hl ? 'rgba(255,255,255,.3)' : ac) + '</div>';
        h += '<a href="' + esc(p.btn_url || '#') + '" style="display:block;text-align:center;padding:12px 24px;border-radius:12px;font-weight:700;font-size:15px;background:' + bBg + ';color:' + bC + ';text-decoration:none">' + esc(p.btn_text || 'Waehlen') + '</a>';
        if (p.guarantee) h += '<div style="text-align:center;font-size:11px;opacity:.6;margin-top:8px"><i class="fas fa-shield-alt"></i> ' + esc(p.guarantee) + '</div>';
        h += '</div></div>';
        return h;
    }
    function ptMinimal(p, ac, bg, txt, btnTxt) {
        var hl = p.highlight, border = hl ? '2px solid ' + ac : '1px solid #e2e8f0';
        var h = '<div style="background:' + bg + ';color:' + txt + ';border-radius:16px;overflow:hidden;border:' + border + ';display:flex;flex-direction:column">';
        if (p.badge) h += '<div style="background:' + ac + ';color:' + btnTxt + ';text-align:center;padding:6px;font-size:11px;font-weight:700;text-transform:uppercase">' + esc(p.badge) + '</div>';
        h += '<div style="padding:24px 20px;flex:1;display:flex;flex-direction:column">';
        h += '<div style="font-weight:700;font-size:16px">' + esc(p.name || '') + '</div>';
        if (p.description) h += '<div style="font-size:12px;color:#64748b;margin-top:2px">' + esc(p.description) + '</div>';
        if (p.original_price) h += '<div style="font-size:14px;text-decoration:line-through;color:#94a3b8;margin-top:8px">' + esc(p.original_price) + esc(p.currency || '\u20ac') + '</div>';
        h += '<div style="font-size:36px;font-weight:800;margin:10px 0;color:' + ac + '">' + esc(p.price || '0') + '<span style="font-size:13px;font-weight:500;color:#64748b"> ' + esc((p.currency || '\u20ac') + (p.period || '')) + '</span></div>';
        h += '<div style="margin:12px 0;flex:1;border-top:1px solid #f1f5f9;padding-top:12px">' + ptFeats(p.features, txt, ac) + '</div>';
        h += '<a href="' + esc(p.btn_url || '#') + '" style="display:block;text-align:center;padding:11px 20px;border-radius:10px;font-weight:700;font-size:14px;background:' + (hl ? ac : 'transparent') + ';color:' + (hl ? btnTxt : ac) + ';border:2px solid ' + ac + ';text-decoration:none">' + esc(p.btn_text || 'Waehlen') + '</a>';
        if (p.guarantee) h += '<div style="text-align:center;font-size:11px;color:#94a3b8;margin-top:8px"><i class="fas fa-shield-alt" style="color:#10b981"></i> ' + esc(p.guarantee) + '</div>';
        h += '</div></div>';
        return h;
    }
    function ptGlass(p, ac, txt, btnTxt) {
        var hl = p.highlight;
        var glassBg = hl ? 'linear-gradient(135deg,' + ac + '22,' + ac + '11)' : 'rgba(255,255,255,.6)';
        var border = '1px solid ' + (hl ? ac + '44' : 'rgba(255,255,255,.3)');
        var shadow = hl ? '0 8px 32px ' + ac + '20' : '0 4px 16px rgba(0,0,0,.04)';
        var h = '<div style="background:' + glassBg + ';color:' + txt + ';border-radius:20px;overflow:hidden;border:' + border + ';box-shadow:' + shadow + ';backdrop-filter:blur(12px);-webkit-backdrop-filter:blur(12px);display:flex;flex-direction:column">';
        if (p.badge) h += '<div style="background:' + ac + '22;color:' + ac + ';text-align:center;padding:6px;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:1px">' + esc(p.badge) + '</div>';
        h += '<div style="padding:28px 24px;flex:1;display:flex;flex-direction:column">';
        h += '<div style="font-weight:700;font-size:17px">' + esc(p.name || '') + '</div>';
        if (p.description) h += '<div style="font-size:12px;opacity:.6;margin-top:2px">' + esc(p.description) + '</div>';
        if (p.original_price) h += '<div style="font-size:14px;text-decoration:line-through;opacity:.4;margin-top:8px">' + esc(p.original_price) + esc(p.currency || '\u20ac') + '</div>';
        h += '<div style="font-size:40px;font-weight:800;margin:8px 0;line-height:1">' + esc(p.price || '0') + '<span style="font-size:14px;font-weight:500;opacity:.6"> ' + esc((p.currency || '\u20ac') + (p.period || '')) + '</span></div>';
        h += '<div style="margin:16px 0;flex:1">' + ptFeats(p.features, txt, ac) + '</div>';
        h += '<a href="' + esc(p.btn_url || '#') + '" style="display:block;text-align:center;padding:12px 24px;border-radius:12px;font-weight:700;font-size:15px;background:' + ac + ';color:' + btnTxt + ';text-decoration:none">' + esc(p.btn_text || 'Waehlen') + '</a>';
        if (p.guarantee) h += '<div style="text-align:center;font-size:11px;opacity:.5;margin-top:8px"><i class="fas fa-shield-alt"></i> ' + esc(p.guarantee) + '</div>';
        h += '</div></div>';
        return h;
    }

    // ─── Pricing Toggle ───
    function renderToggle(c) {
        var isY = c.default_mode === 'yearly';
        var badge = c.save_badge ? '<span style="background:#10b981;color:#fff;font-size:11px;font-weight:700;padding:3px 10px;border-radius:20px;margin-left:8px">' + esc(c.save_badge) + '</span>' : '';
        return '<div class="pricing-toggle-wrap" data-mode="' + (isY ? 'yearly' : 'monthly') + '" style="display:flex;align-items:center;justify-content:center;gap:12px;padding:20px 0;cursor:pointer;user-select:none">'
            + '<span class="pt-l" style="font-size:15px;font-weight:' + (isY ? '400' : '700') + ';color:' + (isY ? '#94a3b8' : '#1f2937') + ';transition:all .3s">' + esc(c.label_left || 'Monatlich') + '</span>'
            + '<div class="pt-track" style="width:52px;height:28px;border-radius:14px;background:' + (isY ? 'var(--primary,#8b5cf6)' : '#cbd5e1') + ';position:relative;transition:background .3s">'
            + '<div class="pt-knob" style="width:22px;height:22px;border-radius:50%;background:#fff;position:absolute;top:3px;' + (isY ? 'right:3px;left:auto' : 'left:3px') + ';box-shadow:0 1px 4px rgba(0,0,0,.2);transition:all .3s"></div></div>'
            + '<span class="pt-r" style="font-size:15px;font-weight:' + (isY ? '700' : '400') + ';color:' + (isY ? '#1f2937' : '#94a3b8') + ';transition:all .3s">' + esc(c.label_right || 'Jaehrlich') + badge + '</span></div>';
    }

    // ─── Price Box (single) ───
    function renderPB(c, s) {
        c.price_monthly = c.price_monthly || c.price || '0';
        c.price_yearly = c.price_yearly || c.price || '0';
        var hl = c.highlight;
        var bg = s.bgColor || '#fff', txt = s.textColor || '#1f2937';
        var priceCol = s.priceColor || (hl ? 'var(--primary,#8b5cf6)' : txt);
        var btnCol = s.btnColor || (hl ? 'var(--primary,#8b5cf6)' : '#1e293b');
        var btnTxt = s.btnTextColor || '#fff';
        var badgeCol = s.badgeColor || (hl ? 'var(--primary,#8b5cf6)' : '#1e293b');
        var borderCol = s.borderColor || (hl ? 'var(--primary,#8b5cf6)' : '#e2e8f0');
        var checkCol = s.priceColor || (hl ? 'var(--primary,#8b5cf6)' : '#10b981');
        var shadow = hl ? '0 8px 40px rgba(139,92,246,.15)' : '0 1px 8px rgba(0,0,0,.06)';
        var scale = hl ? 'transform:scale(1.04);z-index:2;' : '';
        var anim = '';
        if (hl && c.hl_animation && c.hl_animation !== 'none') {
            var ANIMS = { pulse: 'pb-pulse 2s infinite', glow: 'pb-glow 2s infinite', float: 'pb-float 3s ease-in-out infinite', bounce: 'pb-bounce 2s infinite' };
            anim = 'animation:' + (ANIMS[c.hl_animation] || '') + ';';
        }
        var features = (c.features || []).map(function(f) {
            var t = typeof f === 'string' ? f : (f.text || '');
            return '<div style="display:flex;align-items:center;gap:8px;padding:8px 0;border-bottom:1px solid rgba(0,0,0,.05);font-size:14px;color:' + txt + '">'
                + '<span style="width:20px;height:20px;border-radius:50%;background:' + checkCol + ';color:#fff;display:flex;align-items:center;justify-content:center;font-size:11px;flex-shrink:0">\u2713</span>'
                + '<span>' + esc(t) + '</span></div>';
        }).join('');
        var da = ' data-price-monthly="' + esc(c.price_monthly) + '" data-price-yearly="' + esc(c.price_yearly) + '"'
            + ' data-orig-monthly="' + esc(c.original_price_monthly || '') + '" data-orig-yearly="' + esc(c.original_price_yearly || '') + '"'
            + ' data-period-monthly="' + esc(c.period_monthly || '/Monat') + '" data-period-yearly="' + esc(c.period_yearly || '/Monat') + '"'
            + ' data-currency="' + esc(c.currency || '\u20AC') + '"';
        var html = '<div class="pb-card"' + da + ' style="background:' + bg + ';border-radius:20px;overflow:hidden;box-shadow:' + shadow + ';border:2px solid ' + borderCol + ';position:relative;' + scale + anim + '">';
        if (c.badge) html += '<div style="background:' + badgeCol + ';color:#fff;text-align:center;padding:8px;font-size:12px;font-weight:700;letter-spacing:1px;text-transform:uppercase">' + esc(c.badge) + '</div>';
        html += '<div style="padding:28px 24px;text-align:center">';
        if (c.title) html += '<div style="font-size:18px;font-weight:700;color:' + txt + ';margin-bottom:12px">' + esc(c.title) + '</div>';
        if (c.original_price) html += '<div class="pb-orig" style="font-size:16px;color:#94a3b8;text-decoration:line-through;margin-bottom:2px">' + esc(c.original_price) + esc(c.currency || '\u20AC') + '</div>';
        html += '<span class="pb-price" style="font-size:48px;font-weight:800;color:' + priceCol + ';line-height:1;transition:all .3s">'
            + esc(c.price || '0') + '<span style="font-size:20px;font-weight:600">' + esc(c.currency || '\u20AC') + '</span></span>';
        html += '<div class="pb-period" style="font-size:13px;color:#64748b;margin:4px 0 20px">' + esc(c.period || '') + '</div>';
        html += '<div style="text-align:left;margin-bottom:20px">' + features + '</div>';
        html += '<a href="' + esc(c.button_url || '#') + '" style="display:block;background:' + btnCol + ';color:' + btnTxt + ';padding:14px 28px;border-radius:12px;font-weight:700;font-size:16px;text-align:center;text-decoration:none">' + esc(c.button_text || 'Kaufen') + '</a>';
        if (c.guarantee) html += '<div style="display:flex;align-items:center;justify-content:center;gap:6px;margin-top:12px;font-size:12px;color:#94a3b8"><i class="fas fa-shield-alt" style="color:#10b981"></i> ' + esc(c.guarantee) + '</div>';
        html += '</div></div>';
        return html;
    }

    function injectAnimCSS(doc) {
        var style = doc.createElement('style');
        style.textContent = '@keyframes pb-pulse{0%,100%{transform:scale(1.04)}50%{transform:scale(1.08)}}'
            + '@keyframes pb-glow{0%,100%{box-shadow:0 0 8px rgba(139,92,246,.3)}50%{box-shadow:0 0 30px rgba(139,92,246,.6),0 0 60px rgba(139,92,246,.2)}}'
            + '@keyframes pb-float{0%,100%{transform:translateY(0) scale(1.04)}50%{transform:translateY(-8px) scale(1.04)}}'
            + '@keyframes pb-bounce{0%,100%{transform:translateY(0) scale(1.04)}40%{transform:translateY(-10px) scale(1.04)}60%{transform:translateY(-5px) scale(1.04)}}';
        doc.head.appendChild(style);
    }

    function injectToggleJS(doc) {
        var script = doc.createElement('script');
        script.textContent = '(function(){'
            + 'document.querySelectorAll(".pricing-toggle-wrap").forEach(function(wrap){'
            + 'wrap.addEventListener("click",function(){'
            + 'var mode=wrap.dataset.mode==="monthly"?"yearly":"monthly";wrap.dataset.mode=mode;'
            + 'var knob=wrap.querySelector(".pt-knob"),track=wrap.querySelector(".pt-track"),ll=wrap.querySelector(".pt-l"),rr=wrap.querySelector(".pt-r");'
            + 'if(mode==="yearly"){knob.style.left="auto";knob.style.right="3px";track.style.background="var(--primary,#8b5cf6)";ll.style.fontWeight="400";ll.style.color="#94a3b8";rr.style.fontWeight="700";rr.style.color="#1f2937"}'
            + 'else{knob.style.right="auto";knob.style.left="3px";track.style.background="#cbd5e1";ll.style.fontWeight="700";ll.style.color="#1f2937";rr.style.fontWeight="400";rr.style.color="#94a3b8"}'
            + 'document.querySelectorAll(".pb-card").forEach(function(card){'
            + 'var cap=mode.charAt(0).toUpperCase()+mode.slice(1);'
            + 'var p=card.dataset["price"+cap]||"0",o=card.dataset["orig"+cap]||"",per=card.dataset["period"+cap]||"",cur=card.dataset.currency||"\u20AC";'
            + 'var pe=card.querySelector(".pb-price");if(pe){pe.innerHTML=p+"<span style=\\"font-size:20px;font-weight:600\\">"+cur+"</span>";pe.style.transform="scale(1.1)";setTimeout(function(){pe.style.transform=""},200)}'
            + 'var oe=card.querySelector(".pb-orig");if(oe){if(o){oe.textContent=o+cur;oe.style.display="block"}else oe.style.display="none"}'
            + 'var pre=card.querySelector(".pb-period");if(pre)pre.textContent=per'
            + '})})})})()';
        doc.body.appendChild(script);
    }
})();
