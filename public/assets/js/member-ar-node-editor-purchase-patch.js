/**
 * member-ar-node-editor-purchase-patch.js v1.0 (04.09.2026)
 *
 * Feld "Digistore24-Produkt" fuer die Bedingung "Gekauft".
 *
 * WARUM ALS PATCH UND NICHT IN member-ar-node-editor.js: die Datei ist
 * bereits gross, und diese Ergaenzung haengt an genau einer Stelle. Ein
 * eigener Aufsatz laesst sich zurueckziehen, ohne das Blatt anzufassen.
 *
 * WARUM DIE ID f-product_id HEISST: collect() im Node-Editor sammelt
 * `product_id` bereits generisch ein. Das Feld muss also nur da sein —
 * gespeichert wird es ohne weitere Aenderung. Beim Start-Element
 * "Kauf ueber Digistore24" traegt das Feld dieselbe Kennung, das stoert
 * nicht: es ist immer nur ein Blatt geoeffnet.
 *
 * LEER = JEDER KAUF. Das war die Bedeutung bis hierher und bleibt die
 * Vorgabe, damit bestehende Ablaeufe sich nicht stillschweigend aendern.
 *
 * Kein MutationObserver — der Node-Editor kann spaeter geladen sein als
 * dieser Aufsatz, deshalb ein kurzer Intervall mit Wachposten.
 */
(function () {
  'use strict';

  var esc = function (s) {
    if (window.GLAutoresponder && window.GLAutoresponder.esc) return window.GLAutoresponder.esc(s);
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  };

  function decorate(S, key) {
    var n = (S && typeof S.node === 'function') ? S.node(key) : null;
    if (!n || n.type !== 'condition') return;

    // Das zuletzt eingefuegte Blatt ist das eben geoeffnete.
    var all = document.querySelectorAll('.gl-arne-bg');
    var bg = all[all.length - 1];
    if (!bg || bg.querySelector('#gl-arpp-box')) return;

    var ch = bg.querySelector('#f-check');
    var anchor = bg.querySelector('#f-urlbox');
    if (!ch || !anchor) return;   // fremdes Blatt, nichts anfassen

    var box = document.createElement('div');
    box.id = 'gl-arpp-box';
    box.style.display = ch.value === 'purchased' ? '' : 'none';
    box.innerHTML =
      '<div class="gl-arne-lbl">Digistore24-Produkt (optional)</div>' +
      '<input class="gl-arne-in" id="f-product_id" maxlength="40" inputmode="numeric" ' +
        'placeholder="Produkt-ID" value="' + esc((n.config && n.config.product_id) || '') + '">' +
      '<div class="gl-arne-note">Leer = jeder Kauf z\u00e4hlt. Mit Produkt-ID z\u00e4hlt nur ' +
        'genau dieses Produkt \u2014 sonst gilt der K\u00e4ufer von Produkt A in der Strecke ' +
        'f\u00fcr Produkt B als Kunde und landet im Ja-Weg.</div>';
    anchor.insertAdjacentElement('afterend', box);

    // Zusaetzlich zum vorhandenen onchange des Node-Editors, nicht statt
    // dessen: ein Ueberschreiben wuerde Tag- und Link-Feld lahmlegen.
    ch.addEventListener('change', function () {
      box.style.display = ch.value === 'purchased' ? '' : 'none';
    });
  }

  function boot() {
    var NE = window.GLArNodeEditor;
    if (!NE || typeof NE.open !== 'function' || NE._glPurchaseBox) return false;
    NE._glPurchaseBox = true;
    var orig = NE.open;
    NE.open = function (S, key) {
      orig.call(NE, S, key);
      try { decorate(S, key); } catch (e) { /* Blatt bleibt nutzbar */ }
    };
    return true;
  }

  if (!boot()) {
    var tries = 0;
    var iv = setInterval(function () {
      if (boot() || ++tries > 60) clearInterval(iv);
    }, 250);
  }
})();
