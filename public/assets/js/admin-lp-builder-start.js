/**
 * glulando.de — Page Builder Start Wizard v2.3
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

function loadFA() {
    if (!document.querySelector('link[href*="font-awesome"]')) {
        var fa = document.createElement('link');
        fa.rel = 'stylesheet';
        fa.href = 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css';
        document.head.appendChild(fa);
    }
}

Router.add('/admin/page-builder/new', function(_, el) {
    Layout.setTitle('Neue Seite erstellen');
    loadFA();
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
    injectCSS();
    renderTypes();
    renderBlueprints();
}, { auth: true, role: 'admin' });

function renderTypes() {
    var h = '<h2 class="pbs-label"><span class="pbs-num">1</span> Seitentyp</h2><div class="pbs-grid pbs-grid-4">';
    TYPES.forEach(function(t) {
        h += '<button class="pbs-card" data-id="'+t.id+'" onclick="PBStart.pickType(\''+t.id+'\')" style="--ac:'+t.color+'">'
           + '<div class="pbs-card-ico"><i class="'+t.icon+'"></i></div>'
           + '<div class="pbs-card-label">'+t.label+'</div>'
           + '<div class="pbs-card-desc">'+t.desc+'</div></button>';
    });
    document.getElementById('pb-step-type').innerHTML = h + '</div>';
}

function pickType(id) {
    state.type = id; state.blueprint = null;
    toggle('#pb-step-type .pbs-card', id);
    show('pb-step-goal'); show('pb-step-style'); show('pb-actions');
    renderGoals(); renderStyles(); renderActions();
}

function renderGoals() {
    var h = '<h2 class="pbs-label"><span class="pbs-num">2</span> Conversion-Ziel</h2><div class="pbs-grid pbs-grid-4">';
    GOALS.forEach(function(g) {
        h += '<button class="pbs-card pbs-card-sm'+(state.goal===g.id?' sel':'')+'" data-id="'+g.id+'" onclick="PBStart.pickGoal(\''+g.id+'\')" style="--ac:#8B5CF6">'
           + '<div class="pbs-card-ico pbs-card-ico-sm"><i class="'+g.icon+'"></i></div>'
           + '<div class="pbs-card-label">'+g.label+'</div>'
           + '<div class="pbs-card-desc">'+g.desc+'</div></button>';
    });
    document.getElementById('pb-step-goal').innerHTML = h + '</div>';
}

function pickGoal(id) { state.goal = id; toggle('#pb-step-goal .pbs-card', id); renderActions(); }

function renderStyles() {
    var h = '<h2 class="pbs-label"><span class="pbs-num">3</span> Design-Style</h2><div class="pbs-styles">';
    STYLES.forEach(function(s) {
        var isGrad = s.hero.indexOf('gradient') > -1;
        h += '<button class="pbs-style'+(state.style===s.id?' sel':'')+'" data-id="'+s.id+'" onclick="PBStart.pickStyle(\''+s.id+'\')">'
           + '<div class="pbs-style-mock" style="background:'+s.bg+';color:'+s.text+'">'
           + '<div class="pbs-mock-hero" style="'+(isGrad?s.hero:'background:'+s.hero)+'">'
           + '<div class="pbs-mock-h" style="background:'+(isGrad?'#fff':s.text)+'"></div>'
           + '<div class="pbs-mock-btn" style="background:'+s.accent+'"></div></div>'
           + '<div class="pbs-mock-body">'
           + '<div class="pbs-mock-dots"><span style="background:'+s.accent+'"></span><span style="background:'+s.accent+'80"></span><span style="background:'+s.accent+'50"></span></div>'
           + '<div class="pbs-mock-line" style="background:'+s.text+'18"></div>'
           + '<div class="pbs-mock-line pbs-mock-line-s" style="background:'+s.text+'12"></div></div></div>'
           + '<span class="pbs-style-name">'+s.label+'</span></button>';
    });
    document.getElementById('pb-step-style').innerHTML = h + '</div>';
}

function pickStyle(id) { state.style = id; toggle('.pbs-style', id); }

function renderBlueprints() {
    var h = '<div class="pbs-divider"><span>oder starte mit einem Branchen-Blueprint</span></div><div class="pbs-grid pbs-grid-3">';
    BLUEPRINTS.forEach(function(b) {
        var wire = '<div class="pbs-wire">';
        b.sections.forEach(function(s) {
            var ic = SEC_ICONS[s] || 'fa-square';
            wire += '<div class="pbs-wire-row" title="'+s+'"><i class="fas '+ic+'"></i></div>';
        });
        wire += '</div>';
        h += '<button class="pbs-card pbs-card-bp" onclick="PBStart.pickBlueprint(\''+b.id+'\')" style="--ac:#8B5CF6">'
           + '<div class="pbs-bp-top"><div class="pbs-card-ico"><i class="'+b.icon+'"></i></div>'
           + '<div class="pbs-card-label">'+b.label+'</div>'
           + '<div class="pbs-card-desc">'+b.sections.length+' Sections</div></div>'
           + wire + '</button>';
    });
    document.getElementById('pb-blueprints').innerHTML = h + '</div>';
}

function pickBlueprint(id) {
    state.blueprint = id; state.type = state.type || 'landing'; state.goal = state.goal || 'sales';
    startBuilder();
}

function renderActions() {
    var w = document.getElementById('pb-actions');
    if (!state.type) return;
    w.innerHTML = '<button class="pbs-btn pbs-btn-sec" onclick="PBStart.startBuilder()"><i class="fas fa-palette"></i> Leerer Builder</button>'
        + '<button class="pbs-btn pbs-btn-pri" onclick="PBStart.startKI()"><i class="fas fa-wand-magic-sparkles"></i> Mit KI generieren</button>';
}

async function startBuilder() {
    try {
        var s = STYLES.find(function(x){return x.id===state.style}) || STYLES[0];
        var bpSec = null;
        if (state.blueprint) { var bp = BLUEPRINTS.find(function(x){return x.id===state.blueprint}); if(bp) bpSec = bp.sections; }
        sessionStorage.setItem('pb-wizard', JSON.stringify({
            type:state.type, goal:state.goal, style:state.style, blueprint:state.blueprint,
            blueprintSections:bpSec, colors:{primary:s.accent, bg:s.bg, text:s.text}
        }));
        var r = await API.post('/admin/landing-pages', {
            title:'Neue '+(state.type||'Landing')+' Page',
            page_type: state.type==='funnel'?'funnel':(state.type==='linkinbio'?'custom':'salespage'),
            primary_color:s.accent, background_color:s.bg, text_color:s.text
        });
        var id = r && (r.id || (r.data&&r.data.id) || (r.landing_page&&r.landing_page.id));
        if (id) Router.navigate('/admin/page-builder/'+id);
        else { sessionStorage.removeItem('pb-wizard'); Toast.error('Seite konnte nicht erstellt werden'); }
    } catch(e) { console.error(e); sessionStorage.removeItem('pb-wizard'); Toast.error('Fehler beim Erstellen'); }
}

function startKI() {
    if (window.LandingPageWizard) LandingPageWizard.open({type:state.type,goal:state.goal,style:state.style});
    else Toast.info('KI-Wizard wird geladen...');
}

function toggle(sel, id) { document.querySelectorAll(sel).forEach(function(c){c.classList.toggle('sel',c.dataset.id===id)}); }
function show(id) { document.getElementById(id).classList.remove('pbs-hidden'); }

function injectCSS() {
    if (document.getElementById('pbs-css')) return;
    var s = document.createElement('style'); s.id = 'pbs-css';
    s.textContent = ''
    +'.pbs{max-width:900px;margin:0 auto;padding:20px 16px 100px}'
    +'.pbs-head{text-align:center;margin-bottom:28px}'
    +'.pbs-title{font-size:26px;font-weight:800;margin:14px 0 6px;background:linear-gradient(135deg,#8B5CF6,#3B82F6);-webkit-background-clip:text;-webkit-text-fill-color:transparent}'
    +'.pbs-sub{color:var(--text-secondary);font-size:14px}'
    +'.pbs-sec{margin-bottom:24px}'
    +'.pbs-hidden{display:none!important}'
    +'.pbs-label{font-size:15px;font-weight:700;margin-bottom:12px;display:flex;align-items:center;gap:8px;color:var(--text)}'
    +'.pbs-num{width:26px;height:26px;border-radius:50%;background:linear-gradient(135deg,#8B5CF6,#6D28D9);color:#fff;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:700;flex-shrink:0}'
    +'.pbs-grid{display:grid;gap:10px}'
    +'.pbs-grid-4{grid-template-columns:repeat(4,1fr)}'
    +'.pbs-grid-3{grid-template-columns:repeat(3,1fr)}'
    +'.pbs-card{background:var(--bg-card);border:2px solid var(--border);border-radius:14px;padding:16px 12px;text-align:center;cursor:pointer;transition:all .2s;display:flex;flex-direction:column;align-items:center;gap:4px}'
    +'.pbs-card:hover{border-color:var(--ac);transform:translateY(-2px);box-shadow:0 8px 20px rgba(0,0,0,.12)}'
    +'.pbs-card.sel{border-color:var(--ac);background:color-mix(in srgb,var(--ac) 8%,var(--bg-card));box-shadow:0 0 0 3px color-mix(in srgb,var(--ac) 18%,transparent)}'
    +'.pbs-card-ico{width:44px;height:44px;border-radius:12px;background:color-mix(in srgb,var(--ac) 12%,transparent);display:flex;align-items:center;justify-content:center;font-size:18px;color:var(--ac);margin-bottom:4px}'
    +'.pbs-card-ico-sm{width:36px;height:36px;font-size:15px}'
    +'.pbs-card-label{font-size:13px;font-weight:700;color:var(--text)}'
    +'.pbs-card-desc{font-size:11px;color:var(--text-secondary);line-height:1.3}'
    +'.pbs-card-sm{padding:12px 8px}'
    +'.pbs-styles{display:grid;grid-template-columns:repeat(4,1fr);gap:10px}'
    +'.pbs-style{background:var(--bg-card);border:2px solid var(--border);border-radius:14px;padding:10px;cursor:pointer;transition:all .2s;text-align:center}'
    +'.pbs-style:hover{border-color:#8B5CF6;transform:translateY(-1px)}'
    +'.pbs-style.sel{border-color:#8B5CF6;box-shadow:0 0 0 3px rgba(139,92,246,.18)}'
    +'.pbs-style-mock{border-radius:8px;overflow:hidden;height:80px;display:flex;flex-direction:column}'
    +'.pbs-mock-hero{height:36px;padding:8px 10px;display:flex;flex-direction:column;justify-content:center;gap:4px}'
    +'.pbs-mock-h{width:55%;height:5px;border-radius:2px;opacity:.85}'
    +'.pbs-mock-btn{width:28%;height:6px;border-radius:3px}'
    +'.pbs-mock-body{flex:1;padding:6px 10px;display:flex;flex-direction:column;gap:4px;justify-content:center}'
    +'.pbs-mock-dots{display:flex;gap:6px}.pbs-mock-dots span{width:8px;height:8px;border-radius:50%}'
    +'.pbs-mock-line{height:3px;border-radius:2px;width:80%}'
    +'.pbs-mock-line-s{width:50%}'
    +'.pbs-style-name{font-size:11px;font-weight:600;color:var(--text-secondary);margin-top:6px;display:block}'
    +'.pbs-divider{text-align:center;margin:28px 0 16px;position:relative}'
    +'.pbs-divider:before{content:"";position:absolute;left:0;right:0;top:50%;height:1px;background:var(--border)}'
    +'.pbs-divider span{background:var(--bg);padding:0 14px;position:relative;color:var(--text-muted);font-size:12px;font-weight:600}'
    +'.pbs-card-bp{padding:14px 10px;gap:6px}'
    +'.pbs-bp-top{display:flex;flex-direction:column;align-items:center;gap:4px;margin-bottom:6px}'
    +'.pbs-wire{display:flex;flex-wrap:wrap;gap:3px;justify-content:center}'
    +'.pbs-wire-row{width:22px;height:16px;border-radius:3px;background:var(--border);display:flex;align-items:center;justify-content:center;font-size:8px;color:var(--text-muted)}'
    +'.pbs-bar{position:fixed;bottom:0;left:0;right:0;background:var(--bg-card);border-top:1px solid var(--border);padding:12px 20px;display:flex;gap:10px;justify-content:center;z-index:50;box-shadow:0 -4px 16px rgba(0,0,0,.1)}'
    +'.pbs-btn{padding:12px 24px;border-radius:12px;font-weight:700;font-size:14px;cursor:pointer;transition:all .2s;border:none}'
    +'.pbs-btn-sec{background:var(--bg-card);border:2px solid #8B5CF6;color:#8B5CF6}'
    +'.pbs-btn-sec:hover{background:#8B5CF6;color:#fff}'
    +'.pbs-btn-pri{background:linear-gradient(135deg,#8B5CF6,#6D28D9);color:#fff;box-shadow:0 4px 14px rgba(139,92,246,.3)}'
    +'.pbs-btn-pri:hover{transform:translateY(-1px);box-shadow:0 6px 20px rgba(139,92,246,.4)}'
    +'@media(max-width:640px){'
    +'.pbs-title{font-size:20px}'
    +'.pbs-grid-4{grid-template-columns:repeat(2,1fr)}'
    +'.pbs-grid-3{grid-template-columns:repeat(2,1fr)}'
    +'.pbs-styles{grid-template-columns:repeat(2,1fr)}'
    +'.pbs-bar{flex-direction:column;padding:10px 16px}'
    +'.pbs-btn{width:100%;text-align:center}'
    +'.pbs-style-mock{height:68px}'
    +'}';
    document.head.appendChild(s);
}

window.PBStart = { pickType:pickType, pickGoal:pickGoal, pickStyle:pickStyle, pickBlueprint:pickBlueprint, startBuilder:startBuilder, startKI:startKI };
})();
