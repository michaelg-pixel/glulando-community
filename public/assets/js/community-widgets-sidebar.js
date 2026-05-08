/**
 * community-widgets-sidebar.js v2.0
 * v2.0: + /dashboard-Support (Toggle-Drawer von rechts)
 *       + Auf /spaces/{id} und /community ebenfalls aktiv
 *       + Webapp-Wechsel via gl_last_community automatisch
 * v1.1: Toggle bottom statt top
 * v1.0: Rechte Sidebar mit Widgets
 */
(function(){
'use strict';

var WRAP_ID = 'cw-wrap';
var _widgets = [];
var _catalog = [];
var _lastWebappId = null;
var _ROUTES_DESKTOP_PIN = ['/feed']; // Hier wird die Sidebar fest eingeblendet (Desktop)
var _ROUTES_DRAWER = ['/feed','/dashboard','/community']; // Hier ist mind. der Drawer-Button da
var _ROUTES_DRAWER_PREFIX = ['/spaces/']; // Prefix-Match (z.B. /spaces/123)

function isAdmin(){ return typeof State!=='undefined' && State.user && (State.user.role==='admin'||State.user.role==='superadmin'); }
function esc(s){ return !s?'':String(s).replace(/[&<>"']/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];}); }

function isDrawerRoute(p){
    if(_ROUTES_DRAWER.indexOf(p) >= 0) return true;
    return _ROUTES_DRAWER_PREFIX.some(function(pref){ return p.indexOf(pref) === 0; });
}
function isPinRoute(p){ return _ROUTES_DESKTOP_PIN.indexOf(p) >= 0; }

function getCurrentWebappId(){
    try{ return localStorage.getItem('gl_last_community') || null; }catch(e){ return null; }
}

function injectCSS(){
    if(document.getElementById('cw-css')) return;
    var s = document.createElement('style'); s.id = 'cw-css';
    s.textContent = [
        '#cw-wrap{position:fixed;top:60px;right:16px;width:300px;max-height:calc(100vh - 100px);overflow-y:auto;z-index:25;display:none;padding-bottom:90px}',
        '@media(min-width:1280px){#cw-wrap.cw-on{display:block}}',
        '#cw-toggle{position:fixed;bottom:90px;right:24px;z-index:31;width:46px;height:46px;border-radius:50%;background:#fff;border:1px solid #e2e8f0;color:#1e293b;cursor:pointer;font-size:18px;display:none;align-items:center;justify-content:center;box-shadow:0 4px 12px rgba(0,0,0,.15)}',
        '#cw-toggle.cw-on{display:flex}',
        '@media(min-width:1280px){body[data-cw-pinned="1"] #cw-toggle{display:none}}',
        '#cw-drawer{position:fixed;top:0;right:-360px;width:340px;max-width:90vw;height:100vh;background:#fff;color:#1e293b;z-index:50;transition:right .25s ease;overflow-y:auto;box-shadow:-4px 0 16px rgba(0,0,0,.2);padding-bottom:80px}',
        '#cw-drawer.cw-d-open{right:0}',
        '#cw-backdrop{position:fixed;inset:0;background:rgba(0,0,0,.4);z-index:45;display:none}',
        '#cw-backdrop.cw-d-open{display:block}',
        '.cw-card{background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:14px;margin-bottom:12px;position:relative}',
        '.cw-h{display:flex;align-items:center;gap:8px;margin-bottom:10px;font-size:13px;font-weight:700;color:#475569}',
        '.cw-h-icon{font-size:16px}',
        '.cw-rm{position:absolute;top:8px;right:8px;background:none;border:none;color:#94a3b8;cursor:pointer;font-size:14px;padding:2px 6px;border-radius:4px}',
        '.cw-rm:hover{background:#fef2f2;color:#ef4444}',
        '.cw-add-btn{display:flex;align-items:center;justify-content:center;gap:6px;width:100%;padding:10px;background:transparent;border:2px dashed #cbd5e1;border-radius:12px;color:#64748b;cursor:pointer;font-size:13px;font-weight:600;transition:all .15s}',
        '.cw-add-btn:hover{border-color:#3b82f6;color:#3b82f6}',
        '.cw-row{display:flex;align-items:center;gap:10px;padding:6px 0;font-size:13px}',
        '.cw-row .cw-av{width:28px;height:28px;border-radius:50%;background:#e2e8f0;display:flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;flex-shrink:0;overflow:hidden;color:#475569}',
        '.cw-row .cw-av img{width:100%;height:100%;object-fit:cover}',
        '.cw-row .cw-name{flex:1;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}',
        '.cw-row .cw-meta{font-size:11px;color:#94a3b8;flex-shrink:0}',
        '.cw-bar{height:6px;background:#e2e8f0;border-radius:3px;overflow:hidden;margin-top:6px}',
        '.cw-bar-fill{height:100%;background:linear-gradient(90deg,#3b82f6,#22d3ee);transition:width .3s}',
        '.cw-rec-img{width:100%;border-radius:8px;margin-bottom:8px;aspect-ratio:16/9;object-fit:cover;background:#e2e8f0}',
        '.cw-cta{display:block;width:100%;padding:8px;background:#3b82f6;color:#fff;border-radius:8px;text-align:center;text-decoration:none;font-size:12px;font-weight:600;margin-top:8px}',
        '.cw-online-dot{width:7px;height:7px;border-radius:50%;background:#22c55e;flex-shrink:0;display:inline-block;margin-right:4px}',
        '.cw-modal{position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:60;display:flex;align-items:center;justify-content:center;padding:16px}',
        '.cw-modal-inner{background:#fff;border-radius:14px;max-width:420px;width:100%;max-height:80vh;overflow-y:auto;padding:16px;color:#1e293b}',
        '.cw-cat-item{display:flex;gap:10px;padding:10px;border:1px solid #e2e8f0;border-radius:10px;margin-bottom:8px;cursor:pointer;align-items:center;transition:all .15s}',
        '.cw-cat-item:hover{border-color:#3b82f6;background:#eff6ff}',
        '.cw-cat-item.cw-disabled{opacity:.4;pointer-events:none}',
        '.cw-cat-icon{font-size:22px;flex-shrink:0}',
        '.cw-empty{text-align:center;padding:24px 12px;color:#94a3b8;font-size:13px}',
        '.cw-drawer-head{display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;padding:0 0 10px;border-bottom:1px solid #e2e8f0}',
        '.cw-drawer-close{background:none;border:none;color:#64748b;font-size:22px;cursor:pointer;padding:0 6px}',
    ].join('\n');
    document.head.appendChild(s);
}

async function loadWidgets(){
    try{
        var wid = getCurrentWebappId();
        var url = wid ? '/community/widgets?webapp_id=' + wid : '/community/widgets';
        var r = await API.get(url);
        _widgets = (r && r.widgets) ? r.widgets : [];
    }catch(e){ _widgets = []; }
}

async function loadCatalog(){
    if(_catalog.length) return _catalog;
    try{
        var r = await API.get('/community/widgets/catalog');
        _catalog = (r && r.catalog) ? r.catalog : [];
    }catch(e){ _catalog = []; }
    return _catalog;
}

function renderWidget(w){
    var d = w.data || {};
    var head = '<div class="cw-h"><span class="cw-h-icon">' + (w.icon||'') + '</span><span>' + esc(w.label) + '</span></div>';
    var rm = isAdmin() ? '<button class="cw-rm" data-rm-id="' + w.id + '" title="Entfernen">&times;</button>' : '';
    var body = '';
    switch(w.type){
        case 'about_admin':    body = renderAboutAdmin(d); break;
        case 'leaderboard':    body = renderLeaderboard(d); break;
        case 'my_points':      body = renderMyPoints(d); break;
        case 'online_now':     body = renderOnlineNow(d); break;
        case 'recommendation': body = renderRecommendation(d); break;
        case 'next_events':    body = renderNextEvents(d); break;
        default: body = '<div class="cw-empty">' + esc(w.type) + '</div>';
    }
    return '<div class="cw-card" data-widget-id="' + w.id + '">' + rm + head + body + '</div>';
}

function renderAboutAdmin(d){
    var ini = (d.name||'?').substring(0,1).toUpperCase();
    var av = d.avatar ? '<img src="'+esc(d.avatar)+'" alt="">' : ini;
    return '<div style="display:flex;gap:10px;align-items:center;margin-bottom:8px"><div class="cw-av" style="width:48px;height:48px;font-size:18px">'+av+'</div>' +
        '<div style="flex:1;min-width:0"><div style="font-weight:700;font-size:14px">'+esc(d.name)+'</div><div style="opacity:.6;font-size:11px">Coach</div></div></div>' +
        (d.bio ? '<div style="font-size:12px;line-height:1.5;color:#475569">'+esc(d.bio)+'</div>' : '');
}
function renderLeaderboard(d){
    var top = d.top || [];
    if(!top.length) return '<div class="cw-empty">Noch kein Ranking</div>';
    return top.map(function(m,i){
        var ini = (m.name||'?').substring(0,1).toUpperCase();
        var av = m.avatar ? '<img src="'+esc(m.avatar)+'" alt="">' : ini;
        return '<div class="cw-row"><span class="cw-meta" style="width:18px;text-align:center;font-weight:700;color:#64748b">'+(i+1)+'</span><span class="cw-av">'+av+'</span><span class="cw-name">'+esc(m.name)+'</span><span class="cw-meta">'+m.xp+' XP</span></div>';
    }).join('');
}
function renderMyPoints(d){
    var pct = Math.min(100, Math.round((d.xp_total / Math.max(d.next_level_xp,1)) * 100));
    return '<div style="font-size:24px;font-weight:800">'+d.xp_total+' <span style="font-size:12px;color:#94a3b8;font-weight:500">XP</span></div>' +
           '<div style="font-size:11px;color:#64748b;margin-top:2px">Level '+d.level+' &middot; '+esc(d.level_name)+'</div>' +
           '<div class="cw-bar"><div class="cw-bar-fill" style="width:'+pct+'%"></div></div>' +
           '<div style="font-size:10px;color:#94a3b8;margin-top:4px">'+d.xp_total+' / '+d.next_level_xp+' XP</div>' +
           (d.streak_days>0?'<div style="font-size:11px;margin-top:6px">&#128293; '+d.streak_days+' Tage Streak</div>':'');
}
function renderOnlineNow(d){
    var list = d.online || [];
    if(!list.length) return '<div class="cw-empty">Niemand online</div>';
    return '<div style="font-size:12px;color:#64748b;margin-bottom:6px"><span class="cw-online-dot"></span>'+d.total+' aktiv</div>' +
        list.slice(0,8).map(function(m){
            var ini = (m.name||'?').substring(0,1).toUpperCase();
            var av = m.avatar ? '<img src="'+esc(m.avatar)+'" alt="">' : ini;
            return '<div class="cw-row"><span class="cw-av">'+av+'</span><span class="cw-name">'+esc(m.name)+'</span></div>';
        }).join('');
}
function renderRecommendation(d){
    if(!d || !d.name) return '<div class="cw-empty">Keine Empfehlung</div>';
    var img = d.image ? '<img class="cw-rec-img" src="'+esc(d.image)+'" alt="">' : '';
    var price = d.price>0 ? Math.round(d.price)+' '+(d.currency||'EUR').toUpperCase() : '';
    var url = d.url ? '<a class="cw-cta" href="'+esc(d.url)+'" target="_blank" rel="noopener">Anschauen'+(price?' &middot; '+price:'')+'</a>' : '';
    return img + '<div style="font-weight:700;font-size:13px">'+esc(d.name)+'</div>' +
           (d.description?'<div style="font-size:11px;color:#64748b;margin-top:4px;line-height:1.4">'+esc(d.description.substring(0,90))+'</div>':'') +
           url;
}
function renderNextEvents(d){
    var ev = d.events || [];
    if(!ev.length) return '<div class="cw-empty">Keine Events geplant</div>';
    return ev.map(function(e){return '<div class="cw-row"><span class="cw-name">'+esc(e.title||'')+'</span><span class="cw-meta">'+esc(e.date||'')+'</span></div>';}).join('');
}

function renderPanel(){
    var inner = '';
    if(_widgets.length){
        inner = _widgets.map(renderWidget).join('');
    }
    if(isAdmin()){
        inner += '<button class="cw-add-btn" id="cw-add-btn">&#43; Widget hinzufuegen</button>';
    } else if(!_widgets.length){
        inner = '<div class="cw-empty">Hier erscheinen Widgets sobald der Coach welche aktiviert.</div>';
    }
    return inner;
}

function attachToPage(){
    var path = location.pathname;
    if(!isDrawerRoute(path)){
        removeAll();
        document.body.removeAttribute('data-cw-pinned');
        return;
    }

    // Pin-Sidebar nur auf /feed (Desktop)
    if(isPinRoute(path)){
        document.body.setAttribute('data-cw-pinned', '1');
        if(!document.getElementById(WRAP_ID)){
            var wrap = document.createElement('aside');
            wrap.id = WRAP_ID; wrap.className = 'cw-on';
            wrap.innerHTML = renderPanel();
            document.body.appendChild(wrap);
            bindEvents(wrap);
        }
    } else {
        document.body.removeAttribute('data-cw-pinned');
        var w = document.getElementById(WRAP_ID); if(w) w.remove();
    }

    // Toggle-Button (immer auf Drawer-Routen)
    if(!document.getElementById('cw-toggle')){
        var toggle = document.createElement('button');
        toggle.id = 'cw-toggle'; toggle.className = 'cw-on';
        toggle.innerHTML = '&#9881;';
        toggle.title = 'Widgets';
        toggle.onclick = openDrawer;
        document.body.appendChild(toggle);
    }
}

function removeAll(){
    ['cw-wrap','cw-toggle','cw-drawer','cw-backdrop'].forEach(function(id){var e=document.getElementById(id);if(e)e.remove();});
}

function openDrawer(){
    var d = document.getElementById('cw-drawer');
    if(!d){
        d = document.createElement('div'); d.id = 'cw-drawer';
        var bd = document.createElement('div'); bd.id = 'cw-backdrop';
        bd.onclick = closeDrawer;
        document.body.appendChild(bd); document.body.appendChild(d);
    }
    d.innerHTML = '<div style="padding:14px"><div class="cw-drawer-head"><div style="font-weight:700;font-size:16px">Widgets</div><button class="cw-drawer-close" onclick="document.getElementById(\'cw-drawer\').classList.remove(\'cw-d-open\');document.getElementById(\'cw-backdrop\').classList.remove(\'cw-d-open\');">&times;</button></div>' + renderPanel() + '</div>';
    bindEvents(d);
    setTimeout(function(){
        d.classList.add('cw-d-open');
        document.getElementById('cw-backdrop').classList.add('cw-d-open');
    }, 10);
}
function closeDrawer(){
    var d = document.getElementById('cw-drawer'); var bd = document.getElementById('cw-backdrop');
    if(d) d.classList.remove('cw-d-open'); if(bd) bd.classList.remove('cw-d-open');
}

function bindEvents(scope){
    scope.querySelectorAll('.cw-rm').forEach(function(b){
        b.onclick = async function(){
            if(!confirm('Widget entfernen?')) return;
            await API.del('/admin/community/widgets/' + b.dataset.rmId);
            await loadWidgets(); refresh();
            if(typeof Toast !== 'undefined') Toast.success('Widget entfernt');
        };
    });
    var addBtn = scope.querySelector('#cw-add-btn');
    if(addBtn) addBtn.onclick = openCatalog;
}

async function openCatalog(){
    await loadCatalog();
    var existing = _widgets.map(function(w){return w.type;});
    var html = '<div class="cw-modal" id="cw-modal-cat"><div class="cw-modal-inner"><div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px"><div style="font-weight:700;font-size:16px">Widget hinzufuegen</div><button onclick="document.getElementById(\'cw-modal-cat\').remove()" style="background:none;border:none;color:inherit;font-size:22px;cursor:pointer">&times;</button></div>';
    html += _catalog.map(function(c){
        var disabled = existing.indexOf(c.type) >= 0;
        return '<div class="cw-cat-item' + (disabled?' cw-disabled':'') + '" data-add-type="' + c.type + '"><div class="cw-cat-icon">' + c.icon + '</div><div style="flex:1"><div style="font-weight:600;font-size:13px">' + esc(c.label) + (disabled?' &#10003;':'') + '</div><div style="font-size:11px;color:#64748b">' + esc(c.desc) + '</div></div></div>';
    }).join('');
    html += '</div></div>';
    var div = document.createElement('div'); div.innerHTML = html;
    document.body.appendChild(div.firstChild);
    document.querySelectorAll('[data-add-type]').forEach(function(el){
        if(el.classList.contains('cw-disabled')) return;
        el.onclick = async function(){
            var type = el.dataset.addType;
            var modal = document.getElementById('cw-modal-cat');
            if(modal) modal.remove();
            await API.post('/admin/community/widgets', {widget_type: type});
            await loadWidgets(); refresh();
            if(typeof Toast !== 'undefined') Toast.success('Widget hinzugefuegt');
        };
    });
}

async function refresh(){
    var w = document.getElementById(WRAP_ID);
    if(w){ w.innerHTML = renderPanel(); bindEvents(w); }
    var d = document.getElementById('cw-drawer');
    if(d && d.classList.contains('cw-d-open')) openDrawer();
}

async function init(){
    if(typeof State === 'undefined' || !State.user) return;
    if(State.user.role === 'superadmin') return;
    injectCSS();
    await loadWidgets();
    attachToPage();
}

// Polling auf Routen-Wechsel + Webapp-Wechsel
var _lastPath = '';
setInterval(function(){
    if(typeof State === 'undefined' || !State.user) return;
    var wid = getCurrentWebappId();
    var widChanged = wid !== _lastWebappId;
    _lastWebappId = wid;
    if(location.pathname !== _lastPath || widChanged){
        _lastPath = location.pathname;
        if(isDrawerRoute(location.pathname)){
            init();
        } else {
            removeAll();
        }
    }
}, 400);
})();
