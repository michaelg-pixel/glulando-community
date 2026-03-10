/**
 * glulando.de — Preview V2 Elements v1.2
 * Fix: Image FX (shadow, border, filter, hover, link) in Vorschau
 */
(function() {
if (typeof LPBuilder === 'undefined') return;

LPBuilder.openPreview = function() {
    var d = LPBuilder.getData();
    if (!d.sections || !d.sections.length) { Toast.info('Fuege zuerst Inhalte hinzu'); return; }
    var overlay = document.getElementById('builder-preview-overlay');
    var frame = document.getElementById('builder-preview-frame');
    if (!overlay || !frame) return;
    overlay.style.display = 'block';

    var btn = overlay.querySelector('#pv-close-btn');
    if (!btn) {
        var wrap = overlay.querySelector('div[style]');
        if (wrap && wrap.style.position === 'absolute') {
            wrap.innerHTML = '<button id="pv-close-btn" style="background:#fff;border:none;border-radius:12px;padding:12px 28px;cursor:pointer;font-size:15px;font-weight:700;box-shadow:0 4px 20px rgba(0,0,0,.35);display:flex;align-items:center;gap:10px;color:#1f2937"><i class="fas fa-arrow-left"></i> Zurueck zum Editor</button>';
            wrap.querySelector('#pv-close-btn').onclick = function() { overlay.style.display = 'none'; };
        }
    }

    var gs = d.globalStyles || {};
    var font = gs.fontFamily || 'Inter';
    var p = gs.primaryColor || '#8b5cf6';
    var bg = gs.bgColor || '#ffffff';
    var txt = gs.textColor || '#1f2937';
    var html = '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        + '<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">'
        + '<link href="https://fonts.googleapis.com/css2?family='+encodeURIComponent(font)+':wght@400;600;700;800&display=swap" rel="stylesheet">'
        + '<style>*{box-sizing:border-box;margin:0;padding:0}body{font-family:"'+font+'",system-ui,sans-serif;color:'+txt+';background:'+bg+';line-height:1.7}'
        + 'img{max-width:100%;height:auto}a{color:inherit;text-decoration:none}details summary{cursor:pointer}'
        + '.si{max-width:1100px;margin:0 auto;padding:0 24px}.ew{margin-bottom:20px}.ew:last-child{margin-bottom:0}'
        + '[data-hover="zoom"]:hover{transform:scale(1.05)}'
        + '[data-hover="bright"]:hover{filter:brightness(115%)!important}'
        + '[data-hover="grayscale"]:hover{filter:grayscale(0)!important}'
        + '[data-hover="shadow"]:hover{box-shadow:0 12px 40px rgba(0,0,0,.3)!important}'
        + '[data-hover="lift"]:hover{transform:translateY(-6px);box-shadow:0 12px 30px rgba(0,0,0,.15)!important}'
        + '@media(max-width:768px){.grid{grid-template-columns:1fr!important}}</style></head><body>';

    d.sections.forEach(function(sec) {
        var sBg = sec.bg||bg, sPad = sec.padding||'60px 0';
        var bgI = sec.bgImage ? 'background-image:url(\''+sec.bgImage+'\');background-size:cover;background-position:center;' : '';
        html += '<section style="background:'+sBg+';padding:'+sPad+';'+bgI+'"><div class="si">';
        var cols = sec.columns||[];
        if (cols.length > 1) {
            var fr = cols.map(function(c){return wFr(c.width);}).join(' ');
            html += '<div class="grid" style="display:grid;grid-template-columns:'+fr+';gap:24px;align-items:start">';
            cols.forEach(function(col){html+='<div>';(col.elements||[]).forEach(function(e){html+='<div class="ew">'+rEl(e,p)+'</div>';});html+='</div>';});
            html += '</div>';
        } else {
            cols.forEach(function(col){(col.elements||[]).forEach(function(e){html+='<div class="ew">'+rEl(e,p)+'</div>';});});
        }
        html += '</div></section>';
    });
    html += '</body></html>';
    var doc = frame.contentDocument || frame.contentWindow.document;
    doc.open(); doc.write(html); doc.close();
    document.addEventListener('keydown', function ek(e){ if(e.key==='Escape'){overlay.style.display='none';document.removeEventListener('keydown',ek);}});
};

// --- Image FX helper (inline, works even if LPBuilderImageFx not loaded) ---
function imgFx(c, s) {
    if (window.LPBuilderImageFx) return window.LPBuilderImageFx.buildImgStyle(c, s);
    var st = '';
    if (s.shadowType === 'box') {
        st += 'box-shadow:'+(parseInt(s.shadowX)||0)+'px '+(parseInt(s.shadowY)||4)+'px '+(parseInt(s.shadowBlur)||12)+'px '+(parseInt(s.shadowSpread)||0)+'px '+(s.shadowColor||'rgba(0,0,0,0.25)')+';';
    } else if (s.shadowType === 'drop') {
        st += 'filter:drop-shadow('+(parseInt(s.shadowX)||0)+'px '+(parseInt(s.shadowY)||4)+'px '+(parseInt(s.shadowBlur)||12)+'px '+(s.shadowColor||'rgba(0,0,0,0.25)')+');';
    }
    if (parseInt(s.borderWidth) > 0) st += 'border:'+(s.borderWidth||'1px')+' '+(s.borderStyle||'solid')+' '+(s.borderColor||'#e2e8f0')+';';
    var f = [];
    if (parseInt(s.imgGrayscale) > 0) f.push('grayscale('+s.imgGrayscale+')');
    if (parseInt(s.imgBlur) > 0) f.push('blur('+parseInt(s.imgBlur)+'px)');
    if (s.imgBrightness && parseInt(s.imgBrightness) !== 100) f.push('brightness('+parseInt(s.imgBrightness)+'%)');
    if (s.imgContrast && parseInt(s.imgContrast) !== 100) f.push('contrast('+parseInt(s.imgContrast)+'%)');
    if (s.imgSaturate && parseInt(s.imgSaturate) !== 100) f.push('saturate('+parseInt(s.imgSaturate)+'%)');
    if (f.length) { if (s.shadowType==='drop') st=st.replace('filter:','filter:'+f.join(' ')+' '); else st+='filter:'+f.join(' ')+';'; }
    if (s.imgOpacity && parseInt(s.imgOpacity) < 100) st += 'opacity:'+(parseInt(s.imgOpacity)/100)+';';
    if (s.hoverEffect && s.hoverEffect !== 'none') st += 'transition:all .3s ease;';
    return st;
}

function rEl(e, p) {
    var t=e.type||'',c=e.content||{},s=e.styles||{},st=css(s);
    switch(t) {
    case 'headline': return '<'+(c.tag||'h2')+' style="'+st+'">'+(c.html||esc(c.text||''))+('</'+(c.tag||'h2')+'>');
    case 'text': return '<div style="'+st+'">'+(c.html||esc(c.text||''))+'</div>';
    case 'image':
        var src=c.src||c.url||''; if(!src) return '';
        var mw=s.maxWidth||'100%',ih=s.height||'',fit=s.objectFit||'cover';
        var align=s.textAlign||'center';
        var jc=align==='left'?'flex-start':align==='right'?'flex-end':'center';
        var ist='max-width:'+mw+';width:100%;display:block;border-radius:'+(c.borderRadius||'8px');
        if(ih&&ih!=='auto') ist+=';height:'+ih+';object-fit:'+fit;
        ist += ';' + imgFx(c, s);
        var hv = (s.hoverEffect && s.hoverEffect !== 'none') ? ' data-hover="'+s.hoverEffect+'"' : '';
        var imgTag = '<img src="'+esc(src)+'" alt="'+esc(c.alt||'')+'" style="'+ist+'"'+hv+'>';
        if (c.linkUrl) imgTag = '<a href="'+esc(c.linkUrl)+'" target="'+(c.linkTarget||'_self')+'">'+imgTag+'</a>';
        return '<div style="display:flex;justify-content:'+jc+'">'+imgTag+'</div>';
    case 'button':
        var bBg=s.bgColor||p,bAlign=s.textAlign||'center';
        var bW=s.btnWidth==='100%'?'display:block;width:100%':'display:inline-block';
        var bOut=(bBg==='transparent')?';border:2px solid '+(s.color||p):'';
        return '<div style="text-align:'+bAlign+'"><a href="'+esc(c.url||'#')+'" style="'+bW+';background:'+bBg+';color:'+(s.color||'#fff')+';padding:'+(s.padding||'14px 32px')+';border-radius:'+(s.borderRadius||'12px')+';font-size:'+(s.fontSize||'18px')+';font-weight:700;text-decoration:none;text-align:center'+bOut+'">'+esc(c.text||'Button')+'</a></div>';
    case 'video': var u=c.embedUrl||''; return u?'<div style="position:relative;padding-bottom:56.25%;height:0;border-radius:12px;overflow:hidden"><iframe src="'+esc(u)+'" style="position:absolute;inset:0;width:100%;height:100%" frameborder="0" allowfullscreen></iframe></div>':'';
    case 'divider': return '<hr style="border:none;border-top:'+(s.thickness||'1')+'px solid '+(s.color||'#e2e8f0')+';margin:'+(s.margin||'24px 0')+'">';
    case 'spacer': return '<div style="height:'+(c.height||'40px')+'"></div>';
    case 'list': return '<ul style="list-style:none;padding:0;'+st+'">'+(c.items||[]).map(function(i){var tx=typeof i==='string'?i:(i.text||'');return '<li style="display:flex;gap:10px;margin-bottom:10px"><span style="color:'+p+';font-weight:700">'+(c.icon||'✓')+'</span><span>'+esc(tx)+'</span></li>';}).join('')+'</ul>';
    case 'testimonial': var stars='';for(var i=0;i<(c.rating||5);i++)stars+='★';return '<div style="background:#f8fafc;border-radius:16px;padding:28px;'+st+'"><div style="color:#f59e0b;margin-bottom:10px;font-size:18px">'+stars+'</div><p style="font-style:italic;margin-bottom:14px">"'+esc(c.quote||c.text||'')+'"</p><div style="font-weight:700">'+esc(c.author||'')+'</div></div>';
    case 'faq': return (c.items||[]).map(function(f){return '<details style="background:#f8fafc;border-radius:12px;padding:18px;margin-bottom:10px"><summary style="font-weight:700">'+esc(f.question||f.q||'')+'</summary><p style="margin-top:12px;opacity:.75">'+esc(f.answer||f.a||'')+'</p></details>';}).join('');
    case 'price_box': return '<div style="background:#fff;border:2px solid #e2e8f0;border-radius:20px;padding:36px;text-align:center"><h3>'+esc(c.title||'')+'</h3><div style="font-size:42px;font-weight:800;color:'+p+';margin:12px 0">'+esc(c.price||'')+'</div><ul style="list-style:none;padding:0;margin:20px 0">'+(c.features||[]).map(function(f){return '<li style="padding:8px 0;border-bottom:1px solid #f3f4f6">✓ '+esc(typeof f==='string'?f:(f.text||''))+'</li>';}).join('')+'</ul><a href="'+esc(c.buttonUrl||'#')+'" style="display:inline-block;background:'+p+';color:#fff;padding:14px 32px;border-radius:12px;font-weight:700;text-decoration:none">'+esc(c.buttonText||c.button_text||'Kaufen')+'</a></div>';
    case 'countdown': return '<div style="text-align:center;padding:24px;background:#1e293b;border-radius:12px;color:#fff"><p style="margin-bottom:12px;font-size:14px;opacity:.8">'+esc(c.label||'Angebot endet in:')+'</p><div style="display:flex;justify-content:center;gap:12px">'+['Std','Min','Sek'].map(function(l){return '<div style="background:#334155;padding:12px 16px;border-radius:8px;font-size:28px;font-weight:700;min-width:56px">00<div style="font-size:10px;font-weight:400;opacity:.6">'+l+'</div></div>';}).join('')+'</div></div>';
    case 'icon': return '<div style="text-align:'+(s.textAlign||'center')+'"><i class="fas '+(c.icon||'fa-star')+'" style="font-size:'+(c.size||s.fontSize||'48px')+';color:'+(s.color||p)+'"></i>'+(c.text?'<div style="margin-top:8px;font-size:14px">'+esc(c.text)+'</div>':'')+'</div>';
    case 'html': return c.html||'';
    case 'email_optin': return '<div style="background:#f8fafc;border-radius:16px;padding:28px;text-align:center"><div style="font-size:20px;font-weight:700;margin-bottom:4px">'+esc(c.headline||'Jetzt eintragen!')+'</div><div style="font-size:14px;color:#64748b;margin-bottom:16px">'+esc(c.subline||'')+'</div><div style="display:flex;gap:8px;max-width:400px;margin:0 auto"><input type="email" placeholder="'+esc(c.placeholder||'Deine E-Mail')+'" style="flex:1;padding:10px 14px;border:1px solid #e2e8f0;border-radius:8px;font-size:14px"><span style="background:'+(c.btn_color||p)+';color:#fff;padding:10px 20px;border-radius:8px;font-weight:600;font-size:14px;white-space:nowrap">'+esc(c.btn_text||'Absenden')+'</span></div></div>';
    case 'order_bump': return '<div style="border:2px dashed #f59e0b;border-radius:12px;padding:16px;background:#fffbeb"><label style="display:flex;gap:10px"><input type="checkbox" style="margin-top:3px;width:18px;height:18px;accent-color:#f59e0b"><div><div style="font-weight:700">'+esc(c.title||'')+'</div><div style="font-size:13px;color:#78716c;margin-top:2px">'+esc(c.desc||'')+'</div><div style="margin-top:6px"><span style="font-weight:800;color:#f59e0b;font-size:18px">'+esc(c.price||'')+'</span>'+(c.original_price?' <span style="text-decoration:line-through;color:#a8a29e;font-size:13px">'+esc(c.original_price)+'</span>':'')+'</div></div></label></div>';
    case 'pricing_table': var plans=c.plans||[];return '<div style="display:grid;grid-template-columns:repeat('+plans.length+',1fr);gap:16px">'+plans.map(function(pl){var hl=pl.highlight;return '<div style="background:'+(hl?'linear-gradient(135deg,#8b5cf6,#6d28d9)':'#f8fafc')+';color:'+(hl?'#fff':'#1f2937')+';border-radius:16px;padding:28px;text-align:center;'+(hl?'transform:scale(1.03);box-shadow:0 8px 30px rgba(139,92,246,.25)':'border:1px solid #e2e8f0')+'"><div style="font-weight:700;font-size:16px;margin-bottom:8px">'+esc(pl.name||'')+'</div><div style="font-size:36px;font-weight:800">'+esc(pl.price||'')+'</div><div style="margin:16px 0;text-align:left;font-size:13px">'+(pl.features||[]).map(function(f){return '<div style="padding:4px 0">✓ '+esc(f)+'</div>';}).join('')+'</div><span style="display:inline-block;padding:10px 24px;border-radius:10px;font-weight:700;font-size:14px;background:'+(hl?'#fff':'#8b5cf6')+';color:'+(hl?'#8b5cf6':'#fff')+'">'+esc(pl.btn_text||'Waehlen')+'</span></div>';}).join('')+'</div>';
    case 'popup_button': return '<div style="text-align:center"><span style="display:inline-block;background:'+(s.bgColor||p)+';color:'+(s.color||'#fff')+';padding:'+(s.padding||'14px 32px')+';border-radius:'+(s.borderRadius||'12px')+';font-size:'+(s.fontSize||'18px')+';font-weight:700">'+esc(c.text||'')+'</span></div>';
    case 'sticky_cta': return '<div style="background:'+(c.bg||'#1e293b')+';border-radius:12px;padding:14px 20px;display:flex;align-items:center;justify-content:space-between;gap:12px"><div style="color:#fff;font-size:14px;font-weight:600">'+esc(c.text||'')+'</div><span style="background:'+p+';color:#fff;padding:10px 20px;border-radius:8px;font-weight:700;font-size:14px">'+esc(c.text||'')+'</span></div>';
    case 'trust_badges': return '<div style="display:flex;justify-content:center;gap:28px;flex-wrap:wrap;padding:16px 0">'+(c.badges||[]).map(function(b){return '<div style="text-align:center"><i class="fas '+(b.icon||'fa-check')+'" style="font-size:24px;color:#10b981;display:block;margin-bottom:4px"></i><span style="font-size:12px;color:#64748b">'+esc(b.label||'')+'</span></div>';}).join('')+'</div>';
    case 'star_rating': var full=Math.floor(c.rating||5),half=(c.rating||5)%1>=0.5?1:0;var sr='★'.repeat(full)+(half?'½':'')+'☆'.repeat(5-full-half);return '<div style="text-align:center;padding:12px"><span style="color:#f59e0b;font-size:24px;letter-spacing:2px">'+sr+'</span><div style="font-size:14px;margin-top:4px"><strong>'+esc(''+(c.rating||5))+'</strong>/5</div></div>';
    case 'logo_bar': return '<div style="text-align:center;padding:16px 0">'+(c.headline?'<div style="font-size:12px;text-transform:uppercase;letter-spacing:2px;color:#94a3b8;margin-bottom:12px">'+esc(c.headline)+'</div>':'')+'<div style="display:flex;justify-content:center;gap:32px;flex-wrap:wrap;opacity:.5">'+(c.logos||[]).map(function(l){return '<div style="background:#e2e8f0;border-radius:8px;padding:12px 24px;font-size:13px;font-weight:600;color:#64748b">'+esc(l)+'</div>';}).join('')+'</div></div>';
    case 'counter': return '<div style="display:flex;justify-content:center;gap:40px;flex-wrap:wrap;padding:20px 0">'+(c.items||[]).map(function(it){return '<div style="text-align:center"><div style="font-size:36px;font-weight:800;color:'+p+'">'+esc(it.number||'0')+esc(it.suffix||'')+'</div><div style="font-size:13px;color:#64748b">'+esc(it.label||'')+'</div></div>';}).join('')+'</div>';
    case 'evergreen_timer': return '<div style="background:linear-gradient(135deg,#dc2626,#991b1b);border-radius:12px;padding:18px;text-align:center;color:#fff"><div style="font-size:13px;opacity:.8;margin-bottom:10px">'+esc(c.label||'')+'</div><div style="font-family:monospace;font-size:28px;font-weight:700">00:00:00</div></div>';
    case 'seats_counter': var rem=(c.total||20)-(c.taken||13),pct=Math.round(((c.taken||13)/(c.total||20))*100),lbl=(c.label||'Nur noch {remaining} Plaetze!').replace('{remaining}',rem);return '<div style="background:#fef2f2;border:1px solid #fecaca;border-radius:12px;padding:18px;text-align:center"><div style="font-weight:700;color:#dc2626;font-size:16px;margin-bottom:10px">'+esc(lbl)+'</div><div style="background:#fecaca;border-radius:99px;height:10px;overflow:hidden"><div style="background:#dc2626;height:100%;width:'+pct+'%;border-radius:99px"></div></div></div>';
    case 'progress_bar': var plbl=(c.label||'{percent}% vergeben').replace('{percent}',c.percent||83);return '<div style="padding:12px 0"><div style="font-weight:600;font-size:14px;margin-bottom:6px">'+esc(plbl)+'</div><div style="background:#e2e8f0;border-radius:99px;height:12px;overflow:hidden"><div style="background:'+(c.color||'#ef4444')+';height:100%;width:'+(c.percent||83)+'%;border-radius:99px"></div></div></div>';
    case 'tabs': var tabs=c.tabs||[],act=c.active||0;return '<div><div style="display:flex;border-bottom:2px solid #e2e8f0">'+tabs.map(function(tb,i){return '<span style="padding:10px 20px;font-weight:'+(i===act?'700':'400')+';color:'+(i===act?p:'#64748b')+';border-bottom:'+(i===act?'2px solid '+p:'none')+';font-size:14px">'+esc(tb.title||'Tab')+'</span>';}).join('')+'</div><div style="padding:16px 4px;font-size:14px">'+(tabs[act]?tabs[act].html||'':'')+'</div></div>';
    case 'accordion': return (c.items||[]).map(function(it){return '<details style="border:1px solid #e2e8f0;border-radius:10px;padding:14px;margin-bottom:6px"'+(it.open?' open':'')+'><summary style="font-weight:600">'+esc(it.title||'')+'</summary><div style="margin-top:10px;font-size:14px;color:#475569">'+(it.html||'')+'</div></details>';}).join('');
    case 'before_after': if(!c.before_src&&!c.after_src) return ''; return '<div style="display:grid;grid-template-columns:1fr 1fr;gap:4px;border-radius:12px;overflow:hidden"><div style="position:relative"><img src="'+esc(c.before_src)+'" style="width:100%;display:block"><span style="position:absolute;bottom:8px;left:8px;background:rgba(0,0,0,.6);color:#fff;padding:2px 10px;border-radius:6px;font-size:12px">'+esc(c.before_label||'Vorher')+'</span></div><div style="position:relative"><img src="'+esc(c.after_src)+'" style="width:100%;display:block"><span style="position:absolute;bottom:8px;left:8px;background:rgba(0,0,0,.6);color:#fff;padding:2px 10px;border-radius:6px;font-size:12px">'+esc(c.after_label||'Nachher')+'</span></div></div>';
    case 'carousel': var ci=c.items||[];return ci.length?'<div style="background:#f8fafc;border-radius:16px;padding:28px;text-align:center"><div style="color:#f59e0b;margin-bottom:8px">★★★★★</div><p style="font-style:italic;margin-bottom:12px">"'+esc(ci[0].quote||'')+'"</p><div style="font-weight:700;font-size:14px">'+esc(ci[0].author||'')+'</div></div>':'';
    case 'alert_box': var ac={info:['#dbeafe','#1d4ed8','fa-info-circle'],warning:['#fef3c7','#92400e','fa-exclamation-triangle'],success:['#d1fae5','#065f46','fa-check-circle'],error:['#fee2e2','#991b1b','fa-times-circle']};var al=ac[c.type||'info']||ac.info;return '<div style="background:'+al[0]+';color:'+al[1]+';border-radius:12px;padding:14px 16px;display:flex;align-items:start;gap:10px"><i class="fas '+al[2]+'" style="margin-top:2px"></i><div style="flex:1;font-size:14px">'+esc(c.text||'Hinweis')+'</div></div>';
    case 'cookie_banner': return '<div style="background:#1e293b;border-radius:12px;padding:16px;display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap"><div style="color:#e2e8f0;font-size:13px;flex:1">'+esc(c.text||'Wir nutzen Cookies.')+'</div><div style="display:flex;gap:8px"><span style="background:#10b981;color:#fff;padding:8px 16px;border-radius:8px;font-weight:600;font-size:13px">'+esc(c.btn_accept||'OK')+'</span></div></div>';
    default: return '<div style="padding:16px;background:#f8fafc;border-radius:8px;text-align:center;color:#9ca3af;font-size:13px">['+t+']</div>';
    }
}

function css(s){var m={fontSize:'font-size',color:'color',textAlign:'text-align',fontWeight:'font-weight',lineHeight:'line-height',margin:'margin',padding:'padding',borderRadius:'border-radius',bgColor:'background',maxWidth:'max-width'};var r='';for(var k in s){if(m[k]&&s[k]!=='')r+=m[k]+':'+s[k]+';';}return r;}
function esc(s){var d=document.createElement('div');d.textContent=s;return d.innerHTML;}
function wFr(w){return({'1/4':'1fr','1/3':'1fr','1/2':'1fr','2/3':'2fr','3/4':'3fr','1':'1fr'})[w]||'1fr';}

})();
