/**
 * member-autoresponder-nav-domain-patch.js v1.0 (25.08.2026)
 *
 * Ergaenzt den Eintrag "Absenderdomain" in der Navigationsschiene des
 * Autoresponders. Die Route (/autoresponder/domain), die Oberflaeche
 * (member-autoresponder-domain.js) und das Backend existieren bereits —
 * nur die Schiene kannte den Bereich nicht. Auf dem Telefon war er ueber
 * die Kacheln der Startseite erreichbar, am Rechner (ab 900px) ist die
 * Schiene der einzige Weg. Der Bereich war dort also praktisch versteckt.
 *
 * WARUM ADDITIV: member-autoresponder-nav.js ist ueber 300 Zeilen und
 * enthaelt den heikel erarbeiteten Scroll-Fix aus v1.1. Ein Menueeintrag
 * rechtfertigt es nicht, diese Datei anzufassen.
 *
 * WARUM DAS OHNE EIGENEN KLICK-HANDLER FUNKTIONIERT: die Schiene bindet
 * ihren Klick-Handler delegiert auf den Container und liest data-go. Ein
 * nachtraeglich eingehaengter Knopf mit demselben Attribut wird davon
 * miterfasst — ebenso von markActive(), das alle [data-go] durchgeht.
 * Ein zweiter Handler hier wuerde den Klick doppelt ausloesen.
 *
 * Kein MutationObserver (CPU-Freeze) — Abgleich per setInterval mit
 * Waechter-Abfrage, wie in der Schiene selbst.
 */
(function () {
  'use strict';

  var PATH = '/autoresponder/domain';

  var IC_GLOBE = '<svg viewBox="0 0 24 24" width="17" height="17" fill="none" ' +
    'stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">' +
    '<circle cx="12" cy="12" r="9"/><path d="M3 12h18"/>' +
    '<path d="M12 3a15 15 0 0 1 0 18a15 15 0 0 1 0-18z"/></svg>';

  function sync() {
    var rail = document.getElementById('gl-ar-rail');
    if (!rail) return;
    if (rail.querySelector('[data-go="' + PATH + '"]')) return;

    // Der Flex-Spacer ist ein <div>; der Dark-Mode-Knopf enthaelt ein
    // <span> derselben Klasse. Die Einschraenkung auf div trifft sicher
    // den Spacer und nicht das Innere des Knopfes.
    var spacer = rail.querySelector('div.gl-arn-sp');
    if (!spacer) return;

    var btn = document.createElement('button');
    btn.className = 'gl-arn-i';
    btn.type = 'button';
    btn.setAttribute('data-go', PATH);
    btn.innerHTML = IC_GLOBE + '<span>Absenderdomain</span>';

    spacer.parentNode.insertBefore(btn, spacer);

    // Aktiv-Zustand fuer den Fall, dass die Seite direkt aufgerufen wurde:
    // markActive() der Schiene laeuft zwar ebenfalls im Takt, setzt den
    // Zustand aber erst beim naechsten Durchlauf.
    if (location.pathname === PATH) btn.classList.add('on');
  }

  setInterval(sync, 500);
  sync();
})();
