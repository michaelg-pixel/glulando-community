/**
 * member-ar-palette-mobile-patch.js v1.0 (25.08.2026)
 *
 * ADDITIV. Aendert keine bestehende Datei.
 *
 * PROBLEM: Auf dem Telefon lag die Elementeschiene als eine einzige,
 * waagerecht scrollende Zeile unter der Buehne. Bei 15 Aufgabenelementen
 * standen Push, Zugang, Webhook, A/B-Split, Warten-bis, Kampagne
 * starten/stoppen und Benachrichtigung ausserhalb des Bildes — ohne
 * jeden Hinweis, dass dort noch etwas kommt. Es sah aus, als fehlten
 * die neuen Elemente.
 *
 * LOESUNG (nur unter 761px):
 *   • Kategorie-Chips statt zwei gestapelter Streifen
 *   • Kacheln als zweispaltiges Raster mit Umbruch — alles sichtbar
 *   • Schiene zuklappbar, damit die Buehne die volle Hoehe bekommt
 *
 * Der Desktop bleibt unveraendert.
 *
 * WARUM NUR CSS + EINE LEISTE, KEIN EIGENES RENDERN: die Kacheln und
 * alle Zieh-/Tipp-Handler stammen aus member-ar-palette.js und haengen
 * delegiert am Host. Wuerde diese Datei die Kacheln selbst erzeugen,
 * muesste sie die gesamte Ablagelogik nachbauen — und bei jeder
 * Aenderung dort nachziehen.
 *
 * Kein MutationObserver.
 */
(function () {
  'use strict';

  var _grp = 'ac';    // sichtbare Kategorie: 'ev' oder 'ac'
  var _open = true;   // Schiene aufgeklappt

  function styles() {
    if (document.getElementById('gl-arpm-styles')) return;
    var css =
      '.gl-arpm-bar{display:none}' +
      '@media(max-width:760px){' +
        '#gl-arp{max-height:46vh;padding:0;overflow-y:auto;overscroll-behavior:contain}' +
        '#gl-arp.zu{max-height:46px;overflow:hidden}' +
        '.gl-arpm-bar{position:sticky;top:0;z-index:3;display:flex;align-items:center;' +
          'gap:6px;padding:7px 8px;background:#fff;border-bottom:1px solid #e2e8f0}' +
        '.gl-arpm-c{flex:1;min-width:0;padding:7px 8px;border:1px solid #e2e8f0;' +
          'border-radius:99px;background:#fff;color:#334155;font-family:inherit;' +
          'font-size:12px;font-weight:700;cursor:pointer;line-height:1;' +
          'overflow:hidden;text-overflow:ellipsis;white-space:nowrap}' +
        '.gl-arpm-c.on{background:#0f172a;border-color:#0f172a;color:#fff}' +
        '.gl-arpm-t{flex-shrink:0;width:38px;padding:7px 0;border:1px solid #e2e8f0;' +
          'border-radius:9px;background:#fff;color:#334155;font-family:inherit;' +
          'font-size:13px;cursor:pointer;line-height:1}' +
        '#gl-arp .gl-arp-h{display:none}' +
        '#gl-arp .gl-arp-g{margin:0;padding:0 8px 8px}' +
        '#gl-arp[data-mg="ev"] .gl-arp-g[data-g="ac"]{display:none}' +
        '#gl-arp[data-mg="ac"] .gl-arp-g[data-g="ev"]{display:none}' +
        '#gl-arp.zu .gl-arp-g,#gl-arp.zu .gl-arp-note{display:none}' +
        '#gl-arp .gl-arp-l{display:grid;grid-template-columns:1fr 1fr;gap:7px;' +
          'overflow:visible;padding:8px 0 0;flex-direction:row}' +
        '#gl-arp .gl-arp-t{min-width:0;min-height:46px;white-space:normal;' +
          'align-items:flex-start;line-height:1.2}' +
        '#gl-arp .gl-arp-t span{min-width:0;overflow-wrap:anywhere}' +
        'body.gl-ar-dark .gl-arpm-bar{background:#111C33;border-color:#1e2d4d}' +
        'body.gl-ar-dark .gl-arpm-c,body.gl-ar-dark .gl-arpm-t{background:#0B1220;' +
          'border-color:#1e2d4d;color:#e2e8f0}' +
        'body.gl-ar-dark .gl-arpm-c.on{background:#f8fafc;border-color:#f8fafc;color:#0B1220}' +
      '}';
    var s = document.createElement('style');
    s.id = 'gl-arpm-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function apply(host) {
    if (!host) return;
    host.setAttribute('data-mg', _grp);
    host.classList.toggle('zu', !_open);
    var t = host.querySelector('.gl-arpm-t');
    if (t) t.textContent = _open ? '\u25be' : '\u25b4';
    var cs = host.querySelectorAll('.gl-arpm-c');
    for (var i = 0; i < cs.length; i++) {
      cs[i].classList.toggle('on', cs[i].getAttribute('data-mgrp') === _grp);
    }
  }

  function bar(host) {
    var b = document.createElement('div');
    b.className = 'gl-arpm-bar';
    b.innerHTML =
      '<button class="gl-arpm-c" type="button" data-mgrp="ev">Ereignis</button>' +
      '<button class="gl-arpm-c" type="button" data-mgrp="ac">Aufgabe</button>' +
      '<button class="gl-arpm-t" type="button" data-mtog="1">\u25be</button>';

    // Eigener Listener auf der Leiste, nicht auf dem Host: der Kern-Handler
    // dort sucht [data-fold] und [data-type] — beides fehlt hier, er wuerde
    // also ohnehin nichts tun. stopPropagation haelt ihn trotzdem raus,
    // damit ein Chip-Tipp keine vorgemerkte Kachel loescht.
    b.addEventListener('click', function (e) {
      var el = e.target.closest ? e.target.closest('[data-mgrp],[data-mtog]') : null;
      if (!el) return;
      e.stopPropagation();
      if (el.hasAttribute('data-mtog')) {
        _open = !_open;
      } else {
        var g = el.getAttribute('data-mgrp');
        // Chip-Tipp bei zugeklappter Schiene klappt sie mit auf, sonst
        // waere der Tipp folgenlos.
        if (g === _grp && _open) { _open = false; }
        else { _grp = g; _open = true; }
      }
      apply(host);
    });

    // Ziehen darf hier nicht starten: die Leiste traegt keine Elemente.
    b.addEventListener('pointerdown', function (e) { e.stopPropagation(); });
    return b;
  }

  function decorate(host) {
    if (!host) return;
    styles();
    if (!host.querySelector('.gl-arpm-bar')) host.insertBefore(bar(host), host.firstChild);
    apply(host);
  }

  function patch() {
    var P = window.GLArPalette;
    if (!P || typeof P.render !== 'function') return false;
    if (P._mobPatched) return true;
    var orig = P.render;
    // Laeuft NACH member-ar-ext.js: die Datei steht spaeter in scripts.json,
    // wickelt also die bereits erweiterte Fassung ein.
    P.render = function (host, S) {
      orig(host, S);
      // Der Kern setzt host.innerHTML neu — die Leiste muss danach zurueck.
      try { decorate(host); } catch (e) { /* Schiene muss nutzbar bleiben */ }
    };
    P._mobPatched = true;
    // Ist die Buehne schon offen, gleich nachziehen.
    decorate(document.getElementById('gl-arp'));
    return true;
  }

  if (!patch()) {
    var t = setInterval(function () { if (patch()) clearInterval(t); }, 200);
    setTimeout(function () { clearInterval(t); }, 15000);
  }
})();
