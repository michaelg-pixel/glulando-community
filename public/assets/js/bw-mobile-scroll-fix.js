/**
 * glulando — Widget Mobile Scroll Fix v2.0
 * Problem: Weder bw-grid noch ba-widget-bar scrollbar auf Mobile
 * Ursachen:
 *   1. .ba-home overflow-x:hidden killt Child-Scroll
 *   2. draggable="true" fängt Touch-Events ab
 *   3. Fehlende touch-action Deklarationen
 * Fix: Overflow-Kette reparieren + Draggable weg + Touch-Scroll erzwingen
 */
(function(){
  var isMobile = 'ontouchstart' in window || navigator.maxTouchPoints > 0;

  // === 1. CSS Overrides — Scroll ermöglichen ===
  var style = document.createElement('style');
  style.id = 'bw-mobile-scroll-fix';
  style.textContent = [
    /* --- Parent Overflow reparieren --- */
    '.ba-home{',
    '  overflow-x:hidden;',
    '  overflow-y:auto;',
    '}',
    /* --- bw-grid (HomeWidgets) scrollbar --- */
    '.bw-grid-wrap{',
    '  overflow:visible!important;',
    '  position:relative;',
    '}',
    '.bw-grid{',
    '  display:flex!important;',
    '  flex-wrap:nowrap!important;',
    '  overflow-x:auto!important;',
    '  overflow-y:hidden!important;',
    '  -webkit-overflow-scrolling:touch;',
    '  scroll-snap-type:x mandatory;',
    '  scrollbar-width:none;',
    '  touch-action:pan-x!important;',
    '  -webkit-user-drag:none;',
    '}',
    '.bw-grid::-webkit-scrollbar{display:none}',
    '.bw-box{',
    '  flex:0 0 auto!important;',
    '  touch-action:pan-x!important;',
    '  -webkit-user-drag:none!important;',
    '  scroll-snap-align:start;',
    '}',
    /* --- ba-widget-scroll (PinWidgets) scrollbar --- */
    '#ba-widget-bar{',
    '  overflow:visible!important;',
    '}',
    '#ba-widget-scroll{',
    '  display:flex!important;',
    '  flex-wrap:nowrap!important;',
    '  overflow-x:auto!important;',
    '  overflow-y:hidden!important;',
    '  -webkit-overflow-scrolling:touch;',
    '  touch-action:pan-x!important;',
    '  scrollbar-width:none;',
    '}',
    '#ba-widget-scroll::-webkit-scrollbar{display:none}',
    '.ba-widget-card{',
    '  flex:0 0 auto!important;',
    '  touch-action:pan-x!important;',
    '}',
    /* --- Mobile spezifisch --- */',
    '@media(max-width:768px){',
    '  .bw-arrow{display:none!important}',
    '  .bw-grid-wrap{padding:0 8px!important}',
    '  .bw-grid{padding:4px 4px!important;gap:8px!important}',
    '  #ba-widget-bar{padding:0 8px!important}',
    '  #ba-widget-scroll{padding:4px 4px!important}',
    '}'
  ].join('\n');
  document.head.appendChild(style);

  if(!isMobile) return;

  // === 2. Draggable auf Touch entfernen ===
  function fixDraggable(){
    document.querySelectorAll('.bw-box[draggable]').forEach(function(el){
      el.removeAttribute('draggable');
    });
    document.querySelectorAll('.bw-drawer-card[draggable]').forEach(function(el){
      el.removeAttribute('draggable');
    });
  }

  // === 3. Touch-Events fixen für Scroll-Container ===
  function fixTouchScroll(container){
    if(!container || container._touchFixed) return;
    container._touchFixed = true;

    var startX = 0, startY = 0, scrollDir = null;

    container.addEventListener('touchstart', function(e){
      startX = e.touches[0].clientX;
      startY = e.touches[0].clientY;
      scrollDir = null;
    }, {passive: true});

    container.addEventListener('touchmove', function(e){
      if(!scrollDir){
        var dx = Math.abs(e.touches[0].clientX - startX);
        var dy = Math.abs(e.touches[0].clientY - startY);
        scrollDir = dx > dy ? 'h' : 'v';
      }
      // Horizontaler Scroll: Parent nicht scrollen lassen
      if(scrollDir === 'h'){
        e.stopPropagation();
      }
    }, {passive: true});
  }

  // === 4. Observer: Widgets dynamisch fixen ===
  var observer = new MutationObserver(function(){
    fixDraggable();
    var grid = document.getElementById('bw-grid');
    if(grid) fixTouchScroll(grid);
    var scroll = document.getElementById('ba-widget-scroll');
    if(scroll) fixTouchScroll(scroll);
  });

  observer.observe(document.body, {childList:true, subtree:true});

  // Initial fix
  setTimeout(function(){
    fixDraggable();
    var grid = document.getElementById('bw-grid');
    if(grid) fixTouchScroll(grid);
    var scroll = document.getElementById('ba-widget-scroll');
    if(scroll) fixTouchScroll(scroll);
  }, 500);

  // Aufräumen nach 60s
  setTimeout(function(){ observer.disconnect(); }, 60000);
})();
