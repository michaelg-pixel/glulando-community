/**
 * glulando.de — Page Builder Start Wizard v1.2
 * FIX: Wizard-State wird an Builder uebergeben via sessionStorage
 */
(function() {
if (typeof Router === 'undefined') return;

var TYPES = [
    { id:'landing',  icon:'🚀', label:'Landing Page',       desc:'Volle Breite, conversion-optimiert', color:'#8B5CF6' },
    { id:'website',  icon:'🌐', label:'Custom Website',     desc:'Mit Navigation & Footer',            color:'#3B82F6' },
    { id:'funnel',   icon:'🔄', label:'Funnel-Seite',       desc:'Mehrstufig, Lead → Sale',            color:'#F59E0B' },
    { id:'linkinbio',icon:'🔗', label:'Link-in-Bio',        desc:'Social Media Link-Hub',              color:'#EC4899' }
];
var GOALS = [
    { id:'leads',   icon:'📧', label:'Leads sammeln',    desc:'E-Mail Opt-in & Freebies' },
    { id:'sales',   icon:'💰', label:'Verkaufen',        desc:'Produkt oder Kurs verkaufen' },
    { id:'webinar', icon:'🎥', label:'Webinar/Event',    desc:'Anmeldungen generieren' },
    { id:'brand',   icon:'✨', label:'Marke zeigen',     desc:'Praesenz & Vertrauen aufbauen' }
];
var STYLES = [
    { id:'light', label:'Hell & Clean',  bg:'#ffffff', text:'#1f2937', accent:'#8B5CF6' },
    { id:'dark',  label:'Dunkel & Bold', bg:'#0f172a', text:'#f1f5f9', accent:'#38bdf8' },
    { id:'warm',  label:'Warm & Soft',   bg:'#fefce8', text:'#422006', accent:'#d97706' },
    { id:'bold',  label:'Bunt & Stark',  bg:'#ffffff', text:'#1e1b4b', accent:'#7c3aed' }
];
var BLUEPRINTS = [
    { id:'fitness',   icon:'💪', label:'Fitness-Coach',    sections:['hero','problem','video','benefits','testimonials','price_box','faq','cta'] },
    { id:'business',  icon:'📊', label:'Business-Coach',   sections:['hero','video','benefits','chapters','testimonials','price_box','guarantee','faq','cta'] },
    { id:'therapie',  icon:'🧠', label:'Therapeut/Coach',  sections:['hero','about','benefits','testimonials','booking','faq'] },
    { id:'ecommerce', icon:'🛍️', label:'E-Commerce/Etsy', sections:['hero','products','benefits','testimonials','cta'] },
    { id:'creator',   icon:'🎨', label:'Content Creator',  sections:['hero','portfolio','about','cta'] },
    { id:'berater',   icon:'🤝', label:'Berater/Agentur',  sections:['hero','services','cases','testimonials','contact'] }
];

var state = { type:null, goal:null, style:'light', blueprint:null };

Router.add('/admin/page-builder/new', function(_, el) {
    Layout.setTitle('Neue Seite erstellen');
    state = { type:null, goal:null, style:'light', blueprint:null };
    el.innerHTML = '<div id="pb-start" class="pb-start">'
        + '<div class="pb-start-header">'
        + '<button class="btn btn-ghost btn-sm" onclick="Router.navigate(\'/admin/landing-pages\')"><i class="fas fa-arrow-left"></i> Zurueck</button>'
        + '<h1 class="pb-start-title">Was moechtest du erstellen?</h1>'
        + '<p class="pb-start-sub">Waehle Typ, Ziel und Style — oder starte mit einem Branchen-Blueprint.</p>'
        + '</div>'
        + '<div id="pb-step-type" class="pb-step active"></div>'
        + '<div id="pb-step-goal" class="pb-step"></div>'
        + '<div id="pb-step-style" class="pb-step"></div>'
        + '<div id="pb-blueprints"></div>'
        + '<div id="pb-actions" class="pb-actions" style="display:none"></div>'
        + '</div>';
    injectStyles();
    renderTypes();
    renderBlueprints();
}, { auth: true, role: 'admin' });

function renderTypes() {
    var h = '<h2 class="pb-step-label"><span class="pb-num">1</span> Seitentyp</h2><div class="pb-cards">';
    TYPES.forEach(function(t) {
        h += '<button class="pb-card" data-id="' + t.id + '" onclick="PBStart.pickType(\'' + t.id + '\')"'
           + ' style="--card-color:' + t.color + '">'
           + '<span class="pb-card-icon">' + t.icon + '</span>'
           + '<span class="pb-card-label">' + t.label + '</span>'
           + '<span class="pb-card-desc">' + t.desc + '</span></button>';
    });
    document.getElementById('pb-step-type').innerHTML = h + '</div>';
}

function pickType(id) {
    state.type = id; state.blueprint = null;
    document.querySelectorAll('#pb-step-type .pb-card').forEach(function(c) { c.classList.toggle('selected', c.dataset.id === id); });
    renderGoals(); renderStylePicker(); renderActions();
}

function renderGoals() {
    var wrap = document.getElementById('pb-step-goal');
    var h = '<h2 class="pb-step-label"><span class="pb-num">2</span> Conversion-Ziel</h2><div class="pb-cards pb-cards-sm">';
    GOALS.forEach(function(g) {
        h += '<button class="pb-card pb-card-sm' + (state.goal===g.id?' selected':'') + '" data-id="' + g.id + '" onclick="PBStart.pickGoal(\'' + g.id + '\')">'
           + '<span class="pb-card-icon">' + g.icon + '</span>'
           + '<span class="pb-card-label">' + g.label + '</span>'
           + '<span class="pb-card-desc">' + g.desc + '</span></button>';
    });
    wrap.innerHTML = h + '</div>';
    wrap.classList.add('active');
}

function pickGoal(id) {
    state.goal = id;
    document.querySelectorAll('#pb-step-goal .pb-card').forEach(function(c) { c.classList.toggle('selected', c.dataset.id === id); });
    renderActions();
}

function renderStylePicker() {
    var wrap = document.getElementById('pb-step-style');
    var h = '<h2 class="pb-step-label"><span class="pb-num">3</span> Style</h2><div class="pb-styles">';
    STYLES.forEach(function(s) {
        h += '<button class="pb-style' + (state.style===s.id?' selected':'') + '" data-id="' + s.id + '" onclick="PBStart.pickStyle(\'' + s.id + '\')">'
           + '<div class="pb-style-prev" style="background:' + s.bg + ';color:' + s.text + ';border:2px solid ' + (s.id==='light'?'#e2e8f0':s.bg) + '">'
           + '<div style="width:60%;height:6px;border-radius:3px;background:' + s.accent + ';margin-bottom:6px"></div>'
           + '<div style="width:80%;height:4px;border-radius:2px;background:' + s.text + '30;margin-bottom:4px"></div>'
           + '<div style="width:40%;height:4px;border-radius:2px;background:' + s.text + '20"></div>'
           + '</div><span>' + s.label + '</span></button>';
    });
    wrap.innerHTML = h + '</div>';
    wrap.classList.add('active');
}

function pickStyle(id) {
    state.style = id;
    document.querySelectorAll('.pb-style').forEach(function(c) { c.classList.toggle('selected', c.dataset.id === id); });
}

function renderBlueprints() {
    var h = '<div class="pb-bp-divider"><span>oder starte mit einem Blueprint</span></div><div class="pb-cards pb-cards-bp">';
    BLUEPRINTS.forEach(function(b) {
        h += '<button class="pb-card pb-card-bp" onclick="PBStart.pickBlueprint(\'' + b.id + '\')">'
           + '<span class="pb-card-icon">' + b.icon + '</span>'
           + '<span class="pb-card-label">' + b.label + '</span>'
           + '<span class="pb-card-sections">' + b.sections.length + ' Sections</span></button>';
    });
    document.getElementById('pb-blueprints').innerHTML = h + '</div>';
}

function pickBlueprint(id) {
    var bp = BLUEPRINTS.find(function(b) { return b.id === id; });
    if (!bp) return;
    state.blueprint = id;
    state.type = state.type || 'landing';
    state.goal = state.goal || 'sales';
    startBuilder();
}

function renderActions() {
    var wrap = document.getElementById('pb-actions');
    if (!state.type) { wrap.style.display = 'none'; return; }
    wrap.style.display = '';
    wrap.innerHTML = '<button class="pb-btn-main" onclick="PBStart.startBuilder()">'
        + '<i class="fas fa-palette"></i> Leeren Builder oeffnen</button>'
        + '<button class="pb-btn-ki" onclick="PBStart.startKI()">'
        + '<i class="fas fa-wand-magic-sparkles"></i> Mit KI generieren lassen</button>';
}

async function startBuilder() {
    try {
        var styleObj = STYLES.find(function(s) { return s.id === state.style; }) || STYLES[0];
        // Blueprint-Sections ermitteln
        var bpSections = null;
        if (state.blueprint) {
            var bp = BLUEPRINTS.find(function(b) { return b.id === state.blueprint; });
            if (bp) bpSections = bp.sections;
        }
        // Wizard-Config in sessionStorage speichern fuer Builder
        sessionStorage.setItem('pb-wizard', JSON.stringify({
            type: state.type, goal: state.goal, style: state.style,
            blueprint: state.blueprint, blueprintSections: bpSections,
            colors: { primary: styleObj.accent, bg: styleObj.bg, text: styleObj.text }
        }));
        var r = await API.post('/admin/landing-pages', {
            title: 'Neue ' + (state.type || 'Landing') + ' Page',
            page_type: state.type === 'funnel' ? 'funnel' : (state.type === 'linkinbio' ? 'custom' : 'salespage'),
            primary_color: styleObj.accent,
            background_color: styleObj.bg,
            text_color: styleObj.text
        });
        var newId = r && (r.id || (r.data && r.data.id) || (r.landing_page && r.landing_page.id));
        if (newId) {
            Router.navigate('/admin/page-builder/' + newId);
        } else {
            sessionStorage.removeItem('pb-wizard');
            Toast.error('Seite konnte nicht erstellt werden');
        }
    } catch(e) {
        console.error('Create page error:', e);
        sessionStorage.removeItem('pb-wizard');
        Toast.error('Fehler beim Erstellen');
    }
}

function startKI() {
    if (window.LandingPageWizard) { LandingPageWizard.open({ type: state.type, goal: state.goal, style: state.style }); }
    else { Toast.info('KI-Wizard wird geladen...'); }
}

function injectStyles() {
    if (document.getElementById('pb-start-css')) return;
    var s = document.createElement('style'); s.id = 'pb-start-css';
    s.textContent = '.pb-start{max-width:860px;margin:0 auto;padding:24px 16px 80px}'
        + '.pb-start-header{text-align:center;margin-bottom:32px}'
        + '.pb-start-title{font-size:28px;font-weight:800;margin:16px 0 8px;background:linear-gradient(135deg,#8B5CF6,#3B82F6);-webkit-background-clip:text;-webkit-text-fill-color:transparent}'
        + '.pb-start-sub{color:#6b7280;font-size:15px;max-width:480px;margin:0 auto}'
        + '.pb-step{margin-bottom:28px;opacity:0;max-height:0;overflow:hidden;transition:all .4s ease}'
        + '.pb-step.active{opacity:1;max-height:600px}'
        + '.pb-step-label{font-size:16px;font-weight:700;margin-bottom:14px;display:flex;align-items:center;gap:10px}'
        + '.pb-num{width:28px;height:28px;border-radius:50%;background:linear-gradient(135deg,#8B5CF6,#6D28D9);color:#fff;display:flex;align-items:center;justify-content:center;font-size:13px;font-weight:700}'
        + '.pb-cards{display:grid;grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:12px}'
        + '.pb-cards-sm{grid-template-columns:repeat(auto-fill,minmax(150px,1fr))}'
        + '.pb-cards-bp{grid-template-columns:repeat(auto-fill,minmax(130px,1fr))}'
        + '.pb-card{background:#fff;border:2px solid #e5e7eb;border-radius:16px;padding:20px 14px;text-align:center;cursor:pointer;transition:all .2s;display:flex;flex-direction:column;align-items:center;gap:6px}'
        + '.pb-card:hover{border-color:var(--card-color,#8B5CF6);transform:translateY(-2px);box-shadow:0 8px 24px rgba(0,0,0,.08)}'
        + '.pb-card.selected{border-color:var(--card-color,#8B5CF6);background:color-mix(in srgb,var(--card-color,#8B5CF6) 6%,#fff);box-shadow:0 0 0 3px color-mix(in srgb,var(--card-color,#8B5CF6) 20%,transparent)}'
        + '.pb-card-icon{font-size:32px;line-height:1}'
        + '.pb-card-label{font-size:14px;font-weight:700;color:#1f2937}'
        + '.pb-card-desc{font-size:12px;color:#6b7280;line-height:1.4}'
        + '.pb-card-sm{padding:14px 10px}.pb-card-sm .pb-card-icon{font-size:24px}'
        + '.pb-card-bp{padding:14px 10px}.pb-card-bp .pb-card-icon{font-size:28px}'
        + '.pb-card-sections{font-size:11px;color:#9ca3af;font-weight:500}'
        + '.pb-styles{display:flex;gap:12px;flex-wrap:wrap}'
        + '.pb-style{background:#fff;border:2px solid #e5e7eb;border-radius:14px;padding:12px;cursor:pointer;transition:all .2s;text-align:center;width:120px}'
        + '.pb-style:hover{border-color:#8B5CF6}.pb-style.selected{border-color:#8B5CF6;box-shadow:0 0 0 3px rgba(139,92,246,.2)}'
        + '.pb-style-prev{height:60px;border-radius:8px;padding:14px 12px;display:flex;flex-direction:column;align-items:flex-start;justify-content:center;margin-bottom:8px}'
        + '.pb-style span{font-size:12px;font-weight:600;color:#374151}'
        + '.pb-bp-divider{text-align:center;margin:32px 0 20px;position:relative}'
        + '.pb-bp-divider:before{content:"";position:absolute;left:0;right:0;top:50%;height:1px;background:#e5e7eb}'
        + '.pb-bp-divider span{background:#f9fafb;padding:0 16px;position:relative;color:#9ca3af;font-size:13px;font-weight:600}'
        + '.pb-actions{position:fixed;bottom:0;left:0;right:0;background:#fff;border-top:1px solid #e5e7eb;padding:14px 20px;display:flex;gap:12px;justify-content:center;z-index:50;box-shadow:0 -4px 20px rgba(0,0,0,.06)}'
        + '.pb-btn-main{padding:12px 28px;border-radius:12px;border:2px solid #8B5CF6;background:#fff;color:#8B5CF6;font-weight:700;font-size:15px;cursor:pointer;transition:all .2s}'
        + '.pb-btn-main:hover{background:#8B5CF6;color:#fff}'
        + '.pb-btn-ki{padding:12px 28px;border-radius:12px;border:none;background:linear-gradient(135deg,#8B5CF6,#6D28D9);color:#fff;font-weight:700;font-size:15px;cursor:pointer;transition:all .2s;box-shadow:0 4px 14px rgba(139,92,246,.3)}'
        + '.pb-btn-ki:hover{transform:translateY(-1px);box-shadow:0 6px 20px rgba(139,92,246,.4)}'
        + '@media(max-width:640px){.pb-start-title{font-size:22px}.pb-cards{grid-template-columns:1fr 1fr}.pb-styles{justify-content:center}.pb-actions{flex-direction:column}.pb-btn-main,.pb-btn-ki{width:100%;text-align:center}}';
    document.head.appendChild(s);
}

window.PBStart = { pickType:pickType, pickGoal:pickGoal, pickStyle:pickStyle, pickBlueprint:pickBlueprint, startBuilder:startBuilder, startKI:startKI };
})();
