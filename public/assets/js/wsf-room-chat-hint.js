/**
 * wsf-room-chat-hint.js v3.3 (28.08.2026)
 *
 * ROLLE: Haelt die Chat-Eingabe im Webinarraum dauerhaft offen, setzt die
 * Beschriftung der Chat-Spalte und blendet seit v3.3 den kompletten
 * Chat-VERLAUF aus.
 *
 * v3.3 28.08.2026: Chatverlauf komplett unsichtbar. Der Teilnehmer kann
 *      schreiben und absenden, sieht aber keine Nachricht mehr — weder die
 *      getakteten Warteraum-/Fake-Chats (webinar-room.js, chat-gate.js) noch
 *      die eigene. Umsetzung rein per CSS: beide Skripte haengen ihre
 *      Nachrichten weiter in #glMsgs, die Sende-Logik inkl. serverseitigem
 *      Logging (/api/v1/webinar-chat) bleibt unangetastet. Statt eines leeren
 *      Panels (auf Mobil der halbe Bildschirm) steht ein ruhiger Hinweis.
 * v3.2 28.08.2026: Ueberschrift "Live-Chat" -> "Chat" (Mobil + Desktop).
 * v3.1 28.08.2026: Eingabe auch VOR dem Start nutzbar (vorher: erst ab
 *      Workshop-Beginn freigeschaltet — das ausgegraute Feld im Warteraum
 *      sah nach Fehler aus).
 * v3.0 28.08.2026: Hinweiskasten entfernt.
 * v2.1 14.08.2026: Hinweis "Chat stumm, Antwort per E-Mail".
 * v2.0 14.08.2026: Deaktiviert (No-Op).
 *
 * Additiv: eigene Datei, kein Eingriff in webinar-room.js.
 * Kein MutationObserver — setInterval mit Guard.
 */
(function () {
  'use strict';

  var input = document.getElementById('glChatInput');
  var sendBtn = document.getElementById('glChatSend');
  var msgs = document.getElementById('glMsgs');

  // v3.2: Titel der Chat-Spalte umbenennen. Laeuft unabhaengig davon, ob die
  // Eingabefelder existieren, deshalb VOR dem Early-Return.
  (function renameHead() {
    var h = document.querySelector('.gl-wr-chathead');
    if (!h) return;
    var nodes = h.childNodes;
    for (var i = 0; i < nodes.length; i++) {
      var n = nodes[i];
      if (n.nodeType === 3 && n.nodeValue.indexOf('Live-Chat') !== -1) {
        n.nodeValue = n.nodeValue.replace('Live-Chat', 'Chat');
        return;
      }
    }
  })();

  // ── v3.3: Verlauf komplett ausblenden ────────────────────────────
  (function blindChat() {
    if (!msgs || document.getElementById('glChatBlindCss')) return;
    var st = document.createElement('style');
    st.id = 'glChatBlindCss';
    st.textContent =
      '#glMsgs .gl-wr-msg{display:none!important}' +
      '#glMsgs > [data-gate]{display:none!important}' +
      '#glMsgs{justify-content:center}' +
      '#glChatBlind{background:#fff;border:1px solid #e5e7eb;border-radius:14px;' +
      'padding:18px 16px;text-align:center;flex-shrink:0}' +
      '#glChatBlind .ic{font-size:24px;line-height:1;margin-bottom:8px}' +
      '#glChatBlind .h{font-size:14px;font-weight:800;color:#111827;margin-bottom:6px}' +
      '#glChatBlind .p{font-size:13px;line-height:1.55;color:#6b7280}' +
      '@media(max-width:860px){#glChatBlind{padding:14px}}';
    document.head.appendChild(st);
  })();

  function buildBlind() {
    var box = document.createElement('div');
    box.id = 'glChatBlind';

    var ic = document.createElement('div');
    ic.className = 'ic';
    ic.textContent = '\uD83D\uDCEC';
    box.appendChild(ic);

    var h = document.createElement('div');
    h.className = 'h';
    h.textContent = 'Deine Nachricht geht direkt an den Moderator';
    box.appendChild(h);

    var p = document.createElement('div');
    p.className = 'p';
    p.textContent = 'Der Chatverlauf wird in diesem Workshop nicht angezeigt. '
      + 'Schreib deine Frage einfach unten rein \u2014 sie wird gelesen.';
    box.appendChild(p);

    return box;
  }

  function ensureBlind() {
    if (!msgs) return;
    if (document.getElementById('glChatBlind')) return;
    msgs.appendChild(buildBlind());
  }

  ensureBlind();

  if (!input && !sendBtn) return;

  var cd = document.getElementById('glCountdown');
  var PLACEHOLDER = 'Schreibe eine Nachricht \u2026';

  var iv = null;
  var ticks = 0;

  function visible(el) {
    if (!el) return false;
    try { return getComputedStyle(el).display !== 'none'; } catch (e) { return false; }
  }

  /** Laeuft der Workshop? Countdown weg UND Join-Overlay weg. */
  function playing() {
    if (visible(cd)) return false;
    if (visible(document.getElementById('glJoin'))) return false;
    return true;
  }

  /** Altlast aus dem Browser-Cache: Hinweiskasten frueherer Versionen. */
  function dropOldHint() {
    var old = document.getElementById('glChatMuteHint');
    if (old && old.parentNode) old.parentNode.removeChild(old);
  }

  function unlock() {
    if (input) {
      if (input.disabled) input.disabled = false;
      if (input.placeholder !== PLACEHOLDER) input.placeholder = PLACEHOLDER;
    }
    if (sendBtn && sendBtn.disabled) sendBtn.disabled = false;
  }

  function tick() {
    dropOldHint();
    unlock();
    ensureBlind();
    ticks++;
    // Ab Workshop-Start haelt chat-gate.js die Eingabe selbst offen.
    // Der Blind-Guard laeuft noch kurz weiter (chat-gate raeumt #glMsgs auf),
    // danach ist der Raum stabil.
    if (playing() && ticks > 40 && iv) { clearInterval(iv); iv = null; }
  }

  iv = setInterval(tick, 500);
  tick();
})();
