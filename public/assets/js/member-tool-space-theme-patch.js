/**
 * member-tool-space-theme-patch.js v1.4
 * v1.4: FIX unsichtbares X im Dark Mode. Tools werden fast immer ueber
 *       member-tool-paywall-patch.js geoeffnet — dessen Overlay heisst
 *       #gl-tpw-frame und der Button .gl-tpw-x (nicht #wast-close). Die
 *       v1.3-Regeln griffen dort nicht: schwarzes X auf dunklem Panel.
 *       Beide Overlays bekommen jetzt identisch den weissen Floating-Button.
 *       WICHTIG: .gl-tpw-x gibt es auch in der Paywall (#gl-tpw-pay) als
 *       "Schliessen"-Textzeile — deshalb strikt auf #gl-tpw-frame scopen.
 * v1.3: Tool-Overlay Close-Button. Die leere Kopfleiste ueber dem Tool fraß
 *       auf dem Handy ~46px Höhe. Jetzt liegt sie absolut über dem iframe,
 *       der X sitzt als runder Floating-Button oben rechts.
 * v1.2: FIX Layout-Bug. Die Icon-Regeln zielten auf `.wast-card>div:first-child`
 *       — das ist aber die KOPFZEILE (Icon + Badge, display:flex). Sie wurde
 *       dadurch auf 46px gequetscht, der Preis-/Punkte-Badge brach um und lief
 *       aus der Karte. Korrekter Selektor:
 *       `.wast-card>div:first-child>div:first-child` (die Icon-Kachel).
 * v1.1: + DARK MODE (body.dark) fuer die Tool-Kacheln.
 *       Der Renderer (member-space-tools.js v2.1) setzt harte Inline-Styles
 *       (#fff, #e5e7eb, #111827, #6b7280) UND JS-Hover-Handler, die
 *       borderColor bei mouseout auf '#e5e7eb' zuruecksetzen. Deshalb
 *       brauchen alle Dark-Regeln !important.
 *       Badges (Gratis / Premium-Preis) sind Inline-Gradients -> per
 *       [style*=]-Treffer auf die Hex-Werte adressiert.
 * v1.0: Premium-Polish (Light) fuer #wast-grid / .wast-card / #wast-overlay.
 * Reines CSS-Injection — keine Logik, kein Observer, additiv & risikofrei.
 */
