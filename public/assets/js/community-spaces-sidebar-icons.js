/**
 * community-spaces-sidebar-icons.js v4.3
 * v4.3: FIX Desktop-Rail — Event-Spaces (space_type='event', "Termine") wurden bei
 *       >8 Spaces vom slice(0,8)-Limit abgeschnitten und fehlten links im Menue.
 *       railOrder() sortiert Event-Spaces jetzt zuerst, dann Rest -> Termine bleibt
 *       immer sichtbar. Mobil (injectStandard) war nie betroffen (kein Limit).
 * v4.2: Backward-compat fuer SVG-Icon-Keys (z.B. 'chat','users') aus Lucide-Icons-Set
 * v4.1: Emoji-Inhalte in csi-icon und csi-rail-btn grayscale (Bilder bleiben farbig)
 * v4.0: Rail-Icons wieder aktiv, neutral grau, Tooltip
 */
(function(){
'use strict';

var FETCH_COOLDOWN_MS = 30000;
var POLL_MS = 1500;
var RAIL_LIMIT = 8;
var _lastFetch = 0;
var _spaces = [];
var _injectMarker = 'data-spaces-icons';
var _railMarker = 'data-spaces-rail';
var _lastWebappId = null;

function isSuperAdmin(){ return typeof State!=='undefined' && State.user && State.user.role==='superadmin'; }
function getCurrentWebappId(){ try{ return localStorage.getItem('gl_last_community') || null; }catch(e){ return null; } }

/* SVG-Key oder Emoji rendern */
function spaceIconHtml(val, sizePx){
    sizePx = sizePx || 18;
    if(!val) val = 'chat';
    if(typeof Icons !== 'undefined' && Icons[val]){
        return '<span class="icon" style="width:'+sizePx+'px;height:'+sizePx+'px;display:inline-flex;align-items:center;justify-content:center">'+Icons[val]+'</span>';
    }
    return decodeHtml(val);
}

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
        '.csi-icon.is-emoji{filter:grayscale(1);opacity:.85}',
        '.csi-icon img{width:100%;height:100%;object-fit:cover;border-radius:5px}',
        '.csi-icon .icon svg{width:14px;height:14px}',
        '.csi-name{flex:1;min-width:0;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}',
        '.csi-lock{font-size:10px;opacity:.5;flex-shrink:0}',
        '.csi-rail-divider{width:60%;height:1px;margin:6px auto 4px;background:rgba(0,0,0,.1)}',
        '.csi-rail-btn{width:44px;height:44px;border-radius:14px;display:flex;align-items:center;justify-content:center;font-size:18px;cursor:pointer;border:1px solid var(--border,rgba(0,0,0,.08));background:var(--bg-hover,rgba(0,0,0,.04));transition:all .15s;position:relative;overflow:hidden;color:#54656f}',
        '.csi-rail-btn:hover{background:rgba(0,168,132,.1);color:#00a884;border-color:rgba(0,168,132,.2)}',
        '.csi-rail-btn.active{background:rgba(0,168,132,.15);color:#00a884;border-color:rgba(0,168,132,.3)}',
        '.csi-rail-btn.is-emoji > span:not(.csi-rail-tip){filter:grayscale(1);opacity:.85}',
        '.csi-rail-btn .icon svg{width:20px;height:20px}',
        '.csi-rail-btn img{width:32px;height:32px;border-radius:10px;object-fit:cover}',
        '.csi-rail-btn .csi-rail-tip{position:absolute;left:54px;top:50%;transform:translateY(-50%);background:#222;color:#fff;padding:4px 8px;border-radius:6px;font-size:11px;white-space:nowrap;opacity:0;pointer-events:none;transition:opacity .15s;z-index:100;filter:none}',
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

function isSvgKey(val){ return val && typeof Icons !== 'undefined' && !!Icons[val]; }

/* v4.3: Event-Spaces (Termine) zuerst, damit sie nicht aus RAIL_LIMIT fallen.
   Stabil: behaelt sonst die Server-Reihenfolge bei. */
function railOrder(spaces){
    var events = [], rest = [];
    spaces.forEach(function(s){
        if(s.space_type === 'event') events.push(s);
        else rest.push(s);
    });
    return events.concat(rest);
}

function renderItems(){
    var path = location.pathname;
    if(!_spaces.length) return '';
    return _spaces.map(function(s){
        var locked = !s.has_access && s.access_type !== 'free';
        var active = path === '/spaces/' + s.id;
        var name = s.name || 'Space';
        var iconHtml, emojiCls = '';
        if(s.image_url){
            iconHtml = '<img src="' + escapeHtml(s.image_url) + '" alt="">';
        } else if(isSvgKey(s.icon)){
            iconHtml = spaceIconHtml(s.icon, 14);
        } else {
            iconHtml = decodeHtml(s.icon || '&#128172;');
            emojiCls = ' is-emoji';
        }
        return '<a class="csi-item' + (active?' active':'') + '" href="/spaces/' + s.id + '" data-link data-space-id="' + s.id + '" title="' + escapeHtml(name) + '">' +
               '<span class="csi-icon' + emojiCls + '">' + iconHtml + '</span>' +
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

async function injectRail(){
    var railTop = document.querySelector('.wa-rail .wa-rail-top');
    if(!railTop) return;
    await fetchSpaces();
    var existingRail = railTop.querySelector('[' + _railMarker + ']');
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
    container.style.cssText = 'display:flex;flex-direction:column;align-items:center;gap:4px;width:100%';
    container.innerHTML = '<div class="csi-rail-divider"></div>' + railItemsHtml();
    railTop.appendChild(container);
    bindClicks(container);
}
function railItemsHtml(){
    var path = location.pathname;
    return railOrder(_spaces).slice(0, RAIL_LIMIT).map(function(s){
        var iconHtml, emojiCls='';
        if(s.image_url){
            iconHtml = '<img src="' + escapeHtml(s.image_url) + '" alt="">';
        } else if(isSvgKey(s.icon)){
            iconHtml = spaceIconHtml(s.icon, 20);
        } else {
            iconHtml = '<span style="font-size:18px">' + decodeHtml(s.icon || '&#128172;') + '</span>';
            emojiCls = ' is-emoji';
        }
        var active = path === '/spaces/' + s.id ? ' active' : '';
        var name = s.name || 'Space';
        return '<button class="csi-rail-btn' + active + emojiCls + '" data-space-id="' + s.id + '" type="button" title="' + escapeHtml(name) + '">' +
               iconHtml +
               '<span class="csi-rail-tip">' + escapeHtml(name) + '</span>' +
               '</button>';
    }).join('');
}

function refresh(){ _lastFetch = 0; injectStandard(); injectRail(); }
window.refreshSpacesSidebarIcons = refresh;

injectCSS();

setInterval(function(){
    if(typeof State === 'undefined' || !State.user) return;
    if(isSuperAdmin()) return;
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
