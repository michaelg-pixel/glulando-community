/**
 * member-ar-forms-starter-patch.js v1.0 (27.08.2026)
 *
 * Drei fertige Vorlagen im leeren Formularbereich.
 *
 * DAS PROBLEM: "Noch kein Formular angelegt." und ein Knopf. Wer neu ist,
 * landet damit auf einer fast leeren Buehne und muss selbst herausfinden,
 * welche Felder sinnvoll sind — die haeufigste Stelle zum Abspringen.
 *
 * WARUM NUR DREI: Newsletter, Freebie, Anmeldung zu einem Termin decken
 * praktisch alles ab, was ein Coach im DACH-Raum baut. Eine lange Liste
 * waere eine zweite Entscheidung vor der ersten.
 *
 * WARUM WENIGE FELDER: jedes zusaetzliche Pflichtfeld kostet Anmeldungen.
 * Die Vorlagen fragen hoechstens Vorname und E-Mail ab — mehr braucht der
 * erste Kontakt nicht, und nachtragen kann man immer.
 *
 * WIE DAS FORMULAR ENTSTEHT: der vorhandene Knopf "Neues Formular" wird
 * angeklickt, danach wird der frische Stand ueberschrieben und neu
 * gezeichnet. So laeuft der Aufbau durch denselben Weg wie sonst — kein
 * zweiter Ladepfad, kein doppeltes Speichern.
 *
 * DIE FELDSCHLUESSEL STAMMEN AUS ArFormCatalog. Ein frei erfundener
 * Schluessel wuerde beim Speichern still verworfen (weisse Liste).
 *
 * KEIN MutationObserver (CPU-Freeze) — Abgleich per setInterval.
 */
