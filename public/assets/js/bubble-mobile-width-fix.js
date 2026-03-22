/**
 * glulando — Bubble Mobile Width Fix v1.0
 * Behebt zu breites Chatfenster auf Mobilgeraeten.
 * Betrifft: ba-panel, ba-home, ba-input-bar, ba-home-messages
 */
(function(){
var s = document.createElement('style');
s.id = 'bubble-mobile-w-fix';
s.textContent = [
  '/* ====== MOBILE WIDTH FIX ====== */',

  '/* Floating Panel — max viewport width */',
  '@media(max-width:768px){',
  '  .ba-panel{width:calc(100vw - 16px)!important;right:auto!important;left:50%!important;transform-origin:bottom center!important}',
  '  .ba-panel.open{transform:translateX(-50%) scale(1)!important}',
  '  .ba-panel:not(.open){transform:translateX(-50%) translateY(10px) scale(.95)!important}',
  '  .ba-panel-msgs{max-height:50vh!important;overflow-x:hidden!important}',
  '  .ba-panel-msgs .ba-msg{max-width:92%!important;word-break:break-word!important;overflow-wrap:break-word!important}',
  '  .ba-panel-input input{min-width:0!important}',
  '}',

  '/* Home Messages — cap width */',
  '@media(max-width:768px){',
  '  #ba-home-messages{width:100%!important;max-width:100%!important;box-sizing:border-box!important;overflow-x:hidden!important}',
  '  .ba-input-bar{width:100%!important;max-width:100%!important;box-sizing:border-box!important}',
  '  .ba-input-wrap{width:100%!important;max-width:100%!important;box-sizing:border-box!important;padding-left:0!important;padding-right:0!important}',
  '  .ba-home{overflow-x:hidden!important;max-width:100vw!important;box-sizing:border-box!important}',
  '  .ba-msg{max-width:88%!important;overflow-wrap:break-word!important;word-break:break-word!important}',
  '}',

  '/* Admin Home Chat */',
  '@media(max-width:768px){',
  '  #ah-wrap{max-width:100vw!important;overflow-x:hidden!important}',
  '  .ah-bub{max-width:85%!important;word-break:break-word!important}',
  '  #ah-bottom{max-width:100%!important;overflow-x:hidden!important;flex-wrap:nowrap!important}',
  '  #ah-chips{max-width:35%!important;flex-shrink:1!important}',
  '  #ah-input{min-width:0!important;flex:1!important}',
  '  #ah-wave{width:36px!important;height:36px!important;flex-shrink:0!important}',
  '}',

  '/* Chat V3 page */',
  '@media(max-width:768px){',
  '  .cv3{max-width:100vw!important;overflow-x:hidden!important}',
  '  #cv3m{overflow-x:hidden!important}',
  '  .cv3-in{max-width:100%!important}',
  '  .cv3-in textarea{min-width:0!important;flex:1!important}',
  '}'
].join('\n');
if(document.getElementById('bubble-mobile-w-fix')) document.getElementById('bubble-mobile-w-fix').remove();
document.head.appendChild(s);
console.log('[BubbleMobileWidthFix] v1.0');
})();
