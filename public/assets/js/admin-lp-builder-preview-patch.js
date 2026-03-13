/**
 * glulando.de — Preview V2 Elements Patch v1.2
 * Adds order_bump + logo_bar + other V2 element rendering to preview iframe
 * v1.2 — logo_bar with image/text + variant support
 */
(function() {
    if (typeof LPBuilder === 'undefined' || !LPBuilder.openPreview) return;
    var _open = LPBuilder.openPreview;

    LPBuilder.openPreview = function() {
        _open.call(LPBuilder);
        setTimeout(function() {
            var frame = document.getElementById('builder-preview-frame');
            if (!frame) return;
            var doc = frame.contentDocument || (frame.contentWindow && frame.contentWindow.document);
            if (!doc) return;
            var placeholders = doc.querySelectorAll('div.ew');
            if (!placeholders.length) return;
            var d = LPBuilder.getData();
            if (!d || !d.sections) return;

            var elIdx = 0;
            d.sections.forEach(function(sec) {
                (sec.columns || []).forEach(function(col) {
                    (col.elements || []).forEach(function(el) {
                        if (placeholders[elIdx]) {
                            var inner = placeholders[elIdx].innerHTML;
                            if (inner.indexOf('[' + el.type + ']') >= 0) {
                                var rendered = renderV2Preview(el);
                                if (rendered) placeholders[elIdx].innerHTML = rendered;
                            }
                        }
                        elIdx++;
                    });
                });
            });

            /* Inject order_bump checkout redirect script */
            var script = doc.createElement('script');
            script.textContent = 'document.querySelectorAll("[data-ob-url]").forEach(function(cb){cb.addEventListener("change",function(){if(this.checked&&this.dataset.obUrl){window.top.location.href=this.dataset.obUrl}})});';
            doc.body.appendChild(script);
        }, 200);
    };

    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

    function renderV2Preview(el) {
        var c = el.content || {}, t = el.type;
        var fn = V2_RENDERERS[t];
        return fn ? fn(c) : null;
    }

    /* Helper: build checkbox with data-ob-url for redirect */
    function obCheckbox(c, col, size) {
        var url = c.checkout_url || '';
        return '<input type="checkbox" '+(c.checked?'checked':'')+' data-ob-url="'+esc(url)+'" style="margin-top:3px;width:'+size+'px;height:'+size+'px;accent-color:'+col+';cursor:pointer">';
    }

    var V2_RENDERERS = {
        order_bump: function(c) {
            var v = c.variant || 'minimal';
            var col = c.highlight_color || '#f59e0b';
            var p = parseFloat(c.price)||0, op = parseFloat(c.original_price)||0;
            var savings = (op > p && p > 0) ? Math.round((1 - p/op)*100) : 0;
            var badge = (c.badge_text||'').replace('{savings}', savings);
            var hasImg = !!c.image_url;
            var price = '<span style="font-weight:800;color:'+col+';font-size:20px">'+esc(c.price||'')+'&euro;</span>';
            if (c.original_price) price += ' <span style="text-decoration:line-through;color:#a8a29e;font-size:13px">'+esc(c.original_price)+'&euro;</span>';
            var benefits = (c.benefits||[]).length ? '<div style="margin-top:8px">' + (c.benefits||[]).map(function(b) {
                return '<div style="font-size:12px;color:#4b5563;padding:2px 0"><span style="color:#10b981;margin-right:5px">&#10003;</span>'+esc(b)+'</div>';
            }).join('') + '</div>' : '';
            var urgency = c.urgency_text ? '<div style="font-size:11px;color:#dc2626;font-weight:600;margin-top:6px"><i class="fas fa-bolt" style="margin-right:3px"></i>'+esc(c.urgency_text)+'</div>' : '';
            var guarantee = c.guarantee_text ? '<div style="font-size:11px;color:#64748b;margin-top:4px"><i class="fas fa-shield-alt" style="color:#10b981;margin-right:3px"></i>'+esc(c.guarantee_text)+'</div>' : '';
            var cta = c.cta_label || '';
            var img = hasImg ? '<img src="'+esc(c.image_url)+'" style="width:72px;height:72px;object-fit:cover;border-radius:10px;flex-shrink:0">' : '';

            if (v === 'minimal') {
                return '<div style="border:2px dashed '+col+';border-radius:12px;padding:16px;background:'+col+'0a">'
                    + '<label style="display:flex;gap:10px;align-items:start;cursor:pointer">'
                    + obCheckbox(c, col, 18)
                    + '<div style="flex:1"><div style="font-weight:700;font-size:15px">'+esc(c.title||'')+'</div>'
                    + '<div style="font-size:13px;color:#78716c;margin-top:2px">'+esc(c.desc||'')+'</div>'
                    + '<div style="margin-top:6px">'+price+'</div>'
                    + (cta?'<div style="font-weight:700;font-size:13px;color:'+col+';margin-top:4px">'+esc(cta)+'</div>':'')
                    + '</div></label></div>';
            }
            if (v === 'card') {
                return '<div style="border:2px solid '+col+';border-radius:16px;overflow:hidden;background:#fff">'
                    + (badge ? '<div style="background:'+col+';color:#fff;text-align:center;font-size:12px;font-weight:700;padding:6px">'+esc(badge)+'</div>' : '')
                    + '<div style="padding:16px"><label style="display:flex;gap:12px;align-items:start;cursor:pointer">'
                    + obCheckbox(c, col, 20)
                    + img + '<div style="flex:1"><div style="font-weight:700;font-size:16px">'+esc(c.title||'')+'</div>'
                    + '<div style="font-size:13px;color:#78716c;margin-top:2px">'+esc(c.desc||'')+'</div>'
                    + benefits + '<div style="margin-top:8px">'+price+'</div>'
                    + urgency + guarantee
                    + (cta?'<div style="font-weight:700;font-size:13px;color:'+col+';margin-top:4px">'+esc(cta)+'</div>':'')
                    + '</div></label></div></div>';
            }
            if (v === 'ribbon') {
                return '<div style="position:relative;border:2px solid '+col+';border-radius:16px;padding:20px;padding-top:28px;background:'+col+'08">'
                    + (badge ? '<div style="position:absolute;top:-1px;right:20px;background:'+col+';color:#fff;font-size:11px;font-weight:700;padding:4px 14px;border-radius:0 0 8px 8px">'+esc(badge)+'</div>' : '')
                    + '<label style="display:flex;gap:12px;align-items:start;cursor:pointer">'
                    + obCheckbox(c, col, 20)
                    + img + '<div style="flex:1"><div style="font-weight:700;font-size:16px">'+esc(c.title||'')+'</div>'
                    + '<div style="font-size:13px;color:#78716c;margin-top:2px">'+esc(c.desc||'')+'</div>'
                    + benefits + '<div style="margin-top:8px">'+price+'</div>'
                    + urgency + guarantee
                    + (cta?'<div style="font-weight:700;font-size:13px;color:'+col+';margin-top:4px">'+esc(cta)+'</div>':'')
                    + '</div></label></div>';
            }
            /* premium */
            var url = c.checkout_url || '';
            return '<div style="position:relative;border:2px solid '+col+';border-radius:20px;overflow:hidden;background:linear-gradient(135deg,'+col+'10,'+col+'05);'+(c.animate?'box-shadow:0 0 15px '+col+'66':'')+'">'
                + (badge ? '<div style="background:linear-gradient(135deg,'+col+','+col+'cc);color:#fff;text-align:center;font-size:13px;font-weight:700;padding:8px;letter-spacing:.5px"><i class="fas fa-fire" style="margin-right:4px"></i>'+esc(badge)+'</div>' : '')
                + '<div style="padding:20px"><label style="display:flex;gap:14px;align-items:start;cursor:pointer">'
                + '<input type="checkbox" '+(c.checked?'checked':'')+' data-ob-url="'+esc(url)+'" style="position:absolute;opacity:0;width:0;height:0">'
                + '<div style="margin-top:2px;width:24px;height:24px;border-radius:6px;border:2px solid '+col+';display:flex;align-items:center;justify-content:center;flex-shrink:0;background:'+(c.checked?col:'#fff')+'"><span style="color:#fff;font-size:12px;'+(c.checked?'':'opacity:0')+'">&#10003;</span></div>'
                + (hasImg ? '<img src="'+esc(c.image_url)+'" style="width:80px;height:80px;object-fit:cover;border-radius:12px;flex-shrink:0;border:2px solid '+col+'33">' : '')
                + '<div style="flex:1"><div style="font-weight:800;font-size:17px;line-height:1.3">'+esc(c.title||'')+'</div>'
                + '<div style="font-size:13px;color:#64748b;margin-top:4px;line-height:1.4">'+esc(c.desc||'')+'</div>'
                + benefits
                + '<div style="margin-top:10px;display:flex;align-items:center;gap:8px;flex-wrap:wrap">'+price
                + (savings > 0 ? ' <span style="background:#dcfce7;color:#15803d;font-size:11px;font-weight:700;padding:2px 8px;border-radius:6px">-'+savings+'%</span>' : '')
                + '</div>'
                + urgency + guarantee
                + (cta ? '<div style="margin-top:10px;background:'+col+';color:#fff;text-align:center;padding:10px 16px;border-radius:10px;font-weight:700;font-size:14px">'+esc(cta)+'</div>' : '')
                + '</div></label></div></div>';
        },
        email_optin: function(c) {
            return '<div style="background:#f8fafc;border-radius:16px;padding:24px;text-align:center">'
                + '<div style="font-size:20px;font-weight:700;margin-bottom:4px">'+esc(c.headline||'')+'</div>'
                + '<div style="font-size:14px;color:#64748b;margin-bottom:16px">'+esc(c.subline||'')+'</div>'
                + '<div style="display:flex;gap:8px;max-width:400px;margin:0 auto">'
                + '<input type="email" placeholder="'+esc(c.placeholder||'')+'" style="flex:1;padding:10px 14px;border:1px solid #e2e8f0;border-radius:8px;font-size:14px">'
                + '<span style="background:'+(c.btn_color||'#8b5cf6')+';color:#fff;padding:10px 20px;border-radius:8px;font-weight:600;font-size:14px;white-space:nowrap">'+esc(c.btn_text||'')+'</span>'
                + '</div></div>';
        },
        trust_badges: function(c) {
            return '<div style="display:flex;justify-content:center;gap:24px;flex-wrap:wrap;padding:16px 0">'
                + (c.badges||[]).map(function(b){return '<div style="text-align:center"><i class="fas '+esc(b.icon||'fa-check')+'" style="font-size:24px;color:#10b981;margin-bottom:4px;display:block"></i><span style="font-size:12px;color:#64748b">'+esc(b.label||'')+'</span></div>';}).join('')+'</div>';
        },
        alert_box: function(c) {
            var colors = { info:['#dbeafe','#1d4ed8','fa-info-circle'], warning:['#fef3c7','#92400e','fa-exclamation-triangle'], success:['#d1fae5','#065f46','fa-check-circle'], error:['#fee2e2','#991b1b','fa-times-circle'] };
            var col = colors[c.type||'info']||colors.info;
            return '<div style="background:'+col[0]+';color:'+col[1]+';border-radius:12px;padding:14px 16px;display:flex;align-items:start;gap:10px">'
                + '<i class="fas '+col[2]+'" style="margin-top:2px"></i><div style="flex:1;font-size:14px">'+esc(c.text||'')+'</div></div>';
        },
        logo_bar: function(c) {
            var logos = c.logos || [];
            var v = c.variant || 'default';
            var f = v === 'grayscale' ? 'filter:grayscale(1);opacity:.6;' : v === 'dark' ? 'filter:brightness(0);opacity:.5;' : 'opacity:.7;';
            var h = '<div style="text-align:center;padding:20px 0">';
            if (c.headline) h += '<div style="font-size:12px;text-transform:uppercase;letter-spacing:2px;color:#94a3b8;margin-bottom:16px">' + esc(c.headline) + '</div>';
            h += '<div style="display:flex;justify-content:center;align-items:center;gap:28px;flex-wrap:wrap">';
            logos.forEach(function(l) {
                var ll = typeof l === 'string' ? l : (l.label || '');
                var ls = (typeof l === 'object' && l.src) ? l.src : '';
                if (ls) {
                    h += '<img src="' + esc(ls) + '" alt="' + esc(ll) + '" style="height:36px;max-width:130px;object-fit:contain;' + f + '">';
                } else {
                    h += '<div style="background:#f1f5f9;border-radius:8px;padding:10px 24px;font-size:14px;font-weight:700;color:#64748b;' + f + '">' + esc(ll) + '</div>';
                }
            });
            h += '</div></div>';
            return h;
        }
    };
})();