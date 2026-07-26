/**
 * community-widget-tab-tap-fix.js v1.0
 *
 * Problem (Mobile):
 *  #cw-toggle (Zahnrad, position:absolute;top:16px;right:16px, 44x44)
 *  liegt optisch UEBER der Tab-Leiste des geoeffneten Widget-Drawers.
 *  Taps auf den rechten Bereich des Tabs "Meine" landen auf dem Zahnrad
 *  (openDrawer -> Re-Render, optisch passiert nichts).
 *  -> User muss mehrfach tippen bis der Tab reagiert.
 *
 * Fix (rein additiv, keine Logik-Aenderung am Drawer):
 *  1) Zahnrad ausblenden solange der Drawer offen ist (body.gl-cw-open)
 *  2) Tabs: 48px Mindesthoehe + touch-action:manipulation (kein 300ms-Delay)
 *  3) Tab-Leiste liegt sicher ueber evtl. anderen Overlays im Drawer
 */
(function(){
'use strict';

var CSS_ID = 'gl-cw-tab-tap-css';
var BODY_CLASS = 'gl-cw-open';

function injectCSS(){
    if(document.getElementById(CSS_ID)) return;
    var s = document.createElement('style');
    s.id = CSS_ID;
    s.textContent = [
        /* 1) Zahnrad weg solange Drawer offen -> keine Tap-Kollision */
        'body.' + BODY_CLASS + ' #cw-toggle{display:none !important}',
        /* 2) groessere Touch-Targets + kein Tap-Delay */
        '#cw-drawer .cw-tabs{position:relative;z-index:2}',
        '#cw-drawer .cw-tab{min-height:48px;touch-action:manipulation;' +
            '-webkit-tap-highlight-color:rgba(0,168,132,.12);user-select:none}',
        '#cw-drawer .cw-tab>*{pointer-events:none}'
    ].join('\n');
    document.head.appendChild(s);
}

function isOpen(){
    var d = document.getElementById('cw-drawer');
    return !!(d && d.classList.contains('cw-d-open'));
}

function sync(){
    if(!document.body) return;
    var open = isOpen();
    var has = document.body.classList.contains(BODY_CLASS);
    if(open && !has) document.body.classList.add(BODY_CLASS);
    else if(!open && has) document.body.classList.remove(BODY_CLASS);
}

function init(){
    injectCSS();
    sync();
    /* Guarded Intervall statt body-subtree-Observer (CPU-sicher) */
    setInterval(sync, 300);
}

if(document.readyState === 'loading'){
    document.addEventListener('DOMContentLoaded', init);
} else {
    init();
}

})();
