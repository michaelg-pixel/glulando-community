/**
 * wsf-room-yt-sound.js v1.0 (28.08.2026)
 *
 * FIX: YouTube-Video im Webinarraum laeuft ohne Ton.
 *
 * URSACHE: webinar-room.js startet den YouTube-Player mit playVideo() und
 * ruft nie unMute() auf. Reicht die Autoplay-Berechtigung des Browsers nicht
 * (Chrome/Safari Media-Engagement, iOS immer), startet der YouTube-Player
 * nicht etwa gar nicht — er schaltet sich selbst stumm und spielt weiter.
 * Ergebnis: Bild laeuft, Ton fehlt. Bunny/MP4 sind nicht betroffen, dort
 * steht muted=false bzw. das <video>-Element im Klick-Kontext.
 *
 * LOESUNG (rein additiv, laeuft NACH webinar-room.js):
 *  1. Beim Klick auf "Jetzt beitreten" werden unMute + setVolume(100) per
 *     postMessage an den YT-Iframe geschickt — wiederholt ueber 8 s, weil
 *     der Iframe zum Klickzeitpunkt evtl. noch nicht bereit ist.
 *  2. 4 s nach dem Start erscheint ein kleiner "Ton einschalten"-Button als
 *     Fallback, falls der Player trotzdem stumm bleibt. Er verschwindet
 *     nach Klick bzw. nach 20 s von selbst.
 *
 * Bricht still ab, wenn im Raum kein YouTube-Video haengt.
 */
(function () {
  'use strict';

  var wrap = document.getElementById('glVideoWrap');
  var join = document.getElementById('glJoin');
  if (!wrap || !join) return;

  function ytFrame() {
    var f = wrap.querySelector('iframe');
    return (f && /youtube(-nocookie)?\.com/.test(f.src || '')) ? f : null;
  }

  function cmd(fn, args) {
    var f = ytFrame();
    if (!f || !f.contentWindow) return false;
    try {
      f.contentWindow.postMessage(
        JSON.stringify({ event: 'command', func: fn, args: args || [] }), '*'
      );
      return true;
    } catch (e) { return false; }
  }

  function unmute() { cmd('unMute'); cmd('setVolume', [100]); }

  // ── Ton-Fallback-Button (ueber dem Klick-Guard, z-index 8) ──────
  var btn = null;
  function dropBtn() { if (btn) { try { btn.remove(); } catch (e) {} btn = null; } }
  function showBtn() {
    if (btn || !ytFrame()) return;
    btn = document.createElement('button');
    btn.type = 'button';
    btn.textContent = '🔊 Ton einschalten';
    btn.style.cssText = 'position:absolute;left:50%;bottom:16px;transform:translateX(-50%);'
      + 'z-index:8;background:rgba(17,24,39,.9);color:#fff;border:0;border-radius:999px;'
      + 'padding:11px 20px;font-size:14px;font-weight:700;line-height:1;cursor:pointer;'
      + 'box-shadow:0 6px 18px -6px rgba(0,0,0,.6)';
    btn.addEventListener('click', function (ev) {
      ev.stopPropagation();
      unmute();
      setTimeout(unmute, 400);
      dropBtn();
    });
    wrap.appendChild(btn);
    setTimeout(dropBtn, 20000);
  }

  // ── Start: Klick auf das Join-Overlay ──────────────────────────
  join.addEventListener('click', function () {
    var n = 0;
    var iv = setInterval(function () {
      unmute();
      if (++n >= 16) clearInterval(iv); // 16 x 500 ms = 8 s
    }, 500);
    setTimeout(showBtn, 4000);
  });
})();