(function () {
  'use strict';

  function B() { return window.GLArFormBuilder || null; }

  function fld(key, type, store, label, ph, req) {
    return {
      type: type, field: key, store: store, label: label,
      placeholder: ph || '', required: !!req, options: [], width: 'full'
    };
  }

  function MAIL() {
    return fld('email', 'email', 'email', 'E-Mail-Adresse', 'name@beispiel.de', true);
  }
  function FIRST() {
    return fld('first_name', 'text', 'meta', 'Vorname', 'Wie hei\u00dft du?', false);
  }

  var TPL = [
    {
      k: 'news', ic: '\u2709\uFE0F', t: 'Newsletter',
      s: 'E-Mail. Sonst nichts.',
      name: 'Newsletter-Anmeldung',
      tag: 'newsletter',
      btn: 'Newsletter abonnieren',
      ok: 'Fast geschafft: bitte best\u00e4tige den Link in deiner E-Mail.',
      fields: function () {
        return [
          { type: 'headline', text: 'Bleib auf dem Laufenden', url: '', size: 22 },
          { type: 'text_block', text: 'Ein paar Mal im Monat. Abmeldung jederzeit.', url: '', size: 16 },
          MAIL()
        ];
      }
    },
    {
      k: 'gift', ic: '\uD83C\uDF81', t: 'Freebie',
      s: 'Vorname + E-Mail, f\u00fcr PDF oder Checkliste.',
      name: 'Freebie-Anmeldung',
      tag: 'freebie',
      btn: 'Jetzt gratis sichern',
      ok: 'Fast geschafft: best\u00e4tige den Link in deiner E-Mail, dann kommt dein Download.',
      fields: function () {
        return [
          { type: 'headline', text: 'Hol dir die Anleitung gratis', url: '', size: 24 },
          { type: 'text_block', text: 'Trag dich ein \u2014 du bekommst sie sofort per E-Mail.',
            url: '', size: 16 },
          FIRST(), MAIL()
        ];
      }
    },
    {
      k: 'date', ic: '\uD83D\uDCC5', t: 'Termin',
      s: 'F\u00fcr Webinar, Workshop oder Gespr\u00e4ch.',
      name: 'Termin-Anmeldung',
      tag: 'termin',
      btn: 'Platz sichern',
      ok: 'Fast geschafft: best\u00e4tige den Link in deiner E-Mail, dann ist dein Platz sicher.',
      fields: function () {
        return [
          { type: 'headline', text: 'Sichere dir deinen Platz', url: '', size: 24 },
          { type: 'text_block', text: 'Begrenzte Pl\u00e4tze. Du bekommst den Zugangslink per E-Mail.',
            url: '', size: 16 },
          FIRST(), MAIL()
        ];
      }
    }
  ];

  function styles() {
    if (document.getElementById('gl-fst-styles')) return;
    var css =
      '.gl-fst-h{font-size:12px;font-weight:750;text-transform:uppercase;letter-spacing:.5px;' +
        'color:var(--text-muted,#94a3b8);margin:4px 0 9px}' +
      '.gl-fst-c{display:flex;gap:12px;align-items:flex-start;width:100%;text-align:left;' +
        'background:var(--card-bg,#fff);border:1px solid var(--border,#e5e7eb);border-radius:13px;' +
        'padding:13px;margin-bottom:9px;cursor:pointer;font-family:inherit}' +
      '.gl-fst-i{font-size:21px;line-height:1;flex:0 0 auto}' +
      '.gl-fst-t{font-size:14px;font-weight:650;color:var(--text,#0f172a)}' +
      '.gl-fst-s{font-size:11.5px;line-height:1.5;color:var(--text-muted,#94a3b8);margin-top:2px;' +
        'display:block}' +
      'body.gl-ar-dark .gl-fst-c{background:#111C33;border-color:#1e2d4d}' +
      'body.gl-ar-dark .gl-fst-t{color:#e2e8f0}';
    var s = document.createElement('style');
    s.id = 'gl-fst-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function cards() {
    return '<div id="gl-fst"><div class="gl-fst-h">Mit einer Vorlage starten</div>' +
      TPL.map(function (t) {
        return '<button class="gl-fst-c" type="button" data-tpl="' + t.k + '">' +
          '<span class="gl-fst-i">' + t.ic + '</span><span>' +
          '<span class="gl-fst-t">' + t.t + '</span>' +
          '<span class="gl-fst-s">' + t.s + '</span></span></button>';
      }).join('') + '</div>';
  }

  function apply(k) {
    var t = null;
    for (var i = 0; i < TPL.length; i++) if (TPL[i].k === k) t = TPL[i];
    if (!t) return;

    var neu = document.getElementById('gl-fb-new');
    if (!neu) return;
    neu.click();                                  // legt den frischen Entwurf an

    var b = B();
    var f = b && b.current ? b.current() : null;
    if (!f) return;

    f.name = t.name;
    f.fields = t.fields();
    f.design = f.design || {};
    f.design.button_text = t.btn;
    f.settings = f.settings || {};
    f.settings.tag = t.tag;
    f.settings.success_text = t.ok;

    if (b.repaint) b.repaint();
  }

  function sync() {
    var b = B();
    if (!b || !b.catalog || !b.current) return;
    if (b.current()) return;                      // Editor offen
    var root = document.getElementById('gl-fb-root');
    if (!root) return;

    var c = b.catalog();
    if (!c) return;
    if ((c.forms || []).length) return;           // nur im leeren Zustand
    if (document.getElementById('gl-fst')) return;

    var empty = root.querySelector('.gl-fb-empty');
    if (!empty) return;

    styles();
    empty.insertAdjacentHTML('afterend', cards());

    if (!root.__glFstBound) {
      root.__glFstBound = true;
      root.addEventListener('click', function (e) {
        var t = e.target && e.target.closest && e.target.closest('[data-tpl]');
        if (!t) return;
        e.stopPropagation();
        apply(t.getAttribute('data-tpl'));
      });
    }
  }

  setInterval(sync, 600);
  sync();
})();
