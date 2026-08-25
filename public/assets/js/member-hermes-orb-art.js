/**
 * member-hermes-orb-art.js v1.0 (25.08.2026)
 *
 * Nur die Zeichnung der Hermes-Kugel. Getrennt vom Verhalten
 * (member-hermes-orb-v2.js), damit beide Dateien klein und einzeln
 * pruefbar bleiben — und damit die Kugel spaeter anderswo wiederverwendet
 * werden kann (Dashboard-Widget, Landingpage) ohne die Austausch- und
 * Zustandslogik mitzuschleppen.
 *
 * Farben kommen aus CSS-Variablen, die member-hermes-orb-v2.js setzt.
 * Die Fallbacks hier sind der Normalzustand: faellt die Variablendatei
 * aus, sieht die Kugel trotzdem richtig aus.
 */
(function () {
  'use strict';

  var HALO = 'var(--hz-halo,#A855F7)';
  var GLOW = 'var(--hz-glow,#8B5CF6)';
  var EDGE = 'var(--hz-edge,#C4B5FD)';
  var DEEP = 'var(--hz-deep,#6D28D9)';
  var TINT = 'var(--hz-tint,#F5F3FF)';
  var BODY = 'var(--hz-body,#DDD6FE)';
  var FACE = 'var(--hz-face,#241B4D)';
  var ACC  = 'var(--hz-acc,#22D3EE)';
  var EYE  = 'var(--hz-eye,#7DF9FF)';

  // ── Kugel ────────────────────────────────────────────────────────
  /**
   * @param uid eindeutiges Kuerzel — Verlaufs-IDs muessen je Instanz
   *            verschieden sein, sonst greifen zwei gleichzeitig
   *            sichtbare Kugeln auf denselben Verlauf zu.
   * @param bot false = nur Glaskoerper (Miniatur in der Kopfzeile)
   */
  function svg(uid, bot) {
    var u = String(uid || 'a');
    var g = function (n) { return 'gl' + u + n; };
    var s =
      '<svg viewBox="0 0 100 100" aria-hidden="true">' +
      '<defs>' +
        '<radialGradient id="' + g('h') + '" cx="50%" cy="50%">' +
          '<stop offset="50%" stop-color="' + HALO + '" stop-opacity=".34"/>' +
          '<stop offset="76%" stop-color="' + GLOW + '" stop-opacity=".16"/>' +
          '<stop offset="100%" stop-color="' + GLOW + '" stop-opacity="0"/>' +
        '</radialGradient>' +
        '<radialGradient id="' + g('s') + '" cx="34%" cy="27%">' +
          '<stop offset="0%" stop-color="' + TINT + '" stop-opacity=".58"/>' +
          '<stop offset="44%" stop-color="' + EDGE + '" stop-opacity=".26"/>' +
          '<stop offset="100%" stop-color="' + DEEP + '" stop-opacity=".34"/>' +
        '</radialGradient>' +
        '<linearGradient id="' + g('b') + '" x1="0" y1="0" x2="0" y2="1">' +
          '<stop offset="0%" stop-color="#ffffff" stop-opacity=".97"/>' +
          '<stop offset="100%" stop-color="' + BODY + '" stop-opacity=".93"/>' +
        '</linearGradient>' +
      '</defs>' +
      /* Halo */
      '<circle cx="50" cy="50" r="49" fill="url(#' + g('h') + ')"/>' +
      /* Glaskoerper */
      '<circle cx="50" cy="50" r="38" fill="url(#' + g('s') + ')"/>' +
      '<circle cx="50" cy="50" r="38" fill="none" stroke="' + EDGE + '" ' +
        'stroke-opacity=".6" stroke-width=".9"/>' +
      /* Druckwellen — sie tragen den Zustand nach aussen, ohne Text */
      '<circle class="gl-hz-wave" cx="50" cy="50" r="40" fill="none" stroke="' + HALO +
        '" stroke-width="1.4"/>' +
      '<circle class="gl-hz-wave w2" cx="50" cy="50" r="40" fill="none" stroke="' + HALO +
        '" stroke-width="1.4"/>' +
      '<ellipse cx="37" cy="32" rx="13" ry="7.5" fill="#fff" fill-opacity=".2" ' +
        'transform="rotate(-28 37 32)"/>' +
      /* Umlaufende Ringe — Klassen stammen aus member-hermes-bubble.js */
      '<g class="gl-hz-r1" fill="none" stroke="' + HALO + '" stroke-opacity=".62">' +
        '<circle cx="50" cy="50" r="45" stroke-width=".9" stroke-dasharray="14 10"/>' +
        '<circle cx="95" cy="50" r="2.2" fill="' + HALO + '" stroke="none"/>' +
      '</g>' +
      '<g class="gl-hz-r2" fill="none" stroke="' + ACC + '" stroke-opacity=".36">' +
        '<circle cx="50" cy="50" r="43" stroke-width=".7" stroke-dasharray="4 8"/>' +
      '</g>';

    if (bot !== false) {
      s +=
        '<g class="gl-hz-bot">' +
          /* Antenne */
          '<path d="M50 30v-6" stroke="' + EDGE + '" stroke-width="1.6" ' +
            'stroke-linecap="round" fill="none"/>' +
          '<circle cx="50" cy="22" r="5" fill="' + HALO + '" fill-opacity=".26"/>' +
          '<circle cx="50" cy="22" r="2.5" fill="' + HALO + '"/>' +
          /* Seitenmodule */
          '<rect x="26" y="43" width="5" height="10" rx="2.5" ' +
            'fill="url(#' + g('b') + ')"/>' +
          '<rect x="69" y="43" width="5" height="10" rx="2.5" ' +
            'fill="url(#' + g('b') + ')"/>' +
          /* Kopf */
          '<rect x="32" y="30" width="36" height="30" rx="11" ' +
            'fill="url(#' + g('b') + ')"/>' +
          '<rect x="32" y="30" width="36" height="30" rx="11" fill="none" ' +
            'stroke="' + GLOW + '" stroke-opacity=".34" stroke-width=".8"/>' +
          /* Gesichtsfeld */
          '<rect x="36" y="35" width="28" height="19" rx="8" fill="' + FACE + '"/>' +
          '<circle cx="45" cy="43" r="5" fill="' + ACC + '" fill-opacity=".24"/>' +
          '<circle cx="55" cy="43" r="5" fill="' + ACC + '" fill-opacity=".24"/>' +
          '<ellipse class="gl-hz-eye" cx="45" cy="43" rx="2.5" ry="2.9" ' +
            'fill="' + EYE + '"/>' +
          '<ellipse class="gl-hz-eye" cx="55" cy="43" rx="2.5" ry="2.9" ' +
            'fill="' + EYE + '"/>' +
          '<path d="M45.5 48.6q4.5 2.8 9 0" fill="none" stroke="' + EYE +
            '" stroke-opacity=".75" stroke-width="1.2" stroke-linecap="round"/>' +
          /* Rumpf */
          '<path d="M38 62h24a8 8 0 0 1 8 8v4H30v-4a8 8 0 0 1 8-8z" ' +
            'fill="url(#' + g('b') + ')"/>' +
          '<circle cx="50" cy="68" r="4" fill="' + FACE + '"/>' +
          '<circle cx="50" cy="68" r="1.9" fill="' + ACC + '"/>' +
        '</g>';
    }
    return s + '</svg>';
  }

  window.GLHermesArt = { svg: svg };
})();
