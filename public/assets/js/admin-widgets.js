/**
 * admin-widgets.js v1.0
 * Admin-Seite /admin/widgets — Verwaltung der Community-Widgets (rechte Sidebar im Feed).
 * Liste der aktiven Widgets, Add via Katalog, Toggle, Sortierung, Loeschen.
 */
(function(){
'use strict';

var _widgets = [];
var _catalog = [];

window.PageAdminWidgets = async function(_, el){
    if(typeof Layout !== 'undefined' && Layout.setTitle) Layout.setTitle('Community-Widgets');
    el.innerHTML = '<div class="flex justify-between items-center mb-4" style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;flex-wrap:wrap;gap:8px">' +
        '<div><h1 class="page-title" style="margin:0">Community-Widgets</h1><p class="text-sm text-muted" style="margin:4px 0 0">Erscheinen rechts neben dem Feed</p></div>' +
        '<button class="btn btn-primary" id="aw-add-btn">+ Widget hinzufuegen</button>' +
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
            '<p class="text-sm text-muted">Fuege ein Widget hinzu, das rechts neben deinem Feed angezeigt wird.</p>' +
            '<button class="btn btn-primary" style="margin-top:12px" onclick="document.getElementById(\'aw-add-btn\').click()">+ Erstes Widget hinzufuegen</button>' +
            '</div>';
        return;
    }
    el.innerHTML = _widgets.map(function(w, i){
        var meta = w.meta || {};
        return '<div class="card aw-card" data-id="'+w.id+'" data-pos="'+(w.position||0)+'" style="display:flex;align-items:center;gap:14px;padding:12px 14px;margin-bottom:8px;border-left:4px solid '+(w.is_active?'#10B981':'#94a3b8')+'">' +
            '<div style="font-size:26px;flex-shrink:0;width:42px;text-align:center">'+(meta.icon||'?')+'</div>' +
            '<div style="flex:1;min-width:140px">' +
                '<div style="font-weight:700;font-size:14px">'+esc(meta.label||w.widget_type)+'</div>' +
                '<div class="text-sm text-muted" style="margin-top:2px">'+esc(meta.desc||'')+'</div>' +
                '<div style="display:flex;gap:6px;margin-top:6px;flex-wrap:wrap">' +
                    '<span class="badge '+(w.is_active?'badge-success':'badge-neutral')+'" style="font-size:10px;padding:2px 7px;border-radius:6px;background:'+(w.is_active?'#10B98122':'#94a3b822')+';color:'+(w.is_active?'#10B981':'#64748b')+'">'+(w.is_active?'Aktiv':'Inaktiv')+'</span>' +
                    '<span class="text-sm text-muted">Position '+(w.position||0)+'</span>' +
                '</div>' +
            '</div>' +
            '<div style="display:flex;gap:4px;flex-shrink:0;flex-wrap:wrap">' +
                '<button class="btn btn-ghost btn-sm aw-up"      data-id="'+w.id+'" title="Hoch"     '+(i===0?'disabled':'')+'>\u2191</button>' +
                '<button class="btn btn-ghost btn-sm aw-down"    data-id="'+w.id+'" title="Runter"   '+(i===_widgets.length-1?'disabled':'')+'>\u2193</button>' +
                '<button class="btn btn-ghost btn-sm aw-toggle"  data-id="'+w.id+'" title="An/Aus">'+(w.is_active?'\u23F8':'\u25B6')+'</button>' +
                '<button class="btn btn-ghost btn-sm aw-del"     data-id="'+w.id+'" title="Loeschen" style="color:var(--danger,#ef4444)">\u2715</button>' +
            '</div>' +
            '</div>';
    }).join('');

    el.querySelectorAll('.aw-toggle').forEach(function(b){
        b.onclick = async function(){
            var w = _widgets.find(function(x){ return x.id == b.dataset.id; });
            if(!w) return;
            await API.patch('/admin/community/widgets/'+w.id, {is_active: w.is_active ? 0 : 1});
            if(typeof Toast !== 'undefined') Toast.success('Status geaendert');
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
        '<div class="modal-header"><h3>Widget hinzufuegen</h3><button class="btn btn-ghost btn-sm modal-close">\u2715</button></div>' +
        '<div class="modal-body">' + items + '</div></div>';
    document.body.appendChild(overlay);
    setTimeout(function(){ overlay.classList.add('visible'); }, 10);
    function close(){ overlay.classList.remove('visible'); setTimeout(function(){ overlay.remove(); }, 250); }
    overlay.querySelectorAll('.modal-close').forEach(function(b){ b.onclick = close; });
    overlay.addEventListener('click', function(e){ if(e.target === overlay) close(); });
    overlay.querySelectorAll('.aw-cat').forEach(function(c){
        if(c.dataset.disabled) return;
        c.onclick = async function(){
            close();
            await API.post('/admin/community/widgets', {widget_type: c.dataset.type});
            if(typeof Toast !== 'undefined') Toast.success('Widget hinzugefuegt');
            loadAll();
        };
    });
}

function esc(s){ return !s ? '' : String(s).replace(/[&<>"']/g, function(c){ return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); }

if(typeof Router !== 'undefined') Router.add('/admin/widgets', window.PageAdminWidgets, {auth:true, admin:true});

/** Sidebar-Pin: Widgets-Eintrag registrieren, damit er nach dem ersten Besuch gepinnt wird */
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
