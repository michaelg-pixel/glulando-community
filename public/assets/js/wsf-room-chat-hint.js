/**
 * wsf-room-chat-hint.js v2.1 (14.08.2026)
 *
 * Hinweis im Workshop-Chat: Der Chat ist waehrend des Vortrags stumm.
 *
 * WARUM: Der Live-Chat sieht aus wie ein normaler Support-Kanal, ist aber
 * keiner — es antwortet waehrend des Workshops niemand. Ohne Hinweis wartet
 * der Teilnehmer auf eine Reaktion, die nicht kommt, und haelt den Workshop
 * fuer unbetreut. Fragen gehen serverseitig per E-Mail an den Veranstalter
 * (WebinarChatController v2.1 + WebinarChatNotifyService), also darf und soll
 * weiter geschrieben werden — das sagt der Hinweis jetzt ausdruecklich.
 *
 * TIMING: Erst ~8 Sekunden nach Video-Start. Frueher wuerde der Hinweis mit
 * dem Einstieg konkurrieren; spaeter haette der Teilnehmer schon vergeblich
 * gewartet. Erkannt wird der Start am verschwundenen Countdown- und
 * Join-Overlay — dieselbe Quelle, die auch wsf-room-chat-gate.js nutzt.
 *
 * v2.1 14.08.2026: Reaktiviert mit neuem Inhalt (Chat stumm + Antwort per
 *      E-Mail) statt des alten Space-Verweises.
 * v2.0 14.08.2026: Deaktiviert (No-Op) — der alte Hinweis "stell deine Frage
 *      in der Community" war ueberholt, seit Fragen per E-Mail weitergeleitet
 *      werden.
 *
 * Additiv: eigene Datei, kein Eingriff in webinar-room.js oder chat-gate.js.
 * Das Panel traegt bewusst NICHT die Klasse .gl-wr-msg, damit der
 * MutationObserver von chat-gate.js es waehrend der Wartephase nicht abraeumt.
 */
(function () {
  'use strict';

  var msgs = document.getElementById('glMsgs');
  if (!msgs) return;

  var cd = document.getElementById('glCountdown');
  var input = document.getElementById('glChatInput');
  var DELAY_MS = 8000; // nach erkanntem Video-Start

  var shown = false, armed = false, iv = null;

  function visible(el) {
    if (!el) return false;
    try { return getComputedStyle(el).display !== 'none'; } catch (e) { return false; }
  }

  /** Laeuft das Video? Countdown weg UND Join-Overlay weg. */
  function playing() {
    if (visible(cd)) return false;                       // noch Wartephase
    if (visible(document.getElementById('glJoin'))) return false; // noch nicht beigetreten
    return true;
  }

  function show() {
    if (shown) return;
    shown = true;

    var box = document.createElement('div');
    box.id = 'glChatMuteHint';
    box.style.cssText = 'background:#fff;border:1px solid #e5e7eb;border-radius:14px;'
      + 'padding:14px 15px;margin-bottom:2px;animation:glFade .35s ease';

    var h = document.createElement('div');
    h.style.cssText = 'font-size:13.5px;font-weight:800;color:#111827;margin-bottom:6px;'
      + 'display:flex;align-items:center;gap:7px';
    h.textContent = '\uD83D\uDD07 Der Chat ist w\u00e4hrend des Workshops stumm';
    box.appendChild(h);

    var p = document.createElement('div');
    p.style.cssText = 'font-size:12.5px;line-height:1.6;color:#6b7280';
    p.textContent = 'Hier wird gerade nicht live geantwortet \u2014 du verpasst also nichts. '
      + 'Schreib deine Frage trotzdem gerne rein.';
    box.appendChild(p);

    var sub = document.createElement('div');
    sub.style.cssText = 'font-size:12.5px;line-height:1.55;color:#047857;background:#ecfdf5;'
      + 'border:1px solid #a7f3d0;border-radius:10px;padding:9px 11px;margin-top:10px';
    sub.textContent = '\u2709\uFE0F Jede Frage wird gelesen und im Anschluss per E-Mail beantwortet.';
    box.appendChild(sub);

    // Ganz nach oben: bleibt auch dann auffindbar, wenn spaeter Chat-Nachrichten
    // nachlaufen, und schiebt keine laufende Unterhaltung auseinander.
    if (msgs.firstChild) msgs.insertBefore(box, msgs.firstChild);
    else msgs.appendChild(box);

    // Der Platzhalter ist die zweite Stelle, an der der Teilnehmer hinsieht.
    if (input && !input.disabled) {
      input.placeholder = 'Frage stellen \u2014 Antwort per E-Mail';
    }
  }

  function tick() {
    if (shown) { stop(); return; }
    if (!playing()) return;
    if (armed) return;
    armed = true;
    setTimeout(function () { show(); stop(); }, DELAY_MS);
  }

  function stop() { if (iv) { clearInterval(iv); iv = null; } }

  iv = setInterval(tick, 500);
  tick();
})();
