/**
 * member-wa-space-icons.js v1.0
 * Patch: Space-Icons, Bilder und Post-Count-Badge in WA-Kanalliste
 * Ersetzt hardcoded Globe durch echte Space-Icons/Bilder
 */
(function(){
'use strict';

/* Warte bis WaDash verfuegbar */
var _wait = setInterval(function(){
    if(typeof WaDash === 'undefined') return;
    clearInterval(_wait);
    patchRendering();
}, 80);
setTimeout(function(){ clearInterval(_wait); }, 10000);

function patchRendering(){
    /* MutationObserver: patche Items sobald Kanalliste gerendert wird */
    var obs = new MutationObserver(function(){
        if(location.pathname !== '/dashboard') return;
        var items = document.querySelectorAll('.wa-it[data-id^="sp-"]');
        if(!items.length) return;
        items.forEach(patchItem);
    });
    obs.observe(document.body, {childList:true, subtree:true});

    /* Auch initial pruefen */
    setTimeout(function(){
        document.querySelectorAll('.wa-it[data-id^="sp-"]').forEach(patchItem);
    }, 500);
}

function patchItem(el){
    if(el.dataset.iconPatched) return;
    el.dataset.iconPatched = '1';

    var sid = el.dataset.id.replace('sp-','');
    var space = findSpace(sid);
    if(!space) return;

    /* 1) Icon/Bild ersetzen */
    var avEl = el.querySelector('.wa-it-av');
    if(avEl){
        if(space.image_url){
            avEl.innerHTML = '<img src="' + H.esc(space.image_url) + '" style="width:100%;height:100%;object-fit:cover;border-radius:12px">';
        } else if(space.icon){
            var col = space.color || '#6366F1';
            avEl.style.background = col + '14';
            avEl.style.fontSize = '20px';
            avEl.innerHTML = space.icon;
        }
    }

    /* 2) Post-Count Badge */
    var pc = parseInt(space.post_count) || 0;
    if(pc > 0 && !el.querySelector('.wa-sp-badge')){
        var badge = document.createElement('span');
        badge.className = 'wa-sp-badge';
        badge.textContent = pc;
        badge.style.cssText = 'background:#25d366;color:#fff;font-size:11px;font-weight:700;min-width:20px;height:20px;border-radius:10px;display:inline-flex;align-items:center;justify-content:center;padding:0 5px;flex-shrink:0;';
        el.appendChild(badge);
    }
}

function findSpace(id){
    /* Aus WaDash ITEMS holen — die Spaces werden in loadSection gespeichert */
    try{
        var items = document.querySelectorAll('.wa-it[data-id^="sp-"]');
        /* Fallback: raw-Daten aus dem DOM-Event-System ist nicht moeglich,
           also nutzen wir die globale API-Response */
    }catch(e){}

    /* Direkt aus dem letzten API-Call lesen */
    if(window._waSpacesCache){
        return window._waSpacesCache.find(function(s){ return ''+s.id === ''+id; });
    }
    return null;
}

/* API.get fuer /spaces abfangen und Cache fuellen */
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

})();
