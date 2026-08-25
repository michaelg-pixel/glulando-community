/**
 * member-hermes-bubble.js v1.0 (25.08.2026)
 *
 * Hermes — KI-Agent als Oberflaechen-Ebene. Der Autoresponder ist ein
 * Werkzeug DARIN, nicht umgekehrt.
 *
 * Ablauf:
 *   1. Erster Besuch: grosses, transparentes Overlay mit pulsierender
 *      Kugel. Klick -> Wegewahl (eigener Autoresponder / fremde Software /
 *      unentschlossen).
 *   2. Nach der Wahl: Kugel wandert nach unten rechts und bleibt dort.
 *   3. Ab dann nur noch Sprechblasen — und nur bei Zustandswechsel.
 *
 * WARUM NUR EINMAL: Ein Popup bei jedem Seitenaufruf wird weggeklickt,
 * danach ignoriert. Die Wahl wird gespeichert und ist ueber die Kugel
 * jederzeit aenderbar.
 *
 * KEIN MutationObserver (CPU-Freeze) — Sichtbarkeit per setInterval.
 * Zustand aktuell in localStorage; die Schnittstelle (get/setChoice) ist
 * bewusst schmal, damit sie spaeter gegen member_agent_state getauscht
 * werden kann, ohne die Aufrufer anzufassen.
 *
 * EU AI Act Art. 50: Kennzeichnung als KI im Overlay.
 */
