/**
 * community-reactions-compact-patch.js v1.0
 * Reaktions-Leiste in den Feed-Cards kompakt + linksbuendig.
 *
 * Problem: .wfc-actions button / .cf-card-actions button haben flex:1 —
 * jeder Emoji-Button wird auf 1/6 der Kartenbreite gestreckt. Im Dark Mode
 * ist der Button-Hintergrund sichtbar -> sehr grosse Bubbles mit viel Abstand.
 *
 * Loesung: reines CSS-Override, kein Re-Render, keine Logik-Aenderung.
 * flex:1 -> flex:0 0 auto, kleine Paddings, kleiner Gap, links ausgerichtet.
 * Touch-Target bleibt >=32px (mobil).
 */
(function () {
'use strict';

var ID = 'gl-react-compact-css';
if (document.getElementById(ID)) return;

var css = [
    /* Leiste: links ausgerichtet, kleiner Abstand */
    '.wfc-actions,.cf-card-actions{',
      'display:flex!important;align-items:center;justify-content:flex-start!important;',
      'gap:4px!important;flex-wrap:wrap;padding-top:2px}',

    /* Emoji-Buttons: kompakte Pille statt gestreckter Bubble */
    '.wfc-actions .react-btn,.cf-card-actions .react-btn{',
      'flex:0 0 auto!important;width:auto!important;min-width:0!important;',
      'padding:5px 8px!important;margin:0!important;',
      'min-height:32px;display:inline-flex;align-items:center;justify-content:center;gap:3px;',
      'font-size:15px!important;line-height:1!important;border-radius:14px!important}',

    /* Zaehler neben dem Emoji */
    '.wfc-actions .react-btn span,.cf-card-actions .react-btn span{',
      'font-size:11px;font-weight:600}',

    /* Kommentar-Button: direkt hinter den Emojis, nicht gestreckt */
    '.wfc-actions .comment-toggle,.cf-card-actions .comment-toggle{',
      'flex:0 0 auto!important;width:auto!important;',
      'padding:5px 8px!important;margin-left:4px!important;',
      'min-height:32px;display:inline-flex;align-items:center;gap:4px;',
      'font-size:12px!important;white-space:nowrap}',

    /* sehr schmale Screens: Kommentar-Label darf umbrechen statt zu ueberlaufen */
    '@media(max-width:360px){',
      '.wfc-actions .react-btn,.cf-card-actions .react-btn{padding:5px 7px!important}',
      '.wfc-actions .comment-toggle,.cf-card-actions .comment-toggle{font-size:11px!important}}'
].join('');

var s = document.createElement('style');
s.id = ID;
s.textContent = css;
document.head.appendChild(s);

})();
