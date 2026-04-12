/**
 * glulando.de — Page Builder Start Wizard v4.1
 * v4.1: BLUEPRINTS lazy init (PBTemplates loads after this file)
 * v4.0: Templates ausgelagert nach admin-lp-builder-templates.js (15 Templates)
 * v3.2: Jedes Blueprint hat eigenes visuelles Design
 */
(function() {
if (typeof Router === 'undefined') return;

function getBP() { return (window.PBTemplates && window.PBTemplates.list) || []; }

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
    var BLUEPRINTS = getBP();
    Layout.setTitle('Neue Seite'); loadFA(); injectCSS();
    state = { mode:'', blueprint:null, style:'light' };
    el.innerHTML = '<div id="pb-root" class="pbr">'
        + '<div class="pbr-head"><button class="btn btn-ghost btn-sm" onclick="Router.navigate(\'/admin/landing-pages\')"><i class="fas fa-arrow-left"></i> Zur\u00fcck</button>'
        + '<h1 class="pbr-title">Neue Seite erstellen</h1><p class="pbr-subtitle">'+BLUEPRINTS.length+' professionelle Templates \u2014 sofort einsatzbereit</p></div>'
        + '<div id="pb-modes" class="pbr-modes">'
        + modeCard('empty','fas fa-square','Leere Seite','Starte mit leerem Canvas','#6b7280',false)
        + modeCard('template','fas fa-th-large','Template w\u00e4hlen','Fertige Vorlage mit Inhalten','#6366f1',false)
        + modeCard('ki','fas fa-wand-magic-sparkles','KI generieren','Gemini bef\u00fcllt die Seite','#8b5cf6',true)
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
    var BLUEPRINTS = getBP();
    state.mode=id; state.blueprint=null;
    document.querySelectorAll('.pbr-mode-card').forEach(function(c){c.classList.toggle('sel',c.dataset.id===id);});
    var s2=document.getElementById('pb-step2'),bar=document.getElementById('pb-bar');
    var styleRow=document.getElementById('pb-style-row'),btn=document.getElementById('pb-go-btn');
    if (id==='empty'){s2.style.display='none';bar.style.display='flex';styleRow.style.display='block';renderStyles();state.blueprint='empty';btn.disabled=false;btn.innerHTML='<i class="fas fa-arrow-right"></i> Leeren Builder \u00f6ffnen';}
    else if (id==='template'||id==='ki'){s2.style.display='block';bar.style.display='flex';styleRow.style.display='block';btn.disabled=true;btn.innerHTML=id==='ki'?'<i class="fas fa-wand-magic-sparkles"></i> Mit KI generieren <span class="pbr-cost">3 Credits</span>':'<i class="fas fa-arrow-right"></i> Template laden';renderBlueprints(id);renderStyles();}
}

function renderBlueprints(mode) {
    var BLUEPRINTS = getBP();
    var s2=document.getElementById('pb-step2');
    var label=mode==='ki'?'<div class="pbr-sec-label"><i class="fas fa-wand-magic-sparkles" style="color:#8b5cf6"></i> Blueprint w\u00e4hlen</div>':'<div class="pbr-sec-label"><i class="fas fa-th-large" style="color:#6366f1"></i> Template w\u00e4hlen <span style="color:var(--text-muted);font-weight:400">('+BLUEPRINTS.length+')</span></div>';
    var cards=BLUEPRINTS.map(function(bp){var secBadges=bp.sections.slice(0,6).map(function(s){return'<span class="pbr-sec-badge">'+s+'</span>';}).join('');return'<button class="pbr-bp-card" data-id="'+bp.id+'" onclick="PBStart.pickBP(\''+bp.id+'\')" style="--bpc:'+bp.color+'"><div class="pbr-bp-top"><div class="pbr-bp-ico" style="background:'+bp.color+'15"><i class="'+bp.icon+'" style="color:'+bp.color+'"></i></div><div><div class="pbr-bp-name">'+bp.label+'</div><div class="pbr-bp-count">'+bp.sections.length+' Sections</div></div></div><div class="pbr-bp-hl">\u201e'+bp.headline+'\u201c</div><div class="pbr-bp-sub">'+bp.sub+'</div><div class="pbr-bp-secs">'+secBadges+'</div></button>';}).join('');
    s2.innerHTML=label+'<div class="pbr-bp-grid">'+cards+'</div>';
}
function pickBP(id){state.blueprint=id;document.querySelectorAll('.pbr-bp-card').forEach(function(c){c.classList.toggle('sel',c.dataset.id===id);});var btn=document.getElementById('pb-go-btn');if(btn){btn.disabled=false;btn.innerHTML=state.mode==='ki'?'<i class="fas fa-wand-magic-sparkles"></i> KI startet <span class="pbr-cost">3 Credits</span>':'<i class="fas fa-arrow-right"></i> Template laden';}}
function renderStyles(){var c=document.getElementById('pb-styles');if(!c)return;c.innerHTML=STYLES.map(function(s){return'<button class="pbr-sty'+(state.style===s.id?' sel':'')+'" data-id="'+s.id+'" onclick="PBStart.pickStyle(\''+s.id+'\')"><span class="pbr-sty-dot" style="background:'+s.primary+'"></span>'+s.name+'</button>';}).join('');}
function pickStyle(id){state.style=id;document.querySelectorAll('.pbr-sty').forEach(function(c){c.classList.toggle('sel',c.dataset.id===id);});}

async function go() {
    var BLUEPRINTS = getBP();
    var btn=document.getElementById('pb-go-btn');if(btn){btn.disabled=true;btn.innerHTML='<i class="fas fa-spinner fa-spin"></i> L\u00e4dt...';}
    var s=STYLES.find(function(x){return x.id===state.style;})||STYLES[0];
    var colors={primary:s.primary,bg:s.bg,text:s.text};
    try {
        if (state.mode==='ki') {
            var r=await API.post('/admin/lp-builder/ki-blueprint',{blueprint:state.blueprint,type:'landing',goal:'sales',colors:colors,title:'KI-Seite: '+(BLUEPRINTS.find(function(b){return b.id===state.blueprint;})||{label:'Seite'}).label});
            if(r&&r.id){Router.navigate('/admin/page-builder/'+r.id);return;}Toast.error((r&&r.message)||'KI-Fehler');
        } else {
            var footerCfg={layout:'inline',bgColor:'transparent',textColor:'#6B7280',borderTop:'1px solid #E5E7EB',fontSize:12,padding:12,columns:1,showPowered:true,copyrightText:'\u00a9 {year}',links:[{label:'Impressum',url:'/legal/impressum'},{label:'Datenschutz',url:'/legal/datenschutz'},{label:'AGB',url:'/legal/agb'}],social:{},about:{}};
            var pageData=state.blueprint==='empty'?{sections:[],globalStyles:{primaryColor:colors.primary,bgColor:colors.bg,textColor:colors.text,fontFamily:'Inter',footer:footerCfg}}:window.PBTemplates.build(state.blueprint,colors);
            var bpObj=BLUEPRINTS.find(function(b){return b.id===state.blueprint;});
            var title=state.blueprint==='empty'?'Neue Seite':((bpObj||{label:'Seite'}).label+' Seite');
            var r=await API.post('/admin/lp-builder/new/save',{pageData:pageData,title:title});
            if(r&&r.id){Router.navigate('/admin/page-builder/'+r.id);return;}
            if(r&&r.saved&&r.isNew&&r.id){Router.navigate('/admin/page-builder/'+r.id);return;}
            Toast.error('Fehler beim Erstellen');
        }
    } catch(e){console.error('PBStart.go error:',e);Toast.error('Fehler: '+(e.message||'Netzwerk'));}
    if(btn){btn.disabled=false;btn.innerHTML='<i class="fas fa-arrow-right"></i> Wiederholen';}
}

function injectCSS() {
    if(document.getElementById('pbr-css'))return;
    var s=document.createElement('style');s.id='pbr-css';
    s.textContent='.pbr{max-width:900px;margin:0 auto;padding:20px 16px 100px}'
    +'.pbr-head{text-align:center;margin-bottom:24px}.pbr-title{font-size:24px;font-weight:800;margin:12px 0 4px;background:linear-gradient(135deg,#8b5cf6,#3b82f6);-webkit-background-clip:text;-webkit-text-fill-color:transparent}'
    +'.pbr-subtitle{font-size:13px;color:var(--text-secondary);margin:0}'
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
