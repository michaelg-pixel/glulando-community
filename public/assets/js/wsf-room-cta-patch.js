/**
 * glulando.de — wsf-room-cta-patch.js v1.3.2 (28.08.2026)
 *
 * Drei Korrekturen an der CTA-Einblendung im Webinarraum. Additiv, eigene
 * Datei — webinar-room.js bleibt unangetastet.
 *
 * 1) Ablauf slot-relativ statt ab Einblendung.
 *    Bisher startete startCtaExpiry() den Timer in dem Moment, in dem der CTA
 *    sichtbar wurde. Wer spaeter in den Raum kam, sah den CTA sofort — und
 *    bekam die volle Angebotsdauer noch einmal geschenkt. Jetzt endet das
 *    Angebot fuer alle an derselben Stelle im Video: cta_timestamp +
 *    cta_expires_after, gerechnet gegen die gebuchte Startzeit (regStart).
 *    Ohne regStart (Replay/Vorschau ohne Token) bleibt es beim alten
 *    Verhalten — dort gibt es keine gemeinsame Zeitachse.
 *
 * 2) Button nach Ablauf gesperrt.
 *    Bisher wurde nur der Text auf "Angebot abgelaufen" getauscht, der Link
 *    blieb klickbar. Jetzt wird href entfernt und der Button ausgegraut.
 *
 * 3) v1.3 28.08.2026: FIX "CTA kommt mobil nicht von allein".
 *    webinar-room.js blendet den CTA ueber EINEN langen setTimeout ein
 *    (scheduleCta: delay = cta.sec - offset, also bis zu ~56 Minuten).
 *    Mobile Browser drosseln so lange Timer massiv, sobald das Display
 *    schlafen geht, der Tab in den Hintergrund rutscht oder der Player in
 *    den Fullscreen wechselt — der Timeout feuert dann verspaetet oder erst
 *    beim Reaktivieren. Nach einem Refresh war delay <= 0 und der CTA sofort
 *    da; genau dieses Symptom trat mobil auf.
 *    Jetzt laeuft zusaetzlich ein Poll (setInterval 1000 ms) gegen die echte
 *    Zeitachse: sobald offsetNow() >= cta.sec und der Block noch versteckt
 *    ist, wird er eingeblendet. Intervalle werden zwar ebenfalls gedrosselt,
 *    holen aber beim Zurueckkehren sofort einen Tick nach (zusaetzlich
 *    visibilitychange/focus/pageshow) — Verzug damit 1–2 s statt "gar nicht".
 *    Der Original-Timeout bleibt als Backup bestehen; ein zweites show()
 *    setzt nur erneut display:block und ist folgenlos.
 *    Ohne regStart (kein Token) bleibt alles beim Alten.
 *
 *    v1.3.1: Guard gegen einen Nebeneffekt — liegt regStart weit in der
 *    Vergangenheit (Raum ueber einen Schedule-Slot neu gestartet, Video
 *    laeuft wieder von vorn), waere off riesig und der Poll haette den
 *    laengst abgelaufenen CTA sofort eingeblendet. Ab off > cta.sec +
 *    cta.expires bleibt der Poll still; dort greift wieder das Original.
 *
 * v1.3.2 28.08.2026: Cache-Bust auf ?v=4 fuer wsf-room-cta-layout.js — dort
 *    oeffnen beide CTAs (Leiste unter dem Video, Box daneben) wieder in einem
 *    NEUEN Fenster.
 * v1.2 28.08.2026: Cache-Bust auf ?v=3 fuer wsf-room-cta-layout.js.
 * v1.1 28.08.2026: Laedt am Ende wsf-room-cta-layout.js nach. Diese Datei
 *    steckt den CTA in die Chat-Spalte und setzt eine breite CTA-Leiste unter
 *    den Player. Nachladen statt fester <script>-Zeile in webinarraum.php:
 *    die View ist gross, und ein Vollschreiben dort ist unnoetiges Risiko.
 *    Die Reihenfolge stimmt so ohnehin — das Layout-Patch muss NACH diesem
 *    hier laufen (es spiegelt dessen Countdown und Sperre).
 *
 * Technik: Der Original-Timer wird stillgelegt, indem die id #glCtaExp
 * entfernt wird — startCtaExpiry() steigt dann bei seinem eigenen
 * getElementById aus. Diese Datei laedt NACH webinar-room.js, aber lange
 * bevor der Player startet (Join-Overlay), daher greift das rechtzeitig.
 */
