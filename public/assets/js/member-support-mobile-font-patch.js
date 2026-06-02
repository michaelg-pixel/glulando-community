/**
 * member-support-mobile-font-patch.js v1.0 (02.06.2026)
 *
 * Verbessert die mobile Lesbarkeit der Support-Seite (/support).
 * Hebt zu kleine Schriftgroessen an (11px/text-sm -> lesbar), groessere
 * Zeilenhoehe, groessere Touch-Targets fuer Inputs/Buttons.
 *
 * Reines CSS, nur <=768px, scoped auf #support-root + Support-Shell.
 * member-support.js bleibt unangetastet (separater Patch).
 */
(function () {
  'use strict';

  if (document.getElementById('gl-support-mobile-font-css')) return;

  var s = document.createElement('style');
  s.id = 'gl-support-mobile-font-css';
  s.textContent = [
    '@media (max-width: 768px) {',
    /* Seitentitel kompakter, aber gut lesbar */
    '  #support-root .page-title { font-size: 20px !important; line-height: 1.3; }',

    /* Sektions-Ueberschriften (Offene Anfragen / Erledigt) lesbarer */
    '  #support-root h3.text-sm { font-size: 13px !important; }',

    /* Ticket-Karten: Betreff + Meta groesser */
    '  #support-root .support-ticket-card .font-semibold { font-size: 15px !important; line-height: 1.35; }',
    '  #support-root .support-ticket-card .text-sm,',
    '  #support-root .support-ticket-card .badge { font-size: 13px !important; }',

    /* Generelle .text-sm im Support-Bereich anheben (Standard war zu klein) */
    '  #support-root .text-sm { font-size: 14px !important; line-height: 1.6; }',

    /* FAQ-Box lesbarer */
    '  #support-root .card .text-sm { font-size: 14px !important; }',

    /* Formular: Labels + Inputs + Textarea groesser, 16px verhindert iOS-Zoom */
    '  #support-root .form-label { font-size: 14px !important; }',
    '  #support-root .form-input,',
    '  #support-root .form-textarea { font-size: 16px !important; line-height: 1.5; }',

    /* Kategorie-Chips: groesserer Tap-Bereich */
    '  #support-root .cat-chip { font-size: 14px !important; padding: 8px 14px !important; }',

    /* Chat-Detail: Nachrichten-Text + Bubble-Labels lesbarer */
    '  #support-root #msg-scroll .text-sm { font-size: 15px !important; line-height: 1.55; }',
    '  #support-root #msg-scroll .font-semibold { font-size: 13px !important; }',

    /* Zeitstempel (waren 11px) auf mind. 12px */
    '  #support-root [style*="font-size:11px"],',
    '  #support-root [style*="font-size: 11px"] { font-size: 12px !important; }',

    /* Antwort-Eingabe im Chat: 16px gegen iOS-Zoom */
    '  #support-root #reply-msg { font-size: 16px !important; }',

    /* Buttons im Support etwas groesser/touch-freundlich */
    '  #support-root .btn { font-size: 14px !important; }',
    '}'
  ].join('\n');

  document.head.appendChild(s);
})();
