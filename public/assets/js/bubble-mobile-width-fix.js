/**
 * bubble-mobile-width-fix.js v3.0
 * v3.0: FIX — Panel links verankert statt relativ zu feature-wrap (kein Overflow links)
 *       FIX — Panel-Name overflow:hidden (kein vertikaler Text)
 *       FIX — Chip max-width fuer lange Texte
 * v2.1: Panel breiter + zentriert
 */
(function(){
var s = document.createElement('style');
s.id = 'bubble-mobile-w-fix';
s.textContent = [

  /* == MOBIL: Panel korrekt positioniert == */
  '@media(max-width:768px){',

  /* Panel: FIXED statt absolute — unabhaengig von feature-wrap Position */
  '  .ba-panel{',
  '    position:fixed!important;',
  '    left:6px!important;',
  '    right:6px!important;',
  '    width:auto!important;',
  '    max-width:none!important;',
  '    bottom:74px!important;',
  '    max-height:70vh!important;',
  '    overflow:hidden!important;',
  '    display:flex!important;',
  '    flex-direction:column!important;',
  '  }',

  /* Panel-Head: Name darf nicht vertikal brechen */
  '  .ba-panel-head{',
  '    padding:10px 12px!important;',
  '    gap:8px!important;',
  '  }',
  '  .ba-panel-head>div:first-child{',
  '    min-width:0!important;',
  '    flex:1!important;',
  '    overflow:hidden!important;',
  '  }',
  '  .ba-panel-name{',
  '    white-space:nowrap!important;',
  '    overflow:hidden!important;',
  '    text-overflow:ellipsis!important;',
  '    max-width:100%!important;',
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

  /* Chips in Antworten: max-width begrenzen */
  '  .ba-panel-msgs [data-chip]{',
  '    max-width:100%!important;',
  '    white-space:normal!important;',
  '    font-size:12px!important;',
  '    padding:6px 12px!important;',
  '    line-height:1.4!important;',
  '  }',

  /* Input: kein iOS-Zoom, volle Breite */
  '  .ba-panel-input{padding:8px 10px!important}',
  '  .ba-panel-input input,',
  '  .ba-panel-input textarea{',
  '    min-width:0!important;',
  '    font-size:16px!important;',
  '  }',
  '}',

  /* == Home Messages + Input == */
  '@media(max-width:768px){',
  '  #ba-home-messages{width:100%!important;max-width:100%!important;box-sizing:border-box!important;overflow-x:hidden!important}',
  '  .ba-input-bar{width:100%!important;max-width:100%!important;box-sizing:border-box!important}',
  '  .ba-input-wrap{width:100%!important;padding-left:0!important;padding-right:0!important}',
  '  .ba-home{overflow-x:hidden!important;max-width:100vw!important}',
  '  .ba-msg{max-width:88%!important;overflow-wrap:break-word!important;word-break:break-word!important}',
  '}',

  /* == Admin Home Chat == */
  '@media(max-width:768px){',
  '  #ah-wrap{max-width:100vw!important;overflow-x:hidden!important}',
  '  .ah-bub{max-width:85%!important;word-break:break-word!important}',
  '  #ah-bottom{max-width:100%!important;overflow-x:hidden!important;flex-wrap:nowrap!important}',
  '  #ah-chips{max-width:35%!important;flex-shrink:1!important}',
  '  #ah-input{min-width:0!important;flex:1!important;font-size:16px!important}',
  '  #ah-wave{width:36px!important;height:36px!important;flex-shrink:0!important}',
  '}',

  /* == Chat V3 == */
  '@media(max-width:768px){',
  '  .cv3{max-width:100vw!important;overflow-x:hidden!important}',
  '  #cv3m{overflow-x:hidden!important}',
  '  .cv3-in textarea{min-width:0!important;flex:1!important;font-size:16px!important}',
  '}'

].join('\n');
if(document.getElementById('bubble-mobile-w-fix')) document.getElementById('bubble-mobile-w-fix').remove();
document.head.appendChild(s);
console.log('[BubbleMobileWidthFix] v3.0');
})();
