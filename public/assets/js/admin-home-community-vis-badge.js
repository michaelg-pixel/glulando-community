/**
 * admin-home-community-vis-badge.js v2.0
 * v2.0 21.05.2026: Zielt jetzt auf die SICHTBARE Liste #ask-com-list .ask-com
 *      (data-wid) + Mobile-Sheet #ahcm-sheet .ahcm-item — vorher #ahc-list
 *      .ahc-item, das in der aktuellen UI nicht gerendert wird (Badge war
 *      unsichtbar). Visibility + Subdomain kommen aus EINEM
 *      /admin/communities-Call (gecached). Klick oeffnet __ahcOpenVisibility
 *      (jetzt inkl. Payment-Feldern fuer kostenpflichtige Communities).
 * v1.0: Initial
 */
(function(){
'use strict';

var VIS_MAP = {
    public:  {ico:'\uD83C\uDF0D', label:'\u00D6ffentlich', color:'#22c55e'},
    paid:    {ico:'\uD83D\uDCB0', label:'Kostenpflichtig', color:'#f59e0b'},
    secret:  {ico:'\uD83D\uDD12', label:'Geheim',          color:'#ef4444'}
};

var _cache = {};   // id -> {visibility, subdomain}
var _loaded = false, _loading = false, _fail = 0, _backoff = 0;

function loadCache(cb){
    if (_loaded) { cb && cb(); return; }
    if (_loading) return;
    if (_fail >= 3 && Date.now() < _backoff) return;
    if (typeof API === 'undefined' || !API.get) return;
    _loading = true;
    API.get('/admin/communities').then(function(d){
        ((d && d.communities) || []).forEach(function(c){
            if (c) _cache[c.id] = { visibility: c.visibility || 'public', subdomain: c.subdomain || '' };
        });
        _loaded = true; _loading = false; _fail = 0;
        cb && cb();
    }).catch(function(){
        _loading = false; _fail++;
        _backoff = Date.now() + [5000, 30000, 300000][Math.min(_fail - 1, 2)];
    });
}

function getInfoEl(item){
    var info = item.querySelector('div[style*="flex:1"]');
    if (info) return info;
    return item.querySelector('.ahcm-info');
}

function buildBadge(id, vis, subdomain){
    var v = VIS_MAP[vis] || VIS_MAP.public;
    var b = document.createElement('div');
    b.className = 'ahcv-badge';
    b.setAttribute('data-vis', vis);
    b.title = 'Sichtbarkeit: ' + v.label + ' \u2013 Klicken zum \u00C4ndern';
    b.style.cssText = 'display:inline-flex;align-items:center;gap:3px;margin-top:6px;padding:4px 9px;border-radius:8px;font-size:11px;font-weight:600;cursor:pointer;background:' + v.color + '15;color:' + v.color + ';transition:opacity .15s;-webkit-tap-highlight-color:transparent';
    b.innerHTML = v.ico + ' ' + v.label;
    b.addEventListener('click', function(e){
        e.stopPropagation();
        if (typeof window.__ahcOpenVisibility !== 'function') return;
        window.__ahcOpenVisibility(id, b.getAttribute('data-vis'), subdomain, function(newVis){
            var nv = VIS_MAP[newVis] || VIS_MAP.public;
            b.setAttribute('data-vis', newVis);
            b.style.background = nv.color + '15';
            b.style.color = nv.color;
            b.innerHTML = nv.ico + ' ' + nv.label;
            b.title = 'Sichtbarkeit: ' + nv.label + ' \u2013 Klicken zum \u00C4ndern';
            _cache[id] = { visibility: newVis, subdomain: subdomain };
        });
    });
    return b;
}

function enrich(rootSel, itemSel, idAttr){
    var root = document.querySelector(rootSel);
    if (!root) return;
    root.querySelectorAll(itemSel).forEach(function(item){
        if (item.querySelector('.ahcv-badge')) return;
        var id = parseInt(item.getAttribute(idAttr));
        if (!id || !_cache[id]) return;
        var info = getInfoEl(item);
        if (!info) return;
        var rec = _cache[id];
        var badge = buildBadge(id, rec.visibility, rec.subdomain);
        var link = info.querySelector('.ahcl-row');
        if (link) info.insertBefore(badge, link);
        else info.appendChild(badge);
    });
}

function enrichAll(){
    enrich('#ask-com-list', '.ask-com', 'data-wid');
    enrich('#ahcm-sheet', '.ahcm-item', 'data-id');
}

function tick(){
    if (location.pathname !== '/admin/home') return;
    if (_loaded) enrichAll();
    else loadCache(enrichAll);
}

new MutationObserver(function(){
    if (location.pathname === '/admin/home') tick();
}).observe(document.body, {childList:true, subtree:true});

setInterval(function(){ if (location.pathname === '/admin/home') tick(); }, 700);

window.addEventListener('community-switch', function(){
    _cache = {}; _loaded = false; _loading = false; _fail = 0; _backoff = 0;
    setTimeout(tick, 300);
});

setTimeout(tick, 500);
})();
