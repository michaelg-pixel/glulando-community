/**
 * wsf-room-chat-hint.js v3.2 (28.08.2026)
 *
 * ROLLE: Haelt die Chat-Eingabe im Webinarraum dauerhaft offen und setzt die
 * Beschriftung der Chat-Spalte.
 * Der frueher hier erzeugte Hinweiskasten ("Chat ist stumm / Antwort per
 * E-Mail", davor der Verweis in die Community) ist ersatzlos entfallen.
 *
 * WARUM: Der Chat soll sich wie ein normaler Chat anfuehlen. Jeder Teilnehmer
 * tippt, sieht seine eigene Nachricht sofort im Verlauf — und nur er sieht sie
 * (webinar-room.js zeigt eigene Nachrichten lokal an und loggt sie
 * serverseitig). Eine gesperrte Eingabe wirkt wie ein kaputter Chat, obwohl
 * es keinen Grund gibt zu sperren: die Nachricht geht ohnehin nur an den
 * Absender und den Server.
 *
 * WAS ES TUT: wsf-room-chat-gate.js sperrt die Eingabe waehrend der langen
 * Wartephase (Panel-Zustand). Dieses Skript hebt die Sperre laufend wieder
 * auf, bis der Workshop laeuft — danach macht chat-gate.js das ohnehin selbst
 * und der Poller haelt an.
 *
 * v3.2 28.08.2026: Ueberschrift "Live-Chat" -> "Chat" (Mobil + Desktop).
 *      Das Wort "Live" stand doppelt im Raum (Header-Badge + Chat-Titel) und
 *      versprach beim Chat eine Live-Betreuung, die es nicht gibt. Rein
 *      kosmetisch im vorhandenen Textknoten, die View bleibt unangetastet.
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

  if (!input && !sendBtn) return;

  var cd = document.getElementById('glCountdown');
  var PLACEHOLDER = 'Schreibe eine Nachricht \u2026';

  var iv = null;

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
    // Ab Workshop-Start haelt chat-gate.js die Eingabe selbst offen.
    if (playing() && iv) { clearInterval(iv); iv = null; }
  }

  iv = setInterval(tick, 500);
  tick();
})();
