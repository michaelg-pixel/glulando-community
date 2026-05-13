/**
 * admin-spaces-templates-patch.js v2.1
 * v2.1: + space_type Mapping (Templates senden korrekten space_type ans Backend)
 *       + Kurse/Webinare auf 'free' umgestellt (Bezahlung pro Kurs, nicht pro Space)
 *       → Kein "Premium"-Badge mehr, kein DS24-Pflichtfeld beim Erstellen
 * v2.0: Neue Vorlagen-Galerie mit Lucide-SVG-Icons
 * v1.2: window.openSpaceTemplateGallery() + Fallback
 */
(function(){
'use strict';

// space_type: muss zu Backend ENUM passen: feed|announcement|event|qa|poll|gallery|marketplace|resources|course
var TEMPLATES = [
    // Diskussion & Community
    {key:'feed',     name:'Allgemeiner Feed',  icon:'chat',     color:'#6366F1', desc:'Hauptkanal fuer alle Posts und Diskussionen.', access:'free', space_type:'feed'},
    {key:'intro',    name:'Vorstellungsrunde', icon:'users',    color:'#10B981', desc:'Neue Member stellen sich vor.', access:'free', space_type:'feed'},
    {key:'qa',       name:'Fragen & Hilfe',    icon:'comment',  color:'#3B82F6', desc:'Q&A — Stelle deine Fragen, hilf anderen.', access:'free', space_type:'qa'},
    {key:'ideas',    name:'Ideen & Brainstorm',icon:'zap',      color:'#EC4899', desc:'Brainstorming, Inspiration, neue Konzepte.', access:'free', space_type:'feed'},
    // Coach-Content
    {key:'announce', name:'Ankuendigungen',    icon:'zap',      color:'#F59E0B', desc:'Wichtige Updates vom Coach. Read-only fuer Member.', access:'free', space_type:'announcement'},
    {key:'events',   name:'Events & Termine',  icon:'calendar', color:'#0EA5E9', desc:'Live-Sessions, Webinare, Treffen.', access:'free', space_type:'event'},
    {key:'aicoach',  name:'KI-Coach Tipps',    icon:'robot',    color:'#8B5CF6', desc:'Taegliche KI-Impulse und Empfehlungen.', access:'free', space_type:'feed'},
    // Erfolg & Engagement
    {key:'wins',     name:'Wins & Erfolge',    icon:'target',   color:'#EAB308', desc:'Teile deine Erfolge mit der Community.', access:'free', space_type:'feed'},
    // Ressourcen
    {key:'resources',name:'Ressourcen',        icon:'file',     color:'#06B6D4', desc:'Links, PDFs, Tools, Empfehlungen.', access:'free', space_type:'resources'},
    {key:'tools',    name:'Templates & Tools', icon:'list',     color:'#64748B', desc:'Vorlagen, Checklisten, Skripte.', access:'free', space_type:'resources'},
    // Lern-Bereiche (Container gratis, Inhalte können bepreist sein)
    {key:'courses',  name:'Kurse',             icon:'book',     color:'#7C3AED', desc:'Strukturiertes Lernen mit Modulen. Einzelne Kurse koennen kostenpflichtig sein.', access:'free', space_type:'course'},
    {key:'webinars', name:'Webinare & Live',   icon:'video',    color:'#DC2626', desc:'Live-Sessions und Aufzeichnungen.', access:'free', space_type:'event'},
    // Premium-Bereich (eigentlicher Paid-Space)
    {key:'vip',      name:'VIP / Premium',     icon:'shield',   color:'#D97706', desc:'Exklusiver Bereich fuer Premium-Member.', access:'paid', premium:true, space_type:'feed'},
    // Empfehlungen
    {key:'affiliate',name:'Empfehlungen',      icon:'dollar',   color:'#16A34A', desc:'Affiliate-Tipps & Produkt-Empfehlungen.', access:'free', space_type:'feed'},
];

function injectCSS(){
    if(document.getElementById('astp-css')) return;
    var s = document.createElement('style'); s.id = 'astp-css';
    s.textContent = [
        '.astp-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(160px,1fr));gap:10px;margin-top:8px}',
        '.astp-card{position:relative;border:1.5px solid var(--border,#e2e8f0);border-radius:12px;padding:14px 12px;cursor:pointer;transition:all .15s;background:#fff;text-align:left;display:flex;flex-direction:column;gap:8px;min-height:130px;color:#1e293b;font-family:inherit}',
        '.astp-card:hover{border-color:#3b82f6;transform:translateY(-2px);box-shadow:0 6px 16px rgba(0,0,0,.08)}',
        '.astp-card.astp-premium{border-color:#F59E0B40;background:linear-gradient(135deg,#FFFBEB,#FFF)}',
        '.astp-card.astp-premium:hover{border-color:#F59E0B}',
        '.astp-icon{width:36px;height:36px;border-radius:10px;display:flex;align-items:center;justify-content:center;background:rgba(0,0,0,.04)}',
        '.astp-icon svg{width:20px;height:20px}',
        '.astp-name{font-weight:700;font-size:13px;line-height:1.3}',
        '.astp-desc{font-size:11px;color:#64748b;line-height:1.45;flex:1}',
        '.astp-pbadge{position:absolute;top:8px;right:8px;background:linear-gradient(135deg,#F59E0B,#D97706);color:#fff;font-size:9px;font-weight:700;padding:2px 7px;border-radius:8px;letter-spacing:.3px}',
        '.astp-empty{border:2px dashed #cbd5e1;background:transparent}',
        '.astp-empty .astp-icon{background:transparent}',
        '@media(max-width:520px){.astp-grid{grid-template-columns:repeat(2,1fr)}.astp-card{min-height:120px;padding:12px 10px}}',
    ].join('\n');
    document.head.appendChild(s);
}

function tplCardHtml(t){
    var iconSvg = (typeof Icons !== 'undefined' && Icons[t.icon]) ? Icons[t.icon] : '';
    var pbadge = t.premium ? '<span class="astp-pbadge">Premium</span>' : '';
    return '<button class="astp-card'+(t.premium?' astp-premium':'')+'" data-tpl-key="'+t.key+'" type="button">' +
           pbadge +
           '<span class="astp-icon" style="color:'+t.color+';background:'+t.color+'14">'+iconSvg+'</span>' +
           '<span class="astp-name">'+t.name+'</span>' +
           '<span class="astp-desc">'+t.desc+'</span>' +
           '</button>';
}

function tplGalleryHtml(){
    var cards = TEMPLATES.map(tplCardHtml).join('');
    cards += '<button class="astp-card astp-empty" data-tpl-key="__empty" type="button">' +
             '<span class="astp-icon" style="color:#94a3b8">' + (typeof Icons!=='undefined'&&Icons.plus?Icons.plus:'+') + '</span>' +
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
    overlay.innerHTML = '<div class="modal" style="max-width:760px;max-height:90vh;overflow-y:auto;background:#fff;border-radius:14px;padding:0;color:#1e293b;width:100%">' +
        '<div style="display:flex;justify-content:space-between;align-items:center;padding:16px 20px;border-bottom:1px solid #e2e8f0;position:sticky;top:0;background:#fff;z-index:1"><h3 style="margin:0;font-size:17px">Vorlage w\u00E4hlen</h3><button class="astp-close" style="background:none;border:none;font-size:22px;cursor:pointer;color:#64748b;line-height:1">&times;</button></div>' +
        '<div style="padding:14px 20px 20px">' +
            '<p style="margin:0 0 12px;font-size:13px;color:#64748b">W\u00E4hle eine fertige Vorlage. Kannst du sp\u00E4ter jederzeit anpassen. <strong>Premium</strong>-Vorlagen sind f\u00FCr kostenpflichtige Spaces vorkonfiguriert.</p>' +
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
    if(typeof Router !== 'undefined' && location.pathname !== '/admin/spaces'){
        Router.navigate('/admin/spaces');
        setTimeout(function(){ var b=document.getElementById('add-space-btn'); if(b) b.click(); }, 500);
        return;
    }
    if(typeof Toast !== 'undefined') Toast.info('Klicke "Neuer Space"');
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
        access_type: tpl.access || 'free',
        space_type: tpl.space_type || 'feed',
        price_eur: 0,
        sort_order: sortOrder,
    };
    if(typeof Toast !== 'undefined') Toast.info('Erstelle Space...');
    try{
        var res = await API.post('/admin/spaces', body);
        if(res){
            var msg = 'Space "'+tpl.name+'" erstellt';
            if(tpl.premium) msg += ' \u2014 jetzt DS24-Produkt-ID hinterlegen';
            if(typeof Toast !== 'undefined') Toast.success(msg);
            await rerenderPage();
            if(typeof window.refreshSpacesSidebarIcons === 'function') window.refreshSpacesSidebarIcons();
            // Nur echte Premium-Templates (paid) → direkt Edit-Modal fuer DS24-ID
            if(tpl.premium && res && res.id){
                setTimeout(function(){
                    var btn = document.querySelector('.edit-space[data-id="'+res.id+'"]');
                    if(btn) btn.click();
                }, 400);
            }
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

/** + Neuer-Space-Button intercepten */
function patchAddBtn(){
    var btn = document.getElementById('add-space-btn');
    if(!btn || btn.dataset.astpPatched) return;
    btn.dataset.astpPatched = '1';
    var origHandler = btn.onclick;
    btn.onclick = function(e){
        if(e) e.preventDefault();
        showGallery(function(){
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
