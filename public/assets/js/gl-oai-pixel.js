/**
 * glulando.de — OpenAI Ads Pixel (oaiq) v1.5
 *
 * Messpunkt im Workshop-Funnel "optin-pilot":
 *   public/views/webinarraum.php -> "registration_completed"
 *
 * Warum im Raum und nicht auf einer Danke-Seite: webinar-embed.js leitet nach
 * erfolgreicher Anmeldung direkt in den Webinarraum weiter (room_url aus der
 * Register-Antwort). Die Route /w/{slug}/danke existiert zwar, wird in diesem
 * Funnel aber nie erreicht — ein Pixel dort haette nie ausgeloest. Der erste
 * Raumaufruf mit gueltigem reg-Token IST damit der Moment nach der Anmeldung.
 *
 * v1.5 01.09.2026: type zurueck auf "customer_action". Mit dem freien Wert
 *      "anmeldung_abgeschlossen" hat das SDK das Event verworfen
 *      ("[oaiq] validation failed; event dropped", belegt im Live-Test
 *      01.09.2026). Das Feld ist kein Freitext — es nimmt nur die vom SDK
 *      vorgesehenen Konstanten. Was die Conversion inhaltlich ist, steckt im
 *      Event-Namen, nicht im type.
 * v1.4 01.09.2026: Danke-Seiten-Pfad entfernt, Event einheitlich
 *      "registration_completed".
 *
 * Steuerung ueber das Script-Tag:
 *   data-oai-key    Pflicht. Guard-Schluessel, Format "<webinarId>:<regId>".
 *   data-oai-event  Optional. Ueberschreibt den Event-Namen.
 *   data-oai-type   Optional. Ueberschreibt den type im Payload.
 *
 * Warum ein Guard: Der Raum wird pro Teilnehmer mehrfach geoeffnet
 * (Warteraum, Reload, Rueckweg aus der Community ueber wsf-room-resume.js,
 * Replay). Ohne Guard zaehlte jede Ansicht als neue Conversion. localStorage,
 * weil der Guard einen Browser-Neustart ueberleben muss — zwischen Anmeldung
 * und Termin liegen oft Stunden. Gesetzt wird er erst NACH dem Aufruf; wird
 * das Event verworfen, merkt das die Bibliothek intern, nicht wir.
 *
 * debug ist standardmaessig aus; zum Pruefen ?oaidebug=1 an die URL haengen.
 * Komplett fail-silent — die Seite darf am Tracking nicht scheitern.
 */
(function () {
  'use strict';

  var PIXEL_ID = 'XWwKupDrJwQEoYN1jgJinq';

  var tag = document.currentScript || document.querySelector('script[data-oai-key]');
  var key = (tag && tag.getAttribute('data-oai-key')) || '';
  var evt = (tag && tag.getAttribute('data-oai-event')) || 'registration_completed';
  var type = (tag && tag.getAttribute('data-oai-type')) || 'customer_action';
  var debug = /[?&]oaidebug=1/.test(window.location.search);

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

  /* 2) Conversion — einmal pro Anmeldung */
  if (!key) return;

  var store = null;
  try { store = window.localStorage; } catch (e) { store = null; }

  var slot = 'gl_oaiq_' + evt + '_' + key;
  try {
    if (store && store.getItem(slot)) return;
  } catch (e) { /* Storage gesperrt -> lieber einmal zu viel als gar nicht */ }

  try {
    window.oaiq('measure', evt, { type: type });
    if (store) store.setItem(slot, '1');
    if (debug && window.console) console.log('[gl-oaiq]', evt, type, key);
  } catch (e) {
    /* fail-silent */
  }
})();
