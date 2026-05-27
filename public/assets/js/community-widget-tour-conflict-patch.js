/**
 * community-widget-tour-conflict-patch.js v1.0
 *
 * Fix fuer Konflikt zwischen Welcome-Tour (member-engagement.js)
 * und Widget-Drawer (community-widgets-sidebar.js).
 *
 * Probleme im Original:
 *  - Tour hat z-index 10000/10002, Widget-Drawer nur 50 -> Tour ueberlagert Widget
 *  - Tour positioniert sich an Sidebar-Links die auf Mobile nicht sichtbar sind
 *    -> Bubble landet auf seltsamen Positionen und ueberlappt mit anderen UIs
 *  - Tour bleibt offen wenn User Widget-Drawer parallel oeffnet
 *
 * Fix:
 *  1) Tour NICHT starten auf Mobile (< 768px) - sie zeigt auf Desktop-Sidebar
 *  2) Wenn Widget-Drawer geoeffnet wird -> aktive Tour automatisch beenden
 *  3) Wenn Widget-Toggle (#cw-toggle) geklickt wird -> Tour vorab schliessen
 */
(function(){
    'use strict';

    var MOBILE_BREAKPOINT = 768;
    function isMobile(){ return window.innerWidth < MOBILE_BREAKPOINT; }

    function closeTour(){
        var ov = document.getElementById('gl-tour-overlay');
        if(!ov) return false;
        // z-index/position-Resets der hervorgehobenen Targets aufheben
        document.querySelectorAll('a[href="/dashboard"],a[href="/chat"],a[href="/feed"],a[href="/courses"]').forEach(function(el){
            if(el.style && el.style.zIndex === '10001'){
                el.style.zIndex = '';
                el.style.position = '';
            }
        });
        ov.remove();
        try{
            if(window.API && typeof API.post === 'function'){
                API.post('/engagement/tour-complete').catch(function(){});
            }
        }catch(_){}
        return true;
    }

    // 1) Tour-Overlay auf Mobile sofort entfernen falls erstellt
    var killer = new MutationObserver(function(muts){
        if(!isMobile()) return;
        muts.forEach(function(m){
            m.addedNodes && m.addedNodes.forEach(function(n){
                if(n.nodeType !== 1) return;
                if(n.id === 'gl-tour-overlay'){ closeTour(); }
            });
        });
    });
    killer.observe(document.body, {childList:true});

    // 2) Wenn Widget-Drawer geoeffnet wird (cw-d-open hinzugefuegt) -> Tour schliessen
    var drawerObs = new MutationObserver(function(muts){
        muts.forEach(function(m){
            if(m.type !== 'attributes' || m.attributeName !== 'class') return;
            var t = m.target;
            if(t.id === 'cw-drawer' && t.classList.contains('cw-d-open')){
                closeTour();
            }
        });
    });
    function attachDrawerObserver(){
        var d = document.getElementById('cw-drawer');
        if(d && !d.dataset.tourGuard){
            d.dataset.tourGuard = '1';
            drawerObs.observe(d, {attributes:true, attributeFilter:['class']});
        }
    }
    setInterval(attachDrawerObserver, 1000);

    // 3) Proaktiv: Klick auf Widget-Toggle (Zahnrad) -> Tour vorab beenden
    document.addEventListener('click', function(e){
        var t = e.target && e.target.closest && e.target.closest('#cw-toggle');
        if(t){ closeTour(); }
    }, true);

    // 4) Resize: wenn auf Mobile gewechselt, Tour killen
    window.addEventListener('resize', function(){
        if(isMobile()) closeTour();
    });
})();
