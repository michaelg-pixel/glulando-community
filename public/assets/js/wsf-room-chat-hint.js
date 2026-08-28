/**
 * wsf-room-chat-hint.js v3.0 (28.08.2026)
 *
 * ROLLE JETZT: Freischaltung des Live-Chats zum Workshop-Start.
 * Der frueher hier erzeugte Hinweiskasten ("Chat ist stumm / Antwort per
 * E-Mail", davor der Verweis in die Community) ist ersatzlos entfallen.
 *
 * WARUM: Der Chat soll sich wie ein normaler Chat anfuehlen. Jeder Teilnehmer
 * tippt, sieht seine eigene Nachricht sofort im Verlauf — und nur er sieht sie.
 * Das war technisch schon so (webinar-room.js zeigt eigene Nachrichten lokal
 * an und loggt sie serverseitig), nur hat der Hinweiskasten das Gegenteil
 * behauptet und den Chat als Sackgasse markiert. Ein Kasten, der erklaert
 * warum etwas nicht funktioniert, ist schlechter als ein Chat, der einfach
 * funktioniert.
 *
 * WAS BLEIBT: Die Eingabe oeffnet erst, wenn der Workshop laeuft. Vorher gibt
 * es nichts zu kommentieren, und eine Nachricht in den leeren Warteraum
 * bekaeme nie eine Reaktion. wsf-room-chat-gate.js gibt die Eingabe schon
 * 15 Minuten vor Start frei (zusammen mit den Warteraum-Chats) — dieses
 * Skript haelt sie bis zum echten Start zurueck und uebernimmt danach.
 *
 * Startzeitpunkt wird wie ueberall im Raum erkannt: Countdown-Overlay weg
 * UND Join-Overlay weg.
 *
 * v3.0 28.08.2026: Hinweiskasten entfernt, stattdessen Chat-Freischaltung
 *      zum Start. Raeumt zusaetzlich einen eventuell aus dem Browser-Cache
 *      stammenden alten Kasten (#glChatMuteHint) ab.
 * v2.1 14.08.2026: Hinweis "Chat stumm, Antwort per E-Mail".
 * v2.0 14.08.2026: Deaktiviert (No-Op).
 *
 * Additiv: eigene Datei, kein Eingriff in webinar-room.js oder chat-gate.js.
 * Kein MutationObserver — setInterval mit Guard.
 */
(function () {
  'use strict';

  var input = document.getElementById('glChatInput');
  var sendBtn = document.getElementById('glChatSend');
  if (!input && !sendBtn) return;

  var cd = document.getElementById('glCountdown');
  var PLACEHOLDER_WAIT = 'Chat \u00f6ffnet mit dem Start';
  var PLACEHOLDER_OPEN = 'Schreibe eine Nachricht \u2026';

  var opened = false, iv = null;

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

  function lock() {
    if (input && !input.disabled) {
      input.disabled = true;
      input.placeholder = PLACEHOLDER_WAIT;
    } else if (input && input.placeholder !== PLACEHOLDER_WAIT) {
      input.placeholder = PLACEHOLDER_WAIT;
    }
    if (sendBtn) sendBtn.disabled = true;
  }

  function open() {
    if (opened) return;
    opened = true;
    if (input) {
      input.disabled = false;
      input.placeholder = PLACEHOLDER_OPEN;
    }
    if (sendBtn) sendBtn.disabled = false;
    dropOldHint();
    if (iv) { clearInterval(iv); iv = null; }
  }

  function tick() {
    dropOldHint();
    if (playing()) open(); else lock();
  }

  iv = setInterval(tick, 500);
  tick();
})();
