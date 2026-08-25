/**
 * member-ar-seq-editor.js v2.1 (25.08.2026)
 * v2.1: Die Wartezeit steht jetzt AUCH im Mail-Blatt — vorher liess sie
 *       sich nur ueber das Plus oberhalb einer schon vorhandenen Mail
 *       setzen, unten getippt kam nur eine Meldung. Und "Warten" am Ende
 *       legt die zugehoerige Mail gleich mit an, statt abzuweisen.
 * v2.0: EIGENE BUEHNE statt Liste. Die Sequenz oeffnet sich als eigene
 *       Ebene mit festem Start-Element oben; darunter haengen E-Mails und
 *       Wartezeiten als Kette. Wie bei Quentn gehoert der Start zur
 *       Sequenz und laesst sich nicht entfernen.
 *
 * WARUM KETTE STATT FREIER FLAECHE: innerhalb einer Sequenz wird nicht
 * verzweigt (das Backend kennt dort nur eine Reihe). Eine frei
 * verschiebbare Flaeche haette Freiheit vorgetaeuscht, die es nicht gibt.
 *
 * DATENMODELL (AutoresponderFlowSchema, 'sequence'): config.steps[] mit
 * subject, body_html, cta_url, cta_text, delay_amount, delay_unit.
 * Der Abstand gehoert zu der Mail, VOR der gewartet wird — ein
 * Warten-Kasten ist also der Abstand der Mail darunter, und Warten ohne
 * folgende Mail gibt es nicht.
 *
 * ADDITIV, kein MutationObserver.
 */
