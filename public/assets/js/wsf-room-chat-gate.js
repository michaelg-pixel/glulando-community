/**
 * wsf-room-chat-gate.js v1.3 (28.08.2026)
 *
 * PROBLEM: Wer den Webinarraum lange vor seinem Termin oeffnet (z. B. 17 Std),
 * bekam sofort die Warteraum-Fake-Chats zu sehen ("gleich geht's los!").
 * webinar-room.js verteilt alle Nachrichten mit negativem show_at_second bei
 * grossem Vorlauf auf die ersten 180 Sekunden nach Seitenaufruf — inhaltlich
 * unsinnig und unglaubwuerdig.
 *
 * LOESUNG (additiv, webinar-room.js bleibt unangetastet):
 *  1) Solange mehr als GATE Sekunden bis zum Start fehlen: Chat-Bereich zeigt
 *     ein Hinweis-Panel statt gestreuter Nachrichten.
 *  2) Ein MutationObserver entfernt waehrend der Wartephase alle fremden
 *     Nachrichten (= die von webinar-room.js gestreuten) — eigene Nachrichten
 *     (.me) bleiben unberuehrt.
 *  3) Ab GATE uebernimmt dieses Skript die Warteraum-Chats selbst und taktet
 *     sie korrekt relativ zum echten Start (show_at_second).
 *  4) Startet der Player, raeumt sich das Skript vollstaendig ab.
 *
 * v1.3 28.08.2026: FIX doppelte Chat-Nachrichten kurz vor dem Start.
 *      Ursache: Wer den Raum INNERHALB der GATE-Spanne oeffnet, geht sofort in
 *      den Zustand 'open' — purge() lief bis dahin nur beim Wechsel nach
 *      'gated'. webinar-room.js haengt seine faelligen Warteraum-Chats
 *      (delay < 0) aber synchron in #glMsgs, bevor der Countdown sichtbar ist
 *      und damit bevor der MutationObserver ueberhaupt startet. Diese
 *      Nachrichten blieben stehen und wurden von openChat() ein zweites Mal
 *      ausgespielt. Jetzt raeumt openChat() fremde Nachrichten zuerst ab und
 *      wiederholt das kurz danach einmal (Race mit dem YouTube-Fallback von
 *      webinar-room.js, der initStart erst nach 4 s ausloest).
 * v1.2 28.08.2026: Das Panel sperrt die EINGABE nicht mehr. Geschrieben werden
 *      darf jederzeit — die Nachricht ist ohnehin nur fuer den Absender
 *      sichtbar, es gibt also nichts zu schuetzen. Ein ausgegrautes Feld im
 *      Warteraum sah dagegen nach Defekt aus. Das Panel erklaert weiterhin,
 *      warum im Chat noch nichts los ist. Nur Texte und der Wegfall von
 *      disabled — die Taktung der Warteraum-Chats ist unveraendert.
 * v1.1 28.08.2026: Panel-Texte an die neue Freischaltung angepasst.
 *
 * Zeitquelle ist der bestehende Countdown (#glCdClock) — damit gilt automatisch
 * dieselbe Start-Logik wie in webinar-room.js (regStart / JIT / Slots).
 */
