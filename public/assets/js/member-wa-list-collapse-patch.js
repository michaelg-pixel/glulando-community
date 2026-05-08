/**
 * member-wa-list-collapse-patch.js v2.0
 * ---------------------------------------------------------------
 * v2.0: Full-Width-Fix.
 * Kernproblem war: .page-content {max-width:1200px} cappt das
 * gesamte Dashboard-Layout. Bei großen Monitoren bleiben rechts
 * 500-700px ungenutzt.
 * Lösung: Wenn .wa-shell auf der Page ist → alle Eltern-Wrapper
 * auf 100% Breite zwingen. Liste bleibt schmaler. Toggle entfernt.
 * Mobil: keine Änderung.
 * ---------------------------------------------------------------
 */
(function(){
'use strict';

var CSS_ID = 'wa-list-collapse-css';

function injectCSS(){
  if(document.getElementById(CSS_ID)) return;
  var s = document.createElement('style');
  s.id = CSS_ID;
  s.textContent = [
    /* === FULL-WIDTH-FIX (Desktop) ============================= */
    /* Wenn .wa-shell rendert, dürfen Eltern-Wrapper nicht cappen */
    '@media(min-width:769px){',
    '  body:has(.wa-shell) .page-content,',
    '  body:has(.wa-shell) .main-content,',
    '  body:has(.wa-shell) .layout,',
    '  body:has(.wa-shell) #app,',
    '  body:has(.wa-shell) .app{',
    '    max-width:none !important;',
    '    width:100% !important;',
    '    margin-left:0 !important;',
    '    margin-right:0 !important;',
    '    padding-left:0 !important;',
    '    padding-right:0 !important;',
    '  }',
    '  .wa-shell{width:100% !important;max-width:none !important}',
    '}',
    /* === LISTE SCHMALER ======================================= */
    '@media(min-width:769px){',
    '  .wa-list{width:clamp(220px,18vw,280px) !important;flex-shrink:0 !important}',
    '}',
    /* === WIDGET-SPALTE ETWAS BREITER ========================== */
    /* aktuell 260px – auf größeren Schirmen darf sie 300px sein */
    '@media(min-width:1280px){',
    '  #cw-dash-col{width:300px !important}',
    '}',
    '@media(min-width:1600px){',
    '  #cw-dash-col{width:340px !important}',
    '}',
    /* === FALLBACK für Browser ohne :has() ===================== */
    /* JS wendet manuell die Klasse an, falls :has() nicht greift */
    '@media(min-width:769px){',
    '  body.gl-wa-fullwidth .page-content,',
    '  body.gl-wa-fullwidth .main-content,',
    '  body.gl-wa-fullwidth .layout,',
    '  body.gl-wa-fullwidth #app,',
    '  body.gl-wa-fullwidth .app{',
    '    max-width:none !important;',
    '    width:100% !important;',
    '  }',
    '}'
  ].join('\n');
  document.head.appendChild(s);
}

function applyFullWidth(){
  if(!document.body) return;
  var hasShell = !!document.querySelector('.wa-shell');
  if(hasShell) document.body.classList.add('gl-wa-fullwidth');
  else document.body.classList.remove('gl-wa-fullwidth');
}

function init(){
  injectCSS();
  applyFullWidth();
}

// Initial run
init();

// Polling: SPA-Render kann verzögert sein
var tries = 0;
var poll = setInterval(function(){
  tries++;
  applyFullWidth();
  if(tries > 40) clearInterval(poll); // 20 Sek
}, 500);

// MutationObserver: bei SPA-Re-Render Klasse neu setzen
var mo = new MutationObserver(function(){
  applyFullWidth();
});
if(document.body) mo.observe(document.body, {childList:true, subtree:true});

window.addEventListener('popstate', applyFullWidth);
})();
