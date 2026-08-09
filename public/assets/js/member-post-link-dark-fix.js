/**
 * member-post-link-dark-fix.js v1.1 (09.08.2026)
 *
 * v1.1: HASHTAGS/MENTIONS im Dark Mode sichtbar + Umlaut-Bug gefixt.
 *   BUG A (Farbe): renderContent() (community-helpers.js) rendert #tags und
 *     @mentions inline mit color:var(--primary). Auf der dunklen Karte ist das
 *     Dunkelblau praktisch unsichtbar — die Tag-Zeile unter KI-Fragen war leer.
 *   BUG B (Umlaute): die Regex dort ist /#(\w{2,30})/ — \w kennt kein ä/ö/ü/ß.
 *     "#GesundeErnährung" wurde zu Tag "GesundeErn" + losem Text "ährung",
 *     der als einziger sichtbarer Rest rechts in der Zeile stand.
 *   FIX: (1) CSS-Farben fuer .hashtag/.mention im Dark Mode,
 *        (2) additiver Wrapper um window.renderContent, der abgeschnittene
 *            Tags wieder zusammensetzt. community-helpers.js bleibt unberuehrt.
 *
 * v1.0: Links in Beitraegen waren im Dark Mode kaum lesbar (dunkelblau auf
 *   dunklem Grund), weil sie die Markenfarbe --primary erben. Nur Dark Mode
 *   wird angefasst, Button-Links bleiben unberuehrt.
 *
 * Hohe Spezifitaet (html body.dark + Scope) + !important -> unabhaengig davon,
 * welcher <style> zuletzt in den <head> gehaengt wurde.
 */
(function () {
    'use strict';

    var LINK = '#7dd3fc';        /* sky-300  — Links */
    var VISITED = '#a5b4fc';     /* indigo-300 — besuchte Links */
    var TAG = '#5eead4';         /* teal-300 — Hashtags */
    var MENTION = '#c4b5fd';     /* violet-300 — Mentions */

    /* ────────────── 1) CSS ────────────── */
    var ID = 'm-post-link-dark-css';
    if (!document.getElementById(ID)) {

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
            '{color:' + LINK + ' !important}',

            /* v1.1 — Hashtags/Mentions: inline color:var(--primary) ueberschreiben.
               Global (nicht nur in SCOPES), damit auch Kommentare, Detailansicht
               und Space-Feeds abgedeckt sind. Kein Umbruch mitten im Tag. */
            'html body.dark .hashtag',
            '{color:' + TAG + ' !important;white-space:nowrap}',
            'html body.dark .mention',
            '{color:' + MENTION + ' !important;white-space:nowrap}',
            /* Light Mode: nur Umbruchschutz, Farbe bleibt Markenfarbe. */
            '.hashtag,.mention{white-space:nowrap}'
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
    }

    /* ────────────── 2) Umlaut-Repair fuer #Tags / @Mentions ──────────────
       renderContent() liefert z.B.:
         <span class="hashtag" style="…" data-tag="GesundeErn">#GesundeErn</span>ährung
       Der Wrapper haengt den abgeschnittenen Rest wieder an — Text UND data-tag. */

    var REST = '[0-9A-Za-z_\\u00C0-\\u024F]+';
    var RE_TAG = new RegExp(
        '<span class="hashtag"([^>]*)data-tag="([0-9A-Za-z_]+)"([^>]*)>#\\2<\\/span>(' + REST + ')', 'g');
    var RE_MEN = new RegExp(
        '<span class="mention"([^>]*)data-user="([0-9A-Za-z_]+)"([^>]*)>@\\2<\\/span>(' + REST + ')', 'g');

    function repair(html) {
        if (!html || html.indexOf('<span class="') === -1) return html;
        return String(html)
            .replace(RE_TAG, function (m, pre, tag, post, rest) {
                return '<span class="hashtag"' + pre + 'data-tag="' + tag + rest + '"' + post +
                       '>#' + tag + rest + '</span>';
            })
            .replace(RE_MEN, function (m, pre, user, post, rest) {
                return '<span class="mention"' + pre + 'data-user="' + user + rest + '"' + post +
                       '>@' + user + rest + '</span>';
            });
    }

    function wrapRenderContent() {
        if (typeof window.renderContent !== 'function') return false;
        if (window.renderContent.__glTagFix) return true;
        var orig = window.renderContent;
        var patched = function () {
            var out = orig.apply(this, arguments);
            try { return repair(out); } catch (e) { return out; }
        };
        patched.__glTagFix = 1;
        window.renderContent = patched;
        return true;
    }

    if (!wrapRenderContent()) {
        var tries = 0;
        var iv2 = setInterval(function () {
            tries++;
            if (wrapRenderContent() || tries > 60) clearInterval(iv2);
        }, 500);
    }
})();
