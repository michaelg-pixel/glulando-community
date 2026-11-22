/**
 * gl-poll-dedupe.js v1.0 (22.11.2026)
 *
 * EIN ZAEHLER, EINE ABFRAGE. Vier Skripte fragen unabhaengig voneinander
 * /chat-rooms/unread-count ab (Seitenleiste, DM-Symbol, Posteingang,
 * WhatsApp-Badge), jeweils alle 15 s — oft zwei in derselben Sekunde. Dazu
 * kommen zwei Abfragen von /notifications/unread-count. Gemessen: rund
 * 22 Anfragen pro Minute, ohne dass sich etwas geaendert hat.
 *
 * Statt vier Dateien umzubauen, sitzt hier eine Schicht vor API.request:
 *   - laeuft dieselbe Abfrage gerade, bekommen alle dieselbe Antwort;
 *   - eine Antwort gilt 12 s fuer alle Aufrufer;
 *   - ist der Tab im Hintergrund, gibt es die letzte Antwort statt einer
 *     neuen Anfrage (bis 5 Minuten alt);
 *   - jede schreibende Anfrage an /chat-rooms oder /notifications (gelesen
 *     markieren, Nachricht senden) loescht den Zwischenspeicher, damit die
 *     Zahl danach sofort stimmt.
 *
 * Fehler (null) werden nie zwischengespeichert. Muss direkt nach app.js
 * laden. Fehlt die Datei, laeuft alles wie vorher.
 */
(function () {
  'use strict';

  if (typeof API === 'undefined' || !API.request || API._dedupe) return;

  var KEYS = ['/chat-rooms/unread-count', '/notifications/unread-count'];
  var FRESH = 12000;
  var STALE = 300000;
  var cache = {};   // path -> {t, v}
  var flight = {};  // path -> Promise

  var orig = API.request;

  function clearFor(path) {
    for (var k in cache) {
      if (k.split('/')[1] === String(path).split('/')[1]) delete cache[k];
    }
  }

  API.request = function (method, path, body) {
    var self = this;
    if (method !== 'GET') {
      if (/^\/(chat-rooms|notifications)(\/|$|\?)/.test(String(path))) clearFor(path);
      return orig.call(self, method, path, body);
    }
    if (KEYS.indexOf(path) < 0) return orig.call(self, method, path, body);

    var now = Date.now();
    var c = cache[path];
    if (c && (now - c.t < FRESH || (document.hidden && now - c.t < STALE))) {
      return Promise.resolve(c.v);
    }
    if (flight[path]) return flight[path];

    flight[path] = orig.call(self, method, path, body).then(function (v) {
      delete flight[path];
      if (v != null) cache[path] = { t: Date.now(), v: v };
      return v;
    }, function (e) {
      delete flight[path];
      throw e;
    });
    return flight[path];
  };
  API._dedupe = true;
})();
