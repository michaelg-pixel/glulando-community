/**
 * community-spaces-keep-list-patch.js v1.0
 *
 * Bug: Klick auf Space-Icon in der linken wa-rail (auf /dashboard) navigiert
 *      zu /spaces/{id} — dadurch verschwindet das gesamte Dashboard-Layout
 *      (wa-shell, Liste, etc.) und der User sieht nur das nackte Space-Feed.
 *
 * Fix: Auf /dashboard wird der Klick abgefangen. Statt Route-Navigation:
 *       1) Section auf 'channels' wechseln
 *       2) Den passenden Space-Eintrag in der Liste anklicken
 *      Damit bleibt das Layout erhalten, das Space-Feed wird im wa-ct gerendert.
 *
 * Auf anderen Routen (/feed, /community) bleibt das alte Verhalten erhalten.
 */
(function(){
'use strict';

function onDashboard(){ return location.pathname === '/dashboard'; }

document.addEventListener('click', function(e){
    if(!onDashboard()) return;

    var btn = e.target.closest('.csi-rail-btn[data-space-id]');
    if(!btn) return;

    var sid = btn.dataset.spaceId;
    if(!sid) return;

    // Originalen Listener (Router.navigate) blocken
    e.preventDefault();
    e.stopPropagation();
    if(typeof e.stopImmediatePropagation === 'function') e.stopImmediatePropagation();

    // 1) Section -> channels (dort werden alle Spaces als Liste gerendert)
    try{
        if(typeof WaDash !== 'undefined' && WaDash.switchSection){
            WaDash.switchSection('channels');
        }
    }catch(err){ /* fallback: weitermachen */ }

    // 2) Space-Eintrag in der Liste anklicken (renderChannels rendert mit data-id="sp-{id}")
    var tries = 0;
    var t = setInterval(function(){
        tries++;
        var item = document.querySelector('.wa-it[data-id="sp-' + sid + '"]');
        if(item){
            clearInterval(t);
            item.click();
        } else if(tries > 12){ // ~1.8s
            clearInterval(t);
        }
    }, 150);
}, true);

})();
