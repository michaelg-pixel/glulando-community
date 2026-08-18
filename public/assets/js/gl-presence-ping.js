/**
 * gl-presence-ping.js v1.0
 *
 * Sendet alle 60s einen Heartbeat an POST /presence/ping, damit
 * users.last_seen_at gesetzt wird -> echte "Online"-Zahl statt
 * "heute eingeloggt".
 *
 * Sparsam by design:
 *  - nur wenn Tab sichtbar (document.hidden === false)
 *  - nur wenn ein Auth-Token existiert (kein 401-Spam fuer Gaeste)
 *  - Backend drosselt Schreibzugriffe zusaetzlich auf max. 1x/45s
 *  - fail-silent, blockiert nie die App
 */
(function () {
  if (typeof API === 'undefined' || !API || typeof API.post !== 'function') return;

  var INTERVAL_MS = 60000;
  var _busy = false;
  var _last = 0;

  function hasAuth() {
    try {
      for (var i = 0; i < localStorage.length; i++) {
        var k = localStorage.key(i);
        if (!k || !/token/i.test(k)) continue;
        var v = localStorage.getItem(k);
        if (v && v.length > 20) return true;
      }
    } catch (_) {}
    return false;
  }

  async function ping(force) {
    if (_busy) return;
    if (document.hidden) return;
    if (!hasAuth()) return;

    var now = Date.now();
    if (!force && now - _last < INTERVAL_MS - 2000) return;
    _last = now;

    _busy = true;
    try {
      await API.post('/presence/ping', {});
    } catch (_) {
      /* still: Presence darf nie stoeren */
    }
    _busy = false;
  }

  // Start: erster Ping kurz nach Boot (Token/Session ist dann sicher da)
  setTimeout(function () { ping(true); }, 3000);

  setInterval(function () { ping(false); }, INTERVAL_MS);

  // Tab-Rueckkehr -> sofort aktualisieren
  document.addEventListener('visibilitychange', function () {
    if (!document.hidden) ping(true);
  });
})();
