/**
 * community-spaces-sidebar-icons.js v3.0
 * v3.0: Rail-Injection auf /dashboard entfernt — Spaces erscheinen nur noch in der Kanäle-Liste,
 *       nicht doppelt als bunte Icons in der wa-rail. Standard-Sidebar: title-Tooltip + neutraler
 *       Icon-Hintergrund (nicht mehr bunt).
 * v2.1: Spaces direkt am Ende von .wa-rail-top
 * v2.0: + /dashboard-Support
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
function getCurrentWebappId(){ try{ return localStorage.getItem('gl_last_community') || null; }catch(e){ return null; } }

function injectCSS(){
    if(document.getElementById('csi-css')) return;
    var s = document.createElement('style'); s.id = 'csi-css';
    s.textContent = [
        '.csi-section{padding:8px 0;border-top:1px solid var(--border,rgba(255,255,255,.08));margin-top:6px}',
        '.csi-title{font-size:10px;text-transform:uppercase;letter-spacing:.5px;opacity:.5;padding:4px 14px 6px;font-weight:700}',
        '.csi-item{display:flex;align-items:center;gap:10px;padding:7px 14px;cursor:pointer;font-size:13px;color:inherit;text-decoration:none;border-left:3px solid transparent;transition:background .15s}',
        '.csi-item:hover{background:var(--bg-hover,rgba(255,255,255,.05))}',
        '.csi-item.active{background:var(--bg-hover,rgba(255,255,255,.08));border-left-color:var(--primary,#3b82f6)}',
        '.csi-icon{width:24px;height:24px;border-radius:6px;display:flex;align-items:center;justify-content:center;font-size:14px;flex-shrink:0;overflow:hidden;background:var(--bg-hover,rgba(0,0,0,.05));border:1px solid var(--border,rgba(0,0,0,.06));color:var(--text-muted,#54656f)}',
        '.csi-icon img{width:100%;height:100%;object-fit:cover}',
        '.csi-name{flex:1;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}',
        '.csi-lock{font-size:10px;opacity:.5;flex-shrink:0}',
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

// ═══ Standard sidebar-nav (kein /dashboard) ═══
function renderItems(){
    var path = location.pathname;
    if(!_spaces.length) return '';
    return _spaces.map(function(s){
        var locked = !s.has_access && s.access_type !== 'free';
        var active = path === '/spaces/' + s.id;
        var name = s.name || 'Space';
        var iconHtml = s.image_url
            ? '<img src="' + escapeHtml(s.image_url) + '" alt="">'
            : decodeHtml(s.icon || '&#128172;');
        return '<a class="csi-item' + (active?' active':'') + '" href="/spaces/' + s.id + '" data-link data-space-id="' + s.id + '" title="' + escapeHtml(name) + '">' +
               '<span class="csi-icon">' + iconHtml + '</span>' +
               '<span class="csi-name">' + escapeHtml(name) + '</span>' +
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
    scope.querySelectorAll('.csi-item').forEach(function(a){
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
    if(!_spaces.length){ if(existing) existing.remove(); return; }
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

// ═══ /dashboard wa-rail: KEINE Space-Icons mehr injizieren — nur altes Element entfernen ═══
function cleanupRail(){
    var railTop = document.querySelector('.wa-rail .wa-rail-top');
    if(!railTop) return;
    var existingRail = railTop.querySelector('[' + _railMarker + ']');
    if(existingRail) existingRail.remove();
}

function refresh(){ _lastFetch = 0; injectStandard(); cleanupRail(); }
window.refreshSpacesSidebarIcons = refresh;

injectCSS();
cleanupRail(); // Sofort beim Laden alte Rail-Spaces entfernen (Cache-Übergangsphase)

setInterval(function(){
    if(typeof State === 'undefined' || !State.user) return;
    if(isSuperAdmin()) return;
    var wid = getCurrentWebappId();
    if(wid !== _lastWebappId) refresh();
    if(location.pathname === '/dashboard'){
        cleanupRail();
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
