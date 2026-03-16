/**
 * glulando — Chat Rooms Mobile Patch v1.0
 * Mobil-Optimierungen: Bilder responsive, Layout-Fixes, bessere Touch-UX
 */
(function(){
'use strict';

var s = document.createElement('style');
s.id = 'cr-mobile-css';
s.textContent = [

/* ── Bilder in Bubbles responsive begrenzen ── */
'.cr-msg-bubble img.cr-img-preview{max-width:100%!important;width:auto;height:auto;max-height:300px;object-fit:contain}',

/* ── Chat-Wrap: volle Höhe, kein Overflow ── */
'.cr-chat-wrap{position:relative;overflow:hidden}',

/* ── Messages-Bereich: smooth scroll ── */
'.cr-messages{-webkit-overflow-scrolling:touch;overscroll-behavior:contain;scroll-behavior:smooth}',

/* ── Delete-Button: weniger invasiv ── */
'.cr-del-btn{font-size:12px!important;opacity:.3!important;padding:1px 2px!important}',
'.cr-msg-mine:hover .cr-del-btn,.cr-del-btn:active{opacity:.7!important}',

/* ══ MOBILE ══ */
'@media(max-width:768px){',

  /* Volle Viewport-Höhe mit safe-area */
  '.cr-chat-wrap{height:calc(100dvh - 56px)!important;display:flex;flex-direction:column}',

  /* Header kompakter */
  '.cr-header{padding:8px 12px!important;gap:6px!important;min-height:44px}',
  '.cr-header .font-semibold{font-size:14px!important}',
  '.cr-header .text-sm{font-size:11px!important}',

  /* Messages: mehr Platz */
  '.cr-messages{padding:8px 10px!important;gap:4px!important;flex:1;min-height:0}',

  /* Bubbles: volle Breite nutzen */
  '.cr-msg{max-width:85%!important}',
  '.cr-msg-bubble{padding:7px 11px!important;font-size:14px!important;border-radius:14px!important}',
  '.cr-msg-mine .cr-msg-bubble{border-bottom-right-radius:4px!important}',
  '.cr-msg-other .cr-msg-bubble{border-bottom-left-radius:4px!important}',

  /* Bilder in Bubbles mobil */
  '.cr-msg-bubble img.cr-img-preview{max-width:200px!important;max-height:220px!important;border-radius:10px!important}',

  /* Audio kleiner */
  '.cr-msg-bubble audio{max-width:180px!important;height:32px!important}',

  /* Input-Bar: kompakt, safe-area bottom */
  '.cr-input-bar{padding:6px 8px calc(6px + env(safe-area-inset-bottom,0px)) 8px!important;gap:4px!important;align-items:center}',
  '#cr-input{font-size:15px!important;padding:8px 14px!important;border-radius:20px!important;min-height:38px;flex:1;min-width:0}',
  '#cr-send{width:38px!important;height:38px!important;flex-shrink:0}',

  /* Media-Buttons kompakter */
  '.cr-btns-left{gap:0!important}',
  '.cr-media-btn{width:30px!important;height:30px!important;font-size:16px!important}',

  /* Delete-Button: kleiner auf mobile */
  '.cr-del-btn{font-size:11px!important;width:22px;height:22px;display:inline-flex!important;align-items:center;justify-content:center}',

  /* Emoji-Panel mobil optimiert */
  '.cr-emoji-panel{max-height:200px!important;border-radius:10px 10px 0 0!important}',
  '.cr-emoji-grid{padding:6px!important;gap:1px!important}',
  '.cr-emoji-item{width:34px!important;height:34px!important;font-size:20px!important}',

  /* Raum-Liste: kompakter */
  '.cr-room-item .card-body{padding:10px 12px!important}',
  '.cr-room-item .avatar{width:38px!important;height:38px!important;font-size:14px!important}',
  '.cr-room-item .font-semibold{font-size:13px!important}',

  /* Nachrichten-Übersicht Header */
  '#cr-search .form-input{font-size:14px!important}',

  /* Screenshot-Bilder: Vorschau begrenzen */
  '.cr-msg-bubble img[src*="screenshot"],.cr-msg-bubble img[src*="upload"]{max-width:220px!important}',

'}'

].join('\n');
document.head.appendChild(s);

/* ── Visual Viewport resize: Input-Bar bleibt sichtbar bei Tastatur ── */
if(window.visualViewport){
    var bar=null;
    function adjustForKeyboard(){
        bar=bar||document.querySelector('.cr-input-bar');
        if(!bar)return;
        var diff=window.innerHeight-visualViewport.height;
        if(diff>100){
            /* Tastatur offen */
            bar.style.paddingBottom=(diff>0?'6px':'');
            var msgs=document.getElementById('cr-msgs');
            if(msgs) msgs.scrollTop=msgs.scrollHeight;
        }else{
            bar.style.paddingBottom='';
        }
    }
    visualViewport.addEventListener('resize',adjustForKeyboard);
    visualViewport.addEventListener('scroll',adjustForKeyboard);
}

/* ── Touch: Emoji-Panel bei Scroll schließen ── */
document.addEventListener('touchmove',function(){
    var panel=document.querySelector('.cr-emoji-panel');
    if(panel&&!panel.contains(document.elementFromPoint(window.innerWidth/2,window.innerHeight-100))){
        /* Nur schließen wenn außerhalb gescrollt */
    }
},{passive:true});

/* ── Close emoji on outside tap ── */
document.addEventListener('click',function(e){
    if(!e.target.closest('.cr-emoji-panel')&&!e.target.closest('.cr-emoji-toggle')){
        var p=document.querySelector('.cr-emoji-panel');
        if(p) p.remove();
    }
});

})();
