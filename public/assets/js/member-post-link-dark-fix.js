/**
 * member-post-link-dark-fix.js v1.0 (07.08.2026)
 *
 * BUG: Links in Beitraegen (z.B. der Space-Link in Tool-Ankuendigungen) sind
 * im Dark Mode kaum lesbar — dunkelblau auf dunklem Grund.
 *
 * URSACHE: Links im Post-Body erben die Markenfarbe (--primary, #1E40AF).
 * Die ist fuer weissen Hintergrund gewaehlt und hat auf der dunklen Karte
 * viel zu wenig Kontrast. Im Light Mode ist sie korrekt, deshalb wird nur
 * der Dark Mode angefasst.
 *
 * FIX (additiv, reines CSS, keine bestehende Datei geaendert):
 *  - Links in Post-, Kommentar- und Chat-Inhalten bekommen im Dark Mode ein
 *    helles Blau mit Unterstreichung.
 *  - Als Button gestylte Links bleiben unberuehrt (:not(.btn) etc.) — deren
 *    Farbe stammt aus dem eigenen Hintergrund und waere sonst kaputt.
 *  - Inline-Styles mit harter dunkler Linkfarbe werden mit abgefangen; das
 *    kommt bei Editor-/Kampagnen-HTML vor.
 *  - Lange URLs umbrechen, statt die Karte horizontal aufzureissen.
 *
 * Hohe Spezifitaet (html body.dark + Scope) + !important -> unabhaengig davon,
 * welcher <style> zuletzt in den <head> gehaengt wurde (gleiche Problematik
 * wie in member-post-boost-dark-fix.js dokumentiert).
 */
(function () {
    'use strict';

    var ID = 'm-post-link-dark-css';
    if (document.getElementById(ID)) return;

    /* Container, in denen Nutzer-/KI-Inhalte mit Links stehen. */
    var SCOPES = [
        '.post-content', '.post-text', '.feed-post',
        '.wfc-body', '.wfc-comment', '.wfc-text',
        '.cf-body', '.comment-body', '.comment-text',
        '.wa-msg-text', '.space-post-body'
    ];

    /* Als Button gestaltete Links nicht anfassen. */
    var NOT = ':not(.btn):not(.btn-primary):not(.btn-secondary):not(.btn-sm)' +
              ':not([class*="button"]):not([class*="cta"])';

    var LINK = '#7dd3fc';        /* sky-300 — klar lesbar auf dunklen Karten */
    var VISITED = '#a5b4fc';     /* indigo-300 — unterscheidbar, aber ruhig */

    var sel = [], visSel = [], hardSel = [];
    SCOPES.forEach(function (sc) {
        sel.push('html body.dark ' + sc + ' a' + NOT);
        visSel.push('html body.dark ' + sc + ' a' + NOT + ':visited');
        /* Editor-HTML mit fest eingetragener dunkler Linkfarbe */
        hardSel.push('html body.dark ' + sc + ' a[style*="color:#1E40AF"]');
        hardSel.push('html body.dark ' + sc + ' a[style*="color:#1e40af"]');
    });

    var css = [
        sel.join(','),
        '{color:' + LINK + ' !important;text-decoration:underline !important;' +
        'text-underline-offset:2px;word-break:break-word;overflow-wrap:anywhere}',

        visSel.join(','),
        '{color:' + VISITED + ' !important}',

        hardSel.join(','),
        '{color:' + LINK + ' !important}'
    ].join('');

    var st = document.createElement('style');
    st.id = ID;
    st.textContent = css;
    document.head.appendChild(st);

    /* Style am Ende des <head> halten, falls spaeter Styles nachgeladen
       werden. Guard-Interval statt MutationObserver, endet nach ~30s. */
    var runs = 0;
    var iv = setInterval(function () {
        runs++;
        if (document.head.lastElementChild !== st) document.head.appendChild(st);
        if (runs > 20) clearInterval(iv);
    }, 1500);
})();
