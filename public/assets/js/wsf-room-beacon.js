/**
 * wsf-room-beacon.js v1.6 (26.08.2026)
 *
 * Workshop-Funnel: Sehquote melden + Rueckweg in die Community.
 *
 * v1.6 26.08.2026: COMMUNITY-PILLE OBEN LINKS ENTFERNT.
 *      Sie war ein Ausstieg mitten im Workshop: Wer waehrend des Videos
 *      klickte, verliess den Funnel, obwohl er am Ende ohnehin automatisch
 *      in die Community geleitet wird (Ende-Overlay, Countdown 12 s, danach
 *      location.href). Entfallen sind damit backLink()/armBackLink() und die
 *      Pulse-Stufe (PCT_PULSE), die nur die Pille betraf. Das Hinweisband
 *      ab 97 % und das Ende-Overlay bleiben unveraendert — die Weiterleitung
 *      wird also weiterhin angekuendigt und ausgefuehrt.
 *
 * v1.5 22.08.2026: Sehquote war reine Wanduhrzeit — jetzt gedeckelt durch die
 *      tatsaechlich SICHTBARE Zeit. Zwei getrennte Groessen:
 *        computeTimelinePct() = Position im Video (Wanduhr). Steuert die
 *          Overlays, weil der Live-Stream synchron weiterlaeuft, auch wenn
 *          der Teilnehmer wegklickt.
 *        computeWatchPct() = MIN(Videoposition, sichtbare Zeit). Das ist der
 *          gemeldete Wert. Niemand erreicht mehr eine hoehere Quote, als er
 *          den Tab im Vordergrund hatte.
 *      visibleSec zaehlt nur bei document.visibilityState 'visible' UND
 *      laufendem Video. Hintergrund: Am 22.08. lagen in sequence_id=1 40 von
 *      49 Laeufen bei 80-100 %, aber nur 22 holten das im Video angekuendigte
 *      Geschenk ab — die Quote war nicht auswertbar, Teilnehmer landeten im
 *      Pitch-Zweig (min_watch_pct 40) ohne das Angebot gehoert zu haben.
 *      Alte Werte in wsf_runs bleiben unberuehrt und sind nicht vergleichbar.
 *
 * v1.4 14.08.2026: Community-Pille erst nach Video-Start eingeblendet
 *      (mit v1.6 ganz entfallen).
 * v1.3.1 14.08.2026: Text im Hinweisband konkreter formuliert.
 * v1.3 14.08.2026: An das VIDEO gekoppelt statt an die Slot-Dauer. Die im
 *      SuperAdmin eingetragene Dauer (69 Min) ist laenger als das Video
 *      (67:21) — das Ende-Overlay kam zu spaet, dazwischen lief das Video
 *      sichtbar von vorn. webinar-room.js v1.8 meldet jetzt:
 *        'gl:webinar-videolen' (detail.sec) — echte Videolaenge
 *        'gl:webinar-ended'                 — echtes Videoende
 *      Die Slot-Dauer ist nur noch Fallback fuer iframe-Player ohne API.
 * v1.2 14.08.2026: Vorwarnung vor der automatischen Weiterleitung.
 * v1.1 07.08.2026: FIX Rueckweg ueber Magic-Link /zugang?t={reg}&to=feed
 *      statt hart '/dashboard' (dort landete man ohne Session im Login).
 *
 * Laeuft additiv NEBEN webinar-room.js. Bindet sich nur an vorhandene
 * DOM-Elemente (#glRoom, #glVideo, #glVideoWrap) und bricht still ab, wenn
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

  // Schwelle der Vorwarnung (v1.6: Pulse-Stufe entfallen mit der Pille)
  var PCT_NOTICE = 97;  // Hinweisband unter dem Player

  // Ende-Fallback: Ist die echte Laenge bekannt, warten wir volle 100 % ab —
  // das Ende-Event kommt in aller Regel vorher. Ohne Laenge bleibt es bei
  // 99 % der Slot-Dauer, sonst wuerde der Teilnehmer nie weitergeleitet.
  function pctEndThreshold() { return effLen > 0 ? 100 : 99; }

  // ── Video-Start erkennen ──────────────────────────────────────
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
  // hier aber egal ist — dort wird ohnehin nicht gezaehlt.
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
    // verstrichene Zeit ein belastbarer Ersatz.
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

  // ── Rueckweg in die Community (nur am Ende) ───────────────────
  // Magic-Link statt SPA-Pfad. WsfJoinController setzt das Refresh-Cookie
  // und leitet bei to=feed auf /dashboard des richtigen Tenants.
  // v1.6: KEIN Dauerlink mehr im Raum — nur noch im Ende-Overlay.
  var COMMUNITY_URL = '/zugang?t=' + encodeURIComponent(token) + '&to=feed';

  function styleOnce() {
    if (document.getElementById('gl-wsf-end-style')) return;
    var s = document.createElement('style');
    s.id = 'gl-wsf-end-style';
    s.textContent =
      '@keyframes glWsfUp{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:none}}'
      + '.gl-wsf-notice{animation:glWsfUp .35s ease-out both}'
      + '@media (prefers-reduced-motion:reduce){.gl-wsf-notice{animation:none}}';
    document.head.appendChild(s);
  }

  // ── Stufe 1: Hinweisband unter dem Player ─────────────────────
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

  // ── Stufe 2: Ende-Overlay ─────────────────────────────────────
  var endShown = false;
  function showEnd() {
    if (endShown) return;
    endShown = true;
    send(true);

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

    // Ein Ticker fuer beide Stufen. Fallback fuer iframe-Player ohne API.
    // v1.5: bewusst die ZEITACHSE, nicht die Sehquote — der Stream laeuft
    // synchron weiter, auch wenn der Teilnehmer zwischendurch wegklickt.
    setInterval(function () {
      // Vor dem Start nichts einblenden — im Warteraum laeuft die Zeitachse
      // sonst gegen einen Start, der noch gar nicht stattfand.
      if (!playing()) return;
      var pct = clamp(computeTimelinePct());
      if (pct >= PCT_NOTICE) showNotice();
      if (pct >= pctEndThreshold()) showEnd();
    }, 5000);
  }

  function init() { watchEnd(); send(false); }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
