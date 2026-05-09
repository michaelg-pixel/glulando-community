/**
 * community-widgets-member-lock-patch.js v1.0
 *
 * Defense-in-Depth: Member duerfen Community-Widgets (Affiliate-Karussell,
 * Bestseller, Empfehlung des Tages etc.) NICHT entfernen oder verschieben.
 *
 * Die Hauptdatei rendert das X-Kreuz bereits nur fuer Admins, aber wir
 * sichern das per CSS + MutationObserver zusaetzlich ab — falls eine
 * Race-Condition (State.user noch nicht gesetzt) oder ein anderer Patch
 * das Kreuz dennoch ins DOM bringt.
 *
 * Eigene User-Widgets (data-rm-user) bleiben unangetastet — die darf
 * der User entfernen, sind ja seine eigenen.
 */
(function(){
'use strict';

var CSS_ID = 'cw-mlock-css';

function isAdminLike(){
    if(typeof State === 'undefined' || !State.user) return false;
    var r = State.user.role || '';
    return r === 'admin' || r === 'superadmin' || r === 'owner';
}

function injectCSS(){
    if(document.getElementById(CSS_ID)) return;
    var s = document.createElement('style');
    s.id = CSS_ID;
    // Greift nur wenn body NICHT die Admin-Klasse hat
    s.textContent = [
        'body:not(.cw-is-admin) .cw-card[data-w-kind="cmty"] .cw-rm[data-rm-cmty],',
        'body:not(.cw-is-admin) .cw-card[data-w-kind="cmty"] .cw-h-handle{',
        '  display:none !important;',
        '}',
        'body:not(.cw-is-admin) .cw-card[data-w-kind="cmty"]{cursor:default !important}'
    ].join('\n');
    document.head.appendChild(s);
}

function syncBodyFlag(){
    var b = document.body;
    if(!b) return;
    if(isAdminLike()) b.classList.add('cw-is-admin');
    else b.classList.remove('cw-is-admin');
}

function hardenCards(root){
    if(!root || isAdminLike()) return;
    var cards = root.querySelectorAll('.cw-card[data-w-kind="cmty"]');
    cards.forEach(function(card){
        // Drag deaktivieren
        if(card.getAttribute('draggable') === 'true'){
            card.setAttribute('draggable', 'false');
        }
        // X-Kreuz physisch entfernen falls vorhanden
        var rm = card.querySelector('.cw-rm[data-rm-cmty]');
        if(rm) rm.remove();
        // Drag-Handle entfernen
        var hd = card.querySelector('.cw-h-handle');
        if(hd) hd.remove();
        // Leere Action-Container raus
        var ac = card.querySelector('.cw-h-actions');
        if(ac && !ac.children.length) ac.remove();
    });
}

function tick(){
    injectCSS();
    syncBodyFlag();
    if(isAdminLike()) return;
    ['cw-wrap','cw-dash-col','cw-drawer'].forEach(function(id){
        hardenCards(document.getElementById(id));
    });
}

function observe(){
    if(document.body && !document.body.__cwMlockObs){
        var obs = new MutationObserver(function(){ tick(); });
        obs.observe(document.body, {childList: true, subtree: true});
        document.body.__cwMlockObs = true;
    }
}

if(document.readyState === 'loading'){
    document.addEventListener('DOMContentLoaded', function(){ tick(); observe(); });
} else {
    tick(); observe();
}
// Sicherheitsnetz: alle 2s nochmal pruefen (Login-State kann sich aendern)
setInterval(tick, 2000);
})();
