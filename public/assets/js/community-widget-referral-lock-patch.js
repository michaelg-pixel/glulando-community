/**
 * community-widget-referral-lock-patch.js v1.0
 *
 * "Mein Werbelink" (my_referral) ist ein festes Widget und darf vom Member
 * nicht entfernt werden - es wird u.a. in der Willkommens-Tour gezeigt und
 * ist zentral fuer das Referral-Wachstum.
 *
 * Backend: UserWidgetController v1.9 (LOCKED_WIDGETS) blockt DELETE + is_active=0
 * und reaktiviert bereits entfernte Widgets.
 * Frontend (dieser Patch): X-Button + Drag-Handle entfernen, Stift entfernen
 * (Widget hat keine Einstellungen), stattdessen dezentes Schloss-Icon.
 *
 * Additiv - community-widgets-sidebar.js bleibt unveraendert.
 * Erkennung ueber den vom Renderer gesetzten Anker .cw-edit[data-type].
 */
(function(){
'use strict';

var CSS_ID = 'cw-reflock-css';
var LOCKED = ['my_referral'];

function injectCSS(){
    if(document.getElementById(CSS_ID)) return;
    var s = document.createElement('style');
    s.id = CSS_ID;
    s.textContent = [
        '.cw-card[data-w-locked="1"] .cw-rm,',
        '.cw-card[data-w-locked="1"] .cw-edit,',
        '.cw-card[data-w-locked="1"] .cw-h-handle{display:none !important}',
        '.cw-card[data-w-locked="1"]{cursor:default !important}',
        '.cw-lock-ico{font-size:11px;color:#cbd5e1;padding:2px 4px;line-height:1;cursor:default}',
        'body.dark .cw-lock-ico{color:#8696a0}'
    ].join('\n');
    document.head.appendChild(s);
}

function harden(root){
    if(!root) return;
    var cards = root.querySelectorAll('.cw-card[data-w-kind="user"]');
    for(var i = 0; i < cards.length; i++){
        var card = cards[i];
        if(card.getAttribute('data-w-locked') === '1'){
            if(!card.querySelector('.cw-lock-ico')) addLockIcon(card);
            continue;
        }
        var edit = card.querySelector('.cw-edit[data-type]');
        if(!edit) continue;
        if(LOCKED.indexOf(edit.getAttribute('data-type')) < 0) continue;

        card.setAttribute('data-w-locked', '1');
        card.setAttribute('draggable', 'false');

        var rm = card.querySelector('.cw-rm');
        if(rm) rm.remove();
        edit.remove();
        var hd = card.querySelector('.cw-h-handle');
        if(hd) hd.remove();
        addLockIcon(card);
    }
}

function addLockIcon(card){
    var box = card.querySelector('.cw-h-actions');
    if(!box) return;
    if(box.querySelector('.cw-lock-ico')) return;
    var sp = document.createElement('span');
    sp.className = 'cw-lock-ico';
    sp.title = 'Dein Werbelink bleibt dauerhaft sichtbar';
    sp.textContent = '\uD83D\uDD12';
    box.appendChild(sp);
}

function tick(){
    injectCSS();
    ['cw-wrap','cw-dash-col','cw-drawer'].forEach(function(id){
        harden(document.getElementById(id));
    });
}

if(document.readyState === 'loading'){
    document.addEventListener('DOMContentLoaded', tick);
} else {
    tick();
}
setInterval(tick, 1200);

})();
