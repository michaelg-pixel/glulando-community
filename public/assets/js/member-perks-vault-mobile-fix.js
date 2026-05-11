/**
 * member-perks-vault-mobile-fix.js v1.1
 * Fix: #m-pv-fab (Tresor-Button unten rechts) korrekt positionieren.
 * v1.0: Mobile-safe-area
 * v1.1: Desktop bottom:160px ergänzt — vorher fehlte das CSS, weil inline-style
 *       entfernt wurde aber kein Desktop-Fallback existierte → FAB unsichtbar.
 */
(function(){
'use strict';

var CSS_ID = 'm-pv-fab-mobile-css';
if(document.getElementById(CSS_ID)) return;

var s = document.createElement('style');
s.id = CSS_ID;
s.textContent = [
    /* Desktop: bottom:160px (vorher als inline-style gesetzt, jetzt im CSS) */
    '#m-pv-fab{',
    '  position:fixed;right:18px;bottom:160px;z-index:996;',
    '  background:linear-gradient(135deg,#FFD700,#FF6B35);color:#fff;',
    '  border:none;border-radius:50%;width:50px;height:50px;',
    '  cursor:pointer;font-size:22px;display:flex;',
    '  align-items:center;justify-content:center;',
    '  box-shadow:0 6px 18px rgba(255,107,53,.45);',
    '  transition:transform .15s ease;',
    '  -webkit-tap-highlight-color:transparent;',
    '}',
    '#m-pv-fab:active{transform:scale(.92)}',

    /* Mobile: safe-area + weiter oben damit keine Überlappung mit Disclaimer/Nav */
    '@media(max-width:768px){',
    '  #m-pv-fab{',
    '    right:16px;',
    '    bottom:calc(80px + env(safe-area-inset-bottom, 0px));',
    '    width:46px;height:46px;font-size:20px;',
    '  }',
    '}',

    /* iOS Notch-Geräte (z.B. iPhone X+) */
    '@supports(bottom:env(safe-area-inset-bottom)){',
    '  @media(max-width:768px){',
    '    #m-pv-fab{bottom:calc(80px + env(safe-area-inset-bottom))}',
    '  }',
    '}',
].join('\n');

document.head.appendChild(s);

/* Ggf. bereits existierendes FAB inline-style bottom überschreiben */
function fixFab(){
    var fab = document.getElementById('m-pv-fab');
    if(!fab || fab.dataset.mobileFix) return;
    fab.style.bottom = '';  /* inline-style entfernen → CSS greift */
    fab.style.right  = '';
    fab.dataset.mobileFix = '1';
}

/* Polling bis FAB im DOM */
var t = setInterval(function(){
    if(document.getElementById('m-pv-fab')){
        fixFab();
        clearInterval(t);
    }
}, 500);

/* MutationObserver für spätere FAB-Injektionen */
var mo = new MutationObserver(function(muts){
    muts.forEach(function(m){
        m.addedNodes.forEach(function(n){
            if(n.id === 'm-pv-fab') fixFab();
        });
    });
});
mo.observe(document.body, {childList: true});

})();
