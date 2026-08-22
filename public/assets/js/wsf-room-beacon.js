/**
 * wsf-room-beacon.js v1.5 (22.08.2026)
 *
 * Workshop-Funnel: Sehquote melden + Rueckweg in die Community.
 *
 * v1.5 22.08.2026: SEHQUOTE WAR REINE WANDUHRZEIT — jetzt gedeckelt durch
 *      die tatsaechlich SICHTBARE Zeit.
 *      Bisher rechnete computePct() bei iframe-Playern (Bunny/Vimeo/YouTube)
 *      ausschliesslich mit der verstrichenen Zeit. Ob jemand zusieht, ging
 *      nicht ein: Tab offen lassen, Handy sperren, weggehen — nach der
 *      Videolaenge stand 100 %.
 *      Schwerer wog der Live-Modus: Bezugspunkt war regStart (Slot-Beginn),
 *      NICHT der Moment des Raum-Oeffnens. Wer 60 Minuten nach Slotbeginn
 *      kurz reinklickte, bekam sofort ~90 % zugerechnet und sendete das beim
 *      Verlassen ab. Serverseitig wird nur nach oben korrigiert (GREATEST),
 *      also blieb der Wert stehen.
 *      Messbare Folge am 22.08. in sequence_id=1: 40 Laeufe bei 80-100 %,
 *      aber nur 9 bei 40-79 %. Eine echte Zuschauerkurve faellt monoton ab
 *      und macht am Ende keinen Sprung nach oben. Gegenprobe: 49 Teilnehmer
 *      mit >=40 %, aber nur 22 Geschenk-Abholer — das Geschenk wird im Video
 *      angekuendigt, wer wirklich zusieht holt es fast immer ab.
 *      Folge fuer den Funnel: Teilnehmer landeten im Pitch-Zweig
 *      (min_watch_pct 40), ohne das Angebot je gehoert zu haben. Die
 *      Verkaufsquote war damit nicht auswertbar.
 *
 *      LOESUNG — zwei getrennte Groessen:
 *        computeTimelinePct() = Position im Video (Wanduhr, wie bisher).
 *          Steuert Pulse, Hinweisband und Ende-Overlay. Muss an der Wanduhr
 *          haengen, weil der Live-Stream synchron weiterlaeuft, auch wenn
 *          der Teilnehmer wegklickt.
 *        computeWatchPct() = MIN(Videoposition, sichtbare Zeit).
 *          Das ist der Wert, der gemeldet wird. Niemand kann mehr eine
 *          hoehere Quote erreichen, als er den Tab im Vordergrund hatte.
 *      visibleSec zaehlt sekundenweise und NUR wenn document.visibilityState
 *      'visible' ist UND das Video laeuft (Countdown/Join-Overlay weg).
 *      Deckt iframe und MP4 gleichermassen ab: bei pausiertem MP4 laeuft die
 *      sichtbare Zeit zwar weiter, aber currentTime steht — dann greift die
 *      Position als Deckel.
 *      ERWARTUNG: Die Sehquoten fallen ab sofort deutlich niedriger aus.
 *      Das ist der Zweck. Alte Werte in wsf_runs bleiben unberuehrt und sind
 *      nicht mit neuen vergleichbar.
 *
 * v1.4 14.08.2026: Community-Pille erst NACH dem Video-Start einblenden.
 *      Bisher stand sie schon im Warteraum oben links. Wer dort klickte,
 *      landete in der Community — und fand nicht mehr zurueck, weil der
 *      Rueckweg-Post im Feed erst mit dem Workshop-Start entsteht. Der
 *      Teilnehmer war damit aus dem Funnel raus, bevor er ihn begonnen hatte.
 *      Jetzt erscheint die Pille erst, wenn Countdown- und Join-Overlay weg
 *      sind — dieselbe Start-Erkennung wie in wsf-room-chat-hint.js.
 *
 * v1.3.1 14.08.2026: Text im Hinweisband konkreter formuliert.
 *
 * v1.3 14.08.2026: An das VIDEO gekoppelt statt an die Slot-Dauer.
 *      Problem: Die im SuperAdmin eingetragene Dauer (69 Min) ist laenger als
 *      das Video (67:21). Alle Schwellen liefen gegen die Slot-Dauer, also
 *      erschien das Ende-Overlay erst ueber eine Minute nach dem echten
 *      Videoende — dazwischen lief das Video sichtbar von vorn an.
 *      webinar-room.js v1.8 meldet jetzt zwei Ereignisse:
 *        'gl:webinar-videolen' (detail.sec) — echte Videolaenge
 *        'gl:webinar-ended'                 — echtes Videoende
 *      Ist die Laenge bekannt, rechnen Pulse/Hinweis/Ende dagegen; das
 *      Ende-Event blendet das Overlay sofort ein. Die Zeitachse der Slot-Dauer
 *      bleibt nur noch Fallback, falls der Player keine Laenge liefert
 *      (Bunny-/Vimeo-iframe ohne API).
 *
 * v1.2 14.08.2026: VORWARNUNG vor der automatischen Weiterleitung.
 *      1) ab 92 % pulsiert die Community-Pille oben links dezent
 *         (kein Rot — Rot liest sich im Verkaufskontext als Fehler),
 *      2) ab 97 % ein Hinweisband am unteren Rand des Players,
 *      3) danach das Ende-Overlay, Countdown 12 s.
 *
 * v1.1 07.08.2026: FIX Rueckweg. COMMUNITY_URL zeigte hart auf '/dashboard'.
 *      Das ist die SPA und verlangt eine Session — wer den Raum ueber den
 *      direkten Raum-Link geoeffnet hat (Alt-Mails, anderer Browser, Cookie
 *      geblockt), landete beim Klick auf der LOGIN-Seite statt in der
 *      Community. Jetzt laeuft der Rueckweg ueber den Magic-Link
 *      /zugang?t={reg}&to=feed — derselbe Token, der ohnehin in der URL
 *      steht. Der Klick loggt ein UND fuehrt in den Feed.
 *
 * Laeuft additiv NEBEN webinar-room.js. Bindet sich nur an vorhandene
 * DOM-Elemente (#glRoom, .gl-wr-brand, #glVideo) und bricht still ab, wenn
 * eines fehlt.
 *
 * WARUM DAS NOETIG IST: Die Funnel-Sequenz verzweigt bei 40% Sehquote
 * (wsf_steps.min_watch_pct). Ohne diesen Beacon bleibt watch_pct auf 0 und
 * JEDER Teilnehmer landet im Re-Watch-Zweig statt beim Angebot.
 *
 * MOBILE: 'beforeunload' feuert auf iOS/Android unzuverlaessig. Deshalb
 * 'visibilitychange' (hidden) + 'pagehide' und navigator.sendBeacon, das
 * auch beim Schliessen des Tabs noch zugestellt wird. Zusaetzlich alle 60s
 * ein Zwischenstand, damit ein Absturz nicht den ganzen Fortschritt kostet.
 *
 * Serverseitig wird nur nach oben korrigiert (GREATEST) — ein spaeterer
 * kleinerer Wert (Reload, Zweitgeraet) senkt die erreichte Quote nicht.
 */
