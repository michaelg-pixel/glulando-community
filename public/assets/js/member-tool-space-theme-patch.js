/**
 * member-tool-space-theme-patch.js v1.0
 * Premium-Polish fuer die Tool-Kachel-Ansicht in Ressourcen-Spaces
 * (member-space-tools.js: #wast-grid / .wast-card / Overlay #wast-overlay).
 * Reines CSS-Injection (!important gegen Inline-Styles) — keine Logik,
 * kein Observer, additiv & risikofrei.
 */
(function () {
'use strict';

if (document.getElementById('gl-wast-theme')) return;
var st = document.createElement('style');
st.id = 'gl-wast-theme';
st.textContent =
  /* Grid */
  '#wast-grid{gap:14px!important;}' +
  '#wast-body{background:linear-gradient(180deg,#f8fafc,#fff 30%);}' +

  /* Karte */
  '.wast-card{' +
    'background:linear-gradient(180deg,#ffffff,#fafbff)!important;' +
    'border:1px solid #e8eaf2!important;' +
    'border-radius:18px!important;' +
    'padding:16px!important;' +
    'min-height:132px!important;' +
    'box-shadow:0 2px 10px rgba(15,23,42,.05)!important;' +
    'transition:box-shadow .2s,transform .2s,border-color .2s!important;' +
    'position:relative;overflow:hidden;' +
  '}' +
  '.wast-card::after{content:"";position:absolute;top:0;left:0;right:0;height:3px;' +
    'background:linear-gradient(90deg,#8b5cf6,#6366f1,#3b82f6);opacity:0;transition:opacity .2s;}' +
  '.wast-card:hover{border-color:#c7d2fe!important;}' +
  '.wast-card:hover::after{opacity:1;}' +
  '.wast-card:active{transform:scale(.98)!important;}' +

  /* Icon-Kachel (erstes Kind-Div) */
  '.wast-card>div:first-child{' +
    'width:46px!important;height:46px!important;' +
    'border-radius:13px!important;font-size:23px!important;' +
    'background:linear-gradient(135deg,#eef2ff,#e0e7ff)!important;' +
    'box-shadow:inset 0 0 0 1px rgba(99,102,241,.12);' +
  '}' +

  /* Titel + Beschreibung */
  '.wast-card>div:nth-child(2){font-weight:700!important;font-size:.92rem!important;' +
    'letter-spacing:-.01em;color:#0f172a;}' +
  '.wast-card>div:nth-child(3){color:#64748b!important;font-size:.76rem!important;line-height:1.4!important;}' +

  /* Tool-Overlay (iframe-Modal aus member-space-tools.js + Paywall-Patch) */
  '#wast-overlay>div,#gl-tpw-frame>div{border-radius:20px!important;' +
    'box-shadow:0 24px 70px rgba(0,0,0,.35)!important;}' +

  /* Mobile */
  '@media(max-width:480px){' +
    '#wast-grid{grid-template-columns:repeat(2,1fr)!important;gap:10px!important;}' +
    '.wast-card{padding:13px!important;min-height:120px!important;}' +
  '}';
document.head.appendChild(st);

})();
