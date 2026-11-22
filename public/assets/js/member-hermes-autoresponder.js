/**
 * member-hermes-autoresponder.js v1.2 (22.11.2026)
 * v1.2: Abfrage alle 60 s statt 25 s und nie im Hintergrund-Tab. Status
 *       und Uebersicht aendern sich nicht im Sekundentakt.
 * v1.1: Zustandsfarbe der Kugel. Rot, wenn etwas schieflaeuft
 *       (Zustellwerte im roten Bereich, Kontingent voll), gruen, wenn
 *       alles eingerichtet ist. Die Farbe bleibt stehen, solange der
 *       Zustand besteht — die Sprechblase kommt nur einmal.
 *
 * Haengt Hermes an den Autoresponder-Bereich: Overlay beim ersten Besuch,
 * danach gedockte Kugel, die den Fortschritt beobachtet.
 *
 * GRUNDREGEL: Hermes meldet sich bei ZUSTANDSWECHSEL, nicht bei
 * Seitenaufrufen. Jeder Hinweis genau einmal je Sitzung (Dedupe im
 * Bubble-Modul). Ein Agent, der bei jedem Klick redet, wird ignoriert.
 *
 * WARUM FARBE UND TEXT GETRENNT SIND: eine Warnung, die dauerhaft als
 * Sprechblase im Bild steht, wird weggeklickt und danach nicht mehr
 * gesehen. Die Farbe traegt den Dauerzustand, der Text den Anlass.
 *
 * Wer "eigene Software" gewaehlt hat, bekommt KEINE Schritt-Hinweise zum
 * Autoresponder. Hermes bleibt trotzdem erreichbar.
 *
 * Kein MutationObserver. Routenwechsel per setInterval, Daten alle 60s
 * und nur, solange die Seite offen UND sichtbar ist.
 */