(function () {
  'use strict';

  var LS = 'gl_hermes_v1';
  var C = { main: '#0891B2', lite: '#22D3EE', dark: '#0E7490' };
  var st = read();
  var _said = {};

  function read() {
    try { return JSON.parse(localStorage.getItem(LS) || '{}') || {}; }
    catch (e) { return {}; }
  }
  function save() {
    try { localStorage.setItem(LS, JSON.stringify(st)); } catch (e) { /* still */ }
  }
  function esc(s) {
    var d = document.createElement('div');
    d.textContent = String(s == null ? '' : s);
    return d.innerHTML;
  }
  function nav(p) {
    if (typeof Router !== 'undefined' && Router.navigate) Router.navigate(p);
    else location.href = p;
  }

  // ── Stile ────────────────────────────────────────────────────────
  function styles() {
    if (document.getElementById('gl-hz-css')) return;
    var css =
      '.gl-hz-ov{position:fixed;inset:0;z-index:11000;display:flex;flex-direction:column;' +
        'align-items:center;justify-content:center;padding:26px 20px;text-align:center;' +
        'background:rgba(6,22,30,.52);backdrop-filter:blur(12px);' +
        '-webkit-backdrop-filter:blur(12px);opacity:0;transition:opacity .4s}' +
      '.gl-hz-ov.in{opacity:1}' +
      '.gl-hz-orb{position:relative;border:0;background:none;padding:0;cursor:pointer;' +
        'flex-shrink:0;line-height:0}' +
      '.gl-hz-orb svg{display:block;width:100%;height:100%;overflow:visible}' +
      '.gl-hz-big{width:196px;height:196px}' +
      '.gl-hz-pulse{animation:glhzP 3.4s ease-in-out infinite;transform-origin:50% 50%}' +
      '@keyframes glhzP{0%,100%{transform:scale(1);opacity:.8}50%{transform:scale(1.07);opacity:1}}' +
      '.gl-hz-r1{animation:glhzR 20s linear infinite;transform-origin:50% 50%}' +
      '.gl-hz-r2{animation:glhzR 12s linear infinite reverse;transform-origin:50% 50%}' +
      '@keyframes glhzR{to{transform:rotate(360deg)}}' +
      '.gl-hz-ov h2{color:#fff;font-size:19px;font-weight:700;margin:20px 0 6px}' +
      '.gl-hz-ov p{color:rgba(255,255,255,.78);font-size:13.5px;line-height:1.6;' +
        'margin:0 0 4px;max-width:340px}' +
      '.gl-hz-ai{color:rgba(255,255,255,.45);font-size:11px;margin-top:10px}' +
      '.gl-hz-ch{width:100%;max-width:360px;margin-top:18px;display:none}' +
      '.gl-hz-ch.in{display:block}' +
      '.gl-hz-b{display:flex;align-items:flex-start;gap:11px;width:100%;text-align:left;' +
        'background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.16);' +
        'border-radius:13px;padding:13px 14px;margin-bottom:9px;cursor:pointer;' +
        'font-family:inherit;color:#fff}' +
      '.gl-hz-b:active{background:rgba(255,255,255,.2)}' +
      '.gl-hz-b i{font-style:normal;font-size:19px;line-height:1.2;flex-shrink:0}' +
      '.gl-hz-b b{display:block;font-size:13.5px;font-weight:650}' +
      '.gl-hz-b small{display:block;font-size:11.5px;opacity:.72;margin-top:3px;line-height:1.5}' +
      '.gl-hz-skip{background:none;border:0;color:rgba(255,255,255,.5);font-size:12px;' +
        'font-family:inherit;cursor:pointer;padding:10px;margin-top:2px}' +
      /* Gedockt */
      '.gl-hz-dock{position:fixed;right:16px;z-index:10800;width:58px;height:58px;' +
        'bottom:calc(18px + env(safe-area-inset-bottom,0px));' +
        'filter:drop-shadow(0 6px 16px rgba(8,145,178,.4))}' +
      '.gl-hz-dot{position:absolute;top:2px;right:2px;width:11px;height:11px;border-radius:50%;' +
        'background:#f43f5e;border:2px solid #fff;display:none}' +
      '.gl-hz-dot.in{display:block}' +
      '.gl-hz-say{position:fixed;right:16px;z-index:10801;max-width:290px;' +
        'bottom:calc(84px + env(safe-area-inset-bottom,0px));background:#fff;' +
        'border:1px solid #e2e8f0;border-radius:14px;padding:13px 14px;' +
        'box-shadow:0 10px 30px rgba(15,23,42,.16);opacity:0;transform:translateY(8px);' +
        'transition:opacity .28s,transform .28s}' +
      '.gl-hz-say.in{opacity:1;transform:none}' +
      '.gl-hz-say p{margin:0;font-size:13px;line-height:1.6;color:#1e293b}' +
      '.gl-hz-say .gl-hz-src{display:block;font-size:10.5px;color:#94a3b8;margin-bottom:5px;' +
        'font-weight:650;letter-spacing:.3px}' +
      '.gl-hz-act{background:' + C.main + ';color:#fff;border:0;border-radius:9px;' +
        'font-family:inherit;font-size:12.5px;font-weight:650;padding:9px 13px;' +
        'margin-top:10px;cursor:pointer;width:100%}' +
      '.gl-hz-x{position:absolute;top:6px;right:8px;background:none;border:0;color:#94a3b8;' +
        'font-size:17px;line-height:1;cursor:pointer;padding:4px}' +
      '@media(max-width:480px){.gl-hz-big{width:160px;height:160px}' +
        '.gl-hz-say{left:16px;max-width:none}}';
    var s = document.createElement('style');
    s.id = 'gl-hz-css';
    s.textContent = css;
    document.head.appendChild(s);
  }

  // ── Kugel ────────────────────────────────────────────────────────
  function orb(uid) {
    var g = 'glHzG' + (uid || 'a');
    return '<svg viewBox="0 0 100 100" aria-hidden="true">' +
      '<defs><radialGradient id="' + g + '" cx="38%" cy="32%">' +
        '<stop offset="0%" stop-color="' + C.lite + '" stop-opacity=".95"/>' +
        '<stop offset="60%" stop-color="' + C.main + '" stop-opacity=".7"/>' +
        '<stop offset="100%" stop-color="' + C.dark + '" stop-opacity=".25"/>' +
      '</radialGradient></defs>' +
      '<g class="gl-hz-pulse">' +
        '<circle cx="50" cy="50" r="34" fill="url(#' + g + ')"/>' +
        '<circle cx="50" cy="50" r="34" fill="none" stroke="' + C.lite +
          '" stroke-opacity=".55" stroke-width="1"/>' +
      '</g>' +
      '<g class="gl-hz-r1" fill="none" stroke="' + C.lite + '" stroke-opacity=".6">' +
        '<circle cx="50" cy="50" r="43" stroke-width="1" stroke-dasharray="16 9"/>' +
        '<circle cx="93" cy="50" r="2.6" fill="' + C.lite + '" stroke="none"/>' +
      '</g>' +
      '<g class="gl-hz-r2" fill="none" stroke="#fff" stroke-opacity=".38">' +
        '<circle cx="50" cy="50" r="25" stroke-width=".8" stroke-dasharray="5 7"/>' +
        '<circle cx="25" cy="50" r="1.9" fill="#fff" stroke="none"/>' +
      '</g>' +
      '<g stroke="#fff" stroke-opacity=".3" stroke-width=".7">' +
        '<path d="M23 42h54M20 50h60M23 58h54" fill="none"/>' +
      '</g></svg>';
  }

  // ── Overlay mit Wegewahl ─────────────────────────────────────────
  var WAYS = [
    ['ar', '\u2709\uFE0F', 'E-Mails hier sammeln',
      'Kontakte, Tags und Sequenzen im eigenen Autoresponder. Bis 500 Kontakte kostenlos.'],
    ['ext', '\uD83D\uDD0C', 'Ich nutze schon eine Software',
      'Kein Wechsel n\u00f6tig. Ich begleite dich trotzdem und halte mich beim Versand raus.'],
    ['ask', '\uD83E\uDDED', 'Ich wei\u00df noch nicht',
      'Dann kl\u00e4ren wir zuerst, ob du \u00fcberhaupt eine Liste brauchst.']
  ];

  function open() {
    styles();
    if (document.getElementById('gl-hz-ov')) return;

    var ov = document.createElement('div');
    ov.className = 'gl-hz-ov';
    ov.id = 'gl-hz-ov';
    ov.innerHTML =
      '<button class="gl-hz-orb gl-hz-big" id="gl-hz-tap" type="button" ' +
        'aria-label="Hermes \u00f6ffnen">' + orb('ov') + '</button>' +
      '<h2>Hermes</h2>' +
      '<p id="gl-hz-lead">Ich begleite dich hier Schritt f\u00fcr Schritt. ' +
        'Tippe auf die Kugel, dann kl\u00e4ren wir, wie du weitermachst.</p>' +
      '<div class="gl-hz-ch" id="gl-hz-ch">' +
        WAYS.map(function (w) {
          return '<button class="gl-hz-b" type="button" data-w="' + w[0] + '">' +
            '<i>' + w[1] + '</i><span><b>' + esc(w[2]) + '</b>' +
            '<small>' + esc(w[3]) + '</small></span></button>';
        }).join('') +
      '</div>' +
      '<div class="gl-hz-ai">Hermes ist ein KI-Assistent.</div>' +
      '<button class="gl-hz-skip" type="button" data-w="skip">' +
        'Sp\u00e4ter entscheiden</button>';

    document.body.appendChild(ov);
    requestAnimationFrame(function () { ov.classList.add('in'); });

    var tap = ov.querySelector('#gl-hz-tap');
    tap.addEventListener('click', function () {
      var ch = ov.querySelector('#gl-hz-ch');
      if (ch.classList.contains('in')) return;
      ch.classList.add('in');
      var lead = ov.querySelector('#gl-hz-lead');
      if (lead) lead.textContent = 'Wie sammelst du deine Kontakte?';
    });

    ov.addEventListener('click', function (e) {
      var b = e.target.closest ? e.target.closest('[data-w]') : null;
      if (!b) return;
      var w = b.getAttribute('data-w');
      if (w === 'skip') { st.deferred = 1; } else { st.choice = w; st.deferred = 0; }
      save();
      close();
      dock();
      if (typeof window.GLHermesOnChoice === 'function') window.GLHermesOnChoice(w);
    });
  }

  function close() {
    var ov = document.getElementById('gl-hz-ov');
    if (!ov) return;
    ov.removeAttribute('id');   // sonst findet open() waehrend der Ausblende
    ov.classList.remove('in');  // den alten Knoten und bricht ab
    setTimeout(function () { if (ov.parentNode) ov.remove(); }, 400);
  }

  // ── Gedockte Kugel ───────────────────────────────────────────────
  function dock() {
    styles();
    if (document.getElementById('gl-hz-dock')) return;
    var b = document.createElement('button');
    b.className = 'gl-hz-orb gl-hz-dock';
    b.id = 'gl-hz-dock';
    b.type = 'button';
    b.setAttribute('aria-label', 'Hermes');
    b.innerHTML = orb('dk') + '<span class="gl-hz-dot" id="gl-hz-dot"></span>';
    b.addEventListener('click', function () {
      var s = document.getElementById('gl-hz-say');
      if (s) { hide(); return; }
      open();
    });
    document.body.appendChild(b);
  }

  function undock() {
    var b = document.getElementById('gl-hz-dock');
    if (b) b.remove();
    hide();
  }

  // ── Sprechblase ──────────────────────────────────────────────────
  function hide() {
    var s = document.getElementById('gl-hz-say');
    if (!s) return;
    s.removeAttribute('id');    // doppelte IDs waehrend der Ausblende vermeiden
    s.classList.remove('in');
    setTimeout(function () { if (s.parentNode) s.remove(); }, 300);
    var d = document.getElementById('gl-hz-dot');
    if (d) d.classList.remove('in');
  }

  /**
   * Genau eine Nachricht je Schluessel und Sitzung. Wer denselben Hinweis
   * zweimal bekommt, klickt den Agenten weg.
   */
  function say(key, text, act) {
    if (!key || _said[key]) return;
    if (!document.getElementById('gl-hz-dock')) return;
    _said[key] = 1;
    hide();

    var el = document.createElement('div');
    el.className = 'gl-hz-say';
    el.id = 'gl-hz-say';
    el.innerHTML = '<button class="gl-hz-x" type="button" id="gl-hz-close">\u00d7</button>' +
      '<span class="gl-hz-src">HERMES</span><p>' + esc(text) + '</p>' +
      (act && act.label ? '<button class="gl-hz-act" type="button" id="gl-hz-do">' +
        esc(act.label) + '</button>' : '');
    document.body.appendChild(el);
    requestAnimationFrame(function () { el.classList.add('in'); });

    var d = document.getElementById('gl-hz-dot');
    if (d) d.classList.add('in');

    var x = el.querySelector('#gl-hz-close');
    if (x) x.addEventListener('click', hide);
    var go = el.querySelector('#gl-hz-do');
    if (go && act) go.addEventListener('click', function () {
      hide();
      if (act.go) nav(act.go);
      else if (typeof act.fn === 'function') act.fn();
    });
  }

  window.GLHermes = {
    open: open,
    dock: dock,
    undock: undock,
    say: say,
    hide: hide,
    choice: function () { return st.choice || null; },
    deferred: function () { return !!st.deferred; },
    setChoice: function (c) { st.choice = c; save(); },
    orb: orb
  };
})();
