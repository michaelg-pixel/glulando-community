/**
 * member-wa-space-icons.js v3.1
 * v3.1: Backward-compat fuer SVG-Icon-Keys (Lucide) zusaetzlich zu Emojis
 * v3.0: Minimal: Fixt nur Content-Panel Header
 */
(function(){
'use strict';

var obs = new MutationObserver(function(){
    if(location.pathname !== '/dashboard') return;
    var cache = window._waSpacesCache;
    if(!cache || !cache.length) return;

    var head = document.querySelector('.wa-ct-head');
    if(!head || head.dataset.spf) return;

    var avEl = head.querySelector('.wa-ct-head-av');
    var nameEl = head.querySelector('.wa-ct-head-name');
    if(!avEl || !nameEl) return;

    var cur = avEl.textContent.trim();
    if(cur !== 'undefined' && cur !== '\uD83C\uDF10' && cur !== '' && cur.length > 0 && !avEl.innerHTML.includes('undefined')) return;

    var name = nameEl.textContent.trim();
    var sp = cache.find(function(s){ return s.name === name; });
    if(!sp) return;

    head.dataset.spf = '1';
    if(sp.image_url){
        avEl.innerHTML = '<img src="'+H.esc(sp.image_url)+'" style="width:40px;height:40px;border-radius:12px;object-fit:cover">';
    } else {
        var col = sp.color || '#6366F1';
        avEl.style.background = col + '14';
        avEl.style.display = 'flex';
        avEl.style.alignItems = 'center';
        avEl.style.justifyContent = 'center';
        if(typeof Icons !== 'undefined' && Icons[sp.icon]){
            avEl.innerHTML = '<span class="icon" style="width:22px;height:22px;display:inline-flex;color:'+col+'">'+Icons[sp.icon]+'</span>';
        } else {
            avEl.style.fontSize = '22px';
            avEl.innerHTML = sp.icon || '&#128172;';
        }
    }
});
obs.observe(document.body, {childList:true, subtree:true});

})();