(function () {
  'use strict';

  var HOME = '/autoresponder';
  var _on = false;
  var _poll = null;
  var _busy = false;

  function onAr() {
    return location.pathname === HOME || location.pathname.indexOf(HOME + '/') === 0;
  }
  function hz() { return window.GLHermes || null; }
  function mood(m) {
    var o = window.GLHermesOrb;
    if (o && o.setMood) o.setMood(m);
  }

  // ── Stoerung erkennen ────────────────────────────────────────────
  /**
   * Zustaende, bei denen Handeln noetig ist. Bewusst nur harte,
   * nachpruefbare Werte — eine Warnung, die auf Vermutung beruht,
   * entwertet alle folgenden.
   */
  function trouble(ov) {
    var s = (ov && ov.stats) || {};
    var h = s.health || {};
    var u = ov && ov.usage;

    if (h.bounce_rate >= 5) {
      return {
        key: 'w_bounce',
        text: 'Deine unzustellbaren Adressen liegen bei ' + h.bounce_rate + ' %. ' +
              'Ab 5 % drosseln Anbieter die Zustellung. Bereinige die Liste, ' +
              'bevor du weiter versendest.',
        act: { label: 'Betroffene ansehen', go: HOME + '/kontakte' }
      };
    }
    if (h.complaint_rate >= 0.1) {
      return {
        key: 'w_compl',
        text: 'Die Beschwerdequote liegt bei ' + h.complaint_rate + ' %. Ab 0,1 % ' +
              'wird es kritisch. Meist liegt es an zu seltenem Versand oder ' +
              'Empf\u00e4ngern, die dich nicht mehr einordnen k\u00f6nnen.',
        act: { label: 'Betroffene ansehen', go: HOME + '/kontakte' }
      };
    }
    if (u && u.limit > 0 && u.used >= u.limit) {
      return {
        key: 'w_quota',
        text: 'Dein Kontingent ist voll (' + u.used + ' von ' + u.limit + ' Kontakten). ' +
              'Neue Anmeldungen laufen ins Leere, bis du die Stufe wechselst.'
      };
    }
    return null;
  }

  // ── Schritt bestimmen ────────────────────────────────────────────
  /** Liefert {key,text,act}. Immer genau der naechste Schritt, nie mehrere. */
  function nextStep(active, ov) {
    if (!active) {
      return {
        key: 'act',
        text: 'Der Bereich ist noch nicht eingerichtet. Ein Klick auf ' +
              '"Jetzt aktivieren" legt deine Liste an \u2014 kostenlos, ' +
              'ohne Zahlungsdaten.'
      };
    }
    var s = (ov && ov.stats) || {};
    var total = (s.contacts && s.contacts.total) || 0;
    var tags = (ov && ov.tags) || [];
    var domainOk = !!(ov && ov.domain && ov.domain.verified);
    var sent = ((ov && ov.campaigns) || []).some(function (c) {
      return c.status === 'sent' && c.sent > 0;
    });

    if (total === 0) {
      return {
        key: 'c0',
        text: 'Noch keine Kontakte. Fang mit denen an, die du schon hast \u2014 ' +
              'zehn echte Adressen bringen dir mehr als ein perfektes Formular.',
        act: { label: 'Kontakte \u00f6ffnen', go: HOME + '/kontakte' }
      };
    }
    if (!tags.length) {
      return {
        key: 'tag0',
        text: 'Du hast ' + total + ' Kontakte, aber noch keine Tags. Ohne Tags ' +
              'schreibst du sp\u00e4ter immer an alle \u2014 das kostet dich ' +
              'Abmeldungen.',
        act: { label: 'Tags vergeben', go: HOME + '/kontakte' }
      };
    }
    if (!domainOk) {
      return {
        key: 'dom',
        text: 'N\u00e4chster Schritt ist deine Absenderdomain mit DKIM. Ohne sie ' +
              'landen die Mails im Spam. Die Oberfl\u00e4che daf\u00fcr kommt ' +
              'in K\u00fcrze \u2014 ich melde mich, sobald sie da ist.'
      };
    }
    if (!sent) {
      return {
        key: 'send',
        text: 'Alles steht. Erst mit der ersten echten Aussendung siehst du, ' +
              'ob deine Liste gesund ist.'
      };
    }
    return {
      key: 'done',
      done: true,
      text: 'Deine Basis l\u00e4uft. Ab jetzt geht es nicht mehr ums Einrichten, ' +
            'sondern um Rhythmus: regelm\u00e4\u00dfig schreiben, Zahlen lesen, ' +
            'nachsteuern.'
    };
  }

  // ── Daten holen ──────────────────────────────────────────────────
  async function check() {
    if (_busy || !onAr() || document.hidden) return;
    if (hz() && hz().choice() !== 'ar') return;
    if (typeof API === 'undefined' || !API.get) return;
    _busy = true;
    try {
      var stt = await API.get('/member/autoresponder/status').catch(function () { return null; });
      var active = !!(stt && stt.active);
      var ov = null;
      if (active) {
        ov = await API.get('/member/autoresponder/overview').catch(function () { return null; });
      }

      var bad = active ? trouble(ov) : null;
      var step = bad || nextStep(active, ov);
      mood(bad ? 'alert' : (step.done ? 'ok' : null));
      if (hz()) hz().say(step.key, step.text, step.act);
    } catch (e) { /* still — der Bereich muss ohne Hermes funktionieren */ }
    _busy = false;
  }

  // ── Reaktion auf die Wegewahl ────────────────────────────────────
  window.GLHermesOnChoice = function (w) {
    if (!hz()) return;
    if (w === 'ar') {
      hz().say('hi', 'Gut. Ich beobachte ab jetzt deine Schritte und melde mich ' +
        'nur, wenn etwas ansteht. Wird die Kugel rot, l\u00e4uft etwas schief.');
      setTimeout(check, 4000);
    } else if (w === 'ext') {
      hz().say('ext', 'Verstanden \u2014 beim Versand halte ich mich raus. Frag ' +
        'mich trotzdem, wenn du bei Freebie, Sequenz oder Texten h\u00e4ngst.');
    } else if (w === 'ask') {
      hz().say('ask', 'Kurz vorweg: Eine Liste lohnt sich erst, wenn du etwas ' +
        'hast, das Leute haben wollen. Hast du schon ein Freebie oder ein ' +
        'Angebot?');
    }
  };

  // ── Ein-/Ausblenden mit der Route ────────────────────────────────
  function tick() {
    var here = onAr();
    if (here && !_on) {
      _on = true;
      var h = hz();
      if (!h) { _on = false; return; }
      // Kurz warten, damit die Seite steht — ein Overlay ueber einem
      // Skelett wirkt wie ein Ladefehler.
      setTimeout(function () {
        if (!onAr()) return;
        if (!h.choice() && !h.deferred()) h.open();
        else { h.dock(); setTimeout(check, 2500); }
      }, 900);
      _poll = setInterval(check, 60000);
    } else if (!here && _on) {
      _on = false;
      if (_poll) { clearInterval(_poll); _poll = null; }
      mood(null);
      if (hz()) hz().undock();
      var ov = document.getElementById('gl-hz-ov');
      if (ov) ov.remove();
    }
  }

  setInterval(tick, 500);
  window.addEventListener('popstate', tick);
})();
