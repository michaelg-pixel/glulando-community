/**
 * member-hermes-flow.js v1.0 (25.08.2026)
 *
 * Hermes auf der Kampagnen-Buehne. Zuschaltbar, beobachtet jeden Schritt
 * und sagt genau EINE Sache: die naechste, die den Ablauf blockiert.
 *
 * WARUM ZUSCHALTBAR UND NICHT IMMER AN: wer den Aufbau kennt, wird von
 * Hinweisen nur gestoert. Der Schalter merkt sich seinen Zustand, damit die
 * Entscheidung nicht bei jedem Oeffnen neu faellt.
 *
 * WARUM NUR EIN HINWEIS: eine Liste mit fuenf Maengeln liest niemand, und
 * sie erzeugt das Gefuehl, weit weg vom Ziel zu sein. Die Reihenfolge
 * entspricht der Pruefung im Backend — was zuerst genannt wird, blockiert
 * auch zuerst die Veroeffentlichung.
 *
 * WARUM OHNE SPRACHMODELL: die Regeln hier sind nachpruefbar wahr. Ein
 * generierter Text koennte etwas anderes behaupten als die Pruefung im
 * Backend — dann verliert der Nutzer das Vertrauen in beide.
 *
 * ADDITIV: haengt sich um GLArCanvas.render und ergaenzt die Fussleiste der
 * Buehne. Faellt die Datei aus, bleibt die Buehne unveraendert.
 * Kein MutationObserver.
 */
