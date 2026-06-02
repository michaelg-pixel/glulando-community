/**
 * member-support-mobile-font-patch.js v2.1 (02.06.2026)
 *
 * Mobile UX-Fixes fuer /support (<=768px):
 *  - Kategorie-Chips: umbrechen statt ueberlappen, lesbare Schrift
 *  - Footer (KI-Hinweis + Senden-Button): umbrechen statt Overlap,
 *    Button full-width
 *  - Doppelten "Zurueck": fixer Shell-Button (#gl-support-back) auf Mobile
 *    ausblenden — die seiteneigenen Zurueck-Buttons (Liste/Detail) bleiben,
 *    da sie kontextrichtig navigieren (Detail -> Liste).
 *  - Groessere, lesbare Schrift + iOS-Zoom-Schutz (16px Inputs)
 *
 * Reines CSS, scoped auf #support-root + Support-Shell.
 * member-support.js bleibt unangetastet (separater Patch).
 */
(function () {
  'use strict';

  if (document.getElementById('gl-support-mobile-font-css')) return;

  var s = document.createElement('style');
  s.id = 'gl-support-mobile-font-css';
  s.textContent = [
    '@media (max-width: 768px) {',

    /* ── Doppelten fixen Shell-Zurueck-Button auf Mobile ausblenden ── */
    '  body.gl-support-immersive #gl-support-back { display: none !important; }',

    /* ── Titel / Ueberschriften ── */
    '  #support-root .page-title { font-size: 20px !important; line-height: 1.3; }',
    '  #support-root h2 { font-size: 19px !important; }',
    '  #support-root h3.text-sm { font-size: 13px !important; }',

    /* ── Allgemeine Lesbarkeit ── */
    '  #support-root .text-sm { font-size: 14px !important; line-height: 1.6; }',

    /* ── Ticket-Karten ── */
    '  #support-root .support-ticket-card .font-semibold { font-size: 15px !important; line-height: 1.35; }',
    '  #support-root .support-ticket-card .text-sm,',
    '  #support-root .support-ticket-card .badge { font-size: 13px !important; }',

    /* ── Formular-Felder (16px = kein iOS-Zoom) ── */
    '  #support-root .form-label { font-size: 14px !important; }',
    '  #support-root .form-input,',
    '  #support-root .form-textarea,',
    '  #support-root #reply-msg { font-size: 16px !important; line-height: 1.5; }',

    /* ── Kategorie-Chips: sauberer Umbruch, kein Overlap ── */
    '  #support-root #cat-chips {',
    '    display: flex !important; flex-wrap: wrap !important; gap: 8px !important;',
    '  }',
    '  #support-root .cat-chip {',
    '    font-size: 14px !important; padding: 8px 14px !important;',
    '    white-space: nowrap !important; flex: 0 0 auto !important;',
    '    width: auto !important; line-height: 1.2 !important;',
    '    display: inline-flex !important; align-items: center !important; gap: 6px !important;',
    '  }',

    /* ── Footer (KI-Hinweis + Senden): umbrechen, Button full-width ── */
    '  #support-root .card .flex.justify-between.items-center {',
    '    flex-direction: column !important; align-items: stretch !important; gap: 12px !important;',
    '  }',
    '  #support-root #submit-ticket {',
    '    width: 100% !important; justify-content: center !important;',
    '    font-size: 15px !important; padding: 12px 16px !important; white-space: nowrap !important;',
    '  }',

    /* ── Chat-Detail ── */
    '  #support-root #msg-scroll .text-sm { font-size: 15px !important; line-height: 1.55; }',
    '  #support-root #msg-scroll .font-semibold { font-size: 13px !important; }',
    '  #support-root [style*="font-size:11px"],',
    '  #support-root [style*="font-size: 11px"] { font-size: 12px !important; }',

    /* ── Buttons generell ── */
    '  #support-root .btn { font-size: 14px !important; }',
    '}'
  ].join('\n');

  document.head.appendChild(s);
})();
