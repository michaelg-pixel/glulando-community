/**
 * glulando.de — Visual Page Builder Elements v2.0
 * v2.0 — email_optin + star_rating inline im render() switch
 * v1.9: FAQ v2 — 5 variants, box_bg, accent_color, first_open
 */
window.LPBuilderElements = (function() {

    function dk() { return document.body.classList.contains('dark'); }
    function bg1() { return dk() ? '#0f172a' : '#fff'; }
    function bg2() { return dk() ? '#1e293b' : '#f8fafc'; }
    function tx1() { return dk() ? '#e2e8f0' : '#1f2937'; }
    function tx2() { return dk() ? '#94a3b8' : '#64748b'; }
    function tx3() { return dk() ? '#cbd5e1' : '#475569'; }
    function bd1() { return dk() ? '#334155' : '#e2e8f0'; }
    function bd2() { return dk() ? '#475569' : '#cbd5e1'; }
    function ph() { return dk() ? '#64748b' : '#94a3b8'; }

    function create(type) {
        const id = 'e_' + Math.random().toString(36).substr(2, 6);
        const defaults = {
            headline:    { content: { text: 'Neue \u00dcberschrift', tag: 'h2', html: '' }, styles: { fontSize: '32px', fontWeight: '700', textAlign: 'center', color: '' } },
            text:        { content: { html: '<p>Text hier eingeben...</p>' }, styles: { fontSize: '16px', textAlign: 'left' } },
            image:       { content: { src: '', alt: '', borderRadius: '8px' }, styles: { maxWidth: '100%', height: '', objectFit: 'cover', textAlign: 'center' } },
            button:      { content: { text: 'Jetzt starten', url: '#', subtext: '' }, styles: { bgColor: '', color: '#ffffff', fontSize: '18px', padding: '14px 32px', borderRadius: '12px', textAlign: 'center', btnWidth: 'auto' } },
            video:       { content: { video_id: '', video_type: 'youtube', video_url: '', embedUrl: '' }, styles: {} },
            divider:     { content: {}, styles: { color: '#e2e8f0', thickness: '1', margin: '24px 0' } },
            spacer:      { content: { height: '40px' }, styles: {} },
            list:        { content: { items: ['Vorteil 1', 'Vorteil 2', 'Vorteil 3'], icon: '\u2713' }, styles: {} },
            testimonial: { content: { quote: 'Tolles Produkt!', author: 'Max M.', role: 'Kunde', rating: 5 }, styles: {} },
            price_box:   { content: { price: '47', currency: '\u20ac', label: 'Einmalzahlung', button_text: 'Jetzt kaufen', features: ['Feature 1','Feature 2','Feature 3'], badge: '' }, styles: {} },
            faq:         { content: { items: [{ q: 'Frage 1?', a: 'Antwort 1' }, { q: 'Frage 2?', a: 'Antwort 2' }], variant: 'stacked_cards', box_bg: '', accent_color: '', first_open: false }, styles: {} },
            countdown:   { content: { mode: 'evergreen', variant: 'dark', layout: 'default', duration_days: 0, duration_hours: 0, duration_minutes: 15, show_days: false, label: 'Angebot endet in:', expired_action: 'text', expired_text: 'Abgelaufen' }, styles: {} },
            icon:        { content: { icon: '\u2b50', icon_type: 'emoji', text: '', size: '48px' }, styles: { color: '', textAlign: 'center' } },
            html:        { content: { html: '<!-- Custom HTML -->' }, styles: {} },
            email_optin: { content: { headline: 'Jetzt eintragen!', subline: 'Erhalte exklusive Tipps', placeholder: 'Deine E-Mail', btn_text: 'Absenden', btn_color: '#8b5cf6', name_field: false }, styles: {} },
            star_rating: { content: { rating: 4.9, count: 847, label: 'zufriedene Kunden' }, styles: {} },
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
            case 'divider': return '<hr style="border:none;border-top:' + (s.thickness||1) + 'px solid ' + (s.color||bd1()) + ';margin:' + (s.margin||'16px 0') + '">';
            case 'spacer': return '<div style="height:' + (c.height||'40px') + ';background:repeating-linear-gradient(45deg,transparent,transparent 5px,rgba(139,92,246,0.05) 5px,rgba(139,92,246,0.05) 10px);border-radius:4px;display:flex;align-items:center;justify-content:center;color:' + ph() + ';font-size:11px">' + (c.height||'40px') + '</div>';
            case 'list': return rList(c);
            case 'testimonial': return rTestimonial(c);
            case 'price_box': return rPriceBox(c, s);
            case 'faq': return rFaq(c);
            case 'countdown': return rCountdown(c);
            case 'icon': return rIcon(c, s);
            case 'html': return '<div style="padding:12px;background:' + (dk()?'#0f172a':'#f1f5f9') + ';border-radius:8px;font-family:monospace;font-size:12px;color:' + tx2() + '"><i class="fas fa-code"></i> HTML Block</div>';
            /* v2.0: email_optin inline */
            case 'email_optin': return rEmailOptin(c);
            /* v2.0: star_rating inline */
            case 'star_rating': return rStarRating(c);
            default: return '<div style="padding:12px;color:' + ph() + '"><i class="fas fa-puzzle-piece"></i> ' + t + '</div>';
        }
    }

    /* ── email_optin Canvas-Render ─────────────────── */
    function rEmailOptin(c) {
        var btnBg = c.btn_color || 'var(--primary,#8b5cf6)';
        return '<div style="background:' + bg2() + ';border:1px solid ' + bd1() + ';border-radius:16px;padding:24px;text-align:center">'
            + '<div style="font-size:18px;font-weight:700;margin-bottom:4px;color:' + tx1() + '">' + esc(c.headline||'Jetzt eintragen!') + '</div>'
            + '<div style="font-size:13px;color:' + tx2() + ';margin-bottom:14px">' + esc(c.subline||'') + '</div>'
            + (c.name_field ? '<div style="border:1px solid ' + bd1() + ';border-radius:8px;padding:9px 12px;margin-bottom:8px;font-size:13px;color:' + ph() + ';max-width:340px;margin-left:auto;margin-right:auto">Dein Name</div>' : '')
            + '<div style="display:flex;gap:8px;max-width:380px;margin:0 auto">'
            + '<div style="flex:1;border:1px solid ' + bd1() + ';border-radius:8px;padding:9px 12px;font-size:13px;color:' + ph() + '">' + esc(c.placeholder||'Deine E-Mail') + '</div>'
            + '<div style="background:' + btnBg + ';color:#fff;padding:9px 16px;border-radius:8px;font-weight:600;font-size:13px;white-space:nowrap">' + esc(c.btn_text||'Absenden') + '</div>'
            + '</div></div>';
    }

    /* ── star_rating Canvas-Render ─────────────────── */
    function rStarRating(c) {
        var rating = parseFloat(c.rating) || 4.9;
        var full = Math.floor(rating), half = (rating % 1 >= 0.5) ? 1 : 0;
        var stars = '\u2605'.repeat(full) + (half ? '\u00bd' : '') + '\u2606'.repeat(5 - full - half);
        var count = parseInt(c.count) || 0;
        return '<div style="text-align:center;padding:12px">'
            + '<div style="font-size:26px;color:#f59e0b;letter-spacing:3px">' + stars + '</div>'
            + (count || c.label ? '<div style="font-size:13px;color:' + tx2() + ';margin-top:4px"><strong style="color:' + tx1() + '">' + rating.toFixed(1) + '</strong>/5'
                + (count ? ' \u2014 ' + count.toLocaleString('de-DE') + (c.label ? ' ' + esc(c.label) : '') : '')
                + '</div>' : '')
            + '</div>';
    }

    function rHeadline(el) { var c = el.content, s = el.styles || {}; var tag = c.tag || 'h2'; var text = c.html || esc(c.text || '\u00dcberschrift'); var clr = s.color || (dk() ? '#e2e8f0' : 'inherit'); return '<' + tag + ' contenteditable="true" style="font-size:' + (s.fontSize||'32px') + ';font-weight:' + (s.fontWeight||'700') + ';text-align:' + (s.textAlign||'center') + ';color:' + clr + ';line-height:1.2;outline:none" data-field="text" onblur="LPBuilderElements.onEdit(this)" onfocus="this.dataset.orig=this.innerHTML">' + text + '</' + tag + '>'; }
    function rText(el) { var c = el.content, s = el.styles || {}; var html = c.html || '<p>Text eingeben...</p>'; var clr = s.color || (dk() ? '#cbd5e1' : 'inherit'); return '<div contenteditable="true" style="font-size:' + (s.fontSize||'16px') + ';text-align:' + (s.textAlign||'left') + ';color:' + clr + ';outline:none;line-height:1.7" data-field="html" onblur="LPBuilderElements.onEdit(this)">' + html + '</div>'; }
    function rImage(c, s) { if (c.src) { var mw = s.maxWidth || '100%', h = s.height || 'auto', fit = s.objectFit || 'cover', align = s.textAlign || 'center'; var jc = align === 'left' ? 'flex-start' : align === 'right' ? 'flex-end' : 'center'; var ist = 'max-width:' + mw + ';width:100%;display:block;border-radius:' + (c.borderRadius||'8px'); if (h && h !== 'auto' && h !== '') ist += ';height:' + h + ';object-fit:' + fit; return '<div style="display:flex;justify-content:' + jc + '"><img src="' + esc(c.src) + '" alt="' + esc(c.alt||'') + '" style="' + ist + '"></div>'; } return '<div style="border:2px dashed ' + bd2() + ';border-radius:12px;padding:32px;text-align:center;color:' + ph() + ';cursor:pointer"><i class="fas fa-cloud-upload-alt" style="font-size:24px;margin-bottom:8px;display:block"></i><span style="font-size:13px">Bild hochladen oder URL</span></div>'; }
    function rButton(c, s) { var bg = s.bgColor || 'var(--primary, #8b5cf6)', align = s.textAlign || 'center'; var w = s.btnWidth === '100%' ? 'display:block;width:100%' : 'display:inline-block'; var outline = (bg === 'transparent') ? ';border:2px solid ' + (s.color||'#8b5cf6') : ''; return '<div style="text-align:' + align + '"><span style="' + w + ';background:' + bg + ';color:' + (s.color||'#fff') + ';padding:' + (s.padding||'14px 32px') + ';border-radius:' + (s.borderRadius||'12px') + ';font-size:' + (s.fontSize||'18px') + ';font-weight:700;cursor:default;text-align:center' + outline + '">' + esc(c.text||'Button') + '</span>' + (c.subtext ? '<div style="font-size:12px;color:' + ph() + ';margin-top:4px;text-align:' + align + '">' + esc(c.subtext) + '</div>' : '') + '</div>'; }
    function rVideo(c) { var id = c.video_id, type = c.video_type || 'youtube', url = c.video_url || c.embedUrl; if (!id && !url) return '<div style="border:2px dashed ' + bd2() + ';border-radius:12px;padding:32px;text-align:center;color:' + ph() + '"><i class="fas fa-play-circle" style="font-size:32px;margin-bottom:8px;display:block"></i><span style="font-size:13px">Video-URL eingeben</span></div>'; var src = url; if (id && !src) src = type === 'youtube' ? 'https://www.youtube-nocookie.com/embed/' + id + '?rel=0' : type === 'vimeo' ? 'https://player.vimeo.com/video/' + id : ''; return '<div style="position:relative;padding-bottom:56.25%;border-radius:12px;overflow:hidden;background:#000"><iframe src="' + esc(src) + '" style="position:absolute;top:0;left:0;width:100%;height:100%" frameborder="0" allowfullscreen></iframe></div>'; }
    function rList(c) { var items = c.items || [], icon = c.icon || '\u2713'; return '<ul style="list-style:none;padding:0">' + items.map(function(i) { var txt = typeof i === 'string' ? i : (i.text || ''); return '<li style="display:flex;align-items:start;gap:8px;margin-bottom:8px;color:' + tx1() + '"><span style="color:var(--primary,#8b5cf6);font-weight:700;flex-shrink:0">' + icon + '</span><span>' + esc(txt) + '</span></li>'; }).join('') + '</ul>'; }
    function rTestimonial(c) { var stars = '\u2605'.repeat(c.rating || 5) + '\u2606'.repeat(5 - (c.rating || 5)); return '<div style="background:' + bg2() + ';border-radius:16px;padding:20px;border:1px solid ' + bd1() + '"><div style="color:#f59e0b;margin-bottom:6px;font-size:14px">' + stars + '</div><p style="font-style:italic;margin-bottom:10px;color:' + tx3() + '">\"' + esc(c.quote || c.text || '') + '\"</p><div style="font-weight:600;font-size:14px;color:' + tx1() + '">' + esc(c.author||'') + (c.role ? ' <span style="opacity:.5">&middot; ' + esc(c.role) + '</span>' : '') + '</div></div>'; }
    function rPriceBox(c, s) { var features = (c.features || []).map(function(f) { var txt = typeof f === 'string' ? f : (f.text || ''); return '<div style="display:flex;align-items:center;gap:6px;font-size:14px;padding:3px 0;color:' + tx1() + '"><span style="color:#10b981;font-weight:700">\u2713</span> ' + esc(txt) + '</div>'; }).join(''); return '<div style="background:' + bg2() + ';border:2px solid ' + bd1() + ';border-radius:16px;padding:24px;text-align:center">' + (c.badge ? '<span style="background:var(--primary,#8b5cf6);color:#fff;font-size:11px;font-weight:700;padding:3px 12px;border-radius:20px;display:inline-block;margin-bottom:8px">' + esc(c.badge) + '</span>' : '') + '<div style="font-size:42px;font-weight:800;line-height:1;color:' + tx1() + '">' + esc(c.price||'0') + '<span style="font-size:18px">' + esc(c.currency||'\u20ac') + '</span></div><div style="font-size:13px;color:' + tx2() + ';margin:4px 0 16px">' + esc(c.label||'') + '</div><div style="text-align:left;max-width:260px;margin:0 auto 16px">' + features + '</div><span style="display:inline-block;background:var(--primary,#8b5cf6);color:#fff;padding:12px 28px;border-radius:12px;font-weight:700;font-size:16px">' + esc(c.button_text||'Kaufen') + '</span></div>'; }

    function rFaq(c) { var v = c.variant || 'stacked_cards', items = c.items || []; var bbg = c.box_bg || '', acc = c.accent_color || '', fo = c.first_open || false; if (v === 'divider') return rFaqDivider(items, bbg, acc, fo); if (v === 'accent_bar') return rFaqAccent(items, bbg, acc, fo); if (v === 'bubble') return rFaqBubble(items, bbg, acc, fo); if (v === 'numbered') return rFaqNumbered(items, bbg, acc, fo); return rFaqCards(items, bbg, acc, fo); }
    function rFaqCards(items, bbg, acc, fo) { var shadow = dk() ? '0 1px 3px rgba(0,0,0,.3)' : '0 1px 3px rgba(0,0,0,.08),0 1px 2px rgba(0,0,0,.06)'; var boxBg = bbg || bg1(), iconCol = acc || ph(); return '<div style="display:flex;flex-direction:column;gap:12px">' + items.map(function(f, i) { var q = esc(f.question || f.q || ''), a = esc(f.answer || f.a || ''); var op = (fo && i === 0) ? ' open' : ''; return '<details style="background:' + boxBg + ';border-radius:12px;padding:18px 20px;box-shadow:' + shadow + ';border:1px solid ' + bd1() + '"' + op + '><summary style="font-weight:600;font-size:15px;cursor:pointer;color:' + tx1() + ';list-style:none;display:flex;justify-content:space-between;align-items:center"><span>' + q + '</span><span style="color:' + iconCol + ';font-size:18px;flex-shrink:0;margin-left:12px">+</span></summary><p style="margin-top:12px;padding-top:12px;border-top:1px solid ' + bd1() + ';color:' + tx2() + ';font-size:14px;line-height:1.6">' + a + '</p></details>'; }).join('') + '</div>'; }
    function rFaqDivider(items, bbg, acc, fo) { var boxBg = bbg || bg1(); return '<div style="border:1px solid ' + bd1() + ';border-radius:12px;overflow:hidden;background:' + boxBg + '">' + items.map(function(f, i) { var q = esc(f.question || f.q || ''), a = esc(f.answer || f.a || ''); var border = i > 0 ? 'border-top:1px solid ' + bd1() + ';' : ''; var op = (fo && i === 0) ? ' open' : ''; return '<details style="' + border + '"' + op + '><summary style="font-weight:600;font-size:15px;cursor:pointer;color:' + tx1() + ';padding:16px 20px;list-style:none;display:flex;justify-content:space-between;align-items:center"><span>' + q + '</span><span style="color:' + (acc || ph()) + ';font-size:12px;flex-shrink:0;margin-left:12px">&#9660;</span></summary><div style="padding:0 20px 16px;color:' + tx2() + ';font-size:14px;line-height:1.6">' + a + '</div></details>'; }).join('') + '</div>'; }
    function rFaqAccent(items, bbg, acc, fo) { var boxBg = bbg || bg1(), accentCol = acc || 'var(--primary,#8b5cf6)'; return '<div style="display:flex;flex-direction:column;gap:10px">' + items.map(function(f, i) { var q = esc(f.question || f.q || ''), a = esc(f.answer || f.a || ''); var op = (fo && i === 0) ? ' open' : ''; return '<details style="background:' + boxBg + ';border-radius:10px;padding:16px 20px;box-shadow:0 1px 2px rgba(0,0,0,' + (dk()?'.3':'.05') + ');border:1px solid ' + bd1() + ';border-left:4px solid ' + accentCol + '"' + op + '><summary style="font-weight:600;font-size:15px;cursor:pointer;color:' + tx1() + ';list-style:none;display:flex;justify-content:space-between;align-items:center"><span>' + q + '</span><span style="color:' + accentCol + ';font-size:18px;flex-shrink:0;margin-left:12px">&#8250;</span></summary><p style="margin-top:12px;color:' + tx2() + ';font-size:14px;line-height:1.6">' + a + '</p></details>'; }).join('') + '</div>'; }
    function rFaqBubble(items, bbg, acc, fo) { var boxBg = bbg || (dk() ? '#1e293b' : '#f0f4ff'), accentCol = acc || 'var(--primary,#8b5cf6)'; return '<div style="display:flex;flex-direction:column;gap:14px">' + items.map(function(f, i) { var q = esc(f.question || f.q || ''), a = esc(f.answer || f.a || ''); var op = (fo && i === 0) ? ' open' : ''; return '<details style="background:' + boxBg + ';border-radius:20px 20px 20px 4px;padding:18px 22px;border:1px solid ' + bd1() + '"' + op + '><summary style="font-weight:600;font-size:15px;cursor:pointer;color:' + tx1() + ';list-style:none;display:flex;justify-content:space-between;align-items:center"><span style="display:flex;align-items:center;gap:8px"><span style="color:' + accentCol + '">&#10067;</span>' + q + '</span><span style="color:' + accentCol + ';font-size:14px;flex-shrink:0;margin-left:12px">&#9662;</span></summary><p style="margin-top:12px;padding-top:12px;border-top:1px solid ' + bd1() + ';color:' + tx2() + ';font-size:14px;line-height:1.7">' + a + '</p></details>'; }).join('') + '</div>'; }
    function rFaqNumbered(items, bbg, acc, fo) { var boxBg = bbg || bg1(), accentCol = acc || 'var(--primary,#8b5cf6)'; var shadow = dk() ? '0 1px 3px rgba(0,0,0,.3)' : '0 1px 3px rgba(0,0,0,.08)'; return '<div style="display:flex;flex-direction:column;gap:12px">' + items.map(function(f, i) { var q = esc(f.question || f.q || ''), a = esc(f.answer || f.a || ''); var op = (fo && i === 0) ? ' open' : ''; return '<details style="background:' + boxBg + ';border-radius:12px;padding:16px 20px;box-shadow:' + shadow + ';border:1px solid ' + bd1() + '"' + op + '><summary style="font-weight:600;font-size:15px;cursor:pointer;color:' + tx1() + ';list-style:none;display:flex;align-items:center;gap:12px"><span style="flex-shrink:0;width:32px;height:32px;border-radius:50%;background:' + accentCol + ';color:#fff;display:flex;align-items:center;justify-content:center;font-size:14px;font-weight:700">' + (i+1) + '</span><span style="flex:1">' + q + '</span><span style="color:' + ph() + ';font-size:14px;flex-shrink:0">+</span></summary><p style="margin-top:12px;padding-left:44px;color:' + tx2() + ';font-size:14px;line-height:1.6">' + a + '</p></details>'; }).join('') + '</div>'; }

    function rCountdown(c) {
        var v = c.variant || 'dark', lay = c.layout || 'default', label = esc(c.label || 'Angebot endet in:');
        var showDays = c.show_days;
        var ea = c.expired_action || 'text';
        var wrapStyle, digitBg, txtCol = '#fff', anim = '', labelExtra = '';
        if (v === 'gradient') { wrapStyle = 'background:linear-gradient(135deg,#dc2626,#991b1b)'; digitBg = 'rgba(0,0,0,.25)'; }
        else if (v === 'minimal') { var tc = dk() ? '#e2e8f0' : '#1f2937'; var bc = dk() ? '#334155' : '#f1f5f9'; wrapStyle = 'border:1px solid ' + bd1() + ';color:' + tc; digitBg = bc; txtCol = tc; }
        else if (v === 'urgent') { wrapStyle = 'background:linear-gradient(135deg,#f59e0b,#ef4444)'; digitBg = 'rgba(0,0,0,.2)'; anim = '<style>@keyframes lp-cd-pulse{0%,100%{box-shadow:0 0 0 0 rgba(239,68,68,.4)}50%{box-shadow:0 0 0 8px rgba(239,68,68,0)}}</style>'; labelExtra = 'text-transform:uppercase;letter-spacing:1px;font-weight:700;'; }
        else { wrapStyle = 'background:#1e293b'; digitBg = '#334155'; }
        var badge = '';
        if (ea === 'redirect') badge = '<i class="fas fa-external-link-alt"></i> Redirect';
        else if (ea === 'optin') badge = '<i class="fas fa-envelope"></i> Opt-in';
        else if (ea === 'html') badge = '<i class="fas fa-code"></i> Custom HTML';
        var badgeHtml = badge ? '<span style="display:inline-block;margin-top:6px;font-size:10px;opacity:.4;background:rgba(128,128,128,.15);padding:2px 8px;border-radius:4px">' + badge + '</span>' : '';
        var units = showDays ? ['Tage','Std','Min','Sek'] : ['Std','Min','Sek'];
        if (lay === 'default') { var dHtml = units.map(function(l) { return '<div><span style="display:inline-block;background:' + digitBg + ';padding:8px 12px;border-radius:8px;font-family:monospace;font-size:24px;font-weight:700;min-width:48px">00</span><div style="font-size:10px;opacity:.5;margin-top:4px">' + l + '</div></div>'; }).join('<span style="font-size:24px;font-weight:700;opacity:.3;margin-top:6px">:</span>'); return anim + '<div style="' + wrapStyle + ';border-radius:12px;padding:16px;text-align:center;color:' + txtCol + (v==='urgent'?';animation:lp-cd-pulse 2s infinite':'') + '"><div style="font-size:13px;opacity:.7;margin-bottom:8px;' + labelExtra + '">' + (v==='urgent'?'\u26a0 ':'') + label + '</div><div style="display:flex;justify-content:center;gap:8px;flex-wrap:wrap">' + dHtml + '</div>' + badgeHtml + '</div>'; }
        if (lay === 'boxed') { var bHtml = units.map(function(l) { return '<div style="background:' + digitBg + ';border-radius:12px;padding:12px 8px;text-align:center;min-width:56px;flex:1;max-width:72px"><div style="font-family:monospace;font-size:28px;font-weight:800;line-height:1.2">00</div><div style="font-size:9px;opacity:.5;margin-top:4px;text-transform:uppercase;letter-spacing:1px">' + l + '</div></div>'; }).join(''); return anim + '<div style="' + wrapStyle + ';border-radius:16px;padding:20px;text-align:center;color:' + txtCol + (v==='urgent'?';animation:lp-cd-pulse 2s infinite':'') + '"><div style="font-size:13px;opacity:.7;margin-bottom:12px;' + labelExtra + '">' + (v==='urgent'?'\u26a0 ':'') + label + '</div><div style="display:flex;justify-content:center;gap:10px;flex-wrap:wrap">' + bHtml + '</div>' + badgeHtml + '</div>'; }
        if (lay === 'inline') { var iDigits = units.map(function(l) { return '<span style="font-family:monospace;font-weight:700;font-size:20px">00</span><span style="font-size:10px;opacity:.5;margin-right:4px">' + l[0] + '</span>'; }).join('<span style="opacity:.3;margin:0 2px">:</span>'); return anim + '<div style="' + wrapStyle + ';border-radius:10px;padding:12px 20px;display:flex;align-items:center;justify-content:center;gap:12px;flex-wrap:wrap;color:' + txtCol + (v==='urgent'?';animation:lp-cd-pulse 2s infinite':'') + '"><span style="font-size:13px;opacity:.7;' + labelExtra + '">' + (v==='urgent'?'\u26a0 ':'') + label + '</span><span style="display:flex;align-items:baseline;gap:2px">' + iDigits + '</span></div>'; }
        var banDigits = units.map(function(l) { return '<div style="text-align:center"><div style="background:' + digitBg + ';padding:6px 10px;border-radius:6px;font-family:monospace;font-size:22px;font-weight:700;min-width:44px">00</div><div style="font-size:9px;opacity:.4;margin-top:2px">' + l + '</div></div>'; }).join('<span style="font-size:20px;font-weight:700;opacity:.3">:</span>');
        return anim + '<div style="' + wrapStyle + ';border-radius:8px;padding:14px 20px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;color:' + txtCol + (v==='urgent'?';animation:lp-cd-pulse 2s infinite':'') + '"><div style="font-size:14px;font-weight:600;' + labelExtra + '">' + (v==='urgent'?'\u26a0 ':'') + label + '</div><div style="display:flex;align-items:center;gap:6px">' + banDigits + '</div></div>';
    }

    function rIcon(c, s) { if (window.LPBuilderIconV2) return LPBuilderIconV2.render(c, s); var icon = c.icon || '\u2b50', size = c.size || '48px', color = s.color || 'var(--primary,#8b5cf6)', align = s.textAlign || 'center'; var isEmoji = !icon.startsWith('fa-'); var iconHtml = isEmoji ? '<span style="font-size:' + size + ';line-height:1.2;display:inline-block">' + icon + '</span>' : '<i class="fas ' + icon + '" style="font-size:' + size + ';color:' + color + '"></i>'; return '<div style="text-align:' + align + '">' + iconHtml + (c.text ? '<div style="margin-top:8px;font-size:14px;color:' + tx1() + '">' + esc(c.text) + '</div>' : '') + '</div>'; }

    function onEdit(el) { var wrap = el.closest('.b-element'); if (!wrap) return; var si = +wrap.dataset.sec, ci = +wrap.dataset.col, ei = +wrap.dataset.el; var field = el.dataset.field || 'text'; var value = field === 'html' ? el.innerHTML : el.textContent; var updates = { content: {} }; updates.content[field] = value; if (field === 'text') updates.content.html = el.innerHTML; LPBuilder.updateElementSilent(si, ci, ei, updates); }

    function esc(s) { var d = document.createElement('div'); d.textContent = s; return d.innerHTML; }

    return { create: create, render: render, onEdit: onEdit };
})();
