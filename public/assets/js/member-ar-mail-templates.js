/**
 * member-ar-mail-templates.js v1.0 (27.08.2026)
 *
 * Vorlagenleiste ueber jedem Mail-Textfeld des Autoresponders. Der Kunde
 * waehlt entweder eine fertige HTML-Vorlage oder schreibt weiter frei —
 * "Ohne Vorlage" ist bewusst die erste Wahl und der Vorgabezustand.
 *
 * WARUM WAECHTER STATT EINGRIFF: dieselbe Leiste soll in allen drei
 * Mail-Blaettern erscheinen (Buehnen-Element, Sequenz-Knoten, Sequenz-
 * Schritt). Drei gewachsene Dateien anzufassen waere dreimal dasselbe
 * Risiko. Faellt dieses Blatt aus, bleiben alle Editoren unveraendert
 * benutzbar.
 *
 * BESTEHENDER TEXT GEHT NIE VERLOREN: die Vorlage UMSCHLIESST, was schon
 * im Feld steht. Ist das Feld bereits eingekleidet, wird der Rumpf
 * zwischen den Markierungen herausgeloest und neu eingekleidet. Nur bei
 * fremdem HTML ohne Markierung fragt ein Dialog nach.
 *
 * KEIN FUSSBEREICH IN DEN VORLAGEN: Abmeldelink und Impressum haengt
 * ArMailSender::withFooter() selbst an jede Mail. Doppelt waere ein
 * doppelter Abmeldelink — die teuerste Art Fehler in einer Werbemail.
 *
 * Kein MutationObserver — Intervall mit Wachflagge am Feld selbst.
 */