(function () {
  'use strict';

  var MAX = 20;   // AutoresponderFlowSchema::MAX_SEQ_STEPS
  var UNITS = { minutes: 'Minuten', hours: 'Stunden', days: 'Tage' };

  var esc = function (s) {
    if (window.GLAutoresponder && window.GLAutoresponder.esc) return window.GLAutoresponder.esc(s);
    return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
    });
  };
  var warn = function (m) { if (typeof Toast !== 'undefined') Toast.error(m); };

  function styles() {
    if (document.getElementById('gl-sqs-styles')) return;
    var css =
      '.gl-sqs{position:fixed;inset:0;z-index:10078;background:#F1F5F9;display:flex;flex-direction:column;font-family:inherit}.gl-sqs-bar{display:flex;align-items:center;gap:8px;padding:9px 12px;background:#fff;border-bottom:1px solid #e2e8f0;flex-shrink:0}' +
      '.gl-sqs-bar b{flex:1;min-width:0;font-size:14px;color:#0f172a;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.gl-sqs-b{border:1px solid #e2e8f0;background:#fff;color:#334155;border-radius:9px;padding:8px 12px;font-size:13px;font-weight:700;cursor:pointer;font-family:inherit;flex-shrink:0;line-height:1}' +
      '.gl-sqs-b.pri{background:#0891B2;border-color:#0891B2;color:#fff}.gl-sqs-b.dan{color:#dc2626}' +
      '.gl-sqs-body{flex:1;overflow-y:auto;padding:18px 14px 28px;background-image:radial-gradient(#cbd5e1 1px,transparent 1px);background-size:22px 22px}.gl-sqs-col{max-width:420px;margin:0 auto;display:flex;flex-direction:column;align-items:center}' +
      '.gl-sqs-n{width:100%;box-sizing:border-box;display:flex;align-items:center;gap:9px;padding:11px 12px;background:#fff;border:1px solid #e2e8f0;border-radius:12px;box-shadow:0 2px 6px rgba(15,23,42,.08);cursor:pointer;text-align:left;font-family:inherit}.gl-sqs-n.st{border-left:4px solid #0891B2;cursor:default}' +
      '.gl-sqs-n.warnbox{border-color:#f59e0b}.gl-sqs-n i{font-style:normal;font-size:16px;flex-shrink:0}' +
      '.gl-sqs-n .tx{flex:1;min-width:0}.gl-sqs-n .tx b{display:block;font-size:13px;font-weight:700;color:#0f172a;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}' +
      '.gl-sqs-n .tx span{display:block;font-size:11px;color:#94a3b8;margin-top:2px}.gl-sqs-x{border:0;background:none;color:#94a3b8;font-size:18px;line-height:1;padding:4px;cursor:pointer;font-family:inherit;flex-shrink:0}' +
      '.gl-sqs-ln{width:2px;height:16px;background:#cbd5e1}.gl-sqs-plus{width:26px;height:26px;border-radius:50%;border:1px solid #cbd5e1;background:#fff;color:#0891B2;font-size:15px;line-height:1;cursor:pointer;font-family:inherit;padding:0;display:flex;align-items:center;justify-content:center;box-shadow:0 1px 3px rgba(15,23,42,.12)}' +
      '.gl-sqs-hint{font-size:11.5px;color:#94a3b8;text-align:center;margin-top:14px;line-height:1.5}.gl-sqs-bg{position:fixed;inset:0;background:rgba(15,23,42,.45);z-index:10082;display:flex;align-items:center;justify-content:center;padding:20px 16px}' +
      '.gl-sqs-m{background:#fff;width:100%;max-width:560px;border-radius:16px;max-height:84vh;overflow-y:auto;box-shadow:0 18px 50px rgba(15,23,42,.28)}.gl-sqs-mh{display:flex;padding:15px 18px 9px;position:sticky;top:0;background:#fff}' +
      '.gl-sqs-mh b{font-size:15px;color:#0f172a}.gl-sqs-mb{padding:0 18px 22px}' +
      '.gl-sqs-lbl{font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.4px;color:#94a3b8;margin:14px 0 6px}.gl-sqs-in,.gl-sqs-sel,.gl-sqs-ta{width:100%;box-sizing:border-box;padding:10px 12px;font-size:14px;border:1px solid #e2e8f0;border-radius:9px;background:#fff;color:#1e293b;font-family:inherit}' +
      '.gl-sqs-ta{min-height:130px;resize:vertical;line-height:1.6}.gl-sqs-two{display:flex;gap:8px}.gl-sqs-two>*{flex:1;min-width:0}' +
      '.gl-sqs-row{display:flex;gap:8px;margin-top:16px}.gl-sqs-row button{flex:1;padding:12px;border-radius:9px;font-size:13px;font-weight:700;cursor:pointer;font-family:inherit;border:1px solid #e2e8f0;background:#fff;color:#64748b}' +
      '.gl-sqs-row button.pri{background:#0891B2;color:#fff;border-color:#0891B2}.gl-sqs-note{font-size:11.5px;color:#94a3b8;margin-top:9px;line-height:1.55}' +
      '@media(max-width:760px){.gl-sqs-bg{align-items:flex-end;padding:0}.gl-sqs-m{border-radius:18px 18px 0 0;max-height:88vh}}body.gl-ar-dark .gl-sqs{background:#0B1220}' +
      'body.gl-ar-dark .gl-sqs-bar,body.gl-ar-dark .gl-sqs-n,body.gl-ar-dark .gl-sqs-m,body.gl-ar-dark .gl-sqs-mh{background:#111C33;border-color:#1e2d4d}body.gl-ar-dark .gl-sqs-bar b,body.gl-ar-dark .gl-sqs-n .tx b,body.gl-ar-dark .gl-sqs-mh b{color:#f1f5f9}' +
      'body.gl-ar-dark .gl-sqs-b,body.gl-ar-dark .gl-sqs-in,body.gl-ar-dark .gl-sqs-sel,body.gl-ar-dark .gl-sqs-ta,body.gl-ar-dark .gl-sqs-row button{background:#0B1220;border-color:#1e2d4d;color:#e2e8f0}body.gl-ar-dark .gl-sqs-b.pri,body.gl-ar-dark .gl-sqs-row button.pri{background:#0891B2;border-color:#0891B2;color:#fff}';
    var s = document.createElement('style');
    s.id = 'gl-sqs-styles';
    s.textContent = css;
    document.head.appendChild(s);
  }

  function delayLabel(s) {
    var a = +s.delay_amount || 0;
    if (a <= 0) return 'sofort';
    return 'nach ' + a + ' ' + (UNITS[s.delay_unit] || 'Tage');
  }

  function unitOpts(u) {
    return ['minutes', 'hours', 'days'].map(function (k) {
      return '<option value="' + k + '"' + (u === k ? ' selected' : '') + '>' + UNITS[k] + '</option>';
    }).join('');
  }

  function link(plusIndex) {
    return '<div class="gl-sqs-ln"></div>' +
      '<button class="gl-sqs-plus" type="button" data-act="add" data-i="' + plusIndex +
        '" aria-label="Element einf\u00fcgen">+</button>' +
      '<div class="gl-sqs-ln"></div>';
  }

  function chain(st) {
    var h = '<div class="gl-sqs-n st"><i>\u25B6</i><span class="tx"><b>Start</b>' +
      '<span>Kontakt betritt die Sequenz</span></span></div>';
    st.steps.forEach(function (s, i) {
      h += link(i);
      if ((+s.delay_amount || 0) > 0) {
        h += '<div class="gl-sqs-n" data-act="wait" data-i="' + i + '"><i>\u23F3</i>' +
          '<span class="tx"><b>' + (+s.delay_amount) + ' ' +
            esc(UNITS[s.delay_unit] || 'Tage') + ' warten</b>' +
          '<span>vor der n\u00e4chsten Mail</span></span>' +
          '<button class="gl-sqs-x" type="button" data-act="nowait" data-i="' + i +
            '" aria-label="Wartezeit entfernen">\u00d7</button></div>' +
          '<div class="gl-sqs-ln"></div>';
      }
      var bad = !String(s.subject || '').trim() || !String(s.body_html || '').trim();
      h += '<div class="gl-sqs-n' + (bad ? ' warnbox' : '') + '" data-act="mail" data-i="' + i +
        '"><i>\u2709\uFE0F</i><span class="tx"><b>' + esc(s.subject || 'Betreff fehlt') + '</b>' +
        '<span>' + delayLabel(s) + '</span></span>' +
        '<button class="gl-sqs-x" type="button" data-act="del" data-i="' + i +
          '" aria-label="Mail entfernen">\u00d7</button></div>';
    });
    h += link(st.steps.length);
    return h;
  }

  /** Kleines Blatt fuer die Felder. onOk bekommt das Blatt, schliessen macht modal. */
  function modal(title, inner, onOk) {
    var bg = document.createElement('div');
    bg.className = 'gl-sqs-bg';
    bg.innerHTML = '<div class="gl-sqs-m"><div class="gl-sqs-mh"><b>' + esc(title) +
      '</b></div><div class="gl-sqs-mb">' + inner +
      '<div class="gl-sqs-row"><button type="button" data-m="x">Abbrechen</button>' +
      '<button type="button" class="pri" data-m="ok">\u00dcbernehmen</button></div></div></div>';
    document.body.appendChild(bg);
    bg.addEventListener('click', function (e) {
      if (e.target === bg || (e.target.getAttribute && e.target.getAttribute('data-m') === 'x')) {
        bg.remove();
        return;
      }
      if (e.target.getAttribute && e.target.getAttribute('data-m') === 'ok') {
        if (onOk(bg) !== false) bg.remove();
      }
    });
    return bg;
  }

  function v(bg, id) {
    var el = bg.querySelector('#sq-' + id);
    return el ? String(el.value).trim() : '';
  }

  function mailSheet(st, i, paint) {
    var s = st.steps[i];
    var inner = '<div class="gl-sqs-lbl">Wartezeit vor dieser Mail</div><div class="gl-sqs-two">' +
        '<input class="gl-sqs-in" id="sq-amount" type="number" min="0" max="365" value="' +
          (+s.delay_amount || 0) + '">' +
        '<select class="gl-sqs-sel" id="sq-unit">' + unitOpts(s.delay_unit || 'days') +
        '</select></div>' +
      '<div class="gl-sqs-lbl">Betreff</div>' +
      '<input class="gl-sqs-in" id="sq-subject" maxlength="200" value="' + esc(s.subject) + '">' +
      '<div class="gl-sqs-lbl">Text</div>' +
      '<textarea class="gl-sqs-ta" id="sq-body_html">' + esc(s.body_html) + '</textarea>' +
      '<div class="gl-sqs-lbl">Button (optional)</div><div class="gl-sqs-two">' +
        '<input class="gl-sqs-in" id="sq-cta_url" placeholder="https://\u2026" value="' +
          esc(s.cta_url) + '">' +
        '<input class="gl-sqs-in" id="sq-cta_text" maxlength="100" placeholder="Beschriftung" value="' +
          esc(s.cta_text) + '"></div>' +
      '<div class="gl-sqs-note">{name} wird durch den Vornamen ersetzt.</div>';
    modal('E-Mail', inner, function (bg) {
      var a = parseInt(v(bg, 'amount'), 10);
      s.delay_amount = Math.max(0, Math.min(365, isNaN(a) ? 0 : a));
      var un = v(bg, 'unit');
      if (UNITS[un]) s.delay_unit = un;
      s.subject = v(bg, 'subject');
      s.body_html = v(bg, 'body_html');
      s.cta_url = v(bg, 'cta_url');
      s.cta_text = v(bg, 'cta_text');
      paint();
    });
  }

  function waitSheet(st, i, paint) {
    var s = st.steps[i];
    var u = s.delay_unit || 'days';
    var inner = '<div class="gl-sqs-lbl">Wartezeit vor dieser Mail</div><div class="gl-sqs-two">' +
      '<input class="gl-sqs-in" id="sq-amount" type="number" min="1" max="365" value="' +
        (+s.delay_amount || 1) + '">' +
      '<select class="gl-sqs-sel" id="sq-unit">' + unitOpts(u) + '</select></div>' +
      '<div class="gl-sqs-note">0 bedeutet: sofort, sobald der Kontakt an dieser Stelle ankommt.</div>';
    modal('Warten', inner, function (bg) {
      var a = parseInt(v(bg, 'amount'), 10);
      s.delay_amount = Math.max(0, Math.min(365, isNaN(a) ? 0 : a));
      var un = v(bg, 'unit');
      if (UNITS[un]) s.delay_unit = un;
      paint();
    });
  }

  function addSheet(st, at, paint) {
    var inner = '<div class="gl-sqs-row"><button type="button" data-new="mail">\u2709\uFE0F E-Mail</button>' +
      '<button type="button" data-new="wait">\u23F3 Warten</button></div>' +
      '<div class="gl-sqs-note">Warten geh\u00f6rt immer zu der Mail darunter. ' +
        'Fehlt sie noch, wird sie gleich mit angelegt.</div>';
    var bg = document.createElement('div');
    bg.className = 'gl-sqs-bg';
    bg.innerHTML = '<div class="gl-sqs-m"><div class="gl-sqs-mh"><b>Einf\u00fcgen</b></div>' +
      '<div class="gl-sqs-mb">' + inner +
      '<div class="gl-sqs-row"><button type="button" data-m="x">Abbrechen</button></div>' +
      '</div></div>';
    document.body.appendChild(bg);
    bg.addEventListener('click', function (e) {
      if (e.target === bg || (e.target.getAttribute && e.target.getAttribute('data-m') === 'x')) {
        bg.remove();
        return;
      }
      var b = e.target.closest ? e.target.closest('[data-new]') : null;
      if (!b) return;
      var kind = b.getAttribute('data-new');
      bg.remove();
      if (kind === 'mail') {
        if (st.steps.length >= MAX) { warn('Mehr als ' + MAX + ' Mails sind nicht m\u00f6glich'); return; }
        st.steps.splice(at, 0, {
          subject: '', body_html: '', cta_url: '', cta_text: '',
          delay_amount: at === 0 ? 0 : 1, delay_unit: 'days'
        });
        paint();
        mailSheet(st, at, paint);
        return;
      }
      // Warten ohne folgende Mail gibt es im Datenmodell nicht — also legen
      // wir die Mail gleich mit an, statt den Nutzer abzuweisen.
      if (at >= st.steps.length) {
        if (st.steps.length >= MAX) { warn('Mehr als ' + MAX + ' Mails sind nicht m\u00f6glich'); return; }
        st.steps.push({
          subject: '', body_html: '', cta_url: '', cta_text: '',
          delay_amount: 1, delay_unit: 'days'
        });
        at = st.steps.length - 1;
      }
      paint();
      waitSheet(st, at, paint);
    });
  }

  function openSeq(S, key) {
    styles();
    var n = S.node(key);
    if (!n) return;

    // Eigene Kopie: Abbrechen darf den Knoten nicht schon veraendert haben.
    var raw = (n.config && Array.isArray(n.config.steps)) ? n.config.steps : [];
    var st = {
      steps: raw.map(function (s) {
        return {
          subject: s.subject || '', body_html: s.body_html || '',
          cta_url: s.cta_url || '', cta_text: s.cta_text || '',
          delay_amount: +s.delay_amount || 0, delay_unit: s.delay_unit || 'days'
        };
      })
    };

    var el = document.createElement('div');
    el.className = 'gl-sqs';
    el.innerHTML = '<div class="gl-sqs-bar">' +
        '<button class="gl-sqs-b" data-act="close">\u2190</button>' +
        '<b>E-Mail-Sequenz</b>' +
        '<button class="gl-sqs-b dan" data-act="delnode">L\u00f6schen</button>' +
        '<button class="gl-sqs-b pri" data-act="ok">\u00dcbernehmen</button></div>' +
      '<div class="gl-sqs-body"><div class="gl-sqs-col" id="sq-col"></div>' +
      '<div class="gl-sqs-hint">Der Start geh\u00f6rt zur Sequenz und bleibt. ' +
        '\u00dcber das Plus f\u00fcgst du E-Mails und Wartezeiten ein.</div></div>';
    document.body.appendChild(el);

    function paint() {
      var c = el.querySelector('#sq-col');
      if (c) c.innerHTML = chain(st);
    }
    paint();

    el.addEventListener('click', function (e) {
      var b = e.target.closest ? e.target.closest('[data-act]') : null;
      if (!b) return;
      var act = b.getAttribute('data-act');
      var i = parseInt(b.getAttribute('data-i'), 10);

      if (act === 'close') { el.remove(); return; }
      if (act === 'add') { addSheet(st, i, paint); return; }
      if (act === 'mail') { mailSheet(st, i, paint); return; }
      if (act === 'wait') { waitSheet(st, i, paint); return; }
      if (act === 'nowait') {
        st.steps[i].delay_amount = 0;
        paint();
        return;
      }
      if (act === 'del') {
        if (!confirm('Diese Mail aus der Sequenz entfernen?')) return;
        st.steps.splice(i, 1);
        paint();
        return;
      }
      if (act === 'delnode') {
        if (!confirm('Ganze Sequenz vom Ablauf entfernen?')) return;
        el.remove();
        S.removeNode(key);
        return;
      }
      if (act === 'ok') {
        // Leere Mails wuerde das Backend verwerfen — hier schon raus, damit
        // der Kasten nicht mehr anzeigt, als gespeichert wird.
        var keep = st.steps.filter(function (s) {
          return String(s.subject).trim() !== '' || String(s.body_html).trim() !== '';
        });
        var luecke = keep.some(function (s) {
          return !String(s.subject).trim() || !String(s.body_html).trim();
        });
        n.config = { steps: keep };
        S.markDirty();
        el.remove();
        S.draw();
        if (luecke) warn('Eine Mail hat noch keinen Betreff oder Text');
      }
    });
  }

  // ── Kasten auf der Hauptbuehne beschriften ────────────────────────
  function label(host, S) {
    (S.nodes || []).forEach(function (n) {
      if (n.type !== 'sequence') return;
      var el = host.querySelector('.gl-arcv-n[data-k="' + n.key + '"] .gl-arcv-s');
      if (!el) return;
      var steps = (n.config && n.config.steps) || [];
      if (!steps.length) { el.textContent = 'Noch keine Mail'; return; }
      var last = steps[steps.length - 1];
      el.textContent = steps.length + (steps.length === 1 ? ' Mail' : ' Mails') +
        (steps.length > 1 ? ' \u00b7 letzte ' + delayLabel(last) : '');
    });
  }

  // ── Anbindung mit Wiederholversuch (Ladereihenfolge nicht garantiert) ──
  function wrapEditor() {
    var E = window.GLArNodeEditor;
    if (!E || E._sqPatched) return !!E;
    var orig = E.open;
    if (typeof orig !== 'function') return false;
    E.open = function (S, k) {
      var nd = (S && S.node) ? S.node(k) : null;
      if (nd && nd.type === 'sequence') return openSeq(S, k);
      return orig(S, k);
    };
    E._sqPatched = true;
    return true;
  }

  function wrapCanvas() {
    var C = window.GLArCanvas;
    if (!C || C._sqPatched) return !!C;
    var orig = C.render;
    if (typeof orig !== 'function') return false;
    C.render = function (host, S) {
      orig(host, S);
      try { label(host, S); } catch (e) { /* Buehne muss stehen bleiben */ }
    };
    C._sqPatched = true;
    return true;
  }

  function boot() { return wrapEditor() && wrapCanvas(); }

  if (!boot()) {
    var t = setInterval(function () { if (boot()) clearInterval(t); }, 200);
    setTimeout(function () { clearInterval(t); }, 15000);
  }

  window.GLArSeqEditor = { open: openSeq };
})();
