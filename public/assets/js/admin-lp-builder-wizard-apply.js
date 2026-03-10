/**
 * glulando.de — Page Builder Wizard Apply + Preview Fix v1.1
 * - Liest sessionStorage pb-wizard und erzeugt Blueprint-Sections
 * - Fixt Vorschau-Overlay: besserer Close-Button + besseres HTML-Rendering
 */
(function() {
if (typeof LPBuilder === 'undefined') return;

// ─── Section-Templates fuer Blueprints ───
var SEC = {
    hero: function(c) { return col1(c.bg, '80px 0', [
        el('headline', { text:'Deine Ueberschrift hier', tag:'h1' }, { fontSize:'48px', fontWeight:'800', textAlign:'center', color:c.text }),
        el('text', { text:'Beschreibe hier kurz, was du anbietest und warum es wichtig ist.' }, { fontSize:'18px', textAlign:'center', color:c.text+'cc', maxWidth:'600px', margin:'16px auto 24px' }),
        el('button', { text:'Jetzt starten', url:'#' }, { bgColor:c.primary, color:'#fff', padding:'16px 40px', borderRadius:'12px', fontSize:'18px' })
    ]);},
    problem: function(c) { return col1(alt(c), '60px 0', [
        el('headline', { text:'Das Problem', tag:'h2' }, { fontSize:'32px', fontWeight:'700', textAlign:'center', color:c.text }),
        el('text', { text:'Beschreibe das Problem deiner Zielgruppe.' }, { fontSize:'16px', textAlign:'center', color:c.text+'aa', maxWidth:'600px', margin:'12px auto' })
    ]);},
    video: function(c) { return col1(c.bg, '60px 0', [
        el('headline', { text:'Schau dir das an', tag:'h2' }, { fontSize:'28px', fontWeight:'700', textAlign:'center', color:c.text, margin:'0 0 24px' }),
        el('video', { embedUrl:'' }, { maxWidth:'800px', margin:'0 auto' })
    ]);},
    benefits: function(c) { return col1(alt(c), '60px 0', [
        el('headline', { text:'Deine Vorteile', tag:'h2' }, { fontSize:'32px', fontWeight:'700', textAlign:'center', color:c.text, margin:'0 0 24px' }),
        el('list', { items:['Vorteil 1','Vorteil 2','Vorteil 3'], icon:'✓' }, { fontSize:'16px', maxWidth:'600px', margin:'0 auto' })
    ]);},
    testimonials: function(c) { return col1(c.bg, '60px 0', [
        el('headline', { text:'Das sagen unsere Kunden', tag:'h2' }, { fontSize:'28px', fontWeight:'700', textAlign:'center', color:c.text, margin:'0 0 24px' }),
        el('testimonial', { quote:'Hier steht ein Testimonial...', author:'Max Mustermann', rating:5 }, { maxWidth:'600px', margin:'0 auto' })
    ]);},
    price_box: function(c) { return col1(alt(c), '60px 0', [
        el('price_box', { title:'Premium Paket', price:'€97', features:['Feature 1','Feature 2','Feature 3'], buttonText:'Jetzt kaufen', buttonUrl:'#' }, { maxWidth:'400px', margin:'0 auto' })
    ]);},
    faq: function(c) { return col1(c.bg, '60px 0', [
        el('headline', { text:'Haeufige Fragen', tag:'h2' }, { fontSize:'28px', fontWeight:'700', textAlign:'center', color:c.text, margin:'0 0 24px' }),
        el('faq', { items:[{q:'Frage 1?',a:'Antwort...'},{q:'Frage 2?',a:'Antwort...'}] }, { maxWidth:'700px', margin:'0 auto' })
    ]);},
    cta: function(c) { return col1(c.primary, '60px 0', [
        el('headline', { text:'Bereit loszulegen?', tag:'h2' }, { fontSize:'32px', fontWeight:'800', textAlign:'center', color:'#ffffff' }),
        el('button', { text:'Jetzt starten', url:'#' }, { bgColor:'#ffffff', color:c.primary, padding:'16px 40px', borderRadius:'12px', fontSize:'18px' })
    ]);},
    about: function(c) { return col1(c.bg, '60px 0', [
        el('headline', { text:'Ueber mich', tag:'h2' }, { fontSize:'28px', fontWeight:'700', textAlign:'center', color:c.text }),
        el('text', { text:'Erzaehle deine Geschichte.' }, { fontSize:'16px', textAlign:'center', color:c.text+'aa', maxWidth:'600px', margin:'12px auto' })
    ]);},
    booking: function(c) { return col1(alt(c), '60px 0', [
        el('headline', { text:'Termin buchen', tag:'h2' }, { fontSize:'28px', fontWeight:'700', textAlign:'center', color:c.text }),
        el('button', { text:'Kostenloses Erstgespraech', url:'#' }, { bgColor:c.primary, color:'#fff', padding:'16px 40px', borderRadius:'12px', fontSize:'18px' })
    ]);}
};
function el(type, content, styles) { return { type:type, content:content||{}, styles:styles||{} }; }
function col1(bg, pad, elements) { return { bg:bg, padding:pad, columns:[{ width:'1', elements:elements }] }; }
function alt(c) { return c.bg === '#ffffff' ? '#f8fafc' : c.bg; }
function rnd() { return Math.random().toString(36).substr(2, 6); }
function fallbackSec(name, c) { return col1(c.bg, '60px 0', [
    el('headline', { text:name.charAt(0).toUpperCase()+name.slice(1), tag:'h2' }, { fontSize:'28px', fontWeight:'700', textAlign:'center', color:c.text })
]);}

// ─── Wizard Apply nach Builder-Load ───
var origInit = LPBuilder.init;
LPBuilder.init = function(id) { origInit(id); setTimeout(applyWizard, 800); };

function applyWizard() {
    var raw = sessionStorage.getItem('pb-wizard');
    if (!raw) return;
    sessionStorage.removeItem('pb-wizard');
    try { var wiz = JSON.parse(raw); } catch(e) { return; }
    var d = LPBuilder.getData();
    if (d.sections && d.sections.length > 0) return;
    var c = wiz.colors || { primary:'#8b5cf6', bg:'#ffffff', text:'#1f2937' };
    d.globalStyles = { primaryColor:c.primary, bgColor:c.bg, textColor:c.text, fontFamily:'Inter' };
    var names = wiz.blueprintSections;
    if (!names || !names.length) {
        var g = { leads:['hero','benefits','faq','cta'], sales:['hero','benefits','price_box','faq','cta'], webinar:['hero','video','benefits','cta'], brand:['hero','about','benefits','cta'] };
        names = g[wiz.goal] || ['hero','cta'];
    }
    d.sections = names.map(function(n) {
        var t = SEC[n] ? SEC[n](c) : fallbackSec(n, c);
        return { id:'s_'+rnd(), bg:t.bg, padding:t.padding, bgImage:'', columns:(t.columns||[]).map(function(col) {
            return { id:'c_'+rnd(), width:col.width||'1', elements:(col.elements||[]).map(function(e) {
                return { id:'e_'+rnd(), type:e.type, content:e.content||{}, styles:e.styles||{} };
            })};
        })};
    });
    LPBuilder.setData(d);
    Toast.success(names.length + ' Sections geladen');
}

// ─── Preview komplett ueberschreiben ───
LPBuilder.openPreview = function() {
    var d = LPBuilder.getData();
    if (!d.sections || !d.sections.length) { Toast.info('Fuege zuerst Inhalte hinzu'); return; }
    var overlay = document.getElementById('builder-preview-overlay');
    var frame = document.getElementById('builder-preview-frame');
    if (!overlay || !frame) return;
    overlay.style.display = 'block';
    // Besseren Close-Button injizieren
    var btnWrap = overlay.querySelector('div[style]');
    if (btnWrap && btnWrap.style.position === 'absolute') {
        btnWrap.innerHTML = '<button id="pv-close-btn" style="background:#fff;border:none;border-radius:12px;padding:12px 28px;cursor:pointer;font-size:15px;font-weight:700;box-shadow:0 4px 20px rgba(0,0,0,.35);display:flex;align-items:center;gap:10px;color:#1f2937;transition:all .15s;z-index:202" onmouseover="this.style.transform=\'scale(1.05)\';this.style.background=\'#f0f0f0\'" onmouseout="this.style.transform=\'scale(1)\';this.style.background=\'#fff\'"><i class="fas fa-arrow-left"></i> Zurueck zum Editor</button>';
        btnWrap.querySelector('#pv-close-btn').onclick = function() { overlay.style.display = 'none'; };
    }
    // HTML rendern
    var gs = d.globalStyles || {};
    var font = gs.fontFamily || 'Inter';
    var primary = gs.primaryColor || '#8b5cf6';
    var bg = gs.bgColor || '#ffffff';
    var txt = gs.textColor || '#1f2937';
    var html = '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        + '<link href="https://fonts.googleapis.com/css2?family=' + encodeURIComponent(font) + ':wght@400;600;700;800&display=swap" rel="stylesheet">'
        + '<style>*{box-sizing:border-box;margin:0;padding:0}body{font-family:"'+font+'",system-ui,sans-serif;color:'+txt+';background:'+bg+';line-height:1.7}'
        + 'img{max-width:100%;height:auto}a{color:inherit;text-decoration:none}details summary{cursor:pointer}'
        + '.sec-inner{max-width:1100px;margin:0 auto;padding:0 24px}'
        + '.el-wrap{margin-bottom:20px}.el-wrap:last-child{margin-bottom:0}'
        + '.btn-el{display:inline-block;text-align:center;font-weight:700;text-decoration:none;transition:transform .15s}'
        + '.btn-el:hover{transform:translateY(-2px)}'
        + '.grid{display:grid;gap:24px;align-items:start}'
        + '</style></head><body>';
    d.sections.forEach(function(sec) {
        var sBg = sec.bg || bg;
        var sPad = sec.padding || '60px 0';
        var bgI = sec.bgImage ? 'background-image:url(\''+sec.bgImage+'\');background-size:cover;background-position:center;' : '';
        html += '<section style="background:'+sBg+';padding:'+sPad+';'+bgI+'">';
        html += '<div class="sec-inner">';
        var cols = sec.columns || [];
        if (cols.length > 1) {
            var fr = cols.map(function(c) { return wFr(c.width); }).join(' ');
            html += '<div class="grid" style="grid-template-columns:'+fr+'">';
            cols.forEach(function(col) { html += '<div>'; renderEls(col.elements||[], primary); html += '</div>'; });
            html += '</div>';
        } else {
            cols.forEach(function(col) { renderEls(col.elements||[], primary); });
        }
        html += '</div></section>';
    });
    html += '</body></html>';
    function renderEls(els, p) { els.forEach(function(e) { html += '<div class="el-wrap">' + renderEl(e, p) + '</div>'; }); }
    var doc = frame.contentDocument || frame.contentWindow.document;
    doc.open(); doc.write(html); doc.close();
    document.addEventListener('keydown', function esc(e) { if (e.key==='Escape') { overlay.style.display='none'; document.removeEventListener('keydown',esc); } });
};

function renderEl(e, p) {
    var t = e.type||''; var c = e.content||{}; var s = e.styles||{};
    var st = css(s);
    switch(t) {
        case 'headline': return '<'+(c.tag||'h2')+' style="'+st+'">'+(c.html||esc(c.text||'Ueberschrift'))+'</'+(c.tag||'h2')+'>';
        case 'text': return '<div style="'+st+'">'+(c.html||esc(c.text||''))+'</div>';
        case 'image': var src=c.src||c.url||''; return src?'<img src="'+esc(src)+'" alt="'+esc(c.alt||'')+'" style="border-radius:'+(c.borderRadius||'8px')+';'+st+'" loading="lazy">':'';
        case 'button': return '<a href="'+esc(c.url||'#')+'" class="btn-el" style="background:'+(s.bgColor||p)+';color:'+(s.color||'#fff')+';padding:'+(s.padding||'14px 32px')+';border-radius:'+(s.borderRadius||'12px')+';font-size:'+(s.fontSize||'18px')+';'+st+'">'+esc(c.text||'Button')+'</a>';
        case 'video': var u=c.embedUrl||''; return u?'<div style="position:relative;padding-bottom:56.25%;height:0;border-radius:12px;overflow:hidden;'+st+'"><iframe src="'+esc(u)+'" style="position:absolute;inset:0;width:100%;height:100%" frameborder="0" allowfullscreen></iframe></div>':'<div style="background:#f1f5f9;border-radius:12px;padding:40px;text-align:center;color:#9ca3af">Video-Platzhalter</div>';
        case 'divider': return '<hr style="border:none;border-top:'+(s.thickness||'1')+'px solid '+(s.color||'#e2e8f0')+';margin:'+(s.margin||'24px 0')+'">';
        case 'spacer': return '<div style="height:'+(c.height||'40px')+'"></div>';
        case 'list': var items=c.items||[]; var ic=c.icon||'✓'; var li=''; items.forEach(function(i){var tx=typeof i==='string'?i:(i.text||''); li+='<li style="display:flex;gap:10px;margin-bottom:10px;align-items:flex-start"><span style="color:'+p+';font-weight:700;flex-shrink:0">'+ic+'</span><span>'+esc(tx)+'</span></li>';}); return '<ul style="list-style:none;padding:0;'+st+'">'+li+'</ul>';
        case 'testimonial': var stars=''; for(var i=0;i<(c.rating||5);i++) stars+='★'; return '<div style="background:#f8fafc;border-radius:16px;padding:28px;'+st+'"><div style="color:#f59e0b;margin-bottom:10px;font-size:18px">'+stars+'</div><p style="font-style:italic;margin-bottom:14px;font-size:16px;line-height:1.6">"'+esc(c.quote||c.text||'')+'"</p><div style="font-weight:700;font-size:14px">'+esc(c.author||'')+'</div></div>';
        case 'faq': var fh=''; (c.items||[]).forEach(function(f){fh+='<details style="background:#f8fafc;border-radius:12px;padding:18px;margin-bottom:10px"><summary style="font-weight:700;font-size:16px">'+esc(f.question||f.q||'')+'</summary><p style="margin-top:12px;opacity:.75;line-height:1.6">'+esc(f.answer||f.a||'')+'</p></details>';}); return fh;
        case 'price_box': return '<div style="background:#fff;border:2px solid #e2e8f0;border-radius:20px;padding:36px;text-align:center;'+st+'"><h3 style="font-size:20px;font-weight:700;margin-bottom:8px">'+esc(c.title||'')+'</h3><div style="font-size:42px;font-weight:800;color:'+p+';margin:12px 0 8px">'+esc(c.price||'')+'</div>'+(c.subtitle?'<p style="color:#6b7280;margin-bottom:20px">'+esc(c.subtitle)+'</p>':'')+'<ul style="list-style:none;padding:0;margin:20px 0">'+((c.features||[]).map(function(f){return '<li style="padding:8px 0;border-bottom:1px solid #f3f4f6;display:flex;align-items:center;justify-content:center;gap:8px"><span style="color:'+p+';font-weight:700">✓</span> '+esc(typeof f==='string'?f:(f.text||''))+'</li>';}).join(''))+'</ul><a href="'+esc(c.buttonUrl||'#')+'" class="btn-el" style="display:inline-block;background:'+p+';color:#fff;padding:14px 32px;border-radius:12px;font-size:16px;margin-top:8px">'+esc(c.buttonText||'Jetzt kaufen')+'</a></div>';
        case 'icon': return '<div style="text-align:center;font-size:'+(s.fontSize||'48px')+';'+st+'">'+(c.icon||'⭐')+'</div>';
        case 'html': return c.html||'';
        case 'countdown': return '<div style="text-align:center;padding:24px;background:#1e293b;border-radius:12px;color:#fff"><p style="margin-bottom:12px;font-size:14px;opacity:.8">Angebot endet in:</p><div style="display:flex;justify-content:center;gap:12px"><div style="background:#334155;padding:12px 16px;border-radius:8px;font-size:28px;font-weight:700">00<div style="font-size:10px;font-weight:400;opacity:.6">Std</div></div><div style="background:#334155;padding:12px 16px;border-radius:8px;font-size:28px;font-weight:700">00<div style="font-size:10px;font-weight:400;opacity:.6">Min</div></div><div style="background:#334155;padding:12px 16px;border-radius:8px;font-size:28px;font-weight:700">00<div style="font-size:10px;font-weight:400;opacity:.6">Sek</div></div></div></div>';
        default: return '<div style="padding:20px;background:#f8fafc;border-radius:8px;text-align:center;color:#9ca3af;font-size:14px">['+t+']</div>';
    }
}
function css(s) {
    var m={fontSize:'font-size',color:'color',textAlign:'text-align',fontWeight:'font-weight',lineHeight:'line-height',margin:'margin',padding:'padding',borderRadius:'border-radius',bgColor:'background',maxWidth:'max-width'};
    var r=''; for(var k in s){if(m[k]&&s[k]!=='') r+=m[k]+':'+s[k]+';';} return r;
}
function esc(s) { var d=document.createElement('div'); d.textContent=s; return d.innerHTML; }
function wFr(w) { return ({'1/4':'1fr','1/3':'1fr','1/2':'1fr','2/3':'2fr','3/4':'3fr','1':'1fr'})[w]||'1fr'; }

})();
