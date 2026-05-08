/**
 * community-widgets-layout-v2-patch.js v1.2
 *
 * v1.2: Direct-Style-Setting (umgeht CSS-Specificity-Probleme),
 *       Console-Logging zur Diagnose, MutationObserver fuer Re-Render.
 * v1.1: !important CSS
 * v1.0: Erste Version
 *
 * Aufgaben:
 *  1) Rechte Widget-Sidebar breiter (340px+) -> Feed bekommt mehr Platz
 *  2) Linke Liste (.wa-list) etwas schmaler bei grossen Screens
 *  3) Member: kein Drag&Drop (Reihenfolge entscheidet Admin global)
 *  4) Member: about_admin Widget ausblenden (Coach-Widget irrelevant)
 *  5) Vorbereitung Half/Full-Layout via CSS-Grid (data-w-width)
 */
(function(){
'use strict';

var LOG_TAG = '[cwlv2]';

function isAdmin(){
    return typeof State !== 'undefined' && State.user
        && (State.user.role === 'admin' || State.user.role === 'superadmin');
}

/* ── Direct-Style auf #cw-dash-col und #cw-wrap setzen ──────────────────── */
function applyWidthsDirectly(){
    var w = window.innerWidth || document.documentElement.clientWidth;
    if(w < 1280) return; // Mobile/Tablet unveraendert

    var targetWidth = 340;
    if(w >= 1700) targetWidth = 380;
    else if(w >= 1440) targetWidth = 360;

    // Dashboard-Spalte
    var col = document.getElementById('cw-dash-col');
    if(col){
        col.style.width = targetWidth + 'px';
        col.style.minWidth = targetWidth + 'px';
        col.style.maxWidth = targetWidth + 'px';
        col.style.flexShrink = '0';
        col.style.padding = '14px 14px 80px';
    }

    // Feed-Pin-Sidebar
    var wrap = document.getElementById('cw-wrap');
    if(wrap){
        wrap.style.width = targetWidth + 'px';
        wrap.style.right = '20px';
    }

    // wa-list schmaler -> Feed bekommt Platz
    var list = document.querySelector('.wa-list');
    if(list && document.body.dataset.cwPinned === '1'){
        var listW = Math.max(260, Math.min(320, w * 0.20));
        list.style.width = listW + 'px';
        list.style.minWidth = listW + 'px';
        list.style.flexShrink = '0';
    }

    // Feed-Container (.wa-ct) auf flex:1 forcieren
    var ct = document.querySelector('.wa-ct');
    if(ct && document.body.dataset.cwPinned === '1'){
        ct.style.flex = '1 1 0';
        ct.style.minWidth = '0';
        ct.style.maxWidth = 'none';
    }
}

/* ── about_admin fuer Member ausblenden (DOM-basiert) ───────────────────── */
function hideCoachWidget(){
    if(isAdmin()) return;
    // Erkennung: Card mit "Coach"-Text im Header (renderAboutAdmin schreibt "Coach")
    var cards = document.querySelectorAll('#cw-dash-col .cw-card, #cw-wrap .cw-card');
    for(var i = 0; i < cards.length; i++){
        var c = cards[i];
        // Suche nach typischem about_admin-Marker: Avatar-Box mit "Coach"-Untertitel
        var coachLbl = c.querySelector('div[style*="opacity"]');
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

/* ── Drag&Drop fuer Member entfernen ────────────────────────────────────── */
function stripDraggable(){
    if(isAdmin()) return;
    var nodes = document.querySelectorAll('.cw-card[draggable="true"]');
    for(var i = 0; i < nodes.length; i++){
        nodes[i].setAttribute('draggable', 'false');
        nodes[i].style.cursor = 'default';
    }
    // Drag-Handles (::) ausblenden
    var handles = document.querySelectorAll('.cw-h-handle');
    for(var k = 0; k < handles.length; k++){
        handles[k].style.display = 'none';
    }
}

/* ── API-Filter fuer about_admin ────────────────────────────────────────── */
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

/* ── Body-Klasse ─────────────────────────────────────────────────────────── */
function markBody(){
    if(!document.body) return;
    if(isAdmin()) document.body.classList.add('cwlv2-admin');
    else document.body.classList.remove('cwlv2-admin');
}

/* ── Init ────────────────────────────────────────────────────────────────── */
function tick(){
    markBody();
    applyWidthsDirectly();
    hideCoachWidget();
    stripDraggable();
}

function init(){
    console.log(LOG_TAG, 'init v1.2', { admin: isAdmin(), width: window.innerWidth });
    patchAPI();
    tick();
    window.addEventListener('resize', tick);
}

if(document.readyState === 'loading'){
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}

// Periodisch neu anwenden (Widgets re-rendern haeufig durch attachToPage)
setInterval(function(){
    if(typeof State === 'undefined' || !State.user) return;
    tick();
}, 1000);

})();