(function () {
  'use strict';

  var roomEl = document.getElementById('glRoom');
  if (!roomEl) return;

  var token = null;
  try { token = new URLSearchParams(location.search).get('reg'); } catch (e) { return; }
  if (!token) return; // ohne Anmelde-Token kein Tracking

  var data = {};
  try { data = JSON.parse(roomEl.dataset.room || '{}'); } catch (e) { data = {}; }

  var durationSec = Math.max(60, (parseInt(data.duration, 10) || 60) * 60);
  var mode = data.mode === 'replay' ? 'replay' : 'live';
  var openedAt = Date.now();
  var startTs = null;
  if (mode === 'live' && data.regStart) {
    var t = Date.parse(data.regStart);
    if (!isNaN(t)) startTs = t;
  }

  var lastSent = -1;
  var ENDPOINT = '/api/v1/wsf/watch';

  // v1.3: echte Videolaenge, sobald webinar-room.js sie meldet (0 = unbekannt)
  var effLen = 0;

  // v1.5: tatsaechlich im Vordergrund verbrachte Sekunden bei laufendem Video.
  var visibleSec = 0;

  // Schwellen der Vorwarnung
  var PCT_PULSE = 92;   // Community-Pille faellt auf
  var PCT_NOTICE = 97;  // Hinweisband unter dem Player

  // Ende-Fallback: Ist die echte Laenge bekannt, warten wir volle 100 % ab —
  // das Ende-Event kommt in aller Regel vorher. Ohne Laenge bleibt es bei
  // 99 % der Slot-Dauer, sonst wuerde der Teilnehmer nie weitergeleitet.
  function pctEndThreshold() { return effLen > 0 ? 100 : 99; }

  // ── Video-Start erkennen (v1.4) ───────────────────────────────
  function isVisible(el) {
    if (!el) return false;
    try { return getComputedStyle(el).display !== 'none'; } catch (e) { return false; }
  }
  /** Laeuft das Video? Countdown weg UND Join-Overlay weg. */
  function playing() {
    if (isVisible(document.getElementById('glCountdown'))) return false;
    if (isVisible(document.getElementById('glJoin'))) return false;
    return true;
  }

  // ── v1.5: sichtbare Zeit mitzaehlen ───────────────────────────
  // Bewusst 1s-Takt: Browser drosseln Timer in HINTERGRUND-Tabs stark, was
  // hier aber egal ist — dort wird ohnehin nicht gezaehlt. Im Vordergrund
  // laeuft der Takt zuverlaessig genug fuer eine Prozentangabe.
  setInterval(function () {
    if (document.visibilityState !== 'visible') return;
    if (!playing()) return;
    visibleSec += 1;
  }, 1000);

  /** Bezugslaenge fuer Prozentangaben. */
  function refLen() {
    var video = document.getElementById('glVideo');
    if (video && video.tagName === 'VIDEO' && video.duration > 0) return video.duration;
    return effLen > 0 ? effLen : durationSec;
  }

  // ── Position im Video (Zeitachse, steuert die Overlays) ───────
  function computeTimelinePct() {
    var video = document.getElementById('glVideo');
    // MP4: echte Abspielposition — genauester Wert.
    if (video && typeof video.currentTime === 'number' && video.duration > 0) {
      return (video.currentTime / video.duration) * 100;
    }
    // YouTube/Bunny/Vimeo laufen im iframe: keine Positionsabfrage moeglich.
    // Der Raum haelt den Player an der Slot-Zeit synchron, deshalb ist die
    // verstrichene Zeit ein belastbarer Ersatz. Bezugsgroesse ist die echte
    // Videolaenge, sofern bekannt — sonst die eingetragene Slot-Dauer.
    var base = (startTs !== null) ? startTs : openedAt;
    var elapsed = (Date.now() - base) / 1000;
    if (elapsed <= 0) return 0; // Warteraum vor Start
    return (elapsed / (effLen > 0 ? effLen : durationSec)) * 100;
  }

  /**
   * v1.5: Der gemeldete Wert. Die Videoposition allein sagt nur, wie weit der
   * Stream gelaufen ist — nicht, ob jemand hingesehen hat. Deshalb zusaetzlich
   * durch die sichtbare Zeit gedeckelt.
   */
  function computeWatchPct() {
    var ref = refLen();
    var visPct = ref > 0 ? (visibleSec / ref) * 100 : 0;
    var posPct = computeTimelinePct();
    return Math.min(posPct, visPct);
  }

  function clamp(p) {
    p = Math.round(p);
    if (isNaN(p) || p < 0) return 0;
    return p > 100 ? 100 : p;
  }

  // ── Senden ────────────────────────────────────────────────────
  function send(force) {
    var pct = clamp(computeWatchPct());
    if (!force && pct <= lastSent) return;
    lastSent = pct;

    var payload = JSON.stringify({ reg: token, pct: pct });
    try {
      if (navigator.sendBeacon) {
        // Blob mit JSON-Typ: der Endpunkt liest php://input.
        navigator.sendBeacon(ENDPOINT, new Blob([payload], { type: 'application/json' }));
        return;
      }
    } catch (e) { /* Fallback unten */ }

    try {
      fetch(ENDPOINT, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: payload,
        keepalive: true
      }).catch(function () {});
    } catch (e) { /* still */ }
  }

  setInterval(function () { send(false); }, 60000);

  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'hidden') send(true);
  });
  window.addEventListener('pagehide', function () { send(true); });

  // ── Rueckweg in die Community ─────────────────────────────────
  // Magic-Link statt SPA-Pfad. WsfJoinController setzt das Refresh-Cookie
  // und leitet bei to=feed auf /dashboard des richtigen Tenants.
  var COMMUNITY_URL = '/zugang?t=' + encodeURIComponent(token) + '&to=feed';
  var backEl = null;

  function backLink() {
    if (backEl) return;
    var brand = document.querySelector('.gl-wr-brand');
    if (!brand || !brand.parentNode) return;
    var a = document.createElement('a');
    a.href = COMMUNITY_URL;
    a.textContent = '\u2190 Community';
    a.style.cssText = 'font-size:12.5px;font-weight:700;color:#1a8c63;text-decoration:none;'
                    + 'margin-right:10px;flex-shrink:0;white-space:nowrap;'
                    + 'border:1px solid #a7f3d0;background:#ecfdf5;'
                    + 'padding:6px 11px;border-radius:999px;line-height:1';
    a.addEventListener('click', function () { send(true); });
    brand.parentNode.insertBefore(a, brand);
    backEl = a;
  }

  /**
   * v1.4: Pille erst mit dem Video-Start einblenden. Im Warteraum waere sie
   * eine Falle — der Rueckweg-Post im Feed existiert dort noch nicht.
   */
  function armBackLink() {
    if (playing()) { backLink(); return; }
    var iv = setInterval(function () {
      if (!playing()) return;
      clearInterval(iv);
      backLink();
    }, 500);
  }

  // ── Stufe 1: Pille faellt auf ─────────────────────────────────
  var pulseOn = false;
  function styleOnce() {
    if (document.getElementById('gl-wsf-end-style')) return;
    var s = document.createElement('style');
    s.id = 'gl-wsf-end-style';
    s.textContent =
      '@keyframes glWsfPulse{0%,100%{box-shadow:0 0 0 0 rgba(16,185,129,.55)}'
      + '50%{box-shadow:0 0 0 7px rgba(16,185,129,0)}}'
      + '.gl-wsf-pulse{animation:glWsfPulse 1.6s ease-out infinite;'
      + 'background:#10b981!important;color:#fff!important;border-color:#10b981!important}'
      + '@keyframes glWsfUp{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:none}}'
      + '.gl-wsf-notice{animation:glWsfUp .35s ease-out both}'
      + '@media (prefers-reduced-motion:reduce){.gl-wsf-pulse,.gl-wsf-notice{animation:none}}';
    document.head.appendChild(s);
  }

  function showPulse() {
    if (pulseOn || !backEl) return;
    pulseOn = true;
    styleOnce();
    backEl.classList.add('gl-wsf-pulse');
  }

  // ── Stufe 2: Hinweisband unter dem Player ─────────────────────
  var noticeOn = false;
  function showNotice() {
    if (noticeOn) return;
    noticeOn = true;
    styleOnce();

    var wrap = document.getElementById('glVideoWrap');
    if (!wrap) return;
    if (getComputedStyle(wrap).position === 'static') wrap.style.position = 'relative';

    var bar = document.createElement('div');
    bar.className = 'gl-wsf-notice';
    bar.id = 'glWsfNotice';
    bar.style.cssText = 'position:absolute;left:0;right:0;bottom:0;z-index:11;'
      + 'display:flex;align-items:center;justify-content:center;gap:8px;'
      + 'padding:10px 14px;box-sizing:border-box;'
      + 'background:linear-gradient(to top,rgba(6,78,59,.94),rgba(6,78,59,.72));'
      + 'color:#ecfdf5;font-size:13px;font-weight:600;line-height:1.35;text-align:center';
    bar.textContent = 'In wenigen Minuten wirst du automatisch in die Community weitergeleitet.';
    wrap.appendChild(bar);
  }

  // ── Stufe 3: Ende-Overlay ─────────────────────────────────────
  var endShown = false;
  function showEnd() {
    if (endShown) return;
    endShown = true;
    send(true);
    backLink(); // falls der Start nie erkannt wurde: Rueckweg spaetestens jetzt

    var wrap = document.getElementById('glVideoWrap') || document.body;
    var box = document.createElement('div');
    box.style.cssText = 'position:absolute;inset:0;z-index:12;display:flex;flex-direction:column;'
      + 'align-items:center;justify-content:center;text-align:center;padding:24px;'
      + 'background:rgba(255,255,255,.96);backdrop-filter:blur(4px)';
    box.innerHTML =
      '<h2 style="font-size:20px;font-weight:800;color:#111827;margin:0 0 8px">Workshop beendet</h2>'
      + '<p style="font-size:14px;color:#6b7280;margin:0 0 20px;max-width:320px">'
      + 'Deine Zusammenfassung wartet in der Community.</p>'
      + '<a href="' + COMMUNITY_URL + '" style="display:inline-block;background:#10b981;color:#fff;'
      + 'padding:14px 30px;border-radius:50px;font-weight:800;text-decoration:none;font-size:16px">'
      + 'Zur Community</a>'
      + '<div id="wsfEndCd" style="font-size:12px;color:#9ca3af;margin-top:14px"></div>';
    if (getComputedStyle(wrap).position === 'static') wrap.style.position = 'relative';
    wrap.appendChild(box);

    var left = 12;
    var cd = document.getElementById('wsfEndCd');
    if (cd) cd.textContent = 'Weiter in ' + left + ' Sekunden \u2026';
    var tick = setInterval(function () {
      left--;
      if (cd) cd.textContent = 'Weiter in ' + left + ' Sekunden \u2026';
      if (left <= 0) { clearInterval(tick); location.href = COMMUNITY_URL; }
    }, 1000);
  }

  function watchEnd() {
    var video = document.getElementById('glVideo');
    if (video && typeof video.addEventListener === 'function' && video.tagName === 'VIDEO') {
      video.addEventListener('ended', showEnd);
    }

    // v1.3: Signale aus webinar-room.js — echte Laenge und echtes Ende.
    document.addEventListener('gl:webinar-videolen', function (ev) {
      var sec = ev && ev.detail ? parseFloat(ev.detail.sec) : 0;
      if (sec > 30) effLen = sec;
    });
    document.addEventListener('gl:webinar-ended', function () { showEnd(); });

    // Ein Ticker fuer alle drei Stufen. Fallback fuer iframe-Player ohne API.
    // v1.5: bewusst die ZEITACHSE, nicht die Sehquote — der Stream laeuft
    // synchron weiter, auch wenn der Teilnehmer zwischendurch wegklickt.
    // Wuerde hier die gedeckelte Quote stehen, saehe jemand mit Unterbrechung
    // das Ende-Overlay nie und bliebe im leeren Player haengen.
    setInterval(function () {
      // v1.4: Vor dem Start nichts einblenden — im Warteraum laeuft die
      // Zeitachse sonst gegen einen Start, der noch gar nicht stattfand.
      if (!playing()) return;
      var pct = clamp(computeTimelinePct());
      if (pct >= PCT_PULSE) showPulse();
      if (pct >= PCT_NOTICE) showNotice();
      if (pct >= pctEndThreshold()) showEnd();
    }, 5000);
  }

  function init() { armBackLink(); watchEnd(); send(false); }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
