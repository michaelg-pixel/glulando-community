/**
 * wsf-room-beacon.js v1.8 (28.08.2026)
 *
 * Workshop-Funnel: Sehquote melden. Ende-Handling ohne Community-Ausstieg.
 *
 * v1.8 28.08.2026: KEINE AUTOMATISCHE WEITERLEITUNG MEHR.
 *      Bisher lief am Videoende ein 12-Sekunden-Countdown und schob den
 *      Teilnehmer per Magic-Link in die Community (/zugang?...&to=feed).
 *      Genau das riss ihn aus dem Raum — und damit weg vom Angebot, das
 *      nach dem Pitch noch laeuft. Neu: Der Teilnehmer bleibt im
 *      Webinarraum. Das Ende-Overlay verweist auf das Angebot (Link aus
 *      #glCta), es gibt keinen Countdown und keinen Community-Link.
 *      Ist kein CTA (mehr) aktiv, bleibt nur der Hinweis "Workshop
 *      beendet" stehen. Die Vorwarnung (Stufe 1) entfaellt komplett,
 *      sie kuendigte ausschliesslich die Weiterleitung an.
 *      Sehquoten-Tracking bleibt unveraendert.
 *
 * v1.7 28.08.2026: Sichtbarkeits-Deckel mit Toleranz (VIS_TOLERANCE).
 *      Der harte Deckel aus v1.5 bestrafte echte Teilnahme mit
 *      Unterbrechungen (zweiter Monitor, Notizen) — Lauf 174 landete nach
 *      vollstaendigem Zusehen bei 31 % im Re-Watch-Zweig.
 * v1.5 22.08.2026: Zwei getrennte Groessen:
 *        computeTimelinePct() = Position im Video (steuert Overlays)
 *        computeWatchPct()    = gemeldeter Wert, gedeckelt durch die
 *          sichtbare Zeit (mit Toleranz seit v1.7).
 * v1.4–v1.1: Video-gekoppeltes Ende (echte Laenge statt Slot-Dauer).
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

  // echte Videolaenge, sobald webinar-room.js sie meldet (0 = unbekannt)
  var effLen = 0;

  // tatsaechlich im Vordergrund verbrachte Sekunden bei laufendem Video.
  var visibleSec = 0;

  // Toleranz auf die sichtbare Zeit. Eine echte Teilnahme hat
  // Unterbrechungen (Notizen, zweiter Monitor, Blick aufs Handy) — die
  // duerfen nicht als "nicht zugesehen" zaehlen. Die Videoposition bleibt
  // harte Obergrenze, deshalb kann daraus keine erfundene Quote entstehen.
  var VIS_TOLERANCE = 1.3;

  // Ende-Fallback: Ist die echte Laenge bekannt, warten wir volle 100 % ab —
  // das Ende-Event kommt in aller Regel vorher. Ohne Laenge bleibt es bei
  // 99 % der Slot-Dauer.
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

  // ── sichtbare Zeit mitzaehlen ─────────────────────────────────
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

  // ── Position im Video (Zeitachse, steuert das Ende-Overlay) ───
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
   * Der gemeldete Wert. Die Videoposition allein sagt nur, wie weit der
   * Stream gelaufen ist — nicht, ob jemand hingesehen hat. Deshalb
   * zusaetzlich durch die sichtbare Zeit gedeckelt, mit Toleranz.
   */
  function computeWatchPct() {
    var ref = refLen();
    var visPct = ref > 0 ? ((visibleSec * VIS_TOLERANCE) / ref) * 100 : 0;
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

  // ── Ende-Overlay (v1.8: kein Redirect, kein Community-Link) ───
  // Der Teilnehmer bleibt im Raum. Gibt es ein aktives Angebot, zeigt das
  // Overlay dessen Link — sonst nur den Abschlusshinweis.
  var endShown = false;

  /** Href des aktiven CTA, oder null (nicht vorhanden / abgelaufen). */
  function ctaHref() {
    var box = document.getElementById('glCta');
    if (!box) return null;
    if (getComputedStyle(box).display === 'none') return null;
    var a = box.querySelector('a[href]');
    if (!a) return null;
    if (a.getAttribute('aria-disabled') === 'true') return null;
    var h = a.getAttribute('href');
    return (h && h !== '#') ? h : null;
  }

  function esc(s) {
    var p = document.createElement('span');
    p.textContent = String(s == null ? '' : s);
    return p.innerHTML;
  }

  function showEnd() {
    if (endShown) return;
    endShown = true;
    send(true);

    var wrap = document.getElementById('glVideoWrap') || document.body;
    var href = ctaHref();

    var box = document.createElement('div');
    box.id = 'glWsfEnd';
    box.style.cssText = 'position:absolute;inset:0;z-index:12;display:flex;flex-direction:column;'
      + 'align-items:center;justify-content:center;text-align:center;padding:24px;box-sizing:border-box;'
      + 'background:rgba(255,255,255,.96);backdrop-filter:blur(4px)';

    var html = '<h2 style="font-size:20px;font-weight:800;color:#111827;margin:0 0 8px">Workshop beendet</h2>';
    if (href) {
      html += '<p style="font-size:14px;color:#6b7280;margin:0 0 20px;max-width:340px">'
        + 'Dein Angebot ist noch fuer kurze Zeit verfuegbar.</p>'
        + '<a href="' + esc(href) + '" style="display:inline-block;background:#10b981;color:#fff;'
        + 'padding:14px 30px;border-radius:50px;font-weight:800;text-decoration:none;font-size:16px">'
        + 'Zum Angebot</a>';
    } else {
      html += '<p style="font-size:14px;color:#6b7280;margin:0;max-width:340px">'
        + 'Danke fuers Dabeisein. Alle weiteren Infos bekommst du per E-Mail.</p>';
    }
    box.innerHTML = html;

    try {
      if (getComputedStyle(wrap).position === 'static') wrap.style.position = 'relative';
    } catch (e) {}
    wrap.appendChild(box);
  }

  function watchEnd() {
    var video = document.getElementById('glVideo');
    if (video && typeof video.addEventListener === 'function' && video.tagName === 'VIDEO') {
      video.addEventListener('ended', showEnd);
    }

    // Signale aus webinar-room.js — echte Laenge und echtes Ende.
    document.addEventListener('gl:webinar-videolen', function (ev) {
      var sec = ev && ev.detail ? parseFloat(ev.detail.sec) : 0;
      if (sec > 30) effLen = sec;
    });
    document.addEventListener('gl:webinar-ended', function () { showEnd(); });

    // Fallback fuer iframe-Player ohne API. Bewusst die ZEITACHSE, nicht
    // die Sehquote — der Stream laeuft synchron weiter, auch wenn der
    // Teilnehmer zwischendurch wegklickt.
    var iv = setInterval(function () {
      if (endShown) { clearInterval(iv); return; }
      // Vor dem Start nichts einblenden — im Warteraum laeuft die Zeitachse
      // sonst gegen einen Start, der noch gar nicht stattfand.
      if (!playing()) return;
      if (clamp(computeTimelinePct()) >= pctEndThreshold()) showEnd();
    }, 5000);
  }

  function init() { watchEnd(); send(false); }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
