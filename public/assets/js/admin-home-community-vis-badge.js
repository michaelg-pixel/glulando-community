/**
 * admin-home-community-vis-badge.js v1.0
 * Patches community list cards to show visibility badge + click handler
 * Loads after admin-home-communities.js
 */
(function(){
'use strict';

var VIS_MAP = {
    public:  {ico:'\uD83C\uDF0D', label:'\u00D6ffentlich', color:'#22c55e'},
    paid:    {ico:'\uD83D\uDCB0', label:'Kostenpflichtig', color:'#f59e0b'},
    secret:  {ico:'\uD83D\uDD12', label:'Geheim',          color:'#ef4444'}
};

/* Observe community panel re-renders and inject badges */
var obs = new MutationObserver(function(){
    var list = document.getElementById('ahc-list');
    if (!list) return;
    var items = list.querySelectorAll('.ahc-item:not([data-vis-patched])');
    if (!items.length) return;
    items.forEach(patchItem);
});
obs.observe(document.body, {childList:true, subtree:true});

function patchItem(el) {
    el.setAttribute('data-vis-patched','1');
    var wid = parseInt(el.dataset.id);
    if (!wid) return;

    /* Find community data from global reload function */
    var coms = [];
    try {
        var listEl = document.getElementById('ahc-list');
        if (listEl && typeof window.__ahcGetActive === 'function') {
            /* Access communities via API cache — do a quick GET */
            fetchVisibility(wid, el);
        }
    } catch(e){}
}

async function fetchVisibility(wid, el) {
    try {
        var data = await API.get('/admin/communities/' + wid);
        var vis = data?.community?.visibility || 'public';
        var subdomain = data?.community?.subdomain || '';
        injectBadge(el, wid, vis, subdomain);
    } catch(e){}
}

function injectBadge(el, wid, vis, subdomain) {
    if (el.querySelector('.ahcv-badge')) return;
    var v = VIS_MAP[vis] || VIS_MAP.public;
    var badge = document.createElement('div');
    badge.className = 'ahcv-badge';
    badge.title = 'Sichtbarkeit: ' + v.label + ' \u2013 Klicken zum \u00C4ndern';
    badge.style.cssText = 'display:inline-flex;align-items:center;gap:3px;padding:2px 8px;border-radius:8px;font-size:10px;font-weight:600;cursor:pointer;background:' + v.color + '15;color:' + v.color + ';margin-top:3px;transition:opacity .15s';
    badge.innerHTML = v.ico + ' ' + v.label;

    badge.addEventListener('click', function(e){
        e.stopPropagation();
        if (typeof window.__ahcOpenVisibility === 'function') {
            window.__ahcOpenVisibility(wid, vis, subdomain, function(newVis){
                /* Update badge in-place */
                var nv = VIS_MAP[newVis] || VIS_MAP.public;
                badge.style.background = nv.color + '15';
                badge.style.color = nv.color;
                badge.innerHTML = nv.ico + ' ' + nv.label;
                badge.title = 'Sichtbarkeit: ' + nv.label + ' \u2013 Klicken zum \u00C4ndern';
                vis = newVis;
            });
        }
    });

    /* Insert after meta line */
    var meta = el.querySelector('.ahc-meta');
    if (meta) meta.parentNode.insertBefore(badge, meta.nextSibling);
}
})();
