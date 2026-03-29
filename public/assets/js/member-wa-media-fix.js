/**
 * member-wa-media-fix.js v1.0
 * Fix: Settings-Men\u00fc "Medien" Klick ruft WaDash.switchSection auf
 * statt der lokalen Funktion (die bei media sofort returnt).
 */
(function(){
'use strict';

// Warte bis Settings gerendert wird, dann ersetze den Klick-Handler
var _obs = new MutationObserver(function(){
    var mediaBtn = document.querySelector('[data-act="media"]');
    if(!mediaBtn || mediaBtn._mediaFixed) return;
    mediaBtn._mediaFixed = true;

    // Neuen Click-Handler (Capture) der den alten verhindert
    mediaBtn.addEventListener('click', function(e){
        e.stopImmediatePropagation();
        if(window.WaDash && WaDash.switchSection){
            WaDash.switchSection('media');
        }
    }, true);
});

// Nur auf /dashboard aktiv
var _iv = setInterval(function(){
    if(location.pathname !== '/dashboard') return;
    var items = document.getElementById('wa-items');
    if(!items) return;
    _obs.observe(items, {childList:true, subtree:true});
    clearInterval(_iv);
}, 500);
})();