(function () {
'use strict';

if (document.getElementById('gl-wast-theme')) return;
var st = document.createElement('style');
st.id = 'gl-wast-theme';
st.textContent =
  /* ══ LIGHT ═════════════════════════════════════════ */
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

  /* Kopfzeile (Icon + Badge) — v1.2: darf NICHT verkleinert werden */
  '.wast-card>div:first-child{width:100%!important;gap:6px!important;}' +

  /* Icon-Kachel (erstes Kind der Kopfzeile) */
  '.wast-card>div:first-child>div:first-child{' +
    'width:46px!important;height:46px!important;' +
    'border-radius:13px!important;font-size:23px!important;' +
    'background:linear-gradient(135deg,#eef2ff,#e0e7ff)!important;' +
    'box-shadow:inset 0 0 0 1px rgba(99,102,241,.12);' +
  '}' +

  /* Badge: nie umbrechen, immer kompakt */
  '.wast-card>div:first-child>span{white-space:nowrap!important;align-self:flex-start;}' +

  /* Titel + Beschreibung */
  '.wast-card>div:nth-child(2){font-weight:700!important;font-size:.92rem!important;' +
    'letter-spacing:-.01em;color:#0f172a;}' +
  '.wast-card>div:nth-child(3){color:#64748b!important;font-size:.76rem!important;line-height:1.4!important;}' +

  /* Tool-Overlay (iframe-Modal aus member-space-tools.js + Paywall-Patch) */
  '#wast-overlay>div,#gl-tpw-frame>div{border-radius:20px!important;' +
    'box-shadow:0 24px 70px rgba(0,0,0,.35)!important;position:relative!important;}' +

  /* ══ v1.3/v1.4: Floating Close-Icon oben rechts (beide Overlays) ══ */
  /* Kopfleiste aus dem Flow nehmen -> iframe nutzt volle Hoehe */
  '#wast-overlay>div>div:first-child,#gl-tpw-frame>div>div:first-child{' +
    'position:absolute!important;top:0;right:0;left:auto;width:auto!important;' +
    'padding:8px!important;padding-top:calc(8px + env(safe-area-inset-top,0px))!important;' +
    'background:transparent!important;border-bottom:none!important;z-index:6;' +
  '}' +
  '#wast-overlay #wast-close,#gl-tpw-frame .gl-tpw-x{' +
    'width:36px;height:36px;display:flex;align-items:center;justify-content:center;' +
    'border-radius:50%!important;background:rgba(17,24,39,.55)!important;' +
    'color:#fff!important;font-size:1.05rem!important;padding:0!important;margin:0!important;' +
    'border:1px solid rgba(255,255,255,.22)!important;' +
    'box-shadow:0 2px 10px rgba(0,0,0,.3);backdrop-filter:blur(4px);' +
    'transition:background .15s,transform .15s;' +
  '}' +
  '#wast-overlay #wast-close:hover,#gl-tpw-frame .gl-tpw-x:hover{background:rgba(17,24,39,.8)!important;}' +
  '#wast-overlay #wast-close:active,#gl-tpw-frame .gl-tpw-x:active{transform:scale(.92);}' +

  /* Mobile */
  '@media(max-width:480px){' +
    '#wast-grid{grid-template-columns:repeat(2,1fr)!important;gap:10px!important;}' +
    '.wast-card{padding:13px!important;min-height:120px!important;}' +
    '.wast-card>div:first-child>div:first-child{width:40px!important;height:40px!important;font-size:20px!important;}' +
    '#wast-overlay #wast-close,#gl-tpw-frame .gl-tpw-x{width:40px;height:40px;font-size:1.15rem!important;}' +
  '}' +

  /* ══ DARK MODE (body.dark) ═════════════════════════ */

  /* Flaeche hinter dem Grid */
  'body.dark #wast-body{background:var(--wad-bg,#0b141a)!important;}' +

  /* Karte: heller Gradient -> Panel-Ton */
  'body.dark .wast-card{' +
    'background:var(--wad-panel-2,#1f2c33)!important;' +
    'border-color:var(--wad-bdr,#2a3942)!important;' +
    'box-shadow:0 2px 10px rgba(0,0,0,.35)!important;' +
  '}' +
  /* Hover-Border: ueberschreibt den JS-mouseout-Reset auf #e5e7eb */
  'body.dark .wast-card:hover{border-color:var(--wad-accent,#00a884)!important;}' +
  'body.dark .wast-card:hover{box-shadow:0 6px 20px rgba(0,0,0,.5)!important;}' +

  /* Icon-Kachel: heller Indigo-Verlauf -> dezent dunkel */
  'body.dark .wast-card>div:first-child>div:first-child{' +
    'background:rgba(99,102,241,.16)!important;' +
    'box-shadow:inset 0 0 0 1px rgba(129,140,248,.25);' +
  '}' +

  /* Titel + Beschreibung */
  'body.dark .wast-card>div:nth-child(2){color:var(--wad-text,#e9edef)!important;}' +
  'body.dark .wast-card>div:nth-child(3){color:#a8b8bf!important;}' +

  /* Badges (Inline-Styles im Renderer) */
  /* Gratis: background:#d1fae5 / color:#047857 */
  'body.dark .wast-card span[style*="#d1fae5"]{' +
    'background:rgba(16,185,129,.16)!important;color:#6ee7b7!important;}' +
  /* Premium: linear-gradient(135deg,#fde68a,#fcd34d) / color:#92400e */
  'body.dark .wast-card span[style*="#fde68a"]{' +
    'background:rgba(251,191,36,.18)!important;color:#fcd34d!important;}' +

  /* Kopfzeile des Space (wa-ct-head) — Sub-Text */
  'body.dark #wast-body .wast-card{color:var(--wad-text,#e9edef);}' +

  /* Lade-/Leer-/Fehlerzustand (opacity:.45 auf dunkel zu schwach) */
  'body.dark #wast-grid>div[style*="opacity:.45"]{opacity:.8!important;color:#a8b8bf!important;}' +

  /* Tool-Overlay: weisser Modal-Rahmen -> dunkel */
  'body.dark #wast-overlay>div,body.dark #gl-tpw-frame>div{' +
    'background:var(--wad-panel,#111b21)!important;}' +
  'body.dark #wast-overlay>div>div:first-child,body.dark #gl-tpw-frame>div>div:first-child{' +
    'border-bottom-color:transparent!important;background:transparent!important;}' +
  /* v1.4: X bleibt in JEDEM Modus weiss auf dunklem Kreis */
  'body.dark #wast-overlay #wast-close,body.dark #gl-tpw-frame .gl-tpw-x{' +
    'color:#fff!important;background:rgba(17,24,39,.7)!important;}';
document.head.appendChild(st);

})();