(function () {
  'use strict';

  var FIELDS = ['f-body', 'sq-body_html', 'sqp-body_html'];

  // Markierung, an der sich der Rumpf spaeter wiederfinden laesst.
  var A = '<!--glbody-->';
  var Z = '<!--/glbody-->';

  var F = 'font-family:-apple-system,BlinkMacSystemFont,Segoe UI,Roboto,sans-serif';

  function wrap(inner) { return A + inner + Z; }

  var TPL = [
    {
      key: 'none',
      name: 'Ohne Vorlage',
      hint: 'Reiner Text. Wirkt pers\u00f6nlich und wird am besten zugestellt.',
      build: function (b) { return b; }
    },
    {
      key: 'letter',
      name: 'Brief',
      hint: 'Schlichter wei\u00dfer Bogen. Passt f\u00fcr pers\u00f6nliche Nachrichten.',
      build: function (b) {
        return '<div style="' + F + ';max-width:560px;margin:0 auto;padding:24px 22px;' +
          'background:#ffffff;color:#1e293b;font-size:15px;line-height:1.7">' +
          wrap(b) + '</div>';
      }
    },
    {
      key: 'card',
      name: 'Karte',
      hint: 'Heller Rahmen auf grauem Grund. Ruhig und aufger\u00e4umt.',
      build: function (b) {
        return '<div style="' + F + ';background:#f1f5f9;padding:22px 14px">' +
          '<div style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:12px;' +
          'padding:26px 24px;color:#1e293b;font-size:15px;line-height:1.7">' +
          wrap(b) + '</div></div>';
      }
    },
    {
      key: 'cta',
      name: 'Mit Knopf',
      hint: 'Text und darunter ein farbiger Knopf. Der Link kommt aus dem Feld ' +
        '"Button" \u2014 hier steht nur der Platzhalter.',
      build: function (b) {
        return '<div style="' + F + ';background:#f1f5f9;padding:22px 14px">' +
          '<div style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:12px;' +
          'padding:26px 24px;color:#1e293b;font-size:15px;line-height:1.7">' +
          wrap(b) +
          '<div style="text-align:center;margin-top:26px">' +
          '<a href="{cta_url}" style="display:inline-block;background:#0891B2;color:#ffffff;' +
          'text-decoration:none;padding:13px 26px;border-radius:9px;font-size:15px;' +
          'font-weight:700">{cta_text}</a></div>' +
          '</div></div>';
      }
    },
    {
      key: 'news',
      name: 'Newsletter',
      hint: 'Farbige Kopfzeile, darunter der Text. F\u00fcr regelm\u00e4\u00dfige Ausgaben.',
      build: function (b) {
        return '<div style="' + F + ';background:#f1f5f9;padding:22px 14px">' +
          '<div style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:12px;' +
          'overflow:hidden">' +
          '<div style="background:#0891B2;padding:16px 24px;color:#ffffff;font-size:16px;' +
          'font-weight:700">Hallo {name}</div>' +
          '<div style="padding:24px;color:#1e293b;font-size:15px;line-height:1.7">' +
          wrap(b) + '</div></div></div>';
      }
    }
  ];

  function tpl(key) {
    for (var i = 0; i < TPL.length; i++) if (TPL[i].key === key) return TPL[i];
    return TPL[0];
  }

  /**
   * Rumpf aus dem aktuellen Feldinhalt holen. Steckt er zwischen den
   * Markierungen, kommt er sauber heraus. Sonst gilt der ganze Inhalt als
   * Rumpf — das stimmt fuer frei geschriebene Mails.
   */
  function extract(v) {
    var a = v.indexOf(A);
    var z = v.lastIndexOf(Z);
    if (a !== -1 && z !== -1 && z > a) {
      return { body: v.slice(a + A.length, z), wrapped: true };
    }
    return { body: v, wrapped: false };
  }

  /** Sieht der Inhalt nach fremdem, selbstgebautem HTML aus? */
  function foreignHtml(v) {
    return /<(table|div|body|html|td)[\s>]/i.test(v);
  }

  function styles() {
    if (document.getElementById('gl-armt-styles')) return;
    var css =
      '.gl-armt{margin-bottom:8px}' +
      '.gl-armt-r{display:flex;gap:6px;overflow-x:auto;-webkit-overflow-scrolling:touch;' +
        'padding-bottom:3px;scrollbar-width:none}' +
      '.gl-armt-r::-webkit-scrollbar{display:none}' +
      '.gl-armt-c{flex-shrink:0;padding:8px 13px;border-radius:99px;font-size:12.5px;' +
        'font-weight:700;cursor:pointer;font-family:inherit;border:1px solid #e2e8f0;' +
        'background:#fff;color:#64748b;line-height:1.2;white-space:nowrap}' +
      '.gl-armt-c.on{background:#ECFEFF;border-color:#0891B2;color:#155E75}' +
      '.gl-armt-h{font-size:11.5px;color:#94a3b8;margin-top:6px;line-height:1.5}' +
      'body.gl-ar-dark .gl-armt-c{background:#0B1220;border-color:#1e2d4d;color:#94a3b8}' +
      'body.gl-ar-dark .gl-armt-c.on{background:rgba(34,211,238,.16);border-color:#0891B2;' +
        'color:#a5f3fc}';
    var s = document.createElement('style');
    s.id = 'gl-armt-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function apply(el, box, key) {
    var cur = el.value || '';
    var ex = extract(cur);

    // Fremdes HTML ohne Markierung wuerde beim Einkleiden verschachtelt.
    // Lieber einmal nachfragen als still etwas kaputtmachen.
    if (!ex.wrapped && key !== 'none' && foreignHtml(cur)) {
      if (!confirm('Im Textfeld steht bereits eigenes HTML. ' +
          'Die Vorlage legt sich darum herum \u2014 fortfahren?')) return;
    }

    el.value = tpl(key).build(ex.body);
    el.setAttribute('data-gltpl', key);

    var hint = box.querySelector('.gl-armt-h');
    if (hint) hint.textContent = tpl(key).hint;

    var chips = box.querySelectorAll('.gl-armt-c');
    for (var i = 0; i < chips.length; i++) {
      chips[i].classList.toggle('on', chips[i].getAttribute('data-tpl') === key);
    }
  }

  function attach(id) {
    var el = document.getElementById(id);
    if (!el || el.getAttribute('data-glmt') === '1') return;
    el.setAttribute('data-glmt', '1');
    styles();

    // Bereits eingekleideter Text: eine Marke vorauswaehlen, damit die
    // Leiste nicht "Ohne Vorlage" behauptet, obwohl HTML im Feld steht.
    var start = extract(el.value || '').wrapped
      ? (el.getAttribute('data-gltpl') || 'letter')
      : 'none';

    var box = document.createElement('div');
    box.className = 'gl-armt';
    box.innerHTML = '<div class="gl-armt-r">' +
      TPL.map(function (t) {
        return '<button type="button" class="gl-armt-c' + (t.key === start ? ' on' : '') +
          '" data-tpl="' + t.key + '">' + t.name + '</button>';
      }).join('') +
      '</div><div class="gl-armt-h">' + tpl(start).hint + '</div>';

    // Die Blaetter horchen auf Klicks im ganzen Fenster und wuerden die
    // Marken sonst als "Uebernehmen" oder "Schliessen" deuten.
    box.addEventListener('click', function (e) {
      var b = e.target.closest ? e.target.closest('[data-tpl]') : null;
      if (!b) return;
      e.stopPropagation();
      e.preventDefault();
      apply(el, box, b.getAttribute('data-tpl'));
    });

    if (el.parentNode) el.parentNode.insertBefore(box, el);
  }

  setInterval(function () {
    for (var i = 0; i < FIELDS.length; i++) attach(FIELDS[i]);
  }, 800);

  window.GLArMailTemplates = { list: TPL, extract: extract };
})();
