/**
 * glulando — Admin Home Community Subdomain-Link & Copy v1.0
 * Zeigt pro Community einen kopierbaren Subdomain-Link an.
 * URL-Format: https://{subdomain}.glulando.de  (Member-Login/Registrierung)
 * Targets:
 *   - Sidebar-Liste (#ask-com-list .ask-com)
 *   - Mobile Bottom-Sheet (#ahcm-sheet .ahcm-item)
 * Nicht-invasiv: andere Patches werden nicht angefasst.
 */
(function(){
'use strict';

var BASE = '.glulando.de';
var _cache = {};       // webapp_id -> subdomain
var _loading = false;
var _loaded = false;

function loadCache(cb){
    if (_loaded){ cb && cb(); return; }
    if (_loading) return;
    if (typeof API === 'undefined' || !API.get) return;
    _loading = true;
    API.get('/admin/communities').then(function(data){
        var coms = (data && data.communities) || [];
        coms.forEach(function(c){ if (c && c.subdomain) _cache[c.id] = c.subdomain; });
        _loaded = true;
        _loading = false;
        cb && cb();
    }).catch(function(){ _loading = false; });
}

function urlOf(sub){ return 'https://' + sub + BASE; }

function copyText(text){
    if (navigator.clipboard && navigator.clipboard.writeText){
        return navigator.clipboard.writeText(text);
    }
    return new Promise(function(resolve, reject){
        try {
            var ta = document.createElement('textarea');
            ta.value = text;
            ta.style.cssText = 'position:fixed;top:-9999px;left:-9999px;opacity:0';
            document.body.appendChild(ta);
            ta.select();
            document.execCommand('copy');
            document.body.removeChild(ta);
            resolve();
        } catch(e){ reject(e); }
    });
}

function buildRow(sub){
    var url = urlOf(sub);
    var row = document.createElement('div');
    row.className = 'ahcl-row';
    row.style.cssText = [
        'display:flex;align-items:center;gap:6px;margin-top:6px',
        'padding:6px 8px;border-radius:8px',
        'background:rgba(99,102,241,.08);border:1px solid rgba(99,102,241,.18)',
        'font-size:11px;-webkit-tap-highlight-color:transparent'
    ].join(';');
    row.innerHTML =
        '<span style="opacity:.65;flex-shrink:0;font-size:11px">\uD83D\uDD17</span>' +
        '<span class="ahcl-url" style="flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;color:#6366f1;font-weight:600">' +
        sub + BASE + '</span>' +
        '<button type="button" class="ahcl-btn" style="padding:5px 11px;border-radius:6px;border:none;background:#6366f1;color:#fff;font-size:11px;font-weight:600;cursor:pointer;flex-shrink:0;-webkit-tap-highlight-color:transparent;line-height:1">Kopieren</button>';
    row.addEventListener('click', function(e){ e.stopPropagation(); });
    var btn = row.querySelector('.ahcl-btn');
    btn.addEventListener('click', function(e){
        e.stopPropagation();
        copyText(url).then(function(){
            if (typeof Toast !== 'undefined') Toast.success('Link kopiert');
            var orig = btn.textContent;
            btn.textContent = '\u2713 Kopiert';
            btn.style.background = '#22c55e';
            setTimeout(function(){
                btn.textContent = orig;
                btn.style.background = '#6366f1';
            }, 1400);
        }).catch(function(){
            if (typeof Toast !== 'undefined') Toast.error('Kopieren fehlgeschlagen');
        });
    });
    return row;
}

function getInfoEl(item){
    // Sidebar-Item: zweites Kind hat flex:1
    var info = item.querySelector('div[style*="flex:1"]');
    if (info) return info;
    // Mobile Sheet
    return item.querySelector('.ahcm-info');
}

function enrichItems(selectorRoot, itemSel, idAttr){
    var root = typeof selectorRoot === 'string' ? document.querySelector(selectorRoot) : selectorRoot;
    if (!root) return;
    var items = root.querySelectorAll(itemSel);
    if (!items.length) return;
    items.forEach(function(item){
        if (item.querySelector('.ahcl-row')) return;
        var id = parseInt(item.getAttribute(idAttr));
        if (!id) return;
        var sub = _cache[id];
        if (!sub) return;
        var info = getInfoEl(item);
        if (!info) return;
        info.appendChild(buildRow(sub));
    });
}

function tick(){
    if (location.pathname !== '/admin/home') return;
    loadCache(function(){
        enrichItems('#ask-com-list', '.ask-com', 'data-wid');
        enrichItems('#ahcm-sheet', '.ahcm-item', 'data-id');
    });
    // Wenn Cache schon da: sofort enrichen
    if (_loaded){
        enrichItems('#ask-com-list', '.ask-com', 'data-wid');
        enrichItems('#ahcm-sheet', '.ahcm-item', 'data-id');
    }
}

new MutationObserver(function(){
    if (location.pathname === '/admin/home') tick();
}).observe(document.body, {childList:true, subtree:true});

setInterval(function(){
    if (location.pathname === '/admin/home') tick();
}, 700);

window.addEventListener('community-switch', function(){
    _cache = {}; _loaded = false; _loading = false;
    setTimeout(tick, 300);
});

setTimeout(tick, 500);

})();
