/**
 * glulando — Admin Home Mobile Patch v1.0
 * Mobile-Optimierung fuer /admin/home (KI-Home Chat)
 * - Bottom-Bar: Chips scrollen horizontal, Input volle Breite
 * - Wave-Bubble kleiner auf Mobile
 * - Messages: volle Breite
 * - Sticky bottom, kein Overflow-Problem
 */
(function(){
if(document.getElementById('ah-mobile-css')) return;
var s = document.createElement('style'); s.id = 'ah-mobile-css';
s.textContent = [

/* ===== Mobile <= 768px ===== */
'@media(max-width:768px){',

  /* Bottom-Bar: vertikal stacken */
  '#ah-bottom{',
    'flex-wrap:wrap;',
    'padding:8px 10px;',
    'gap:8px',
  '}',

  /* Wave-Bubble kleiner */
  '#ah-wave{width:36px;height:36px}',

  /* Chips: eigene Zeile, horizontal scrollbar */
  '#ah-chips{',
    'order:1;',
    'width:100%;',
    'max-width:100%;',
    'overflow-x:auto;',
    'gap:6px;',
    'padding-bottom:2px;',
    '-webkit-overflow-scrolling:touch',
  '}',
  '.ah-chip{padding:5px 10px;font-size:11px}',

  /* Input-Zeile: Wave + Input + Send */
  '#ah-wave{order:2}',
  '#ah-input{order:3;flex:1;min-width:0;padding:9px 14px;font-size:14px}',
  '#ah-send{order:4;width:36px;height:36px;font-size:14px}',

  /* Messages: mehr Platz */
  '#ah-msgs{padding:12px 12px}',
  '.ah-bub{max-width:90%;font-size:14px;padding:10px 14px}',
  '.ah-dot{width:28px;height:28px}',
  '.ah-msg{gap:8px}',

  /* Action-Buttons im Welcome */
  '.ah-actions{gap:6px}',
  '.ah-act{padding:8px 14px;font-size:12px}',

  /* Header-Bar */
  '#ah-bar{padding:8px 12px}',
  '#ah-title{font-size:14px}',
  '#ah-status{font-size:10px;padding:2px 8px}',

'}',

/* ===== Small phones <= 400px ===== */
'@media(max-width:400px){',
  '.ah-bub{max-width:95%;font-size:13px}',
  '#ah-chips{gap:4px}',
  '.ah-chip{padding:4px 8px;font-size:10px}',
  '#ah-input{padding:8px 12px;font-size:13px}',
  '#ah-wave{width:32px;height:32px}',
  '#ah-send{width:34px;height:34px}',
  '.ah-actions{flex-direction:column}',
  '.ah-act{width:100%;text-align:center}',
'}'

].join('\n');
document.head.appendChild(s);
})();