(function () {
  'use strict';

  var LS = 'gl_hz_flow_on';
  var _S = null;        // letzter Zustand der Buehne
  var _t = null;        // Entprellung
  var _last = '';       // zuletzt gemeldeter Schluessel

  function on() {
    try { return localStorage.getItem(LS) !== '0'; } catch (e) { return true; }
  }
  function setOn(v) {
    try { localStorage.setItem(LS, v ? '1' : '0'); } catch (e) { /* still */ }
  }
  function hz() { return window.GLHermes || null; }

  function say(key, text, act) {
    var g = hz();
    if (!g || !g.say) return;
    if (g.dock) g.dock();
    g.say(key, text, act);
  }

  function mood(m) {
    var o = window.GLHermesOrb;
    if (o && o.setMood) o.setMood(m);
  }

  // ── Analyse ──────────────────────────────────────────────────────

  function label(S, n) {
    var m = S.meta ? S.meta(n.type) : null;
    return (m && m.label) ? m.label : n.type;
  }

  /** Erreichbarkeit vom Start — dieselbe Pruefung wie im Backend. */
  function unreached(S) {
    var start = null;
    S.nodes.forEach(function (n) { if (S.isStart(n.type)) start = n; });
    if (!start) return [];
    var next = {};
    S.edges.forEach(function (e) { (next[e.from] = next[e.from] || []).push(e.to); });
    var seen = {}, q = [start.key];
    seen[start.key] = 1;
    while (q.length) {
      var c = q.shift();
      (next[c] || []).forEach(function (to) {
        if (seen[to]) return;
        seen[to] = 1;
        q.push(to);
      });
    }
    return S.nodes.filter(function (n) { return !seen[n.key]; });
  }

  /**
   * Der naechste Schritt. Reihenfolge = Reihenfolge der Ablehnung im
   * Backend, damit der Hinweis nicht auf etwas zeigt, das gar nicht der
   * Grund ist.
   */
  function step(S) {
    var nodes = S.nodes || [];
    var mails = nodes.filter(function (n) { return n.type === 'mail'; });
    var seqs  = nodes.filter(function (n) { return n.type === 'sequence'; });

    var start = null;
    nodes.forEach(function (n) { if (S.isStart(n.type)) start = n; });
    if (start && start.type === 'start_tag' && !(start.config && start.config.tag)) {
      return { k: 'st_tag', t: 'Dem Startelement fehlt der Tag. Ohne ihn weiss ' +
        'die Kampagne nicht, wen sie aufnehmen soll \u2014 sie startet f\u00fcr niemanden.' };
    }

    if (!mails.length && !seqs.length) {
      return { k: 'nomail', t: 'Es fehlt noch eine E-Mail oder eine Sequenz. ' +
        'Ohne sie sendet die Kampagne nichts \u2014 Tags und Bedingungen allein ' +
        'l\u00f6sen keine Zustellung aus.' };
    }

    var badMail = mails.filter(function (n) {
      var c = n.config || {};
      return !c.subject || !c.body_html;
    })[0];
    if (badMail) {
      return { k: 'mail_' + badMail.key, t: 'Eine E-Mail hat noch keinen Betreff ' +
        'oder keinen Text. Solange das so ist, l\u00e4sst sich die Kampagne nicht ' +
        'ver\u00f6ffentlichen.' };
    }

    var emptySeq = seqs.filter(function (n) {
      return !(n.config && n.config.steps && n.config.steps.length);
    })[0];
    if (emptySeq) {
      return { k: 'seq_' + emptySeq.key, t: 'Die Sequenz ist noch leer. Tipp sie ' +
        'an und f\u00fcge die erste Mail ein \u2014 die erste geht raus, sobald ' +
        'jemand die Sequenz betritt.' };
    }

    var badTag = nodes.filter(function (n) {
      return (n.type === 'tag_add' || n.type === 'tag_remove') && !(n.config && n.config.tag);
    })[0];
    if (badTag) {
      return { k: 'tag_' + badTag.key, t: '"' + label(S, badTag) + '" hat noch ' +
        'keinen Tag. Vergib einen sprechenden Namen \u2014 danach kannst du genau ' +
        'diese Leute wieder ansprechen.' };
    }

    var lost = unreached(S)[0];
    if (lost) {
      return { k: 'lost_' + lost.key, t: '"' + label(S, lost) + '" h\u00e4ngt in ' +
        'der Luft \u2014 vom Start f\u00fchrt kein Weg dorthin. Verbinde es \u00fcber ' +
        'das Plus oder entferne es.' };
    }

    var openCond = nodes.filter(function (n) {
      var m = S.meta ? S.meta(n.type) : null;
      var ports = (m && m.ports) || [];
      if (ports.length !== 2) return false;
      return !S.edgeAt(n.key, 'yes') || !S.edgeAt(n.key, 'no');
    })[0];
    if (openCond) {
      var which = !S.edgeAt(openCond.key, 'yes') ? 'Ja' : 'Nein';
      return { k: 'cond_' + openCond.key + which, t: 'Bei "' + label(S, openCond) +
        '" ist der ' + which + '-Weg offen. Kontakte, die dort ankommen, bleiben ' +
        'stehen \u2014 h\u00e4ng etwas an oder setz ein Ende dahinter.' };
    }

    // Bewusst als Hinweis, nicht als Fehler: die Kampagne laeuft, sie
    // entscheidet nur immer gleich.
    var track = nodes.filter(function (n) {
      var c = n.config || {};
      return n.type === 'condition' && (c.check === 'opened' || c.check === 'clicked');
    })[0];
    if (track) {
      return { k: 'track', t: '"Mail ge\u00f6ffnet" und "Link geklickt" werden noch ' +
        'nicht gemessen \u2014 diese Bedingung geht deshalb immer \u00fcber Nein. ' +
        'Nimm solange "Tag vorhanden" oder "Gekauft".' };
    }

    if (S.flow && S.flow.status !== 'active') {
      return { k: 'pub', ok: true, t: 'Der Ablauf ist vollst\u00e4ndig. Mit ' +
        '"Ver\u00f6ffentlichen" nimmt die Kampagne ab dem n\u00e4chsten Lauf ' +
        'Kontakte auf.' };
    }
    return { k: 'live', ok: true, t: 'Die Kampagne l\u00e4uft. \u00c4nderungen ' +
      'wirken auf Kontakte, die neu hinzukommen \u2014 wer schon mittendrin ist, ' +
      'l\u00e4uft auf dem alten Weg weiter.' };
  }

  // ── Bedienung in der Fussleiste ──────────────────────────────────

  function styles() {
    if (document.getElementById('gl-hzf-css')) return;
    var s = document.createElement('style');
    s.id = 'gl-hzf-css';
    s.textContent =
      '.gl-hzf{border:1px solid #e2e8f0;background:#fff;color:#64748b;border-radius:9px;' +
        'padding:8px 12px;font-size:13px;font-weight:600;cursor:pointer;font-family:inherit;' +
        'flex-shrink:0;line-height:1}' +
      '.gl-hzf.on{background:#EDE9FE;border-color:#c4b5fd;color:#5b21b6}' +
      '@media(max-width:560px){.gl-hzf{padding:8px 10px;font-size:12.5px}}';
    document.head.appendChild(s);
  }

  function mount() {
    var foot = document.querySelector('.gl-arst-foot');
    if (!foot || foot.querySelector('.gl-hzf')) return;
    styles();

    var t = document.createElement('button');
    t.type = 'button';
    t.className = 'gl-hzf' + (on() ? ' on' : '');
    t.textContent = 'Hermes';
    t.setAttribute('aria-label', 'Hermes-Begleitung ein- oder ausschalten');
    t.onclick = function () {
      var v = !on();
      setOn(v);
      t.classList.toggle('on', v);
      if (v) { _last = ''; report(true); }
      else { mood(null); if (hz() && hz().hide) hz().hide(); }
    };

    var h = document.createElement('button');
    h.type = 'button';
    h.className = 'gl-hzf';
    h.textContent = 'Weiter?';
    h.setAttribute('aria-label', 'Hermes fragen, was als N\u00e4chstes ansteht');
    // Bewusst ohne Dedupe: wer fragt, will jetzt eine Antwort — auch wenn
    // es dieselbe ist wie vorhin.
    h.onclick = function () {
      if (!_S) return;
      var s = step(_S);
      _last = '';
      say(s.k + '_' + Date.now(), s.t);
      mood(s.ok ? 'ok' : null);
    };

    // Vor den Platzhalter, damit die beiden Knoepfe links bei den anderen
    // stehen und nicht am rechten Rand alleine haengen.
    var sp = foot.querySelector('.sp');
    if (sp) { foot.insertBefore(t, sp); foot.insertBefore(h, sp); }
    else { foot.appendChild(t); foot.appendChild(h); }
  }

  // ── Beobachtung ──────────────────────────────────────────────────

  function report(force) {
    if (!_S || !on()) return;
    var s = step(_S);
    if (!force && s.k === _last) return;   // derselbe Zustand, kein zweiter Hinweis
    _last = s.k;
    mood(s.ok ? 'ok' : null);
    say(s.k, s.t);
  }

  function wrap() {
    var C = window.GLArCanvas;
    if (!C || C._hzPatched) return !!C;
    var orig = C.render;
    if (typeof orig !== 'function') return false;
    C.render = function (host, S) {
      orig(host, S);
      _S = S;
      try { mount(); } catch (e) { /* Buehne muss stehen bleiben */ }
      // Entprellt: beim Ziehen wird sehr oft neu gezeichnet.
      clearTimeout(_t);
      _t = setTimeout(function () { report(false); }, 1200);
    };
    C._hzPatched = true;
    return true;
  }

  if (!wrap()) {
    var n = 0;
    var iv = setInterval(function () { if (wrap() || ++n > 50) clearInterval(iv); }, 200);
  }

  window.GLHermesFlow = { step: function () { return _S ? step(_S) : null; } };
})();
