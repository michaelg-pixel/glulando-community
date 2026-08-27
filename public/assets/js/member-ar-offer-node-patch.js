/**
 * member-ar-offer-node-patch.js v1.0 (27.08.2026)
 *
 * Bearbeitbarkeit fuer den Knoten "Angebotsmotor" (offer_engine).
 *
 * WARUM EIN PATCH UND KEINE AENDERUNG AM EDITOR: member-ar-node-editor.js
 * hat rund 450 Zeilen und traegt saemtliche Knotentypen. Ein Eingriff dort
 * haette die ganze Datei angefasst — fuer ein Blatt, das nur einen einzigen
 * Typ betrifft, ein unnoetiges Risiko. Der Patch legt sich um
 * GLArNodeEditor.open: passt der Typ, uebernimmt er, sonst reicht er
 * unveraendert durch.
 *
 * WARUM EIGENE STILKLASSEN: die Klassen des Editors entstehen erst, wenn
 * dort einmal ein Blatt geoeffnet wurde. Wird der Motor als erstes Element
 * angetippt, waeren sie noch nicht da und das Blatt saehe kaputt aus.
 *
 * NICHTS WIRD HIER GESPEICHERT — die Aenderung geht in den Zustand der
 * Buehne, gespeichert wird der Gesamtgraph mit einem Klick.
 *
 * Kein MutationObserver.
 */
