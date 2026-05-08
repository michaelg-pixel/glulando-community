/**
 * admin-spaces-templates-patch.js v1.1
 * v1.1: Bugfix — Page nach Create via PageAdminSpaces() neu rendern (statt Router.navigate)
 * v1.0: Vorlagen-Galerie auf /admin/spaces
 */
(function(){
'use strict';

var TEMPLATES = [
    {key:'feed',     name:'Feed',                icon:'\uD83D\uDCAC', color:'#6366F1', desc:'Hauptkanal fuer alle Posts und Diskussionen.'},
    {key:'announce', name:'Ankuendigungen',      icon:'\uD83D\uDCE2', color:'#F59E0B', desc:'Wichtige Updates vom Coach. Read-only fuer Member.'},
    {key:'intro',    name:'Vorstellungsrunde',   icon:'\uD83D\uDC4B', color:'#10B981', desc:'Neue Member stellen sich vor.'},
    {key:'qa',       name:'Fragen & Hilfe',      icon:'\u2753',       color:'#3B82F6', desc:'Q&A — Stelle deine Fragen und hilf anderen.'},
    {key:'wins',     name:'Wins & Erfolge',      icon:'\uD83C\uDFC6', color:'#EAB308', desc:'Teile deine Erfolge mit der Community.'},
    {key:'resources',name:'Ressourcen',          icon:'\uD83D\uDCDA', color:'#8B5CF6', desc:'Links, PDFs, Tools und Empfehlungen.'},
    {key:'ideas',    name:'Ideen-Schmiede',      icon:'\uD83D\uDCA1', color:'#EC4899', desc:'Brainstorming, Inspiration, neue Konzepte.'},
    {key:'pro',      name:'Profi-Ecke',          icon:'\uD83C\uDFAF', color:'#EF4444', desc:'Fuer Fortgeschrittene — tiefe Themen.'},
    {key:'lounge',   name:'Off-Topic / Lounge',  icon:'\u2615',       color:'#06B6D4', desc:'Smalltalk, Witze, alles ausserhalb des Themas.'},
];

function injectCSS(){
    if(document.getElementById('astp-css')) return;
    var s = document.createElement('style'); s.id = 'astp-css';
    s.textContent = [
        '.astp-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:10px;margin-top:8px}',
        '.astp-card{border:1px solid var(--border);border-radius:10px;padding:12px;cursor:pointer;transition:all .15s;background:var(--bg-card,#fff);text-align:left;display:flex;flex-direction:column;gap:6px;min-height:120px;color:inherit;font-family:inherit}',
        '.astp-card:hover{border-color:var(--primary,#3b82f6);transform:translateY(-2px);box-shadow:0 4px 12px rgba(0,0,0,.15)}',
        '.astp-icon{font-size:28px;line-height:1}',
        '.astp-name{font-weight:700;font-size:13px}',
        '.astp-desc{font-size:11px;opacity:.65;line-height:1.4}',
        '.astp-empty{border:2px dashed var(--border);background:transparent}',
        '@media(max-width:520px){.astp-grid{grid-template-columns:repeat(2,1fr)}}',
    ].join('\n');
    document.head.appendChild(s);
}

function tplGalleryHtml(){
    var cards = TEMPLATES.map(function(t){
        return '<button class="astp-card" data-tpl-key="'+t.key+'" type="button">' +
               '<span class="astp-icon">'+t.icon+'</span>' +
               '<span class="astp-name">'+t.name+'</span>' +
               '<span class="astp-desc">'+t.desc+'</span>' +
               '</button>';
    }).join('');
    cards += '<button class="astp-card astp-empty" data-tpl-key="__empty" type="button">' +
             '<span class="astp-icon">\u270F\uFE0F</span>' +
             '<span class="astp-name">Leerer Space</span>' +
             '<span class="astp-desc">Alles selbst konfigurieren.</span>' +
             '</button>';
    return '<div class="astp-grid">'+cards+'</div>';
}

function showGallery(origClickHandler){
    injectCSS();
    var overlay = document.createElement('div');
    overlay.className = 'modal-overlay';
    overlay.innerHTML = '<div class="modal" style="max-width:680px;max-height:90vh;overflow-y:auto;">' +
        '<div class="modal-header"><h3>Vorlage waehlen</h3><button class="btn btn-ghost btn-sm modal-close">\u2715</button></div>' +
        '<div class="modal-body">' +
            '<p class="text-sm text-muted" style="margin-top:0;margin-bottom:10px;">Waehle eine fertige Vorlage oder starte mit einem leeren Space.</p>' +
            tplGalleryHtml() +
        '</div></div>';
    document.body.appendChild(overlay);
    setTimeout(function(){ overlay.classList.add('visible'); }, 10);

    function close(){ overlay.classList.remove('visible'); setTimeout(function(){ overlay.remove(); }, 250); }
    overlay.querySelectorAll('.modal-close').forEach(function(b){ b.onclick = close; });
    overlay.addEventListener('click', function(e){ if(e.target === overlay) close(); });

    overlay.querySelectorAll('[data-tpl-key]').forEach(function(card){
        card.onclick = function(){
            var key = card.dataset.tplKey;
            close();
            if(key === '__empty'){
                origClickHandler();
                return;
            }
            applyTemplate(key);
        };
    });
}

async function applyTemplate(key){
    var tpl = TEMPLATES.find(function(t){ return t.key === key; });
    if(!tpl) return;
    var sortOrder = await nextSortOrder();
    var body = {
        name: tpl.name,
        description: tpl.desc,
        icon: tpl.icon,
        color: tpl.color,
        access_type: 'free',
        price_eur: 0,
        sort_order: sortOrder,
    };
    if(typeof Toast !== 'undefined') Toast.info('Erstelle Space...');
    try{
        var res = await API.post('/admin/spaces', body);
        if(res){
            if(typeof Toast !== 'undefined') Toast.success('Space "'+tpl.name+'" erstellt');
            // Page neu rendern
            await rerenderPage();
            if(typeof window.refreshSpacesSidebarIcons === 'function') window.refreshSpacesSidebarIcons();
        }
    }catch(e){
        if(typeof Toast !== 'undefined') Toast.error('Fehler beim Erstellen');
    }
}

async function rerenderPage(){
    if(location.pathname !== '/admin/spaces') return;
    if(typeof window.PageAdminSpaces !== 'function') return;
    var el = document.querySelector('.page-content') || document.querySelector('#page-content') || document.querySelector('main');
    if(!el) return;
    try{ await window.PageAdminSpaces({}, el); }catch(e){}
}

async function nextSortOrder(){
    try{
        var r = await API.get('/admin/spaces');
        var spaces = (r && r.spaces) ? r.spaces : [];
        var max = 0;
        spaces.forEach(function(s){ if(s.sort_order > max) max = parseInt(s.sort_order)||0; });
        return max + 1;
    }catch(e){ return 0; }
}

/** Den +Neuer-Space-Button intercepten */
function patchAddBtn(){
    var btn = document.getElementById('add-space-btn');
    if(!btn || btn.dataset.astpPatched) return;
    btn.dataset.astpPatched = '1';
    var origHandler = btn.onclick;
    btn.onclick = function(e){
        if(e) e.preventDefault();
        showGallery(function(){ if(typeof origHandler === 'function') origHandler.call(btn); });
    };
}

setInterval(function(){
    if(location.pathname !== '/admin/spaces') return;
    patchAddBtn();
}, 500);

})();
