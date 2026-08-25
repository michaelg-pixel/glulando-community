/**
 * member-ar-ui-patch.js v1.0 (25.08.2026)
 *
 * ADDITIVE Korrekturen an der Autoresponder-Buehne. Aendert keine
 * bestehende Datei, sondern legt sich darueber.
 *
 * 1) BLATT MITTIG: Am Schreibtisch klebte das Blatt am unteren Rand und
 *    verdeckte die Fussleiste. Dort ist kein Daumen, der es erreichen
 *    muesste — auf dem Telefon schon, deshalb bleibt es unter 761px ein
 *    Bottom-Sheet.
 * 2) AKTIVE KACHEL DUNKEL: Ein cyanfarbener Rand ist zu leise. Angetippt
 *    wird die Kachel schwarz, damit klar ist, was gleich abgelegt wird.
 * 3) KEIN AUTO-EDITOR NACH ABLAGE: Erst ablegen, dann verbinden, dann
 *    antippen zum Bearbeiten. Das sofort aufspringende Blatt hat den
 *    Blick von der Buehne genommen, bevor das Element ueberhaupt hing.
 *
 * Kein MutationObserver.
 */
(function () {
  'use strict';

  /* ── 1 + 2: Aussehen ─────────────────────────────────────────── */
  function styles() {
    if (document.getElementById('gl-arui-styles')) return;
    // body-Praefix, damit die Regeln unabhaengig von der Ladereihenfolge
    // gewinnen — die Kernblaetter setzen ihr CSS erst beim ersten Oeffnen.
    var css =
      'body .gl-arne-bg{align-items:center;padding:18px}' +
      'body .gl-arne{border-radius:16px;max-height:84vh;' +
        'box-shadow:0 18px 48px rgba(15,23,42,.22)}' +
      '@media(max-width:760px){' +
        'body .gl-arne-bg{align-items:flex-end;padding:0}' +
        'body .gl-arne{border-radius:18px 18px 0 0;max-height:88vh}}' +
      'body .gl-arp-t.on{background:#0f172a;border-color:#0f172a;color:#fff;' +
        'box-shadow:0 0 0 3px rgba(15,23,42,.18)}' +
      'body .gl-arp-t.on i,body .gl-arp-t.on span{color:#fff}' +
      'body.gl-ar-dark .gl-arp-t.on{background:#f8fafc;border-color:#f8fafc;color:#0B1220;' +
        'box-shadow:0 0 0 3px rgba(248,250,252,.22)}' +
      'body.gl-ar-dark .gl-arp-t.on i,body.gl-ar-dark .gl-arp-t.on span{color:#0B1220}';
    var s = document.createElement('style');
    s.id = 'gl-arui-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  /* ── 3: Reihenfolge Ablegen → Verbinden → Bearbeiten ─────────── */
  var _fresh = false;   // gerade abgelegtes Element: Editor unterdruecken

  function hint(m) {
    if (typeof Toast === 'undefined') return;
    var f = Toast.info || Toast.success;
    if (typeof f === 'function') { try { f.call(Toast, m); } catch (e) {} }
  }

  function patch() {
    var P = window.GLArPalette, E = window.GLArNodeEditor;
    if (!P || !E || typeof P.drop !== 'function' || typeof E.open !== 'function') return false;
    if (E._uiPatched) return true;

    var origDrop = P.drop;
    P.drop = function (S, type, x, y) {
      var n = origDrop.apply(this, arguments);
      if (n) {
        _fresh = true;
        // Nur die unmittelbar folgende Editor-Anfrage aus place() faellt
        // darunter. Ein Timeout raeumt die Marke auf, falls sie ausbleibt
        // (z. B. beim End-Element).
        setTimeout(function () { _fresh = false; }, 0);
      }
      return n;
    };

    var origOpen = E.open;
    E.open = function (S, key) {
      if (!_fresh) return origOpen.apply(this, arguments);
      _fresh = false;
      try {
        S.sel = key;
        S.draw();
      } catch (e) { /* Buehne muss stehen bleiben */ }
      hint('Abgelegt \u2014 erst verbinden, dann antippen zum Bearbeiten');
      return null;
    };

    E._uiPatched = true;
    return true;
  }

  styles();

  if (!patch()) {
    var t = setInterval(function () { if (patch()) clearInterval(t); }, 200);
    setTimeout(function () { clearInterval(t); }, 15000);
  }
})();
