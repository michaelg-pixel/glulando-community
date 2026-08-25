/**
 * member-ar-connect.js v1.1 (25.08.2026)
 * v1.1: Zeiger gilt jetzt auch fuer die Elementeschiene links, und das
 *       Bearbeitungsblatt sitzt am Rechner mittig statt am unteren Rand.
 *       Auf schmalen Geraeten bleibt es unten — dort ist die Bildmitte mit
 *       dem Daumen nicht erreichbar.
 *
 * Zwei Dinge, die auf der Kampagnen-Buehne gefehlt haben:
 *
 * 1) VERBINDEN PER ZIEHEN. Vom "+"-Knopf eines Elements laesst sich eine
 *    Linie auf ein anderes Element ziehen. Loslassen auf leerer Flaeche
 *    oeffnet die Elementauswahl und haengt das neue Element direkt an. Ein
 *    reiner Tipp auf "+" verhaelt sich unveraendert (Blatt oeffnet) — das
 *    bleibt der zuverlaessige Weg auf dem Telefon.
 *
 * 2) SICHTBARER ZEIGER. Helle System-Zeiger verschwinden auf der hellen
 *    Flaeche. Deshalb ein eigener Zeiger: dunkle Fuellung, weisser Rand —
 *    sichtbar auf hellem wie auf dunklem Untergrund.
 *
 * ADDITIV: haengt sich um GLArCanvas.render, aendert keine bestehende Datei.
 * Kein MutationObserver.
 */
