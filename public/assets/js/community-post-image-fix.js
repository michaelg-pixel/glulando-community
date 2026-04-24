/**
 * community-post-image-fix.js v1.0
 *
 * Stellt sicher, dass Bilder in Community-Posts IMMER vollstaendig
 * sichtbar sind (keine oben/unten abgeschnittenen Produktboxen, Covers,
 * Portrait-Formate etc.).
 *
 * Problem:
 *   community-feed-cards.js  ->  .cf-card-media img  { max-height:380px; object-fit:cover }
 *   member-wa-feed-cards-patch.js -> .wfc-media img  { max-height:280px; object-fit:cover }
 *   -> hohe / Portrait-Bilder werden oben/unten abgeschnitten.
 *
 * Fix:
 *   object-fit: contain + neutraler Letterbox-Background.
 *   max-height wird viewport-basiert (mobil + desktop sauber).
 *
 * Wirkt auf: Community-Feed (Card-View) UND WhatsApp-Feed-Ansicht.
 * Videos bleiben bewusst ausgeschlossen (16:9 klappt mit cover besser).
 */
(function(){
    var ID = 'community-post-image-fix-css';
    if (document.getElementById(ID)) return;

    var css = [
        '.cf-card-media img,',
        '.wfc-media img {',
        '  object-fit: contain !important;',
        '  max-height: 70vh !important;',
        '  background: #f0f2f5;',
        '  width: 100%;',
        '  display: block;',
        '}',
        /* Detail-Ansicht eines Posts (community-post-detail.js) */
        '.post-detail-media img,',
        '.post-media img {',
        '  object-fit: contain !important;',
        '  max-height: 80vh !important;',
        '  background: #f0f2f5;',
        '  width: 100%;',
        '  display: block;',
        '}',
        /* Mobile: etwas kompakter, damit Feed-Flow nicht verloren geht */
        '@media (max-width: 640px) {',
        '  .cf-card-media img,',
        '  .wfc-media img {',
        '    max-height: 60vh !important;',
        '  }',
        '}'
    ].join('\n');

    var s = document.createElement('style');
    s.id = ID;
    s.textContent = css;
    (document.head || document.documentElement).appendChild(s);
})();
