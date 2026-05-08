/**
 * community-spaces-sidebar-icons.js v2.0
 * v2.0: + /dashboard-Support: Spaces als Icons in .wa-rail (zwischen rail-top und rail-bot)
 *       + Anderswo: in .sidebar-nav (wie v1.0)
 *       + Auto-Refresh wenn Community gewechselt (gl_last_community localStorage)
 * v1.0: Spaces als einzelne Icons in der linken Sidebar
 */
(function(){
'use strict';

var FETCH_COOLDOWN_MS = 30000;
var POLL_MS = 1500;
var _lastFetch = 0;
var _spaces = [];
var _injectMarker = 'data-spaces-icons';
var _railMarker = 'data-spaces-rail';
var _lastWebappId = null;

function isSuperAdmin(){ return typeof State!=='undefined' && State.user && State.user.role==='superadmin'; }
function getCurrentWebappId(){
    try{ return localStorage.getItem('gl_last_community') || null; }catch(e){ return null; }
}

function injectCSS(){
    if(document.getElementById('csi-css')) return;
    var s = document.createElement('style'); s.id = 'csi-css';
    s.textContent = [
        // Standard sidebar-nav (Member auf /spaces, /admin etc.)
        '.csi-section{padding:8px 0;border-top:1px solid var(--border,rgba(255,255,255,.08));margin-top:6px}',
        '.csi-title{font-size:10px;text-transform:uppercase;letter-spacing:.5px;opacity:.5;padding:4px 14px 6px;font-weight:700}',
        '.csi-item{display:flex;align-items:center;gap:10px;padding:7px 14px;cursor:pointer;font-size:13px;color:inherit;text-decoration:none;border-left:3px solid transparent;transition:background .15s}',
        '.csi-item:hover{background:var(--bg-hover,rgba(255,255,255,.05))}',
        '.csi-item.active{background:var(--bg-hover,rgba(255,255,255,.08));border-left-color:var(--primary,#3b82f6)}',
        '.csi-icon{width:24px;height:24px;border-radius:6px;display:flex;align-items:center;justify-content:center;font-size:14px;flex-shrink:0;overflow:hidden}',
        '.csi-icon img{width:100%;height:100%;object-fit:cover}',
        '.csi-name{flex:1;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}',
        '.csi-lock{font-size:10px;opacity:.5;flex-shrink:0}',
        // Dashboard wa-rail (schmale Icon-Sidebar)
        '.csi-rail-divider{width:60%;height:1px;margin:8px auto;background:rgba(0,0,0,.08)}',
        '.csi-rail-btn{width:46px;height:46px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:20px;cursor:pointer;border:none;background:transparent;transition:all .15s;margin:2px auto;position:relative;overflow:hidden}',
        '.csi-rail-btn:hover{background:rgba(0,0,0,.06)}',
        '.csi-rail-btn.active{background:rgba(0,168,132,.15)}',
        '.csi-rail-btn img{width:32px;height:32px;border-radius:8px;object-fit:cover}',
        '.csi-rail-btn .csi-rail-tip{position:absolute;left:54px;top:50%;transform:translateY(-50%);background:#222;color:#fff;padding:4px 8px;border-radius:6px;font-size:11px;white-space:nowrap;opacity:0;pointer-events:none;transition:opacity .15s;z-index:100}',
        '.csi-rail-btn:hover .csi-rail-tip{opacity:1}',
    ].join('\n');
    document.head.appendChild(s);
}

async function fetchSpaces(force){
    var now = Date.now();
    var wid = getCurrentWebappId();
    if(wid !== _lastWebappId){ _lastFetch = 0; _lastWebappId = wid; }
    if(!force && now - _lastFetch < FETCH_COOLDOWN_MS && _spaces.length) return _spaces;
    _lastFetch = now;
    try{
        var url = wid ? '/spaces?webapp_id=' + wid : '/spaces';
        var r = await API.get(url);
        _spaces = (r && r.spaces) ? r.spaces : [];
    }catch(e){ _spaces = []; }
    return _spaces;
}

// ═══ Standard Sidebar-Nav (z.B. /spaces) ═══
function renderItems(){
    var path = location.pathname;
    if(!_spaces.length) return '';
    return _spaces.map(function(s){
        var locked = !s.has_access && s.access_type !== 'free';
        var active = path === '/spaces/' + s.id;
        var iconHtml = s.image_url
            ? '<img src="' + escapeHtml(s.image_url) + '" alt="">'
            : decodeHtml(s.icon || '&#128172;');
        var bgStyle = !s.image_url ? ('background:' + escapeHtml(s.color || '#6366F1') + '22') : '';
        return '<a class="csi-item' + (active?' active':'') + '" href="/spaces/' + s.id + '" data-link data-space-id="' + s.id + '">' +
               '<span class="csi-icon" style="' + bgStyle + '">' + iconHtml + '</span>' +
               '<span class="csi-name">' + escapeHtml(s.name||'Space') + '</span>' +
               (locked ? '<span class="csi-lock">&#128274;</span>' : '') +
               '</a>';
    }).join('');
}

function buildSection(){
    var section = document.createElement('div');
    section.className = 'csi-section';
    section.setAttribute(_injectMarker, '1');
    section.innerHTML = '<div class="csi-title">Spaces</div><div class="csi-list">' + renderItems() + '</div>';
    bindClicks(section);
    return section;
}

function bindClicks(scope){
    scope.querySelectorAll('.csi-item, .csi-rail-btn[data-space-id]').forEach(function(a){
        a.addEventListener('click', function(e){
            e.preventDefault();
            var sid = a.dataset.spaceId;
            if(!sid) return;
            if(typeof Router !== 'undefined') Router.navigate('/spaces/' + sid);
            else location.href = '/spaces/' + sid;
        });
    });
}

async function injectStandard(){
    var sidebar = document.querySelector('.sidebar-nav');
    if(!sidebar) return;
    var existing = sidebar.querySelector('[' + _injectMarker + ']');
    await fetchSpaces();
    if(!_spaces.length){
        if(existing) existing.remove();
        return;
    }
    if(existing){
        var list = existing.querySelector('.csi-list');
        if(list){ list.innerHTML = renderItems(); bindClicks(existing); }
        return;
    }
    var section = buildSection();
    var pinArea = sidebar.querySelector('#sp-nav');
    if(pinArea && pinArea.parentNode){
        pinArea.parentNode.insertBefore(section, pinArea.nextSibling);
    } else {
        sidebar.appendChild(section);
    }
}

// ═══ Dashboard wa-rail (schmale Icon-Sidebar) ═══
async function injectRail(){
    var rail = document.querySelector('.wa-rail');
    if(!rail) return;
    var railTop = rail.querySelector('.wa-rail-top');
    if(!railTop) return;
    await fetchSpaces();
    var existingRail = rail.querySelector('[' + _railMarker + ']');
    if(!_spaces.length){
        if(existingRail) existingRail.remove();
        return;
    }
    if(existingRail){
        existingRail.innerHTML = railItemsHtml();
        bindClicks(existingRail);
        return;
    }
    var container = document.createElement('div');
    container.setAttribute(_railMarker, '1');
    container.style.cssText = 'display:flex;flex-direction:column;align-items:center;width:100%';
    container.innerHTML = '<div class="csi-rail-divider"></div>' + railItemsHtml();
    // Nach wa-rail-top, vor wa-rail-bot
    var railBot = rail.querySelector('.wa-rail-bot');
    if(railBot) rail.insertBefore(container, railBot);
    else rail.appendChild(container);
    bindClicks(container);
}

function railItemsHtml(){
    return _spaces.slice(0, 8).map(function(s){
        var iconHtml = s.image_url
            ? '<img src="' + escapeHtml(s.image_url) + '" alt="">'
            : '<span style="font-size:18px">' + decodeHtml(s.icon || '&#128172;') + '</span>';
        var bg = s.image_url ? '' : ('background:' + escapeHtml(s.color || '#6366F1') + '22');
        return '<button class="csi-rail-btn" data-space-id="' + s.id + '" style="' + bg + '" type="button">' +
               iconHtml +
               '<span class="csi-rail-tip">' + escapeHtml(s.name || 'Space') + '</span>' +
               '</button>';
    }).join('');
}

function refresh(){ _lastFetch = 0; injectStandard(); injectRail(); }
window.refreshSpacesSidebarIcons = refresh;

injectCSS();

// Polling — pruefe beide Sidebar-Typen
setInterval(function(){
    if(typeof State === 'undefined' || !State.user) return;
    if(isSuperAdmin()) return;
    // Webapp-Wechsel detektieren
    var wid = getCurrentWebappId();
    if(wid !== _lastWebappId) refresh();
    if(location.pathname === '/dashboard'){
        injectRail();
    } else {
        injectStandard();
    }
}, POLL_MS);

function escapeHtml(s){
    if(!s) return '';
    return String(s).replace(/[&<>"']/g, function(c){
        return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c];
    });
}
function decodeHtml(s){
    var d = document.createElement('div');
    d.innerHTML = String(s||'');
    return d.textContent || '?';
}
})();
