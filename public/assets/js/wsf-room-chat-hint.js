/**
 * wsf-room-chat-hint.js v1.0 (10.08.2026)
 *
 * Weiterleitung der Chat-Energie in die Community.
 *
 * WARUM: Der Live-Chat im Webinarraum ist eine Sackgasse — Nachrichten werden
 * nur geloggt, niemand antwortet dort, und nach dem Workshop ist der Raum zu.
 * Wer eine Frage tippt, ist aber genau in dem Moment aktiv, in dem er sie auch
 * in die Community schreiben wuerde. Deshalb: nach der ERSTEN eigenen
 * Nachricht ein freundlicher Hinweis mit direktem Weg in den passenden Space.
 *
 * ADDITIV: eigene Datei, webinar-room.js bleibt unangetastet. Es wird nur an
 * vorhandene Elemente (#glChatInput, #glChatSend, #glMsgs) angedockt; fehlt
 * eines, bricht das Skript still ab.
 *
 * TIMING: Die Listener laufen in der CAPTURE-Phase, weil webinar-room.js das
 * Eingabefeld in seinem eigenen Handler leert — danach waere der Text weg.
 * Gepruefte Bedingungen entsprechen dort sendMsg(): nicht leer, 3 s Sperre.
 *
 * LINK: mit Anmelde-Token ueber den Magic-Link (/zugang?t=…&to=space&s=ID) —
 * der Teilnehmer ist im Raum haeufig NICHT eingeloggt (Direktaufruf per
 * Mail-Link), ein blanker /dashboard-Pfad wuerde ihn auf die Loginseite
 * werfen. Ohne Token bleibt der direkte Pfad als Rueckfall.
 *
 * NUR EINMAL: ein zweiter Hinweis waere Bevormundung.
 */
(function () {
  'use strict';

  var roomEl = document.getElementById('glRoom');
  var input = document.getElementById('glChatInput');
  var msgs = document.getElementById('glMsgs');
  if (!roomEl || !input || !msgs) return;

  var data = {};
  try { data = JSON.parse(roomEl.dataset.room || '{}'); } catch (e) { data = {}; }

  var spaceId = parseInt(data.spaceId, 10) || 0;
  var spaceName = (data.spaceName || '').toString().trim() || 'Community-Space';

  var token = null;
  try { token = new URLSearchParams(location.search).get('reg'); } catch (e) { token = null; }

  function targetUrl() {
    if (token) {
      var u = '/zugang?t=' + encodeURIComponent(token) + '&to=' + (spaceId ? 'space' : 'feed');
      if (spaceId) u += '&s=' + spaceId;
      return u;
    }
    return spaceId ? '/dashboard?openSpace=' + spaceId : '/dashboard';
  }

  var shown = false;

  function showHint() {
    if (shown) return;
    shown = true;

    var box = document.createElement('div');
    box.className = 'gl-wr-spacehint';
    box.style.cssText = 'background:#ecfdf5;border:1px solid #a7f3d0;border-radius:12px;'
      + 'padding:12px 14px;margin:2px 0;animation:glFade .3s ease';

    var t = document.createElement('div');
    t.style.cssText = 'font-size:13px;line-height:1.5;color:#065f46;font-weight:700;margin-bottom:4px';
    t.textContent = 'Deine Frage geht hier verloren';
    box.appendChild(t);

    var p = document.createElement('div');
    p.style.cssText = 'font-size:12.5px;line-height:1.55;color:#047857;margin-bottom:10px';
    p.textContent = 'Im Live-Chat liest niemand mit. Stell sie im Space \u201E' + spaceName
      + '\u201C in der Community \u2014 dort bekommst du eine Antwort.';
    box.appendChild(p);

    var a = document.createElement('a');
    a.href = targetUrl();
    a.textContent = 'Im Space fragen \u2192';
    a.style.cssText = 'display:block;text-align:center;background:#10b981;color:#fff;'
      + 'padding:12px 16px;border-radius:999px;font-weight:800;font-size:14px;'
      + 'text-decoration:none;min-height:44px;line-height:20px';
    box.appendChild(a);

    msgs.appendChild(box);
    msgs.scrollTop = msgs.scrollHeight;
  }

  // Text VOR dem Leeren durch webinar-room.js abgreifen.
  var lastMs = 0;
  function maybeHint() {
    var txt = (input.value || '').trim();
    if (!txt) return;
    var now = Date.now();
    if (now - lastMs < 3000) return; // gleiche Sperre wie sendMsg()
    lastMs = now;
    setTimeout(showHint, 700); // erst die eigene Nachricht sehen lassen
  }

  var send = document.getElementById('glChatSend');
  if (send) send.addEventListener('click', maybeHint, true);
  input.addEventListener('keydown', function (e) {
    if (e.key === 'Enter') maybeHint();
  }, true);
})();
