/**
 * glulando — Widget Mobile Scroll Fix v1.0
 * Problem: Widgets nicht scrollbar auf Mobile
 * Ursache: draggable="true" fängt Touch ab
 * Fix: draggable auf Touch-Geräten deaktivieren + touch-action
 */
(function(){
  var isMobile = 'ontouchstart' in window || navigator.maxTouchPoints > 0;
  if(!isMobile) return;

  // === 1. CSS Fix: touch-action + scroll hints ===
  var style = document.createElement('style');
  style.id = 'bw-mobile-scroll-fix';
  style.textContent = [
    '.bw-grid{',
    '  touch-action:pan-x!important;',
    '  -webkit-overflow-scrolling:touch!important;',
    '  overflow-x:auto!important;',
    '  scroll-snap-type:x mandatory!important;',
    '  overscroll-behavior-x:contain;',
    '}',
    '.bw-box{',
    '  touch-action:pan-x!important;',
    '  -webkit-user-drag:none!important;',
    '  user-select:none;',
    '}',
    /* Scroll-Indikator: leichter Gradient rechts */
    '.bw-grid-wrap::after{',
    '  content:"";',
    '  position:absolute;',
    '  top:0;right:24px;bottom:0;width:24px;',
    '  background:linear-gradient(to right,transparent,rgba(7,8,15,0.6));',
    '  pointer-events:none;',
    '  z-index:5;',
    '  border-radius:0 14px 14px 0;',
    '}',
    'body:not(.dark) .bw-grid-wrap::after{',
    '  background:linear-gradient(to right,transparent,rgba(240,242,248,0.6));',
    '}',
    /* Pfeil-Buttons auf Mobile verstecken (Touch reicht) */
    '@media(max-width:768px){',
    '  .bw-arrow{display:none!important}',
    '  .bw-grid-wrap{padding:0 4px!important;overflow:visible}',
    '  .bw-grid{padding:4px 8px!important;gap:8px!important}',
    '}'
  ].join('\n');
  document.head.appendChild(style);

  // === 2. MutationObserver: draggable entfernen ===
  function fixBoxes(){
    document.querySelectorAll('.bw-box[draggable]').forEach(function(box){
      box.removeAttribute('draggable');
      box.style.cursor = 'pointer';
    });
  }

  // Initiale + dynamische Fixes
  var observer = new MutationObserver(function(mutations){
    for(var i=0;i<mutations.length;i++){
      if(mutations[i].addedNodes.length) { fixBoxes(); break; }
    }
  });

  var grid = document.getElementById('bw-grid');
  if(grid){
    fixBoxes();
    observer.observe(grid, {childList:true});
  }

  // Falls Grid erst spaeter gerendert wird
  var bodyObs = new MutationObserver(function(){
    var g = document.getElementById('bw-grid');
    if(g && !g._scrollFixed){
      g._scrollFixed = true;
      fixBoxes();
      observer.observe(g, {childList:true});
    }
  });
  bodyObs.observe(document.body, {childList:true, subtree:true});

  // Aufraumen nach 30s (Performance)
  setTimeout(function(){ bodyObs.disconnect(); }, 30000);
})();
