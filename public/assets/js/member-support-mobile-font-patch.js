/**
 * member-support-mobile-font-patch.js v2.2 (02.06.2026)
 *
 * Mobile UX-Fixes fuer /support (max 768px). Reines CSS, scoped auf
 * #support-root + Support-Shell. Pure ASCII (keine Sonderzeichen),
 * um Encoding-Probleme ueber die MCP-Bridge auszuschliessen.
 *
 * - Kategorie-Chips: umbrechen statt ueberlappen
 * - Footer (KI-Hinweis + Senden): umbrechen, Button full-width
 * - Doppelten fixen Shell-Zurueck-Button auf Mobile ausblenden
 * - Groessere, lesbare Schrift + 16px Inputs (kein iOS-Zoom)
 */
(function () {
  'use strict';

  if (document.getElementById('gl-support-mobile-font-css')) return;

  var css = ''
    + '@media (max-width: 768px) {'
    + '  body.gl-support-immersive #gl-support-back { display: none !important; }'
    + '  #support-root .page-title { font-size: 20px !important; line-height: 1.3; }'
    + '  #support-root h2 { font-size: 19px !important; }'
    + '  #support-root h3.text-sm { font-size: 13px !important; }'
    + '  #support-root .text-sm { font-size: 14px !important; line-height: 1.6; }'
    + '  #support-root .support-ticket-card .font-semibold { font-size: 15px !important; line-height: 1.35; }'
    + '  #support-root .support-ticket-card .text-sm,'
    + '  #support-root .support-ticket-card .badge { font-size: 13px !important; }'
    + '  #support-root .form-label { font-size: 14px !important; }'
    + '  #support-root .form-input,'
    + '  #support-root .form-textarea,'
    + '  #support-root #reply-msg { font-size: 16px !important; line-height: 1.5; }'
    + '  #support-root #cat-chips { display: flex !important; flex-wrap: wrap !important; gap: 8px !important; }'
    + '  #support-root .cat-chip {'
    + '    font-size: 14px !important; padding: 8px 14px !important;'
    + '    white-space: nowrap !important; flex: 0 0 auto !important;'
    + '    width: auto !important; line-height: 1.2 !important;'
    + '    display: inline-flex !important; align-items: center !important; gap: 6px !important;'
    + '  }'
    + '  #support-root .card .flex.justify-between.items-center {'
    + '    flex-direction: column !important; align-items: stretch !important; gap: 12px !important;'
    + '  }'
    + '  #support-root #submit-ticket {'
    + '    width: 100% !important; justify-content: center !important;'
    + '    font-size: 15px !important; padding: 12px 16px !important; white-space: nowrap !important;'
    + '  }'
    + '  #support-root #msg-scroll .text-sm { font-size: 15px !important; line-height: 1.55; }'
    + '  #support-root #msg-scroll .font-semibold { font-size: 13px !important; }'
    + '  #support-root .btn { font-size: 14px !important; }'
    + '}';

  var s = document.createElement('style');
  s.id = 'gl-support-mobile-font-css';
  s.textContent = css;
  document.head.appendChild(s);
})();
