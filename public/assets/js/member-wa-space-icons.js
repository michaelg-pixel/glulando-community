/**
 * member-wa-space-icons.js v1.1
 * v1.1: + Content-Panel Header-Icon fix bei Space-Oeffnen
 * v1.0: Space-Icons, Bilder und Post-Count-Badge in WA-Kanalliste
 */
(function(){
'use strict';

/* ── 1) API.get interceptor: Spaces-Cache fuellen ── */
if(typeof API !== 'undefined' && API.get){
    var _origGet = API.get.bind(API);
    API.get = async function(url){
        var r = await _origGet(url);
        if(url === '/spaces' && r && r.spaces){
            window._waSpacesCache = r.spaces;
        }
        return r;
    };
}

/* ── 2) WaContent.open interceptor: Space-Header mit richtigem Icon ── */
var _waitWC = setInterval(function(){
    if(typeof WaContent === 'undefined' || !WaContent.open) return;
    clearInterval(_waitWC);
    var _origOpen = WaContent.open.bind(WaContent);
    WaContent.open = function(item){
        if(item && item.type === 'space' && item.raw && window._waSpacesCache){
            var sp = window._waSpacesCache.find(function(s){ return ''+s.id === ''+item.raw.id; });
            if(sp){
                if(sp.image_url) item.avatar = sp.image_url;
                else if(sp.icon) item.ico = sp.icon;
            }
        }
        return _origOpen(item);
    };
}, 80);
setTimeout(function(){ clearInterval(_waitWC); }, 10000);

/* ── 3) MutationObserver: Kanal-Icons in Sidebar patchen ── */
var _waitWD = setInterval(function(){
    if(typeof WaDash === 'undefined') return;
    clearInterval(_waitWD);

    var obs = new MutationObserver(function(){
        if(location.pathname !== '/dashboard') return;
        document.querySelectorAll('.wa-it[data-id^="sp-"]:not([data-ip])').forEach(patchItem);
    });
    obs.observe(document.body, {childList:true, subtree:true});

    setTimeout(function(){
        document.querySelectorAll('.wa-it[data-id^="sp-"]:not([data-ip])').forEach(patchItem);
    }, 600);
}, 80);
setTimeout(function(){ clearInterval(_waitWD); }, 10000);

function patchItem(el){
    el.dataset.ip = '1';
    var sid = el.dataset.id.replace('sp-','');
    var space = findSpace(sid);
    if(!space) return;

    var avEl = el.querySelector('.wa-it-av');
    if(avEl){
        if(space.image_url){
            avEl.innerHTML = '<img src="' + H.esc(space.image_url) + '" style="width:100%;height:100%;object-fit:cover;border-radius:12px">';
        } else if(space.icon){
            var col = space.color || '#6366F1';
            avEl.style.background = col + '14';
            avEl.style.fontSize = '20px';
            avEl.style.display = 'flex';
            avEl.style.alignItems = 'center';
            avEl.style.justifyContent = 'center';
            avEl.innerHTML = space.icon;
        }
    }

    var pc = parseInt(space.post_count) || 0;
    if(pc > 0 && !el.querySelector('.wa-sp-badge')){
        var badge = document.createElement('span');
        badge.className = 'wa-sp-badge';
        badge.textContent = pc;
        badge.style.cssText = 'background:#25d366;color:#fff;font-size:11px;font-weight:700;min-width:20px;height:20px;border-radius:10px;display:inline-flex;align-items:center;justify-content:center;padding:0 5px;flex-shrink:0;margin-left:auto;';
        el.appendChild(badge);
    }
}

function findSpace(id){
    if(!window._waSpacesCache) return null;
    return window._waSpacesCache.find(function(s){ return ''+s.id === ''+id; });
}

})();
