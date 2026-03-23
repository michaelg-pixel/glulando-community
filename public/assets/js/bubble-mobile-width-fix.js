/**
 * bubble-mobile-width-fix.js v2.1
 * v2.1: REVERT bottom-sheet — zu komplex, verursachte Öffnungsfehler
 *       Stattdessen: Panel breiter + korrekt zentriert auf Mobil
 * v2.0: Bottom-Sheet (revertiert)
 * v1.0: Basis-Fix
 */
(function(){
var s = document.createElement('style');
s.id = 'bubble-mobile-w-fix';
s.textContent = [

  /* ══ MOBIL: Panel korrekt positioniert ══ */
  '@media(max-width:768px){',
  /* Panel: rechts ausgerichtet, volle nutzbare Breite */
  '  .ba-panel{',
  '    width:calc(100vw - 12px)!important;',
  '    max-width:calc(100vw - 12px)!important;',
  '    right:6px!important;',
  '    left:auto!important;',
  '    bottom:74px!important;',
  '    max-height:70vh!important;',
  '    overflow:hidden!important;',
  '    display:flex!important;',
  '    flex-direction:column!important;',
  '  }',
  /* Panel-Messages scrollbar */
  '  .ba-panel-msgs{',
  '    flex:1!important;',
  '    overflow-y:auto!important;',
  '    overflow-x:hidden!important;',
  '    -webkit-overflow-scrolling:touch!important;',
  '  }',
  /* Nachrichten: kein Overflow */
  '  .ba-panel-msgs .ba-msg{',
  '    max-width:88%!important;',
  '    word-break:break-word!important;',
  '    overflow-wrap:anywhere!important;',
  '  }',
  /* Input: kein iOS-Zoom, volle Breite */
  '  .ba-panel-input input{',
  '    min-width:0!important;',
  '    font-size:16px!important;',
  '  }',
  /* Panel-Open: normales Transform aus member-agent-bubble-v2 bleibt */
  '}',

  /* ══ Home Messages + Input ══ */
  '@media(max-width:768px){',
  '  #ba-home-messages{width:100%!important;max-width:100%!important;box-sizing:border-box!important;overflow-x:hidden!important}',
  '  .ba-input-bar{width:100%!important;max-width:100%!important;box-sizing:border-box!important}',
  '  .ba-input-wrap{width:100%!important;padding-left:0!important;padding-right:0!important}',
  '  .ba-home{overflow-x:hidden!important;max-width:100vw!important}',
  '  .ba-msg{max-width:88%!important;overflow-wrap:break-word!important;word-break:break-word!important}',
  '}',

  /* ══ Admin Home Chat ══ */
  '@media(max-width:768px){',
  '  #ah-wrap{max-width:100vw!important;overflow-x:hidden!important}',
  '  .ah-bub{max-width:85%!important;word-break:break-word!important}',
  '  #ah-bottom{max-width:100%!important;overflow-x:hidden!important;flex-wrap:nowrap!important}',
  '  #ah-chips{max-width:35%!important;flex-shrink:1!important}',
  '  #ah-input{min-width:0!important;flex:1!important;font-size:16px!important}',
  '  #ah-wave{width:36px!important;height:36px!important;flex-shrink:0!important}',
  '}',

  /* ══ Chat V3 ══ */
  '@media(max-width:768px){',
  '  .cv3{max-width:100vw!important;overflow-x:hidden!important}',
  '  #cv3m{overflow-x:hidden!important}',
  '  .cv3-in textarea{min-width:0!important;flex:1!important;font-size:16px!important}',
  '}'

].join('\n');
if(document.getElementById('bubble-mobile-w-fix')) document.getElementById('bubble-mobile-w-fix').remove();
document.head.appendChild(s);
console.log('[BubbleMobileWidthFix] v2.1');
})();
