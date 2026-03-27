/**
 * member-no-credits-patch.js v1.0
 * Members zahlen keine Credits mehr fuer Community-Aktionen.
 * - Entfernt "Credits" aus Dashboard-Einstellungen
 * - Entfernt Credit-Kosten aus Upload-Menue
 * - Versteckt /credits Sidebar-Link fuer Members
 */
(function(){
'use strict';

// ═══ 1. Credits aus Dashboard-Settings entfernen ═══
var _lastPath = '';
setInterval(function(){
    if(location.pathname !== '/dashboard') return;
    // Credits-Item in Settings entfernen
    var items = document.querySelectorAll('[data-set="credits"], [data-nav="/credits"]');
    items.forEach(function(el){
        var role = (typeof State !== 'undefined' && State.user?.role) || 'member';
        if(role !== 'admin' && role !== 'superadmin') el.remove();
    });
}, 800);

// ═══ 2. /credits Route fuer Members blockieren ═══
if(typeof Router !== 'undefined'){
    var _origResolve = Router.resolve;
    Router.resolve = async function(){
        if(location.pathname === '/credits'){
            var role = (typeof State !== 'undefined' && State.user?.role) || 'member';
            if(role !== 'admin' && role !== 'superadmin'){
                Router.navigate('/dashboard', true);
                return;
            }
        }
        return _origResolve.apply(this, arguments);
    };
}

// ═══ 3. Upload-Menue: Keine Credit-Kosten anzeigen ═══
// Ueberschreibt getCost-Logik → alles 0 Credits
var _patchUpload = setInterval(function(){
    var menu = document.getElementById('wa-am');
    if(!menu) return;
    // Credit-Hinweise entfernen
    menu.querySelectorAll('.wa-am-item').forEach(function(it){
        it.classList.remove('wa-am-disabled');
        var costEl = it.querySelector('div[style*="667781"]');
        if(costEl && costEl.textContent.indexOf('Credit') !== -1) costEl.style.display = 'none';
    });
    // Balance-Leiste oben entfernen
    var bal = menu.querySelector('div[style*="border-bottom"]');
    if(bal && bal.textContent.indexOf('Guthaben') !== -1) bal.style.display = 'none';
}, 300);

// ═══ 4. Credit-Deduction API abfangen → Skip ═══
var _origPost = API.post;
API.post = function(path, body){
    if(path === '/credits/deduct'){
        var role = (typeof State !== 'undefined' && State.user?.role) || 'member';
        if(role !== 'admin' && role !== 'superadmin'){
            // Simuliere Success ohne API-Call
            return Promise.resolve({deducted: 0, balance: 999, feature_key: 'free'});
        }
    }
    return _origPost.apply(API, arguments);
};

// ═══ 5. Sidebar: /credits Link fuer Members verstecken ═══
var _sidebarPatch = setInterval(function(){
    var sidebar = document.querySelector('.sidebar-nav');
    if(!sidebar) return;
    var role = (typeof State !== 'undefined' && State.user?.role) || 'member';
    if(role === 'admin' || role === 'superadmin') return;
    var link = sidebar.querySelector('a[href="/credits"]');
    if(link) link.style.display = 'none';
}, 700);

})();
