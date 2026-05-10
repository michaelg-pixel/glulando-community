/**
 * community-avatar-userid-patch.js v1.0
 * Mappt data-author-id (wfc-card) → data-user-id (wfc-av),
 * damit member-perks-display.js den goldenen Avatar-Rahmen findet.
 *
 * Problem: renderCard() setzt data-author-id auf .wfc-card,
 * aber member-perks-display.js sucht [data-user-id].
 * Fix: .wfc-av bekommt data-user-id aus dem parent .wfc-card.
 */
(function(){
'use strict';

function patch(){
    document.querySelectorAll('.wfc-card[data-author-id] .wfc-av:not([data-user-id])').forEach(function(av){
        var card = av.closest('.wfc-card');
        var uid = card && card.getAttribute('data-author-id');
        if(uid) av.setAttribute('data-user-id', uid);
    });
}

// Initial + periodisch (SPA-Reloads, Pagination)
setInterval(patch, 1000);

// Auch nach Feed-Load sofort patchen
if(typeof window.API !== 'undefined' && window.API.get){
    var orig = window.API.get;
    window.API.get = function(){
        var p = orig.apply(this, arguments);
        var url = String(arguments[0]||'');
        if(url.indexOf('/feed') !== -1 || url.indexOf('/spaces/') !== -1){
            Promise.resolve(p).then(function(){ setTimeout(patch, 200); });
        }
        return p;
    };
}

})();
