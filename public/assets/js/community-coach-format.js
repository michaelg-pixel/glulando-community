/**
 * glulando — Community Coach Post Formatter v1.0
 *
 * Verbessert Lesbarkeit von KI-Coach-Posts (Card-Feed + WA-Feed):
 *   - bessere line-height, Letter-Spacing
 *   - sichtbarer Abstand zwischen Absaetzen (\n\n)
 *   - Hook-Effekt: erste Zeile leicht hervorgehoben
 *   - mobil-optimiert
 *
 * Greift nur fuer Posts von Admin/Coach (data-role="admin"|"superadmin").
 * Reine CSS-Injection — kein JS-Hook in renderContent noetig.
 */
(function(){
    var ID = 'gl-coach-format-css';
    if (document.getElementById(ID)) return;

    var s = document.createElement('style');
    s.id = ID;
    s.textContent = [
        /* Card-Feed (community-feed-cards.js) */
        '.cf-card-content[data-role="admin"],',
        '.cf-card-content[data-role="superadmin"]{',
        '  line-height:1.65;',
        '  letter-spacing:.005em;',
        '  font-size:14.5px;',
        '}',

        /* WA-Feed (community-wa-feed.js) */
        '.wa-bubble .post-content[data-role="admin"],',
        '.wa-bubble .post-content[data-role="superadmin"]{',
        '  line-height:1.6;',
        '  letter-spacing:.005em;',
        '}',

        /* Hook-Effekt: erste Zeile etwas dichter/staerker  */
        '.cf-card-content[data-role="admin"]::first-line,',
        '.cf-card-content[data-role="superadmin"]::first-line{',
        '  font-weight:600;',
        '  letter-spacing:0;',
        '}',

        /* Links in Coach-Posts klar absetzen */
        '.cf-card-content[data-role="admin"] a,',
        '.cf-card-content[data-role="superadmin"] a,',
        '.wa-bubble .post-content[data-role="admin"] a,',
        '.wa-bubble .post-content[data-role="superadmin"] a{',
        '  font-weight:600;',
        '  word-break:break-all;',
        '}',

        /* Mobil: dezent groessere Zeilenhoehe fuer bessere Lesbarkeit */
        '@media (max-width:640px){',
        '  .cf-card-content[data-role="admin"],',
        '  .cf-card-content[data-role="superadmin"]{',
        '    line-height:1.7;',
        '    font-size:14.5px;',
        '  }',
        '  .wa-bubble .post-content[data-role="admin"],',
        '  .wa-bubble .post-content[data-role="superadmin"]{',
        '    line-height:1.65;',
        '  }',
        '}'
    ].join('\n');

    (document.head || document.documentElement).appendChild(s);
})();
