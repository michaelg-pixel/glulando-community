/**
 * glulando.de — Page Builder Elements V2 v1.4
 * v1.4 — trust_badges: 3 variants (cards/banner/minimal), icon_color, bg_color
 */
(function() {
    var orig = window.LPBuilderElements;
    if (!orig) return;
    var _create = orig.create;
    var _render = orig.render;

    var DEFAULTS = {
        email_optin:    { content:{ headline:'Jetzt eintragen!', subline:'Erhalte exklusive Tipps', placeholder:'Deine E-Mail', btn_text:'Absenden', btn_color:'#8b5cf6', name_field:false }, styles:{} },
        order_bump:     { content:{ variant:'premium', title:'Einmaliges Sonderangebot!', desc:'Erhalte zusaetzlich das Premium-Paket zum absoluten Vorzugspreis.', price:'27', original_price:'47', checked:false, checkout_url:'', image_url:'', badge_text:'Spare {savings}%!', benefits:['Sofort-Zugang','Bonus-Material inklusive','Lebenslanger Zugriff'], urgency_text:'Nur jetzt mit dieser Bestellung verfuegbar!', guarantee_text:'30 Tage Geld-zurueck-Garantie', cta_label:'JA, ich will das dazu!', highlight_color:'#f59e0b', animate:true }, styles:{} },
        pricing_table:  { content:{ plans:[
            { name:'Starter', price:'27', currency:'\u20ac', period:'/Mo', features:['Feature 1','Feature 2'], btn_text:'Waehlen', highlight:false },
            { name:'Pro', price:'47', currency:'\u20ac', period:'/Mo', features:['Alles aus Starter','Feature 3','Feature 4'], btn_text:'Waehlen', highlight:true },
            { name:'Business', price:'97', currency:'\u20ac', period:'/Mo', features:['Alles aus Pro','Feature 5','Feature 6'], btn_text:'Waehlen', highlight:false }
        ]}, styles:{} },
        popup_button:   { content:{ text:'Mehr erfahren', popup_type:'video', popup_content:'', popup_headline:'', popup_text:'' }, styles:{ bgColor:'#8b5cf6', color:'#fff', padding:'14px 32px', borderRadius:'12px', fontSize:'18px' } },
        sticky_cta:     { content:{ text:'Jetzt sichern', url:'#', bg:'#1e293b', subtext:'', position:'bottom', btn_color:'#8b5cf6', dismissible:false }, styles:{} },
        trust_badges:   { content:{ variant:'cards', bg_color:'', icon_color:'#10b981', badges:[
            { icon:'fa-shield-alt', label:'SSL gesichert' },
            { icon:'fa-undo', label:'30 Tage Garantie' },
            { icon:'fa-lock', label:'Sichere Zahlung' },
            { icon:'fa-headset', label:'24/7 Support' }
        ]}, styles:{} },
        star_rating:    { content:{ rating:4.9, count:847, label:'zufriedene Kunden' }, styles:{} },
        logo_bar:       { content:{ headline:'Bekannt aus', logos:['Logo 1','Logo 2','Logo 3','Logo 4'] }, styles:{} },
        counter:        { content:{ items:[
            { number:'12847', suffix:'+', label:'Kunden' },
            { number:'98', suffix:'%', label:'Zufriedenheit' },
            { number:'50', suffix:'+', label:'Kurse' }
        ]}, styles:{} },
        evergreen_timer:{ content:{ duration_hours:2, duration_min:0, label:'Dein Angebot laeuft ab in:', expired_text:'Angebot abgelaufen', expired_action:'hide' }, styles:{} },
        seats_counter:  { content:{ total:20, taken:13, label:'Nur noch {remaining} Plaetze verfuegbar!', style:'bar' }, styles:{} },
        progress_bar:   { content:{ percent:83, label:'{percent}% der Plaetze vergeben', color:'#ef4444', show_label:true }, styles:{} },
        tabs:           { content:{ tabs:[
            { title:'Tab 1', html:'<p>Inhalt Tab 1</p>' },
            { title:'Tab 2', html:'<p>Inhalt Tab 2</p>' },
            { title:'Tab 3', html:'<p>Inhalt Tab 3</p>' }
        ], active:0 }, styles:{} },
        accordion:      { content:{ items:[
            { title:'Abschnitt 1', html:'<p>Inhalt 1</p>', open:true },
            { title:'Abschnitt 2', html:'<p>Inhalt 2</p>', open:false }
        ], multi:false }, styles:{} },
        before_after:   { content:{ before_src:'', after_src:'', before_label:'Vorher', after_label:'Nachher', position:50 }, styles:{} },
        carousel:       { content:{ items:[
            { quote:'Testimonial 1', author:'Person A', rating:5 },
            { quote:'Testimonial 2', author:'Person B', rating:5 },
            { quote:'Testimonial 3', author:'Person C', rating:4 }
        ], auto:true, speed:4 }, styles:{} },
        alert_box:      { content:{ type:'info', text:'Wichtiger Hinweis hier...', dismissible:true }, styles:{} },
        cookie_banner:  { content:{ text:'Wir nutzen Cookies um dir die beste Erfahrung zu bieten.', btn_accept:'Akzeptieren', btn_decline:'Ablehnen', position:'bottom', link_url:'/datenschutz', link_text:'Datenschutz' }, styles:{} }
    };

    orig.create = function(type) {
        if (DEFAULTS[type]) {
            var d = DEFAULTS[type];
            return { id:'e_'+Math.random().toString(36).substr(2,6), type:type, content:JSON.parse(JSON.stringify(d.content)), styles:JSON.parse(JSON.stringify(d.styles)) };
        }
        return _create(type);
    };

    orig.render = function(el) {
        var fn = RENDERERS[el.type];
        if (fn) return fn(el.content||{}, el.styles||{});
        return _render(el);
    };

    function esc(s) { var d=document.createElement('div'); d.textContent=s; return d.innerHTML; }

    /* ── Order Bump Helpers ── */
    function obSavings(c) {
        var p = parseFloat(c.price)||0, op = parseFloat(c.original_price)||0;
        if (op > p && p > 0) return Math.round((1 - p/op)*100);
        return 0;
    }
    function obBadge(c) {
        var s = obSavings(c); if (!c.badge_text) return '';
        return c.badge_text.replace('{savings}', s);
    }
    function obBenefits(c, col) {
        var b = c.benefits||[]; if (!b.length) return '';
        return '<div style="margin-top:8px">' + b.map(function(t){
            return '<div style="font-size:12px;color:'+(col||'#4b5563')+';padding:2px 0">'
                + '<i class="fas fa-check" style="color:#10b981;margin-right:5px;font-size:10px"></i>'+esc(t)+'</div>';
        }).join('') + '</div>';
    }
    function obGlow(c) {
        if (!c.animate) return '';
        var col = c.highlight_color||'#f59e0b';
        var id = 'ob-glow-'+Math.random().toString(36).substr(2,4);
        return '<style>@keyframes '+id+'{0%,100%{box-shadow:0 0 8px '+col+'44}50%{box-shadow:0 0 20px '+col+'88}}</style>'
            + 'animation:'+id+' 2s ease-in-out infinite;';
    }
    function obCheckoutHint(c) {
        if (!c.checkout_url) return '<div style="font-size:10px;color:#dc2626;margin-top:6px;opacity:.7"><i class="fas fa-exclamation-triangle" style="margin-right:3px"></i>Kein Checkout-Link gesetzt</div>';
        return '<div style="font-size:10px;color:#10b981;margin-top:6px;opacity:.7"><i class="fas fa-link" style="margin-right:3px"></i>Checkout: '+esc(c.checkout_url.length>40?c.checkout_url.substr(0,40)+'...':c.checkout_url)+'</div>';
    }

    function renderOrderBump(c) {
        var v = c.variant||'minimal';
        var col = c.highlight_color||'#f59e0b';
        var badge = obBadge(c);
        var savings = obSavings(c);
        var hasImg = !!c.image_url;
        var price = '<span style="font-weight:800;color:'+col+';font-size:20px">'+esc(c.price||'')+'&euro;</span>';
        if (c.original_price) price += ' <span style="text-decoration:line-through;color:#a8a29e;font-size:13px">'+esc(c.original_price)+'&euro;</span>';
        var urgency = c.urgency_text ? '<div style="font-size:11px;color:#dc2626;font-weight:600;margin-top:6px"><i class="fas fa-bolt" style="margin-right:3px"></i>'+esc(c.urgency_text)+'</div>' : '';
        var guarantee = c.guarantee_text ? '<div style="font-size:11px;color:#64748b;margin-top:4px"><i class="fas fa-shield-alt" style="color:#10b981;margin-right:3px"></i>'+esc(c.guarantee_text)+'</div>' : '';
        var cta = c.cta_label ? '<div style="font-weight:700;font-size:13px;color:'+col+';margin-top:4px">'+esc(c.cta_label)+'</div>' : '';
        var img = hasImg ? '<img src="'+esc(c.image_url)+'" style="width:72px;height:72px;object-fit:cover;border-radius:10px;flex-shrink:0">' : '';
        var benefits = obBenefits(c);
        var hint = obCheckoutHint(c);

        if (v === 'minimal') {
            return '<div style="border:2px dashed '+col+';border-radius:12px;padding:16px;background:'+col+'0a">'
                + '<label style="display:flex;gap:10px;align-items:start;cursor:pointer">'
                + '<input type="checkbox" '+(c.checked?'checked':'')+' style="margin-top:3px;width:18px;height:18px;accent-color:'+col+'">'
                + '<div style="flex:1"><div style="font-weight:700;font-size:15px">'+esc(c.title||'')+'</div>'
                + '<div style="font-size:13px;color:#78716c;margin-top:2px">'+esc(c.desc||'')+'</div>'
                + '<div style="margin-top:6px">'+price+'</div>'
                + cta + hint + '</div></label></div>';
        }

        if (v === 'card') {
            return '<div style="border:2px solid '+col+';border-radius:16px;overflow:hidden;background:#fff">'
                + (badge ? '<div style="background:'+col+';color:#fff;text-align:center;font-size:12px;font-weight:700;padding:6px">'+esc(badge)+'</div>' : '')
                + '<div style="padding:16px"><label style="display:flex;gap:12px;align-items:start;cursor:pointer">'
                + '<input type="checkbox" '+(c.checked?'checked':'')+' style="margin-top:3px;width:20px;height:20px;accent-color:'+col+'">'
                + img
                + '<div style="flex:1"><div style="font-weight:700;font-size:16px">'+esc(c.title||'')+'</div>'
                + '<div style="font-size:13px;color:#78716c;margin-top:2px">'+esc(c.desc||'')+'</div>'
                + benefits + '<div style="margin-top:8px">'+price+'</div>'
                + urgency + guarantee + cta + hint
                + '</div></label></div></div>';
        }

        if (v === 'ribbon') {
            return '<div style="position:relative;border:2px solid '+col+';border-radius:16px;padding:20px;padding-top:28px;background:'+col+'08">'
                + (badge ? '<div style="position:absolute;top:-1px;right:20px;background:'+col+';color:#fff;font-size:11px;font-weight:700;padding:4px 14px;border-radius:0 0 8px 8px">'+esc(badge)+'</div>' : '')
                + '<label style="display:flex;gap:12px;align-items:start;cursor:pointer">'
                + '<input type="checkbox" '+(c.checked?'checked':'')+' style="margin-top:3px;width:20px;height:20px;accent-color:'+col+'">'
                + img
                + '<div style="flex:1"><div style="font-weight:700;font-size:16px">'+esc(c.title||'')+'</div>'
                + '<div style="font-size:13px;color:#78716c;margin-top:2px">'+esc(c.desc||'')+'</div>'
                + benefits + '<div style="margin-top:8px">'+price+'</div>'
                + urgency + guarantee + cta + hint
                + '</div></label></div>';
        }

        var glow = obGlow(c);
        var styleTag = '';
        if (glow) {
            var m = glow.match(/<style>([\s\S]*?)<\/style>/);
            styleTag = m ? m[0] : '';
            glow = glow.replace(/<style>[\s\S]*?<\/style>/,'');
        }
        return styleTag
            + '<div style="position:relative;border:2px solid '+col+';border-radius:20px;overflow:hidden;background:linear-gradient(135deg,'+col+'10,'+col+'05);'+glow+'">'
            + (badge ? '<div style="background:linear-gradient(135deg,'+col+','+col+'cc);color:#fff;text-align:center;font-size:13px;font-weight:700;padding:8px;letter-spacing:.5px"><i class="fas fa-fire" style="margin-right:4px"></i>'+esc(badge)+'</div>' : '')
            + '<div style="padding:20px"><label style="display:flex;gap:14px;align-items:start;cursor:pointer">'
            + '<div style="margin-top:2px;width:24px;height:24px;border-radius:6px;border:2px solid '+col+';display:flex;align-items:center;justify-content:center;flex-shrink:0;background:'+(c.checked?col:'#fff')+'"><i class="fas fa-check" style="color:#fff;font-size:12px;'+(c.checked?'':'opacity:0')+'"></i></div>'
            + (hasImg ? '<img src="'+esc(c.image_url)+'" style="width:80px;height:80px;object-fit:cover;border-radius:12px;flex-shrink:0;border:2px solid '+col+'33">' : '')
            + '<div style="flex:1"><div style="font-weight:800;font-size:17px;line-height:1.3">'+esc(c.title||'')+'</div>'
            + '<div style="font-size:13px;color:#64748b;margin-top:4px;line-height:1.4">'+esc(c.desc||'')+'</div>'
            + benefits
            + '<div style="margin-top:10px;display:flex;align-items:center;gap:8px;flex-wrap:wrap">'+price
            + (savings > 0 ? ' <span style="background:#dcfce7;color:#15803d;font-size:11px;font-weight:700;padding:2px 8px;border-radius:6px">-'+savings+'%</span>' : '')
            + '</div>'
            + urgency + guarantee
            + (c.cta_label ? '<div style="margin-top:10px;background:'+col+';color:#fff;text-align:center;padding:10px 16px;border-radius:10px;font-weight:700;font-size:14px">'+esc(c.cta_label)+'</div>' : '')
            + hint
            + '</div></label></div></div>';
    }

    var RENDERERS = {
        email_optin: function(c) {
            return '<div style="background:#f8fafc;border-radius:16px;padding:24px;text-align:center">'
                + '<div style="font-size:20px;font-weight:700;margin-bottom:4px">'+esc(c.headline||'')+'</div>'
                + '<div style="font-size:14px;color:#64748b;margin-bottom:16px">'+esc(c.subline||'')+'</div>'
                + (c.name_field?'<input type="text" placeholder="Dein Name" style="width:100%;max-width:340px;padding:10px 14px;border:1px solid #e2e8f0;border-radius:8px;margin-bottom:8px;font-size:14px">':'')
                + '<div style="display:flex;gap:8px;max-width:400px;margin:0 auto">'
                + '<input type="email" placeholder="'+esc(c.placeholder||'')+'" style="flex:1;padding:10px 14px;border:1px solid #e2e8f0;border-radius:8px;font-size:14px">'
                + '<span style="background:'+(c.btn_color||'#8b5cf6')+';color:#fff;padding:10px 20px;border-radius:8px;font-weight:600;font-size:14px;white-space:nowrap">'+esc(c.btn_text||'')+'</span>'
                + '</div></div>';
        },
        order_bump: renderOrderBump,
        pricing_table: function(c) {
            var plans = c.plans||[];
            return '<div style="display:grid;grid-template-columns:repeat('+plans.length+',1fr);gap:12px">'
                + plans.map(function(p) {
                    var hl = p.highlight;
                    return '<div style="background:'+(hl?'linear-gradient(135deg,#8b5cf6,#6d28d9)':'#f8fafc')+';color:'+(hl?'#fff':'#1f2937')+';border-radius:16px;padding:24px;text-align:center;'+(hl?'transform:scale(1.03);box-shadow:0 8px 30px rgba(139,92,246,.25)':'border:1px solid #e2e8f0')+'">'
                        + '<div style="font-weight:700;font-size:16px;margin-bottom:8px">'+esc(p.name||'')+'</div>'
                        + '<div style="font-size:36px;font-weight:800">'+esc(p.price||'')+' <span style="font-size:14px;opacity:.7">'+esc((p.currency||'\u20ac')+(p.period||''))+'</span></div>'
                        + '<div style="margin:16px 0;text-align:left;font-size:13px">'+(p.features||[]).map(function(f){return '<div style="padding:4px 0">\u2713 '+esc(f)+'</div>';}).join('')+'</div>'
                        + '<span style="display:inline-block;padding:10px 24px;border-radius:10px;font-weight:700;font-size:14px;background:'+(hl?'#fff':'#8b5cf6')+';color:'+(hl?'#8b5cf6':'#fff')+'">'+esc(p.btn_text||'Waehlen')+'</span>'
                        + '</div>';
                }).join('') + '</div>';
        },
        popup_button: function(c,s) {
            return '<div style="text-align:center"><span style="display:inline-block;background:'+(s.bgColor||'#8b5cf6')+';color:'+(s.color||'#fff')+';padding:'+(s.padding||'14px 32px')+';border-radius:'+(s.borderRadius||'12px')+';font-size:'+(s.fontSize||'18px')+';font-weight:700;cursor:pointer">'+esc(c.text||'')+'</span>'
                + '<div style="font-size:11px;color:#94a3b8;margin-top:4px"><i class="fas fa-external-link-alt"></i> Oeffnet Popup ('+esc(c.popup_type||'')+')</div></div>';
        },
        sticky_cta: function(c) {
            var pos = c.position || 'bottom';
            var posLabel = pos === 'top' ? 'oben fixiert' : 'unten fixiert';
            var posIcon = pos === 'top' ? 'fa-arrow-up' : 'fa-arrow-down';
            return '<div style="background:'+(c.bg||'#1e293b')+';border-radius:12px;padding:12px 20px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">'
                + '<div style="color:#fff;font-size:14px;flex:1;min-width:120px">'
                + (c.subtext?'<div style="opacity:.7;font-size:12px">'+esc(c.subtext)+'</div>':'')
                + '<div style="font-weight:600"><i class="fas '+posIcon+'" style="font-size:11px;opacity:.5;margin-right:6px"></i>Sticky CTA \u2014 '+posLabel+'</div></div>'
                + '<div style="display:flex;align-items:center;gap:8px">'
                + '<span style="background:'+(c.btn_color||'#8b5cf6')+';color:#fff;padding:10px 20px;border-radius:8px;font-weight:700;font-size:14px;white-space:nowrap">'+esc(c.text||'')+'</span>'
                + (c.dismissible ? '<span style="color:#fff;opacity:.5;font-size:20px;line-height:1">&times;</span>' : '')
                + '</div></div>';
        },
        trust_badges: function(c) {
            var badges = c.badges||[];
            var v = c.variant||'cards';
            var ic = c.icon_color||'#10b981';
            var bg = c.bg_color||'';
            if (v === 'minimal') {
                return '<div style="display:flex;justify-content:center;gap:28px;flex-wrap:wrap;padding:16px 0">'
                    + badges.map(function(b){return '<div style="text-align:center"><i class="fas '+esc(b.icon||'fa-check')+'" style="font-size:24px;color:'+ic+';margin-bottom:6px;display:block"></i><span style="font-size:12px;color:#64748b">'+esc(b.label||'')+'</span></div>';}).join('')+'</div>';
            }
            if (v === 'banner') {
                return '<div style="background:'+(bg||'#f0fdf4')+';border-radius:12px;padding:16px 20px;display:flex;justify-content:center;gap:28px;flex-wrap:wrap;align-items:center">'
                    + badges.map(function(b){return '<div style="display:flex;align-items:center;gap:8px"><div style="width:32px;height:32px;border-radius:50%;background:'+ic+'18;display:flex;align-items:center;justify-content:center"><i class="fas '+esc(b.icon||'fa-check')+'" style="font-size:14px;color:'+ic+'"></i></div><span style="font-size:13px;font-weight:600;color:#374151">'+esc(b.label||'')+'</span></div>';}).join('')+'</div>';
            }
            return '<div style="display:flex;justify-content:center;gap:16px;flex-wrap:wrap;padding:16px 0">'
                + badges.map(function(b){return '<div style="background:'+(bg||'#f8fafc')+';border:1px solid #e2e8f0;border-radius:12px;padding:16px 20px;text-align:center;min-width:120px"><div style="width:44px;height:44px;border-radius:50%;background:'+ic+'15;display:flex;align-items:center;justify-content:center;margin:0 auto 8px"><i class="fas '+esc(b.icon||'fa-check')+'" style="font-size:18px;color:'+ic+'"></i></div><span style="font-size:13px;font-weight:600;color:#374151">'+esc(b.label||'')+'</span></div>';}).join('')+'</div>';
        },
        star_rating: function(c) {
            var full = Math.floor(c.rating||5); var half = (c.rating||5)%1>=0.5?1:0;
            var stars = '\u2605'.repeat(full)+(half?'\u00bd':'')+'\u2606'.repeat(5-full-half);
            return '<div style="text-align:center;padding:12px"><span style="color:#f59e0b;font-size:24px;letter-spacing:2px">'+stars+'</span>'
                + '<div style="font-size:14px;margin-top:4px"><strong>'+esc(c.rating||'5')+'</strong>/5 \u2014 '+esc((c.count||0)+'')+' '+esc(c.label||'')+'</div></div>';
        },
        logo_bar: function(c) {
            return '<div style="text-align:center;padding:16px 0">'
                + (c.headline?'<div style="font-size:12px;text-transform:uppercase;letter-spacing:2px;color:#94a3b8;margin-bottom:12px">'+esc(c.headline)+'</div>':'')
                + '<div style="display:flex;justify-content:center;gap:32px;flex-wrap:wrap;opacity:.5">'
                + (c.logos||[]).map(function(l){return '<div style="background:#e2e8f0;border-radius:8px;padding:12px 24px;font-size:13px;font-weight:600;color:#64748b">'+esc(l)+'</div>';}).join('')+'</div></div>';
        },
        counter: function(c) {
            return '<div style="display:flex;justify-content:center;gap:40px;flex-wrap:wrap;padding:20px 0">'
                + (c.items||[]).map(function(i){return '<div style="text-align:center"><div style="font-size:36px;font-weight:800;color:var(--primary,#8b5cf6)">'+esc(i.number||'0')+esc(i.suffix||'')+'</div><div style="font-size:13px;color:#64748b">'+esc(i.label||'')+'</div></div>';}).join('')+'</div>';
        },
        evergreen_timer: function(c) {
            return '<div style="background:linear-gradient(135deg,#dc2626,#991b1b);border-radius:12px;padding:16px;text-align:center;color:#fff">'
                + '<div style="font-size:13px;opacity:.8;margin-bottom:8px">'+esc(c.label||'')+'</div>'
                + '<div style="display:flex;justify-content:center;gap:8px">'
                + ['Std','Min','Sek'].map(function(l,i){var v=i===0?(c.duration_hours||2):i===1?(c.duration_min||0):'00';return '<div><span style="background:rgba(255,255,255,.15);padding:8px 14px;border-radius:8px;font-family:monospace;font-size:28px;font-weight:700;min-width:52px;display:inline-block">'+v+'</span><div style="font-size:10px;opacity:.6;margin-top:4px">'+l+'</div></div>';}).join('<span style="font-size:28px;font-weight:700;opacity:.4;margin-top:6px">:</span>')
                + '</div><div style="font-size:11px;opacity:.5;margin-top:6px">Cookie-basiert \u2014 pro Besucher individuell</div></div>';
        },
        seats_counter: function(c) {
            var rem = (c.total||20)-(c.taken||13);
            var pct = Math.round(((c.taken||13)/(c.total||20))*100);
            var lbl = (c.label||'').replace('{remaining}',rem);
            return '<div style="background:#fef2f2;border:1px solid #fecaca;border-radius:12px;padding:16px;text-align:center">'
                + '<div style="font-weight:700;color:#dc2626;font-size:16px;margin-bottom:8px">'+esc(lbl)+'</div>'
                + '<div style="background:#fecaca;border-radius:99px;height:10px;overflow:hidden"><div style="background:#dc2626;height:100%;width:'+pct+'%;border-radius:99px"></div></div>'
                + '<div style="font-size:12px;color:#9ca3af;margin-top:6px">'+esc(c.taken||13)+' von '+esc(c.total||20)+' vergeben</div></div>';
        },
        progress_bar: function(c) {
            var lbl = (c.label||'').replace('{percent}', c.percent||83);
            return '<div style="padding:12px 0">'
                + (c.show_label?'<div style="font-weight:600;font-size:14px;margin-bottom:6px">'+esc(lbl)+'</div>':'')
                + '<div style="background:#e2e8f0;border-radius:99px;height:12px;overflow:hidden"><div style="background:'+(c.color||'#ef4444')+';height:100%;width:'+(c.percent||83)+'%;border-radius:99px;transition:width .6s"></div></div></div>';
        },
        tabs: function(c) {
            var tabs = c.tabs||[]; var active = c.active||0;
            return '<div><div style="display:flex;border-bottom:2px solid #e2e8f0">'
                + tabs.map(function(t,i){return '<span style="padding:10px 20px;font-weight:'+(i===active?'700':'400')+';color:'+(i===active?'var(--primary,#8b5cf6)':'#64748b')+';border-bottom:'+(i===active?'2px solid var(--primary,#8b5cf6)':'none')+';cursor:pointer;font-size:14px">'+esc(t.title||'Tab')+'</span>';}).join('')
                + '</div><div style="padding:16px 4px;font-size:14px">'+(tabs[active]?tabs[active].html||'':'')+'</div></div>';
        },
        accordion: function(c) {
            return (c.items||[]).map(function(item){
                return '<details style="border:1px solid #e2e8f0;border-radius:10px;padding:14px;margin-bottom:6px"'+(item.open?' open':'')+'>'
                    + '<summary style="font-weight:600;cursor:pointer">'+esc(item.title||'')+'</summary>'
                    + '<div style="margin-top:10px;font-size:14px;color:#475569">'+(item.html||'')+'</div></details>';
            }).join('');
        },
        before_after: function(c) {
            if (!c.before_src && !c.after_src) {
                return '<div style="border:2px dashed #cbd5e1;border-radius:12px;padding:32px;text-align:center;color:#94a3b8"><i class="fas fa-exchange-alt" style="font-size:32px;margin-bottom:8px;display:block"></i><span style="font-size:13px">Vorher/Nachher \u2014 Bilder einfuegen</span></div>';
            }
            return '<div style="display:grid;grid-template-columns:1fr 1fr;gap:4px;border-radius:12px;overflow:hidden">'
                + '<div style="position:relative"><img src="'+esc(c.before_src||'')+'" style="width:100%;display:block"><span style="position:absolute;bottom:8px;left:8px;background:rgba(0,0,0,.6);color:#fff;padding:2px 10px;border-radius:6px;font-size:12px;font-weight:600">'+esc(c.before_label||'Vorher')+'</span></div>'
                + '<div style="position:relative"><img src="'+esc(c.after_src||'')+'" style="width:100%;display:block"><span style="position:absolute;bottom:8px;left:8px;background:rgba(0,0,0,.6);color:#fff;padding:2px 10px;border-radius:6px;font-size:12px;font-weight:600">'+esc(c.after_label||'Nachher')+'</span></div></div>';
        },
        carousel: function(c) {
            var items = c.items||[];
            return '<div style="position:relative;background:#f8fafc;border-radius:16px;padding:24px;text-align:center">'
                + '<div style="color:#f59e0b;margin-bottom:6px">\u2605\u2605\u2605\u2605\u2605</div>'
                + '<p style="font-style:italic;margin-bottom:10px;color:#475569">"'+esc(items[0]?items[0].quote:'')+ '"</p>'
                + '<div style="font-weight:600;font-size:14px">'+esc(items[0]?items[0].author:'')+'</div>'
                + '<div style="display:flex;justify-content:center;gap:6px;margin-top:12px">'+items.map(function(_,i){return '<span style="width:8px;height:8px;border-radius:50%;background:'+(i===0?'var(--primary,#8b5cf6)':'#cbd5e1')+'"></span>';}).join('')+'</div>'
                + '<div style="font-size:11px;color:#94a3b8;margin-top:8px"><i class="fas fa-images"></i> '+items.length+' Slides \u2014 automatisch rotierend</div></div>';
        },
        alert_box: function(c) {
            var colors = { info:['#dbeafe','#1d4ed8','fa-info-circle'], warning:['#fef3c7','#92400e','fa-exclamation-triangle'], success:['#d1fae5','#065f46','fa-check-circle'], error:['#fee2e2','#991b1b','fa-times-circle'] };
            var col = colors[c.type||'info']||colors.info;
            return '<div style="background:'+col[0]+';color:'+col[1]+';border-radius:12px;padding:14px 16px;display:flex;align-items:start;gap:10px">'
                + '<i class="fas '+col[2]+'" style="margin-top:2px"></i><div style="flex:1;font-size:14px">'+esc(c.text||'')+'</div>'
                + (c.dismissible?'<span style="cursor:pointer;opacity:.5;font-size:18px">&times;</span>':'')+'</div>';
        },
        cookie_banner: function(c) {
            return '<div style="background:#1e293b;border-radius:12px;padding:16px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">'
                + '<div style="color:#e2e8f0;font-size:13px;flex:1;min-width:200px"><i class="fas fa-cookie-bite" style="color:#f59e0b;margin-right:6px"></i>'+esc(c.text||'')+' <a href="'+esc(c.link_url||'#')+'" style="color:#93c5fd;text-decoration:underline">'+esc(c.link_text||'Datenschutz')+'</a></div>'
                + '<div style="display:flex;gap:8px">'
                + '<span style="background:#10b981;color:#fff;padding:8px 16px;border-radius:8px;font-weight:600;font-size:13px">'+esc(c.btn_accept||'')+'</span>'
                + '<span style="background:#475569;color:#fff;padding:8px 16px;border-radius:8px;font-weight:600;font-size:13px">'+esc(c.btn_decline||'')+'</span>'
                + '</div></div>';
        }
    };
})();