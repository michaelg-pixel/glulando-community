/**
 * glulando.de — Page Builder Start Wizard v3.2
 * v3.2: Jedes Blueprint hat eigenes visuelles Design + Footer-Config wird mitgespeichert
 * v3.1: Fix sec() argument order
 * v3.0: 3-Modi-Design
 */
(function() {
if (typeof Router === 'undefined') return;

var BLUEPRINTS = [
    { id:'fitness', icon:'fas fa-dumbbell', label:'Fitness-Coach', color:'#f97316',
      headline:'Dein K\u00f6rper. Dein Ziel. Dein Plan.', sub:'Individuelles Coaching f\u00fcr nachhaltige Ergebnisse.',
      sections:['hero','problem','video','benefits','testimonials','price_box','faq','cta'] },
    { id:'business', icon:'fas fa-briefcase', label:'Business-Coach', color:'#6366f1',
      headline:'Skaliere dein Business. Systematisch.', sub:'Von der Selbst\u00e4ndigkeit zum skalierbaren Unternehmen.',
      sections:['hero','problem','benefits','chapters','testimonials','price_box','guarantee','faq','cta'] },
    { id:'webinar', icon:'fas fa-broadcast-tower', label:'Webinar/Event', color:'#0ea5e9',
      headline:'Sichere dir jetzt deinen Platz.', sub:'Live-Webinar f\u00fcr Coaches und Unternehmer.',
      sections:['hero','countdown','benefits','testimonials','cta','faq'] },
    { id:'therapie', icon:'fas fa-brain', label:'Therapeut/Coach', color:'#8b5cf6',
      headline:'Finde zur\u00fcck zu dir selbst.', sub:'Professionelle Begleitung auf deinem Weg.',
      sections:['hero','about','benefits','testimonials','booking','faq'] },
    { id:'ecommerce', icon:'fas fa-shopping-bag', label:'E-Commerce/Etsy', color:'#ec4899',
      headline:'Dein Shop. Deine Marke. Dein Erfolg.', sub:'Von der Idee zum profitablen Online-Shop.',
      sections:['hero','products','benefits','testimonials','cta'] },
    { id:'creator', icon:'fas fa-palette', label:'Content Creator', color:'#14b8a6',
      headline:'Content der begeistert.', sub:'Baue dir eine treue Community und monetarisiere.',
      sections:['hero','portfolio','about','cta'] },
    { id:'berater', icon:'fas fa-handshake', label:'Berater/Agentur', color:'#f59e0b',
      headline:'Ergebnisse statt Theorie.', sub:'Datengetriebene Strategien f\u00fcr messbares Wachstum.',
      sections:['hero','services','cases','testimonials','contact'] }
];

/* v3.2: Jedes Blueprint hat eigene Section-Farben, Hero-Layout und Akzente */
var BP_STYLES = {
    fitness:  { heroBg:'linear-gradient(135deg,#fff7ed,#fed7aa)', altBg:'#fff7ed', ctaBg:'#ea580c', heroLayout:'2-col', font:'Inter' },
    business: { heroBg:'linear-gradient(135deg,#eef2ff,#c7d2fe)', altBg:'#f5f3ff', ctaBg:'#4f46e5', heroLayout:'centered', font:'Inter' },
    webinar:  { heroBg:'linear-gradient(135deg,#f0f9ff,#bae6fd)', altBg:'#ecfeff', ctaBg:'#0284c7', heroLayout:'centered', font:'Inter' },
    therapie: { heroBg:'linear-gradient(135deg,#faf5ff,#e9d5ff)', altBg:'#faf5ff', ctaBg:'#7c3aed', heroLayout:'2-col', font:'Inter' },
    ecommerce:{ heroBg:'linear-gradient(135deg,#fdf2f8,#fce7f3)', altBg:'#fdf2f8', ctaBg:'#db2777', heroLayout:'2-col', font:'Inter' },
    creator:  { heroBg:'linear-gradient(135deg,#f0fdfa,#ccfbf1)', altBg:'#f0fdfa', ctaBg:'#0d9488', heroLayout:'centered', font:'Inter' },
    berater:  { heroBg:'linear-gradient(135deg,#fffbeb,#fde68a)', altBg:'#fffbeb', ctaBg:'#d97706', heroLayout:'2-col', font:'Inter' }
};

var STYLES = [
    { id:'light',bg:'#ffffff',text:'#1f2937',primary:'#8B5CF6',name:'Clean Light' },
    { id:'dark', bg:'#0f172a',text:'#f1f5f9',primary:'#38bdf8',name:'Dark Mode' },
    { id:'warm', bg:'#fffbeb',text:'#422006',primary:'#d97706',name:'Warm Earth' },
    { id:'bold', bg:'#faf5ff',text:'#1e1b4b',primary:'#7c3aed',name:'Bold Violet' },
    { id:'nature',bg:'#f0fdf4',text:'#14532d',primary:'#16a34a',name:'Forest Green' },
    { id:'mono', bg:'#ffffff',text:'#18181b',primary:'#18181b',name:'Minimal Mono' }
];

var state = { mode:'', blueprint:null, style:'light' };

function loadFA() {
    if (!document.querySelector('link[href*="font-awesome"]')) {
        var l=document.createElement('link');l.rel='stylesheet';l.href='https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css';document.head.appendChild(l);
    }
}

Router.add('/admin/page-builder/new', function(_, el) {
    Layout.setTitle('Neue Seite'); loadFA(); injectCSS();
    state = { mode:'', blueprint:null, style:'light' };
    el.innerHTML = '<div id="pb-root" class="pbr">'
        + '<div class="pbr-head"><button class="btn btn-ghost btn-sm" onclick="Router.navigate(\'/admin/landing-pages\')"><i class="fas fa-arrow-left"></i> Zur\u00fcck</button>'
        + '<h1 class="pbr-title">Neue Seite erstellen</h1></div>'
        + '<div id="pb-modes" class="pbr-modes">'
        + modeCard('empty','fas fa-square','Leere Seite beginnen','Starte mit leerem Canvas und baue selbst','#6b7280',false)
        + modeCard('template','fas fa-th-large','Template ausw\u00e4hlen','Fertige Vorlage mit echten Inhalten — sofort bereit','#6366f1',false)
        + modeCard('ki','fas fa-wand-magic-sparkles','Mit KI generieren','Gemini liest deinen RAG-Kontext und bef\u00fcllt die Seite','#8b5cf6',true)
        + '</div><div id="pb-step2" style="display:none"></div>'
        + '<div id="pb-bar" class="pbr-bar" style="display:none">'
        + '<div id="pb-style-row" style="display:none"><div class="pbr-style-label">Design-Style</div><div id="pb-styles" class="pbr-styles"></div></div>'
        + '<div class="pbr-bar-btns"><button id="pb-go-btn" class="pbr-btn-pri" onclick="PBStart.go()" disabled><i class="fas fa-arrow-right"></i> Weiter</button></div>'
        + '</div></div>';
}, { auth:true, role:'admin' });

function modeCard(id,icon,title,desc,color,badge) {
    return '<button class="pbr-mode-card" data-id="'+id+'" onclick="PBStart.pickMode(\''+id+'\')" style="--mc:'+color+'">'
        + (badge?'<span class="pbr-badge">KI \u2726</span>':'')
        + '<div class="pbr-mode-ico"><i class="'+icon+'"></i></div>'
        + '<div class="pbr-mode-title">'+title+'</div><div class="pbr-mode-desc">'+desc+'</div></button>';
}

function pickMode(id) {
    state.mode=id; state.blueprint=null;
    document.querySelectorAll('.pbr-mode-card').forEach(function(c){c.classList.toggle('sel',c.dataset.id===id);});
    var s2=document.getElementById('pb-step2'),bar=document.getElementById('pb-bar');
    var styleRow=document.getElementById('pb-style-row'),btn=document.getElementById('pb-go-btn');
    if (id==='empty'){s2.style.display='none';bar.style.display='flex';styleRow.style.display='block';renderStyles();state.blueprint='empty';btn.disabled=false;btn.innerHTML='<i class="fas fa-arrow-right"></i> Leeren Builder \u00f6ffnen';}
    else if (id==='template'||id==='ki'){s2.style.display='block';bar.style.display='flex';styleRow.style.display='block';btn.disabled=true;btn.innerHTML=id==='ki'?'<i class="fas fa-wand-magic-sparkles"></i> Mit KI generieren <span class="pbr-cost">3 Credits</span>':'<i class="fas fa-arrow-right"></i> Template laden';renderBlueprints(id);renderStyles();}
}

function renderBlueprints(mode) {
    var s2=document.getElementById('pb-step2');
    var label=mode==='ki'?'<div class="pbr-sec-label"><i class="fas fa-wand-magic-sparkles" style="color:#8b5cf6"></i> Blueprint w\u00e4hlen</div>':'<div class="pbr-sec-label"><i class="fas fa-th-large" style="color:#6366f1"></i> Template w\u00e4hlen</div>';
    var cards=BLUEPRINTS.map(function(bp){var secBadges=bp.sections.slice(0,6).map(function(s){return'<span class="pbr-sec-badge">'+s+'</span>';}).join('');return'<button class="pbr-bp-card" data-id="'+bp.id+'" onclick="PBStart.pickBP(\''+bp.id+'\')" style="--bpc:'+bp.color+'"><div class="pbr-bp-top"><div class="pbr-bp-ico" style="background:'+bp.color+'15"><i class="'+bp.icon+'" style="color:'+bp.color+'"></i></div><div><div class="pbr-bp-name">'+bp.label+'</div><div class="pbr-bp-count">'+bp.sections.length+' Sections</div></div></div><div class="pbr-bp-hl">\u201e'+bp.headline+'\u201c</div><div class="pbr-bp-sub">'+bp.sub+'</div><div class="pbr-bp-secs">'+secBadges+'</div></button>';}).join('');
    s2.innerHTML=label+'<div class="pbr-bp-grid">'+cards+'</div>';
}
function pickBP(id){state.blueprint=id;document.querySelectorAll('.pbr-bp-card').forEach(function(c){c.classList.toggle('sel',c.dataset.id===id);});var btn=document.getElementById('pb-go-btn');if(btn){btn.disabled=false;btn.innerHTML=state.mode==='ki'?'<i class="fas fa-wand-magic-sparkles"></i> KI startet jetzt <span class="pbr-cost">3 Credits</span>':'<i class="fas fa-arrow-right"></i> Template laden';}}
function renderStyles(){var c=document.getElementById('pb-styles');if(!c)return;c.innerHTML=STYLES.map(function(s){return'<button class="pbr-sty'+(state.style===s.id?' sel':'')+'" data-id="'+s.id+'" onclick="PBStart.pickStyle(\''+s.id+'\')"><span class="pbr-sty-dot" style="background:'+s.primary+'"></span>'+s.name+'</button>';}).join('');}
function pickStyle(id){state.style=id;document.querySelectorAll('.pbr-sty').forEach(function(c){c.classList.toggle('sel',c.dataset.id===id);});}

async function go() {
    var btn=document.getElementById('pb-go-btn');if(btn){btn.disabled=true;btn.innerHTML='<i class="fas fa-spinner fa-spin"></i> L\u00e4dt...';}
    var s=STYLES.find(function(x){return x.id===state.style;})||STYLES[0];
    var colors={primary:s.primary,bg:s.bg,text:s.text};
    try {
        if (state.mode==='ki') {
            var r=await API.post('/admin/lp-builder/ki-blueprint',{blueprint:state.blueprint,type:'landing',goal:'sales',colors:colors,title:'KI-Seite: '+(BLUEPRINTS.find(function(b){return b.id===state.blueprint;})||{label:'Seite'}).label});
            if(r&&r.id){Router.navigate('/admin/page-builder/'+r.id);return;}Toast.error((r&&r.message)||'KI-Fehler');
        } else {
            var pageData=state.blueprint==='empty'?{sections:[],globalStyles:{primaryColor:colors.primary,bgColor:colors.bg,textColor:colors.text,fontFamily:'Inter',footer:{layout:'inline',bgColor:'transparent',textColor:'#6B7280',borderTop:'1px solid #E5E7EB',fontSize:12,padding:12,columns:1,showPowered:true,copyrightText:'\u00a9 {year}',links:[{label:'Impressum',url:'/legal/impressum'},{label:'Datenschutz',url:'/legal/datenschutz'},{label:'AGB',url:'/legal/agb'}],social:{},about:{}}}}:buildPageData(state.blueprint,colors);
            var title=state.blueprint==='empty'?'Neue Seite':((BLUEPRINTS.find(function(b){return b.id===state.blueprint;})||{label:'Seite'}).label+' Seite');
            var r=await API.post('/admin/lp-builder/new/save',{pageData:pageData,title:title});
            if(r&&r.id){Router.navigate('/admin/page-builder/'+r.id);return;}
            if(r&&r.saved&&r.isNew&&r.id){Router.navigate('/admin/page-builder/'+r.id);return;}
            Toast.error('Fehler beim Erstellen — bitte erneut versuchen');
        }
    } catch(e){console.error('PBStart.go error:',e);Toast.error('Fehler: '+(e.message||'Netzwerk'));}
    if(btn){btn.disabled=false;btn.innerHTML='<i class="fas fa-arrow-right"></i> Wiederholen';}
}

function buildPageData(bp,colors) {
    var p=colors.primary,b=colors.bg,t=colors.text;
    var bps=BP_STYLES[bp]||BP_STYLES.fitness;
    var bpObj=BLUEPRINTS.find(function(x){return x.id===bp;});
    /* v3.2: Blueprint-spezifische Farben statt generischem altBg */
    var heroBg=b==='#0f172a'?'#1e293b':bps.heroBg;
    var altBg=b==='#0f172a'?'#1e293b':bps.altBg;
    var ctaC=bps.ctaBg;
    var r=function(){return Math.random().toString(36).substr(2,6);};
    var el=function(type,content,styles){return{id:'e_'+r(),type:type,content:content||{},styles:styles||{}};};
    var col=function(w,els){return{id:'c_'+r(),width:w,elements:els};};
    var sec=function(bg_,padOrCols,cols){var pad,columns;if(Array.isArray(padOrCols)){columns=padOrCols;pad=typeof cols==='string'?cols:'60px 0';}else{pad=padOrCols||'60px 0';columns=Array.isArray(cols)?cols:[];}return{id:'s_'+r(),bg:bg_,padding:pad,bgImage:'',columns:columns};};
    var h2=function(tx){return el('headline',{text:tx,tag:'h2'},{fontSize:'30px',fontWeight:'700',textAlign:'center',color:t,margin:'0 0 24px'});};
    var tx_=function(tx,mg){return el('text',{text:tx},{fontSize:'16px',textAlign:'center',color:t+'bb',maxWidth:'640px',margin:mg||'12px auto'});};
    var btn=function(tx,bg2,co2){return el('button',{text:tx,url:'#'},{bgColor:bg2||p,color:co2||'#fff',padding:'16px 36px',borderRadius:'12px',fontSize:'17px'});};

    var BP_DATA={
        fitness:{hl:'Dein K\u00f6rper. Dein Ziel. Dein Plan.',sub:'Individuelles Coaching f\u00fcr nachhaltige Fitness-Ergebnisse \u2014 ohne Crash-Di\u00e4ten.',cta:'Transformation starten',problem:'Warum scheitern 90% aller Fitness-Pl\u00e4ne?',prob_t:'Generische Pl\u00e4ne ignorieren deinen K\u00f6rpertyp, Alltag und deine Ern\u00e4hrung.',benefits:['\u2705 Individueller Trainingsplan','\u2705 Ern\u00e4hrung ohne Verzicht','\u2705 W\u00f6chentliche Anpassungen','\u2705 Community-Zugang'],price:'\u20ac97/Monat',price_title:'Fitness-Coaching',price_feats:['Individueller Plan','Ern\u00e4hrungsguide','Check-ins','Community'],q1:'Brauche ich ein Fitnessstudio?',a1:'Nein, alle \u00dcbungen funktionieren zuhause.',q2:'Wie schnell sehe ich Ergebnisse?',a2:'Die meisten sp\u00fcren nach 2-3 Wochen erste Ver\u00e4nderungen.'},
        business:{hl:'Skaliere dein Business. Systematisch.',sub:'Erprobte Strategien f\u00fcr Unternehmer, die wachsen wollen.',cta:'Business-Strategie starten',problem:'Du arbeitest IM Business statt AM Business',prob_t:'Zu viele Aufgaben, zu wenig System. Du bist der Flaschenhals.',benefits:['\uD83D\uDCCA Skalierungs-Roadmap','\u2699\uFE0F Automatisierte Prozesse','\uD83D\uDC65 Team-Aufbau Frameworks','\uD83C\uDF10 Unternehmer-Netzwerk'],price:'\u20ac297/Monat',price_title:'Business-Coaching',price_feats:['1:1 Strategie-Sessions','Frameworks','Prozesse','Mastermind'],q1:'F\u00fcr welche Branche?',a1:'Branchen\u00fcbergreifend f\u00fcr jedes dienstleistungsbasierte Business.',q2:'Wieviel Zeit ben\u00f6tige ich?',a2:'3-5 Stunden pro Woche.'},
        webinar:{hl:'Sichere dir jetzt deinen Platz.',sub:'Das Live-Webinar f\u00fcr Coaches, die ihr Business skalieren wollen.',cta:'Jetzt kostenlos anmelden',problem:'Warum die meisten Coaches stagnieren',prob_t:'Kein System, keine Prozesse.',benefits:['\uD83C\uDFAF Live-Strategie-Session','\uD83D\uDCD6 Bew\u00e4hrte Frameworks','\u2753 Q&A Runde','\uD83C\uDFAC Replay-Zugang'],price:'Kostenlos',price_title:'Webinar-Ticket',price_feats:['Live-Teilnahme','Workbook','Replay 30 Tage','Bonus-Material'],q1:'Ist das wirklich kostenlos?',a1:'Ja, 100% kostenlos.',q2:'Was passiert wenn ich verhindert bin?',a2:'Du erh\u00e4ltst den Replay-Link per E-Mail.'},
        therapie:{hl:'Finde zur\u00fcck zu dir selbst.',sub:'Professionelle Begleitung auf deinem Weg zu mehr Ruhe und Klarheit.',cta:'Erstgespr\u00e4ch buchen',problem:'Wenn der Alltag zur Belastung wird',prob_t:'Stress, Ersch\u00f6pfung und innere Unruhe sind Signale.',benefits:['\uD83D\uDEE1\uFE0F Gesch\u00fctzter Raum','\uD83E\uDDE0 Wissenschaftliche Methoden','\uD83D\uDCC5 Flexible Termine','\u2764\uFE0F Nachhaltige Strategien'],price:'\u20ac120/Session',price_title:'Coaching-Paket',price_feats:['50 Min. Session','Individuelle \u00dcbungen','E-Mail-Support'],q1:'Ist das Therapie?',a1:'Coaching f\u00fcr pers\u00f6nliches Wachstum, keine Therapie.',q2:'Online oder Vor-Ort?',a2:'Beide Optionen m\u00f6glich.'},
        ecommerce:{hl:'Dein Shop. Deine Marke. Dein Erfolg.',sub:'Von der Produktidee zum profitablen Online-Shop.',cta:'Shop-Strategie starten',problem:'Produkte hochladen reicht nicht',prob_t:'Ohne Strategie f\u00fcr SEO, Bilder und Pricing verschwinden deine Produkte.',benefits:['\uD83D\uDD0D Optimierte Listings','\uD83D\uDCB0 Preisstrategie','\uD83D\uDCE6 Fulfillment-Prozesse','\uD83D\uDE80 Multi-Plattform-Skalierung'],price:'\u20ac197',price_title:'E-Commerce Kurs',price_feats:['12 Video-Module','Templates','Listing-Optimierung','Community'],q1:'Welche Plattform?',a1:'Wir finden gemeinsam die richtige f\u00fcr dein Produkt.',q2:'Startkapital n\u00f6tig?',a2:'F\u00fcr digitale Produkte unter \u20ac100 m\u00f6glich.'},
        creator:{hl:'Content der begeistert.',sub:'Baue eine treue Community und monetarisiere deine Kreativit\u00e4t.',cta:'Creator-Journey starten',problem:'Viele Follower, wenig Umsatz?',prob_t:'Reichweite allein zahlt keine Rechnungen.',benefits:['\uD83C\uDFAF Content-Strategie','\uD83D\uDCB5 Monetarisierung','\uD83D\uDC65 Community-Building','\uD83D\uDCA4 Passive Einnahmen'],price:'\u20ac147',price_title:'Creator Academy',price_feats:['8 Strategie-Module','Blueprints','Templates'],q1:'Ab wieviel Followern?',a1:'Schon ab 1.000 echten Fans profitabel.',q2:'Welche Plattform?',a2:'Plattform-unabh\u00e4ngige Strategie.'},
        berater:{hl:'Ergebnisse statt Theorie.',sub:'Wir verwandeln deine gr\u00f6\u00dften Herausforderungen in messbaren Erfolg.',cta:'Erstberatung anfragen',problem:'Komplexit\u00e4t bremst Wachstum',prob_t:'Fragmentierte Prozesse und fehlende Daten kosten Millionen.',benefits:['\uD83D\uDCC8 Datengetriebene Analyse','\uD83D\uDEE0\uFE0F Bew\u00e4hrte Frameworks','\uD83E\uDD1D Hands-on Begleitung','\uD83D\uDCCA KPIs ab Tag 1'],price:'Auf Anfrage',price_title:'Beratungspaket',price_feats:['Audit','Workshop','Umsetzung','Reporting'],q1:'Wie lange dauert es?',a1:'4-12 Wochen.',q2:'Auch f\u00fcr Startups?',a2:'Ja, spezielle Startup-Pakete vorhanden.'}
    };
    var d=BP_DATA[bp]||BP_DATA.fitness;

    /* v3.2: Hero-Layout abhaengig vom Blueprint */
    var makeHero = function() {
        if (bps.heroLayout === 'centered') {
            return sec(heroBg,[col('1',[
                el('headline',{text:d.hl,tag:'h1'},{fontSize:'48px',fontWeight:'800',color:t,lineHeight:'1.1',textAlign:'center',maxWidth:'720px',margin:'0 auto 16px'}),
                tx_(d.sub,'0 auto 28px'),
                btn(d.cta,ctaC)
            ])],'100px 0');
        }
        return sec(heroBg,[
            col('1/2',[el('headline',{text:d.hl,tag:'h1'},{fontSize:'42px',fontWeight:'800',color:t,lineHeight:'1.15'}),tx_(d.sub,'16px 0 24px'),btn(d.cta,ctaC)]),
            col('1/2',[el('image',{src:'',alt:'Hero',borderRadius:'16px'},{maxWidth:'100%'})])
        ],'80px 0');
    };

    var secMap={
        hero:makeHero,
        problem:function(){return sec(b,[col('1',[h2(d.problem||'Das Problem'),tx_(d.prob_t||'Beschreibe das Problem.')])]);},
        benefits:function(){return sec(altBg,[col('1',[h2('Das bekommst du'),el('list',{items:d.benefits,icon:'\u2713'},{fontSize:'16px',maxWidth:'620px',margin:'0 auto'})])]);},
        testimonials:function(){return sec(b,[col('1',[h2('Das sagen unsere Kunden'),el('testimonial',{quote:'Super Ergebnisse \u2014 absolut empfehlenswert!',author:'Laura M.',rating:5},{maxWidth:'620px',margin:'0 auto'})])]);},
        price_box:function(){return sec(altBg,[col('1',[el('price_box',{title:d.price_title,price:d.price,features:d.price_feats,buttonText:d.cta,buttonUrl:'#'},{maxWidth:'420px',margin:'0 auto'})])]);},
        faq:function(){return sec(b,[col('1',[h2('H\u00e4ufige Fragen'),el('faq',{items:[{q:d.q1||'Frage?',a:d.a1||'Antwort.'},{q:d.q2||'Frage?',a:d.a2||'Antwort.'}]},{maxWidth:'700px',margin:'0 auto'})])]);},
        cta:function(){return sec(ctaC,[col('1',[el('headline',{text:'Bereit loszulegen?',tag:'h2'},{fontSize:'32px',fontWeight:'800',textAlign:'center',color:'#ffffff',margin:'0 0 24px'}),btn(d.cta,'#ffffff',ctaC)])],'60px 0');},
        video:function(){return sec(b,[col('1',[h2('Sieh selbst'),el('video',{embedUrl:''},{maxWidth:'800px',margin:'0 auto'})])]);},
        about:function(){return sec(altBg,[col('1/2',[el('image',{src:'',alt:'\u00dcber mich',borderRadius:'16px'},{maxWidth:'100%'})]),col('1/2',[h2('\u00dcber mich'),tx_('Stell dich vor.','12px 0')])]);},
        chapters:function(){return sec(altBg,[col('1',[h2('Kurs-Inhalte'),el('list',{items:['Modul 1 \u2014 Grundlagen','Modul 2 \u2014 Strategie','Modul 3 \u2014 Umsetzung','Modul 4 \u2014 Skalierung'],icon:'\uD83D\uDCD6'},{fontSize:'16px',maxWidth:'620px',margin:'0 auto'})])]);},
        guarantee:function(){return sec(b,[col('1',[el('icon',{icon:'\uD83D\uDEE1\uFE0F'},{fontSize:'48px',textAlign:'center'}),h2('100% Zufriedenheitsgarantie'),tx_('14 Tage risikofrei. Nicht zufrieden? Geld zur\u00fcck.')])],'48px 0');},
        countdown:function(){return sec(altBg,[col('1',[el('countdown',{label:'Angebot endet in:',mode:'evergreen',duration_hours:48,duration_minutes:0},{})])],'48px 0');},
        booking:function(){return sec(altBg,[col('1',[h2('Termin buchen'),btn('Kostenloses Erstgespr\u00e4ch',ctaC)])]);},
        services:function(){return sec(altBg,[col('1',[h2('Unsere Leistungen'),el('list',{items:['Strategie & Analyse','Konzeption & Umsetzung','Optimierung & Reporting','Workshops & Schulungen'],icon:'\u26a1'},{fontSize:'16px',maxWidth:'620px',margin:'0 auto'})])]);},
        cases:function(){return sec(b,[col('1',[h2('Erfolgsgeschichten'),el('testimonial',{quote:'Umsatz in 3 Monaten verdoppelt.',author:'Firma GmbH',rating:5},{maxWidth:'620px',margin:'0 auto'})])]);},
        products:function(){return sec(altBg,[col('1',[h2('Unsere Produkte'),el('list',{items:['Produkt 1 \u2014 Bestseller','Produkt 2 \u2014 Bundle','Produkt 3 \u2014 Digital'],icon:'\uD83D\uDECD\uFE0F'},{fontSize:'16px',maxWidth:'620px',margin:'0 auto'})])]);},
        portfolio:function(){return sec(b,[col('1',[h2('Meine Arbeiten'),el('image',{src:'',alt:'Portfolio',borderRadius:'12px'},{maxWidth:'800px',margin:'0 auto'})])]);},
        contact:function(){return sec(altBg,[col('1',[h2('Kontakt aufnehmen'),btn('Jetzt Kontakt aufnehmen',ctaC)])]);},
    };

    /* v3.2: Footer-Config wird im Template mitgespeichert → Speichern funktioniert */
    var footerCfg = { layout:'inline', bgColor:'transparent', textColor:'#6B7280', borderTop:'1px solid #E5E7EB',
        fontSize:12, padding:12, columns:1, showPowered:true, copyrightText:'\u00a9 {year}',
        links:[{label:'Impressum',url:'/legal/impressum'},{label:'Datenschutz',url:'/legal/datenschutz'},{label:'AGB',url:'/legal/agb'}], social:{}, about:{} };

    return {
        sections:(bpObj?bpObj.sections:['hero','benefits','cta']).map(function(n){var fn=secMap[n];return fn?fn():sec(altBg,[col('1',[h2(n)])]);}),
        globalStyles:{primaryColor:p,bgColor:b,textColor:t,fontFamily:'Inter',footer:footerCfg}
    };
}

function injectCSS() {
    if(document.getElementById('pbr-css'))return;
    var s=document.createElement('style');s.id='pbr-css';
    s.textContent='.pbr{max-width:860px;margin:0 auto;padding:20px 16px 100px}'
    +'.pbr-head{text-align:center;margin-bottom:24px}.pbr-title{font-size:24px;font-weight:800;margin:12px 0 4px;background:linear-gradient(135deg,#8b5cf6,#3b82f6);-webkit-background-clip:text;-webkit-text-fill-color:transparent}'
    +'.pbr-modes{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-bottom:4px}'
    +'.pbr-mode-card{background:var(--bg-card);border:2px solid var(--border);border-radius:16px;padding:20px 14px;text-align:center;cursor:pointer;transition:all .2s;position:relative}'
    +'.pbr-mode-card:hover{border-color:var(--mc);transform:translateY(-3px);box-shadow:0 8px 24px rgba(0,0,0,.1)}'
    +'.pbr-mode-card.sel{border-color:var(--mc);background:color-mix(in srgb,var(--mc) 8%,var(--bg-card));box-shadow:0 0 0 3px color-mix(in srgb,var(--mc) 18%,transparent)}'
    +'.pbr-mode-ico{width:48px;height:48px;border-radius:14px;background:color-mix(in srgb,var(--mc) 14%,transparent);display:flex;align-items:center;justify-content:center;font-size:20px;color:var(--mc);margin:0 auto 10px}'
    +'.pbr-mode-title{font-size:14px;font-weight:700;color:var(--text);margin-bottom:4px}'
    +'.pbr-mode-desc{font-size:12px;color:var(--text-secondary);line-height:1.4}'
    +'.pbr-badge{position:absolute;top:-8px;right:10px;background:linear-gradient(135deg,#8b5cf6,#6d28d9);color:#fff;font-size:10px;font-weight:700;padding:2px 10px;border-radius:10px}'
    +'.pbr-sec-label{font-size:13px;font-weight:600;color:var(--text-secondary);margin:20px 0 10px;display:flex;align-items:center;gap:6px}'
    +'.pbr-bp-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:10px}'
    +'.pbr-bp-card{background:var(--bg-card);border:2px solid var(--border);border-radius:14px;padding:14px;text-align:left;cursor:pointer;transition:all .2s}'
    +'.pbr-bp-card:hover{border-color:var(--bpc);transform:translateY(-2px)}'
    +'.pbr-bp-card.sel{border-color:var(--bpc);background:color-mix(in srgb,var(--bpc) 7%,var(--bg-card));box-shadow:0 0 0 3px color-mix(in srgb,var(--bpc) 16%,transparent)}'
    +'.pbr-bp-top{display:flex;align-items:center;gap:10px;margin-bottom:8px}'
    +'.pbr-bp-ico{width:36px;height:36px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:16px;flex-shrink:0}'
    +'.pbr-bp-name{font-size:13px;font-weight:700;color:var(--text)}.pbr-bp-count{font-size:11px;color:var(--text-secondary)}'
    +'.pbr-bp-hl{font-size:12px;font-style:italic;color:var(--text-secondary);margin-bottom:4px;line-height:1.4;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}'
    +'.pbr-bp-sub{font-size:11px;color:var(--text-muted,#9ca3af);margin-bottom:8px;line-height:1.4;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}'
    +'.pbr-bp-secs{display:flex;flex-wrap:wrap;gap:3px}.pbr-sec-badge{font-size:9px;padding:1px 5px;border-radius:4px;background:var(--border);color:var(--text-secondary)}'
    +'.pbr-style-label{font-size:11px;font-weight:600;color:var(--text-secondary);margin-bottom:6px;text-transform:uppercase;letter-spacing:.05em}'
    +'.pbr-styles{display:flex;flex-wrap:wrap;gap:6px;margin-bottom:12px}'
    +'.pbr-sty{padding:5px 12px;border:1px solid var(--border);border-radius:20px;font-size:12px;cursor:pointer;display:flex;align-items:center;gap:5px;background:var(--bg-card);color:var(--text-secondary);transition:all .15s}'
    +'.pbr-sty:hover{border-color:#8b5cf6;color:#8b5cf6}.pbr-sty.sel{border-color:#8b5cf6;background:color-mix(in srgb,#8b5cf6 8%,var(--bg-card));color:#8b5cf6}'
    +'.pbr-sty-dot{width:10px;height:10px;border-radius:50%;flex-shrink:0}'
    +'.pbr-bar{position:fixed;bottom:0;left:0;right:0;background:var(--bg-card);border-top:1px solid var(--border);padding:12px 20px;z-index:50;box-shadow:0 -4px 16px rgba(0,0,0,.08)}'
    +'.pbr-bar-btns{display:flex;justify-content:flex-end}'
    +'.pbr-btn-pri{background:linear-gradient(135deg,#8b5cf6,#6d28d9);color:#fff;border:none;border-radius:12px;padding:12px 28px;font-weight:700;font-size:14px;cursor:pointer;display:flex;align-items:center;gap:8px;transition:all .2s}'
    +'.pbr-btn-pri:hover:not(:disabled){transform:translateY(-1px);box-shadow:0 6px 20px rgba(139,92,246,.35)}'
    +'.pbr-btn-pri:disabled{opacity:.5;cursor:not-allowed}'
    +'.pbr-cost{background:rgba(255,255,255,.2);border-radius:6px;padding:2px 8px;font-size:11px;font-weight:600}'
    +'@media(max-width:640px){.pbr-modes{grid-template-columns:1fr}.pbr-bp-grid{grid-template-columns:repeat(2,1fr)}.pbr-bar{padding:10px 14px}}';
    document.head.appendChild(s);
}

window.PBStart = { pickMode:pickMode, pickBP:pickBP, pickStyle:pickStyle, go:go };
window.openPageBuilder = function(id) { Router.navigate('/admin/page-builder/'+id); };
})();
