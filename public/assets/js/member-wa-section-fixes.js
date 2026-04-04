/**
 * member-wa-section-fixes.js v1.0
 * Fix 1: Space-Icons in Kanaele-Liste — ersetzt Globe mit echtem Icon
 * Fix 2: Engage-Widget blockieren bei aktiver Section
 */
(function(){
'use strict';

/* ══════ Fix 1: Space-Icons in Kanaele-Sidebar ══════ */
var _spacesCache = null;

function cacheSpaces(){
    if(_spacesCache) return;
    if(typeof API === 'undefined') return;
    API.get('/spaces').then(function(r){
        _spacesCache = (r && r.spaces) ? r.spaces : [];
    }).catch(function(){});
}

function fixSpaceIcons(){
    if(!_spacesCache || !_spacesCache.length) return;
    var items = document.querySelectorAll('#wa-items .wa-it[data-id^="sp-"]');
    if(!items.length) return;

    items.forEach(function(el){
        var sid = el.dataset.id.replace('sp-', '');
        var sp = _spacesCache.find(function(s){ return '' + s.id === sid; });
        if(!sp) return;
        var av = el.querySelector('.wa-it-av');
        if(!av || av.dataset.iconFixed) return;
        av.dataset.iconFixed = '1';

        if(sp.image_url){
            av.innerHTML = '<img src="' + H.esc(sp.image_url) + '" style="width:100%;height:100%;object-fit:cover;border-radius:12px">';
        } else {
            var col = sp.color || '#6366F1';
            av.style.background = col + '15';
            av.style.borderRadius = '12px';
            av.style.fontSize = '20px';
            av.style.display = 'flex';
            av.style.alignItems = 'center';
            av.style.justifyContent = 'center';
            av.innerHTML = sp.icon || '&#128172;';
        }
    });
}

/* ══════ Fix 2: Engage-Widget nur bei echtem Welcome ══════ */
function blockEngageOnSections(){
    var w = document.getElementById('wa-welcome');
    if(!w) return;
    var p = w.querySelector('p');
    if(!p) return;
    var txt = p.textContent || '';

    /* Platzhalter-Text = Section wurde gewechselt, KEIN Engage anzeigen */
    if(txt.indexOf('hle eine Community') !== -1 || txt.indexOf('starte einen Chat') !== -1){
        w.dataset.sectionPlaceholder = '1';
    }
}

/* ══════ Observer + Interval ══════ */
var _obs = new MutationObserver(function(muts){
    if(location.pathname !== '/dashboard') return;
    muts.forEach(function(m){ m.addedNodes.forEach(function(n){
        if(n.nodeType !== 1) return;

        /* Fix 2: Welcome-Platzhalter markieren */
        var wel = (n.id === 'wa-welcome') ? n : (n.querySelector ? n.querySelector('#wa-welcome') : null);
        if(wel) setTimeout(blockEngageOnSections, 10);

        /* Fix 1: Space-Icons nach Render korrigieren */
        if(n.classList && n.classList.contains('wa-it') && n.dataset.id && n.dataset.id.indexOf('sp-') === 0){
            setTimeout(fixSpaceIcons, 50);
        }
    });});
});
_obs.observe(document.body, {childList: true, subtree: true});

/* Periodisch Icons fixen (fuer initiales Laden) */
setInterval(function(){
    if(location.pathname !== '/dashboard') return;
    if(!_spacesCache) cacheSpaces();
    fixSpaceIcons();
}, 800);

/* Cache Spaces beim Dashboard-Laden */
var _lastP = '';
setInterval(function(){
    if(location.pathname === '/dashboard' && _lastP !== '/dashboard'){
        _spacesCache = null;
        cacheSpaces();
    }
    _lastP = location.pathname;
}, 500);

})();
