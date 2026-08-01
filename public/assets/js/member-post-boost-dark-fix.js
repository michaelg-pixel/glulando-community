/**
 * member-post-boost-dark-fix.js v1.0 (01.08.2026)
 *
 * BUG: Geboostete Posts (Kampagnen-Post mit Krone-Ribbon) waren im Dark Mode
 * unlesbar — Schrift und Hintergrund passten nicht zusammen, erst ein Refresh
 * korrigierte es.
 *
 * URSACHE: member-post-boost.js injiziert `.m-pb-active` mit hart kodiertem
 * Weiss:
 *   background-image:linear-gradient(#fff,#fff),linear-gradient(#FFD700,#FFA500)
 * Diese Regel hat dieselbe Spezifitaet wie `.wfc-card{background:var(--wfc-surface)}`
 * aus member-wa-feed-cards-patch.js. Welche gewinnt, haengt allein davon ab,
 * welcher <style> zuletzt in den <head> gehaengt wurde — und das ist je nach
 * Boot-Reihenfolge (State.user-Timing) unterschiedlich. Daher: nach Refresh
 * korrekt, beim Live-Umschalten nicht.
 *
 * FIX (additiv, keine Aenderung an bestehenden Dateien):
 *  1. Card-Layouts (.wfc-card/.cf-card/.feed-post): kein Weiss-Gradient mehr,
 *     Hintergrund folgt dem Theme-Token, Gold-Rahmen bleibt als solider Border.
 *     Hohe Spezifitaet (html body + 2 Klassen) + !important -> reihenfolge-
 *     unabhaengig, gewinnt immer.
 *  2. Chat-/Bubble-Layouts: Fuellung im Dark Mode dunkel statt weiss.
 *  3. Generischer Schutz fuer Kampagnen-Inhalte: harte dunkle Inline-Textfarben
 *     im Post-Body werden im Dark Mode auf die Theme-Textfarbe gehoben —
 *     aber nur, wenn das Element keinen eigenen Hintergrund mitbringt
 *     (sonst waere es selbst-konsistent und darf nicht angefasst werden).
 *
 * Light Mode bleibt optisch unveraendert. Mobil optimiert (reines CSS).
 */
(function () {
    'use strict';

    var ID = 'm-pb-dark-fix-css';
    if (document.getElementById(ID)) return;

    /* Harte "Light-Mode"-Textfarben, die Kampagnen-/Editor-HTML mitbringt */
    var DARK_TXT = [
        '#111', '#111827', '#1f2937', '#222', '#333', '#334155',
        '#374151', '#0f172a', '#4b5563', '#3b4a54'
    ];
    var SCOPES = ['.wfc-body', '.cf-body', '.post-content'];

    var txtSel = [];
    DARK_TXT.forEach(function (c) {
        SCOPES.forEach(function (sc) {
            txtSel.push('body.dark ' + sc + ' [style*="color:' + c + '"]:not([style*="background"])');
        });
    });

    var css = [
        /* ── 1) Geboostete Karten: Theme-Hintergrund + Gold-Rahmen ── */
        'html body .wfc-card.m-pb-active,',
        'html body .cf-card.m-pb-active,',
        'html body .feed-post.m-pb-active{',
        'background-image:none !important;',
        'background-color:var(--wfc-surface,var(--bg-card,#fff)) !important;',
        'color:var(--wfc-text,inherit) !important;',
        'border:2px solid #D4AF37 !important;',
        'box-shadow:0 0 14px rgba(212,175,55,.22) !important;',
        '}',

        /* ── 2) Chat-/Bubble-Layouts im Dark Mode ── */
        'body.dark .m-pb-active:not(.wfc-card):not(.cf-card):not(.feed-post){',
        'background-image:linear-gradient(var(--wad-panel,#1f2c3a),var(--wad-panel,#1f2c3a)),',
        'linear-gradient(135deg,#FFD700,#FFA500) !important;',
        '}',

        /* ── 3) Kampagnen-Inhalte: harte dunkle Inline-Farben lesbar machen ── */
        txtSel.join(','),
        '{color:var(--wfc-text,#e5edf3) !important}',

        /* Mobile: Rahmen etwas schlanker, kein horizontaler Ueberlauf */
        '@media (max-width:600px){',
        'html body .wfc-card.m-pb-active,',
        'html body .cf-card.m-pb-active,',
        'html body .feed-post.m-pb-active{',
        'border-width:2px !important;box-shadow:0 0 10px rgba(212,175,55,.20) !important;}',
        '}'
    ].join('');

    var st = document.createElement('style');
    st.id = ID;
    st.textContent = css;
    document.head.appendChild(st);

    /* Style ans Ende des <head> halten, falls spaeter injizierte Styles
       (m-pb-css wird erst nach State.user erzeugt) dazwischenfunken.
       Guard-Interval, kein MutationObserver (CPU-Regel). Endet nach ~30s. */
    var runs = 0;
    var iv = setInterval(function () {
        runs++;
        if (document.head.lastElementChild !== st) document.head.appendChild(st);
        if (runs > 20) clearInterval(iv);
    }, 1500);
})();
