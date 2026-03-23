/**
 * bubble-mobile-width-fix.js v2.0
 * v2.0: Panel auf Mobil als Bottom-Sheet — volle Breite, von unten, kein Abschneiden
 * v1.0: Basis-Fix
 */
(function(){
var s = document.createElement('style');
s.id = 'bubble-mobile-w-fix';
s.textContent = [

  /* ══════════════════════════════════════════
     MOBIL: Panel als Bottom-Sheet
     Positioniert sich am unteren Bildschirmrand,
     volle Breite, kein Abschneiden mehr
  ══════════════════════════════════════════ */
  '@media(max-width:768px){',

  /* Panel: fixed, volle Breite, von unten */
  '  .ba-panel{',
  '    position:fixed!important;',
  '    bottom:0!important;',
  '    left:0!important;',
  '    right:0!important;',
  '    width:100%!important;',
  '    max-width:100vw!important;',
  '    max-height:75vh!important;',
  '    border-radius:18px 18px 0 0!important;',
  '    transform:translateY(100%)!important;',
  '    transition:transform .3s cubic-bezier(.4,0,.2,1)!important;',
  '    z-index:9990!important;',
  '    box-sizing:border-box!important;',
  '    display:flex!important;',
  '    flex-direction:column!important;',
  '  }',

  /* Offen-Zustand: einfahren von unten */
  '  .ba-panel.open{',
  '    transform:translateY(0)!important;',
  '  }',

  /* Nachrichten-Bereich: scrollbar, nicht abschneiden */
  '  .ba-panel-msgs{',
  '    flex:1!important;',
  '    overflow-y:auto!important;',
  '    overflow-x:hidden!important;',
  '    max-height:none!important;',
  '    -webkit-overflow-scrolling:touch!important;',
  '    padding:12px 14px!important;',
  '  }',

  /* Einzelne Nachrichten: kein Overflow */
  '  .ba-panel-msgs .ba-msg{',
  '    max-width:88%!important;',
  '    word-break:break-word!important;',
  '    overflow-wrap:anywhere!important;',
  '  }',

  /* Input-Zeile */
  '  .ba-panel-input{',
  '    padding:10px 12px!important;',
  '    padding-bottom:max(10px, env(safe-area-inset-bottom))!important;',
  '    flex-shrink:0!important;',
  '  }',
  '  .ba-panel-input input{',
  '    min-width:0!important;',
  '    width:100%!important;',
  '    font-size:16px!important;',  /* verhindert iOS-Zoom */
  '  }',

  /* Panel-Header */
  '  .ba-panel-head{',
  '    flex-shrink:0!important;',
  '    padding:14px 16px 10px!important;',
  '  }',

  /* Backdrop hinter Panel */
  '  #ba-feature-wrap::before{',
  '    content:"";',
  '    position:fixed;inset:0;',
  '    background:rgba(0,0,0,.45);',
  '    z-index:9989;',
  '    opacity:0;pointer-events:none;',
  '    transition:opacity .3s;',
  '  }',
  '  #ba-feature-wrap.panel-open::before{',
  '    opacity:1;pointer-events:auto;',
  '  }',

  /* Bubble-Circle: bleibt sichtbar über Panel */
  '  #ba-feat-circle{',
  '    position:fixed!important;',
  '    bottom:18px!important;',
  '    right:14px!important;',
  '    z-index:9995!important;',
  '  }',

  '}', /* end @media */

  /* ══════════════════════════════════════════
     Home Messages + Input
  ══════════════════════════════════════════ */
  '@media(max-width:768px){',
  '  #ba-home-messages{width:100%!important;max-width:100%!important;box-sizing:border-box!important;overflow-x:hidden!important}',
  '  .ba-input-bar{width:100%!important;max-width:100%!important;box-sizing:border-box!important}',
  '  .ba-input-wrap{width:100%!important;max-width:100%!important;box-sizing:border-box!important;padding-left:0!important;padding-right:0!important}',
  '  .ba-home{overflow-x:hidden!important;max-width:100vw!important;box-sizing:border-box!important}',
  '  .ba-msg{max-width:88%!important;overflow-wrap:break-word!important;word-break:break-word!important}',
  '}',

  /* ══════════════════════════════════════════
     Admin Home Chat
  ══════════════════════════════════════════ */
  '@media(max-width:768px){',
  '  #ah-wrap{max-width:100vw!important;overflow-x:hidden!important}',
  '  .ah-bub{max-width:85%!important;word-break:break-word!important}',
  '  #ah-bottom{max-width:100%!important;overflow-x:hidden!important;flex-wrap:nowrap!important}',
  '  #ah-chips{max-width:35%!important;flex-shrink:1!important}',
  '  #ah-input{min-width:0!important;flex:1!important;font-size:16px!important}',
  '  #ah-wave{width:36px!important;height:36px!important;flex-shrink:0!important}',
  '}',

  /* ══════════════════════════════════════════
     Chat V3
  ══════════════════════════════════════════ */
  '@media(max-width:768px){',
  '  .cv3{max-width:100vw!important;overflow-x:hidden!important}',
  '  #cv3m{overflow-x:hidden!important}',
  '  .cv3-in{max-width:100%!important}',
  '  .cv3-in textarea{min-width:0!important;flex:1!important;font-size:16px!important}',
  '}'

].join('\n');
if(document.getElementById('bubble-mobile-w-fix')) document.getElementById('bubble-mobile-w-fix').remove();
document.head.appendChild(s);

/* Backdrop-Klasse beim Öffnen/Schließen toglen */
var _obs = new MutationObserver(function(){
    var wrap = document.getElementById('ba-feature-wrap');
    var panel = document.getElementById('ba-panel');
    if(!wrap || !panel) return;
    wrap.classList.toggle('panel-open', panel.classList.contains('open'));
});
_obs.observe(document.body, {subtree:true, attributes:true, attributeFilter:['class']});

console.log('[BubbleMobileWidthFix] v2.0 — Bottom-Sheet');
})();
