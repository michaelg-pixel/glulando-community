/**
 * member-support-dark-patch.js v1.0 (24.07.2026)
 *
 * Dark-Mode-Anpassung fuer /support. Die Seite rendert Inline-Styles mit
 * hellen Hex-Werten (FAQ-Card #F8FAFC/#EFF6FF, Border #DBEAFE,
 * Chat-Bubbles #F0FDF4/#EFF6FF) — auf dunklem Hintergrund unlesbar.
 *
 * Reines CSS, scoped auf body.dark #support-root. Kein Eingriff in
 * member-support.js (kein Re-Render, kein Race). Pure ASCII.
 */
(function () {
  'use strict';

  if (document.getElementById('gl-support-dark-css')) return;

  var S = 'body.dark #support-root';

  var css = ''
    /* ---- Karten allgemein ---- */
    + S + ' .card {'
    + '  background: #182229 !important;'
    + '  border: 1px solid #2a3942 !important;'
    + '  color: #e9edef !important;'
    + '}'
    + S + ' h1,' + S + ' h2,' + S + ' h3 { color: #e9edef !important; }'
    + S + ' .text-muted { color: #8696a0 !important; }'

    /* ---- FAQ-Card (ueberschreibt Inline-Gradient) ---- */
    + S + ' .card.mt-6 {'
    + '  background: #182229 !important;'
    + '  background-image: none !important;'
    + '  border-color: #2a3942 !important;'
    + '}'
    + S + ' .faq-item { border-bottom-color: #2a3942 !important; }'
    + S + ' .faq-q { color: #e9edef !important; }'
    + S + ' .faq-q:hover { background: rgba(255,255,255,.03) !important; }'
    + S + ' .faq-q .font-semibold { color: #e9edef !important; }'
    + S + ' .faq-a { color: #b6c0c6 !important; }'
    + S + ' .faq-chevron { color: #8696a0 !important; }'

    /* ---- Ticket-Karten ---- */
    + S + ' .support-ticket-card { background: #182229 !important; }'
    + S + ' .support-ticket-card:hover { background: #202c33 !important; }'
    + S + ' .support-ticket-card .font-semibold { color: #e9edef !important; }'

    /* ---- Formular ---- */
    + S + ' .form-label { color: #b6c0c6 !important; }'
    + S + ' .form-input,'
    + S + ' .form-textarea,'
    + S + ' #reply-msg {'
    + '  background: #2a3942 !important;'
    + '  border-color: #3b4a54 !important;'
    + '  color: #e9edef !important;'
    + '}'
    + S + ' .form-input::placeholder,'
    + S + ' .form-textarea::placeholder,'
    + S + ' #reply-msg::placeholder { color: #8696a0 !important; }'
    + S + ' .cat-chip {'
    + '  background: #2a3942 !important;'
    + '  border-color: #3b4a54 !important;'
    + '  color: #d1d7db !important;'
    + '}'
    + S + ' .cat-chip.active {'
    + '  background: var(--primary, #1E40AF) !important;'
    + '  border-color: var(--primary, #1E40AF) !important;'
    + '  color: #fff !important;'
    + '}'

    /* ---- Chat-Detail ---- */
    + S + ' #msg-scroll { background: #0b141a !important; }'
    /* Bubbles: Inline-BG per Attribut-Selektor treffen */
    + S + ' #msg-scroll div[style*="#F0FDF4"] {'
    + '  background: #1f2c22 !important; color: #e9edef !important;'
    + '}'
    + S + ' #msg-scroll div[style*="#EFF6FF"] {'
    + '  background: #1c2733 !important; color: #e9edef !important;'
    + '}'
    + S + ' #msg-scroll audio { filter: invert(.9) hue-rotate(180deg); }'

    /* ---- Zurueck-Button (Immersive-Shell) ---- */
    + 'body.dark #gl-support-back {'
    + '  background: #202c33 !important;'
    + '  color: #e9edef !important;'
    + '  border-color: #2a3942 !important;'
    + '}'
    + 'body.dark #gl-support-back:hover { background: #2a3942 !important; }';

  var s = document.createElement('style');
  s.id = 'gl-support-dark-css';
  s.textContent = css;
  document.head.appendChild(s);
})();