(function () {
  'use strict';
  var root = document.getElementById('glRoom');
  var box = document.getElementById('glCta');
  if (!root || !box) return;

  // v1.1: Layout-Patch nachladen (laeuft auch ohne konfigurierten Ablauf).
  (function () {
    var s = document.createElement('script');
    s.src = '/assets/js/wsf-room-cta-layout.js?v=4';
    s.defer = true;
    document.body.appendChild(s);
  })();

  var D = {};
  try { D = JSON.parse(root.getAttribute('data-room') || '{}'); } catch (e) { return; }
  if (!D.cta) return; // kein CTA konfiguriert

  var cta = D.cta;
  var ctaSec = parseInt(cta.sec, 10) || 0;
  var expSec = parseInt(cta.expires, 10) || 0;

  /** Sekunden seit dem gebuchten Webinarstart, oder null. */
  function offsetNow() {
    var iso = D.regStart;
    if (!iso || typeof iso !== 'string') return null;
    var m = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})$/.exec(iso);
    if (!m) return null;
    var dt = new Date(+m[1], +m[2] - 1, +m[3], +m[4], +m[5], +m[6], 0);
    if (isNaN(dt.getTime())) return null;
    return Math.floor((Date.now() - dt.getTime()) / 1000);
  }

  function pad(n) { return String(n).padStart(2, '0'); }

  function isVisible() {
    return !!(box.style.display && box.style.display !== 'none');
  }

  // ── v1.3: Einblendung absichern (Poll statt langem setTimeout) ──
  (function () {
    if (offsetNow() === null) return; // ohne Zeitachse: altes Verhalten
    var shown = false;

    function check() {
      if (shown) return;
      if (isVisible()) { shown = true; stop(); return; }
      var off = offsetNow();
      if (off === null || off < ctaSec) return;
      // v1.3.1: Angebot laengst vorbei -> nicht nachtraeglich einblenden.
      if (expSec > 0 && off > ctaSec + expSec) { shown = true; stop(); return; }
      shown = true;
      box.style.display = 'block';
      stop();
    }

    var iv = setInterval(check, 1000);
    function stop() {
      clearInterval(iv);
      document.removeEventListener('visibilitychange', check);
      window.removeEventListener('focus', check);
      window.removeEventListener('pageshow', check);
    }

    document.addEventListener('visibilitychange', check);
    window.addEventListener('focus', check);
    window.addEventListener('pageshow', check);
    check();
  })();

  if (expSec <= 0) return; // kein Ablauf konfiguriert -> Rest entfaellt

  // Original-Countdown stilllegen (id weg, Klasse als neuer Anker).
  var el = document.getElementById('glCtaExp');
  if (!el) return;
  el.removeAttribute('id');
  el.className = 'exp gl-cta-exp';

  function expire() {
    el.textContent = '⏳ Angebot abgelaufen';
    var a = box.querySelector('a');
    if (!a) return;
    a.removeAttribute('href');
    a.setAttribute('aria-disabled', 'true');
    a.style.opacity = '.55';
    a.style.pointerEvents = 'none';
    a.style.cursor = 'default';
  }

  function run() {
    var off = offsetNow();
    var left = (off === null) ? expSec : (ctaSec + expSec - off);
    if (left > expSec) left = expSec;
    if (left <= 0) { expire(); return; }

    var end = Date.now() + left * 1000;
    var t = setInterval(upd, 1000);
    function upd() {
      var s = Math.max(0, Math.round((end - Date.now()) / 1000));
      if (s <= 0) { clearInterval(t); expire(); return; }
      el.textContent = '⏳ Angebot endet in ' + Math.floor(s / 60) + ':' + pad(s % 60);
    }
    upd();
  }

  // Warten, bis der CTA eingeblendet ist (kein MutationObserver).
  var guard = false;
  var watch = setInterval(function () {
    if (guard) return;
    if (!isVisible()) return;
    guard = true;
    clearInterval(watch);
    run();
  }, 600);
})();
