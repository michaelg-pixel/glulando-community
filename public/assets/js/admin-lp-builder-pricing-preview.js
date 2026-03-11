/**
 * glulando.de — Pricing Toggle + PriceBox Preview Patch v1.1
 * Renders working toggle + price_box with full color/animation support in preview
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
                        idx++;
                    });
                });
            });
            if (hasToggle) injectToggleJS(doc);
            injectAnimCSS(doc);
        }, 300);
    };

    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

    function renderToggle(c) {
        var isY = c.default_mode === 'yearly';
        var badge = c.save_badge ? '<span style="background:#10b981;color:#fff;font-size:11px;font-weight:700;padding:3px 10px;border-radius:20px;margin-left:8px">' + esc(c.save_badge) + '</span>' : '';
        return '<div class="pricing-toggle-wrap" data-mode="' + (isY ? 'yearly' : 'monthly') + '" style="display:flex;align-items:center;justify-content:center;gap:12px;padding:20px 0;cursor:pointer;user-select:none">'
            + '<span class="pt-l" style="font-size:15px;font-weight:' + (isY ? '400' : '700') + ';color:' + (isY ? '#94a3b8' : '#1f2937') + ';transition:all .3s">' + esc(c.label_left || 'Monatlich') + '</span>'
            + '<div class="pt-track" style="width:52px;height:28px;border-radius:14px;background:' + (isY ? 'var(--primary,#8b5cf6)' : '#cbd5e1') + ';position:relative;transition:background .3s">'
            + '<div class="pt-knob" style="width:22px;height:22px;border-radius:50%;background:#fff;position:absolute;top:3px;' + (isY ? 'right:3px;left:auto' : 'left:3px') + ';box-shadow:0 1px 4px rgba(0,0,0,.2);transition:all .3s"></div></div>'
            + '<span class="pt-r" style="font-size:15px;font-weight:' + (isY ? '700' : '400') + ';color:' + (isY ? '#1f2937' : '#94a3b8') + ';transition:all .3s">' + esc(c.label_right || 'Jaehrlich') + badge + '</span></div>';
    }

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
