/**
 * glulando.de — Page Builder Start Wizard v2.4
 * v2.4: FIX Race-Condition — buildPageData() + direktes /lp-builder/new/save statt sessionStorage
 *       NEU: startKI() → /lp-builder/ki-blueprint mit Gemini + RAG
 * v2.3: Umlaute via Unicode-Escapes, Webinar-Blueprint, erweiterte SEC_ICONS
 */
(function() {
if (typeof Router === 'undefined') return;

var TYPES = [
    { id:'landing',  icon:'fas fa-rocket',     label:'Landing Page',   desc:'Conversion-optimiert, volle Breite', color:'#8B5CF6' },
    { id:'website',  icon:'fas fa-globe',       label:'Custom Website', desc:'Navigation, Footer, Unterseiten',    color:'#3B82F6' },
    { id:'funnel',   icon:'fas fa-filter',      label:'Funnel-Seite',   desc:'Mehrstufig: Lead \u2192 Sale',       color:'#F59E0B' },
    { id:'linkinbio',icon:'fas fa-link',        label:'Link-in-Bio',    desc:'Social Media Link-Hub',              color:'#EC4899' }
];
var GOALS = [
    { id:'leads',   icon:'fas fa-envelope',      label:'Leads sammeln',  desc:'Opt-in & Freebies' },
    { id:'sales',   icon:'fas fa-shopping-cart',  label:'Verkaufen',      desc:'Produkt oder Kurs' },
    { id:'webinar', icon:'fas fa-video',          label:'Webinar/Event',  desc:'Anmeldungen & Replay' },
    { id:'brand',   icon:'fas fa-star',           label:'Marke zeigen',   desc:'Vertrauen aufbauen' }
];
var STYLES = [
    { id:'light',    label:'Clean Light',     bg:'#ffffff', text:'#1f2937', accent:'#8B5CF6', hero:'#f8fafc' },
    { id:'dark',     label:'Dark Mode',       bg:'#0f172a', text:'#f1f5f9', accent:'#38bdf8', hero:'#1e293b' },
    { id:'warm',     label:'Warm Earth',      bg:'#fffbeb', text:'#422006', accent:'#d97706', hero:'#fef3c7' },
    { id:'bold',     label:'Bold Violet',     bg:'#faf5ff', text:'#1e1b4b', accent:'#7c3aed', hero:'#ede9fe' },
    { id:'gradient', label:'Gradient Modern', bg:'#ffffff', text:'#111827', accent:'#ec4899', hero:'linear-gradient(135deg,#667eea,#764ba2)' },
    { id:'neon',     label:'Neon Night',      bg:'#030712', text:'#e5e7eb', accent:'#22d3ee', hero:'#111827' },
    { id:'nature',   label:'Forest Green',    bg:'#f0fdf4', text:'#14532d', accent:'#16a34a', hero:'#dcfce7' },
    { id:'mono',     label:'Minimal Mono',    bg:'#ffffff', text:'#18181b', accent:'#18181b', hero:'#f4f4f5' }
];
var BLUEPRINTS = [
    { id:'fitness',   icon:'fas fa-dumbbell',        label:'Fitness-Coach',    sections:['hero','problem','video','benefits','testimonials','price_box','faq','cta'] },
    { id:'business',  icon:'fas fa-briefcase',       label:'Business-Coach',   sections:['hero','video','benefits','chapters','testimonials','price_box','guarantee','faq','cta'] },
    { id:'webinar',   icon:'fas fa-broadcast-tower', label:'Webinar/Event',    sections:['hero','webinar_embed','countdown','benefits','testimonials','cta','faq'] },
    { id:'therapie',  icon:'fas fa-brain',           label:'Therapeut/Coach',  sections:['hero','about','benefits','testimonials','booking','faq'] },
    { id:'ecommerce', icon:'fas fa-shopping-bag',    label:'E-Commerce/Etsy',  sections:['hero','products','benefits','testimonials','cta'] },
    { id:'creator',   icon:'fas fa-palette',         label:'Content Creator',  sections:['hero','portfolio','about','cta'] },
    { id:'berater',   icon:'fas fa-handshake',       label:'Berater/Agentur',  sections:['hero','services','cases','testimonials','contact'] }
];
var SEC_ICONS = {
    hero:'fa-image',problem:'fa-exclamation-circle',video:'fa-play-circle',
    benefits:'fa-check-circle',testimonials:'fa-quote-right',price_box:'fa-tag',
    faq:'fa-question-circle',cta:'fa-mouse-pointer',about:'fa-user',
    chapters:'fa-list-ol',guarantee:'fa-shield-alt',products:'fa-box',
    portfolio:'fa-th',services:'fa-cogs',cases:'fa-trophy',contact:'fa-envelope',
    booking:'fa-calendar-check',webinar_embed:'fa-broadcast-tower',countdown:'fa-clock'
};

var state = { type:null, goal:null, style:'light', blueprint:null };

// ─── Section Builder ──────────────────────────────────────────────────────
function buildPageData(bp, goal, colors) {
    var p=colors.primary,b=colors.bg,t=colors.text;
    var a=(b==='#ffffff'||b==='#fffbeb'||b==='#f0fdf4'||b==='#faf5ff')?'#f8fafc':b;
    var bpObj=BLUEPRINTS.find(function(x){return x.id===bp;});
    var GOALS_MAP={leads:['hero','benefits','cta'],webinar:['hero','video','benefits','cta'],brand:['hero','about','benefits','cta']};
    var names=bpObj?bpObj.sections:(GOALS_MAP[goal]||['hero','benefits','price_box','faq','cta']);
    var r=function(){return Math.random().toString(36).substr(2,6);};
    var h2=function(tx){return{type:'headline',content:{text:tx,tag:'h2'},styles:{fontSize:'28px',fontWeight:'700',textAlign:'center',color:t,margin:'0 0 24px'}};};
    var tx_=function(tx,mg){return{type:'text',content:{text:tx},styles:{fontSize:'16px',textAlign:'center',color:t+'aa',maxWidth:'620px',margin:mg||'12px auto'}};};
    var btn=function(tx,bg_,co_){return{type:'button',content:{text:tx||'Jetzt starten',url:'#'},styles:{bgColor:bg_||p,color:co_||'#fff',padding:'16px 36px',borderRadius:'12px',fontSize:'17px'}};};
    var img_=function(){return{type:'image',content:{src:'',alt:'Bild',borderRadius:'16px'},styles:{maxWidth:'100%'}};};
    var lst=function(items,icon){return{type:'list',content:{items:items,icon:icon||'\u2713'},styles:{fontSize:'16px',maxWidth:'620px',margin:'0 auto'}};};
    var c1=function(bg_,pad,els){return{bg:bg_,pad:pad||'60px 0',cols:[{w:'1',els:els}]};};
    var c2=function(bg_,pad,els1,els2,w1,w2){return{bg:bg_,pad:pad||'60px 0',cols:[{w:w1||'1/2',els:els1},{w:w2||'1/2',els:els2}]};};
    var E={
        hero:c2(b,'80px 0',[{type:'headline',content:{text:'Deine Überschrift hier',tag:'h1'},styles:{fontSize:'42px',fontWeight:'800',color:t}},tx_('Beschreibe dein Angebot kurz und überzeugend.','16px 0 24px'),btn()],[img_()]),
        problem:c1(a,null,[h2('Das Problem'),tx_('Beschreibe das Problem deiner Zielgruppe.')]),
        video:c1(b,null,[h2('Sieh selbst'),{type:'video',content:{embedUrl:''},styles:{maxWidth:'800px',margin:'0 auto'}}]),
        benefits:c1(a,null,[h2('Das bekommst du'),lst(['Vorteil 1 — Konkret benennen','Vorteil 2 — Nutzen beschreiben','Vorteil 3 — Was dich unterscheidet','Vorteil 4 — Konkretes Ergebnis'])]),
        testimonials:c1(b,null,[h2('Das sagen unsere Kunden'),{type:'testimonial',content:{quote:'Super Ergebnisse — sehr empfehlenswert!',author:'Max M.',rating:5},styles:{maxWidth:'620px',margin:'0 auto'}}]),
        price_box:c1(a,null,[{type:'price_box',content:{title:'Premium Paket',price:'\u20ac97',features:['Leistung 1','Leistung 2','Leistung 3'],buttonText:'Jetzt sichern',buttonUrl:'#'},styles:{maxWidth:'420px',margin:'0 auto'}}]),
        faq:c1(b,null,[h2('H\u00e4ufige Fragen'),{type:'faq',content:{items:[{q:'F\u00fcr wen ist das?',a:'F\u00fcr alle, die ...'},{q:'Wie lange dauert es?',a:'Flexibel nach deinen Bed\u00fcrfnissen.'},{q:'Gibt es eine Garantie?',a:'Ja, 14 Tage Geld-zur\u00fcck-Garantie.'}]},styles:{maxWidth:'700px',margin:'0 auto'}}]),
        cta:c1(p,null,[{type:'headline',content:{text:'Bereit loszulegen?',tag:'h2'},styles:{fontSize:'32px',fontWeight:'800',textAlign:'center',color:'#ffffff',margin:'0 0 24px'}},btn('Jetzt starten','#ffffff',p)]),
        about:c2(b,null,[img_()],[h2('\u00dcber mich'),tx_('Stell dich vor \u2014 wer bist du, was treibt dich an?','12px 0')]),
        guarantee:c1(b,'48px 0',[{type:'icon',content:{icon:'\uD83D\uDEE1\uFE0F'},styles:{fontSize:'48px',textAlign:'center'}},{type:'headline',content:{text:'100% Zufriedenheitsgarantie',tag:'h3'},styles:{fontSize:'22px',fontWeight:'700',textAlign:'center',color:t,margin:'12px 0 8px'}},tx_('14 Tage risikofrei testen. Nicht zufrieden? Geld zur\u00fcck.','0 auto')]),
        booking:c1(a,null,[h2('Termin buchen'),btn('Kostenloses Erstgespr\u00e4ch')]),
        chapters:c1(a,null,[h2('Kurs-Inhalte'),lst(['Modul 1 \u2014 Grundlagen','Modul 2 \u2014 Strategie','Modul 3 \u2014 Umsetzung','Modul 4 \u2014 Skalierung'],'\uD83D\uDCD8')]),
        countdown:c1(a,'48px 0',[{type:'countdown',content:{label:'Angebot endet in:',mode:'evergreen',duration_days:0,duration_hours:48,duration_minutes:0},styles:{}}]),
        services:c1(a,null,[h2('Unsere Leistungen'),lst(['Leistung 1','Leistung 2','Leistung 3','Leistung 4'],'\u26A1')]),
        cases:c1(b,null,[h2('Erfolgsgeschichten'),{type:'testimonial',content:{quote:'Innerhalb von 3 Monaten messbare Ergebnisse.',author:'Firma GmbH',rating:5},styles:{maxWidth:'620px',margin:'0 auto'}}]),
        products:c1(a,null,[h2('Unsere Produkte'),lst(['Produkt 1 \u2014 Bestseller','Produkt 2 \u2014 Neu','Produkt 3 \u2014 Bundle'],'\uD83D\uDECD\uFE0F')]),
        portfolio:c1(b,null,[h2('Meine Arbeiten'),{type:'image',content:{src:'',alt:'Portfolio',borderRadius:'12px'},styles:{maxWidth:'800px',margin:'0 auto'}}]),
        contact:c1(a,null,[h2('Kontakt aufnehmen'),btn('Jetzt Kontakt aufnehmen')]),
        webinar_embed:c1(b,null,[h2('Webinar ansehen'),{type:'video',content:{embedUrl:''},styles:{maxWidth:'800px',margin:'0 auto'}}])
    };
    return {sections:names.map(function(n){var d=E[n]||c1(a,null,[h2(n)]);return{id:'s_'+r(),bg:d.bg,padding:d.pad,bgImage:'',columns:d.cols.map(function(col){return{id:'c_'+r(),width:col.w||'1',elements:col.els.map(function(e){return{id:'e_'+r(),type:e.type,content:e.content||{},styles:e.styles||{}};})};})};
    }),globalStyles:{primaryColor:p,bgColor:b,textColor:t,fontFamily:'Inter'}};
}

function loadFA() {
    if (!document.querySelector('link[href*="font-awesome"]')) {
        var fa = document.createElement('link'); fa.rel = 'stylesheet';
        fa.href = 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css';
        document.head.appendChild(fa);
    }
}

Router.add('/admin/page-builder/new', function(_, el) {
    Layout.setTitle('Neue Seite erstellen'); loadFA();
    state = { type:null, goal:null, style:'light', blueprint:null };
    el.innerHTML = '<div id="pb-start" class="pbs">'
        + '<div class="pbs-head"><button class="btn btn-ghost btn-sm" onclick="Router.navigate(\'/admin/landing-pages\')"><i class="fas fa-arrow-left"></i> Zur\u00fcck</button>'
        + '<h1 class="pbs-title">Neue Seite erstellen</h1>'
        + '<p class="pbs-sub">W\u00e4hle Typ, Ziel und Design \u2014 oder starte mit einem Branchen-Blueprint.</p></div>'
        + '<div id="pb-step-type" class="pbs-sec"></div>'
        + '<div id="pb-step-goal" class="pbs-sec pbs-hidden"></div>'
        + '<div id="pb-step-style" class="pbs-sec pbs-hidden"></div>'
        + '<div id="pb-blueprints" class="pbs-sec"></div>'
        + '<div id="pb-actions" class="pbs-bar pbs-hidden"></div></div>';
    injectCSS(); renderTypes(); renderBlueprints();
}, { auth: true, role: 'admin' });

function renderTypes() {
    var h = '<h2 class="pbs-label"><span class="pbs-num">1</span> Seitentyp</h2><div class="pbs-grid pbs-grid-4">';
    TYPES.forEach(function(t) { h += '<button class="pbs-card" data-id="'+t.id+'" onclick="PBStart.pickType(\''+t.id+'\')" style="--ac:'+t.color+'"><div class="pbs-card-ico"><i class="'+t.icon+'"></i></div><div class="pbs-card-label">'+t.label+'</div><div class="pbs-card-desc">'+t.desc+'</div></button>'; });
    document.getElementById('pb-step-type').innerHTML = h + '</div>';
}
function pickType(id) { state.type=id; state.blueprint=null; toggle('#pb-step-type .pbs-card',id); show('pb-step-goal'); show('pb-step-style'); show('pb-actions'); renderGoals(); renderStyles(); renderActions(); }
function renderGoals() {
    var h = '<h2 class="pbs-label"><span class="pbs-num">2</span> Conversion-Ziel</h2><div class="pbs-grid pbs-grid-4">';
    GOALS.forEach(function(g) { h += '<button class="pbs-card pbs-card-sm'+(state.goal===g.id?' sel':'')+'" data-id="'+g.id+'" onclick="PBStart.pickGoal(\''+g.id+'\')" style="--ac:#8B5CF6"><div class="pbs-card-ico pbs-card-ico-sm"><i class="'+g.icon+'"></i></div><div class="pbs-card-label">'+g.label+'</div><div class="pbs-card-desc">'+g.desc+'</div></button>'; });
    document.getElementById('pb-step-goal').innerHTML = h + '</div>';
}
function pickGoal(id) { state.goal=id; toggle('#pb-step-goal .pbs-card',id); renderActions(); }
function renderStyles() {
    var h = '<h2 class="pbs-label"><span class="pbs-num">3</span> Design-Style</h2><div class="pbs-styles">';
    STYLES.forEach(function(s) {
        var isGrad=s.hero.indexOf('gradient')>-1;
        h += '<button class="pbs-style'+(state.style===s.id?' sel':'')+'" data-id="'+s.id+'" onclick="PBStart.pickStyle(\''+s.id+'\')">'
           + '<div class="pbs-style-mock" style="background:'+s.bg+';color:'+s.text+'">'
           + '<div class="pbs-mock-hero" style="'+(isGrad?s.hero:'background:'+s.hero)+'"><div class="pbs-mock-h" style="background:'+(isGrad?'#fff':s.text)+'"></div><div class="pbs-mock-btn" style="background:'+s.accent+'"></div></div>'
           + '<div class="pbs-mock-body"><div class="pbs-mock-dots"><span style="background:'+s.accent+'"></span><span style="background:'+s.accent+'80"></span><span style="background:'+s.accent+'50"></span></div>'
           + '<div class="pbs-mock-line" style="background:'+s.text+'18"></div><div class="pbs-mock-line pbs-mock-line-s" style="background:'+s.text+'12"></div></div></div>'
           + '<span class="pbs-style-name">'+s.label+'</span></button>';
    });
    document.getElementById('pb-step-style').innerHTML = h + '</div>';
}
function pickStyle(id) { state.style=id; toggle('.pbs-style',id); }
function renderBlueprints() {
    var h = '<div class="pbs-divider"><span>oder starte mit einem Branchen-Blueprint</span></div><div class="pbs-grid pbs-grid-3">';
    BLUEPRINTS.forEach(function(b) {
        var wire='<div class="pbs-wire">';
        b.sections.forEach(function(s){wire+='<div class="pbs-wire-row" title="'+s+'"><i class="fas '+(SEC_ICONS[s]||'fa-square')+'"></i></div>';});
        wire+='</div>';
        h += '<button class="pbs-card pbs-card-bp" onclick="PBStart.pickBlueprint(\''+b.id+'\')" style="--ac:#8B5CF6">'
           + '<div class="pbs-bp-top"><div class="pbs-card-ico"><i class="'+b.icon+'"></i></div><div class="pbs-card-label">'+b.label+'</div><div class="pbs-card-desc">'+b.sections.length+' Sections</div></div>'
           + wire + '</button>';
    });
    document.getElementById('pb-blueprints').innerHTML = h + '</div>';
}
function pickBlueprint(id) { state.blueprint=id; state.type=state.type||'landing'; state.goal=state.goal||'sales'; startBuilder(); }
function renderActions() {
    var w=document.getElementById('pb-actions'); if(!state.type)return;
    w.innerHTML='<button class="pbs-btn pbs-btn-sec" id="btn-leer" onclick="PBStart.startBuilder()"><i class="fas fa-palette"></i> Leerer Builder</button>'
        +'<button class="pbs-btn pbs-btn-pri" id="btn-ki" onclick="PBStart.startKI()"><i class="fas fa-wand-magic-sparkles"></i> Mit KI generieren</button>';
}

// ─── v2.4: Direkte Section-Speicherung (kein sessionStorage) ──────────────
async function startBuilder() {
    var btn=document.getElementById('btn-leer');
    if(btn){btn.disabled=true;btn.innerHTML='<i class="fas fa-spinner fa-spin"></i> Erstelle...';}
    try {
        var s=STYLES.find(function(x){return x.id===state.style;})||STYLES[0];
        var pageData=buildPageData(state.blueprint, state.goal, {primary:s.accent,bg:s.bg,text:s.text});
        var r=await API.post('/admin/lp-builder/new/save',{pageData:pageData,title:'Neue '+(state.type||'Landing')+' Page'});
        if(r&&r.id){Router.navigate('/admin/page-builder/'+r.id);}
        else{if(btn){btn.disabled=false;btn.innerHTML='<i class="fas fa-palette"></i> Leerer Builder';}Toast.error('Fehler beim Erstellen');}
    } catch(e){console.error(e);if(btn){btn.disabled=false;btn.innerHTML='<i class="fas fa-palette"></i> Leerer Builder';}Toast.error('Fehler beim Erstellen');}
}

// ─── v2.4: KI + RAG Template-Generierung ─────────────────────────────────
async function startKI() {
    var btn=document.getElementById('btn-ki');
    if(btn){btn.disabled=true;btn.innerHTML='<i class="fas fa-spinner fa-spin"></i> KI generiert...';}
    try {
        var s=STYLES.find(function(x){return x.id===state.style;})||STYLES[0];
        var bp=BLUEPRINTS.find(function(x){return x.id===state.blueprint;})||BLUEPRINTS[0];
        var r=await API.post('/admin/lp-builder/ki-blueprint',{blueprint:state.blueprint||'landing',type:state.type||'landing',goal:state.goal||'sales',colors:{primary:s.accent,bg:s.bg,text:s.text},title:'KI-Seite: '+(bp?bp.label:'Landing Page')});
        if(r&&r.id){Router.navigate('/admin/page-builder/'+r.id);}
        else{Toast.error((r&&r.message)||'KI-Fehler');if(btn){btn.disabled=false;btn.innerHTML='<i class="fas fa-wand-magic-sparkles"></i> Mit KI generieren';}}
    } catch(e){console.error(e);Toast.error('KI-Fehler');if(btn){btn.disabled=false;btn.innerHTML='<i class="fas fa-wand-magic-sparkles"></i> Mit KI generieren';}}
}

function toggle(sel,id){document.querySelectorAll(sel).forEach(function(c){c.classList.toggle('sel',c.dataset.id===id)});}
function show(id){document.getElementById(id).classList.remove('pbs-hidden');}

function injectCSS() {
    if(document.getElementById('pbs-css'))return;
    var s=document.createElement('style');s.id='pbs-css';
    s.textContent='.pbs{max-width:900px;margin:0 auto;padding:20px 16px 100px}'
    +'.pbs-head{text-align:center;margin-bottom:28px}'
    +'.pbs-title{font-size:26px;font-weight:800;margin:14px 0 6px;background:linear-gradient(135deg,#8B5CF6,#3B82F6);-webkit-background-clip:text;-webkit-text-fill-color:transparent}'
    +'.pbs-sub{color:var(--text-secondary);font-size:14px}.pbs-sec{margin-bottom:24px}.pbs-hidden{display:none!important}'
    +'.pbs-label{font-size:15px;font-weight:700;margin-bottom:12px;display:flex;align-items:center;gap:8px;color:var(--text)}'
    +'.pbs-num{width:26px;height:26px;border-radius:50%;background:linear-gradient(135deg,#8B5CF6,#6D28D9);color:#fff;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;flex-shrink:0}'
    +'.pbs-grid{display:grid;gap:10px}.pbs-grid-4{grid-template-columns:repeat(4,1fr)}.pbs-grid-3{grid-template-columns:repeat(3,1fr)}'
    +'.pbs-card{background:var(--bg-card);border:2px solid var(--border);border-radius:14px;padding:16px 12px;text-align:center;cursor:pointer;transition:all .2s;display:flex;flex-direction:column;align-items:center;gap:4px}'
    +'.pbs-card:hover{border-color:var(--ac);transform:translateY(-2px);box-shadow:0 8px 20px rgba(0,0,0,.12)}'
    +'.pbs-card.sel{border-color:var(--ac);background:color-mix(in srgb,var(--ac) 8%,var(--bg-card));box-shadow:0 0 0 3px color-mix(in srgb,var(--ac) 18%,transparent)}'
    +'.pbs-card-ico{width:44px;height:44px;border-radius:12px;background:color-mix(in srgb,var(--ac) 12%,transparent);display:flex;align-items:center;justify-content:center;font-size:18px;color:var(--ac);margin-bottom:4px}'
    +'.pbs-card-ico-sm{width:36px;height:36px;font-size:15px}.pbs-card-label{font-size:13px;font-weight:700;color:var(--text)}'
    +'.pbs-card-desc{font-size:11px;color:var(--text-secondary);line-height:1.3}.pbs-card-sm{padding:12px 8px}'
    +'.pbs-styles{display:grid;grid-template-columns:repeat(4,1fr);gap:10px}'
    +'.pbs-style{background:var(--bg-card);border:2px solid var(--border);border-radius:14px;padding:10px;cursor:pointer;transition:all .2s;text-align:center}'
    +'.pbs-style:hover{border-color:#8B5CF6;transform:translateY(-1px)}.pbs-style.sel{border-color:#8B5CF6;box-shadow:0 0 0 3px rgba(139,92,246,.18)}'
    +'.pbs-style-mock{border-radius:8px;overflow:hidden;height:80px;display:flex;flex-direction:column}'
    +'.pbs-mock-hero{height:36px;padding:8px 10px;display:flex;flex-direction:column;justify-content:center;gap:4px}'
    +'.pbs-mock-h{width:55%;height:5px;border-radius:2px;opacity:.85}.pbs-mock-btn{width:28%;height:6px;border-radius:3px}'
    +'.pbs-mock-body{flex:1;padding:6px 10px;display:flex;flex-direction:column;gap:4px;justify-content:center}'
    +'.pbs-mock-dots{display:flex;gap:6px}.pbs-mock-dots span{width:8px;height:8px;border-radius:50%}'
    +'.pbs-mock-line{height:3px;border-radius:2px;width:80%}.pbs-mock-line-s{width:50%}'
    +'.pbs-style-name{font-size:11px;font-weight:600;color:var(--text-secondary);margin-top:6px;display:block}'
    +'.pbs-divider{text-align:center;margin:28px 0 16px;position:relative}'
    +'.pbs-divider:before{content:"";position:absolute;left:0;right:0;top:50%;height:1px;background:var(--border)}'
    +'.pbs-divider span{background:var(--bg);padding:0 14px;position:relative;color:var(--text-muted);font-size:12px;font-weight:600}'
    +'.pbs-card-bp{padding:14px 10px;gap:6px}.pbs-bp-top{display:flex;flex-direction:column;align-items:center;gap:4px;margin-bottom:6px}'
    +'.pbs-wire{display:flex;flex-wrap:wrap;gap:3px;justify-content:center}'
    +'.pbs-wire-row{width:22px;height:16px;border-radius:3px;background:var(--border);display:flex;align-items:center;justify-content:center;font-size:8px;color:var(--text-muted)}'
    +'.pbs-bar{position:fixed;bottom:0;left:0;right:0;background:var(--bg-card);border-top:1px solid var(--border);padding:12px 20px;display:flex;gap:10px;justify-content:center;z-index:50;box-shadow:0 -4px 16px rgba(0,0,0,.1)}'
    +'.pbs-btn{padding:12px 24px;border-radius:12px;font-weight:700;font-size:14px;cursor:pointer;transition:all .2s;border:none}'
    +'.pbs-btn:disabled{opacity:.6;cursor:not-allowed}'
    +'.pbs-btn-sec{background:var(--bg-card);border:2px solid #8B5CF6;color:#8B5CF6}'
    +'.pbs-btn-sec:hover:not(:disabled){background:#8B5CF6;color:#fff}'
    +'.pbs-btn-pri{background:linear-gradient(135deg,#8B5CF6,#6D28D9);color:#fff;box-shadow:0 4px 14px rgba(139,92,246,.3)}'
    +'.pbs-btn-pri:hover:not(:disabled){transform:translateY(-1px);box-shadow:0 6px 20px rgba(139,92,246,.4)}'
    +'@media(max-width:640px){.pbs-title{font-size:20px}.pbs-grid-4{grid-template-columns:repeat(2,1fr)}.pbs-grid-3{grid-template-columns:repeat(2,1fr)}.pbs-styles{grid-template-columns:repeat(2,1fr)}.pbs-bar{flex-direction:column;padding:10px 16px}.pbs-btn{width:100%;text-align:center}.pbs-style-mock{height:68px}}';
    document.head.appendChild(s);
}

window.PBStart = { pickType:pickType, pickGoal:pickGoal, pickStyle:pickStyle, pickBlueprint:pickBlueprint, startBuilder:startBuilder, startKI:startKI };
window.openPageBuilder = function(pageId) { Router.navigate('/admin/page-builder/'+pageId); };
})();
