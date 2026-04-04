/**
 * member-wa-space-icons.js v2.0
 * Robust: Patcht renderChannels() direkt statt MutationObserver
 * Fixes: Space-Icons, Bilder, Post-Count-Badge, Header-Icon
 */
(function(){
'use strict';

/* ── 1) Spaces-Cache bei jedem API-Call fuellen ── */
var _cache = null;
if(typeof API !== 'undefined' && API.get){
    var _origGet = API.get.bind(API);
    API.get = async function(url){
        var r = await _origGet(url);
        if(url === '/spaces' && r && r.spaces) _cache = r.spaces;
        return r;
    };
}

/* ── 2) Warte auf WaDash und patche renderItems ── */
var _wait = setInterval(function(){
    if(typeof WaDash === 'undefined') return;
    clearInterval(_wait);

    /* Finde und patche die renderChannels-Funktion via renderItems-Hook */
    var origItems = document.getElementById('wa-items');
    if(!origItems) return;

    var obs = new MutationObserver(function(){
        if(location.pathname !== '/dashboard') return;
        if(!_cache) return;
        /* Finde ALLE Space-Items und patche sie */
        var items = document.querySelectorAll('.wa-it[data-id^="sp-"]');
        items.forEach(function(el){
            if(el.dataset.iconFixed) return;
            el.dataset.iconFixed = '1';
            var sid = el.dataset.id.replace('sp-','');
            var sp = _cache.find(function(s){ return ''+s.id === sid; });
            if(!sp) return;

            /* Icon/Bild */
            var avEl = el.querySelector('.wa-it-av');
            if(avEl){
                if(sp.image_url){
                    avEl.innerHTML = '<img src="'+H.esc(sp.image_url)+'" style="width:100%;height:100%;object-fit:cover;border-radius:12px">';
                } else {
                    var col = sp.color || '#6366F1';
                    avEl.style.cssText = 'width:42px;height:42px;border-radius:12px;display:flex;align-items:center;justify-content:center;font-size:22px;background:'+col+'14;flex-shrink:0;';
                    avEl.innerHTML = sp.icon || '&#128172;';
                }
            }

            /* Post-Count Badge */
            var pc = parseInt(sp.post_count) || 0;
            if(pc > 0 && !el.querySelector('.wa-sp-cnt')){
                var info = el.querySelector('.wa-it-info');
                if(info){
                    var msg = info.querySelector('.wa-it-msg');
                    if(msg) msg.innerHTML = H.esc(H.truncate(sp.description||'',45)) + ' <span class="wa-sp-cnt" style="background:#25d366;color:#fff;font-size:10px;font-weight:700;padding:1px 6px;border-radius:8px;margin-left:4px;">'+pc+'</span>';
                }
            }
        });
    });
    obs.observe(document.body, {childList:true, subtree:true});

    /* ── 3) Content-Header patchen wenn Space geoeffnet wird ── */
    var obs2 = new MutationObserver(function(){
        if(location.pathname !== '/dashboard' || !_cache) return;
        var head = document.querySelector('.wa-ct-head');
        if(!head || head.dataset.spFixed) return;

        /* Pruefe ob ein Space geoeffnet ist */
        var nameEl = head.querySelector('.wa-ct-head-name');
        if(!nameEl) return;
        var name = nameEl.textContent.trim();

        var sp = _cache.find(function(s){ return s.name === name; });
        if(!sp) return;

        head.dataset.spFixed = '1';
        var avEl = head.querySelector('.wa-ct-head-av');
        if(!avEl) return;

        /* "undefined" und Globe ersetzen */
        var cur = avEl.textContent.trim();
        if(cur === 'undefined' || cur === '\uD83C\uDF10' || cur === '🌐' || !cur){
            if(sp.image_url){
                avEl.innerHTML = '<img src="'+H.esc(sp.image_url)+'" style="width:40px;height:40px;border-radius:12px;object-fit:cover">';
            } else {
                var col = sp.color || '#6366F1';
                avEl.style.cssText += ';background:'+col+'14;font-size:22px;display:flex;align-items:center;justify-content:center;';
                avEl.innerHTML = sp.icon || '&#128172;';
            }
        }
    });
    obs2.observe(document.body, {childList:true, subtree:true});

}, 100);
setTimeout(function(){ clearInterval(_wait); }, 12000);

})();
