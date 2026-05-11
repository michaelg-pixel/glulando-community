/**
 * member-post-boost-badge-fix.js v1.1
 *
 * Boost-Badge (.m-pb-crown) im Luxus-Look:
 * Tiefes Schwarz mit Gold-Akzent (Border + Text + Glow).
 *
 * Klar abgegrenzt vom Post-Hintergrund, premium und unaufdringlich.
 * Krone-Emoji bleibt unverändert, bekommt aber leichten Gold-Glow.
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
        'background:linear-gradient(135deg,#1a1a1a 0%,#000 100%) !important;',
        'color:#FBBF24 !important;',
        'border:1px solid #D4AF37 !important;',
        'box-shadow:0 2px 10px rgba(212,175,55,.35),inset 0 1px 0 rgba(212,175,55,.18) !important;',
        'text-shadow:0 1px 2px rgba(0,0,0,.5);',
        'padding:4px 11px !important;',
        'letter-spacing:.4px;',
        'font-size:11px !important;',
        'font-weight:600 !important;',
        '}',
        '.m-pb-crown .m-pb-ico{text-shadow:0 1px 2px rgba(212,175,55,.4) !important}',
        // Mobile: etwas kompakter
        '@media (max-width:600px){',
        '.m-pb-crown{font-size:10px !important;padding:3px 9px !important;top:-9px !important;right:10px !important}',
        '}',
    ].join('');
    document.head.appendChild(s);
})();
