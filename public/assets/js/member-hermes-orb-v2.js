/**
 * member-hermes-orb-v2.js v1.2 (25.08.2026)
 * Zeichnung ausgelagert nach member-hermes-orb-art.js.
 * v1.2: Zustandsfarben (normal / Warnung / erledigt) ueber CSS-Variablen,
 *       staerkere Animation (Druckwellen, schnellere Ringe) und ein
 *       Antipp-Hinweis an der angedockten Kugel.
 *
 *       WARUM VARIABLEN STATT NEUZEICHNEN: ein Farbwechsel darf den
 *       laufenden Zustand nicht wegwerfen. Mit Variablen aendert sich nur
 *       die Darstellung, das SVG bleibt stehen — kein Flackern, keine
 *       neu startenden Animationen.
 * v1.1: Violett-Palette (Halo, Glaskoerper, Ringe) und groessere Kugel auf
 *       Desktop. Groesse ueber min(px, vh) — auf flachen Notebooks schrumpft
 *       sie automatisch, statt die Wegewahl aus dem Bild zu schieben.
 *
 * Optik-Aufwertung fuer Hermes: aus der abstrakten Kugel wird ein
 * transparenter Glaskoerper mit Halo, in dem ein Roboter schwebt.
 * Zusaetzlich wird die Sprechblase zur Chat-Karte mit Kopfzeile.
 *
 * ADDITIV: member-hermes-bubble.js wird NICHT veraendert. Diese Datei
 * tauscht nur den <svg>-Knoten innerhalb bestehender .gl-hz-orb-Elemente
 * und legt sich um GLHermes.say. Faellt sie aus, bleibt die alte,
 * funktionierende Kugel stehen.
 *
 * Kein MutationObserver (CPU-Freeze) — Austausch per setInterval mit
 * Markierung am Element, damit nicht in jedem Durchlauf neu gezeichnet
 * wird.
 *
 * Alles ist Vektor. Kein generiertes Bild, keine externe Datei, kein
 * zusaetzlicher Request — der Roboter skaliert von 58px (angedockt) bis
 * 268px (Overlay) ohne Qualitaetsverlust.
 */
