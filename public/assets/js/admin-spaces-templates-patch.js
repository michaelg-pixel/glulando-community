/**
 * admin-spaces-templates-patch.js v1.2
 * v1.2: window.openSpaceTemplateGallery() global exposed (fuer Quick-Access-Button-Aufruf)
 *       + Fallback: wenn add-space-btn nicht greifbar, eigenen Trigger nutzen
 * v1.1: Bugfix re-render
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
        '.astp-card{border:1px solid var(--border,#e2e8f0);border-radius:10px;padding:12px;cursor:pointer;transition:all .15s;background:#fff;text-align:left;display:flex;flex-direction:column;gap:6px;min-height:120px;color:#1e293b;font-family:inherit}',
        '.astp-card:hover{border-color:#3b82f6;transform:translateY(-2px);box-shadow:0 4px 12px rgba(0,0,0,.08)}',
        '.astp-icon{font-size:28px;line-height:1}',
        '.astp-name{font-weight:700;font-size:13px}',
        '.astp-desc{font-size:11px;color:#64748b;line-height:1.4}',
        '.astp-empty{border:2px dashed #cbd5e1;background:transparent}',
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

function showGallery(emptyCallback){
    injectCSS();
    var overlay = document.createElement('div');
    overlay.className = 'modal-overlay';
    overlay.style.cssText = 'position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:1000;display:flex;align-items:center;justify-content:center;padding:16px;opacity:0;transition:opacity .2s';
    overlay.innerHTML = '<div class="modal" style="max-width:680px;max-height:90vh;overflow-y:auto;background:#fff;border-radius:14px;padding:0;color:#1e293b;width:100%">' +
        '<div style="display:flex;justify-content:space-between;align-items:center;padding:14px 18px;border-bottom:1px solid #e2e8f0"><h3 style="margin:0;font-size:17px">Vorlage waehlen</h3><button class="astp-close" style="background:none;border:none;font-size:22px;cursor:pointer;color:#64748b">&times;</button></div>' +
        '<div style="padding:14px 18px 18px">' +
            '<p style="margin:0 0 10px;font-size:13px;color:#64748b">Waehle eine fertige Vorlage oder starte mit einem leeren Space.</p>' +
            tplGalleryHtml() +
        '</div></div>';
    document.body.appendChild(overlay);
    setTimeout(function(){ overlay.style.opacity = '1'; }, 10);

    function close(){ overlay.style.opacity = '0'; setTimeout(function(){ overlay.remove(); }, 200); }
    overlay.querySelectorAll('.astp-close').forEach(function(b){ b.onclick = close; });
    overlay.addEventListener('click', function(e){ if(e.target === overlay) close(); });

    overlay.querySelectorAll('[data-tpl-key]').forEach(function(card){
        card.onclick = function(){
            var key = card.dataset.tplKey;
            close();
            if(key === '__empty'){
                if(typeof emptyCallback === 'function') emptyCallback();
                else triggerEmptyModal();
                return;
            }
            applyTemplate(key);
        };
    });
}

function triggerEmptyModal(){
    var btn = document.getElementById('add-space-btn');
    if(btn && btn.dataset.astpOriginal){
        // Original-Handler ausfuehren
        var origCode = btn.dataset.astpOriginal;
        try{ new Function(origCode).call(btn); }catch(e){}
    } else {
        // Hilfsmeldung wenn auf falscher Seite
        if(typeof Toast !== 'undefined') Toast.info('Bitte zur Spaces-Verwaltung wechseln');
        if(typeof Router !== 'undefined') Router.navigate('/admin/spaces');
    }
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

/** Public API */
window.openSpaceTemplateGallery = function(){ showGallery(); };

/** Den +Neuer-Space-Button auf /admin/spaces intercepten */
function patchAddBtn(){
    var btn = document.getElementById('add-space-btn');
    if(!btn || btn.dataset.astpPatched) return;
    btn.dataset.astpPatched = '1';
    var origHandler = btn.onclick;
    // Original speichern fuer "Leerer Space"
    btn.onclick = function(e){
        if(e) e.preventDefault();
        showGallery(function(){
            // Leerer Space → Original-Handler triggern
            if(typeof origHandler === 'function'){
                btn.dataset.astpPatched = '0';
                btn.onclick = origHandler;
                btn.click();
                btn.dataset.astpPatched = '1';
                btn.onclick = arguments.callee;
            }
        });
    };
}

setInterval(function(){
    if(location.pathname !== '/admin/spaces') return;
    patchAddBtn();
}, 500);

})();
