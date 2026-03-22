/**
 * glulando — Widget Mobile Scroll Fix v3.0
 * Kernproblem: .ba-home + .ba-fullscreen haben overflow:hidden!important
 * Das killt JEDEN horizontalen Child-Scroll auf Mobile.
 * Fix: overflow-x auf clip setzen (erlaubt Child-Scroll),
 *      Scroll-Containern explizite max-width geben,
 *      draggable entfernen auf Touch-Geräten.
 */
(function(){

  // === 1. CSS: Overflow-Kette reparieren ===
  var s = document.createElement('style');
  s.id = 'bw-scroll-fix-v3';
  s.textContent = [
    /* Parent: clip statt hidden — verhindert Seitenscroll, */
    /* erlaubt aber Child-Elemente mit eigenem Scroll */
    '.ba-home{overflow-x:clip!important;overflow-y:auto!important}',
    '.ba-fullscreen #page-content,',
    '.ba-fullscreen .page-content{overflow-x:clip!important;overflow-y:auto!important}',

    /* bw-grid: explizite Breite + Scroll erzwingen */
    '.bw-grid-wrap{overflow:visible!important;width:100%;max-width:100vw;position:relative}',
    '.bw-grid{',
    '  display:flex!important;flex-wrap:nowrap!important;',
    '  overflow-x:scroll!important;overflow-y:hidden!important;',
    '  -webkit-overflow-scrolling:touch;',
    '  max-width:calc(100vw - 32px);',
    '  scroll-snap-type:x mandatory;',
    '  scrollbar-width:none;',
    '}',
    '.bw-grid::-webkit-scrollbar{display:none}',
    '.bw-box{flex:0 0 auto!important;scroll-snap-align:start}',

    /* ba-widget-scroll: gleiches Prinzip */
    '#ba-widget-bar{overflow:visible!important;width:100%;max-width:100vw}',
    '#ba-widget-scroll{',
    '  display:flex!important;flex-wrap:nowrap!important;',
    '  overflow-x:scroll!important;overflow-y:hidden!important;',
    '  -webkit-overflow-scrolling:touch;',
    '  max-width:calc(100vw - 32px);',
    '  scrollbar-width:none;',
    '}',
    '#ba-widget-scroll::-webkit-scrollbar{display:none}',
    '.ba-widget-card{flex:0 0 auto!important}',

    /* Mobile: Pfeile weg, Touch reicht */
    '@media(max-width:768px){',
    '  .bw-arrow{display:none!important}',
    '  .bw-grid-wrap{padding:0 8px!important}',
    '  .bw-grid{padding:4px 0!important;gap:8px!important}',
    '  #ba-widget-bar{padding:0 8px!important}',
    '}'
  ].join('\n');
  document.head.appendChild(s);

  // === 2. Nur auf Touch: draggable entfernen ===
  var isTouch = 'ontouchstart' in window || navigator.maxTouchPoints > 0;
  if(!isTouch) return;

  function fix(){
    document.querySelectorAll('.bw-box[draggable],.bw-drawer-card[draggable]').forEach(function(el){
      el.removeAttribute('draggable');
    });
  }

  // MutationObserver fuer dynamisch gerenderte Widgets
  var mo = new MutationObserver(fix);
  mo.observe(document.body, {childList:true, subtree:true});
  setTimeout(fix, 300);
  setTimeout(function(){ mo.disconnect(); }, 45000);
})();
