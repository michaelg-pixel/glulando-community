/**
 * glulando — Admin Home Community Subdomain-Link & Copy v1.2
 * v1.2 (20260505): URL zeigt jetzt direkt auf /register (Member-Registrierung).
 *                  Beim Teilen des Links landen User sofort auf der Anmelde-
 *                  seite, nicht auf dem Login-Formular.
 * v1.1: Bugfixes — API-Retry-Backoff, H.esc fuer sub, Doppelaufruf weg, aria-label
 * v1.0: Initial
 *
 * Zeigt pro Community einen kopierbaren Subdomain-Link an.
 * URL-Format: https://{subdomain}.glulando.de/register  (direkt zur Member-Registrierung)
 * Targets:
 *   - Sidebar-Liste (#ask-com-list .ask-com)
 *   - Mobile Bottom-Sheet (#ahcm-sheet .ahcm-item)
 */
(function(){
'use strict';

var BASE = '.glulando.de';
var REG_PATH = '/register';
var _cache = {};       // webapp_id -> subdomain
var _loading = false;
var _loaded = false;
var _failCount = 0;
var _backoffUntil = 0;
var MAX_FAILS = 3;

function esc(s){
    if (typeof H !== 'undefined' && H.esc) return H.esc(s);
    return String(s == null ? '' : s).replace(/[&<>"']/g, function(c){
        return ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'})[c];
    });
}

function loadCache(cb){
    if (_loaded){ cb && cb(); return; }
    if (_loading) return;
    if (_failCount >= MAX_FAILS && Date.now() < _backoffUntil) return;
    if (typeof API === 'undefined' || !API.get) return;
    _loading = true;
    API.get('/admin/communities').then(function(data){
        var coms = (data && data.communities) || [];
        coms.forEach(function(c){ if (c && c.subdomain) _cache[c.id] = c.subdomain; });
        _loaded = true;
        _loading = false;
        _failCount = 0;
        cb && cb();
    }).catch(function(){
        _loading = false;
        _failCount++;
        // Exponential-ish Backoff: 5s, 30s, 5min, dann stop
        var waits = [5000, 30000, 300000];
        var w = waits[Math.min(_failCount - 1, waits.length - 1)];
        _backoffUntil = Date.now() + w;
    });
}

function urlOf(sub){ return 'https://' + sub + BASE + REG_PATH; }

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
    var safeSub = esc(sub);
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
        safeSub + BASE + REG_PATH + '</span>' +
        '<button type="button" class="ahcl-btn" aria-label="Community-Link kopieren" style="padding:5px 11px;border-radius:6px;border:none;background:#6366f1;color:#fff;font-size:11px;font-weight:600;cursor:pointer;flex-shrink:0;-webkit-tap-highlight-color:transparent;line-height:1">Kopieren</button>';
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
    // Sidebar-Item: zweites Kind hat flex:1 inline
    var info = item.querySelector('div[style*="flex:1"]');
    if (info) return info;
    // Mobile Sheet
    return item.querySelector('.ahcm-info');
}

function enrichItems(rootSel, itemSel, idAttr){
    var root = document.querySelector(rootSel);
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

function enrichAll(){
    enrichItems('#ask-com-list', '.ask-com', 'data-wid');
    enrichItems('#ahcm-sheet', '.ahcm-item', 'data-id');
}

function tick(){
    if (location.pathname !== '/admin/home') return;
    if (_loaded){ enrichAll(); return; }
    loadCache(enrichAll);
}

new MutationObserver(function(){
    if (location.pathname === '/admin/home') tick();
}).observe(document.body, {childList:true, subtree:true});

setInterval(function(){
    if (location.pathname === '/admin/home') tick();
}, 700);

window.addEventListener('community-switch', function(){
    _cache = {}; _loaded = false; _loading = false;
    _failCount = 0; _backoffUntil = 0;
    setTimeout(tick, 300);
});

setTimeout(tick, 500);

})();
