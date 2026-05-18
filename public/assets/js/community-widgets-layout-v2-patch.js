/**
 * community-widgets-layout-v2-patch.js v1.3
 *
 * v1.3: setInterval(1s) raus -> nur noch bei resize + initial.
 *       Vorher tickte tick() jede Sekunde und setzte style.width neu auf
 *       cw-dash-col / cw-wrap / wa-list. Wenn window.innerWidth zwischen
 *       Ticks schwankt (Scrollbar appear/disappear bei Bild-Load), wechselt
 *       targetWidth -> Layout-Shift -> Widget springt.
 * v1.2: Direct-Style-Setting + Console-Logging + MutationObserver fuer Re-Render.
 * v1.1: !important CSS
 * v1.0: Erste Version
 *
 * Aufgaben:
 *  1) Rechte Widget-Sidebar breiter (340px+) -> Feed bekommt mehr Platz
 *  2) Linke Liste (.wa-list) etwas schmaler bei grossen Screens
 *  3) Member: kein Drag&Drop (Reihenfolge entscheidet Admin global)
 *  4) Member: about_admin Widget ausblenden (Coach-Widget irrelevant)
 */
(function(){
'use strict';

var LOG_TAG = '[cwlv2]';

function isAdmin(){
    return typeof State !== 'undefined' && State.user
        && (State.user.role === 'admin' || State.user.role === 'superadmin');
}

function applyWidthsDirectly(){
    var w = window.innerWidth || document.documentElement.clientWidth;
    if(w < 1280) return;

    var targetWidth = 340;
    if(w >= 1700) targetWidth = 380;
    else if(w >= 1440) targetWidth = 360;

    var col = document.getElementById('cw-dash-col');
    if(col){
        col.style.width = targetWidth + 'px';
        col.style.minWidth = targetWidth + 'px';
        col.style.maxWidth = targetWidth + 'px';
        col.style.flexShrink = '0';
        col.style.padding = '14px 14px 80px';
    }

    var wrap = document.getElementById('cw-wrap');
    if(wrap){
        wrap.style.width = targetWidth + 'px';
        wrap.style.right = '20px';
    }

    var list = document.querySelector('.wa-list');
    if(list && document.body.dataset.cwPinned === '1'){
        var listW = Math.max(260, Math.min(320, w * 0.20));
        list.style.width = listW + 'px';
        list.style.minWidth = listW + 'px';
        list.style.flexShrink = '0';
    }

    var ct = document.querySelector('.wa-ct');
    if(ct && document.body.dataset.cwPinned === '1'){
        ct.style.flex = '1 1 0';
        ct.style.minWidth = '0';
        ct.style.maxWidth = 'none';
    }
}

function hideCoachWidget(){
    if(isAdmin()) return;
    var cards = document.querySelectorAll('#cw-dash-col .cw-card, #cw-wrap .cw-card');
    for(var i = 0; i < cards.length; i++){
        var c = cards[i];
        var hasCoach = false;
        var divs = c.querySelectorAll('div');
        for(var j = 0; j < divs.length; j++){
            if(divs[j].textContent && divs[j].textContent.trim() === 'Coach'){
                hasCoach = true; break;
            }
        }
        if(hasCoach){
            c.style.display = 'none';
        }
    }
}

function stripDraggable(){
    if(isAdmin()) return;
    var nodes = document.querySelectorAll('.cw-card[draggable="true"]');
    for(var i = 0; i < nodes.length; i++){
        nodes[i].setAttribute('draggable', 'false');
        nodes[i].style.cursor = 'default';
    }
    var handles = document.querySelectorAll('.cw-h-handle');
    for(var k = 0; k < handles.length; k++){
        handles[k].style.display = 'none';
    }
}

function patchAPI(){
    if(typeof API === 'undefined' || !API.get || API._cwlv2_patched) return;
    var orig = API.get.bind(API);
    API.get = function(path){
        return orig(path).then(function(r){
            try{
                if(!isAdmin()
                    && typeof path === 'string'
                    && path.indexOf('/community/widgets') === 0
                    && r && Array.isArray(r.widgets)){
                    r.widgets = r.widgets.filter(function(w){
                        return w && w.type !== 'about_admin';
                    });
                }
            }catch(e){}
            return r;
        });
    };
    API._cwlv2_patched = true;
    console.log(LOG_TAG, 'API.get patched');
}

function markBody(){
    if(!document.body) return;
    if(isAdmin()) document.body.classList.add('cwlv2-admin');
    else document.body.classList.remove('cwlv2-admin');
}

function tick(){
    markBody();
    applyWidthsDirectly();
    hideCoachWidget();
    stripDraggable();
}

/**
 * v1.3: MutationObserver auf wa-shell/body -> bei Sidebar-Re-Render
 *       laeuft tick() einmalig statt im 1s-Intervall.
 *       Idempotent: gleiche Style-Werte werden nicht visuell sichtbar.
 */
var _tickScheduled = false;
function scheduleTick(){
    if(_tickScheduled) return;
    _tickScheduled = true;
    var raf = window.requestAnimationFrame || function(cb){ return setTimeout(cb, 16); };
    raf(function(){
        _tickScheduled = false;
        tick();
    });
}

function init(){
    console.log(LOG_TAG, 'init v1.3', { admin: isAdmin(), width: window.innerWidth });
    patchAPI();
    tick();
    window.addEventListener('resize', scheduleTick);

    // Beobachte Sidebar-Container fuer Re-Renders (z.B. attachToPage, refreshAll)
    try{
        var obs = new MutationObserver(scheduleTick);
        obs.observe(document.body, { childList: true, subtree: false });
    }catch(e){}
}

if(document.readyState === 'loading'){
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}

})();
