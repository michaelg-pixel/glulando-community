/**
 * glulando.de — Visual Page Builder Elements v1.3
 * FAQ: 3 Varianten (stacked_cards, divider, accent_bar)
 */
window.LPBuilderElements = (function() {

    function create(type) {
        const id = 'e_' + Math.random().toString(36).substr(2, 6);
        const defaults = {
            headline:    { content: { text: 'Neue Überschrift', tag: 'h2', html: '' }, styles: { fontSize: '32px', fontWeight: '700', textAlign: 'center', color: '' } },
            text:        { content: { html: '<p>Text hier eingeben...</p>' }, styles: { fontSize: '16px', textAlign: 'left' } },
            image:       { content: { src: '', alt: '', borderRadius: '8px' }, styles: { maxWidth: '100%', height: '', objectFit: 'cover', textAlign: 'center' } },
            button:      { content: { text: 'Jetzt starten', url: '#', subtext: '' }, styles: { bgColor: '', color: '#ffffff', fontSize: '18px', padding: '14px 32px', borderRadius: '12px', textAlign: 'center', btnWidth: 'auto' } },
            video:       { content: { video_id: '', video_type: 'youtube', video_url: '', embedUrl: '' }, styles: {} },
            divider:     { content: {}, styles: { color: '#e2e8f0', thickness: '1', margin: '24px 0' } },
            spacer:      { content: { height: '40px' }, styles: {} },
            list:        { content: { items: ['Vorteil 1', 'Vorteil 2', 'Vorteil 3'], icon: '✓' }, styles: {} },
            testimonial: { content: { quote: 'Tolles Produkt!', author: 'Max M.', role: 'Kunde', rating: 5 }, styles: {} },
            price_box:   { content: { price: '47', currency: '€', label: 'Einmalzahlung', button_text: 'Jetzt kaufen', features: ['Feature 1','Feature 2','Feature 3'], badge: '' }, styles: {} },
            faq:         { content: { items: [{ q: 'Frage 1?', a: 'Antwort 1' }, { q: 'Frage 2?', a: 'Antwort 2' }], variant: 'stacked_cards' }, styles: {} },
            countdown:   { content: { mode: 'evergreen', duration: 15, label: 'Angebot endet in:', expired_text: 'Abgelaufen' }, styles: {} },
            icon:        { content: { icon: 'fa-star', text: '', size: '48px' }, styles: { color: '', textAlign: 'center' } },
            html:        { content: { html: '<!-- Custom HTML -->' }, styles: {} },
            columns:     { content: {}, styles: {} },
        };
        const d = defaults[type] || { content: {}, styles: {} };
        return { id, type, content: { ...d.content }, styles: { ...d.styles } };
    }

    function render(el) {
        const t = el.type, c = el.content || {}, s = el.styles || {};
        switch (t) {
            case 'headline': return rHeadline(el);
            case 'text': return rText(el);
            case 'image': return rImage(c, s);
            case 'button': return rButton(c, s);
            case 'video': return rVideo(c);
            case 'divider': return '<hr style="border:none;border-top:' + (s.thickness||1) + 'px solid ' + (s.color||'#e2e8f0') + ';margin:' + (s.margin||'16px 0') + '">';
            case 'spacer': return '<div style="height:' + (c.height||'40px') + ';background:repeating-linear-gradient(45deg,transparent,transparent 5px,rgba(139,92,246,0.05) 5px,rgba(139,92,246,0.05) 10px);border-radius:4px;display:flex;align-items:center;justify-content:center;color:#94a3b8;font-size:11px">' + (c.height||'40px') + '</div>';
            case 'list': return rList(c);
            case 'testimonial': return rTestimonial(c);
            case 'price_box': return rPriceBox(c, s);
            case 'faq': return rFaq(c);
            case 'countdown': return rCountdown(c);
            case 'icon': return rIcon(c, s);
            case 'html': return '<div style="padding:12px;background:#f1f5f9;border-radius:8px;font-family:monospace;font-size:12px;color:#64748b"><i class="fas fa-code"></i> HTML Block</div>';
            default: return '<div style="padding:12px;color:#94a3b8"><i class="fas fa-puzzle-piece"></i> ' + t + '</div>';
        }
    }

    function rHeadline(el) {
        var c = el.content, s = el.styles || {};
        var tag = c.tag || 'h2';
        var text = c.html || esc(c.text || 'Ueberschrift');
        var style = 'font-size:' + (s.fontSize||'32px') + ';font-weight:' + (s.fontWeight||'700') + ';text-align:' + (s.textAlign||'center') + ';color:' + (s.color||'inherit') + ';line-height:1.2;outline:none';
        return '<' + tag + ' contenteditable="true" style="' + style + '" data-field="text" onblur="LPBuilderElements.onEdit(this)" onfocus="this.dataset.orig=this.innerHTML">' + text + '</' + tag + '>';
    }

    function rText(el) {
        var c = el.content, s = el.styles || {};
        var html = c.html || '<p>Text eingeben...</p>';
        var style = 'font-size:' + (s.fontSize||'16px') + ';text-align:' + (s.textAlign||'left') + ';color:' + (s.color||'inherit') + ';outline:none;line-height:1.7';
        return '<div contenteditable="true" style="' + style + '" data-field="html" onblur="LPBuilderElements.onEdit(this)">' + html + '</div>';
    }

    function rImage(c, s) {
        if (c.src) {
            var mw = s.maxWidth || '100%', h = s.height || 'auto', fit = s.objectFit || 'cover', align = s.textAlign || 'center';
            var justify = align === 'left' ? 'flex-start' : align === 'right' ? 'flex-end' : 'center';
            var imgStyle = 'max-width:' + mw + ';width:100%;display:block;border-radius:' + (c.borderRadius||'8px');
            if (h && h !== 'auto' && h !== '') imgStyle += ';height:' + h + ';object-fit:' + fit;
            return '<div style="display:flex;justify-content:' + justify + '"><img src="' + esc(c.src) + '" alt="' + esc(c.alt||'') + '" style="' + imgStyle + '"></div>';
        }
        return '<div style="border:2px dashed #cbd5e1;border-radius:12px;padding:32px;text-align:center;color:#94a3b8;cursor:pointer"><i class="fas fa-cloud-upload-alt" style="font-size:24px;margin-bottom:8px;display:block"></i><span style="font-size:13px">Bild hochladen oder URL</span></div>';
    }

    function rButton(c, s) {
        var bg = s.bgColor || 'var(--primary, #8b5cf6)', align = s.textAlign || 'center';
        var w = s.btnWidth === '100%' ? 'display:block;width:100%' : 'display:inline-block';
        var outline = (bg === 'transparent') ? ';border:2px solid ' + (s.color||'#8b5cf6') : '';
        return '<div style="text-align:' + align + '"><span style="' + w + ';background:' + bg + ';color:' + (s.color||'#fff') + ';padding:' + (s.padding||'14px 32px') + ';border-radius:' + (s.borderRadius||'12px') + ';font-size:' + (s.fontSize||'18px') + ';font-weight:700;cursor:default;text-align:center' + outline + '">' + esc(c.text||'Button') + '</span>'
            + (c.subtext ? '<div style="font-size:12px;color:#94a3b8;margin-top:4px;text-align:' + align + '">' + esc(c.subtext) + '</div>' : '') + '</div>';
    }

    function rVideo(c) {
        var id = c.video_id, type = c.video_type || 'youtube', url = c.video_url || c.embedUrl;
        if (!id && !url) return '<div style="border:2px dashed #cbd5e1;border-radius:12px;padding:32px;text-align:center;color:#94a3b8"><i class="fas fa-play-circle" style="font-size:32px;margin-bottom:8px;display:block"></i><span style="font-size:13px">Video-URL eingeben</span></div>';
        var src = url;
        if (id && !src) src = type === 'youtube' ? 'https://www.youtube-nocookie.com/embed/' + id + '?rel=0' : type === 'vimeo' ? 'https://player.vimeo.com/video/' + id : '';
        return '<div style="position:relative;padding-bottom:56.25%;border-radius:12px;overflow:hidden;background:#000"><iframe src="' + esc(src) + '" style="position:absolute;top:0;left:0;width:100%;height:100%" frameborder="0" allowfullscreen></iframe></div>';
    }

    function rList(c) {
        var items = c.items || [], icon = c.icon || '✓';
        return '<ul style="list-style:none;padding:0">' + items.map(function(i) {
            var txt = typeof i === 'string' ? i : (i.text || '');
            return '<li style="display:flex;align-items:start;gap:8px;margin-bottom:8px"><span style="color:var(--primary,#8b5cf6);font-weight:700;flex-shrink:0">' + icon + '</span><span>' + esc(txt) + '</span></li>';
        }).join('') + '</ul>';
    }

    function rTestimonial(c) {
        var stars = '★'.repeat(c.rating || 5) + '☆'.repeat(5 - (c.rating || 5));
        return '<div style="background:#f8fafc;border-radius:16px;padding:20px"><div style="color:#f59e0b;margin-bottom:6px;font-size:14px">' + stars + '</div><p style="font-style:italic;margin-bottom:10px;color:#475569">"' + esc(c.quote || c.text || '') + '"</p><div style="font-weight:600;font-size:14px">' + esc(c.author||'') + (c.role ? ' <span style="opacity:.5">&middot; ' + esc(c.role) + '</span>' : '') + '</div></div>';
    }

    function rPriceBox(c, s) {
        var features = (c.features || []).map(function(f) {
            var txt = typeof f === 'string' ? f : (f.text || '');
            return '<div style="display:flex;align-items:center;gap:6px;font-size:14px;padding:3px 0"><span style="color:#10b981;font-weight:700">✓</span> ' + esc(txt) + '</div>';
        }).join('');
        return '<div style="background:#f8fafc;border:2px solid #e2e8f0;border-radius:16px;padding:24px;text-align:center">'
            + (c.badge ? '<span style="background:var(--primary,#8b5cf6);color:#fff;font-size:11px;font-weight:700;padding:3px 12px;border-radius:20px;display:inline-block;margin-bottom:8px">' + esc(c.badge) + '</span>' : '')
            + '<div style="font-size:42px;font-weight:800;line-height:1">' + esc(c.price||'0') + '<span style="font-size:18px">' + esc(c.currency||'€') + '</span></div>'
            + '<div style="font-size:13px;color:#64748b;margin:4px 0 16px">' + esc(c.label||'') + '</div>'
            + '<div style="text-align:left;max-width:260px;margin:0 auto 16px">' + features + '</div>'
            + '<span style="display:inline-block;background:var(--primary,#8b5cf6);color:#fff;padding:12px 28px;border-radius:12px;font-weight:700;font-size:16px">' + esc(c.button_text||'Kaufen') + '</span></div>';
    }

    /* ─── FAQ: 3 Varianten ─── */
    function rFaq(c) {
        var v = c.variant || 'stacked_cards';
        var items = c.items || [];
        if (v === 'divider') return rFaqDivider(items);
        if (v === 'accent_bar') return rFaqAccent(items);
        return rFaqCards(items);
    }

    function rFaqCards(items) {
        return '<div style="display:flex;flex-direction:column;gap:12px">' + items.map(function(f) {
            var q = esc(f.question || f.q || '');
            var a = esc(f.answer || f.a || '');
            return '<details style="background:#fff;border-radius:12px;padding:18px 20px;box-shadow:0 1px 3px rgba(0,0,0,.08),0 1px 2px rgba(0,0,0,.06);transition:box-shadow .2s">'
                + '<summary style="font-weight:600;font-size:15px;cursor:pointer;color:#1f2937;list-style:none;display:flex;justify-content:space-between;align-items:center">'
                + '<span>' + q + '</span><span style="color:#94a3b8;font-size:18px;transition:transform .2s;flex-shrink:0;margin-left:12px">+</span></summary>'
                + '<p style="margin-top:12px;padding-top:12px;border-top:1px solid #f1f5f9;color:#64748b;font-size:14px;line-height:1.6">' + a + '</p></details>';
        }).join('') + '</div>';
    }

    function rFaqDivider(items) {
        return '<div style="border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;background:#fff">' + items.map(function(f, i) {
            var q = esc(f.question || f.q || '');
            var a = esc(f.answer || f.a || '');
            var border = i > 0 ? 'border-top:1px solid #e2e8f0;' : '';
            return '<details style="' + border + '">'
                + '<summary style="font-weight:600;font-size:15px;cursor:pointer;color:#1f2937;padding:16px 20px;list-style:none;display:flex;justify-content:space-between;align-items:center;transition:background .15s">'
                + '<span>' + q + '</span><span style="color:#94a3b8;font-size:12px;flex-shrink:0;margin-left:12px">&#9660;</span></summary>'
                + '<div style="padding:0 20px 16px;color:#64748b;font-size:14px;line-height:1.6">' + a + '</div></details>';
        }).join('') + '</div>';
    }

    function rFaqAccent(items) {
        return '<div style="display:flex;flex-direction:column;gap:10px">' + items.map(function(f) {
            var q = esc(f.question || f.q || '');
            var a = esc(f.answer || f.a || '');
            return '<details style="background:#fff;border-radius:10px;border-left:4px solid var(--primary,#8b5cf6);padding:16px 20px;box-shadow:0 1px 2px rgba(0,0,0,.05)">'
                + '<summary style="font-weight:600;font-size:15px;cursor:pointer;color:#1f2937;list-style:none;display:flex;justify-content:space-between;align-items:center">'
                + '<span>' + q + '</span><span style="color:var(--primary,#8b5cf6);font-size:18px;flex-shrink:0;margin-left:12px">&#8250;</span></summary>'
                + '<p style="margin-top:12px;color:#64748b;font-size:14px;line-height:1.6">' + a + '</p></details>';
        }).join('') + '</div>';
    }

    function rCountdown(c) {
        return '<div style="background:#1e293b;border-radius:12px;padding:16px;text-align:center;color:#fff"><div style="font-size:13px;opacity:.7;margin-bottom:8px">' + esc(c.label||'') + '</div><div style="display:flex;justify-content:center;gap:8px">'
            + ['Std','Min','Sek'].map(function(l) { return '<div><span style="display:inline-block;background:#334155;padding:8px 12px;border-radius:8px;font-family:monospace;font-size:24px;font-weight:700;min-width:48px">00</span><div style="font-size:10px;opacity:.5;margin-top:4px">' + l + '</div></div>'; }).join('<span style="font-size:24px;font-weight:700;opacity:.3;margin-top:6px">:</span>')
            + '</div></div>';
    }

    function rIcon(c, s) {
        return '<div style="text-align:' + (s.textAlign||'center') + '"><i class="fas ' + (c.icon||'fa-star') + '" style="font-size:' + (c.size||'48px') + ';color:' + (s.color||'var(--primary,#8b5cf6)') + '"></i>'
            + (c.text ? '<div style="margin-top:8px;font-size:14px">' + esc(c.text) + '</div>' : '') + '</div>';
    }

    function onEdit(el) {
        var wrap = el.closest('.b-element');
        if (!wrap) return;
        var si = +wrap.dataset.sec, ci = +wrap.dataset.col, ei = +wrap.dataset.el;
        var field = el.dataset.field || 'text';
        var value = field === 'html' ? el.innerHTML : el.textContent;
        var updates = { content: {} };
        updates.content[field] = value;
        if (field === 'text') updates.content.html = el.innerHTML;
        LPBuilder.updateElement(si, ci, ei, updates);
    }

    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

    return { create: create, render: render, onEdit: onEdit };
})();
