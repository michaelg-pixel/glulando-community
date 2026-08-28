/**
 * wsf-room-chat-blind.js v1.0 (28.08.2026)
 *
 * ROLLE: Blendet den Chat-VERLAUF im Webinarraum komplett aus. Die Eingabe
 * bleibt voll nutzbar — der Teilnehmer kann schreiben und absenden, sieht aber
 * keinerlei Nachrichten: weder die getakteten Warteraum-/Fake-Chats aus
 * webinar-room.js bzw. wsf-room-chat-gate.js noch die eigene Nachricht.
 *
 * WARUM ADDITIV (CSS statt Eingriff): webinar-room.js und chat-gate.js haengen
 * ihre Nachrichten weiterhin in #glMsgs — sie werden hier nur unsichtbar
 * gemacht. Damit bleibt die Sende-Logik inkl. serverseitigem Logging
 * (/api/v1/webinar-chat) unveraendert, und beide Skripte laufen ohne Anpassung
 * weiter.
 *
 * UX: Ein leeres Chat-Panel wirkt kaputt (auf Mobil fuellt es den halben
 * Bildschirm). Deshalb steht statt des Verlaufs ein ruhiger Hinweis, der
 * erklaert, dass die Nachricht direkt beim Moderator landet.
 *
 * Kein MutationObserver — CSS erledigt das Verstecken, ein kurzer
 * setInterval-Guard haelt nur den Hinweis an Ort und Stelle.
 */
(function () {
  'use strict';

  var msgs = document.getElementById('glMsgs');
  if (!msgs) return;

  // ── 1) Alles im Verlauf unsichtbar ───────────────────────────────
  if (!document.getElementById('glChatBlindCss')) {
    var st = document.createElement('style');
    st.id = 'glChatBlindCss';
    st.textContent =
      '#glMsgs .gl-wr-msg{display:none!important}' +
      '#glMsgs > [data-gate]{display:none!important}' +
      '#glMsgs{justify-content:center}' +
      '#glChatBlind{display:block!important;background:#fff;border:1px solid #e5e7eb;' +
      'border-radius:14px;padding:18px 16px;text-align:center;margin:auto 0}' +
      '#glChatBlind .ic{font-size:24px;line-height:1;margin-bottom:8px}' +
      '#glChatBlind .h{font-size:14px;font-weight:800;color:#111827;margin-bottom:6px}' +
      '#glChatBlind .p{font-size:13px;line-height:1.55;color:#6b7280}' +
      '@media(max-width:860px){#glChatBlind{padding:14px 14px}}';
    document.head.appendChild(st);
  }

  // ── 2) Ruhiger Hinweis statt leerem Panel ────────────────────────
  function build() {
    var box = document.createElement('div');
    box.id = 'glChatBlind';

    var ic = document.createElement('div');
    ic.className = 'ic';
    ic.textContent = '\uD83D\uDD12';
    box.appendChild(ic);

    var h = document.createElement('div');
    h.className = 'h';
    h.textContent = 'Nachrichten gehen direkt an den Moderator';
    box.appendChild(h);

    var p = document.createElement('div');
    p.className = 'p';
    p.textContent = 'Aus Ruecksicht auf alle Teilnehmer wird der Chatverlauf nicht '
      + 'angezeigt. Schreib deine Frage einfach unten rein \u2014 sie wird gelesen '
      + 'und beantwortet.';
    box.appendChild(p);

    return box;
  }

  function ensure() {
    if (document.getElementById('glChatBlind')) return;
    msgs.appendChild(build());
  }

  ensure();

  // Guard: chat-gate.js raeumt #glMsgs mehrfach auf. Es entfernt zwar nur
  // .gl-wr-msg-Knoten, der Guard kostet aber nichts und faengt spaetere
  // Aenderungen ab. Nach ~2 Minuten ist der Raum stabil, dann Stopp.
  var ticks = 0;
  var iv = setInterval(function () {
    ensure();
    if (++ticks > 130) clearInterval(iv);
  }, 900);
})();
