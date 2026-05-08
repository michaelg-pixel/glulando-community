/**
 * member-wa-list-collapse-patch.js v1.0
 * ---------------------------------------------------------------
 * Schmalere Community-Liste auf Desktop + Toggle zum Einklappen.
 * Default: 220-280px statt vorher 280-380px → Feed wird breiter.
 * Collapsed: 64px Mini-Strip (nur Community-Avatare) → max. Feed.
 * State persistent in localStorage. Mobil: keine Änderung.
 * Greift NUR per CSS in .wa-list ein, kein DOM-Umbau.
 * ---------------------------------------------------------------
 */
(function(){
'use strict';

var KEY    = 'gl_wa_list_collapsed';
var BTN_ID = 'wa-list-collapse-btn';
var CSS_ID = 'wa-list-collapse-css';

function isCollapsed(){
  try { return localStorage.getItem(KEY) === '1'; } catch(e){ return false; }
}
function setCollapsed(v){
  try { localStorage.setItem(KEY, v ? '1' : '0'); } catch(e){}
}

function injectCSS(){
  if(document.getElementById(CSS_ID)) return;
  var s = document.createElement('style');
  s.id = CSS_ID;
  s.textContent = [
    /* Default schmaler (220-280 statt 280-380) */
    '@media(min-width:769px){',
    '  .wa-list{width:clamp(220px,20vw,280px) !important;transition:width .2s ease;position:relative}',
    '}',
    /* Collapsed-Mode (Desktop): nur 64px, alles versteckt außer Avatare */
    '@media(min-width:769px){',
    '  body.wa-list-collapsed .wa-list{width:64px !important;overflow:hidden}',
    '  body.wa-list-collapsed .wa-list .wa-lh,',
    '  body.wa-list-collapsed .wa-list .wa-search,',
    '  body.wa-list-collapsed .wa-list .wa-filters,',
    '  body.wa-list-collapsed .wa-list .wa-com-label{display:none !important}',
    '  body.wa-list-collapsed .wa-list .wa-it-info,',
    '  body.wa-list-collapsed .wa-list .wa-com-join,',
    '  body.wa-list-collapsed .wa-list .wa-it-time,',
    '  body.wa-list-collapsed .wa-list .wa-badge{display:none !important}',
    '  body.wa-list-collapsed .wa-list .wa-it{justify-content:center;padding:10px 0;gap:0}',
    '  body.wa-list-collapsed .wa-list .wa-items{padding-top:48px}',
    '}',
    /* Toggle-Button */
    '#' + BTN_ID + '{',
    '  position:absolute;top:18px;right:10px;z-index:5;',
    '  width:26px;height:26px;border-radius:6px;cursor:pointer;',
    '  display:flex;align-items:center;justify-content:center;',
    '  background:rgba(0,0,0,.04);border:1px solid transparent;',
    '  color:#54656f;opacity:.65;transition:all .15s;padding:0',
    '}',
    '#' + BTN_ID + ':hover{opacity:1;background:rgba(0,0,0,.08)}',
    '#' + BTN_ID + ' svg{width:14px;height:14px;transition:transform .25s}',
    /* Collapsed: Button zentriert oben sichtbar */
    'body.wa-list-collapsed #' + BTN_ID + '{',
    '  top:14px;right:auto;left:50%;transform:translateX(-50%);',
    '  background:#fff;border-color:#e2e8f0;opacity:1',
    '}',
    'body.wa-list-collapsed #' + BTN_ID + ' svg{transform:rotate(180deg)}',
    /* Dark-Mode */
    'body.dark #' + BTN_ID + '{background:rgba(255,255,255,.06);color:#cbd5e1}',
    'body.dark.wa-list-collapsed #' + BTN_ID + '{background:#1f2937;border-color:#374151}',
    /* Mobil: Toggle ausblenden, Collapse-CSS overriden */
    '@media(max-width:768px){',
    '  #' + BTN_ID + '{display:none !important}',
    '  body.wa-list-collapsed .wa-list{width:100% !important;overflow:visible}',
    '  body.wa-list-collapsed .wa-list .wa-lh,',
    '  body.wa-list-collapsed .wa-list .wa-search,',
    '  body.wa-list-collapsed .wa-list .wa-filters,',
    '  body.wa-list-collapsed .wa-list .wa-com-label,',
    '  body.wa-list-collapsed .wa-list .wa-it-info,',
    '  body.wa-list-collapsed .wa-list .wa-com-join,',
    '  body.wa-list-collapsed .wa-list .wa-it-time,',
    '  body.wa-list-collapsed .wa-list .wa-badge{display:revert !important}',
    '  body.wa-list-collapsed .wa-list .wa-it{justify-content:flex-start;padding:12px 16px;gap:12px}',
    '  body.wa-list-collapsed .wa-list .wa-items{padding-top:0}',
    '}'
  ].join('\n');
  document.head.appendChild(s);
}

function applyState(){
  if(!document.body) return;
  if(isCollapsed()) document.body.classList.add('wa-list-collapsed');
  else document.body.classList.remove('wa-list-collapsed');
}

function placeBtn(){
  var list = document.querySelector('.wa-list');
  if(!list) return false;
  if(document.getElementById(BTN_ID)) return true;
  var btn = document.createElement('button');
  btn.id = BTN_ID;
  btn.type = 'button';
  btn.title = 'Liste ein-/ausblenden';
  btn.setAttribute('aria-label', 'Liste ein-/ausblenden');
  btn.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" ' +
    'stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">' +
    '<polyline points="15 18 9 12 15 6"></polyline></svg>';
  btn.onclick = function(e){
    e.stopPropagation();
    setCollapsed(!isCollapsed());
    applyState();
  };
  list.appendChild(btn);
  return true;
}

function init(){
  injectCSS();
  applyState();
  placeBtn();
}

// Initial run
init();

// Polling (SPA-Render kann verzögert sein)
var tries = 0;
var poll = setInterval(function(){
  tries++;
  placeBtn();
  applyState();
  if(tries > 40) clearInterval(poll); // 20 Sek
}, 500);

// MutationObserver: bei SPA-Re-Render Button neu setzen
var mo = new MutationObserver(function(){
  if(document.querySelector('.wa-list') && !document.getElementById(BTN_ID)){
    placeBtn();
    applyState();
  }
});
if(document.body) mo.observe(document.body, {childList:true, subtree:true});

window.addEventListener('popstate', applyState);
})();
