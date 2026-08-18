/**
 * admin-home-online-real-patch.js v2.1
 *
 * Die "Online"-Kachel zeigte m.active_today ("heute eingeloggt") als
 * "gerade aktiv". Ab v2.0 echtes Presence-Tracking:
 *   GET /presence/online -> total_online (users.last_seen_at, 5-Min-Fenster)
 * gespeist vom Heartbeat aus gl-presence-ping.js.
 *
 * Additiv:
 *  - patcht HomeWidgets.renderValue (Widget-Variante .bw-box)
 *  - patcht die Stat-Kachel (.ask-sv/.ask-ss) auf /admin/home, erkannt
 *    ueber das Label "Online" + Aufwaerts-Suche nach dem Kachel-Container
 *  - Fallback auf /admin/home-insights/online, falls Presence-Route noch
 *    nicht deployed ist
 *
 * v2.1: findStatCard() haengt nicht mehr an einer geratenen Container-Klasse.
 */
(function () {
  if (typeof API === 'undefined') return;

  var ONLY_PATH = '/admin/home';
  var SUB_TEXT = 'gerade online';
  var _liveOnline = null;
  var _fetching = false;

  /* ── 1) Live-Wert holen ───────────────────────────────────────── */
  async function fetchLiveOnline() {
    if (_fetching) return;
    _fetching = true;
    try {
      var r = await API.get('/presence/online');
      _liveOnline = (r && typeof r.total_online === 'number') ? r.total_online : 0;
    } catch (_) {
      try {
        var f = await API.get('/admin/home-insights/online');
        _liveOnline = (f && typeof f.total_online === 'number') ? f.total_online : null;
      } catch (_e) { /* still */ }
    }
    _fetching = false;
    if (_liveOnline !== null) applyToDom();
  }

  /* ── 2) Widget-Variante (.bw-box) ─────────────────────────────── */
  if (typeof HomeWidgets !== 'undefined' && typeof HomeWidgets.renderValue === 'function') {
    var _orig = HomeWidgets.renderValue.bind(HomeWidgets);
    HomeWidgets.renderValue = function (type, data) {
      if (type === 'online') {
        var m = (data && data.members) || {};
        var val = _liveOnline !== null ? _liveOnline : (m.active_now != null ? m.active_now : 0);
        return { val: val, sub: SUB_TEXT };
      }
      return _orig(type, data);
    };
  }

  /* ── 3) Stat-Kachel finden (Label "Online" -> Container) ──────── */
  function findStatCard() {
    var labels = document.querySelectorAll('.ask-sl');
    for (var i = 0; i < labels.length; i++) {
      if ((labels[i].textContent || '').trim().toLowerCase() !== 'online') continue;
      var el = labels[i];
      for (var d = 0; el && d < 4; d++) {
        if (el.querySelector && el.querySelector('.ask-sv')) return el;
        el = el.parentElement;
      }
    }
    return null;
  }

  function applyToDom() {
    if (_liveOnline === null) return;

    // a) Widget-Box
    var bv = document.querySelector('.bw-box[data-type="online"] .bw-box-value');
    if (bv) bv.textContent = String(_liveOnline);
    var bs = document.querySelector('.bw-box[data-type="online"] .bw-box-sub');
    if (bs) bs.textContent = SUB_TEXT;

    // b) Stat-Kachel auf /admin/home
    var card = findStatCard();
    if (card) {
      var val = card.querySelector('.ask-sv');
      var sub = card.querySelector('.ask-ss');
      if (val) val.textContent = String(_liveOnline);
      if (sub) sub.textContent = SUB_TEXT;
    }
  }

  /* ── 4) Poll-Loop (leichtgewichtig) ───────────────────────────── */
  var _lastPath = '';
  var _tick = 0;

  setInterval(function () {
    var p = location.pathname;
    if (p !== _lastPath) { _lastPath = p; _liveOnline = null; _tick = 0; }
    if (p !== ONLY_PATH) return;

    var exists = document.querySelector('.bw-box[data-type="online"]') || findStatCard();
    if (!exists) return;

    _tick++;
    if (_liveOnline === null && !_fetching) { fetchLiveOnline(); return; }
    if (_tick % 60 === 0) { fetchLiveOnline(); return; }

    applyToDom();
  }, 1000);
})();
