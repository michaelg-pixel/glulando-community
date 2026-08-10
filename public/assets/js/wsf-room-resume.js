/**
 * wsf-room-resume.js v1.0 (10.08.2026)
 *
 * Wiedereinstieg in den Workshop-Raum an der verlassenen Stelle.
 *
 * PROBLEM: Der CTA im Funnel-Post ("Workshop starten") zeigt auf
 * /webinarraum/{slug}/live OHNE ?reg=-Token. Ohne Token kennt der Raum die
 * gebuchte Startzeit nicht (WebinarFunnelController laedt $reg nur bei
 * vorhandenem Token) und faellt auf den naechsten JIT-Slot zurueck — das
 * Video beginnt wieder bei 0. Zusaetzlich meldet wsf-room-beacon.js ohne
 * Token nichts, watch_pct bleibt 0 und JEDER landet im Re-Watch-Zweig.
 *
 * LOESUNG (rein additiv, laeuft VOR webinar-room.js und dem Beacon):
 *  1. Token merken: Beim ersten Betreten (Link aus der Mail, mit ?reg=) wird
 *     der Token in localStorage abgelegt. Raum und Community liegen auf
 *     derselben Domain, der Wert ueberlebt den Ausflug in den Feed.
 *  2. Token zurueckholen: Fehlt ?reg= in der URL, wird einmalig auf
 *     dieselbe URL mit ?reg= umgeleitet. Danach greifen Live-Sync und
 *     Beacon wieder normal.
 *  3. Position wiederherstellen: Die zuletzt erreichte Sekunde wird
 *     laufend gespeichert. Beim Wiedereinstieg wird regStart im data-room
 *     um genau diesen Betrag zurueckdatiert — webinar-room.js rechnet
 *     daraus seinen Offset und startet den Player exakt dort. Damit bleiben
 *     auch Fake-Chats, CTA-Timing und der 30-Sekunden-Resync konsistent;
 *     ohne diese Verschiebung wuerde der Resync sofort zurueckspringen.
 *
 * SICHERHEITSNETZE gegen einen Sprung an die falsche Stelle:
 *  - Die gespeicherte Position traegt den gebuchten Slot (regStart) mit sich
 *    und wird nur fuer genau diesen Slot wieder eingesetzt. Wer einen neuen
 *    Termin bucht, startet sauber von vorn.
 *  - Wiedereinstieg nur, wenn der gebuchte Slot gerade laeuft. Im Warteraum
 *    (Countdown) und nach Ablauf passiert nichts.
 *  - Position verfaellt nach 3 Stunden.
 *
 * BEWUSST NICHT: Im Replay-Modus greift nichts. Dort ist frei spulbar, und
 * ein YouTube-Player laesst sich von aussen nicht positionieren.
 *
 * Bricht bei jedem Fehler still ab — der Raum darf daran nie scheitern.
 */
(function () {
  'use strict';

  var root = document.getElementById('glRoom');
  if (!root) return;

  var D;
  try { D = JSON.parse(root.getAttribute('data-room') || '{}'); } catch (e) { return; }

  var wid = parseInt(D.webinarId, 10) || 0;
  if (!wid) return;

  var K_TOKEN = 'gl_wsf_reg_' + wid;
  var K_POS   = 'gl_wsf_pos_' + wid;
  var K_GUARD = 'gl_wsf_rt_' + wid;
  var MAX_AGE_MS = 3 * 60 * 60 * 1000;

  function lsGet(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
  function lsSet(k, v) { try { localStorage.setItem(k, v); } catch (e) {} }
  function ssGet(k) { try { return sessionStorage.getItem(k); } catch (e) { return null; } }
  function ssSet(k, v) { try { sessionStorage.setItem(k, v); } catch (e) {} }
  function ssDel(k) { try { sessionStorage.removeItem(k); } catch (e) {} }

  // ── 1 + 2: Token merken bzw. zurueckholen ─────────────────────
  var url;
  try { url = new URL(location.href); } catch (e) { return; }

  var token = url.searchParams.get('reg');
  if (token) {
    lsSet(K_TOKEN, token);
    ssDel(K_GUARD); // Redirect hat funktioniert
  } else {
    var saved = lsGet(K_TOKEN);
    // Guard: ein einziger Redirect-Versuch je Browser-Session. Sollte der
    // Token serverseitig nicht mehr passen, endet es nicht in einer Schleife.
    if (saved && !ssGet(K_GUARD)) {
      ssSet(K_GUARD, '1');
      url.searchParams.set('reg', saved);
      location.replace(url.toString());
      return;
    }
  }

  // ── 3: Position wiederherstellen ──────────────────────────────
  var mode = D.mode === 'replay' ? 'replay' : 'live';
  var durSec = Math.max(60, (parseInt(D.duration, 10) || 60) * 60);

  function pad2(n) { return String(n).padStart(2, '0'); }
  function isoLocal(dt) {
    return dt.getFullYear() + '-' + pad2(dt.getMonth() + 1) + '-' + pad2(dt.getDate())
      + 'T' + pad2(dt.getHours()) + ':' + pad2(dt.getMinutes()) + ':' + pad2(dt.getSeconds());
  }
  function isoToMs(iso) {
    var m = String(iso || '').match(/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})$/);
    if (!m) return null;
    var dt = new Date(+m[1], +m[2] - 1, +m[3], +m[4], +m[5], +m[6], 0);
    return isNaN(dt.getTime()) ? null : dt.getTime();
  }

  // Gebuchter Slot, wie ihn der Server geliefert hat. Alles Weitere haengt
  // daran — ohne Slot gibt es nichts zu merken und nichts einzusetzen.
  var slotIso = String(D.regStart || '');
  var slotMs = isoToMs(slotIso);
  if (mode !== 'live' || slotMs === null) return;

  // 30 Min Kulanz: Wer zwischendurch pausiert hat, liegt hinter der
  // Original-Zeitachse zurueck und darf trotzdem noch weitersehen.
  var slotRunning = Date.now() >= slotMs && Date.now() < slotMs + durSec * 1000 + 1800000;

  function savedPos() {
    var raw = lsGet(K_POS);
    if (!raw) return 0;
    var o;
    try { o = JSON.parse(raw); } catch (e) { return 0; }
    if (!o || typeof o.p !== 'number' || typeof o.t !== 'number') return 0;
    if (o.s !== slotIso) return 0;                  // anderer Termin gebucht
    if (Date.now() - o.t > MAX_AGE_MS) return 0;    // zu alt
    return o.p;
  }

  // Basis fuer das Fortschreiben: die tatsaechlich wirksame Startzeit.
  var base = slotMs;

  if (slotRunning) {
    var pos = savedPos();
    // Unter 30 s lohnt der Wiedereinstieg nicht, kurz vor Ende ist er durch.
    if (pos > 30 && pos < durSec - 15) {
      base = Date.now() - pos * 1000;
      D.regStart = isoLocal(new Date(base));
      try { root.setAttribute('data-room', JSON.stringify(D)); } catch (e) {}
    }
  }

  // ── Position laufend fortschreiben ────────────────────────────
  function save() {
    var sec = Math.floor((Date.now() - base) / 1000);
    if (sec <= 0 || sec > durSec) return; // Warteraum bzw. Workshop vorbei
    lsSet(K_POS, JSON.stringify({ p: sec, t: Date.now(), s: slotIso }));
  }

  setInterval(save, 5000);
  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'hidden') save();
  });
  window.addEventListener('pagehide', save);
})();
