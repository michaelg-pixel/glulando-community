/**
 * member-ar-ext.js v1.0 (25.08.2026)
 *
 * Oberflaeche fuer die acht neuen Aufgabenelemente aus
 * AutoresponderFlowSchema v1.1: Push, Zugang freischalten, Webhook,
 * A/B-Split, Warten bis Zeitpunkt, Kampagne starten/stoppen und
 * Benachrichtigung an den Betreiber.
 *
 * ADDITIV. Palette und Auswahlblatt lesen den Katalog ohnehin vom Server,
 * die neuen Kacheln erscheinen also von allein. Was hier dazukommt:
 *   • Sinnbild und Kurztext im Kasten (sonst nur ein Punkt)
 *   • Eingabefelder je Typ (der Kern-Editor kennt sie nicht)
 *   • Uebernehmen-Klick abfangen, weil der Kern-Editor nur seine eigenen
 *     Feldnamen einsammelt
 *
 * A/B-SPLIT nutzt bewusst die Ports yes/no — die Buehne zeichnet genau
 * zwei feste Ausgaenge. Beschriftet wird hier mit A und B.
 *
 * Kein MutationObserver.
 */
(function () {
  'use strict';

  var esc = function (s) {
    if (window.GLAutoresponder && window.GLAutoresponder.esc) return window.GLAutoresponder.esc(s);
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  };

  function L(t) { return '<div class="gl-arne-lbl">' + t + '</div>'; }
  function IN(id, val, ph, max) {
    return '<input class="gl-arne-in" id="x-' + id + '" maxlength="' + (max || 200) +
      '" placeholder="' + esc(ph || '') + '" value="' + esc(val == null ? '' : val) + '">';
  }
  function NUM(id, val, mn, mx) {
    return '<input class="gl-arne-in" id="x-' + id + '" type="number" min="' + mn +
      '" max="' + mx + '" value="' + (val == null ? '' : val) + '">';
  }
  function SEL(id, val, opts) {
    return '<select class="gl-arne-sel" id="x-' + id + '">' + opts.map(function (o) {
      var p = o.split('|');
      return '<option value="' + p[0] + '"' + (String(val) === p[0] ? ' selected' : '') + '>' +
        p[1] + '</option>';
    }).join('') + '</select>';
  }
  function NOTE(t) { return '<div class="gl-arne-note">' + t + '</div>'; }
  function v(bg, id) {
    var el = bg.querySelector('#x-' + id);
    return el ? String(el.value).trim() : '';
  }
  function iv(bg, id, d) {
    var n = parseInt(v(bg, id), 10);
    return isNaN(n) ? d : n;
  }

  var DAYS = ['0|Jeder Tag', '1|Montag', '2|Dienstag', '3|Mittwoch', '4|Donnerstag',
    '5|Freitag', '6|Samstag', '7|Sonntag'];

  var DEF = {
    push: {
      icon: '\uD83D\uDD14',
      sub: function (c) { return c.title || 'Titel fehlt'; },
      html: function (c) {
        return L('Titel') + IN('title', c.title, 'Kurz und konkret', 60) +
          L('Text') + IN('body', c.body, 'Eine Zeile reicht', 160) +
          L('Ziel-Adresse (optional)') + IN('url', c.url, '/dashboard', 300) +
          NOTE('Erreicht nur Kontakte, die Push erlaubt haben \u2014 ' +
            'plane die Kampagne nie allein darauf.');
      },
      read: function (bg) {
        return { title: v(bg, 'title'), body: v(bg, 'body'), url: v(bg, 'url') };
      }
    },

    grant: {
      icon: '\uD83D\uDD13',
      sub: function (c) {
        return (c.kind === 'space' ? 'Space' : 'Kurs') + ' #' + (c.ref_id || '?');
      },
      html: function (c) {
        return L('Was freischalten') + SEL('kind', c.kind || 'course', ['course|Kurs', 'space|Space']) +
          L('Nummer') + NUM('ref_id', c.ref_id || '', 1, 999999) +
          NOTE('Die Nummer steht in der Adresszeile des Kurses bzw. Spaces.');
      },
      read: function (bg) {
        return { kind: v(bg, 'kind') || 'course', ref_id: iv(bg, 'ref_id', 0) };
      }
    },

    webhook: {
      icon: '\uD83D\uDD17',
      sub: function (c) { return c.url ? c.url.replace(/^https:\/\//, '') : 'Adresse fehlt'; },
      html: function (c) {
        return L('Adresse') + IN('url', c.url, 'https://\u2026', 500) +
          NOTE('POST mit E-Mail, Vorname und Tags als JSON. Nur https \u2014 ' +
            'es gehen Kontaktdaten \u00fcber die Leitung.');
      },
      read: function (bg) { return { url: v(bg, 'url') }; }
    },

    split: {
      icon: '\u2696\uFE0F',
      sub: function (c) {
        var p = c.percent || 50;
        return 'A ' + p + '% / B ' + (100 - p) + '%';
      },
      html: function (c) {
        return L('Anteil f\u00fcr Weg A (%)') + NUM('percent', c.percent || 50, 1, 99) +
          NOTE('Der Rest geht \u00fcber Weg B. Die Zuteilung ist zuf\u00e4llig und ' +
            'bleibt je Kontakt gleich.');
      },
      read: function (bg) { return { percent: iv(bg, 'percent', 50) }; }
    },

    wait_until: {
      icon: '\uD83D\uDCC5',
      sub: function (c) {
        var d = DAYS[c.weekday || 0].split('|')[1];
        return d + ', ' + String(c.hour == null ? 9 : c.hour) + ' Uhr';
      },
      html: function (c) {
        return L('Wochentag') + SEL('weekday', c.weekday || 0, DAYS) +
          L('Uhrzeit (Stunde)') + NUM('hour', c.hour == null ? 9 : c.hour, 0, 23) +
          NOTE('Wartet bis zum n\u00e4chsten passenden Zeitpunkt \u2014 gut, um ' +
            'Mails nicht nachts zuzustellen.');
      },
      read: function (bg) {
        return { weekday: iv(bg, 'weekday', 0), hour: iv(bg, 'hour', 9) };
      }
    },

    flow_start: {
      icon: '\u25B6\uFE0F',
      sub: function (c) { return c.flow_id ? 'Kampagne #' + c.flow_id : 'Nummer fehlt'; },
      html: function (c) {
        return L('Kampagnen-Nummer') + NUM('flow_id', c.flow_id || '', 1, 999999) +
          NOTE('Die Nummer steht in der Adresszeile der Kampagne. Der Kontakt ' +
            'l\u00e4uft danach in beiden Abl\u00e4ufen.');
      },
      read: function (bg) { return { flow_id: iv(bg, 'flow_id', 0) }; }
    },

    flow_stop: {
      icon: '\u23F9\uFE0F',
      sub: function (c) { return c.flow_id ? 'Kampagne #' + c.flow_id : 'Diese Kampagne'; },
      html: function (c) {
        return L('Kampagnen-Nummer') + NUM('flow_id', c.flow_id || '', 0, 999999) +
          NOTE('Leer oder 0 stoppt diese Kampagne \u2014 typisch nach einem Kauf.');
      },
      read: function (bg) { return { flow_id: iv(bg, 'flow_id', 0) }; }
    },

    notify_owner: {
      icon: '\uD83D\uDCE3',
      sub: function (c) { return c.text || 'Text fehlt'; },
      html: function (c) {
        return L('Weg') + SEL('channel', c.channel || 'mail', ['mail|E-Mail an dich', 'push|Push an dich']) +
          L('Text') + IN('text', c.text, 'z.\u00a0B. Neuer Kauf im Funnel', 200) +
          NOTE('Geht an dich, nicht an den Kontakt. {name} und {email} werden ersetzt.');
      },
      read: function (bg) {
        return { channel: v(bg, 'channel') || 'mail', text: v(bg, 'text') };
      }
    }
  };

  function lastSheet() {
    var all = document.querySelectorAll('.gl-arne-bg');
    return all.length ? all[all.length - 1] : null;
  }

  // ── Editor: Felder einsetzen und Uebernehmen abfangen ────────────
  function wrapEditor() {
    var E = window.GLArNodeEditor;
    if (!E || E._extPatched) return !!E;
    var origOpen = E.open, origPal = E.palette;
    if (typeof origOpen !== 'function' || typeof origPal !== 'function') return false;

    E.open = function (S, key) {
      origOpen(S, key);
      var n = S.node(key);
      var d = n ? DEF[n.type] : null;
      if (!d) return;
      var bg = lastSheet();
      var body = bg ? bg.querySelector('.gl-arne-b') : null;
      if (!body) return;
      // Der Kern-Editor setzt fuer unbekannte Typen einen Platzhalterhinweis.
      var ph = body.firstElementChild;
      if (ph && ph.className === 'gl-arne-note') ph.remove();
      body.insertAdjacentHTML('afterbegin', d.html(n.config || {}));

      bg.addEventListener('click', function (e) {
        if (!e.target || e.target.id !== 'gl-arne-ok') return;
        e.stopImmediatePropagation();
        e.preventDefault();
        n.config = d.read(bg);
        S.markDirty();
        bg.remove();
        S.draw();
      }, true);
    };

    // Der Kern ruft sein eigenes open() auf — der Umweg hier sorgt dafuer,
    // dass auch ein frisch angehaengtes Element die neuen Felder bekommt.
    E.palette = function (S, fromKey, port) {
      origPal(S, fromKey, port);
      var bg = lastSheet();
      if (!bg) return;
      bg.addEventListener('click', function (e) {
        var a = e.target.closest ? e.target.closest('[data-add]') : null;
        if (!a) return;
        var type = a.getAttribute('data-add');
        if (!DEF[type]) return;               // bekannte Typen: unveraendert
        e.stopImmediatePropagation();
        e.preventDefault();
        var n = S.addNode(type, fromKey, port);
        bg.remove();
        if (!n) return;
        S.draw();
        window.GLArNodeEditor.open(S, n.key);
      }, true);
    };

    E._extPatched = true;
    return true;
  }

  // ── Buehne: Sinnbild, Kurztext, A/B-Beschriftung ─────────────────
  function decorate(host, S) {
    var list = host.querySelectorAll('.gl-arcv-n');
    for (var i = 0; i < list.length; i++) {
      var el = list[i];
      var n = S.node(el.getAttribute('data-k'));
      if (!n) continue;
      var d = DEF[n.type];
      if (!d) continue;
      var t = el.querySelector('.gl-arcv-t span');
      if (t) t.textContent = d.icon;
      var s = el.querySelector('.gl-arcv-s');
      if (s) s.textContent = d.sub(n.config || {});
      if (n.type === 'split') {
        var pl = el.querySelectorAll('.gl-arcv-pl');
        if (pl.length === 2) { pl[0].textContent = 'A'; pl[1].textContent = 'B'; }
      }
    }
  }

  function wrapCanvas() {
    var C = window.GLArCanvas;
    if (!C || C._extPatched) return !!C;
    var orig = C.render;
    if (typeof orig !== 'function') return false;
    C.render = function (host, S) {
      orig(host, S);
      try { decorate(host, S); } catch (e) { /* Buehne muss stehen bleiben */ }
    };
    C._extPatched = true;
    return true;
  }

  function wrapPalette() {
    var P = window.GLArPalette;
    if (!P || P._extPatched) return !!P;
    var orig = P.render;
    if (typeof orig !== 'function') return false;
    P.render = function (host, S) {
      orig(host, S);
      if (!host) return;
      var list = host.querySelectorAll('.gl-arp-t');
      for (var i = 0; i < list.length; i++) {
        var d = DEF[list[i].getAttribute('data-type')];
        if (!d) continue;
        var ic = list[i].querySelector('i');
        if (ic) ic.textContent = d.icon;
      }
    };
    P._extPatched = true;
    return true;
  }

  function boot() {
    return wrapEditor() && wrapCanvas() && wrapPalette();
  }

  if (!boot()) {
    var t = setInterval(function () { if (boot()) clearInterval(t); }, 200);
    setTimeout(function () { clearInterval(t); }, 15000);
  }

  window.GLArExt = { defs: DEF };
})();
