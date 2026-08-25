/**
 * member-hermes-orb-v2.js v1.0 (25.08.2026)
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
 * 196px (Overlay) ohne Qualitaetsverlust.
 */
(function () {
  'use strict';

  var VIOLET = '#7C3AED';
  var CYAN = '#22D3EE';
  var LIGHT = '#7DF9FF';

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
      '.gl-hz-say{padding-top:12px}';
    var s = document.createElement('style');
    s.id = 'gl-hz2-css';
    s.textContent = css;
    document.head.appendChild(s);
  }

  // ── Kugel ────────────────────────────────────────────────────────
  /**
   * @param uid eindeutiges Kuerzel — Verlaufs-IDs muessen je Instanz
   *            verschieden sein, sonst greifen zwei gleichzeitig
   *            sichtbare Kugeln auf denselben Verlauf zu.
   * @param bot false = nur Glaskoerper (Miniatur in der Kopfzeile)
   */
  function svg(uid, bot) {
    var u = String(uid || 'a');
    var g = function (n) { return 'gl' + u + n; };
    var s =
      '<svg viewBox="0 0 100 100" aria-hidden="true">' +
      '<defs>' +
        '<radialGradient id="' + g('h') + '" cx="50%" cy="50%">' +
          '<stop offset="52%" stop-color="' + VIOLET + '" stop-opacity=".30"/>' +
          '<stop offset="78%" stop-color="' + CYAN + '" stop-opacity=".14"/>' +
          '<stop offset="100%" stop-color="' + CYAN + '" stop-opacity="0"/>' +
        '</radialGradient>' +
        '<radialGradient id="' + g('s') + '" cx="34%" cy="27%">' +
          '<stop offset="0%" stop-color="#E0FBFF" stop-opacity=".55"/>' +
          '<stop offset="46%" stop-color="' + CYAN + '" stop-opacity=".20"/>' +
          '<stop offset="100%" stop-color="#0E7490" stop-opacity=".32"/>' +
        '</radialGradient>' +
        '<linearGradient id="' + g('b') + '" x1="0" y1="0" x2="0" y2="1">' +
          '<stop offset="0%" stop-color="#ffffff" stop-opacity=".96"/>' +
          '<stop offset="100%" stop-color="#BAE6FD" stop-opacity=".92"/>' +
        '</linearGradient>' +
      '</defs>' +
      /* Halo */
      '<circle cx="50" cy="50" r="49" fill="url(#' + g('h') + ')"/>' +
      /* Glaskoerper */
      '<circle cx="50" cy="50" r="38" fill="url(#' + g('s') + ')"/>' +
      '<circle cx="50" cy="50" r="38" fill="none" stroke="#67E8F9" ' +
        'stroke-opacity=".5" stroke-width=".9"/>' +
      '<ellipse cx="37" cy="32" rx="13" ry="7.5" fill="#fff" fill-opacity=".2" ' +
        'transform="rotate(-28 37 32)"/>' +
      /* Umlaufende Ringe — Klassen stammen aus member-hermes-bubble.js */
      '<g class="gl-hz-r1" fill="none" stroke="' + CYAN + '" stroke-opacity=".55">' +
        '<circle cx="50" cy="50" r="45" stroke-width=".9" stroke-dasharray="14 10"/>' +
        '<circle cx="95" cy="50" r="2.2" fill="' + CYAN + '" stroke="none"/>' +
      '</g>' +
      '<g class="gl-hz-r2" fill="none" stroke="#A78BFA" stroke-opacity=".38">' +
        '<circle cx="50" cy="50" r="43" stroke-width=".7" stroke-dasharray="4 8"/>' +
      '</g>';

    if (bot !== false) {
      s +=
        '<g class="gl-hz-bot">' +
          /* Antenne */
          '<path d="M50 30v-6" stroke="#67E8F9" stroke-width="1.6" ' +
            'stroke-linecap="round" fill="none"/>' +
          '<circle cx="50" cy="22" r="5" fill="' + CYAN + '" fill-opacity=".22"/>' +
          '<circle cx="50" cy="22" r="2.5" fill="' + CYAN + '"/>' +
          /* Seitenmodule */
          '<rect x="26" y="43" width="5" height="10" rx="2.5" ' +
            'fill="url(#' + g('b') + ')"/>' +
          '<rect x="69" y="43" width="5" height="10" rx="2.5" ' +
            'fill="url(#' + g('b') + ')"/>' +
          /* Kopf */
          '<rect x="32" y="30" width="36" height="30" rx="11" ' +
            'fill="url(#' + g('b') + ')"/>' +
          '<rect x="32" y="30" width="36" height="30" rx="11" fill="none" ' +
            'stroke="#0891B2" stroke-opacity=".32" stroke-width=".8"/>' +
          /* Gesichtsfeld */
          '<rect x="36" y="35" width="28" height="19" rx="8" fill="#0B2733"/>' +
          '<circle cx="45" cy="43" r="5" fill="' + CYAN + '" fill-opacity=".22"/>' +
          '<circle cx="55" cy="43" r="5" fill="' + CYAN + '" fill-opacity=".22"/>' +
          '<ellipse class="gl-hz-eye" cx="45" cy="43" rx="2.5" ry="2.9" ' +
            'fill="' + LIGHT + '"/>' +
          '<ellipse class="gl-hz-eye" cx="55" cy="43" rx="2.5" ry="2.9" ' +
            'fill="' + LIGHT + '"/>' +
          '<path d="M45.5 48.6q4.5 2.8 9 0" fill="none" stroke="' + LIGHT +
            '" stroke-opacity=".75" stroke-width="1.2" stroke-linecap="round"/>' +
          /* Rumpf */
          '<path d="M38 62h24a8 8 0 0 1 8 8v4H30v-4a8 8 0 0 1 8-8z" ' +
            'fill="url(#' + g('b') + ')"/>' +
          '<circle cx="50" cy="68" r="4" fill="#0B2733"/>' +
          '<circle cx="50" cy="68" r="1.9" fill="' + CYAN + '"/>' +
        '</g>';
    }
    return s + '</svg>';
  }

  // ── Austausch in bestehenden Kugeln ──────────────────────────────
  var _n = 0;
  function swap() {
    var list = document.querySelectorAll('.gl-hz-orb:not([data-hz2])');
    for (var i = 0; i < list.length; i++) {
      var el = list[i];
      var old = el.querySelector('svg');
      if (!old) continue;
      el.setAttribute('data-hz2', '1');
      old.outerHTML = svg('o' + (++_n), true);
    }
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
  window.GLHermesOrb = { svg: svg };

  // ── Start ────────────────────────────────────────────────────────
  styles();
  var tries = 0;
  var iv = setInterval(function () {
    if (wrapSay() || ++tries > 40) clearInterval(iv);
  }, 300);
  setInterval(swap, 500);
})();