(function () {
  'use strict';

  var root = document.getElementById('glRoom');
  var msgs = document.getElementById('glMsgs');
  var cd = document.getElementById('glCountdown');
  var clock = document.getElementById('glCdClock');
  if (!root || !msgs || !cd || !clock) return;

  var D = {};
  try { D = JSON.parse(root.getAttribute('data-room') || '{}'); } catch (e) { return; }
  if (D.mode !== 'live') return;

  var GATE = 900; // Sekunden vor Start, ab denen die Warteraum-Chats laufen
  var pre = (D.fakeChats || [])
    .filter(function (c) { return c.at < 0; })
    .sort(function (a, b) { return a.at - b.at; });

  var input = document.getElementById('glChatInput');
  var sendBtn = document.getElementById('glChatSend');

  var obs = null, panel = null, panelInfo = null;
  var timers = [], state = 'idle', opened = false, waited = 0, iv = null;

  // ── Fremde Nachrichten waehrend der Wartephase unterdruecken ──────
  function startObserver() {
    if (obs || typeof MutationObserver !== 'function') return;
    obs = new MutationObserver(function (muts) {
      muts.forEach(function (m) {
        [].forEach.call(m.addedNodes, function (n) {
          if (!n || n.nodeType !== 1) return;
          if (!n.classList || !n.classList.contains('gl-wr-msg')) return;
          if (n.classList.contains('me')) return;
          if (n.getAttribute('data-gate') === '1') return;
          if (n.parentNode) n.parentNode.removeChild(n);
        });
      });
    });
    obs.observe(msgs, { childList: true });
  }
  function stopObserver() { if (obs) { obs.disconnect(); obs = null; } }

  function purge() {
    [].forEach.call(msgs.querySelectorAll('.gl-wr-msg'), function (n) {
      if (n.classList.contains('me')) return;
      if (n.getAttribute('data-gate') === '1') return;
      if (n.parentNode) n.parentNode.removeChild(n);
    });
  }

  function addMsg(name, text) {
    var d = document.createElement('div');
    d.className = 'gl-wr-msg';
    d.setAttribute('data-gate', '1');
    var n = document.createElement('span'); n.className = 'nm'; n.textContent = name || 'Teilnehmer';
    var t = document.createElement('span'); t.className = 'tx'; t.textContent = text || '';
    d.appendChild(n); d.appendChild(t);
    msgs.appendChild(d);
    msgs.scrollTop = msgs.scrollHeight;
  }

  // ── Hinweis-Panel statt gestreuter Warteraum-Chats ───────────────
  function showPanel() {
    if (panel) return;
    panel = document.createElement('div');
    panel.setAttribute('data-gate', 'panel');
    panel.style.cssText = 'background:#fff;border:1px solid #e5e7eb;border-radius:14px;'
      + 'padding:18px 16px;text-align:center;animation:glFade .3s ease';

    var ic = document.createElement('div');
    ic.style.cssText = 'font-size:26px;line-height:1;margin-bottom:8px';
    ic.textContent = '\uD83D\uDCAC';
    panel.appendChild(ic);

    var h = document.createElement('div');
    h.style.cssText = 'font-size:14px;font-weight:800;color:#111827;margin-bottom:6px';
    h.textContent = 'Hier wird es kurz vor dem Start lebendig';
    panel.appendChild(h);

    panelInfo = document.createElement('div');
    panelInfo.style.cssText = 'font-size:13px;line-height:1.55;color:#6b7280';
    panel.appendChild(panelInfo);

    var sub = document.createElement('div');
    sub.style.cssText = 'font-size:12.5px;line-height:1.55;color:#047857;background:#ecfdf5;'
      + 'border:1px solid #a7f3d0;border-radius:10px;padding:10px 12px;margin-top:12px';
    sub.textContent = 'Dein Platz ist reserviert. Du bekommst rechtzeitig eine Erinnerung \u2014 '
      + 'du musst hier nicht warten.';
    panel.appendChild(sub);

    msgs.appendChild(panel);
  }

  function hidePanel() {
    if (panel && panel.parentNode) panel.parentNode.removeChild(panel);
    panel = null; panelInfo = null;
    if (input) { input.disabled = false; input.placeholder = 'Schreibe eine Nachricht \u2026'; }
    if (sendBtn) sendBtn.disabled = false;
  }

  function human(sec) {
    var h = Math.floor(sec / 3600), m = Math.floor((sec % 3600) / 60);
    if (h > 0) return h + ' Std ' + m + ' Min';
    return Math.max(1, m) + ' Min';
  }

  function updatePanel(sec) {
    if (!panelInfo) return;
    panelInfo.textContent = 'Start in ' + human(sec)
      + '. Schreiben kannst du hier schon jetzt.';
  }

  // ── Warteraum-Chats korrekt getaktet ausspielen ───────────────────
  function openChat(secsLeft) {
    if (opened) return;
    opened = true;
    hidePanel();
    // v1.3: Zuerst alles abraeumen, was webinar-room.js bereits eingehaengt
    // hat — sonst stehen dieselben Nachrichten doppelt im Chat.
    startObserver();
    purge();
    timers.push(setTimeout(purge, 1500));
    if (!pre.length) return;
    var startMs = Date.now() + secsLeft * 1000;
    var n = pre.length;
    pre.forEach(function (c, i) {
      var delay = startMs + c.at * 1000 - Date.now();
      if (delay < 0) delay = Math.round((i + 1) / (n + 1) * 45000);
      timers.push(setTimeout(function () { addMsg(c.name, c.message); }, delay));
    });
  }

  function teardown() {
    state = 'off';
    stopObserver();
    timers.forEach(function (t) { clearTimeout(t); });
    timers = [];
    hidePanel();
    if (iv) { clearInterval(iv); iv = null; }
  }

  function parseClock() {
    var m = String(clock.textContent || '').trim().match(/^(\d+):(\d{2}):(\d{2})$/);
    if (!m) return null;
    return (+m[1]) * 3600 + (+m[2]) * 60 + (+m[3]);
  }

  function tick() {
    if (state === 'off') return;
    var visible = cd.style.display === 'flex';
    if (!visible) {
      waited += 500;
      // Wartephase vorbei (Player laeuft) oder Raum startet ohne Countdown.
      if (state !== 'idle' || waited > 8000) teardown();
      return;
    }
    startObserver();
    var s = parseClock();
    if (s === null) return;
    if (s > GATE) {
      if (state !== 'gated') { state = 'gated'; purge(); showPanel(); }
      updatePanel(s);
    } else {
      state = 'open';
      openChat(s);
    }
  }

  iv = setInterval(tick, 500);
  tick();
})();
