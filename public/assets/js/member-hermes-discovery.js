/**
 * member-hermes-discovery.js v1.0 (26.08.2026)
 *
 * Bindet die Hermes-Bubble an das Backend: member_agent_state statt
 * localStorage. Loest das offene Ende in member-hermes-ask.js ein
 * ("sobald member_agent_state existiert, wandert derselbe Wert dorthin").
 *
 * WIEDERVERWENDUNG: Fragen mit Auswahl laufen ueber GLHermesAsk.ask,
 * Ausgabe ueber GLHermes.say. Neu ist hier nur der Freitext (zwei der
 * zehn Fragen brauchen ihn) und die Aufgabenkarte.
 *
 * WARUM NICHT BEI JEDEM SEITENAUFRUF: Ein Agent, der sich jedes Mal
 * meldet, wird weggeklickt. Discovery einmal, danach die offene Aufgabe
 * hoechstens einmal am Tag.
 *
 * ADDITIV: Ohne Freischaltung antwortet /state mit 403 — dann passiert
 * nichts. Kein MutationObserver.
 */
(function () {
  'use strict';

  var BASE = '/member/hermes';
  var SEEN = 'gl_hz_task_seen';   // Datum der letzten Aufgabenanzeige
  var _state = null;
  var _busy = false;

  function api() { return (typeof API !== 'undefined') ? API : null; }
  function hz() { return window.GLHermes || null; }

  function say(key, text, act) {
    var g = hz();
    if (!g || !g.say) return;
    if (g.dock) g.dock();
    g.say(key, text, act);
  }

  function today() {
    var d = new Date();
    return d.getFullYear() + '-' + (d.getMonth() + 1) + '-' + d.getDate();
  }

  // ── Stile ────────────────────────────────────────────────────────
  // Eigene Id, gleiche Klassennamen wie member-hermes-ask.js: faellt die
  // Datei aus, sehen die Knoepfe hier trotzdem richtig aus.
  function styles() {
    if (document.getElementById('gl-hzd-css')) return;
    var s = document.createElement('style');
    s.id = 'gl-hzd-css';
    s.textContent =
      '.gl-hz-opts{margin-top:11px;display:flex;flex-direction:column;gap:7px}' +
      '.gl-hz-opts button{width:100%;min-height:42px;text-align:left;font-family:inherit;' +
        'font-size:12.5px;font-weight:600;color:#1e293b;background:#f8fafc;' +
        'border:1px solid #e2e8f0;border-radius:10px;padding:10px 12px;cursor:pointer;' +
        'line-height:1.4}' +
      '.gl-hz-opts button:active{background:#e2e8f0}' +
      /* 16px Schriftgroesse: darunter zoomt iOS beim Fokus in das Feld. */
      '.gl-hz-inp{width:100%;min-height:44px;font-family:inherit;font-size:16px;' +
        'color:#1e293b;background:#fff;border:1px solid #cbd5e1;border-radius:10px;' +
        'padding:11px 12px;margin-top:11px;box-sizing:border-box}' +
      '.gl-hz-hint{font-size:11.5px;line-height:1.5;opacity:.65;margin-top:7px}';
    document.head.appendChild(s);
  }

  /** Container der aktuellen Sprechblase. */
  function bubble() {
    var el = document.getElementById('gl-hz-say');
    if (!el || el.querySelector('.gl-hz-opts') || el.querySelector('.gl-hz-inp')) return null;
    return el;
  }

  // ── Frage stellen ────────────────────────────────────────────────

  function askChoice(q) {
    var opts = Object.keys(q.options || {}).map(function (k) {
      return { v: k, label: q.options[k] };
    });

    // Vorhandenen Weg nutzen, wenn er da ist.
    if (window.GLHermesAsk && window.GLHermesAsk.ask) {
      window.GLHermesAsk.ask('hz_' + q.key, q.q, opts, function (v) { send(q.key, v); });
      return;
    }

    styles();
    say('hz_' + q.key, q.q);
    var el = bubble();
    if (!el) return;

    var box = document.createElement('div');
    box.className = 'gl-hz-opts';
    opts.forEach(function (o) {
      var b = document.createElement('button');
      b.type = 'button';
      b.textContent = o.label;
      b.onclick = function () { send(q.key, o.v); };
      box.appendChild(b);
    });
    el.appendChild(box);
  }

  /** Eingabefeld + Weiter-Knopf. Von Frage und Blocker-Grund genutzt. */
  function inputBox(label, type, hint, cb) {
    styles();
    var el = bubble();
    if (!el) return;

    var inp = document.createElement('input');
    inp.className = 'gl-hz-inp';
    inp.type = (type === 'number') ? 'number' : 'text';
    if (type === 'number') { inp.inputMode = 'numeric'; inp.min = '0'; }
    inp.setAttribute('aria-label', label);
    el.appendChild(inp);

    if (hint) {
      var h = document.createElement('div');
      h.className = 'gl-hz-hint';
      h.textContent = hint;
      el.appendChild(h);
    }

    var box = document.createElement('div');
    box.className = 'gl-hz-opts';
    var b = document.createElement('button');
    b.type = 'button';
    b.textContent = 'Weiter';
    b.onclick = function () {
      var v = (inp.value || '').trim();
      if (v === '') { inp.focus(); return; }
      cb(v);
    };
    box.appendChild(b);
    el.appendChild(box);

    inp.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') b.click();
    });
  }

  function askInput(q) {
    say('hz_' + q.key, q.q);
    inputBox(q.q, q.type, q.hint, function (v) { send(q.key, v); });
  }

  function ask(q) {
    if (!q) return;
    if (q.type === 'choice' && q.options) askChoice(q);
    else askInput(q);
  }

  // ── Antwort senden ───────────────────────────────────────────────

  function send(key, value) {
    var A = api();
    if (!A || !A.post || _busy) return;
    _busy = true;

    var g = hz();
    if (g && g.hide) g.hide();

    A.post(BASE + '/answer', { key: key, value: value }).then(function (r) {
      _busy = false;
      if (!r) return;
      if (r.done) { finish(); return; }
      // Kurze Pause: sonst wirkt die naechste Frage wie vorbereitet und
      // nicht wie eine Reaktion auf die Antwort.
      setTimeout(function () { ask(r.question); }, 400);
    }).catch(function () {
      _busy = false;
      say('hz_err', 'Das kam nicht an. Tipp die Antwort gleich noch einmal an.');
    });
  }

  function finish() {
    var A = api();
    if (!A || !A.post) return;

    say('hz_wait', 'Einen Moment \u2014 ich schaue mir deine Antworten an.');

    A.post(BASE + '/finish', {}).then(function (r) {
      if (!r || !r.richtung) return;

      var txt = 'Deine Richtung: ' + r.richtung + '.';
      if (r.begruendung) txt += ' ' + r.begruendung;
      if (r.erwartung) txt += ' ' + r.erwartung;
      say('hz_dir', txt);

      if (r.step && r.step.title) {
        setTimeout(function () { task(r.step.id, r.step.title, ''); }, 1400);
      }
    }).catch(function () {
      say('hz_fin_err', 'Die Auswertung hat gerade nicht geklappt. ' +
        'Tipp mich nachher noch einmal an, deine Antworten sind gespeichert.');
    });
  }

  // ── Offene Aufgabe ───────────────────────────────────────────────

  function task(id, title, detail) {
    if (!id || !title) return;
    styles();

    var txt = 'Dein n\u00e4chster Schritt: ' + title;
    if (detail) txt += '\n\n' + detail;
    say('hz_task_' + id, txt);

    var el = bubble();
    if (!el) return;

    var box = document.createElement('div');
    box.className = 'gl-hz-opts';

    var done = document.createElement('button');
    done.type = 'button';
    done.textContent = 'Erledigt';
    done.onclick = function () { markDone(id); };

    var stuck = document.createElement('button');
    stuck.type = 'button';
    stuck.textContent = 'Ich komme nicht weiter';
    stuck.onclick = function () { askBlock(id); };

    box.appendChild(done);
    box.appendChild(stuck);
    el.appendChild(box);
  }

  function markDone(id) {
    var A = api();
    if (!A || !A.post) return;
    var g = hz();
    if (g && g.hide) g.hide();

    A.post(BASE + '/step/' + id + '/done', {}).then(function (r) {
      var o = window.GLHermesOrb;
      if (o && o.setMood) o.setMood('ok');

      if (r && r.next && r.next.title) {
        setTimeout(function () { task(r.next.id, r.next.title, ''); }, 900);
      } else {
        say('hz_done', 'Erledigt \u2014 gut. Den n\u00e4chsten Schritt legen wir ' +
          'beim n\u00e4chsten Mal fest.');
      }
    }).catch(function () { /* still */ });
  }

  function askBlock(id) {
    say('hz_blk_' + id, 'Was h\u00e4lt dich auf? Ein Satz gen\u00fcgt \u2014 ' +
      'dann machen wir die Aufgabe kleiner.');

    inputBox('Was h\u00e4lt dich auf?', 'text', '', function (v) {
      var A = api();
      var g = hz();
      if (g && g.hide) g.hide();
      if (!A || !A.post) return;
      A.post(BASE + '/step/' + id + '/block', { reason: v }).then(function () {
        say('hz_blk_ok', 'Notiert. Ich melde mich mit einer kleineren Aufgabe.');
      }).catch(function () { /* still */ });
    });
  }

  // ── Start ────────────────────────────────────────────────────────

  function begin() {
    if (!_state) return;

    if (!_state.discovery_done) {
      // AI-Act-Hinweis vor der ersten Frage, danach nicht mehr.
      var q = _state.question;
      if (!q) return;
      if (q.index === 1 && _state.ai_notice) {
        say('hz_ai', _state.ai_notice);
        setTimeout(function () { ask(q); }, 1600);
      } else {
        ask(q);
      }
      return;
    }

    // Aufgabe hoechstens einmal am Tag von selbst zeigen.
    var s = _state.step;
    if (!s || !s.id) return;
    try {
      if (localStorage.getItem(SEEN) === today()) return;
      localStorage.setItem(SEEN, today());
    } catch (e) { /* ohne Speicher eben jedes Mal */ }

    task(s.id, s.title, s.detail);
  }

  function load(then) {
    var A = api();
    if (!A || !A.get) return;
    A.get(BASE + '/state').then(function (r) {
      _state = r || null;
      if (typeof then === 'function') then();
    }).catch(function () { /* 403 = nicht freigeschaltet, still */ });
  }

  // Von aussen aufrufbar, damit ein Menuepunkt spaeter direkt oeffnen kann.
  window.GLHermesDiscovery = {
    open: function () { load(begin); },
    state: function () { return _state; }
  };

  var tries = 0;
  var iv = setInterval(function () {
    if (typeof State === 'undefined' || !State.user || !api() || !hz()) {
      if (++tries > 40) clearInterval(iv);
      return;
    }
    clearInterval(iv);
    // Verzoegert: der Agent darf den Seitenaufbau nicht ausbremsen.
    setTimeout(function () { load(begin); }, 3000);
  }, 700);
})();
