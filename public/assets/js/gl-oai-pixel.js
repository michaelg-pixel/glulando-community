/**
 * glulando.de — OpenAI Ads Pixel (oaiq) v1.3
 *
 * Eine Datei fuer zwei Messpunkte im Workshop-Funnel "optin-pilot":
 *
 *   1. public/views/webinar-danke.php  -> "registration_completed"
 *      Die tatsaechliche Anmeldung (Formular abgeschickt). Das ist die
 *      Conversion, auf die die Kampagne optimieren soll.
 *
 *   2. public/views/webinarraum.php    -> "webinar_attended"
 *      Der Teilnehmer betritt den Raum (Show-up). Eigenes Event, weil sonst
 *      jede Anmeldung doppelt gezaehlt wuerde.
 *
 * v1.3 01.09.2026: type auf "anmeldung_abgeschlossen" (Anmeldung) bzw.
 *      "webinar_besucht" (Raum). Ueber data-oai-type ueberschreibbar.
 * v1.2 01.09.2026: Payload auf { type: ... } reduziert. Vorher standen dort
 *      zusaetzlich amount/currency — beides gehoert nur an Umsatz-Events und
 *      haette eine 0-Euro-Conversion gemeldet.
 *
 * Steuerung ueber das Script-Tag:
 *   data-oai-key    Pflicht. Guard-Schluessel.
 *                   Format "reg:<webinarId>"      -> Danke-Seite
 *                   Format "<webinarId>:<regId>"  -> Webinarraum
 *   data-oai-event  Optional. Ueberschreibt den aus dem Key abgeleiteten
 *                   Event-Namen.
 *   data-oai-type   Optional. Ueberschreibt den type im Payload.
 *   data-oai-scope  Optional. "session" oder "local" (Default: aus dem Key).
 *
 * Warum ueberhaupt ein Guard: Der Raum wird pro Teilnehmer mehrfach geoeffnet
 * (Warteraum, Reload, Rueckweg aus der Community ueber wsf-room-resume.js,
 * Replay). Ohne Guard zaehlte jede Ansicht als neue Conversion.
 * Raum -> localStorage (muss Browser-Neustart ueberleben, der Termin liegt
 * oft Stunden nach der Anmeldung). Danke-Seite -> sessionStorage (wird
 * ohnehin nur einmal pro Anmeldung erreicht, nur Reload abfangen).
 *
 * debug ist standardmaessig aus; zum Pruefen ?oaidebug=1 an die URL haengen.
 * Komplett fail-silent — die Seiten duerfen am Tracking nicht scheitern.
 */
(function () {
  'use strict';

  var PIXEL_ID = 'XWwKupDrJwQEoYN1jgJinq';

  var tag = document.currentScript || document.querySelector('script[data-oai-key]');
  var key = (tag && tag.getAttribute('data-oai-key')) || '';
  var evt = (tag && tag.getAttribute('data-oai-event')) || '';
  var type = (tag && tag.getAttribute('data-oai-type')) || '';
  var scope = (tag && tag.getAttribute('data-oai-scope')) || '';
  var debug = /[?&]oaidebug=1/.test(window.location.search);

  var isReg = key.indexOf('reg:') === 0;
  if (!evt) evt = isReg ? 'registration_completed' : 'webinar_attended';
  if (!type) type = isReg ? 'anmeldung_abgeschlossen' : 'webinar_besucht';
  if (!scope) scope = isReg ? 'session' : 'local';

  /* 1) SDK-Loader (Snippet von OpenAI) */
  (function (w, d, s, u) {
    if (w.oaiq) return;
    var q = function () { q.q.push(arguments); };
    q.q = [];
    w.oaiq = q;
    var j = d.createElement(s);
    j.async = 1;
    j.src = u;
    var f = d.getElementsByTagName(s)[0];
    if (f && f.parentNode) f.parentNode.insertBefore(j, f);
    else (d.head || d.documentElement).appendChild(j);
  })(window, document, 'script', 'https://bzrcdn.openai.com/sdk/oaiq.min.js');

  try {
    window.oaiq('init', { pixelId: PIXEL_ID, debug: debug });
  } catch (e) {
    return;
  }

  /* 2) Conversion-Event — einmal pro Anmeldung bzw. pro Raum-Teilnahme */
  if (!key) return;

  var store = null;
  try {
    store = (scope === 'session') ? window.sessionStorage : window.localStorage;
  } catch (e) {
    store = null; /* Storage gesperrt -> lieber einmal zu viel als gar nicht */
  }

  var slot = 'gl_oaiq_' + evt + '_' + key;
  try {
    if (store && store.getItem(slot)) return;
  } catch (e) { /* ignorieren */ }

  try {
    window.oaiq('measure', evt, { type: type });
    if (store) store.setItem(slot, '1');
  } catch (e) {
    /* fail-silent */
  }
})();