(function () {
  'use strict';

  var DAYS = [['1', 'Mo'], ['2', 'Di'], ['3', 'Mi'], ['4', 'Do'],
              ['5', 'Fr'], ['6', 'Sa'], ['7', 'So']];

  function styles() {
    if (document.getElementById('gl-aroe-styles')) return;
    var css =
      '.gl-aroe-bg{position:fixed;inset:0;background:rgba(15,23,42,.45);z-index:10070;' +
        'display:flex;align-items:center;justify-content:center;padding:20px 16px}' +
      '.gl-aroe{background:#fff;width:100%;max-width:520px;border-radius:16px;' +
        'max-height:84vh;overflow-y:auto;box-shadow:0 18px 50px rgba(15,23,42,.28)}' +
      '.gl-aroe-h{display:flex;align-items:center;justify-content:space-between;gap:8px;' +
        'padding:15px 18px 9px;position:sticky;top:0;background:#fff;z-index:2}' +
      '.gl-aroe-h b{font-size:15px;color:#0f172a}' +
      '.gl-aroe-x{background:none;border:0;font-size:22px;line-height:1;cursor:pointer;' +
        'color:#94a3b8;padding:0 4px;font-family:inherit}' +
      '.gl-aroe-b{padding:0 18px 22px}' +
      '.gl-aroe-lbl{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.4px;' +
        'color:#94a3b8;margin:15px 0 7px}' +
      '.gl-aroe-days{display:flex;gap:6px;flex-wrap:wrap}' +
      '.gl-aroe-d{flex:1;min-width:42px;padding:10px 0;text-align:center;border-radius:9px;' +
        'border:1px solid #e2e8f0;background:#fff;cursor:pointer;font-size:12.5px;' +
        'font-weight:700;color:#94a3b8;font-family:inherit}' +
      '.gl-aroe-d.on{background:#0F766E;border-color:#0F766E;color:#fff}' +
      '.gl-aroe-sel{width:100%;box-sizing:border-box;padding:10px 12px;font-size:14px;' +
        'border:1px solid #e2e8f0;border-radius:9px;background:#fff;color:#1e293b;' +
        'font-family:inherit}' +
      '.gl-aroe-note{font-size:11.5px;color:#94a3b8;margin-top:9px;line-height:1.55}' +
      '.gl-aroe-row{display:flex;gap:8px;margin-top:16px}' +
      '.gl-aroe-row button{flex:1;padding:12px;border-radius:9px;font-size:13px;font-weight:700;' +
        'cursor:pointer;font-family:inherit;border:1px solid #e2e8f0;background:#fff;color:#64748b}' +
      '.gl-aroe-row button.pri{background:#0F766E;color:#fff;border-color:#0F766E}' +
      '@media(max-width:760px){.gl-aroe-bg{align-items:flex-end;padding:0}' +
        '.gl-aroe{border-radius:18px 18px 0 0;max-height:88vh}}' +
      'body.gl-ar-dark .gl-aroe,body.gl-ar-dark .gl-aroe-h{background:#111C33}' +
      'body.gl-ar-dark .gl-aroe-h b{color:#f1f5f9}' +
      'body.gl-ar-dark .gl-aroe-d,body.gl-ar-dark .gl-aroe-sel{background:#0B1220;' +
        'border-color:#1e2d4d;color:#e2e8f0}' +
      'body.gl-ar-dark .gl-aroe-d.on{background:#0F766E;border-color:#0F766E;color:#fff}' +
      'body.gl-ar-dark .gl-aroe-row button{background:#0B1220;border-color:#1e2d4d;color:#cbd5e1}' +
      'body.gl-ar-dark .gl-aroe-row button.pri{background:#0F766E;border-color:#0F766E;color:#fff}';
    var s = document.createElement('style');
    s.id = 'gl-aroe-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function open(S, key) {
    styles();
    var n = S.node(key);
    if (!n) return;
    var c = n.config || {};
    var on = {};
    (Array.isArray(c.days) ? c.days : [1, 2, 4, 5]).forEach(function (d) {
      on[parseInt(d, 10)] = 1;
    });
    var hour = (c.hour === 0 || c.hour) ? parseInt(c.hour, 10) : 9;

    var bg = document.createElement('div');
    bg.className = 'gl-aroe-bg';
    bg.innerHTML = '<div class="gl-aroe">' +
      '<div class="gl-aroe-h"><b>Angebotsmotor</b>' +
        '<button class="gl-aroe-x" type="button">\u00d7</button></div>' +
      '<div class="gl-aroe-b">' +
        '<div class="gl-aroe-lbl" style="margin-top:0">Versandtage</div>' +
        '<div class="gl-aroe-days" id="gl-aroe-days">' +
          DAYS.map(function (d) {
            return '<button type="button" class="gl-aroe-d' + (on[d[0]] ? ' on' : '') +
              '" data-day="' + d[0] + '">' + d[1] + '</button>';
          }).join('') +
        '</div>' +
        '<div class="gl-aroe-lbl">Uhrzeit</div>' +
        '<select class="gl-aroe-sel" id="gl-aroe-hour">' +
          [6, 7, 8, 9, 10, 11, 12, 14, 16, 18, 20].map(function (h) {
            return '<option value="' + h + '"' + (h === hour ? ' selected' : '') + '>' +
              h + ':00 Uhr</option>';
          }).join('') +
        '</select>' +
        '<div class="gl-aroe-note">An diesen Tagen geht je eine Mail raus. ' +
          'Welches Angebot, entscheidet die Kampagne f\u00fcr jeden Kontakt einzeln \u2014 ' +
          'nach Saison, nach dem, worauf er zuletzt geklickt hat, und danach, was er ' +
          'k\u00fcrzlich schon bekommen hat.<br><br>' +
          'Wer <strong>zw\u00f6lf Mails</strong> lang weder \u00f6ffnet noch klickt, ' +
          'bekommt automatisch nur noch eine pro Woche. Nach <strong>zwanzig</strong> ' +
          'endet der Versand an ihn. Das sch\u00fctzt die Zustellung f\u00fcr alle ' +
          '\u00fcbrigen \u2014 eine Liste mit vielen stummen Empf\u00e4ngern landet ' +
          'irgendwann geschlossen im Spam.</div>' +
        '<div class="gl-aroe-row">' +
          '<button type="button" data-x="1">Abbrechen</button>' +
          '<button type="button" class="pri" id="gl-aroe-ok">\u00dcbernehmen</button>' +
        '</div>' +
      '</div></div>';
    document.body.appendChild(bg);

    // Nachzuegler-Klick abfangen: das Blatt entsteht im pointerup, der
    // danach folgende click landet auf der frisch eingefuegten Flaeche und
    // wuerde sie sofort wieder schliessen. Gleiche Ursache wie im Editor.
    var born = Date.now();
    bg.addEventListener('click', function (e) {
      if (Date.now() - born < 350) {
        e.stopImmediatePropagation();
        e.preventDefault();
      }
    }, true);

    bg.addEventListener('click', function (e) {
      var el = e.target;
      if (el === bg || (el.classList && el.classList.contains('gl-aroe-x'))) {
        bg.remove();
        return;
      }
      var d = el.closest ? el.closest('[data-day]') : null;
      if (d) { d.classList.toggle('on'); return; }
      if (el.getAttribute && el.getAttribute('data-x')) { bg.remove(); return; }
      if (el.id === 'gl-aroe-ok') {
        var days = [];
        bg.querySelectorAll('.gl-aroe-d.on').forEach(function (b) {
          days.push(parseInt(b.getAttribute('data-day'), 10));
        });
        // Ohne einen einzigen Tag saende der Motor nie. Die Ruecksetzung
        // hier spart eine Fehlermeldung fuer etwas, das niemand will.
        if (!days.length) days = [1, 2, 4, 5];
        var h = parseInt(bg.querySelector('#gl-aroe-hour').value, 10);
        n.config = { days: days, hour: isNaN(h) ? 9 : Math.max(0, Math.min(23, h)) };
        S.markDirty();
        bg.remove();
        S.draw();
      }
    });
  }

  /**
   * Waechter: der Editor kann spaeter geladen werden als dieser Patch.
   * Sobald er da ist, wird open() einmal umhuellt — die Flagge verhindert
   * eine zweite Huelle bei einem erneuten Durchlauf.
   */
  var wrapped = false;
  setInterval(function () {
    if (wrapped || !window.GLArNodeEditor || !window.GLArNodeEditor.open) return;
    wrapped = true;
    var orig = window.GLArNodeEditor.open;
    window.GLArNodeEditor.open = function (S, key) {
      try {
        var n = S && S.node ? S.node(key) : null;
        if (n && n.type === 'offer_engine') { open(S, key); return; }
      } catch (e) { /* im Zweifel das Original */ }
      return orig.apply(this, arguments);
    };
  }, 700);
})();