(function () {
  'use strict';

  // ── Zusatzstile ──────────────────────────────────────────────────
  function styles() {
    if (document.getElementById('gl-hz2-css')) return;
    var css =
      /* Schwebender Roboter — bewusst langsam, sonst wirkt er unruhig */
      '.gl-hz-bot{animation:glhzF 5.4s ease-in-out infinite;' +
        'transform-box:view-box;transform-origin:50% 50%}' +
      '@keyframes glhzF{0%,100%{transform:translateY(0)}50%{transform:translateY(-2.4px)}}' +
      '.gl-hz-eye{animation:glhzB 6s infinite;transform-box:fill-box;' +
        'transform-origin:center}' +
      '@keyframes glhzB{0%,90%,100%{transform:scaleY(1)}94%{transform:scaleY(.12)}}' +
      /* Chat-Kopfzeile in der Sprechblase */
      '.gl-hz-hd{display:flex;align-items:center;gap:9px;padding:0 0 9px;' +
        'margin:0 0 10px;border-bottom:1px solid #eef2f7}' +
      '.gl-hz-hd-o{width:24px;height:24px;flex-shrink:0;line-height:0}' +
      '.gl-hz-hd-o svg{width:100%;height:100%;display:block}' +
      '.gl-hz-hd b{font-size:12.5px;font-weight:700;color:#0f172a;line-height:1.2}' +
      '.gl-hz-hd small{display:block;font-size:10px;color:#94a3b8;margin-top:1px}' +
      '.gl-hz-say .gl-hz-src{display:none}' +
      '.gl-hz-say{padding-top:12px}' +
      /* Groesse. Doppelklasse schlaegt die Basiswerte aus
         member-hermes-bubble.js unabhaengig von der Ladereihenfolge. */
      '.gl-hz-orb.gl-hz-big{width:min(268px,34vh);height:min(268px,34vh)}' +
      '.gl-hz-orb.gl-hz-dock{width:66px;height:66px;' +
        'filter:drop-shadow(0 8px 20px rgba(139,92,246,.45))}' +
      'body .gl-hz-say{bottom:calc(94px + env(safe-area-inset-bottom,0px))}' +
      /* Zustandsfarben */
      '.gl-hz-orb{--hz-halo:#A855F7;--hz-glow:#8B5CF6;--hz-edge:#C4B5FD;' +
        '--hz-deep:#6D28D9;--hz-tint:#F5F3FF;--hz-body:#DDD6FE;--hz-face:#241B4D;' +
        '--hz-acc:#22D3EE;--hz-eye:#7DF9FF}' +
      'body.gl-hz-m-alert .gl-hz-orb{--hz-halo:#F87171;--hz-glow:#EF4444;' +
        '--hz-edge:#FCA5A5;--hz-deep:#B91C1C;--hz-tint:#FFF1F2;--hz-body:#FECDD3;' +
        '--hz-face:#4C0519;--hz-acc:#FB7185;--hz-eye:#FFE4E6}' +
      'body.gl-hz-m-ok .gl-hz-orb{--hz-halo:#34D399;--hz-glow:#10B981;' +
        '--hz-edge:#6EE7B7;--hz-deep:#047857;--hz-tint:#ECFDF5;--hz-body:#A7F3D0;' +
        '--hz-face:#052E1B;--hz-acc:#2DD4BF;--hz-eye:#CCFBF1}' +
      'body.gl-hz-m-alert .gl-hz-orb.gl-hz-dock{' +
        'filter:drop-shadow(0 8px 22px rgba(239,68,68,.55))}' +
      'body.gl-hz-m-ok .gl-hz-orb.gl-hz-dock{' +
        'filter:drop-shadow(0 8px 20px rgba(16,185,129,.45))}' +
      /* Staerkere Bewegung: Ringe schneller als im Grundzustand */
      '.gl-hz-orb .gl-hz-r1{animation-duration:11s}' +
      '.gl-hz-orb .gl-hz-r2{animation-duration:7s}' +
      'body.gl-hz-m-alert .gl-hz-orb .gl-hz-r1{animation-duration:5s}' +
      'body.gl-hz-m-alert .gl-hz-orb .gl-hz-r2{animation-duration:3.2s}' +
      /* Druckwellen nach aussen */
      '.gl-hz-wave{animation:glhzW 3s ease-out infinite;transform-box:view-box;' +
        'transform-origin:50% 50%;opacity:0}' +
      '.gl-hz-wave.w2{animation-delay:1.5s}' +
      '@keyframes glhzW{0%{transform:scale(.82);opacity:.55}' +
        '70%{opacity:.12}100%{transform:scale(1.3);opacity:0}}' +
      'body.gl-hz-m-alert .gl-hz-wave{animation-duration:1.5s}' +
      /* Antipp-Hinweis an der angedockten Kugel */
      '.gl-hz-tip{position:fixed;z-index:10802;right:92px;font-family:inherit;' +
        'bottom:calc(32px + env(safe-area-inset-bottom,0px));background:#0f172a;' +
        'color:#fff;border:0;border-radius:99px;font-size:12px;font-weight:650;' +
        'padding:9px 14px;cursor:pointer;white-space:nowrap;' +
        'box-shadow:0 6px 18px rgba(15,23,42,.28);opacity:0;' +
        'transform:translateX(8px);transition:opacity .3s,transform .3s}' +
      '.gl-hz-tip.in{opacity:1;transform:none;animation:glhzN 1.8s ease-in-out infinite}' +
      '@keyframes glhzN{0%,100%{transform:translateX(0)}50%{transform:translateX(5px)}}' +
      '.gl-hz-tip::after{content:"";position:absolute;right:-5px;top:50%;' +
        'margin-top:-5px;border:5px solid transparent;border-left-color:#0f172a}' +
      'body.gl-hz-m-alert .gl-hz-tip{background:#b91c1c}' +
      'body.gl-hz-m-alert .gl-hz-tip::after{border-left-color:#b91c1c}' +
      /* Antipp-Hinweis im Overlay */
      '.gl-hz-tap{position:absolute;left:50%;bottom:-6px;transform:translateX(-50%);' +
        'background:rgba(255,255,255,.16);color:#fff;font-size:11.5px;font-weight:650;' +
        'padding:5px 12px;border-radius:99px;white-space:nowrap;pointer-events:none;' +
        'animation:glhzT 2s ease-in-out infinite}' +
      '@keyframes glhzT{0%,100%{transform:translateX(-50%) translateY(0);opacity:.75}' +
        '50%{transform:translateX(-50%) translateY(-4px);opacity:1}}' +
      '@media(max-width:480px){' +
        '.gl-hz-orb.gl-hz-big{width:min(184px,30vh);height:min(184px,30vh)}' +
        '.gl-hz-orb.gl-hz-dock{width:58px;height:58px}' +
        '.gl-hz-tip{right:84px;bottom:calc(28px + env(safe-area-inset-bottom,0px))}' +
        'body .gl-hz-say{bottom:calc(86px + env(safe-area-inset-bottom,0px))}}';
    var s = document.createElement('style');
    s.id = 'gl-hz2-css';
    s.textContent = css;
    document.head.appendChild(s);
  }

  // Zeichnung liegt in member-hermes-orb-art.js.
  function svg(uid, bot) {
    var a = window.GLHermesArt;
    return a && a.svg ? a.svg(uid, bot) : '';
  }

  // ── Austausch in bestehenden Kugeln ──────────────────────────────
  var _n = 0;
  function swap() {
    var list = document.querySelectorAll('.gl-hz-orb:not([data-hz2])');
    for (var i = 0; i < list.length; i++) {
      var el = list[i];
      var old = el.querySelector('svg');
      if (!old) continue;
      var markup = svg('o' + (++_n), true);
      if (!markup) continue;   // Kunst-Datei fehlt: alte Kugel stehen lassen
      el.setAttribute('data-hz2', '1');
      old.outerHTML = markup;
      // Im Overlay steht die Kugel allein da — ohne Hinweis ist nicht
      // erkennbar, dass sie angetippt werden will.
      if (el.classList.contains('gl-hz-big') && !el.querySelector('.gl-hz-tap')) {
        var t = document.createElement('span');
        t.className = 'gl-hz-tap';
        t.textContent = 'Antippen';
        el.appendChild(t);
      }
    }
    tipCheck();
  }

  // ── Zustand ──────────────────────────────────────────────────────
  /**
   * @param m 'alert' (etwas laeuft schief) | 'ok' (erledigt) | sonst normal.
   * Nur die Farbe wechselt, der laufende Zustand bleibt unangetastet.
   */
  function setMood(m) {
    var c = document.body.classList;
    c.remove('gl-hz-m-alert');
    c.remove('gl-hz-m-ok');
    if (m === 'alert') c.add('gl-hz-m-alert');
    else if (m === 'ok') c.add('gl-hz-m-ok');
  }

  // ── Antipp-Hinweis ───────────────────────────────────────────────
  var _tipDone = false, _tipT = null;

  function hideTip() {
    var t = document.getElementById('gl-hz-tip');
    if (!t) return;
    t.removeAttribute('id');
    t.classList.remove('in');
    setTimeout(function () { if (t.parentNode) t.remove(); }, 300);
  }

  function showTip() {
    _tipT = null;
    var d = document.getElementById('gl-hz-dock');
    // Nicht anzeigen, wenn Hermes ohnehin gerade spricht — zwei Hinweise
    // nebeneinander heben sich gegenseitig auf.
    if (!d || document.getElementById('gl-hz-say') ||
        document.getElementById('gl-hz-tip')) return;
    _tipDone = true;

    var t = document.createElement('button');
    t.className = 'gl-hz-tip';
    t.id = 'gl-hz-tip';
    t.type = 'button';
    t.textContent = 'Tippe mich an';
    t.addEventListener('click', function () { hideTip(); d.click(); });
    document.body.appendChild(t);
    requestAnimationFrame(function () { t.classList.add('in'); });
    setTimeout(hideTip, 9000);
  }

  function tipCheck() {
    var d = document.getElementById('gl-hz-dock');
    if (!d) { _tipDone = false; hideTip(); return; }
    if (_tipDone || _tipT || document.getElementById('gl-hz-say')) return;
    _tipT = setTimeout(showTip, 2200);
  }

  // ── Sprechblase als Chat-Karte ───────────────────────────────────
  function header() {
    return '<div class="gl-hz-hd">' +
      '<span class="gl-hz-hd-o">' + svg('hd' + (++_n), false) + '</span>' +
      '<span><b>Hermes</b><small>KI-Assistent</small></span></div>';
  }

  function wrapSay() {
    var g = window.GLHermes;
    if (!g || g._hz2) return false;
    var orig = g.say;
    if (typeof orig !== 'function') return false;
    g._hz2 = true;
    g.say = function (key, text, act) {
      orig.call(g, key, text, act);
      hideTip();
      var el = document.getElementById('gl-hz-say');
      // Kopfzeile nur, wenn die Blase wirklich gerendert wurde — say()
      // bricht bei Wiederholungen still ab.
      if (el && !el.querySelector('.gl-hz-hd')) {
        var x = el.querySelector('.gl-hz-x');
        var h = document.createElement('div');
        h.innerHTML = header();
        var node = h.firstChild;
        if (x && x.nextSibling) el.insertBefore(node, x.nextSibling);
        else el.insertBefore(node, el.firstChild);
      }
    };
    return true;
  }

  // Nach aussen gegeben, damit andere Module dieselbe Kugel nutzen
  // koennen (z. B. spaeter im Dashboard-Widget).
  window.GLHermesOrb = { svg: svg, setMood: setMood, hideTip: hideTip };

  // ── Start ────────────────────────────────────────────────────────
  styles();
  var tries = 0;
  var iv = setInterval(function () {
    if (wrapSay() || ++tries > 40) clearInterval(iv);
  }, 300);
  setInterval(swap, 500);
})();