(function () {
  'use strict';

  var W = 200, H = 74;
  var NS = 'http://www.w3.org/2000/svg';

  var ARROW = "url(\"data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' " +
    "width='24' height='24'><path d='M5 2 L5 20 L9.5 15.4 L12.6 22 L15.6 20.6 L12.5 14.4 " +
    "L19 14.4 Z' fill='%230f172a' stroke='%23ffffff' stroke-width='1.6' " +
    "stroke-linejoin='round'/></svg>\") 4 2, default";

  function styles() {
    if (document.getElementById('gl-arlk-styles')) return;
    var css =
      '.gl-arcv,.gl-arcv.pan,.gl-arcv-pane,.gl-arcv-n,.gl-arcv-p,' +
        '#gl-arp,#gl-arp *{cursor:' + ARROW + ' !important}' +
      '.gl-arcv-lnk{position:absolute;top:0;left:0;overflow:visible;pointer-events:none;' +
        'display:none}' +
      '.gl-arcv-n.gl-arcv-tgt{border-color:#0891B2 !important;' +
        'box-shadow:0 0 0 3px rgba(8,145,178,.32) !important}' +
      /* Am Rechner mittig — unten am Rand wirkt das Blatt wie eine
         Statusleiste und verdeckt den Kasten, den man gerade bearbeitet.
         Auf dem Telefon bleibt es unten (Daumenreichweite). */
      '@media(min-width:761px){' +
        '.gl-arne-bg{align-items:center}' +
        '.gl-arne{border-radius:16px;max-height:82vh}}';
    var s = document.createElement('style');
    s.id = 'gl-arlk-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  /** Ansatzpunkt der Linie — identisch zur Kantenberechnung im Canvas. */
  function startXY(n, port) {
    return {
      x: n.x + (port === 'yes' ? 39 : (port === 'no' ? W - 39 : W / 2)),
      y: n.y + H
    };
  }

  function attach(host, S) {
    styles();
    var area = host.querySelector('#gl-arcv');
    var pane = host.querySelector('#gl-arcv-pane');
    if (!area || !pane || area._glLink) return;
    area._glLink = true;

    // Eigene Ebene fuer die Zugvorschau. Ans Ende der Flaeche, damit sie
    // ueber den Kaesten liegt — und ohne Zeigerereignisse, sonst faengt sie
    // das Loslassen ab.
    var ov = document.createElementNS(NS, 'svg');
    ov.setAttribute('class', 'gl-arcv-lnk');
    ov.setAttribute('width', '4000');
    ov.setAttribute('height', '4000');
    var ln = document.createElementNS(NS, 'path');
    ln.setAttribute('fill', 'none');
    ln.setAttribute('stroke', '#0891B2');
    ln.setAttribute('stroke-width', '2.5');
    ln.setAttribute('stroke-dasharray', '6 5');
    ov.appendChild(ln);
    pane.appendChild(ov);

    var L = null, dragged = false, tgt = null;

    function toPane(cx, cy) {
      var r = area.getBoundingClientRect();
      return {
        x: (cx - r.left - S.view.x) / S.view.z,
        y: (cy - r.top - S.view.y) / S.view.z
      };
    }

    function paint(p) {
      if (!L) return;
      ln.setAttribute('d', 'M' + L.x1 + ' ' + L.y1 +
        ' C' + L.x1 + ' ' + (L.y1 + 60) + ' ' + p.x + ' ' + (p.y - 60) +
        ' ' + p.x + ' ' + p.y);
      ov.style.display = '';
    }

    function clearTgt() {
      if (tgt) { tgt.classList.remove('gl-arcv-tgt'); tgt = null; }
    }

    function reset() {
      L = null;
      dragged = false;
      ov.style.display = 'none';
      clearTgt();
    }

    area.addEventListener('pointerdown', function (e) {
      var p = e.target.closest ? e.target.closest('[data-port]') : null;
      if (!p) return;
      var from = p.getAttribute('data-from');
      var port = p.getAttribute('data-port');
      var n = S.node(from);
      if (!n) return;
      var s = startXY(n, port);
      L = { from: from, port: port, x1: s.x, y1: s.y, sx: e.clientX, sy: e.clientY };
      dragged = false;
      e.preventDefault();
      try { area.setPointerCapture(e.pointerId); } catch (x) { /* egal */ }
    });

    area.addEventListener('pointermove', function (e) {
      if (!L) return;
      // Unter 6 px ist es ein Tipp, kein Zug — sonst loest jeder Klick
      // versehentlich eine Verbindung aus.
      if (Math.abs(e.clientX - L.sx) > 6 || Math.abs(e.clientY - L.sy) > 6) dragged = true;
      if (!dragged) return;
      paint(toPane(e.clientX, e.clientY));
      var el = document.elementFromPoint(e.clientX, e.clientY);
      var box = (el && el.closest) ? el.closest('.gl-arcv-n') : null;
      if (box && box.getAttribute('data-k') === L.from) box = null;
      if (box !== tgt) { clearTgt(); if (box) { tgt = box; box.classList.add('gl-arcv-tgt'); } }
    });

    area.addEventListener('pointerup', function () {
      if (!L) return;
      var l = L, t = tgt, was = dragged;
      L = null;
      ov.style.display = 'none';
      clearTgt();
      dragged = false;
      if (!was) return;               // reiner Tipp: das "+"-Blatt uebernimmt

      area._glNoClick = true;         // den folgenden Klick verschlucken

      if (t) {
        var k = t.getAttribute('data-k');
        var n = S.node(k);
        if (!n || k === l.from) return;
        if (S.isStart(n.type)) {
          if (typeof Toast !== 'undefined') Toast.error('Ein Startelement hat keinen Eingang');
          return;
        }
        S.connect(l.from, l.port, k);
        S.draw();
        return;
      }
      // Auf leerer Flaeche losgelassen: Element waehlen und direkt anhaengen.
      if (window.GLArNodeEditor) window.GLArNodeEditor.palette(S, l.from, l.port);
    });

    area.addEventListener('pointercancel', reset);

    // Capture, damit der Klick-Handler des Canvas nach einem Zug nicht
    // zusaetzlich das Auswahlblatt oeffnet.
    area.addEventListener('click', function (e) {
      if (!area._glNoClick) return;
      area._glNoClick = false;
      e.stopImmediatePropagation();
      e.preventDefault();
    }, true);
  }

  function patch() {
    if (!window.GLArCanvas || window.GLArCanvas._linkPatched) return !!window.GLArCanvas;
    var orig = window.GLArCanvas.render;
    if (typeof orig !== 'function') return false;
    window.GLArCanvas.render = function (host, S) {
      orig(host, S);
      try { attach(host, S); } catch (e) { /* Buehne muss trotzdem stehen */ }
    };
    window.GLArCanvas._linkPatched = true;
    return true;
  }

  if (!patch()) {
    var t = setInterval(function () { if (patch()) clearInterval(t); }, 200);
    setTimeout(function () { clearInterval(t); }, 15000);
  }
})();
