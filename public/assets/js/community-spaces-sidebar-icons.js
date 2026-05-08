/**
 * community-spaces-sidebar-icons.js v1.0
 * Listet alle aktiven Spaces als einzelne Icons untereinander in der linken Sidebar.
 * Funktioniert fuer Admin (in #sp-nav nach den Pins) und fuer Member (am Ende der .sidebar-nav).
 */
(function(){
'use strict';

var FETCH_COOLDOWN_MS = 30000;  // 30 Sek
var POLL_MS = 1500;             // Sidebar-Detection
var _lastFetch = 0;
var _spaces = [];
var _injectMarker = 'data-spaces-icons';

function isAdmin(){ return typeof State!=='undefined' && State.user && (State.user.role==='admin'||State.user.role==='superadmin'); }

function injectCSS(){
    if(document.getElementById('csi-css')) return;
    var s = document.createElement('style'); s.id = 'csi-css';
    s.textContent = [
        '.csi-section{padding:8px 0;border-top:1px solid var(--border,rgba(255,255,255,.08));margin-top:6px}',
        '.csi-title{font-size:10px;text-transform:uppercase;letter-spacing:.5px;opacity:.5;padding:4px 14px 6px;font-weight:700}',
        '.csi-item{display:flex;align-items:center;gap:10px;padding:7px 14px;cursor:pointer;font-size:13px;color:inherit;text-decoration:none;border-left:3px solid transparent;transition:background .15s}',
        '.csi-item:hover{background:var(--bg-hover,rgba(255,255,255,.05))}',
        '.csi-item.active{background:var(--bg-hover,rgba(255,255,255,.08));border-left-color:var(--primary,#3b82f6)}',
        '.csi-icon{width:24px;height:24px;border-radius:6px;display:flex;align-items:center;justify-content:center;font-size:14px;flex-shrink:0;overflow:hidden}',
        '.csi-icon img{width:100%;height:100%;object-fit:cover}',
        '.csi-name{flex:1;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}',
        '.csi-lock{font-size:10px;opacity:.5;flex-shrink:0}',
    ].join('\n');
    document.head.appendChild(s);
}

async function fetchSpaces(){
    var now = Date.now();
    if(now - _lastFetch < FETCH_COOLDOWN_MS && _spaces.length) return _spaces;
    _lastFetch = now;
    try{
        var r = await API.get('/spaces');
        _spaces = (r && r.spaces) ? r.spaces : [];
    }catch(e){ _spaces = []; }
    return _spaces;
}

function renderItems(){
    var path = location.pathname;
    if(!_spaces.length) return '';
    return _spaces.map(function(s){
        var locked = !s.has_access && s.access_type !== 'free';
        var active = path === '/spaces/' + s.id;
        var iconHtml;
        if(s.image_url){
            iconHtml = '<img src="' + escapeHtml(s.image_url) + '" alt="">';
        } else {
            iconHtml = decodeHtml(s.icon || '&#128172;');
        }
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
    scope.querySelectorAll('.csi-item').forEach(function(a){
        a.addEventListener('click', function(e){
            e.preventDefault();
            var sid = a.dataset.spaceId;
            if(typeof Router !== 'undefined') Router.navigate('/spaces/' + sid);
            else location.href = '/spaces/' + sid;
        });
    });
}

async function inject(){
    var sidebar = document.querySelector('.sidebar-nav');
    if(!sidebar) return;
    // Bereits drin?
    var existing = sidebar.querySelector('[' + _injectMarker + ']');
    await fetchSpaces();
    if(!_spaces.length){
        if(existing) existing.remove();
        return;
    }
    if(existing){
        // Nur Liste/Active-State updaten
        var list = existing.querySelector('.csi-list');
        if(list){ list.innerHTML = renderItems(); bindClicks(existing); }
        return;
    }
    var section = buildSection();
    // Admin-Modus: nach #sp-nav einfuegen, sonst ans Ende
    var pinArea = sidebar.querySelector('#sp-nav');
    if(pinArea && pinArea.parentNode){
        pinArea.parentNode.insertBefore(section, pinArea.nextSibling);
    } else {
        sidebar.appendChild(section);
    }
}

function refresh(){ _lastFetch = 0; inject(); }

// Public Hook fuer admin-spaces.js (nach Erstellen/Loeschen)
window.refreshSpacesSidebarIcons = refresh;

injectCSS();

// Polling fuer Sidebar-Detection (rebuilds passieren oft)
setInterval(function(){
    if(typeof State === 'undefined' || !State.user) return;
    if(State.user.role === 'superadmin') return; // SuperAdmin sieht keine Spaces
    inject();
}, POLL_MS);

// Hilfsfunktionen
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
