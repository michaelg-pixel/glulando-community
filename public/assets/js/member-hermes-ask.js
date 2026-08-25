/**
 * member-hermes-ask.js v1.0 (25.08.2026)
 *
 * Antwortweg fuer Hermes: Fragen mit auswaehlbaren Antworten.
 *
 * WARUM OPTIONEN UND KEIN FREITEXT: Eine Auswahl landet als sauberer Wert
 * im Profil — kein Parsen, keine Token-Kosten, keine Fehldeutung. Ein
 * Eingabefeld ohne verstehendes Backend nimmt Text entgegen und tut
 * nichts damit; das kostet mehr Vertrauen als eine fehlende Funktion.
 * Freitext und Spracheingabe kommen, wenn HermesService steht — dann als
 * letzte Option ("Etwas anderes"), nicht als eigener Modus.
 *
 * ADDITIV: legt sich um GLHermes.say (Optionen) und GLHermesOnChoice
 * (Gespraech beim Weg "Ich weiss noch nicht"). Faellt die Datei aus,
 * verhaelt sich alles wie vorher.
 *
 * Antworten liegen vorerst im localStorage. Sobald member_agent_state
 * existiert, wandert derselbe Wert dorthin — GLHermesProfile ist dafuer
 * bewusst als eigene, schmale Schnittstelle gehalten.
 */
(function () {
  'use strict';

  var LS = 'gl_hermes_p_v1';

  // ── Profil ───────────────────────────────────────────────────────
  function all() {
    try { return JSON.parse(localStorage.getItem(LS) || '{}') || {}; }
    catch (e) { return {}; }
  }
  function put(k, v) {
    var p = all();
    p[k] = v;
    try { localStorage.setItem(LS, JSON.stringify(p)); } catch (e) { /* still */ }
  }
  window.GLHermesProfile = { all: all, get: function (k) { return all()[k]; }, set: put };

  // ── Stile ────────────────────────────────────────────────────────
  function styles() {
    if (document.getElementById('gl-hzask-css')) return;
    var s = document.createElement('style');
    s.id = 'gl-hzask-css';
    s.textContent =
      '.gl-hz-opts{margin-top:11px;display:flex;flex-direction:column;gap:7px}' +
      /* Mindesthoehe 42px: darunter wird das Treffen auf dem Handy zur
         Glueckssache. */
      '.gl-hz-opts button{width:100%;min-height:42px;text-align:left;font-family:inherit;' +
        'font-size:12.5px;font-weight:600;color:#1e293b;background:#f8fafc;' +
        'border:1px solid #e2e8f0;border-radius:10px;padding:10px 12px;cursor:pointer;' +
        'line-height:1.4}' +
      '.gl-hz-opts button:hover{background:#f1f5f9;border-color:#cbd5e1}' +
      '.gl-hz-opts button:active{background:#e2e8f0}';
    document.head.appendChild(s);
  }

  // ── Frage mit Antwortknoepfen ────────────────────────────────────
  /**
   * @param opts [{v,label}] — 2 bis 4. Mehr als vier liest niemand,
   *             dann gehoert die Frage aufgeteilt.
   * @param cb   erhaelt den gewaehlten Wert.
   */
  function ask(key, text, opts, cb) {
    var g = window.GLHermes;
    if (!g || !g.say) return;
    styles();
    g.say(key, text);

    var el = document.getElementById('gl-hz-say');
    // say() bricht bei Wiederholungen still ab — dann gibt es nichts zu fuellen.
    if (!el || el.querySelector('.gl-hz-opts')) return;

    var box = document.createElement('div');
    box.className = 'gl-hz-opts';
    box.innerHTML = (opts || []).map(function (o) {
      return '<button type="button" data-v="' + String(o.v).replace(/"/g, '') + '">' +
        String(o.label).replace(/[&<>]/g, '') + '</button>';
    }).join('');

    box.addEventListener('click', function (e) {
      var b = e.target.closest ? e.target.closest('[data-v]') : null;
      if (!b) return;
      var v = b.getAttribute('data-v');
      put(key, v);
      if (g.hide) g.hide();
      if (typeof cb === 'function') cb(v);
    });
    el.appendChild(box);
  }

  // ── Gespraech: "Ich weiss noch nicht" ────────────────────────────
  /**
   * Bewusst genau eine Frage und danach eine feste, begruendete Aussage.
   * Kein simuliertes Gespraech — was Hermes hier sagt, muss auch ohne
   * Sprachmodell wahr sein.
   */
  var REPLY = {
    both: {
      t: 'Dann lohnt sich eine Liste ab sofort. Du hast einen Grund, warum ' +
         'jemand sich eintraegt, und etwas, das du sp\u00e4ter anbieten kannst.',
      a: { label: 'Autoresponder einrichten', go: '/autoresponder' },
      choice: 'ar'
    },
    idea: {
      t: 'Dann zuerst das Freebie fertig machen, danach die Liste. Ein ' +
         'Anmeldeformular ohne Grund zum Eintragen bleibt leer \u2014 und eine ' +
         'leere Liste sagt dir nichts \u00fcber deine Nische.'
    },
    none: {
      t: 'Dann w\u00e4re eine Liste jetzt der zweite Schritt vor dem ersten. ' +
         'Kl\u00e4r zuerst, wem du wobei hilfst. Danach ist das Freebie in ' +
         'einem Nachmittag geschrieben.'
    }
  };

  function askFlow() {
    ask('ask',
      'Kurz vorweg: Eine Liste lohnt sich erst, wenn du etwas hast, das Leute ' +
      'haben wollen. Hast du schon ein Freebie oder ein Angebot?',
      [
        { v: 'both', label: 'Ja, beides steht' },
        { v: 'idea', label: 'Nur eine Idee bisher' },
        { v: 'none', label: 'Nein, noch nichts' }
      ],
      function (v) {
        var r = REPLY[v] || REPLY.none;
        var g = window.GLHermes;
        if (!g) return;
        if (r.choice && g.setChoice) g.setChoice(r.choice);
        // Kleine Pause: eine Antwort, die im selben Moment erscheint,
        // wirkt wie ein vorbereiteter Text und nicht wie eine Reaktion.
        setTimeout(function () { g.say('ask_r_' + v, r.t, r.a); }, 450);
      });
  }

  // ── Einhaengen ───────────────────────────────────────────────────
  var _done = false;
  function hook() {
    var prev = window.GLHermesOnChoice;
    if (_done || typeof prev !== 'function') return false;
    _done = true;
    window.GLHermesOnChoice = function (w) {
      if (w === 'ask') { askFlow(); return; }
      prev(w);
    };
    return true;
  }

  window.GLHermesAsk = { ask: ask };

  styles();
  var tries = 0;
  var iv = setInterval(function () {
    if (hook() || ++tries > 40) clearInterval(iv);
  }, 300);
})();
