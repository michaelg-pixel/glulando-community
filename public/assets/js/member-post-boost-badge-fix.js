/**
 * member-post-boost-badge-fix.js v1.0
 *
 * UI-Fix: Der "Geboostet"-Badge (.m-pb-crown) hatte gelben Gradient mit
 * dunkelbrauner Schrift — auf weißem Post-Hintergrund schlecht lesbar.
 *
 * Neue Optik: tiefes Amber/Orange + weiße Schrift mit Textschatten +
 * dezenter Border. Klar lesbar, premium-mäßig, Krone-Emoji bleibt unverändert.
 *
 * Lädt NACH member-post-boost.js und member-post-boost-cf-patch.js.
 */
(function () {
    'use strict';
    if (document.getElementById('m-pb-badge-fix-css')) return;
    var s = document.createElement('style');
    s.id = 'm-pb-badge-fix-css';
    s.textContent = [
        '.m-pb-crown{',
        'background:linear-gradient(135deg,#D97706,#B45309) !important;',
        'color:#fff !important;',
        'border:1px solid rgba(255,255,255,.35) !important;',
        'box-shadow:0 2px 8px rgba(180,83,9,.45) !important;',
        'text-shadow:0 1px 1px rgba(0,0,0,.3);',
        'padding:4px 10px !important;',
        'letter-spacing:.3px;',
        'font-size:11px !important;',
        '}',
        '.m-pb-crown .m-pb-ico{text-shadow:none}',
        // Mobile: etwas kompakter
        '@media (max-width:600px){',
        '.m-pb-crown{font-size:10px !important;padding:3px 8px !important;top:-9px !important;right:10px !important}',
        '}',
    ].join('');
    document.head.appendChild(s);
})();
