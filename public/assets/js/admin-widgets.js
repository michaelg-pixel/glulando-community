/**
 * admin-widgets.js v1.2
 * v1.2: + video-Widget editierbar (URL + optionaler Titel). Unterstuetzt
 *       YouTube, Vimeo, Bunny.net, Wistia. Hinweis bei ungueltigem Link.
 * v1.1: Umlaute korrigiert + Edit-Modal pro Widget-Typ
 *       - about_admin: Name, Bio, Avatar-URL, Instagram, YouTube, Website
 *       - leaderboard / online_now: Limit (Anzahl)
 *       - recommendation: Optional fixes Produkt (product_id)
 * v1.0: Liste, Add, Toggle, Sortierung, Loeschen
 */
(function(){
'use strict';

var _widgets = [];
var _catalog = [];

window.PageAdminWidgets = async function(_, el){
    if(typeof Layout !== 'undefined' && Layout.setTitle) Layout.setTitle('Community-Widgets');
    el.innerHTML = '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;flex-wrap:wrap;gap:8px">' +
        '<div><h1 class="page-title" style="margin:0">Community-Widgets</h1><p class="text-sm text-muted" style="margin:4px 0 0">Erscheinen rechts neben dem Feed</p></div>' +
        '<button class="btn btn-primary" id="aw-add-btn">+ Widget hinzuf\u00FCgen</button>' +
        '</div>' +
        '<div id="aw-list"><div class="skeleton" style="height:160px"></div></div>';

    document.getElementById('aw-add-btn').onclick = openCatalog;
    await loadAll();
};

async function loadAll(){
    try{
        var [w, c] = await Promise.all([
            API.get('/admin/community/widgets'),
            API.get('/admin/community/widgets/catalog'),
        ]);
        _widgets = (w && w.widgets) ? w.widgets : [];
        _catalog = (c && c.catalog) ? c.catalog : [];
    }catch(e){
        _widgets = []; _catalog = [];
    }
    renderList();
}

function renderList(){
    var el = document.getElementById('aw-list');
    if(!el) return;
    if(!_widgets.length){
        el.innerHTML = '<div class="empty-state" style="text-align:center;padding:48px 16px;border:2px dashed var(--border);border-radius:12px">' +
            '<div style="font-size:40px;margin-bottom:12px">\uD83C\uDFAF</div>' +
            '<h3 style="margin:0 0 6px">Noch keine Widgets aktiv</h3>' +
            '<p class="text-sm text-muted">F\u00FCge ein Widget hinzu, das rechts neben deinem Feed angezeigt wird.</p>' +
            '<button class="btn btn-primary" style="margin-top:12px" onclick="document.getElementById(\'aw-add-btn\').click()">+ Erstes Widget hinzuf\u00FCgen</button>' +
            '</div>';
        return;
    }
    el.innerHTML = _widgets.map(function(w, i){
        var meta = w.meta || {};
        var editable = isEditable(w.widget_type);
        return '<div class="card aw-card" data-id="'+w.id+'" data-pos="'+(w.position||0)+'" style="display:flex;align-items:center;gap:14px;padding:12px 14px;margin-bottom:8px;border-left:4px solid '+(w.is_active?'#10B981':'#94a3b8')+'">' +
            '<div style="font-size:26px;flex-shrink:0;width:42px;text-align:center">'+(meta.icon||'?')+'</div>' +
            '<div style="flex:1;min-width:140px">' +
                '<div style="font-weight:700;font-size:14px">'+esc(meta.label||w.widget_type)+'</div>' +
                '<div class="text-sm text-muted" style="margin-top:2px">'+esc(meta.desc||'')+'</div>' +
                '<div style="display:flex;gap:6px;margin-top:6px;flex-wrap:wrap">' +
                    '<span class="badge" style="font-size:10px;padding:2px 7px;border-radius:6px;background:'+(w.is_active?'#10B98122':'#94a3b822')+';color:'+(w.is_active?'#10B981':'#64748b')+'">'+(w.is_active?'Aktiv':'Inaktiv')+'</span>' +
                    '<span class="text-sm text-muted">Position '+(w.position||0)+'</span>' +
                '</div>' +
            '</div>' +
            '<div style="display:flex;gap:4px;flex-shrink:0;flex-wrap:wrap">' +
                (editable ? '<button class="btn btn-ghost btn-sm aw-edit" data-id="'+w.id+'" title="Bearbeiten">\u270E</button>' : '') +
                '<button class="btn btn-ghost btn-sm aw-up"      data-id="'+w.id+'" title="Hoch"     '+(i===0?'disabled':'')+'>\u2191</button>' +
                '<button class="btn btn-ghost btn-sm aw-down"    data-id="'+w.id+'" title="Runter"   '+(i===_widgets.length-1?'disabled':'')+'>\u2193</button>' +
                '<button class="btn btn-ghost btn-sm aw-toggle"  data-id="'+w.id+'" title="An/Aus">'+(w.is_active?'\u23F8':'\u25B6')+'</button>' +
                '<button class="btn btn-ghost btn-sm aw-del"     data-id="'+w.id+'" title="L\u00F6schen" style="color:var(--danger,#ef4444)">\u2715</button>' +
            '</div>' +
            '</div>';
    }).join('');

    el.querySelectorAll('.aw-edit').forEach(function(b){
        b.onclick = function(){ var w = _widgets.find(function(x){ return x.id == b.dataset.id; }); if(w) openEditor(w); };
    });
    el.querySelectorAll('.aw-toggle').forEach(function(b){
        b.onclick = async function(){
            var w = _widgets.find(function(x){ return x.id == b.dataset.id; });
            if(!w) return;
            await API.patch('/admin/community/widgets/'+w.id, {is_active: w.is_active ? 0 : 1});
            if(typeof Toast !== 'undefined') Toast.success('Status ge\u00E4ndert');
            loadAll();
        };
    });
    el.querySelectorAll('.aw-del').forEach(function(b){
        b.onclick = async function(){
            if(!confirm('Widget wirklich entfernen?')) return;
            await API.del('/admin/community/widgets/'+b.dataset.id);
            if(typeof Toast !== 'undefined') Toast.success('Widget entfernt');
            loadAll();
        };
    });
    el.querySelectorAll('.aw-up').forEach(function(b){
        if(b.disabled) return;
        b.onclick = function(){ swapPosition(b.dataset.id, -1); };
    });
    el.querySelectorAll('.aw-down').forEach(function(b){
        if(b.disabled) return;
        b.onclick = function(){ swapPosition(b.dataset.id, +1); };
    });
}

async function swapPosition(id, dir){
    var idx = _widgets.findIndex(function(w){ return w.id == id; });
    if(idx < 0) return;
    var swapIdx = idx + dir;
    if(swapIdx < 0 || swapIdx >= _widgets.length) return;
    var a = _widgets[idx], b = _widgets[swapIdx];
    var posA = parseInt(a.position)||0, posB = parseInt(b.position)||0;
    if(posA === posB){ posA = idx + 1; posB = swapIdx + 1; }
    await Promise.all([
        API.patch('/admin/community/widgets/'+a.id, {position: posB}),
        API.patch('/admin/community/widgets/'+b.id, {position: posA}),
    ]);
    loadAll();
}

function isEditable(type){
    return ['about_admin','leaderboard','online_now','recommendation','video'].indexOf(type) >= 0;
}

/* ── Edit-Modal pro Widget-Typ ──────────────────────────────── */
function openEditor(w){
    var cfg = (w.config && typeof w.config === 'object' && !Array.isArray(w.config)) ? w.config : {};
    if(Object.keys(cfg).length === 0 && w.config && typeof w.config === 'string'){
        try { cfg = JSON.parse(w.config) || {}; } catch(e){ cfg = {}; }
    }
    var meta = w.meta || {};
    var body = '';
    if(w.widget_type === 'about_admin'){
        body = field('Name', 'name', cfg.name || '', 'Standard: Admin-Name aus deinem Profil') +
               textarea('Bio / Kurzbeschreibung', 'bio', cfg.bio || '', 'z.B. "11 Jahre Online-Marketing"') +
               field('Avatar-URL (Foto)', 'avatar', cfg.avatar || '', 'Leer = Profil-Avatar nutzen') +
               field('Instagram-URL', 'instagram', cfg.instagram || '', 'https://instagram.com/...') +
               field('YouTube-URL', 'youtube', cfg.youtube || '', 'https://youtube.com/@...') +
               field('Website', 'website', cfg.website || '', 'https://...');
    } else if(w.widget_type === 'leaderboard' || w.widget_type === 'online_now'){
        body = numberField('Anzahl Eintr\u00E4ge', 'limit', cfg.limit || (w.widget_type==='online_now'?8:5), 3, 20);
    } else if(w.widget_type === 'recommendation'){
        body = numberField('Produkt-ID (optional, leer = zuf\u00E4llig rotieren)', 'product_id', cfg.product_id || '', 0, 999999) +
               '<p class="text-sm text-muted" style="margin:6px 0 0">Standard: zeigt zuf\u00E4llig wechselnd Affiliate-Produkte aus deinem Pool.</p>';
    } else if(w.widget_type === 'video'){
        body = field('Video-Link', 'url', cfg.url || '', 'YouTube, Vimeo, Bunny.net oder Wistia') +
               field('Titel (optional)', 'title', cfg.title || '', 'z.B. "Willkommens-Video"') +
               '<p class="text-sm text-muted" style="margin:6px 0 0;font-size:11px">Einfach den normalen Link der Videoseite einf\u00FCgen \u2013 z.B. https://youtu.be/... oder https://vimeo.com/... Bei ung\u00FCltigem Link wird das Widget nicht angezeigt.</p>';
    }

    var overlay = document.createElement('div');
    overlay.className = 'modal-overlay';
    overlay.innerHTML = '<div class="modal" style="max-width:520px;max-height:92vh;overflow-y:auto">' +
        '<div class="modal-header" style="display:flex;align-items:center;gap:10px;padding:14px 16px;border-bottom:1px solid var(--border)">' +
            '<span style="font-size:22px">'+(meta.icon||'')+'</span>' +
            '<h3 style="margin:0;font-size:16px;flex:1">'+esc(meta.label||w.widget_type)+' bearbeiten</h3>' +
            '<button class="btn btn-ghost btn-sm modal-close">\u2715</button>' +
        '</div>' +
        '<div class="modal-body" style="padding:16px">'+body+'</div>' +
        '<div class="modal-footer" style="display:flex;justify-content:flex-end;gap:8px;padding:12px 16px;border-top:1px solid var(--border)">' +
            '<button class="btn btn-ghost modal-close">Abbrechen</button>' +
            '<button class="btn btn-primary" id="aw-save-btn">Speichern</button>' +
        '</div></div>';
    document.body.appendChild(overlay);
    setTimeout(function(){ overlay.classList.add('visible'); }, 10);
    function close(){ overlay.classList.remove('visible'); setTimeout(function(){ overlay.remove(); }, 250); }
    overlay.querySelectorAll('.modal-close').forEach(function(b){ b.onclick = close; });
    overlay.addEventListener('click', function(e){ if(e.target === overlay) close(); });

    overlay.querySelector('#aw-save-btn').onclick = async function(){
        var newCfg = {};
        overlay.querySelectorAll('[data-aw-key]').forEach(function(inp){
            var k = inp.dataset.awKey;
            var v = (inp.value || '').trim();
            if(inp.type === 'number'){
                if(v !== '') newCfg[k] = parseInt(v, 10) || 0;
            } else if(v !== ''){
                newCfg[k] = v;
            }
        });
        try{
            await API.patch('/admin/community/widgets/'+w.id, {config: Object.keys(newCfg).length ? newCfg : null});
            if(typeof Toast !== 'undefined') Toast.success('Widget aktualisiert');
            close();
            loadAll();
        }catch(err){
            if(typeof Toast !== 'undefined') Toast.error('Fehler beim Speichern');
        }
    };
}

function field(label, key, val, hint){
    return '<div class="form-row" style="margin-bottom:12px">' +
        '<label style="display:block;font-weight:600;font-size:13px;margin-bottom:4px">'+esc(label)+'</label>' +
        '<input type="text" class="form-input" data-aw-key="'+key+'" value="'+esc(val)+'" placeholder="'+esc(hint||'')+'" style="width:100%">' +
        (hint?'<div class="text-sm text-muted" style="margin-top:3px;font-size:11px">'+esc(hint)+'</div>':'') +
        '</div>';
}
function textarea(label, key, val, hint){
    return '<div class="form-row" style="margin-bottom:12px">' +
        '<label style="display:block;font-weight:600;font-size:13px;margin-bottom:4px">'+esc(label)+'</label>' +
        '<textarea class="form-textarea" data-aw-key="'+key+'" placeholder="'+esc(hint||'')+'" rows="3" style="width:100%;resize:vertical">'+esc(val)+'</textarea>' +
        '</div>';
}
function numberField(label, key, val, min, max){
    return '<div class="form-row" style="margin-bottom:12px">' +
        '<label style="display:block;font-weight:600;font-size:13px;margin-bottom:4px">'+esc(label)+'</label>' +
        '<input type="number" class="form-input" data-aw-key="'+key+'" value="'+esc(val)+'" min="'+min+'" max="'+max+'" style="width:120px">' +
        '</div>';
}

/* ── Katalog-Modal (Add) ────────────────────────────────────── */
async function openCatalog(){
    if(!_catalog.length){
        try{
            var c = await API.get('/admin/community/widgets/catalog');
            _catalog = (c && c.catalog) ? c.catalog : [];
        }catch(e){}
    }
    var existing = _widgets.map(function(w){ return w.widget_type; });
    var overlay = document.createElement('div');
    overlay.className = 'modal-overlay';
    var items = _catalog.map(function(c){
        var disabled = existing.indexOf(c.type) >= 0;
        return '<div class="aw-cat" data-type="'+c.type+'" '+(disabled?'data-disabled="1"':'')+' style="display:flex;gap:12px;padding:12px;border:1px solid var(--border);border-radius:10px;margin-bottom:8px;cursor:'+(disabled?'not-allowed':'pointer')+';align-items:center;'+(disabled?'opacity:.4':'')+'">' +
            '<div style="font-size:24px;flex-shrink:0">'+c.icon+'</div>' +
            '<div style="flex:1"><div style="font-weight:600;font-size:13px">'+esc(c.label)+(disabled?' \u2713 aktiv':'')+'</div><div style="font-size:11px;opacity:.7">'+esc(c.desc)+'</div></div>' +
            '</div>';
    }).join('');
    overlay.innerHTML = '<div class="modal" style="max-width:480px;max-height:90vh;overflow-y:auto">' +
        '<div class="modal-header" style="display:flex;align-items:center;gap:10px;padding:14px 16px;border-bottom:1px solid var(--border)">' +
            '<h3 style="margin:0;font-size:16px;flex:1">Widget hinzuf\u00FCgen</h3>' +
            '<button class="btn btn-ghost btn-sm modal-close">\u2715</button>' +
        '</div>' +
        '<div class="modal-body" style="padding:14px">' + items + '</div></div>';
    document.body.appendChild(overlay);
    setTimeout(function(){ overlay.classList.add('visible'); }, 10);
    function close(){ overlay.classList.remove('visible'); setTimeout(function(){ overlay.remove(); }, 250); }
    overlay.querySelectorAll('.modal-close').forEach(function(b){ b.onclick = close; });
    overlay.addEventListener('click', function(e){ if(e.target === overlay) close(); });
    overlay.querySelectorAll('.aw-cat').forEach(function(c){
        if(c.dataset.disabled) return;
        c.onclick = async function(){
            close();
            var created = null;
            try { created = await API.post('/admin/community/widgets', {widget_type: c.dataset.type}); }
            catch(e){}
            if(typeof Toast !== 'undefined') Toast.success('Widget hinzugef\u00FCgt');
            await loadAll();
            // Video direkt zum Editor: ohne Link ist es leer/unsichtbar.
            if(c.dataset.type === 'video'){
                var fresh = _widgets.find(function(x){ return x.widget_type === 'video'; });
                if(fresh) setTimeout(function(){ openEditor(fresh); }, 200);
            }
        };
    });
}

function esc(s){ return (s===null||s===undefined) ? '' : String(s).replace(/[&<>"']/g, function(c){ return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); }

if(typeof Router !== 'undefined') Router.add('/admin/widgets', window.PageAdminWidgets, {auth:true, admin:true});

(function registerSidebarPin(){
    var iv = setInterval(function(){
        if(typeof SidebarAutoPin !== 'undefined' && SidebarAutoPin.PIN_MAP){
            SidebarAutoPin.PIN_MAP['/admin/widgets'] = {icon:'\u2699',label:'Widgets',color:'#06B6D4'};
            clearInterval(iv);
        }
    }, 200);
    setTimeout(function(){ clearInterval(iv); }, 8000);
})();
})();
