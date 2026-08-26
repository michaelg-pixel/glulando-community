/**
 * member-ar-form-pal-center-patch.js v1.0 (26.08.2026)
 *
 * ADDITIV. Nur CSS, kein Eingriff in member-ar-form-view.js.
 *
 * PROBLEM: .gl-fb-pal liegt fest am unteren Rand mit left:0. Am Rechner
 * ist dort aber die 224px breite Autoresponder-Schiene. Die Bausteine
 * (Name, Vorname, Vorlagen) und die Reiter starteten also verdeckt hinter
 * der Navigation und klebten am linken Rand, waehrend die Buehne mittig
 * stand. Auf dem Handy stimmt es, dort gibt es keine Schiene.
 *
 * LOESUNG (nur ab 900px, also genau dort wo die Schiene fest steht):
 *   • Palette beginnt bei 248px — gleicher Wert wie das padding-left,
 *     das member-autoresponder-nav.js dem #page-content gibt
 *   • Innenreihen auf 760px begrenzt und zentriert — dieselbe Breite
 *     wie .gl-fb, dadurch stehen Bausteine exakt unter der Buehne
 *   • Umbruch statt Waagerecht-Scrollen: am Rechner ist Platz, und ein
 *     versteckter Scrollbereich uebersieht man dort leicht
 *
 * Hoehere Spezifitaet (body.gl-ar-hasnav ...) statt !important, damit die
 * Reihenfolge in scripts.json egal ist.
 */
(function () {
  'use strict';

  var ID = 'gl-fb-pal-center';

  function styles() {
    if (document.getElementById(ID)) return;
    var css =
      '@media(min-width:900px){' +
        'body.gl-ar-hasnav .gl-fb-pal{left:248px}' +
        'body.gl-ar-hasnav .gl-fb-pal .gl-fb-tabs,' +
        'body.gl-ar-hasnav .gl-fb-pal .gl-fb-scroll{' +
          'max-width:760px;margin-left:auto;margin-right:auto;' +
          'padding-left:4px;padding-right:4px;box-sizing:border-box;' +
          'flex-wrap:wrap;overflow:visible;justify-content:center}' +
        'body.gl-ar-hasnav .gl-fb-pal .gl-fb-scroll{row-gap:7px}' +
      '}';
    var s = document.createElement('style');
    s.id = ID;
    s.textContent = css;
    document.head.appendChild(s);
  }

  if (document.head) styles();
  else document.addEventListener('DOMContentLoaded', styles);
})();
