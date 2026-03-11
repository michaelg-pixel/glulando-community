/**
 * glulando.de — Page Builder Wizard Apply v2.1
 * FIX: Hook into render() instead of setTimeout to avoid race condition
 * Alle Sections, 2-Spalten Hero, branchen-spezifische Texte, Dark-Mode-Fix
 */
(function() {
if (typeof LPBuilder === 'undefined') return;

var BRANCH = {
    fitness: {
        hero: ['Dein Koerper. Dein Ziel. Dein Plan.', 'Individuelles Coaching fuer nachhaltige Fitness-Ergebnisse — ohne Crash-Diaeten und Uebertraining.'],
        problem: ['Warum 90% aller Fitness-Plaene scheitern', 'Generische Trainingsplaene ignorieren deinen Koerpertyp, Alltag und Ernaehrung. Das Ergebnis: Frust, Stillstand, Aufgeben.'],
        benefits: ['Individueller Trainingsplan fuer deinen Koerpertyp', 'Ernaehrungskonzept ohne Verzicht', 'Woechentliche Check-ins und Anpassungen', 'Zugang zur exklusiven Community'],
        testimonials: [{ q:'Nach 8 Wochen hab ich mein Wunschgewicht erreicht — und halte es seit 6 Monaten!', a:'Laura M., 34' }],
        faq: [{ q:'Brauche ich ein Fitnessstudio?', a:'Nein, alle Uebungen sind auch zuhause machbar.' },{ q:'Wie schnell sehe ich Ergebnisse?', a:'Die meisten Teilnehmer spueren nach 2-3 Wochen erste Veraenderungen.' }],
        price: { title:'Fitness-Coaching', price:'\u20ac97/Monat', feats:['Individueller Trainingsplan','Ernaehrungsguide','Woechentliche Anpassungen','Community-Zugang'] },
        cta: 'Starte deine Transformation'
    },
    business: {
        hero: ['Skaliere dein Business. Systematisch.', 'Erprobte Strategien fuer Unternehmer, die vom Selbstaendigen zum Unternehmer wachsen wollen.'],
        problem: ['Du arbeitest IM Business statt AM Business', 'Zu viele Aufgaben, zu wenig System. Ohne klare Prozesse bleibst du der Flaschenhals deines eigenen Unternehmens.'],
        benefits: ['Klare Skalierungs-Roadmap fuer dein Business', 'Automatisierte Prozesse die Zeit freisetzen', 'Bewaehrte Frameworks fuer Team-Aufbau', 'Netzwerk aus erfolgreichen Unternehmern'],
        testimonials: [{ q:'Umsatz verdreifacht in 6 Monaten — und endlich wieder Wochenenden frei.', a:'Stefan K., E-Commerce' }],
        faq: [{ q:'Fuer welche Branche passt das?', a:'Die Frameworks funktionieren branchenuebergreifend fuer jedes dienstleistungs- oder produktbasierte Business.' },{ q:'Wie viel Zeit muss ich investieren?', a:'Plane 3-5 Stunden pro Woche ein fuer maximale Ergebnisse.' }],
        price: { title:'Business-Coaching', price:'\u20ac297/Monat', feats:['1:1 Strategie-Sessions','Skalierungs-Frameworks','Prozess-Automatisierung','Mastermind-Zugang'] },
        cta: 'Business-Strategie starten'
    },
    therapie: {
        hero: ['Finde zurueck zu dir selbst.', 'Professionelle Begleitung auf deinem Weg zu mehr innerer Ruhe, Klarheit und Lebensfreude.'],
        problem: ['Wenn der Alltag zur Belastung wird', 'Stress, Erschoepfung und innere Unruhe sind keine Schwaeche — sondern Signale, dass etwas sich aendern darf.'],
        benefits: ['Geschuetzter Raum fuer deine Themen', 'Wissenschaftlich fundierte Methoden', 'Flexible Online- und Vor-Ort-Termine', 'Nachhaltige Strategien fuer den Alltag'],
        testimonials: [{ q:'Endlich jemand, der wirklich zuhoert und mir konkrete Werkzeuge an die Hand gibt.', a:'Anna R.' }],
        faq: [{ q:'Ist das Coaching oder Therapie?', a:'Coaching fuer persoenliches Wachstum. Bei klinischen Diagnosen verweise ich an Fachkollegen.' },{ q:'Wie laufen Online-Sessions ab?', a:'Per Videokonferenz, 50 Minuten, in einem geschuetzten Rahmen.' }],
        price: { title:'Coaching-Paket', price:'\u20ac120/Session', feats:['50 Min. Einzelsession','Individuelle Uebungen','E-Mail-Support zwischen Sessions'] },
        cta: 'Erstgespraech vereinbaren'
    },
    ecommerce: {
        hero: ['Dein Shop. Deine Marke. Dein Erfolg.', 'Von der Produktidee zum profitablen Online-Shop — mit erprobten Strategien fuer Etsy, Shopify & Co.'],
        problem: ['Produkte hochladen reicht nicht', 'Ohne Strategie fuer SEO, Bilder und Pricing verschwinden deine Produkte in der Masse.'],
        benefits: ['Optimierte Produktlistings die gefunden werden', 'Preisstrategie fuer maximale Marge', 'Automatisierte Fulfillment-Prozesse', 'Skalierung auf mehrere Plattformen'],
        testimonials: [{ q:'Von 5 auf 120 Bestellungen pro Monat in nur 3 Monaten.', a:'Melanie F., Etsy-Shop' }],
        faq: [{ q:'Welche Plattform ist die beste?', a:'Das haengt von deinem Produkt ab — wir finden gemeinsam die richtige.' },{ q:'Brauche ich Startkapital?', a:'Fuer digitale Produkte kannst du mit unter 100\u20ac starten.' }],
        price: { title:'E-Commerce Kurs', price:'\u20ac197', feats:['12 Video-Module','Shop-Templates','Listing-Optimierung','Community-Zugang'] },
        cta: 'Shop-Strategie starten'
    },
    creator: {
        hero: ['Content der begeistert.', 'Baue dir eine treue Community auf und verwandle deine Kreativitaet in ein nachhaltiges Einkommen.'],
        problem: ['Viele Follower, wenig Umsatz?', 'Reichweite allein zahlt keine Rechnungen. Was fehlt, ist eine Strategie die Fans in Kunden verwandelt.'],
        benefits: ['Content-Strategie die organisch waechst', 'Monetarisierung ohne Authentizitaet zu verlieren', 'Community-Building das Vertrauen schafft', 'Passive Einkommensquellen aufbauen'],
        testimonials: [{ q:'Endlich verdiene ich mit dem Geld, was ich sowieso am liebsten mache!', a:'Lena D., Content Creator' }],
        faq: [{ q:'Ab wie vielen Followern lohnt sich Monetarisierung?', a:'Schon ab 1.000 echten Fans kannst du profitabel sein.' }],
        price: { title:'Creator Academy', price:'\u20ac147', feats:['8 Module Content-Strategie','Monetarisierungs-Blueprints','Templates & Vorlagen'] },
        cta: 'Creator-Reise starten'
    },
    berater: {
        hero: ['Ergebnisse statt Theorie.', 'Wir helfen Unternehmen, ihre groessten Herausforderungen in messbaren Erfolg zu verwandeln.'],
        problem: ['Komplexitaet bremst Wachstum', 'Fragmentierte Prozesse, unklare Zustaendigkeiten und fehlende Daten kosten Unternehmen Millionen.'],
        benefits: ['Datengetriebene Analyse & Strategie', 'Praxiserprobte Frameworks', 'Hands-on Umsetzungsbegleitung', 'Messbare KPIs ab Tag 1'],
        testimonials: [{ q:'Die Zusammenarbeit hat unsere Conversion-Rate um 340% gesteigert.', a:'Thomas W., CEO TechStart GmbH' }],
        faq: [{ q:'Wie lange dauert ein typisches Projekt?', a:'Je nach Scope 4-12 Wochen — wir definieren Milestones vorab.' },{ q:'Arbeitet ihr auch mit Startups?', a:'Ja, wir haben spezielle Pakete fuer fruehphasige Unternehmen.' }],
        price: { title:'Beratungspaket', price:'Auf Anfrage', feats:['Initiales Audit','Strategie-Workshop','Umsetzungsbegleitung','Monatliches Reporting'] },
        cta: 'Erstberatung anfragen'
    }
};

function el(type, content, styles) { return { type:type, content:content||{}, styles:styles||{} }; }
function col1(bg, pad, els) { return { bg:bg, padding:pad, columns:[{ width:'1', elements:els }] }; }
function col2(bg, pad, elsL, elsR, wL, wR) { return { bg:bg, padding:pad, columns:[{ width:wL||'1/2', elements:elsL },{ width:wR||'1/2', elements:elsR }] }; }
function alt(c) {
    if (c.bg === '#ffffff' || c.bg === '#fffbeb' || c.bg === '#faf5ff' || c.bg === '#f0fdf4') return c.hero || '#f8fafc';
    var b = c.bg; try { var n = parseInt(b.slice(1),16); return '#'+('000000'+((n+0x0a0a0a)&0xffffff).toString(16)).slice(-6); } catch(e) { return c.bg; }
}
function rnd() { return Math.random().toString(36).substr(2, 6); }
function br(bp, key, fallback) { var b = BRANCH[bp]; return b && b[key] ? b[key] : fallback; }

var SEC = {
    hero: function(c, bp) {
        var t = br(bp,'hero',['Deine Ueberschrift hier','Beschreibe kurz dein Angebot.']);
        var cta = br(bp,'cta','Jetzt starten');
        return col2(c.bg, '80px 0', [
            el('headline',{text:t[0],tag:'h1'},{fontSize:'42px',fontWeight:'800',color:c.text,lineHeight:'1.15'}),
            el('text',{text:t[1]},{fontSize:'17px',color:c.text+'bb',margin:'16px 0 28px',lineHeight:'1.7'}),
            el('button',{text:cta,url:'#'},{bgColor:c.primary,color:'#fff',padding:'16px 36px',borderRadius:'12px',fontSize:'17px'})
        ],[
            el('image',{src:'',alt:'Hero Bild',borderRadius:'16px'},{maxWidth:'100%'})
        ],'1/2','1/2');
    },
    problem: function(c, bp) {
        var t = br(bp,'problem',['Das Problem','Beschreibe das Problem deiner Zielgruppe.']);
        return col1(alt(c),'60px 0',[
            el('headline',{text:t[0],tag:'h2'},{fontSize:'30px',fontWeight:'700',textAlign:'center',color:c.text}),
            el('text',{text:t[1]},{fontSize:'16px',textAlign:'center',color:c.text+'aa',maxWidth:'620px',margin:'12px auto',lineHeight:'1.7'})
        ]);
    },
    video: function(c) { return col1(c.bg,'60px 0',[
        el('headline',{text:'Schau dir das an',tag:'h2'},{fontSize:'28px',fontWeight:'700',textAlign:'center',color:c.text,margin:'0 0 24px'}),
        el('video',{embedUrl:''},{maxWidth:'800px',margin:'0 auto'})
    ]);},
    benefits: function(c, bp) {
        var items = br(bp,'benefits',['Vorteil 1','Vorteil 2','Vorteil 3']);
        return col1(alt(c),'60px 0',[
            el('headline',{text:'Das bekommst du',tag:'h2'},{fontSize:'30px',fontWeight:'700',textAlign:'center',color:c.text,margin:'0 0 28px'}),
            el('list',{items:items,icon:'\u2713'},{fontSize:'16px',maxWidth:'620px',margin:'0 auto'})
        ]);
    },
    testimonials: function(c, bp) {
        var t = br(bp,'testimonials',[{q:'Absolut empfehlenswert!',a:'Max M.'}]);
        return col1(c.bg,'60px 0',[
            el('headline',{text:'Das sagen unsere Kunden',tag:'h2'},{fontSize:'28px',fontWeight:'700',textAlign:'center',color:c.text,margin:'0 0 24px'}),
            el('testimonial',{quote:t[0].q,author:t[0].a,rating:5},{maxWidth:'620px',margin:'0 auto'})
        ]);
    },
    price_box: function(c, bp) {
        var p = br(bp,'price',{title:'Premium Paket',price:'\u20ac97',feats:['Feature 1','Feature 2','Feature 3']});
        return col1(alt(c),'60px 0',[
            el('price_box',{title:p.title,price:p.price,features:p.feats,buttonText:'Jetzt sichern',buttonUrl:'#'},{maxWidth:'420px',margin:'0 auto'})
        ]);
    },
    faq: function(c, bp) {
        var items = br(bp,'faq',[{q:'Frage 1?',a:'Antwort...'},{q:'Frage 2?',a:'Antwort...'}]);
        return col1(c.bg,'60px 0',[
            el('headline',{text:'Haeufige Fragen',tag:'h2'},{fontSize:'28px',fontWeight:'700',textAlign:'center',color:c.text,margin:'0 0 24px'}),
            el('faq',{items:items},{maxWidth:'700px',margin:'0 auto'})
        ]);
    },
    cta: function(c, bp) {
        var cta = br(bp,'cta','Jetzt starten');
        return col1(c.primary,'60px 0',[
            el('headline',{text:'Bereit loszulegen?',tag:'h2'},{fontSize:'32px',fontWeight:'800',textAlign:'center',color:'#ffffff'}),
            el('text',{text:'Starte jetzt und sichere dir deinen Platz.'},{fontSize:'16px',textAlign:'center',color:'#ffffffcc',margin:'8px auto 24px'}),
            el('button',{text:cta,url:'#'},{bgColor:'#ffffff',color:c.primary,padding:'16px 40px',borderRadius:'12px',fontSize:'18px'})
        ]);
    },
    about: function(c) {
        return col2(c.bg,'60px 0',[
            el('image',{src:'',alt:'Ueber mich',borderRadius:'16px'},{maxWidth:'100%'})
        ],[
            el('headline',{text:'Ueber mich',tag:'h2'},{fontSize:'28px',fontWeight:'700',color:c.text}),
            el('text',{text:'Erzaehle deine Geschichte — was treibt dich an, warum machst du das, was qualifiziert dich?'},{fontSize:'15px',color:c.text+'aa',margin:'12px 0',lineHeight:'1.7'}),
            el('button',{text:'Mehr erfahren',url:'#'},{bgColor:'transparent',color:c.primary,padding:'12px 28px',borderRadius:'10px',fontSize:'15px'})
        ],'2/5','3/5');
    },
    booking: function(c) { return col1(alt(c),'60px 0',[
        el('headline',{text:'Termin buchen',tag:'h2'},{fontSize:'28px',fontWeight:'700',textAlign:'center',color:c.text}),
        el('text',{text:'Waehle einen passenden Termin fuer dein kostenloses Erstgespraech.'},{fontSize:'15px',textAlign:'center',color:c.text+'aa',margin:'8px auto 24px',maxWidth:'500px'}),
        el('button',{text:'Kostenloses Erstgespraech',url:'#'},{bgColor:c.primary,color:'#fff',padding:'16px 40px',borderRadius:'12px',fontSize:'17px'})
    ]);},
    chapters: function(c) { return col1(alt(c),'60px 0',[
        el('headline',{text:'Kurs-Inhalte',tag:'h2'},{fontSize:'28px',fontWeight:'700',textAlign:'center',color:c.text,margin:'0 0 24px'}),
        el('list',{items:['Modul 1 — Grundlagen & Mindset','Modul 2 — Strategie & Planung','Modul 3 — Umsetzung & Optimierung','Modul 4 — Skalierung & Wachstum'],icon:'\uD83D\uDCD8'},{fontSize:'16px',maxWidth:'620px',margin:'0 auto'})
    ]);},
    guarantee: function(c) { return col1(c.bg,'48px 0',[
        el('icon',{icon:'\uD83D\uDEE1\uFE0F'},{fontSize:'48px',textAlign:'center'}),
        el('headline',{text:'100% Zufriedenheitsgarantie',tag:'h3'},{fontSize:'22px',fontWeight:'700',textAlign:'center',color:c.text,margin:'12px 0 8px'}),
        el('text',{text:'Teste alles 14 Tage risikofrei. Wenn du nicht zufrieden bist, bekommst du dein Geld zurueck — ohne Fragen.'},{fontSize:'15px',textAlign:'center',color:c.text+'aa',maxWidth:'500px',margin:'0 auto'})
    ]);},
    products: function(c) { return col1(alt(c),'60px 0',[
        el('headline',{text:'Unsere Produkte',tag:'h2'},{fontSize:'28px',fontWeight:'700',textAlign:'center',color:c.text,margin:'0 0 24px'}),
        el('text',{text:'Entdecke handverlesene Produkte, die echten Mehrwert bieten.'},{fontSize:'16px',textAlign:'center',color:c.text+'aa',maxWidth:'500px',margin:'0 auto 24px'}),
        el('list',{items:['Produkt 1 — Bestseller','Produkt 2 — Neu im Shop','Produkt 3 — Bundle-Angebot'],icon:'\uD83D\uDECD\uFE0F'},{fontSize:'16px',maxWidth:'620px',margin:'0 auto'})
    ]);},
    portfolio: function(c) { return col1(c.bg,'60px 0',[
        el('headline',{text:'Ausgewaehlte Arbeiten',tag:'h2'},{fontSize:'28px',fontWeight:'700',textAlign:'center',color:c.text,margin:'0 0 24px'}),
        el('text',{text:'Ein Auszug aus meinen besten Projekten und Kollaborationen.'},{fontSize:'16px',textAlign:'center',color:c.text+'aa',maxWidth:'500px',margin:'0 auto 24px'}),
        el('image',{src:'',alt:'Portfolio',borderRadius:'12px'},{maxWidth:'800px',margin:'0 auto'})
    ]);},
    services: function(c) { return col1(alt(c),'60px 0',[
        el('headline',{text:'Unsere Leistungen',tag:'h2'},{fontSize:'28px',fontWeight:'700',textAlign:'center',color:c.text,margin:'0 0 24px'}),
        el('list',{items:['Strategie-Beratung & Analyse','Konzeption & Umsetzung','Laufende Optimierung & Reporting','Workshops & Schulungen'],icon:'\u26A1'},{fontSize:'16px',maxWidth:'620px',margin:'0 auto'})
    ]);},
    cases: function(c) { return col1(c.bg,'60px 0',[
        el('headline',{text:'Erfolgsgeschichten',tag:'h2'},{fontSize:'28px',fontWeight:'700',textAlign:'center',color:c.text,margin:'0 0 24px'}),
        el('testimonial',{quote:'Innerhalb von 3 Monaten konnten wir unseren Umsatz verdoppeln.',author:'TechStart GmbH',rating:5},{maxWidth:'620px',margin:'0 auto 16px'}),
        el('testimonial',{quote:'Die beste Investition die wir je getaetigt haben.',author:'Marketingagentur Weber',rating:5},{maxWidth:'620px',margin:'0 auto'})
    ]);},
    contact: function(c) { return col1(alt(c),'60px 0',[
        el('headline',{text:'Kontakt aufnehmen',tag:'h2'},{fontSize:'28px',fontWeight:'700',textAlign:'center',color:c.text}),
        el('text',{text:'Lass uns unverbindlich sprechen — schreib uns oder buche direkt einen Termin.'},{fontSize:'15px',textAlign:'center',color:c.text+'aa',maxWidth:'500px',margin:'8px auto 24px'}),
        el('button',{text:'Jetzt Kontakt aufnehmen',url:'#'},{bgColor:c.primary,color:'#fff',padding:'16px 36px',borderRadius:'12px',fontSize:'17px'})
    ]);}
};

// ─── Wizard Apply: Hook into render() to fire AFTER load completes ───
var _wizardApplied = false;
var origRender = LPBuilder.render;
LPBuilder.render = function() {
    origRender();
    if (!_wizardApplied) { _wizardApplied = true; applyWizard(); }
};

function applyWizard() {
    var raw = sessionStorage.getItem('pb-wizard'); if (!raw) return;
    sessionStorage.removeItem('pb-wizard');
    try { var wiz = JSON.parse(raw); } catch(e) { return; }
    var d = LPBuilder.getData();
    if (d.sections && d.sections.length > 0) return;
    var c = wiz.colors || { primary:'#8b5cf6', bg:'#ffffff', text:'#1f2937' };
    c.hero = BRANCH[wiz.blueprint] ? alt(c) : (c.bg === '#ffffff' ? '#f8fafc' : c.bg);
    d.globalStyles = { primaryColor:c.primary, bgColor:c.bg, textColor:c.text, fontFamily:'Inter' };
    var bp = wiz.blueprint || null;
    var names = wiz.blueprintSections;
    if (!names || !names.length) {
        var g = { leads:['hero','benefits','about','faq','cta'], sales:['hero','problem','benefits','price_box','guarantee','faq','cta'], webinar:['hero','video','benefits','booking','cta'], brand:['hero','about','benefits','testimonials','cta'] };
        names = g[wiz.goal] || ['hero','benefits','cta'];
    }
    d.sections = names.map(function(n) {
        var fn = SEC[n]; var t = fn ? fn(c, bp) : col1(c.bg,'60px 0',[el('headline',{text:n.charAt(0).toUpperCase()+n.slice(1),tag:'h2'},{fontSize:'28px',fontWeight:'700',textAlign:'center',color:c.text})]);
        return { id:'s_'+rnd(), bg:t.bg, padding:t.padding, bgImage:'', columns:(t.columns||[]).map(function(col) {
            return { id:'c_'+rnd(), width:col.width||'1', elements:(col.elements||[]).map(function(e) {
                return { id:'e_'+rnd(), type:e.type, content:e.content||{}, styles:e.styles||{} };
            })};
        })};
    });
    LPBuilder.setData(d);
    Toast.success(names.length + ' Sections geladen — passe sie jetzt an!');
}

// ─── Preview Override ───
LPBuilder.openPreview = function() {
    var d = LPBuilder.getData();
    if (!d.sections || !d.sections.length) { Toast.info('Fuege zuerst Inhalte hinzu'); return; }
    var overlay = document.getElementById('builder-preview-overlay');
    var frame = document.getElementById('builder-preview-frame');
    if (!overlay || !frame) return;
    overlay.style.display = 'block';
    var btnWrap = overlay.querySelector('div[style]');
    if (btnWrap && btnWrap.style.position === 'absolute') {
        btnWrap.innerHTML = '<button id="pv-close-btn" style="background:#fff;border:none;border-radius:12px;padding:12px 28px;cursor:pointer;font-size:15px;font-weight:700;box-shadow:0 4px 20px rgba(0,0,0,.35);display:flex;align-items:center;gap:10px;color:#1f2937"><i class="fas fa-arrow-left"></i> Zurueck zum Editor</button>';
        btnWrap.querySelector('#pv-close-btn').onclick = function() { overlay.style.display = 'none'; };
    }
    var gs = d.globalStyles || {};
    var font = gs.fontFamily || 'Inter';
    var primary = gs.primaryColor || '#8b5cf6';
    var bg = gs.bgColor || '#ffffff';
    var txt = gs.textColor || '#1f2937';
    var html = '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        + '<link href="https://fonts.googleapis.com/css2?family='+encodeURIComponent(font)+':wght@400;600;700;800&display=swap" rel="stylesheet">'
        + '<style>*{box-sizing:border-box;margin:0;padding:0}body{font-family:"'+font+'",system-ui,sans-serif;color:'+txt+';background:'+bg+';line-height:1.7}'
        + 'img{max-width:100%;height:auto}a{color:inherit;text-decoration:none}details summary{cursor:pointer}'
        + '.si{max-width:1100px;margin:0 auto;padding:0 24px}.ew{margin-bottom:20px}.ew:last-child{margin-bottom:0}'
        + '.grid{display:grid;gap:28px;align-items:center}'
        + '@media(max-width:768px){.grid{grid-template-columns:1fr!important}}</style></head><body>';
    d.sections.forEach(function(sec) {
        var sBg = sec.bg||bg, sPad = sec.padding||'60px 0';
        var bgI = sec.bgImage ? 'background-image:url(\''+sec.bgImage+'\');background-size:cover;background-position:center;' : '';
        html += '<section style="background:'+sBg+';padding:'+sPad+';'+bgI+'"><div class="si">';
        var cols = sec.columns||[];
        if (cols.length > 1) {
            html += '<div class="grid" style="grid-template-columns:'+cols.map(function(c){return wFr(c.width)}).join(' ')+'">';
            cols.forEach(function(col){html+='<div>';(col.elements||[]).forEach(function(e){html+='<div class="ew">'+renderEl(e,primary)+'</div>';});html+='</div>';});
            html += '</div>';
        } else { cols.forEach(function(col){(col.elements||[]).forEach(function(e){html+='<div class="ew">'+renderEl(e,primary)+'</div>';});}); }
        html += '</div></section>';
    });
    html += '</body></html>';
    var doc = frame.contentDocument || frame.contentWindow.document; doc.open(); doc.write(html); doc.close();
    document.addEventListener('keydown', function esc(e) { if(e.key==='Escape'){overlay.style.display='none';document.removeEventListener('keydown',esc);} });
};

function renderEl(e,p){var t=e.type||'',c=e.content||{},s=e.styles||{},st=css(s);switch(t){
case'headline':return'<'+(c.tag||'h2')+' style="'+st+'">'+(c.html||esc(c.text||''))+'</'+(c.tag||'h2')+'>';
case'text':return'<div style="'+st+'">'+(c.html||esc(c.text||''))+'</div>';
case'image':var src=c.src||c.url||'';if(!src)return'<div style="background:#e2e8f0;border-radius:'+(c.borderRadius||'16px')+';height:260px;display:flex;align-items:center;justify-content:center;color:#9ca3af;font-size:14px">Bild hier einfuegen</div>';return'<img src="'+esc(src)+'" style="border-radius:'+(c.borderRadius||'8px')+';width:100%" loading="lazy">';
case'button':return'<div style="text-align:'+(s.textAlign||'center')+'"><a href="'+esc(c.url||'#')+'" style="display:inline-block;background:'+(s.bgColor||p)+';color:'+(s.color||'#fff')+';padding:'+(s.padding||'14px 32px')+';border-radius:'+(s.borderRadius||'12px')+';font-size:'+(s.fontSize||'18px')+';font-weight:700'+(s.bgColor==='transparent'?';border:2px solid '+(s.color||p):'')+'">'+esc(c.text||'Button')+'</a></div>';
case'video':var u=c.embedUrl||'';return u?'<div style="position:relative;padding-bottom:56.25%;height:0;border-radius:12px;overflow:hidden"><iframe src="'+esc(u)+'" style="position:absolute;inset:0;width:100%;height:100%" frameborder="0" allowfullscreen></iframe></div>':'<div style="background:#1e293b;border-radius:12px;padding:60px;text-align:center;color:#64748b"><i class="fas fa-play-circle" style="font-size:48px;margin-bottom:12px;display:block"></i>Video hier einbetten</div>';
case'list':var items=c.items||[],ic=c.icon||'\u2713',li='';items.forEach(function(i){var tx=typeof i==='string'?i:(i.text||'');li+='<li style="display:flex;gap:10px;margin-bottom:12px;align-items:flex-start"><span style="color:'+p+';font-weight:700;flex-shrink:0">'+ic+'</span><span>'+esc(tx)+'</span></li>';});return'<ul style="list-style:none;padding:0;'+st+'">'+li+'</ul>';
case'testimonial':var stars='';for(var i=0;i<(c.rating||5);i++)stars+='\u2605';return'<div style="background:rgba(0,0,0,.04);border-radius:16px;padding:28px;'+st+'"><div style="color:#f59e0b;margin-bottom:10px;font-size:18px">'+stars+'</div><p style="font-style:italic;margin-bottom:14px;font-size:16px;line-height:1.6">"'+esc(c.quote||c.text||'')+'"</p><div style="font-weight:700;font-size:14px">\u2014 '+esc(c.author||'')+'</div></div>';
case'faq':var fh='';(c.items||[]).forEach(function(f){fh+='<details style="background:rgba(0,0,0,.03);border-radius:12px;padding:18px;margin-bottom:10px"><summary style="font-weight:700;font-size:16px">'+esc(f.question||f.q||'')+'</summary><p style="margin-top:12px;opacity:.75;line-height:1.6">'+esc(f.answer||f.a||'')+'</p></details>';});return fh;
case'price_box':return'<div style="background:rgba(255,255,255,.9);border:2px solid rgba(0,0,0,.08);border-radius:20px;padding:36px;text-align:center;'+st+'"><h3 style="font-size:20px;font-weight:700;margin-bottom:8px">'+esc(c.title||'')+'</h3><div style="font-size:42px;font-weight:800;color:'+p+';margin:12px 0">'+esc(c.price||'')+'</div><ul style="list-style:none;padding:0;margin:20px 0">'+((c.features||[]).map(function(f){return'<li style="padding:8px 0;border-bottom:1px solid rgba(0,0,0,.05);display:flex;align-items:center;justify-content:center;gap:8px"><span style="color:'+p+'">\u2713</span> '+esc(typeof f==='string'?f:(f.text||''))+'</li>';}).join(''))+'</ul><a href="'+esc(c.buttonUrl||'#')+'" style="display:inline-block;background:'+p+';color:#fff;padding:14px 32px;border-radius:12px;font-size:16px;font-weight:700">'+esc(c.buttonText||'Jetzt kaufen')+'</a></div>';
case'icon':return'<div style="text-align:center;font-size:'+(s.fontSize||'48px')+';'+st+'">'+(c.icon||'\u2B50')+'</div>';
case'spacer':return'<div style="height:'+(c.height||'40px')+'"></div>';
case'divider':return'<hr style="border:none;border-top:'+(s.thickness||'1')+'px solid rgba(0,0,0,.1);margin:'+(s.margin||'24px 0')+'">';
case'countdown':return'<div style="text-align:center;padding:24px;background:#1e293b;border-radius:12px;color:#fff"><p style="margin-bottom:12px;font-size:14px;opacity:.8">Angebot endet in:</p><div style="display:flex;justify-content:center;gap:12px"><div style="background:#334155;padding:12px 16px;border-radius:8px;font-size:28px;font-weight:700">00<div style="font-size:10px;font-weight:400;opacity:.6">Std</div></div><div style="background:#334155;padding:12px 16px;border-radius:8px;font-size:28px;font-weight:700">00<div style="font-size:10px;font-weight:400;opacity:.6">Min</div></div></div></div>';
case'html':return c.html||'';
default:return'<div style="padding:20px;background:rgba(0,0,0,.04);border-radius:8px;text-align:center;color:#9ca3af">['+t+']</div>';}}
function css(s){var m={fontSize:'font-size',color:'color',textAlign:'text-align',fontWeight:'font-weight',lineHeight:'line-height',margin:'margin',padding:'padding',borderRadius:'border-radius',bgColor:'background',maxWidth:'max-width'};var r='';for(var k in s){if(m[k]&&s[k]!=='')r+=m[k]+':'+s[k]+';';}return r;}
function esc(s){var d=document.createElement('div');d.textContent=s;return d.innerHTML;}
function wFr(w){return({'1/4':'1fr','1/3':'1fr','2/5':'2fr','3/5':'3fr','1/2':'1fr','2/3':'2fr','3/4':'3fr','1':'1fr'})[w]||'1fr';}
})();
