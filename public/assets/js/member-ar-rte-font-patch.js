/**
 * member-ar-rte-font-patch.js v1.0 (28.08.2026)
 *
 * Schriftart-Auswahl fuer den Mail-Editor des Autoresponders.
 *
 * GANZE MAIL STATT MARKIERUNG: Mailprogramme kennen keine Stylesheets,
 * jede Auszeichnung muss inline am Element haengen. Wuerde die Schrift nur
 * auf die Markierung gelegt, bekaeme die Mail bei jedem Wechsel neue
 * <font>-Fragmente und saehe in Outlook zerrissen aus. Der Patch legt
 * deshalb EINEN Rahmen um den gesamten Rumpf:
 *   <div data-glfont="verdana" style="font-family:Verdana,Geneva,sans-serif">
 * Beim Wechsel wird dieser Rahmen ausgetauscht, nie verschachtelt.
 *
 * GESPEICHERT WIRD AUTOMATISCH: der Rahmen steht im Rumpf-HTML, also in
 * body_html. Ein 'input'-Ereignis auf der Schreibflaeche stoesst den
 * Abgleich von member-ar-rte.js an — der schreibt den Rumpf zurueck ins
 * versteckte Textfeld, wo Entwurfsspeicher und "Uebernehmen" ihn holen.
 *
 * NUR WEBSICHERE SCHRIFTEN: alles andere muesste der Empfaenger
 * installiert haben. Jede Angabe hat eine Ersatzkette.
 *
 * ADDITIV — member-ar-rte.js bleibt unveraendert. Faellt dieses Blatt
 * aus, fehlt nur die Auswahl. Kein MutationObserver (CPU-Freeze), sondern
 * setInterval mit Waechter-Flagge am Editor selbst.
 */
(function () {
  'use strict';

  var FONTS = [
    { k: '',          n: 'Standard',        s: '' },
    { k: 'arial',     n: 'Arial',           s: 'Arial,Helvetica,sans-serif' },
    { k: 'verdana',   n: 'Verdana',         s: 'Verdana,Geneva,sans-serif' },
    { k: 'tahoma',    n: 'Tahoma',          s: 'Tahoma,Verdana,sans-serif' },
    { k: 'trebuchet', n: 'Trebuchet MS',    s: '"Trebuchet MS",Tahoma,sans-serif' },
    { k: 'georgia',   n: 'Georgia',         s: 'Georgia,"Times New Roman",serif' },
    { k: 'times',     n: 'Times New Roman', s: '"Times New Roman",Times,serif' },
    { k: 'courier',   n: 'Courier New',     s: '"Courier New",Courier,monospace' }
  ];

  function stack(k) {
    for (var i = 0; i < FONTS.length; i++) if (FONTS[i].k === k) return FONTS[i].s;
    return '';
  }

  function styles() {
    if (document.getElementById('gl-arfont-styles')) return;
    var css =
      '.gl-arfont{flex-shrink:0;height:38px;max-width:132px;padding:0 8px;' +
        'border:1px solid #e2e8f0;border-radius:8px;background:#fff;color:#1e293b;' +
        'font-size:13px;font-family:inherit;cursor:pointer;line-height:1}' +
      'body.gl-ar-dark .gl-arfont{background:#0B1220;border-color:#1e2d4d;color:#cbd5e1}';
    var s = document.createElement('style');
    s.id = 'gl-arfont-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  /** Vorhandenen Schrift-Rahmen finden (nur direkte Kinder). */
  function box(area) {
    for (var i = 0; i < area.children.length; i++) {
      if (area.children[i].hasAttribute('data-glfont')) return area.children[i];
    }
    return null;
  }

  /** Alle Schrift-Rahmen aufloesen, Inhalt bleibt an Ort und Stelle. */
  function unwrap(area) {
    var b = box(area);
    var guard = 0;
    while (b && guard++ < 20) {
      while (b.firstChild) area.insertBefore(b.firstChild, b);
      b.parentNode.removeChild(b);
      b = box(area);
    }
  }

  function apply(area, k) {
    unwrap(area);
    var st = stack(k);
    if (st) {
      var d = document.createElement('div');
      d.setAttribute('data-glfont', k);
      d.style.fontFamily = st;
      while (area.firstChild) d.appendChild(area.firstChild);
      if (!d.firstChild) d.appendChild(document.createElement('br'));
      area.appendChild(d);
    }
    // Abgleich von member-ar-rte.js anstossen -> landet im Textfeld.
    try { area.dispatchEvent(new Event('input', { bubbles: true })); } catch (e) {}
  }

  function current(area) {
    var b = box(area);
    return b ? (b.getAttribute('data-glfont') || '') : '';
  }

  function attach(wrap) {
    if (wrap.getAttribute('data-glfont-ui') === '1') return;
    var tb = wrap.querySelector('.gl-arrte-tb');
    var area = wrap.querySelector('.gl-arrte-a');
    if (!tb || !area) return;
    wrap.setAttribute('data-glfont-ui', '1');
    styles();

    var sel = document.createElement('select');
    sel.className = 'gl-arfont';
    sel.title = 'Schriftart der Mail';
    sel.setAttribute('aria-label', 'Schriftart der Mail');
    sel.innerHTML = FONTS.map(function (f) {
      return '<option value="' + f.k + '">' + f.n + '</option>';
    }).join('');

    // ANS ENDE: member-ar-rte.js spricht die Fett-/Kursiv-Anzeige ueber
    // tb.children[0] und [1] an. Ein Element davor wuerde die Anzeige
    // auf die Auswahlliste legen.
    tb.appendChild(sel);

    sel.value = current(area);

    // Die Blaetter horchen auf Klicks im ganzen Fenster.
    sel.addEventListener('click', function (e) { e.stopPropagation(); });
    sel.addEventListener('change', function (e) {
      e.stopPropagation();
      apply(area, sel.value);
    });

    // Vorlagenwechsel und "Neu schreiben" ersetzen den Inhalt der Flaeche.
    // Ohne Abgleich zeigte die Liste danach die alte Schrift.
    var t = setInterval(function () {
      if (!document.body.contains(area)) { clearInterval(t); return; }
      if (document.activeElement === sel) return;
      var c = current(area);
      if (sel.value !== c) sel.value = c;
    }, 900);
  }

  setInterval(function () {
    var list = document.querySelectorAll('.gl-arrte');
    for (var i = 0; i < list.length; i++) attach(list[i]);
  }, 800);
})();
