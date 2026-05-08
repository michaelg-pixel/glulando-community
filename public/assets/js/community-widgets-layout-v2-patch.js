/**
 * community-widgets-layout-v2-patch.js v1.0
 *
 * Aufgaben:
 *  1) Rechte Widget-Sidebar breiter (340px) -> Feed bekommt mehr Platz, kein Whitespace mehr rechts
 *  2) Linke Liste (.wa-list) etwas schmaler bei grossen Screens (Prio Feed)
 *  3) Member: kein Drag&Drop (Reihenfolge entscheidet Admin global)
 *  4) Member: about_admin Widget ausblenden (Coach-Widget irrelevant fuer Member)
 *  5) Vorbereitung Half/Full-Layout via CSS-Grid (data-w-width)
 *
 * Mobile bleibt unverbaut: cw-dash-col / cw-wrap sind ohnehin erst ab 1280px sichtbar.
 */
(function(){
'use strict';

function isAdmin(){
    return typeof State !== 'undefined' && State.user
        && (State.user.role === 'admin' || State.user.role === 'superadmin');
}

/* ── 1) API-Response-Filter: about_admin fuer Nicht-Admin entfernen ────── */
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
            }catch(e){ /* nie blockieren */ }
            return r;
        });
    };
    API._cwlv2_patched = true;
}

/* ── 2) CSS-Override ───────────────────────────────────────────────────── */
function injectCSS(){
    if(document.getElementById('cwlv2-css')) return;
    var s = document.createElement('style');
    s.id = 'cwlv2-css';
    s.textContent = [
        /* Dashboard-Spalte (flex-child der wa-shell) */
        '@media(min-width:1280px){',
        ' #cw-dash-col{width:340px !important;padding:14px 14px 80px !important}',
        ' body[data-cw-pinned="1"] .wa-list{width:clamp(260px,20vw,320px) !important}',
        ' body[data-cw-pinned="1"] .wa-ct{flex:1 1 0 !important;min-width:0 !important;max-width:none !important}',
        '}',
        '@media(min-width:1440px){',
        ' #cw-dash-col{width:360px !important}',
        '}',
        '@media(min-width:1700px){',
        ' #cw-dash-col{width:380px !important}',
        '}',
        /* Feed-Sidebar (Pin-Wrap auf /feed-Route) */
        '@media(min-width:1280px){',
        ' #cw-wrap{width:340px !important;right:20px !important}',
        '}',
        '@media(min-width:1440px){',
        ' #cw-wrap{width:360px !important}',
        '}',
        /* Member-Cleanup: Drag-Handle weg, Drag-Cursor weg ── nur Admin sortiert */
        'body:not(.cwlv2-admin) .cw-h-handle{display:none !important}',
        'body:not(.cwlv2-admin) .cw-card{cursor:default !important}',
        'body:not(.cwlv2-admin) .cw-card.cw-dragging{opacity:1 !important;transform:none !important}',
        /* Bissl mehr Atmen im Card */
        '.cw-card{padding:12px !important;margin-bottom:10px !important}',
        /* Vorbereitung: Half/Full-Layout (Phase 2 ─ Backend muss data-w-width liefern) */
        '#cw-dash-col .cw-grid,#cw-wrap .cw-grid{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:0}',
        '#cw-dash-col .cw-grid .cw-card,#cw-wrap .cw-grid .cw-card{margin-bottom:0}',
        '.cw-card[data-w-width="full"]{grid-column:1 / -1}'
    ].join('\n');
    document.head.appendChild(s);
}

/* ── 3) Body-Klasse setzen (Admin/Member) ──────────────────────────────── */
function markBody(){
    if(typeof document === 'undefined' || !document.body) return;
    if(isAdmin()) document.body.classList.add('cwlv2-admin');
    else document.body.classList.remove('cwlv2-admin');
}

/* ── 4) Drag-Attribut bei Member-Karten entfernen ──────────────────────── */
function stripDraggable(){
    if(isAdmin()) return;
    var nodes = document.querySelectorAll('.cw-card[draggable="true"]');
    for(var i = 0; i < nodes.length; i++){
        nodes[i].setAttribute('draggable', 'false');
    }
}

/* ── Init + Re-Check (Widgets re-rendern haeufig) ──────────────────────── */
function init(){
    markBody();
    injectCSS();
    patchAPI();
    stripDraggable();
}

if(document.readyState === 'loading'){
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}

setInterval(function(){
    if(typeof State === 'undefined' || !State.user) return;
    markBody();
    stripDraggable();
}, 1500);

})();
