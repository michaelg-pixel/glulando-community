/**
 * community-avatar-userid-patch.js v1.1
 * Mappt data-author-id (wfc-card) → data-user-id auf .wfc-head,
 * damit member-perks-display.js Badge (Top-Contributor/Streak-King)
 * und Avatar-Frame (Gold/Blau) korrekt rendert.
 *
 * v1.1: data-user-id wandert von .wfc-av nach .wfc-head, weil das Badge
 *       in .wfc-name (Geschwister) angezeigt werden muss, was beim alten
 *       Selektor außerhalb des [data-user-id]-Knotens lag.
 *       Zusätzlich werden data-perk-slot-Marker gesetzt, die
 *       member-perks-display.js als primäre Selektoren verwendet
 *       — dadurch keine Änderung in der Display-Datei nötig.
 */
(function(){
'use strict';

function patch(){
    document.querySelectorAll('.wfc-card[data-author-id]').forEach(function(card){
        var head = card.querySelector('.wfc-head');
        if(!head) return;
        var uid = card.getAttribute('data-author-id');
        if(!uid) return;

        // data-user-id auf .wfc-head (statt .wfc-av) damit Badge + Frame gefunden werden
        if(!head.hasAttribute('data-user-id')){
            head.setAttribute('data-user-id', uid);
        }

        // Avatar-Slot für Frame-Rendering
        var av = head.querySelector('.wfc-av');
        if(av && !av.hasAttribute('data-perk-slot')){
            av.setAttribute('data-perk-slot', 'avatar');
        }

        // Username-Slot für Badge-Rendering
        var nameEl = head.querySelector('.wfc-name');
        if(nameEl && !nameEl.hasAttribute('data-perk-slot')){
            nameEl.setAttribute('data-perk-slot', 'username');
        }

        // Backwards-Compat: alte data-user-id auf .wfc-av entfernen,
        // damit member-perks-display nicht zwei Knoten pro Karte verarbeitet
        if(av && av.hasAttribute('data-user-id')){
            av.removeAttribute('data-user-id');
            av.removeAttribute('data-perk-applied');
        }
    });
}

// Initial + periodisch (SPA-Reloads, Pagination, Load-More)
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
